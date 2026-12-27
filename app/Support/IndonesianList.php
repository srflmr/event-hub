<?php

namespace App\Support;

/**
 * Joins names into one Indonesian phrase.
 */
final class IndonesianList
{
    /**
     * Join the items as "A", "A dan B" or "A, B, dan C".
     *
     * @param  iterable<string>  $items
     */
    public static function join(iterable $items): string
    {
        $items = collect($items);

        return $items->count() > 2
            ? $items->join(', ', ', dan ')
            : $items->join(' dan ');
    }
}
