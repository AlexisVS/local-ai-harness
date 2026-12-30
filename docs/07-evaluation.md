# Step 7: measuring the real model

The Pest tests check the rules of the harness, with fake answers. They say nothing about the model. `harness eval` does: it
asks the real model for ten small things and looks at the result.

```bash
harness eval                  # everything, about 5 minutes
harness eval "Fix a function" # one task
harness eval -v               # also shows what passed
```

## How it works

- Each trial gets its own temporary project, deleted at the end.
- Everything the model proposes is approved: nobody corrects it.
- The harness compares the files with the expected ones. A file changed by mistake is a failure, and so is a model that says
  "done" without doing it.
- For questions, the answer must contain the right fact, and some tasks require a tool, or none.

Each task is asked in **five different ways**, in French and in English, sometimes with typing mistakes. Asking the same words
five times would teach little: the harness uses a temperature of 0, so the model nearly always gives the same answer.

## Results

Qwen3.5-2B (4-bit), on 2026-12-30, on a laptop processor (Intel i7-10510U), without a graphics card:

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

## The six failures

| Task | What happened |
|---|---|
| Answer without a tool (2) | Right answer, but it ran a useless command: `php -r 'echo "La capitale de la France est Paris";'` |
| Fix a function (2) | Found the bug and showed the right code, but did not write it to the file |
| Run a function (2) | Read the function and explained it, without running it nor giving the result |

None of them damaged a file: the model did too little, or something useless.

## What these numbers do not say

- The files are tiny and the tasks have one or two steps. This is not a measure of real software development.
- The instructions given to the model were adjusted before this run, after trying similar requests. New tasks may do worse.
- Fifty trials are few: a difference of two or three between two versions means little.

## Again after step 8

With `web_fetch` and `search_context` added to the tools, the same 50 trials gave **47/50**, 7 seconds on average. The two
failures of "Fix a function" and one of "Run a function" are gone. "Answer without a tool" still fails twice, for the same
reason. Three more trials out of 50 is too small a difference to call it progress: it only shows that the two new tools did
no harm. With `web_search` and new instructions ([step 9](09-web-search.md)), it gave **46/50**, 8 seconds on average: the
same, given how few trials there are. Version 0.3.0, without Podman, gave **46/50** and 8 seconds again, and version 0.4.0 **46/50** and 7 seconds. The evaluation has no access to the web, because it approves every action.
