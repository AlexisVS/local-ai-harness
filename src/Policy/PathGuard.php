<?php

declare(strict_types=1);

namespace LocalAiHarness\Policy;

/** Turns a path given by the model into a real file of the project, or refuses it. */
final readonly class PathGuard
{
    /** Secrets, and files that other programs obey. ".env*" is handled apart. */
    private const array PROTECTED = ['.git', '.mcp.json', '.claude', '.idea', '.vscode'];

    private string $project;

    public function __construct(string $project)
    {
        $real = realpath($project);
        if ($real === false || !is_dir($real)) {
            throw new \InvalidArgumentException("Not a folder: {$project}");
        }

        $this->project = $real;
    }

    public function resolve(string $path): string
    {
        if ($path === '' || str_contains($path, "\0")) {
            throw new PathRefused('The path is empty or invalid.');
        }

        // First look at the path as written, so that nothing is said about files outside the project.
        $written = $this->normalize(str_starts_with($path, '/') ? $path : "{$this->project}/{$path}");
        $this->check($written, $path);

        // Then follow symbolic links and look at the file it really is.
        $real = realpath($written);
        if ($real === false) {
            throw new PathRefused("File not found: {$path}");
        }
        $this->check($real, $path);

        if (!is_file($real)) {
            throw new PathRefused("Not a file: {$path}");
        }

        return $real;
    }

    private function check(string $absolute, string $path): void
    {
        if ($absolute !== $this->project && !str_starts_with($absolute, rtrim($this->project, '/') . '/')) {
            throw new PathRefused("This path is outside the project: {$path}");
        }

        foreach (explode('/', strtolower(substr($absolute, strlen($this->project)))) as $part) {
            if (in_array($part, self::PROTECTED, strict: true) || str_starts_with($part, '.env')) {
                throw new PathRefused("This file is protected: {$path}");
            }
        }
    }

    private function normalize(string $path): string
    {
        $parts = [];
        foreach (explode('/', $path) as $part) {
            if ($part === '..') {
                array_pop($parts);
                continue;
            }
            if ($part !== '' && $part !== '.') {
                $parts[] = $part;
            }
        }

        return '/' . implode('/', $parts);
    }
}
