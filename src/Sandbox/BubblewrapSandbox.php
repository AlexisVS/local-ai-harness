<?php

declare(strict_types=1);

namespace LocalAiHarness\Sandbox;

use LocalAiHarness\Policy\ProtectedFiles;
use LocalAiHarness\Runtime\Runtime;
use Symfony\Component\Process\Exception\ExceptionInterface;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/**
 * Runs a command that sees only the system programs and a throwaway copy of the project.
 *
 * There is no fallback: without a sandbox, nothing runs.
 */
final readonly class BubblewrapSandbox
{
    private const string HOMEBREW = '/home/linuxbrew/.linuxbrew';

    /** The start says what happened, the end often holds the result: keep both. */
    private const int START_CHARACTERS = 100_000;
    private const int END_CHARACTERS = 100_000;

    /**
     * Runs the command ($1), then prints a marker ($2) and what changed in the copy.
     * This is only information for the user: the protection does not depend on it.
     */
    private const string REPORT = <<<'SH'
        list() { find . | sed 's|^\./||' | sort; }
        list > /tmp/.before; touch /tmp/.start; sleep 0.01
        /bin/sh -c "$1"
        code=$?
        {
            list > /tmp/.after
            comm -13 /tmp/.before /tmp/.after > /tmp/.created
            comm -23 /tmp/.before /tmp/.after > /tmp/.deleted
            find . -type f -newer /tmp/.start | sed 's|^\./||' | sort | comm -23 - /tmp/.created > /tmp/.changed
            echo "$2"
            for kind in created changed deleted; do
                head -n 5 "/tmp/.$kind" | sed "s|^|$kind |"
                more=$(($(wc -l < "/tmp/.$kind") - 5))
                [ "$more" -gt 0 ] && echo "$kind $more more"
            done
        } 2> /dev/null
        exit "$code"
        SH;

    public function __construct(
        private string $project,
        private Runtime $runtime = new Runtime(),
        public int $timeout = 30,
    ) {}

    public function run(string $command): SandboxResult
    {
        $sandbox = $this->arguments();
        $this->checkThatItStarts($sandbox);

        $output = '';
        $timedOut = false;
        $marker = 'report-' . bin2hex(random_bytes(16));
        $process = new Process([
            ...$sandbox,
            '/bin/sh',
            '-c',
            self::REPORT,
            'sh',
            $command,
            $marker,
        ], timeout: $this->timeout);
        // Without this, a command that prints forever would fill the memory of the harness.
        $process->disableOutput();

        try {
            $process->run(static function (string $_type, string $data) use (&$output): void {
                $output = self::shorten($output . $data);
            });
        } catch (ProcessTimedOutException) {
            $timedOut = true;
        } catch (ExceptionInterface $error) {
            throw new SandboxFailed($error->getMessage(), previous: $error);
        }

        [$output, $report] = [...explode("{$marker}\n", $output, 2), ''];
        $changes = array_values(array_filter(explode("\n", mb_scrub($report, 'UTF-8'))));

        return new SandboxResult($process->getExitCode(), self::cut($output), $timedOut, $changes);
    }

    /** @param list<string> $sandbox */
    private function checkThatItStarts(array $sandbox): void
    {
        try {
            $process = new Process([...$sandbox, '/bin/sh', '-c', 'echo ready'], timeout: 10);
            $process->run();
        } catch (ExceptionInterface $error) {
            throw new SandboxFailed($error->getMessage(), previous: $error);
        }

        if (trim($process->getOutput()) !== 'ready') {
            throw new SandboxFailed($process->getExitCode() === 127 ? 'not found' : trim($process->getErrorOutput()));
        }
    }

    /** @return list<string> */
    private function arguments(): array
    {
        $arguments = [
            $this->runtime->sandbox(),
            // New namespaces for everything: files, processes, users, and a network with nothing in it.
            '--unshare-user',
            '--unshare-all',
            '--disable-userns',
            '--die-with-parent',
            '--new-session',
            // The environment often holds passwords and tokens.
            '--clearenv',
            ...['--setenv', 'PATH', '/opt/harness:' . self::HOMEBREW . '/bin:/usr/local/bin:/usr/bin:/bin'],
            ...['--setenv', 'HOME', '/tmp'],
            ...['--setenv', 'LANG', 'C.UTF-8'],
            // System programs, read-only.
            ...['--ro-bind', '/usr', '/usr'],
            // So that PHP commands work even where PHP is not installed.
            ...['--ro-bind-try', "{$this->runtime->folder}/bin", '/opt/harness'],
            ...['--ro-bind-try', '/etc/alternatives', '/etc/alternatives'],
            ...['--ro-bind-try', '/etc/ld.so.cache', '/etc/ld.so.cache'],
        ];

        foreach (['/bin', '/sbin', '/lib', '/lib64'] as $folder) {
            if (is_link($folder)) {
                array_push($arguments, '--symlink', (string) readlink($folder), $folder);
                continue;
            }
            array_push($arguments, '--ro-bind-try', $folder, $folder);
        }

        foreach (['bin', 'Cellar', 'lib', 'opt', 'share'] as $folder) {
            $path = self::HOMEBREW . "/{$folder}";
            array_push($arguments, '--ro-bind-try', $path, $path);
        }

        array_push($arguments, '--proc', '/proc', '--dev', '/dev', '--tmpfs', '/tmp');

        // The project is read from the disk, but every change goes to memory and is lost at the end.
        array_push($arguments, '--overlay-src', $this->project, '--tmp-overlay', '/work', '--chdir', '/work');

        foreach (ProtectedFiles::in($this->project) as $path) {
            is_dir("{$this->project}/{$path}")
                ? array_push($arguments, '--tmpfs', "/work/{$path}")
                : array_push($arguments, '--ro-bind', '/dev/null', "/work/{$path}");
        }

        return [...$arguments, '--'];
    }

    /** Keeps enough bytes for cut(), whatever the size of the characters. */
    private static function shorten(string $output): string
    {
        $start = self::START_CHARACTERS * 4;
        $end = self::END_CHARACTERS * 4;

        return strlen($output) > (($start + $end) * 4) ? substr($output, 0, $start) . substr($output, -$end) : $output;
    }

    private static function cut(string $output): string
    {
        $text = mb_scrub($output, 'UTF-8');

        return mb_strlen($text, 'UTF-8') > (self::START_CHARACTERS + self::END_CHARACTERS)
            ? mb_substr($text, 0, self::START_CHARACTERS, 'UTF-8')
            . "\n[output cut here: it is too long]\n"
            . mb_substr($text, -self::END_CHARACTERS, encoding: 'UTF-8')
            : $text;
    }
}
