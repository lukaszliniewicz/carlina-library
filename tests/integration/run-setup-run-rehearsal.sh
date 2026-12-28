#!/usr/bin/env bash
# Run the setup in one go against a real WordPress and MariaDB in disposable
# containers: over HTTP, MCP and WP-CLI, with runs that break off in between.
set -Eeuo pipefail
IFS=$'\n\t'

SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
readonly SCRIPT_DIR
FL_SETUP_ROOT="$(cd -- "${SCRIPT_DIR}/../.." && pwd)"
export FL_SETUP_ROOT

docker compose version >/dev/null 2>&1 || {
	printf '%s\n' 'Setup-run rehearsal requires Docker with the Compose plugin.' >&2
	exit 1
}

PROJECT="flsetup-$(od -An -N 6 -tx1 /dev/urandom | tr -d ' \n')"
readonly PROJECT
FL_SETUP_PASSWORD="$(od -An -N 24 -tx1 /dev/urandom | tr -d ' \n')"
export FL_SETUP_PASSWORD

compose() {
	docker compose --progress quiet --project-name "${PROJECT}" --file "${SCRIPT_DIR}/setup-run.compose.yml" "$@"
}

fail() {
	printf 'FAIL: %s\n' "$1" >&2
	exit 1
}

cleanup() {
	local status=$?
	trap - EXIT INT TERM HUP
	if ! compose --profile cli down --volumes --remove-orphans --timeout 2 >/dev/null 2>&1; then
		printf 'Setup-run rehearsal cleanup was incomplete (project=%s).\n' "${PROJECT}" >&2
		[ "${status}" -ne 0 ] || status=1
	fi
	exit "${status}"
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
trap 'exit 129' HUP

wp_cli() {
	compose --profile cli run --rm --no-deps cli "$@"
}

printf 'Starting disposable setup-run rehearsal (%s).\n' "${PROJECT}"
compose up --detach --quiet-pull db wordpress >/dev/null
for attempt in $(seq 1 40); do
	compose exec --no-TTY wordpress test -f /var/www/html/wp-config.php && break
	[ "${attempt}" -lt 40 ] || exit 1
	sleep 2
done
compose run --rm --no-deps fixture

# The command, on a new site: a private circle with its audience and roles.
compose run --rm --no-deps fixture install
circle=(free-library setup --type=private_circle --name='Our shelf' --audience=readers_sign_in --role=owner:administrator --role=members:author)
standing="$(wp_cli free-library setup --user=1)"
grep -q '"status": "open"' <<<"${standing}" || fail "the command says where the setup stands: ${standing}"
if wp_cli free-library setup >/dev/null 2>&1; then fail 'the command answers nobody without a user'; fi
if refused="$(wp_cli "${circle[@]}" --role=nobody:editor --user=1 2>&1)"; then fail 'an unknown assignment ends with a status of failure'; fi
grep -q -- '--role:' <<<"${refused}" || fail "the refusal names the option: ${refused}"
dry="$(wp_cli "${circle[@]}" --dry-run --user=1)"
grep -q '"page": "new"' <<<"${dry}" || fail "the dry run shows the completed answers: ${dry}"
compose run --rm --no-deps fixture assert-open
ran="$(wp_cli "${circle[@]}" --user=1)"
grep -q 'The library is set up' <<<"${ran}" || fail "the command sets the library up: ${ran}"
compose run --rm --no-deps fixture assert-circle
if again="$(wp_cli "${circle[@]}" --user=1 2>&1)"; then fail 'a second run ends with a status of failure'; fi
grep -q 'free_library_setup_finished' <<<"${again}" || fail "a second run gives the reason: ${again}"
printf 'Setup-run rehearsal passed.\n'
