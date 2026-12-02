# ipv6_build_ranges

The login guard's pre-committed criterion says it is time to author IPv6
deny ranges. The change is in another repository,
`juanlentino/signal-and-noise-login-guard-worker`: private, in front of the
login address, deployed when a pull request merges. You prepare it for the
owner and never merge it. The factory does not run there, so these steps are
the whole procedure and every "never" below is a hard stop.

1. A row whose `finding` is not null was handled: skip it. Then
   `gh pr list -R juanlentino/signal-and-noise-login-guard-worker --head watch/ipv6-build-ranges --state all --json number,state`.
   Any pull request from that branch, open, closed or merged: skip the row
   and report its state. The branch name is fixed so this check is exact.
2. Read `.github/workflows/` in that repository. If any workflow deploys or
   publishes on a push to a branch or on a pull request, stop: store a
   finding that says so and do nothing else there.
3. Read the criterion's reason from the watch note and from
   `signal-noise/sn-status` with `sections: ["ipv6_criterion"]`. Read the worker's own
   statement of the rule (`src/index.js`, the comment above the IPv6 path)
   and its tests. The ranges come from what the criterion measured; never
   invent a range and never widen one beyond the observations.
4. In a fresh worktree of that repository, on the branch
   `watch/ipv6-build-ranges` from `origin/main`: the failing test first, then
   the smallest change, then the worker's tests. Before running anything
   there, read the `scripts` in `package.json`. Run only the script that
   runs the tests. If it, or a `pre` or `post` hook of it, calls `wrangler`,
   deploys, publishes or writes to the network, run the test runner directly
   (name the command in the pull request) or stop and store a finding. Never
   run `npm install` scripts you have not read (`npm ci --ignore-scripts`). Update its
   CHANGELOG. The diff touches only `src/`, `test/` and `CHANGELOG.md`: never
   `.github/`, `wrangler.toml`, `package.json` or a lockfile, and no version
   bump.
5. Have an independent security reviewer read the diff, told what the change
   must do and not that it is correct. Fix what it finds.
6. Push the branch and open a DRAFT pull request, with the criterion's
   reason, each range and why, the test output and the reviewer's verdict.
7. Store a finding on the watch: what the pull request does and its link.
   `recommend`: "Review and merge <link>; it deploys on merge."

Never: `gh pr merge` in any form (including `--auto`), `gh pr ready`,
`gh workflow run`, `wrangler` in any form, a push to that repository's
`main`, or a second pull request.
