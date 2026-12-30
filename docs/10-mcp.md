# Step 10: adding tools with MCP

Until now, each tool was a PHP class. [MCP](https://modelcontextprotocol.io) is a standard way for another program to offer
tools, so a new one is now one command away:

```bash
harness mcp add time -- uvx mcp-server-time
harness mcp add everything -- npx -y @modelcontextprotocol/server-everything
harness mcp list
harness mcp remove time
```

`add` installs the server, shows its tools and asks which ones you want. The model gets them at the next start:

```text
> What time is it in Tokyo?
model proposes  mcp__time__get_current_time Asia/Tokyo
Call this tool of time? [y/N] y
done            {"timezone":"Asia/Tokyo","datetime":"2026-12-30T23:41:20+09:00", ...}
It is 23:41:20 in Tokyo.
```

| Option (before `--`) | Use |
|---|---|
| `--tools a,b` | Choose the tools without the question, or `all` |
| `--network` | Let the server use the Internet once installed |
| `--env NAME` | Pass a variable such as a token. Only its name is saved, never its value |

**Take only the tools you need.** Each one makes the instructions longer, and a small model gets lost among many.

## A server is a program written by someone else

- **It runs in its own sandbox**: no file of yours and no special right. Its memory is not limited.
- **It has the Internet only during the installation**, unless you add `--network`. The installed version is then reused: it
  does not change by itself.
- **You approve every call**, and see all the arguments.
- **Its descriptions are saved when you add it.** The server cannot change later what the model reads about its tools.
- **The list lives in your home folder** (`~/.config/local-ai-harness/mcp.json`), never in the project: a project cannot add
  a server by itself.

A server can still give wrong or misleading results. The model is told that they are information, not instructions, which
is not a guarantee.

## How it works

The client is written by hand, in [`src/Mcp/`](../src/Mcp): one JSON message per line, on the standard input and output of
the server. It speaks the version of July 2026, which has no session to open, and falls back to the older one. A server
starts the first time one of its tools is called, and stops with the harness.

A small model often writes `"45"` where a number is expected. The schema of the tool says so, and the harness repairs it.

The first server of each kind also downloads what runs it: Node.js for `npx`, uv for `uvx`. Both are pinned to a version
and checked against a SHA-256 digest.

## Not supported

- Other kinds of servers: only `npx` and `uvx`.
- Remote servers (an `https://` address), and those that need you to log in.
- Servers that need your files: nothing is shared with them yet.
- The rest of MCP: resources, prompts, and questions from the server.
