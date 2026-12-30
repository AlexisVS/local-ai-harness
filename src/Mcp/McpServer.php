<?php

declare(strict_types=1);

namespace LocalAiHarness\Mcp;

/** A program that offers tools, chosen and installed by the user. */
final readonly class McpServer
{
    /**
     * @param list<string> $command
     * @param bool $network whether it can use the Internet once installed
     * @param list<string> $variables names of the environment variables to pass, such as a token
     * @param list<McpToolInfo> $tools the ones chosen by the user
     * @param bool $legacy whether it speaks the protocol from before July 2026
     */
    public function __construct(
        public string $name,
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
    public static function fromCommand(string $name, array $command, bool $network = false, array $variables = []): self
    {
        if (preg_match('/^[a-z0-9](-?[a-z0-9]){0,19}$/', $name) !== 1) {
            throw new McpFailed('The name must be short: small letters, digits and dashes.');
        }

        $program = $command[0] ?? '';
        if (str_contains($program, '://')) {
            throw new McpFailed('Only servers that run on this machine are supported, not remote addresses.');
        }

        if (!in_array($program, ['npx', 'uvx'], strict: true)) {
            throw new McpFailed('Give a command that starts with npx or uvx.');
        }
        foreach ($variables as $variable) {
            if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $variable) !== 1) {
                throw new McpFailed('--env takes the name of a variable, not its value.');
            }
        }

        return new self($name, $command, $network, $variables);
    }

    /** @param list<McpToolInfo> $tools */
    public function with(array $tools, bool $legacy): self
    {
        return new self($this->name, $this->command, $this->network, $this->variables, $tools, $legacy);
    }
}
