<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum PatrolRoundStatus: string implements HasColor, HasLabel
{
    case Waiting = 'menunggu';
    case Running = 'berjalan';
    case Done = 'selesai';
    case Partial = 'sebagian';
    case Missed = 'terlewat';

    public function label(): string
    {
        return match ($this) {
            self::Waiting => 'Belum mulai',
            self::Running => 'Berjalan',
            self::Done => 'Selesai',
            self::Partial => 'Sebagian',
            self::Missed => 'Terlewat',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Waiting => 'gray',
            self::Running => 'info',
            self::Done => 'success',
            self::Partial => 'warning',
            self::Missed => 'danger',
        };
    }

    public function isClosed(): bool
    {
        return in_array($this, [self::Done, self::Partial, self::Missed], true);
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
