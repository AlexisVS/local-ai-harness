<?php

declare(strict_types=1);

namespace LocalAiHarness\Context;

use LocalAiHarness\Tool\ToolFailed;

/** Shortens a text for the model. With the context mode, the whole text can still be searched. */
final readonly class LongText
{
    /** Reading is the slow part on a processor: about 100 tokens per second. */
    public const int MAX_CHARACTERS = 4000;

    /** Beyond this, the rest is lost even with the context mode. */
    public const int MAX_KEPT = 200_000;

    public function __construct(
        private ?ContextStore $store = null,
    ) {}

    /** @param bool $endMatters true for a command, whose errors come last */
    public function shorten(string $text, string $source, bool $endMatters = true): string
    {
        $length = mb_strlen($text, 'UTF-8');
        if ($length <= self::MAX_CHARACTERS) {
            return $text;
        }

        $size = self::MAX_CHARACTERS;
        $note = '[cut here: it is too long]';
        if ($this->store !== null) {
            try {
                $this->store->add($source, $text);
                // A small model often answers from the start of the text, without searching in the rest.
                $passages = $this->store->relevant($source);
                $size = intdiv($size, $passages === [] ? 2 : 4);
                $note = "[cut here: {$length} characters in all. Use search_context to find something in the rest]";
                if ($passages !== []) {
                    $found = implode("\n...\n", array_column($passages, 'text'));
                    $note .= "\n[passages of {$source} about the request:]\n{$found}\n[end of the passages]";
                }
            } catch (ToolFailed) {
                // The start and the end are still better than nothing.
                $note = '[cut here: it is too long, and it could not be indexed]';
            }
        }

        $end = $endMatters ? intdiv($size * 3, 4) : 0;

        return (
            mb_substr($text, 0, $size - $end, 'UTF-8')
            . "\n{$note}"
            . ($end > 0 ? "\n" . mb_substr($text, -$end, encoding: 'UTF-8') : '')
        );
    }
}
