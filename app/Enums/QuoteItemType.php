<?php

namespace App\Enums;

/**
 * Line-item categories in a quotation (F5).
 */
enum QuoteItemType: string
{
    case Labour = 'labour';
    case Materials = 'materials';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Labour => 'Labour',
            self::Materials => 'Materials',
            self::Other => 'Other charges',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Labour => 'bg-teal-100 text-teal-800',
            self::Materials => 'bg-sky-100 text-sky-800',
            self::Other => 'bg-stone-100 text-stone-700',
        };
    }
}
