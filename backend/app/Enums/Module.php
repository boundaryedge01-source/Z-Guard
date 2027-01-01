<?php

namespace App\Enums;

use App\Models\Tenant;

/**
 * Modul opsional per perusahaan. Absensi, patroli, laporan pos, izin/cuti, lembur, dan koreksi absensi selalu aktif.
 */
enum Module: string
{
    case Payroll = 'payroll';
    case Finance = 'finance';
    case Assets = 'assets';
    case Resignation = 'resignation';

    public function label(): string
    {
        return match ($this) {
            self::Payroll => 'Penggajian (gaji, slip, kasbon)',
            self::Finance => 'Keuangan (bagan akun, jurnal, laporan keuangan)',
            self::Assets => 'Aset & pengeluaran (pengajuan pengeluaran, daftar aset, anggaran)',
            self::Resignation => 'Resign',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }

    /**
     * Apakah modul aktif di perusahaan yang sedang dibuka. Di luar konteks perusahaan (konsol pusat) dianggap aktif.
     */
    public function enabled(): bool
    {
        $tenant = tenant();

        return ! $tenant instanceof Tenant || $tenant->hasModule($this);
    }

    /**
     * @return list<string>
     */
    public static function enabledValues(): array
    {
        return array_values(array_map(
            fn (self $module): string => $module->value,
            array_filter(self::cases(), fn (self $module): bool => $module->enabled()),
        ));
    }
}
