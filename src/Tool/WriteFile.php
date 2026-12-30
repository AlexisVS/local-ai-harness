<?php

declare(strict_types=1);

namespace LocalAiHarness\Tool;

use LocalAiHarness\Context\LongText;
use LocalAiHarness\Policy\PathGuard;
use SebastianBergmann\Diff\Differ;
use SebastianBergmann\Diff\Output\StrictUnifiedDiffOutputBuilder;

/** Creates a file, or replaces its whole content. */
final readonly class WriteFile implements Tool
{
    /** The model writes the whole file again: on a long one, it forgets parts. */
    private const int MAX_LINES = 150;

    public function __construct(
        private PathGuard $guard,
    ) {}

    #[\Override]
    public function name(): string
    {
        return 'write_file';
    }

    #[\Override]
    public function description(): string
    {
        return 'Create a file or replace its content. Read an existing file first, and give its full new content.';
    }

    #[\Override]
    public function parameters(): array
    {
        return ['path' => 'Relative file path', 'content' => 'Full content of the file, can be empty'];
    }

    #[\Override]
    public function prepare(array $arguments): Action
    {
        ['path' => $path, 'content' => $content] = $arguments;
        $file = $this->guard->target($path);
        $before = self::read($file);

        if ($before !== null) {
            self::checkThatTheModelSawIt($before, $path);
            // The model often forgets the last line break.
            $content .= str_ends_with($before, "\n") && $content !== '' && !str_ends_with($content, "\n") ? "\n" : '';
        }
        if ($before === $content) {
            throw new ToolFailed("The file already has this content: {$path}");
        }

        return new Action(
            function () use ($path, $content, $file, $before): string {
                // Time has passed while the user was reading: check again.
                if ($this->guard->target($path) !== $file || self::read($file) !== $before) {
                    throw new ToolFailed("The file changed in the meantime, nothing was written: {$path}");
                }

                self::write($file, $content, $path);

                return ($before === null ? 'Created ' : 'Changed ') . $path;
            },
            $before === null ? 'Create this file?' : 'Change this file?',
            $content === '' ? '(empty file)' : self::diff($before ?? '', $content),
        );
    }

    private static function read(string $file): ?string
    {
        clearstatcache();
        if (!file_exists($file)) {
            return null;
        }

        $content = is_readable($file) ? file_get_contents($file) : false;

        return $content === false ? throw new ToolFailed('This file cannot be read.') : $content;
    }

    private static function checkThatTheModelSawIt(string $content, string $path): void
    {
        if (!mb_check_encoding($content, 'UTF-8') || str_contains($content, "\0")) {
            throw new ToolFailed("This is not a text file: {$path}");
        }
        if (substr_count($content, "\n") > self::MAX_LINES || mb_strlen($content, 'UTF-8') > LongText::MAX_CHARACTERS) {
            throw new ToolFailed("This file is too long to be rewritten safely: {$path}");
        }
        // They are altered before the model reads them, so it would write them back wrong.
        if (str_contains($content, '<|') || str_contains($content, '<tool_call>')) {
            throw new ToolFailed("This file contains conversation markers and cannot be rewritten: {$path}");
        }
    }

    private static function write(string $file, string $content, string $path): void
    {
        $folder = dirname($file);
        $ready = is_dir($folder) || mkdir($folder, 0o755, recursive: true);

        if (
            !$ready
            || !is_writable(file_exists($file) ? $file : $folder)
            || file_put_contents($file, $content, LOCK_EX) !== strlen($content)
        ) {
            throw new ToolFailed("The file could not be written: {$path}");
        }
    }

    private static function diff(string $before, string $after): string
    {
        $builder = new StrictUnifiedDiffOutputBuilder(['fromFile' => 'before', 'toFile' => 'after']);

        // The first two lines only repeat these names.
        return implode("\n", array_slice(explode("\n", new Differ($builder)->diff($before, $after)), 2));
    }
}
