# Step 11: one file, nothing to install

Until version 0.2.0, you had to install Podman and bubblewrap, and the first start downloaded 2.4 GB. Now `harness` contains
everything, and works without the Internet.

## What is inside

| Part | Size once unpacked |
|---|---|
| The two models | 1.4 GB |
| SearXNG, with Python | 290 MB |
| [FrankenPHP](https://frankenphp.dev), bubblewrap and pasta | 175 MB |
| `llama-server`, with the few system programs it needs | 90 MB |
| The harness itself | less than 5 MB |

The file starts with [a short script](../tools/launcher.sh). The first time, it unpacks the rest in
`~/.local/share/local-ai-harness/runtime`. After that, it only starts the harness. So you need about 3.5 GB of disk in
total, and an older version stays there until you delete it: the script tells you where.

## Why FrankenPHP

It is one program that contains PHP and a web server. Its official binary already has PHP 8.6 and every extension we need,
so we no longer compile PHP. The same program runs the harness, its tests, and the PHP commands of the model in the
sandbox. A web page can come later without another server.

FrankenPHP can also [embed an application](https://frankenphp.dev/docs/embed/) by itself. We unpack ours next to it
instead: the models are large, its default folder is a temporary one, and this way nothing has to be compiled.

## Without containers

Podman did two things: bring the programs, and isolate them. The file brings them now, and bubblewrap, which already
isolated the commands of the model, isolates everything:

| Program | Internet | Your files |
|---|---|---|
| Chat model and search model | no | no |
| Web search | yes, but not your machine nor your local network | no |
| MCP server | the same, and only during its installation unless you allow it | no |
| Command of the model | no | a throwaway copy of the project |

A program that uses the Internet gets a separate network, made by [pasta](https://passt.top/passt/about/). Otherwise it
could talk to everything that listens on your machine, such as a development database. pasta alone still lets it reach your
router and the other computers of your home, so [a very small program](../tools/public-only.c) closes the private addresses
first. This network has no IPv6. The names of sites are still looked up by the DNS of your machine.

The engine no longer listens on a port. It listens on a file in a private folder, so a web page open in your browser cannot
reach it, and the key that protected it is gone. Each harness has its own engine: you can open several.

When the harness stops, even if it is killed, Linux stops the programs that it started.

A program with Internet access can still send what it knows to anyone: that is why it does not see your files.

What we lost: the memory of an MCP server is no longer limited.

## On Ubuntu

Since version 23.10, Ubuntu does not let programs create a sandbox, unless the administrator installs a rule for them.
`harness doctor` detects it. You need this once:

```bash
./harness apparmor     # read the rule first
./harness apparmor | sudo tee /etc/apparmor.d/local-ai-harness
sudo apparmor_parser -r /etc/apparmor.d/local-ai-harness
```

The rule only names bubblewrap and pasta, in the folder of the harness. **It has a cost:** this folder is yours, so a
malicious program that already runs under your account could put itself there, and escape this protection of Ubuntu. To
remove the rule:

```bash
sudo apparmor_parser -R /etc/apparmor.d/local-ai-harness
sudo rm /etc/apparmor.d/local-ai-harness
```

On other systems, `doctor` may also say `cannot isolate programs`. Nothing can run without a sandbox, and the harness cannot
change that setting: it belongs to the administrator of the machine.

## Build it

```bash
tools/build-runtime.sh   # once: programs and models, needs Podman
tools/build.sh           # dist/harness
```

Podman is only used here, to take `llama-server` and SearXNG out of their official images. Everything is pinned to a version
and checked against a SHA-256 digest.

## Tried

On 2026-12-30, in Debian and Alpine containers without PHP, Podman, bubblewrap or Internet: `doctor`, a summary of a file,
and the refusal to read `.env`. On Fedora: the same, plus the web search and two MCP servers.

In an Ubuntu 26.04 virtual machine, with the rule above: `doctor`, a summary of a file, the web page and the web search.
