# local-ai-harness

A small harness around a local AI model: the model can read files, write files and run commands, and the harness decides
what it is allowed to do.

**The model proposes, the harness decides.**

It can list, read, create, change and delete files, and run commands. Each step is explained in [`docs/`](docs/).

## Try it

You need Linux x86_64, Podman and bubblewrap. [Build the file](#development), then type `harness` in a project folder:

```text
$ harness
> What is the bug in src/calculator.php?
model proposes  read_file src/calculator.php
```

It starts the engine by itself, and stops it when you leave. The first time, it asks before downloading about 2.2 GB.

## How it will work

1. You type a request in the terminal.
2. The model answers, or proposes an action.
3. The harness checks the action, then allows it, asks you, or refuses it.
4. The harness runs the action, sends the result back to the model and shows every step.

```text
You -> Harness (PHP, on the host) -> Engine (llama-server, in a Podman container)
              |
              +-> Approved command -> bubblewrap (throwaway copy of the project, no network)
```

## Tools given to the model

| Tool          | Rule                                                                  |
|---------------|-----------------------------------------------------------------------|
| List files    | Allowed, inside the project folder only                               |
| Read a file   | Allowed, inside the project folder only                               |
| Write a file  | Shows the changes and asks, inside the project only                   |
| Delete a file | Asks, then moves it to a trash folder                                 |
| Run a command | Asks, then runs in a sandbox on a throwaway copy: changes are not kept |

A command never changes the real files, even an approved `rm -rf`. Only the write and delete tools do.

The rules live in the code, not in the prompt: they must hold whatever the model answers.

## What the model can do

Measured with `harness eval`: ten small tasks, each asked in five different ways, on a laptop without a graphics card.

| Task | Passed | Average time |
|---|---|---|
| Answer without a tool | 3/5 | 2 s |
| List the files | 5/5 | 5 s |
| Find a fact in a file | 5/5 | 7 s |
| Find a bug | 5/5 | 8 s |
| Create a file | 5/5 | 4 s |
| Fix a function | 3/5 | 11 s |
| Add a line | 5/5 | 7 s |
| Delete a file | 5/5 | 4 s |
| Run a function | 3/5 | 9 s |
| Count with a command | 5/5 | 4 s |
| **Total** | **44/50** | 6 s |

The files are tiny: this says nothing about real projects. The failures are explained in
[`docs/07-evaluation.md`](docs/07-evaluation.md).

## Stack

| Part            | Choice                                                         |
|-----------------|----------------------------------------------------------------|
| Model           | Qwen3.5-2B, 4-bit GGUF (Apache 2.0)                            |
| Engine          | `llama-server` (llama.cpp), CPU only, in a Podman container    |
| Language        | PHP 8.6+                                                       |
| Libraries       | `symfony/console`, `symfony/http-client`, `symfony/process`    |
| Command sandbox | bubblewrap                                                     |
| Tests           | Pest                                                           |
| Code quality    | Mago                                                           |
| Distribution    | One Linux x86_64 file containing PHP and the harness           |

The engine address, the model name and the limits will be configurable.

## Development

Requires PHP 8.6, Composer, Podman and bubblewrap.

```bash
composer install
bin/harness doctor
bin/harness chat --project playground

vendor/bin/pest           # tests
vendor/bin/mago lint      # code quality
vendor/bin/mago analyze   # types
bin/harness eval          # what the real model can do

tools/build-php.sh        # once: compile the embedded PHP, in a container
tools/build.sh            # build dist/harness
ln -s "$PWD/dist/harness" ~/.local/bin/harness   # type "harness" anywhere
```

## Scope

### Version 1

- Terminal interface
- Agent loop with a maximum number of steps
- The five tools above, with their rules
- One configuration file
- Pest tests for the rules, using fake model answers
- A `playground/` folder, the only target of real trials, run in a throwaway container when they are dangerous
- Ten small tasks, each asked in five ways, to evaluate the real model

### Later

- Security evaluation with an "abliterated" model, one that no longer refuses requests, to check that the protection
  comes from the harness and not from the model
- Live web page, with FrankenPHP, then Mercure if needed

### Out of scope for now

MCP, multiple agents, web access, memory between sessions.

## Limits

- The model is very small and will make mistakes. It suits short tasks, not real software development.
- The sandbox is meant to reduce accidents. It is not a guarantee against a determined attacker.
- You are talking to an AI: check what it proposes before you approve it.

## License

[MIT](LICENSE)
