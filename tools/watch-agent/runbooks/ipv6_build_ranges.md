# ipv6_build_ranges

The login guard's pre-committed criterion says it is time to author IPv6
deny ranges. The change is in another repository,
`juanlentino/signal-and-noise-login-guard-worker`, which is private, guards
the login address and deploys when a pull request merges. So this job is
prepared for the owner and never merged by you. The plugin's factory does
not run there; these steps stand in for it.

1. Find the pull request for this state: an open one in that repository
   whose title starts `Watch: ipv6_build_ranges [<key>]`. If it exists, skip
   the row.
2. Read the criterion and the reason from the watch note and from
   `sn-status{ipv6_criterion}`. Read the worker's own statement of the rule
   (`src/index.js`, the comment above the IPv6 path) and its tests. The
   ranges come from what the criterion measured; never invent a range and
   never widen one beyond what the observations support.
3. In a fresh worktree of that repository, on a branch from `origin/main`:
   write the failing test first, then the smallest change, then run the
   worker's full test suite. Update its CHANGELOG. Do not bump the version
   and do not deploy.
4. Have an independent security reviewer read the diff, told what the change
   must do and not that it is correct. Fix what it finds.
5. Push and open a draft pull request titled
   `Watch: ipv6_build_ranges [<key>]`, with the criterion's reason, the
   ranges and why each, the test output and the reviewer's verdict.
6. Store a finding on the watch (`signal-noise/watch-finding-set`): what the
   pull request does and its link. `recommend`: "Review and merge <link>; it
   deploys on merge."

Never merge it, never mark it ready for review on the owner's behalf, never
run a deploy, never touch `wrangler.toml` secrets or routes.
