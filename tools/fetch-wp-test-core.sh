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
base="https://raw.githubusercontent.com/WordPress/wordpress-develop/$ref/src/wp-includes"
dest="$dir/wp-includes"
mkdir -p "$dest/html-api" "$dest/blocks" "$dest/abilities-api" "$dest/rest-api/fields"

# Five tries, so one 503 of the file server does not end a run. A loop and not
# curl --retry, which returns 0 for a 404 in some curl versions.
fetch() {
	local try
	for try in 1 2 3 4 5; do
		curl -sSfL "$1" -o "$2" && return 0
		[ "$try" = 5 ] || sleep $((try * 2))
	done
	echo "could not fetch $1" >&2
	return 1
}

for f in class-wp-html-tag-processor.php class-wp-html-attribute-token.php class-wp-html-span.php class-wp-html-text-replacement.php class-wp-html-decoder.php html5-named-character-references.php class-wp-html-doctype-info.php class-wp-html-unsupported-exception.php class-wp-html-active-formatting-elements.php class-wp-html-open-elements.php class-wp-html-token.php class-wp-html-stack-event.php class-wp-html-processor-state.php class-wp-html-processor.php; do
	fetch "$base/html-api/$f" "$dest/html-api/$f"
done
for f in class-wp-token-map.php kses.php formatting.php robots-template.php link-template.php class-wp.php post.php class-wp-block-processor.php class-wp-block-parser.php class-wp-block-parser-block.php class-wp-block-parser-frame.php blocks.php shortcodes.php plugin.php class-wp-hook.php class-wp-filter-sentinel.php blocks/post-content.php class-wp-error.php rest-api.php json-schema.php abilities-api/class-wp-ability.php class-wp-http-response.php rest-api/class-wp-rest-response.php rest-api/class-wp-rest-request.php rest-api/class-wp-rest-server.php meta.php class-wp-metadata-lazyloader.php rest-api/fields/class-wp-rest-meta-fields.php rest-api/fields/class-wp-rest-post-meta-fields.php; do
	fetch "$base/$f" "$dest/$f"
done

echo "SNT_WP_HTML_API=$dest/html-api"
