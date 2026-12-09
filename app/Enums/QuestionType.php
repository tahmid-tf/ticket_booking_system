<?php

namespace App\Enums;

enum QuestionType: string
{
    case Text = 'text';
    case Select = 'select';
    case Checkbox = 'checkbox';
    case Phone = 'phone';
    case Email = 'email';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
