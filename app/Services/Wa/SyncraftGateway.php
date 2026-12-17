<?php

declare(strict_types=1);

namespace App\Services\Wa;

use App\Services\NomorWa;
use App\Services\ValidasiException;

final class SyncraftGateway implements WaGateway
{
    private string $apiUrl;
    private string $apiToken;

    /** @var callable|null */
    private $httpClient;

    /**
     * @param callable|null $httpClient fn(string $url, array $headers, string $body, int $connectTimeout, int $timeout): array{status:int, headers:array<string,string>, body:string, error:?string}
     */
    public function __construct(string $apiUrl, string $apiToken, ?callable $httpClient = null)
    {
        $this->apiUrl = rtrim(trim($apiUrl), '/');
        $this->apiToken = trim($apiToken);
        $this->httpClient = $httpClient;
    }

    public function name(): string
    {
        return 'syncraft';
    }

    public function send(string $nomor, string $pesan): WaSendResult
    {
        try {
            $tujuan = NomorWa::normalisasi($nomor, 'Nomor tujuan');
        } catch (ValidasiException $e) {
            return WaSendResult::permanentFailure($e->getMessage());
        }

        if ($tujuan === null) {
            return WaSendResult::permanentFailure('Nomor tujuan kosong.');
        }

        if ($this->apiUrl === '' || $this->apiToken === '') {
            return WaSendResult::configurationFailure(
                'Konfigurasi WA_API_URL atau WA_API_TOKEN belum diisi.',
                401
            );
        }

        $payload = json_encode([
            'phone_number' => $tujuan,
            'message' => $pesan,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($payload === false) {
            return WaSendResult::permanentFailure('Gagal menyusun payload JSON.');
        }

        $url = $this->apiUrl . '/send/text';
        $headers = [
            'X-API-Key: ' . $this->apiToken,
            'Content-Type: application/json',
            'Accept: application/json',
        ];

        $response = $this->executeHttp($url, $headers, $payload, 5, 15);
        $status = (int) ($response['status'] ?? 0);
        $body = (string) ($response['body'] ?? '');
        $respHeaders = is_array($response['headers'] ?? null) ? $response['headers'] : [];
        $netError = $response['error'] ?? null;

        if ($status === 0 || ($netError !== null && $netError !== '')) {
            $shortErr = $this->sanitizeText((string) ($netError ?? 'Koneksi gagal'), 180);
            return WaSendResult::temporaryFailure('Galat jaringan/timeout: ' . $shortErr, 0);
        }

        if ($status === 200) {
            return WaSendResult::ok($this->extractMessageId($body), 200);
        }

        if ($status === 400) {
            $snippet = $this->sanitizeText($body, 200);
            $msg = $snippet !== '' ? 'HTTP 400: ' . $snippet : 'HTTP 400: Validasi payload gagal.';
            return WaSendResult::permanentFailure($msg, 400);
        }

        if (in_array($status, [401, 403, 404], true)) {
            $label = match ($status) {
                401 => 'HTTP 401: API key tidak valid atau kedaluwarsa.',
                403 => 'HTTP 403: Akses ke perangkat atau sumber daya ditolak.',
                default => 'HTTP 404: Endpoint atau perangkat Syncraft tidak ditemukan.',
            };
            return WaSendResult::configurationFailure($label, $status);
        }

        if ($status === 429) {
            $retryAfter = $this->parseRetryAfter($respHeaders);
            return WaSendResult::temporaryFailure('HTTP 429: Batas pengiriman API terlampaui.', 429, $retryAfter);
        }

        if ($status >= 500 && $status < 600) {
            return WaSendResult::temporaryFailure('HTTP ' . $status . ': Galat sementara pada server Syncraft.', $status);
        }

        $snippet = $this->sanitizeText($body, 160);
        return WaSendResult::permanentFailure(
            'HTTP ' . $status . ($snippet !== '' ? ': ' . $snippet : ': Permintaan ditolak gateway.'),
            $status
        );
    }

    /**
     * @param array<int, string> $headers
     * @return array{status: int, headers: array<string, string>, body: string, error: ?string}
     */
    private function executeHttp(string $url, array $headers, string $body, int $connectTimeout, int $timeout): array
    {
        if ($this->httpClient !== null) {
            return ($this->httpClient)($url, $headers, $body, $connectTimeout, $timeout);
        }

        if (!function_exists('curl_init')) {
            return [
                'status' => 0,
                'headers' => [],
                'body' => '',
                'error' => 'Ekstensi cURL PHP tidak tersedia.',
            ];
        }

        $ch = curl_init($url);
        if ($ch === false) {
            return [
                'status' => 0,
                'headers' => [],
                'body' => '',
                'error' => 'Gagal menginisialisasi cURL.',
            ];
        }

        $responseHeaders = [];
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => $connectTimeout,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HEADERFUNCTION => static function ($curl, string $headerLine) use (&$responseHeaders): int {
                $len = strlen($headerLine);
                $parts = explode(':', $headerLine, 2);
                if (count($parts) === 2) {
                    $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                }
                return $len;
            },
        ]);

        $rawBody = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $curlErrNo = curl_errno($ch);
        $curlErr = $curlErrNo !== 0 ? curl_error($ch) : null;
        curl_close($ch);

        return [
            'status' => $status,
            'headers' => $responseHeaders,
            'body' => is_string($rawBody) ? $rawBody : '',
            'error' => $curlErr,
        ];
    }

    private function extractMessageId(string $body): ?string
    {
        if (trim($body) === '') {
            return null;
        }

        $decoded = json_decode($body, true);
        if (!is_array($decoded)) {
            return null;
        }

        $candidates = [
            $decoded['message_id'] ?? null,
            $decoded['messageId'] ?? null,
            $decoded['id'] ?? null,
            $decoded['data']['message_id'] ?? null,
            $decoded['data']['messageId'] ?? null,
            $decoded['data']['id'] ?? null,
        ];

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && trim($candidate) !== '') {
                return mb_substr(trim($candidate), 0, 100);
            }
            if (is_int($candidate)) {
                return (string) $candidate;
            }
        }

        return null;
    }

    /** @param array<string, string> $headers */
    private function parseRetryAfter(array $headers): ?int
    {
        foreach ($headers as $k => $v) {
            if (strtolower($k) === 'retry-after' && ctype_digit(trim($v))) {
                $sec = (int) trim($v);
                return $sec > 0 ? min($sec, 3600) : null;
            }
        }

        return null;
    }

    private function sanitizeText(string $text, int $maxLen): string
    {
        $clean = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $text) ?? '';
        $clean = trim($clean);
        if ($this->apiToken !== '') {
            $clean = str_replace($this->apiToken, '[redacted]', $clean);
        }

        return mb_substr($clean, 0, $maxLen);
    }
}
