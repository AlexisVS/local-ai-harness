<?php

declare(strict_types=1);

namespace LocalAiHarness\Agent\Event;

use LocalAiHarness\Agent\Event;

final readonly class ToolProposed implements Event
{
    public function __construct(
        public string $tool,
        /** @var array<string, string> */
        public array $arguments,
    ) {}
}
