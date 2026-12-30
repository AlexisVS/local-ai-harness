<?php

declare(strict_types=1);

namespace LocalAiHarness\Evaluation;

use LocalAiHarness\Agent\Event;
use LocalAiHarness\Agent\Event\Stopped;
use LocalAiHarness\Agent\Event\ToolDenied;
use LocalAiHarness\Agent\Event\ToolFinished;
use LocalAiHarness\Agent\Event\ToolProposed;
use LocalAiHarness\Command\AgentFactory;
use LocalAiHarness\Context\Embedder;
use LocalAiHarness\Engine\ContextFull;
use LocalAiHarness\Engine\Engine;
use LocalAiHarness\Engine\EngineFailed;
use LocalAiHarness\Web\PageFetcher;
use LocalAiHarness\Web\SearxngClient;
use Symfony\Component\Process\Process;

/**
 * Asks something to the real model in a new temporary project, then looks at the result.
 * Everything is approved: nobody is there to correct the model.
 */
final readonly class Evaluation
{
    /** @param PageFetcher|null $pages must not reach the real web: everything is approved here */
    public function __construct(
        private Engine $engine,
        private ?PageFetcher $pages = null,
        private ?Embedder $embedder = null,
        private ?SearxngClient $search = null,
    ) {}

    /** @throws EngineFailed when the engine itself does not work */
    public function try(Task $task, string $request): Trial
    {
        $folder = sys_get_temp_dir() . '/lah-eval-' . bin2hex(random_bytes(8));
        mkdir("{$folder}/project", 0o700, recursive: true);

        try {
            return $this->tryIn($folder, $task, $request);
        } finally {
            new Process(['rm', '-rf', '--', $folder])->run();
        }
    }

    private function tryIn(string $folder, Task $task, string $request): Trial
    {
        self::write($task->before, "{$folder}/project");

        $steps = [];
        $used = [];
        // Deleted files go to the trash of the home folder: here, a temporary one.
        $agent = new AgentFactory(
            $this->engine,
            "{$folder}/home",
            $this->pages,
            $this->embedder,
            $this->search,
        )->create("{$folder}/project", static fn(): bool => true, static function (Event $event) use (
            &$steps,
            &$used,
        ): void {
            $steps[] = match (true) {
                $event instanceof ToolProposed => $event->tool . ' ' . implode(' ', $event->arguments),
                $event instanceof ToolDenied => "refused: {$event->reason}",
                $event instanceof Stopped => "stopped: {$event->reason}",
                default => '',
            };
            if ($event instanceof ToolFinished) {
                $used[] = $event->tool;
            }
        });

        $start = hrtime(true);
        try {
            $answer = (string) $agent->run($request);
        } catch (ContextFull $error) {
            $answer = '';
            $steps[] = $error->getMessage();
        }
        $seconds = (hrtime(true) - $start) / 1e9;
        $steps[] = "answer: {$answer}";

        $passed =
            trim($answer) !== ''
            && self::normalize(self::files("{$folder}/project")) === self::normalize($task->after)
            && ($task->answer === null || preg_match($task->answer, $answer) === 1)
            && match ($task->tool) {
                null => true,
                Task::NO_TOOL => $used === [],
                default => in_array($task->tool, $used, strict: true),
            };

        return new Trial($request, $passed, $seconds, implode("\n", array_filter($steps)));
    }

    /** @param array<string, string> $files */
    private static function write(array $files, string $folder): void
    {
        foreach ($files as $path => $content) {
            $file = "{$folder}/{$path}";
            if (!is_dir(dirname($file))) {
                mkdir(dirname($file), recursive: true);
            }
            file_put_contents($file, $content);
        }
    }

    /** @return array<string, string> */
    private static function files(string $folder): array
    {
        $files = [];
        $all = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS));
        foreach ($all as $file) {
            $path = (string) $file;
            $files[substr($path, strlen($folder) + 1)] = (string) file_get_contents($path);
        }

        return $files;
    }

    /**
     * A forgotten last line break is not worth a failure.
     *
     * @param array<string, string> $files
     *
     * @return array<string, string>
     */
    private static function normalize(array $files): array
    {
        ksort($files);

        return array_map(static fn(string $content): string => rtrim($content, "\n"), $files);
    }
}
