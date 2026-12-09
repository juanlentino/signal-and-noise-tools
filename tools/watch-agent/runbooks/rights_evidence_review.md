# rights_evidence_review

A composed month of rights evidence waits to post to the public,
append-only ledger, or a rule held it. You never post, hold, lift or
retract. You find out why, and recommend.

Under the owner ruling of 2026-12-09 a train count that moved more than 3x holds nothing. The
rule compares credited train reads (impostors left out), the record states
the move in `crawling.train_swing`, and the month posts when its 72-hour
window ends. What holds a month now is a fault: a compose or ledger-walk
error, a sensor read that does not cover the month, or a worker refusal.

1. Call `signal-noise/rights-evidence` with no input (it takes none). Read
   `in_review`, `hold_reasons`, and in `months` the `summary` of the month
   and of the month before it: `train` (claimed), `train_credited`, and
   `train_swing` when the record states one.
2. A month in `in_review` with a `train_swing`: it posts on its own. Say
   which crawler, both counts, and whether the sentence compares credited
   counts, a count re-read from the sensor, or claimed counts (it says
   which). Then look for one cause on our side:
   - Did every named crawler move the same way by a similar factor? That
     points to us (a block rule, a robots change, a sensor or classification
     change), not to several companies changing at once.
   - `signal-noise/get-deploy-status` for the rights-signals worker's
     version, `signal-noise/get-cron-history` for the monthly compose, and
     `signal-noise/edge-errors-summary` for a gap in collection.
   - Was the earlier month the odd one (a burst), with this month back at
     the level before it? Read the months further back in the same output.
   - `signal-noise/get-machine-readers-crosstab` takes only `days` (a
     trailing window, at most 90). Use it only for the recent trend, and
     call what it gives an estimate; it cannot read a calendar month.
3. A month in `hold_reasons`: read the reason.
   - "truncated" or "sensor": the read did not cover the month. Nothing of
     it was stored. Check the sensor (`signal-noise/get-deploy-status`,
     `signal-noise/edge-errors-summary`) and say whether today's read would
     cover it. The hold stays until the owner lifts it.
   - "the worker refused": name the divergences. The next pass recomposes
     the family; the hold stays until the owner lifts it.
   - "crawling.train moved from" with no "credited" or "claimed" in it: a
     hold the old rule placed. The daily pass releases it and composes the
     month again once the sensor read covers it; say whether that has
     happened, and if not, which read fails.
   - No reason: the owner's own hold. Report it and stop.
4. The finding: the month, each crawler's counts (claimed and credited),
   the swing sentence or the hold reason as stored, and the cause with its
   evidence, or "no cause found".
5. `recommend`, exactly one of:
   - "Nothing to do: <month> posts on <when>, the record states the swing."
   - "Hold <month> before <when>: <the cause on our side>, so its counts
     are not right as collected." Only with a named cause that a read
     confirms.
   - "Keep the hold: <the fault>, the read still does not cover the month."
   - "Lift the hold: today's read covers <month>." Only for a fault hold
     whose read you confirmed.
