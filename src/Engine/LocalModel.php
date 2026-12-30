<?php

declare(strict_types=1);

namespace LocalAiHarness\Engine;

/** A model that llama-server can download and run. */
final readonly class LocalModel
{
    /** @param list<string> $arguments for llama-server */
    private function __construct(
        public string $container,
        public string $repository,
        public string $file,
        public string $description,
        public array $arguments,
    ) {}

    /** The one that answers and proposes actions. */
    public static function chat(): self
    {
        return new self(
            'lah-engine',
            'unsloth/Qwen3.5-2B-GGUF',
            'Qwen3.5-2B-Q4_K_M.gguf',
            'the engine and the model (about 2.2 GB)',
            ['--no-mmproj', '-c', '8192', '-n', '800', '-np', '1', '--reasoning', 'off'],
        );
    }

    /** The one that finds passages by meaning, in several languages. */
    public static function embedding(): self
    {
        return new self(
            'lah-embedding',
            'bartowski/granite-embedding-107m-multilingual-GGUF',
            'granite-embedding-107m-multilingual-Q8_0.gguf',
            'the search model (about 120 MB)',
            // Four texts at a time, of 512 tokens at most.
            ['--embedding', '--pooling', 'cls', '-c', '2048', '-b', '2048', '-ub', '2048', '-np', '4'],
        );
    }
}
