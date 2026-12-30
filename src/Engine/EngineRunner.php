<?php

declare(strict_types=1);

namespace LocalAiHarness\Engine;

/** Starts and stops the engine. Engine is the one that talks to it. */
interface EngineRunner
{
    public function isReady(): bool;

    /**
     * Returns when the engine is ready.
     *
     * @throws EngineFailed
     */
    public function start(): void;

    public function stop(): void;
}
