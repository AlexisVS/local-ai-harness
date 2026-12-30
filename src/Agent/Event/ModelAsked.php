<?php

declare(strict_types=1);

namespace LocalAiHarness\Agent\Event;

use LocalAiHarness\Agent\Event;

/** The model is working on its next reply, which can take several seconds. */
final readonly class ModelAsked implements Event {}
