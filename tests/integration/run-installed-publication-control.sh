#!/usr/bin/env bash
# Opt-in real installed publication control. No live hosts, ports or provider I/O.
set -Eeuo pipefail
IFS=$'\n\t'
export COMPOSE_PROGRESS=plain

SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
readonly SCRIPT_DIR
PROJECT_ROOT="$(cd -- "${SCRIPT_DIR}/../.." && pwd)"
readonly PROJECT_ROOT
NETWORK_ROOT="$(cd -- "${FL_PUBLICATION_NETWORK_ROOT:-${PROJECT_ROOT}/../iarf_network}" && pwd)"
readonly NETWORK_ROOT
scope="${FL_PUBLICATION_SCOPE:-publication}"
case "${scope}" in
	publication|share-notifications) ;;
	*) printf '%s\n' 'Unsupported installed publication control scope.' >&2; exit 2 ;;
esac
readonly scope

archive_names=(
	FL_PUBLICATION_LIBRARY_ZIP
	FL_PUBLICATION_LIBRARY_SHA256
	FL_PUBLICATION_NETWORK_ZIP
	FL_PUBLICATION_NETWORK_SHA256
)
archive_set_count=0
for archive_name in "${archive_names[@]}"; do
	if [[ -v "${archive_name}" ]]; then
		archive_set_count=$((archive_set_count + 1))
	fi
done
archive_input_args=()
if (( archive_set_count != 0 && archive_set_count != ${#archive_names[@]} )); then
	printf '%s\n' 'Set all four exact-release archive inputs together.' >&2
	exit 2
fi
if (( archive_set_count == ${#archive_names[@]} )); then
	for archive_name in "${archive_names[@]}"; do
		archive_value="${!archive_name}"
		[[ -n "${archive_value}" ]] || { printf 'Empty installed publication archive input: %s.\n' "${archive_name}" >&2; exit 2; }
	done
	[[ "${FL_PUBLICATION_LIBRARY_SHA256}" =~ ^[0-9a-f]{64}$ ]] || { printf '%s\n' 'FL_PUBLICATION_LIBRARY_SHA256 must be 64 lowercase hexadecimal characters.' >&2; exit 2; }
	[[ "${FL_PUBLICATION_NETWORK_SHA256}" =~ ^[0-9a-f]{64}$ ]] || { printf '%s\n' 'FL_PUBLICATION_NETWORK_SHA256 must be 64 lowercase hexadecimal characters.' >&2; exit 2; }
	for archive_path in "${FL_PUBLICATION_LIBRARY_ZIP}" "${FL_PUBLICATION_NETWORK_ZIP}"; do
		[[ -f "${archive_path}" && ! -L "${archive_path}" && -r "${archive_path}" ]] || { printf '%s\n' 'Installed publication archive inputs must be readable regular non-symlink files.' >&2; exit 2; }
		size_bytes="$(stat -c '%s' -- "${archive_path}")" || { printf '%s\n' 'Could not read installed publication archive size.' >&2; exit 2; }
		if [[ ! "${size_bytes}" =~ ^[0-9]+$ ]] || (( size_bytes > 67108864 )); then
			printf '%s\n' 'Installed publication archives must be no larger than 64 MiB each.' >&2
			exit 2
		fi
	done
	archive_input_args=(
		--library-zip "${FL_PUBLICATION_LIBRARY_ZIP}"
		--library-sha256 "${FL_PUBLICATION_LIBRARY_SHA256}"
		--network-zip "${FL_PUBLICATION_NETWORK_ZIP}"
		--network-sha256 "${FL_PUBLICATION_NETWORK_SHA256}"
	)
fi

for command in docker git python3 openssl sha256sum timeout; do
	command -v "${command}" >/dev/null || { printf 'Installed publication control requires %s.\n' "${command}" >&2; exit 1; }
done
docker compose version >/dev/null
test -f "${FL_PUBLICATION_BUDDYPRESS_ZIP:-}" || { printf '%s\n' 'Set FL_PUBLICATION_BUDDYPRESS_ZIP to the checksum-pinned BuddyPress 14.5.2 archive.' >&2; exit 2; }
case "${FL_PUBLICATION_DATABASE:-both}" in
	both) engines=(mysql8.0 mariadb10.11) ;;
	mysql8.0|mariadb10.11) engines=("${FL_PUBLICATION_DATABASE}") ;;
	*) printf '%s\n' 'Unsupported installed publication database selector.' >&2; exit 2 ;;
esac
readonly -a engines
umask 077
EVIDENCE_DIR="$(mktemp -d "${TMPDIR:-/tmp}/free-library-installed-publication.XXXXXX")"
readonly EVIDENCE_DIR
NETWORK_COMMIT="$(git -C "${NETWORK_ROOT}" rev-parse --verify "${FL_PUBLICATION_NETWORK_COMMIT:-HEAD}^{commit}")"
readonly NETWORK_COMMIT
COMPOSE_FILE="${EVIDENCE_DIR}/frozen/fixtures/installed-publication-control.compose.yml"
readonly COMPOSE_FILE
ACTIVE_PROJECT=''
ACTIVE_ENV=''

compose() { docker compose --project-name "${ACTIVE_PROJECT}" --env-file "${ACTIVE_ENV}" --file "${COMPOSE_FILE}" "$@"; }

cleanup_row() {
	local attempt resources status=1
	compose logs --no-color db wordpress >"${EVIDENCE_DIR}/${ACTIVE_PROJECT}.services.log" 2>&1 || true
	if [ -n "$(docker ps --all --quiet --filter "label=com.docker.compose.project=${ACTIVE_PROJECT}")" ]; then
		# Variables in this quoted script belong only to the disposable container.
		# shellcheck disable=SC2016
		compose run --rm --no-deps --entrypoint sh cli -ceu 'for journal in io-events.log io-origins.log content-delta.json; do if test -f "/var/www/html/fl-control-evidence/$journal"; then cat "/var/www/html/fl-control-evidence/$journal"; fi; done' >"${EVIDENCE_DIR}/${ACTIVE_PROJECT}.io-events.log" 2>"${EVIDENCE_DIR}/${ACTIVE_PROJECT}.io-collection.log" || true
	fi
	for attempt in 1 2 3; do
		compose down --volumes --remove-orphans >/dev/null 2>&1 || true
		resources="$(docker ps --all --quiet --filter "label=com.docker.compose.project=${ACTIVE_PROJECT}")$(docker volume ls --quiet --filter "label=com.docker.compose.project=${ACTIVE_PROJECT}")$(docker network ls --quiet --filter "label=com.docker.compose.project=${ACTIVE_PROJECT}")" || return 1
		if [ -z "${resources}" ]; then status=0; break; fi
	done
	printf '{"project":"%s","cleanup_exit":%s}\n' "${ACTIVE_PROJECT}" "${status}" >"${EVIDENCE_DIR}/${ACTIVE_PROJECT}.cleanup.json"
	rm -f -- "${ACTIVE_ENV}"
	ACTIVE_PROJECT=''
	ACTIVE_ENV=''
	return "${status}"
}

finish() {
	local status=$?
	trap - EXIT INT TERM HUP
	if [ -n "${ACTIVE_PROJECT}" ] && ! cleanup_row; then status=1; fi
	# All reports are private. No raw payload or credentials appear in stdout.
	find "${EVIDENCE_DIR}" -type d -exec chmod 0700 {} +
	find "${EVIDENCE_DIR}" -type f -exec chmod 0600 {} +
	printf 'Installed publication control exit=%s; private evidence: %s\n' "${status}" "${EVIDENCE_DIR}"
	if (( archive_set_count == ${#archive_names[@]} )) && [[ -s "${EVIDENCE_DIR}/source-receipt.json" ]]; then
		printf 'Exact release archive receipt (private): '
		cat -- "${EVIDENCE_DIR}/source-receipt.json"
	fi
	exit "${status}"
}
trap finish EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
trap 'exit 129' HUP

python3 "${SCRIPT_DIR}/prepare-installed-publication-control.py" \
	--destination "${EVIDENCE_DIR}/frozen" \
	--buddypress-zip "${FL_PUBLICATION_BUDDYPRESS_ZIP}" \
	--network-commit "${NETWORK_COMMIT}" \
	--network-repository "${NETWORK_ROOT}" \
	"${archive_input_args[@]}" >"${EVIDENCE_DIR}/source-receipt.json"

run_row() {
	local engine="$1" image attempt resources admin_password
	case "${engine}" in
		mysql8.0) image='mysql:8.0.45@sha256:4af1f8815716546f5b12410f7621f37f93db8dd11a184706ef59111930b8c2ff' ;;
		mariadb10.11) image='mariadb:10.11.18-jammy@sha256:8020e05c4c498d06c87f0a1db010eb79bd6f8fb30e9b763d4690c34ce1e61008' ;;
	esac
	ACTIVE_PROJECT="flpub-$(openssl rand -hex 6)"
	[[ "${ACTIVE_PROJECT}" =~ ^flpub-[a-f0-9]{12}$ ]] || return 1
	resources="$(docker ps --all --quiet --filter "label=com.docker.compose.project=${ACTIVE_PROJECT}")$(docker volume ls --quiet --filter "label=com.docker.compose.project=${ACTIVE_PROJECT}")$(docker network ls --quiet --filter "label=com.docker.compose.project=${ACTIVE_PROJECT}")"
	[ -z "${resources}" ] || { ACTIVE_PROJECT=''; return 1; }
	ACTIVE_ENV="${EVIDENCE_DIR}/${engine}.env"
	admin_password="$(openssl rand -hex 24)"
	cat >"${ACTIVE_ENV}" <<EOF
FL_PUBLICATION_DB_IMAGE=${image}
FL_PUBLICATION_DB_ENGINE=${engine}
FL_PUBLICATION_DB_NAME=flpub_$(openssl rand -hex 4)
FL_PUBLICATION_DB_USER=flpub_$(openssl rand -hex 4)
FL_PUBLICATION_DB_PASSWORD=$(openssl rand -hex 24)
FL_PUBLICATION_DB_ROOT_PASSWORD=$(openssl rand -hex 24)
FL_PUBLICATION_FROZEN=${EVIDENCE_DIR}/frozen
EOF
	compose config --quiet
	printf 'Running real installed publication control: %s (%s).\n' "${engine}" "${ACTIVE_PROJECT}"
	compose up --detach db wordpress >/dev/null
	for attempt in $(seq 1 120); do
		if compose exec --no-TTY wordpress test -f /var/www/html/wp-config.php; then break; fi
		[ "${attempt}" -lt 120 ] || return 1
		sleep 1
	done
	# Guard is present even during core install and every activation process.
	compose run --rm --no-deps --entrypoint sh cli -ceu 'mkdir -p /var/www/html/wp-content/mu-plugins /var/www/html/fl-control-evidence; chmod 0700 /var/www/html/fl-control-evidence; cp /fixtures/installed-publication-io-guard.php /var/www/html/wp-content/mu-plugins/fl-publication-io-guard.php'
	compose run --rm --no-deps cli --allow-root core install --url='http://publication-control.invalid' --title='Disposable publication control' --admin_user='fl_publication_admin' --admin_password="${admin_password}" --admin_email='publication@example.invalid' --skip-email --quiet
	unset admin_password
	compose run --rm --no-deps cli --allow-root plugin activate buddypress --quiet
	# WP-CLI activation does not run BuddyPress's admin update hook. Invoke its
	# real guarded installer API; it owns schema, seed data and version markers.
	compose run --rm --no-deps cli --allow-root eval 'bp_setup_updater();' --quiet
	# Real BuddyPress component command installs its own Groups tables/config.
	# the host's default-component fatal remains separate, retained open debt.
	compose run --rm --no-deps cli --allow-root bp component activate groups --quiet
	compose run --rm --no-deps cli --allow-root plugin activate free-library --quiet
	compose run --rm --no-deps cli --allow-root plugin activate iarf-network --quiet
	if [[ "${scope}" = 'share-notifications' ]]; then
		# Email schema setup is an explicit managed migration, never CLI bootstrap.
		compose run --rm --no-deps cli --allow-root iarf-email migration apply --yes --quiet
	fi
	# Register the real REST controllers before the filesystem baseline: their
	# constructors initialize empty Library/BuddyPress upload directories.
	compose run --rm --no-deps cli --allow-root eval 'rest_get_server();' --quiet
	# Bounded content witness includes real plugin files and private uploads;
	# its raw names stay inside the disposable volume, outside wp-content.
	compose run --rm --no-deps --entrypoint php cli /fixtures/installed-publication-files.php before
	local expected_mail=0
	if [[ "${scope}" = 'share-notifications' ]]; then
		compose run --rm --no-deps cli --allow-root eval-file /fixtures/installed-share-notifications.php network --use-include
		compose run --rm --no-deps cli --allow-root plugin deactivate iarf-network --quiet
		compose run --rm --no-deps cli --allow-root eval-file /fixtures/installed-share-notifications.php buddypress --use-include
		compose run --rm --no-deps cli --allow-root plugin deactivate buddypress --quiet
		compose run --rm --no-deps cli --allow-root eval-file /fixtures/installed-share-notifications.php wordpress --use-include
		expected_mail=6
	else
		timeout --signal=TERM --kill-after=30s 900s docker compose --project-name "${ACTIVE_PROJECT}" --env-file "${ACTIVE_ENV}" --file "${COMPOSE_FILE}" run --rm --no-deps cli --allow-root eval-file /fixtures/installed-publication-control.php
	fi
	compose run --rm --no-deps --entrypoint php cli /fixtures/installed-publication-files.php after
	# Check after shutdown as well: only two failed same-site core-installation
	# probes are admitted; plugin/publication/provider HTTP and mail remain zero.
	# shellcheck disable=SC2016
	compose run --rm --no-deps --entrypoint php cli -r '$p="/var/www/html/fl-control-evidence/io-events.log"; if(!is_file($p)||filesize($p)>65536){exit(1);} $v=array_count_values(array_filter(explode("\n",file_get_contents($p)))); if((int)$argv[1]>0){$expected=array("http"=>2,"installation_loopback"=>2,"mail"=>(int)$argv[1]);}else{$expected=array("http"=>2,"installation_loopback"=>2);} ksort($v); exit($v===$expected?0:1);' "${expected_mail}"
	compose logs --no-color db wordpress >"${EVIDENCE_DIR}/${engine}.services.log" 2>&1
	cleanup_row
}

for engine in "${engines[@]}"; do
	run_row "${engine}" >"${EVIDENCE_DIR}/${engine}.log" 2>&1
	printf 'Installed publication control passed: %s.\n' "${engine}"
done

python3 - "${EVIDENCE_DIR}/frozen" <<'PY'
import hashlib
import json
import sys
from pathlib import Path

root = Path(sys.argv[1])
data = json.loads((root / "inputs.json").read_text())
actual = {path.relative_to(root).as_posix(): hashlib.sha256(path.read_bytes()).hexdigest() for path in sorted(root.rglob("*")) if path.is_file() and path.name != "inputs.json"}
if actual != data["inputs"]:
    raise SystemExit("Frozen input bytes changed during installed control")
print(json.dumps({"frozen_inputs_unchanged": True, "input_count": len(actual)}))
PY
