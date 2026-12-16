<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * Helper cakupan tunggal:
 * - role tingkat desa (kelompok_id NULL): semua kelompok (null)
 * - role tingkat kelompok: hanya kelompok_id milik pengguna
 * - peserta: tidak memakai cakupan kelompok; data sendiri lewat ownPesertaId()
 */
final class Scope
{
    /** @param array<string, mixed>|null $principal */
    private function __construct(private ?array $principal)
    {
    }

    /** @param array<string, mixed>|null $principal */
    public static function for(?array $principal): self
    {
        return new self($principal);
    }

    /**
     * @return array<int, int>|null null berarti seluruh kelompok (tingkat desa)
     */
    public function kelompokIds(): ?array
    {
        if ($this->principal === null) {
            return [];
        }

        if (($this->principal['type'] ?? '') !== 'user') {
            return [];
        }

        $kelompokId = $this->principal['kelompok_id'] ?? null;

        if ($kelompokId === null) {
            return null;
        }

        return [(int) $kelompokId];
    }

    public function isDesa(): bool
    {
        return $this->kelompokIds() === null;
    }

    public function isKelompokScoped(): bool
    {
        $ids = $this->kelompokIds();

        return is_array($ids) && count($ids) > 0;
    }

    public function kelompokId(): ?int
    {
        $ids = $this->kelompokIds();

        return is_array($ids) && count($ids) === 1 ? $ids[0] : null;
    }

    /**
     * @return array{0: string, 1: array<int, int>} fragmen SQL dan parameter binding
     */
    public function constrain(string $column): array
    {
        $ids = $this->kelompokIds();

        if ($ids === null) {
            return ['1=1', []];
        }

        if ($ids === []) {
            return ['1=0', []];
        }

        $placeholders = implode(', ', array_fill(0, count($ids), '?'));
        return [$column . ' IN (' . $placeholders . ')', $ids];
    }

    public function allowsKelompok(int $kelompokId): bool
    {
        $ids = $this->kelompokIds();

        return $ids === null || in_array($kelompokId, $ids, true);
    }

    public function assertKelompok(int $kelompokId): void
    {
        if (!$this->allowsKelompok($kelompokId)) {
            throw new AccessDeniedException('Akses ke data kelompok ini ditolak.');
        }
    }

    public function ownPesertaId(): ?int
    {
        if ($this->principal === null || ($this->principal['type'] ?? '') !== 'peserta') {
            return null;
        }

        return (int) ($this->principal['id'] ?? 0);
    }

    /**
     * Contoh pemakaian aman untuk query daftar ber-cakupan kelompok.
     *
     * @param array<int, mixed> $params
     * @return array{0: array<int, array<string, mixed>>, 1: array<int, mixed>}
     */
    public static function queryKelompok(string $table, string $kolomKelompok, self $scope, array $extraWhere = [], array $params = []): array
    {
        [$where, $scopeParams] = $scope->constrain($kolomKelompok);
        $clauses = [$where];
        foreach ($extraWhere as $clause) {
            $clauses[] = $clause;
        }

        $sql = 'SELECT * FROM ' . $table . ' WHERE ' . implode(' AND ', $clauses);
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute(array_merge($scopeParams, $params));

        return [$stmt->fetchAll(), array_merge($scopeParams, $params)];
    }
}
