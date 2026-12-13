<?php

namespace App;

enum TodoCategory: string
{
    case Personal = 'personal';
    case Work = 'work';
    case Important = 'important';
    case Someday = 'someday';

    public function label(): string
    {
        return match ($this) {
            self::Personal => 'Personal',
            self::Work => 'Work',
            self::Important => 'Important',
            self::Someday => 'Someday',
        };
    }
}
