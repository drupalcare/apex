#!/bin/bash
# Purpose: refuse a push of APEX when a pushed file fails the checks drupal.org CI runs (project phpcs.xml, project phpstan.neon, the fast Unit guard tests, and the untouched-save test when a setting can change).
# Run: git runs it as the repo's pre-push hook. Before a commit, from the repository root: bash scripts/pre-push-check.sh --tree
# Inputs: the refs git sends on stdin; git config (or env APEX_DRUPAL_ROOT, APEX_PHP, APEX_PHPSTAN, APEX_SIMPLETEST_BASE_URL) apex.drupalRoot (a Drupal site whose web/modules/contrib/apex links to this repo), apex.php, apex.phpstan, apex.simpletestBaseUrl.
# Changes: writes logs and a test sqlite file under $TMPDIR only; changes nothing in the repo or the site. Exit 1 refuses the push.
# Undo: remove the pre-push link from the folder named by `git config core.hooksPath` (or .git/hooks).
# cspell:ignore ACMR
#
# WHY (2026-12-14): pipeline 1102483 failed on four findings that never ran
# before the push: APEX's own sniff (Apex.Arrays.RecursiveDomainGuard; linting
# with Drupal,DrupalPractice alone does not load it), PHPStan 2 strict rules,
# HexParsingDriftTest and UntouchedSaveStoresNothingTest. Each check below is
# the one that went red there. See AGENTS.md "Before every push".
#
# The checks run on the working tree, so a pushed file with uncommitted edits
# is refused: the tree would not be what is pushed.

set -u

REPO="$(git rev-parse --show-toplevel)" || exit 1
cd "$REPO" || exit 1

LOG_DIR="${TMPDIR:-/tmp}/apex-pre-push"
mkdir -p "$LOG_DIR"
FAILED=0

fail() { echo "pre-push: FAIL $1" >&2; FAILED=1; }
note() { echo "pre-push: $1" >&2; }

DRUPAL_ROOT="${APEX_DRUPAL_ROOT:-$(git config apex.drupalRoot || true)}"
PHP="${APEX_PHP:-$(git config apex.php || echo php)}"
if [ -z "$DRUPAL_ROOT" ] || [ ! -d "$DRUPAL_ROOT/vendor" ]; then
  note "set the site to check against: git config apex.drupalRoot /path/to/drupal (its web/modules/contrib/apex must link to $REPO)"
  exit 1
fi
SITE_APEX="$DRUPAL_ROOT/web/modules/contrib/apex"
if [ "$(cd "$SITE_APEX" 2>/dev/null && pwd -P)" != "$(pwd -P)" ]; then
  note "$SITE_APEX does not resolve to $REPO: the tests would check another copy"
  exit 1
fi
# Default: the machine-wide PHPStan 2 (composer global, with
# phpstan/extension-installer, so its own phpstan-drupal 2 wins over a site's 1.x).
PHPSTAN="${APEX_PHPSTAN:-$(git config apex.phpstan || echo "$HOME/.composer/vendor/bin/phpstan")}"
# PHPCS: the machine-wide one (composer global), the single copy the commit
# check also uses, kept on the Coder version drupal.org CI runs. A site's own
# vendor copy can lag behind (Coder 8 and 9 disagree on array indents).
PHPCS="${APEX_PHPCS:-$(git config apex.phpcs || echo "$HOME/.composer/vendor/bin/phpcs")}"
PHPUNIT="$DRUPAL_ROOT/vendor/bin/phpunit"
# The sandbox some agents run in cannot write /tmp; opcache off keeps PHP
# from needing its lock file there. It changes no result.
PHP_CMD="$PHP -d opcache.enable=0 -d opcache.enable_cli=0 -d opcache.lockfile_path=${TMPDIR:-/tmp} -d memory_limit=-1"

# Collect every file changed by the commits being pushed. With --tree: every
# file the working tree changes against origin/1.0.x, or the ref given after
# --tree (run it before a commit).
CHANGED="$LOG_DIR/changed.txt"
: > "$CHANGED"
ZERO=0000000000000000000000000000000000000000
TREE_MODE=0
if [ "${1:-}" = "--tree" ]; then
  TREE_MODE=1
  git diff --name-only --diff-filter=ACMR "${2:-origin/1.0.x}" >> "$CHANGED"
  git ls-files --others --exclude-standard >> "$CHANGED"
fi
[ "$TREE_MODE" -eq 1 ] || while read -r _local_ref local_sha _remote_ref remote_sha; do
  [ "$local_sha" = "$ZERO" ] && continue
  if [ "$remote_sha" = "$ZERO" ]; then
    base="$(git merge-base "$local_sha" origin/1.0.x 2>/dev/null || git rev-list --max-parents=0 "$local_sha" | tail -1)"
  else
    base="$remote_sha"
  fi
  git diff --name-only --diff-filter=ACMR "$base" "$local_sha" >> "$CHANGED"
done
sort -u -o "$CHANGED" "$CHANGED"
if [ ! -s "$CHANGED" ]; then
  note "no changed files; nothing to check"
  exit 0
fi

# The working tree must be what is pushed.
DIRTY=""
[ "$TREE_MODE" -eq 1 ] || DIRTY="$(git status --porcelain -- $(cat "$CHANGED") | head -5)"
if [ -n "$DIRTY" ]; then
  note "these pushed files have uncommitted edits; commit or stash them first:"
  echo "$DIRTY" >&2
  exit 1
fi

PHP_FILES="$(grep -E '\.(php|module|inc|install|theme|profile)$' "$CHANGED" | grep -v '^scripts/' || true)"
# PHPStan gets the same files minus tests: phpstan.neon excludes */tests/* and */Tests/*, and a push of tests
# alone otherwise ends in "No files found to analyse", which is not a finding (2026-12-17).
STAN_FILES="$(echo "$PHP_FILES" | grep -Ev '(^|/)(tests|Tests)/' || true)"

# 1. APEX's own coding standard (phpcs.xml loads the Apex sniffs).
if [ -n "$PHP_FILES" ]; then
  if $PHP_CMD "$PHPCS" --standard="$REPO/phpcs.xml" -q $PHP_FILES > "$LOG_DIR/phpcs.txt" 2>&1; then
    note "phpcs (phpcs.xml): clean"
  else
    fail "phpcs (phpcs.xml): $LOG_DIR/phpcs.txt"; cat "$LOG_DIR/phpcs.txt" >&2
  fi
fi

# 2. PHPStan with the project config, at the major CI uses (2).
PHPSTAN_VERSION="$($PHP_CMD "$PHPSTAN" --version 2>/dev/null | grep -oE 'Tool [0-9]+' | grep -oE '[0-9]+')"
if [ -n "$PHP_FILES" ] && [ "$PHPSTAN_VERSION" != "2" ]; then
  fail "phpstan: $PHPSTAN is major '${PHPSTAN_VERSION:-unknown}', CI runs 2.x; set git config apex.phpstan to a PHPStan 2 binary that can load apex.drupalRoot"
elif [ -n "$STAN_FILES" ]; then
  # CI runs the newest core. On an older local core, declare the newer core
  # class the code already supports, or PHPStan calls it unknown here only.
  STAN_CONFIG="$REPO/phpstan.neon"
  if [ ! -f "$DRUPAL_ROOT/web/core/modules/file/src/Upload/ManagedFileElementHelper.php" ]; then
    cat > "$LOG_DIR/newer-core.php" <<'STUB'
<?php

namespace Drupal\file\Upload;

use Drupal\Core\File\FileExists;
use Drupal\Core\Form\FormStateInterface;
use Drupal\file\FileInterface;

class ManagedFileElementHelper {

  /**
   * @param array<array-key, mixed> $element
   *
   * @return array<array-key, mixed>|\Drupal\file\FileInterface|false|null
   */
  public function saveFileUploads(array $element, FormStateInterface $formState, ?int $delta = NULL, FileExists $fileExists = FileExists::Rename): array|FileInterface|null|false {
    return NULL;
  }

}
STUB
    STAN_CONFIG="$LOG_DIR/phpstan.neon"
    printf 'includes:\n  - %s\nparameters:\n  scanFiles:\n    - %s\n' "$REPO/phpstan.neon" "$LOG_DIR/newer-core.php" > "$STAN_CONFIG"
    note "phpstan: local core has no ManagedFileElementHelper (11.5); using its declaration"
  fi
  if (cd "$DRUPAL_ROOT" && $PHP_CMD "$PHPSTAN" analyse -c "$STAN_CONFIG" --no-progress --autoload-file="$DRUPAL_ROOT/vendor/autoload.php" $(echo "$STAN_FILES" | sed "s#^#$REPO/#")) > "$LOG_DIR/phpstan.txt" 2>&1; then
    note "phpstan (phpstan.neon): clean"
  elif grep -q 'No files found to analyse' "$LOG_DIR/phpstan.txt"; then
    # phpstan.neon excludes every pushed file (src/Drush, for example), so CI
    # does not analyze them either.
    note "phpstan (phpstan.neon): the pushed files are excluded, nothing to analyze"
  else
    fail "phpstan (phpstan.neon): $LOG_DIR/phpstan.txt"; cat "$LOG_DIR/phpstan.txt" >&2
  fi
fi

# 3. Unit tests: the root guard tests (drift tests read the whole tree) and
#    the Unit tests of every module the push touches.
UNIT_DIRS="tests/src/Unit"
MODS="$(grep -oE '^modules/[^/]+' "$CHANGED" | sort -u || true)"
for m in $MODS; do
  [ -d "$m/tests/src/Unit" ] && UNIT_DIRS="$UNIT_DIRS $m/tests/src/Unit"
done
for d in $UNIT_DIRS; do
  out="$LOG_DIR/unit-$(echo "$d" | tr '/' '_').txt"
  if (cd "$DRUPAL_ROOT" && $PHP_CMD "$PHPUNIT" -c web/core/phpunit.xml.dist "$SITE_APEX/$d") > "$out" 2>&1; then
    note "unit $d: $(grep -E '^(OK|Tests:)' "$out" | tail -1)"
  else
    fail "unit $d: $out"; tail -40 "$out" >&2
  fi
done

# 4. A changed schema or settings form can store keys on an untouched save:
#    run the harness that proves it does not (needs a web server for the site).
if grep -qE '(config/schema/.*\.yml|ThemeSettingsSubscriber\.php|SettingsForm\.php)$' "$CHANGED"; then
  BASE_URL="${APEX_SIMPLETEST_BASE_URL:-$(git config apex.simpletestBaseUrl || true)}"
  if [ -z "$BASE_URL" ]; then
    fail "a schema or settings form changed: set git config apex.simpletestBaseUrl (a URL serving apex.drupalRoot) so UntouchedSaveStoresNothingTest can run"
  else
    db="$LOG_DIR/untouched.sqlite"
    rm -f "$db"
    out="$LOG_DIR/untouched.txt"
    mkdir -p "$LOG_DIR/browser"
    if (cd "$DRUPAL_ROOT" && SIMPLETEST_BASE_URL="$BASE_URL" SIMPLETEST_DB="sqlite://localhost/$db" BROWSERTEST_OUTPUT_DIRECTORY="$LOG_DIR/browser" $PHP_CMD "$PHPUNIT" -c web/core/phpunit.xml.dist "$SITE_APEX/modules/apex_theme_settings/tests/src/Functional/UntouchedSaveStoresNothingTest.php") > "$out" 2>&1; then
      note "untouched save: $(grep -E '^(OK|Tests:)' "$out" | tail -1)"
    else
      fail "untouched save: $out"; tail -40 "$out" >&2
    fi
  fi
fi

if [ "$FAILED" -ne 0 ]; then
  note "push refused. Fix the findings above; drupal.org CI would fail on them."
  exit 1
fi
note "all checks passed"
exit 0
