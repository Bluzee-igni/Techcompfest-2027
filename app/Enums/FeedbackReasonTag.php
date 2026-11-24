<?php

namespace App\Enums;

enum FeedbackReasonTag: string
{
    case Heat = 'heat';
    case Texture = 'texture';
    case Friction = 'friction';
    case Activity = 'activity';
    case Other = 'other';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
