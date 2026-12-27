#!/usr/bin/env bash
#
# Fetch the WordPress core files the standalone sweep runs on, into one dir.
#
# Some suites run core's own code rather than a stub: the HTML API
# (WP_HTML_Tag_Processor for the host rewrite pins and every link, image and
# title reader; WP_HTML_Processor for the inline-SVG reader), kses.php for the notice
# and active-content pins, formatting.php for the emoji fingerprint,
# robots-template.php and link-template.php for the head pins
# (tests/seo-head-on-core.php), class-wp.php and post.php for the feed
# conditional GET (tests/feed-conditional-get.php), the block parser for the
# /resume parse-and-re-save pin (tests/resume-one.php) and for every
# reader that walks parse_blocks(), and blocks.php for excerpt_remove_blocks()
# (tests/lib/wp-html-api.php loads them for the suites that need them). The
# shortcode API (shortcodes.php) is for tests/template-shortcodes-on-core.php. The
# block processor is for the suites that load tests/lib/wp-core-blocks.php. The
# hook API (plugin.php) and the post-content render callback are for
# tests/bilingual-fallback-on-core.php. The REST schema validator
# (rest-api.php), its client prep (json-schema.php), WP_Error and WP_Ability
# are for tests/abilities-bodyless-on-core.php. The REST request, response and
# server classes are for the MCP Adapter suites (tests/mcp-adapter-*-on-adapter.php),
# which hand the adapter a real WP_REST_Request and read core's own refusal. The
# meta API (meta.php, with the lazyloader it loads) and the two REST meta field
# classes are for tests/rest-meta-contexts-on-core.php. A standalone sweep has
# no WordPress, so this pulls exactly those files from the wordpress-develop
# mirror at the version the sandbox runs. CI calls it in both sweep jobs; run it
# by hand the same way.
#
# Usage:  bash tools/fetch-wp-test-core.sh <dir>
#         SNT_WP_HTML_API=<dir>/wp-includes/html-api bash tests/run.sh
#
# WP_TEST_CORE_REF overrides the wordpress-develop branch or tag (default 7.2,
# the version production runs).
#
set -euo pipefail

dir="${1:-}"
if [ -z "$dir" ]; then
	echo "usage: bash tools/fetch-wp-test-core.sh <dir>" >&2
	exit 2
fi

ref="${WP_TEST_CORE_REF:-7.2}"
files=(
	src/wp-includes/html-api/class-wp-html-tag-processor.php
	src/wp-includes/html-api/class-wp-html-attribute-token.php
	src/wp-includes/html-api/class-wp-html-span.php
	src/wp-includes/html-api/class-wp-html-text-replacement.php
	src/wp-includes/html-api/class-wp-html-decoder.php
	src/wp-includes/html-api/html5-named-character-references.php
	src/wp-includes/html-api/class-wp-html-doctype-info.php
	src/wp-includes/html-api/class-wp-html-unsupported-exception.php
	src/wp-includes/html-api/class-wp-html-active-formatting-elements.php
	src/wp-includes/html-api/class-wp-html-open-elements.php
	src/wp-includes/html-api/class-wp-html-token.php
	src/wp-includes/html-api/class-wp-html-stack-event.php
	src/wp-includes/html-api/class-wp-html-processor-state.php
	src/wp-includes/html-api/class-wp-html-processor.php
	src/wp-includes/class-wp-token-map.php
	src/wp-includes/kses.php
	src/wp-includes/formatting.php
	src/wp-includes/robots-template.php
	src/wp-includes/link-template.php
	src/wp-includes/class-wp.php
	src/wp-includes/post.php
	src/wp-includes/class-wp-block-processor.php
	src/wp-includes/class-wp-block-parser.php
	src/wp-includes/class-wp-block-parser-block.php
	src/wp-includes/class-wp-block-parser-frame.php
	src/wp-includes/blocks.php
	src/wp-includes/shortcodes.php
	src/wp-includes/plugin.php
	src/wp-includes/class-wp-hook.php
	src/wp-includes/class-wp-filter-sentinel.php
	src/wp-includes/blocks/post-content.php
	src/wp-includes/class-wp-error.php
	src/wp-includes/rest-api.php
	src/wp-includes/json-schema.php
	src/wp-includes/abilities-api/class-wp-ability.php
	src/wp-includes/class-wp-http-response.php
	src/wp-includes/rest-api/class-wp-rest-response.php
	src/wp-includes/rest-api/class-wp-rest-request.php
	src/wp-includes/rest-api/class-wp-rest-server.php
	src/wp-includes/meta.php
	src/wp-includes/class-wp-metadata-lazyloader.php
	src/wp-includes/rest-api/fields/class-wp-rest-meta-fields.php
	src/wp-includes/rest-api/fields/class-wp-rest-post-meta-fields.php
)

# Two git requests: the tree of that version, then the files above in one batch.
# The repository is a new one in the system's temporary folder, so no other
# checkout is touched, whatever git variables the caller has set.
unset $(git rev-parse --local-env-vars)
export GIT_TERMINAL_PROMPT=0
src="$(mktemp -d)"
git init -q "$src"
core() { git -C "$src" -c core.autocrlf=false "$@"; }
core config remote.origin.url https://github.com/WordPress/wordpress-develop.git
core fetch -q --depth 1 --filter=blob:none origin "$ref"
core ls-tree FETCH_HEAD -- "${files[@]}" | awk '{ print $3 }' |
	core -c fetch.negotiationAlgorithm=noop fetch -q --no-tags --no-write-fetch-head --filter=blob:none --stdin origin
core checkout -q FETCH_HEAD -- "${files[@]}"
mkdir -p "$dir"
cp -R "$src/src/wp-includes" "$dir/"

echo "SNT_WP_HTML_API=$dir/wp-includes/html-api"
