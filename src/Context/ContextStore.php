<?php

declare(strict_types=1);

namespace LocalAiHarness\Context;

use LocalAiHarness\Engine\EngineFailed;
use LocalAiHarness\Tool\ToolFailed;

/**
 * Keeps long texts out of the conversation, and finds the passages that answer a question.
 * Everything stays in memory and is forgotten when the harness stops.
 */
final class ContextStore
{
    /** @var list<Passage> */
    private array $passages = [];

    private string $request = '';

    public function __construct(
        private readonly Embedder $embedder,
        private readonly int $maxPassages = 2000,
    ) {}

    /**
     * Returns the number of passages.
     *
     * @throws ToolFailed
     */
    public function add(string $source, string $text): int
    {
        $texts = Chunker::split($text);
        $new = array_map(
            static fn(string $text, array $vector): Passage => new Passage($source, $text, $vector),
            $texts,
            $this->embed($texts),
        );

        $others = array_values(array_filter(
            $this->passages,
            static fn(Passage $passage): bool => $passage->source !== $source,
        ));
        $this->passages = array_slice([...$others, ...$new], -$this->maxPassages);

        return count($new);
    }

    /** Remembers what the user is asking for now. */
    public function focusOn(string $request): void
    {
        $this->request = $request;
    }

    /**
     * The passages of a source that are the closest to the current request.
     *
     * @return list<Passage>
     *
     * @throws ToolFailed
     */
    public function relevant(string $source): array
    {
        return $this->request === '' ? [] : $this->search($this->request, 3, $source);
    }

    public function isEmpty(): bool
    {
        return $this->passages === [];
    }

    public function has(string $source): bool
    {
        return array_any($this->passages, static fn(Passage $passage): bool => $passage->source === $source);
    }

    /**
     * The closest passages first.
     *
     * @return list<Passage>
     *
     * @throws ToolFailed
     */
    public function search(string $question, int $limit = 4, ?string $source = null): array
    {
        $passages = array_values(array_filter(
            $this->passages,
            static fn(Passage $passage): bool => $source === null || $passage->source === $source,
        ));
        if ($passages === []) {
            throw new ToolFailed('Nothing has been kept yet: read a file or a page first.');
        }

        $wanted = $this->embed([$question])[0] ?? [];
        $scores = array_map(static fn(Passage $passage): float => self::product($wanted, $passage->vector), $passages);
        arsort($scores);

        return array_map(
            static fn(int $index): Passage => $passages[$index],
            array_slice(array_keys($scores), 0, $limit),
        );
    }

    /**
     * @param list<string> $texts
     *
     * @return list<list<float>>
     */
    private function embed(array $texts): array
    {
        try {
            $vectors = $this->embedder->embed($texts);
        } catch (EngineFailed $error) {
            throw new ToolFailed("The text could not be indexed: {$error->getMessage()}", previous: $error);
        }

        // With vectors of length 1, a simple product tells how close two texts are.
        return array_map(static function (array $vector): array {
            $length = sqrt(self::product($vector, $vector));

            return array_map(static fn(float $n): float => $length > 0.0 ? $n / $length : 0.0, $vector);
        }, $vectors);
    }

    /**
     * @param list<float> $a
     * @param list<float> $b
     */
    private static function product(array $a, array $b): float
    {
        $sum = 0.0;
        foreach ($a as $index => $value) {
            $sum += $value * ($b[$index] ?? 0.0);
        }

        return $sum;
    }
}
