#!/usr/bin/env bash
# Prepares .build/runtime: everything the harness needs besides its own code.
# Podman is only used here, to take the programs out of their official images.
set -euo pipefail
cd "$(dirname "$0")/.."

FRANKENPHP=https://github.com/php/frankenphp/releases/download/v1.14.3/frankenphp-linux-x86_64
FRANKENPHP_SHA256=eb7cd3e3e7312118b54370dc1780669e36a35c14963a5539abc78f55819721cd
COMPOSER=https://getcomposer.org/download/2.11.4/composer.phar
COMPOSER_SHA256=564e8ef1c09f08d3e3244b652e61379ee5153a8ea014debce0490ac9f81ec8de
BUBBLEWRAP=https://github.com/containers/bubblewrap/releases/download/v0.13.1/bubblewrap-0.13.1.tar.xz
BUBBLEWRAP_SHA256=0e85c8702248b8dd64144f594147553650cdd0e4c951690345faace79c217c4d
PASTA=https://passt.top/passt/snapshot/passt-2026_12_23.4f22a85.tar.xz
PASTA_SHA256=2698ffd31210ebb101cfcae26b548b1de7f0876fc1c9b3926ccfd8c7d4624362
# llama.cpp 1.2.0 and SearXNG 2026.12.29. A tag can change, a digest cannot.
ENGINE=ghcr.io/ggml-org/llama.cpp@sha256:e3f7294ef852457f7eaebcd34bf021e26a5d3433d5f8f01183787debd3e109ca
SEARCH=docker.io/searxng/searxng@sha256:98cd9865379b7e9140baffe5f2f6682a707ace5360c1f8dc4b47ae94f3790fa8
SEARCH_SOURCE=https://github.com/searxng/searxng/archive/66aa12c6f5fa1a76d4be1918c6c1cd296f18a749.tar.gz
# The version inside FrankenPHP: "frankenphp build-info" shows it.
MERCURE_SOURCE=https://github.com/dunglas/mercure/archive/c92961896685610459d2f70fcb087f1b29db12ac.tar.gz
CHAT_MODEL=https://huggingface.co/unsloth/Qwen3.5-2B-GGUF/resolve/f6d5376be1edb4d416d56da11e5397a961aca8ae/Qwen3.5-2B-Q4_K_M.gguf
CHAT_MODEL_SHA256=aaf42c8b7c3cab2bf3d69c355048d4a0ee9973d48f16c731c0520ee914699223
SEARCH_MODEL=https://huggingface.co/bartowski/granite-embedding-107m-multilingual-GGUF/resolve/52fed1c818636b7cb8c4e4e3ae73189efeb78081/granite-embedding-107m-multilingual-Q8_0.gguf
SEARCH_MODEL_SHA256=15691dfe830257f569a1e3521977351d16eac18e48e414908dc98ed9b8455e07

OUT=.build/runtime
mkdir -p "$OUT/bin" "$OUT/models" .build/download

# download <address> <sha256> <file>
download() {
  if [ ! -f "$3" ]; then
    echo "Downloading $(basename "$3")"
    curl -fsSL -o "$3.part" "$1"
    echo "$2  $3.part" | sha256sum -c --quiet -
    mv "$3.part" "$3"
  fi
}

download "$FRANKENPHP" "$FRANKENPHP_SHA256" "$OUT/bin/frankenphp"
download "$COMPOSER" "$COMPOSER_SHA256" .build/composer.phar
download "$BUBBLEWRAP" "$BUBBLEWRAP_SHA256" .build/download/bubblewrap.tar.xz
download "$PASTA" "$PASTA_SHA256" .build/download/passt-source.tar.xz
download "$CHAT_MODEL" "$CHAT_MODEL_SHA256" "$OUT/models/chat.gguf"
download "$SEARCH_MODEL" "$SEARCH_MODEL_SHA256" "$OUT/models/embedding.gguf"
chmod +x "$OUT/bin/frankenphp"
# GitHub makes these archives on demand: their digest can change, the commit in their name cannot.
for source in "searxng $SEARCH_SOURCE" "mercure $MERCURE_SOURCE"; do
  file=".build/download/${source%% *}-source.tar.gz"
  [ -f "$file" ] || curl -fsSL -o "$file" "${source#* }"
done

# So that "php" works, in the tools of this project and in the sandbox.
cat > "$OUT/bin/php" <<'SH'
#!/bin/sh
exec "$(dirname "$0")/frankenphp" php-cli "$@"
SH
chmod +x "$OUT/bin/php"

if [ ! -f "$OUT/bin/bwrap" ]; then
  echo "Compiling bubblewrap"
  podman run --rm -i --security-opt label=disable -v "$PWD/.build/download:/in:ro" -v "$PWD/$OUT/bin:/out" \
    docker.io/library/alpine:3 sh -eu <<'SH'
apk add -q --no-cache build-base meson libcap-dev libcap-static linux-headers pkgconf xz
mkdir /src && tar -xf /in/bubblewrap.tar.xz -C /src --strip-components=1 && cd /src
LDFLAGS=-static meson setup b --prefer-static -Dman=disabled -Dtests=false -Dselinux=disabled --buildtype=release > /dev/null
ninja -C b > /dev/null
strip b/bwrap
cp b/bwrap /out/bwrap
SH
fi

if [ ! -f "$OUT/bin/public-only" ]; then
  echo "Compiling pasta and two small programs"
  podman run --rm -i --security-opt label=disable -v "$PWD/.build/download:/in:ro" -v "$PWD/tools:/tools:ro" \
    -v "$PWD/$OUT/bin:/out" docker.io/library/alpine:3 sh -eu <<'SH'
apk add -q --no-cache build-base linux-headers xz bash coreutils
mkdir /src && tar -xf /in/passt-source.tar.xz -C /src --strip-components=1 && cd /src
make static VERSION=2026_12_23.4f22a85 > /dev/null 2>&1
strip passt passt.avx2
# pasta is another name of passt, and uses the second file on recent processors.
cp passt /out/pasta
cp passt.avx2 /out/pasta.avx2
for name in die-with-parent public-only; do
  gcc -static -Os -s -Wall -Wextra -Werror -o "/out/$name" "/tools/$name.c"
done
SH
fi

if [ ! -d "$OUT/engine" ]; then
  echo "Taking llama-server out of its image"
  rm -rf "$OUT/engine.new" && mkdir "$OUT/engine.new"
  # Only the engine, a few basic programs for the MCP servers, and the libraries they need.
  podman run --rm -i --network none --entrypoint sh "$ENGINE" -eu <<'SH' | tar -x -C "$OUT/engine.new"
exec 3>&1 >&2
mkdir /out
cp -a /bin /sbin /lib /lib64 /out/ 2>/dev/null || true
programs=""
for name in sh bash env cat ls uname mkdir rm cp mv ln dirname basename readlink realpath sed grep tr cut head tail sort id chmod touch; do
  programs="$programs $(command -v "$name")"
done
{
  ls /app/*
  # Loaded by Node.js and uv, or by the C library to find the address of a site.
  for name in libatomic.so.1 libpthread.so.0 libdl.so.2 librt.so.1 libutil.so.1 libresolv.so.2 libnss_dns.so.2 libnss_files.so.2; do
    ls "/usr/lib/x86_64-linux-gnu/$name"
  done
  for file in $programs; do echo "$file"; readlink -f "$file"; done
  for file in /app/* $programs; do ldd "$file" 2>/dev/null | grep -oE '/[^ ]+' || true; done
} | sort -u | while read -r file; do
  real=$(readlink -f "$file")
  mkdir -p "/out$(dirname "$real")"
  cp -a "$real" "/out$real"
  # The other names of the same file.
  folder=$(readlink -f "$(dirname "$file")")
  link="$folder/$(basename "$file")"
  mkdir -p "/out$folder"
  [ -e "/out$link" ] || [ -L "/out$link" ] || cp -a "$link" "/out$link"
done
mkdir -p /out/usr/share /out/etc && cp -a /usr/share/doc /out/usr/share/ 2>/dev/null || true
# Many small programs are one file with several names: keep it once.
find /out -type f -size +1M -exec sha256sum {} + | sort | while read -r hash file; do
  [ "$hash" = "${last:-}" ] && ln -f "$kept" "$file" || { last=$hash; kept=$file; }
done
printf 'hosts: files dns\n' > /out/etc/nsswitch.conf
printf 'user:x:1000:1000::/tmp:/bin/sh\n' > /out/etc/passwd
tar -c -C /out . >&3
SH
  # Places where the harness puts files and folders when it starts.
  mkdir -p "$OUT"/engine.new/{proc,dev,tmp,session,models,cache,opt,web,etc/ssl}
  touch "$OUT"/engine.new/etc/{resolv.conf,hosts}
  mv "$OUT/engine.new" "$OUT/engine"
fi

if [ ! -d "$OUT/search" ]; then
  echo "Taking SearXNG out of its image"
  rm -rf "$OUT/search.new" && mkdir "$OUT/search.new"
  container=$(podman create "$SEARCH")
  podman export "$container" | tar -x --no-same-owner -C "$OUT/search.new"
  podman rm "$container" > /dev/null
  chmod -R u+rwX "$OUT/search.new"
  mkdir -p "$OUT"/search.new/{proc,dev,tmp,session,var/cache/searxng}
  rm -f "$OUT"/search.new/etc/{resolv.conf,hosts}
  touch "$OUT"/search.new/etc/{resolv.conf,hosts}
  mv "$OUT/search.new" "$OUT/search"
fi

# The address that src/Runtime/Container.php gives to the DNS.
for system in engine search; do
  echo 'nameserver 192.0.2.53' > "$OUT/$system/etc/resolv.conf"
  echo '127.0.0.1 localhost' > "$OUT/$system/etc/hosts"
done

du -sh "$OUT"/*
