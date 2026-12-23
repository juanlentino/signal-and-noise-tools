#!/usr/bin/env bash
#
# Fetch the official MCP Adapter, at one pinned release, for the test sweep.
#
# The on-adapter suites (tests/mcp-adapter-*-on-adapter.php) drive the adapter's
# real request handler beside our own doors and pin where the two agree and
# where they do not. A stub would prove nothing, so this fetches the real
# plugin: the WordPress.org release ZIP, which carries the vendored
# php-mcp-schema the git tag does not.
#
# The archive is checked against a sha256 pinned here BEFORE it is unpacked,
# and a mismatch stops the run. It is unpacked into the directory you name and
# nowhere else: never inside this repository, so it can never be committed or
# shipped. Nothing here runs it; only a test process loads its classes. No
# site is touched: this installs nothing.
#
# Usage:  bash tools/fetch-mcp-adapter-test.sh <dir>
#         SNT_MCP_ADAPTER=<dir>/mcp-adapter php tests/mcp-adapter-parity-on-adapter.php
#
# To move the pin: change both lines below and SNT_MCP_ADAPTER_TESTED in
# inc/watches.php together, then run the on-adapter suites. They are written to
# go red when the adapter's behavior moves.
#
set -euo pipefail

version="0.7.4"
sha256="60d0b724a97690823324cb2251259dfa855bfeb51edc3f97c8a4e2eefc310cc9"

dir="${1:-}"
if [ -z "$dir" ]; then
	echo "usage: bash tools/fetch-mcp-adapter-test.sh <dir>" >&2
	exit 2
fi

mkdir -p "$dir"
dir="$(cd "$dir" && pwd -P)"
repo="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd -P)"
case "$dir/" in
	"$repo/"*)
		rmdir "$dir" 2>/dev/null || true
		echo "refusing to unpack inside the repository: $dir" >&2
		exit 2
		;;
esac

zip="$dir/mcp-adapter.$version.zip"
curl -fsSL --retry 3 --retry-delay 2 "https://downloads.wordpress.org/plugin/mcp-adapter.$version.zip" -o "$zip"

if command -v sha256sum >/dev/null 2>&1; then
	got="$(sha256sum "$zip" | cut -d' ' -f1)"
else
	got="$(shasum -a 256 "$zip" | cut -d' ' -f1)"
fi
if [ "$got" != "$sha256" ]; then
	rm -f "$zip"
	echo "sha256 mismatch for mcp-adapter.$version.zip" >&2
	echo "  pinned: $sha256" >&2
	echo "  got:    $got" >&2
	exit 1
fi

rm -rf "$dir/mcp-adapter"
unzip -q "$zip" 'mcp-adapter/*' -d "$dir"
rm -f "$zip"

if [ ! -f "$dir/mcp-adapter/includes/Core/McpServer.php" ]; then
	echo "the archive did not hold mcp-adapter/includes/Core/McpServer.php" >&2
	exit 1
fi

echo "SNT_MCP_ADAPTER=$dir/mcp-adapter"
