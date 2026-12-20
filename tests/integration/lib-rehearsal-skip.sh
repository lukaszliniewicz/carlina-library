#!/usr/bin/env bash
# Loud skip handling shared by the native rehearsal runners.
#
# A rehearsal that skipped a family has not passed it. Each skip prints a
# WARNING line, and the run fails unless the family is named in the
# comma-separated FL_REHEARSAL_ALLOW_SKIP opt-in list.
#
# Usage:
#   source lib-rehearsal-skip.sh
#   rehearsal_skip_warn <family> [reason]
#   rehearsal_skip_exit <family>...

# Report the loud name for one fixture family.
rehearsal_skip_name() {
	case "$1" in
		lms_subtitle_revision) printf '%s' 'lms-subtitle-race' ;;
		translation|translation-run-start) printf '%s' 'translation-run' ;;
		*) printf '%s' "$1" ;;
	esac
}

# Print the Library checkout root that contains this helper.
rehearsal_library_root() {
	local helper_dir
	helper_dir="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
	(cd -- "${helper_dir}/../.." && pwd)
}

# Print the directory holding the private rehearsal scenarios.
#
# FL_REHEARSAL_SCENARIO_DIR selects it; a relative value is resolved against
# the Library root, and the default is the repository's tests/integration.
rehearsal_scenario_dir() {
	local configured=${FL_REHEARSAL_SCENARIO_DIR:-tests/integration}
	case "${configured}" in
		/*) printf '%s' "${configured}" ;;
		*) printf '%s/%s' "$(rehearsal_library_root)" "${configured}" ;;
	esac
}

# Print the path of one private rehearsal scenario.
rehearsal_scenario_path() {
	printf '%s/%s' "$(rehearsal_scenario_dir)" "$1"
}

# Whether every named private scenario is readable.
rehearsal_scenarios_available() {
	local name
	for name in "$@"; do
		[ -r "$(rehearsal_scenario_path "$name")" ] || return 1
	done
	return 0
}


# Whether one family was explicitly allowed to stay skipped.
rehearsal_skip_allowed() {
	local family=$1 entry
	local -a allowed=()
	IFS=',' read -r -a allowed <<< "${FL_REHEARSAL_ALLOW_SKIP:-}"
	for entry in "${allowed[@]}"; do
		entry="${entry//[[:space:]]/}"
		if [ "${entry}" = "${family}" ]; then
			return 0
		fi
	done
	return 1
}

# Announce one skipped family.
rehearsal_skip_warn() {
	printf 'WARNING: skipped %s%s\n' "$(rehearsal_skip_name "$1")" "${2:+ ($2)}" >&2
}

# Fail when any skipped family was not explicitly allowed.
rehearsal_skip_exit() {
	local family disallowed=()
	for family in "$@"; do
		rehearsal_skip_allowed "$(rehearsal_skip_name "${family}")" || disallowed+=( "$(rehearsal_skip_name "${family}")" )
	done
	if [ "${#disallowed[@]}" -gt 0 ]; then
		printf 'ERROR: skipped %s without an FL_REHEARSAL_ALLOW_SKIP opt-in.\n' "${disallowed[*]}" >&2
		return 1
	fi
	return 0
}
