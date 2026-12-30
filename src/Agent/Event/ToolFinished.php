<?php

declare(strict_types=1);

namespace LocalAiHarness\Agent\Event;

use LocalAiHarness\Agent\Event;

final readonly class ToolFinished implements Event
{
    private const array READERS = ['list_files', 'read_file', 'search_context', 'web_fetch', 'web_search'];

    public function __construct(
        public string $tool,
        public string $result,
    ) {}

    /** What the user sees: reading gives long texts that are meant for the model. */
    public function summary(): string
    {
        return in_array($this->tool, self::READERS, strict: true)
            ? mb_strlen($this->result) . ' characters sent to the model'
            : $this->result;
    }
}
