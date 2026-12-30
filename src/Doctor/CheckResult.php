<?php

declare(strict_types=1);

namespace LocalAiHarness\Doctor;

final readonly class CheckResult
{
    public function __construct(
        public string $name,
        public bool $ok,
        public string $detail,
    ) {}
}
