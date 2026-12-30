#!/usr/bin/env bash
# Uses a built image the way its owner would: first start, first owner, closed
# doors, a folder of books, an update, a backup, and that backup on another server.
#
#   container/test.sh <image> <folder with a few EPUBs>
set -Eeuo pipefail

IMAGE="${1:?Which image?}"
BOOKS="$(realpath -- "${2:?Which folder of books?}")"
HERE="$(dirname -- "$(realpath -- "$0")")"
WORK="$(mktemp -d)"
PASSWORD='only for "this" test'"'"'s \sake'
MAIL_PASSWORD='mail-only-for-this-test'
FAILED=0

one() { compose library-test 8146 "$@"; }
two() { compose library-test-two 8147 "$@"; }
compose() { # project port arguments
	local project="$1" port="$2"
	shift 2
	LIBRARY_IMAGE="${RUN_IMAGE:-$IMAGE}" LIBRARY_ADDRESS="http://localhost:$port" LIBRARY_LISTEN="127.0.0.1:$port" \
		LIBRARY_DB_PASSWORD="$project" LIBRARY_BOOKS="$BOOKS" LIBRARY_LANGUAGE=en_GB LIBRARY_AUTHORITY="$WORK/authority.crt" \
		LIBRARY_MAIL_SERVER="${MAIL_SERVER:-}" LIBRARY_MAIL_USER=library LIBRARY_MAIL_FROM=library@example.org LIBRARY_MAIL_PASSWORD_FILE="$WORK/mail-password" \
		docker compose --env-file /dev/null --project-name "$project" --file "$HERE/compose.yaml" "$@"
}
# shellcheck disable=SC2329 # The trap calls it.
finish() {
	if [ "$FAILED" != 0 ]; then
		one logs --tail 40 library worker || true
		two logs --tail 40 library worker || true
	fi
	docker rm --force library-test-mail >/dev/null 2>&1 || true
	one down --volumes --timeout 5 >/dev/null 2>&1 || true
	two down --volumes --timeout 5 >/dev/null 2>&1 || true
	docker image rm "$IMAGE-next" "$IMAGE-repaired" "${IMAGE%:*}:before-library-test" >/dev/null 2>&1 || true
	rm -rf -- "${WORK:?}"
}
trap finish EXIT

is() { # what expected found
	if [ "$2" = "$3" ]; then echo "ok    $1"; else
		echo "FAIL  $1: expected '$2', found '$3'"
		FAILED=1
	fi
}
status() { curl -s -o /dev/null -w '%{http_code}' "$@"; }
api() { # port method path [json]
	curl -sS -u "owner:$APP" -X "$2" -H 'Content-Type: application/json' ${4:+--data "$4"} "http://localhost:$1/wp-json$3"
}
until_is() { # what expected command...
	local what="$1" expected="$2" found='' tries=0
	shift 2
	while [ "$tries" -lt 60 ]; do
		found="$("$@" 2>/dev/null || true)"
		[ "$found" != "$expected" ] || break
		tries=$((tries + 1))
		sleep 2
	done
	is "$what" "$expected" "$found"
}

# A server at home whose certificate only its owner knows. It answers inside the container.
for name in authority stranger; do
	openssl req -x509 -newkey rsa:2048 -nodes -days 2 -subj "/CN=$name" -addext 'subjectAltName=DNS:localhost' \
		-keyout "$WORK/$name.key" -out "$WORK/$name.crt" 2>/dev/null
	chmod 644 "$WORK/$name.key"
	chcon -t container_file_t "$WORK/$name.crt" 2>/dev/null || true
done
chmod 755 "$WORK"
# The password file has to be there before the first start mounts it.
printf '%s\n' "$MAIL_PASSWORD" >"$WORK/mail-password"
chmod 644 "$WORK/mail-password"
chcon -t container_file_t "$WORK/mail-password" 2>/dev/null || true
answers() { # name of the certificate
	tar --create --file=- --directory="$WORK" "$1.key" "$1.crt" | one exec -T library tar --extract --file=- --directory=/tmp
	one exec -T --detach library timeout 30 openssl s_server -quiet -www -accept 4433 -key "/tmp/$1.key" -cert "/tmp/$1.crt"
	sleep 2
	# shellcheck disable=SC2016 # The dollar is PHP's.
	one exec -T library library wp eval '$a = wp_remote_get( "https://localhost:4433/" ); echo ! is_wp_error( $a ) ? "trusted" : ( false === strpos( $a->get_error_message(), "certificate" ) ? $a->get_error_message() : "refused" );'
	one exec -T library pkill -f 's_server' || true
}

echo '-- First start'
docker build --quiet --tag "$IMAGE-next" - >/dev/null <<-NEXT &
	FROM $IMAGE
	USER root
	RUN sed -i -e "s/^define( 'FREE_LIBRARY_VERSION', '.*' );/define( 'FREE_LIBRARY_VERSION', '99.0.0' );/" -e 's/^ \* Version:.*/ * Version: 99.0.0/' /srv/library/wp-content/plugins/free-library/free-library.php
	USER www-data
NEXT
docker build --quiet --label repaired=yes --tag "$IMAGE-repaired" - >/dev/null <<<"FROM $IMAGE" &
two up --detach --quiet-pull database 2>/dev/null &
one up --detach --wait --quiet-pull 2>"$WORK/up.log" || { FAILED=1; cat "$WORK/up.log"; exit 1; }
wait
U=http://localhost:8146
for path in / /library/ /wp-login.php /wp-json/; do is "nobody gets in before there is an owner: $path" 503 "$(status "$U$path")"; done
for path in /xmlrpc.php /wp-cron.php /wp-admin/install.php /wp-config.php /readme.html /wp-links-opml.php; do is "closed for good: $path" 403 "$(status "$U$path")"; done

echo '-- The owner'
code="$(one logs --no-log-prefix library 2>&1 | sed -n 's/^library: .*?owner=//p' | tail -n 1)"
claim() { curl -s -o /dev/null -w '%{http_code}' --data-urlencode "owner=$1" --data-urlencode login=owner --data-urlencode email=owner@example.org --data-urlencode "password=$PASSWORD" "$U/"; }
is 'a wrong code is refused' 503 "$(claim wrong)"
is 'the code in the log makes the owner' 302 "$(claim "$code")"
enters() { curl -s -o /dev/null -w '%{http_code}' --data-urlencode log=owner --data-urlencode "pwd=$1" "$U/wp-login.php"; }
is 'who logs in with that password, quotes and all' 302 "$(enters "$PASSWORD")"
is 'the owner is the only account' owner "$(one exec -T library library wp user list --field=user_login)"
APP="$(one exec -T library library wp user application-password create owner test --porcelain)"
is 'a visitor is sent to the login' 302 "$(status "$U/library/")"
is 'and learns nothing about people' 401 "$(status "$U/wp-json/wp/v2/users")"
is 'an address for one file is asked for its key' 410 "$(status -X PUT --data x "$U/wp-json/free-library/v1/uploads/sent-files/00000000000000000000000000000000")"
is 'nor from the feed' 302 "$(status "$U/feed/")"
api 8146 POST /free-library/v1/items '{"title":"A hidden book","status":"publish"}' >/dev/null
is 'nor about a book, before the setup asks who may see them' 0 "$(curl -s "$U/wp-json/free-library/v1/items/1" | grep -c 'A hidden book')"
answer() { curl -s --data-urlencode "log=$1" --data-urlencode pwd=wrong "$U/wp-login.php" | sed -n '/id="login_error"/,/<\/div>/p'; }
is 'the login does not tell who exists' "$(answer nobody)" "$(answer owner)"
is 'the owner may use both' 200 "$(status -u "owner:$APP" "$U/wp-json/wp/v2/users")"
login="$(curl -s "$U/wp-login.php")"
is 'the login page has no way that leads back to it, and no bare language codes' 0 "$(tr '\n' ' ' <<<"$login" | grep -c -e '<p id="backtoblog">[^<]*<a' -e 'language-switcher')"

echo '-- The setup in one command'
page="$(one exec -T library library wp post list --post_type=page --name=library --field=ID)"
set_up() { one exec -T library library wp free-library setup --type=personal_vault --name='A shelf' --user=owner 2>&1; }
set_up >"$WORK/setup.log" || { FAILED=1; cat "$WORK/setup.log"; }
is 'it takes the page that is there' "$page" "$(one exec -T library library wp option get free_library_page_id)"
is 'the library stays closed' 'members_only 302' "$(one exec -T library library wp option get free_library_catalogue_visibility) $(status "$U/library/")"
is 'and has its name' 'A shelf' "$(api 8146 GET /free-library/v1/setup/run | jq -r .name)"
is 'it cannot be done twice' 1 "$(set_up >/dev/null; echo $?)"

echo '-- The catalogue as the front page'
curl -s -o /dev/null -c "$WORK/owner" --data-urlencode log=owner --data-urlencode "pwd=$PASSWORD" "$U/wp-login.php"
opens() { curl -s -o /dev/null -w '%{http_code} %{redirect_url}' -b "$WORK/owner" "$U$1"; }
one exec -T library library wp option update page_on_front "$page" --quiet
one exec -T library library wp option update show_on_front page --quiet
is 'the start address leads to it' "302 $U/library/?a=1" "$(opens '/?a=1')"
for path in /library/ /library/my-library/ "/library/item/$(api 8146 GET /free-library/v1/items/1 | jq -r .slug)/"; do is "which opens directly: $path" '200 ' "$(opens "$path")"; done
is 'and a visitor sees the login' 302 "$(status "$U/library/")"
one exec -T library library wp option update show_on_front posts --quiet

echo '-- A link for somebody without an account'
link="$(api 8146 POST /free-library/v1/share-links '{"type":"item","id":1,"name":"A friend"}')"
token="X-Free-Library-Share-Token: $(jq -r .token <<<"$link")"
shared() { curl -s -H "$token" "$U/wp-json/free-library/v1/shared"; }
is 'has a page that is open' 200 "$(status "$(jq -r '.url | split("#")[0]' <<<"$link")")"
is 'shows its book' 'A hidden book' "$(shared | jq -r .title)"
is 'and nothing else of the library' 0 "$(curl -s -H "$token" "$U/wp-json/free-library/v1/items" | jq length)"
is 'which stays shut' 302 "$(status -H "$token" "$U/library/")"
api 8146 DELETE "/free-library/v1/share-links/$(jq -r .link.id <<<"$link")" >/dev/null
is 'until it is ended' share_link_closed "$(shared | jq -r .code)"

echo '-- Sealed'
for path in /srv/library/x.php /srv/library/wp-content/plugins/x.php /books/x.epub; do
	is "not writable: ${path%/*}" 1 "$(one exec -T library sh -c "touch $path 2>/dev/null; echo \$?")"
done
one exec -T library sh -c 'echo "<?php echo 1;" > wp-content/uploads/x.php'
is 'an uploaded script does not run' 403 "$(status "$U/wp-content/uploads/x.php")"

echo '-- An authority of its own'
is 'a server with a certificate of the owner is trusted' trusted "$(answers authority)"
is 'and one with any other is not' refused "$(answers stranger)"

echo '-- A folder of books'
source="$(api 8146 POST /free-library/v1/sources '{"alias":"books","folder":"","label":"Books"}')"
source="$(jq -r .source_id <<<"$source")"
api 8146 POST "/free-library/v1/sources/$source/scan" '{}' >/dev/null
books="$(find "$BOOKS" -name '*.epub' | wc -l)"
found() { api "$1" GET "/free-library/v1/source-proposals?source_id=$source" | jq .total; }
until_is 'the worker finds every book' "$books" found 8146
curl -sS -u "owner:$APP" -H 'Content-Disposition: attachment; filename="kept.png"' -H 'Content-Type: image/png' \
	--data-binary "@$HERE/../theme/carlina-library-app/assets/icon-192.png" "$U/wp-json/wp/v2/media" >"$WORK/media.json"
picture="$(jq -r .source_url "$WORK/media.json")"

echo '-- Covers and other uploads, in the closed library'
pictures="library_pictures_$(printf %s "$U" | sha256sum | head -c 8)"
is 'a stranger who knows the address gets nothing' 403 "$(status "$picture")"
is 'nor with a key made up' 403 "$(status -b "$pictures=$(printf 'a%.0s' {1..64})" "$picture")"
is 'nor with a word from the list' 403 "$(status -b "$pictures=public" "$picture")"
path="${picture#"$U/wp-content/uploads"}"
for way in //wp-content/uploads /wp-content//uploads /wp-content/./uploads /wp-content/plugins/../uploads /wp-content/%75ploads /wp-content%2Fuploads /index.php/../wp-content/uploads '/?x=1/../wp-content/uploads'; do
	is "however it is written: $way" shut "$(curl -s --path-as-is "$U$way$path" | cmp -s - "$HERE/../theme/carlina-library-app/assets/icon-192.png" && echo open || echo shut)"
done
visit() { curl -s -o /dev/null -b "$WORK/owner" -c "$WORK/owner" "$U/library/"; }
visit
is 'a browser that is logged in sees it' 200 "$(status -b "$WORK/owner" "$picture")"
is 'and keeps it from others on the way, and from who sits there next' 'private, no-cache' "$(curl -s -o /dev/null -w '%header{cache-control}' -b "$WORK/owner" "$picture")"
key="$(sed -n "s/^.*$pictures\t//p" "$WORK/owner")"
is 'the key alone opens it too' 200 "$(status -b "$pictures=$key" "$picture")"
is 'but no page' 302 "$(status -b "$pictures=$key" "$U/library/")"
is 'and not under the name of another library' 403 "$(status -b "library_pictures_00000000=$key" "$picture")"
one exec -T library sh -c ': >/var/lib/library/doors'
is 'the health check brings the list up to date, without a visitor' '200 200' "$(status "$U/?library-health=1") $(status -b "$pictures=$key" "$picture")"
is 'a book gets it as its cover' 1 "$(api 8146 PUT /free-library/v1/items/1 "{\"title\":\"A hidden book\",\"status\":\"publish\",\"thumbnail_id\":$(jq .id "$WORK/media.json")}" | jq -r .id)"
link="$(api 8146 POST /free-library/v1/share-links '{"type":"item","id":1,"name":"Another friend"}')"
token="X-Free-Library-Share-Token: $(jq -r .token <<<"$link")"
cover="$(shared | jq -r .item.thumbnail_url)"
is 'a link shows the cover of its book' '200 image/png' "$(curl -s -o /dev/null -w '%{http_code} %{content_type}' "$cover")"
api 8146 DELETE "/free-library/v1/share-links/$(jq -r .link.id <<<"$link")" >/dev/null
is 'until it is ended' 403 "$(status "$cover")"
api 8146 POST /free-library/v1/collections '{"title":"A hidden shelf","visibility":"public"}' >/dev/null
api 8146 POST /free-library/v1/taxonomies/content_category/terms '{"name":"A hidden subject"}' >/dev/null
names() { curl -s "$@" "$U/wp-json/free-library/v1/collections" "$U/wp-json/free-library/v1/taxonomies/content_category/terms" | grep -o 'A hidden [a-z]*' | sort -u | paste -sd+; }
is 'its owner has a collection and a category' 'A hidden shelf+A hidden subject' "$(names -u "owner:$APP")"
is 'and a stranger learns the name of neither' '' "$(names)"
is 'nor with a word for a link' '' "$(names -H 'X-Free-Library-Share-Token: fl_made-up')"
audience() { one exec -T library library wp option update free_library_catalogue_visibility "$1" --quiet; }
audience public
is 'a public library shows it to everybody' 200 "$(status "$picture")"
is 'and a browser asks again, because it may be closed by then' 'private, no-cache' "$(curl -s -o /dev/null -w '%header{cache-control}' "$picture")"
is 'and the names too' 'A hidden shelf+A hidden subject' "$(names)"
audience members_only
is 'and a closed one shuts at once' 403 "$(status "$picture")"
# shellcheck disable=SC2016 # The dollars are PHP's.
stale='global $wpdb; $then = get_option( "free_library_catalogue_visibility" ); $wpdb->update( $wpdb->options, array( "option_value" => "members_only" ), array( "option_name" => "free_library_catalogue_visibility" ) ); unlink( LIBRARY_SITE_DOORS ); library_site_set_doors(); echo $then, " ", get_option( "free_library_catalogue_visibility" );'
audience public
is 'a request that began before does not open it again' 'public members_only 403' "$(one exec -T library library wp eval "$stale") $(status "$picture")"
audience public
one exec -T library chmod 500 /var/lib/library
audience members_only
is 'it shuts too where the list cannot be replaced' '403 200' "$(status "$picture") $(status "$U/?library-health=1")"
one exec -T library sh -c 'chmod 400 /var/lib/library/doors'
audience public
is 'and where nothing can be changed, the health check says so' 503 "$(status "$U/?library-health=1")"
one exec -T library sh -c 'chmod 600 /var/lib/library/doors; chmod 700 /var/lib/library'
audience members_only
visit
is 'but not to its readers' 200 "$(status -b "$WORK/owner" "$picture")"

echo '-- Invitations, in the closed library'
is 'without a mail server, mail answers no at once' 'no' "$(one exec -T library library wp eval 'echo wp_mail( "a@example.org", "x", "y" ) ? "yes" : "no";')"
is 'and the test says so' 1 "$(one exec -T library library mail a@example.org | grep -c 'No mail server is set')"
is 'and there is no forgotten password to ask for' 302 "$(status "$U/wp-login.php?action=lostpassword")"
is 'switched off, the page of invitations is shut like the rest' 302 "$(status "$U/library/invited/")"
# The setup for a library with others switches them on.
one exec -T library library wp option update free_library_invitations_enabled 1 --quiet
is 'switched on, a stranger can open it' 200 "$(status "$U/library/invited/")"
for path in / /library/ /library/item/a/ /library/invitedx /library/manage/ /feed/; do is "and nothing else: $path" 302 "$(status "$U$path")"; done
is 'the list of invitations is for administrators' 401 "$(status "$U/wp-json/free-library/v1/invitations")"
is 'no token opens nothing' 410 "$(status "$U/wp-json/free-library/v1/invitation")"

# A mail server of the test's own, with a certificate only the owner's authority knows.
openssl req -x509 -newkey rsa:2048 -nodes -days 2 -subj "/CN=mail" -addext 'subjectAltName=DNS:mail' \
	-keyout "$WORK/mail.key" -out "$WORK/mail.crt" 2>/dev/null
cat "$WORK/mail.crt" >>"$WORK/authority.crt"
cp "$HERE/test-mail-server.php" "$WORK/mail-server.php"
chmod 644 "$WORK/mail.key" "$WORK/mail.crt" "$WORK/mail-server.php"
chcon -t container_file_t "$WORK/mail.key" "$WORK/mail.crt" "$WORK/mail-server.php" 2>/dev/null || true
mail_server() { # port mode
	docker rm --force library-test-mail >/dev/null 2>&1 || true
	docker run --detach --name library-test-mail --network library-test_default --network-alias mail \
		--volume "$WORK:/mail:ro" --entrypoint php "$IMAGE" /mail/mail-server.php "$1" "$2" "$MAIL_PASSWORD" >/dev/null
	MAIL_SERVER="mail:$1" one up --detach --wait 2>"$WORK/up.log" || { FAILED=1; cat "$WORK/up.log"; exit 1; }
}
try_mail() { MAIL_SERVER="$1" one exec -T library library mail somebody@example.org 2>&1 || true; }
received() { docker logs library-test-mail 2>&1 | grep -c "$1"; }

mail_server 587 starttls
said="$(try_mail mail:587)"
is 'the server takes the test message' 1 "$(grep -c 'The server took the message' <<<"$said")"
is 'it shows what the server answered' 1 "$(grep -c 'SERVER -> CLIENT: 235' <<<"$said")"
is 'without the password' 0 "$(grep -c -e "$MAIL_PASSWORD" -e "$(printf %s "$MAIL_PASSWORD" | base64)" <<<"$said")"
is 'which the server received, encrypted' 1 "$(received '^login over TLS ok')"
is 'the password is not in the environment' 0 "$(one exec -T library env | grep -c "$MAIL_PASSWORD")"
is 'and there is a forgotten password to ask for' 200 "$(status "$U/wp-login.php?action=lostpassword")"
lost() { curl -s -o /dev/null -w '%{http_code} %{redirect_url}' --data-urlencode "user_login=$1" --data-urlencode "redirect_to=${2:-}" "$U/wp-login.php?action=lostpassword"; }
is 'the form does not tell who exists' "$(lost nobody)" "$(lost owner)"
is 'nor whose address it is' "$(lost nobody)" "$(lost nobody@example.org)"
is 'the link to it was mailed' 1 "$(received 'action=3Drp\|action=rp')"
is 'nor by where it leads' "$(lost nobody /probe)" "$(lost owner /probe)"

invited="$(api 8146 POST /free-library/v1/invitations '{"name":"Ada","role":"subscriber","email":"ada@example.org"}')"
is 'an invitation is mailed' sent "$(jq -r .mail <<<"$invited")"
token="$(jq -r .token <<<"$invited")"
accept() { # login token
	curl -s -c "$WORK/cookies" -o /dev/null -w '%{http_code}' -H "X-Free-Library-Invitation-Token: $2" -H 'Content-Type: application/json' \
		--data "$(jq -n --arg name "$1" --arg password "$PASSWORD" '{login: $name, email: "\($name)@example.org", password: $password}')" "$U/wp-json/free-library/v1/invitation"
}
is 'a stranger accepts it' 200 "$(accept ada "$token")"
is 'and is in' 200 "$(status -b "$WORK/cookies" "$U/library/")"
is 'it works once' 410 "$(accept ben "$token")"
is 'the token is in no log of the library' 0 "$(one logs library worker 2>&1 | grep -c "$token")"

mail_server 465 tls
is 'port 465 is encrypted from the start' 1 "$(try_mail mail:465 | grep -c 'The server took the message')"
mail_server 25 plain
is 'a server without encryption gets nothing' 1 "$(try_mail mail:25 | grep -c 'The message was not sent')"
is 'not even the password' 0 "$(received 'login')"
is 'a mail that fails does not tell who exists' "$(lost nobody)" "$(lost owner)"
is 'the password is in no log of the library' 0 "$(one logs library worker 2>&1 | grep -c "$MAIL_PASSWORD")"
docker rm --force library-test-mail >/dev/null
one up --detach --wait 2>"$WORK/up.log" || { FAILED=1; cat "$WORK/up.log"; exit 1; }

echo '-- An update, and back, as the owner does it'
mkdir "$WORK/shelf"
cp "$HERE/compose.yaml" "$HERE/library" "$WORK/shelf/"
cat >"$WORK/shelf/.env" <<-SETTINGS
	LIBRARY_IMAGE=$IMAGE
	LIBRARY_ADDRESS=http://localhost:8146
	LIBRARY_LISTEN=127.0.0.1:8146
	LIBRARY_DB_PASSWORD=library-test
	LIBRARY_BOOKS=$BOOKS
	LIBRARY_LANGUAGE=en_GB
	LIBRARY_AUTHORITY=$WORK/authority.crt
	LIBRARY_MAIL_USER=library
	LIBRARY_MAIL_FROM=library@example.org
	LIBRARY_MAIL_PASSWORD_FILE=$WORK/mail-password
SETTINGS
owner() { COMPOSE_PROJECT_NAME=library-test "$WORK/shelf/library" "$@" 2>&1; }
running_image() { docker inspect --format '{{.Image}}' "$(one ps --quiet library)"; }
first="$(running_image)"
# Docker names the images of a project in any order.
is 'the script knows the image of the library, each time' "$IMAGE" "$(cd "$WORK/shelf" && eval "$(sed -n '/^image()/p' library)" && for _ in $(seq 15); do image; done | sort -u)"
is 'without an update there is nothing to go back to' 1 "$(owner back --yes | grep -c 'nothing to go back to')"
mkdir "$WORK/broken"
printf '#!/bin/sh\ncase "$*" in *before-update*) exit 1 ;; esac\nexec %s "$@"\n' "$(command -v docker)" >"$WORK/broken/docker"
chmod +x "$WORK/broken/docker"
is 'an update stops when the copies cannot be listed' "$first 1" "$(PATH="$WORK/broken:$PATH" owner update "$IMAGE-repaired" | grep -c 'cannot be listed. Nothing was changed.' | sed "s/^/$(running_image) /")"
is 'one change at a time' 1 "$(flock "$WORK/shelf" "$WORK/shelf/library" update "$IMAGE-repaired" 2>&1 | grep -c 'Another command is changing this library')"
is 'the same image is no update' 1 "$(owner update "$IMAGE" | grep -c '^This is the newest already')"
owner update "$IMAGE-repaired" >"$WORK/up.log" || { FAILED=1; cat "$WORK/up.log"; exit 1; }
is 'a repaired image of the same version says so' 1 "$(grep -c '^Repaired: ' "$WORK/up.log")"
later="$(api 8146 POST /free-library/v1/items '{"title":"Added since","status":"publish"}' | jq -r .id)"
owner back --yes >"$WORK/up.log" || { FAILED=1; cat "$WORK/up.log"; exit 1; }
is 'going back brings the very image from before' "$first" "$(running_image)"
is 'and loses nothing' 'Added since' "$(api 8146 GET "/free-library/v1/items/$later" | jq -r .title)"
is 'and only once' 1 "$(owner back --yes | grep -c 'nothing to go back to')"
is 'an image that is nowhere changes nothing' "There is no image $IMAGE-nowhere on this computer. Nothing was changed." "$(owner update "$IMAGE-nowhere")"
owner update "$IMAGE-next" >"$WORK/up.log" || { FAILED=1; cat "$WORK/up.log"; exit 1; }
is 'it says what it did' 1 "$(grep -c '^Updated from .* to 99.0.0 with WordPress' "$WORK/up.log")"
is 'the new version runs' 99.0.0 "$(one exec -T library library wp option get free_library_version)"
is 'the database before it is kept' 1 "$(one exec -T library sh -c 'ls /var/lib/library/before-updates | wc -l')"
is 'the books are still there' "$books" "$(found 8146)"
is 'going back stops when the copies cannot be listed' 1 "$(PATH="$WORK/broken:$PATH" owner back --yes | grep -c 'cannot be listed. Nothing was changed.')"
is 'and the new version still runs' 99.0.0 "$(one exec -T library library wp option get free_library_version)"
is 'going back asks first' 1 "$(owner back </dev/null | grep -c 'What was added or changed since is lost. Add --yes to agree.')"
owner back --yes >"$WORK/up.log" || { FAILED=1; cat "$WORK/up.log"; exit 1; }
is 'the old version can come back' "$first no" "$(running_image) $([ "$(one exec -T library library wp option get free_library_version)" = 99.0.0 ] && echo yes || echo no)"
is 'with its books' "$books" "$(found 8146)"
(cd "$WORK" && owner backup "$WORK/twice.tar" >"$WORK/one.log" & owner backup "$WORK/twice.tar" >"$WORK/two.log" & wait) || true
is 'of two backups with one name, one is made' 1 "$(cat "$WORK/one.log" "$WORK/two.log" | grep -c '^The backup is ')"
is 'and it is whole' library/complete "$(tar --list --file="$WORK/twice.tar" | tail -n 1)"
rm -f -- "$WORK"/twice.tar*
is 'a file that is no backup is refused' 1 "$(owner restore "$WORK/one.log" --replace | grep -c 'The backup was not restored')"
is 'and the library goes on' "$books" "$(until [ "$(status "$U/?library-health=1")" = 200 ]; do sleep 1; done; found 8146)"
owner update "$IMAGE-next" >"$WORK/up.log" || { FAILED=1; cat "$WORK/up.log"; exit 1; }

echo '-- A first start that broke off, on another server'
others() { two exec -T database mariadb -ulibrary -plibrary-test-two library --skip-column-names -e "$1"; }
others "CREATE TABLE wp_users (user_login VARCHAR(60)); INSERT INTO wp_users VALUES ('somebody')"
two run --rm -T --entrypoint sh library -c 'printf database/library >/var/lib/library/making' 2>/dev/null
is 'the WordPress of somebody else is left alone' 1 "$(two run --rm -T library start 2>&1 | grep -c 'not made by this image')"
others 'DELETE FROM wp_users'
two up --detach --wait library 2>"$WORK/up.log" || { FAILED=1; cat "$WORK/up.log"; exit 1; }
is 'what the first start left is made again' library-setup "$(others 'SELECT user_login FROM wp_users')"
two stop --timeout 5 library 2>/dev/null

echo '-- A backup, on that server'
# shellcheck disable=SC2016 # The dollars are the container's.
one exec -T library sh -c 'mkdir wp-content/uploads/many && cd wp-content/uploads/many && for n in $(seq 400); do head -c 50000 /dev/zero >"$n"; done'
RUN_IMAGE="$IMAGE-next" one exec -T library library backup >"$WORK/library.tar" 2>/dev/null &
until one exec -T library sh -c 'ls -d wp-content/uploads/.backup.*' >/dev/null 2>&1; do kill -0 $! || break; done
one exec -T library rm -r wp-content/uploads/many
wait $!
is 'files that are deleted meanwhile are in it' 400 "$(tar --list --file="$WORK/library.tar" | grep -c '^library/uploads/many/[0-9]')"
is 'it leaves nothing behind' '' "$(one exec -T library sh -c 'ls -d wp-content/uploads/.backup.* /var/lib/library/backup.* 2>/dev/null')"
keys="$(one exec -T library sha256sum /var/lib/library/keys.php)"
two run --rm -T library restore <"$WORK/library.tar" >"$WORK/older.log" 2>&1 && is 'an older version refuses it' refused accepted
is 'an older version refuses it' 1 "$(grep -c 'newer than this one' "$WORK/older.log")"
export RUN_IMAGE="$IMAGE-next"
# Cut where tar does not notice: before the last entry.
cut="$(tar --list --block-number --file="$WORK/library.tar" | sed -n 's/^block \([0-9]*\): library\/complete$/\1/p')"
is 'a backup without its end is refused' 1 "$(head -c "$((cut * 512))" "$WORK/library.tar" | two run --rm -T library restore 2>&1 | grep -c 'The end of the backup is missing')"
two run --rm -T library restore <"$WORK/library.tar" 2>"$WORK/restore.log" || { FAILED=1; cat "$WORK/restore.log"; exit 1; }
two up --detach --wait 2>"$WORK/up.log" || { FAILED=1; cat "$WORK/up.log"; exit 1; }
is 'copies from before an update are not of this library' '' "$(two exec -T library library before-update)"
is 'the keys came along' "$keys" "$(two exec -T library sha256sum /var/lib/library/keys.php)"
is 'the owner can log in at the new address' owner "$(api 8147 GET /wp/v2/users/me | jq -r .slug)"
for _ in 1 2; do curl -s -o /dev/null -L -c "$WORK/second" -b "$WORK/second" --data-urlencode log=owner --data-urlencode "pwd=$PASSWORD" http://localhost:8147/wp-login.php; done
is 'the picture is there, for who is logged in' '200 403' "$(status -b "$WORK/second" "${picture/8146/8147}") $(status "${picture/8146/8147}")"
is 'the books are there' "$books" "$(found 8147)"
is 'a full library is not overwritten by mistake' 1 "$(two run --rm -T library restore <"$WORK/library.tar" 2>&1 | grep -c 'restore --replace')"

[ "$FAILED" = 0 ] && echo 'The image does what it should.'
exit "$FAILED"
