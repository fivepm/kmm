<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * Galat validasi yang dapat ditampilkan ke pengguna.
 * Berisi peta nama field => pesan agar formulir bisa menandai input yang salah.
 */
final class ValidasiException extends RuntimeException
{
    /** @param array<string, string> $errors */
    public function __construct(private array $errors, ?string $message = null)
    {
        $first = $errors === [] ? null : reset($errors);
        parent::__construct($message ?? (is_string($first) ? $first : 'Data tidak valid.'));
    }

    public static function satu(string $pesan, string $field = '_umum'): self
    {
        return new self([$field => $pesan], $pesan);
    }

    /** @return array<string, string> */
    public function errors(): array
    {
        return $this->errors;
    }
}
