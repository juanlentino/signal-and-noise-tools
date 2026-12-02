# The weekly cut

Owner, 2026-12-02: changes the watch agent merged may go out in one batched
weekly cut. This is the only cut you make.

Cut only when all of these hold; otherwise say which one failed and stop:
- it is Monday in the site's time zone;
- the last release tag is at least seven days old;
- `## [Unreleased]` in CHANGELOG.md has at least one bullet, and at least one
  pull request merged since the last tag was a watch job (its issue carries
  `factory:watch`);
- `main` is green.

Then, exactly as docs/VERSIONING.md and tools/cut-release.sh say:
1. `tools/cut-release.sh release "<headline>" --front-end=<yes|no> --dry-run`
   on a fresh branch from `origin/main`. The headline is one plain sentence
   naming the most visible change. `--front-end=yes` if any Unreleased
   bullet changes what a visitor's browser receives; when unsure, `yes`.
2. Read the dry run. If the version or the files are not what the rule
   predicts, stop and report.
3. Run it for real on `release/<version>`, commit as
   `v<version>: <headline>`, push, open the pull request with that title.
4. Merge it only when every check is green and the diff is the version line,
   the changelog promotion and the archived previous cut, nothing else.
   Never `--admin`.
5. Dispatch the release workflow for that version and confirm the tag points
   at the merge commit.

Installing the release on the site is the owner's, unless plugin auto-updates
are on. Say in the report that a release is waiting.
