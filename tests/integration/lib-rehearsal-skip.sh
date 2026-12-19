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
