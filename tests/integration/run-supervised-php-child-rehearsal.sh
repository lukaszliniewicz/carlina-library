#!/usr/bin/env bash
# Run the packaged supervised-PHP-child protocol rehearsal. This is deliberately
# opt-in and has no WordPress, database, source, or runtime activation path.
set -Eeuo pipefail
IFS=$'\n\t'

SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
readonly SCRIPT_DIR
PROJECT_ROOT="$(cd -- "${SCRIPT_DIR}/../.." && pwd)"
readonly PROJECT_ROOT
COMPOSE_FILE="${SCRIPT_DIR}/supervised-php-child-rehearsal.compose.yml"
readonly COMPOSE_FILE
FIXTURE_DIRECTORY="${SCRIPT_DIR}/../fixtures/integration"
readonly FIXTURE_DIRECTORY
FIXTURE_FILE='/fixtures/integration/supervised-php-child-rehearsal.php'
readonly FIXTURE_FILE
ARCHIVE_BUILDER="${PROJECT_ROOT}/scripts/build-release-archive.sh"
readonly ARCHIVE_BUILDER

command -v docker >/dev/null 2>&1 || {
	printf '%s\n' 'Supervised PHP child rehearsal requires Docker with the Compose plugin.' >&2
	exit 1
}
docker compose version >/dev/null 2>&1 || {
	printf '%s\n' 'Supervised PHP child rehearsal requires the Docker Compose plugin.' >&2
	exit 1
}
test -r "${FIXTURE_DIRECTORY}/supervised-php-child-rehearsal.php" || {
	printf '%s\n' 'Supervised PHP child rehearsal fixture is unavailable.' >&2
	exit 1
}

random_hex() {
	if command -v openssl >/dev/null 2>&1; then
		openssl rand -hex "$1"
	else
		od -An -N "$1" -tx1 /dev/urandom | tr -d ' \n'
	fi
}

# The project name is intentionally not caller-overridable. The collision
# check below happens before any temporary state or teardown trap is created.
PROJECT="flphp-$(random_hex 6)"
readonly PROJECT
case "${PROJECT}" in
	flphp-[a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9][a-f0-9])
		;;
	*)
		printf 'Refusing unsafe Compose project name: %s\n' "${PROJECT}" >&2
		exit 1
		;;
esac

project_resources_exist() {
	local containers volumes networks
	if ! containers="$(docker ps --all --quiet --filter "label=com.docker.compose.project=${PROJECT}" 2>/dev/null)"; then
		return 2
	fi
	if ! volumes="$(docker volume ls --quiet --filter "label=com.docker.compose.project=${PROJECT}" 2>/dev/null)"; then
		return 2
	fi
	if ! networks="$(docker network ls --quiet --filter "label=com.docker.compose.project=${PROJECT}" 2>/dev/null)"; then
		return 2
	fi
	if [ -n "${containers}" ] || [ -n "${volumes}" ] || [ -n "${networks}" ]; then
		return 0
	fi
	return 1
}

resource_status=0
if project_resources_exist; then
	resource_status=0
else
	resource_status=$?
fi
case "${resource_status}" in
	0)
		printf 'Refusing colliding Compose project name: %s\n' "${PROJECT}" >&2
		exit 1
		;;
	1)
		;;
	*)
		printf 'Refusing unverifiable Compose project name: %s\n' "${PROJECT}" >&2
		exit 1
		;;
esac

umask 077
TMP_BASE="${TMPDIR:-/tmp}"
readonly TMP_BASE
PACKAGE_DIRECTORY="$(mktemp -d "${TMP_BASE}/free-library-supervised-php-package.XXXXXX")"
PACKAGE_FILE="${PACKAGE_DIRECTORY}/free-library.zip"
PACKAGE_ROOT="${PACKAGE_DIRECTORY}/root"
ENV_FILE="$(mktemp "${TMP_BASE}/free-library-supervised-php-rehearsal.env.XXXXXX")"
readonly PACKAGE_DIRECTORY PACKAGE_FILE PACKAGE_ROOT ENV_FILE

compose() {
	local args=(
		--project-name "${PROJECT}"
		--env-file "${ENV_FILE}"
		--profile supervised-php-child
		--file "${COMPOSE_FILE}"
	)
	docker compose "${args[@]}" "$@"
}

cleanup() {
	local status=$?
	local cleanup_status=0
	local resources_status=0
	local attempt
	trap - EXIT INT TERM HUP

	attempt=0
	while [ "${attempt}" -lt 3 ]; do
		attempt=$(( attempt + 1 ))
		compose down --volumes --remove-orphans >/dev/null 2>&1 || true
		if project_resources_exist; then
			resources_status=0
		else
			resources_status=$?
		fi
		[ "${resources_status}" -eq 1 ] && break
		sleep 1
	done
	if project_resources_exist; then
		cleanup_status=1
	else
		resources_status=$?
		[ "${resources_status}" -eq 1 ] || cleanup_status=1
	fi

	if [ -n "${ENV_FILE:-}" ]; then
		case "${ENV_FILE}" in
			"${TMP_BASE}"/free-library-supervised-php-rehearsal.env.*)
				rm -f -- "${ENV_FILE}" || cleanup_status=1
				[ ! -e "${ENV_FILE}" ] || cleanup_status=1
				;;
			*) cleanup_status=1 ;;
		esac
	fi
	if [ -n "${PACKAGE_DIRECTORY:-}" ]; then
		case "${PACKAGE_DIRECTORY}" in
			"${TMP_BASE}"/free-library-supervised-php-package.*)
				if [ -L "${PACKAGE_DIRECTORY}" ]; then
					cleanup_status=1
				elif [ -e "${PACKAGE_DIRECTORY}" ]; then
					chmod -R u+rwX -- "${PACKAGE_DIRECTORY}" || cleanup_status=1
					rm -rf -- "${PACKAGE_DIRECTORY}" || cleanup_status=1
				fi
				[ ! -e "${PACKAGE_DIRECTORY}" ] || cleanup_status=1
				;;
			*) cleanup_status=1 ;;
		esac
	fi

	if [ "${cleanup_status}" -ne 0 ]; then
		printf 'Supervised PHP child rehearsal cleanup was incomplete (project=%s).\n' "${PROJECT}" >&2
		[ "${status}" -eq 0 ] && exit 1
	fi
	exit "${status}"
}

mkdir -p -- "${PACKAGE_ROOT}"
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
trap 'exit 129' HUP

cat >"${ENV_FILE}" <<EOF
FL_SUPERVISED_PACKAGE_ROOT=${PACKAGE_ROOT}/free-library
FL_SUPERVISED_FIXTURE_DIR=${FIXTURE_DIRECTORY}
EOF

printf '%s\n' 'Building the packaged supervised PHP child rehearsal artifact.'
( cd -- "${PROJECT_ROOT}"; npm run build )
bash "${ARCHIVE_BUILDER}" "${PACKAGE_FILE}"
unzip -q "${PACKAGE_FILE}" -d "${PACKAGE_ROOT}"
test -d "${PACKAGE_ROOT}/free-library"
# The package is immutable for the entire container run. The host-side owner
# may restore permissions only during the validated temporary-directory cleanup.
find "${PACKAGE_ROOT}/free-library" -type d -exec chmod 0555 {} +
find "${PACKAGE_ROOT}/free-library" -type f -exec chmod 0444 {} +
chmod 0755 -- "${PACKAGE_DIRECTORY}" "${PACKAGE_ROOT}"

# Compose parsing is checked before creating a container or named volume.
compose config --quiet

printf 'Starting disposable supervised PHP child rehearsal (%s).\n' "${PROJECT}"
compose run --rm --no-deps private-init >/dev/null

# Keep this probe inside the pinned image. It proves the exact runtime and
# read-only bind semantics before the fixture can create any child script.
# shellcheck disable=SC2016
compose run --rm --no-deps --entrypoint sh fixture -eu -c 'test "$(id -u)" = 33; test "$(id -g)" = 33; test "$(stat -c %u /usr/local/bin/php)" = 0; test "$(stat -c %a /usr/local/bin/php)" = 755; test "$(stat -c %F /usr/local/bin/php)" = "regular file"; test -x /usr/local/bin/php; php -r "if (!preg_match(\"/^8[.]2[.]/\", PHP_VERSION)) exit(1);"; test ! -w /opt/free-library; test ! -w /fixtures/integration; test "$(stat -c %u:%a /var/lib/free-library-supervisor)" = 33:700; awk "\$5 == \"/opt/free-library\" { count = split(\$6, options, \",\"); for (slot = 1; slot <= count; slot++) if (options[slot] == \"ro\") found = 1 } END { exit found ? 0 : 1 }" /proc/self/mountinfo; awk "\$5 == \"/fixtures/integration\" { count = split(\$6, options, \",\"); for (slot = 1; slot <= count; slot++) if (options[slot] == \"ro\") found = 1 } END { exit found ? 0 : 1 }" /proc/self/mountinfo; php -r "foreach (array(\"proc_open\",\"proc_get_status\",\"proc_terminate\",\"proc_close\",\"stream_set_blocking\",\"stream_select\",\"fread\",\"fwrite\",\"feof\",\"fclose\",\"hrtime\",\"usleep\",\"posix_getpid\",\"posix_mkfifo\",\"posix_geteuid\",\"posix_getegid\") as \$name) { if (!function_exists(\$name)) exit(1); }"'

compose run --rm --no-deps fixture "${FIXTURE_FILE}"
printf '%s\n' 'Supervised PHP child rehearsal passed (packaged plugin; read-only artifact; bounded direct-child supervision).'
