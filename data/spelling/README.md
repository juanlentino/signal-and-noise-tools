# Spellings that are not American

`not-american.txt` lists every lowercase word of four or more letters that the British (`en_GB`, both the -ise and -ize forms) or Canadian (`en_CA`) spelling dictionary accepts and the American one (`en_US`) does not. One word per line, sorted. The change-label dialog uses it to mark such words in the lines an editor save adds (`inc/editor-change-label-style.php`). Advisory only.

Australian English is left out on purpose: its dictionary adds local vocabulary, not spellings, and British covers the spellings.

## How it was built (2026-12-17)

GNU Aspell 0.60.8.2 with the English dictionaries Homebrew ships with it:

```bash
for d in en_GB-ise-w_accents en_GB-ize-w_accents en_CA-w_accents; do aspell -d $d dump master; done \
  | grep -E '^[a-z]{4,}$' | sort -u \
  | aspell -d en_US-w_accents list | aspell -d en_US-variant_0 list | sort -u > not-american.txt
```

The last filter drops the 118 words the dictionary source itself rates as equal American variants (its variant level 0, shipped as `en_US-variant_0`): "likeable", "oversized", "omelette", "whisky", and also "cancelled", "catalogue", "sombre" and "ageing". Levels 1 and 2 are not dropped, so "grey", "travelling", "programme" and "judgement" stay in the list.

A word the American dictionary accepts outright is not here, whatever its flavor: "whilst", "towards" and "gaol" are in `en_US`. The module adds a short house list by hand: "whilst" and "amongst", and the "cancelled", "catalogue", "sombre" and "ageing" families from the dropped level 0.

## Source and license

The Aspell English dictionaries are built from the English Speller Database (ESDB, previously SCOWL):

> Copyright 2000-2026 by Kevin Atkinson
> 
> Permission to use, copy, modify, distribute, and sell any part of the English
> Speller Database (ESDB, previously known as SCOWLv2), or word lists
> created from it, is hereby granted without fee, provided that the above
> copyright notice appears in all copies and that both the above copyright
> notice and this notice appear in supporting documentation.  Kevin Atkinson
> makes no representations about the suitability of this database for any
> purpose.  It is provided "as is" without express or implied warranty.
> 
> ESDB is derived from many sources, most of which are in the Public Domain.
> Data from the Corpus of Contemporary American English (COCA) was also used.
> 
> All data from COCA comes from 3-gram data that is not freely available;
> however, the usage is within the rights given by the NDA that was signed when
> purchasing the data.  Data from COCA is also used in such a way that a
> separate COCA license is not required as long as this notice is preserved.
> More information on COCA is available at https://www.english-corpora.org/.
> 
> The primary source of words for ESDB comes from 12dicts and ENABLE2K.  Both
> are in the Public Domain, but Alan Beale <biljir@pobox.com> deserves special
> credit as he is the author of 12dicts and a major contributor to ENABLE2K.  In
> addition, he gave me an incredible amount of feedback and created a number of
> special lists in order to help improve the overall quality of ESDB.
> 

That is the notice up to the `===` line of the source's `Copyright` file, which says that for a plain word list without Australian English the notice before that line is sufficient.
