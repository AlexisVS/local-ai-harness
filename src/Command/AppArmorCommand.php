<?php

declare(strict_types=1);

namespace LocalAiHarness\Command;

use LocalAiHarness\Runtime\Runtime;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/** Ubuntu does not let programs create a sandbox, unless the administrator installs a rule for them. */
#[AsCommand(name: 'apparmor', description: 'Print the rule that allows the sandbox on Ubuntu')]
final class AppArmorCommand extends Command
{
    /** The programs named here are not restricted by AppArmor, as before Ubuntu 23.10. */
    private const string RULE = <<<'RULE'
        # Lets local-ai-harness isolate the programs that it runs.
        abi <abi/4.0>,
        include <tunables/global>

        profile local-ai-harness "%s/*/bin/{bwrap,pasta,pasta.avx2}" flags=(unconfined) {
          userns,
        }
        RULE;

    public function __construct(
        private readonly Runtime $runtime = new Runtime(),
    ) {
        parent::__construct();
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $versions = dirname($this->runtime->folder);
        // Other characters have a meaning in a rule.
        if (preg_match('#^/[\w ./+-]+$#uD', $versions) !== 1) {
            $output->writeln('The path of the harness has characters that a rule cannot contain.');

            return Command::FAILURE;
        }
        $output->writeln(sprintf(self::RULE, $versions), OutputInterface::OUTPUT_RAW);

        return Command::SUCCESS;
    }
}
