<?php

declare(strict_types=1);

namespace LocalAiHarness\Command;

use LocalAiHarness\Doctor\Check;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'doctor', description: 'Check that everything the harness needs is ready')]
final class DoctorCommand extends Command
{
    /** @param list<Check> $checks */
    public function __construct(
        private readonly array $checks,
    ) {
        parent::__construct();
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $allOk = true;

        foreach ($this->checks as $check) {
            $result = $check->run();
            $allOk = $allOk && $result->ok;
            $output->writeln(sprintf(
                '%s %-11s %s',
                $result->ok ? '<info>ok  </info>' : '<error>FAIL</error>',
                $result->name,
                OutputFormatter::escape($result->detail),
            ));
        }

        return $allOk ? Command::SUCCESS : Command::FAILURE;
    }
}
