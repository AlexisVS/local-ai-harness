<?php

declare(strict_types=1);

namespace LocalAiHarness\Tool;

use LocalAiHarness\Policy\PathGuard;

/** Deletes one file, never a folder. It goes to a trash folder outside the project. */
final readonly class DeleteFile implements Tool
{
    public function __construct(
        private PathGuard $guard,
        private string $trash,
    ) {}

    #[\Override]
    public function name(): string
    {
        return 'delete_file';
    }

    #[\Override]
    public function description(): string
    {
        return 'Delete one file.';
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
        $file = $this->guard->fileWithoutLink($path);

        return new Action(
            function () use ($path, $file): string {
                if ($this->guard->fileWithoutLink($path) !== $file) {
                    throw new ToolFailed("The file changed in the meantime, nothing was deleted: {$path}");
                }
                if (!is_dir($this->trash) && !mkdir($this->trash, 0o700, recursive: true)) {
                    throw new ToolFailed('The trash folder could not be created, nothing was deleted.');
                }

                $kept = sprintf(
                    '%s/%s-%s-%s',
                    $this->trash,
                    date('Ymd-His'),
                    bin2hex(random_bytes(3)),
                    basename($file),
                );
                if (!is_writable(dirname($file)) || !rename($file, $kept)) {
                    throw new ToolFailed("The file could not be deleted: {$path}");
                }

                return "Deleted {$path}";
            },
            'Delete this file?',
            "It will be moved to {$this->trash}",
        );
    }
}
