<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Support;

/**
 * Makes outside text safe to echo in an exception message: one line of valid UTF-8, at most 200 characters.
 *
 * @internal
 */
final class ErrorText
{
    public const int LIMIT = 200;

    private function __construct()
    {
    }

    /**
     * Turns every run of spaces and control characters (C0, DEL, C1) into one space, replaces invalid
     * UTF-8 with U+FFFD, trims, and cuts the text at 200 characters.
     */
    public static function clean(string $text): string
    {
        // Matched byte by byte, so invalid UTF-8 cannot defeat it; \xC2 is always a lead byte.
        $text = preg_replace('/(?:[\x00-\x20\x7f]|\xc2[\x80-\x9f])+/', ' ', $text) ?? '';
        preg_match('/^.{0,' . self::LIMIT . '}/su', self::validUtf8($text), $kept);
        return trim($kept[0] ?? '');
    }

    private static function validUtf8(string $text): string
    {
        if (preg_match('//u', $text) === 1) {
            return $text;
        }
        // json_encode() substitutes U+FFFD for each invalid byte without needing mbstring.
        $decoded = json_decode(json_encode($text, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR), false, 512, JSON_THROW_ON_ERROR);
        return is_string($decoded) ? $decoded : '';
    }
}
