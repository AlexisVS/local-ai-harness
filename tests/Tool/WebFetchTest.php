<?php

declare(strict_types=1);

use LocalAiHarness\Context\ContextStore;
use LocalAiHarness\Context\LongText;
use LocalAiHarness\Tests\FakeEmbedder;
use LocalAiHarness\Tool\SearchContext;
use LocalAiHarness\Tool\ToolFailed;
use LocalAiHarness\Tool\WebFetch;
use LocalAiHarness\Web\PageFetcher;
use Symfony\Component\HttpClient\Response\MockResponse;

function webFetch(string $html, ?ContextStore $store): WebFetch
{
    $response = new MockResponse($html, ['response_headers' => ['content-type' => 'text/html']]);

    return new WebFetch(new PageFetcher(fakeWeb([$response])), new LongText($store), $store);
}

function longPage(): string
{
    $filler = array_map(static fn(int $i): string => '<p>' . padded("Part {$i} about a cat") . '</p>', range(1, 20));

    return '<title>Doc</title>' . implode('', $filler) . '<p>Use a timeout of 5 seconds.</p>';
}

it('keeps the page aside and gives only the useful passages', function (): void {
    $store = new ContextStore(new FakeEmbedder());
    $result = runTool(webFetch(longPage(), $store), ['url' => 'https://example.com', 'question' => 'Which timeout?']);

    expect($result)->toContain('timeout of 5 seconds')->toContain('Doc')->toContain('search_context');
    expect(strlen($result))->toBeLessThan(3500);
    expect(runTool(new SearchContext($store), [
        'question' => 'the timeout',
    ]))->toContain('timeout of 5 seconds')->toContain('https://example.com');
});

it('gives the start of the page without the context mode', function (): void {
    $tool = webFetch(longPage(), null);

    expect(array_keys($tool->parameters()))->toBe(['url']);
    expect(runTool($tool, ['url' => 'https://example.com']))
        ->toContain('Part 1 ')
        ->toContain('cut here')
        ->not->toContain('timeout of 5');
});

it('shows the whole address before downloading anything', function (): void {
    $url = 'https://example.com/?q=' . str_repeat('a', 300);
    $action = webFetch('', null)->prepare(['url' => $url]);

    expect($action->preview)->toContain($url)->and($action->question)->toContain('Internet');
});

it('refuses a bad address without asking', function (): void {
    webFetch('', null)->prepare(['url' => 'http://127.0.0.1:9931/']);
})->throws(ToolFailed::class);

it('does not download the same page twice', function (): void {
    $store = new ContextStore(new FakeEmbedder());
    $tool = webFetch(longPage(), $store);
    runTool($tool, ['url' => 'https://example.com', 'question' => 'Which timeout?']);

    $tool->prepare(['url' => 'https://example.com#part', 'question' => 'And the budget?']);
})->throws(ToolFailed::class, 'search_context');
