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

it('uses safe defaults when there is no file', function (): void {
    expect(Config::load(tempFolder() . '/config.json')->engineUrl)->toBe('http://127.0.0.1:9931');
});

it('reads the engine address from the file', function (): void {
    $file = configFile('{"engineUrl": "http://localhost:8080/"}');

    expect(Config::load($file)->engineUrl)->toBe('http://localhost:8080');
});

it('refuses an invalid file', function (string $content): void {
    Config::load(configFile($content));
})->with([
    'broken JSON' => '{',
    'not an object' => '"text"',
    'unknown setting' => '{"engineURL": "http://127.0.0.1:9931"}',
    'wrong type' => '{"engineUrl": 42}',
    'not a yes or no' => '{"contextMode": "no"}',
    'search not a yes or no' => '{"webSearch": 1}',
    'searches sent elsewhere' => '{"searchUrl": "http://example.com"}',
    'texts sent elsewhere' => '{"embeddingUrl": "http://example.com"}',
])->throws(InvalidConfig::class);

it('refuses an engine that is not on this machine', function (string $url): void {
    Config::load(configFile((string) json_encode(['engineUrl' => $url])));
})->with([
    'http://example.com',
    'http://192.168.1.10:9931',
    'http://127.0.0.1.example.com',
    'http://127.0.0.1@example.com',
    'https://127.0.0.1:9931',
    'file:///etc/passwd',
    'not a url',
])->throws(InvalidConfig::class);

it('reads the engine key from its own file, next to the settings', function (): void {
    $folder = tempFolder();
    file_put_contents("{$folder}/engine-key", "abc123\n");

    expect(Config::load("{$folder}/config.json")->engineKey)->toBe('abc123');
});

it('creates a private engine key the first time', function (): void {
    $file = tempFolder() . '/new/config.json';
    $key = Config::load($file)->engineKey;

    expect($key)
        ->toMatch('/^[0-9a-f]{48}$/')
        ->and(Config::load($file)->engineKey)
        ->toBe($key)
        ->and(fileperms(dirname($file) . '/engine-key') & 0o777)
        ->toBe(0o600);
});

it('turns the context mode on, unless the file says no', function (string $content, bool $expected): void {
    expect(Config::load(configFile($content))->contextMode)->toBe($expected);
})->with([
    ['{}',                     true],
    ['{"contextMode": false}', false],
]);

it('turns the context mode on when there is no file', function (): void {
    $config = Config::load(tempFolder() . '/config.json');

    expect($config->contextMode)->toBeTrue()->and($config->embeddingUrl)->toBe('http://127.0.0.1:9932');
});

it('turns the web search on, unless the file says no', function (string $content, bool $expected): void {
    expect(Config::load(configFile($content))->webSearch)->toBe($expected);
})->with([
    ['{}',                   true],
    ['{"webSearch": false}', false],
]);
