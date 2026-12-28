#!/usr/bin/env bash
# Tests 0003/0004/0005 and back-up.sh with a fake `docker`: dump formats, SQL cleaning, dry-run, safety dump and rollback,
# file restore, env files, back-up and pruning.
# Run: bash vps/tests/0004.test.sh
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"; SCRIPTS="$HERE/../scripts"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
mkdir -p "$WORK/bin" "$WORK/state" "$WORK/stack/secrets" "$WORK/stack/sites/wordpress" "$WORK/stack/sites/laravel"
export STACK_DIR="$WORK/stack" FAKE_STATE="$WORK/state" PATH="$WORK/bin:$PATH"
printf 'STACK_DIR=%s\nSECRETS_DIR=%s/secrets\nSITES_DIR=%s/sites\nWP_DB_NAME=wordpress\nWP_DB_USER=wordpress\nLARAVEL_DB_NAME=laravel\nLARAVEL_DB_USER=laravel\n' \
  "$STACK_DIR" "$STACK_DIR" "$STACK_DIR" >"$STACK_DIR/.env"
echo wppass >"$STACK_DIR/secrets/db_wordpress_password"; echo lvpass >"$STACK_DIR/secrets/db_laravel_password"
printf '#!/usr/bin/env bash\necho 0\n' >"$WORK/bin/id"
cat >"$WORK/bin/docker" <<'SH'
#!/usr/bin/env bash
args="$*"; echo "$args" >>"$FAKE_STATE/docker"
case "$args" in *" ps "*) echo db; exit 0 ;; esac
input="$(cat)"
case "$args" in
  *"COUNT(*)"*) cat "$FAKE_STATE/count" 2>/dev/null || echo 0; exit 0 ;;
  *mariadb-dump*) printf -- "-- safety dump\nCREATE TABLE s (i int);\n"; exit 0 ;;
esac
if grep -q 'CREATE TABLE' <<<"$input"; then
  [ -e "$FAKE_STATE/failimport" ] && [ ! -e "$FAKE_STATE/failed" ] && { touch "$FAKE_STATE/failed"; exit 1; }
  printf '%s\n' "$input" >"$FAKE_STATE/imported.sql"; echo 3 >"$FAKE_STATE/count"
fi
exit 0
SH
chmod +x "$WORK/bin/"*
fail() { echo "FAIL: $*" >&2; exit 1; }

cat >"$WORK/dump.sql" <<'SQL'
CREATE DATABASE /*!32312 IF NOT EXISTS*/ `old` /*!40100 DEFAULT CHARACTER SET utf8mb4 */;
USE `old`;
CREATE TABLE `a` (`t` text COLLATE utf8mb4_0900_ai_ci) ENGINE=InnoDB;
INSERT INTO `a` VALUES ('DEFINER=`x`@`y` USE `z` utf8mb4_0900_ai_ci');
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
CREATE DEFINER=`root`@`localhost` PROCEDURE `p`() SELECT 1;
SQL
cp "$WORK/dump.sql" "$WORK/dump-plain.sql"; gzip -k "$WORK/dump.sql"; (cd "$WORK" && zip -q dump.zip dump-plain.sql)
fmt() { source "$SCRIPTS/lib.sh"; dump_format "$1"; }
[ "$(fmt "$WORK/dump.sql.gz")" = gzip ] || fail "gzip detect"
[ "$(fmt "$WORK/dump.zip")" = zip ] || fail "zip detect"
[ "$(fmt "$WORK/dump-plain.sql")" = plain ] || fail "plain detect"

# dry-run: report only, nothing touches docker
out="$(bash "$SCRIPTS/0004-database-herstellen.sh" --site wordpress --dump "$WORK/dump.sql.gz" --dry-run </dev/null)"
grep -q '1 tabellen' <<<"$out" || fail "table count: $out"
grep -q 'dry-run' <<<"$out" || fail "dry-run marker"
[ ! -e "$FAKE_STATE/docker" ] || fail "dry-run called docker"
echo 'SELECT 1;' >"$WORK/bad.sql"
! bash "$SCRIPTS/0004-database-herstellen.sh" --site wordpress --dump "$WORK/bad.sql" --dry-run </dev/null >/dev/null 2>&1 || fail "dump without tables accepted"

# real restore from each packaging; the cleaned SQL is what reaches the database
for f in dump.sql.gz dump.zip dump-plain.sql; do
  rm -f "$FAKE_STATE/count" "$FAKE_STATE/imported.sql"
  bash "$SCRIPTS/0004-database-herstellen.sh" --site wordpress --dump "$WORK/$f" </dev/null >/dev/null
  imp="$FAKE_STATE/imported.sql"
  ! grep -q 'CREATE DATABASE' "$imp" || fail "$f: CREATE DATABASE kept"
  ! grep -q '^USE ' "$imp" || fail "$f: USE kept"
  ! grep -q '^CREATE DEFINER' "$imp" || fail "$f: DEFINER kept"
  grep -q 'CREATE  *PROCEDURE' "$imp" || grep -q 'CREATE  PROCEDURE' "$imp" || fail "$f: procedure lost"
  grep -q 'utf8mb4_unicode_520_ci' "$imp" || fail "$f: collation not mapped"
  grep -q "INSERT INTO .a. VALUES ('DEFINER=.x.@.y. USE .z. utf8mb4_0900_ai_ci')" "$imp" || fail "$f: INSERT data was modified"
done

# existing database needs --yes; a failed import restores the safety dump
echo 5 >"$FAKE_STATE/count"
! bash "$SCRIPTS/0004-database-herstellen.sh" --site laravel --dump "$WORK/dump.sql.gz" </dev/null >/dev/null 2>&1 || fail "replaced without --yes"
touch "$FAKE_STATE/failimport"
! bash "$SCRIPTS/0004-database-herstellen.sh" --site laravel --dump "$WORK/dump.sql.gz" --yes </dev/null >/dev/null 2>&1 || fail "failed import reported ok"
ls "$STACK_DIR/back-ups/voor-herstel/"laravel-*.sql.gz >/dev/null || fail "no safety dump"
grep -q -- '-- safety dump' "$FAKE_STATE/imported.sql" || fail "safety dump not restored"

# files: zip with a single top-level folder, path traversal rejected, old folder kept
mkdir -p "$WORK/ar/httpdocs/wp-content"; echo '<?php' >"$WORK/ar/httpdocs/wp-config.php"
(cd "$WORK/ar" && zip -qr "$WORK/wp.zip" httpdocs)
echo old >"$STACK_DIR/sites/wordpress/old.txt"
bash "$SCRIPTS/0003-bestanden-herstellen.sh" --site wordpress --archive "$WORK/wp.zip" </dev/null >/dev/null
[ -f "$STACK_DIR/sites/wordpress/wp-config.php" ] || fail "files not restored"
ls -d "$STACK_DIR/back-ups/voor-herstel/"wordpress-bestanden-* >/dev/null || fail "old folder not kept"
tar -cf "$WORK/evil.tar" -P --transform='s#^#../#' -C "$WORK/ar" httpdocs 2>/dev/null || true
if [ -s "$WORK/evil.tar" ]; then
  ! bash "$SCRIPTS/0003-bestanden-herstellen.sh" --site wordpress --archive "$WORK/evil.tar" </dev/null >/dev/null 2>&1 || fail "traversal accepted"
fi

# files: a first restore into the empty folder that 0002 creates puts the site at the root of that folder
mkdir -p "$WORK/lv"; touch "$WORK/lv/artisan" "$WORK/lv/composer.json"
tar -czf "$WORK/lv.tar.gz" -C "$WORK/lv" .
rmdir "$STACK_DIR/sites/laravel"; mkdir "$STACK_DIR/sites/laravel"
bash "$SCRIPTS/0003-bestanden-herstellen.sh" --site laravel --archive "$WORK/lv.tar.gz" </dev/null >/dev/null
[ -f "$STACK_DIR/sites/laravel/artisan" ] || fail "first restore ended up one folder too deep"

# env files: backslashes survive, the file mode stays
printf 'A=1\nB=2\n' >"$WORK/kv.env"; chmod 0640 "$WORK/kv.env"
(source "$SCRIPTS/lib.sh"; set_kv "$WORK/kv.env" A 'x\ny\\z=&'; set_kv "$WORK/kv.env" C 'q\t')
grep -qxF 'A=x\ny\\z=&' "$WORK/kv.env" && grep -qxF 'B=2' "$WORK/kv.env" && grep -qxF 'C=q\t' "$WORK/kv.env" || fail "set_kv changed a value"
[ "$(stat -c %a "$WORK/kv.env")" = 640 ] || fail "set_kv changed the file mode"

# configure wordpress: wp-config patched
cat >"$STACK_DIR/sites/wordpress/wp-config.php" <<'PHP'
<?php
define( 'DB_NAME', 'oldname' );
define('DB_USER', "olduser");
define( 'DB_PASSWORD', 'oldpw' );
define( 'DB_HOST', 'localhost' );
PHP
bash "$SCRIPTS/0005-site-configureren.sh" --site wordpress </dev/null >/dev/null
grep -q "'DB_NAME', 'wordpress'" "$STACK_DIR/sites/wordpress/wp-config.php" || fail "DB_NAME"
grep -q "'DB_PASSWORD', 'wppass'" "$STACK_DIR/sites/wordpress/wp-config.php" || fail "DB_PASSWORD"
grep -q "'DB_HOST', 'db'" "$STACK_DIR/sites/wordpress/wp-config.php" || fail "DB_HOST"
[ -f "$STACK_DIR/sites/wordpress/wp-config.php.voor-herstel" ] || fail "no original saved"
# laravel .env
printf 'APP_KEY=base64:abc\nDB_HOST=127.0.0.1\n' >"$STACK_DIR/sites/laravel/.env"
bash "$SCRIPTS/0005-site-configureren.sh" --site laravel --url https://x.example </dev/null >/dev/null
grep -qx 'DB_HOST=db' "$STACK_DIR/sites/laravel/.env" && grep -qx 'DB_PASSWORD=lvpass' "$STACK_DIR/sites/laravel/.env" \
  && grep -qx 'APP_URL=https://x.example' "$STACK_DIR/sites/laravel/.env" && grep -qx 'APP_KEY=base64:abc' "$STACK_DIR/sites/laravel/.env" || fail "laravel .env"

# back-up: complete set under its final name, old ones pruned; a failed run leaves nothing that looks complete and prunes nothing
daily="$STACK_DIR/back-ups/dagelijks"
mkdir -p "$daily/old"; touch -d '30 days ago' "$daily/old"
mv "$STACK_DIR/sites/laravel" "$WORK/lv-away"
! bash "$SCRIPTS/back-up.sh" </dev/null >/dev/null 2>&1 || fail "back-up without a site folder reported ok"
[ "$(ls -A "$daily")" = old ] || fail "failed back-up left a folder or pruned: $(ls -A "$daily")"
mv "$WORK/lv-away" "$STACK_DIR/sites/laravel"
bash "$SCRIPTS/back-up.sh" </dev/null >/dev/null
[ ! -e "$daily/old" ] || fail "old back-up not pruned"
[ "$(ls -A "$daily" | wc -l)" = 1 ] && ! ls -d "$daily"/*.partial >/dev/null 2>&1 || fail "back-up folder: $(ls -A "$daily")"
for f in wordpress.sql.gz laravel.sql.gz wordpress-bestanden.tar.gz laravel-bestanden.tar.gz; do
  gzip -t "$daily"/*/"$f" || fail "back-up misses $f"
done
echo "OK"
