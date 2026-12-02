# Diagnose (the default for a `diagnose` watch with no runbook of its own)

The row gives you `label`, `note` (what ripened it), `read` (the exact call
or screen that answers it) and `why` (what acting on it means).

1. Make the read the row names, through the read door. Read only; if the
   read needs a screen you cannot reach, say so in the finding.
2. Answer three questions from what you read, not from memory:
   - What changed, and since when?
   - Is the cause on our side (a deploy, a rule, a failed job) or outside
     (a crawler, a provider, a third party)? Check the deploy status and the
     cron history around the time before blaming the outside.
   - Does it heal by itself, or does someone have to act?
3. Write the finding: at most six sentences of plain text, the facts first,
   each with where it came from. Then `recommend`: one action the owner can
   take, or "No action: ..." with the reason. Do not recommend something you
   could not support from a read.
