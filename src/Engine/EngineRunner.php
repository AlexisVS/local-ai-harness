<?php

declare(strict_types=1);

namespace LocalAiHarness\Engine;

/** Starts and stops the engine. Engine is the one that talks to it. */
interface EngineRunner
{
    public function isReady(): bool;

    public function isDownloaded(): bool;

    /** What has to be downloaded the first time, and its size. */
    public function description(): string;

    /**
     * Returns when the engine is ready.
     *
     * @param \Closure(string): void $progress
     *
     * @throws EngineFailed
     */
    public function start(\Closure $progress): void;

    public function stop(): void;
}
