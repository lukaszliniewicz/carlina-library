#!/usr/bin/env bash
# Run the bounded editorial-command and host-author real-engine rehearsal.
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
COMPOSE_FILE="${SCRIPT_DIR}/editorial-command-rehearsal.compose.yml"
readonly COMPOSE_FILE
FIXTURE_FILE="${SCRIPT_DIR}/editorial-command-rehearsal.php"
readonly FIXTURE_FILE
BIBLIOGRAPHIC_STORAGE_FIXTURE="${SCRIPT_DIR}/bibliographic-storage-rehearsal.php"
readonly BIBLIOGRAPHIC_STORAGE_FIXTURE
YOUTUBE_STORAGE_FIXTURE="${SCRIPT_DIR}/youtube-storage-retirement-rehearsal.php"
readonly YOUTUBE_STORAGE_FIXTURE
HISTORICAL_IMAGE_MARKER_FIXTURE="${SCRIPT_DIR}/class-free-library-historical-image-marker-fixture.php"
readonly HISTORICAL_IMAGE_MARKER_FIXTURE

command -v docker >/dev/null 2>&1 || {
  printf '%s\n' 'Editorial command rehearsal requires Docker.' >&2
  exit 1
}
docker compose version >/dev/null 2>&1 || {
  printf '%s\n' 'Editorial command rehearsal requires the Docker Compose plugin.' >&2
  exit 1
}
test -r "${COMPOSE_FILE}" && test -r "${FIXTURE_FILE}" && test -r "${YOUTUBE_STORAGE_FIXTURE}" || {
  printf '%s\n' 'Editorial command rehearsal files are unavailable.' >&2
  exit 1
}
test -r "$HISTORICAL_IMAGE_MARKER_FIXTURE" || {
  printf '%s\n' 'Historical image marker fixture is unavailable.' >&2
  exit 1
}

random_hex() {
  if command -v openssl >/dev/null 2>&1; then
    openssl rand -hex "$1"
  else
    od -An -N "$1" -tx1 /dev/urandom | tr -d ' \n'
  fi
}

# A scope whose fixed fixtures live among the private scenarios skips loudly
# when that checkout is unavailable instead of failing on a missing file.
require_scenarios() {
  local family=$1 name
  shift
  for name in "$@"; do
    if ! rehearsal_scenarios_available "${name}"; then
      rehearsal_skip_warn "${family}" "private scenario ${name} is unavailable in ${SCENARIO_DIR}"
      rehearsal_skip_exit "${family}" || exit 1
      exit 0
    fi
  done
}

source_revision="$(git -C "${PROJECT_ROOT}" rev-parse HEAD 2>/dev/null || printf '%s' 'unknown')"
source_dirty=0
if ! git -C "${PROJECT_ROOT}" diff --quiet -- free-library tests/integration; then
  source_dirty=1
fi
if ! git -C "$PROJECT_ROOT" diff --quiet -- tests/integration/class-free-library-historical-image-marker-fixture.php; then
  source_dirty=1
fi
if [[ -n "$(git -C "$PROJECT_ROOT" status --porcelain --untracked-files=normal -- tests/integration/class-free-library-historical-image-marker-fixture.php)" ]]; then
  source_dirty=1
fi
readonly source_revision source_dirty

requested_database="${FL_EDITORIAL_COMMAND_REHEARSAL_DATABASE:-both}"
case "${requested_database}" in
  both) databases=(mysql8.0 mariadb10.11) ;;
  mysql8.0|mariadb10.11) databases=("${requested_database}") ;;
  *)
    printf 'Unsupported editorial rehearsal database selector: %s\n' "${requested_database}" >&2
    exit 2
    ;;
esac
readonly -a databases

retain_failed_engine="${FL_EDITORIAL_COMMAND_REHEARSAL_RETAIN_FAILED_ENGINE:-0}"
case "${retain_failed_engine}" in
  0|1) ;;
  *)
    printf '%s\n' 'Failed-engine retention must be explicitly 0 or 1.' >&2
    exit 2
    ;;
esac
readonly retain_failed_engine

requested_scope="${FL_EDITORIAL_COMMAND_REHEARSAL_SCOPE:-all}"
case "${requested_scope}" in
  all|author-identity-ownership|bootstrap-caption-reads|ineligible-activity|media-persistence|subtitle-reference-completion|published-caption-coordination|youtube-projection|youtube-reconciliation|public-cache-completion|localization-save-admission|youtube-storage|youtube-conversion-plan|youtube-conversion-apply-core|youtube-conversion-cli|read-only-media-storage|translation-download-identity|translation-retirement|item-deletion-transactions|item-sharing-admission|share-notifications|attachment-cover-compensation|common-cover-tuple|canonical-image-persistence|localization-stale-writes|parent-date-completion|metadata-end-date|hierarchy-reference-completion|canonical-subtitle-completion|canonical-subtitle-retirement|source-subtitle-revisions|deleted-item-activity|deleted-comment-activity|comment-mutation-ownership|save-completion-tranche|writer-diagnostic-observation|canonical-media-save-retirement|canonical-author-photo|bibliographic-storage|version-toc-transactions|network-reference-deletion|network-reference-snapshot|network-retained-reconciliation|network-import-atomic|network-contributor-classification|network-publication-withdrawal|network-media-transaction-admission|network-publication-transaction-admission|network-publication-persistence|network-publication-inverse-retention|network-canonical-delivery|network-media-adoption-authority|network-historical-owner-publication|network-cross-reference-authority|network-owned-marker-maintenance|network-owned-marker-cli|network-owned-alias-maintenance|network-shared-root-publication|language-registry-save) ;;
  *)
    printf 'Unsupported editorial rehearsal scope: %s\n' "${requested_scope}" >&2
    exit 2
    ;;
esac
readonly requested_scope

# Every private fixture the Network-reference overlay mounts travels together:
# a partial scenario checkout skips loudly instead of failing inside Compose.
network_reference_scenarios=(
  network-reference-deletion-rehearsal.php
  network-working-media-reference-rehearsal.php
  network-syllabus-reference-rehearsal.php
  network-subtitle-finalization-rehearsal.php
  network-publication-reference-rehearsal.php
  network-reference-snapshot-rehearsal.php
  network-retained-reconciliation-rehearsal.php
  network-import-atomic-rehearsal.php
  network-import-type-rehearsal.php
  network-import-credit-rehearsal.php
  network-import-credit-races.php
  network-instructor-projection-rehearsal.php
  network-contributor-enrollment-rehearsal.php
  network-contributor-classification-rehearsal.php
  network-contributor-profile-rehearsal.php
  network-publication-withdrawal-rehearsal.php
  network-course-deletion-reference-rehearsal.php
  network-media-transaction-admission-rehearsal.php
  network-media-transaction-completion-rehearsal.php
  network-publication-persistence-rehearsal.php
  network-publication-inverse-retention-rehearsal.php
  network-canonical-delivery-rehearsal.php
  network-historical-owner-publication-rehearsal.php
  network-shared-root-publication-rehearsal.php
  network-media-adoption-authority-rehearsal.php
  network-cross-reference-authority-rehearsal.php
  network-owned-marker-maintenance-rehearsal.php
)
readonly -a network_reference_scenarios

case "${requested_scope}" in
  source-subtitle-revisions|canonical-subtitle-retirement|network-reference-deletion|network-reference-snapshot|network-retained-reconciliation|network-import-atomic|network-contributor-classification|network-publication-withdrawal|network-media-transaction-admission|network-publication-transaction-admission|network-publication-persistence|network-publication-inverse-retention|network-canonical-delivery|network-media-adoption-authority|network-historical-owner-publication|network-cross-reference-authority|network-owned-marker-maintenance|network-owned-marker-cli|network-owned-alias-maintenance|network-shared-root-publication)
    require_scenarios "${requested_scope}" network-reference-deletion.compose.yml "${network_reference_scenarios[@]}"
    ;;
esac
case "${requested_scope}" in
  network-owned-marker-cli|network-owned-alias-maintenance)
    require_scenarios "${requested_scope}" network-owned-marker-cli.compose.yml network-owned-marker-cli-rehearsal.php
    ;;
esac
case "${requested_scope}" in
  network-owned-alias-maintenance)
    require_scenarios "${requested_scope}" network-owned-alias-maintenance.compose.yml network-owned-youtube-alias-rehearsal.php network-owned-maintenance-witness-rehearsal.php
    ;;
esac
case "${requested_scope}" in
  language-registry-save)
    require_scenarios language-registry-save language-registry-save-rehearsal.php language-registry-save.compose.yml
    ;;
esac

if [[ "${requested_scope}" = 'author-identity-ownership' ]]; then
  test -r "${SCRIPT_DIR}/author-identity-ownership-rehearsal.php" || {
    printf '%s\n' 'The author identity scope requires its fixed native fixture.' >&2
    exit 1
  }
fi

if [[ "${requested_scope}" = 'bootstrap-caption-reads' ]]; then
  test -r "${SCRIPT_DIR}/bootstrap-caption-read-rehearsal.php" || {
    printf '%s\n' 'The bootstrap caption scope requires its fixed native fixture.' >&2
    exit 1
  }
fi

if [[ "${requested_scope}" = 'version-toc-transactions' ]]; then
  test -r "${SCRIPT_DIR}/version-toc-transaction-rehearsal.php" || {
    printf '%s\n' 'The version TOC transaction scope requires its fixed native fixture.' >&2
    exit 1
  }
fi

if [[ "${requested_scope}" = 'bibliographic-storage' ]]; then
  test -r "${BIBLIOGRAPHIC_STORAGE_FIXTURE}" || {
    printf '%s\n' 'The bibliographic storage scope requires its fixed native fixture.' >&2
    exit 1
  }
fi

if [[ "${requested_scope}" = 'translation-download-identity' ]]; then
  test -r "${SCRIPT_DIR}/translation-download-identity-rehearsal.php" || {
    printf '%s\n' 'The translation download identity scope requires its fixed native fixture.' >&2
    exit 1
  }
fi

if [[ "${requested_scope}" = 'translation-retirement' ]]; then
  test -r "${SCRIPT_DIR}/translation-retirement-rehearsal.php" || {
    printf '%s\n' 'The translation retirement scope requires its fixed native fixture.' >&2
    exit 1
  }
fi

if [[ "${requested_scope}" = 'localization-save-admission' ]]; then
  test -r "${SCRIPT_DIR}/localization-save-admission-rehearsal.php" || {
    printf '%s\n' 'The localization admission scope requires its fixed native fixture.' >&2
    exit 1
  }
fi

if [[ "${requested_scope}" = 'public-cache-completion' ]]; then
  test -r "${SCRIPT_DIR}/public-cache-completion-rehearsal.php" || {
    printf '%s\n' 'The public-cache scope requires its fixed native fixture.' >&2
    exit 1
  }
fi

if [[ "${requested_scope}" = 'item-sharing-admission' ]]; then
  test -r "${SCRIPT_DIR}/item-sharing-transaction-rehearsal.php" || {
    printf '%s\n' 'The item sharing admission scope requires its fixed native fixture.' >&2
    exit 1
  }
fi

conversion_cli_phar=''
if [[ "${requested_scope}" = 'youtube-conversion-cli' || "${requested_scope}" = 'network-owned-marker-cli' || "${requested_scope}" = 'network-owned-alias-maintenance' ]]; then
  if ! command -v realpath >/dev/null 2>&1 || ! command -v sha256sum >/dev/null 2>&1; then
    printf '%s\n' 'The conversion CLI rehearsal requires realpath and sha256sum.' >&2
    exit 1
  fi
  conversion_cli_phar="$(realpath -- "${FL_EDITORIAL_WP_CLI_PATH:-}" 2>/dev/null)" || {
    printf '%s\n' 'Set FL_EDITORIAL_WP_CLI_PATH to the pinned local WP-CLI PHAR.' >&2
    exit 1
  }
  if [[ ! -f "${conversion_cli_phar}" || ! -r "${conversion_cli_phar}" || "${conversion_cli_phar}" = *$'\n'* || "${conversion_cli_phar}" = *$'\r'* || "${conversion_cli_phar}" = *'$'* ]]; then
    printf '%s\n' 'The conversion CLI PHAR path is unavailable or unsafe.' >&2
    exit 1
  fi
  conversion_cli_sha256="$(sha256sum -- "${conversion_cli_phar}" | cut -d ' ' -f 1)"
  if [[ "${conversion_cli_sha256}" != 'ce34ddd838f7351d6759068d09793f26755463b4a4610a5a5c0a97b68220d85c' ]]; then
    printf '%s\n' 'The conversion CLI PHAR does not match pinned WP-CLI 2.12.0.' >&2
    exit 1
  fi
fi
readonly conversion_cli_phar

media_adoption_preimage="${FL_MEDIA_ADOPTION_EXPECT_PREIMAGE:-0}"
case "${media_adoption_preimage}" in
  0|1) ;;
  *) printf '%s\n' 'Media adoption preimage selector must be 0 or 1.' >&2; exit 2 ;;
esac
readonly media_adoption_preimage

cross_reference_preimage="${FL_CROSS_REFERENCE_EXPECT_PREIMAGE:-0}"
case "${cross_reference_preimage}" in
  0|1) ;;
  *) printf '%s\n' 'Cross-reference preimage mode must be 0 or 1.' >&2; exit 2 ;;
esac
readonly cross_reference_preimage

# Full host plugin bootstrap is limited to its named scopes, never `all`.
# The language-registry scope below mounts only two passive declarations.
compose_files=(--file "${COMPOSE_FILE}")
network_plugin_dir=''
language_registry_network_dir=''
network_source_revision='unavailable'
network_source_dirty=0
if [[ "${requested_scope}" = 'source-subtitle-revisions' || "${requested_scope}" = 'canonical-subtitle-retirement' || "${requested_scope}" = 'network-reference-deletion' || "${requested_scope}" = 'network-reference-snapshot' || "${requested_scope}" = 'network-retained-reconciliation' || "${requested_scope}" = 'network-import-atomic' || "${requested_scope}" = 'network-contributor-classification' || "${requested_scope}" = 'network-publication-withdrawal' || "${requested_scope}" = 'network-media-transaction-admission' || "${requested_scope}" = 'network-publication-transaction-admission' || "${requested_scope}" = 'network-publication-persistence' || "${requested_scope}" = 'network-publication-inverse-retention' || "${requested_scope}" = 'network-canonical-delivery' || "${requested_scope}" = 'network-media-adoption-authority' || "${requested_scope}" = 'network-historical-owner-publication' || "${requested_scope}" = 'network-cross-reference-authority' || "${requested_scope}" = 'network-owned-marker-maintenance' || "${requested_scope}" = 'network-owned-marker-cli' || "${requested_scope}" = 'network-owned-alias-maintenance' || "${requested_scope}" = 'network-shared-root-publication' ]]; then
  test -r "${SCRIPT_DIR}/prepared-source-subtitle-authority-rehearsal.php" || {
    printf '%s\n' 'The Network-reference overlay requires its prepared source-subtitle authority fixture.' >&2
    exit 1
  }
  test -r "${SCENARIO_DIR}/network-working-media-reference-rehearsal.php" || {
    printf '%s\n' 'The Network-reference overlay requires its working-media fixture.' >&2
    exit 1
  }
  test -r "${SCENARIO_DIR}/network-syllabus-reference-rehearsal.php" || {
    printf '%s\n' 'The Network-reference overlay requires its syllabus-reference fixture.' >&2
    exit 1
  }
  test -r "${SCENARIO_DIR}/network-publication-reference-rehearsal.php" || {
    printf '%s\n' 'The Network-reference overlay requires its publication-reference fixture.' >&2
    exit 1
  }
  if [[ "${requested_scope}" = 'network-historical-owner-publication' ]]; then
    test -r "${SCENARIO_DIR}/network-historical-owner-publication-rehearsal.php" || {
      printf '%s\n' 'The historical owner publication scope requires its fixed native fixture.' >&2
      exit 1
    }
  fi
  if [[ "${requested_scope}" = 'network-media-adoption-authority' ]]; then
    test -r "${SCENARIO_DIR}/network-media-adoption-authority-rehearsal.php" || {
      printf '%s\n' 'The media adoption scope requires its fixed native fixture.' >&2
      exit 1
    }
  fi
  if [[ "${requested_scope}" = 'network-canonical-delivery' ]]; then
    test -r "${SCENARIO_DIR}/network-canonical-delivery-rehearsal.php" || {
      printf '%s\n' 'The canonical delivery scope requires its fixed native fixture.' >&2
      exit 1
    }
  fi
  if [[ "${requested_scope}" = 'network-shared-root-publication' ]]; then
    shared_network_dir="${FL_EDITORIAL_NETWORK_FIXTURE_PLUGIN_DIR:-${PROJECT_ROOT}/../iarf_network/wp-content/plugins/iarf-network}"
    for fixture in "${SCENARIO_DIR}/network-shared-root-publication-rehearsal.php" "${SCRIPT_DIR}/class-editorial-shared-root-db.php"; do
      test -r "${fixture}" || {
        printf '%s\n' 'The shared-root publication scope requires its fixed native fixtures.' >&2
        exit 1
      }
    done
    test -r "${shared_network_dir}/inc/lms/services/class-publication-service.php" && test -r "${shared_network_dir}/inc/lms/services/class-course-service.php" && test -r "${PROJECT_ROOT}/free-library/includes/services/class-free-library-lms-projection-service.php" || {
      printf '%s\n' 'The shared-root publication scope requires the actual Network and Library projection declarations.' >&2
      exit 1
    }
  fi
  if [[ "${requested_scope}" = 'network-publication-inverse-retention' ]]; then
    for fixture in "${SCENARIO_DIR}/network-publication-inverse-retention-rehearsal.php" "${SCRIPT_DIR}/class-editorial-publication-inverse-db.php"; do
      test -r "${fixture}" || {
        printf '%s\n' 'The publication inverse scope requires its fixed native fixtures.' >&2
        exit 1
      }
    done
  fi
  if [[ "${requested_scope}" = 'network-publication-persistence' ]]; then
    for fixture in "${SCENARIO_DIR}/network-publication-persistence-rehearsal.php" "${SCRIPT_DIR}/class-editorial-publication-persistence-db.php"; do
      test -r "${fixture}" || {
        printf '%s\n' 'The publication persistence scope requires its fixed native fixtures.' >&2
        exit 1
      }
    done
  fi
  if [[ "${requested_scope}" = 'network-publication-transaction-admission' ]]; then
    test -r "${SCENARIO_DIR}/network-media-transaction-admission-rehearsal.php" || {
      printf '%s\n' 'The publication admission scope requires its shared native fixture.' >&2
      exit 1
    }
  fi
  if [[ "${requested_scope}" = 'network-media-transaction-admission' ]]; then
    for fixture in "${SCENARIO_DIR}/network-media-transaction-admission-rehearsal.php" "${SCENARIO_DIR}/network-media-transaction-completion-rehearsal.php" "${SCRIPT_DIR}/class-editorial-media-transaction-db.php"; do
      test -r "${fixture}" || {
        printf '%s\n' 'The media transaction scope requires its native fixtures.' >&2
        exit 1
      }
    done
  fi
  if [[ "${requested_scope}" = 'network-publication-withdrawal' ]]; then
    for fixture in "${SCENARIO_DIR}/network-publication-withdrawal-rehearsal.php" "${SCENARIO_DIR}/network-course-deletion-reference-rehearsal.php" "${SCRIPT_DIR}/class-editorial-publication-withdrawal-db.php"; do
      test -r "${fixture}" || {
        printf '%s\n' 'The withdrawal scope requires its native fixture.' >&2
        exit 1
      }
    done
  fi
  network_root="${PROJECT_ROOT}/../iarf_network"
  # A frozen declaration artifact makes the pair reproducible during sibling work.
  network_plugin_dir="${FL_EDITORIAL_NETWORK_FIXTURE_PLUGIN_DIR:-${network_root}/wp-content/plugins/iarf-network}"
  if [[ "${requested_scope}" = 'network-owned-marker-maintenance' || "${requested_scope}" = 'network-owned-marker-cli' || "${requested_scope}" = 'network-owned-alias-maintenance' ]]; then
    test -r "${SCENARIO_DIR}/network-owned-marker-maintenance-rehearsal.php" && test -r "${network_plugin_dir}/inc/lms/services/class-library-marker-maintenance-service.php" || {
      printf '%s\n' 'The owned-marker scope requires its fixed fixture and maintenance declaration.' >&2
      exit 1
    }
  fi
  if [[ "${requested_scope}" = 'network-owned-marker-cli' || "${requested_scope}" = 'network-owned-alias-maintenance' ]]; then
    test -r "${SCENARIO_DIR}/network-owned-marker-cli-rehearsal.php" && test -r "${network_plugin_dir}/inc/lms/class-lms-library-owned-marker-command.php" || {
      printf '%s\n' 'The owned-marker CLI scope requires its fixed fixture and registration file.' >&2
      exit 1
    }
  fi
  for dependency in helpers/lms-db-installer.php services/class-access-policy.php services/class-localization-service.php services/class-library-authoring-gateway.php staff/class-course-staff-repository.php services/class-translation-invitation-service.php services/class-source-subtitle-revision-service.php services/class-iarf-lms-source-subtitle-revision-authority.php; do
    test -r "${network_plugin_dir}/inc/lms/${dependency}" || {
      printf '%s\n' 'The Network-reference scope requires the sibling LMS sources.' >&2
      exit 1
    }
  done
  if [[ "${requested_scope}" = 'network-cross-reference-authority' ]]; then
    test -r "${network_plugin_dir}/inc/helpers.php" && test -r "${SCENARIO_DIR}/network-cross-reference-authority-rehearsal.php" || {
      printf '%s\n' 'The cross-reference scope requires actual Network helpers and its native fixture.' >&2
      exit 1
    }
  fi
  if [[ "${requested_scope}" = 'network-retained-reconciliation' ]]; then
    test -r "${network_plugin_dir}/inc/lms/class-lms-migration-command.php" || {
      printf '%s\n' 'The retained-reconciliation scope requires the actual Network command.' >&2
      exit 1
    }
  fi
  if [[ "${requested_scope}" = 'network-import-atomic' || "${requested_scope}" = 'network-contributor-classification' ]]; then
    test -r "${network_plugin_dir}/inc/class-database-transaction-control.php" || {
      printf '%s\n' 'The import-atomic scope requires the shared Network transaction declaration.' >&2
      exit 1
    }
    for dependency in services/class-course-service.php services/class-course-deletion-service.php services/class-library-import-eligibility.php services/class-contributor-service.php services/class-contributor-classification-admission.php services/class-enrollment-service.php services/class-permalink-service.php services/class-iarf-lms-library-import-credit-admission.php; do
      test -r "${network_plugin_dir}/inc/lms/${dependency}" || {
        printf '%s\n' 'The import-atomic scope requires the actual Network import declarations.' >&2
        exit 1
      }
    done
  fi
  if [[ -n "${FL_EDITORIAL_NETWORK_FIXTURE_PLUGIN_DIR:-}" ]]; then
    # Snapshot content is proved by its parent receipt, not the sibling Git HEAD.
    network_source_revision='frozen-artifact'
    network_source_dirty=1
  else
    network_source_revision="$(git -C "${network_root}" rev-parse HEAD)"
    if [ -n "$(git -C "${network_root}" status --porcelain -- wp-content/plugins/iarf-network/inc/lms)" ]; then
      network_source_dirty=1
    fi
  fi
  compose_files+=(--file "${SCENARIO_DIR}/network-reference-deletion.compose.yml")
fi
if [[ "${requested_scope}" = 'youtube-conversion-cli' ]]; then
  compose_files+=(--file "${SCRIPT_DIR}/youtube-conversion-cli.compose.yml")
fi
if [[ "${requested_scope}" = 'network-owned-marker-cli' || "${requested_scope}" = 'network-owned-alias-maintenance' ]]; then
  compose_files+=(--file "${SCENARIO_DIR}/network-owned-marker-cli.compose.yml")
fi
if [[ "${requested_scope}" = 'network-owned-alias-maintenance' ]]; then
  test -r "${SCENARIO_DIR}/network-owned-youtube-alias-rehearsal.php" || {
    printf '%s\n' 'The owned-alias scope requires its fixed native fixture.' >&2
    exit 1
  }
  test -r "${SCENARIO_DIR}/network-owned-maintenance-witness-rehearsal.php" || {
    printf '%s\n' 'The owned-alias scope requires its finite owner-witness fixture.' >&2
    exit 1
  }
  for declaration in services/class-library-owned-maintenance-service.php services/class-library-youtube-alias-retirement-service.php class-lms-library-owned-youtube-alias-command.php; do
    test -r "${network_plugin_dir}/inc/lms/${declaration}" || {
      printf '%s\n' 'The owned-alias scope requires its fixed Network declarations.' >&2
      exit 1
    }
  done
  compose_files+=(--file "${SCENARIO_DIR}/network-owned-alias-maintenance.compose.yml")
fi
if [[ "${requested_scope}" = 'language-registry-save' ]]; then
  language_registry_network_dir="${PROJECT_ROOT}/../iarf_network/wp-content/plugins/iarf-network"
  test -r "${SCENARIO_DIR}/language-registry-save-rehearsal.php" \
    && test -r "${SCENARIO_DIR}/language-registry-save.compose.yml" \
    && test -r "${language_registry_network_dir}/inc/lms/services/class-language-registry.php" \
    && test -r "${language_registry_network_dir}/inc/class-database-transaction-control.php" || {
      printf '%s\n' 'The language-registry scope requires its fixed fixture and the two passive Network declarations.' >&2
      exit 1
    }
  compose_files+=(--file "${SCENARIO_DIR}/language-registry-save.compose.yml")
fi
readonly -a compose_files
readonly network_plugin_dir language_registry_network_dir network_source_revision network_source_dirty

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
  project="flecmd-$(random_hex 6)"
  if [[ ! "${project}" =~ ^flecmd-[a-f0-9]{12}$ ]]; then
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
  env_file="$(mktemp "${tmp_base}/free-library-editorial-command-rehearsal.env.XXXXXX")"
  log_file="${tmp_base}/free-library-editorial-command-${project}.log"
  local db_name db_user db_password db_root_password
  db_name="fl_editorial_$(random_hex 4)"
  db_user="fl_editorial_user_$(random_hex 3)"
  db_password="$(random_hex 24)"
  db_root_password="$(random_hex 24)"
  local keep_log=0

  cat >"${env_file}" <<EOF
FL_EDITORIAL_DB_IMAGE=${db_image}
FL_EDITORIAL_DB_ENGINE=${database}
FL_EDITORIAL_DB_NAME=${db_name}
FL_EDITORIAL_DB_USER=${db_user}
FL_EDITORIAL_DB_PASSWORD=${db_password}
FL_EDITORIAL_DB_ROOT_PASSWORD=${db_root_password}
FL_EDITORIAL_PLUGIN_DIR=${PROJECT_ROOT}/free-library
FL_EDITORIAL_FIXTURE=${FIXTURE_FILE}
FL_EDITORIAL_BOOTSTRAP_CAPTION_FIXTURE=${SCRIPT_DIR}/bootstrap-caption-read-rehearsal.php
FL_EDITORIAL_BIBLIOGRAPHIC_STORAGE_FIXTURE=${BIBLIOGRAPHIC_STORAGE_FIXTURE}
FL_EDITORIAL_YOUTUBE_STORAGE_FIXTURE=${YOUTUBE_STORAGE_FIXTURE}
FL_EDITORIAL_NATIVE_STATE_FIXTURE=${SCRIPT_DIR}/editorial-native-state.php
FL_EDITORIAL_READ_ONLY_STORAGE_FIXTURE=${SCRIPT_DIR}/read-only-media-storage-rehearsal.php
FL_EDITORIAL_YOUTUBE_CLI_FIXTURE=${SCRIPT_DIR}/youtube-conversion-cli-rehearsal.php
FL_EDITORIAL_WP_CLI_PHAR=${conversion_cli_phar}
FL_EDITORIAL_TOC_RACE_FIXTURE=${SCRIPT_DIR}/toc-author-guard-races.php
FL_EDITORIAL_YOUTUBE_RECONCILIATION_FIXTURE=${SCRIPT_DIR}/youtube-reconciliation-rehearsal.php
FL_EDITORIAL_YOUTUBE_PLAN_FIXTURE=${SCRIPT_DIR}/youtube-conversion-plan-rehearsal.php
FL_EDITORIAL_YOUTUBE_APPLY_CORE_FIXTURE=${SCRIPT_DIR}/youtube-conversion-apply-core-rehearsal.php
FL_EDITORIAL_TOC_TRANSACTION_FIXTURE=${SCRIPT_DIR}/version-toc-transaction-rehearsal.php
FL_EDITORIAL_ITEM_DELETION_FIXTURE=${SCRIPT_DIR}/item-deletion-transaction-rehearsal.php
FL_EDITORIAL_ITEM_SHARING_FIXTURE=${SCRIPT_DIR}/item-sharing-transaction-rehearsal.php
FL_EDITORIAL_SHARE_NOTIFICATION_FIXTURE=${SCRIPT_DIR}/share-notification-rehearsal.php
FL_EDITORIAL_STALE_MARKER_FIXTURE=${SCRIPT_DIR}/class-editorial-stale-marker-db.php
FL_EDITORIAL_PARENT_DATE_FIXTURE=${SCRIPT_DIR}/class-editorial-parent-date-db.php
FL_EDITORIAL_HIERARCHY_REFERENCE_FIXTURE=${SCRIPT_DIR}/class-editorial-hierarchy-reference-db.php
FL_EDITORIAL_CANONICAL_SUBTITLE_FIXTURE=${SCRIPT_DIR}/class-editorial-canonical-subtitle-db.php
FL_EDITORIAL_SUBTITLE_REFERENCE_FIXTURE=${SCRIPT_DIR}/subtitle-reference-completion-rehearsal.php
FL_EDITORIAL_COMMENT_OWNERSHIP_FIXTURE=${SCRIPT_DIR}/class-editorial-comment-ownership-db.php
FL_EDITORIAL_COMMON_COVER_FIXTURE=${SCRIPT_DIR}/class-editorial-common-cover-db.php
FL_EDITORIAL_CANONICAL_AUTHOR_PHOTO_FIXTURE=${SCRIPT_DIR}/canonical-author-photo-rehearsal.php
FL_EDITORIAL_PDF_COVER_IDENTITY_FIXTURE=${SCRIPT_DIR}/item-pdf-cover-identity-rehearsal.php
FL_EDITORIAL_PERIODICAL_PERSISTENCE_FIXTURE=${SCRIPT_DIR}/periodical-canonical-persistence-rehearsal.php
FL_EDITORIAL_MEDIA_FINALIZER_FIXTURE=${SCRIPT_DIR}/class-editorial-media-finalizer-db.php
FL_EDITORIAL_CAPTION_COORDINATION_FIXTURE=${SCRIPT_DIR}/published-caption-coordination-rehearsal.php
FL_EDITORIAL_CAPTION_COORDINATION_DB=${SCRIPT_DIR}/class-editorial-caption-coordination-db.php
FL_EDITORIAL_HISTORICAL_IMAGE_MARKER_FIXTURE=${HISTORICAL_IMAGE_MARKER_FIXTURE}
FL_EDITORIAL_SOURCE_REVISION=${source_revision}
FL_EDITORIAL_SOURCE_DIRTY=${source_dirty}
FL_EDITORIAL_REHEARSAL_SCOPE=${requested_scope}
FL_EDITORIAL_NETWORK_PLUGIN_DIR=${network_plugin_dir}
FL_EDITORIAL_LANGUAGE_REGISTRY_NETWORK_DIR=${language_registry_network_dir}
FL_EDITORIAL_LANGUAGE_REGISTRY_FIXTURE=${SCENARIO_DIR}/language-registry-save-rehearsal.php
FL_EDITORIAL_NETWORK_FIXTURE=${SCENARIO_DIR}/network-reference-deletion-rehearsal.php
FL_EDITORIAL_CANONICAL_SUBTITLE_RETIREMENT_FIXTURE=${SCRIPT_DIR}/canonical-subtitle-reference-retirement-rehearsal.php
FL_EDITORIAL_NETWORK_WORKING_MEDIA_REFERENCE_FIXTURE=${SCENARIO_DIR}/network-working-media-reference-rehearsal.php
FL_EDITORIAL_NETWORK_SYLLABUS_REFERENCE_FIXTURE=${SCENARIO_DIR}/network-syllabus-reference-rehearsal.php
FL_EDITORIAL_NETWORK_SUBTITLE_FINALIZATION_FIXTURE=${SCENARIO_DIR}/network-subtitle-finalization-rehearsal.php
FL_EDITORIAL_PREPARED_SOURCE_SUBTITLE_AUTHORITY_FIXTURE=${SCRIPT_DIR}/prepared-source-subtitle-authority-rehearsal.php
FL_EDITORIAL_NETWORK_PUBLICATION_REFERENCE_FIXTURE=${SCENARIO_DIR}/network-publication-reference-rehearsal.php
FL_EDITORIAL_NETWORK_SNAPSHOT_FIXTURE=${SCENARIO_DIR}/network-reference-snapshot-rehearsal.php
FL_EDITORIAL_NETWORK_RECONCILIATION_FIXTURE=${SCENARIO_DIR}/network-retained-reconciliation-rehearsal.php
FL_EDITORIAL_NETWORK_IMPORT_FIXTURE=${SCENARIO_DIR}/network-import-atomic-rehearsal.php
FL_EDITORIAL_NETWORK_IMPORT_TYPE_FIXTURE=${SCENARIO_DIR}/network-import-type-rehearsal.php
FL_EDITORIAL_NETWORK_IMPORT_CREDIT_FIXTURE=${SCENARIO_DIR}/network-import-credit-rehearsal.php
FL_EDITORIAL_NETWORK_IMPORT_CREDIT_RACE_FIXTURE=${SCENARIO_DIR}/network-import-credit-races.php
FL_EDITORIAL_NETWORK_INSTRUCTOR_PROJECTION_FIXTURE=${SCENARIO_DIR}/network-instructor-projection-rehearsal.php
FL_EDITORIAL_NETWORK_CONTRIBUTOR_ENROLLMENT_FIXTURE=${SCENARIO_DIR}/network-contributor-enrollment-rehearsal.php
FL_EDITORIAL_NETWORK_CONTRIBUTOR_CLASSIFICATION_FIXTURE=${SCENARIO_DIR}/network-contributor-classification-rehearsal.php
FL_EDITORIAL_NETWORK_CONTRIBUTOR_PROFILE_FIXTURE=${SCENARIO_DIR}/network-contributor-profile-rehearsal.php
FL_EDITORIAL_NETWORK_WITHDRAWAL_FIXTURE=${SCENARIO_DIR}/network-publication-withdrawal-rehearsal.php
FL_EDITORIAL_NETWORK_COURSE_DELETION_REFERENCE_FIXTURE=${SCENARIO_DIR}/network-course-deletion-reference-rehearsal.php
FL_EDITORIAL_NETWORK_WITHDRAWAL_DB=${SCRIPT_DIR}/class-editorial-publication-withdrawal-db.php
FL_EDITORIAL_NETWORK_MEDIA_ADMISSION_FIXTURE=${SCENARIO_DIR}/network-media-transaction-admission-rehearsal.php
FL_EDITORIAL_NETWORK_MEDIA_COMPLETION_FIXTURE=${SCENARIO_DIR}/network-media-transaction-completion-rehearsal.php
FL_EDITORIAL_NETWORK_MEDIA_COMPLETION_DB=${SCRIPT_DIR}/class-editorial-media-transaction-db.php
FL_EDITORIAL_NETWORK_PUBLICATION_PERSISTENCE_FIXTURE=${SCENARIO_DIR}/network-publication-persistence-rehearsal.php
FL_EDITORIAL_NETWORK_PUBLICATION_PERSISTENCE_DB=${SCRIPT_DIR}/class-editorial-publication-persistence-db.php
FL_EDITORIAL_NETWORK_PUBLICATION_INVERSE_FIXTURE=${SCENARIO_DIR}/network-publication-inverse-retention-rehearsal.php
FL_EDITORIAL_NETWORK_PUBLICATION_INVERSE_DB=${SCRIPT_DIR}/class-editorial-publication-inverse-db.php
FL_EDITORIAL_NETWORK_CANONICAL_DELIVERY_FIXTURE=${SCENARIO_DIR}/network-canonical-delivery-rehearsal.php
FL_EDITORIAL_NETWORK_MEDIA_ADOPTION_FIXTURE=${SCENARIO_DIR}/network-media-adoption-authority-rehearsal.php
FL_EDITORIAL_NETWORK_HISTORICAL_OWNER_FIXTURE=${SCENARIO_DIR}/network-historical-owner-publication-rehearsal.php
FL_EDITORIAL_NETWORK_SHARED_ROOT_FIXTURE=${SCENARIO_DIR}/network-shared-root-publication-rehearsal.php
FL_EDITORIAL_NETWORK_SHARED_ROOT_DB=${SCRIPT_DIR}/class-editorial-shared-root-db.php
FL_MEDIA_ADOPTION_EXPECT_PREIMAGE=${media_adoption_preimage}
FL_EDITORIAL_NETWORK_CROSS_REFERENCE_FIXTURE=${SCENARIO_DIR}/network-cross-reference-authority-rehearsal.php
FL_EDITORIAL_NETWORK_OWNED_MARKER_FIXTURE=${SCENARIO_DIR}/network-owned-marker-maintenance-rehearsal.php
FL_EDITORIAL_NETWORK_OWNED_MARKER_CLI_FIXTURE=${SCENARIO_DIR}/network-owned-marker-cli-rehearsal.php
FL_EDITORIAL_NETWORK_OWNED_ALIAS_FIXTURE=${SCENARIO_DIR}/network-owned-youtube-alias-rehearsal.php
FL_EDITORIAL_NETWORK_OWNED_WITNESS_FIXTURE=${SCENARIO_DIR}/network-owned-maintenance-witness-rehearsal.php
FL_CROSS_REFERENCE_EXPECT_PREIMAGE=${cross_reference_preimage}
FL_EDITORIAL_NETWORK_SOURCE_REVISION=${network_source_revision}
FL_EDITORIAL_NETWORK_SOURCE_DIRTY=${network_source_dirty}
EOF

  compose() {
    docker compose --project-name "${project}" --env-file "${env_file}" "${compose_files[@]}" "$@"
  }

  # shellcheck disable=SC2329
  cleanup_engine() {
    local status=$?
    local cleanup_status=0
    trap - EXIT INT TERM HUP
    if [[ "${status}" -ne 0 && "${retain_failed_engine}" = '1' ]]; then
      # Explicit diagnostic reuse keeps the exact owned database and private
      # connection file. A reused run is diagnostic; acceptance starts fresh.
      chmod 0600 -- "${env_file}" "${log_file}" 2>/dev/null || true
      printf 'Retained disposable diagnostic engine: project=%s; env=%s; log=%s\n' "${project}" "${env_file}" "${log_file}" >&2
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
      printf 'Editorial rehearsal cleanup was incomplete (project=%s).\n' "${project}" >&2
      exit 1
    fi
    exit "${status}"
  }
  trap cleanup_engine EXIT
  trap 'exit 130' INT
  trap 'exit 143' TERM

  printf 'Starting editorial command rehearsal (%s; project=%s).\n' "${database}" "${project}" >&2
  if ! compose up --detach db wordpress >"${log_file}" 2>&1; then
    printf 'Compose startup failed (project=%s; inspect %s).\n' "${project}" "${log_file}" >&2
    compose logs --no-color --tail=100 db wordpress >>"${log_file}" 2>&1 || true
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

  # Disposable-only metadata access proves real lock waits in the native races.
  # No production grant or application privilege requirement is implied.
  if [ "${requested_scope}" != 'network-reference-deletion' ]; then
    # shellcheck disable=SC2016
    if ! compose exec --no-TTY db sh -eu -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" "$1" --batch --skip-column-names -uroot -e "GRANT PROCESS ON *.* TO '\''$MYSQL_USER'\''@'\''%'\''"' sh "${db_client}" >>"${log_file}" 2>&1; then
      printf 'Disposable lock-wait metadata grant failed (project=%s; inspect %s).\n' "${project}" "${log_file}" >&2
      return 1
    fi
  fi

  # Only these disposable failure-injection scopes create native SQL triggers.
  # MySQL binary logging otherwise requires SUPER for CREATE TRIGGER. Admit
  # fixture-owned triggers without granting the application that privilege.
  if [[ "${requested_scope}" = 'source-subtitle-revisions' || "${requested_scope}" = 'network-reference-deletion' || "${requested_scope}" = 'network-owned-marker-maintenance' || "${requested_scope}" = 'network-owned-marker-cli' || "${requested_scope}" = 'network-owned-alias-maintenance' ]]; then
    local trigger_admission
    # shellcheck disable=SC2016
    if ! trigger_admission="$(compose exec --no-TTY db sh -eu -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" "$1" --batch --skip-column-names -uroot -e "SET GLOBAL log_bin_trust_function_creators=1; SELECT @@GLOBAL.log_bin_trust_function_creators"' sh "${db_client}" 2>>"${log_file}")" || [ "${trigger_admission}" != '1' ]; then
      printf 'Disposable native-trigger admission failed (project=%s; inspect %s).\n' "${project}" "${log_file}" >&2
      return 1
    fi
    printf 'Disposable native-trigger admission verified.\n' >>"${log_file}"
  fi

  # A hang guard, not a speed check. With the database in memory the all scope
  # needs about 90 s of fixture time on a quiet workstation; at load 42 it
  # outran 120 s (20 Dec 2026). Each family's own races are bounded, the family
  # lines show where a run stopped, and the sessions are recorded before the limit.
  local fixture_timeout=300s
  # Import races and the expanded reference/finalization census need a longer
  # aggregate allowance on a cold disposable database.
  # Individual lock/race deadlines remain independently bounded in each fixture.
  if [[ "${requested_scope}" = 'network-import-atomic' || "${requested_scope}" = 'network-reference-deletion' || "${requested_scope}" = 'source-subtitle-revisions' ]]; then
    fixture_timeout=300s
  fi
  # The import scope stopped at admission until the host's course-import fix
  # (December 2026); run to completion it outgrew 300 s on a loaded workstation.
  if [[ "${requested_scope}" = 'network-import-atomic' ]]; then
    fixture_timeout=600s
  fi
  # A metadata lock wait (DDL behind another connection's open transaction)
  # otherwise waits for a year and turns a failing family into a silent hang.
  # shellcheck disable=SC2016
  if ! compose exec --no-TTY db sh -eu -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" "$1" --batch --skip-column-names -uroot -e "SET GLOBAL lock_wait_timeout=90"' sh "${db_client}" >>"${log_file}" 2>&1; then
    printf 'Disposable metadata lock timeout could not be set (project=%s; inspect %s).\n' "${project}" "${log_file}" >&2
    return 1
  fi

  # Shortly before the time limit, record what the database is doing, while the
  # fixture's connections still exist; it joins the log only if the run fails.
  local sessions_file="${log_file}.sessions"
  local limit_seconds=${fixture_timeout%s}
  (
    sleeper=''
    trap 'kill "${sleeper}" 2>/dev/null; exit 0' TERM
    sleep "$((limit_seconds - 10))" &
    sleeper=$!
    wait "${sleeper}"
    # Bounded: the trap above waits for a foreground command, so a stalled
    # diagnostic would otherwise hold the runner after the fixture's limit.
    # shellcheck disable=SC2016
    timeout --kill-after=2s 20s docker compose --project-name "${project}" --env-file "${env_file}" "${compose_files[@]}" exec --no-TTY db sh -eu -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" "$1" -uroot -e "SHOW FULL PROCESSLIST; SHOW ENGINE INNODB STATUS\G"' sh "${db_client}" >"${sessions_file}" 2>&1 || true
  ) </dev/null >/dev/null 2>&1 &
  local watchdog_pid=$!
  local fixture_status=0
  timeout --signal=TERM --kill-after=5s "${fixture_timeout}" docker compose --project-name "${project}" --env-file "${env_file}" "${compose_files[@]}" run --rm --no-deps fixture >>"${log_file}" 2>&1 || fixture_status=$?
  kill "${watchdog_pid}" 2>/dev/null || true
  wait "${watchdog_pid}" 2>/dev/null || true
  if [ "${fixture_status}" -ne 0 ]; then
    printf 'Editorial fixture failed (project=%s; exit=%s; inspect %s).\n' "${project}" "${fixture_status}" "${log_file}" >&2
    if [ -s "${sessions_file}" ]; then
      printf '%s\n' '--- Database sessions 10 s before the time limit ---' >>"${log_file}"
      cat -- "${sessions_file}" >>"${log_file}"
    fi
    rm -f -- "${sessions_file}"
    compose logs --no-color db wordpress fixture >>"${log_file}" 2>&1 || true
    return 1
  fi
  rm -f -- "${sessions_file}"

  local result_line
  result_line="$(tail -n 1 -- "${log_file}")"
  if [[ ! "${result_line}" =~ ^\{.*\}$ ]]; then
    printf 'Editorial fixture returned no compact JSON result (project=%s; inspect %s).\n' "${project}" "${log_file}" >&2
    return 1
  fi
  printf '%s\n' "${result_line}"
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
  rehearsal_skip_exit "${skipped_families[@]}"
)

for database in "${databases[@]}"; do
  run_engine "${database}"
done
