#!/usr/bin/env bash
# Runs the require-only Linux/SQLite/GNU-find producer through a packaged plugin
# in an ephemeral Compose project. It is intentionally opt-in.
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
PRODUCER_COMPOSE_FILE="${SCRIPT_DIR}/producer-rehearsal.compose.yml"
readonly PRODUCER_COMPOSE_FILE
FIXTURE_FILE='/fixtures/integration/source-scan-producer-rehearsal.php'
readonly FIXTURE_FILE
FIND_FAILURE_FIXTURE="${PROJECT_ROOT}/tests/fixtures/integration/failing-find"
readonly FIND_FAILURE_FIXTURE
ARCHIVE_BUILDER="${PROJECT_ROOT}/scripts/build-release-archive.sh"
readonly ARCHIVE_BUILDER

command -v docker >/dev/null 2>&1 || { printf '%s\n' 'Producer rehearsal requires Docker with the Compose plugin.' >&2; exit 1; }
docker compose version >/dev/null 2>&1 || { printf '%s\n' 'Producer rehearsal requires the Docker Compose plugin.' >&2; exit 1; }

DATABASE="${FL_PRODUCER_REHEARSAL_DATABASE:-mysql8.0}"
case "${DATABASE}" in
  mysql8.0) DB_CLIENT='mysql'; DB_VERSION_PREFIX='8.0.45'; COMPOSE_DATABASE_FILE='' ;;
  mariadb10.11) DB_CLIENT='mariadb'; DB_VERSION_PREFIX='10.11.18-MariaDB'; COMPOSE_DATABASE_FILE="${MARIADB_COMPOSE_FILE}" ;;
  *) printf 'Unsupported producer rehearsal database: %s\n' "${DATABASE}" >&2; exit 2 ;;
esac
readonly DATABASE DB_CLIENT DB_VERSION_PREFIX COMPOSE_DATABASE_FILE

random_hex() {
  if command -v openssl >/dev/null 2>&1; then openssl rand -hex "$1"; else od -An -N "$1" -tx1 /dev/urandom | tr -d ' \n'; fi
}

PROJECT="${FL_PRODUCER_REHEARSAL_PROJECT:-flprod-$(random_hex 6)}"
case "${PROJECT}" in flprod-[a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9]) ;; *) printf 'Refusing unsafe Compose project name: %s\n' "${PROJECT}" >&2; exit 1 ;; esac
readonly PROJECT

umask 077
PACKAGE_DIRECTORY="$(mktemp -d "${TMPDIR:-/tmp}/free-library-producer-package.XXXXXX")"
PACKAGE_FILE="${PACKAGE_DIRECTORY}/free-library.zip"
SOURCE_DIRECTORY="$(mktemp -d "${TMPDIR:-/tmp}/free-library-producer-source.XXXXXX")"
ENV_FILE="$(mktemp "${TMPDIR:-/tmp}/free-library-producer-rehearsal.env.XXXXXX")"
readonly PACKAGE_DIRECTORY PACKAGE_FILE SOURCE_DIRECTORY ENV_FILE
DB_NAME="fl_producer_$(random_hex 4)"
DB_USER="fl_user_$(random_hex 3)"
DB_PASSWORD="$(random_hex 24)"
DB_ROOT_PASSWORD="$(random_hex 24)"
ADMIN_PASSWORD="$(random_hex 24)"
readonly DB_NAME DB_USER DB_PASSWORD DB_ROOT_PASSWORD ADMIN_PASSWORD

compose() {
  local args=(--project-name "${PROJECT}" --env-file "${ENV_FILE}" --profile producer --file "${BASE_COMPOSE_FILE}")
  if [ -n "${COMPOSE_DATABASE_FILE}" ]; then args+=(--file "${COMPOSE_DATABASE_FILE}"); fi
  args+=(--file "${PRODUCER_COMPOSE_FILE}")
  docker compose "${args[@]}" "$@"
}

compose_resources_exist() {
  local resources
  if ! resources="$(docker ps --all --quiet --filter "label=com.docker.compose.project=${PROJECT}")"; then
    return 0
  fi
  if [ -n "${resources}" ]; then
    return 0
  fi
  if ! resources="$(docker volume ls --quiet --filter "label=com.docker.compose.project=${PROJECT}")"; then
    return 0
  fi
  if [ -n "${resources}" ]; then
    return 0
  fi
  if ! resources="$(docker network ls --quiet --filter "label=com.docker.compose.project=${PROJECT}")"; then
    return 0
  fi
  [ -n "${resources}" ]
}

source_cleanup() {
  case "${SOURCE_DIRECTORY}" in
    "${TMPDIR:-/tmp}"/free-library-producer-source.*)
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
    printf 'Producer rehearsal cleanup was incomplete (project=%s).\n' "${PROJECT}" >&2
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

mkdir -p -- "${SOURCE_DIRECTORY}/books" "${SOURCE_DIRECTORY}/failure"
for number in $(seq 1 202); do : >"${SOURCE_DIRECTORY}/books/book-$(printf '%03d' "${number}")"; done
: >"${SOURCE_DIRECTORY}/books/name with spaces"
: >"${SOURCE_DIRECTORY}/books/--leading-dash"
binary_name=$'\200binary-name'
: >"${SOURCE_DIRECTORY}/books/${binary_name}"
: >"${SOURCE_DIRECTORY}/failure/one"
find "${SOURCE_DIRECTORY}" -type d -exec chmod 0555 {} +
find "${SOURCE_DIRECTORY}" -type f -exec chmod 0444 {} +

cat >"${ENV_FILE}" <<EOF
FL_REHEARSAL_DB_NAME=${DB_NAME}
FL_REHEARSAL_DB_USER=${DB_USER}
FL_REHEARSAL_DB_PASSWORD=${DB_PASSWORD}
FL_REHEARSAL_DB_ROOT_PASSWORD=${DB_ROOT_PASSWORD}
FL_REHEARSAL_PLUGIN_ZIP=${PACKAGE_FILE}
FL_PRODUCER_SOURCE_DIR=${SOURCE_DIRECTORY}
FL_PRODUCER_FIND_FIXTURE=${FIND_FAILURE_FIXTURE}
EOF

wp_cli() { compose run --rm --no-deps cli --allow-root "$@"; }

printf '%s\n' 'Building the packaged producer rehearsal artifact.'
( cd -- "${PROJECT_ROOT}"; npm run build )
bash "${ARCHIVE_BUILDER}" "${PACKAGE_FILE}"
chmod 0755 -- "${PACKAGE_DIRECTORY}"
chmod 0444 -- "${PACKAGE_FILE}"

printf 'Starting disposable producer rehearsal (%s; %s).\n' "${PROJECT}" "${DATABASE}"
compose up --detach db wordpress >/dev/null
for attempt in $(seq 1 40); do
  if compose exec --no-TTY wordpress test -f /var/www/html/wp-config.php; then break; fi
  if [ "${attempt}" -eq 40 ]; then compose logs --no-color db wordpress >&2 || true; exit 1; fi
  sleep 2
done

# The official images briefly expose an initialization server before their
# final listener is ready, so prove the selected runtime through a bounded
# retry rather than treating that handoff as a product failure.
database_version=''
for attempt in $(seq 1 30); do
  # The variable references belong to the disposable database shell.
  # shellcheck disable=SC2016
  if database_version="$(compose exec --no-TTY db sh -eu -c 'MYSQL_PWD="$MYSQL_PASSWORD" "$1" --host=127.0.0.1 --batch --skip-column-names -u"$MYSQL_USER" "$MYSQL_DATABASE" -e "SELECT VERSION()"' sh "${DB_CLIENT}" 2>/dev/null)" && [ -n "${database_version}" ]; then
    break
  fi
  if [ "${attempt}" -eq 30 ]; then compose logs --no-color db >&2 || true; exit 1; fi
  sleep 1
done
case "${database_version}" in "${DB_VERSION_PREFIX}"*) ;; *) printf 'Unexpected producer rehearsal database: %s\n' "${database_version}" >&2; exit 1 ;; esac

wp_cli core install --url='http://producer-rehearsal.invalid' --title='Free Library producer rehearsal' --admin_user='fl_producer_admin' --admin_password="${ADMIN_PASSWORD}" --admin_email='producer-rehearsal@example.invalid' --skip-email --quiet
wp_cli plugin install /fixtures/package/free-library.zip --activate
wp_cli free-library source-schema apply --yes >/dev/null
schema_verification="$(wp_cli free-library source-schema verify)"
grep -Eq '"verified"[[:space:]]*:[[:space:]]*true' <<<"${schema_verification}"

compose run --rm --no-deps private-init >/dev/null
# The substitutions are deliberately evaluated in the disposable producer shell.
# shellcheck disable=SC2016
compose run --rm --no-deps --entrypoint sh producer -eu -c 'test "$(id -u)" = 33; test "$(id -g)" = 33; test ! -w /fixtures/producer-source; test "$(stat -c %u:%a /var/lib/free-library-producer)" = 33:700; test -x /usr/bin/find; test "$(sha256sum /usr/bin/find | awk "{print \$1}")" = 91b75e72c495e68dd6aab198c2fd6c458fd51a2dc361045ee31f8e657417de26'
compose run --rm --no-deps producer "${FIXTURE_FILE}"
printf 'Producer rehearsal passed (%s; packaged plugin; non-root Debian producer).\n' "${DATABASE}"
