<?php

declare(strict_types=1);

namespace LocalAiHarness\Config;

/**
 * User settings. They live in the user's home, never in the project the model works on:
 * otherwise the model could change its own rules.
 */
final readonly class Config
{
    private const string DEFAULT_ENGINE_URL = 'http://127.0.0.1:9931';

    private function __construct(
        public string $engineUrl,
        public string $engineKey,
    ) {}

    public static function load(string $file): self
    {
        // In its own file, so that the settings can be shared or shown without the secret.
        $keyFile = dirname($file) . '/engine-key';
        $key = is_file($keyFile) ? trim((string) file_get_contents($keyFile)) : '';

        if (!is_file($file)) {
            return new self(self::DEFAULT_ENGINE_URL, $key);
        }

        $settings = json_decode((string) file_get_contents($file), associative: true);
        if (!is_array($settings)) {
            throw new InvalidConfig("{$file} must contain a JSON object.");
        }

        $unknown = array_diff(array_keys($settings), ['engineUrl']);
        if ($unknown !== []) {
            throw new InvalidConfig("{$file} has unknown settings: " . implode(', ', $unknown));
        }

        return new self(self::localUrl($settings['engineUrl'] ?? self::DEFAULT_ENGINE_URL), $key);
    }

    /** File contents are sent to the engine, so it must run on this machine. */
    private static function localUrl(mixed $url): string
    {
        $parts = is_string($url) ? parse_url($url) : false;

        if (
            !is_string($url)
            || !is_array($parts)
            || ($parts['scheme'] ?? '') !== 'http'
            || !in_array($parts['host'] ?? '', ['127.0.0.1', 'localhost'], strict: true)
        ) {
            throw new InvalidConfig('engineUrl must be a local address, such as ' . self::DEFAULT_ENGINE_URL);
        }

        return rtrim($url, '/');
    }
}
