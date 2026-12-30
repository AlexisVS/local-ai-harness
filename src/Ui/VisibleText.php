<?php

declare(strict_types=1);

namespace LocalAiHarness\Ui;

/** Shows hidden characters, which could make a dangerous text look harmless in the terminal. */
final readonly class VisibleText
{
    public static function of(string $text): string
    {
        // Control and format characters, except new lines, tabs and the joiner used by emojis.
        return (string) preg_replace_callback(
            '/(?![\n\t\x{200D}])[\p{Cc}\p{Cf}]/u',
            static function (array $match): string {
                $code = (int) mb_ord($match[0], 'UTF-8');

                return $code < 256 ? sprintf('\x%02X', $code) : sprintf('\u{%04X}', $code);
            },
            mb_scrub($text, 'UTF-8'),
        );
    }
}
