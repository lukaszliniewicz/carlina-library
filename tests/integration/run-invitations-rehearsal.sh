#!/usr/bin/env bash
# Run invitations against a real WordPress and MariaDB in disposable containers:
# the routes are asked over HTTP, two acceptances at once included, and no token
# may turn up in a log. Then a limited account asks every route that can be read.
set -Eeuo pipefail
IFS=$'\n\t'

SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
readonly SCRIPT_DIR
FL_INVITE_ROOT="$(cd -- "${SCRIPT_DIR}/../.." && pwd)"
export FL_INVITE_ROOT

docker compose version >/dev/null 2>&1 || {
	printf '%s\n' 'Invitations rehearsal requires Docker with the Compose plugin.' >&2
	exit 1
}

PROJECT="flinvite-$(od -An -N 6 -tx1 /dev/urandom | tr -d ' \n')"
readonly PROJECT
FL_INVITE_PASSWORD="$(od -An -N 24 -tx1 /dev/urandom | tr -d ' \n')"
export FL_INVITE_PASSWORD

case "${FL_INVITE_DATABASE:-mariadb10.11}" in
	mariadb10.11)
		FL_INVITE_DB_IMAGE='mariadb:10.11.18-jammy@sha256:8020e05c4c498d06c87f0a1db010eb79bd6f8fb30e9b763d4690c34ce1e61008'
		;;
	mysql8.0)
		FL_INVITE_DB_IMAGE='mysql:8.0.45@sha256:4af1f8815716546f5b12410f7621f37f93db8dd11a184706ef59111930b8c2ff'
		;;
	*)
		printf 'Unsupported invitations rehearsal database selector: %s\n' "${FL_INVITE_DATABASE}" >&2
		exit 2
		;;
esac
export FL_INVITE_DB_IMAGE

compose() {
	docker compose --progress quiet --project-name "${PROJECT}" --file "${SCRIPT_DIR}/invitations.compose.yml" "$@"
}

cleanup() {
	local status=$?
	trap - EXIT INT TERM HUP
	if [ "${status}" -ne 0 ]; then
		compose exec --no-TTY wordpress sh -c 'grep -A 12 "PHP Fatal\|PHP Parse" wp-content/debug.log | tail -n 40' >&2 || true
	fi
	if ! compose down --volumes --remove-orphans --timeout 2 >/dev/null 2>&1; then
		printf 'Invitations rehearsal cleanup was incomplete (project=%s).\n' "${PROJECT}" >&2
		[ "${status}" -ne 0 ] || status=1
	fi
	exit "${status}"
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
trap 'exit 129' HUP

printf 'Starting disposable invitations rehearsal (%s).\n' "${PROJECT}"
compose up --detach --quiet-pull db wordpress >/dev/null
for attempt in $(seq 1 40); do
	compose exec --no-TTY wordpress test -f /var/www/html/wp-config.php && break
	[ "${attempt}" -lt 40 ] || exit 1
	sleep 2
done
compose run --rm --no-deps fixture
compose run --rm --no-deps --entrypoint 'php /fixtures/account-reach-rehearsal.php' fixture
compose run --rm --no-deps --entrypoint 'php /fixtures/own-works-duties-rehearsal.php' fixture
compose run --rm --no-deps --entrypoint 'php /fixtures/accounts-rehearsal.php' fixture
compose run --rm --no-deps --entrypoint 'php /fixtures/private-titles-rehearsal.php' fixture
logged="$(compose logs --no-log-prefix wordpress 2>&1)"
grep -q 'free-library/v1/invitation' <<<"${logged}" || { printf 'FAIL: the server log was not read.\n' >&2; exit 1; }
if grep -Eq 'fi_[A-Za-z0-9_-]{43}' <<<"${logged}"; then
	printf 'FAIL: a token is in the server log.\n' >&2
	grep -E 'fi_[A-Za-z0-9_-]{43}' <<<"${logged}" | sed -E 's/fi_[A-Za-z0-9_-]{43}/fi_(token)/g' | head -5 >&2
	exit 1
fi
printf 'Invitations rehearsal passed.\n'
