<?php

namespace App\Enums;

enum FeedbackComfortStatus: string
{
    case Comfortable = 'comfortable';
    case Uncomfortable = 'uncomfortable';
    case NotWorn = 'not_worn';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
