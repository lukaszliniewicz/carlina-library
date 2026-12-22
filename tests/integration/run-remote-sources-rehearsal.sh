#!/usr/bin/env bash
# Run the classes that scan and read other servers against real ones: rclone's
# WebDAV server, the Versity S3 gateway and a Nextcloud, all in disposable
# containers. The unit tests use stand-ins, which only answer as we expect.
set -Eeuo pipefail
IFS=$'\n\t'

SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
readonly SCRIPT_DIR
PROJECT_ROOT="$(cd -- "${SCRIPT_DIR}/../.." && pwd)"
readonly PROJECT_ROOT

docker compose version >/dev/null 2>&1 || {
  printf '%s\n' 'Remote-sources rehearsal requires Docker with the Compose plugin.' >&2
  exit 1
}

random_hex() {
  od -An -N "$1" -tx1 /dev/urandom | tr -d ' \n'
}

PROJECT="flremote-$(random_hex 6)"
readonly PROJECT

# True also when Docker cannot say, so that nothing is taken for gone.
resources_exist() {
  local label="label=com.docker.compose.project=${PROJECT}" found
  found="$(docker ps --all --quiet --filter "${label}")" || return 0
  found+="$(docker volume ls --quiet --filter "${label}")" || return 0
  found+="$(docker network ls --quiet --filter "${label}")" || return 0
  [ -n "${found}" ]
}
if resources_exist; then
  printf 'Refusing colliding Compose project name: %s\n' "${PROJECT}" >&2
  exit 1
fi

umask 077
WORK="$(mktemp -d "${TMPDIR:-/tmp}/free-library-remote-sources.XXXXXX")"
readonly WORK

compose() {
  docker compose --progress quiet --project-name "${PROJECT}" --env-file "${WORK}/env" --file "${SCRIPT_DIR}/remote-sources-rehearsal.compose.yml" "$@"
}

cleanup() {
  local status=$?
  trap - EXIT INT TERM HUP
  # Nextcloud keeps its files in an unnamed volume, which --volumes removes too.
  compose down --volumes --remove-orphans --timeout 2 >/dev/null 2>&1 || true
  if resources_exist || ! rm -rf -- "${WORK}"; then
    printf 'Remote-sources rehearsal cleanup was incomplete (project=%s).\n' "${PROJECT}" >&2
    [ "${status}" -ne 0 ] || status=1
  fi
  exit "${status}"
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
trap 'exit 129' HUP

# A folder at the top of the gateway's data is a bucket.
mkdir -p -- "${WORK}/data/webdav" "${WORK}/data/s3/rehearsal"
cat >"${WORK}/env" <<ENV
FL_REMOTE_USER=$(id -u):$(id -g)
FL_REMOTE_ROOT=${PROJECT_ROOT}
FL_REMOTE_DATA=${WORK}/data
FL_REMOTE_WEBDAV_PASSWORD=$(random_hex 24)
FL_REMOTE_S3_SECRET=$(random_hex 24)
FL_REMOTE_NEXTCLOUD_PASSWORD=$(random_hex 24)
ENV

printf 'Starting disposable remote-sources rehearsal (%s).\n' "${PROJECT}"
compose up --detach --quiet-pull >/dev/null
compose exec --no-TTY php php /repo/tests/integration/remote-sources-rehearsal.php
printf 'Remote-sources rehearsal passed (WebDAV, S3 and Nextcloud).\n'
