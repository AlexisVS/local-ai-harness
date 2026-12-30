<?php

declare(strict_types=1);

namespace LocalAiHarness\Tests;

use LocalAiHarness\Engine\EngineRunner;

/** Pretends to be the engine, and records what is asked. */
final class FakeEngineRunner implements EngineRunner
{
    /** @var list<string> */
    public array $done = [];

    public function __construct(
        private bool $ready = true,
    ) {}

    #[\Override]
    public function isReady(): bool
    {
        return $this->ready;
    }

    #[\Override]
    public function start(): void
    {
        $this->done[] = 'start';
        $this->ready = true;
    }

    #[\Override]
    public function stop(): void
    {
        $this->done[] = 'stop';
        $this->ready = false;
    }
}
