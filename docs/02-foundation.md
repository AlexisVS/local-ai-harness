# Step 2: the foundation and the single file

This step has no AI in it. It sets up the project and proves that it can be shipped as one file.

## `harness doctor`

```text
ok   Sandbox     can isolate programs
ok   Engine      can start on this machine
```

The command returns an error code if one check fails, so a script can use it.

Both checks start the real programs instead of asking for a version number: a sandbox can be there and still be blocked by
the system.

## Settings

Settings are read from `~/.config/local-ai-harness/config.json`. The file is optional.

```json
{ "contextMode": true, "webSearch": true }
```

- `contextMode` searches long texts by meaning ([step 8](08-context.md)), `webSearch` runs the local search engine
  ([step 9](09-web-search.md)). Turning them off saves memory.
- Settings are **never read from the project** the model works on. Otherwise the model could change its own rules.
- An unknown setting is an error. A typing mistake must not be silently ignored.

## One file

The harness is published as one file that needs nothing else. It was first made with static-php-cli and Box. It is now made
with [FrankenPHP](https://frankenphp.dev): see [step 11](11-single-file.md).
