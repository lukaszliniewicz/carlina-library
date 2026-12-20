#!/usr/bin/env bash
# Run the bounded file-command real-engine rehearsal (rename/replace/rollback).
# Disposable synthetic DB/site only; never prod credentials or network APIs.
# This is deliberately opt-in and never runs as part of the ordinary suite.
set -Eeuo pipefail
IFS=$'\n\t'

SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
readonly SCRIPT_DIR
PROJECT_ROOT="$(cd -- "${SCRIPT_DIR}/../.." && pwd)"
readonly PROJECT_ROOT
# shellcheck source=tests/integration/lib-rehearsal-skip.sh
source "${SCRIPT_DIR}/lib-rehearsal-skip.sh"
SCENARIO_DIR="$(rehearsal_scenario_dir)"
readonly SCENARIO_DIR
COMPOSE_FILE="${SCRIPT_DIR}/file-command-rehearsal.compose.yml"
readonly COMPOSE_FILE
compose_files=(--file "${COMPOSE_FILE}")
# Private acceptance may add read-only fixtures to this same disposable lifecycle.
if [[ -n "${FL_FILE_COMMAND_REHEARSAL_COMPOSE_OVERLAY:-}" ]]; then
  test -f "${FL_FILE_COMMAND_REHEARSAL_COMPOSE_OVERLAY}" && test -r "${FL_FILE_COMMAND_REHEARSAL_COMPOSE_OVERLAY}" || {
    printf '%s\n' 'Private file command rehearsal overlay is unavailable.' >&2
    exit 1
  }
  compose_files+=(--file "${FL_FILE_COMMAND_REHEARSAL_COMPOSE_OVERLAY}")
fi
FIXTURE_FILE="${SCRIPT_DIR}/file-command-rehearsal.php"
readonly FIXTURE_FILE
COVER_RECOVERY_FIXTURE="${SCRIPT_DIR}/file-command-cover-recovery-rehearsal.php"
readonly COVER_RECOVERY_FIXTURE
IMAGE_REFERENCE_FIXTURE="${SCRIPT_DIR}/file-command-image-reference-rehearsal.php"
readonly IMAGE_REFERENCE_FIXTURE
STORAGE_MIGRATION_FIXTURE="${SCRIPT_DIR}/file-command-storage-migration-rehearsal.php"
readonly STORAGE_MIGRATION_FIXTURE
COVER_BACKFILL_FIXTURE="${SCRIPT_DIR}/file-command-cover-backfill-rehearsal.php"
readonly COVER_BACKFILL_FIXTURE
IMAGE_READERS_FIXTURE="${SCRIPT_DIR}/file-command-image-readers-rehearsal.php"
readonly IMAGE_READERS_FIXTURE
HISTORICAL_IMAGE_MARKER_FIXTURE="${SCRIPT_DIR}/class-free-library-historical-image-marker-fixture.php"
readonly HISTORICAL_IMAGE_MARKER_FIXTURE
BIBLIOGRAPHY_FIXTURE="${SCRIPT_DIR}/file-command-bibliography-rehearsal.php"
readonly BIBLIOGRAPHY_FIXTURE
DIGEST_READ_FIXTURE="${SCRIPT_DIR}/digest-read-rehearsal.php"
readonly DIGEST_READ_FIXTURE
REQUIRED_REST_READ_FIXTURE="${SCRIPT_DIR}/required-rest-read-rehearsal.php"
readonly REQUIRED_REST_READ_FIXTURE
ITEM_LMS_METADATA_FIXTURE="${SCRIPT_DIR}/item-lms-metadata-rehearsal.php"
readonly ITEM_LMS_METADATA_FIXTURE
ITEM_LMS_GATEWAY_FIXTURE="${SCRIPT_DIR}/class-iarf-lms-library-gateway.php"
readonly ITEM_LMS_GATEWAY_FIXTURE
TAXONOMY_PARENT_FIXTURE="${SCRIPT_DIR}/taxonomy-parent-rehearsal.php"
readonly TAXONOMY_PARENT_FIXTURE
TYPE_CONFIGURATION_FIXTURE="${SCRIPT_DIR}/type-configuration-rehearsal.php"
readonly TYPE_CONFIGURATION_FIXTURE
ITEM_READ_SQL_FIXTURE="${SCRIPT_DIR}/item-read-sql-rehearsal.php"
readonly ITEM_READ_SQL_FIXTURE
AUTHOR_ALIAS_PERSISTENCE_FIXTURE="${SCRIPT_DIR}/author-alias-persistence-rehearsal.php"
readonly AUTHOR_ALIAS_PERSISTENCE_FIXTURE
VISIBILITY_STORAGE_FIXTURE="${SCRIPT_DIR}/file-command-visibility-storage-rehearsal.php"
readonly VISIBILITY_STORAGE_FIXTURE
QUICK_FILTER_OPTIONS_FIXTURE="${SCRIPT_DIR}/quick-filter-options-rehearsal.php"
readonly QUICK_FILTER_OPTIONS_FIXTURE
ITEM_ORDER_FIXTURE="${SCRIPT_DIR}/item-order-rehearsal.php"
readonly ITEM_ORDER_FIXTURE
NETWORK_RECOMMEND_SEARCH_FIXTURE="$(rehearsal_scenario_path network-recommend-search-contract-rehearsal.php)"
readonly NETWORK_RECOMMEND_SEARCH_FIXTURE
NETWORK_RECOMMEND_SEARCH_OVERLAY="$(rehearsal_scenario_path network-recommend-search.compose.yml)"
readonly NETWORK_RECOMMEND_SEARCH_OVERLAY
OUTPUT_DIR="${PROJECT_ROOT}/output/file-command-rehearsal"
readonly OUTPUT_DIR

command -v docker >/dev/null 2>&1 || {
  printf '%s\n' 'File command rehearsal requires Docker.' >&2
  exit 1
}
docker compose version >/dev/null 2>&1 || {
  printf '%s\n' 'File command rehearsal requires the Docker Compose plugin.' >&2
  exit 1
}
test -r "${COMPOSE_FILE}" && test -r "${FIXTURE_FILE}" && test -r "${COVER_RECOVERY_FIXTURE}" && test -r "${IMAGE_REFERENCE_FIXTURE}" && test -r "${STORAGE_MIGRATION_FIXTURE}" && test -r "${COVER_BACKFILL_FIXTURE}" && test -r "${IMAGE_READERS_FIXTURE}" && test -r "${BIBLIOGRAPHY_FIXTURE}" && test -r "${DIGEST_READ_FIXTURE}" && test -r "${REQUIRED_REST_READ_FIXTURE}" && test -r "${ITEM_READ_SQL_FIXTURE}" && test -r "${AUTHOR_ALIAS_PERSISTENCE_FIXTURE}" && test -r "${VISIBILITY_STORAGE_FIXTURE}" || {
  printf '%s\n' 'File command rehearsal files are unavailable.' >&2
  exit 1
}
test -r "$ITEM_LMS_METADATA_FIXTURE" && test -r "$ITEM_LMS_GATEWAY_FIXTURE" || {
  printf '%s\n' 'Item LMS policy fixtures are unavailable.' >&2
  exit 1
}
test -r "$ITEM_ORDER_FIXTURE" || {
  printf '%s\n' 'Item order fixture is unavailable.' >&2
  exit 1
}
test -r "$QUICK_FILTER_OPTIONS_FIXTURE" || {
  printf '%s\n' 'Quick-filter option fixture is unavailable.' >&2
  exit 1
}
test -r "$TAXONOMY_PARENT_FIXTURE" || {
  printf '%s\n' 'Category parent fixture is unavailable.' >&2
  exit 1
}
test -r "$TYPE_CONFIGURATION_FIXTURE" || {
  printf '%s\n' 'Type configuration fixture is unavailable.' >&2
  exit 1
}
test -r "$HISTORICAL_IMAGE_MARKER_FIXTURE" || {
  printf '%s\n' 'Historical image marker fixture is unavailable.' >&2
  exit 1
}
mkdir -p -- "${OUTPUT_DIR}"
chmod 0700 -- "${OUTPUT_DIR}"

random_hex() {
  if command -v openssl >/dev/null 2>&1; then
    openssl rand -hex "$1"
  else
    od -An -N "$1" -tx1 /dev/urandom | tr -d ' \n'
  fi
}

source_revision="$(git -C "${PROJECT_ROOT}" rev-parse HEAD 2>/dev/null || printf '%s' 'unknown')"
source_dirty=0
if ! git -C "${PROJECT_ROOT}" diff --quiet -- free-library tests/integration/file-command-rehearsal.php tests/integration/file-command-bibliography-rehearsal.php tests/integration/digest-read-rehearsal.php tests/integration/file-command-visibility-storage-rehearsal.php tests/integration/file-command-cover-recovery-rehearsal.php tests/integration/file-command-image-reference-rehearsal.php tests/integration/file-command-storage-migration-rehearsal.php tests/integration/file-command-cover-backfill-rehearsal.php tests/integration/file-command-image-readers-rehearsal.php tests/integration/run-file-command-rehearsal.sh tests/integration/file-command-rehearsal.compose.yml; then
  source_dirty=1
fi
if ! git -C "$PROJECT_ROOT" diff --quiet -- tests/integration/class-free-library-historical-image-marker-fixture.php; then
  source_dirty=1
fi
if [[ -n "$(git -C "$PROJECT_ROOT" status --porcelain --untracked-files=normal -- tests/integration/class-free-library-historical-image-marker-fixture.php)" ]]; then
  source_dirty=1
fi
if [[ -n "$(git -C "$PROJECT_ROOT" status --porcelain --untracked-files=normal -- tests/integration/file-command-bibliography-rehearsal.php)" ]]; then
  source_dirty=1
fi
if [[ -n "$(git -C "$PROJECT_ROOT" status --porcelain --untracked-files=normal -- tests/integration/file-command-visibility-storage-rehearsal.php)" ]]; then
  source_dirty=1
fi
if [[ -n "$(git -C "$PROJECT_ROOT" status --porcelain --untracked-files=normal -- tests/integration/digest-read-rehearsal.php)" ]]; then
  source_dirty=1
fi
if [[ -n "$(git -C "$PROJECT_ROOT" status --porcelain --untracked-files=normal -- tests/integration/required-rest-read-rehearsal.php)" ]]; then
  source_dirty=1
fi

if [[ -n "$(git -C "$PROJECT_ROOT" status --porcelain --untracked-files=normal -- tests/integration/author-alias-persistence-rehearsal.php)" ]]; then
  source_dirty=1
fi

if [[ -n "$(git -C "$PROJECT_ROOT" status --porcelain --untracked-files=normal -- tests/integration/item-read-sql-rehearsal.php)" ]]; then
  source_dirty=1
fi

if [[ -n "$(git -C "$PROJECT_ROOT" status --porcelain --untracked-files=normal -- tests/integration/quick-filter-options-rehearsal.php)" ]]; then
  source_dirty=1
fi

if git -C "$SCENARIO_DIR" rev-parse --git-dir >/dev/null 2>&1 \
  && [[ -n "$(git -C "$SCENARIO_DIR" status --porcelain --untracked-files=normal -- network-recommend-search-contract-rehearsal.php)" ]]; then
  source_dirty=1
fi

if ! git -C "$PROJECT_ROOT" diff --quiet -- tests/integration/taxonomy-parent-rehearsal.php tests/integration/required-rest-read-rehearsal.php; then
  source_dirty=1
fi
if [[ -n "$(git -C "$PROJECT_ROOT" status --porcelain --untracked-files=normal -- tests/integration/taxonomy-parent-rehearsal.php)" ]]; then
  source_dirty=1
fi

if [[ -n "$(git -C "$PROJECT_ROOT" status --porcelain --untracked-files=normal -- tests/integration/type-configuration-rehearsal.php)" ]]; then
  source_dirty=1
fi

if [[ -n "$(git -C "$PROJECT_ROOT" status --porcelain --untracked-files=normal -- tests/integration/item-order-rehearsal.php)" ]]; then
  source_dirty=1
fi

if [[ -n "$(git -C "$PROJECT_ROOT" status --porcelain --untracked-files=normal -- tests/integration/item-lms-metadata-rehearsal.php tests/integration/class-iarf-lms-library-gateway.php)" ]]; then
  source_dirty=1
fi

readonly source_revision source_dirty

requested_scope="${FL_FILE_COMMAND_REHEARSAL_SCOPE:-all}"
case "${requested_scope}" in
  all|item-order|quick-filter-options|network-recommend-search|bibliography-save|digest-read|required-rest-reads|item-policy-reads|item-lms-policy|item-read-sql|download-read-sql|author-alias-persistence|cover-recovery|image-converters|image-readers|storage-reconciliation|toc-rebind) ;;
  *)
    printf 'Unsupported file command rehearsal scope: %s\n' "${requested_scope}" >&2
    exit 2
    ;;
esac
readonly requested_scope

# The Network recommendation search scenario is private. A scope that needs
# it skips loudly when the checkout is absent; the all scope lets the driver
# report the family as skipped so the remaining cases still run.
if [[ "${requested_scope}" = 'network-recommend-search' || "${requested_scope}" = 'all' ]]; then
  if rehearsal_scenarios_available network-recommend-search-contract-rehearsal.php network-recommend-search.compose.yml; then
    compose_files+=(--file "${NETWORK_RECOMMEND_SEARCH_OVERLAY}")
  elif [[ "${requested_scope}" = 'network-recommend-search' ]]; then
    rehearsal_skip_warn network-recommend-search "private scenario is unavailable in ${SCENARIO_DIR}"
    rehearsal_skip_exit network-recommend-search || exit 1
    exit 0
  fi
fi
readonly -a compose_files

requested_database="${FL_FILE_COMMAND_REHEARSAL_DATABASE:-both}"
case "${requested_database}" in
  both) databases=(mysql8.0 mariadb10.11) ;;
  mysql8.0|mariadb10.11) databases=("${requested_database}") ;;
  *)
    printf 'Unsupported file command rehearsal database selector: %s\n' "${requested_database}" >&2
    exit 2
    ;;
esac
readonly -a databases

run_engine() (
  local database="$1"
  local db_image db_version_prefix db_client
  case "${database}" in
    mysql8.0)
      db_image='mysql:8.0.45@sha256:4af1f8815716546f5b12410f7621f37f93db8dd11a184706ef59111930b8c2ff'
      db_version_prefix='8.0.45'
      db_client='mysql'
      ;;
    mariadb10.11)
      db_image='mariadb:10.11.18-jammy@sha256:8020e05c4c498d06c87f0a1db010eb79bd6f8fb30e9b763d4690c34ce1e61008'
      db_version_prefix='10.11.18-MariaDB'
      db_client='mariadb'
      ;;
  esac

  local project
  project="flfile-$(random_hex 6)"
  if [[ ! "${project}" =~ ^flfile-[a-f0-9]{12}$ ]]; then
    printf 'Refusing unsafe Compose project name: %s\n' "${project}" >&2
    return 1
  fi

  local containers volumes networks
  if ! containers="$(docker ps --all --quiet --filter "label=com.docker.compose.project=${project}")" \
    || ! volumes="$(docker volume ls --quiet --filter "label=com.docker.compose.project=${project}")" \
    || ! networks="$(docker network ls --quiet --filter "label=com.docker.compose.project=${project}")"; then
    printf 'Refusing unverifiable Compose project name: %s\n' "${project}" >&2
    return 1
  fi
  if [ -n "${containers}${volumes}${networks}" ]; then
    printf 'Refusing colliding Compose project name: %s\n' "${project}" >&2
    return 1
  fi

  umask 077
  local tmp_base="${TMPDIR:-/tmp}"
  local env_file log_file
  env_file="$(mktemp "${tmp_base}/free-library-file-command-rehearsal.env.XXXXXX")"
  log_file="${tmp_base}/free-library-file-command-${project}.log"
  local db_name db_user db_password db_root_password
  db_name="fl_filecmd_$(random_hex 4)"
  db_user="fl_filecmd_user_$(random_hex 3)"
  db_password="$(random_hex 24)"
  db_root_password="$(random_hex 24)"
  local keep_log=0

  cat >"${env_file}" <<EOF
FL_FILECMD_DB_IMAGE=${db_image}
FL_FILECMD_DB_ENGINE=${database}
FL_FILECMD_DB_NAME=${db_name}
FL_FILECMD_DB_USER=${db_user}
FL_FILECMD_DB_PASSWORD=${db_password}
FL_FILECMD_DB_ROOT_PASSWORD=${db_root_password}
FL_FILECMD_PLUGIN_DIR=${PROJECT_ROOT}/free-library
FL_FILECMD_FIXTURE=${FIXTURE_FILE}
FL_FILECMD_COVER_RECOVERY_FIXTURE=${COVER_RECOVERY_FIXTURE}
FL_FILECMD_IMAGE_REFERENCE_FIXTURE=${IMAGE_REFERENCE_FIXTURE}
FL_FILECMD_STORAGE_MIGRATION_FIXTURE=${STORAGE_MIGRATION_FIXTURE}
FL_FILECMD_COVER_BACKFILL_FIXTURE=${COVER_BACKFILL_FIXTURE}
FL_FILECMD_IMAGE_READERS_FIXTURE=${IMAGE_READERS_FIXTURE}
FL_FILECMD_HISTORICAL_IMAGE_MARKER_FIXTURE=${HISTORICAL_IMAGE_MARKER_FIXTURE}
FL_FILECMD_BIBLIOGRAPHY_FIXTURE=${BIBLIOGRAPHY_FIXTURE}
FL_FILECMD_DIGEST_READ_FIXTURE=${DIGEST_READ_FIXTURE}
FL_FILECMD_REQUIRED_REST_READ_FIXTURE=${REQUIRED_REST_READ_FIXTURE}
FL_FILECMD_ITEM_LMS_METADATA_FIXTURE=${ITEM_LMS_METADATA_FIXTURE}
FL_FILECMD_ITEM_LMS_GATEWAY_FIXTURE=${ITEM_LMS_GATEWAY_FIXTURE}
FL_FILECMD_TAXONOMY_PARENT_FIXTURE=${TAXONOMY_PARENT_FIXTURE}
FL_FILECMD_TYPE_CONFIGURATION_FIXTURE=${TYPE_CONFIGURATION_FIXTURE}
FL_FILECMD_ITEM_READ_SQL_FIXTURE=${ITEM_READ_SQL_FIXTURE}
FL_FILECMD_AUTHOR_ALIAS_PERSISTENCE_FIXTURE=${AUTHOR_ALIAS_PERSISTENCE_FIXTURE}
FL_FILECMD_VISIBILITY_STORAGE_FIXTURE=${VISIBILITY_STORAGE_FIXTURE}
FL_FILECMD_QUICK_FILTER_OPTIONS_FIXTURE=${QUICK_FILTER_OPTIONS_FIXTURE}
FL_FILECMD_ITEM_ORDER_FIXTURE=${ITEM_ORDER_FIXTURE}
FL_FILECMD_NETWORK_RECOMMEND_SEARCH_FIXTURE=${NETWORK_RECOMMEND_SEARCH_FIXTURE}
FL_FILECMD_REHEARSAL_SCOPE=${requested_scope}
FL_FILECMD_SOURCE_REVISION=${source_revision}
FL_FILECMD_SOURCE_DIRTY=${source_dirty}
EOF

  compose() {
    docker compose --project-name "${project}" --env-file "${env_file}" "${compose_files[@]}" "$@"
  }

  # shellcheck disable=SC2329
  cleanup_engine() {
    local status=$?
    local cleanup_status=0
    trap - EXIT INT TERM HUP
    if [ "${status}" -ne 0 ] && [ "${FL_FILE_COMMAND_REHEARSAL_RETAIN_FAILED_ENGINE:-0}" = '1' ]; then
      chmod 0600 -- "${env_file}" "${log_file}"
      printf 'Retained failed diagnostic engine (project=%s env=%s log=%s).\n' "${project}" "${env_file}" "${log_file}" >&2
      exit "${status}"
    fi
    if ! compose down --volumes --remove-orphans >/dev/null 2>>"${log_file}"; then
      cleanup_status=1
    fi
    if [ "${status}" -ne 0 ]; then
      keep_log=1
    fi
    rm -f -- "${env_file}" || cleanup_status=1
    if [ "${keep_log}" -eq 0 ]; then
      rm -f -- "${log_file}"
    else
      chmod 0600 -- "${log_file}" 2>/dev/null || true
      printf 'Retained failure log: %s\n' "${log_file}" >&2
    fi
    if [ "${cleanup_status}" -ne 0 ] && [ "${status}" -eq 0 ]; then
      printf 'File command rehearsal cleanup was incomplete (project=%s).\n' "${project}" >&2
      exit 1
    fi
    exit "${status}"
  }
  trap cleanup_engine EXIT
  trap 'exit 130' INT
  trap 'exit 143' TERM

  printf 'Starting file command rehearsal (%s; project=%s).\n' "${database}" "${project}" >&2
  if ! compose up --detach db wordpress >"${log_file}" 2>&1; then
    printf 'Compose startup failed (project=%s; inspect %s).\n' "${project}" "${log_file}" >&2
    return 1
  fi

  local database_version=''
  local attempt
  for attempt in $(seq 1 120); do
    # shellcheck disable=SC2016
    if database_version="$(compose exec --no-TTY db sh -eu -c 'MYSQL_PWD="$MYSQL_PASSWORD" "$1" --host=127.0.0.1 --batch --skip-column-names -u"$MYSQL_USER" "$MYSQL_DATABASE" -e "SELECT VERSION()"' sh "${db_client}" 2>>"${log_file}")" \
      && [[ "${database_version}" == "${db_version_prefix}"* ]] \
      && compose exec --no-TTY wordpress test -f /var/www/html/wp-load.php >>"${log_file}" 2>&1; then
      break
    fi
    if [ "${attempt}" -eq 120 ]; then
      printf 'Disposable engine did not become ready (project=%s; inspect %s).\n' "${project}" "${log_file}" >&2
      compose logs --no-color db wordpress >>"${log_file}" 2>&1 || true
      return 1
    fi
    sleep 1
  done

  local fixture_status=0
  timeout --signal=TERM --kill-after=5s 300s docker compose --project-name "${project}" --env-file "${env_file}" "${compose_files[@]}" run --rm --no-deps fixture >>"${log_file}" 2>&1 || fixture_status=$?

  local result_line
  result_line="$(grep -h '^{' -- "${log_file}" 2>/dev/null | tail -n 1)"
  local stamp
  stamp="$(date -u +%Y%m%dT%H%M%SZ)"
  local result_file="${OUTPUT_DIR}/file-command-rehearsal-${database}-${stamp}-${project}.json"
  if [[ "${result_line}" =~ ^\{.*\}$ ]]; then
    printf '%s\n' "${result_line}" >"${result_file}"
    chmod 0600 -- "${result_file}"
  fi
  if [ "${fixture_status}" -eq 2 ] && [[ "${result_line}" =~ \"status\":\"blocked\" ]]; then
    printf 'File command rehearsal blocked on core contract (project=%s; result=%s; inspect %s).\n' "${project}" "${result_file}" "${log_file}" >&2
    printf '%s\n' "${result_line}"
    return 2
  fi
  if [ "${fixture_status}" -ne 0 ]; then
    printf 'File command fixture failed (project=%s; inspect %s).\n' "${project}" "${log_file}" >&2
    compose logs --no-color db wordpress fixture >>"${log_file}" 2>&1 || true
    return 1
  fi

  if [[ ! "${result_line}" =~ ^\{.*\}$ ]]; then
    printf 'File command fixture returned no compact JSON result (project=%s; inspect %s).\n' "${project}" "${log_file}" >&2
    return 1
  fi
  # A skipped family did not run: name it loudly, never as passed.
  local entry family reason
  local -a skipped_families=()
  while IFS= read -r entry; do
    [ -n "${entry}" ] || continue
    family="${entry%%|*}"
    reason="${entry#*|}"
    skipped_families+=( "${family}" )
    rehearsal_skip_warn "${family}" "${reason}"
  done < <(grep -o '"family":"[^"]*","reason":"[^"]*"' <<<"${result_line}" | sed -E 's/^"family":"([^"]*)","reason":"([^"]*)"$/\1|\2/' || true)
  rehearsal_skip_exit "${skipped_families[@]}" || return 1
  printf 'File command rehearsal result saved: %s\n' "${result_file}" >&2
  printf '%s\n' "${result_line}"
)

overall=0
for database in "${databases[@]}"; do
  if run_engine "${database}"; then
    :
  else
    overall=$?
  fi
done
exit "${overall}"
