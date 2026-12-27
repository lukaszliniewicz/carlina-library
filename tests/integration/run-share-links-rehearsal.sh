#!/usr/bin/env bash
# Run share links against a real WordPress and MariaDB in disposable containers:
# every route that hands something out is asked over HTTP with each kind of link.
set -Eeuo pipefail
IFS=$'\n\t'

SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
readonly SCRIPT_DIR
FL_SHARE_ROOT="$(cd -- "${SCRIPT_DIR}/../.." && pwd)"
export FL_SHARE_ROOT

docker compose version >/dev/null 2>&1 || {
	printf '%s\n' 'Share links rehearsal requires Docker with the Compose plugin.' >&2
	exit 1
}

PROJECT="flshare-$(od -An -N 6 -tx1 /dev/urandom | tr -d ' \n')"
readonly PROJECT
FL_SHARE_PASSWORD="$(od -An -N 24 -tx1 /dev/urandom | tr -d ' \n')"
export FL_SHARE_PASSWORD

compose() {
	docker compose --progress quiet --project-name "${PROJECT}" --file "${SCRIPT_DIR}/share-links.compose.yml" "$@"
}

cleanup() {
	local status=$?
	trap - EXIT INT TERM HUP
	if ! compose down --volumes --remove-orphans --timeout 2 >/dev/null 2>&1; then
		printf 'Share links rehearsal cleanup was incomplete (project=%s).\n' "${PROJECT}" >&2
		[ "${status}" -ne 0 ] || status=1
	fi
	exit "${status}"
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
trap 'exit 129' HUP

printf 'Starting disposable share links rehearsal (%s).\n' "${PROJECT}"
compose up --detach --quiet-pull db wordpress >/dev/null
for attempt in $(seq 1 40); do
	compose exec --no-TTY wordpress test -f /var/www/html/wp-config.php && break
	[ "${attempt}" -lt 40 ] || exit 1
	sleep 2
done
compose run --rm --no-deps fixture
printf 'Share links rehearsal passed.\n'
