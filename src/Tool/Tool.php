<?php

declare(strict_types=1);

namespace LocalAiHarness\Tool;

interface Tool
{
    public function name(): string;

    public function description(): string;

    /**
     * Every argument is a required text: the fewer choices, the fewer mistakes from a small model.
     *
     * @return array<string, string> description of each argument, by name
     */
    public function parameters(): array;

    /**
     * Checks the arguments, and says what would be done without doing it.
     *
     * @param array<string, string> $arguments
     *
     * @throws ToolFailed
     */
    public function prepare(array $arguments): Action;
}
