<?php

declare(strict_types=1);

namespace LocalAiHarness\Tool;

use LocalAiHarness\Engine\ToolCall;

/** The tools given to the model, and the checks on how it calls them. */
final readonly class ToolRegistry
{
    /** @param list<Tool> $tools */
    public function __construct(
        private array $tools,
    ) {}

    /** @return list<array<string, mixed>> */
    public function definitions(): array
    {
        $useful = array_values(array_filter(
            $this->tools,
            static fn(Tool $tool): bool => !$tool instanceof SometimesUseful || $tool->isUseful(),
        ));

        return array_map(static fn(Tool $tool): array => [
            'type' => 'function',
            'function' => [
                'name' => $tool->name(),
                'description' => $tool->description(),
                'parameters' => self::schema($tool),
            ],
        ], $useful);
    }

    /** @return array<string, string> */
    public function arguments(ToolCall $call): array
    {
        $tool = $this->get($call->name);
        $expected = array_keys($tool->parameters());
        $given = json_decode($call->arguments, associative: true);
        if (!is_array($given)) {
            throw new InvalidToolCall('The arguments must be a JSON object.');
        }

        $arguments = [];
        foreach ($given as $name => $value) {
            if (!in_array($name, $expected, strict: true)) {
                throw new InvalidToolCall("Unknown argument: {$name}");
            }
            if (!is_string($value) && !$tool instanceof HasSchema) {
                throw new InvalidToolCall("This argument must be a text: {$name}");
            }
            // The tool reads the other types from their JSON.
            $arguments[$name] = is_string($value)
                ? $value
                : (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        $missing = array_diff(self::required($tool), array_keys($arguments));
        if ($missing !== []) {
            throw new InvalidToolCall('Missing argument: ' . implode(', ', $missing));
        }

        return $arguments;
    }

    /** @param array<string, string> $arguments */
    public function prepare(string $name, array $arguments): Action
    {
        return $this->get($name)->prepare($arguments);
    }

    /** @return object|array<string, mixed> */
    private static function schema(Tool $tool): object|array
    {
        if ($tool instanceof HasSchema) {
            // Objects, because an empty PHP array would become [] instead of {}.
            $schema = json_decode($tool->schema());

            return is_object($schema) ? $schema : ['type' => 'object'];
        }

        return [
            'type' => 'object',
            'properties' => array_map(static fn(string $description): array => [
                'type' => 'string',
                'description' => $description,
            ], $tool->parameters()),
            'required' => self::required($tool),
        ];
    }

    /** @return list<string> */
    private static function required(Tool $tool): array
    {
        if (!$tool instanceof HasSchema) {
            return array_keys($tool->parameters());
        }

        $schema = json_decode($tool->schema(), associative: true);
        $required = is_array($schema) ? $schema['required'] ?? null : null;

        return is_array($required) ? array_values(array_filter($required, is_string(...))) : [];
    }

    private function get(string $name): Tool
    {
        foreach ($this->tools as $tool) {
            if ($tool->name() === $name) {
                return $tool;
            }
        }

        throw new InvalidToolCall("Unknown tool: {$name}");
    }
}
