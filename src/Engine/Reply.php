<?php

declare(strict_types=1);

namespace LocalAiHarness\Engine;

final readonly class Reply
{
    /** @param list<ToolCall> $toolCalls */
    public function __construct(
        public string $text,
        public array $toolCalls,
        public bool $cutOff,
    ) {}
}
