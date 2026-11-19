<?php

namespace App\Enums;

enum NoteVisibility: string
{
    case PRIVATE = 'private';
    case TEAM = 'team';

    public function label(): string
    {
        return match ($this) {
            self::PRIVATE => 'Pribadi',
            self::TEAM => 'Tim',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::PRIVATE => 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300',
            self::TEAM => 'bg-blue-50 text-blue-700 dark:bg-blue-500/10 dark:text-blue-400',
        };
    }
}
