# csp_hashes

The strict Content-Security-Policy lists the hash of every inline script the
site is allowed to run. The watch is ripe when a page carries an inline
script whose hash is not in the policy, or the daily check could not read.

The policy lives in a Cloudflare Transform Rule, not in a repository, and
you never edit it. Adding a hash for a script nobody recognizes is exactly
what the policy exists to prevent, so the question you answer is: where did
the new script come from?

1. Read the watch note. It names each missing hash, its label, the pages it
   was seen on and the start of the script. If the note is about the check
   itself (not run, too few pages read, no CSP header seen, a lax marker),
   use `_diagnose.md` on that and stop here.
2. For each missing hash, find its source and say which of these it is:
   - **the theme**: the script matches one the theme pins
     (`SN_*_SHA256` constants in `juanlentino/signal-and-noise`, `inc/`).
     Check whether a theme release changed that script since the policy was
     last updated (the theme's CHANGELOG and tags).
   - **WordPress core or a plugin update**: the deploy status shows a core
     or plugin version that changed since the last clean check, and the
     script's start matches that component's inline script.
   - **unknown**: neither. Say so plainly.
3. The finding: per hash, the pages, the source and the evidence (the
   release, the version change), or "source not found".
4. `recommend`:
   - every hash has a known source: "Replace script-src in the Cloudflare
     Transform Rule with the line in the watch note, then purge the cache."
   - any hash is unknown: "Do not add this hash. An inline script of unknown
     origin is on <pages>: look at it before changing the policy."
