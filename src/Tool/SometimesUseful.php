<?php

declare(strict_types=1);

namespace LocalAiHarness\Tool;

/** A tool that is not always shown to the model: a small model tries whatever it sees. */
interface SometimesUseful
{
    public function isUseful(): bool;
}
