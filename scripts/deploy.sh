#!/usr/bin/env bash
#
# Deploys a git branch to a server with rsync over SSH.
#
#   scripts/deploy.sh staging                  simulate (default, writes nothing)
#   scripts/deploy.sh staging --apply          deploy, after a confirmation
#   scripts/deploy.sh staging --rollback ID    restore the files of a backup
#
#   --add plugins/NAME    also install a plugin or theme missing on the server
#   --allow-downgrade     accept a WordPress older than the one on the server
#
# Targets: "staging" deploys the branch staging, "prod" the branch main. Only
# committed code is sent. "test" deploys DEPLOY_TEST_REF to the local folder
# DEPLOY_TEST_DEST; it exists for scripts/tests/deploy-test.sh.
#
# Never touched: uploads, mu-plugins, wp-config.php, the root .htaccess, and any
# folder, plugin or theme that is only on the server. The PROD web root also
# holds staging and another site, so nothing is ever deleted at that level.
#
# Backups stay on the server, outside the web root, in
# ~/deploy-backups/<target>/<ID>/. database.sql.gz holds personal data: delete
# old backups by hand. A rollback restores files only, never the database.
#
# Hostinger disables proc_open, so "wp db export" and "wp core update-db
# --network" do not work there.
#
# Connection data: ~/.config/ctsulayr-deploy.conf (SSH_HOST, SSH_PORT, SSH_USER,
# SSH_KEY).
#
set -euo pipefail

REPO="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
CONF="${DEPLOY_CONF:-$HOME/.config/ctsulayr-deploy.conf}"
PROD_ROOT="domains/clubtriatlonsulayr.com/public_html"

EXCLUDES=(
  --exclude=/wp-config.php
  --exclude=/.htaccess
  --exclude=/wp-content/plugins/club-triatlon-sulayr/tests/
  --exclude=/wp-content/plugins/sulayr-competition/tests/
  --exclude=/wp-content/plugins/sulayr-reservas/tests/
  --exclude=/wp-content/plugins/sulayr-webp/tests/
  # dompdf writes absolute server paths in this file.
  --exclude=/wp-content/plugins/club-triatlon-sulayr/vendor/dompdf/dompdf/lib/fonts/installed-fonts.json
)

die() { echo "ERROR: $*" >&2; exit 1; }
step() { echo; echo "==> $*"; }
usage() { sed -n '3,12p' "${BASH_SOURCE[0]}" | sed 's/^# \{0,1\}//'; exit 1; }

# --- Arguments ---------------------------------------------------------------

TARGET="${1:-}"
[ -n "$TARGET" ] || usage
shift
MODE=simulate
ALLOW_DOWNGRADE=0
BACKUP_ID=""
ADD=()
while [ $# -gt 0 ]; do
  case "$1" in
    --apply) MODE=apply ;;
    --rollback) MODE=rollback; BACKUP_ID="${2:-}"; [ -n "$BACKUP_ID" ] || usage; shift ;;
    --add) ADD+=("${2:-}"); [ -n "${2:-}" ] || usage; shift ;;
    --allow-downgrade) ALLOW_DOWNGRADE=1 ;;
    *) usage ;;
  esac
  shift
done

case "$TARGET" in
  staging) REF=staging; DEST="$PROD_ROOT/staging"
    URLS=(https://staging.clubtriatlonsulayr.com/ https://cnnazari-staging.clubtriatlonsulayr.com/) ;;
  prod) REF=main; DEST="$PROD_ROOT"
    URLS=(https://clubtriatlonsulayr.com/ https://cnnazari.clubtriatlonsulayr.com/) ;;
  test) REF="${DEPLOY_TEST_REF:?}"; DEST="${DEPLOY_TEST_DEST:?}"; URLS=() ;;
  *) usage ;;
esac

for item in "${ADD[@]}"; do
  [[ "$item" =~ ^(plugins|themes)/[A-Za-z0-9_-]+$ ]] || die "--add expects plugins/NAME or themes/NAME"
done
[ -z "$BACKUP_ID" ] || [[ "$BACKUP_ID" =~ ^[0-9]{8}-[0-9]{6}$ ]] || die "invalid backup ID: $BACKUP_ID"

# --- Remote access -----------------------------------------------------------

if [ "$TARGET" = test ]; then
  # Absolute path required, so a test can never resolve to a server folder.
  [[ "$DEST" = /* ]] || die "DEPLOY_TEST_DEST must be absolute"
  BACKUP_ROOT="${DEPLOY_TEST_BACKUPS:?}"
  RSYNC_TO="$DEST/"
  RSYNC_SSH=()
  remote() { bash -c "set -euo pipefail; $1"; }
else
  [ -f "$CONF" ] || die "missing $CONF"
  # shellcheck source=/dev/null
  . "$CONF"
  SSH=(ssh -i "$SSH_KEY" -p "$SSH_PORT" -o IdentitiesOnly=yes -o BatchMode=yes
    -o ConnectTimeout=20 -o ServerAliveInterval=30)
  BACKUP_ROOT="$("${SSH[@]}" -n "$SSH_USER@$SSH_HOST" pwd)/deploy-backups/$TARGET"
  RSYNC_TO="$SSH_USER@$SSH_HOST:$DEST/"
  RSYNC_SSH=(-e "${SSH[*]}")
  remote() { "${SSH[@]}" "$SSH_USER@$SSH_HOST" "bash -c $(printf %q "set -euo pipefail; $1")"; }
fi

remote "test -f '$DEST/wp-load.php' && test -f '$DEST/wp-config.php'" </dev/null \
  || die "$DEST is not a WordPress installation"

maintenance_on() { remote "echo '<?php \$upgrading = time();' > '$DEST/.maintenance'" </dev/null; }
maintenance_off() { remote "rm -f '$DEST/.maintenance'" </dev/null; }

confirm() {
  local answer
  read -r -p "Type \"$TARGET\" to continue: " answer || true
  [ "$answer" = "$TARGET" ] || die "cancelled, nothing was changed"
}

check_site() {
  local url code failed=0
  remote "cd '$DEST' && wp option get home" </dev/null || { echo "WordPress does not load"; failed=1; }
  for url in "${URLS[@]}"; do
    code="$(curl -s -o /dev/null -w '%{http_code}' --max-time 30 "$url" || true)"
    echo "$code $url"
    # 401 is the staging password.
    case "$code" in 200 | 301 | 302 | 401) ;; *) failed=1 ;; esac
  done
  return $failed
}

# --- Rollback ----------------------------------------------------------------

if [ "$MODE" = rollback ]; then
  BACKUP="$BACKUP_ROOT/$BACKUP_ID"
  remote "test -f '$BACKUP/new-files.txt'" </dev/null || die "backup not found: $BACKUP"
  echo "This restores the files of $BACKUP in $DEST."
  echo "The database is not restored. Its copy is $BACKUP/database.sql.gz"
  confirm
  maintenance_on
  remote "cd '$DEST'
    while IFS= read -r f; do rm -f -- \"./\$f\"; done < '$BACKUP/new-files.txt'
    if [ -d '$BACKUP/files' ]; then rsync -rlt '$BACKUP/files/' ./; fi" </dev/null
  maintenance_off
  check_site || die "files restored, but the site check failed"
  echo "Rollback done."
  exit 0
fi

# --- Export the branch -------------------------------------------------------

WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT
EXPORT="$WORK/export"
mkdir "$EXPORT"

if [ "$TARGET" != test ]; then
  git -C "$REPO" fetch --quiet origin "$REF"
  if [ "$(git -C "$REPO" rev-parse "$REF")" != "$(git -C "$REPO" rev-parse FETCH_HEAD)" ]; then
    [ "$MODE" = simulate ] || die "local $REF and origin/$REF differ: synchronise them first"
    echo "WARNING: local $REF and origin/$REF differ; simulating the local one"
  fi
fi
COMMIT="$(git -C "$REPO" rev-parse "$REF^{commit}")"
git -C "$REPO" archive "$COMMIT" | tar -x -C "$EXPORT"
cd "$EXPORT"

wp_version() { sed -n "s/^\$wp_version = '\(.*\)';.*/\1/p"; }
NEW_VERSION="$(wp_version < wp-includes/version.php)"
OLD_VERSION="$(remote "cat '$DEST/wp-includes/version.php'" </dev/null | wp_version)"
[ -n "$NEW_VERSION" ] && [ -n "$OLD_VERSION" ] || die "cannot read the WordPress versions"

step "$REF ($(git -C "$REPO" log -1 --format='%h %s' "$COMMIT")) -> $TARGET"
echo "WordPress: $OLD_VERSION on the server, $NEW_VERSION in the branch"
if [ "$(printf '%s\n' "$OLD_VERSION" "$NEW_VERSION" | sort -V | tail -1)" != "$NEW_VERSION" ]; then
  echo "WARNING: this would downgrade WordPress"
  [ "$MODE" = simulate ] || [ "$ALLOW_DOWNGRADE" = 1 ] || die "use --allow-downgrade to accept it"
fi

# --- Choose what to send -----------------------------------------------------

list_packages() { echo "cd '$1/wp-content' && find plugins themes -mindepth 1 -maxdepth 1 -type d | LC_ALL=C sort"; }
remote "$(list_packages "$DEST")" </dev/null > "$WORK/on-server"
bash -c "$(list_packages "$EXPORT")" > "$WORK/in-branch"

SOURCES=(./wp-admin/ ./wp-includes/)
for f in *.php license.txt readme.html wp-content/maintenance.php; do
  [ ! -f "$f" ] || SOURCES+=("./$f")
done
while IFS= read -r item; do
  if grep -qxF "$item" "$WORK/on-server" || [[ " ${ADD[*]} " = *" $item "* ]]; then
    SOURCES+=("./wp-content/$item/")
  else
    echo "Skipped, not on the server (use --add): $item"
  fi
done < "$WORK/in-branch"
for item in "${ADD[@]}"; do
  grep -qxF "$item" "$WORK/in-branch" || die "$item is not in the branch"
done
LC_ALL=C comm -23 "$WORK/on-server" "$WORK/in-branch" | sed 's/^/Left alone, only on the server: /'

# With --relative, --delete acts only inside the folders listed in SOURCES, not
# in their parents. Languages go apart because the server may have extra ones.
# Contents are compared (-c) because an exported file has a new date.
sync_files() {
  rsync -rlcR --delete --chmod=D755,F644 -8 --out-format='%i|%n' \
    "${RSYNC_SSH[@]}" "${EXCLUDES[@]}" "$@" "${SOURCES[@]}" "$RSYNC_TO"
  if [ -d wp-content/languages ]; then
    rsync -rlcR --chmod=D755,F644 -8 --out-format='%i|%n' \
      "${RSYNC_SSH[@]}" "$@" ./wp-content/languages/ "$RSYNC_TO"
  fi
}

step "Comparing files"
sync_files --dry-run > "$WORK/changes"
sed -n 's/^[<>]f+++[^|]*|//p' "$WORK/changes" > "$WORK/new-files.txt"
grep -E '^[<>]f' "$WORK/changes" | grep -vE '^[<>]f\+\+\+' | cut -d'|' -f2- > "$WORK/changed" || true
sed -n 's/^\*deleting *|//p' "$WORK/changes" > "$WORK/deleted"

REPORT="$(mktemp "${TMPDIR:-/tmp}/deploy-$TARGET-XXXXXX.txt")"
{ sed 's/^/new      /' "$WORK/new-files.txt"
  sed 's/^/changed  /' "$WORK/changed"
  sed 's/^/deleted  /' "$WORK/deleted"; } > "$REPORT"
awk '{ kind=$1; sub(/^[a-z]+ +/, ""); n=split($0, p, "/")
       area=(p[1]=="wp-content" && n>3) ? p[1]"/"p[2]"/"p[3] : (n>1 ? p[1] (p[1]=="wp-content" ? "/"p[2] : "") : "(root)")
       print kind, area }' "$REPORT" | sort | uniq -c
echo "Total: $(wc -l < "$WORK/new-files.txt") new, $(wc -l < "$WORK/changed") changed, $(wc -l < "$WORK/deleted") deleted"
echo "Full list: $REPORT"

if [ ! -s "$REPORT" ]; then echo "Nothing to deploy."; exit 0; fi
if [ "$MODE" = simulate ]; then
  echo; echo "Simulation only: nothing was changed. Use --apply to deploy."
  exit 0
fi

# --- Deploy ------------------------------------------------------------------

echo
confirm
BACKUP_ID="$(date +%Y%m%d-%H%M%S)"
BACKUP="$BACKUP_ROOT/$BACKUP_ID"

step "Backup in $BACKUP"
remote "umask 077; mkdir -p '$BACKUP'; cat > '$BACKUP/new-files.txt'" < "$WORK/new-files.txt"
remote "umask 077; echo '$REF $COMMIT' > '$BACKUP/deployed-commit.txt'
  cd '$DEST'
  config() { wp config get \"\$1\" --skip-plugins --skip-themes; }
  MYSQL_PWD=\"\$(config DB_PASSWORD)\"; export MYSQL_PWD
  db_host=\"\$(config DB_HOST)\"; db_user=\"\$(config DB_USER)\"; db_name=\"\$(config DB_NAME)\"
  mysqldump --no-tablespaces --single-transaction --default-character-set=utf8mb4 \
    -h \"\$db_host\" -u \"\$db_user\" \"\$db_name\" | gzip > '$BACKUP/database.sql.gz'
  gzip -dc '$BACKUP/database.sql.gz' | tail -1 | grep -q '^-- Dump completed'" </dev/null \
  || die "the database backup failed; the site was not changed"

on_failure() {
  echo >&2
  echo "DEPLOY FAILED. The site may still be in maintenance mode." >&2
  echo "Restore the files with: $0 $TARGET --rollback $BACKUP_ID" >&2
}
trap 'on_failure; rm -rf "$WORK"' EXIT

step "Uploading"
maintenance_on
sync_files --backup --backup-dir="$BACKUP/files" > "$WORK/applied"
step "Updating the database"
# Site by site: "--network" needs proc_open, which Hostinger disables.
remote "cd '$DEST'
  urls=\"\$(wp site list --field=url)\"
  test -n \"\$urls\"
  for url in \$urls; do echo \"\$url\"; wp --url=\"\$url\" core update-db; done
  db_version=\"\$(sed -n 's/^\\\$wp_db_version = \\([0-9]*\\);.*/\\1/p' wp-includes/version.php)\"
  test -n \"\$db_version\"
  wp network meta update 1 wpmu_upgrade_site \"\$db_version\"" </dev/null
maintenance_off

step "Checking the site"
check_site
trap 'rm -rf "$WORK"' EXIT
echo
echo "Deployed. To undo: $0 $TARGET --rollback $BACKUP_ID"
