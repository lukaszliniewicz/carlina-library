#!/usr/bin/env bash
# Run the packaged source-retention database rehearsal. This is intentionally opt-in
# and is not part of the ordinary test suite.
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
RETENTION_COMPOSE_FILE="${SCRIPT_DIR}/source-retention-rehearsal.compose.yml"
readonly RETENTION_COMPOSE_FILE
SOURCE_RETENTION_FIXTURE="${SCRIPT_DIR}/source-retention-rehearsal.php"
readonly SOURCE_RETENTION_FIXTURE
FIXTURE_FILE='/fixtures/source-retention-rehearsal.php'
readonly FIXTURE_FILE
ARCHIVE_BUILDER="${PROJECT_ROOT}/scripts/build-release-archive.sh"
readonly ARCHIVE_BUILDER

command -v docker >/dev/null 2>&1 || {
  printf '%s\n' 'Source-retention rehearsal requires Docker with the Compose plugin.' >&2
  exit 1
}
docker compose version >/dev/null 2>&1 || {
  printf '%s\n' 'Source-retention rehearsal requires the Docker Compose plugin.' >&2
  exit 1
}
test -r "${SOURCE_RETENTION_FIXTURE}" || {
  printf '%s\n' 'Source-retention rehearsal fixture is unavailable.' >&2
  exit 1
}

DATABASE="${FL_SOURCE_RETENTION_REHEARSAL_DATABASE:-mysql8.0}"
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
    printf 'Unsupported source-retention rehearsal database: %s\n' "${DATABASE}" >&2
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

# This project name is deliberately never caller-overridable. The collision
# check below runs before any temporary file, trap, Compose, or resource work.
PROJECT="flretention-$(random_hex 6)"
readonly PROJECT
case "${PROJECT}" in
  flretention-[a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9])
    ;;
  *)
    printf 'Refusing unsafe Compose project name: %s\n' "${PROJECT}" >&2
    exit 1
    ;;
esac

# Return 0 when any exact project-labelled resource exists, 1 when all three
# queries prove absence, and 2 when Docker cannot prove one of those answers.
project_resources_exist() {
  local containers volumes networks
  if ! containers="$(docker ps --all --quiet --filter "label=com.docker.compose.project=${PROJECT}" 2>/dev/null)"; then
    return 2
  fi
  if ! volumes="$(docker volume ls --quiet --filter "label=com.docker.compose.project=${PROJECT}" 2>/dev/null)"; then
    return 2
  fi
  if ! networks="$(docker network ls --quiet --filter "label=com.docker.compose.project=${PROJECT}" 2>/dev/null)"; then
    return 2
  fi
  if [ -n "${containers}" ] || [ -n "${volumes}" ] || [ -n "${networks}" ]; then
    return 0
  fi
  return 1
}

resource_status=0
if project_resources_exist; then
  resource_status=0
else
  resource_status=$?
fi
case "${resource_status}" in
  0)
    printf 'Refusing colliding Compose project name: %s\n' "${PROJECT}" >&2
    exit 1
    ;;
  1)
    ;;
  *)
    printf 'Refusing unverifiable Compose project name: %s\n' "${PROJECT}" >&2
    exit 1
    ;;
esac

umask 077
TMP_BASE="${TMPDIR:-/tmp}"
readonly TMP_BASE
PACKAGE_DIRECTORY=''
PACKAGE_FILE=''
ENV_FILE=''
DB_NAME="fl_retention_$(random_hex 4)"
DB_USER="fl_retention_user_$(random_hex 3)"
DB_PASSWORD="$(random_hex 24)"
DB_ROOT_PASSWORD="$(random_hex 24)"
ADMIN_PASSWORD="$(random_hex 24)"
readonly DB_NAME DB_USER DB_PASSWORD DB_ROOT_PASSWORD ADMIN_PASSWORD

compose() {
  local args=(
    --project-name "${PROJECT}"
    --env-file "${ENV_FILE}"
    --profile retention
    --file "${BASE_COMPOSE_FILE}"
  )
  if [ -n "${COMPOSE_DATABASE_FILE}" ]; then
    args+=(--file "${COMPOSE_DATABASE_FILE}")
  fi
  args+=(--file "${RETENTION_COMPOSE_FILE}")
  docker compose "${args[@]}" "$@"
}

cleanup() {
  local status=$?
  local cleanup_status=0
  local compose_status=0
  local file_status=0
  local directory_status=0
  local attempt
  trap - EXIT INT TERM HUP

  if [ -n "${ENV_FILE:-}" ] && [ -f "${ENV_FILE}" ]; then
    for attempt in 1 2 3; do
      compose down --volumes --remove-orphans --rmi local >/dev/null 2>&1 || true
      if project_resources_exist; then
        continue
      else
        cleanup_status=$?
      fi
      if [ "${cleanup_status}" -eq 1 ]; then
        break
      fi
      compose_status=1
      break
    done
  fi

  if project_resources_exist; then
    compose_status=1
  else
    cleanup_status=$?
    if [ "${cleanup_status}" -ne 1 ]; then
      compose_status=1
    fi
  fi

  if [ -n "${PACKAGE_FILE:-}" ]; then
    rm -f -- "${PACKAGE_FILE}" || file_status=1
  fi
  if [ -n "${ENV_FILE:-}" ]; then
    rm -f -- "${ENV_FILE}" || file_status=1
  fi
  if [ -n "${PACKAGE_FILE:-}" ] && [ -e "${PACKAGE_FILE}" ]; then
    file_status=1
  fi
  if [ -n "${ENV_FILE:-}" ] && [ -e "${ENV_FILE}" ]; then
    file_status=1
  fi

  if [ -n "${PACKAGE_DIRECTORY:-}" ]; then
    rmdir -- "${PACKAGE_DIRECTORY}" || directory_status=1
  fi
  if [ -n "${PACKAGE_DIRECTORY:-}" ] && [ -e "${PACKAGE_DIRECTORY}" ]; then
    directory_status=1
  fi

  if [ "${compose_status}" -ne 0 ] || [ "${file_status}" -ne 0 ] || [ "${directory_status}" -ne 0 ]; then
    printf 'Source-retention rehearsal cleanup was incomplete (Compose=%d, temporary files=%d, package directory=%d, project=%s).\n' \
      "${compose_status}" "${file_status}" "${directory_status}" "${PROJECT}" >&2
    if [ "${status}" -eq 0 ]; then
      exit 1
    fi
  fi
  exit "${status}"
}

PACKAGE_DIRECTORY="$(mktemp -d "${TMP_BASE}/free-library-source-retention-package.XXXXXX")"
PACKAGE_FILE="${PACKAGE_DIRECTORY}/free-library.zip"
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
trap 'exit 129' HUP
ENV_FILE="$(mktemp "${TMP_BASE}/free-library-source-retention-rehearsal.env.XXXXXX")"
readonly PACKAGE_DIRECTORY PACKAGE_FILE ENV_FILE

cat >"${ENV_FILE}" <<EOF
FL_REHEARSAL_DB_NAME=${DB_NAME}
FL_REHEARSAL_DB_USER=${DB_USER}
FL_REHEARSAL_DB_PASSWORD=${DB_PASSWORD}
FL_REHEARSAL_DB_ROOT_PASSWORD=${DB_ROOT_PASSWORD}
FL_REHEARSAL_PLUGIN_ZIP=${PACKAGE_FILE}
FL_SOURCE_RETENTION_FIXTURE=${SOURCE_RETENTION_FIXTURE}
EOF

wp_cli() {
  compose run --rm --no-deps cli --allow-root "$@"
}

printf '%s\n' 'Building the packaged source-retention rehearsal artifact.'
( cd -- "${PROJECT_ROOT}"; npm run build )
bash "${ARCHIVE_BUILDER}" "${PACKAGE_FILE}"
chmod 0755 -- "${PACKAGE_DIRECTORY}"
chmod 0444 -- "${PACKAGE_FILE}"

printf 'Starting disposable source-retention rehearsal (%s; %s).\n' "${PROJECT}" "${DATABASE}"
compose up --detach db wordpress >/dev/null
for attempt in $(seq 1 40); do
  if compose exec --no-TTY wordpress test -f /var/www/html/wp-config.php; then
    break
  fi
  if [ "${attempt}" -eq 40 ]; then
    printf '%s\n' 'WordPress did not produce wp-config.php before the bounded readiness deadline.' >&2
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
    printf '%s\n' 'Database did not expose its version before the bounded readiness deadline.' >&2
    exit 1
  fi
  sleep 1
done
case "${database_version}" in
  "${DB_VERSION_PREFIX}"*)
    ;;
  *)
    printf 'Unexpected source-retention rehearsal database: %s\n' "${database_version}" >&2
    exit 1
    ;;
esac

wp_cli core install --url='http://source-retention-rehearsal.invalid' --title='Free Library source-retention rehearsal' --admin_user='fl_retention_admin' --admin_password="${ADMIN_PASSWORD}" --admin_email='source-retention-rehearsal@example.invalid' --skip-email --quiet
wp_cli plugin install /fixtures/package/free-library.zip --activate
wp_cli free-library source-schema apply --yes >/dev/null
schema_verification="$(wp_cli free-library source-schema verify)"
grep -Eq '"status"[[:space:]]*:[[:space:]]*"verified"' <<<"${schema_verification}"
grep -Eq '"verified"[[:space:]]*:[[:space:]]*true' <<<"${schema_verification}"
grep -Eq '"schema_version"[[:space:]]*:[[:space:]]*12' <<<"${schema_verification}"
grep -Eq '"schema_state"[[:space:]]*:[[:space:]]*"ready"' <<<"${schema_verification}"

# The substitutions are deliberately evaluated in the disposable non-root
# service. This checks both intended read-only mounts and the absence of every
# source/blob/private-storage path that this database-only rehearsal forbids.
# shellcheck disable=SC2016
compose run --rm --no-deps --entrypoint sh retention -eu -c 'test "$(id -u)" = 33; test "$(id -g)" = 33; test ! -w /var/www/html; test ! -w /fixtures/source-retention-rehearsal.php; grep -Eq "[[:space:]]/var/www/html[[:space:]]+ro[,[:space:]]" /proc/self/mountinfo; grep -Eq "[[:space:]]/fixtures/source-retention-rehearsal[.]php[[:space:]]+ro[,[:space:]]" /proc/self/mountinfo; for absent in /fixtures/direct-source /fixtures/producer-source /var/lib/free-library-reconciliation /var/lib/free-library-producer /var/lib/free-library-find /var/lib/free-library-retention; do test ! -e "${absent}"; done'
compose run --rm --no-deps retention "${FIXTURE_FILE}"

printf 'Source-retention rehearsal passed (%s; packaged plugin; real journals; database-only non-root fixture).\n' "${DATABASE}"
