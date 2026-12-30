<?php

declare(strict_types=1);

namespace LocalAiHarness\Command;

use LocalAiHarness\Engine\ContextFull;
use LocalAiHarness\Engine\EngineFailed;
use LocalAiHarness\Tool\Action;
use LocalAiHarness\Ui\TerminalUi;
use LocalAiHarness\Ui\VisibleText;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'chat', description: 'Talk to the local model about a project (default)')]
final class ChatCommand extends Command
{
    public function __construct(
        private readonly AgentFactory $agents,
        private readonly EngineLauncher $launcher,
    ) {
        parent::__construct();
    }

    #[\Override]
    protected function configure(): void
    {
        $this->addOption('project', 'p', InputOption::VALUE_REQUIRED, 'The only folder the model can read', '.');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $ui = new TerminalUi($output);

        try {
            $folder = (string) $input->getOption('project');
            $agent = $this->agents->create(
                $folder,
                static fn(Action $action): bool => $ui->approve($input, $action),
                $ui->show(...),
            );
            $this->launcher->start($input, $ui);
        } catch (EngineFailed|\InvalidArgumentException $error) {
            $ui->error($error->getMessage());
            $this->launcher->stop();

            return Command::FAILURE;
        }

        $output->writeln('<info>You are talking to an AI that runs on this machine. Check its answers.</info>');
        $output->write('Project: ' . VisibleText::of((string) realpath($folder)), true, OutputInterface::OUTPUT_RAW);
        $output->writeln('Type a request, or "exit" to leave.');

        while (true) {
            $request = $ui->ask($input);
            if ($request === null || $request === 'exit' || $request === 'quit') {
                break;
            }
            if ($request === '') {
                continue;
            }

            try {
                $answer = $agent->run($request);
            } catch (ContextFull) {
                $agent->forget();
                $ui->error('The conversation was too long. This is a new conversation, ask again.');
                continue;
            } catch (EngineFailed $error) {
                $ui->error($error->getMessage());
                continue;
            }

            if ($answer !== null) {
                $output->writeln(VisibleText::of($answer), OutputInterface::OUTPUT_RAW);
            }
        }

        $this->launcher->stop();

        return Command::SUCCESS;
    }
}
