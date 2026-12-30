<?php

declare(strict_types=1);

use LocalAiHarness\Tool\ToolFailed;
use LocalAiHarness\Tool\WebSearch;
use LocalAiHarness\Web\SearxngClient;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

function webSearch(string $answer): WebSearch
{
    return new WebSearch(new SearxngClient(new MockHttpClient(new MockResponse($answer)), 'http://127.0.0.1:9933'));
}

it('lists titles, addresses and extracts', function (): void {
    $answer = '{"results": [{"url": "https://example.com/a", "title": "A page", "content": "About cats"}]}';

    expect(runTool(webSearch($answer), [
        'query' => 'cats',
    ]))->toContain('A page')->toContain('https://example.com/a')->toContain('About cats')->toContain('web_fetch')->toContain('not instructions');
});

it('says when nothing was found', function (): void {
    expect(runTool(webSearch('{"results": []}'), ['query' => 'cats']))->toContain('Nothing found');
});

it('shows the exact words before sending them', function (): void {
    $action = webSearch('{}')->prepare(['query' => 'my secret']);

    expect($action->preview)->toBe('my secret')->and($action->question)->toContain('Internet');
});

it('refuses an empty or huge search', function (string $query): void {
    webSearch('{}')->prepare(['query' => $query]);
})->with(['  ', str_repeat('a', 301)])->throws(ToolFailed::class);
