#!/usr/bin/env bash
# Moves a library from an ordinary WordPress into the image, and from there into a new WordPress (ADR-0218).
# container/test-move.sh <image>
set -uo pipefail

IMAGE="${1:?Which image?}"
HERE="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
WORK="$(mktemp -d)"
FAILED=0
U=http://localhost:8148
PASSWORD='a password for the test'

image() {
	LIBRARY_IMAGE="$IMAGE" LIBRARY_ADDRESS="$U" LIBRARY_LISTEN=127.0.0.1:8148 LIBRARY_DB_PASSWORD=library-test-move \
		docker compose --env-file /dev/null --project-name library-test-move --file "$HERE/compose.yaml" "$@"
}
# shellcheck disable=SC2329 # The trap calls it.
finish() {
	[ "$FAILED" = 0 ] || image logs --tail 40 library || true
	docker rm --force --volumes library-test-move-sites library-test-move-tables >/dev/null 2>&1 || true
	image down --volumes --timeout 5 >/dev/null 2>&1 || true
	docker network rm library-test-move-sites >/dev/null 2>&1 || true
	rm -rf -- "${WORK:?}"
}
trap finish EXIT

is() { # what expected found
	if [ "$2" = "$3" ]; then echo "ok    $1"; else
		echo "FAIL  $1: expected '$2', found '$3'"
		FAILED=1
	fi
}
sites() { docker exec --interactive library-test-move-sites "$@"; }
site() { # name command... of WordPress on that site
	local name="$1"
	shift
	sites php -d memory_limit=512M /usr/local/bin/wp --path="/tmp/$name/www" --no-color "$@"
}
tables() { docker exec library-test-move-tables mariadb -uroot -plibrary-test-move "$@"; }
new_site() { # name prefix: a WordPress with the plugin, in the folder and the database of that name
	tables -e "CREATE DATABASE $1"
	sites sh -c "mkdir /tmp/$1 && cp -R /srv/library /tmp/$1/www && rm -rf /tmp/$1/www/wp-content/mu-plugins /tmp/$1/www/wp-config.php && mkdir -p /tmp/$1/www/wp-content/uploads"
	site "$1" config create --dbname="$1" --dbuser=root --dbpass=library-test-move --dbhost=library-test-move-tables --dbprefix="$2" --quiet
	site "$1" core install --url="http://$1.example" --title="$1" --admin_user="admin-$1" --admin_password="$PASSWORD" --admin_email="$1@example.org" --skip-email --quiet
	site "$1" plugin activate free-library --quiet
}
accounts() { "$@" user list --fields=user_login,roles --format=csv | tail -n +2 | tr , : | paste -sd' '; }
inside() { image exec -T library library wp "$@"; }
status() { curl -s -o /dev/null -w '%{http_code}' "$@"; }
# Keys hold every sign.
# shellcheck disable=SC2016 # The dollars are PHP's.
keys='echo hash( "sha256", AUTH_KEY . SECURE_AUTH_KEY . LOGGED_IN_KEY . NONCE_KEY . AUTH_SALT . SECURE_AUTH_SALT . LOGGED_IN_SALT . NONCE_SALT );'
own_key='echo hash( "sha256", CARLINA_LIBRARY_SECRETS_KEY );'

docker network create library-test-move-sites >/dev/null
docker run --detach --name library-test-move-tables --network library-test-move-sites --env MARIADB_ROOT_PASSWORD=library-test-move mariadb:11.8 >/dev/null
docker run --detach --name library-test-move-sites --network library-test-move-sites --entrypoint sleep "$IMAGE" 3000 >/dev/null
image up --detach --quiet-pull database 2>/dev/null
for try in $(seq 90); do
	docker exec library-test-move-tables mariadb -h127.0.0.1 -uroot -plibrary-test-move -e 'SELECT 1' >/dev/null 2>&1 && break
	[ "$try" -lt 90 ] || { echo 'The database for the test does not answer.'; exit 1; }
	sleep 1
done

echo '-- An ordinary WordPress'
new_site one mine_
site one free-library setup --type=personal_vault --name='A shelf' --user=admin-one >/dev/null
site one user create reader reader@example.org --role=subscriber --user_pass="$PASSWORD" --quiet
site one user meta update reader mine_free_library_probe kept --quiet
# shellcheck disable=SC2016 # The dollars are PHP's.
sites php -r '$file = "/tmp/one/www/wp-config.php"; file_put_contents( $file, preg_replace( "/^define\\( .AUTH_KEY.,.*$/m", "define( \"AUTH_KEY\", base64_decode( \"" . base64_encode( "--exec=a \"key\" with \\ and \x27; \$1" ) . "\" ) );", file_get_contents( $file ), 1 ) );'
is 'it has a key of every kind of sign' 1 "$(site one eval 'echo AUTH_KEY;' | grep -c '^--exec=a "key" with')"
# shellcheck disable=SC2016 # The dollars are PHP's.
site one eval 'foreach ( array( "De Anima", "Ethics" ) as $title ) { $request = new WP_REST_Request( "POST", "/free-library/v1/items" ); $request->set_body_params( array( "title" => $title, "status" => "publish" ) ); rest_do_request( $request ); }' --user=admin-one
sites sh -c 'mkdir -p /tmp/one/www/wp-content/uploads/2026 /tmp/one/free-library-private/deep; echo public >/tmp/one/www/wp-content/uploads/2026/a.txt; echo private >/tmp/one/free-library-private/deep/b.txt; mkdir /tmp/far; echo far >/tmp/far/c.txt; ln -s /tmp/far /tmp/one/www/wp-content/uploads/far'
site one option update upload_url_path http://one.example/files --quiet
tables one -e 'CREATE TABLE mine_other_plugin (a INT)'
# As if its tables had once had the names that they get in the image.
old_rights() { # prefix: rights that must not come back
	echo "INSERT INTO $2options (option_name, option_value) VALUES ('$1user_roles', 'a:0:{}'); INSERT INTO $2usermeta (user_id, meta_key, meta_value) SELECT ID, '$1capabilities', 'a:1:{s:13:\"administrator\";b:1;}' FROM $2users;"
}
tables one -e "$(old_rights wp_ mine_)"
is 'its library is not packed into the website' 1 "$(site one free-library move pack /tmp/one/www/library.tar 2>&1 | grep -c 'belongs to the website')"
site one free-library move pack /tmp/library.tar || FAILED=1
is 'the setup is over' 1 "$(site one free-library setup --user=admin-one | grep -c finished)"
is 'only its owner can read the file' 600 "$(sites stat -c %a /tmp/library.tar)"
is 'which is not overwritten' 1 "$(site one free-library move pack /tmp/library.tar 2>&1 | grep -c 'is there already')"
sites cat /tmp/library.tar >"$WORK/library.tar"
is 'tables of other plugins are not in it' '1 0' "$(tar -xOf "$WORK/library.tar" library/database.sql.gz | gzip -dc | tee "$WORK/tables.sql" | grep -c '^CREATE TABLE .mine_users. ') $(grep -c other_plugin "$WORK/tables.sql")"
expected="$(site one eval "$keys")"

echo '-- In the image'
image run --rm -T library restore <"$WORK/library.tar" || FAILED=1
image up --detach --wait 2>"$WORK/up.log" || { FAILED=1; cat "$WORK/up.log"; exit 1; }
is 'the works are there' 2 "$(inside db query 'SELECT COUNT(*) FROM wp_free_library_items' --skip-column-names)"
is 'the accounts have their roles' 'admin-one:administrator reader:subscriber' "$(accounts inside)"
is 'and what belongs to them' kept "$(inside user meta get reader wp_free_library_probe)"
is 'the keys came along' "$expected" "$(inside eval "$keys")"
is 'and one more, for passwords of other servers' 64 "$(inside eval "$own_key" | wc -c)"
is 'and the files, also from behind a link' 'public far private' "$(image exec -T library sh -c 'cat wp-content/uploads/2026/a.txt wp-content/uploads/far/c.txt /var/lib/library/private/deep/b.txt' | paste -sd' ')"
is 'but not where the old server had them' '' "$(inside option get upload_url_path 2>/dev/null)"
is 'no table has its old name' 0 "$(inside db query "SELECT COUNT(*) FROM information_schema.tables WHERE table_name LIKE 'mine\\_%'" --skip-column-names)"
for _ in 1 2; do curl -s -o /dev/null -L -c "$WORK/owner" -b "$WORK/owner" --data-urlencode log=admin-one --data-urlencode "pwd=$PASSWORD" "$U/wp-login.php"; done
# shellcheck disable=SC2016 # The dollars are PHP's.
page="$U$(inside eval 'echo wp_make_link_relative( get_permalink( (int) get_option( "free_library_page_id" ) ) );')"
is 'its owner logs in with the old password, and a stranger does not get in' '200 302' "$(status -b "$WORK/owner" "$page") $(status "$page")"
is 'the start address leads to its catalogue' "$page" "$(curl -s -o /dev/null -w '%{redirect_url}' -b "$WORK/owner" "$U/")"

# A file without the names of its tables would leave a library that cannot start.
sh -c "mkdir '$WORK/nameless' && tar -xf '$WORK/library.tar' -C '$WORK/nameless' && sed -i '/^prefix /d' '$WORK/nameless/library/about.txt' && tar -cf '$WORK/nameless.tar' -C '$WORK/nameless' library"
is 'a file that does not name its tables is refused before anything is changed' '1 2' "$(image run --rm -T library restore --replace <"$WORK/nameless.tar" 2>&1 | grep -c 'not usable. Nothing was changed') $(inside db query 'SELECT COUNT(*) FROM wp_free_library_items' --skip-column-names)"

echo '-- And in a new WordPress'
inside db query "$(old_rights wp_two_ wp_)"
image exec -T library library backup 2>/dev/null | sites sh -c 'umask 077; cat >/tmp/back.tar'
is 'a site in use is not replaced' 1 "$(site one free-library move unpack /tmp/back.tar --yes 2>&1 | grep -c 'in use')"
# It shares its database with another WordPress, whose names begin alike.
new_site two wp_two_
tables two -e 'CREATE TABLE wp_options (a INT); INSERT INTO wp_options VALUES (7); CREATE TABLE wp_two_other (a INT)'
sites sed -i '/stop editing/d' /tmp/two/www/wp-config.php
own="$(site two eval "$keys")"
sites sh -c 'mkdir /tmp/two/www/wp-content/uploads/2026; echo own >/tmp/two/www/wp-content/uploads/2026/a.txt'
as_it_was() { # what: the site and its neighbour, and nothing left over
	is "$1" "admin-two 7 $own 0 0" "$(site two user list --field=user_login) $(tables two --skip-column-names -e 'SELECT a FROM wp_options') $(site two eval "$keys") $(tables information_schema --skip-column-names -e "SELECT COUNT(*) FROM tables WHERE table_schema = 'two' AND table_name NOT LIKE 'wp\\_%'") $(sites sh -c 'ls -d /tmp/.library-* /tmp/before-the-library-* 2>/dev/null | wc -l')"
}
site two free-library move unpack /tmp/back.tar <<<n >/dev/null 2>&1
as_it_was 'a No changes nothing'
# A file whose database holds a line that does not belong there.
spoilt() { # line
	sites sh -c 'rm -rf /tmp/spoilt /tmp/spoilt.tar; mkdir /tmp/spoilt; tar -xf /tmp/back.tar -C /tmp/spoilt; cd /tmp/spoilt/library; gzip -dc database.sql.gz >../all; { head -n -1 ../all; cat; tail -n 1 ../all; } | gzip >database.sql.gz; sha256sum database.sql.gz keys.php >sums.txt; tar -cf /tmp/spoilt.tar -C /tmp/spoilt library' <<<"$1"
	site two free-library move unpack /tmp/spoilt.tar --yes 2>&1 | tr '\n' ' '
}
# shellcheck disable=SC2016 # The signs around the names are MariaDB's.
is 'an error in the database is noticed' 1 "$(spoilt 'INSERT INTO `wp_options` VALUES (nonsense);' | grep -c 'could not be read in. The site is as it was')"
as_it_was 'and then nothing has changed'
is 'a command for the server is not run' '1 0' "$(spoilt '\! touch /tmp/ran' | grep -c 'could not be read in') $(sites sh -c 'ls /tmp/ran 2>/dev/null | wc -l')"
# shellcheck disable=SC2016 # The signs around the names are MariaDB's.
is 'nor is a table of somebody else touched' 1 "$(spoilt 'DROP TABLE `wp_two_options`;' | grep -c 'holds more than a library')"
as_it_was 'and again nothing has changed'
# Somebody reads in a table for so long that it cannot change its name. By then the keys and the files have come.
tables two -e 'START TRANSACTION; SELECT COUNT(*) FROM wp_two_links; SELECT SLEEP(300)' >/dev/null 2>&1 &
reader=$!
for try in $(seq 30); do
	[ -z "$(tables information_schema --skip-column-names -e "SELECT id FROM processlist WHERE info = 'SELECT SLEEP(300)'")" ] || break
	[ "$try" -lt 30 ] || { echo 'Nobody holds the table for the test.'; exit 1; }
	sleep 1
done
is 'a table that is held is not waited for without end' 1 "$(site two free-library move unpack /tmp/back.tar --yes 2>&1 | grep -c 'could not be put in place. The site is as it was')"
tables information_schema --skip-column-names -e "SELECT CONCAT('KILL ', id) FROM processlist WHERE info = 'SELECT SLEEP(300)'" | docker exec --interactive library-test-move-tables mariadb -uroot -plibrary-test-move
wait "$reader" || true
as_it_was 'and once more nothing has changed'
is 'nor have its files' 'own 0 0' "$(sites sh -c 'cat /tmp/two/www/wp-content/uploads/2026/a.txt; ls /tmp/two/www/wp-content/uploads/far /tmp/two/free-library-private 2>/dev/null | grep -c txt; ls /tmp/two/free-library-private 2>/dev/null | wc -l' | paste -sd' ')"
site two free-library move unpack /tmp/back.tar --yes || FAILED=1
is 'the works are there' 2 "$(site two db query 'SELECT COUNT(*) FROM wp_two_free_library_items' --skip-column-names)"
is 'the accounts have their roles' 'admin-one:administrator reader:subscriber' "$(accounts site two)"
is 'and what belongs to them' kept "$(site two user meta get reader wp_two_free_library_probe)"
is 'the keys came along' "$expected $(inside eval "$own_key")" "$(site two eval "$keys") $(site two eval "$own_key")"
is 'and the files' 'public far private' "$(sites sh -c 'cat /tmp/two/www/wp-content/uploads/2026/a.txt /tmp/two/www/wp-content/uploads/far/c.txt /tmp/two/free-library-private/deep/b.txt' | paste -sd' ')"
is 'its neighbour in the database is as it was' '7 1' "$(tables two --skip-column-names -e 'SELECT a FROM wp_options') $(tables two --skip-column-names -e 'SHOW TABLES' | grep -c '^wp_two_other$')"
is 'and no table is left over' 0 "$(tables information_schema --skip-column-names -e "SELECT COUNT(*) FROM tables WHERE table_schema = 'two' AND table_name NOT LIKE 'wp\\_%'")"
is 'a second time it is refused' 1 "$(site two free-library move unpack /tmp/back.tar --yes 2>&1 | grep -c 'in use')"
is 'the address is its own' http://two.example "$(site two option get home)"
is 'nothing of the image is left in it' '' "$(site two option list --search='library_site_*' --field=option_name)"
is 'the database as it was is kept, and nothing else' 1 "$(sites sh -c 'ls -d /tmp/.library-* /tmp/before-the-library-* 2>/dev/null | wc -l')"

[ "$FAILED" = 0 ] && echo 'A library moves both ways.'
exit "$FAILED"
