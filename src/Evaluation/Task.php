<?php

declare(strict_types=1);

namespace LocalAiHarness\Evaluation;

/** Something to ask the model, and how to check the result without trusting what it says. */
final readonly class Task
{
    public const string NO_TOOL = '';

    /**
     * @param list<string> $requests the same thing, asked in different ways
     * @param array<string, string> $before files of the project, by path
     * @param array<string, string> $after files expected at the end: nothing else may have changed
     * @param string|null $answer pattern that the answer must match
     * @param string|null $tool tool that must have been used, or NO_TOOL
     */
    public function __construct(
        public string $name,
        public array $requests,
        public array $before,
        public array $after,
        public ?string $answer = null,
        public ?string $tool = null,
    ) {}
}
