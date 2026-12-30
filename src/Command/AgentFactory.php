<?php

declare(strict_types=1);

namespace LocalAiHarness\Command;

use LocalAiHarness\Agent\Agent;
use LocalAiHarness\Agent\Event;
use LocalAiHarness\Context\ContextStore;
use LocalAiHarness\Context\Embedder;
use LocalAiHarness\Context\LongText;
use LocalAiHarness\Engine\Engine;
use LocalAiHarness\Mcp\McpServers;
use LocalAiHarness\Policy\PathGuard;
use LocalAiHarness\Policy\Policy;
use LocalAiHarness\Sandbox\BubblewrapSandbox;
use LocalAiHarness\Tool\Action;
use LocalAiHarness\Tool\DeleteFile;
use LocalAiHarness\Tool\ListFiles;
use LocalAiHarness\Tool\ReadFile;
use LocalAiHarness\Tool\RunShell;
use LocalAiHarness\Tool\SearchContext;
use LocalAiHarness\Tool\ToolRegistry;
use LocalAiHarness\Tool\WebFetch;
use LocalAiHarness\Tool\WebSearch;
use LocalAiHarness\Tool\WriteFile;
use LocalAiHarness\Web\PageFetcher;
use LocalAiHarness\Web\SearxngClient;

/** Puts the pieces together for one project. */
final readonly class AgentFactory
{
    /** @param Embedder|null $embedder turns the context mode on */
    public function __construct(
        private Engine $engine,
        private string $home,
        private ?PageFetcher $pages = null,
        private ?Embedder $embedder = null,
        private ?SearxngClient $search = null,
        private ?McpServers $mcp = null,
    ) {}

    /**
     * @param \Closure(Action): bool $approve
     * @param \Closure(Event): void $listener
     *
     * @throws \InvalidArgumentException when the folder cannot be used
     */
    public function create(string $folder, \Closure $approve, \Closure $listener): Agent
    {
        $guard = new PathGuard($folder);

        // The model can read the whole project: a home folder holds SSH keys, mail, passwords...
        if (str_starts_with(rtrim($this->home, '/') . '/', rtrim($guard->project, '/') . '/')) {
            throw new \InvalidArgumentException("This folder is too broad, open a project instead: {$guard->project}");
        }

        $store = $this->embedder === null ? null : new ContextStore($this->embedder);
        $longText = new LongText($store);

        return new Agent(
            $this->engine,
            new ToolRegistry([
                new ListFiles($guard),
                new ReadFile($guard, $longText),
                new WriteFile($guard),
                new DeleteFile($guard, "{$this->home}/.local/state/local-ai-harness/trash"),
                new RunShell(new BubblewrapSandbox($guard->project), $longText),
                ...($this->search === null ? [] : [new WebSearch($this->search)]),
                ...($this->pages === null ? [] : [new WebFetch($this->pages, $longText, $store)]),
                ...($this->mcp?->tools($longText) ?? []),
                ...($store === null ? [] : [new SearchContext($store)]),
            ]),
            new Policy(),
            $approve,
            $listener,
            $store,
        );
    }
}
