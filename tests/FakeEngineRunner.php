<?php

declare(strict_types=1);

namespace LocalAiHarness\Tests;

use LocalAiHarness\Engine\EngineRunner;

/** Pretends to be the engine container, and records what is asked. */
final class FakeEngineRunner implements EngineRunner
{
    /** @var list<string> */
    public array $done = [];

    public function __construct(
        private bool $ready = true,
        private readonly bool $downloaded = true,
    ) {}

    #[\Override]
    public function isReady(): bool
    {
        return $this->ready;
    }

    #[\Override]
    public function isDownloaded(): bool
    {
        return $this->downloaded;
    }

    #[\Override]
    public function description(): string
    {
        return 'the fake model';
    }

    #[\Override]
    public function start(\Closure $progress): void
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
