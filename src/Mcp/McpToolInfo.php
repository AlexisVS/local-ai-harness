<?php

declare(strict_types=1);

namespace LocalAiHarness\Mcp;

/** What a server says about one of its tools. */
final readonly class McpToolInfo
{
    /** @param string $schema of the arguments, in JSON: PHP arrays do not tell {} from [] */
    public function __construct(
        public string $name,
        public string $description,
        public string $schema,
    ) {}

    /**
     * Reads the list given by a server, and ignores what is not valid.
     *
     * @return list<self>
     */
    public static function all(mixed $tools): array
    {
        $infos = [];
        foreach (is_array($tools) ? $tools : [] as $tool) {
            if (!is_array($tool) || !is_string($tool['name'] ?? null)) {
                continue;
            }
            $description = $tool['description'] ?? '';
            $infos[] = new self(
                $tool['name'],
                is_string($description) ? $description : '',
                self::schema($tool['inputSchema'] ?? null),
            );
        }

        return $infos;
    }

    private static function schema(mixed $schema): string
    {
        $schema = is_array($schema) ? $schema : [];
        unset($schema['$schema']);
        $schema['type'] = 'object';
        if (!is_array($schema['properties'] ?? null) || $schema['properties'] === []) {
            $schema['properties'] = (object) [];
        }

        return (string) json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
