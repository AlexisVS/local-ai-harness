<?php

declare(strict_types=1);

namespace LocalAiHarness\Tool;

/** An action that passed the checks. Nothing happens until run is called. */
final readonly class Action
{
    /**
     * @param \Closure(): string $run does it, and returns what the model will read; can throw ToolFailed
     * @param string $question asked to the user, for the tools that need an approval
     * @param string $preview what the user must see before answering
     */
    public function __construct(
        public \Closure $run,
        public string $question = '',
        public string $preview = '',
    ) {}
}
