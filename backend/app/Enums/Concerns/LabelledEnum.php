<?php

namespace App\Enums\Concerns;

/**
 * Label Filament dan daftar pilihan untuk enum yang punya method label().
 */
trait LabelledEnum
{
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
