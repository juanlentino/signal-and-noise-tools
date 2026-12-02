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
- `gh pr list --state open --json number,headRefName` lists a pull request
  whose branch starts with `cut/`: do not make another. If every check on it
  is green and its diff is what step 4 allows, go to step 4 with it.
  Otherwise report it and stop.

## Whether to cut

All of these, each from the command named; otherwise say which failed, stop:
- the newest tag is at least seven days old:
  `git for-each-ref --sort=-creatordate --count=1 --format='%(refname:short) %(creatordate:iso8601)' refs/tags`;
- `## [Unreleased]` in CHANGELOG.md on `origin/main` has at least one bullet;
- everything on main since that tag came from a watch job. List the commits
  with `git log <tag>..origin/main --format=%s`; each ends in its pull
  request number. For each, `gh pr view <n> --json state,closingIssuesReferences`
  must say MERGED and name an issue, and `gh issue view <issue> --json labels,author`
  must show the label `factory:watch` and the owner as author. There must be
  at least one. If any commit fails this, main holds work the owner has not
  decided to ship: say "the cut is the owner's" and stop. The owner's ruling
  covers what the watch agent merged, nothing else;
- no bullet under `## [Unreleased]` sits under `### Security`, says BREAKING
  or names a data migration;
- main is green:
  `gh run list --branch main --limit 10 --json name,conclusion,headSha`
  shows no failure on main's head commit.

## The cut

1. On a clean checkout of `origin/main`, run
   `tools/cut-release.sh release "<headline>" --front-end=<yes|no> --dry-run`
   and read the version it prints, `<next>`. Then
   `git checkout -b cut/<next> origin/main`. The headline is one plain sentence naming the most visible
   change. `--front-end=yes` unless every Unreleased bullet is about the
   admin, `tools/`, tests or docs.
2. Read the dry run. If the version is not the next one by the rule in
   docs/VERSIONING.md, stop and report.
3. Run it for real, commit as `v<next>: <headline>`, push, and open the pull
   request with that title.
4. Merge it with `gh pr merge <number> --squash --match-head-commit <sha>`
   only when `gh pr checks <number>` shows every check passed (pending is not
   green; report and let the next run finish it) and its diff is exactly: in
   `signal-and-noise-tools.php` the `Version`, `Front-End Change` and
   `Front-End Baseline` header lines; `CHANGELOG.md`; and the archive file
   under `docs/changelog/`. Anything else in the diff: stop and report.
5. `gh workflow run release.yml -f version=<next>` and confirm the tag
   points at the merge commit.

Installing the release on the site is the owner's, unless plugin
auto-updates are on. Say in the report that a release is waiting.
