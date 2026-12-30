<?php

declare(strict_types=1);

namespace LocalAiHarness\Runtime;

/** The programs and models that come with the harness. tools/build-runtime.sh prepares them. */
final readonly class Runtime
{
    public string $folder;

    public function __construct(string $folder = '')
    {
        $this->folder = $folder === '' ? self::find() : $folder;
    }

    /** The program that isolates everything else. */
    public function sandbox(): string
    {
        return "{$this->folder}/bin/bwrap";
    }

    /** In the released file, the application is next to its programs. */
    private static function find(): string
    {
        $application = dirname(__DIR__, 2);
        $parent = dirname($application);

        return is_dir("{$parent}/models") ? $parent : "{$application}/.build/runtime";
    }
}
