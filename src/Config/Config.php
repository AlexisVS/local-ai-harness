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
    private const string DEFAULT_EMBEDDING_URL = 'http://127.0.0.1:9932';
    private const string DEFAULT_SEARCH_URL = 'http://127.0.0.1:9933';

    private function __construct(
        public string $engineUrl,
        public string $engineKey,
        public string $embeddingUrl = self::DEFAULT_EMBEDDING_URL,
        public bool $contextMode = true,
        public string $searchUrl = self::DEFAULT_SEARCH_URL,
        public bool $webSearch = true,
    ) {}

    public static function load(string $file): self
    {
        // In its own file, so that the settings can be shared or shown without the secret.
        $keyFile = dirname($file) . '/engine-key';
        $key = is_file($keyFile) ? trim((string) file_get_contents($keyFile)) : self::createKey($keyFile);

        if (!is_file($file)) {
            return new self(self::DEFAULT_ENGINE_URL, $key);
        }

        $settings = json_decode((string) file_get_contents($file), associative: true);
        if (!is_array($settings)) {
            throw new InvalidConfig("{$file} must contain a JSON object.");
        }

        $unknown = array_diff(array_keys($settings), [
            'engineUrl',
            'embeddingUrl',
            'contextMode',
            'searchUrl',
            'webSearch',
        ]);
        if ($unknown !== []) {
            throw new InvalidConfig("{$file} has unknown settings: " . implode(', ', $unknown));
        }

        return new self(
            self::localUrl('engineUrl', $settings['engineUrl'] ?? self::DEFAULT_ENGINE_URL),
            $key,
            self::localUrl('embeddingUrl', $settings['embeddingUrl'] ?? self::DEFAULT_EMBEDDING_URL),
            self::yesOrNo('contextMode', $settings['contextMode'] ?? true),
            self::localUrl('searchUrl', $settings['searchUrl'] ?? self::DEFAULT_SEARCH_URL),
            self::yesOrNo('webSearch', $settings['webSearch'] ?? true),
        );
    }

    private static function yesOrNo(string $name, mixed $value): bool
    {
        return is_bool($value) ? $value : throw new InvalidConfig("{$name} must be true or false.");
    }

    private static function createKey(string $file): string
    {
        $folder = dirname($file);
        if (!is_dir($folder) && !mkdir($folder, 0o700, recursive: true) && !is_dir($folder)) {
            throw new InvalidConfig("Cannot create {$folder}");
        }

        // Private from the start: another user must not have the time to read it.
        $key = bin2hex(random_bytes(24));
        $mask = umask(0o077);
        $written = file_put_contents($file, $key);
        umask($mask);
        if ($written === false) {
            throw new InvalidConfig("Cannot write {$file}");
        }

        return $key;
    }

    /** File contents are sent to the engine, so it must run on this machine. */
    private static function localUrl(string $name, mixed $url): string
    {
        $parts = is_string($url) ? parse_url($url) : false;

        if (
            !is_string($url)
            || !is_array($parts)
            || ($parts['scheme'] ?? '') !== 'http'
            || !in_array($parts['host'] ?? '', ['127.0.0.1', 'localhost'], strict: true)
        ) {
            throw new InvalidConfig("{$name} must be a local address, such as " . self::DEFAULT_ENGINE_URL);
        }

        return rtrim($url, '/');
    }
}
