<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ApproverType: string implements HasLabel
{
    /** Atasan langsung pegawai (kolom supervisor pada data pegawai). */
    case Supervisor = 'supervisor';
    /** Siapa pun yang menjabat posisi tertentu, opsional hanya di divisi yang sama. */
    case Position = 'position';
    /** Akun dengan role tertentu, misalnya Admin HR. */
    case Role = 'role';
    /** Akun tertentu. */
    case User = 'user';

    public function label(): string
    {
        return match ($this) {
            self::Supervisor => 'Atasan langsung',
            self::Position => 'Jabatan',
            self::Role => 'Role akun',
            self::User => 'Akun tertentu',
        };
    }

    public function getLabel(): string
    {
        return $this->label();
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
}
