<?php

declare(strict_types=1);

namespace LocalAiHarness\Sandbox;

final readonly class SandboxResult
{
    /** @param list<string> $changes what the command changed in the copy, such as "created a.txt" */
    public function __construct(
        public ?int $exitCode,
        public string $output,
        public bool $timedOut,
        public array $changes = [],
    ) {}
}
