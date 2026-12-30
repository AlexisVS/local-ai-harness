<?php

declare(strict_types=1);

namespace LocalAiHarness\Policy;

/** Decides what the model may do. Anything not listed here is denied. */
final readonly class Policy
{
    public function decide(string $tool): Decision
    {
        return match ($tool) {
            'list_files', 'read_file' => Decision::Allow,
            'write_file', 'delete_file', 'run_command' => Decision::Ask,
            default => Decision::Deny,
        };
    }
}
