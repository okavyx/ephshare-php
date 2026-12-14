#!/usr/bin/env bash
# ephShare live probe. Read-only and safe to run against a live site at any time:
# it never signs in and never changes anything.
#
#   bash tests/probe.sh https://share.example.com [uploads/some-file.html]
#
# The optional second argument is any file you have uploaded. With it, the
# probe also checks that uploaded pages are served sandboxed. (Some servers,
# LiteSpeed among them, leave that header off refused requests, so the probe
# needs a real file to check it reliably.)
#
# Exits non-zero if any check fails.

set -u
BASE="${1:?usage: probe.sh https://your-site}"
BASE="${BASE%/}"
fails=0
# PROBE_INSECURE=1 accepts a self-signed certificate (local testing only).
curl() { command curl ${PROBE_INSECURE:+-k} "$@"; }

pass() { echo "PASS $1"; }
fail() { echo "FAIL $1"; fails=$((fails + 1)); }

# status URL [curl args...] -> HTTP status code
status() { local u="$1"; shift; curl -s -o /dev/null -w '%{http_code}' --max-time 20 "$@" "$u"; }

code=$(status "$BASE/")
[[ "$code" == 503 || "$code" == 200 ]] && pass "home page answers ($code)" || fail "home page answers (got $code)"

loc=$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' --max-time 20 "$BASE/admin.php")
[[ "$loc" == 302*"/login.php" ]] && pass "dashboard needs sign-in" || fail "dashboard needs sign-in (got $loc)"

body=$(curl -s --max-time 20 "$BASE/login.php")
grep -q 'name="csrf_token"' <<<"$body" && pass "sign-in page renders" || fail "sign-in page renders"

for p in action.php download.php?type=download_file view.php?type=file controller.php?action=toggle_all_folders; do
  code=$(status "$BASE/$p" -X POST -d x=1)
  [[ "$code" == 403 ]] && pass "$p refuses when signed out" || fail "$p refuses when signed out (got $code)"
done

body=$(curl -s --max-time 20 "$BASE/uploads/")
grep -qi 'index of' <<<"$body" && fail "no folder listing on /uploads/" || pass "no folder listing on /uploads/"

for p in .htaccess .user.ini uploads/.htaccess; do
  code=$(status "$BASE/$p")
  [[ "$code" == 403 || "$code" == 404 ]] && pass "/$p not served ($code)" || fail "/$p not served (got $code)"
done

# If the document root were set one level too high, the code and the password
# hash would be downloadable. They must not be.
for p in src/config.php data/admin-password.hash data/setup-code.txt public/index.php; do
  code=$(status "$BASE/$p")
  [[ "$code" != 200 ]] && pass "/$p not reachable ($code)" || fail "/$p not reachable (got 200: document root is wrong)"
done

headers=$(curl -sI --max-time 20 "$BASE/login.php")
grep -qi '^x-powered-by:' <<<"$headers" && fail "PHP version not advertised" || pass "PHP version not advertised"
grep -qi '^x-content-type-options: *nosniff' <<<"$headers" && pass "nosniff header set" || fail "nosniff header set"
grep -qi '^set-cookie:.*ephshare_session.*secure' <<<"$headers" && pass "session cookie is Secure" || fail "session cookie is Secure"

SAMPLE="${2:-}"
if [[ -n "$SAMPLE" ]]; then
  headers=$(curl -sI --max-time 20 "$BASE/${SAMPLE#/}")
  grep -qi '^content-security-policy:.*sandbox' <<<"$headers" && pass "uploads are sandboxed" || fail "uploads are sandboxed (no CSP sandbox header on /${SAMPLE#/})"
else
  headers=$(curl -sI --max-time 20 "$BASE/uploads/.htaccess")
  if grep -qi '^content-security-policy:.*sandbox' <<<"$headers"; then
    pass "uploads are sandboxed"
  else
    echo "SKIP uploads sandbox check: pass an uploaded file as the second argument to check it"
  fi
fi

if [[ "$BASE" == https://* ]]; then
  plain="http://${BASE#https://}/login.php"
  loc=$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' --max-time 20 "$plain")
  [[ "$loc" == 30[178]" https://"* ]] && pass "plain HTTP redirects to HTTPS" || fail "plain HTTP redirects to HTTPS (got $loc)"
fi

echo
echo "$fails failure(s)"
exit $(( fails > 0 ))
