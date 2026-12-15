<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Tahapan periode gaji: draf → dihitung → menunggu persetujuan → disetujui → dirilis ke pegawai → dikunci.
 */
enum PayrollPeriodStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case Calculated = 'calculated';
    case Pending = 'pending';
    case Approved = 'approved';
    case Released = 'released';
    case Locked = 'locked';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draf',
            self::Calculated => 'Sudah dihitung',
            self::Pending => 'Menunggu persetujuan',
            self::Approved => 'Disetujui',
            self::Released => 'Dirilis ke pegawai',
            self::Locked => 'Dikunci',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Calculated => 'info',
            self::Pending => 'warning',
            self::Approved, self::Released => 'success',
            self::Locked => 'primary',
        };
    }

    public function getLabel(): string
    {
        return $this->label();
    }

    public function getColor(): string
    {
        return $this->color();
    }

    /**
     * Gaji masih boleh dihitung ulang dan disesuaikan.
     */
    public function isEditable(): bool
    {
        return in_array($this, [self::Draft, self::Calculated], true);
    }

    /**
     * Data kehadiran, cuti, dan lembur pada periode ini tidak boleh berubah lagi.
     */
    public function freezesAttendance(): bool
    {
        return in_array($this, [self::Approved, self::Released, self::Locked], true);
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return array_combine(
            array_column(self::cases(), 'value'),
            array_map(fn (self $case): string => $case->label(), self::cases()),
        );
    }
}
