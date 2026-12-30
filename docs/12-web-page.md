# Step 12: the web page

```bash
./harness web
```

It shows a secret address to open in your browser. The conversation is the same as in the terminal, with the same model,
tools and rules.

The page has a line in the middle: the harness. The model stays on the left, and your machine is on the right. An action goes
up to the line, and the lamp says what happened: orange when it waits for you, green when it was done, red when it was
refused.

## How it works

```text
Browser  --message-->  web/index.php (FrankenPHP)  --private file-->  Harness (terminal)
   ^                                                                      |
   +---------------------  Mercure (in FrankenPHP)  <------each step------+
```

- **The loop did not change.** Since step 3 it only announces its steps, without knowing who shows them. In the terminal,
  `TerminalUi` prints them. Here, [`BrowserUi`](../src/Browser/BrowserUi.php) sends them to the page.
- **[Mercure](https://mercure.rocks) brings each step to the browser** as soon as it happens. It is part of FrankenPHP, so
  there is nothing more to install. It keeps the steps: after a reload, the page shows everything again, even a question
  that waits for an answer.
- **One PHP file receives the messages**, [`web/index.php`](../web/index.php). It checks who is asking, and passes the message
  on. It knows nothing about the model.
- **The page has no framework and no dependency**: one HTML file, one style sheet, one script.

## A local page is not private by itself

A page that can run commands is a target, even on `127.0.0.1`: every site open in your browser can send requests to your
machine, and so can its other users. In January 2026, OpenCode had
[this problem](https://github.com/anomalyco/opencode/security/advisories/GHSA-vxw4-wv6m-9hhh).

| Risk | Answer |
|---|---|
| Another user of the machine opens the page | The address contains a random token. It is exchanged for a cookie and leaves the address bar |
| Another site sends a message | Refused: the browser says which site it comes from, and does not give it the cookie |
| Another site uses its own name for `127.0.0.1` | No answer: the page only exists under its own name, such as `harness-1a2b3c4d.localhost` |
| A text of the model or of a site contains HTML | Always shown as text. The page also forbids any script that is not its own |
| An old question gets the answer of a new one | Each question has its own number, and only its answer counts |
| The web server is attacked | It runs in a sandbox that sees the page, but neither your project nor your files |

Do not share the address: whoever has it can approve actions, on this machine only.

## Limits

- One conversation at a time. Two tabs show the same one.
- An answer appears in one piece, not word by word.
- There is no button to interrupt the model: press Ctrl+C in the terminal.
- Tried with Chromium only. Some browsers may not open a name in `.localhost`.
