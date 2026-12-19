#!/usr/bin/env bash
# Runs only against an ephemeral local Docker Compose project. This script is
# intentionally opt-in and is never included in npm test.
set -Eeuo pipefail
IFS=$'\n\t'

CLI_MODE="${FL_MIGRATION_REHEARSAL_CLI_MODE:-ephemeral}"
case "${CLI_MODE}" in
  ephemeral|reuse) ;;
  *)
    printf 'Invalid FL_MIGRATION_REHEARSAL_CLI_MODE; expected ephemeral or reuse.\n' >&2
    exit 2
    ;;
esac
CLI_REUSE_CONTAINER_ID=''
printf 'Migration rehearsal CLI mode: %s.\n' "${CLI_MODE}" >&2

SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
readonly SCRIPT_DIR
PROJECT_ROOT="$(cd -- "${SCRIPT_DIR}/../.." && pwd)"
readonly PROJECT_ROOT
COMPOSE_FILE="${SCRIPT_DIR}/migration-rehearsal.compose.yml"
readonly COMPOSE_FILE
COMPOSE_PHP85_FILE="${SCRIPT_DIR}/migration-rehearsal.php85.compose.yml"
readonly COMPOSE_PHP85_FILE
COMPOSE_MARIADB_FILE="${SCRIPT_DIR}/migration-rehearsal.mariadb.compose.yml"
readonly COMPOSE_MARIADB_FILE
COMPOSE_WP69_FILE="${SCRIPT_DIR}/migration-rehearsal.wp69.compose.yml"
readonly COMPOSE_WP69_FILE
COMPOSE_BROWSER_FILE="${SCRIPT_DIR}/migration-rehearsal.browser.compose.yml"
readonly COMPOSE_BROWSER_FILE
ISOLATED_NETWORK_COMPOSE_FILE="${SCRIPT_DIR}/isolated-network.compose.yml"
readonly ISOLATED_NETWORK_COMPOSE_FILE
FIXTURE_FILE="/fixtures/migration/historical-upgrade-rehearsal.php"
readonly FIXTURE_FILE
BARE_YOUTUBE_FIXTURE_FILE="/fixtures/migration/bare-youtube-upgrade.php"
readonly BARE_YOUTUBE_FIXTURE_FILE
SOURCE_REGISTRY_FIXTURE_FILE="/fixtures/migration/source-registry-rehearsal.php"
readonly SOURCE_REGISTRY_FIXTURE_FILE
SOURCE_SCAN_SPOOL_FIXTURE_FILE="/fixtures/migration/source-scan-spool-rehearsal.php"
readonly SOURCE_SCAN_SPOOL_FIXTURE_FILE
SOURCE_ANALYSIS_FIXTURE_FILE="/fixtures/migration/source-analysis-rehearsal.php"
readonly SOURCE_ANALYSIS_FIXTURE_FILE
SOURCE_IMPORT_REVIEW_JOURNAL_FIXTURE_FILE="/fixtures/migration/source-import-review-journal-rehearsal.php"
readonly SOURCE_IMPORT_REVIEW_JOURNAL_FIXTURE_FILE
SOURCE_IMPORT_APPLICATION_JOURNAL_FIXTURE_FILE="/fixtures/migration/source-import-application-journal-rehearsal.php"
readonly SOURCE_IMPORT_APPLICATION_JOURNAL_FIXTURE_FILE
DIRECT_SOURCE_IMPORT_APPLICATION_FIXTURE_FILE="/fixtures/migration/direct-source-import-application-rehearsal.php"
readonly DIRECT_SOURCE_IMPORT_APPLICATION_FIXTURE_FILE
DIRECT_SOURCE_DELIVERY_PROOF_FIXTURE_FILE="/fixtures/migration/direct-source-delivery-proof-rehearsal.php"
readonly DIRECT_SOURCE_DELIVERY_PROOF_FIXTURE_FILE
BROWSER_FIXTURE_FILE="/fixtures/browser/browser-smoke-fixture.php"
readonly BROWSER_FIXTURE_FILE
EDITOR_FIXTURE_FILE="/fixtures/browser/canonical-editor-fixture.php"
readonly EDITOR_FIXTURE_FILE
BROWSER_RUNNER="${SCRIPT_DIR}/run-browser-smoke.mjs"
readonly BROWSER_RUNNER
ARCHIVE_BUILDER="${PROJECT_ROOT}/scripts/build-release-archive.sh"
readonly ARCHIVE_BUILDER

validate_network_subnet() {
  FL_TEST_REQUESTED_SUBNET=$1 python3 -c '
import ipaddress
import os

raw = os.environ["FL_TEST_REQUESTED_SUBNET"]
try:
    network = ipaddress.ip_network(raw, strict=True)
except ValueError:
    raise SystemExit(1)

allowed = ipaddress.ip_network("198.18.0.0/15")
if network.version != 4 or network.prefixlen != 28 or str(network) != raw or not network.subnet_of(allowed):
    raise SystemExit(1)
print(network)
' 2>/dev/null
}

MIGRATION_NETWORK_SUBNET=''
if [ -n "${FL_MIGRATION_REHEARSAL_NETWORK_SUBNET:-}" ]; then
  if ! MIGRATION_NETWORK_SUBNET="$(validate_network_subnet "${FL_MIGRATION_REHEARSAL_NETWORK_SUBNET}")"; then
    printf '%s\n' 'NETWORK_SUBNET_BLOCKED: expected a canonical IPv4 /28 inside 198.18.0.0/15.' >&2
    exit 2
  fi
fi
unset FL_MIGRATION_REHEARSAL_NETWORK_SUBNET
readonly MIGRATION_NETWORK_SUBNET

command -v docker >/dev/null 2>&1 || {
  printf '%s\n' 'migration rehearsal requires Docker with the Compose plugin.' >&2
  exit 1
}
docker compose version >/dev/null 2>&1 || {
  printf '%s\n' 'migration rehearsal requires the Docker Compose plugin.' >&2
  exit 1
}

RUNTIME="${FL_MIGRATION_REHEARSAL_RUNTIME:-php8.2}"
case "${RUNTIME}" in
  php8.2)
    PHP_VERSION_PREFIX='8.2.'
    ;;
  php8.5)
    PHP_VERSION_PREFIX='8.5.'
    ;;
  *)
    printf 'Unsupported migration rehearsal runtime: %s\n' "${RUNTIME}" >&2
    exit 2
    ;;
esac
readonly RUNTIME PHP_VERSION_PREFIX

WORDPRESS_RUNTIME="${FL_MIGRATION_REHEARSAL_WORDPRESS:-wp7.1}"
case "${WORDPRESS_RUNTIME}" in
  wp7.1)
    WORDPRESS_VERSION='7.1.3'
    ;;
  wp6.9)
    WORDPRESS_VERSION='6.9.6'
    ;;
  *)
    printf 'Unsupported migration rehearsal WordPress runtime: %s\n' "${WORDPRESS_RUNTIME}" >&2
    exit 2
    ;;
esac
readonly WORDPRESS_RUNTIME WORDPRESS_VERSION

DATABASE="${FL_MIGRATION_REHEARSAL_DATABASE:-mysql8.0}"
case "${DATABASE}" in
  mysql8.0)
    DB_CLIENT='mysql'
    DB_DUMP_CLIENT='mysqldump'
    DB_VERSION_PREFIX='8.0.45'
    ;;
  mariadb10.11)
    DB_CLIENT='mariadb'
    DB_DUMP_CLIENT='mariadb-dump'
    DB_VERSION_PREFIX='10.11.18-MariaDB'
    ;;
  *)
    printf 'Unsupported migration rehearsal database: %s\n' "${DATABASE}" >&2
    exit 2
    ;;
esac
readonly DATABASE DB_CLIENT DB_DUMP_CLIENT DB_VERSION_PREFIX

BROWSER_RUNTIME="${FL_MIGRATION_REHEARSAL_BROWSER:-none}"
case "${BROWSER_RUNTIME}" in
  none|chromium) ;;
  *)
    printf 'Unsupported migration rehearsal browser: %s\n' "${BROWSER_RUNTIME}" >&2
    exit 2
    ;;
esac
readonly BROWSER_RUNTIME

# A focused editor candidate reuses the same package, historical bootstrap,
# current schema admission and guarded restore without unrelated fault matrices.
REHEARSAL_SCOPE="${FL_MIGRATION_REHEARSAL_SCOPE:-full}"
case "${REHEARSAL_SCOPE}" in
  full|editor-save|youtube-upgrade) ;;
  *)
    printf 'Unsupported migration rehearsal scope: %s\n' "${REHEARSAL_SCOPE}" >&2
    exit 2
    ;;
esac
if [ "${REHEARSAL_SCOPE}" = 'editor-save' ] && [ "${BROWSER_RUNTIME}" != 'chromium' ]; then
  printf '%s\n' 'The editor-save scope requires the packaged Chromium journey.' >&2
  exit 2
fi
readonly REHEARSAL_SCOPE

# An explicitly retained archive lets every row accept the same frozen artifact.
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

if [ "${BROWSER_RUNTIME}" = 'chromium' ]; then
  command -v node >/dev/null 2>&1 || {
    printf '%s\n' 'Chromium migration rehearsal requires Node.js.' >&2
    exit 1
  }
  command -v curl >/dev/null 2>&1 || {
    printf '%s\n' 'Chromium migration rehearsal requires curl.' >&2
    exit 1
  }
fi

COMPOSE_OVERRIDE_FILES=()
if [ "${RUNTIME}" = 'php8.5' ]; then
  COMPOSE_OVERRIDE_FILES+=("${COMPOSE_PHP85_FILE}")
fi
if [ "${DATABASE}" = 'mariadb10.11' ]; then
  COMPOSE_OVERRIDE_FILES+=("${COMPOSE_MARIADB_FILE}")
fi
if [ "${WORDPRESS_RUNTIME}" = 'wp6.9' ]; then
  COMPOSE_OVERRIDE_FILES+=("${COMPOSE_WP69_FILE}")
fi
if [ "${BROWSER_RUNTIME}" = 'chromium' ]; then
  COMPOSE_OVERRIDE_FILES+=("${COMPOSE_BROWSER_FILE}")
fi
if [ -n "${MIGRATION_NETWORK_SUBNET}" ]; then
  test -r "${ISOLATED_NETWORK_COMPOSE_FILE}" || {
    printf '%s\n' 'The isolated migration network Compose overlay is unavailable.' >&2
    exit 1
  }
  COMPOSE_OVERRIDE_FILES+=("${ISOLATED_NETWORK_COMPOSE_FILE}")
fi
readonly -a COMPOSE_OVERRIDE_FILES

random_hex() {
  if command -v openssl >/dev/null 2>&1; then
    openssl rand -hex "$1"
  else
    od -An -N "$1" -tx1 /dev/urandom | tr -d ' \n'
  fi
}

PROJECT="${FL_MIGRATION_REHEARSAL_PROJECT:-flmig-$(random_hex 6)}"
readonly PROJECT
case "${PROJECT}" in
  flmig-[a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9]) ;;
  *)
    printf 'Refusing unsafe Compose project name: %s\n' "${PROJECT}" >&2
    exit 1
    ;;
esac

umask 077
PACKAGE_DIRECTORY="$(mktemp -d "${TMPDIR:-/tmp}/free-library-migration-package.XXXXXX")"
PACKAGE_FILE="${PACKAGE_DIRECTORY}/free-library.zip"
ENV_FILE="$(mktemp "${TMPDIR:-/tmp}/free-library-migration-rehearsal.env.XXXXXX")"
BACKUP_FILE="$(mktemp "${TMPDIR:-/tmp}/free-library-migration-rehearsal.sql.XXXXXX")"
PREFLIGHT_OUTPUT="$(mktemp "${TMPDIR:-/tmp}/free-library-migration-preflight.XXXXXX")"
APPLY_OUTPUT="$(mktemp "${TMPDIR:-/tmp}/free-library-migration-apply.XXXXXX")"
VERIFY_OUTPUT="$(mktemp "${TMPDIR:-/tmp}/free-library-migration-verify.XXXXXX")"
READING_PREFLIGHT_OUTPUT="$(mktemp "${TMPDIR:-/tmp}/free-library-reading-preflight.XXXXXX")"
READING_APPLY_OUTPUT="$(mktemp "${TMPDIR:-/tmp}/free-library-reading-apply.XXXXXX")"
READING_VERIFY_OUTPUT="$(mktemp "${TMPDIR:-/tmp}/free-library-reading-verify.XXXXXX")"
SOURCE_PREFLIGHT_OUTPUT="$(mktemp "${TMPDIR:-/tmp}/free-library-source-preflight.XXXXXX")"
SOURCE_APPLY_CONFIRMATION_OUTPUT="$(mktemp "${TMPDIR:-/tmp}/free-library-source-apply-confirmation.XXXXXX")"
SOURCE_APPLY_OUTPUT="$(mktemp "${TMPDIR:-/tmp}/free-library-source-apply.XXXXXX")"
SOURCE_APPLY_REPEAT_OUTPUT="$(mktemp "${TMPDIR:-/tmp}/free-library-source-apply-repeat.XXXXXX")"
SOURCE_VERIFY_OUTPUT="$(mktemp "${TMPDIR:-/tmp}/free-library-source-verify.XXXXXX")"
SOURCE_UPGRADE_PREFLIGHT_OUTPUT="$(mktemp "${TMPDIR:-/tmp}/free-library-source-upgrade-preflight.XXXXXX")"

readonly PACKAGE_DIRECTORY PACKAGE_FILE ENV_FILE BACKUP_FILE PREFLIGHT_OUTPUT APPLY_OUTPUT VERIFY_OUTPUT READING_PREFLIGHT_OUTPUT READING_APPLY_OUTPUT READING_VERIFY_OUTPUT SOURCE_PREFLIGHT_OUTPUT SOURCE_APPLY_CONFIRMATION_OUTPUT SOURCE_APPLY_OUTPUT SOURCE_APPLY_REPEAT_OUTPUT SOURCE_VERIFY_OUTPUT SOURCE_UPGRADE_PREFLIGHT_OUTPUT
DB_NAME="fl_rehearsal_$(random_hex 4)"
readonly DB_NAME
DB_USER="fl_user_$(random_hex 3)"
readonly DB_USER
DB_PASSWORD="$(random_hex 24)"
readonly DB_PASSWORD
DB_ROOT_PASSWORD="$(random_hex 24)"
readonly DB_ROOT_PASSWORD
ADMIN_PASSWORD="$(random_hex 24)"
readonly ADMIN_PASSWORD

compose_resources_exist() {
  local resources
  resources="$(docker ps --all --quiet --filter "label=com.docker.compose.project=${PROJECT}")" || return 0
  [ -n "${resources}" ] && return 0
  resources="$(docker volume ls --quiet --filter "label=com.docker.compose.project=${PROJECT}")" || return 0
  [ -n "${resources}" ] && return 0
  resources="$(docker network ls --quiet --filter "label=com.docker.compose.project=${PROJECT}")" || return 0
  [ -n "${resources}" ] && return 0
  resources="$(docker image ls --quiet --filter "label=com.docker.compose.project=${PROJECT}")" || return 0
  [ -n "${resources}" ] && return 0
  resources="$(docker image ls --quiet "${PROJECT}-wordpress")" || return 0
  [ -n "${resources}" ]
}

compose() {
  local compose_args=(--project-name "${PROJECT}" --env-file "${ENV_FILE}" --file "${COMPOSE_FILE}")
  local compose_override_file
  for compose_override_file in "${COMPOSE_OVERRIDE_FILES[@]}"; do
    compose_args+=(--file "${compose_override_file}")
  done
  docker compose "${compose_args[@]}" "$@"
}

start_reusable_cli() {
  local container_id
  local container_metadata

  if ! container_id="$(compose run --detach --no-deps --entrypoint sh cli -c 'exec sleep 7200')"; then
    printf 'Could not start the reusable migration CLI container.\n' >&2
    exit 1
  fi
  if [[ ! "${container_id}" =~ ^[[:xdigit:]]{64}$ ]]; then
    printf 'Reusable migration CLI returned an invalid container ID.\n' >&2
    exit 1
  fi
  if ! container_metadata="$(docker inspect --type=container --format '{{ index .Config.Labels "com.docker.compose.project" }}|{{ index .Config.Labels "com.docker.compose.service" }}|{{ .State.Running }}' "${container_id}")"; then
    printf 'Could not verify the reusable migration CLI container.\n' >&2
    exit 1
  fi
  if [[ "${container_metadata}" != "${PROJECT}|cli|true" ]]; then
    printf 'Reusable migration CLI failed project, service, or running-state validation.\n' >&2
    exit 1
  fi

  CLI_REUSE_CONTAINER_ID="${container_id}"
}

cleanup() {
  local status=$?
  local teardown_status=0
  local file_cleanup_status=0
  local directory_cleanup_status=0
  local attempt
  trap - EXIT INT TERM HUP
  if [ -n "${CLI_REUSE_CONTAINER_ID}" ]; then
    docker rm -f -v "${CLI_REUSE_CONTAINER_ID}" >/dev/null 2>&1 || true
  fi
  for attempt in 1 2 3; do
    compose --profile cli down --volumes --remove-orphans --rmi local >/dev/null 2>&1 || true
    if ! compose_resources_exist; then
      break
    fi
  done
  if compose_resources_exist; then
    teardown_status=1
  fi
  rm -f -- "${PACKAGE_FILE}" "${ENV_FILE}" "${BACKUP_FILE}" "${PREFLIGHT_OUTPUT}" "${APPLY_OUTPUT}" "${VERIFY_OUTPUT}" "${READING_PREFLIGHT_OUTPUT}" "${READING_APPLY_OUTPUT}" "${READING_VERIFY_OUTPUT}" "${SOURCE_PREFLIGHT_OUTPUT}" "${SOURCE_APPLY_CONFIRMATION_OUTPUT}" "${SOURCE_APPLY_OUTPUT}" "${SOURCE_APPLY_REPEAT_OUTPUT}" "${SOURCE_VERIFY_OUTPUT}" "${SOURCE_UPGRADE_PREFLIGHT_OUTPUT}" || file_cleanup_status=$?
  rmdir -- "${PACKAGE_DIRECTORY}" || directory_cleanup_status=$?

  if [ "${teardown_status}" -ne 0 ] || [ "${file_cleanup_status}" -ne 0 ] || [ "${directory_cleanup_status}" -ne 0 ]; then
    printf 'Migration rehearsal cleanup was incomplete (Compose=%d, temporary files=%d, package directory=%d, project=%s).\n' "${teardown_status}" "${file_cleanup_status}" "${directory_cleanup_status}" "${PROJECT}" >&2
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

cat >"${ENV_FILE}" <<EOF
FL_REHEARSAL_DB_NAME=${DB_NAME}
FL_REHEARSAL_DB_USER=${DB_USER}
FL_REHEARSAL_DB_PASSWORD=${DB_PASSWORD}
FL_REHEARSAL_DB_ROOT_PASSWORD=${DB_ROOT_PASSWORD}
FL_REHEARSAL_PLUGIN_ZIP=${PACKAGE_FILE}
EOF
if [ -n "${MIGRATION_NETWORK_SUBNET}" ]; then
  printf 'FL_TEST_DEFAULT_SUBNET=%s\n' "${MIGRATION_NETWORK_SUBNET}" >>"${ENV_FILE}"
  export FL_TEST_DEFAULT_SUBNET="${MIGRATION_NETWORK_SUBNET}"
fi

wp_cli() {
  if [ "${CLI_MODE}" = 'reuse' ]; then
    docker exec "${CLI_REUSE_CONTAINER_ID}" wp --allow-root "$@"
  else
    compose run --rm --no-deps cli --allow-root "$@"
  fi
}

wait_for_browser_rest() {
  local phase=$1
  local attempt
  for attempt in $(seq 1 30); do
    if curl --fail --silent --show-error "${SITE_URL}/wp-json/" >/dev/null; then
      return
    fi
    if [ "${attempt}" -eq 30 ]; then
      printf 'The loopback WordPress REST index did not become ready (%s); Chromium was not started.\n' "${phase}" >&2
      compose logs --no-color wordpress >&2 || true
      exit 1
    fi
    sleep 1
  done
}

fixture_phase() {
  local phase=$1
  if [ "${CLI_MODE}" = 'reuse' ]; then
    docker exec -e "FL_REHEARSAL_PHASE=${phase}" "${CLI_REUSE_CONTAINER_ID}" wp --allow-root eval-file "${FIXTURE_FILE}"
  else
    compose run --rm --no-deps -e "FL_REHEARSAL_PHASE=${phase}" cli --allow-root eval-file "${FIXTURE_FILE}"
  fi
}

bare_youtube_phase() {
  if [ "${CLI_MODE}" = 'reuse' ]; then
    docker exec -e "FL_BARE_YOUTUBE_PHASE=$1" "${CLI_REUSE_CONTAINER_ID}" wp --allow-root eval-file "${BARE_YOUTUBE_FIXTURE_FILE}"
  else
    compose run --rm --no-deps -e "FL_BARE_YOUTUBE_PHASE=$1" cli --allow-root eval-file "${BARE_YOUTUBE_FIXTURE_FILE}"
  fi
}

youtube_upgrade_command() {
  wp_cli --user=fl_rehearsal_admin free-library youtube-conversion "$1" \
    --manifest=/private-youtube/review/selection.json \
    --manifest-sha256="${youtube_manifest_sha256}" --yes
}

rehearse_source_registry() {
  compose run --rm --no-deps cli --allow-root eval-file "${SOURCE_REGISTRY_FIXTURE_FILE}"
}

rehearse_source_scan_spool() {
  compose run --rm --no-deps cli --allow-root eval-file "${SOURCE_SCAN_SPOOL_FIXTURE_FILE}"
}

rehearse_source_analysis() {
  compose run --rm --no-deps cli --allow-root eval-file "${SOURCE_ANALYSIS_FIXTURE_FILE}"
}

rehearse_source_import_review_journal() {
  compose run --rm --no-deps cli --allow-root eval-file "${SOURCE_IMPORT_REVIEW_JOURNAL_FIXTURE_FILE}"
}

rehearse_source_import_application_journal() {
  compose run --rm --no-deps cli --allow-root eval-file "${SOURCE_IMPORT_APPLICATION_JOURNAL_FIXTURE_FILE}"
}

rehearse_direct_source_import_application() {
  compose run --rm --no-deps cli --allow-root eval-file "${DIRECT_SOURCE_IMPORT_APPLICATION_FIXTURE_FILE}"
}

rehearse_direct_source_delivery_proof() {
  compose run --rm --no-deps cli --allow-root eval-file "${DIRECT_SOURCE_DELIVERY_PROOF_FIXTURE_FILE}"
}

prepare_browser_fixture() {
  compose run --rm --no-deps cli --allow-root eval-file "${BROWSER_FIXTURE_FILE}"
  compose run --rm --no-deps cli --allow-root eval-file "${EDITOR_FIXTURE_FILE}"
  # The fixture explicitly creates/adopts its page after WordPress initialization.
  # Persist the real router rules in a new bootstrap before opening deep links.
  wp_cli rewrite flush --quiet

  # CLI preparation runs as root; browser writes use the image's web worker.
  # Provision only this disposable service's public and protected storage.
  compose exec --no-TTY wordpress chown -R 33:33 /var/www/html/wp-content/uploads
  compose exec --no-TTY wordpress install -d -m 0700 -o 33 -g 33 /var/www/free-library-private
  # These variables belong to PHP inside the disposable web container.
  # shellcheck disable=SC2016
  compose exec --no-TTY --user 33:33 wordpress php -r '
    require "/var/www/html/wp-load.php";
    if (33 !== posix_geteuid() || 33 !== posix_getegid()) {
        throw new RuntimeException("The disposable web storage identity is unexpected.");
    }
    $uploads = wp_upload_dir(null, false);
    foreach ([$uploads["basedir"], dirname(ABSPATH) . "/free-library-private"] as $root) {
        $probe = $root . "/.fl-web-write-probe-" . bin2hex(random_bytes(8));
        $handle = fopen($probe, "x");
        if (false === $handle) {
            throw new RuntimeException("The disposable web storage is not writable.");
        }
        $written = fwrite($handle, "probe");
        $closed = fclose($handle);
        $removed = unlink($probe);
        if (5 !== $written || !$closed || !$removed) {
            throw new RuntimeException("The disposable web storage write proof failed.");
        }
    }
    echo "Verified disposable public/protected storage as UID/GID 33:33.\n";
  '
}

verify_installed_package() {
  # The plugin variable belongs to the disposable container shell.
  # shellcheck disable=SC2016
  compose run --rm --no-deps --entrypoint sh cli -eu -c '
    plugin=/var/www/html/wp-content/plugins/free-library
    test -d "$plugin"
    test ! -L "$plugin"
    test -f "$plugin/free-library.php"
    test ! -e "$plugin/src"
    test ! -e "$plugin/graphify-out"
    test ! -e "$plugin/.env"
    test ! -e "$plugin/.env.local"
  '
  compose run --rm --no-deps --entrypoint php cli \
    /fixtures/verify-library-runtime.php \
    /var/www/html/wp-content/plugins/free-library
}

verify_mounted_package() {
  local mounted_checksum
  # PHP variables belong to the disposable container process.
  # shellcheck disable=SC2016
  mounted_checksum="$(compose run --rm --no-deps --entrypoint php cli -r '
    $archive = "/fixtures/package/free-library.zip";
    if (!is_file($archive) || !is_readable($archive)) {
        fwrite(STDERR, "The packaged plugin archive is not readable inside the disposable CLI container.\n");
        exit(1);
    }
    echo hash_file("sha256", $archive);
  ')"
  if [ "${mounted_checksum}" != "${PACKAGE_CHECKSUM}" ]; then
    printf 'Mounted plugin archive checksum mismatch (host=%s, container=%s).\n' "${PACKAGE_CHECKSUM}" "${mounted_checksum}" >&2
    exit 1
  fi
}

verify_php_runtime_pair() {
  local cli_version
  local wordpress_version
  cli_version="$(compose run --rm --no-deps --entrypoint php cli -r 'echo PHP_VERSION;')"
  # WordPress is loaded through the application image's PHP binary after the
  # packaged plugin has been activated in the shared disposable installation.
  # shellcheck disable=SC2016
  wordpress_version="$(compose exec --no-TTY wordpress php -r '
    require "/var/www/html/wp-load.php";
    if (!class_exists("Free_Library")) {
        fwrite(STDERR, "The packaged Free Library plugin did not bootstrap in the WordPress application image.\n");
        exit(1);
    }
    if (class_exists("Free_Library_YouTube_Conversion_CLI", false) || class_exists("Free_Library_Translation_Retirement_CLI", false)) {
        fwrite(STDERR, "The selected maintenance CLI leaked into normal application bootstrap.\n");
        exit(1);
    }
    echo PHP_VERSION;
  ')"
  case "${cli_version}" in
    "${PHP_VERSION_PREFIX}"*) ;;
    *)
      printf 'Unexpected WP-CLI PHP version for %s: %s\n' "${RUNTIME}" "${cli_version}" >&2
      exit 1
      ;;
  esac
  case "${wordpress_version}" in
    "${PHP_VERSION_PREFIX}"*) ;;
    *)
      printf 'Unexpected WordPress application PHP version for %s: %s\n' "${RUNTIME}" "${wordpress_version}" >&2
      exit 1
      ;;
  esac
  printf 'Verified %s runtime pair (WP-CLI %s; WordPress %s).\n' "${RUNTIME}" "${cli_version}" "${wordpress_version}"
}

verify_wordpress_runtime() {
  local wordpress_version
  # WordPress globals belong to the disposable application process.
  # shellcheck disable=SC2016
  wordpress_version="$(compose exec --no-TTY wordpress php -r '
    require "/var/www/html/wp-load.php";
    global $wp_version;
    echo $wp_version;
  ')"
  if [ "${wordpress_version}" != "${WORDPRESS_VERSION}" ]; then
    printf 'Unexpected WordPress version for %s: %s\n' "${WORDPRESS_RUNTIME}" "${wordpress_version}" >&2
    exit 1
  fi
  printf 'Verified %s WordPress runtime (%s).\n' "${WORDPRESS_RUNTIME}" "${wordpress_version}"
}

verify_database_runtime() {
  local database_version
  # The variable references are deliberately expanded inside the disposable DB container.
  # shellcheck disable=SC2016
  database_version="$(compose exec --no-TTY db sh -eu -c 'MYSQL_PWD="$MYSQL_PASSWORD" "$1" --batch --skip-column-names -u"$MYSQL_USER" "$MYSQL_DATABASE" -e "SELECT VERSION()"' sh "${DB_CLIENT}")"
  case "${database_version}" in
    "${DB_VERSION_PREFIX}"*) ;;
    *)
      printf 'Unexpected database version for %s: %s\n' "${DATABASE}" "${database_version}" >&2
      exit 1
      ;;
  esac
  printf 'Verified %s database runtime (%s).\n' "${DATABASE}" "${database_version}"
}

require_output() {
  local file=$1
  local expression=$2
  local label=$3
  if ! grep -Eq -- "${expression}" "${file}"; then
    printf 'Migration rehearsal failed: %s. Captured command output follows:\n' "${label}" >&2
    sed -n '1,240p' "${file}" >&2
    exit 1
  fi
}

require_command_failure() {
  local label=$1
  local output_file=$2
  shift 2
  if "$@" >"${output_file}" 2>&1; then
    printf 'Migration rehearsal failed: %s unexpectedly succeeded. Captured command output follows:\n' "${label}" >&2
    sed -n '1,240p' "${output_file}" >&2
    exit 1
  fi
}

rehearse_source_schema_repair_case() {
  local seed_phase=$1
  local assert_phase=$2
  local label=$3
  fixture_phase "${seed_phase}"
  fixture_phase "${assert_phase}"
  if ! wp_cli free-library source-schema preflight >"${SOURCE_UPGRADE_PREFLIGHT_OUTPUT}" 2>&1; then
    printf 'Seeded %s source-boundary preflight unexpectedly failed. Output follows:\n' "${label}" >&2
    sed -n '1,240p' "${SOURCE_UPGRADE_PREFLIGHT_OUTPUT}" >&2
    exit 1
  fi
  require_output "${SOURCE_UPGRADE_PREFLIGHT_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"repair_required"' "seeded ${label} source-boundary preflight did not remain repair_required"
  fixture_phase "${assert_phase}"
  require_command_failure "seeded ${label} source-boundary apply" "${SOURCE_APPLY_OUTPUT}" wp_cli free-library source-schema apply --yes
  require_output "${SOURCE_APPLY_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"repair_required"' "seeded ${label} source-boundary apply did not remain repair_required"
  fixture_phase "${assert_phase}"
}

rehearse_source_schema_upgrade_case() {
  local seed_phase=$1
  local assert_phase=$2
  local label=$3
  fixture_phase "${seed_phase}"
  if ! wp_cli free-library source-schema preflight >"${SOURCE_UPGRADE_PREFLIGHT_OUTPUT}" 2>&1; then
    printf 'Seeded %s source-boundary preflight unexpectedly failed. Output follows:\n' "${label}" >&2
    sed -n '1,240p' "${SOURCE_UPGRADE_PREFLIGHT_OUTPUT}" >&2
    exit 1
  fi
  require_output "${SOURCE_UPGRADE_PREFLIGHT_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"upgrade_available"' "seeded ${label} source-boundary preflight did not report upgrade_available"
  if ! wp_cli free-library source-schema apply --yes >"${SOURCE_APPLY_OUTPUT}" 2>&1; then
    printf 'Seeded %s source-boundary apply failed. Output follows:\n' "${label}" >&2
    sed -n '1,240p' "${SOURCE_APPLY_OUTPUT}" >&2
    exit 1
  fi
  require_output "${SOURCE_APPLY_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"applied"' "seeded ${label} source-boundary apply did not report applied"
  if ! wp_cli free-library source-schema verify >"${SOURCE_VERIFY_OUTPUT}" 2>&1; then
    printf 'Seeded %s source-boundary verify failed. Output follows:\n' "${label}" >&2
    sed -n '1,240p' "${SOURCE_VERIFY_OUTPUT}" >&2
    exit 1
  fi
  require_output "${SOURCE_VERIFY_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"verified"' "seeded ${label} source-boundary verify did not report verified"
  fixture_phase "${assert_phase}"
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
  printf '%s\n' 'Using the exact checksummed retained archive for the disposable rehearsal.'
else
  printf '%s\n' 'Building the disposable rehearsal from the shared release-archive contract.'
  (
    cd -- "${PROJECT_ROOT}"
    npm run build
  )
  bash "${ARCHIVE_BUILDER}" "${PACKAGE_FILE}"
fi
# The archive contains public plugin code, not rehearsal secrets. Rootless
# container UID mapping still needs host traversal/read permission for this
# one-purpose bind mount; every env/output/dump file remains protected by 077.
chmod 0755 -- "${PACKAGE_DIRECTORY}"
chmod 0444 -- "${PACKAGE_FILE}"
PACKAGE_CHECKSUM="$(sha256sum "${PACKAGE_FILE}" | awk '{print $1}')"
readonly PACKAGE_CHECKSUM

printf 'Starting disposable packaged-plugin migration rehearsal (%s; %s; %s; %s; browser=%s; archive %s).\n' "${PROJECT}" "${WORDPRESS_RUNTIME}" "${RUNTIME}" "${DATABASE}" "${BROWSER_RUNTIME}" "${PACKAGE_CHECKSUM}"
compose up --detach db wordpress >/dev/null

for attempt in $(seq 1 40); do
  if compose exec --no-TTY wordpress test -f /var/www/html/wp-config.php; then
    break
  fi
  if [ "${attempt}" -eq 40 ]; then
    printf '%s\n' 'WordPress did not become ready for the migration rehearsal.' >&2
    compose logs --no-color db wordpress >&2 || true
    exit 1
  fi
  sleep 2
done

# A healthy root connection can belong to the image's temporary initialization
# server. Require the final database daemon at PID 1 plus the exact disposable
# application credentials before asking WP-CLI to install WordPress.
for attempt in $(seq 1 40); do
  # The variable references are deliberately expanded inside the disposable DB container.
  # shellcheck disable=SC2016
  if compose exec --no-TTY db sh -eu -c '
    case "$(cat /proc/1/comm)" in
      mysqld|mariadbd) ;;
      *) exit 1 ;;
    esac
    MYSQL_PWD="$MYSQL_PASSWORD" "$1" -u"$MYSQL_USER" "$MYSQL_DATABASE" -e "SELECT 1" >/dev/null 2>&1
  ' sh "${DB_CLIENT}"; then
    break
  fi
  if [ "${attempt}" -eq 40 ]; then
    printf '%s\n' 'The disposable WordPress database account did not become ready.' >&2
    compose logs --no-color db wordpress >&2 || true
    exit 1
  fi
  sleep 2
done

verify_database_runtime

SITE_URL='http://migration-rehearsal.invalid'
if [ "${BROWSER_RUNTIME}" = 'chromium' ]; then
  wordpress_binding="$(compose port wordpress 80)"
  if [[ ! "${wordpress_binding}" =~ ^127\.0\.0\.1:[0-9]+$ ]]; then
    printf 'Unexpected disposable WordPress browser binding: %s\n' "${wordpress_binding}" >&2
    exit 1
  fi
  SITE_URL="http://${wordpress_binding}"
fi
readonly SITE_URL

if [ "${CLI_MODE}" = 'reuse' ]; then
  start_reusable_cli
fi

wp_cli core install \
  --url="${SITE_URL}" \
  --title='Free Library migration rehearsal' \
  --admin_user='fl_rehearsal_admin' \
  --admin_password="${ADMIN_PASSWORD}" \
  --admin_email='migration-rehearsal@example.invalid' \
  --skip-email \
  --quiet
if [ "${BROWSER_RUNTIME}" = 'chromium' ]; then
  wp_cli rewrite structure '/%postname%/' --hard --quiet
  wait_for_browser_rest core-bootstrap
fi
verify_mounted_package
wp_cli plugin install /fixtures/package/free-library.zip --activate
verify_installed_package
verify_php_runtime_pair
verify_wordpress_runtime
# The deploy scripts run this after each swap; on a real site every preloaded
# read must already be cached so a signed-out first view never computes them.
if ! warm_output="$(wp_cli free-library warm-public-reads 2>&1)"; then
  printf 'warm-public-reads failed. Output follows:\n%s\n' "${warm_output}" >&2
  exit 1
fi
printf '%s\n' "${warm_output}"
case "${warm_output}" in
  *'Not cached'*)
    printf '%s\n' 'warm-public-reads left a preloaded catalogue read uncached.' >&2
    exit 1
    ;;
  *'catalogue reads cached'*) ;;
  *)
    printf 'warm-public-reads reported no cached reads: %s\n' "${warm_output}" >&2
    exit 1
    ;;
esac
fixture_phase assert-source-schema-absent

fixture_phase setup
bare_youtube_phase setup
fixture_phase assert-pre-upgrade
wp_cli eval 'Free_Library::instance()->upgrade_check();'
fixture_phase assert-pre-upgrade
bare_youtube_phase assert-legacy
fixture_phase assert-source-schema-absent

if ! wp_cli free-library localization-migration preflight >"${PREFLIGHT_OUTPUT}" 2>&1; then
  printf '%s\n' 'Localization preflight unexpectedly failed. Output follows:' >&2
  sed -n '1,240p' "${PREFLIGHT_OUTPUT}" >&2
  exit 1
fi
require_output "${PREFLIGHT_OUTPUT}" '"mode"[[:space:]]*:[[:space:]]*"preflight"' 'preflight did not emit a preflight report'
require_output "${PREFLIGHT_OUTPUT}" 'additive 1\.7 media schema is pending' 'preflight did not report the intentionally removed additive schema'

# The variable references are deliberately expanded inside the disposable DB container.
# shellcheck disable=SC2016
compose exec --no-TTY db sh -eu -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec "$1" --single-transaction --routines --events --triggers -uroot "$MYSQL_DATABASE"' sh "${DB_DUMP_CLIENT}" >"${BACKUP_FILE}"
test -s "${BACKUP_FILE}" || {
  printf '%s\n' 'Migration rehearsal backup is empty.' >&2
  exit 1
}
backup_checksum="$(sha256sum "${BACKUP_FILE}" | awk '{print $1}')"
printf '%s  %s\n' "${backup_checksum}" "${BACKUP_FILE}" | sha256sum --check --status || {
  printf '%s\n' 'Migration rehearsal backup checksum verification failed.' >&2
  exit 1
}

if ! wp_cli free-library localization-migration apply --yes >"${APPLY_OUTPUT}" 2>&1; then
  printf '%s\n' 'Localization apply failed. Output follows:' >&2
  sed -n '1,240p' "${APPLY_OUTPUT}" >&2
  exit 1
fi
require_output "${APPLY_OUTPUT}" '"mode"[[:space:]]*:[[:space:]]*"apply"' 'apply did not emit an apply report'
require_output "${APPLY_OUTPUT}" 'Free Library localization/media migration apply completed' 'apply did not complete cleanly'
fixture_phase assert-translation-import
bare_youtube_phase assert-legacy
require_command_failure 'unresolved YouTube verify' "${VERIFY_OUTPUT}" wp_cli free-library localization-migration verify
require_output "${VERIFY_OUTPUT}" '"verified"[[:space:]]*:[[:space:]]*false' 'unreviewed YouTube debt promoted readiness'
bare_youtube_phase prepare-plan
# The PHP variables are deliberately expanded by WP-CLI, not by this shell.
# shellcheck disable=SC2016
youtube_item_ids="$(wp_cli eval '$s = get_option("free_library_rehearsal_bare_youtube"); echo implode(",", [$s["bare_id"], (int) $s["main_version"]["item_id"]]);')"
[[ "${youtube_item_ids}" =~ ^[1-9][0-9]*,[1-9][0-9]*$ ]] || { printf '%s\n' 'Malformed synthetic selection.' >&2; exit 1; }
wp_cli --user=fl_rehearsal_admin free-library youtube-conversion-plan \
  --item-ids="${youtube_item_ids}" --manifest=/private-youtube/review/selection.json >"${APPLY_OUTPUT}" 2>&1
bare_youtube_phase assert-plan
youtube_manifest_sha256="$(wp_cli eval 'echo hash_file("sha256", "/private-youtube/review/selection.json");')"
[[ "${youtube_manifest_sha256}" =~ ^[a-f0-9]{64}$ ]] || { printf '%s\n' 'Malformed synthetic manifest digest.' >&2; exit 1; }
readonly youtube_manifest_sha256
require_command_failure 'YouTube apply without principal' "${VERIFY_OUTPUT}" wp_cli free-library youtube-conversion apply \
  --manifest=/private-youtube/review/selection.json --manifest-sha256="${youtube_manifest_sha256}" --yes
bare_youtube_phase assert-reviewed-preimage
require_command_failure 'YouTube apply without confirmation' "${VERIFY_OUTPUT}" wp_cli --user=fl_rehearsal_admin free-library youtube-conversion apply \
  --manifest=/private-youtube/review/selection.json --manifest-sha256="${youtube_manifest_sha256}"
bare_youtube_phase assert-reviewed-preimage
youtube_upgrade_command apply >"${APPLY_OUTPUT}" 2>&1
require_output "${APPLY_OUTPUT}" '"outcome"[[:space:]]*:[[:space:]]*"completed"' 'selected YouTube apply did not complete'
bare_youtube_phase capture-converted

if ! wp_cli free-library localization-migration verify >"${VERIFY_OUTPUT}" 2>&1; then
  printf '%s\n' 'Localization verify failed. Output follows:' >&2
  sed -n '1,240p' "${VERIFY_OUTPUT}" >&2
  exit 1
fi
require_output "${VERIFY_OUTPUT}" '"verified"[[:space:]]*:[[:space:]]*true' 'verify did not report a clean result'

# The supported historical import preserves relational preimages until the
# separately reviewed, canonical-only retirement has verified its postimage.
if ! wp_cli --user=fl_rehearsal_admin free-library translation-retirement plan \
  --manifest=/private-youtube/review/translations.json >"${APPLY_OUTPUT}" 2>&1; then
  printf '%s\n' 'Historical translation retirement plan failed. Output follows:' >&2
  sed -n '1,240p' "${APPLY_OUTPUT}" >&2
  exit 1
fi
translation_manifest_sha256="$(wp_cli eval 'echo hash_file("sha256", "/private-youtube/review/translations.json");')"
[[ "${translation_manifest_sha256}" =~ ^[a-f0-9]{64}$ ]] || { printf '%s\n' 'Malformed synthetic translation manifest digest.' >&2; exit 1; }
readonly translation_manifest_sha256
if ! wp_cli --user=fl_rehearsal_admin free-library translation-retirement apply \
  --manifest=/private-youtube/review/translations.json --manifest-sha256="${translation_manifest_sha256}" --yes >"${APPLY_OUTPUT}" 2>&1; then
  printf '%s\n' 'Historical translation retirement apply failed. Output follows:' >&2
  sed -n '1,240p' "${APPLY_OUTPUT}" >&2
  exit 1
fi
require_output "${APPLY_OUTPUT}" '"outcome"[[:space:]]*:[[:space:]]*"completed"' 'historical translation retirement did not complete'
if ! wp_cli --user=fl_rehearsal_admin free-library translation-retirement verify \
  --manifest=/private-youtube/review/translations.json --manifest-sha256="${translation_manifest_sha256}" >"${VERIFY_OUTPUT}" 2>&1; then
  printf '%s\n' 'Historical translation retirement verify failed. Output follows:' >&2
  sed -n '1,240p' "${VERIFY_OUTPUT}" >&2
  exit 1
fi
require_output "${VERIFY_OUTPUT}" '"outcome"[[:space:]]*:[[:space:]]*"completed"' 'historical translation retirement did not verify'
fixture_phase contract-translations
fixture_phase assert-translation-retired

# Normalization must not rewrite the selected conversion; replay its receipt too.
require_command_failure 'retired current-version localization apply' "${APPLY_OUTPUT}" wp_cli free-library localization-migration apply --yes
require_output "${APPLY_OUTPUT}" 'Historical localization/media apply is retired for Free Library 1[.]7[.]0 or later[.] Use scoped maintenance commands for any remaining work[.]' 'current-version localization apply did not report the retirement guard'
wp_cli free-library localization-migration verify >"${VERIFY_OUTPUT}" 2>&1
require_output "${VERIFY_OUTPUT}" '"verified"[[:space:]]*:[[:space:]]*true' 'post-retirement localization verify did not report a clean result'
bare_youtube_phase assert-replayed
youtube_upgrade_command apply >"${APPLY_OUTPUT}" 2>&1
require_output "${APPLY_OUTPUT}" '"replay"[[:space:]]*:[[:space:]]*true' 'selected YouTube apply did not replay'
bare_youtube_phase assert-replayed
youtube_upgrade_command restore >"${APPLY_OUTPUT}" 2>&1
require_output "${APPLY_OUTPUT}" '"outcome"[[:space:]]*:[[:space:]]*"completed"' 'selected YouTube inverse did not complete'
bare_youtube_phase capture-restored
youtube_upgrade_command restore >"${APPLY_OUTPUT}" 2>&1
require_output "${APPLY_OUTPUT}" '"replay"[[:space:]]*:[[:space:]]*true' 'selected YouTube inverse did not replay'
bare_youtube_phase assert-inverse-replayed
require_command_failure 'restored YouTube verify' "${VERIFY_OUTPUT}" wp_cli free-library localization-migration verify
require_output "${VERIFY_OUTPUT}" '"verified"[[:space:]]*:[[:space:]]*false' 'restored bare identity passed readiness'
bare_youtube_phase assert-inverse-replayed
# The rest of the packaged matrix needs clean readiness. Use a new reviewed
# request after the monotonic inverse, never replay the stale original apply.
bare_youtube_phase prepare-reapply
wp_cli --user=fl_rehearsal_admin free-library youtube-conversion-plan \
  --item-ids="${youtube_item_ids}" --manifest=/private-youtube/review/reapply.json >"${APPLY_OUTPUT}" 2>&1
youtube_reapply_sha256="$(wp_cli eval 'echo hash_file("sha256", "/private-youtube/review/reapply.json");')"
[[ "${youtube_reapply_sha256}" =~ ^[a-f0-9]{64}$ ]] || { printf '%s\n' 'Malformed synthetic reapply digest.' >&2; exit 1; }
wp_cli --user=fl_rehearsal_admin free-library youtube-conversion apply \
  --manifest=/private-youtube/review/reapply.json --manifest-sha256="${youtube_reapply_sha256}" --yes >"${APPLY_OUTPUT}" 2>&1
require_output "${APPLY_OUTPUT}" '"outcome"[[:space:]]*:[[:space:]]*"completed"' 'reviewed reapply did not complete'
bare_youtube_phase capture-reapplied
wp_cli free-library localization-migration verify >"${VERIFY_OUTPUT}" 2>&1
require_output "${VERIFY_OUTPUT}" '"verified"[[:space:]]*:[[:space:]]*true' 'reapplied identity did not verify'

if ! wp_cli free-library reading-workspace-migration preflight >"${READING_PREFLIGHT_OUTPUT}" 2>&1; then
  printf '%s\n' 'Reading workspace preflight unexpectedly failed. Output follows:' >&2
  sed -n '1,240p' "${READING_PREFLIGHT_OUTPUT}" >&2
  exit 1
fi
require_output "${READING_PREFLIGHT_OUTPUT}" '"migration_required"[[:space:]]*:[[:space:]]*true' 'reading preflight did not report the legacy sort-key backfill'
require_output "${READING_PREFLIGHT_OUTPUT}" '"derivable"[[:space:]]*:[[:space:]]*1' 'reading preflight did not classify the synthetic locator'

if ! wp_cli free-library reading-workspace-migration apply --yes >"${READING_APPLY_OUTPUT}" 2>&1; then
  printf '%s\n' 'Reading workspace apply failed. Output follows:' >&2
  sed -n '1,240p' "${READING_APPLY_OUTPUT}" >&2
  exit 1
fi
require_output "${READING_APPLY_OUTPUT}" '"updated"[[:space:]]*:[[:space:]]*1' 'reading apply did not backfill the synthetic locator'

if ! wp_cli free-library reading-workspace-migration verify >"${READING_VERIFY_OUTPUT}" 2>&1; then
  printf '%s\n' 'Reading workspace verify failed. Output follows:' >&2
  sed -n '1,240p' "${READING_VERIFY_OUTPUT}" >&2
  exit 1
fi
require_output "${READING_VERIFY_OUTPUT}" '"verified"[[:space:]]*:[[:space:]]*true' 'reading verify did not report a clean result'

# Source-boundary schema maintenance is deliberately exercised after the
# checked backup and the existing legacy migrations. Preflight and an
# unconfirmed apply must remain entirely inert before the explicit apply.
if ! wp_cli free-library source-schema preflight >"${SOURCE_PREFLIGHT_OUTPUT}" 2>&1; then
  printf '%s\n' 'Source-boundary preflight unexpectedly failed. Output follows:' >&2
  sed -n '1,240p' "${SOURCE_PREFLIGHT_OUTPUT}" >&2
  exit 1
fi
require_output "${SOURCE_PREFLIGHT_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"not_applied"' 'source-boundary preflight did not report not_applied'
fixture_phase assert-source-schema-absent

require_command_failure 'source-boundary apply without --yes' "${SOURCE_APPLY_CONFIRMATION_OUTPUT}" wp_cli free-library source-schema apply
require_output "${SOURCE_APPLY_CONFIRMATION_OUTPUT}" 'Refusing to modify the source-boundary schema without --yes\.' 'source-boundary apply without --yes did not fail closed'
fixture_phase assert-source-schema-absent

if ! wp_cli free-library source-schema apply --yes >"${SOURCE_APPLY_OUTPUT}" 2>&1; then
  printf '%s\n' 'Source-boundary apply failed. Output follows:' >&2
  sed -n '1,240p' "${SOURCE_APPLY_OUTPUT}" >&2
  exit 1
fi
require_output "${SOURCE_APPLY_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"(applied|already_ready)"' 'source-boundary apply did not report an applied state'

if ! wp_cli free-library source-schema apply --yes >"${SOURCE_APPLY_REPEAT_OUTPUT}" 2>&1; then
  printf '%s\n' 'Repeated source-boundary apply failed. Output follows:' >&2
  sed -n '1,240p' "${SOURCE_APPLY_REPEAT_OUTPUT}" >&2
  exit 1
fi
require_output "${SOURCE_APPLY_REPEAT_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"already_ready"' 'repeated source-boundary apply was not idempotent'

if ! wp_cli free-library source-schema verify >"${SOURCE_VERIFY_OUTPUT}" 2>&1; then
  printf '%s\n' 'Source-boundary verify failed. Output follows:' >&2
  sed -n '1,240p' "${SOURCE_VERIFY_OUTPUT}" >&2
  exit 1
fi
require_output "${SOURCE_VERIFY_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"verified"' 'source-boundary verify did not report a verified state'
require_output "${SOURCE_VERIFY_OUTPUT}" '"verified"[[:space:]]*:[[:space:]]*true' 'source-boundary verify did not report verified true'
fixture_phase assert-post-apply

if [ "${REHEARSAL_SCOPE}" = 'full' ]; then
if ! rehearse_source_registry; then
  printf '%s\n' 'Concrete source-registry composition rehearsal failed.' >&2
  exit 1
fi

if ! rehearse_source_scan_spool; then
  printf '%s\n' 'Concrete source-scan spool composition rehearsal failed.' >&2
  exit 1
fi

if ! rehearse_source_analysis; then
  printf '%s\n' 'Concrete source-analysis composition rehearsal failed.' >&2
  exit 1
fi

if ! rehearse_source_import_review_journal; then
  printf '%s\n' 'Concrete source-import review journal composition rehearsal failed.' >&2
  exit 1
fi

if ! rehearse_source_import_application_journal; then
  printf '%s\n' 'Concrete source-import application journal composition rehearsal failed.' >&2
  exit 1
fi

if ! rehearse_direct_source_import_application; then
  printf '%s\n' 'Concrete direct source-import application rehearsal failed.' >&2
  exit 1
fi

if ! rehearse_direct_source_delivery_proof; then
  printf '%s\n' 'Concrete direct-source delivery proof rehearsal failed.' >&2
  exit 1
fi

# Regress the explicit upgrade path as well: replace the source-boundary tables
# with exact v1 and v2 checkpoints, then require the operator command to detect
# and upgrade each to v9. The historical v3->v4 finding phases remain named
# and exercised below; v5, v6, v7, and v8 append their protected foundation
# tables, while v9 appends the direct-source proof relation.
fixture_phase seed-source-schema-v1
fixture_phase assert-source-schema-v1
if ! wp_cli free-library source-schema preflight >"${SOURCE_UPGRADE_PREFLIGHT_OUTPUT}" 2>&1; then
  printf '%s\n' 'Seeded source-boundary v1 preflight unexpectedly failed. Output follows:' >&2
  sed -n '1,240p' "${SOURCE_UPGRADE_PREFLIGHT_OUTPUT}" >&2
  exit 1
fi
require_output "${SOURCE_UPGRADE_PREFLIGHT_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"upgrade_available"' 'seeded source-boundary v1 preflight did not report upgrade_available'
if ! wp_cli free-library source-schema apply --yes >"${SOURCE_APPLY_OUTPUT}" 2>&1; then
  printf '%s\n' 'Seeded source-boundary v1 upgrade failed. Output follows:' >&2
  sed -n '1,240p' "${SOURCE_APPLY_OUTPUT}" >&2
  exit 1
fi
require_output "${SOURCE_APPLY_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"applied"' 'seeded source-boundary v1 upgrade did not report applied'
if ! wp_cli free-library source-schema verify >"${SOURCE_VERIFY_OUTPUT}" 2>&1; then
  printf '%s\n' 'Seeded source-boundary v1 upgrade verify failed. Output follows:' >&2
  sed -n '1,240p' "${SOURCE_VERIFY_OUTPUT}" >&2
  exit 1
fi
require_output "${SOURCE_VERIFY_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"verified"' 'seeded source-boundary v1 upgrade did not verify'
fixture_phase assert-post-apply

fixture_phase seed-source-schema-v2
fixture_phase assert-source-schema-v2
if ! wp_cli free-library source-schema preflight >"${SOURCE_UPGRADE_PREFLIGHT_OUTPUT}" 2>&1; then
  printf '%s\n' 'Seeded source-boundary v2 preflight unexpectedly failed. Output follows:' >&2
  sed -n '1,240p' "${SOURCE_UPGRADE_PREFLIGHT_OUTPUT}" >&2
  exit 1
fi
require_output "${SOURCE_UPGRADE_PREFLIGHT_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"upgrade_available"' 'seeded source-boundary v2 preflight did not report upgrade_available'
if ! wp_cli free-library source-schema apply --yes >"${SOURCE_APPLY_OUTPUT}" 2>&1; then
  printf '%s\n' 'Seeded source-boundary v2 upgrade failed. Output follows:' >&2
  sed -n '1,240p' "${SOURCE_APPLY_OUTPUT}" >&2
  exit 1
fi
require_output "${SOURCE_APPLY_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"applied"' 'seeded source-boundary v2 upgrade did not report applied'
if ! wp_cli free-library source-schema verify >"${SOURCE_VERIFY_OUTPUT}" 2>&1; then
  printf '%s\n' 'Seeded source-boundary v2 upgrade verify failed. Output follows:' >&2
  sed -n '1,240p' "${SOURCE_VERIFY_OUTPUT}" >&2
  exit 1
fi
require_output "${SOURCE_VERIFY_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"verified"' 'seeded source-boundary v2 upgrade did not verify'
fixture_phase assert-source-schema-v2-unicode-preserved
fixture_phase assert-post-apply

fixture_phase seed-source-schema-v3-partial
fixture_phase assert-source-schema-v3-partial
if ! wp_cli free-library source-schema apply --yes >"${SOURCE_APPLY_OUTPUT}" 2>&1; then
  printf '%s\n' 'Seeded partial source-boundary v3 resume failed. Output follows:' >&2
  sed -n '1,240p' "${SOURCE_APPLY_OUTPUT}" >&2
  exit 1
fi
require_output "${SOURCE_APPLY_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"applied"' 'seeded partial source-boundary v3 resume did not report applied'
if ! wp_cli free-library source-schema verify >"${SOURCE_VERIFY_OUTPUT}" 2>&1; then
  printf '%s\n' 'Seeded partial source-boundary v3 resume verify failed. Output follows:' >&2
  sed -n '1,240p' "${SOURCE_VERIFY_OUTPUT}" >&2
  exit 1
fi
require_output "${SOURCE_VERIFY_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"verified"' 'seeded partial source-boundary v3 resume did not verify'
fixture_phase assert-post-apply

fixture_phase seed-source-schema-v3-populated
if ! wp_cli free-library source-schema preflight >"${SOURCE_UPGRADE_PREFLIGHT_OUTPUT}" 2>&1; then
  printf '%s\n' 'Seeded populated source-boundary v3 preflight unexpectedly failed. Output follows:' >&2
  sed -n '1,240p' "${SOURCE_UPGRADE_PREFLIGHT_OUTPUT}" >&2
  exit 1
fi
require_output "${SOURCE_UPGRADE_PREFLIGHT_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"upgrade_available"' 'seeded populated source-boundary v3 preflight did not report upgrade_available'
if ! wp_cli free-library source-schema apply --yes >"${SOURCE_APPLY_OUTPUT}" 2>&1; then
  printf '%s\n' 'Seeded populated source-boundary v3 upgrade failed. Output follows:' >&2
  sed -n '1,240p' "${SOURCE_APPLY_OUTPUT}" >&2
  exit 1
fi
require_output "${SOURCE_APPLY_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"applied"' 'seeded populated source-boundary v3 upgrade did not report applied'
if ! wp_cli free-library source-schema verify >"${SOURCE_VERIFY_OUTPUT}" 2>&1; then
  printf '%s\n' 'Seeded populated source-boundary v3 upgrade verify failed. Output follows:' >&2
  sed -n '1,240p' "${SOURCE_VERIFY_OUTPUT}" >&2
  exit 1
fi
require_output "${SOURCE_VERIFY_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"verified"' 'seeded populated source-boundary v3 upgrade did not verify'
fixture_phase assert-source-schema-v4-populated

# The populated v3 fixture is now an exact populated v4 predecessor beneath
# the current v7 marker. Recreate that exact v4 ready checkpoint and exercise
# the append-only v4 -> v7 upgrade as its own real-database operation.
fixture_phase seed-source-schema-v4-ready-populated
fixture_phase assert-source-schema-v4-ready-populated
if ! wp_cli free-library source-schema preflight >"${SOURCE_UPGRADE_PREFLIGHT_OUTPUT}" 2>&1; then
  printf '%s\n' 'Seeded populated source-boundary v4 preflight unexpectedly failed. Output follows:' >&2
  sed -n '1,240p' "${SOURCE_UPGRADE_PREFLIGHT_OUTPUT}" >&2
  exit 1
fi
require_output "${SOURCE_UPGRADE_PREFLIGHT_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"upgrade_available"' 'seeded populated source-boundary v4 preflight did not report upgrade_available'
if ! wp_cli free-library source-schema apply --yes >"${SOURCE_APPLY_OUTPUT}" 2>&1; then
  printf '%s\n' 'Seeded populated source-boundary v4 append upgrade failed. Output follows:' >&2
  sed -n '1,240p' "${SOURCE_APPLY_OUTPUT}" >&2
  exit 1
fi
require_output "${SOURCE_APPLY_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"applied"' 'seeded populated source-boundary v4 append upgrade did not report applied'
if ! wp_cli free-library source-schema verify >"${SOURCE_VERIFY_OUTPUT}" 2>&1; then
  printf '%s\n' 'Seeded populated source-boundary v4 append upgrade verify failed. Output follows:' >&2
  sed -n '1,240p' "${SOURCE_VERIFY_OUTPUT}" >&2
  exit 1
fi
require_output "${SOURCE_VERIFY_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"verified"' 'seeded populated source-boundary v4 append upgrade did not verify'
fixture_phase assert-post-apply

fixture_phase seed-source-schema-v4-backfill-pending
if ! wp_cli free-library source-schema apply --yes >"${SOURCE_APPLY_OUTPUT}" 2>&1; then
  printf '%s\n' 'Seeded source-boundary v4 backfill-stage resume failed. Output follows:' >&2
  sed -n '1,240p' "${SOURCE_APPLY_OUTPUT}" >&2
  exit 1
fi
require_output "${SOURCE_APPLY_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"applied"' 'seeded source-boundary v4 backfill-stage resume did not report applied'
if ! wp_cli free-library source-schema verify >"${SOURCE_VERIFY_OUTPUT}" 2>&1; then
  printf '%s\n' 'Seeded source-boundary v4 backfill-stage verify failed. Output follows:' >&2
  sed -n '1,240p' "${SOURCE_VERIFY_OUTPUT}" >&2
  exit 1
fi
require_output "${SOURCE_VERIFY_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"verified"' 'seeded source-boundary v4 backfill-stage did not verify'
fixture_phase assert-source-schema-v4-populated

fixture_phase seed-source-schema-v4-index-pending
if ! wp_cli free-library source-schema apply --yes >"${SOURCE_APPLY_OUTPUT}" 2>&1; then
  printf '%s\n' 'Seeded source-boundary v4 index-stage resume failed. Output follows:' >&2
  sed -n '1,240p' "${SOURCE_APPLY_OUTPUT}" >&2
  exit 1
fi
require_output "${SOURCE_APPLY_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"applied"' 'seeded source-boundary v4 index-stage resume did not report applied'
if ! wp_cli free-library source-schema verify >"${SOURCE_VERIFY_OUTPUT}" 2>&1; then
  printf '%s\n' 'Seeded source-boundary v4 index-stage verify failed. Output follows:' >&2
  sed -n '1,240p' "${SOURCE_VERIFY_OUTPUT}" >&2
  exit 1
fi
require_output "${SOURCE_VERIFY_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"verified"' 'seeded source-boundary v4 index-stage did not verify'
fixture_phase assert-source-schema-v4-populated

# Exercise one explicit v5 initializing crash checkpoint: the first spool
# table exists and is empty, while the final appended table is absent. The
# subsequent maintenance pass must append the remaining v5 spool table, the
# two empty v6 analysis-evidence tables, and the two empty v7 review tables.
fixture_phase seed-source-schema-v5-spool-prefix
fixture_phase assert-source-schema-v5-spool-prefix
if ! wp_cli free-library source-schema apply --yes >"${SOURCE_APPLY_OUTPUT}" 2>&1; then
  printf '%s\n' 'Seeded source-boundary v5 spool-prefix resume failed. Output follows:' >&2
  sed -n '1,240p' "${SOURCE_APPLY_OUTPUT}" >&2
  exit 1
fi
require_output "${SOURCE_APPLY_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"applied"' 'seeded source-boundary v5 spool-prefix resume did not report applied'
if ! wp_cli free-library source-schema verify >"${SOURCE_VERIFY_OUTPUT}" 2>&1; then
  printf '%s\n' 'Seeded source-boundary v5 spool-prefix resume verify failed. Output follows:' >&2
  sed -n '1,240p' "${SOURCE_VERIFY_OUTPUT}" >&2
  exit 1
fi
require_output "${SOURCE_VERIFY_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"verified"' 'seeded source-boundary v5 spool-prefix resume did not verify'
fixture_phase assert-post-apply

# Exercise the populated v6 -> v7 append separately. The predecessor carries
# a source-row sentinel, while both new review tables are absent. This proves
# that the append-only migration preserves existing v6 rows.
fixture_phase seed-source-schema-v6-populated
fixture_phase assert-source-schema-v6-populated
if ! wp_cli free-library source-schema preflight >"${SOURCE_UPGRADE_PREFLIGHT_OUTPUT}" 2>&1; then
  printf '%s\n' 'Seeded populated source-boundary v6 preflight unexpectedly failed. Output follows:' >&2
  sed -n '1,240p' "${SOURCE_UPGRADE_PREFLIGHT_OUTPUT}" >&2
  exit 1
fi
require_output "${SOURCE_UPGRADE_PREFLIGHT_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"upgrade_available"' 'seeded populated source-boundary v6 preflight did not report upgrade_available'
if ! wp_cli free-library source-schema apply --yes >"${SOURCE_APPLY_OUTPUT}" 2>&1; then
  printf '%s\n' 'Seeded populated source-boundary v6 upgrade failed. Output follows:' >&2
  sed -n '1,240p' "${SOURCE_APPLY_OUTPUT}" >&2
  exit 1
fi
require_output "${SOURCE_APPLY_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"applied"' 'seeded populated source-boundary v6 upgrade did not report applied'
if ! wp_cli free-library source-schema verify >"${SOURCE_VERIFY_OUTPUT}" 2>&1; then
  printf '%s\n' 'Seeded populated source-boundary v6 upgrade verify failed. Output follows:' >&2
  sed -n '1,240p' "${SOURCE_VERIFY_OUTPUT}" >&2
  exit 1
fi
require_output "${SOURCE_VERIFY_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"verified"' 'seeded populated source-boundary v6 upgrade did not verify'
fixture_phase assert-source-schema-v6-populated
fixture_phase assert-post-apply

# A v7 initializing marker with only the exact empty review header present is
# the ordered append prefix. Apply must add only the missing entry table and
# finish at ready.
fixture_phase seed-source-schema-v7-header-prefix
fixture_phase assert-source-schema-v7-header-prefix
if ! wp_cli free-library source-schema preflight >"${SOURCE_UPGRADE_PREFLIGHT_OUTPUT}" 2>&1; then
  printf '%s\n' 'Seeded source-boundary v7 header-prefix preflight unexpectedly failed. Output follows:' >&2
  sed -n '1,240p' "${SOURCE_UPGRADE_PREFLIGHT_OUTPUT}" >&2
  exit 1
fi
require_output "${SOURCE_UPGRADE_PREFLIGHT_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"upgrade_available"' 'seeded source-boundary v7 header-prefix preflight did not report upgrade_available'
if ! wp_cli free-library source-schema apply --yes >"${SOURCE_APPLY_OUTPUT}" 2>&1; then
  printf '%s\n' 'Seeded source-boundary v7 header-prefix append failed. Output follows:' >&2
  sed -n '1,240p' "${SOURCE_APPLY_OUTPUT}" >&2
  exit 1
fi
require_output "${SOURCE_APPLY_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"applied"' 'seeded source-boundary v7 header-prefix append did not report applied'
if ! wp_cli free-library source-schema verify >"${SOURCE_VERIFY_OUTPUT}" 2>&1; then
  printf '%s\n' 'Seeded source-boundary v7 header-prefix verify failed. Output follows:' >&2
  sed -n '1,240p' "${SOURCE_VERIFY_OUTPUT}" >&2
  exit 1
fi
require_output "${SOURCE_VERIFY_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"verified"' 'seeded source-boundary v7 header-prefix did not verify'
fixture_phase assert-post-apply

# Both v7 tables exact and empty with an initializing marker is a marker-only
# completion. No table DDL is needed, but the explicit apply still owns the
# final ready CAS and verify.
fixture_phase seed-source-schema-v7-both-prefix
fixture_phase assert-source-schema-v7-both-prefix
if ! wp_cli free-library source-schema preflight >"${SOURCE_UPGRADE_PREFLIGHT_OUTPUT}" 2>&1; then
  printf '%s\n' 'Seeded source-boundary v7 both-prefix preflight unexpectedly failed. Output follows:' >&2
  sed -n '1,240p' "${SOURCE_UPGRADE_PREFLIGHT_OUTPUT}" >&2
  exit 1
fi
require_output "${SOURCE_UPGRADE_PREFLIGHT_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"upgrade_available"' 'seeded source-boundary v7 both-prefix preflight did not report upgrade_available'
if ! wp_cli free-library source-schema apply --yes >"${SOURCE_APPLY_OUTPUT}" 2>&1; then
  printf '%s\n' 'Seeded source-boundary v7 both-prefix finalize failed. Output follows:' >&2
  sed -n '1,240p' "${SOURCE_APPLY_OUTPUT}" >&2
  exit 1
fi
require_output "${SOURCE_APPLY_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"applied"' 'seeded source-boundary v7 both-prefix finalize did not report applied'
if ! wp_cli free-library source-schema verify >"${SOURCE_VERIFY_OUTPUT}" 2>&1; then
  printf '%s\n' 'Seeded source-boundary v7 both-prefix verify failed. Output follows:' >&2
  sed -n '1,240p' "${SOURCE_VERIFY_OUTPUT}" >&2
  exit 1
fi
require_output "${SOURCE_VERIFY_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"verified"' 'seeded source-boundary v7 both-prefix did not verify'
fixture_phase assert-post-apply

# Invalid or ambiguous v7 surfaces must remain repair-required and entirely
# write-free. Each case is reseeded from a clean v6 predecessor and its
# fixture assertion checks the marker, table state, altered shape, and rows
# after both read-only preflight and the rejected apply.
rehearse_source_schema_repair_case seed-source-schema-v7-entry-only assert-source-schema-v7-entry-only 'v7 entry-only'
rehearse_source_schema_repair_case seed-source-schema-v7-nonempty-header assert-source-schema-v7-nonempty-header 'v7 nonempty-header'
rehearse_source_schema_repair_case seed-source-schema-v7-altered-header assert-source-schema-v7-altered-header 'v7 altered-header'
rehearse_source_schema_repair_case seed-source-schema-v7-altered-index assert-source-schema-v7-altered-index 'v7 altered-index'
rehearse_source_schema_repair_case seed-source-schema-v7-physical-name-collision assert-source-schema-v7-physical-name-collision 'v7 physical-name-collision'
rehearse_source_schema_repair_case seed-source-schema-v7-ready-missing-entry assert-source-schema-v7-ready-missing-entry 'v7 ready-marker-missing-entry'

# A legitimate v7-ready review may already contain rows. The v8 transition
# must preserve them, advance through its initializing marker, create only the
# singular application table, and finish with an exact v8 ready marker.
fixture_phase seed-source-schema-v7-ready-populated
fixture_phase assert-source-schema-v7-ready-populated
if ! wp_cli free-library source-schema preflight >"${SOURCE_UPGRADE_PREFLIGHT_OUTPUT}" 2>&1; then
  printf '%s\n' 'Seeded populated source-boundary v7 preflight unexpectedly failed. Output follows:' >&2
  sed -n '1,240p' "${SOURCE_UPGRADE_PREFLIGHT_OUTPUT}" >&2
  exit 1
fi
require_output "${SOURCE_UPGRADE_PREFLIGHT_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"upgrade_available"' 'seeded populated source-boundary v7 preflight did not report upgrade_available'
if ! wp_cli free-library source-schema apply --yes >"${SOURCE_APPLY_OUTPUT}" 2>&1; then
  printf '%s\n' 'Seeded populated source-boundary v7 upgrade failed. Output follows:' >&2
  sed -n '1,240p' "${SOURCE_APPLY_OUTPUT}" >&2
  exit 1
fi
require_output "${SOURCE_APPLY_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"applied"' 'seeded populated source-boundary v7 upgrade did not report applied'
if ! wp_cli free-library source-schema verify >"${SOURCE_VERIFY_OUTPUT}" 2>&1; then
  printf '%s\n' 'Seeded populated source-boundary v7 upgrade verify failed. Output follows:' >&2
  sed -n '1,240p' "${SOURCE_VERIFY_OUTPUT}" >&2
  exit 1
fi
require_output "${SOURCE_VERIFY_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"verified"' 'seeded populated source-boundary v7 upgrade did not verify'
fixture_phase assert-source-schema-v9-ready-from-v7

# A v7-ready marker beside a prematurely-created v8 table is out-of-order
# drift. Applying must not repair or overwrite it.
rehearse_source_schema_repair_case seed-source-schema-v7-premature-v8 assert-source-schema-v7-premature-v8 'v7 premature-v8'

# Exercise both known v8 crash boundaries: an initializing marker before the
# table exists resumes its one DDL, while an exact empty table only needs the
# marker CAS and must not repeat DDL.
fixture_phase seed-source-schema-v8-initializing-absent
fixture_phase assert-source-schema-v8-initializing-absent
if ! wp_cli free-library source-schema apply --yes >"${SOURCE_APPLY_OUTPUT}" 2>&1; then
  printf '%s\n' 'Seeded source-boundary v8 absent-table resume failed. Output follows:' >&2
  sed -n '1,240p' "${SOURCE_APPLY_OUTPUT}" >&2
  exit 1
fi
require_output "${SOURCE_APPLY_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"applied"' 'seeded v8 absent-table resume did not report applied'
fixture_phase assert-source-schema-v9-ready

fixture_phase seed-source-schema-v8-initializing-empty
fixture_phase assert-source-schema-v8-initializing-empty
if ! wp_cli free-library source-schema apply --yes >"${SOURCE_APPLY_OUTPUT}" 2>&1; then
  printf '%s\n' 'Seeded source-boundary v8 empty-table finalization failed. Output follows:' >&2
  sed -n '1,240p' "${SOURCE_APPLY_OUTPUT}" >&2
  exit 1
fi
require_output "${SOURCE_APPLY_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"applied"' 'seeded v8 empty-table finalization did not report applied'
fixture_phase assert-source-schema-v9-ready

# A nonempty or altered application table beneath an initializing v8 marker is
# ambiguous repair work. Both cases must retain marker, rows, and drift.
rehearse_source_schema_repair_case seed-source-schema-v8-nonempty assert-source-schema-v8-nonempty 'v8 nonempty-application'
rehearse_source_schema_repair_case seed-source-schema-v8-altered assert-source-schema-v8-altered 'v8 altered-application'

# A populated exact v8 predecessor may already contain application history.
# The v9 transition appends only the empty proof relation and must preserve the
# application row verbatim.
fixture_phase seed-source-schema-v8-ready-populated
fixture_phase assert-source-schema-v8-application-populated
if ! wp_cli free-library source-schema preflight >"${SOURCE_UPGRADE_PREFLIGHT_OUTPUT}" 2>&1; then
  printf '%s\n' 'Seeded populated source-boundary v8 preflight unexpectedly failed. Output follows:' >&2
  sed -n '1,240p' "${SOURCE_UPGRADE_PREFLIGHT_OUTPUT}" >&2
  exit 1
fi
require_output "${SOURCE_UPGRADE_PREFLIGHT_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"upgrade_available"' 'seeded populated source-boundary v8 preflight did not report upgrade_available'
if ! wp_cli free-library source-schema apply --yes >"${SOURCE_APPLY_OUTPUT}" 2>&1; then
  printf '%s\n' 'Seeded populated source-boundary v8 upgrade failed. Output follows:' >&2
  sed -n '1,240p' "${SOURCE_APPLY_OUTPUT}" >&2
  exit 1
fi
require_output "${SOURCE_APPLY_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"applied"' 'seeded populated source-boundary v8 upgrade did not report applied'
require_output "${SOURCE_APPLY_OUTPUT}" 'direct_source_delivery_proofs' 'seeded populated source-boundary v8 upgrade did not report the proof append'
if ! wp_cli free-library source-schema verify >"${SOURCE_VERIFY_OUTPUT}" 2>&1; then
  printf '%s\n' 'Seeded populated source-boundary v8 upgrade verify failed. Output follows:' >&2
  sed -n '1,240p' "${SOURCE_VERIFY_OUTPUT}" >&2
  exit 1
fi
require_output "${SOURCE_VERIFY_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"verified"' 'seeded populated source-boundary v8 upgrade did not verify'
fixture_phase assert-source-schema-v9-ready-populated

# A v9 initializing marker with the proof table absent resumes only the new
# proof DDL. An exact empty proof table needs marker-only completion.
fixture_phase seed-source-schema-v9-initializing-absent
fixture_phase assert-source-schema-v9-initializing-absent
if ! wp_cli free-library source-schema preflight >"${SOURCE_UPGRADE_PREFLIGHT_OUTPUT}" 2>&1; then
  printf '%s\n' 'Seeded v9 initializing absent-table preflight unexpectedly failed. Output follows:' >&2
  sed -n '1,240p' "${SOURCE_UPGRADE_PREFLIGHT_OUTPUT}" >&2
  exit 1
fi
require_output "${SOURCE_UPGRADE_PREFLIGHT_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"upgrade_available"' 'seeded v9 initializing absent-table preflight did not report upgrade_available'
if ! wp_cli free-library source-schema apply --yes >"${SOURCE_APPLY_OUTPUT}" 2>&1; then
  printf '%s\n' 'Seeded v9 initializing absent-table resume failed. Output follows:' >&2
  sed -n '1,240p' "${SOURCE_APPLY_OUTPUT}" >&2
  exit 1
fi
require_output "${SOURCE_APPLY_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"applied"' 'seeded v9 initializing absent-table resume did not report applied'
require_output "${SOURCE_APPLY_OUTPUT}" 'direct_source_delivery_proofs' 'seeded v9 initializing absent-table resume did not report the proof append'
fixture_phase assert-source-schema-v9-ready

fixture_phase seed-source-schema-v9-initializing-empty
fixture_phase assert-source-schema-v9-initializing-empty
if ! wp_cli free-library source-schema preflight >"${SOURCE_UPGRADE_PREFLIGHT_OUTPUT}" 2>&1; then
  printf '%s\n' 'Seeded v9 initializing empty-table preflight unexpectedly failed. Output follows:' >&2
  sed -n '1,240p' "${SOURCE_UPGRADE_PREFLIGHT_OUTPUT}" >&2
  exit 1
fi
require_output "${SOURCE_UPGRADE_PREFLIGHT_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"upgrade_available"' 'seeded v9 initializing empty-table preflight did not report upgrade_available'
if ! wp_cli free-library source-schema apply --yes >"${SOURCE_APPLY_OUTPUT}" 2>&1; then
  printf '%s\n' 'Seeded v9 initializing empty-table completion failed. Output follows:' >&2
  sed -n '1,240p' "${SOURCE_APPLY_OUTPUT}" >&2
  exit 1
fi
require_output "${SOURCE_APPLY_OUTPUT}" '"status"[[:space:]]*:[[:space:]]*"applied"' 'seeded v9 initializing empty-table completion did not report applied'
fixture_phase assert-source-schema-v9-ready

# Populated or altered proof relations under an initializing v9 marker are
# ambiguous repair work. Applying must remain write-free and preserve drift.
rehearse_source_schema_repair_case seed-source-schema-v9-initializing-nonempty assert-source-schema-v9-initializing-nonempty 'v9 nonempty-proof'
rehearse_source_schema_repair_case seed-source-schema-v9-initializing-altered assert-source-schema-v9-initializing-altered 'v9 altered-proof'

# A v8-ready marker beside a prematurely-created proof table is out-of-order
# drift and must remain write-free.
rehearse_source_schema_repair_case seed-source-schema-v8-premature-v9 assert-source-schema-v8-premature-v9 'v8 premature-v9'

# ADR-0051 starts from a complete v9 predecessor. Existing application and
# direct-proof history is legitimate and must be retained while the three empty
# retention-journal tables append in order.
rehearse_source_schema_upgrade_case seed-source-schema-v9-ready-populated-retention assert-source-schema-v10-ready-populated-retention 'v9 populated retention append'

# A v10 initializing marker may resume only an exact, empty ordered retention
# prefix. Exercise each durable crash checkpoint, including marker-only final
# completion after all three tables already exist.
rehearse_source_schema_upgrade_case seed-source-schema-v10-initializing-cases assert-source-schema-v9-ready 'v10 cases-prefix resume'
rehearse_source_schema_upgrade_case seed-source-schema-v10-initializing-evidence assert-source-schema-v9-ready 'v10 evidence-prefix resume'
rehearse_source_schema_upgrade_case seed-source-schema-v10-initializing-reviews assert-source-schema-v9-ready 'v10 complete-prefix finalization'

# Nonempty/altered retention prefixes, a later table without its prefix, and a
# v9-ready marker beside a v10 case table are repair-only and write-free.
rehearse_source_schema_repair_case seed-source-schema-v10-nonempty-cases assert-source-schema-v10-nonempty-cases 'v10 nonempty-cases'
rehearse_source_schema_repair_case seed-source-schema-v10-altered-evidence assert-source-schema-v10-altered-evidence 'v10 altered-evidence'
rehearse_source_schema_repair_case seed-source-schema-v10-later-only assert-source-schema-v10-later-only 'v10 later-only'
rehearse_source_schema_repair_case seed-source-schema-v10-premature assert-source-schema-v10-premature 'v9-ready premature-v10'
fi

if [ "${BROWSER_RUNTIME}" = 'chromium' ]; then
  prepare_browser_fixture
  catalogue_url="$(wp_cli eval 'echo get_permalink( (int) get_option( "free_library_page_id", 0 ) );')"
  case "${catalogue_url}" in
    "${SITE_URL}/"*) ;;
    *)
      printf 'Unexpected disposable catalogue URL: %s\n' "${catalogue_url}" >&2
      exit 1
      ;;
  esac

  wait_for_browser_rest browser-fixture

  editor_fixture="$(wp_cli option get free_library_browser_editor_fixture --format=json)"
  FL_BROWSER_ADMIN_PASSWORD="${ADMIN_PASSWORD}" node "${BROWSER_RUNNER}" "${catalogue_url}" "${editor_fixture}"
  compose run --rm --no-deps -e FL_BROWSER_EDITOR_PHASE=verify-retirement cli --allow-root eval-file "${EDITOR_FIXTURE_FILE}"
fi

# Re-verify the dump immediately before destroying the disposable post-apply
# database. A changed or unreadable backup must never be followed by DROP.
printf '%s  %s\n' "${backup_checksum}" "${BACKUP_FILE}" | sha256sum --check --status || {
  printf '%s\n' 'Migration rehearsal backup changed before restore; refusing to drop the disposable database.' >&2
  exit 1
}

# The variable references are deliberately expanded inside the disposable DB container.
# shellcheck disable=SC2016
compose exec --no-TTY db sh -eu -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" "$1" -uroot -e "DROP DATABASE \`$MYSQL_DATABASE\`; CREATE DATABASE \`$MYSQL_DATABASE\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"' sh "${DB_CLIENT}"
# shellcheck disable=SC2016
compose exec --no-TTY db sh -eu -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec "$1" -uroot "$MYSQL_DATABASE"' sh "${DB_CLIENT}" <"${BACKUP_FILE}"
fixture_phase assert-restored
bare_youtube_phase assert-legacy

printf 'Packaged-plugin migration rehearsal passed (%s; %s; %s; browser=%s; scope=%s): archive install, pre-1.7 gate, localization, reading-workspace, explicit source-boundary schema maintenance, selected scope checks, optional loopback catalogue/editor delivery, and database-only restore all behaved as expected.\n' "${WORDPRESS_RUNTIME}" "${RUNTIME}" "${DATABASE}" "${BROWSER_RUNTIME}" "${REHEARSAL_SCOPE}"
