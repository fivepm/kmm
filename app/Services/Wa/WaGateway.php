<?php

declare(strict_types=1);

namespace App\Services\Wa;

interface WaGateway
{
    public function name(): string;

    public function send(string $nomor, string $pesan): WaSendResult;
}
