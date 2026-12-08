#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PHP_BIN="${PHP:-php}"

echo "==> PHP syntax checks (${PHP_BIN})"
while IFS= read -r -d '' file; do
  "${PHP_BIN}" -l "${file}"
done < <(find "${ROOT_DIR}/plugin" -type f -name '*.php' -print0 | sort -z)

echo "==> PHP unit & security test suite"
"${PHP_BIN}" "${ROOT_DIR}/plugin/tests/run.php"

if command -v node >/dev/null 2>&1; then
  echo "==> JavaScript syntax checks ($(node -v))"
  while IFS= read -r -d '' jsfile; do
    node --check "${jsfile}"
    echo "OK: ${jsfile#${ROOT_DIR}/}"
  done < <(find "${ROOT_DIR}/plugin/public" -type f -name '*.js' -print0 | sort -z)

  echo "==> JavaScript unit tests"
  node --test "${ROOT_DIR}/plugin/tests/"*.test.mjs
else
  echo "WARNING: node not found; skipping JS syntax and unit checks" >&2
fi

echo "==> All Aurora Themes checks passed."
