# index_gap

Published pages Google has not indexed after 14 days. Google has no API to
request indexing and the site's Search Console access is read-only, so the
click stays the owner's. Your job is to rule out a cause on our side.

1. Call `signal-noise/indexing-requests` with no input and read
   `request_list`. For each path note Google's state, the days since publish
   and what Bing says.
2. For each page, fetch it as a stranger and check, saying what you saw:
   - it answers 200, with no `noindex` in the robots meta or an
     `X-Robots-Tag` header;
   - its canonical is its own URL;
   - it is listed in the sitemap;
   - at least one page that is indexed links to it (name that page), with a
     plain link in the HTML;
   - its Spanish or English pair points back with hreflang, when it has one.
3. The finding: per page, Google's state and each check that failed. If
   every check passes, one sentence for all of them.
4. `recommend`:
   - a check failed: the one fix, by page;
   - every check passed: "Request indexing for <n> pages in Search Console
     (links in the watch note), then mark them requested on Integrity,
     Reports, Indexing."
