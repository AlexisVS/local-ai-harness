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
                'parameters' => [
                    'type' => 'object',
                    'properties' => array_map(static fn(string $description): array => [
                        'type' => 'string',
                        'description' => $description,
                    ], $tool->parameters()),
                    'required' => array_keys($tool->parameters()),
                ],
            ],
        ], $useful);
    }

    /** @return array<string, string> */
    public function arguments(ToolCall $call): array
    {
        $expected = array_keys($this->get($call->name)->parameters());
        $given = json_decode($call->arguments, associative: true);
        if (!is_array($given)) {
            throw new InvalidToolCall('The arguments must be a JSON object.');
        }

        $arguments = [];
        foreach ($given as $name => $value) {
            if (!in_array($name, $expected, strict: true)) {
                throw new InvalidToolCall("Unknown argument: {$name}");
            }
            if (!is_string($value)) {
                throw new InvalidToolCall("This argument must be a text: {$name}");
            }
            $arguments[$name] = $value;
        }

        $missing = array_diff($expected, array_keys($arguments));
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
