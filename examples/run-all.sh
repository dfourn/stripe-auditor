#!/usr/bin/env bash
#
# Run all three Stripe Integration Auditor implementations against their bundled
# fixtures, demonstrating that the examples work end to end.
#
# Usage:
#   examples/run-all.sh              # scan the bad fixtures (threshold=none, won't exit non-zero)
#   examples/run-all.sh good         # scan the clean fixtures instead
#
# Prerequisites (build/install each auditor first; see examples/README.md):
#   javascript/dist/cli.js                  (npm install && npm run build)
#   java/target/stripe-auditor-java.jar     (mvn -B -DskipTests package)
#   php/bin/stripe-auditor                  (composer install)
#
# Missing implementations are skipped with a note rather than failing the run.

set -u

# Resolve the repo root from this script's location, regardless of CWD.
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT="$(cd "${SCRIPT_DIR}/.." && pwd)"

SET="${1:-bad}"
case "${SET}" in
  bad|good) ;;
  *) echo "Usage: $0 [bad|good]" >&2; exit 2 ;;
esac

# threshold=none so the script reports every finding without exiting non-zero,
# even when scanning the intentionally-bad fixtures.
THRESHOLD="none"

run_section() {
  local label="$1"; shift
  echo
  echo "======================================================================"
  echo "  ${label}"
  echo "======================================================================"
  "$@"
}

# --- JavaScript / TypeScript -------------------------------------------------
JS_CLI="${ROOT}/javascript/dist/cli.js"
JS_PATH="${ROOT}/javascript/fixtures/${SET}"
if [ -f "${JS_CLI}" ]; then
  run_section "JavaScript / TypeScript" \
    node "${JS_CLI}" "${JS_PATH}" --threshold "${THRESHOLD}"
else
  echo "[skip] JS auditor not built (${JS_CLI} missing; run: cd javascript && npm install && npm run build)"
fi

# --- Java --------------------------------------------------------------------
JAVA_JAR="${ROOT}/java/target/stripe-auditor-java.jar"
JAVA_PATH="${ROOT}/java/src/test/resources/fixtures/${SET}"
if [ -f "${JAVA_JAR}" ]; then
  run_section "Java" \
    java -jar "${JAVA_JAR}" "${JAVA_PATH}" --threshold "${THRESHOLD}"
else
  echo "[skip] Java auditor not built (${JAVA_JAR} missing; run: cd java && mvn -B -DskipTests package)"
fi

# --- PHP ---------------------------------------------------------------------
PHP_BIN="${ROOT}/php/bin/stripe-auditor"
PHP_PATH="${ROOT}/php/fixtures/${SET}"
if [ -f "${PHP_BIN}" ] && [ -d "${ROOT}/php/vendor" ]; then
  run_section "PHP" \
    php "${PHP_BIN}" "${PHP_PATH}" --threshold "${THRESHOLD}"
else
  echo "[skip] PHP auditor not installed (run: cd php && composer install)"
fi

echo
echo "Done. (Scanned the '${SET}' fixtures at threshold=${THRESHOLD}.)"
