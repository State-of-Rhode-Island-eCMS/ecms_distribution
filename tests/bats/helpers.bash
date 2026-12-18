# Shared setup for the shell script tests.
#
# Each test gets a stub drush and mail on PATH. The stubs log every call to
# $STUB_CALLS. The drush stub prints $STUB_NOISE and then $STUB_PROFILE for
# core:status, and one enabled feature for pm:list. A call that matches the
# $STUB_FAIL_ON pattern exits 1 after its output. $STUB_DRUSH_EXIT sets the
# exit code of all other calls.

PROJECT_ROOT="$(cd "$BATS_TEST_DIRNAME/../.." && pwd)"

setup_stubs() {
  mkdir -p "$BATS_TEST_TMPDIR/bin" "$BATS_TEST_TMPDIR/logs"

  cat > "$BATS_TEST_TMPDIR/bin/drush" <<'STUB'
#!/bin/sh
echo "$*" >> "$STUB_CALLS"
case "$*" in
  *core:status*) [ -n "$STUB_NOISE" ] && printf '%s\n' "$STUB_NOISE"; echo "$STUB_PROFILE" ;;
  *pm:list*) echo "ecms_basic_page" ;;
esac
if [ -n "$STUB_FAIL_ON" ] && echo "$*" | grep -q -- "$STUB_FAIL_ON"; then
  exit 1
fi
exit "${STUB_DRUSH_EXIT:-0}"
STUB

  cat > "$BATS_TEST_TMPDIR/bin/mail" <<'STUB'
#!/bin/sh
cat > /dev/null
echo "mail $*" >> "$STUB_CALLS"
STUB

  chmod +x "$BATS_TEST_TMPDIR/bin/drush" "$BATS_TEST_TMPDIR/bin/mail"

  export PATH="$BATS_TEST_TMPDIR/bin:$PATH"
  export DRUSH_CMD="drush"
  export HOOK_LOG_DIR="$BATS_TEST_TMPDIR/logs"
  export STUB_CALLS="$BATS_TEST_TMPDIR/calls"
  : > "$STUB_CALLS"
}

# Runs a factory hook for a site with the given install profile.
run_hook() {
  local hook="$1" profile="$2"
  STUB_PROFILE="$profile" run "$PROJECT_ROOT/factory-hooks/$hook" riecms 01test db example.ri.gov "${3:-}"
}

assert_success() {
  if [ "$status" -ne 0 ]; then
    echo "expected exit 0, got $status. Output: $output" >&2
    return 1
  fi
}

assert_called() {
  if ! grep -q -- "$1" "$STUB_CALLS"; then
    echo "expected a call matching '$1'. Calls:" >&2
    cat "$STUB_CALLS" >&2
    return 1
  fi
}

refute_called() {
  if grep -q -- "$1" "$STUB_CALLS"; then
    echo "unexpected call matching '$1'. Calls:" >&2
    cat "$STUB_CALLS" >&2
    return 1
  fi
}
