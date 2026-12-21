#!/usr/bin/env bash
#
# Cut a release: stamp the version, promote Unreleased, archive the previous cut.
#
# A pull request does not bump Version and does not tag. This script is the
# separate, deliberate act that does — run by a human who has decided that what
# has accumulated under ## [Unreleased] is worth a number.
#
# It deliberately does NOT commit and does NOT tag. It edits files, prints what
# it touched, and prints the tag command for you to run once you have read the
# diff. --tag opts into tagging; nothing opts into committing.
#
# Usage:
#   tools/cut-release.sh release "one-line headline"
#   tools/cut-release.sh release "the batch door" --dry-run
#   tools/cut-release.sh release "envelope fix" --tag
#   tools/cut-release.sh release "admin-only fix" --front-end=no   (no public change: updates leave caches warm)
#
# Numbering is by date (docs/VERSIONING.md, owner 2026-10-11): YYYY.M.N, N the
# cut's place in its month (2026.10.1, 2026.10.2, then 2026.11.1). One site
# installs this plugin and nobody else ever will, so the number only has to go
# up and say how old an install is. `fix` and `patch` are accepted and mean the
# same as `release`: the CHANGELOG says what a cut is, the number does not.
#
# Refuses: a dirty worktree, an empty Unreleased, an unparseable Version, and
# a previous cut whose section GREW since its tag (a branch opened before that
# cut lands its bullet under the released heading, where the cut would archive
# it as if it had shipped — bitten twice on 2026-09-11, #1167 and #1171).
#
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

PLUGIN_FILE="signal-and-noise-tools.php"
CHANGELOG="CHANGELOG.md"
ARCHIVE="docs/changelog/v13.md"

die() { printf 'cut-release: %s\n' "$1" >&2; exit 1; }

# ── arguments ────────────────────────────────────────────────────────────
LEVEL="${1:-}"
HEADLINE="${2:-}"
DRY_RUN=0
DO_TAG=0
# Owner 2026-10-05 (option B): does this release change the public site? The
# answer is written into the plugin header; the theme's update purge and the
# plugin's rollover skip the cache purge on 'no'. Default 'yes': when in doubt, purge.
FRONT_END=yes
shift 2 2>/dev/null || true
for arg in "$@"; do
  case "$arg" in
    --dry-run) DRY_RUN=1 ;;
    --tag)     DO_TAG=1 ;;
    --front-end=yes) FRONT_END=yes ;;
    --front-end=no)  FRONT_END=no ;;
    *) die "unknown option: $arg" ;;
  esac
done

# By date (owner decision 2026-10-11, docs/VERSIONING.md): every cut is the
# next number of its month. `major` is refused: the first number is the year,
# not a claim about breakage; a breaking release says BREAKING in its headline.
case "$LEVEL" in
  release|minor|fix|patch) LEVEL=release ;;
  major) die "there is no 'major' cut: the first number is the year. Cut a release and put BREAKING in the headline if it breaks something." ;;
  *) die "first argument must be release (got '${LEVEL}')" ;;
esac
[ -n "$HEADLINE" ] || die "second argument must be a one-line headline"
case "$HEADLINE" in
  *$'\n'*) die "headline must be a single line" ;;
esac

# ── refuse a dirty worktree ──────────────────────────────────────────────
# A release edits tracked files. Doing that on top of unrelated uncommitted
# work makes the resulting diff unreviewable, and this script's whole promise
# is that you read the diff before tagging.
if [ -n "$(git status --porcelain)" ]; then
  die "worktree is dirty. Commit or stash first - a release must be reviewable as its own diff."
fi

# ── current version, read with CI's own regex ────────────────────────────
# Same pattern as .github/workflows/ci.yml so the two can never disagree about
# what the current version is.
CURRENT="$(grep -m1 -E '^\s*\*\s*Version:' "$PLUGIN_FILE" | grep -oE '[0-9]+\.[0-9]+\.[0-9]+' || true)"
[ -n "$CURRENT" ] || die "could not parse Version: from ${PLUGIN_FILE}"

IFS=. read -r MAJ MIN PAT <<< "$CURRENT"
# YYYY.M.N: the next N in this UTC month, or 1 when the month changed (or the
# current version is from before the date scheme, like 24.0.0).
YEAR="${SN_CUT_YEAR:-$(date -u +%Y)}"
MONTH="${SN_CUT_MONTH:-$(date -u +%-m)}"
if [ "$MAJ" = "$YEAR" ] && [ "$MIN" = "$MONTH" ]; then
  NEXT="${YEAR}.${MONTH}.$((PAT + 1))"
else
  NEXT="${YEAR}.${MONTH}.1"
fi
# Never down: a cut that would not sort above the installed version is refused.
command -v php >/dev/null 2>&1 || die "php is required for the version-order check (version_compare)."
php -r 'exit(version_compare($argv[1], $argv[2]) > 0 ? 0 : 1);' "$NEXT" "$CURRENT" 2>/dev/null \
  || die "next version ${NEXT} does not sort above ${CURRENT}; refusing to go down."
TODAY="$(date -u +%Y-%m-%d)"

# ── Unreleased must have something in it ─────────────────────────────────
# "Nothing to cut" is not a release. Heading plus whitespace does not count.
# ── the section currently sitting in the root file, which moves to archive ──
PREVIOUS_CUT="$(awk '
  /^## \[Unreleased\]/ { seen_unreleased = 1; next }
  seen_unreleased && /^## \[/ { inside = 1 }
  inside { print }
' "$CHANGELOG")"

# ── refuse a previous cut that grew after it was tagged ──────────────────
# The failure mode: a PR branched BEFORE the last cut adds its bullet under
# what was then ## [Unreleased]. After the cut lands on main, that heading is
# ## [x.y.z] — released, tagged — so the squash-merge drops the bullet under
# a version that has already shipped without it. The next cut would archive
# it there, silently. The guard compares the previous cut's section as it is
# NOW against the same section as of its own tag: any bullet present now and
# absent then belongs under Unreleased.
#
# Measured against the tag, not the version commit, because the tag is what
# a reader's site installed. If the tag is not fetched, the guard cannot
# measure and says so — loudly, as a NOTE, never as a pass.
# A bullet's lead: its bold title, or its first 60 characters without one.
bullet_leads() {
  awk '/^- / { print ( match( $0, /^- \*\*[^*]*\*\*/ ) ? substr( $0, 1, RLENGTH ) : substr( $0, 1, 60 ) ) }' | sort -u
}
cut_grew_since_tag() {
  local tag="v${CURRENT}"
  if ! git rev-parse -q --verify "refs/tags/${tag}" >/dev/null 2>&1; then
    echo "  NOTE: tag ${tag} is not fetched, so the grown-section guard could not run (git fetch --tags origin)." >&2
    return 1
  fi
  local at_tag
  at_tag="$(git show "${tag}:${CHANGELOG}" 2>/dev/null | awk -v v="${CURRENT}" '
    index($0, "## [" v "]") == 1 { inside = 1; next }
    inside && /^## \[/          { exit }
    inside                       { print }
  ')"
  # Bullets in the section now that were not in it at the tag. Blank lines and
  # subsection headings are shape, not content: only bullets count. A bullet is
  # known by its lead, so one that was reworded after the tag is still the
  # bullet that shipped, and one under a new lead is new.
  comm -13 <(printf '%s\n' "$at_tag" | bullet_leads) \
           <(printf '%s\n' "$PREVIOUS_CUT" | bullet_leads)
}
if [ -n "$PREVIOUS_CUT" ]; then
  GROWN="$(cut_grew_since_tag)" || true
  if [ -n "$GROWN" ]; then
    printf 'cut-release: ## [%s] has grown since tag v%s was cut. These bullets landed under a RELEASED heading and would be archived as if they had shipped:\n' "$CURRENT" "$CURRENT" >&2
    printf '%s\n' "$GROWN" | cut -c1-120 | sed 's/^/  /' >&2
    die "move them under ## [Unreleased] (a branch opened before the last cut put them there), then cut again."
  fi
fi

UNRELEASED_BODY="$(awk '
  /^## \[Unreleased\]/ { inside = 1; next }
  inside && /^## \[/   { exit }
  inside               { print }
' "$CHANGELOG")"

if [ -z "$(printf '%s' "$UNRELEASED_BODY" | tr -d '[:space:]')" ]; then
  die "## [Unreleased] is empty - nothing to cut. Add a bullet, or you are tagging a no-op."
fi

echo "cut-release"
echo "  current : ${CURRENT}"
echo "  next    : ${NEXT}  (${LEVEL})"
echo "  headline: ${HEADLINE}"
echo "  date    : ${TODAY}"
echo

# The last release whose public output this one still matches. A "no" alone
# describes only the step from the release before; an update that jumps past
# a public release, or rolls back, must still purge (Codex P1 on #1924).
# "yes" starts a new baseline; "no" inherits the current one, and a release
# cut before the header existed is its own baseline.
OLD_BASELINE="$(grep -m1 -E '^[[:space:]]*\*[[:space:]]*Front-End Baseline:' "$PLUGIN_FILE" | sed -E 's/.*Front-End Baseline:[[:space:]]*//; s/[[:space:]]*$//' || true)"
if [ "$FRONT_END" = yes ]; then
  BASELINE="$NEXT"
elif [[ "$OLD_BASELINE" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]]; then
  BASELINE="$OLD_BASELINE"
else
  BASELINE="$CURRENT"
fi

if [ "$DRY_RUN" -eq 1 ]; then
  echo "  --dry-run: nothing written. Would edit:"
  echo "    ${PLUGIN_FILE}       Version: ${CURRENT} -> ${NEXT}"
  echo "    ${PLUGIN_FILE}       Front-End Change: ${FRONT_END} (a 'no' leaves the caches warm on update)"
  echo "    ${PLUGIN_FILE}       Front-End Baseline: ${BASELINE} (an update from older than this purges)"
  echo "    ${CHANGELOG}         promote Unreleased to '## [${NEXT}] - ${TODAY} - ${HEADLINE}'"
  if [ -n "$PREVIOUS_CUT" ]; then
    echo "    ${ARCHIVE}           receive the previous cut ($(printf '%s' "$PREVIOUS_CUT" | grep -m1 -oE '^## \[[0-9.]+\]' || echo 'current section'))"
  else
    echo "    ${ARCHIVE}           (nothing to archive - root carries no previous cut)"
  fi
  echo
  echo "  Unreleased carries $(printf '%s\n' "$UNRELEASED_BODY" | grep -c '[^[:space:]]' || true) non-blank line(s)."
  exit 0
fi

# ── 1. plugin header (SNT_VERSION is derived from it; never hardcode) ────
tmp="$(mktemp)"
# `next` is an awk STATEMENT, not a usable variable name. Passing -v next=...
# breaks this substitution AND the CHANGELOG rewrite below, and --dry-run does
# not exercise either, so both looked fine until the real path ran.
awk -v cur="$CURRENT" -v nextver="$NEXT" '
  !done && /^[[:space:]]*\*[[:space:]]*Version:/ { sub(cur, nextver); done = 1 }
  { print }
' "$PLUGIN_FILE" > "$tmp" && mv "$tmp" "$PLUGIN_FILE"

# ── 1b. Front-End Change and Baseline headers: replaced, or added under Version
tmp="$(mktemp)"
awk -v fe="$FRONT_END" -v base="$BASELINE" '
  /^[[:space:]]*\*[[:space:]]*Front-End (Change|Baseline):/ { next }
  { print }
  !done && /^[[:space:]]*\*[[:space:]]*Version:/ { print " * Front-End Change: " fe; print " * Front-End Baseline: " base; done = 1 }
' "$PLUGIN_FILE" > "$tmp" && mv "$tmp" "$PLUGIN_FILE"
grep -qE "^[[:space:]]*\*[[:space:]]*Front-End Change: ${FRONT_END}\$" "$PLUGIN_FILE" || die "could not write the Front-End Change header"
grep -qE "^[[:space:]]*\*[[:space:]]*Front-End Baseline: ${BASELINE}\$" "$PLUGIN_FILE" || die "could not write the Front-End Baseline header"

# ── 2. archive receives the previous cut, newest-first under the header ──
if [ -n "$PREVIOUS_CUT" ]; then
  # Never archive a section the archive already carries. Root holds the current
  # cut, the archive holds everything older, so this should be impossible - but a
  # duplicated release section is corruption nobody notices until they are
  # reading history, so it is checked rather than assumed.
  prev_heading="$(printf '%s' "$PREVIOUS_CUT" | grep -m1 -oE '^## \[[0-9.]+\]' || true)"
  if [ -n "$prev_heading" ] && grep -qF "$prev_heading" "$ARCHIVE"; then
    die "archive already contains ${prev_heading} - refusing to duplicate it. Root and archive have drifted; fix that before cutting."
  fi
  # Insert directly above the archive's newest entry so the file stays
  # newest-first. The split point is FOUND, not a hardcoded line number: the
  # preamble's length changes whenever someone edits it, and a stale constant
  # would splice a release section into the middle of a sentence.
  first_heading_line="$(grep -n -m1 -E '^## \[' "$ARCHIVE" | cut -d: -f1)"
  [ -n "$first_heading_line" ] || die "no '## [' heading found in ${ARCHIVE}."
  tmp="$(mktemp)"
  head -n $((first_heading_line - 1)) "$ARCHIVE" > "$tmp"
  printf '%s\n\n' "$PREVIOUS_CUT" >> "$tmp"
  tail -n +"$first_heading_line" "$ARCHIVE" >> "$tmp"
  mv "$tmp" "$ARCHIVE"
fi

# ── 3. root: fresh empty Unreleased, old Unreleased becomes the new cut ──
# Consolidate duplicate "### X" headings before promoting (#1007). Rule 2 has
# every PR prepend its own section in its own branch, and at PR time an author
# cannot see what another open branch will add — so a release landing more than
# one PR carried "### Fixed" twice into the changelog, the archive, and the
# GitHub release notes, which are extracted from exactly this block.
body_tmp="$(mktemp)"
printf '%s\n' "$UNRELEASED_BODY" | awk -f "$ROOT/tools/lib/consolidate-changelog-sections.awk" > "$body_tmp"

tmp="$(mktemp)"
awk -v nextver="$NEXT" -v today="$TODAY" -v headline="$HEADLINE" -v bodyfile="$body_tmp" '
  /^## \[Unreleased\]/ {
    print "## [Unreleased]"
    print ""
    print "## [" nextver "] - " today " \xe2\x80\x94 " headline
    print ""
    while ( ( getline body_line < bodyfile ) > 0 ) { print body_line }
    close( bodyfile )
    print ""
    inside_unreleased = 1
    next
  }
  inside_unreleased && /^## \[/ { dropping_previous = 1; inside_unreleased = 0 }
  inside_unreleased { next }   # the ORIGINAL body lines: replaced by the consolidated copy above
  dropping_previous { next }
  { print }
' "$CHANGELOG" > "$tmp" && mv "$tmp" "$CHANGELOG"
rm -f "$body_tmp"

echo "  edited:"
echo "    ${PLUGIN_FILE}"
echo "    ${CHANGELOG}"
[ -n "$PREVIOUS_CUT" ] && echo "    ${ARCHIVE}"
echo
echo "  Nothing was committed. Read the diff, then:"
echo "    git add -A && git commit -m \"v${NEXT}: ${HEADLINE}\""

if [ "$DO_TAG" -eq 1 ]; then
  git tag -a "v${NEXT}" -m "v${NEXT} — ${HEADLINE}"
  echo "    tagged v${NEXT} (annotated, local). Push it with: git push origin v${NEXT}"
else
  echo "    git tag -a v${NEXT} -m \"v${NEXT} — ${HEADLINE}\" && git push origin v${NEXT}"
fi
