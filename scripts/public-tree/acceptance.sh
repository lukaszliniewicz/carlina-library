#!/usr/bin/env bash
# Run the public tree's contract CI jobs against an exported ref.
#
# Usage:
#   scripts/public-tree/acceptance.sh [ref] [job ...]
#
# ref defaults to HEAD. With no job names every job the exported ref's
# .github/workflows/quality.yml defines runs; naming jobs runs only those,
# and a named job the ref does not define is an error.
#
# The ref is exported to a fresh temporary directory outside the repository.
# Each job then runs in its own clean copy of that export, made a Git
# repository first so steps that list tracked files see what a public
# checkout sees. Steps that need GitHub-only facilities are skipped and
# listed, and a local Node or PHP that differs from the matrix entry is
# reported before it is used.
#
# The job functions below hold the step list in workflow order; keep them in
# step with .github/workflows/quality.yml.
# The job step functions are invoked indirectly through run_step, and cleanup
# through a trap, so shellcheck cannot see their call sites.
# shellcheck disable=SC2329
set -uo pipefail

SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
readonly SCRIPT_DIR
PROJECT_ROOT="$(cd -- "${SCRIPT_DIR}/../.." && pwd)"
readonly PROJECT_ROOT

JOBS=(shell-workflow node-contracts php-contracts production-artifact public-tree-guard)

usage() {
    sed -n '2,20p' "${BASH_SOURCE[0]}" | sed 's/^# \{0,1\}//' >&2
}

REF=HEAD
if [ "$#" -gt 0 ]; then
    case "$1" in
        -h | --help)
            usage
            exit 0
            ;;
        -*)
            printf 'Unknown option: %s\n' "$1" >&2
            usage
            exit 2
            ;;
    esac
    REF=$1
    shift
fi
SELECTED_JOBS=("$@")
DEFAULT_JOBS=0
if [ "${#SELECTED_JOBS[@]}" -eq 0 ]; then
    SELECTED_JOBS=("${JOBS[@]}")
    DEFAULT_JOBS=1
fi

NODE_BIN="${NODE_BIN:-node}"
PHP_BIN="${PHP_BIN:-php}"
NODE_VERSION="$("${NODE_BIN}" --version 2>/dev/null || true)"
NODE_MAJOR="${NODE_VERSION#v}"
NODE_MAJOR="${NODE_MAJOR%%.*}"
PHP_VERSION="$("${PHP_BIN}" -r 'echo PHP_MAJOR_VERSION, ".", PHP_MINOR_VERSION;' 2>/dev/null || true)"

# The workflows download a verified WP-CLI; locally, name one in
# FREE_LIBRARY_WP_CLI (IARF_WP_CLI stays accepted) for the i18n steps.
WP_CLI="${FREE_LIBRARY_WP_CLI:-${IARF_WP_CLI:-}}"
if [ -n "${WP_CLI}" ] && [ -f "${WP_CLI}" ]; then
    export FREE_LIBRARY_WP_CLI="${WP_CLI}"
    export IARF_WP_CLI="${WP_CLI}"
fi

WORK_ROOT="$(mktemp -d "${TMPDIR:-/tmp}/free-library-public-acceptance.XXXXXX")"
readonly WORK_ROOT

# The runners' PHP has the PCRE JIT on; some distributions build PHP with it
# off. Add it after the machine's own ini files so the contracts see the same
# regular-expression engine as CI.
mkdir -p "${WORK_ROOT}/php-ini"
printf 'pcre.jit=1\n' >"${WORK_ROOT}/php-ini/zz-acceptance.ini"
export PHP_INI_SCAN_DIR=":${WORK_ROOT}/php-ini"
EXPORT_DIR="${WORK_ROOT}/export"
readonly EXPORT_DIR

cleanup() {
    rm -rf -- "${WORK_ROOT}"
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
trap 'exit 129' HUP

PASS_COUNT=0
FAIL_COUNT=0
SKIP_COUNT=0
FAILED_STEPS=''
JOB_LABEL=''
JOB_DIR=''

step_line() {
    local status=$1 label=$2 detail=$3
    printf '[%-4s] %s :: %s%s\n' "${status}" "${JOB_LABEL}" "${label}" "${detail}"
}

run_step() {
    local label=$1
    shift
    # Not part of a || list: errexit inside the subshell must stop a
    # multi-command step at its first failure.
    (
        cd -- "${JOB_DIR}" || exit 1
        set -e
        "$@"
    )
    local status=$?
    if [ "${status}" -eq 0 ]; then
        PASS_COUNT=$((PASS_COUNT + 1))
        step_line ok "${label}" ' (exit 0)'
    else
        FAIL_COUNT=$((FAIL_COUNT + 1))
        FAILED_STEPS="${FAILED_STEPS}${JOB_LABEL} :: ${label}"$'\n'
        step_line FAIL "${label}" " (exit ${status})"
    fi
}

skip_step() {
    local label=$1 reason=$2
    SKIP_COUNT=$((SKIP_COUNT + 1))
    step_line skip "${label}" " (${reason})"
}

note() {
    printf '[note] %s :: %s\n' "${JOB_LABEL}" "$1"
}

# The job names of the workflow in the export. The script's job list mirrors
# the current workflow, but an older ref may define fewer jobs (or steps for
# files it does not carry), so what the ref defines decides what can run.
workflow_jobs() {
    sed -n '/^jobs:[[:space:]]*$/,/^[^[:space:]]/ {
        s/^    \([A-Za-z0-9_-]*\):[[:space:]]*$/\1/p
    }' "${EXPORT_DIR}/.github/workflows/quality.yml" 2>/dev/null
}

job_defined() {
    workflow_jobs | grep -qx -- "$1"
}

prepare_job() {
    local name=$1 variant=$2
    JOB_LABEL="${name}"
    if [ -n "${variant}" ]; then
        JOB_LABEL="${name} (${variant})"
    fi
    JOB_DIR="${WORK_ROOT}/${name}"
    if [ -n "${variant}" ]; then
        JOB_DIR="${JOB_DIR}-${variant}"
    fi
    mkdir -p -- "${JOB_DIR}"
    cp -R -- "${EXPORT_DIR}/." "${JOB_DIR}/"
    # A public checkout is a Git repository. The documentation audit and the
    # format gate list tracked files, so the clean copy must be one too.
    # Forced add: the real checkout tracks these files even when .gitignore
    # would ignore them, such as committed build output.
    if ! (
        cd -- "${JOB_DIR}" &&
            git init --quiet &&
            git add -A -f &&
            git -c user.name='Public Tree Acceptance' \
                -c user.email='acceptance@example.invalid' \
                commit --quiet -m 'Exported public tree'
    ); then
        printf 'Could not prepare the Git checkout in %s\n' "${JOB_DIR}" >&2
        exit 1
    fi
}

# --- Steps shared by the workflow jobs -------------------------------------

step_npm_ci() {
    npm ci
}

# The workflow adds --with-deps, which installs system libraries with apt;
# here the machine provides them, so only the browsers are fetched.
step_playwright_browsers() {
    npx playwright install chromium firefox
}

step_npm_quality() {
    npm run quality
}

step_npm_node_contracts() {
    npm run test:node-contracts
}

step_shell_analysis() {
    local pinned_shellcheck=0.11.0 pinned_actionlint=1.7.12
    test "$(shellcheck --version | sed -n 's/^version: //p')" = "${pinned_shellcheck}"
    test "$(actionlint -version | sed -n '1p')" = "${pinned_actionlint}"
    # package.json holds the script list, and a contract test keeps it equal
    # to the workflow's.
    npm run check:shell
    npm run check:workflows
    python3 -B tests/integration/test-installed-publication-archive-inputs.py
    python3 -B -m unittest discover -s tests/integration/mcp-editor -p test_stage.py
}

step_composer_validate() {
    composer --working-dir=free-library validate --strict --no-check-publish
    composer --working-dir=tools/phpcs validate --strict --no-check-publish
}

step_composer_audit_runtime() {
    composer --working-dir=free-library audit --locked --no-dev
}

step_composer_install_runtime() {
    composer --working-dir=free-library install --no-interaction --no-progress --prefer-dist --no-dev
}

step_composer_install_phpstan() {
    composer --working-dir=tools/phpstan install --no-interaction --no-progress --prefer-dist
}

step_composer_audit_phpstan() {
    composer --working-dir=tools/phpstan audit --locked
}

step_composer_install_phpcs() {
    composer --working-dir=tools/phpcs install --no-interaction --no-progress --prefer-dist
}

step_composer_audit_phpcs() {
    composer --working-dir=tools/phpcs audit --locked
}

step_phpstan() {
    tools/phpstan/vendor/bin/phpstan analyse --configuration=tools/phpstan/phpstan.neon --memory-limit=768M --no-progress
    tools/phpstan/vendor/bin/phpstan analyse --configuration=tools/phpstan/phpstan-strict.neon --memory-limit=768M --no-progress
}

step_phpcs_ratchet() {
    node scripts/check-phpcs-baseline.mjs --check
}

step_verify_php_runtime() {
    composer --working-dir=free-library check-platform-reqs --no-dev
    php scripts/verify-library-runtime.php free-library
}

step_php_syntax() {
    find free-library tests \
        -path 'free-library/vendor' -prune -o \
        -type f -name '*.php' -print0 |
        xargs -0 -n1 php -l
}

step_php_contracts() {
    bash scripts/run-php-contracts.sh
}

step_composer_install_production() {
    composer --working-dir=free-library install --no-dev --no-interaction --no-progress --prefer-dist --no-plugins
}

step_composer_check_platform() {
    composer --working-dir=free-library check-platform-reqs --no-dev
}

step_remove_build() {
    rm -rf -- free-library/build
}

step_npm_build() {
    npm run build
}

step_npm_check_bundle() {
    npm run check:bundle
}

step_npm_check_portability() {
    npm run check:portability
}

step_npm_check_appearance() {
    npm run check:appearance
}

step_npm_i18n_compile() {
    npm run i18n:compile
}

step_release_archive() {
    bash scripts/build-release-archive.sh dist/free-library.zip
}

# The workflow checks a PR/push range against the repository; in the prepared
# export the whole single commit is the range, with a zero base.
step_guard() {
    node scripts/public-tree/guard.mjs \
        --tree --range "0000000000000000000000000000000000000000..HEAD"
}

# --- The workflow jobs -----------------------------------------------------

job_shell_workflow() {
    skip_step 'Check out source' 'actions/checkout is GitHub-only'
    skip_step 'Install pinned analysis binaries' "local shellcheck and actionlint are used, the step writes GITHUB_PATH"
    run_step 'Run shell and workflow analysis' step_shell_analysis
}

job_node_contracts() {
    local variant=$1
    if [ "${NODE_MAJOR}" != "${variant}" ]; then
        note "Node ${variant} is not available; running this matrix entry with Node ${NODE_VERSION}."
    fi
    skip_step 'Check out source' 'actions/checkout is GitHub-only'
    skip_step 'Set up Node' "using local Node ${NODE_VERSION}"
    skip_step 'Set up PHP for translation quality checks' "using local PHP ${PHP_VERSION}"
    skip_step 'Install gettext' 'gettext is provided by the machine'
    if [ -n "${WP_CLI}" ] && [ -f "${WP_CLI}" ]; then
        skip_step 'Install verified WP-CLI' "using the local WP-CLI at ${WP_CLI}"
    else
        skip_step 'Install verified WP-CLI' 'no local WP-CLI; set FREE_LIBRARY_WP_CLI if i18n steps need it'
    fi
    skip_step 'Set up pinned npm' "using local npm $(npm --version)"
    run_step 'Install locked Node dependencies' step_npm_ci
    run_step 'Install Playwright browsers' step_playwright_browsers
    # The deployment packaging contracts build a release archive, which needs
    # the Composer runtime the public export does not ship.
    run_step 'Install locked PHP runtime dependencies' step_composer_install_production
    run_step 'Run quality gates' step_npm_quality
    run_step 'Run Node contracts' step_npm_node_contracts
}

job_php_contracts() {
    local variant=$1
    if [ "${PHP_VERSION}" != "${variant}" ]; then
        note "PHP ${variant} is not available; running this matrix entry with PHP ${PHP_VERSION}."
    fi
    skip_step 'Check out source' 'actions/checkout is GitHub-only'
    skip_step 'Set up analysis Node' "using local Node ${NODE_VERSION}"
    skip_step 'Set up PHP' "using local PHP ${PHP_VERSION}"
    run_step 'Validate Composer metadata' step_composer_validate
    run_step 'Audit locked PHP runtime dependencies' step_composer_audit_runtime
    run_step 'Install locked PHP dependencies' step_composer_install_runtime
    run_step 'Install locked PHP static-analysis dependencies' step_composer_install_phpstan
    run_step 'Audit locked PHP static-analysis dependencies' step_composer_audit_phpstan
    run_step 'Install locked WordPress coding-standards dependencies' step_composer_install_phpcs
    run_step 'Audit locked WordPress coding-standards dependencies' step_composer_audit_phpcs
    run_step 'Run bounded PHPStan analysis' step_phpstan
    run_step 'Run WordPress security ratchet' step_phpcs_ratchet
    run_step 'Verify PHP platform and packaged runtime' step_verify_php_runtime
    run_step 'Check PHP syntax' step_php_syntax
    if command -v pdftohtml >/dev/null 2>&1 && command -v pdfinfo >/dev/null 2>&1; then
        skip_step 'Install Poppler for native PDF contracts' 'Poppler is provided by the machine'
    else
        skip_step 'Install Poppler for native PDF contracts' 'Poppler is missing and this script does not run apt'
    fi
    run_step 'Run PHP contracts' step_php_contracts
}

job_public_tree_guard() {
    skip_step 'Check out source' 'actions/checkout is GitHub-only'
    skip_step 'Set up Node' "using local Node ${NODE_VERSION}"
    run_step 'Guard the working tree and the pushed commits' step_guard
}

job_production_artifact() {
    skip_step 'Check out source' 'actions/checkout is GitHub-only'
    skip_step 'Set up Node' "using local Node ${NODE_VERSION}"
    skip_step 'Set up pinned npm' "using local npm $(npm --version)"
    skip_step 'Set up PHP' "using local PHP ${PHP_VERSION}"
    skip_step 'Install gettext' 'gettext is provided by the machine'
    if [ -n "${WP_CLI}" ] && [ -f "${WP_CLI}" ]; then
        skip_step 'Install verified WP-CLI' "using the local WP-CLI at ${WP_CLI}"
    else
        skip_step 'Install verified WP-CLI' 'no local WP-CLI; set FREE_LIBRARY_WP_CLI if i18n steps need it'
    fi
    run_step 'Install locked Node dependencies' step_npm_ci
    run_step 'Install locked PHP runtime dependencies' step_composer_install_production
    run_step 'Audit locked PHP runtime dependencies' step_composer_audit_runtime
    run_step 'Check PHP runtime platform requirements' step_composer_check_platform
    run_step 'Remove generated plugin build' step_remove_build
    run_step 'Build production assets' step_npm_build
    run_step 'Check production bundle budget' step_npm_check_bundle
    run_step 'Check production build portability' step_npm_check_portability
    run_step 'Check appearance configuration for the archive' step_npm_check_appearance
    run_step 'Compile translations for the archive' step_npm_i18n_compile
    run_step 'Build and verify production ZIP artifact' step_release_archive
}

run_selected_job() {
    case "$1" in
        shell-workflow)
            prepare_job shell-workflow ''
            job_shell_workflow
            ;;
        node-contracts)
            prepare_job node-contracts 22
            job_node_contracts 22
            rm -rf -- "${JOB_DIR}"
            prepare_job node-contracts 24
            job_node_contracts 24
            ;;
        php-contracts)
            prepare_job php-contracts 8.2
            job_php_contracts 8.2
            rm -rf -- "${JOB_DIR}"
            prepare_job php-contracts 8.5
            job_php_contracts 8.5
            ;;
        production-artifact)
            prepare_job production-artifact ''
            job_production_artifact
            ;;
        public-tree-guard)
            prepare_job public-tree-guard ''
            job_public_tree_guard
            ;;
        *)
            printf 'Unknown job: %s\n' "$1" >&2
            printf 'Jobs: %s\n' "${JOBS[*]}" >&2
            return 2
            ;;
    esac
    rm -rf -- "${JOB_DIR}"
}

printf 'Exporting %s from %s\n' "${REF}" "${PROJECT_ROOT}"
if ! node "${PROJECT_ROOT}/scripts/public-tree/export.mjs" "${EXPORT_DIR}" "${REF}"; then
    printf 'The export failed; no job can run.\n' >&2
    exit 1
fi
printf 'Node %s, PHP %s\n' "${NODE_VERSION:-missing}" "${PHP_VERSION:-missing}"

if [ "${DEFAULT_JOBS}" -eq 1 ]; then
    SELECTED_JOBS=()
    for job in "${JOBS[@]}"; do
        if job_defined "${job}"; then
            SELECTED_JOBS+=("${job}")
        else
            printf 'Skipping job %s: the workflow at %s does not define it.\n' "${job}" "${REF}"
        fi
    done
    if [ "${#SELECTED_JOBS[@]}" -eq 0 ]; then
        printf 'The workflow at %s defines none of the known jobs; nothing to run.\n' "${REF}" >&2
        exit 1
    fi
else
    for job in "${SELECTED_JOBS[@]}"; do
        if ! job_defined "${job}"; then
            printf 'Job %s is not defined by the workflow at %s.\n' "${job}" "${REF}" >&2
            exit 1
        fi
    done
fi

for selected in "${SELECTED_JOBS[@]}"; do
    # Call the dispatcher as a plain command: inside an `if !` condition Bash
    # suppresses errexit even in run_step's subshell, so a multi-command step
    # could fail and still report success.
    run_selected_job "${selected}"
    selected_status=$?
    if [ "${selected_status}" -ne 0 ]; then
        FAIL_COUNT=$((FAIL_COUNT + 1))
        FAILED_STEPS="${FAILED_STEPS}${selected} :: not run"$'\n'
    fi
done

printf '\nSummary: %s passed, %s failed, %s skipped\n' "${PASS_COUNT}" "${FAIL_COUNT}" "${SKIP_COUNT}"
if [ -n "${FAILED_STEPS}" ]; then
    printf 'Failed steps:\n%s' "${FAILED_STEPS}"
    exit 1
fi
exit 0
