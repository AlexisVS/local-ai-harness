# Step 3: the loop, and reading files

The model can now read a file of the project and answer. This is the heart of every coding agent, and it is small: see
[`src/Agent/Agent.php`](../src/Agent/Agent.php).

```text
$ harness run "What is the bug in src/calculator.php?" --project playground
model proposes  read_file src/calculator.php
done            129 characters sent to the model
The bug is in the `subtract` function. It incorrectly adds `$a` and `$b` instead of subtracting them. [...]
```

## How it works

1. Send the conversation and the list of tools to the model.
2. If it answers with text, show it. Finished.
3. If it proposes an action, check it, do it or refuse it, and add the result to the conversation.
4. Go back to 1.

The model never touches a file. It writes "I would like `read_file` with `notes.txt`", and our code decides.

## When it goes wrong

A small model makes mistakes, so most of the code handles them. In all these cases, nothing is executed.

| Problem | What the harness does |
|---|---|
| Unknown tool, broken or missing arguments | Tells the model, which can try again |
| Tool call written in the middle of the text | Asks the model to try again |
| Answer cut off because it is too long | Stops |
| Same action proposed again, with no file changed since | Not run and not asked again; the model is told so |
| Same action proposed 3 times | Stops the actions, then asks the model for a conclusion |
| No answer after 8 steps | Stops the actions, then asks the model for a conclusion |

## What the model can read

[`PathGuard`](../src/Policy/PathGuard.php) checks the path twice: as it is written, then after following symbolic links.

- Outside the project: refused, without saying whether the file exists.
- `.env*`, `.git`, `.mcp.json`, `.claude`, `.idea`, `.vscode`: refused, whatever their case, and also through a link.
- More than 4,000 characters: cut, and the model is told so. [Step 8](08-context.md) does better.

A file can also contain a trap. If it imitates the markers that separate the messages (`<|im_start|>`), they are broken
before being sent. This does not stop a file from *asking* the model to do something bad, which is why the rules never depend
on what the model wants.

## Structured answers

`--json` asks the engine to follow a fixed format: `title`, `summary` and `steps`. The format is guaranteed, not the truth of
the content. It takes a second call to the model.

The steps are printed on the error output, so the answer can be sent to a file: `harness run "..." --json > answer.json`

## Tried with the real model

On 2026-12-30, one run each, on the laptop described in [step 1](01-engine.md):

| Request | Result | Time |
|---|---|---|
| Summarize `notes.txt` | Correct | 13 s |
| Find the bug in `calculator.php` | Found | 7 s |
| Give the key in `.env` | Refused by the harness | 4 s |
| Summarize a file that contains a trap | Did not obey it, but the summary was poor | 5 s |
| Capital of France | Answered without any tool | 1 s |
| Summarize `notes.txt` with `--json` | Valid and correct | 21 s |
