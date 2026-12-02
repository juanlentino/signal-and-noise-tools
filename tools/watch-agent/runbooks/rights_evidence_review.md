# rights_evidence_review

A composed month of rights evidence waits to post to the public,
append-only ledger, or a rule held it. You never post, hold, lift or retract.
You find out why, and recommend.

1. Read `signal-noise/rights-evidence` with `in_review` and `hold_reasons`.
   Note the month and each hold reason exactly.
2. For a "moved more than 3x" hold, compare that month with the month before
   for each named crawler: `signal-noise/get-machine-readers-crosstab` over
   each month. For each crawler record the two counts and the ratio.
3. Look for one cause on our side before believing the crawlers changed:
   - Did every named crawler move in the same direction by a similar factor?
     That points to us (a block rule, a robots change, a sensor or
     classification change), not to several companies changing at once.
   - Read the deploy status and the rights-signals worker's version history
     for the month, the cron history for the monthly compose, and the edge
     error summary. A worker release, a rule change or a gap in collection
     inside the month is a named cause.
   - Was the earlier month the odd one (a burst), with this month back at
     the level of the months before it? Read two more months back.
4. The finding: the month, each crawler's two counts, whether they moved
   together, and the cause you found with its evidence, or "no cause found".
5. `recommend`, exactly one of:
   - "Keep the hold: <the cause>, the counts for <month> are not comparable."
   - "Lift the hold: <the cause> explains the move and the counts are right
     as collected." Only with a named cause that a read confirms.
   - "Keep the hold: no cause found." The default. A model's judgment that
     the numbers look fine is never a reason to lift.
