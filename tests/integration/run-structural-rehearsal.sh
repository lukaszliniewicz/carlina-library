#!/usr/bin/env bash
# Run the bounded structural rehearsal: REST request/response contracts,
# query-count stability, and the neutral-install lane.
#
# This is deliberately opt-in and never runs as part of the ordinary suite.
# Disposable synthetic database and site only; no production credentials or
# network providers are touched.
set -Eeuo pipefail
IFS=$'\n\t'

SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
readonly SCRIPT_DIR
PROJECT_ROOT="$(cd -- "${SCRIPT_DIR}/../.." && pwd)"
readonly PROJECT_ROOT
# shellcheck source=tests/integration/lib-rehearsal-skip.sh
source "${SCRIPT_DIR}/lib-rehearsal-skip.sh"
COMPOSE_FILE="${SCRIPT_DIR}/structural-rehearsal.compose.yml"
readonly COMPOSE_FILE
FIXTURE_FILE="${SCRIPT_DIR}/structural-rehearsal.php"
readonly FIXTURE_FILE
CONTRACT_DIR="${PROJECT_ROOT}/tests/fixtures/contracts"
readonly CONTRACT_DIR
RESPONSES_DIR="${CONTRACT_DIR}/responses"
readonly RESPONSES_DIR

command -v docker >/dev/null 2>&1 || {
	printf '%s\n' 'Structural rehearsal requires Docker.' >&2
	exit 1
}
docker compose version >/dev/null 2>&1 || {
	printf '%s\n' 'Structural rehearsal requires the Docker Compose plugin.' >&2
	exit 1
}
test -r "${COMPOSE_FILE}" && test -r "${FIXTURE_FILE}" && test -d "${CONTRACT_DIR}" || {
	printf '%s\n' 'Structural rehearsal files are unavailable.' >&2
	exit 1
}

requested_database="${FL_STRUCTURAL_REHEARSAL_DATABASE:-both}"
case "${requested_database}" in
	both) databases=(mariadb10.11 mysql8.0) ;;
	mysql8.0|mariadb10.11) databases=("${requested_database}") ;;
	*)
		printf 'Unsupported structural rehearsal database selector: %s\n' "${requested_database}" >&2
		exit 2
		;;
esac
readonly -a databases

requested_scopes="${FL_STRUCTURAL_REHEARSAL_SCOPES:-contracts,query-counts,cache-schema,neutral}"
case "${requested_scopes}" in
	*[!a-z,-]*)
		printf 'Unsupported structural rehearsal scopes: %s\n' "${requested_scopes}" >&2
		exit 2
		;;
esac
readonly requested_scopes
update_responses="${FL_STRUCTURAL_UPDATE_RESPONSES:-0}"
case "${update_responses}" in
	0|1) ;;
	*)
		printf '%s\n' 'FL_STRUCTURAL_UPDATE_RESPONSES must be 0 or 1.' >&2
		exit 2
		;;
esac
readonly update_responses

random_hex() {
	if command -v openssl >/dev/null 2>&1; then
		openssl rand -hex "$1"
	else
		od -An -N "$1" -tx1 /dev/urandom | tr -d ' \n'
	fi
}

source_revision="$(git -C "${PROJECT_ROOT}" rev-parse HEAD 2>/dev/null || printf '%s' 'unknown')"
source_dirty=0
if ! git -C "${PROJECT_ROOT}" diff --quiet -- free-library tests/fixtures/contracts; then
	source_dirty=1
fi
if [[ -n "$(git -C "${PROJECT_ROOT}" status --porcelain --untracked-files=normal -- free-library tests/fixtures/contracts)" ]]; then
	source_dirty=1
fi
readonly source_revision source_dirty

run_engine() (
	database="$1"
	case "${database}" in
		mysql8.0)
			db_image='mysql:8.0.45@sha256:4af1f8815716546f5b12410f7621f37f93db8dd11a184706ef59111930b8c2ff'
			;;
		mariadb10.11)
			db_image='mariadb:10.11.18-jammy@sha256:8020e05c4c498d06c87f0a1db010eb79bd6f8fb30e9b763d4690c34ce1e61008'
			;;
	esac

	project="flstruct-$(random_hex 6)"
	if [[ ! "${project}" =~ ^flstruct-[a-f0-9]{12}$ ]]; then
		printf 'Refusing unsafe Compose project name: %s\n' "${project}" >&2
		return 1
	fi
	containers="$(docker ps --all --quiet --filter "label=com.docker.compose.project=${project}")"
	volumes="$(docker volume ls --quiet --filter "label=com.docker.compose.project=${project}")"
	networks="$(docker network ls --quiet --filter "label=com.docker.compose.project=${project}")"
	if [ -n "${containers}${volumes}${networks}" ]; then
		printf 'Refusing colliding Compose project name: %s\n' "${project}" >&2
		return 1
	fi

	umask 077
	tmp_base="${TMPDIR:-/tmp}"
	work_dir="$(mktemp -d "${tmp_base}/free-library-structural-rehearsal.XXXXXX")"
	plugin_dir="${work_dir}/free-library"
	output_dir="${work_dir}/output"
	env_file="${work_dir}/rehearsal.env"
	mkdir -p -- "${plugin_dir}" "${output_dir}"
	# The neutral lane proves the Library without the Google SDK: the packaged
	# autoloader must not be able to load its classes on this host.
	cp -a -- "${PROJECT_ROOT}/free-library/." "${plugin_dir}/"
	rm -rf -- "${plugin_dir}/vendor/google"
	if [ -d "${plugin_dir}/vendor/google" ]; then
		printf '%s\n' 'Could not remove the Google SDK from the neutral plugin copy.' >&2
		return 1
	fi
	# Composer unconditionally requires the Google "files" autoloads; without
	# the SDK they must be absent from the copied autoloader as well.
	sed -i '/google\/apiclient/d' \
		"${plugin_dir}/vendor/composer/autoload_files.php" \
		"${plugin_dir}/vendor/composer/autoload_static.php"

	db_name="fl_struct_$(random_hex 4)"
	db_user="fl_struct_user_$(random_hex 3)"
	db_password="$(random_hex 24)"
	db_root_password="$(random_hex 24)"
	admin_password="$(random_hex 24)"
	cat >"${env_file}" <<EOF
FL_STRUCTURAL_DB_IMAGE=${db_image}
FL_STRUCTURAL_DB_NAME=${db_name}
FL_STRUCTURAL_DB_USER=${db_user}
FL_STRUCTURAL_DB_PASSWORD=${db_password}
FL_STRUCTURAL_DB_ROOT_PASSWORD=${db_root_password}
FL_STRUCTURAL_PLUGIN_DIR=${plugin_dir}
FL_STRUCTURAL_FIXTURE=${FIXTURE_FILE}
FL_STRUCTURAL_CONTRACT_DIR=${CONTRACT_DIR}
FL_STRUCTURAL_OUTPUT_DIR=${output_dir}
FL_STRUCTURAL_SCOPES=${requested_scopes}
FL_STRUCTURAL_SOURCE_REVISION=${source_revision}
FL_STRUCTURAL_SOURCE_DIRTY=${source_dirty}
EOF

	compose() {
		docker compose --project-name "${project}" --env-file "${env_file}" --file "${COMPOSE_FILE}" "$@"
	}

	# shellcheck disable=SC2329 # Invoked indirectly through the EXIT trap.
	cleanup_engine() {
		status=$?
		cleanup_status=0
		trap - EXIT INT TERM HUP
		if ! compose down --volumes --remove-orphans >/dev/null 2>&1; then
			cleanup_status=1
		fi
		rm -rf -- "${work_dir}" || cleanup_status=1
		if [ "${cleanup_status}" -ne 0 ] && [ "${status}" -eq 0 ]; then
			printf 'Structural rehearsal cleanup was incomplete (project=%s).\n' "${project}" >&2
			exit 1
		fi
		exit "${status}"
	}
	trap cleanup_engine EXIT
	trap 'exit 130' INT
	trap 'exit 143' TERM

	printf 'Starting structural rehearsal (%s; project=%s).\n' "${database}" "${project}" >&2
	compose up --detach db wordpress >/dev/null
	attempt=0
	for attempt in $(seq 1 40); do
		if compose exec --no-TTY wordpress test -f /var/www/html/wp-config.php; then
			break
		fi
		if [ "${attempt}" -eq 40 ]; then
			compose logs --no-color db wordpress >&2 || true
			return 1
		fi
		sleep 2
	done
	# The image's root-user health check can pass before the fresh application
	# database/user survive the init-server restart: probe the row credentials.
	# shellcheck disable=SC2016
	for attempt in $(seq 1 40); do
		if compose exec --no-TTY wordpress php -r 'mysqli_report(MYSQLI_REPORT_OFF); $db = mysqli_init(); exit(@mysqli_real_connect($db, "db", getenv("WORDPRESS_DB_USER"), getenv("WORDPRESS_DB_PASSWORD"), getenv("WORDPRESS_DB_NAME"), 3306) ? 0 : 1);'; then
			break
		fi
		if [ "${attempt}" -eq 40 ]; then
			compose logs --no-color db wordpress >&2 || true
			return 1
		fi
		sleep 2
	done
	compose run --rm --no-deps cli --allow-root core install --url='http://structural-rehearsal.invalid' --title='Free Library structural rehearsal' --admin_user='structural_admin' --admin_password="${admin_password}" --admin_email='structural-admin@example.invalid' --skip-email --quiet
	compose run --rm --no-deps cli --allow-root rewrite structure '/%postname%/' --quiet

	if printf '%s' "${requested_scopes}" | grep -Eq '(^|,)contracts(,|$)' && printf '%s' "${requested_scopes}" | grep -Eq '(^|,)neutral(,|$)'; then
		printf '%s\n' 'NOTE: activation on an empty database is proven by the standalone neutral command (npm run test:neutral-installation-rehearsal); this combined run starts with contracts so committed response identities stay literal.'
	fi

	result="$(compose run --rm --no-deps fixture)"
	printf '%s\n' "${result}"
	skipped=()
	skipped_field="$(printf '%s\n' "${result}" | grep -o '"skipped":\[[^]]*\]' || true)"
	if [ -n "${skipped_field}" ]; then
		mapfile -t skipped < <(printf '%s' "${skipped_field#*[}" | tr -d ']"' | tr ',' '\n' | sed '/^$/d')
	fi
	for family in "${skipped[@]}"; do
		rehearsal_skip_warn "${family}" 'known native limitation; see the structural rehearsal header'
	done
	rehearsal_skip_exit "${skipped[@]}"

	if [ "${update_responses}" = '1' ]; then
		mkdir -p -- "${RESPONSES_DIR}"
		for response_file in "${output_dir}"/*.json; do
			[ -e "${response_file}" ] || continue
			install -m 0644 -- "${response_file}" "${RESPONSES_DIR}/$(basename -- "${response_file}")"
		done
		printf '%s\n' 'Updated committed contract response fixtures.' >&2
	else
		drift=0
		for response_file in "${output_dir}"/*.json; do
			[ -e "${response_file}" ] || continue
			committed="${RESPONSES_DIR}/$(basename -- "${response_file}")"
			if [ ! -f "${committed}" ]; then
				printf 'Missing committed contract response fixture: %s\n' "${committed}" >&2
				return 1
			fi
			diff -u -- "${committed}" "${response_file}" || drift=1
		done
		if [ "${drift}" != 0 ]; then
			printf 'Contract response drift: regenerate with FL_STRUCTURAL_UPDATE_RESPONSES=1.\n' >&2
			return 1
		fi
	fi
	printf 'Structural rehearsal passed (%s).\n' "${database}"
)

for database in "${databases[@]}"; do
	run_engine "${database}"
done
