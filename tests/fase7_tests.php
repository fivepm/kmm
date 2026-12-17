<?php

declare(strict_types=1);

use App\Services\Wa\LogWaGateway;
use App\Services\Wa\SyncraftGateway;
use App\Services\Wa\WaGatewayFactory;

$tests[] = [
    'name' => 'Fase 7.1: WaGatewayFactory bawaan memakai LogWaGateway dan menulis log tanpa token',
    'fn' => static function (): void {
        $tmpLog = sys_get_temp_dir() . '/kmm_wa_test_' . bin2hex(random_bytes(4)) . '.log';
        $gw = new LogWaGateway($tmpLog);
        assertSame('log', $gw->name());
        $res = $gw->send('081234567890', 'Halo tes pesan rahasia');
        assertTrue($res->sukses);
        assertTrue(str_starts_with((string) $res->providerMessageId, 'log-'));
        assertTrue(is_file($tmpLog));
        $content = (string) file_get_contents($tmpLog);
        assertTrue(str_contains($content, '6281234567890'));
        assertTrue(!str_contains($content, 'rahasia'), 'LogWaGateway tidak boleh mencatat isi pesan.');
        @unlink($tmpLog);

        $defaultGw = WaGatewayFactory::make('');
        assertSame('log', $defaultGw->name());
    },
];

$tests[] = [
    'name' => 'Fase 7.1: SyncraftGateway memetakan 200, 400, 401/403/404, 429 Retry-After, 5xx, timeout, dan JSON rusak tanpa jaringan',
    'fn' => static function (): void {
        $secretToken = 'sc_secret_token_xyz_999';
        $capturedRequest = null;

        $makeGw = static function (array $mockResponse) use ($secretToken, &$capturedRequest): SyncraftGateway {
            return new SyncraftGateway(
                'https://api.getsyncraft.com/v1',
                $secretToken,
                static function (string $url, array $headers, string $body, int $ct, int $t) use ($mockResponse, &$capturedRequest): array {
                    $capturedRequest = compact('url', 'headers', 'body', 'ct', 't');
                    return $mockResponse;
                }
            );
        };

        // 200 dengan message_id
        $res200 = $makeGw(['status' => 200, 'headers' => [], 'body' => '{"data":{"id":"msg_123"}}', 'error' => null])
            ->send('0812-3456-7890', 'Tes');
        assertTrue($res200->sukses);
        assertSame('msg_123', $res200->providerMessageId);
        assertSame('https://api.getsyncraft.com/v1/send/text', $capturedRequest['url']);
        assertTrue(in_array('X-API-Key: ' . $secretToken, $capturedRequest['headers'], true));
        $decodedBody = json_decode((string) $capturedRequest['body'], true);
        assertSame('6281234567890', $decodedBody['phone_number'] ?? null);

        // 200 dengan JSON rusak -> tetap sukses, providerMessageId null
        $res200BadJson = $makeGw(['status' => 200, 'headers' => [], 'body' => '{invalid', 'error' => null])
            ->send('6281234567890', 'Tes');
        assertTrue($res200BadJson->sukses);
        assertSame(null, $res200BadJson->providerMessageId);

        // 400 -> permanen, potongan maks 200 char, token teredaksi
        $longErr = str_repeat('x', 250) . ' ' . $secretToken;
        $res400 = $makeGw(['status' => 400, 'headers' => [], 'body' => $longErr, 'error' => null])
            ->send('081234567890', 'Tes');
        assertTrue(!$res400->sukses);
        assertTrue(!$res400->retryable);
        assertTrue(!$res400->configError);
        assertSame(400, $res400->httpStatus);
        assertTrue(!str_contains((string) $res400->error, $secretToken));

        // 401, 403, 404 -> configError = true
        foreach ([401, 403, 404] as $code) {
            $resCfg = $makeGw(['status' => $code, 'headers' => [], 'body' => 'unauthorized', 'error' => null])
                ->send('081234567890', 'Tes');
            assertTrue(!$resCfg->sukses);
            assertTrue($resCfg->configError);
            assertSame($code, $resCfg->httpStatus);
        }

        // 429 dengan Retry-After
        $res429 = $makeGw(['status' => 429, 'headers' => ['Retry-After' => '45'], 'body' => '', 'error' => null])
            ->send('081234567890', 'Tes');
        assertTrue(!$res429->sukses);
        assertTrue($res429->retryable);
        assertTrue(!$res429->configError);
        assertSame(45, $res429->retryAfterSeconds);

        // 503 -> retryable
        $res503 = $makeGw(['status' => 503, 'headers' => [], 'body' => '', 'error' => null])
            ->send('081234567890', 'Tes');
        assertTrue(!$res503->sukses);
        assertTrue($res503->retryable);

        // Timeout / jaringan -> retryable
        $resNet = $makeGw(['status' => 0, 'headers' => [], 'body' => '', 'error' => 'Operation timed out'])
            ->send('081234567890', 'Tes');
        assertTrue(!$resNet->sukses);
        assertTrue($resNet->retryable);
        assertSame(0, $resNet->httpStatus);
    },
];
