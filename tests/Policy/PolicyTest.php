<?php

declare(strict_types=1);

use LocalAiHarness\Policy\Decision;
use LocalAiHarness\Policy\Policy;

it('allows reading, asks before anything else, and denies every tool it does not know', function (
    string $tool,
    Decision $expected,
): void {
    expect(new Policy()->decide($tool))->toBe($expected);
})->with([
    ['read_file',      Decision::Allow],
    ['run_command',    Decision::Ask],
    ['list_files',     Decision::Allow],
    ['write_file',     Decision::Ask],
    ['delete_file',    Decision::Ask],
    ['search_context', Decision::Allow],
    ['web_fetch',      Decision::Ask],
    ['web_search',     Decision::Ask],
    ['mcp__demo__sum', Decision::Ask],
    ['mcp_demo',       Decision::Deny],
    ['anything',       Decision::Deny],
]);
