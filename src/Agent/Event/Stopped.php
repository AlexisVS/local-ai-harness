<?php

declare(strict_types=1);

namespace LocalAiHarness\Agent\Event;

use LocalAiHarness\Agent\Event;

/** The loop was stopped before the model finished. */
final readonly class Stopped implements Event
{
    public function __construct(
        public string $reason,
    ) {}
}
