<?php

declare(strict_types=1);

use LocalAiHarness\Context\ContextStore;
use LocalAiHarness\Context\Embedder;
use LocalAiHarness\Context\Passage;
use LocalAiHarness\Engine\EngineFailed;
use LocalAiHarness\Tests\FakeEmbedder;
use LocalAiHarness\Tool\ToolFailed;

it('finds the closest passages, with their source', function (): void {
    $store = new ContextStore(new FakeEmbedder());
    $store->add('page A', padded('All about the cat') . "\n\n" . padded('Set a timeout'));
    $store->add('page B', padded('The budget'));
    $found = $store->search('timeout?', 2);

    expect($found)->toHaveCount(2)->and($found[0])->toBeInstanceOf(Passage::class);
    expect($found[0]->source)->toBe('page A')->and($found[0]->text)->toContain('Set a timeout');
});

it('can search in one source only', function (): void {
    $store = new ContextStore(new FakeEmbedder());
    $store->add('page A', 'timeout');
    $store->add('page B', 'cat');

    expect(array_column($store->search('timeout', 3, 'page B'), 'text'))->toBe(['cat']);
});

it('replaces a source that is added again', function (): void {
    $store = new ContextStore(new FakeEmbedder());
    $store->add('a.txt', 'old timeout');
    $store->add('a.txt', 'new timeout');

    expect(array_column($store->search('timeout'), 'text'))->toBe(['new timeout']);
});

it('forgets the oldest sources when it is full', function (): void {
    $store = new ContextStore(new FakeEmbedder(), maxPassages: 2);
    $store->add('a', 'cat');
    $store->add('b', 'budget');
    $store->add('c', 'timeout');

    expect(array_column($store->search('cat'), 'source'))->toEqualCanonicalizing(['b', 'c']);
});

it('says when there is nothing to search', function (): void {
    new ContextStore(new FakeEmbedder())->search('cat');
})->throws(ToolFailed::class, 'Nothing');

it('explains that the embedding engine failed', function (): void {
    $broken = new class implements Embedder {
        #[\Override]
        public function embed(array $texts): array
        {
            throw new EngineFailed('It stopped.');
        }
    };
    new ContextStore($broken)->add('a', 'cat');
})->throws(ToolFailed::class, 'It stopped.');
