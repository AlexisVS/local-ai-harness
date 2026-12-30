<?php

declare(strict_types=1);

namespace LocalAiHarness\Policy;

/** Decides what the model may do. Anything not listed here is denied. */
final readonly class Policy
{
    public function decide(string $tool): Decision
    {
        return match ($tool) {
            'read_file' => Decision::Allow,
            'run_command' => Decision::Ask,
            default => Decision::Deny,
        };
    }
}
