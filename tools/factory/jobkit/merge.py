"""`job merge`: the one place the factory merges.

Owner, 2026-12-02: a job opened for a ripe watch may merge its own pull
request. Every other job still stops at ready. A watch job is one whose issue
the owner opened and labeled with the watch label when the job was made; the
label is read again here, so removing it stops the merge.

It merges only the commit `job ready` announced (gate, review and green
checks on that commit), never a surface the owner keeps, and never a diff
that touches the factory's own rules, the workflows, the MCP doors or the
map that says which watches are automated. It never bypasses a branch rule.
"""
from .base import BASE_REF, CFG, DRY, die, gh, gh_json, gh_try, git, head
from .evidence import ready_problem
from .intake import surfaces
from .issue import fetch
from .ready import origin_problem
from .state import load, save


def never(paths):
    """The paths a self-merge may not touch, of those given."""
    return sorted(p for p in set(paths) if any(p == n or p.startswith(n) for n in CFG["self_merge_never"]))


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
    if label not in [l.get("name") for l in issue.get("labels") or []] or str(issue.get("state")).upper() != "OPEN":
        die("issue %s is no longer open and labeled %s: the owner merges it" % (jid, label))
    pr = gh_json("pr", "view", br, "--json", "state,isDraft,headRefOid,mergeStateStatus,changedFiles,files")
    if pr.get("state") != "OPEN":
        die("the pull request for %s is %s on GitHub, not OPEN" % (br, pr.get("state")))
    if pr.get("headRefOid") != sha:
        die("GitHub's head for the pull request (%s) is not the reviewed HEAD (%s)" % (str(pr.get("headRefOid"))[:8], sha[:8]))
    if pr.get("isDraft") is not False:
        die("the pull request for %s is a draft" % br)
    if pr.get("mergeStateStatus") != "CLEAN":
        die("the pull request's merge state is %s, not CLEAN: a conflict, a missing check or a branch rule stands in the way" % pr.get("mergeStateStatus"))
    listed = [f.get("path") for f in pr.get("files") or [] if isinstance(f, dict)]
    if not listed or len(listed) != pr.get("changedFiles") or not all(isinstance(p, str) and p for p in listed):
        die("GitHub did not list every changed file (%d of %s): the owner merges it" % (len(listed), pr.get("changedFiles")))
    # GitHub lists a renamed file under its new name only, so the branch's own
    # diff is read too, with renames off. An unreadable diff is a refusal.
    own = git(j["worktree"], "diff", "--name-only", "--no-renames", BASE_REF + "..." + sha).splitlines()
    if not own:
        die("the worktree's diff against %s could not be read: the owner merges it" % CFG["base"])
    hit = never(listed + own)
    if hit:
        die("the diff touches %s: a change there is the owner's to merge" % ", ".join(hit))
    code = gh_try("pr", "checks", br)[0]
    if code != 0:
        die("the pull request's CI is not all green (`gh pr checks %s` exited %d)" % (br, code))
    gh("pr", "merge", br, "--squash", "--match-head-commit", sha)
    gh("issue", "comment", jid, "--body", "Factory: merged %s. This job was opened for a watch, so it merged on its own "
       "after the gate, the review and green checks on that commit. The factory does not cut." % sha[:8])
    j["stage"] = "merged"
    j.pop("announced", None)
    save(j)
    print("job %s: merged %s" % (jid, sha[:8]))
