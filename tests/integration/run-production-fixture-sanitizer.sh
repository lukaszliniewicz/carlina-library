#!/usr/bin/env bash
# Offline-only sanitizer for a local WordPress database dump. The imported
# database lives in an isolated, disposable Compose project with no ports.
set -Eeuo pipefail
IFS=$'\n\t'

SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
readonly SCRIPT_DIR
PROJECT_ROOT="$(cd -- "${SCRIPT_DIR}/../.." && pwd)"
readonly PROJECT_ROOT
ARCHIVE_BUILDER="${PROJECT_ROOT}/scripts/build-release-archive.sh"
readonly ARCHIVE_BUILDER
COMPOSE_FILE="${SCRIPT_DIR}/migration-rehearsal.compose.yml"
readonly COMPOSE_FILE
SANITIZER_FILE='/fixtures/migration/production-derived-fixture-sanitizer.php'
readonly SANITIZER_FILE
SEED_FILE='/fixtures/migration/production-derived-fixture-rehearsal.php'
readonly SEED_FILE

usage() {
  printf '%s\n' 'Usage:' >&2
  printf '%s\n' '  run-production-fixture-sanitizer.sh --synthetic' >&2
  printf '%s\n' '  FL_FIXTURE_I_UNDERSTAND_SOURCE_IS_SENSITIVE=YES run-production-fixture-sanitizer.sh --input LOCAL.sql --output NEW.sql' >&2
}

command -v docker >/dev/null 2>&1 || {
  printf '%s\n' 'Fixture sanitization requires Docker with the Compose plugin.' >&2
  exit 1
}
docker compose version >/dev/null 2>&1 || {
  printf '%s\n' 'Fixture sanitization requires the Docker Compose plugin.' >&2
  exit 1
}
DOCKER_CONTEXT="$(docker context show)"
readonly DOCKER_CONTEXT
DOCKER_ENDPOINT="$(docker context inspect "${DOCKER_CONTEXT}" --format '{{ (index .Endpoints "docker").Host }}')"
readonly DOCKER_ENDPOINT
case "${DOCKER_ENDPOINT}" in
  unix://* | npipe://*) ;;
  *)
    printf 'Refusing non-local Docker endpoint: %s\n' "${DOCKER_ENDPOINT}" >&2
    exit 1
    ;;
esac
command -v sha256sum >/dev/null 2>&1 || {
  printf '%s\n' 'Fixture sanitization requires sha256sum.' >&2
  exit 1
}

MODE=''
INPUT_FILE=''
OUTPUT_FILE=''
while [ "$#" -gt 0 ]; do
  case "$1" in
    --synthetic)
      [ -z "${MODE}" ] || { usage; exit 2; }
      MODE='synthetic'
      shift
      ;;
    --input)
      [ "$#" -ge 2 ] || { usage; exit 2; }
      INPUT_FILE=$2
      shift 2
      ;;
    --output)
      [ "$#" -ge 2 ] || { usage; exit 2; }
      OUTPUT_FILE=$2
      shift 2
      ;;
    *)
      usage
      exit 2
      ;;
  esac
done

if [ -z "${MODE}" ]; then
  if [ -n "${INPUT_FILE}" ] && [ -n "${OUTPUT_FILE}" ]; then
    MODE='input'
  else
    usage
    exit 2
  fi
elif [ -n "${INPUT_FILE}" ] || [ -n "${OUTPUT_FILE}" ]; then
  usage
  exit 2
fi

RETAINED_PACKAGE_PATH="${FL_MIGRATION_REHEARSAL_PACKAGE_PATH:-}"
RETAINED_PACKAGE_SHA256="${FL_MIGRATION_REHEARSAL_PACKAGE_SHA256:-}"
if [ -n "${RETAINED_PACKAGE_PATH}${RETAINED_PACKAGE_SHA256}" ]; then
  if [ -z "${RETAINED_PACKAGE_PATH}" ] || [[ ! "${RETAINED_PACKAGE_SHA256}" =~ ^[a-f0-9]{64}$ ]] \
    || [ ! -f "${RETAINED_PACKAGE_PATH}" ] || [ ! -r "${RETAINED_PACKAGE_PATH}" ] || [ -L "${RETAINED_PACKAGE_PATH}" ]; then
    printf '%s\n' 'Retained package requires a readable regular archive and its exact SHA-256.' >&2
    exit 2
  fi
fi
readonly RETAINED_PACKAGE_PATH RETAINED_PACKAGE_SHA256

random_hex() {
  if command -v openssl >/dev/null 2>&1; then
    openssl rand -hex "$1"
  else
    od -An -N "$1" -tx1 /dev/urandom | tr -d ' \n'
  fi
}

PROJECT="${FL_FIXTURE_PROJECT:-flfix-$(random_hex 6)}"
readonly PROJECT
case "${PROJECT}" in
  flfix-[a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9]) ;;
  *)
    printf 'Refusing unsafe Compose project name: %s\n' "${PROJECT}" >&2
    exit 1
    ;;
esac

TABLE_PREFIX="${FL_FIXTURE_TABLE_PREFIX:-wp_}"
readonly TABLE_PREFIX
if ! [[ "${TABLE_PREFIX}" =~ ^[A-Za-z][A-Za-z0-9_]{0,30}$ ]]; then
  printf 'Refusing unsafe WordPress table prefix: %s\n' "${TABLE_PREFIX}" >&2
  exit 1
fi

if [ "${MODE}" = 'input' ]; then
  if [ "${FL_FIXTURE_I_UNDERSTAND_SOURCE_IS_SENSITIVE:-}" != 'YES' ]; then
    printf '%s\n' 'Refusing a real input dump without FL_FIXTURE_I_UNDERSTAND_SOURCE_IS_SENSITIVE=YES.' >&2
    exit 1
  fi
  if [ ! -f "${INPUT_FILE}" ] || [ -L "${INPUT_FILE}" ] || [ ! -r "${INPUT_FILE}" ]; then
    printf '%s\n' 'Input must be a readable, regular, non-symlink local SQL file.' >&2
    exit 1
  fi
  if [ -e "${OUTPUT_FILE}" ] || [ -L "${OUTPUT_FILE}" ] || [ -e "${OUTPUT_FILE}.sha256" ] || [ -L "${OUTPUT_FILE}.sha256" ]; then
    printf '%s\n' 'Output or its checksum sidecar already exists; refusing to overwrite it.' >&2
    exit 1
  fi
  OUTPUT_PARENT="$(cd -- "$(dirname -- "${OUTPUT_FILE}")" && pwd)"
  OUTPUT_FILE="${OUTPUT_PARENT}/$(basename -- "${OUTPUT_FILE}")"
  INPUT_FILE="$(cd -- "$(dirname -- "${INPUT_FILE}")" && pwd)/$(basename -- "${INPUT_FILE}")"
  readonly INPUT_FILE OUTPUT_FILE
  if LC_ALL=C grep -Einm1 -- '^[[:space:]]*(CREATE|DROP)[[:space:]]+DATABASE|^[[:space:]]*USE[[:space:]]+|INTO[[:space:]]+(OUTFILE|DUMPFILE)|^[[:space:]]*LOAD[[:space:]]+DATA|^[[:space:]]*SOURCE[[:space:]]+|^[[:space:]]*SYSTEM[[:space:]]+|^[[:space:]]*\\!|[[:space:]]DEFINER[[:space:]]*=|^[[:space:]]*(CREATE[^;]*(USER|TRIGGER|EVENT|PROCEDURE|FUNCTION|VIEW)[[:space:]]|GRANT[[:space:]]|REVOKE[[:space:]]|SET[[:space:]]+GLOBAL|INSTALL[[:space:]]+PLUGIN|ALTER[[:space:]]+INSTANCE)' "${INPUT_FILE}" >&2; then
    printf '%s\n' 'Input contains a database/global/file directive; refusing import.' >&2
    exit 1
  fi
fi

umask 077
PACKAGE_DIRECTORY="$(mktemp -d "${TMPDIR:-/tmp}/free-library-fixture-package.XXXXXX")"
PACKAGE_FILE="${PACKAGE_DIRECTORY}/free-library.zip"
ENV_FILE="$(mktemp "${TMPDIR:-/tmp}/free-library-fixture-sanitizer.env.XXXXXX")"
SOURCE_DUMP="$(mktemp "${TMPDIR:-/tmp}/free-library-fixture-source.sql.XXXXXX")"
SANITIZED_DUMP="$(mktemp "${TMPDIR:-/tmp}/free-library-fixture-sanitized.sql.XXXXXX")"
SANITIZE_OUTPUT="$(mktemp "${TMPDIR:-/tmp}/free-library-fixture-sanitize.XXXXXX")"
VERIFY_OUTPUT="$(mktemp "${TMPDIR:-/tmp}/free-library-fixture-verify.XXXXXX")"
readonly PACKAGE_DIRECTORY PACKAGE_FILE ENV_FILE SOURCE_DUMP SANITIZED_DUMP SANITIZE_OUTPUT VERIFY_OUTPUT

DB_NAME="fl_fixture_$(random_hex 4)"
readonly DB_NAME
DB_USER="fl_user_$(random_hex 3)"
readonly DB_USER
DB_PASSWORD="$(random_hex 24)"
readonly DB_PASSWORD
DB_ROOT_PASSWORD="$(random_hex 24)"
readonly DB_ROOT_PASSWORD
ADMIN_PASSWORD="$(random_hex 24)"
readonly ADMIN_PASSWORD
SANITIZE_TOKEN="$(random_hex 32)"
readonly SANITIZE_TOKEN
INPUT_CHECKSUM=''
OUTPUT_PUBLISHED=0
PUBLISH_TEMP=''

cleanup() {
  local status=$?
  local teardown_status=0
  local file_cleanup_status=0
  trap - EXIT INT TERM HUP
  docker compose --project-name "${PROJECT}" --env-file "${ENV_FILE}" --file "${COMPOSE_FILE}" down --volumes --remove-orphans >/dev/null 2>&1 || teardown_status=$?
  rm -f -- "${PACKAGE_FILE}" "${ENV_FILE}" "${SOURCE_DUMP}" "${SANITIZED_DUMP}" "${SANITIZE_OUTPUT}" "${VERIFY_OUTPUT}" || file_cleanup_status=$?
  rmdir -- "${PACKAGE_DIRECTORY}" || file_cleanup_status=$?
  if [ -n "${PUBLISH_TEMP}" ]; then
    rm -f -- "${PUBLISH_TEMP}" || file_cleanup_status=$?
  fi

  if [ "${teardown_status}" -ne 0 ] || [ "${file_cleanup_status}" -ne 0 ]; then
    printf 'Fixture sanitizer cleanup was incomplete (Compose=%d, temporary files=%d, project=%s).\n' "${teardown_status}" "${file_cleanup_status}" "${PROJECT}" >&2
    if [ "${status}" -eq 0 ]; then
      exit 1
    fi
  fi
  if [ "${status}" -ne 0 ] && [ "${OUTPUT_PUBLISHED}" -eq 1 ]; then
    printf '%s\n' 'A sanitized output was published before a later cleanup failure; review it manually.' >&2
  fi
  exit "${status}"
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
trap 'exit 129' HUP

cat >"${ENV_FILE}" <<EOF
FL_REHEARSAL_DB_NAME=${DB_NAME}
FL_REHEARSAL_DB_USER=${DB_USER}
FL_REHEARSAL_DB_PASSWORD=${DB_PASSWORD}
FL_REHEARSAL_DB_ROOT_PASSWORD=${DB_ROOT_PASSWORD}
FL_REHEARSAL_TABLE_PREFIX=${TABLE_PREFIX}
FL_REHEARSAL_PLUGIN_ZIP=${PACKAGE_FILE}
EOF

compose() {
  docker compose --project-name "${PROJECT}" --env-file "${ENV_FILE}" --file "${COMPOSE_FILE}" "$@"
}

wp_cli() {
  compose run --rm --no-deps cli --allow-root "$@"
}

sanitizer_phase() {
  local phase=$1
  compose run --rm --no-deps \
    -e "FL_FIXTURE_PHASE=${phase}" \
    -e "FL_FIXTURE_EXPECTED_DB_NAME=${DB_NAME}" \
    -e "FL_FIXTURE_SANITIZE_TOKEN=${SANITIZE_TOKEN}" \
    cli --allow-root --skip-plugins --skip-themes eval-file "${SANITIZER_FILE}"
}

seed_phase() {
  local phase=$1
  compose run --rm --no-deps \
    -e "FL_FIXTURE_SEED_PHASE=${phase}" \
    -e "FL_FIXTURE_EXPECTED_DB_NAME=${DB_NAME}" \
    cli --allow-root eval-file "${SEED_FILE}"
}

assert_no_database_programs() {
  local count
  # Inspect the imported schema before the first WordPress write. Standard
  # dumps create triggers after their table data, so refusing them here also
  # keeps the one-run sentinel update from invoking imported database code.
  # shellcheck disable=SC2016
  count="$(compose exec --no-TTY db sh -eu -c 'MYSQL_PWD="$MYSQL_PASSWORD" mysql -N -B -u"$MYSQL_USER" "$MYSQL_DATABASE" -e "SELECT (SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE()) + (SELECT COUNT(*) FROM information_schema.EVENTS WHERE EVENT_SCHEMA = DATABASE()) + (SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE()) + (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = '\''VIEW'\'');"')"
  if [ "${count}" != '0' ]; then
    printf '%s\n' 'Imported SQL created a trigger, event, routine, or view; refusing the first WordPress write.' >&2
    exit 1
  fi
}

if [ -n "${RETAINED_PACKAGE_PATH}" ]; then
  retained_checksum="$(sha256sum -- "${RETAINED_PACKAGE_PATH}" | awk '{print $1}')"
  if [ "${retained_checksum}" != "${RETAINED_PACKAGE_SHA256}" ]; then
    printf '%s\n' 'Retained package checksum mismatch before staging; refusing rehearsal.' >&2
    exit 1
  fi
  cp -- "${RETAINED_PACKAGE_PATH}" "${PACKAGE_FILE}"
  staged_checksum="$(sha256sum -- "${PACKAGE_FILE}" | awk '{print $1}')"
  if [ "${staged_checksum}" != "${RETAINED_PACKAGE_SHA256}" ]; then
    printf '%s\n' 'Retained package checksum mismatch after staging; refusing rehearsal.' >&2
    exit 1
  fi
  unzip -tqq "${PACKAGE_FILE}"
else
  (
    cd -- "${PROJECT_ROOT}"
    npm run build
  )
  bash "${ARCHIVE_BUILDER}" "${PACKAGE_FILE}"
fi
# This mount holds public plugin code only. Dumps, credentials and outputs stay
# owner-readable; rootless container mapping requires traversal of this directory.
chmod 0755 -- "${PACKAGE_DIRECTORY}"
chmod 0444 -- "${PACKAGE_FILE}"
PACKAGE_CHECKSUM="$(sha256sum -- "${PACKAGE_FILE}" | awk '{print $1}')"
readonly PACKAGE_CHECKSUM
compose config --quiet
# PHP variables belong to the disposable container process.
# shellcheck disable=SC2016
mounted_checksum="$(compose run --rm --no-deps --entrypoint php cli -r '
  $archive = "/fixtures/package/free-library.zip";
  if (!is_file($archive) || !is_readable($archive)) { exit(1); }
  echo hash_file("sha256", $archive);
')"
if [ "${mounted_checksum}" != "${PACKAGE_CHECKSUM}" ]; then
  printf '%s\n' 'Mounted plugin archive checksum mismatch; refusing database setup.' >&2
  exit 1
fi

printf 'Starting disposable offline fixture sanitizer (%s; archive %s).\n' "${PROJECT}" "${PACKAGE_CHECKSUM}"
compose up --detach db wordpress >/dev/null

for attempt in $(seq 1 40); do
  if compose exec --no-TTY wordpress test -f /var/www/html/wp-config.php; then
    break
  fi
  if [ "${attempt}" -eq 40 ]; then
    printf '%s\n' 'WordPress did not become ready for fixture sanitization.' >&2
    compose logs --no-color db wordpress >&2 || true
    exit 1
  fi
  sleep 2
done

for attempt in $(seq 1 40); do
  # shellcheck disable=SC2016
  if compose exec --no-TTY db sh -eu -c 'MYSQL_PWD="$MYSQL_PASSWORD" mysql -u"$MYSQL_USER" "$MYSQL_DATABASE" -e "SELECT 1" >/dev/null 2>&1'; then
    break
  fi
  if [ "${attempt}" -eq 40 ]; then
    printf '%s\n' 'The disposable fixture database account did not become ready.' >&2
    compose logs --no-color db wordpress >&2 || true
    exit 1
  fi
  sleep 2
done

if [ "${MODE}" = 'synthetic' ]; then
  wp_cli core install \
    --url='http://private-source.example.test' \
    --title='Synthetic private source' \
    --admin_user='private_source_admin' \
    --admin_password="${ADMIN_PASSWORD}" \
    --admin_email='admin@private-source.example.test' \
    --skip-email \
    --quiet
  wp_cli plugin install /fixtures/package/free-library.zip --activate --quiet
  if compose run --rm --no-deps \
    -e 'FL_FIXTURE_SEED_PHASE=setup' \
    -e "FL_FIXTURE_EXPECTED_DB_NAME=${DB_NAME}-unowned" \
    cli --allow-root eval-file "${SEED_FILE}" >"${SANITIZE_OUTPUT}" 2>&1; then
    printf '%s\n' 'Synthetic seeding accepted the wrong disposable database identity.' >&2
    exit 1
  fi
  if ! grep -Fq 'Historical image marker fixture requires the exact WP-CLI disposable database and Compose host.' "${SANITIZE_OUTPUT}"; then
    printf '%s\n' 'Synthetic seed refusal did not reach its expected identity guard.' >&2
    exit 1
  fi
  # Prove the refusal preserved fresh canonical tables before historical setup.
  # shellcheck disable=SC2016
  wp_cli eval '
    global $wpdb;
    foreach (array("items", "authors") as $family) {
      $markers = Free_Library_Image_Marker_Schema::present_columns($family);
      $table = Free_Library_Database::instance()->get_table_name($family);
      $rows = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i", $table));
      if ($markers !== array() || $rows !== "0" || $wpdb->last_error !== "") {
        WP_CLI::error("Synthetic identity refusal changed the fresh canonical preimage.");
      }
    }
  '
  seed_phase setup
  seed_phase assert-source
  # The local application account owns only this disposable database.
  # shellcheck disable=SC2016
  compose exec --no-TTY db sh -eu -c 'MYSQL_PWD="$MYSQL_PASSWORD" exec mysqldump --single-transaction --no-tablespaces --skip-comments --skip-dump-date -u"$MYSQL_USER" "$MYSQL_DATABASE"' >"${SOURCE_DUMP}"
  test -s "${SOURCE_DUMP}" || {
    printf '%s\n' 'Synthetic source dump is empty.' >&2
    exit 1
  }
  INPUT_CHECKSUM="$(sha256sum "${SOURCE_DUMP}" | awk '{print $1}')"
  printf '%s  %s\n' "${INPUT_CHECKSUM}" "${SOURCE_DUMP}" | sha256sum --check --status || {
    printf '%s\n' 'Synthetic source checksum verification failed.' >&2
    exit 1
  }
  # Recreate only the exact validated disposable database so the synthetic lane
  # exercises the same empty-database import boundary as real-input mode. Root
  # exists only inside this throwaway DB container; import/export remain scoped
  # to the generated application account.
  # shellcheck disable=SC2016
  compose exec --no-TTY db sh -eu -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot -e "DROP DATABASE \`$MYSQL_DATABASE\`; CREATE DATABASE \`$MYSQL_DATABASE\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"'
  # shellcheck disable=SC2016
  compose exec --no-TTY db sh -eu -c 'MYSQL_PWD="$MYSQL_PASSWORD" exec mysql -u"$MYSQL_USER" "$MYSQL_DATABASE"' <"${SOURCE_DUMP}"
  printf '%s  %s\n' "${INPUT_CHECKSUM}" "${SOURCE_DUMP}" | sha256sum --check --status || {
    printf '%s\n' 'Synthetic source changed during its import rehearsal.' >&2
    exit 1
  }
  assert_no_database_programs
  seed_phase assert-source
else
  INPUT_CHECKSUM="$(sha256sum "${INPUT_FILE}" | awk '{print $1}')"
  printf '%s  %s\n' "${INPUT_CHECKSUM}" "${INPUT_FILE}" | sha256sum --check --status || {
    printf '%s\n' 'Input dump checksum verification failed before import.' >&2
    exit 1
  }
  # The runner reads only the caller-supplied local file and imports it through
  # the database-scoped disposable application account.
  # shellcheck disable=SC2016
  compose exec --no-TTY db sh -eu -c 'MYSQL_PWD="$MYSQL_PASSWORD" exec mysql -u"$MYSQL_USER" "$MYSQL_DATABASE"' <"${INPUT_FILE}"
  printf '%s  %s\n' "${INPUT_CHECKSUM}" "${INPUT_FILE}" | sha256sum --check --status || {
    printf '%s\n' 'Input dump changed during import; refusing sanitization.' >&2
    exit 1
  }
  assert_no_database_programs
  wp_cli core is-installed --skip-plugins --skip-themes >/dev/null || {
    printf '%s\n' 'Imported SQL is not a compatible single-site WordPress database.' >&2
    exit 1
  }
  # Install only reviewed local runtime code; imported activation stays disabled.
  wp_cli --skip-plugins --skip-themes plugin install /fixtures/package/free-library.zip --force --quiet
fi

wp_cli option update free_library_fixture_sanitizer_token "${SANITIZE_TOKEN}" --autoload=no --skip-plugins --skip-themes >/dev/null
if ! sanitizer_phase sanitize >"${SANITIZE_OUTPUT}" 2>&1; then
  printf '%s\n' 'Fixture sanitization failed. Output follows:' >&2
  sed -n '1,260p' "${SANITIZE_OUTPUT}" >&2
  exit 1
fi
if ! sanitizer_phase verify >"${VERIFY_OUTPUT}" 2>&1; then
  printf '%s\n' 'Independent fixture verification failed. Output follows:' >&2
  sed -n '1,260p' "${VERIFY_OUTPUT}" >&2
  exit 1
fi

# The local application account dumps only the exact disposable database.
# shellcheck disable=SC2016
compose exec --no-TTY db sh -eu -c 'MYSQL_PWD="$MYSQL_PASSWORD" exec mysqldump --single-transaction --no-tablespaces --skip-comments --skip-dump-date -u"$MYSQL_USER" "$MYSQL_DATABASE"' >"${SANITIZED_DUMP}"
test -s "${SANITIZED_DUMP}" || {
  printf '%s\n' 'Sanitized fixture dump is empty.' >&2
  exit 1
}

if [ "${MODE}" = 'synthetic' ]; then
  if LC_ALL=C grep -Eiq -- 'SYNTHETIC-PRIVATE-SOURCE-DO-NOT-RETAIN|private-source\.example\.test|synthetic-oauth-secret-must-disappear|private-refresh-token|/srv/private/' "${SANITIZED_DUMP}"; then
    printf '%s\n' 'Sanitized synthetic dump still contains a private sentinel.' >&2
    exit 1
  fi
  LC_ALL=C grep -Fq -- 'sanitized-production-derived-database' "${SANITIZED_DUMP}" || {
    printf '%s\n' 'Sanitized synthetic dump is missing its fixture manifest.' >&2
    exit 1
  }
  printf '%s\n' 'Synthetic offline fixture sanitizer rehearsal passed.'
else
  output_checksum="$(sha256sum "${SANITIZED_DUMP}" | awk '{print $1}')"
  PUBLISH_TEMP="$(mktemp "${OUTPUT_PARENT}/.free-library-sanitized.sql.XXXXXX")"
  install -m 600 -- "${SANITIZED_DUMP}" "${PUBLISH_TEMP}"
  printf '%s  %s\n' "${output_checksum}" "${PUBLISH_TEMP}" | sha256sum --check --status || {
    printf '%s\n' 'Sanitized output copy failed checksum verification.' >&2
    exit 1
  }
  if ! ln -- "${PUBLISH_TEMP}" "${OUTPUT_FILE}"; then
    printf '%s\n' 'Output appeared while sanitization was running; refusing to overwrite it.' >&2
    exit 1
  fi
  OUTPUT_PUBLISHED=1
  rm -f -- "${PUBLISH_TEMP}"
  PUBLISH_TEMP=''
  if ! ( set -o noclobber; printf '%s  %s\n' "${output_checksum}" "$(basename -- "${OUTPUT_FILE}")" >"${OUTPUT_FILE}.sha256" ); then
    printf '%s\n' 'Sanitized output is valid, but its checksum sidecar could not be created without overwriting another file.' >&2
    exit 1
  fi
  chmod 600 "${OUTPUT_FILE}.sha256"
  printf 'Sanitized fixture written to %s (SHA-256 %s). Review it before versioning or sharing; the runner never commits it.\n' "${OUTPUT_FILE}" "${output_checksum}"
fi
