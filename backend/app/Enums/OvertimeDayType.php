<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum OvertimeDayType: string implements HasLabel
{
    case Workday = 'workday';
    case RestDay = 'rest_day';
    case Holiday = 'holiday';

    public function label(): string
    {
        return match ($this) {
            self::Workday => 'Hari kerja',
            self::RestDay => 'Hari istirahat mingguan',
            self::Holiday => 'Hari libur resmi',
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
