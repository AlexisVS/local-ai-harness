#!/usr/bin/env bash
# Compiles the static PHP runtime embedded in the single-file harness.
# Runs in a throwaway container. Only needed once per PHP version.
set -euo pipefail
cd "$(dirname "$0")/.."

PHP_VERSION=8.6
SPC_VERSION=3.0.1
SPC_SHA256=5997fa626bd625b48e677fce87e5be64183b53f3ac8cb3445c8fa187a47dbdc0
EXTENSIONS=ctype,dom,filter,libxml,mbstring,openssl,pcntl,phar,posix,tokenizer,zlib

mkdir -p .build/php

podman run --rm -v "$PWD/.build/php:/work:Z" -w /work \
  -e PHP_VERSION="$PHP_VERSION" -e SPC_VERSION="$SPC_VERSION" \
  -e SPC_SHA256="$SPC_SHA256" -e EXTENSIONS="$EXTENSIONS" \
  docker.io/library/alpine:3 sh -euc '
    wget -q -O spc.tar.gz "https://github.com/crazywhalecc/static-php-cli/releases/download/$SPC_VERSION/spc-linux-x86_64.tar.gz"
    echo "$SPC_SHA256  spc.tar.gz" | sha256sum -c -
    tar xzf spc.tar.gz
    chmod +x spc
    apk add --no-cache bash curl ca-certificates
    ./spc doctor --auto-fix
    ./spc build:php "$EXTENSIONS" --build-cli --build-micro \
      --dl-with-php="$PHP_VERSION" --dl-prefer-binary --dl-parallel=4
  '

.build/php/buildroot/bin/php -v
