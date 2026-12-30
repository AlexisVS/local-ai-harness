#!/bin/sh
# local-ai-harness: everything is in this file, after this script.
# The first start unpacks it in your home folder. The next ones only run it.
set -eu
versions="$HOME/.local/share/local-ai-harness/runtime"
home="$versions/@ID@"

if [ ! -d "$home" ]; then
  echo "First start: unpacking @MEGABYTES@ MB in $home" >&2
  mkdir -p "$versions"
  new=$(mktemp -d "$home.XXXXXX")
  trap 'rm -rf "$new"' EXIT
  trap 'exit 130' INT TERM HUP
  tail -c +@OFFSET@ "$0" | tar -xf - -C "$new"
  tar -xzf "$new/programs.tar.gz" -C "$new"
  rm "$new/programs.tar.gz"
  # In one move, so that an interruption cannot leave half of it.
  mv "$new" "$home"
  trap - EXIT INT TERM HUP
  for old in "$versions"/*; do
    [ "$old" = "$home" ] || echo "An older version can be deleted: $old" >&2
  done
fi

exec "$home/bin/frankenphp" php-cli "$home/app/bin/harness" "$@"
exit 1
