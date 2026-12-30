<?php

declare(strict_types=1);

namespace LocalAiHarness\Policy;

/** Secrets, and files that other programs obey. The model can neither read nor write them. */
final readonly class ProtectedFiles
{
    private const array NAMES = ['.git', '.mcp.json', '.claude', '.idea', '.vscode'];

    /** @param string $name one part of a path, such as ".git" */
    public static function has(string $name): bool
    {
        $name = strtolower($name);

        return in_array($name, self::NAMES, strict: true) || str_starts_with($name, '.env');
    }

    /** @return \Generator<string> path of each protected file or folder, relative to the given folder */
    public static function in(string $folder, string $prefix = ''): \Generator
    {
        // A folder that we cannot read cannot be read by the commands either.
        $names = is_readable($folder) ? scandir($folder) : false;

        foreach ($names === false ? [] : array_diff($names, ['.', '..']) as $name) {
            $path = "{$folder}/{$name}";

            // A link is not followed: its target is outside the sandbox, or checked under its own name.
            if (is_link($path)) {
                continue;
            }
            if (self::has($name)) {
                yield $prefix . $name;
                continue;
            }
            if (is_dir($path)) {
                yield from self::in($path, "{$prefix}{$name}/");
            }
        }
    }
}
