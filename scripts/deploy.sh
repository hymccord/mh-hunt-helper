#!/usr/bin/env bash
# Deploy the current branch on the production server. Run as the user that owns the files; needs no sudo.
# Stops at the first step that fails. First-time setup and undoing a deploy: docs/deploy.md.
set -euo pipefail

step() {
    echo "==> $*"
    "$@" || fail "$*"
}

fail() {
    echo "FAILED: $*" >&2
    echo "Nothing after this step ran. See docs/deploy.md." >&2
    exit 1
}

check_up() {
    echo "==> curl $1/up"
    # Look at the page too: a server that isn't sending missing URLs to Laravel can still answer 200.
    local page
    page=$(curl -fsS --max-time 15 "$1/up") || fail "curl $1/up"
    [[ $page == *'Application up'* ]] || fail "curl $1/up answered, but not from Laravel. Check the nginx fallback."
}

# Everything runs inside main, called on the last line, because `git pull` can replace this file while bash reads it.
main() {
    cd "$(dirname "${BASH_SOURCE[0]}")/.."

    [ -f .env ] || fail "no .env in $PWD"
    local url
    url=$(sed -n "s/^APP_URL=[\"']\{0,1\}\([^\"'[:space:]]*\).*/\1/p" .env | tail -n 1)
    [ -n "$url" ] || fail "APP_URL is not set in .env"
    # Without a key, anyone can forge whatever Laravel signs or encrypts, and nothing else would show it.
    grep -qE "^APP_KEY=[\"']?[^\"'[:space:]]" .env || fail "APP_KEY is not set in .env. Run: php artisan key:generate"

    step php scripts/check-env.php
    step git pull --ff-only
    step composer install --no-dev --optimize-autoloader
    step php artisan config:cache
    step php artisan route:cache
    check_up "${url%/}"

    echo "Deployed, and $url/up answers."
}

main "$@"
exit
