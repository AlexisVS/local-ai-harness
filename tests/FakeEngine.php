<?php

declare(strict_types=1);

namespace LocalAiHarness\Tests;

use LocalAiHarness\Engine\Engine;
use LocalAiHarness\Engine\Reply;

/** Plays prepared answers instead of a model, and records what it receives. */
final class FakeEngine implements Engine
{
    /** @var list<list<array<string, mixed>>> */
    public array $received = [];

    /** @var list<Reply> */
    private array $replies;

    public function __construct(Reply ...$replies)
    {
        $this->replies = array_values($replies);
    }

    #[\Override]
    public function chat(array $messages, array $tools = [], ?array $schema = null): Reply
    {
        $this->received[] = $messages;

        return array_shift($this->replies) ?? throw new \LogicException('No reply left.');
    }
}
