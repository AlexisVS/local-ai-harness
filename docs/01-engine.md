# Step 1: the engine

Before writing the harness, we checked that the model is fast and accurate enough on a laptop without a graphics card.

## Running it

The harness now does this by itself (see [step 5](05-chat.md)). This is how to do it by hand.

> Since version 0.3.0, the engine comes inside the single file and runs without Podman: see [step 11](11-single-file.md).
> This page shows how the first measures were made.

The engine is `llama-server` (llama.cpp 1.2.0) in a Podman container. The model (1.28 GB) is downloaded on first start and kept in a volume.

```bash
export LLAMA_API_KEY="$(openssl rand -hex 24)"

podman run -d --name lah-engine \
  -p 127.0.0.1:9931:8080 \
  -v lah-models:/models -e LLAMA_CACHE=/models -e LLAMA_API_KEY \
  ghcr.io/ggml-org/llama.cpp@sha256:e3f7294ef852457f7eaebcd34bf021e26a5d3433d5f8f01183787debd3e109ca \
  -hf unsloth/Qwen3.5-2B-GGUF:Q4_K_M --no-mmproj \
  -c 8192 -n 800 -t 4 -np 1 --reasoning off
```

| Choice | Why |
|---|---|
| `127.0.0.1` | The image listens on every address by default; only this machine should reach it |
| API key | Without one, the server accepts requests from any origin, so a web page could call it |
| Image pinned by digest | A tag can change, a digest cannot |
| `--reasoning off` | Shorter, faster answers |
| `--no-mmproj` | We do not need image support |

## Results

Measured on 2026-12-30, Intel i7-10510U (4 cores), processor only. One run each, so treat these as orders of magnitude.

| Prompt read from scratch | Reading | Writing | Total for 80 tokens |
|---|---|---|---|
| 600 tokens | 107 tokens/s | 16 tokens/s | 10.5 s |
| 2,420 tokens | 93 tokens/s | 16 tokens/s | 31 s |
| 7,452 tokens | 76 tokens/s | 11 tokens/s | 106 s |

- A full request (call `read_file`, then summarize a short text) took **12 s**. The goal was under 30 s.
- On the second turn, 492 tokens came from the cache and only 69 were read. This is why the system prompt and the tool list must stay short and never change.
- The engine used about 1 GB of memory, as reported by Podman.

### Tool calls: 8 out of 10

The goal was 7. All ten calls were well formed; the two failures were wrong choices:

| Request | Expected | Proposed |
|---|---|---|
| Write a PHP function in `src/add.php` | `write_file` | `read_file` on that file |
| What is the capital of France? | A plain answer | `cat /etc/hosts` |

The first one is not a real failure. This test only looks at the first call, and the model was checking whether the file existed. We replayed it over several turns, with simulated files:

### Writing files over several turns: 6 out of 6

Three files created, three small files changed (fix a bug, add a line, add a function). Each request took 5 to 22 s. The model read existing files before changing them. We checked the resulting text, but did not run the code, and each case ran once.

`write_file` replaces the whole file, so on a long file the model could drop a part or be cut off. The harness must show a diff before writing and refuse an incomplete answer.

In the reading test, the summary also contained an error: "before June" became "before 30 June".

## What this means for the harness

- The model sometimes proposes a command nobody asked for. **The rules must live in the code, not in the prompt.**
- Long content is the main cost, so tool results must be cut short.
- Answers can contain mistakes. The harness controls what the model does, not whether what it says is true.
