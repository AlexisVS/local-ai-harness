<?php

declare(strict_types=1);

namespace LocalAiHarness\Sandbox;

final readonly class SandboxResult
{
    public function __construct(
        public ?int $exitCode,
        public string $output,
        public bool $timedOut,
    ) {}
}
