The file "harness" contains local-ai-harness (MIT, https://github.com/AlexisVS/local-ai-harness) and the software below.
None of it was modified, except that parts that are not needed were left out.

| Software | Version | License | Source code |
|---|---|---|---|
| FrankenPHP | 1.14.3 | MIT | https://github.com/php/frankenphp/tree/v1.14.3 |
| - with Caddy | 2.11.9 | Apache-2.0 | https://github.com/caddyserver/caddy/tree/v2.11.9 |
| - with Mercure | 1.1.10 | AGPL-3.0 | mercure-source.tar.gz, next to this file in each release |
| - with PHP and its libraries | 8.6.1 | PHP and others | https://github.com/php/php-src, https://github.com/crazywhalecc/static-php-cli |
| llama.cpp | 1.2.0 | MIT | https://github.com/ggml-org/llama.cpp/tree/v1.2.0 |
| - with a few programs and libraries of Ubuntu 26.04 | | GPL, LGPL, MIT and others, in engine/usr/share/doc | https://packages.ubuntu.com |
| SearXNG | 2026.12.29 | AGPL-3.0 | searxng-source.tar.gz, next to this file in each release |
| - with Python and programs of Void Linux | | PSF, GPL, MIT and others | https://github.com/void-linux/void-packages |
| Bubblewrap | 0.13.1 | LGPL-2.0-or-later | https://github.com/containers/bubblewrap/tree/v0.13.1 |
| pasta, from passt | 2026_12_23.4f22a85 | GPL-2.0-or-later, some parts BSD-3-Clause | passt-source.tar.xz, next to this file in each release |
| - with musl | | MIT | https://musl.libc.org |
| Qwen3.5-2B, converted by Unsloth | | Apache-2.0 | https://huggingface.co/unsloth/Qwen3.5-2B-GGUF |
| Granite Embedding 107M Multilingual, by IBM, converted by bartowski | | Apache-2.0 | https://huggingface.co/bartowski/granite-embedding-107m-multilingual-GGUF |

FrankenPHP is the official build of its authors, which contains more libraries than this list. tools/build-runtime.sh
shows where each program comes from and how it was put here. The Python packages of SearXNG keep their own license files.
The Apache-2.0 text, which also applies to the two models, is the one of Caddy.
