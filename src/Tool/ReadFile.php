<?php

declare(strict_types=1);

namespace LocalAiHarness\Tool;

use LocalAiHarness\Policy\PathGuard;

final readonly class ReadFile implements Tool
{
    /** Reading is the slow part on a processor: about 100 tokens per second. */
    public const int MAX_CHARACTERS = 4000;

    public function __construct(
        private PathGuard $guard,
    ) {}

    #[\Override]
    public function name(): string
    {
        return 'read_file';
    }

    #[\Override]
    public function description(): string
    {
        return 'Read a text file.';
    }

    #[\Override]
    public function parameters(): array
    {
        return ['path' => 'Relative file path'];
    }

    #[\Override]
    public function prepare(array $arguments): Action
    {
        $path = $arguments['path'];
        $file = $this->guard->resolve($path);

        return new Action(static fn(): string => self::read($file, $path));
    }

    private static function read(string $file, string $path): string
    {
        // A UTF-8 character takes 4 bytes at most, so this is always enough.
        $maxBytes = (self::MAX_CHARACTERS + 1) * 4;
        if (!is_readable($file)) {
            throw new ToolFailed("Cannot read this file: {$path}");
        }
        $bytes = (string) file_get_contents($file, length: $maxBytes);

        // The last character may have been cut in half.
        $text = strlen($bytes) === $maxBytes ? mb_strcut($bytes, 0, $maxBytes - 3, 'UTF-8') : $bytes;
        if (!mb_check_encoding($text, 'UTF-8') || str_contains($text, "\0")) {
            throw new ToolFailed("This is not a text file: {$path}");
        }

        if ($text === '') {
            return '[this file is empty]';
        }

        return mb_strlen($text, 'UTF-8') > self::MAX_CHARACTERS
            ? mb_substr($text, 0, self::MAX_CHARACTERS, 'UTF-8') . "\n[file cut here: it is too long to be read whole]"
            : $text;
    }
}
