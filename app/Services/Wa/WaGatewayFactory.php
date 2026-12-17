<?php

declare(strict_types=1);

namespace App\Services\Wa;

use App\Core\Env;
use RuntimeException;

final class WaGatewayFactory
{
    public static function make(?string $provider = null): WaGateway
    {
        $selected = strtolower(trim($provider ?? (string) Env::get('WA_PROVIDER', 'log')));
        if ($selected === '' || $selected === 'log') {
            return new LogWaGateway();
        }

        if ($selected === 'syncraft') {
            return new SyncraftGateway(
                (string) Env::get('WA_API_URL', 'https://api.getsyncraft.com/v1'),
                (string) Env::get('WA_API_TOKEN', '')
            );
        }

        throw new RuntimeException('Penyedia WhatsApp tidak dikenal: ' . $selected);
    }
}
