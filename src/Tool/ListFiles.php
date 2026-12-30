<?php

declare(strict_types=1);

namespace LocalAiHarness\Tool;

use LocalAiHarness\Policy\PathGuard;
use LocalAiHarness\Policy\ProtectedFiles;

final readonly class ListFiles implements Tool
{
    private const int MAX_FILES = 200;

    /** Thousands of files that nobody wants to read. They are shown, but not opened. */
    private const array LIBRARIES = ['vendor', 'node_modules'];

    public function __construct(
        private PathGuard $guard,
    ) {}

    #[\Override]
    public function name(): string
    {
        return 'list_files';
    }

    #[\Override]
    public function description(): string
    {
        return 'List the files of a folder and its subfolders.';
    }

    #[\Override]
    public function parameters(): array
    {
        return ['path' => 'Relative folder path, "." for the whole project'];
    }

    #[\Override]
    public function prepare(array $arguments): Action
    {
        $folder = $this->guard->folder($arguments['path']);

        return new Action(function () use ($folder): string {
            $found = $this->list($folder);
            $hidden = count($found) - self::MAX_FILES;

            return match (true) {
                $found === [] => '[this folder is empty]',
                $hidden > 0 => implode("\n", array_slice($found, 0, self::MAX_FILES)) . "\n[and {$hidden} more]",
                default => implode("\n", $found),
            };
        });
    }

    /**
     * Level by level, so that a cut list still shows the main files.
     *
     * @return list<string>
     */
    private function list(string $folder): array
    {
        $found = [];
        $folders = [$folder];

        while ($folders !== []) {
            $current = array_shift($folders);
            $names = is_readable($current) ? scandir($current) : false;

            foreach ($names === false ? [] : array_diff($names, ['.', '..']) as $name) {
                if (ProtectedFiles::has($name)) {
                    continue;
                }

                $path = "{$current}/{$name}";
                $isFolder = is_dir($path) && !is_link($path);
                $found[] = substr($path, strlen(rtrim($this->guard->project, '/')) + 1) . ($isFolder ? '/' : '');
                if ($isFolder && !in_array($name, self::LIBRARIES, strict: true)) {
                    $folders[] = $path;
                }
            }
        }

        return $found;
    }
}
