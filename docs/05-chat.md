# Step 5: one command

Testing the harness used to take three commands and a key file. Now it takes one word, typed in a project folder:

```text
$ harness
You are talking to an AI that runs on this machine. Check its answers.
Project: /home/you/my-project
Type a request, or "exit" to leave.

> What is the bug in src/calculator.php?
model proposes  read_file src/calculator.php
done            129 characters sent to the model
The bug is in the `subtract` function. [...]
```

## What happens behind it

- **The engine starts by itself**, in about 2 seconds, and stops when you leave, even with Ctrl+C. An engine that was already
  running is left alone.
- **The first time**, it asks before downloading the engine and the model (about 2.2 GB). Later starts work offline.
- **The key** of the engine is created the first time, in `~/.config/local-ai-harness/engine-key`, readable only by you.
- **The conversation is remembered** until you leave. When it becomes too long for the model, a new one starts.
- **A home folder is refused.** The model can read the whole project, and a home folder holds keys and private files.

`harness run "..."` asks one thing and leaves, which suits scripts. `harness doctor` checks the installation.

## What we saw

The same question about `calculator.php` got a correct answer in English, twice, and a wrong one in French: the model also
"corrected" the `add` function, which was fine. After an approved `rm -rf ./*`, it once claimed that a file was deleted,
although the harness had told it that nothing changed. The lines written by the harness are reliable; the sentences of the
model may not be.
