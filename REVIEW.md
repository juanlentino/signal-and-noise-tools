# Review instructions

The plugin runs one person's live site. Report a finding when you can name the
input or the state, and the wrong result it leads to. Say how sure you are.

## Look here first

1. **Saved settings.** `sn_settings` is one option with many parts. A save
   keeps the parts its form does not hold.
2. **Trust boundaries.** Output is escaped where it is printed. Input is checked
   where it arrives. Whatever changes state checks a nonce and a capability. The
   host of an outbound request never comes from input unchecked.
3. **What the public can read.** Pages, feeds, JSON files, headers and
   structured data show nothing that is meant for the admin screens. A tool that
   only reads stays a tool that only reads.
4. **WordPress stays WordPress.** The plugin adds to core features. Report a
   change that replaces, hides or switches one off.
5. **Unknown is not zero.** A failed read, a cold cache and a missing row are
   shown as unknown. An estimate is labeled as one.
6. **Caches.** For a change to markup, headers or a feed: which cache holds the
   old copy, and what replaces it? A 304 answer has to notice new code, not only
   new content.
7. **Dates.** Stored in UTC, counted in the days of the site. A day is not
   always 86,400 seconds.
8. **Signed text.** A filter on post content writes nothing inside the text that
   a note's provenance record covers.
9. **Text generation** goes through `snt_ai_generate_with_constraints()`, which
   checks the monthly budget and records what was spent.
10. **Admin screens.** A screen says what a finding means and links to where it
    is fixed. It works by keyboard, in both color schemes and on a phone.

## Tests

- The test fails without the change. Try it.
- A limit is tested past the limit, not at it.
- When code is replaced, the tests that guarded the old code move to the new.

## Text

American English, no em dashes in new text. The changelog entry stands under
Unreleased and says what a person will notice. Each of its sentences is true of
the code in the same pull request.

## Leave out

What PHPCS, PHPStan and the suites in `tests/` already report, naming and
formatting, everything in `lib/` (vendored), and the length of a file that was
long before the change.
