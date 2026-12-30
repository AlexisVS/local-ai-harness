<?php

declare(strict_types=1);

namespace LocalAiHarness\Tests;

use LocalAiHarness\Context\Embedder;

/** Stands for the model that turns texts into vectors: here, one dimension per known word. */
final class FakeEmbedder implements Embedder
{
    private const array WORDS = ['timeout', 'delay', 'cat', 'budget', 'error'];

    /** @var list<string> */
    public array $received = [];

    #[\Override]
    public function embed(array $texts): array
    {
        $this->received = [...$this->received, ...$texts];

        return array_map(static fn(string $text): array => [
            0.01,
            ...array_map(static fn(string $word): float => (float) substr_count(strtolower($text), $word), self::WORDS),
        ], $texts);
    }
}
