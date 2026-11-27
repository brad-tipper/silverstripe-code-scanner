#!/usr/bin/env bash
# Checks what PHPUnit cannot: the database build, the real command line entry
# point and its exit codes, and the web routes. Makes no requests to Packagist.
#
# Usage: smoke-test.sh <cms-major: 5|6> <project-dir>
set -euo pipefail

CMS="$1"
cd "$2"

if [ "$CMS" = "5" ]; then
    BUILD=(vendor/bin/sake dev/build flush=1)
    SCAN=(vendor/bin/sake code-scanner/scan)
    FLUSH=flush=1
else
    BUILD=(vendor/bin/sake db:build --flush)
    SCAN=(vendor/bin/sake code-scanner:scan)
    FLUSH=--flush
fi

fail() { echo "FAIL: $*" >&2; exit 1; }

write_config() {
    cat > app/_config/smoke.yml <<YML
---
Name: smoke
---
BradTipper\CodeScanner\Services\Scanner:
  excluded_packages: ['*']
BradTipper\CodeScanner\Services\LockFileReader:
  lock_path: $1
YML
}

SERVER_PID=''
cleanup() {
    if [ -n "$SERVER_PID" ]; then
        kill "$SERVER_PID" 2>/dev/null || true
    fi
    rm -f app/_config/smoke.yml
}
trap cleanup EXIT

write_config "$(pwd)/composer.lock"
"${BUILD[@]}"

echo "--- successful scan"
output="$("${SCAN[@]}" "$FLUSH")" || fail "scan exited non-zero: $output"
echo "$output"
grep -q 'Scan complete' <<< "$output" || fail "scan did not report completion"

echo "--- web routes"
php -S 127.0.0.1:8000 -t public public/index.php > server.log 2>&1 &
SERVER_PID=$!
for _ in $(seq 1 20); do
    curl -s -o /dev/null http://127.0.0.1:8000/ && break
    sleep 0.5
done
for route in code-scanner/api code-scanner/scan; do
    status="$(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:8000/$route")"
    echo "$route -> $status"
    [ "$status" = "404" ] || fail "$route should answer 404 over the web by default"
done

echo "--- failed scan"
write_config /nonexistent/composer.lock
if output="$("${SCAN[@]}" "$FLUSH")"; then
    fail "a failed scan must exit non-zero: $output"
fi
echo "$output"
grep -q 'Scan failed' <<< "$output" || fail "failure was not reported"

echo "Smoke test passed"
