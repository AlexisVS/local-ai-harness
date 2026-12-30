<?php

declare(strict_types=1);

namespace LocalAiHarness\Mcp;

/** A program that offers tools, chosen and installed by the user. */
final readonly class McpServer
{
    /** Known launchers. A tag can change, a digest cannot. */
    private const array IMAGES = [
        // Node 26.10.0
        'npx' => 'docker.io/library/node@sha256:899ac4c751888623eda5a4f367cee435d5a3ca277ce866d101fa99b80562d420',
        // uv, with Python 3.14
        'uvx' => 'ghcr.io/astral-sh/uv@sha256:e77ac878fd4efce2e1def4c187ce5c96b81ad57ef7a744adb29e668650479e02',
    ];

    /**
     * @param list<string> $command
     * @param bool $network whether it can use the Internet once installed
     * @param list<string> $variables names of the environment variables to pass, such as a token
     * @param list<McpToolInfo> $tools the ones chosen by the user
     * @param bool $legacy whether it speaks the protocol from before July 2026
     *
     * @mago-expect lint:excessive-parameter-list
     */
    public function __construct(
        public string $name,
        public string $image,
        public array $command,
        public bool $network = false,
        public array $variables = [],
        public array $tools = [],
        public bool $legacy = false,
    ) {}

    /**
     * @param list<string> $command
     * @param list<string> $variables
     *
     * @throws McpFailed
     */
    public static function fromCommand(
        string $name,
        array $command,
        string $image = '',
        bool $network = false,
        array $variables = [],
    ): self {
        if (preg_match('/^[a-z0-9](-?[a-z0-9]){0,19}$/', $name) !== 1) {
            throw new McpFailed('The name must be short: small letters, digits and dashes.');
        }

        $program = $command[0] ?? '';
        if (str_contains($program, '://')) {
            throw new McpFailed('Only servers that run on this machine are supported, not remote addresses.');
        }

        $image = $image === '' ? self::IMAGES[$program] ?? '' : $image;
        if ($image === '' || str_starts_with($image, '-')) {
            throw new McpFailed('Give a command that starts with npx or uvx, or a container image with --image.');
        }
        foreach ($variables as $variable) {
            if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $variable) !== 1) {
                throw new McpFailed('--env takes the name of a variable, not its value.');
            }
        }

        return new self($name, $image, $command, $network, $variables);
    }

    /** @param list<McpToolInfo> $tools */
    public function with(array $tools, bool $legacy): self
    {
        return new self($this->name, $this->image, $this->command, $this->network, $this->variables, $tools, $legacy);
    }
}
