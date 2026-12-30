# Step 6: creating, changing, deleting and listing files

With these tools, the agent is complete: it can list, read, create, change, delete and run.

```text
> Dans src/calculator.php, la fonction subtract est fausse. Corrige-la.
model proposes  read_file src/calculator.php
done            129 characters sent to the model
model proposes  write_file src/calculator.php
                -    return $a + $b;
                +    return $a - $b;
Change this file? [y/N] y
done            Changed src/calculator.php
```

## Checked first, asked next, done last

Each tool first *prepares* an [`Action`](../src/Tool/Action.php): it checks everything and says what it would do, without doing
it. You are only asked about actions that the rules accept, and you see exactly what will be written.

While you read, the file may change. So the checks are done again after your answer, and nothing is written if anything moved.

## Writing

- The whole file is replaced. This is simple for a small model, but on a long file it would forget parts.
- So a file of more than 150 lines or 4,000 characters is refused: the model may not have seen it whole.
- A new file cannot be created through a link that leaves the project.

## Deleting

- One file at a time, never a folder.
- The file goes to `~/.local/state/local-ai-harness/trash`, so a mistake can be repaired. The harness never empties it.

## Commands do not keep files

`touch a.txt` works on a throwaway copy, so the file disappears. The first version did not say it clearly: the model tried to
write with `echo > file`, did not find the file, and went round in circles. Now the harness says what was not kept, and
which tool to use:

```text
done            Exit code: 0 (temporary copy: the real files did not change)
                Not kept: created a.txt. To really do it, use write_file or delete_file.
```

The model may still announce that the file was created. Trust the lines of the harness.

## Calling a function of the project

Asked for `add(45, 55)`, the model first ran `php -r "echo add(45, 55);"` again and again: it forgot to load the file. The
description of `run_command` now shows an example with `require`. In the three tries that followed, the answer was 100 each
time, though once the model simply computed `45 + 55` without the function.

## Tried with the real model

On 2026-12-30, one run each, in French, on a copy of `playground/`:

| Request | Result | Time |
|---|---|---|
| List the files | Correct | 12 s |
| Create an empty file | Created | 5 s |
| Fix the `subtract` function | Fixed, nothing else changed | 14 s |
| Delete a file | Moved to the trash | 7 s |
| `touch a.txt` | Not kept, and said so; the model claimed the opposite | 6 s |
| Count lines with `wc` | Correct | 6 s |
