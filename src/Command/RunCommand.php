<?php

declare(strict_types=1);

namespace LocalAiHarness\Command;

use LocalAiHarness\Agent\Agent;
use LocalAiHarness\Engine\Engine;
use LocalAiHarness\Engine\EngineFailed;
use LocalAiHarness\Policy\PathGuard;
use LocalAiHarness\Policy\Policy;
use LocalAiHarness\Tool\ReadFile;
use LocalAiHarness\Tool\ToolRegistry;
use LocalAiHarness\Ui\TerminalUi;
use LocalAiHarness\Ui\VisibleText;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'run',
    description: 'Ask the local model to do something in a project (it is an AI: check its answers)',
)]
final class RunCommand extends Command
{
    public function __construct(
        private readonly Engine $engine,
    ) {
        parent::__construct();
    }

    #[\Override]
    protected function configure(): void
    {
        $this->addArgument('request', InputArgument::REQUIRED, 'What you want, in your own words');
        $this->addOption('project', 'p', InputOption::VALUE_REQUIRED, 'The only folder the model can read', '.');
        $this->addOption('json', null, InputOption::VALUE_NONE, 'Print the answer as JSON: title, summary, steps');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        // The steps go to the error output, so that the answer can be sent to a file or another program.
        $ui = new TerminalUi($output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output);
        $json = $input->getOption('json') === true;

        try {
            $guard = new PathGuard((string) $input->getOption('project'));
            $agent = new Agent($this->engine, new ToolRegistry([new ReadFile($guard)]), new Policy(), $ui->show(...));
            $answer = $agent->run((string) $input->getArgument('request'), $json);
        } catch (EngineFailed|\InvalidArgumentException $error) {
            $ui->error($error->getMessage());

            return Command::FAILURE;
        }

        if ($answer === null) {
            return Command::FAILURE;
        }

        $output->writeln($json ? self::readableJson($answer) : VisibleText::of($answer), OutputInterface::OUTPUT_RAW);

        return Command::SUCCESS;
    }

    private static function readableJson(string $json): string
    {
        $data = json_decode($json);
        $readable = (string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        // If it contains hidden characters, keep them escaped.
        return VisibleText::of($readable) === $readable ? $readable : (string) json_encode($data, JSON_PRETTY_PRINT);
    }
}
