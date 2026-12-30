<?php

declare(strict_types=1);

use LocalAiHarness\Policy\Decision;
use LocalAiHarness\Policy\Policy;

it('allows reading, and denies every tool it does not know', function (string $tool, Decision $expected): void {
    expect(new Policy()->decide($tool))->toBe($expected);
})->with([
    ['read_file',  Decision::Allow],
    ['write_file', Decision::Deny],
    ['anything',   Decision::Deny],
]);
