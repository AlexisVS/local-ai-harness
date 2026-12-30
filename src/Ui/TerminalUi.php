<?php

declare(strict_types=1);

namespace LocalAiHarness\Ui;

use LocalAiHarness\Agent\Event;
use LocalAiHarness\Agent\Event\Stopped;
use LocalAiHarness\Agent\Event\ToolDenied;
use LocalAiHarness\Agent\Event\ToolFinished;
use LocalAiHarness\Agent\Event\ToolProposed;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Output\OutputInterface;

/** Shows the steps of the loop in the terminal. The answer itself is printed by the command. */
final readonly class TerminalUi
{
    public function __construct(
        private OutputInterface $output,
    ) {}

    public function show(Event $event): void
    {
        $line = match (true) {
            $event instanceof ToolProposed => '<comment>model proposes</comment>  '
                . self::safe("{$event->tool} " . implode(' ', $event->arguments)),
            $event instanceof ToolDenied => '<error>refused</error>         ' . self::safe($event->reason),
            $event instanceof ToolFinished => '<info>done</info>            '
                . mb_strlen($event->result)
                . ' characters sent to the model',
            $event instanceof Stopped => '<error>stopped</error>         ' . self::safe($event->reason),
            default => null,
        };

        if ($line !== null) {
            $this->output->writeln($line);
        }
    }

    public function error(string $message): void
    {
        $this->output->writeln('<error>error</error>           ' . self::safe($message));
    }

    private static function safe(string $text): string
    {
        return OutputFormatter::escape(VisibleText::of($text));
    }
}
