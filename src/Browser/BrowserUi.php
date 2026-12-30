<?php

declare(strict_types=1);

namespace LocalAiHarness\Browser;

use LocalAiHarness\Agent\Event;
use LocalAiHarness\Agent\Event\ModelAsked;
use LocalAiHarness\Agent\Event\Stopped;
use LocalAiHarness\Agent\Event\ToolDenied;
use LocalAiHarness\Agent\Event\ToolFinished;
use LocalAiHarness\Agent\Event\ToolProposed;
use LocalAiHarness\Engine\EngineFailed;
use LocalAiHarness\Tool\Action;
use LocalAiHarness\Ui\VisibleText;

/** Shows the steps of the loop in the web page, like TerminalUi does in the terminal. */
final readonly class BrowserUi
{
    /** @param (\Closure(): string)|null $newId */
    public function __construct(
        private BrowserServer $server,
        private ?\Closure $newId = null,
    ) {}

    /** @throws EngineFailed */
    public function show(Event $event): void
    {
        match (true) {
            $event instanceof ModelAsked => $this->server->publish('thinking'),
            $event instanceof ToolProposed => $this->server->publish('proposed', [
                'tool' => $event->tool,
                'detail' => VisibleText::of(array_values($event->arguments)[0] ?? ''),
            ]),
            $event instanceof ToolDenied => $this->server->publish('denied', [
                'reason' => VisibleText::of($event->reason),
            ]),
            $event instanceof ToolFinished => $this->server->publish('finished', [
                'result' => VisibleText::of($event->summary()),
            ]),
            $event instanceof Stopped => $this->server->publish('stopped', [
                'reason' => VisibleText::of($event->reason),
            ]),
            // The command sends the answer.
            default => null,
        };
    }

    /**
     * Shows everything that the user approves, and waits for the answer to this question only.
     *
     * @throws EngineFailed
     */
    public function approve(Action $action): bool
    {
        $id = $this->newId === null ? bin2hex(random_bytes(8)) : ($this->newId)();
        $this->server->publish('approval', [
            'id' => $id,
            'question' => VisibleText::of($action->question),
            'preview' => VisibleText::of(rtrim($action->preview, "\n")),
        ]);

        do {
            $message = $this->server->next();
        } while (($message['type'] ?? '') !== 'decision' || ($message['id'] ?? '') !== $id);

        $allowed = ($message['allowed'] ?? false) === true;
        $this->server->publish('decided', ['id' => $id, 'allowed' => $allowed]);

        return $allowed;
    }
}
