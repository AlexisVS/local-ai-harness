<?php

declare(strict_types=1);

namespace LocalAiHarness\Agent\Event;

use LocalAiHarness\Agent\Event;

final readonly class ToolFinished implements Event
{
    public function __construct(
        public string $tool,
        public string $result,
    ) {}
}
