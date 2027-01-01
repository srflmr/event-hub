<?php

namespace App\Support;

/**
 * Turns a search word into a pattern for a LIKE condition.
 */
class SearchTerm
{
    /**
     * Get a pattern that matches the word anywhere, with % and _ as plain characters.
     */
    public static function contains(string $search): string
    {
        return '%'.addcslashes($search, '\\%_').'%';
    }
}
