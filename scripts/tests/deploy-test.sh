#!/usr/bin/env bash
#
# Tests scripts/deploy.sh on a fake site in a temporary folder. It never
# connects to a server, and "wp" is a stub, so no database is touched.
#
#   scripts/tests/deploy-test.sh [old-ref] [new-ref]
#
set -uo pipefail

REPO="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
DEPLOY="$REPO/scripts/deploy.sh"
NEW="${2:-main}"
OLD="${1:-$(git -C "$REPO" log -1 --format=%H "$NEW" -- wp-includes/version.php)~1}"
T="$(mktemp -d)"
trap 'rm -rf "$T"' EXIT
SITE="$T/site"
FONTS=wp-content/plugins/club-triatlon-sulayr/vendor/dompdf/dompdf/lib/fonts/installed-fonts.json
FAILED=0

mkdir -p "$SITE" "$T/bin" "$T/tmp"
cat > "$T/bin/wp" <<'STUB'
#!/usr/bin/env bash
echo "wp $* maintenance=$([ -f .maintenance ] && echo on || echo off)" >> "$WP_LOG"
case "$*" in
  "db export"* | *--network*) echo "proc_open disabled" >&2; exit 1 ;;
  "config get"*) echo "value of $3" ;;
  "site list"*) printf 'http://one.invalid/\nhttp://two.invalid/\n' ;;
  *"core update-db") [ -z "${FAIL_UPDATE:-}" ] || exit 1 ;;
  "option get"*) echo http://test.invalid ;;
esac
STUB
cat > "$T/bin/mysqldump" <<'STUB'
#!/usr/bin/env bash
[ "$MYSQL_PWD" = "value of DB_PASSWORD" ] && [ "${*: -1}" = "value of DB_NAME" ] || exit 1
echo "-- data"
[ -z "${FAIL_BACKUP:-}" ] || exit 0
echo "-- Dump completed on today"
STUB
# Any network client is an error in this test.
for c in ssh curl; do printf '#!/bin/sh\necho "%s called" >> "$WP_LOG"; exit 1\n' $c > "$T/bin/$c"; done
chmod +x "$T/bin/"*

export PATH="$T/bin:$PATH" WP_LOG="$T/wp.log" TMPDIR="$T/tmp"
export DEPLOY_TEST_REF="$NEW" DEPLOY_TEST_DEST="$SITE" DEPLOY_TEST_BACKUPS="$T/backups"

check() { local name="$1"; shift; if "$@" >/dev/null 2>&1; then echo "ok    $name"; else echo "FAIL  $name"; FAILED=1; fi; }
refute() { ! "$@"; }
snapshot() { (cd "$SITE" && find . \( -type f -o -type l \) -print0 | LC_ALL=C sort -z | xargs -0 sha1sum 2>/dev/null); }
run() { local input="$1"; shift; "$DEPLOY" test "$@" <<< "$input" > "$T/out" 2>&1; }
last_backup() { ls "$T/backups" | tail -1; }

# The site: the old version, plus things that exist only on the server.
git -C "$REPO" archive "$OLD" | tar -x -C "$SITE"
rm -rf "$SITE/wp-content/plugins/query-monitor" "$SITE/wp-content/db.php" "$SITE/"{AGENTS.md,docs,scripts}
KEEP=(staging/wp-load.php la-joya-escondida/index.php wp-config.php .htaccess default.php
  wp-content/debug.log wp-content/mu-plugins/host.php wp-content/uploads/photo.jpg
  wp-content/plugins/server-only/a.php wp-content/themes/Total/a.php
  wp-content/languages/server-only.mo "$FONTS")
for f in "${KEEP[@]}"; do mkdir -p "$(dirname "$SITE/$f")"; echo "server $f" > "$SITE/$f"; done
echo stale > "$SITE/wp-includes/stale file.php"
echo stale > "$SITE/wp-content/plugins/woocommerce/stale.php"
snapshot > "$T/before"

run "" ; check "simulation succeeds" test $? = 0
snapshot > "$T/now"; check "simulation writes nothing" cmp "$T/before" "$T/now"
check "simulation creates no backup" refute test -e "$T/backups"

run "no" --apply; check "wrong confirmation stops" test $? != 0
snapshot > "$T/now"; check "wrong confirmation writes nothing" cmp "$T/before" "$T/now"

FAIL_BACKUP=1 run test --apply; check "failed database backup stops" test $? != 0
snapshot > "$T/now"; check "failed backup leaves the site as it was" cmp "$T/before" "$T/now"
rm -rf "$T/backups"; : > "$WP_LOG"

run test --apply; check "deploy succeeds" test $? = 0
[ "$FAILED" = 0 ] || tail -20 "$T/out"
for f in "${KEEP[@]}"; do check "kept: $f" grep -qxF "server $f" "$SITE/$f"; done
check "stale core file deleted" refute test -e "$SITE/wp-includes/stale file.php"
check "stale plugin file deleted" refute test -e "$SITE/wp-content/plugins/woocommerce/stale.php"
check "missing plugin not installed" refute test -e "$SITE/wp-content/plugins/query-monitor"
for f in AGENTS.md docs scripts; do check "not deployed: $f" refute test -e "$SITE/$f"; done
mkdir "$T/new"; git -C "$REPO" archive "$NEW" | tar -x -C "$T/new"
for d in wp-admin wp-includes wp-content/plugins/woocommerce wp-content/themes/astra; do
  check "same as the branch: $d" diff -r "$T/new/$d" "$SITE/$d"
done
for u in one two; do
  check "database updated under maintenance: $u" grep -q "url=http://$u.invalid/ core update-db maintenance=on" "$WP_LOG"
done
check "network database version saved" grep -qE 'wpmu_upgrade_site [0-9]+ maintenance=on' "$WP_LOG"
if git -C "$REPO" cat-file -e "$NEW:wp-content/maintenance.php" 2>/dev/null; then
  check "maintenance page deployed" cmp "$T/new/wp-content/maintenance.php" "$SITE/wp-content/maintenance.php"
fi
check "maintenance off at the end" refute test -e "$SITE/.maintenance"
check "backup is private" test "$(stat -c %a "$T/backups/$(last_backup)/database.sql.gz")" = 600
run "" ; check "second run has nothing to deploy" grep -q 'Nothing to deploy' "$T/out"

run test --rollback "$(last_backup)"; check "rollback succeeds" test $? = 0
snapshot > "$T/now"; check "rollback restores every file" cmp "$T/before" "$T/now"

sleep 1
FAIL_UPDATE=1 run test --apply; check "failed database update is reported" test $? != 0
check "failure explains the rollback" grep -q -- "--rollback $(last_backup)" "$T/out"
check "failure keeps maintenance on" test -e "$SITE/.maintenance"
run test --rollback "$(last_backup)"
snapshot > "$T/now"; check "rollback after a failure restores every file" cmp "$T/before" "$T/now"

run "" --add plugins/query-monitor
check "--add includes the plugin" grep -q 'new wp-content/plugins/query-monitor' "$T/out"
run "" --add ../x; check "--add rejects other paths" test $? != 0
run test --rollback ../../x; check "--rollback rejects other paths" test $? != 0

sed -i "s/^\$wp_version = .*/\$wp_version = '99.0';/" "$SITE/wp-includes/version.php"
run test --apply; check "downgrade is refused" grep -q 'allow-downgrade' "$T/out"
check "no network client was called" refute grep -q called "$WP_LOG"

echo; [ "$FAILED" = 0 ] && echo "All tests passed." || echo "Some tests failed."
exit $FAILED
