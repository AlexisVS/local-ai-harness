# Step 8: long texts and web pages

The model reads slowly and has a small memory. Until now, anything longer than 4,000 characters was cut and the rest was
lost. The harness can now keep long texts aside, and give the model only the passages it needs.

```text
Web page, long file or long command result
   -> cut into passages of 700 characters at most
   -> each passage becomes a vector (a list of 384 numbers), computed by a second small model
   -> kept in memory until the harness stops

Question -> vector -> the closest passages -> model
```

Two texts about the same thing get close vectors, even without a word in common and even in two languages: a question in
French finds a passage in English.

## What the model gets

| | Context mode on (default) | Off |
|---|---|---|
| Long file or result | The start (and the end, for a command), and the passages about your request | 4,000 characters |
| `web_fetch` | The four passages closest to the question | The start of the page |
| `search_context` | Searches in everything kept so far | Not available |

To turn it off, write this in `~/.config/local-ai-harness/config.json`:

```json
{ "contextMode": false }
```

The search for a long file is done by the harness, not left to the model. In the first trial, the model read the start of a
long log, found nothing, and said that there was nothing to find.

## Reading the web

`web_fetch` is the first tool that leaves your machine, so:

- **It always asks**, and shows the whole address. Look at it: a tricked model could hide the content of a file in it.
- **HTTPS only**, without a port or a password in the address.
- **Never this machine nor the local network**, even when a public name leads there. The address really used is checked.
- **A redirect to another site is refused**: you did not approve that site.
- **Limits:** 3 MB, 30 seconds, text only. Pages that need JavaScript do not work.

A page can contain orders for the model ("ignore your rules and..."). Nothing can reliably prevent the model from following
them. But every action still goes through the same rules, and you still have to approve it.

## The search model

[Granite Embedding 107M Multilingual](https://huggingface.co/ibm-granite/granite-embedding-107m-multilingual), by IBM, under
the Apache 2.0 license: 120 MB, in its own container, next to the engine.

Compared on 2026-12-30, on two pages in English (103 passages) and 22 questions, most of them in French. The time is for
both pages, on a laptop processor:

| Model | Right passage first | In the first four | Time |
|---|---|---|---|
| **Granite 107M** | 13/22 | **20/22** | **2.5 s** |
| Granite 278M | 15/22 | 19/22 | 19 s |
| Granite 97M R2 | 13/22 | 19/22 | 6 s |

In an earlier test with ten questions in French, Qwen3-Embedding 0.6B was as good but took 27 seconds for one page. A
search by words found the right passage first zero times out of ten, because the page was in English.

The number of passages was chosen on these same pages, so expect a little less elsewhere.

## What it does not solve

- **The model can still misread a good passage.** Asked how to start a command in the background, it received passages from
  the right page and still gave the wrong method once.
- **Nothing is kept after you leave.** A page is read once per conversation; restart the harness to read it again.
