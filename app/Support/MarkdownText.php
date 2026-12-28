<?php

namespace App\Support;

/**
 * User text goes into Markdown emails; escaping stops it from turning into links or formatting.
 */
final class MarkdownText
{
    /**
     * Put a backslash before the ASCII punctuation characters CommonMark lets you escape.
     *
     * "<" and ">" are left out: the mail template HTML-escapes each line before
     * Markdown runs, so they arrive as entities that cannot form a tag or an
     * autolink, and a backslash would show up as a literal "&lt;".
     */
    public static function escape(string $text): string
    {
        return preg_replace('/([\\\\`*_{}\[\]()#+\-.!|~])/', '\\\\$1', $text);
    }

    /**
     * Remove the backslashes that escape() added, for the plain text version of an email.
     */
    public static function unescape(string $text): string
    {
        return preg_replace('/\\\\([\\\\`*_{}\[\]()#+\-.!|~])/', '$1', $text);
    }
}
