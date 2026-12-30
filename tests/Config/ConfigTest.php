<?php

declare(strict_types=1);

use LocalAiHarness\Config\Config;
use LocalAiHarness\Config\InvalidConfig;

function configFile(string $content): string
{
    $file = tempFolder() . '/config.json';
    file_put_contents($file, $content);

    return $file;
}

it('refuses an invalid file', function (string $content): void {
    Config::load(configFile($content));
})->with([
    'broken JSON' => '{',
    'not an object' => '"text"',
    'unknown setting' => '{"engineURL": "http://127.0.0.1:9931"}',
    'not a yes or no' => '{"contextMode": "no"}',
    'search not a yes or no' => '{"webSearch": 1}',
])->throws(InvalidConfig::class);

it('turns the context mode on, unless the file says no', function (string $content, bool $expected): void {
    expect(Config::load(configFile($content))->contextMode)->toBe($expected);
})->with([
    ['{}',                     true],
    ['{"contextMode": false}', false],
]);

it('turns the context mode on when there is no file', function (): void {
    $config = Config::load(tempFolder() . '/config.json');

    expect($config->contextMode)->toBeTrue()->and($config->webSearch)->toBeTrue();
});

it('turns the web search on, unless the file says no', function (string $content, bool $expected): void {
    expect(Config::load(configFile($content))->webSearch)->toBe($expected);
})->with([
    ['{}',                   true],
    ['{"webSearch": false}', false],
]);
