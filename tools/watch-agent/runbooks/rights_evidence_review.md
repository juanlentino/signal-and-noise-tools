# rights_evidence_review

A composed month of rights evidence waits to post to the public,
append-only ledger, or a rule held it. You never post, hold, lift or
retract. You find out why, and recommend.

1. Call `signal-noise/rights-evidence` with no input (it takes none). Read
   `in_review`, `hold_reasons`, and in `months` the `summary` of the held
   month and of the month before it. Those summaries are the counts the
   "moved more than 3x" rule compared; use them, not a new query.
2. For each crawler a hold reason names, record its two counts and the ratio.
   A reason written since 2026-12-02 ends with how much of each count
   Cloudflare verified. When almost none was, the move is in clients that
   only claimed the crawler's name: check `agent_networks` in
   `signal-noise/get-machine-readers-crosstab` for one network carrying
   many crawler names, and say so. That is a named cause for the move, not
   by itself a reason to lift: whether such a month should post is the
   owner's.
3. Look for one cause on our side before believing the crawlers changed:
   - Did every named crawler move the same way by a similar factor? That
     points to us (a block rule, a robots change, a sensor or classification
     change), not to several companies changing at once.
   - `signal-noise/get-deploy-status` for the rights-signals worker's
     version, `signal-noise/get-cron-history` for the monthly compose, and
     `signal-noise/edge-errors-summary` for a gap in collection. A worker
     release, a rule change or a gap inside the month is a named cause.
   - Was the earlier month the odd one (a burst), with this month back at
     the level before it? Read the months further back in the same output.
   - `signal-noise/get-machine-readers-crosstab` takes only `days` (a
     trailing window, at most 90). Use it only for the recent trend, and
     call what it gives an estimate; it cannot read a calendar month.
4. The finding: the month, each crawler's two counts, whether they moved
   together, and the cause with its evidence, or "no cause found".
5. `recommend`, exactly one of:
   - "Keep the hold: <the cause>, so the counts for <month> are not
     comparable."
   - "Lift the hold: <the cause> explains the move and the counts are right
     as collected." Only with a named cause that a read confirms.
   - "Keep the hold: no cause found." The default. That the numbers look
     plausible is never a reason to lift.
