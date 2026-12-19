#!/usr/bin/env bash
# Runs detached direct-source application and delivery through a packaged
# plugin and a real read-only mounted source. This is intentionally opt-in.
set -Eeuo pipefail
IFS=$'\n\t'

SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
readonly SCRIPT_DIR
PROJECT_ROOT="$(cd -- "${SCRIPT_DIR}/../.." && pwd)"
readonly PROJECT_ROOT
BASE_COMPOSE_FILE="${SCRIPT_DIR}/migration-rehearsal.compose.yml"
readonly BASE_COMPOSE_FILE
MARIADB_COMPOSE_FILE="${SCRIPT_DIR}/migration-rehearsal.mariadb.compose.yml"
readonly MARIADB_COMPOSE_FILE
DIRECT_COMPOSE_FILE="${SCRIPT_DIR}/direct-source-rehearsal.compose.yml"
readonly DIRECT_COMPOSE_FILE
FIXTURE_FILE='/fixtures/direct-source-rehearsal.php'
readonly FIXTURE_FILE
ARCHIVE_BUILDER="${PROJECT_ROOT}/scripts/build-release-archive.sh"
readonly ARCHIVE_BUILDER

command -v docker >/dev/null 2>&1 || {
  printf '%s\n' 'Direct-source rehearsal requires Docker with the Compose plugin.' >&2
  exit 1
}
docker compose version >/dev/null 2>&1 || {
  printf '%s\n' 'Direct-source rehearsal requires the Docker Compose plugin.' >&2
  exit 1
}

DATABASE="${FL_DIRECT_SOURCE_REHEARSAL_DATABASE:-mysql8.0}"
case "${DATABASE}" in
  mysql8.0)
    DB_CLIENT='mysql'
    DB_VERSION_PREFIX='8.0.45'
    COMPOSE_DATABASE_FILE=''
    ;;
  mariadb10.11)
    DB_CLIENT='mariadb'
    DB_VERSION_PREFIX='10.11.18-MariaDB'
    COMPOSE_DATABASE_FILE="${MARIADB_COMPOSE_FILE}"
    ;;
  *)
    printf 'Unsupported direct-source rehearsal database: %s\n' "${DATABASE}" >&2
    exit 2
    ;;
esac
readonly DATABASE DB_CLIENT DB_VERSION_PREFIX COMPOSE_DATABASE_FILE

random_hex() {
  if command -v openssl >/dev/null 2>&1; then
    openssl rand -hex "$1"
  else
    od -An -N "$1" -tx1 /dev/urandom | tr -d ' \n'
  fi
}

PROJECT="${FL_DIRECT_SOURCE_REHEARSAL_PROJECT:-fldirect-$(random_hex 6)}"
case "${PROJECT}" in
  fldirect-[a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9]) ;;
  *)
    printf 'Refusing unsafe Compose project name: %s\n' "${PROJECT}" >&2
    exit 1
    ;;
esac
readonly PROJECT

umask 077
PACKAGE_DIRECTORY="$(mktemp -d "${TMPDIR:-/tmp}/free-library-direct-source-package.XXXXXX")"
PACKAGE_FILE="${PACKAGE_DIRECTORY}/free-library.zip"
SOURCE_DIRECTORY="$(mktemp -d "${TMPDIR:-/tmp}/free-library-direct-source-root.XXXXXX")"
ENV_FILE="$(mktemp "${TMPDIR:-/tmp}/free-library-direct-source-rehearsal.env.XXXXXX")"
readonly PACKAGE_DIRECTORY PACKAGE_FILE SOURCE_DIRECTORY ENV_FILE
DB_NAME="fl_direct_$(random_hex 4)"
DB_USER="fl_direct_user_$(random_hex 3)"
DB_PASSWORD="$(random_hex 24)"
DB_ROOT_PASSWORD="$(random_hex 24)"
ADMIN_PASSWORD="$(random_hex 24)"
readonly DB_NAME DB_USER DB_PASSWORD DB_ROOT_PASSWORD ADMIN_PASSWORD

compose() {
  local args=(--project-name "${PROJECT}" --env-file "${ENV_FILE}" --profile direct-source --file "${BASE_COMPOSE_FILE}")
  if [ -n "${COMPOSE_DATABASE_FILE}" ]; then
    args+=(--file "${COMPOSE_DATABASE_FILE}")
  fi
  args+=(--file "${DIRECT_COMPOSE_FILE}")
  docker compose "${args[@]}" "$@"
}

compose_resources_exist() {
  local resources
  resources="$(docker ps --all --quiet --filter "label=com.docker.compose.project=${PROJECT}")" || return 0
  [ -n "${resources}" ] && return 0
  resources="$(docker volume ls --quiet --filter "label=com.docker.compose.project=${PROJECT}")" || return 0
  [ -n "${resources}" ] && return 0
  resources="$(docker network ls --quiet --filter "label=com.docker.compose.project=${PROJECT}")" || return 0
  [ -n "${resources}" ]
}

source_cleanup() {
  case "${SOURCE_DIRECTORY}" in
    "${TMPDIR:-/tmp}"/free-library-direct-source-root.*)
      if [ ! -e "${SOURCE_DIRECTORY}" ]; then
        return 0
      fi
      chmod -R u+rwX -- "${SOURCE_DIRECTORY}" 2>/dev/null || return 1
      rm -rf -- "${SOURCE_DIRECTORY}" 2>/dev/null || return 1
      [ ! -e "${SOURCE_DIRECTORY}" ]
      ;;
    *) return 1 ;;
  esac
}

cleanup() {
  local status=$?
  local teardown_status=0
  local attempt
  trap - EXIT INT TERM HUP
  for attempt in 1 2 3; do
    compose down --volumes --remove-orphans --rmi local >/dev/null 2>&1 || true
    if ! compose_resources_exist; then
      break
    fi
  done
  if compose_resources_exist; then
    teardown_status=1
  fi
  rm -f -- "${PACKAGE_FILE}" "${ENV_FILE}" 2>/dev/null || teardown_status=1
  if [ -e "${PACKAGE_FILE}" ] || [ -e "${ENV_FILE}" ]; then
    teardown_status=1
  fi
  if [ -e "${PACKAGE_DIRECTORY}" ]; then
    rmdir -- "${PACKAGE_DIRECTORY}" 2>/dev/null || teardown_status=1
  fi
  source_cleanup || teardown_status=1
  if [ "${teardown_status}" -ne 0 ]; then
    printf 'Direct-source rehearsal cleanup was incomplete (project=%s).\n' "${PROJECT}" >&2
    if [ "${status}" -eq 0 ]; then
      exit 1
    fi
  fi
  exit "${status}"
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
trap 'exit 129' HUP

mkdir -p -- "${SOURCE_DIRECTORY}/library"
printf 'Direct-source primary bytes v1.\n' >"${SOURCE_DIRECTORY}/library/primary.pdf"
printf 'Direct-source secondary bytes v1.\n' >"${SOURCE_DIRECTORY}/library/secondary.pdf"
printf 'Direct-source race bytes v1.\n' >"${SOURCE_DIRECTORY}/library/race.pdf"
# The runner retains write access for atomic replacement between producer
# phases, while www-data sees the bind read-only and has no write bit here.
chmod 0755 -- "${SOURCE_DIRECTORY}" "${SOURCE_DIRECTORY}/library"
find "${SOURCE_DIRECTORY}" -type f -exec chmod 0444 {} +

cat >"${ENV_FILE}" <<EOF
FL_REHEARSAL_DB_NAME=${DB_NAME}
FL_REHEARSAL_DB_USER=${DB_USER}
FL_REHEARSAL_DB_PASSWORD=${DB_PASSWORD}
FL_REHEARSAL_DB_ROOT_PASSWORD=${DB_ROOT_PASSWORD}
FL_REHEARSAL_PLUGIN_ZIP=${PACKAGE_FILE}
FL_DIRECT_SOURCE_DIR=${SOURCE_DIRECTORY}
FL_DIRECT_SOURCE_FIXTURE=${SCRIPT_DIR}/direct-source-rehearsal.php
EOF

wp_cli() {
  compose run --rm --no-deps cli --allow-root "$@"
}

run_fixture() {
  local phase=$1
  printf 'Direct-source phase: %s\n' "${phase}"
  compose run --rm --no-deps -e "FL_DIRECT_SOURCE_PHASE=${phase}" producer "${FIXTURE_FILE}"
}

atomic_replace() {
  local target=$1
  local content=$2
  local temporary
  temporary="$(mktemp "${SOURCE_DIRECTORY}/.direct-source-replacement.XXXXXX")"
  printf '%s\n' "${content}" >"${temporary}"
  chmod 0444 -- "${temporary}"
  mv -f -- "${temporary}" "${SOURCE_DIRECTORY}/${target}"
}

printf '%s\n' 'Building the packaged direct-source rehearsal artifact.'
( cd -- "${PROJECT_ROOT}"; npm run build )
bash "${ARCHIVE_BUILDER}" "${PACKAGE_FILE}"
chmod 0755 -- "${PACKAGE_DIRECTORY}"
chmod 0444 -- "${PACKAGE_FILE}"

printf 'Starting disposable direct-source rehearsal (%s; %s).\n' "${PROJECT}" "${DATABASE}"
compose up --detach db wordpress >/dev/null
for attempt in $(seq 1 40); do
  if compose exec --no-TTY wordpress test -f /var/www/html/wp-config.php; then
    break
  fi
  if [ "${attempt}" -eq 40 ]; then
    compose logs --no-color db wordpress >&2 || true
    exit 1
  fi
  sleep 2
done

database_version=''
for attempt in $(seq 1 30); do
  # The variable references belong to the disposable database shell.
  # shellcheck disable=SC2016
  if database_version="$(compose exec --no-TTY db sh -eu -c 'MYSQL_PWD="$MYSQL_PASSWORD" "$1" --host=127.0.0.1 --batch --skip-column-names -u"$MYSQL_USER" "$MYSQL_DATABASE" -e "SELECT VERSION()"' sh "${DB_CLIENT}" 2>/dev/null)" && [ -n "${database_version}" ]; then
    break
  fi
  if [ "${attempt}" -eq 30 ]; then
    compose logs --no-color db >&2 || true
    exit 1
  fi
  sleep 1
done
case "${database_version}" in
  "${DB_VERSION_PREFIX}"*) ;;
  *)
    printf 'Unexpected direct-source rehearsal database: %s\n' "${database_version}" >&2
    exit 1
    ;;
esac

wp_cli core install --url='http://direct-source-rehearsal.invalid' --title='Free Library direct-source rehearsal' --admin_user='fl_direct_admin' --admin_password="${ADMIN_PASSWORD}" --admin_email='direct-source-rehearsal@example.invalid' --skip-email --quiet
wp_cli plugin install /fixtures/package/free-library.zip --activate
wp_cli free-library source-schema apply --yes >/dev/null
schema_verification="$(wp_cli free-library source-schema verify)"
grep -Eq '"verified"[[:space:]]*:[[:space:]]*true' <<<"${schema_verification}"

# Assert the actual service process and bind semantics before the PHP fixture.
# The substitutions are deliberately evaluated inside the Debian producer.
# shellcheck disable=SC2016
compose run --rm --no-deps --entrypoint sh producer -eu -c 'test "$(id -u)" = 33; test "$(id -g)" = 33; test ! -w /fixtures/direct-source; awk '\''$5 == "/fixtures/direct-source" { count = split($6, options, ","); for (slot = 1; slot <= count; slot++) if (options[slot] == "ro") found = 1 } END { exit found ? 0 : 1 }'\'' /proc/self/mountinfo; test -x /usr/bin/find; php -m | grep -Fx pdo_sqlite; php -m | grep -Fx sqlite3; test ! -x /usr/bin/sqlite3'

run_fixture seed
run_fixture replay
atomic_replace 'library/primary.pdf' 'Direct-source primary bytes v2 after atomic replacement.'
run_fixture byte-replacement
run_fixture observation-drift
run_fixture generation-drift
run_fixture identity-mismatch
run_fixture admission-drift
run_fixture disabled
rm -f -- "${SOURCE_DIRECTORY}/library/secondary.pdf"
run_fixture removal
run_fixture probe-race

printf 'Direct-source rehearsal passed (%s; packaged plugin; real proof, journal, composer, delivery, and read-only mount).\n' "${DATABASE}"
