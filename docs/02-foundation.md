# Step 2: the foundation and the single file

This step has no AI in it. It sets up the project and proves that it can be shipped as one file.

## `harness doctor`

```text
ok   Podman      podman version 6.2.1
ok   Bubblewrap  can isolate commands
FAIL Engine      not running at http://127.0.0.1:9931
```

The command returns an error code if one check fails, so a script can use it.

The bubblewrap check starts a real sandbox instead of asking for a version number: bubblewrap can be installed and still be
blocked by the system.

## Settings

Settings are read from `~/.config/local-ai-harness/config.json`. The file is optional.

```json
{ "engineUrl": "http://127.0.0.1:9931" }
```

- They are **never read from the project** the model works on. Otherwise the model could change its own rules.
- The engine must be on this machine, because the harness will send it the content of files.
- The key of the engine is in its own file, `engine-key`, in the same folder.
- An unknown setting is an error. A typing mistake must not be silently ignored.

## One file

`dist/harness` contains PHP 8.6 and the harness. It runs on Linux x86_64 without PHP installed. We tried it on Fedora and
Alpine containers that have no PHP.

```text
micro.sfx (PHP, compiled once)  +  harness.phar (our code)  =  dist/harness
```

- [static-php-cli](https://github.com/crazywhalecc/static-php-cli) compiles PHP inside a throwaway container. It had no
  ready-made PHP 8.6 for Linux when we built this.
- [Box](https://github.com/box-project/box) packs our code and its libraries, without the development tools.
- Both tools are pinned to a version and checked against a SHA-256 digest.
- The harness only talks to `127.0.0.1` over plain HTTP, so this PHP has neither `curl` nor `openssl`.

Podman, bubblewrap and the engine are still needed next to that file.
