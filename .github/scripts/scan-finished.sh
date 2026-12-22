#!/usr/bin/env bash
# The security job passes only on the results of a finished scan. The action
# reports an error inside its results file and exits 0, so the job reads the
# file. It judges whether the scan finished, never what it found.
# Usage: scan-finished.sh <results.json>   Test: tests/ci-scan-finished.php
set -uo pipefail
if jq -es 'length == 1 and (.[0]
    | type == "object"
      and (has("error") | not)
      and (.findings | type) == "array"
      and .analysis_summary.review_completed != false)' "${1:?results file}" >/dev/null 2>&1; then
  echo "The security scan finished."
  exit 0
fi
echo "::error::No finished security scan for this commit. Re-run this job once the scan can run."
exit 1
