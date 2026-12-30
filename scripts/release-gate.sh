#!/usr/bin/env bash
# Release gate for Carlina Library: every check a release needs, all failures
# reported together.
#
#   scripts/release-gate.sh --out <dir> [--only <step>[,<step>...]] [--serial]
#                           [--ci-run <run-id>]... [--migration-jobs <n>]
#                           [--patterns <file>] [--no-network]
#   scripts/release-gate.sh --list
#
# Steps run from a clean checkout of the commit to release and write one log
# each to <dir>/logs, with a line per step (status, seconds, last log line) in
# <dir>/summary.tsv. The gate does not stop at the first failure.
#
# Chromium on the host aborts its requests (ERR_NETWORK_CHANGED) whenever a
# network interface appears or goes, and every container start adds one, so no
# browser runs while other containers start or stop. The order is:
#   1. the static checks, then the browser suites, with nothing else running;
#   2. the other rehearsals, beside a lane that runs the migration rows without
#      a browser (MariaDB, WordPress 6.9), --migration-jobs at a time
#      (default 1, at most 2; --serial runs them in the main lane);
#   3. the migration rows with Chromium (the full MySQL rehearsal with the
#      browser journey, then the editor-save journey), one at a time, alone.
# Every migration row reads one frozen release archive. The MySQL row with
# Chromium is the plain MySQL rehearsal plus the browser journey, so there is
# no plain row.
#
# A browser suite or rehearsal that fails (not a static check or a migration
# row) runs once more, alone, at the end. If it then passes, the gate passes
# and lists it as flaky: name it in the release record, and fix a step that is
# flaky twice in a week.
#
# --ci-run reads one or more completed, successful "Release rehearsals" runs
# (.github/workflows/rehearsals.yml) whose head commit has the same tree as
# HEAD (a squash-merged release commit differs from the pull request head, so
# the tree, not the commit, is compared), and records every step that has a
# successful job of the same name there as passed by CI instead of running it.
# The run is verified with gh against the checkout's origin repository; a run
# that cannot be verified stops the gate as a usage error, never a silent
# fallback. Steps without such a job run locally, so without --ci-run the gate
# runs everything here, as before (the path for hot fixes and when CI is
# unavailable).
#
# After a failing gate, fix every finding, then rerun only the failed steps
# and those the fixes touch: --only takes their names as summary.tsv lists
# them (--list prints every step). Rerun everything when a fix reaches the
# build, the schema or composer.lock.
#
# The Network-reference rehearsals need a Network checkout at ../iarf_network.
# Without one the gate fails; --no-network skips them and the summary says the
# gate is incomplete. Their private scenarios come from the operations
# checkout (free_library_ops/tests/integration, beside this checkout or beside
# the main checkout of this worktree) when this checkout does not hold them.
# The YouTube conversion CLI scope needs WP-CLI from
# FL_EDITORIAL_WP_CLI_PATH or IARF_WP_CLI.
set -uo pipefail

script_dir=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)
script_path="${script_dir}/$(basename -- "${BASH_SOURCE[0]}")"

usage() {
	sed -n '2,/--list/p' "$0" | sed 's/^# \{0,1\}//'
}

out=''
only=''
serial=0
migration_jobs=1
patterns=''
no_network=0
ci_runs=()
list_mode=0
# An option that takes a value must have one: without errexit a bare
# "shift 2" fails silently, leaves the arguments unchanged and loops forever.
require_value() {
	if [ "$#" -lt 2 ]; then
		printf '%s needs a value.\n' "$1" >&2
		usage >&2
		exit 2
	fi
}
while [ "$#" -gt 0 ]; do
	case "$1" in
		--out) require_value "$@"; out=$2; shift 2 ;;
		--only) require_value "$@"; only=$2; shift 2 ;;
		--serial) serial=1; shift ;;
		--migration-jobs) require_value "$@"; migration_jobs=$2; shift 2 ;;
		--patterns) require_value "$@"; patterns=$2; shift 2 ;;
		--no-network) no_network=1; shift ;;
		--ci-run) require_value "$@"; ci_runs+=("$2"); shift 2 ;;
		--list) list_mode=1; shift ;;
		-h | --help) usage; exit 0 ;;
		*) printf 'Unknown argument: %s\n' "$1" >&2; usage >&2; exit 2 ;;
	esac
done
case "${migration_jobs}" in
	1 | 2) ;;
	*) printf '%s\n' '--migration-jobs takes 1 or 2.' >&2; exit 2 ;;
esac
for run_id in ${ci_runs[@]+"${ci_runs[@]}"}; do
	case "${run_id}" in
		'' | *[!0-9]*)
			printf 'Invalid --ci-run run id: %s (a numeric run id is expected).\n' "${run_id}" >&2
			exit 2
			;;
	esac
done
if [ "${list_mode}" -eq 0 ] && [ -z "${out}" ]; then
	usage >&2
	exit 2
fi

repo_root=$(git rev-parse --show-toplevel) || exit 2
cd -- "${repo_root}" || exit 2
head_sha=$(git rev-parse HEAD)

# --only takes the names --list prints. An unknown name would select no step
# (or silently drop one from a mixed list), and the gate could pass having run
# nothing, so reject every unknown name before any check starts.
if [ -n "${only}" ]; then
	known_names=$("${BASH:-bash}" "${script_path}" --list | cut -f 2)
	unknown_names=()
	IFS=',' read -r -a requested_names <<<"${only}"
	for name in "${requested_names[@]}"; do
		if ! grep -qxF -- "${name}" <<<"${known_names}"; then
			unknown_names+=("${name}")
		fi
	done
	if [ "${#unknown_names[@]}" -gt 0 ]; then
		printf 'Unknown --only step(s): %s\n' "$(IFS=,; printf '%s' "${unknown_names[*]}")" >&2
		printf '%s\n' '--list prints the step names.' >&2
		exit 2
	fi
fi

# --- CI evidence (--ci-run) ---------------------------------------------------
# A verified "Release rehearsals" run stands in for the steps it ran. Arrays
# are read by run_into and migration_row; an empty set means no CI evidence and
# every step runs locally, exactly as without the option.
declare -A ci_covered=()
declare -A ci_covered_by=()

ci_evidence_fail() {
	printf 'release-gate: --ci-run %s: %s\n' "$1" "$2" >&2
	exit 2
}

# The origin remote as owner/repository, or nothing when it is not GitHub.
origin_repository() {
	local url
	url=$(git remote get-url origin 2>/dev/null) || return 1
	url=${url%.git}
	url=${url%/}
	case "${url}" in
		*://*) url=${url#*://} ;;
	esac
	# Drop any user part (ssh or https) before the host.
	url=${url#*@}
	case "${url}" in
		github.com:*) url=${url#github.com:} ;;
		github.com/*) url=${url#github.com/} ;;
		*) return 1 ;;
	esac
	case "${url}" in
		*/*)
			if [ "$(printf '%s' "${url}" | tr -cd '/' | wc -c)" -ne 1 ]; then
				return 1
			fi
			printf '%s\n' "${url}"
			;;
		*) return 1 ;;
	esac
}

# json_fields <field>... reads one JSON object and prints those fields,
# tab-separated (an absent or null field is empty).
json_fields() {
	node -e '
		const fs = require("node:fs");
		const fields = process.argv.slice(1);
		const data = JSON.parse(fs.readFileSync(0, "utf8"));
		process.stdout.write(fields.map((field) => {
			const value = data[field];
			return value === null || value === undefined ? "" : String(value);
		}).join("\t"));
	' "$@"
}

# successful_job_names reads a gh run record and prints the name of every job
# that concluded successfully.
successful_job_names() {
	node -e '
		const fs = require("node:fs");
		const data = JSON.parse(fs.readFileSync(0, "utf8"));
		for (const job of data.jobs ?? []) {
			if (job.conclusion === "success" && typeof job.name === "string" && job.name) process.stdout.write(job.name + "\n");
		}
	'
}

verify_ci_run() {
	local run_id=$1 repo metadata parsed status conclusion workflow_name run_head url
	local head_tree run_tree jobs names name matched=0
	repo=$(origin_repository) || ci_evidence_fail "${run_id}" 'the origin remote is not a GitHub repository.'
	if ! metadata=$(gh run view "${run_id}" --repo "${repo}" --json status,conclusion,workflowName,headSha,url 2>&1); then
		ci_evidence_fail "${run_id}" "gh could not read the run: ${metadata}"
	fi
	if ! parsed=$(printf '%s' "${metadata}" | json_fields status conclusion workflowName headSha url 2>/dev/null); then
		ci_evidence_fail "${run_id}" 'gh returned an unreadable run record.'
	fi
	IFS=$'\t' read -r status conclusion workflow_name run_head url <<<"${parsed}"
	if [ "${workflow_name}" != 'Release rehearsals' ]; then
		ci_evidence_fail "${run_id}" "the run is \"${workflow_name:-unknown}\", not \"Release rehearsals\"."
	fi
	if [ "${status}" != 'completed' ] || [ "${conclusion}" != 'success' ]; then
		ci_evidence_fail "${run_id}" "the run is not a completed success (status ${status:-unknown}, conclusion ${conclusion:-none})."
	fi
	if [[ ! "${run_head}" =~ ^[0-9a-f]{40}$ ]]; then
		ci_evidence_fail "${run_id}" 'the run has no head commit.'
	fi
	head_tree=$(git rev-parse 'HEAD^{tree}') || ci_evidence_fail "${run_id}" 'could not read the HEAD tree.'
	if git cat-file -e "${run_head}^{commit}" 2>/dev/null; then
		run_tree=$(git rev-parse "${run_head}^{tree}")
	else
		if ! git fetch --quiet origin "${run_head}" 2>/dev/null; then
			ci_evidence_fail "${run_id}" "the run's commit ${run_head} is not local and could not be fetched from origin."
		fi
		run_tree=$(git rev-parse 'FETCH_HEAD^{tree}')
	fi
	if [ "${run_tree}" != "${head_tree}" ]; then
		ci_evidence_fail "${run_id}" "the run's tree ${run_tree} differs from HEAD's tree ${head_tree}."
	fi
	if ! jobs=$(gh run view "${run_id}" --repo "${repo}" --json jobs 2>&1); then
		ci_evidence_fail "${run_id}" "gh could not read the run's jobs: ${jobs}"
	fi
	if ! names=$(printf '%s' "${jobs}" | successful_job_names 2>/dev/null); then
		ci_evidence_fail "${run_id}" "gh returned an unreadable job list."
	fi
	while IFS= read -r name; do
		[ -n "${name}" ] || continue
		ci_covered["${name}"]=1
		ci_covered_by["${name}"]=${url}
		matched=$((matched + 1))
	done <<<"${names}"
	printf 'CI evidence: run %s %s (%s successful job(s))\n' "${run_id}" "${url}" "${matched}"
}

if [ "${list_mode}" -eq 0 ]; then
	for run_id in ${ci_runs[@]+"${ci_runs[@]}"}; do
		verify_ci_run "${run_id}"
	done
fi

if [ "${list_mode}" -eq 1 ]; then
	out=$(mktemp -d)
	trap 'rm -rf -- "${out}"' EXIT
fi
mkdir -p -- "${out}/logs" || exit 2
out=$(cd -- "${out}" && pwd)
raw_summary="${out}/summary-raw.tsv"
lane_summary="${out}/summary-lane.tsv"
: >"${raw_summary}"
: >"${lane_summary}"

if [ "${list_mode}" -eq 0 ]; then
	expected_node=$(cat .nvmrc 2>/dev/null || true)
	actual_node=$(node --version 2>/dev/null | sed 's/^v//')
	printf 'commit %s; node %s; start %s\n' "${head_sha}" "${actual_node:-missing}" "$(date -u +%FT%TZ)"
	if [ -n "${expected_node}" ] && [ "${actual_node}" != "${expected_node}" ]; then
		printf 'warning: .nvmrc pins Node %s, running %s\n' "${expected_node}" "${actual_node:-none}"
	fi
	if [ -n "$(git status --porcelain)" ]; then
		printf '%s\n' 'Refusing a dirty worktree: the gate checks a commit.' >&2
		exit 2
	fi
	if [ "${no_network}" -eq 0 ] && [ ! -d ../iarf_network ]; then
		printf '%s\n' 'No ../iarf_network checkout: add one at production'"'"'s Network tag, or pass --no-network.' >&2
		exit 2
	fi
fi

# The operations checkout sits beside this one, or, when the gate runs in a
# worktree elsewhere, beside the main checkout that owns it.
ops_root=''
main_checkout=$(git rev-parse --path-format=absolute --git-common-dir 2>/dev/null) && main_checkout=$(dirname -- "${main_checkout}")
for candidate in ../free_library_ops "${main_checkout:+${main_checkout}/../free_library_ops}"; do
	if [ -n "${candidate}" ] && [ -d "${candidate}" ]; then
		ops_root=$(cd -- "${candidate}" && pwd)
		break
	fi
done
# The deployment tests read the deploy scripts from there.
if [ -n "${ops_root}" ] && [ -z "${FL_OPERATIONS_ROOT:-}" ]; then
	export FL_OPERATIONS_ROOT=${ops_root}
fi

if [ -z "${patterns}" ]; then
	for candidate in scripts/public-tree/private-patterns.json "${ops_root:+${ops_root}/scripts/public-tree/private-patterns.json}"; do
		if [ -n "${candidate}" ] && [ -f "${candidate}" ]; then
			patterns=$(cd -- "$(dirname -- "${candidate}")" && pwd)/$(basename -- "${candidate}")
			break
		fi
	done
fi

# The rehearsal runners read their private scenarios from
# FL_REHEARSAL_SCENARIO_DIR (default tests/integration). Point it at the
# operations checkout when the scenarios are not in this one.
if [ -z "${FL_REHEARSAL_SCENARIO_DIR:-}" ] &&
	! compgen -G 'tests/integration/network-*' >/dev/null &&
	[ -n "${ops_root}" ] && [ -d "${ops_root}/tests/integration" ]; then
	FL_REHEARSAL_SCENARIO_DIR=${ops_root}/tests/integration
	export FL_REHEARSAL_SCENARIO_DIR
fi

phase=''
start_phase() {
	phase=$1
	[ "${list_mode}" -eq 1 ] && return 0
	printf '== %s %s\n' "${phase}" "$(date -u +%TZ)"
}

selected() {
	[ "${list_mode}" -eq 1 ] && return 0
	[ -z "${only}" ] && return 0
	case ",${only}," in
		*",$1,"*) return 0 ;;
	esac
	return 1
}

# Static checks and migration rows are not rerun: a static check fails the
# same way twice, and a migration row costs up to an hour.
retryable() {
	case "$1" in
		browser-* | *rehearsal* | editorial-* | mcp-editor-http | packaged-installation-matrix) return 0 ;;
	esac
	return 1
}

declare -A step_command=()
retry=()

# run_into <summary file> <name> <command...>
run_into() {
	local file=$1 name=$2 started rc seconds last
	shift 2
	selected "${name}" || return 0
	if [ "${list_mode}" -eq 1 ]; then
		printf '%s\t%s\n' "${phase}" "${name}"
		return 0
	fi
	if [ -n "${ci_covered["${name}"]+set}" ]; then
		printf '%s\t0\t0\t%s\n' "${name}" "passed by CI: ${ci_covered_by["${name}"]}" >>"${file}"
		printf '%s passed by CI :: %s\n' "${name}" "${ci_covered_by["${name}"]}"
		return 0
	fi
	started=$(date +%s)
	"$@" >"${out}/logs/${name}.log" 2>&1
	rc=$?
	seconds=$(($(date +%s) - started))
	last=$(grep -v '^[[:space:]]*$' "${out}/logs/${name}.log" | tail -1 | cut -c1-160 | tr '\t' ' ')
	printf '%s\t%s\t%s\t%s\n' "${name}" "${rc}" "${seconds}" "${last}" >>"${file}"
	printf '%s rc=%s %ss :: %s\n' "${name}" "${rc}" "${seconds}" "${last}"
	if [ "${rc}" -ne 0 ] && retryable "${name}"; then
		printf -v "step_command[${name}]" '%q ' "$@"
		retry+=("${name}")
	fi
}
run() { run_into "${raw_summary}" "$@"; }

skip() {
	selected "$1" || return 0
	if [ "${list_mode}" -eq 1 ]; then
		printf '%s\t%s\n' "${phase}" "$1"
		return 0
	fi
	printf '%s\tskipped\t0\t%s\n' "$1" "$2" >>"${raw_summary}"
	printf '%s skipped :: %s\n' "$1" "$2"
}

# --- Frozen release archive, read by the migration rows and the MCP test ----
archive="${out}/rehearsal/free-library-${head_sha:0:8}.zip"
archive_sha=''
start_phase archive
needs_archive=0
for step in archive mcp-editor-http migration-chromium migration-editor-save migration-mariadb migration-wp69; do
	[ -n "${ci_covered["${step}"]+set}" ] && continue
	selected "${step}" && needs_archive=1
done
if [ "${needs_archive}" -eq 1 ]; then
	mkdir -p -- "${out}/rehearsal"
	only_saved=${only}
	only=''
	run archive bash scripts/build-release-archive.sh "${archive}" --replace
	only=${only_saved}
	if [ -f "${archive}" ]; then
		archive_sha=$(sha256sum -- "${archive}" | cut -d' ' -f1)
	fi
fi

if [ "${list_mode}" -eq 0 ]; then
	npx playwright install chromium >"${out}/logs/playwright-install.log" 2>&1 || true
fi

migration_row() {
	local file=$1 name=$2
	shift 2
	if [ "${list_mode}" -eq 0 ] && [ -z "${ci_covered["${name}"]+set}" ] && [ -z "${archive_sha}" ]; then
		selected "${name}" && printf '%s\t1\t0\t%s\n' "${name}" 'no release archive' >>"${file}"
		return 0
	fi
	run_into "${file}" "${name}" env \
		FL_MIGRATION_REHEARSAL_PACKAGE_PATH="${archive}" \
		FL_MIGRATION_REHEARSAL_PACKAGE_SHA256="${archive_sha}" \
		"$@" bash tests/integration/run-migration-rehearsal.sh
}

lane_rows=(
	'migration-mariadb FL_MIGRATION_REHEARSAL_DATABASE=mariadb10.11'
	'migration-wp69 FL_MIGRATION_REHEARSAL_WORDPRESS=wp6.9'
)

migration_lane() {
	local row
	for row in "${lane_rows[@]}"; do
		if [ "${list_mode}" -eq 0 ]; then
			while [ "$(jobs -rp | wc -l)" -ge "${migration_jobs}" ]; do
				wait -n
			done
			# shellcheck disable=SC2086
			migration_row "${lane_summary}" ${row} &
		else
			# shellcheck disable=SC2086
			migration_row "${lane_summary}" ${row}
		fi
	done
	wait
}

# --- 1. Static checks, then the browser suites, alone -------------------------
start_phase static
run npm-test npm test
run build npm run build
run build-unchanged git diff --exit-code --stat -- free-library/build
run quality npm run quality
run shell npm run check:shell
run workflows npm run check:workflows
run phase0 npm run test:phase0-contract-inventory
run phpstan npm run check:phpstan
run phpstan-strict npm run check:phpstan:strict
run phpcs npm run check:phpcs
run route-index npm run test:route-index

# The checkout is the public tree: the guard checks it directly, with the
# private patterns when a private-patterns document was found.
guard_args=()
[ -n "${patterns}" ] && guard_args=(--patterns "${patterns}")
run public-tree-guard node scripts/public-tree/guard.mjs --tree "${guard_args[@]}"

start_phase browser
for suite in library-bootstrap:browser catalogue-facets:browser catalogue-layout:browser collection-embed:browser \
	item-downloads-browser related-editions:browser multipart-books:browser highlights:browser eink:browser \
	reader-enhancements:browser reader-location:browser reader-mobile:browser reader-settings:browser \
	reader-pdf:browser reader-djvu:browser translation-review-screens:browser translation-review-shadow:browser; do
	run "browser-${suite%%:*}" npm run "test:${suite}"
done

# --- 2. Rehearsals, beside the migration rows without a browser ---------------
start_phase rehearsals
lane_pid=''
if [ "${serial}" -eq 0 ] && [ "${list_mode}" -eq 0 ]; then
	migration_lane &
	lane_pid=$!
fi

if selected mcp-editor-http; then
	if [ "${list_mode}" -eq 1 ] || [ -n "${archive_sha}" ]; then
		run mcp-editor-http env FL_MCP_EDITOR_PLUGIN_ZIP="${archive}" FL_MCP_EDITOR_PLUGIN_SHA256="${archive_sha}" \
			npm run test:mcp-editor:http
	else
		printf '%s\t1\t0\t%s\n' mcp-editor-http 'no release archive' >>"${raw_summary}"
	fi
fi

run structural-rehearsal npm run test:structural-rehearsal
run neutral-installation-rehearsal npm run test:neutral-installation-rehearsal
run remote-sources-rehearsal npm run test:remote-sources-rehearsal
run invitations-rehearsal npm run test:invitations-rehearsal
# CI skips the family whose scenario is private, so its run is no evidence here.
unset 'ci_covered[file-command-rehearsal-mariadb]'
run file-command-rehearsal-mariadb npm run test:file-command-rehearsal:mariadb
# The LMS subtitle race family is a known, recorded skip (ADR-0164 ordering);
# any other skip fails the gate.
run editorial-command-rehearsal env FL_REHEARSAL_ALLOW_SKIP=lms-subtitle-race npm run test:editorial-command-rehearsal
run item-deletion-rehearsal env FL_REHEARSAL_ALLOW_SKIP=lms-subtitle-race npm run test:item-deletion-transaction-rehearsal
run item-activity-cleanup-rehearsal npm run test:item-activity-cleanup-rehearsal
run editorial-comment-mutation-ownership env FL_EDITORIAL_COMMAND_REHEARSAL_SCOPE=comment-mutation-ownership \
	npm run test:editorial-command-rehearsal
wp_cli=${FL_EDITORIAL_WP_CLI_PATH:-${IARF_WP_CLI:-}}
if [ -n "${wp_cli}" ]; then
	run editorial-youtube-conversion-cli env FL_EDITORIAL_COMMAND_REHEARSAL_SCOPE=youtube-conversion-cli \
		FL_EDITORIAL_WP_CLI_PATH="${wp_cli}" npm run test:editorial-command-rehearsal
else
	run editorial-youtube-conversion-cli sh -c 'echo "Set FL_EDITORIAL_WP_CLI_PATH or IARF_WP_CLI to a WP-CLI phar." >&2; exit 1'
fi

network_steps=(packaged-installation-matrix source-subtitle-revision-rehearsal network-publication-withdrawal-rehearsal
	editorial-network-reference-deletion editorial-network-publication-inverse-retention)
if [ "${no_network}" -eq 1 ]; then
	for step in "${network_steps[@]}"; do
		skip "${step}" 'needs ../iarf_network (--no-network)'
	done
else
	run packaged-installation-matrix npm run test:packaged-installation-matrix
	run source-subtitle-revision-rehearsal npm run test:source-subtitle-revision-rehearsal
	run network-publication-withdrawal-rehearsal npm run test:network-publication-withdrawal-rehearsal
	for scope in network-reference-deletion network-publication-inverse-retention; do
		run "editorial-${scope}" env FL_EDITORIAL_COMMAND_REHEARSAL_SCOPE="${scope}" npm run test:editorial-command-rehearsal
	done
fi

if [ "${serial}" -eq 1 ] || [ "${list_mode}" -eq 1 ]; then
	migration_lane
fi
if [ -n "${lane_pid}" ]; then
	wait "${lane_pid}"
fi
cat "${lane_summary}" >>"${raw_summary}"

# --- 3. Migration rows with Chromium, one at a time, alone ---------------------
start_phase browser-migration
migration_row "${raw_summary}" migration-chromium FL_MIGRATION_REHEARSAL_BROWSER=chromium
migration_row "${raw_summary}" migration-editor-save FL_MIGRATION_REHEARSAL_BROWSER=chromium \
	FL_MIGRATION_REHEARSAL_SCOPE=editor-save

if [ "${list_mode}" -eq 1 ]; then
	exit 0
fi

# --- Failed browser suites and rehearsals, once more, alone -------------------
if [ "${#retry[@]}" -gt 0 ]; then
	start_phase retry
	for name in "${retry[@]}"; do
		started=$(date +%s)
		eval "${step_command[${name}]}" >"${out}/logs/${name}.retry.log" 2>&1
		rc=$?
		seconds=$(($(date +%s) - started))
		last=$(grep -v '^[[:space:]]*$' "${out}/logs/${name}.retry.log" | tail -1 | cut -c1-160 | tr '\t' ' ')
		if [ "${rc}" -eq 0 ]; then
			printf '%s\tflaky\t%s\t%s\n' "${name}" "${seconds}" "passed when run again alone: ${last}" >>"${raw_summary}"
			printf '%s flaky (passed alone) %ss\n' "${name}" "${seconds}"
		else
			printf '%s retry rc=%s %ss :: %s\n' "${name}" "${rc}" "${seconds}" "${last}"
		fi
	done
fi

# One line per step, in the order steps first ran; a retry's result replaces
# the failure it followed.
summary="${out}/summary.tsv"
awk -F'\t' '!($1 in line) { order[++n] = $1 } { line[$1] = $0 } END { for (i = 1; i <= n; i++) print line[order[i]] }' \
	"${raw_summary}" >"${summary}"
rm -f -- "${raw_summary}" "${lane_summary}"

changed=$(git status --porcelain | wc -l)
failed=$(awk -F'\t' '$2 != "0" && $2 != "skipped" && $2 != "flaky" { print $1 }' "${summary}" | paste -sd, -)
skipped=$(awk -F'\t' '$2 == "skipped" { print $1 }' "${summary}" | paste -sd, -)
flaky=$(awk -F'\t' '$2 == "flaky" { print $1 }' "${summary}" | paste -sd, -)
printf 'worktree changes after: %s\n' "${changed}"
[ -n "${flaky}" ] && printf 'FLAKY (failed, then passed alone; name in the release record): %s\n' "${flaky}"
[ -n "${skipped}" ] && printf 'INCOMPLETE: skipped %s\n' "${skipped}"
if [ -n "${failed}" ]; then
	printf 'GATE FAILED: %s (rerun with --only %s after fixing)\n' "${failed}" "${failed}"
	printf 'end %s\n' "$(date -u +%FT%TZ)"
	exit 1
fi
printf 'GATE PASSED: %s steps; end %s\n' "$(wc -l <"${summary}")" "$(date -u +%FT%TZ)"
[ -n "${skipped}" ] && exit 3
exit 0
