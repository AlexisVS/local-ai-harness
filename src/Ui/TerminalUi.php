<?php

declare(strict_types=1);

namespace LocalAiHarness\Ui;

use LocalAiHarness\Agent\Event;
use LocalAiHarness\Agent\Event\ModelAsked;
use LocalAiHarness\Agent\Event\Stopped;
use LocalAiHarness\Agent\Event\ToolDenied;
use LocalAiHarness\Agent\Event\ToolFinished;
use LocalAiHarness\Agent\Event\ToolProposed;
use LocalAiHarness\Tool\Action;
use Symfony\Component\Console\Exception\ExceptionInterface;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\StreamableInputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ConfirmationQuestion;
use Symfony\Component\Console\Question\Question;

/** Shows the steps of the loop in the terminal. The answer itself is printed by the command. */
final class TerminalUi
{
    private const int PREVIEW_LINES = 12;

    private const string INDENT = '                ';

    private bool $hasStatus = false;

    public function __construct(
        private readonly OutputInterface $output,
    ) {}

    /** Shows a temporary line, replaced by whatever comes next. */
    public function status(string $text): void
    {
        $this->clearStatus();
        if ($this->output->isDecorated()) {
            $this->output->write(self::safe($text));
            $this->hasStatus = true;
        }
    }

    public function clearStatus(): void
    {
        if ($this->hasStatus) {
            $this->output->write("\r\e[K");
            $this->hasStatus = false;
        }
    }

    /** Returns what the user typed, or null at the end of the input. */
    public function ask(InputInterface $input, string $question = ''): ?string
    {
        if (!$input->isInteractive()) {
            return null;
        }

        try {
            // No default value: with one, the end of the input would look like an empty line, forever.
            $answer = new QuestionHelper()->ask(
                $input,
                $this->output,
                new Question("\n<question>{$question}></question> "),
            );
        } catch (ExceptionInterface) {
            return null;
        }

        return is_string($answer) ? trim($answer) : '';
    }

    public function show(Event $event): void
    {
        $this->clearStatus();
        if ($event instanceof ModelAsked) {
            $this->status('thinking...');

            return;
        }

        $line = match (true) {
            $event instanceof ToolProposed => '<comment>model proposes</comment>  '
                . self::safe($event->tool . ' ' . (array_values($event->arguments)[0] ?? '')),
            $event instanceof ToolDenied => '<error>refused</error>         ' . self::safe($event->reason),
            // Reading gives long texts that are meant for the model.
            $event instanceof ToolFinished
                && in_array(
                    $event->tool,
                    ['list_files', 'read_file', 'search_context', 'web_fetch', 'web_search'],
                    strict: true,
                )
                => '<info>done</info>            ' . mb_strlen($event->result) . ' characters sent to the model',
            $event instanceof ToolFinished => '<info>done</info>            '
                . self::safe(self::preview($event->result)),
            $event instanceof Stopped => '<error>stopped</error>         ' . self::safe($event->reason),
            default => null,
        };

        if ($line !== null) {
            $this->output->writeln($line);
        }
    }

    /** Shows everything that the user approves, without cutting anything. */
    public function approve(InputInterface $input, Action $action): bool
    {
        $this->clearStatus();
        if ($action->preview !== '') {
            foreach (explode("\n", rtrim($action->preview, "\n")) as $line) {
                $text = self::INDENT . self::safe($line);
                $this->output->writeln(match ($line[0] ?? '') {
                    '+' => "<fg=green>{$text}</>",
                    '-' => "<fg=red>{$text}</>",
                    default => $text,
                });
            }
        }

        return $this->confirm($input, $action->question);
    }

    /** Only a clear yes from a person counts. Without a terminal, the answer is no. */
    public function confirm(InputInterface $input, string $question): bool
    {
        $this->clearStatus();
        $stream = $input instanceof StreamableInputInterface ? $input->getStream() : null;
        if (!$input->isInteractive() || $stream === null && !stream_isatty(STDIN)) {
            $this->output->writeln('nobody can answer here, so the answer is no');

            return false;
        }

        try {
            return (
                new QuestionHelper()->ask(
                    $input,
                    $this->output,
                    new ConfirmationQuestion("<question>{$question}</question> [y/N] ", false, '/^\s*y(es)?\s*$/i'),
                ) === true
            );
        } catch (ExceptionInterface) {
            return false;
        }
    }

    public function error(string $message): void
    {
        $this->clearStatus();
        $this->output->writeln('<error>error</error>           ' . self::safe($message));
    }

    private static function preview(string $result): string
    {
        $lines = explode("\n", rtrim($result));
        $shown = array_slice($lines, 0, self::PREVIEW_LINES);
        $hidden = count($lines) - count($shown);

        return implode("\n", $shown) . ($hidden > 0 ? "\n... {$hidden} more lines" : '');
    }

    /** Lines after the first are indented, so that they cannot pass for a line of the harness. */
    private static function safe(string $text): string
    {
        return OutputFormatter::escape(str_replace("\n", "\n" . self::INDENT, VisibleText::of($text)));
    }
}
