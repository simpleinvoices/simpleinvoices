#!/bin/sh
# Install Simple Invoices in a running container through its web page, then log in.
# Usage: docker-smoke-test.sh http://localhost:8080 container-name
set -eu
url="$1"; name="$2"; jar="$(mktemp)"; page="$(mktemp)"
fail() { echo "FAILED: $1"; sed 's/<[^>]*>//g' "$page" | grep -v '^[[:space:]]*$' | tail -15; docker logs "$name" 2>&1 | tail -20; exit 1; }

n=0
until curl -sf -o "$page" "$url/index.php"; do
  n=$((n + 1)); [ "$n" -lt 60 ] || fail "the site did not start"
  sleep 2
done

curl -s -L -c "$jar" -b "$jar" -o "$page" "$url/index.php?module=install&view=index" \
  -d op=install_database -d install_language=en_US \
  -d install_admin_email=test@example.com -d install_admin_password=smoke-test-1
curl -s -L -c "$jar" -b "$jar" -o "$page" "$url/index.php?module=auth&view=login"
token="$(sed -n 's/.*name="csrfprotectionbysr" value="\([^"]*\)".*/\1/p' "$page" | tail -1)"
curl -s -L -c "$jar" -b "$jar" -o "$page" "$url/index.php?module=auth&view=login" \
  --data-urlencode "csrfprotectionbysr=$token" -d action=login -d portal_domain_id=1 \
  -d user=test@example.com -d pass=smoke-test-1
curl -s -L -b "$jar" -o "$page" "$url/index.php?module=invoices&view=manage"
grep -q 'id="frmLogin"' "$page" && fail "could not log in"
grep -qi 'logout' "$page" || fail "the invoices page did not open"
code="$(curl -s -o /dev/null -w '%{http_code}' "$url/config/config.php")"
[ "$code" = 403 ] || fail "config/config.php answered $code, expected 403"
echo "OK: installed and logged in at $url"
