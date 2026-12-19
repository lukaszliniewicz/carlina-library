#!/usr/bin/env bash
# Run the opt-in packaged managed-copy job rehearsal. The disposable project is
# deliberately generated here and is never accepted from the environment.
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
JOB_COMPOSE_FILE="${SCRIPT_DIR}/managed-copy-job-rehearsal.compose.yml"
readonly JOB_COMPOSE_FILE
FIXTURE_HOST_FILE="${SCRIPT_DIR}/managed-copy-job-rehearsal.php"
readonly FIXTURE_HOST_FILE
ARCHIVE_BUILDER="${PROJECT_ROOT}/scripts/build-release-archive.sh"
readonly ARCHIVE_BUILDER

command -v docker >/dev/null 2>&1 || {
  printf '%s\n' 'Managed-copy job rehearsal requires Docker with the Compose plugin.' >&2
  exit 1
}
docker compose version >/dev/null 2>&1 || {
  printf '%s\n' 'Managed-copy job rehearsal requires the Docker Compose plugin.' >&2
  exit 1
}
test -r "${FIXTURE_HOST_FILE}" || {
  printf '%s\n' 'Managed-copy job rehearsal fixture is unavailable.' >&2
  exit 1
}
test -x "${ARCHIVE_BUILDER}" || {
  printf '%s\n' 'The release archive builder is unavailable.' >&2
  exit 1
}

DATABASE="${FL_MANAGED_COPY_JOB_REHEARSAL_DATABASE:-mysql8.0}"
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
    printf 'Unsupported managed-copy job rehearsal database: %s\n' "${DATABASE}" >&2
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

# Keep this generated name fixed for this invocation. There is no environment
# escape hatch for a caller to select another Compose project.
PROJECT="flcopyjob-$(random_hex 6)"
readonly PROJECT
case "${PROJECT}" in
  flcopyjob-[a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9]) ;;
  *)
    printf 'Refusing unsafe Compose project name: %s\n' "${PROJECT}" >&2
    exit 1
    ;;
esac

# Query all three Compose resource classes before creating any temporary state
# or installing the teardown trap. Failed queries are unverifiable and fail
# closed rather than risking a collision with an operator-owned project.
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
  1) ;;
  *)
    printf 'Refusing unverifiable Compose project name: %s\n' "${PROJECT}" >&2
    exit 1
    ;;
esac

umask 077
TMP_BASE="${TMPDIR:-/tmp}"
readonly TMP_BASE
PACKAGE_DIRECTORY="$(mktemp -d "${TMP_BASE}/free-library-managed-copy-job-package.XXXXXX")"
PACKAGE_FILE="${PACKAGE_DIRECTORY}/free-library.zip"
SOURCE_DIRECTORY="$(mktemp -d "${TMP_BASE}/free-library-managed-copy-job-source.XXXXXX")"
ENV_FILE="$(mktemp "${TMP_BASE}/free-library-managed-copy-job-rehearsal.env.XXXXXX")"
readonly PACKAGE_DIRECTORY PACKAGE_FILE SOURCE_DIRECTORY ENV_FILE
DB_NAME="fl_job_$(random_hex 4)"
DB_USER="fl_job_user_$(random_hex 3)"
DB_PASSWORD="$(random_hex 24)"
DB_ROOT_PASSWORD="$(random_hex 24)"
ADMIN_PASSWORD="$(random_hex 24)"
readonly DB_NAME DB_USER DB_PASSWORD DB_ROOT_PASSWORD ADMIN_PASSWORD

compose() {
  local args=(--project-name "${PROJECT}" --env-file "${ENV_FILE}" --profile managed-copy-job --file "${BASE_COMPOSE_FILE}")
  if [ -n "${COMPOSE_DATABASE_FILE}" ]; then
    args+=(--file "${COMPOSE_DATABASE_FILE}")
  fi
  args+=(--file "${JOB_COMPOSE_FILE}")
  docker compose "${args[@]}" "$@"
}

cleanup() {
  local status=$?
  local cleanup_status=0
  local resources_status=0
  local attempt
  trap - EXIT INT TERM HUP

  for attempt in 1 2 3; do
    compose down --volumes --remove-orphans --rmi local >/dev/null 2>&1 || true
    if project_resources_exist; then
      resources_status=0
    else
      resources_status=$?
    fi
    [ "${resources_status}" -eq 1 ] && break
    sleep 1
  done
  if project_resources_exist; then
    cleanup_status=1
  else
    resources_status=$?
    [ "${resources_status}" -eq 1 ] || cleanup_status=1
  fi

  case "${ENV_FILE:-}" in
    "${TMP_BASE}"/free-library-managed-copy-job-rehearsal.env.*)
      rm -f -- "${ENV_FILE}" || cleanup_status=1
      [ ! -e "${ENV_FILE}" ] || cleanup_status=1
      ;;
    *) cleanup_status=1 ;;
  esac
  case "${PACKAGE_DIRECTORY:-}" in
    "${TMP_BASE}"/free-library-managed-copy-job-package.*)
      if [ -L "${PACKAGE_DIRECTORY}" ]; then
        cleanup_status=1
      elif [ -e "${PACKAGE_DIRECTORY}" ]; then
        chmod -R u+rwX -- "${PACKAGE_DIRECTORY}" || cleanup_status=1
        rm -rf -- "${PACKAGE_DIRECTORY}" || cleanup_status=1
      fi
      [ ! -e "${PACKAGE_DIRECTORY}" ] || cleanup_status=1
      ;;
    *) cleanup_status=1 ;;
  esac
  case "${SOURCE_DIRECTORY:-}" in
    "${TMP_BASE}"/free-library-managed-copy-job-source.*)
      if [ -L "${SOURCE_DIRECTORY}" ]; then
        cleanup_status=1
      elif [ -e "${SOURCE_DIRECTORY}" ]; then
        chmod -R u+rwX -- "${SOURCE_DIRECTORY}" || cleanup_status=1
        rm -rf -- "${SOURCE_DIRECTORY}" || cleanup_status=1
      fi
      [ ! -e "${SOURCE_DIRECTORY}" ] || cleanup_status=1
      ;;
    *) cleanup_status=1 ;;
  esac

  if [ "${cleanup_status}" -ne 0 ]; then
    printf 'Managed-copy job rehearsal cleanup was incomplete (project=%s).\n' "${PROJECT}" >&2
    [ "${status}" -eq 0 ] && exit 1
  fi
  exit "${status}"
}

trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
trap 'exit 129' HUP

mkdir -p -- "${SOURCE_DIRECTORY}/library"
printf 'P3-07d managed-copy job source bytes.\n' >"${SOURCE_DIRECTORY}/library/primary.pdf"
printf 'P3-07d managed-copy timeout bytes.\n' >"${SOURCE_DIRECTORY}/library/timeout.pdf"
printf 'P3-07d managed-copy source drift bytes.\n' >"${SOURCE_DIRECTORY}/library/drift.pdf"
printf 'P3-07d managed-copy policy denial bytes.\n' >"${SOURCE_DIRECTORY}/library/policy.pdf"
printf 'P3-07d managed-copy absent-configuration bytes.\n' >"${SOURCE_DIRECTORY}/library/absent.pdf"
printf 'P3-07d managed-copy malformed-configuration bytes.\n' >"${SOURCE_DIRECTORY}/library/malformed.pdf"
find "${SOURCE_DIRECTORY}" -type d -exec chmod 0555 {} +
find "${SOURCE_DIRECTORY}" -type f -exec chmod 0444 {} +

cat >"${ENV_FILE}" <<EOF
FL_REHEARSAL_DB_NAME=${DB_NAME}
FL_REHEARSAL_DB_USER=${DB_USER}
FL_REHEARSAL_DB_PASSWORD=${DB_PASSWORD}
FL_REHEARSAL_DB_ROOT_PASSWORD=${DB_ROOT_PASSWORD}
FL_REHEARSAL_PLUGIN_ZIP=${PACKAGE_FILE}
FL_PRODUCER_SOURCE_DIR=${SOURCE_DIRECTORY}
FL_MANAGED_COPY_JOB_FIXTURE=${FIXTURE_HOST_FILE}
EOF

wp_cli() {
  compose run --rm --no-deps cli --allow-root "$@"
}

printf '%s\n' 'Building the packaged managed-copy job rehearsal artifact.'
( cd -- "${PROJECT_ROOT}"; npm run build )
bash "${ARCHIVE_BUILDER}" "${PACKAGE_FILE}"
chmod 0755 -- "${PACKAGE_DIRECTORY}"
chmod 0444 -- "${PACKAGE_FILE}"

# Compose parsing occurs before any service or named-volume creation.
compose config --quiet
printf 'Starting disposable managed-copy job rehearsal (%s; %s).\n' "${PROJECT}" "${DATABASE}"
compose up --detach db wordpress >/dev/null

for attempt in 1 2 3 4 5 6 7 8 9 10 11 12 13 14 15 16 17 18 19 20 21 22 23 24 25 26 27 28 29 30 31 32 33 34 35 36 37 38 39 40; do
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
for attempt in 1 2 3 4 5 6 7 8 9 10 11 12 13 14 15 16 17 18 19 20 21 22 23 24 25 26 27 28 29 30; do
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
    printf 'Unexpected managed-copy job rehearsal database: %s\n' "${database_version}" >&2
    exit 1
    ;;
esac

wp_cli core install --url='http://managed-copy-job-rehearsal.invalid' --title='Free Library managed-copy job rehearsal' --admin_user='fl_job_admin' --admin_password="${ADMIN_PASSWORD}" --admin_email='managed-copy-job-rehearsal@example.invalid' --skip-email --quiet
# The production child inherits only LANG/LC_ALL. Materialize this disposable
# installation's database constants so the child cannot depend on Docker's
# ambient WORDPRESS_DB_* environment while bootstrapping WordPress.
wp_cli config set DB_HOST 'db:3306' --type=constant --quiet >/dev/null
wp_cli config set DB_NAME "${DB_NAME}" --type=constant --quiet >/dev/null
wp_cli config set DB_USER "${DB_USER}" --type=constant --quiet >/dev/null
wp_cli config set DB_PASSWORD "${DB_PASSWORD}" --type=constant --quiet >/dev/null
if wp_cli config get FREE_LIBRARY_MANAGED_COPY_CHILD_CONFIGURATION --type=constant --quiet >/dev/null 2>&1; then
  printf '%s\n' 'Managed-copy child configuration unexpectedly exists before negative scenarios.' >&2
  exit 1
fi
wp_cli plugin install /fixtures/package/free-library.zip --activate
wp_cli free-library source-schema apply --yes >/dev/null
schema_verification="$(wp_cli free-library source-schema verify)"
grep -Eq '"verified"[[:space:]]*:[[:space:]]*true' <<<"${schema_verification}"

compose run --rm --no-deps job-private-init >/dev/null

# Prove the pinned PHP, UID/GID, read-only trees, and private owner-only store
# from inside the exact fixture image before PHP loads the fixture.
# shellcheck disable=SC2016
compose run --rm --no-deps --entrypoint sh job-fixture -eu -c 'test "$(id -u)" = 33; test "$(id -g)" = 33; php -r "if (!preg_match(\"/^8[.]2[.]/\", PHP_VERSION)) exit(1); foreach (array(\"proc_open\",\"proc_get_status\",\"proc_terminate\",\"proc_close\",\"stream_set_blocking\",\"stream_select\",\"fread\",\"fwrite\",\"feof\",\"fclose\",\"hrtime\",\"usleep\",\"posix_geteuid\",\"posix_getegid\") as \$name) { if (!function_exists(\$name)) exit(1); }"; test ! -w /var/www/html; test ! -w /fixtures/producer-source; test ! -w /fixtures/managed-copy-job-rehearsal.php; test "$(stat -c %u:%a /var/lib/free-library-producer)" = 33:700; awk "\$5 == \"/var/www/html\" { count = split(\$6, options, \",\"); for (slot = 1; slot <= count; slot++) if (options[slot] == \"ro\") found = 1 } END { exit found ? 0 : 1 }" /proc/self/mountinfo; awk "\$5 == \"/fixtures/producer-source\" { count = split(\$6, options, \",\"); for (slot = 1; slot <= count; slot++) if (options[slot] == \"ro\") found = 1 } END { exit found ? 0 : 1 }" /proc/self/mountinfo; awk "\$5 == \"/var/lib/free-library-producer\" { count = split(\$6, options, \",\"); for (slot = 1; slot <= count; slot++) if (options[slot] == \"rw\") found = 1 } END { exit found ? 0 : 1 }" /proc/self/mountinfo'

printf '%s\n' 'Rehearsing absent packaged child configuration.'
compose run --rm --no-deps job-fixture /fixtures/managed-copy-job-rehearsal.php --missing-child-configuration

wp_cli config set FREE_LIBRARY_MANAGED_COPY_CHILD_CONFIGURATION "array( 'schema_version' => 1, 'mount_roots' => array( 'library' => '/fixtures/producer-source' ), 'blob_stores' => array( 'managed_copy' => array( 'store_id' => 'managed_copy', 'label' => 'Disposable managed-copy job store', 'private_root' => '/var/lib/free-library-producer', 'public_roots' => array( '/var/www/html' ), 'maximum_blob_bytes' => 1048576 ) ), 'unexpected' => true )" --raw --type=constant --quiet >/dev/null
printf '%s\n' 'Rehearsing malformed packaged child configuration.'
compose run --rm --no-deps job-fixture /fixtures/managed-copy-job-rehearsal.php --malformed-child-configuration

wp_cli config set FREE_LIBRARY_MANAGED_COPY_CHILD_CONFIGURATION "array( 'schema_version' => 1, 'mount_roots' => array( 'library' => '/fixtures/producer-source' ), 'blob_stores' => array( 'managed_copy' => array( 'store_id' => 'managed_copy', 'label' => 'Disposable managed-copy job store', 'private_root' => '/var/lib/free-library-producer', 'public_roots' => array( '/var/www/html' ), 'maximum_blob_bytes' => 1048576 ) ) )" --raw --type=constant --quiet >/dev/null
compose run --rm --no-deps job-fixture
printf '%s\n' 'Managed-copy job rehearsal passed (packaged child, durable executor, timeout/retry and replay).'
