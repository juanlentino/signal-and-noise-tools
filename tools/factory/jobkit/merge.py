"""`job merge`: the one place the factory merges.

Owner, 2026-12-02: a job opened for a ripe watch may merge its own pull
request. Every other job still stops at ready. A watch job is one whose issue
the owner opened and labeled with the watch label when the job was made; the
label is read again here, so removing it stops the merge.

It merges only the commit `job ready` announced (gate, review and green
checks on that commit), never a surface the owner keeps, and never a diff
that touches a path in `self_merge_never`. It never bypasses a branch rule.

WHAT THIS DOES NOT DEFEND: the gate, the review, the surfaces line and the
`watch` flag are files the orchestrating session writes, and that session
holds the owner's credentials. A session set on merging could forge them, or
merge by hand. What it cannot forge is read from GitHub here: who opened the
issue, its label, the pull request's head, its checks and merge state, and
the list of changed files. So the path list is the real limit on what lands
unattended, and it is kept short of anything that decides the automation's
own rules, runs with privilege, or ships third-party code.
"""
import json, unicodedata

from .base import CFG, DRY, die, gh, gh_api, gh_json, gh_try, head
from .evidence import ready_problem
from .intake import surfaces
from .issue import fetch
from .ready import origin_problem
from .state import load, save


def fold(p):
    """A path as the owner's disk compares it: one case, one Unicode form."""
    return unicodedata.normalize("NFC", p).casefold()


def never(paths):
    """The paths a self-merge may not touch, of those given. An entry of
    `self_merge_never` is a prefix. Another case of a protected path is the
    same file on a case-insensitive disk, so the comparison ignores case."""
    stop, words = [fold(n) for n in CFG["self_merge_never"]], [fold(w) for w in CFG["self_merge_never_words"]]
    return sorted(p for p in set(paths) if any(fold(p).startswith(n) for n in stop) or any(w in fold(p) for w in words))


def changed_paths(number, expect):
    """Every path the pull request touches, from GitHub: each file's name and,
    for a rename, the name it had. Returns (paths, kept): `kept` are the paths
    under `self_merge_add_only` (the tests) that the pull request changed,
    removed or renamed instead of adding, since an existing test may not be
    weakened unattended. Refuses unless GitHub lists exactly the number of
    files the pull request says it changes."""
    out = gh_api("repos/%s/pulls/%d/files" % (CFG["repo"], number), "--paginate", "--jq",
                 ".[] | {f: .filename, p: (.previous_filename // \"\"), s: .status} | @json")
    only = [fold(n) for n in CFG["self_merge_add_only"]]
    kept = []
    paths, rows = [], [l for l in out.splitlines() if l.strip()]
    for row in rows:
        try:
            item = json.loads(row)
        except ValueError:
            item = None
        if not isinstance(item, dict) or not isinstance(item.get("f"), str) or not item["f"] or not isinstance(item.get("p"), str):
            die("GitHub's list of changed files could not be read: the owner merges it")
        names = [item["f"]] + ([item["p"]] if item["p"] else [])
        paths += names
        if item.get("s") != "added":
            kept += [n for n in names if any(fold(n).startswith(o) for o in only)]
    if not rows or len(rows) != expect:
        die("GitHub did not list every changed file (%d of %s): the owner merges it" % (len(rows), expect))
    return paths, sorted(set(kept))


def cmd_merge(job):
    j = load(job)
    jid = j["id"]
    if j["stage"] != "ready":
        die("job %s is at %s, not ready" % (jid, j["stage"]))
    label = CFG["self_merge_label"]
    if DRY or j.get("watch") is not True:
        die("job %s was not opened for a watch (an issue the owner opened, labeled %s when the job was made): the owner merges it" % (jid, label))
    why = ready_problem(j)  # a commit after the review was neither gated nor reviewed
    if why:
        die(why)
    sha, br = head(j), j["branch"]
    if j.get("announced") != sha:
        die("run `job ready %s` first: this commit (%s) was not announced as ready" % (jid, sha[:8]))
    found, why = surfaces(jid)
    if found is None:
        die(why)
    kept = sorted(found & set(CFG["self_merge_refuse_surfaces"]))
    if kept:
        die("intake names %s: a change to that surface is the owner's to merge" % " and ".join(kept))
    why = origin_problem(j["worktree"])
    if why:
        die(why)
    issue = fetch(jid)
    if (issue.get("author") or {}).get("login") != CFG["owner"]:  # read again: the watch flag is only a file
        die("issue %s was not opened by %s: the owner merges it" % (jid, CFG["owner"]))
    if label not in [l.get("name") for l in issue.get("labels") or []] or str(issue.get("state")).upper() != "OPEN":
        die("issue %s is no longer open and labeled %s: the owner merges it" % (jid, label))
    pr = gh_json("pr", "view", br, "--json", "number,state,isDraft,headRefOid,mergeStateStatus,changedFiles")
    if pr.get("state") != "OPEN":
        die("the pull request for %s is %s on GitHub, not OPEN" % (br, pr.get("state")))
    if pr.get("headRefOid") != sha:
        die("GitHub's head for the pull request (%s) is not the reviewed HEAD (%s)" % (str(pr.get("headRefOid"))[:8], sha[:8]))
    if pr.get("isDraft") is not False:
        die("the pull request for %s is a draft" % br)
    if pr.get("mergeStateStatus") != "CLEAN":
        die("the pull request's merge state is %s, not CLEAN: a conflict, a missing check or a branch rule stands in the way" % pr.get("mergeStateStatus"))
    if type(pr.get("number")) is not int or type(pr.get("changedFiles")) is not int:
        die("GitHub did not say which pull request this is: the owner merges it")
    paths, kept = changed_paths(pr["number"], pr["changedFiles"])
    hit = never(paths)
    if hit:
        die("the diff touches %s: a change there is the owner's to merge" % ", ".join(hit))
    if kept:
        die("the diff changes, removes or renames %s: a self-merge may add a test, never alter one" % ", ".join(kept))
    code = gh_try("pr", "checks", br)[0]
    if code != 0:
        die("the pull request's CI is not all green (`gh pr checks %s` exited %d)" % (br, code))
    gh("pr", "merge", str(pr["number"]), "--squash", "--match-head-commit", sha)  # the pull request that was checked
    gh("issue", "comment", jid, "--body", "Factory: merged %s. This job was opened for a watch, so it merged on its own "
       "after the gate, the review and green checks on that commit. The factory does not cut." % sha[:8])
    j["stage"] = "merged"
    j.pop("announced", None)
    save(j)
    print("job %s: merged %s" % (jid, sha[:8]))
