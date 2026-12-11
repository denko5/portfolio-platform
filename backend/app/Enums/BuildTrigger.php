<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum BuildTrigger: string implements HasLabel
{
    case ContentChange = 'content_change';
    case Manual = 'manual';
    case Rollback = 'rollback';

    public function getLabel(): string
    {
        return match ($this) {
            self::ContentChange => 'Content changed',
            self::Manual => 'Published by hand',
            self::Rollback => 'Rollback',
        };
    }
}
