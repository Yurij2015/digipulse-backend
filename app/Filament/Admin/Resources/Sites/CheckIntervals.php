<?php

namespace App\Filament\Admin\Resources\Sites;

class CheckIntervals
{
    /**
     * Check intervals (seconds => label) selectable in the admin panel.
     *
     * @return array<int, string>
     */
    public static function options(): array
    {
        return [
            60 => '1 minute',
            300 => '5 minutes',
            900 => '15 minutes',
            1800 => '30 minutes',
            3600 => '1 hour',
            21600 => '6 hours',
            43200 => '12 hours',
            86400 => '1 day',
        ];
    }

    public static function label(?int $seconds): string
    {
        if ($seconds === null) {
            return '—';
        }

        return self::options()[$seconds] ?? "{$seconds} s";
    }
}
