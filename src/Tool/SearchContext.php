<?php

declare(strict_types=1);

namespace LocalAiHarness\Tool;

use LocalAiHarness\Context\ContextStore;
use LocalAiHarness\Context\Passage;

/** Searches by meaning in the long texts that were kept out of the conversation. */
final readonly class SearchContext implements Tool, SometimesUseful
{
    public function __construct(
        private ContextStore $store,
    ) {}

    #[\Override]
    public function isUseful(): bool
    {
        return !$this->store->isEmpty();
    }

    #[\Override]
    public function name(): string
    {
        return 'search_context';
    }

    #[\Override]
    public function description(): string
    {
        return 'Search in the web pages, long files and long results already read.';
    }

    #[\Override]
    public function parameters(): array
    {
        return ['question' => 'What to look for'];
    }

    #[\Override]
    public function prepare(array $arguments): Action
    {
        return new Action(fn(): string => self::format($this->store->search($arguments['question'])));
    }

    /** @param list<Passage> $passages */
    public static function format(array $passages): string
    {
        return implode("\n\n", array_map(
            static fn(Passage $passage): string => "--- {$passage->source}\n{$passage->text}",
            $passages,
        ));
    }
}
