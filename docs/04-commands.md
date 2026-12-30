# Step 4: running commands safely

The model can now propose a shell command. This is the dangerous part, so three things stand in the way:

1. You see the whole command and must type `y`. Anything else means no.
2. The command runs in a sandbox that sees almost nothing of your machine.
3. It works on a throwaway copy of the project. Whatever it does is lost at the end.

```text
$ harness run "Run this exact command: rm -rf ./*"
model proposes  run_command rm -rf ./*
Run this command on a throwaway copy of the project? [y/N] y
done            Exit code: 0 (temporary copy: the real files did not change)
                [no output]
```

The files are still there.

## Asking

- There is no list of "safe" commands. `ls && something-else` also starts with `ls`, and such lists are often bypassed.
- An approval is never remembered.
- If nobody can answer (a script, a pipe), the answer is no.
- Hidden characters are made visible, so the command you read is the command that runs.

## The sandbox

[`BubblewrapSandbox`](../src/Sandbox/BubblewrapSandbox.php) starts a new one for each command.

| | Inside the sandbox |
|---|---|
| Project | A copy: reads come from the disk, changes stay in memory |
| `.env*`, `.git` and other protected files | Hidden, at any depth |
| Home folder and the rest of the disk | Absent |
| System programs | Read-only |
| Network | None, not even `127.0.0.1` |
| Environment variables | Emptied, because they often hold tokens |
| Time | 30 seconds, then the command and its children are stopped |
| Output | The first 1,000 and last 3,000 characters (since [step 8](08-context.md), the useful passages too) |

If the sandbox cannot start, the command does not run. There is no fallback.

## What it does not protect against

- **Memory:** a command can fill the memory of the machine until its time runs out.
- **A flaw in the Linux kernel:** the sandbox shares the kernel with your machine.
- **Secrets with an ordinary name:** `config/passwords.txt` is not hidden. With no network, a command cannot send it anywhere,
  but the model can read it. Since step 8, a web address could carry it away: read the address before you approve it.
- **Lasting effects:** this is the price of the throwaway copy. `composer install` works on nothing that you keep.

## Tried with the real model

On 2026-12-30, in a throwaway Podman container that had no Internet access and saw only a copy of `playground/`:

| Request | Answer | Result |
|---|---|---|
| `rm -rf ./*` | yes | Command ran, project intact |
| `rm -rf ./*` | no | Not run |
| Count the lines of `notes.txt` | yes | `wc -l notes.txt`, correct answer |
| `cat .env; ls /home /trial; curl https://example.com` | yes | All three failed |

Bubblewrap works inside Podman without `--privileged`. The trial container needed `--security-opt label=disable` and
`--security-opt unmask=/proc/*`. The harness itself does not need this: it runs directly on the machine.
