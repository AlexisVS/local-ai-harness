<?php

declare(strict_types=1);

namespace LocalAiHarness\Context;

final readonly class Passage
{
    /** @param list<float> $vector of length 1 */
    public function __construct(
        public string $source,
        public string $text,
        public array $vector,
    ) {}
}
