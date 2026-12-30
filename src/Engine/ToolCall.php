<?php

declare(strict_types=1);

namespace LocalAiHarness\Engine;

/** An action proposed by the model. Nothing in it has been checked yet. */
final readonly class ToolCall
{
    public function __construct(
        public string $id,
        public string $name,
        public string $arguments,
    ) {}
}
