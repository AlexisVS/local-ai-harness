<?php

declare(strict_types=1);

namespace LocalAiHarness\Agent;

use LocalAiHarness\Agent\Event\AnswerReceived;
use LocalAiHarness\Agent\Event\ModelAsked;
use LocalAiHarness\Agent\Event\Stopped;
use LocalAiHarness\Agent\Event\ToolDenied;
use LocalAiHarness\Agent\Event\ToolFinished;
use LocalAiHarness\Agent\Event\ToolProposed;
use LocalAiHarness\Engine\Engine;
use LocalAiHarness\Engine\Reply;
use LocalAiHarness\Engine\ToolCall;
use LocalAiHarness\Policy\Decision;
use LocalAiHarness\Policy\Policy;
use LocalAiHarness\Tool\Action;
use LocalAiHarness\Tool\ToolFailed;
use LocalAiHarness\Tool\ToolRegistry;

/**
 * The loop: ask the model, check what it proposes, do it, give it the result, and start again.
 */
final class Agent
{
    private const int MAX_STEPS = 8;
    private const int MAX_REPEATS = 3;

    /** Short and constant: the engine keeps it in its cache instead of reading it at every step. */
    private const string PROMPT =
        'You are a coding assistant working in a project folder. Use the tools to act. '
            . 'Paths are relative to the project. Answer briefly, in the language of the user.';

    private const array SCHEMA = [
        'type' => 'object',
        'properties' => [
            'title' => ['type' => 'string'],
            'summary' => ['type' => 'string'],
            'steps' => ['type' => 'array', 'items' => ['type' => 'string'], 'maxItems' => 5],
        ],
        'required' => ['title', 'summary', 'steps'],
        'additionalProperties' => false,
    ];

    /** @var list<array<string, mixed>> what was said so far, without the requests that failed */
    private array $conversation;

    /**
     * @param \Closure(Action): bool $approve asks the user
     * @param \Closure(Event): void $listener
     */
    public function __construct(
        private readonly Engine $engine,
        private readonly ToolRegistry $tools,
        private readonly Policy $policy,
        private readonly \Closure $approve,
        private readonly \Closure $listener,
    ) {
        $this->forget();
    }

    /** Starts a new conversation. */
    public function forget(): void
    {
        $this->conversation = [['role' => 'system', 'content' => self::PROMPT]];
    }

    /** Returns the answer, or null if the loop had to stop. */
    public function run(string $request, bool $structured = false): ?string
    {
        $messages = $this->conversation;
        $messages[] = ['role' => 'user', 'content' => $request];
        $seen = [];

        for ($step = 0; $step < self::MAX_STEPS; $step++) {
            ($this->listener)(new ModelAsked());
            $reply = $this->engine->chat($messages, $this->tools->definitions());

            if ($reply->cutOff) {
                return $this->stop('The answer was cut off because it was too long. Nothing was done.');
            }

            if ($reply->toolCalls === []) {
                // The model sometimes writes its call in the text, where the engine does not see it.
                if (str_contains($reply->text, '<tool_call>')) {
                    $messages[] = ['role' => 'assistant', 'content' => self::withoutMarkers($reply->text)];
                    $messages[] = ['role' => 'user', 'content' => 'Your tool call was not valid. Try again.'];
                    continue;
                }

                return $this->answer($messages, $reply->text, $structured);
            }

            $messages[] = self::proposal($reply);
            foreach ($reply->toolCalls as $call) {
                $key = $call->name . $call->arguments;
                $seen[$key] = ($seen[$key] ?? 0) + 1;
                if ($seen[$key] === self::MAX_REPEATS) {
                    return $this->stop('The model proposed the same action ' . self::MAX_REPEATS . ' times.');
                }

                $messages[] = [
                    'role' => 'tool',
                    'tool_call_id' => $call->id,
                    'content' => self::withoutMarkers($this->handle($call)),
                ];
            }
        }

        return $this->stop('No answer after ' . self::MAX_STEPS . ' steps.');
    }

    /** Checks one proposed action, does it if it is allowed, and returns what the model will read. */
    private function handle(ToolCall $call): string
    {
        try {
            $arguments = $this->tools->arguments($call);
            ($this->listener)(new ToolProposed($call->name, $arguments));

            $decision = $this->policy->decide($call->name);
            if ($decision === Decision::Deny) {
                throw new ToolFailed('This action is not allowed.');
            }

            $action = $this->tools->prepare($call->name, $arguments);
            if ($decision === Decision::Ask && !($this->approve)($action)) {
                throw new ToolFailed('The user said no.');
            }

            $result = ($action->run)();
        } catch (ToolFailed $error) {
            ($this->listener)(new ToolDenied($call->name, $error->getMessage()));

            return 'Error: ' . $error->getMessage();
        }

        ($this->listener)(new ToolFinished($call->name, $result));

        return $result;
    }

    /** @param list<array<string, mixed>> $messages */
    private function answer(array $messages, string $text, bool $structured): ?string
    {
        if (trim($text) === '') {
            return $this->stop('The model gave an empty answer.');
        }

        if ($structured) {
            $messages[] = ['role' => 'assistant', 'content' => $text];
            $messages[] = ['role' => 'user', 'content' => 'Give this answer again as JSON.'];
            ($this->listener)(new ModelAsked());
            $reply = $this->engine->chat($messages, schema: self::SCHEMA);
            $text = $reply->text;

            if ($reply->cutOff || !json_validate($text)) {
                return $this->stop('The model did not give valid JSON.');
            }
        }

        $this->conversation = [...$messages, ['role' => 'assistant', 'content' => $text]];
        ($this->listener)(new AnswerReceived($text));

        return $text;
    }

    private function stop(string $reason): null
    {
        ($this->listener)(new Stopped($reason));

        return null;
    }

    /** @return array<string, mixed> */
    private static function proposal(Reply $reply): array
    {
        return [
            'role' => 'assistant',
            'content' => $reply->text,
            'tool_calls' => array_map(
                static fn(ToolCall $call): array => [
                    'id' => $call->id,
                    'type' => 'function',
                    'function' => [
                        'name' => $call->name,
                        // The engine reads this JSON again at the next step, and fails if it is broken.
                        'arguments' => is_array(json_decode($call->arguments, associative: true))
                            ? $call->arguments
                            : '{}',
                    ],
                ],
                $reply->toolCalls,
            ),
        ];
    }

    /** "<|im_start|>" and similar markers separate the messages: a file must not be able to imitate them. */
    private static function withoutMarkers(string $text): string
    {
        return str_replace(['<|', '<tool_call>'], ['< |', '< tool_call>'], $text);
    }
}
