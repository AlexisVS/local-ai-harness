<?php

declare(strict_types=1);

namespace LocalAiHarness\Tool;

use LocalAiHarness\Context\LongText;
use LocalAiHarness\Policy\PathGuard;

final readonly class ReadFile implements Tool
{
    public function __construct(
        private PathGuard $guard,
        private LongText $longText = new LongText(),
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

        return new Action(fn(): string => $this->read($file, $path));
    }

    private function read(string $file, string $path): string
    {
        // A UTF-8 character takes 4 bytes at most, so this is always enough.
        $maxBytes = (LongText::MAX_KEPT + 1) * 4;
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

        return $this->longText->shorten($text, $path, endMatters: false);
    }
}
