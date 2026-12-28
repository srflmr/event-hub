<?php

use App\Support\MarkdownText;

it('escapes a Markdown link', function () {
    expect(MarkdownText::escape('[Klik](https://x.test)'))->toBe('\[Klik\]\(https://x\.test\)');
});

it('escapes Markdown emphasis', function () {
    expect(MarkdownText::escape('**tebal**'))->toBe('\*\*tebal\*\*');
});

it('leaves plain text unchanged', function () {
    expect(MarkdownText::escape('Seminar Karier Digital 2026'))->toBe('Seminar Karier Digital 2026');
});

it('escapes the Markdown punctuation characters', function () {
    expect(MarkdownText::escape('\\`*_{}[]()#+-.!|~'))->toBe('\\\\\`\*\_\{\}\[\]\(\)\#\+\-\.\!\|\~');
});

it('leaves angle brackets to the HTML escaping of the mail template', function () {
    expect(MarkdownText::escape('A < B > C'))->toBe('A < B > C');
});

it('gives back the original text', function (string $text) {
    expect(MarkdownText::unescape(MarkdownText::escape($text)))->toBe($text);
})->with([
    '[Klik](https://x.test)',
    '\\`*_{}[]()#+-.!|~',
    'C:\temp\\\\[x]',
    'A < B > C & D',
    'Seminar Karier 2026',
]);
