<?php

declare(strict_types=1);

namespace LocalAiHarness\Evaluation;

final readonly class Trial
{
    /** @param string $steps what happened, to understand a failure */
    public function __construct(
        public string $request,
        public bool $passed,
        public float $seconds,
        public string $steps,
    ) {}
}
