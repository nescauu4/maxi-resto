<?php

namespace App\Support;

use App\Models\Category;

/**
 * Picks the icon and colour family for a catalogue category in the POS design: meals, drinks, desserts and
 * sold-by-weight. Only appearance: the name is matched by keyword, otherwise the id spreads them.
 */
final class CategoryStyle
{
    private const KINDS = ['meal', 'drink', 'dessert', 'weight'];

    private const ICONS = ['meal' => 'Utensils', 'drink' => 'CupSoda', 'dessert' => 'CakeSlice', 'weight' => 'Scale'];

    private const KEYWORDS = [
        'drink' => ['bebida', 'sumo', 'refriger', 'cerveja', 'vinho', 'água', 'agua', 'café', 'cafe', 'cocktail'],
        'dessert' => ['sobremesa', 'doce', 'bolo', 'gelado', 'fruta'],
        'weight' => ['peso', 'kg', 'granel'],
        'meal' => ['refeiç', 'refeic', 'prato', 'comida', 'grelh', 'entrada', 'petisco', 'lanche'],
    ];

    public static function icon(?Category $category): string
    {
        return self::ICONS[self::of($category)];
    }

    /** Colour family of the design (.hue0 to .hue3 in theme.css). */
    public static function hue(?Category $category): int
    {
        return (int) array_search(self::of($category), self::KINDS, true);
    }

    public static function of(?Category $category): string
    {
        if ($category === null) {
            return 'meal';
        }
        $name = mb_strtolower($category->name);
        foreach (self::KEYWORDS as $kind => $words) {
            foreach ($words as $word) {
                if (str_contains($name, $word)) {
                    return $kind;
                }
            }
        }

        return self::KINDS[$category->id % count(self::KINDS)];
    }
}
