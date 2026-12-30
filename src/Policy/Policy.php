<?php

declare(strict_types=1);

namespace LocalAiHarness\Policy;

use LocalAiHarness\Mcp\McpTool;

/** Decides what the model may do. Anything not listed here is denied. */
final readonly class Policy
{
    public function decide(string $tool): Decision
    {
        if (str_starts_with($tool, McpTool::PREFIX)) {
            return Decision::Ask;
        }

        return match ($tool) {
            'list_files', 'read_file', 'search_context' => Decision::Allow,
            'write_file', 'delete_file', 'run_command', 'web_fetch', 'web_search' => Decision::Ask,
            default => Decision::Deny,
        };
    }
}
