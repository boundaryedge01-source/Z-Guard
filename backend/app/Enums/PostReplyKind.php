<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Balasan laporan: perintah atasan, tindak lanjut petugas, atau tanggapan biasa.
 */
enum PostReplyKind: string implements HasColor, HasLabel
{
    case Command = 'command';
    case FollowUp = 'follow_up';
    case Comment = 'comment';

    public function label(): string
    {
        return match ($this) {
            self::Command => 'Perintah',
            self::FollowUp => 'Tindak lanjut',
            self::Comment => 'Tanggapan',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Command => 'danger',
            self::FollowUp => 'info',
            self::Comment => 'gray',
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
