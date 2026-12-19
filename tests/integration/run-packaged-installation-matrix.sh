#!/usr/bin/env bash
# Opt-in compatibility evidence only. It installs one packaged Library archive
# into four fresh, sequential Compose projects; it never mounts Library source
# or the host checkout.
set -Eeuo pipefail
IFS=$'\n\t'
export COMPOSE_PROGRESS=plain

SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
readonly SCRIPT_DIR
PROJECT_ROOT="$(cd -- "${SCRIPT_DIR}/../.." && pwd)"
readonly PROJECT_ROOT
COMPOSE_FILE="${SCRIPT_DIR}/packaged-installation-matrix.compose.yml"
ISOLATED_NETWORK_COMPOSE_FILE="${SCRIPT_DIR}/isolated-network.compose.yml"
FIXTURE_TEMPLATE="${SCRIPT_DIR}/../fixtures/packaged-matrix/iarf-lms-gateway-fixture.php"
ASSERTIONS_FILE="${SCRIPT_DIR}/../fixtures/packaged-matrix/matrix-assertions.php"
FIXTURE_FILE="${SCRIPT_DIR}/../fixtures/packaged-matrix/matrix-fixture.php"
readonly COMPOSE_FILE ISOLATED_NETWORK_COMPOSE_FILE FIXTURE_TEMPLATE ASSERTIONS_FILE
readonly FIXTURE_FILE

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

MATRIX_NETWORK_SUBNET=''
if [[ -n "${FL_MATRIX_NETWORK_SUBNET:-}" ]]; then
	if ! MATRIX_NETWORK_SUBNET="$(validate_network_subnet "${FL_MATRIX_NETWORK_SUBNET}")"; then
		printf '%s\n' 'NETWORK_SUBNET_BLOCKED: expected a canonical IPv4 /28 inside 198.18.0.0/15.' >&2
		exit 2
	fi
fi
unset FL_MATRIX_NETWORK_SUBNET
readonly MATRIX_NETWORK_SUBNET

COMPOSE_FILE_ARGS=(--file "${COMPOSE_FILE}")
if [[ -n "${MATRIX_NETWORK_SUBNET}" ]]; then
	[[ -r "${ISOLATED_NETWORK_COMPOSE_FILE}" ]] || { printf '%s\n' 'The isolated matrix network Compose overlay is unavailable.' >&2; exit 1; }
	COMPOSE_FILE_ARGS+=(--file "${ISOLATED_NETWORK_COMPOSE_FILE}")
fi
readonly -a COMPOSE_FILE_ARGS

sha256_file() {
	local checksum_output
	checksum_output="$(sha256sum <"$1")" || return 1
	printf '%s\n' "${checksum_output%% *}"
}

require_matrix_assertion_result() {
	local output=$1 expected=$2
	cat -- "${output}" || return 1
	if ! grep -Eq "^${expected}" "${output}"; then
		printf 'Packaged matrix assertions did not report completion (%s).\n' "${expected}" >&2
		return 1
	fi
}

MATRIX_PACKAGE_MODE='build'
MATRIX_PACKAGE_PATH=''
MATRIX_PACKAGE_SHA256=''
if [[ -v FL_MATRIX_PACKAGE_PATH || -v FL_MATRIX_PACKAGE_SHA256 ]]; then
	if [[ ! -v FL_MATRIX_PACKAGE_PATH || ! -v FL_MATRIX_PACKAGE_SHA256 ]]; then
		printf '%s\n' 'Set FL_MATRIX_PACKAGE_PATH and FL_MATRIX_PACKAGE_SHA256 together, or leave both unset.' >&2
		exit 2
	fi
	MATRIX_PACKAGE_PATH="${FL_MATRIX_PACKAGE_PATH}"
	MATRIX_PACKAGE_SHA256="${FL_MATRIX_PACKAGE_SHA256}"
	if [[ -z "${MATRIX_PACKAGE_PATH}" || -z "${MATRIX_PACKAGE_SHA256}" ]]; then
		printf '%s\n' 'FL_MATRIX_PACKAGE_PATH and FL_MATRIX_PACKAGE_SHA256 must both be non-empty.' >&2
		exit 2
	fi
	if [[ ! "${MATRIX_PACKAGE_SHA256}" =~ ^[0-9a-f]{64}$ ]]; then
		printf '%s\n' 'FL_MATRIX_PACKAGE_SHA256 must be 64 lowercase hexadecimal characters.' >&2
		exit 2
	fi
	command -v stat >/dev/null 2>&1 || { printf '%s\n' 'retained package validation requires stat.' >&2; exit 1; }
	command -v sha256sum >/dev/null 2>&1 || { printf '%s\n' 'retained package validation requires sha256sum.' >&2; exit 1; }
	if [[ ! -f "${MATRIX_PACKAGE_PATH}" || -L "${MATRIX_PACKAGE_PATH}" || ! -r "${MATRIX_PACKAGE_PATH}" ]]; then
		printf '%s\n' 'FL_MATRIX_PACKAGE_PATH must name a readable regular non-symlink file.' >&2
		exit 2
	fi
	if ! MATRIX_PACKAGE_SIZE="$(stat -c '%s' -- "${MATRIX_PACKAGE_PATH}")" || [[ ! "${MATRIX_PACKAGE_SIZE}" =~ ^[0-9]+$ ]] || (( MATRIX_PACKAGE_SIZE > 67108864 )); then
		printf '%s\n' 'FL_MATRIX_PACKAGE_PATH must be no larger than 64 MiB.' >&2
		exit 2
	fi
	if ! MATRIX_PACKAGE_ACTUAL_SHA256="$(sha256_file "${MATRIX_PACKAGE_PATH}")"; then
		printf '%s\n' 'Could not hash FL_MATRIX_PACKAGE_PATH.' >&2
		exit 2
	fi
	if [[ "${MATRIX_PACKAGE_SHA256}" != "${MATRIX_PACKAGE_ACTUAL_SHA256}" ]]; then
		printf '%s\n' 'FL_MATRIX_PACKAGE_SHA256 does not match FL_MATRIX_PACKAGE_PATH.' >&2
		exit 2
	fi
	MATRIX_PACKAGE_MODE='retained'
fi
unset FL_MATRIX_PACKAGE_PATH FL_MATRIX_PACKAGE_SHA256
readonly MATRIX_PACKAGE_MODE MATRIX_PACKAGE_PATH MATRIX_PACKAGE_SHA256

readonly PROJECTION_SOURCE='wp-content/plugins/iarf-network/inc/lms/services/class-library-gateway.php'
readonly AUTHORING_SOURCE='wp-content/plugins/iarf-network/inc/lms/services/class-library-authoring-gateway.php'
readonly MATRIX_HARNESS_PATHS=(
	'tests/integration/run-packaged-installation-matrix.sh'
	'tests/integration/packaged-installation-matrix.compose.yml'
	'tests/integration/isolated-network.compose.yml'
	'tests/fixtures/packaged-matrix/iarf-lms-gateway-fixture.php'
	'tests/fixtures/packaged-matrix/matrix-fixture.php'
	'tests/fixtures/packaged-matrix/matrix-assertions.php'
	'tests/packaged-installation-matrix-contract.test.mjs'
)

for command in docker git sha256sum zip unzip; do
	command -v "${command}" >/dev/null 2>&1 || { printf 'packaged installation matrix requires %s.\n' "${command}" >&2; exit 1; }
done
if ! NETWORK_ROOT="$(cd -- "${FL_MATRIX_NETWORK_ROOT:-${PROJECT_ROOT}/../iarf_network}" 2>/dev/null && pwd -P)" \
	|| [[ "$(git -C "${NETWORK_ROOT}" rev-parse --show-toplevel 2>/dev/null)" != "${NETWORK_ROOT}" ]]; then
	printf '%s\n' 'packaged installation matrix requires a Network Git checkout.' >&2
	exit 1
fi
readonly NETWORK_ROOT
docker compose version >/dev/null 2>&1 || { printf '%s\n' 'packaged installation matrix requires Docker Compose.' >&2; exit 1; }
test -r "${COMPOSE_FILE}" && test -r "${FIXTURE_TEMPLATE}" && test -r "${FIXTURE_FILE}" && test -r "${ASSERTIONS_FILE}" || { printf '%s\n' 'packaged installation matrix fixtures are unavailable.' >&2; exit 1; }

random_hex() {
	if command -v openssl >/dev/null 2>&1; then openssl rand -hex "$1"; else od -An -N "$1" -tx1 /dev/urandom | tr -d ' \n'; fi
}

assert_library_source_at_commit() {
	if ! git -C "${PROJECT_ROOT}" diff --quiet -- free-library \
		|| ! git -C "${PROJECT_ROOT}" diff --cached --quiet -- free-library \
		|| [ -n "$(git -C "${PROJECT_ROOT}" ls-files --others --exclude-standard -- free-library)" ]; then
		printf '%s\n' 'packaged installation matrix requires the Free Library plugin source to match committed HEAD.' >&2
		exit 1
	fi
}

assert_matrix_harness_at_commit() {
	if ! git -C "${PROJECT_ROOT}" diff --quiet -- "${MATRIX_HARNESS_PATHS[@]}" \
		|| ! git -C "${PROJECT_ROOT}" diff --cached --quiet -- "${MATRIX_HARNESS_PATHS[@]}" \
		|| [ -n "$(git -C "${PROJECT_ROOT}" ls-files --others --exclude-standard -- "${MATRIX_HARNESS_PATHS[@]}")" ]; then
		printf '%s\n' 'packaged installation matrix requires its runner, compose file, fixtures, and source contract to match committed HEAD.' >&2
		exit 1
	fi
}

umask 077
MATRIX_DIRECTORY="$(mktemp -d "${TMPDIR:-/tmp}/free-library-packaged-matrix.XXXXXX")"
readonly MATRIX_DIRECTORY
LIBRARY_ARCHIVE="${MATRIX_DIRECTORY}/free-library.zip"
FIXTURE_DIRECTORY="${MATRIX_DIRECTORY}/iarf-lms-gateway-fixture"
FIXTURE_ARCHIVE="${MATRIX_DIRECTORY}/iarf-lms-gateway-fixture.zip"
readonly LIBRARY_ARCHIVE FIXTURE_DIRECTORY FIXTURE_ARCHIVE
NETWORK_COMMIT="$(git -C "${NETWORK_ROOT}" rev-parse --verify 'HEAD^{commit}')" || { printf '%s\n' 'could not resolve the sibling Network committed HEAD.' >&2; exit 1; }
LIBRARY_COMMIT="$(git -C "${PROJECT_ROOT}" rev-parse --verify 'HEAD^{commit}')" || { printf '%s\n' 'could not resolve the Library committed HEAD.' >&2; exit 1; }
readonly NETWORK_COMMIT LIBRARY_COMMIT

cleanup_row() {
	local row_project=$1 row_env=$2 status=$3 attempt resources=''
	for attempt in 1 2 3; do
		docker compose --project-name "${row_project}" --env-file "${row_env}" "${COMPOSE_FILE_ARGS[@]}" down --volumes --remove-orphans --rmi local >/dev/null 2>&1 || true
		resources="$(docker ps --all --quiet --filter "label=com.docker.compose.project=${row_project}")$(docker volume ls --quiet --filter "label=com.docker.compose.project=${row_project}")$(docker network ls --quiet --filter "label=com.docker.compose.project=${row_project}")"
		[ -z "${resources}" ] && return "${status}"
	done
	printf 'packaged installation matrix cleanup retained Compose resources for %s; inspect manually.\n' "${row_project}" >&2
	return 1
}

cleanup() {
	local status=$? row_status=0
	trap - EXIT INT TERM HUP
	if [ -n "${ACTIVE_PROJECT:-}" ] && [ -n "${ACTIVE_ENV:-}" ]; then cleanup_row "${ACTIVE_PROJECT}" "${ACTIVE_ENV}" "${status}" || row_status=$?; fi
	rm -rf -- "${MATRIX_DIRECTORY}" || row_status=1
	if [ "${row_status}" -ne 0 ] && [ "${status}" -eq 0 ]; then exit 1; fi
	exit "${status}"
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
trap 'exit 129' HUP

assert_library_source_at_commit
assert_matrix_harness_at_commit
if [[ "${MATRIX_PACKAGE_MODE}" == 'retained' ]]; then
	if [[ ! -f "${MATRIX_PACKAGE_PATH}" || -L "${MATRIX_PACKAGE_PATH}" || ! -r "${MATRIX_PACKAGE_PATH}" ]]; then
		printf '%s\n' 'FL_MATRIX_PACKAGE_PATH changed before staging.' >&2
		exit 1
	fi
	if ! MATRIX_PACKAGE_ACTUAL_SHA256="$(sha256_file "${MATRIX_PACKAGE_PATH}")" || [[ "${MATRIX_PACKAGE_ACTUAL_SHA256}" != "${MATRIX_PACKAGE_SHA256}" ]]; then
		printf '%s\n' 'FL_MATRIX_PACKAGE_PATH checksum changed before staging.' >&2
		exit 1
	fi
	LIBRARY_ARCHIVE_SOURCE="${MATRIX_PACKAGE_PATH}"
	LIBRARY_SHA256="${MATRIX_PACKAGE_SHA256}"
else
	printf '%s\n' 'Building the Free Library release archive once for the opt-in installation matrix.'
	(
		cd -- "${PROJECT_ROOT}"
		npm run zip
	)
	test -r "${PROJECT_ROOT}/dist/free-library.zip" || { printf '%s\n' 'npm run zip did not create dist/free-library.zip.' >&2; exit 1; }
	LIBRARY_ARCHIVE_SOURCE="${PROJECT_ROOT}/dist/free-library.zip"
	LIBRARY_SHA256="$(sha256sum "${LIBRARY_ARCHIVE_SOURCE}" | awk '{print $1}')"
fi
assert_library_source_at_commit
install -m0444 "${LIBRARY_ARCHIVE_SOURCE}" "${LIBRARY_ARCHIVE}"
if [[ "${MATRIX_PACKAGE_MODE}" == 'retained' ]]; then
	if [[ ! -f "${MATRIX_PACKAGE_PATH}" || -L "${MATRIX_PACKAGE_PATH}" || ! -r "${MATRIX_PACKAGE_PATH}" ]]; then
		printf '%s\n' 'FL_MATRIX_PACKAGE_PATH changed while staging.' >&2
		exit 1
	fi
	if ! MATRIX_PACKAGE_ACTUAL_SHA256="$(sha256_file "${MATRIX_PACKAGE_PATH}")" || [[ "${MATRIX_PACKAGE_ACTUAL_SHA256}" != "${MATRIX_PACKAGE_SHA256}" ]]; then
		printf '%s\n' 'FL_MATRIX_PACKAGE_PATH checksum changed while staging.' >&2
		exit 1
	fi
fi
if ! MATRIX_STAGED_SHA256="$(sha256_file "${LIBRARY_ARCHIVE}")" || [[ "${LIBRARY_SHA256}" != "${MATRIX_STAGED_SHA256}" ]]; then
	printf '%s\n' 'copied Library archive checksum mismatch.' >&2
	exit 1
fi
unzip -tqq "${LIBRARY_ARCHIVE}"
unzip -Z1 "${LIBRARY_ARCHIVE}" >"${MATRIX_DIRECTORY}/library-archive-entries.txt"
grep -Fqx -- 'free-library/includes/core/class-free-library-installation-lifecycle.php' "${MATRIX_DIRECTORY}/library-archive-entries.txt" || { printf '%s\n' 'packaged Library archive is missing the activation lifecycle class.' >&2; exit 1; }

mkdir -p "${FIXTURE_DIRECTORY}/inc/lms/services"
install -m 0644 "${FIXTURE_TEMPLATE}" "${FIXTURE_DIRECTORY}/iarf-lms-gateway-fixture.php"
for source_path in "${PROJECTION_SOURCE}" "${AUTHORING_SOURCE}"; do
	git -C "${NETWORK_ROOT}" cat-file -e "${NETWORK_COMMIT}:${source_path}" || { printf 'required Network source is unavailable: %s\n' "${source_path}" >&2; exit 1; }
	destination="${FIXTURE_DIRECTORY}/${source_path#wp-content/plugins/iarf-network/}"
	mkdir -p "$(dirname -- "${destination}")"
	git -C "${NETWORK_ROOT}" show "${NETWORK_COMMIT}:${source_path}" >"${destination}"
	diff -q <(git -C "${NETWORK_ROOT}" show "${NETWORK_COMMIT}:${source_path}") "${destination}" >/dev/null || { printf 'fixture source hash/copy mismatch: %s\n' "${source_path}" >&2; exit 1; }
done
PROJECTION_SHA256="$(sha256sum "${FIXTURE_DIRECTORY}/inc/lms/services/class-library-gateway.php" | awk '{print $1}')"
AUTHORING_SHA256="$(sha256sum "${FIXTURE_DIRECTORY}/inc/lms/services/class-library-authoring-gateway.php" | awk '{print $1}')"
printf '{\n  "network_commit": "%s",\n  "sources": {\n    "%s": "%s",\n    "%s": "%s"\n  }\n}\n' "${NETWORK_COMMIT}" "${PROJECTION_SOURCE}" "${PROJECTION_SHA256}" "${AUTHORING_SOURCE}" "${AUTHORING_SHA256}" >"${FIXTURE_DIRECTORY}/provenance.json"
(
	cd -- "${MATRIX_DIRECTORY}"
	zip -qr "${FIXTURE_ARCHIVE}" "$(basename -- "${FIXTURE_DIRECTORY}")"
)
chmod 0755 -- "${MATRIX_DIRECTORY}"
chmod 0444 -- "${FIXTURE_ARCHIVE}"
FIXTURE_SHA256="$(sha256sum "${FIXTURE_ARCHIVE}" | awk '{print $1}')"
readonly LIBRARY_SHA256 FIXTURE_SHA256 PROJECTION_SHA256 AUTHORING_SHA256
unzip -tqq "${FIXTURE_ARCHIVE}"
ASSERTIONS_SHA256="$(sha256_file "${ASSERTIONS_FILE}")"
FIXTURE_SOURCE_SHA256="$(sha256_file "${FIXTURE_FILE}")"
readonly ASSERTIONS_SHA256 FIXTURE_SOURCE_SHA256

run_row() {
	local row=$1 db_name db_user db_password db_root_password admin_password row_env row_project attempt
	db_name="fl_matrix_${row}_$(random_hex 4)"; db_user="fl_matrix_$(random_hex 3)"; db_password="$(random_hex 24)"; db_root_password="$(random_hex 24)"; admin_password="$(random_hex 24)"
	row_env="${MATRIX_DIRECTORY}/${row}.env"; row_project="flmatrix-${row}-$(random_hex 6)"
	case "${row_project}" in flmatrix-"${row}"-[a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9]) ;; *) printf 'unsafe Compose project name: %s\n' "${row_project}" >&2; exit 1;; esac
	ACTIVE_PROJECT="${row_project}"; ACTIVE_ENV="${row_env}"
	cat >"${row_env}" <<EOF
FL_MATRIX_DB_NAME=${db_name}
FL_MATRIX_DB_USER=${db_user}
FL_MATRIX_DB_PASSWORD=${db_password}
FL_MATRIX_DB_ROOT_PASSWORD=${db_root_password}
FL_MATRIX_LIBRARY_ZIP=${LIBRARY_ARCHIVE}
FL_MATRIX_FIXTURE_ZIP=${FIXTURE_ARCHIVE}
EOF
	if [[ -n "${MATRIX_NETWORK_SUBNET}" ]]; then
		printf 'FL_TEST_DEFAULT_SUBNET=%s\n' "${MATRIX_NETWORK_SUBNET}" >>"${row_env}"
		export FL_TEST_DEFAULT_SUBNET="${MATRIX_NETWORK_SUBNET}"
	fi
	compose() { docker compose --project-name "${row_project}" --env-file "${row_env}" "${COMPOSE_FILE_ARGS[@]}" "$@"; }
	compose config --quiet
	printf 'Starting fresh %s packaged-installation matrix row (%s).\n' "${row}" "${row_project}"
	# Prove the actual read-only consumers before starting either database or core.
	# PHP variables belong to the isolated CLI process.
	# shellcheck disable=SC2016
	compose run --rm --no-deps --entrypoint php cli -r 'foreach (array("/fixtures/package/free-library.zip", "/fixtures/package/iarf-lms-gateway-fixture.zip", "/fixtures/packaged-matrix/matrix-assertions.php", "/fixtures/packaged-matrix/matrix-fixture.php") as $input) { if (!is_file($input) || !is_readable($input)) { fwrite(STDERR, "matrix input unavailable\n"); exit(1); } echo hash_file("sha256", $input), "\n"; }' >"${MATRIX_DIRECTORY}/${row}.hashes"
	mapfile -t mounted_hashes <"${MATRIX_DIRECTORY}/${row}.hashes"
	test "${#mounted_hashes[@]}" -eq 4 \
		&& test "${LIBRARY_SHA256}" = "${mounted_hashes[0]:-}" \
		&& test "${FIXTURE_SHA256}" = "${mounted_hashes[1]:-}" \
		&& test "${ASSERTIONS_SHA256}" = "${mounted_hashes[2]:-}" \
		&& test "${FIXTURE_SOURCE_SHA256}" = "${mounted_hashes[3]:-}" \
		|| { printf '%s row input checksum mismatch.\n' "${row}" >&2; exit 1; }
	compose up --detach db wordpress >/dev/null
	for attempt in $(seq 1 40); do
		if compose exec --no-TTY wordpress test -f /var/www/html/wp-config.php; then break; fi
		if [ "${attempt}" -eq 40 ]; then compose logs --no-color db wordpress >&2 || true; exit 1; fi
		sleep 2
	done
	# The image's root-user health check can pass briefly before the freshly
	# provisioned application database/user survives the init-server restart.
	# Probe with the row's actual credentials before asking WP-CLI to install.
	# PHP variables belong to the isolated application container.
	# shellcheck disable=SC2016
	for attempt in $(seq 1 40); do
		if compose exec --no-TTY wordpress php -r 'mysqli_report(MYSQLI_REPORT_OFF); $db = mysqli_init(); exit(@mysqli_real_connect($db, "db", getenv("WORDPRESS_DB_USER"), getenv("WORDPRESS_DB_PASSWORD"), getenv("WORDPRESS_DB_NAME"), 3306) ? 0 : 1);'; then break; fi
		if [ "${attempt}" -eq 40 ]; then compose logs --no-color db wordpress >&2 || true; exit 1; fi
		sleep 2
	done
	compose run --rm --no-deps cli --allow-root core install --url="http://${row}.matrix.invalid" --title='Free Library packaged installation matrix' --admin_user='matrix_admin' --admin_password="${admin_password}" --admin_email='matrix@example.invalid' --skip-email --quiet
	compose run --rm --no-deps cli --allow-root rewrite structure '/%postname%/' --quiet
	case "${row}" in
		fresh-neutral|fresh-iarf|legacy|ready-missing-items) ;;
		*) printf 'unknown packaged matrix row: %s\n' "${row}" >&2; exit 1 ;;
	esac
	if [ 'fresh-iarf' = "${row}" ]; then compose run --rm --no-deps cli --allow-root plugin install /fixtures/package/iarf-lms-gateway-fixture.zip --activate --quiet; fi
	case "${row}" in
		fresh-neutral|fresh-iarf)
			compose run --rm --no-deps cli --allow-root plugin install /fixtures/package/free-library.zip --activate --quiet
			;;
		legacy)
			compose run --rm --no-deps cli --allow-root plugin install /fixtures/package/free-library.zip --quiet
			compose run --rm --no-deps -e FL_MATRIX_PHASE=legacy_seed cli --allow-root eval-file /fixtures/packaged-matrix/matrix-fixture.php
			compose run --rm --no-deps cli --allow-root plugin activate free-library --quiet
			;;
		ready-missing-items)
			compose run --rm --no-deps cli --allow-root plugin install /fixtures/package/free-library.zip --quiet
			compose run --rm --no-deps -e FL_MATRIX_PHASE=ready_missing_items_seed cli --allow-root eval-file /fixtures/packaged-matrix/matrix-fixture.php
			compose run --rm --no-deps cli --allow-root plugin activate free-library --quiet
			;;
	esac
	compose run --rm --no-deps --entrypoint sh cli -eu -c 'test -d /var/www/html/wp-content/plugins/free-library; test ! -L /var/www/html/wp-content/plugins/free-library; test ! -e /var/www/html/wp-content/plugins/free-library/src'
	compose exec --no-TTY wordpress php -r 'require "/var/www/html/wp-load.php"; exit(class_exists("Free_Library") ? 0 : 1);'
	compose run --rm --no-deps -e "FL_MATRIX_ROW=${row}" cli --allow-root eval-file /fixtures/packaged-matrix/matrix-assertions.php >"${MATRIX_DIRECTORY}/${row}.assertions.log"
	require_matrix_assertion_result "${MATRIX_DIRECTORY}/${row}.assertions.log" "${row} row passed:"
	if [ 'fresh-iarf' = "${row}" ]; then
		compose run --rm --no-deps cli --allow-root option update iarf_lms_db_version 0.0.0 --autoload=no --quiet
		compose run --rm --no-deps \
			-e "FL_MATRIX_ROW=${row}" \
			-e FL_MATRIX_GATEWAY_PHASE=unready \
			cli --allow-root eval-file /fixtures/packaged-matrix/matrix-assertions.php >"${MATRIX_DIRECTORY}/${row}.unready.log"
		require_matrix_assertion_result "${MATRIX_DIRECTORY}/${row}.unready.log" 'fresh-iarf unready gateway phase passed:'
		compose run --rm --no-deps cli --allow-root option update iarf_lms_db_version 1.0.0 --autoload=no --quiet
		compose run --rm --no-deps \
			-e "FL_MATRIX_ROW=${row}" \
			-e FL_MATRIX_GATEWAY_PHASE=recovered \
			cli --allow-root eval-file /fixtures/packaged-matrix/matrix-assertions.php >"${MATRIX_DIRECTORY}/${row}.recovered.log"
		require_matrix_assertion_result "${MATRIX_DIRECTORY}/${row}.recovered.log" 'fresh-iarf recovered gateway phase passed:'
	fi
	cleanup_row "${row_project}" "${row_env}" 0 || exit 1
	ACTIVE_PROJECT=''; ACTIVE_ENV=''
}

run_row fresh-neutral
run_row fresh-iarf
run_row legacy
run_row ready-missing-items
assert_matrix_harness_at_commit
printf 'Packaged installation matrix passed: Library source commit %s; Network gateway source commit %s; Library archive SHA-256 %s; fixture SHA-256 %s. This is current committed activation-provenance, neutral protected setup, and healthy/unready/recovered gateway-fixture compatibility evidence; it is not browser/container bootstrap or full Network activation.\n' "${LIBRARY_COMMIT}" "${NETWORK_COMMIT}" "${LIBRARY_SHA256}" "${FIXTURE_SHA256}"
