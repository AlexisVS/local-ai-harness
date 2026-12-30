<?php

declare(strict_types=1);

namespace LocalAiHarness\Command;

use LocalAiHarness\Mcp\McpContainer;
use LocalAiHarness\Mcp\McpFailed;
use LocalAiHarness\Mcp\McpFile;
use LocalAiHarness\Mcp\McpServer;
use LocalAiHarness\Mcp\McpToolInfo;
use LocalAiHarness\Ui\TerminalUi;
use LocalAiHarness\Ui\VisibleText;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'mcp', description: 'Add, list or remove MCP servers, which give new tools to the model')]
final class McpCommand extends Command
{
    /** Beyond this, a small model gets lost. */
    private const int MANY_TOOLS = 5;

    private const string HELP = <<<'TEXT'
        harness mcp add <name> -- npx -y <package>    a server written in JavaScript
        harness mcp add <name> -- uvx <package>       a server written in Python
        harness mcp list
        harness mcp remove <name>
        TEXT;

    public function __construct(
        private readonly McpFile $file,
        private readonly McpContainer $container,
    ) {
        parent::__construct();
    }

    #[\Override]
    protected function configure(): void
    {
        $this
            ->addArgument('action', InputArgument::OPTIONAL, 'add, list or remove', 'list')
            ->addArgument('name', InputArgument::OPTIONAL, 'A short name for the server')
            ->addArgument('server', InputArgument::IS_ARRAY, 'The command of the server, after --')
            ->addOption('tools', null, InputOption::VALUE_REQUIRED, 'Tools to use, separated by commas, or "all"')
            ->addOption('network', null, InputOption::VALUE_NONE, 'Let the server use the Internet once installed')
            ->addOption(
                'env',
                null,
                InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
                'Name of an environment variable to pass, such as a token',
            )
            ->setHelp(self::HELP);
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $ui = new TerminalUi($output);

        try {
            $name = (string) $input->getArgument('name');
            match ($input->getArgument('action')) {
                'add' => $this->add($name, $input, $output, $ui),
                'list' => $this->list($output),
                'remove' => $this->remove($name, $output),
                default => throw new McpFailed("Unknown action. Use:\n" . self::HELP),
            };
        } catch (McpFailed $error) {
            $ui->error($error->getMessage());

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }

    private function add(string $name, InputInterface $input, OutputInterface $output, TerminalUi $ui): void
    {
        /** @var list<string> $command */
        $command = $input->getArgument('server');
        /** @var list<string> $variables */
        $variables = $input->getOption('env');
        $server = McpServer::fromCommand($name, $command, $input->getOption('network') === true, $variables);
        $servers = $this->file->load();
        if (
            array_key_exists($name, $this->file->unusable())
            || in_array($name, array_column($servers, 'name'), strict: true)
        ) {
            throw new McpFailed("{$name} already exists. First: harness mcp remove {$name}");
        }

        self::write($output, 'This installs a program written by someone else: ' . self::program($server));
        self::write(
            $output,
            'It runs in a sandbox that cannot see your files. It can use the Internet '
            . ($server->network ? 'at any time.' : 'during this installation only.'),
        );
        if (!$ui->confirm($input, 'Install it?')) {
            throw new McpFailed('Nothing was added.');
        }

        try {
            $ui->status('Installing...');
            // The first time, what runs this kind of server has to be downloaded.
            $this->container->prepare($server);
            $connection = $this->container->connect($server, install: true, timeout: 300);
            $tools = $connection->tools();
            $connection->close();
            $ui->clearStatus();
            $chosen = $this->choose($tools, $input, $output, $ui);
        } catch (McpFailed $error) {
            $this->container->remove($server);

            throw $error;
        }

        $this->file->save([...$servers, $server->with($chosen, $connection->legacy)]);
        self::write($output, "\n{$name} is ready: " . implode(', ', array_column($chosen, 'name')));
        self::write($output, 'The model can use it the next time you start the harness, and you approve each call.');
        if (count($chosen) > self::MANY_TOOLS) {
            self::write($output, 'That is a lot of tools for a small model: it works better with a few.');
        }
    }

    /**
     * @param list<McpToolInfo> $tools
     *
     * @return non-empty-list<McpToolInfo>
     */
    private function choose(array $tools, InputInterface $input, OutputInterface $output, TerminalUi $ui): array
    {
        if ($tools === []) {
            throw new McpFailed('This server offers no tool.');
        }

        foreach ($tools as $index => $tool) {
            $description = mb_strimwidth(explode("\n", $tool->description)[0], 0, 90, '...', 'UTF-8');
            self::write($output, sprintf('%3d  %s  %s', $index + 1, $tool->name, $description));
        }

        $answer = $input->getOption('tools');
        $answer = is_string($answer) ? $answer : (string) $ui->ask($input, 'Which tools? (numbers or names, or "all")');
        $words = array_values(array_filter(
            array_map(trim(...), explode(',', $answer)),
            static fn(string $word): bool => $word !== '',
        ));
        if ($words === ['all']) {
            return $tools;
        }

        $chosen = [];
        foreach ($tools as $index => $tool) {
            $isChosen = array_intersect([$tool->name, (string) ($index + 1)], $words) !== [];
            $chosen = $isChosen ? [...$chosen, $tool] : $chosen;
        }
        if ($chosen === [] || count($chosen) !== count(array_unique($words))) {
            throw new McpFailed('Nothing was added: choose among the tools above.');
        }

        return $chosen;
    }

    private function list(OutputInterface $output): void
    {
        $servers = $this->file->load();
        foreach ($this->file->unusable() as $name => $reason) {
            self::write($output, "{$name}  cannot be used. {$reason}");
            self::write($output, "    To remove it: harness mcp remove {$name}");
        }
        if ($servers === []) {
            self::write($output, "No MCP server yet.\n\n" . self::HELP);
        }
        foreach ($servers as $server) {
            self::write(
                $output,
                "{$server->name}  " . self::program($server) . ($server->network ? '  (Internet)' : ''),
            );
            self::write($output, '    ' . implode(', ', array_column($server->tools, 'name')));
        }
    }

    private function remove(string $name, OutputInterface $output): void
    {
        if (array_key_exists($name, $this->file->unusable())) {
            $this->file->forget($name);
            self::write($output, "{$name} was removed.");

            return;
        }

        $servers = $this->file->load();
        $server = array_find($servers, static fn(McpServer $server): bool => $server->name === $name);
        if ($server === null) {
            throw new McpFailed("Unknown server: {$name}");
        }

        $this->file->save(array_values(array_filter(
            $servers,
            static fn(McpServer $server): bool => $server->name !== $name,
        )));
        $this->container->remove($server);
        self::write($output, "{$name} was removed.");
    }

    /** The names and descriptions come from the server: nothing in them may act on the terminal. */
    private static function write(OutputInterface $output, string $text): void
    {
        $output->writeln(VisibleText::of($text), OutputInterface::OUTPUT_RAW);
    }

    private static function program(McpServer $server): string
    {
        return implode(' ', $server->command);
    }
}
