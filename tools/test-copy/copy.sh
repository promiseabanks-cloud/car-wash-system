#!/bin/bash
# Makes or refreshes the test copy from the live site. Run as root on the server, after the test site and its empty
# database exist in CloudPanel. Reads the live site only. Usage:
#   copy.sh <test web root> <test site user> <test database> <test db user> <file holding the db password>
set -euo pipefail
LIVE=/home/s1904/htdocs/1904solutions.com
HERE=$(cd "$(dirname "$0")" && pwd)
[ $# = 5 ] || { echo "Wrong arguments."; exit 1; }
ROOT=$1 OWNER=$2 DB=$3 DBUSER=$4 PASSFILE=$5
case "$ROOT" in /home/*/htdocs/test.1904solutions.com) ;; *) echo "Refused: $ROOT is not the test site."; exit 1;; esac
case "$DB" in *test*) ;; *) echo "Refused: the database name must contain 'test'."; exit 1;; esac
[ "$OWNER" != s1904 ] && [ -d "$ROOT" ] && [ -s "$PASSFILE" ] || { echo "Refused: check the owner, folder and password file."; exit 1; }
LIVEDB=$(php -r 'preg_match("/define\(\s*.DB_NAME.\s*,\s*.([A-Za-z0-9_]+)/", file_get_contents($argv[1]), $m); echo $m[1];' "$LIVE/wp-config.php")
[ -n "$LIVEDB" ] && [ "$LIVEDB" != "$DB" ] || { echo "Refused: live and test database look the same."; exit 1; }

rm -f "$ROOT/wp-config.php" # The site stays off until the data is clean.
TMP=$(mktemp -d /root/test-copy.XXXXXX); chmod 700 "$TMP"; trap 'rm -rf "$TMP"' EXIT

echo "Copying the database $LIVEDB to $DB"
clpctl db:export --databaseName="$LIVEDB" --file="$TMP/live.sql.gz"
clpctl db:import --databaseName="$DB" --file="$TMP/live.sql.gz"
rm -f "$TMP/live.sql.gz"

echo "Copying the files"
rsync -a --delete --exclude=/wp-config.php --exclude=/.well-known \
  --exclude=/wp-content/novamira-sandbox --exclude='/wp-content/plugins/novamira*' --exclude=/wp-content/plugins/fluent-smtp \
  --exclude=/wp-content/plugins/loginizer --exclude='/wp-content/upgrade*' --exclude=/wp-content/cache --exclude='*.log' \
  --exclude=1904-expenses --exclude=1904-reports --exclude=1904-clock --exclude=1904-avatars --exclude=1904-desktop \
  "$LIVE/" "$ROOT/"
install -m 644 "$HERE/guard.php" "$ROOT/wp-content/mu-plugins/0-test-copy-guard.php"

echo "Removing personal details and keys"
php "$HERE/scrub.php" "$DB" "$DBUSER" "$PASSFILE" /root/1904-test-logins.txt || { echo "Personal details are left (see LEFT lines). The test site stays off."; exit 3; }

php -r '
$s = fn() => bin2hex( random_bytes( 32 ) );
$c = array( "DB_NAME" => $argv[1], "DB_USER" => $argv[2], "DB_PASSWORD" => trim( file_get_contents( $argv[3] ) ), "DB_HOST" => "127.0.0.1", "DB_CHARSET" => "utf8mb4", "DB_COLLATE" => "" );
foreach ( array( "AUTH", "SECURE_AUTH", "LOGGED_IN", "NONCE" ) as $k ) { $c[ $k . "_KEY" ] = $s(); $c[ $k . "_SALT" ] = $s(); }
$c += array( "WP_ENVIRONMENT_TYPE" => "staging", "WP_HTTP_BLOCK_EXTERNAL" => true, "DISABLE_WP_CRON" => true, "AUTOMATIC_UPDATER_DISABLED" => true, "DISALLOW_FILE_EDIT" => true, "C1904_LOGIN_GATE_OFF" => true, "WP_ALLOW_MULTISITE" => true, "MULTISITE" => true, "SUBDOMAIN_INSTALL" => true, "DOMAIN_CURRENT_SITE" => "test.1904solutions.com", "PATH_CURRENT_SITE" => "/", "SITE_ID_CURRENT_SITE" => 1, "BLOG_ID_CURRENT_SITE" => 1, "COOKIE_DOMAIN" => "", "C1904_APP_DOMAIN" => "test-app.1904solutions.com", "C1904_STAFF_DOMAIN" => "test-admin.1904solutions.com", "C1904_CLOCK_DOMAIN" => "test-clock.1904solutions.com" );
$o = "<?php\n// Test copy, written by tools/test-copy/copy.sh.\n\$table_prefix = \"ndjar_\";\n";
foreach ( $c as $k => $v ) { $o .= "define( " . var_export( $k, true ) . ", " . var_export( $v, true ) . " );\n"; }
echo $o . "if ( ! defined( \"ABSPATH\" ) ) {\n\tdefine( \"ABSPATH\", __DIR__ . \"/\" );\n}\nrequire_once ABSPATH . \"wp-settings.php\";\n";
' "$DB" "$DBUSER" "$PASSFILE" > "$TMP/wp-config.php"
php -l "$TMP/wp-config.php" > /dev/null
chown -R "$OWNER:$OWNER" "$ROOT"
install -m 600 -o "$OWNER" -g "$OWNER" "$TMP/wp-config.php" "$ROOT/wp-config.php"
echo "Done. Logins are in /root/1904-test-logins.txt"
