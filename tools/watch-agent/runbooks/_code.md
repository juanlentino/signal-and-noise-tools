# Code watches

A `code` watch is ripe when a change to this repository is due (a newer
Dompdf, a missing CSP hash, a core API that arrived).

1. Find the issue for this state: an open issue whose title is exactly
   `Watch: <id> [<key>]`. If one exists and is labeled `factory:needs-human`
   or `factory:ready`, it is waiting for the owner: skip the row. If one
   exists and is closed, the state was handled: skip the row.
2. Otherwise open it, as the owner, with the labels `factory` and
   `factory:watch`:
   - title: `Watch: <id> [<key>]`
   - body: the row's `label`, `why`, `read` and `note`, each under its own
     heading, and the line "Opened by the watch agent for a ripe watch."
     Nothing else. Do not add a plan: the factory's intake decides scope.
3. Run the factory on it exactly as `tools/factory/SKILL.md` says
   (`/factory run <issue>`). Its rules are not yours to relax: a public
   surface escalates, a failed round costs one, a blocked job escalates.
4. When the job reaches `ready` and `job ready` has run, run
   `tools/factory/job merge <id>`. If it merges, done. If it refuses, report
   the refusal word for word and leave the pull request for the owner.
5. Never open a second issue for the same `id` and `key`, and never more
   than two new issues in one run: the rest wait for the next run.
