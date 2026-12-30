# Step 9: searching the web

`web_fetch` reads a page when you know its address. Without a search, the model guessed addresses, or worse: asked about a
person, it found nothing in the project and invented a biography.

```text
"Who is ...?" -> web_search -> titles, addresses, extracts -> web_fetch, if needed -> passages -> answer
```

## The search engine

[SearXNG](https://github.com/searxng/searxng) (AGPL-3.0) runs in its own container, started and stopped by the harness. It
has no index of its own: it asks public search engines and puts their answers together. There is no account and no key.

- **It always asks**, and shows the exact words. They leave your machine, for Google, DuckDuckGo and others.
- The model gets five results at most, and only `https` addresses.
- Those engines can block SearXNG at any time. The harness then says which one refused, and why.
- The first start downloads about 100 MB more.

To turn it off, write this in `~/.config/local-ai-harness/config.json`:

```json
{ "webSearch": false }
```

## Against invented answers

- The instructions now say: if the answer is not in what you read, say that you do not know.
- `search_context` is shown to the model only when there is something to search. A small model tries every tool it sees.

Asked about three unknown names, it said each time that it had found nothing. Three trials prove little, and instructions
are not a rule of the harness: **the model can still invent, or mix up who did what.** Before you repeat something about a
real person, open the page.

## Tried with the real model

| Request | What happened |
|---|---|
| Who is this public person? | Asked for a search, then gave a biography from the results |
| Search the web for the latest version of PHP | Ran `php` on this machine instead of searching |
