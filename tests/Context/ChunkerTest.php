<?php

declare(strict_types=1);

use LocalAiHarness\Context\Chunker;

it('keeps short paragraphs together, without losing or cutting anything', function (): void {
    $paragraphs = array_map(static fn(int $i): string => "Paragraph {$i} " . str_repeat('x', 200), range(1, 10));
    $chunks = Chunker::split(implode("\n\n", $paragraphs));

    expect(implode("\n", $chunks))->toBe(implode("\n", $paragraphs));
    expect(max(array_map(mb_strlen(...), $chunks)))->toBeLessThanOrEqual(Chunker::MAX_CHARACTERS);
    expect(count($chunks))->toBeLessThan(10);
});

it('cuts what is too long, between lines, words or letters', function (string $text): void {
    $chunks = Chunker::split($text);

    expect(count($chunks))->toBeGreaterThan(1);
    expect(max(array_map(mb_strlen(...), $chunks)))->toBeLessThanOrEqual(Chunker::MAX_CHARACTERS);
    expect(str_replace([' ', "\n"], '', implode('', $chunks)))->toBe(str_replace([' ', "\n"], '', $text));
})->with([
    'lines' => [str_repeat("a line of a log file\n", 100)],
    'words' => [str_repeat('word ', 500)],
    'one long word' => [str_repeat('é', 2000)],
]);

it('gives nothing for an empty text', function (): void {
    expect(Chunker::split(" \n\n "))->toBe([]);
});

it('starts a new passage at each title, and repeats the title when the part is long', function (): void {
    $long = implode("\n\n", array_fill(0, 3, str_repeat('word ', 100)));
    $chunks = Chunker::split("# Page\n\n## Start\n\nHow to start.\n\n## Stop\n\n{$long}");

    expect($chunks[0])->toBe("# Page\n## Start\nHow to start.");
    expect(count($chunks))->toBeGreaterThan(2);
    foreach (array_slice($chunks, 1) as $chunk) {
        expect($chunk)
            ->toStartWith("## Stop\nword")
            ->and(mb_strlen($chunk))
            ->toBeLessThanOrEqual(Chunker::MAX_CHARACTERS);
    }
});
