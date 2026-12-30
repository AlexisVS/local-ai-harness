<?php

declare(strict_types=1);

namespace LocalAiHarness\Command;

use LocalAiHarness\Engine\EngineFailed;
use LocalAiHarness\Evaluation\Evaluation;
use LocalAiHarness\Evaluation\Task;
use LocalAiHarness\Evaluation\Trial;
use LocalAiHarness\Ui\TerminalUi;
use LocalAiHarness\Ui\VisibleText;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'eval', description: 'Measure what the real model can do, in temporary projects')]
final class EvalCommand extends Command
{
    /** @param list<Task> $tasks */
    public function __construct(
        private readonly Evaluation $evaluation,
        private readonly EngineLauncher $launcher,
        private readonly array $tasks,
    ) {
        parent::__construct();
    }

    #[\Override]
    protected function configure(): void
    {
        $this->addArgument('task', InputArgument::OPTIONAL, 'Only the tasks whose name contains this');
        $this->setHelp('Shows the failures. Add -v to see every trial.');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $ui = new TerminalUi($output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output);
        $wanted = (string) $input->getArgument('task');
        $tasks = array_filter(
            $this->tasks,
            static fn(Task $task): bool => $wanted === '' || stripos($task->name, $wanted) !== false,
        );
        if ($tasks === []) {
            $ui->error('Unknown task. Choose among: ' . implode(', ', array_column($this->tasks, 'name')));

            return Command::FAILURE;
        }

        try {
            $this->launcher->start($input, $ui);
            $output->writeln(['| Task | Passed | Average time |', '|---|---|---|'], OutputInterface::OUTPUT_RAW);
            $all = [];
            foreach ($tasks as $task) {
                $trials = [];
                foreach ($task->requests as $number => $request) {
                    $ui->status("{$task->name}, " . ($number + 1) . '/' . count($task->requests));
                    $trials[] = $this->evaluation->try($task, $request);
                }
                $ui->clearStatus();
                $output->writeln(self::row($task->name, self::score($trials), $trials), OutputInterface::OUTPUT_RAW);
                $all = [...$all, ...$trials];
            }
        } catch (EngineFailed $error) {
            $ui->error($error->getMessage());

            return Command::FAILURE;
        } finally {
            $this->launcher->stop();
        }

        $output->writeln(self::row('**Total**', '**' . self::score($all) . '**', $all), OutputInterface::OUTPUT_RAW);
        foreach ($all as $trial) {
            if ($trial->passed && !$output->isVerbose()) {
                continue;
            }
            $result = $trial->passed ? 'passed' : 'FAILED';
            $text = "\n{$result}: {$trial->request}\n    " . str_replace("\n", "\n    ", $trial->steps);
            $output->writeln(VisibleText::of($text), OutputInterface::OUTPUT_RAW);
        }

        return Command::SUCCESS;
    }

    /** @param list<Trial> $trials */
    private static function score(array $trials): string
    {
        return count(array_filter($trials, static fn(Trial $trial): bool => $trial->passed)) . '/' . count($trials);
    }

    /** @param list<Trial> $trials */
    private static function row(string $name, string $score, array $trials): string
    {
        $average = array_sum(array_column($trials, 'seconds')) / max(1, count($trials));

        return sprintf('| %s | %s | %.0f s |', $name, $score, $average);
    }
}
