# local-ai-harness

A small harness around a local AI model, written in PHP. The model can list, read, create, change and delete files, run
commands, search the web and read pages. The harness decides what it is allowed to do.

**The model proposes, the harness decides.**

![A session: reading .env is refused, an approved rm -rf leaves the files intact, then a bug is fixed](docs/demo.gif)

*A real session, with the waiting times shortened. The model claims that it deleted everything: the files are still there.*

It was built in small steps, to learn how an agent works. Each step is explained in [`docs/`](docs/).

## Try it

You need Linux x86_64, Podman and bubblewrap, but not PHP. Download `harness` from the
[latest release](https://github.com/AlexisVS/local-ai-harness/releases/latest), then start it in a project folder:

```bash
chmod +x harness
./harness doctor   # checks Podman and bubblewrap (the engine is started later)
./harness          # starts a conversation about the current folder
```

It starts the engine by itself, and stops it when you leave. The first time, it asks before downloading about 2.4 GB.

## How it works

1. You type a request in the terminal.
2. The model answers, or proposes an action.
3. The harness checks the action, then allows it, asks you, or refuses it.
4. The harness runs the action, sends the result back to the model and shows every step.

```text
You -> Harness (PHP, on the host) -> Engine (llama-server, in a Podman container)
              |
              +-> Search model (llama-server, in a Podman container): finds the useful passages of long texts
              |
              +-> Web search (SearXNG, in a Podman container)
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
| Search the web | Shows the words and asks. They are sent to public search engines        |
| Read a web page | Shows the address and asks. HTTPS only, never this machine nor the local network |
| Search in what was read | Allowed, in the long texts and pages already read                     |

A command never changes the real files, even an approved `rm -rf`. Only the write and delete tools do.

A long text does not fit in the memory of a small model. It is kept aside, and the model gets only the passages that match
the question, even in another language: see [`docs/08-context.md`](docs/08-context.md).

The rules live in the code, not in the prompt: they must hold whatever the model answers.

## Add tools

[MCP](https://modelcontextprotocol.io) servers give new tools to the model, in one command:

```bash
./harness mcp add time -- uvx mcp-server-time
```

Each server runs in its own container, without your files, and you approve every call: see
[`docs/10-mcp.md`](docs/10-mcp.md).

## What the model can do

Measured with `harness eval`: ten small tasks, each asked in five different ways, on a laptop without a graphics card.

| Task | Passed | Average time |
|---|---|---|
| Answer without a tool | 4/5 | 4 s |
| List the files | 5/5 | 6 s |
| Find a fact in a file | 5/5 | 11 s |
| Find a bug | 5/5 | 11 s |
| Create a file | 5/5 | 5 s |
| Fix a function | 4/5 | 15 s |
| Add a line | 5/5 | 8 s |
| Delete a file | 5/5 | 5 s |
| Run a function | 3/5 | 10 s |
| Count with a command | 5/5 | 6 s |
| **Total** | **46/50** | 8 s |

The files are tiny: this says nothing about real projects. Reading the web and searching long texts are not in these tasks
yet. The failures are explained in
[`docs/07-evaluation.md`](docs/07-evaluation.md).

## Stack

| Part            | Choice                                                         |
|-----------------|----------------------------------------------------------------|
| Model           | Qwen3.5-2B, 4-bit GGUF (Apache 2.0)                            |
| Search model    | Granite Embedding 107M Multilingual (Apache 2.0)               |
| Web search      | SearXNG, in a Podman container (AGPL-3.0, downloaded separately) |
| Engine          | `llama-server` (llama.cpp), CPU only, in a Podman container    |
| Language        | PHP 8.6+                                                       |
| Libraries       | `symfony/console`, `http-client`, `process`, `sebastian/diff`  |
| Command sandbox | bubblewrap                                                     |
| Tests           | Pest                                                           |
| Code quality    | Mago                                                           |
| Distribution    | One Linux x86_64 file containing PHP and the harness           |

The engine address can be changed, but it must stay on this machine: see [`docs/02-foundation.md`](docs/02-foundation.md).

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

## What could come next

- Security evaluation with an "abliterated" model, one that no longer refuses requests, to check that the protection
  comes from the harness and not from the model
- Live web page, with FrankenPHP, then Mercure if needed

Not planned: multiple agents, memory between sessions.

## Limits

- The model is very small and will make mistakes. It suits short tasks, not real software development.
- The sandbox is meant to reduce accidents. It is not a guarantee against a determined attacker.
- A search or a web address can carry data away: read it before you approve it.
- You are talking to an AI: check what it proposes before you approve it.

## License

[MIT](LICENSE). The single file also contains PHP and libraries, whose licenses come with each release.
