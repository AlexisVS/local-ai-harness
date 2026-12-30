#!/usr/bin/env bash
# Builds dist/harness: one file with FrankenPHP, the application, the engine, the models and the web search.
set -euo pipefail
cd "$(dirname "$0")/.."

tools/build-runtime.sh > /dev/null

STAGE=.build/stage
rm -rf "$STAGE"
mkdir -p "$STAGE/app" dist

# Work on a copy, so that the development dependencies stay in place.
cp -r bin src web composer.json composer.lock "$STAGE/app"
tools/php .build/composer.phar install -d "$STAGE/app" --no-dev --no-interaction --no-progress --quiet \
  --classmap-authoritative
for folder in bin engine search; do
  ln -s "$PWD/.build/runtime/$folder" "$STAGE/$folder"
done

# The programs are compressed, the models would not get smaller.
tar -czf "$STAGE/programs.tar.gz" --owner=0 --group=0 -C "$STAGE" app \
  -C "$PWD/.build/runtime" bin engine search
cp -r --reflink=auto .build/runtime/models "$STAGE/models"

version=$(tools/php "$STAGE/app/bin/harness" --version | grep -oE '[0-9]+\.[0-9]+\.[0-9]+')
# Two builds of the same version must not share a folder.
id="$version-$(cat "$STAGE/programs.tar.gz" .build/runtime/models/*.gguf | sha256sum | cut -c1-8)"
megabytes=$(du -sm --total "$STAGE/app" "$STAGE/models" .build/runtime/{bin,engine,search} | tail -1 | cut -f1)

# The script says at which byte the rest starts, in a number of fixed width.
sed -e "s/@ID@/$id/" -e "s/@MEGABYTES@/$megabytes/" tools/launcher.sh > "$STAGE/launcher"
offset=$(($(wc -c < "$STAGE/launcher") - 8 + 6 + 1))
sed -i "s/@OFFSET@/$(printf '%06d' "$offset")/" "$STAGE/launcher"

{
  cat "$STAGE/launcher"
  tar -cf - --owner=0 --group=0 -C "$STAGE" programs.tar.gz models
} > dist/harness.new
chmod +x dist/harness.new
# GitHub refuses larger files.
[ "$(stat -c %s dist/harness.new)" -lt 2147483648 ]
mv dist/harness.new dist/harness

# To publish next to the file: the licenses, and the source code that the licenses of SearXNG and pasta ask for.
{
  cat tools/licenses/README.md
  for license in LICENSE tools/licenses/*.txt "$STAGE"/app/vendor/*/*/LICENSE; do
    printf '\n\n===== %s =====\n\n' "$(echo "$license" | sed -E 's#^(tools/licenses|.*/vendor)/##')"
    cat "$license"
  done
} > dist/LICENSES.txt
cp .build/download/{searxng-source.tar.gz,mercure-source.tar.gz,passt-source.tar.xz} dist/
(cd dist && sha256sum harness > harness.sha256)
ls -lh dist
