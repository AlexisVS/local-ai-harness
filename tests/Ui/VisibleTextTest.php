<?php

declare(strict_types=1);

use LocalAiHarness\Ui\VisibleText;

it('makes hidden characters visible', function (string $text, string $expected): void {
    expect(VisibleText::of($text))->toBe($expected);
})->with([
    'normal text' => ["Déjà vu\n\tok", "Déjà vu\n\tok"],
    'terminal command' => ["a\e[2Kb", 'a\x1B[2Kb'],
    'carriage return' => ["rm -rf\rls", 'rm -rf\x0Dls'],
    'reversed text' => ["a\u{202E}b", 'a\u{202E}b'],
    'invalid text' => ["a\xffb", 'a?b'],
]);
