#!/usr/bin/env bash
# Builds dist/harness: one file containing PHP and the harness.
set -euo pipefail
cd "$(dirname "$0")/.."

BOX_VERSION=4.7.1
BOX_SHA256=aedabb38bad96a90868603f118956c3faa662b545c06be66df1b145aba703c0a
BOX=.build/box-$BOX_VERSION.phar
MICRO=.build/php/buildroot/bin/micro.sfx

if [ ! -f "$MICRO" ]; then
  echo "Missing $MICRO, run tools/build-php.sh first." >&2
  exit 1
fi

mkdir -p .build dist
if [ ! -f "$BOX" ]; then
  curl -fsSL -o "$BOX.tmp" "https://github.com/box-project/box/releases/download/$BOX_VERSION/box.phar"
  echo "$BOX_SHA256  $BOX.tmp" | sha256sum -c -
  mv "$BOX.tmp" "$BOX"
fi

# Work on a copy, so that the development dependencies stay in place.
STAGE=.build/stage
rm -rf "$STAGE"
mkdir -p "$STAGE"
cp -r bin src composer.json composer.lock box.json "$STAGE"
composer install -d "$STAGE" --no-dev --no-interaction --no-progress --quiet
php -d phar.readonly=0 "$BOX" compile -d "$STAGE" --no-interaction

# The runtime reads the application appended to its own file.
# Replaced in one move at the end, because the old file may be running.
cat "$MICRO" "$STAGE/.build/harness.phar" > dist/harness.new
chmod +x dist/harness.new
dist/harness.new --version
mv dist/harness.new dist/harness

# The licenses of everything inside the file, to publish next to it.
{
  echo "dist/harness contains local-ai-harness (MIT) and the software below."
  for license in LICENSE .build/php/buildroot/license/*_LICENSE.txt .build/php/source/zlib/LICENSE \
    tools/licenses/musl.txt "$STAGE"/vendor/*/*/LICENSE; do
    printf '\n\n===== %s =====\n\n' "${license#"$STAGE"/vendor/}"
    cat "$license"
  done
} > dist/LICENSES.txt
(cd dist && sha256sum harness > harness.sha256)
ls -lh dist
