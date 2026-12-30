<?php

declare(strict_types=1);

namespace LocalAiHarness\Command;

use LocalAiHarness\Agent\Agent;
use LocalAiHarness\Browser\BrowserServer;
use LocalAiHarness\Browser\BrowserUi;
use LocalAiHarness\Engine\ContextFull;
use LocalAiHarness\Engine\EngineFailed;
use LocalAiHarness\Ui\TerminalUi;
use LocalAiHarness\Ui\VisibleText;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'web', description: 'Same as chat, in your browser')]
final class WebCommand extends Command
{
    public function __construct(
        private readonly AgentFactory $agents,
        private readonly EngineLauncher $launcher,
        private readonly BrowserServer $server,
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
        $terminal = new TerminalUi($output);
        $browser = new BrowserUi($this->server);

        try {
            $folder = (string) $input->getOption('project');
            $agent = $this->agents->create($folder, $browser->approve(...), $browser->show(...));
            $this->launcher->start($terminal);

            $this->server->publish('ready', ['project' => VisibleText::of((string) realpath($folder))]);
            $output->writeln('Open this address in your browser. It is secret: do not share it.');
            $output->writeln("\n    {$this->server->address()}\n", OutputInterface::OUTPUT_RAW);
            $output->writeln('Press Ctrl+C to stop.');

            while (true) {
                $this->answer($agent, $this->server->next());
            }
        } catch (EngineFailed|\InvalidArgumentException $error) {
            $terminal->error($error->getMessage());

            return Command::FAILURE;
        } finally {
            $this->launcher->stop();
        }
    }

    /**
     * @param array<string, mixed> $message
     *
     * @throws EngineFailed when the page stopped
     */
    private function answer(Agent $agent, array $message): void
    {
        if (($message['type'] ?? '') === 'forget') {
            $agent->forget();
            $this->server->publish('forgotten');
        }
        if (($message['type'] ?? '') !== 'request') {
            return;
        }

        $request = (string) ($message['text'] ?? '');
        $this->server->publish('request', ['text' => VisibleText::of($request)]);
        try {
            $answer = $agent->run($request);
            if ($answer !== null) {
                $this->server->publish('answer', ['text' => VisibleText::of($answer)]);
            }
        } catch (ContextFull) {
            $agent->forget();
            $this->server->publish('stopped', [
                'reason' => 'The conversation was too long. This is a new conversation, ask again.',
            ]);
        } catch (EngineFailed $error) {
            $this->server->publish('stopped', ['reason' => VisibleText::of($error->getMessage())]);
        }
        $this->server->publish('waiting');
    }
}
