<?php

declare(strict_types=1);

namespace LocalAiHarness\Engine;

/** A model that comes with the harness, and how to run it. */
final readonly class LocalModel
{
    /** @param list<string> $arguments for llama-server */
    private function __construct(
        public string $file,
        public array $arguments,
    ) {}

    /** The one that answers and proposes actions: Qwen3.5-2B. */
    public static function chat(): self
    {
        return new self('chat.gguf', ['-c', '8192', '-n', '800', '-np', '1', '--reasoning', 'off']);
    }

    /** The one that finds passages by meaning, in several languages: Granite Embedding 107M. */
    public static function embedding(): self
    {
        return new self(
            'embedding.gguf',
            // Four texts at a time, of 512 tokens at most.
            ['--embedding', '--pooling', 'cls', '-c', '2048', '-b', '2048', '-ub', '2048', '-np', '4'],
        );
    }
}
