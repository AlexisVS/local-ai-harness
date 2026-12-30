<?php

declare(strict_types=1);

use LocalAiHarness\Context\ContextStore;
use LocalAiHarness\Context\LongText;
use LocalAiHarness\Tests\FakeEmbedder;

it('leaves a short text as it is', function (): void {
    $embedder = new FakeEmbedder();

    expect(new LongText(new ContextStore($embedder))->shorten('short', 'a.txt'))->toBe('short');
    expect($embedder->received)->toBe([]);
});

it('keeps a long text aside, so that nothing is lost', function (): void {
    $store = new ContextStore(new FakeEmbedder());
    $text = str_repeat("a cat\n", 1000) . "the budget is 20\n" . str_repeat("a cat\n", 1000);
    $short = new LongText($store)->shorten($text, 'a.txt');

    expect(mb_strlen($short))->toBeLessThan(2500)->and($short)->toContain('search_context');
    expect($store->search('budget', 1)[0]->text)->toContain('the budget is 20');
});

it('cuts a long text without the context mode', function (): void {
    $short = new LongText(null)->shorten('START' . str_repeat('é', 9000) . 'END', 'a.txt');

    expect($short)->toStartWith('START')->toEndWith('END')->toContain('cut here')->not->toContain('search_context');
    expect(mb_strlen($short))->toBeLessThan(4200);
});

it('adds the passages about the current request, without waiting for the model to search', function (): void {
    $store = new ContextStore(new FakeEmbedder());
    $store->focusOn('What is the budget?');
    $text = str_repeat("a cat\n", 1000) . "the budget is 20\n" . str_repeat("a cat\n", 1000);
    $short = new LongText($store)->shorten($text, 'a.txt');

    expect($short)->toContain('the budget is 20')->toContain('search_context');
    expect(mb_strlen($short))->toBeLessThan(4200);
});
