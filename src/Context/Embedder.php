<?php

declare(strict_types=1);

namespace LocalAiHarness\Context;

use LocalAiHarness\Engine\EngineFailed;

/** Turns texts into vectors: two texts about the same thing give close vectors, even in different languages. */
interface Embedder
{
    /**
     * @param list<string> $texts
     *
     * @return list<list<float>> one vector per text, in the same order
     *
     * @throws EngineFailed
     */
    public function embed(array $texts): array;
}
