#!/bin/sh
# SPDX-License-Identifier: AGPL-3.0-or-later

set -eu
cd "$(git rev-parse --show-toplevel)"
revision=$(git rev-parse HEAD)
version=$(git show "$revision:appinfo/info.xml" | sed -n 's/^[[:space:]]*<version>\([0-9][0-9.]*\)<\/version>$/\1/p')
test -n "$version"
mkdir -p dist
archive="dist/desearch-$version.tar.gz"
temporary=$(mktemp -d dist/.package.XXXXXX)
trap 'rm -rf "$temporary"' EXIT HUP INT TERM
git -c tar.umask=0022 archive --format=tar --prefix=desearch/ "$revision" > "$temporary/source.tar"
gzip -n -9 -c "$temporary/source.tar" > "$temporary/release.tar.gz"
mv "$temporary/release.tar.gz" "$archive"
printf '%s\n' "$archive"
