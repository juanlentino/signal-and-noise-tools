# csp_hashes

The strict Content-Security-Policy lists the hash of every inline script the
site may run. The watch is ripe when a page carries an inline script whose
hash is not in the policy, or the daily check could not read.

The policy is a Cloudflare Transform Rule, not a file in a repository, and
you never edit it. Adding the hash of a script nobody recognizes is exactly
what the policy exists to prevent, so the question is: where did the new
script come from? "It looks like a known one" is not an answer.

1. Read the watch note. If it is about the check itself (not run, too few
   pages read, no CSP header seen, a lax marker), use `_diagnose.md` on that
   and stop here.
2. For each missing hash, fetch one page the note names, as a stranger, and
   find the inline script whose SHA-256 (base64) is exactly that hash.
   Compute it; do not match on how the script starts. If no script on the
   page hashes to it, say so and treat the hash as unknown.
3. A hash has a known source only when the same bytes are in a file of a
   release you can read: the theme at a tag (`juanlentino/signal-and-noise`),
   WordPress core at the installed version, or a plugin at its installed
   version (`signal-noise/get-deploy-status` gives the versions). Name the
   file and the version. If you cannot read that source, the hash is unknown.
4. The finding: per hash, the page, and either the file and version whose
   bytes match, or "source not found".
5. `recommend`:
   - every hash matched: "Replace script-src in the Cloudflare Transform Rule
     with the line in the watch note, then purge the cache."
   - any hash unknown: "Do not add this hash. An inline script of unknown
     origin is on <pages>: look at it before changing the policy."
