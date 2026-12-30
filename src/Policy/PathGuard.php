<?php

declare(strict_types=1);

namespace LocalAiHarness\Policy;

/** Turns a path given by the model into a real file of the project, or refuses it. */
final readonly class PathGuard
{
    public string $project;

    public function __construct(string $project)
    {
        $real = realpath($project);
        if ($real === false || !is_dir($real)) {
            throw new \InvalidArgumentException("Not a folder: {$project}");
        }

        $this->project = $real;
    }

    /** A file that exists, after following links. */
    public function resolve(string $path): string
    {
        $real = $this->real($path);
        if (!is_file($real)) {
            throw new PathRefused("Not a file: {$path} (list_files shows the names)");
        }

        return $real;
    }

    /** A folder that exists, after following links. */
    public function folder(string $path): string
    {
        $real = $this->real($path);
        if (!is_dir($real)) {
            throw new PathRefused("Not a folder: {$path}");
        }

        return $real;
    }

    /** A file reached without any link: deleting "a link to a file" would be ambiguous. */
    public function fileWithoutLink(string $path): string
    {
        $file = $this->resolve($path);
        if ($file !== $this->written($path)) {
            throw new PathRefused("This path goes through a link: {$path}");
        }

        return $file;
    }

    /** A file to write, which may not exist yet. */
    public function target(string $path): string
    {
        $written = $this->written($path);
        if (file_exists($written)) {
            return $this->resolve($path);
        }

        // Go up to the first thing that exists: a link there could lead outside the project.
        $parent = $written;
        while (!file_exists($parent)) {
            if (is_link($parent)) {
                throw new PathRefused("This path goes through a broken link: {$path}");
            }
            $parent = dirname($parent);
        }

        $real = (string) realpath($parent);
        $this->check($real, $path);
        if (!is_dir($real)) {
            throw new PathRefused("Not a folder: {$path}");
        }

        return rtrim($real, '/') . substr($written, strlen(rtrim($parent, '/')));
    }

    /** First look at the path as written, so that nothing is said about files outside the project. */
    private function written(string $path): string
    {
        if ($path === '' || str_contains($path, "\0")) {
            throw new PathRefused('The path is empty or invalid.');
        }

        clearstatcache(true);
        $written = $this->normalize(str_starts_with($path, '/') ? $path : "{$this->project}/{$path}");
        $this->check($written, $path);

        return $written;
    }

    /** Then follow symbolic links and look at what it really is. */
    private function real(string $path): string
    {
        $real = realpath($this->written($path));
        if ($real === false) {
            throw new PathRefused("File not found: {$path} (list_files shows the names)");
        }
        $this->check($real, $path);

        return $real;
    }

    private function check(string $absolute, string $path): void
    {
        if ($absolute !== $this->project && !str_starts_with($absolute, rtrim($this->project, '/') . '/')) {
            throw new PathRefused("This path is outside the project: {$path}");
        }

        foreach (explode('/', substr($absolute, strlen($this->project))) as $part) {
            if (ProtectedFiles::has($part)) {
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
