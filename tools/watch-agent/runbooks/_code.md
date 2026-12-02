# Code watches

A `code` watch is ripe when a change to this repository is due. One issue
per watch, never one per run.

1. List this watch's issues by label, not by title (the factory never reads
   raw issue text):
   `gh issue list --label factory:watch --label "watch:<id>" --state all --json number,state,stateReason,labels,closedAt`
   - Any open issue, whatever its other labels: the watch already has its
     job. If it is labeled `factory:ready`, run
     `tools/factory/job merge <number>` only when this checkout has that job
     (`tools/factory/job status <number>`); otherwise leave it. Then skip
     the row.
   - A closed issue whose `stateReason` is `NOT_PLANNED`: the owner said
     no. Skip the row, always, and say so.
   - A closed issue that closed in the last 30 days: skip the row and say
     the watch is still ripe after its issue closed.
   - Otherwise go on.
2. Create the label `watch:<id>` if it does not exist, then open the issue
   as the owner (these are the owner's credentials; `job merge` checks that
   the author is the owner), with the labels `factory`, `factory:watch` and
   `watch:<id>`:
   - title: `Watch: <the row's label>`
   - body: the line "Opened by the watch agent for the ripe watch `<id>`.",
     then the row's `read` under a heading. Add the row's `why` and `note`,
     each under its own heading, only when the row says
     `public_note: true`. Otherwise add: "The details are on the site: read
     `signal-noise/watches`." Nothing else, and no plan: the factory's
     intake decides scope.
3. Run the factory on it exactly as `tools/factory/SKILL.md` says
   (`/factory run <issue>`). Its rules are not yours to relax.
4. When the job reaches `ready` and `job ready` has run,
   `tools/factory/job merge <id>`. If it merges, done. If it refuses, report
   the refusal word for word; the pull request is the owner's.
