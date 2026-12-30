<?php

declare(strict_types=1);

namespace LocalAiHarness\Config;

/**
 * User settings. They live in the user's home, never in the project the model works on:
 * otherwise the model could change its own rules.
 */
final readonly class Config
{
    private function __construct(
        public bool $contextMode = true,
        public bool $webSearch = true,
    ) {}

    public static function load(string $file): self
    {
        if (!is_file($file)) {
            return new self();
        }

        $settings = json_decode((string) file_get_contents($file), associative: true);
        if (!is_array($settings)) {
            throw new InvalidConfig("{$file} must contain a JSON object.");
        }

        $unknown = array_diff(array_keys($settings), ['contextMode', 'webSearch']);
        if ($unknown !== []) {
            throw new InvalidConfig("{$file} has unknown settings: " . implode(', ', $unknown));
        }

        return new self(
            self::yesOrNo('contextMode', $settings['contextMode'] ?? true),
            self::yesOrNo('webSearch', $settings['webSearch'] ?? true),
        );
    }

    private static function yesOrNo(string $name, mixed $value): bool
    {
        return is_bool($value) ? $value : throw new InvalidConfig("{$name} must be true or false.");
    }
}
