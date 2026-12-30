<?php

declare(strict_types=1);

namespace LocalAiHarness\Engine;

interface Engine
{
    /**
     * @param list<array<string, mixed>> $messages
     * @param list<array<string, mixed>> $tools
     * @param array<string, mixed>|null $schema JSON schema that the answer must follow
     *
     * @throws EngineFailed
     */
    public function chat(array $messages, array $tools = [], ?array $schema = null): Reply;
}
