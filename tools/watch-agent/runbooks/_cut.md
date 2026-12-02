# The weekly cut

Owner, 2026-12-02: changes the watch agent merged may go out in one batched
weekly cut. This is the only cut you make, and the one place besides
`job merge` where you merge: your own cut pull request, nothing else. The
tag is what the site's updater offers the owner, so a cut is a shipment.
docs/VERSIONING.md is the rule; where this file and it disagree, it wins and
you stop.

## First, finish a cut that was left half done

Run `git fetch --tags origin`. Read the `Version:` header of
`signal-and-noise-tools.php` on `origin/main`.
- No tag `v<that version>` exists: a cut merged and was never tagged. Run
  `gh workflow run release.yml -f version=<that version>`, confirm the tag
  now points at main's head, report, and stop. Do nothing else in this file.
- `gh pr list --search "head:cut/" --state open --json number,headRefName`
  lists an open cut pull request: do not make another. If every check on it
  is green and its diff is what step 4 allows, go to step 4 with it.
  Otherwise report it and stop.

## Whether to cut

All of these, each from the command named; otherwise say which failed, stop:
- the newest tag is at least seven days old:
  `git for-each-ref --sort=-creatordate --count=1 --format='%(refname:short) %(creatordate:iso8601)' refs/tags`;
- `## [Unreleased]` in CHANGELOG.md on `origin/main` has at least one bullet;
- a watch job merged since that tag:
  `gh issue list --label factory:watch --state closed --json number,closedAt`
  shows one closed after the tag's date;
- main is green:
  `gh run list --branch main --limit 10 --json name,conclusion,headSha`
  shows no failure on main's head commit.

## The cut

1. `git checkout -b cut/<next> origin/main`, where `<next>` is what
   `tools/cut-release.sh release "<headline>" --front-end=<yes|no> --dry-run`
   prints. The headline is one plain sentence naming the most visible
   change. `--front-end=yes` unless every Unreleased bullet is about the
   admin, `tools/`, tests or docs.
2. Read the dry run. If the version is not the next one by the rule in
   docs/VERSIONING.md, stop and report.
3. Run it for real, commit as `v<next>: <headline>`, push, and open the pull
   request with that title.
4. Merge it with `gh pr merge <number> --squash --match-head-commit <sha>`
   only when every check is green and its diff is exactly: in
   `signal-and-noise-tools.php` the `Version`, `Front-End Change` and
   `Front-End Baseline` header lines; `CHANGELOG.md`; and the archive file
   under `docs/changelog/`. Anything else in the diff: stop and report.
5. `gh workflow run release.yml -f version=<next>` and confirm the tag
   points at the merge commit.

Installing the release on the site is the owner's, unless plugin
auto-updates are on. Say in the report that a release is waiting.
