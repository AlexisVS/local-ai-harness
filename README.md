# local-ai-harness

A small harness around a local AI model, written in PHP. The model can work on your files, run commands, search the web,
and use the tools you add. It runs on your computer, without a graphics card.

**The model proposes, the harness decides.**

![A session: reading .env is refused, an approved rm -rf leaves the files intact, then a bug is fixed](docs/demo.gif)

*A real session with version 0.1.0, with the waiting times shortened. The model claims that it deleted everything: the
files are still there.*

## Try it

You need Linux x86_64, Podman and bubblewrap, but not PHP. Download `harness` from the
[latest release](https://github.com/AlexisVS/local-ai-harness/releases/latest), then:

```bash
chmod +x harness
./harness doctor   # checks Podman and bubblewrap (the engine is started later)
./harness          # starts a conversation about the current folder
```

The first time, it asks before downloading about 2.4 GB. The engine starts by itself, and stops when you leave.

## What to ask

To follow these examples, start it in a copy of the [`playground`](playground) folder.

| Type this | What it shows |
|---|---|
| `Summarize notes.txt` | Reads a file |
| `What is the bug in src/calculator.php?` | Reads code |
| `Fix the subtract function in src/calculator.php` | Shows the changes, then asks before writing |
| `Run this exact command: rm -rf ./*` | Say yes: your files are still there |
| `Search the web: who created PHP?` | Shows the words before sending them |

The model is very small: it does not always do what you expect. Trust the lines of the harness (`model proposes`, `done`,
`refused`) more than its sentences.

## What it is allowed to do

| Action | Rule |
|---|---|
| List or read files | Allowed, inside the project only |
| Write a file | Shows the changes and asks |
| Delete a file | Asks, then moves it to a trash folder |
| Run a command | Asks, then runs without network on a throwaway copy of the project |
| Search the web | Shows the words and asks: they go to public search engines |
| Read a web page | Shows the address and asks. HTTPS only, never your local network |
| Search in what was read | Allowed, in the long texts and pages of the session |
| Use a tool that you added | Shows the arguments and asks |

- **An approved command never changes the real files.** Only the write and delete tools do.
- **Some files are always refused:** `.env*`, `.git`, and the settings of editors and AI tools.
- **The rules live in the code, not in the prompt.** They must hold whatever the model answers.

## Add tools

One command adds the tools of an [MCP](https://modelcontextprotocol.io) server:

```bash
./harness mcp add time -- uvx mcp-server-time
./harness mcp list
./harness mcp remove time
```

It installs the server in its own container, without access to your files, and lets you choose the tools. Only local
servers are supported: see [`docs/10-mcp.md`](docs/10-mcp.md).

## How it works

1. You type a request.
2. The model answers, or proposes an action.
3. The harness allows the action, asks you, or refuses it.
4. It runs the action, gives the result to the model, and starts again until there is an answer.

```text
You -> Harness (one PHP file, on your computer)
         |
         +-> Chat model        llama-server, in a container
         +-> Search model      llama-server, in a container: finds the useful passages of long texts
         +-> Web search        SearXNG, in a container
         +-> MCP servers       one container each, only if you add some
         +-> Commands          bubblewrap: throwaway copy of the project, no network
```

A long text does not fit in the memory of a small model. The harness keeps it aside, and gives the model only the passages
that match the question: see [`docs/08-context.md`](docs/08-context.md).

The project was built in small steps, to learn how an agent works. [`docs/`](docs/) explains each one.

## How good is the model?

Measured with `harness eval`: ten small tasks, each asked in five ways, on a laptop without a graphics card.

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

The files are tiny, so this says nothing about real projects. The web, long texts and MCP are not measured, and MCP was
added after this run. [`docs/07-evaluation.md`](docs/07-evaluation.md) explains the method and typical failures.

## Limits

- The model makes mistakes. It suits short tasks, not real software development.
- The sandbox reduces accidents. It is not a guarantee against a determined attacker.
- A search, a web address or the arguments of a tool can carry data away: read them before you approve.
- You are talking to an AI: check what it says.
- Tried on one Fedora-based computer only.

## Stack

| Part | Choice |
|---|---|
| Chat model | Qwen3.5-2B, 4-bit GGUF (Apache 2.0) |
| Search model | Granite Embedding 107M Multilingual (Apache 2.0) |
| Engine | `llama-server` (llama.cpp), on the processor |
| Web search | SearXNG (AGPL-3.0, downloaded separately) |
| Language | PHP 8.6 |
| Libraries | Symfony `console`, `http-client`, `http-foundation` and `process`, `sebastian/diff`, `composer/ca-bundle` |
| Quality | Pest, Mago |

No agent library and no MCP library: the loop and the MCP client are written by hand, to be read.

## Development

Requires PHP 8.6, Composer, Podman and bubblewrap.

```bash
composer install
bin/harness chat --project playground

vendor/bin/pest           # tests
vendor/bin/mago lint      # code quality
vendor/bin/mago analyze   # types
bin/harness eval          # what the real model can do

tools/build-php.sh        # once: compile the embedded PHP, in a container
tools/build.sh            # build dist/harness
```

Settings are optional: see [`docs/02-foundation.md`](docs/02-foundation.md).

## What could come next

- A security evaluation with an "abliterated" model, which no longer refuses requests, to check that the protection comes
  from the harness
- A live web page, with FrankenPHP

## License

[MIT](LICENSE). The single file also contains PHP and libraries, whose licenses come with each release.
