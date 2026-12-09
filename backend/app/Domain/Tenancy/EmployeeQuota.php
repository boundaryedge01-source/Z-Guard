<?php

namespace App\Domain\Tenancy;

use App\Models\Employee;
use App\Models\Tenant;
use RuntimeException;

/**
 * Batas jumlah pegawai sesuai paket sewa tenant (kolom max_employees; kosong = tanpa batas).
 */
class EmployeeQuota
{
    public function limit(): ?int
    {
        $tenant = tenant();

        return $tenant instanceof Tenant ? $tenant->max_employees : null;
    }

    public function used(): int
    {
        return Employee::query()->count();
    }

    public function isFull(): bool
    {
        $limit = $this->limit();

        return $limit !== null && $this->used() >= $limit;
    }

    public function message(): string
    {
        return "Kuota pegawai paket Anda penuh (maksimal {$this->limit()} pegawai). Hubungi penyedia layanan untuk menambah kuota.";
    }

    /**
     * @throws RuntimeException
     */
    public function ensureAvailable(): void
    {
        if ($this->isFull()) {
            throw new RuntimeException($this->message());
        }
    }
}
