<?php

declare(strict_types=1);

namespace LocalAiHarness\Context;

/** Cuts a text into passages, small enough for the embedding model (512 tokens) and for the context. */
final readonly class Chunker
{
    public const int MAX_CHARACTERS = 700;

    /** @return list<string> */
    public static function split(string $text): array
    {
        $chunks = [];
        $title = '';
        $current = '';
        foreach (self::pieces($text, ["\n\n", "\n", ' ']) as $piece) {
            $isTitle = preg_match('/^#{1,6} .{1,150}$/u', $piece) === 1;
            $onlyTitles = $current === $title;
            if (!$onlyTitles && ($isTitle || mb_strlen("{$current}\n{$piece}", 'UTF-8') > self::MAX_CHARACTERS)) {
                $chunks[] = $current;
                // The rest of a long part keeps its title: a passage must be understood alone.
                $current = $isTitle || mb_strlen("{$title}\n{$piece}", 'UTF-8') > self::MAX_CHARACTERS ? '' : $title;
            }
            $current .= $current === '' ? $piece : "\n{$piece}";
            if ($isTitle) {
                $title = $current;
            }
        }

        return $current === '' ? $chunks : [...$chunks, $current];
    }

    /**
     * Paragraphs. The long ones are cut between lines, then between words, then anywhere.
     *
     * @param list<string> $separators
     *
     * @return list<string>
     */
    private static function pieces(string $text, array $separators): array
    {
        $separator = array_shift($separators);
        if ($separator === null || $separator === '') {
            return mb_str_split($text, self::MAX_CHARACTERS, 'UTF-8');
        }

        $pieces = [];
        foreach (explode($separator, $text) as $piece) {
            $piece = rtrim($piece);
            if (trim($piece) === '') {
                continue;
            }
            if (mb_strlen($piece, 'UTF-8') > self::MAX_CHARACTERS) {
                $pieces = [...$pieces, ...self::pieces($piece, $separators)];
                continue;
            }

            // Words go back together on the same line.
            $last = array_key_last($pieces);
            if (
                $separator === ' '
                && $last !== null
                && mb_strlen("{$pieces[$last]} {$piece}", 'UTF-8') <= self::MAX_CHARACTERS
            ) {
                $pieces[$last] .= " {$piece}";
                continue;
            }
            $pieces[] = trim($piece, "\n");
        }

        return array_values($pieces);
    }
}
