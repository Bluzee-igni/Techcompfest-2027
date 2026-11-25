<?php

namespace App\Enums;

enum MaterialMatchStatus: string
{
    case Compatible = 'compatible';
    case Partial = 'partial';
    case AvoidRecommended = 'avoid_recommended';
    case InsufficientData = 'insufficient_data';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
