#!/usr/bin/env bash
set -Eeuo pipefail
IFS=$'\n\t'

SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
readonly SCRIPT_DIR
PROJECT_ROOT="$(cd -- "${SCRIPT_DIR}/.." && pwd)"
readonly PROJECT_ROOT
PLUGIN_ROOT="${PROJECT_ROOT}/free-library"
readonly PLUGIN_ROOT

usage() {
	printf 'Usage: %s [output.zip] [--replace]\n' "${0##*/}" >&2
}

OUTPUT_ARGUMENT='dist/free-library.zip'
REPLACE='no'
if [ "${1:-}" != '' ] && [ "${1:-}" != '--replace' ]; then
	OUTPUT_ARGUMENT=$1
	shift
fi
if [ "${1:-}" = '--replace' ]; then
	REPLACE='yes'
	shift
fi
if [ "$#" -ne 0 ]; then
	usage
	exit 2
fi

case "${OUTPUT_ARGUMENT}" in
	'' | */ | . | ..)
		printf 'Refusing invalid release archive path: %s\n' "${OUTPUT_ARGUMENT}" >&2
		exit 2
		;;
	/*) OUTPUT_PATH=${OUTPUT_ARGUMENT} ;;
	*) OUTPUT_PATH="${PROJECT_ROOT}/${OUTPUT_ARGUMENT}" ;;
esac

command -v zip >/dev/null 2>&1 || {
	printf '%s\n' 'Release archive construction requires zip.' >&2
	exit 1
}
command -v unzip >/dev/null 2>&1 || {
	printf '%s\n' 'Release archive verification requires unzip.' >&2
	exit 1
}
command -v python3 >/dev/null 2>&1 || {
	printf '%s\n' 'Release archive normalization requires Python 3.' >&2
	exit 1
}
command -v php >/dev/null 2>&1 || {
	printf '%s\n' 'Release archive runtime verification requires PHP.' >&2
	exit 1
}
command -v node >/dev/null 2>&1 || {
	printf '%s\n' 'Release archive documentation verification requires Node.js 20 or newer.' >&2
	exit 1
}
node -e 'if (Number.parseInt(process.versions.node.split(".")[0], 10) < 20) process.exit(1)' || {
	printf '%s\n' 'Release archive documentation verification requires Node.js 20 or newer.' >&2
	exit 1
}
test -d "${PLUGIN_ROOT}" || {
	printf '%s\n' 'The free-library plugin source directory is missing.' >&2
	exit 1
}

node "${PROJECT_ROOT}/scripts/audit-public-documentation.mjs" --plugin-root "${PLUGIN_ROOT}"

OUTPUT_DIRECTORY=${OUTPUT_PATH%/*}
if [ "${OUTPUT_DIRECTORY}" = "${OUTPUT_PATH}" ]; then
	OUTPUT_DIRECTORY=${PROJECT_ROOT}
fi
mkdir -p -- "${OUTPUT_DIRECTORY}"
OUTPUT_DIRECTORY="$(cd -- "${OUTPUT_DIRECTORY}" && pwd)"
OUTPUT_PATH="${OUTPUT_DIRECTORY}/${OUTPUT_PATH##*/}"
readonly OUTPUT_DIRECTORY OUTPUT_PATH

case "${OUTPUT_PATH}" in
	"${PLUGIN_ROOT}" | "${PLUGIN_ROOT}"/*)
		printf '%s\n' 'The release archive must not be written inside the plugin source tree.' >&2
		exit 2
		;;
esac
if [ -L "${OUTPUT_PATH}" ] || { [ -e "${OUTPUT_PATH}" ] && [ ! -f "${OUTPUT_PATH}" ]; }; then
	printf 'Refusing non-regular release archive target: %s\n' "${OUTPUT_PATH}" >&2
	exit 2
fi
if [ -e "${OUTPUT_PATH}" ] && [ "${REPLACE}" != 'yes' ]; then
	printf 'Refusing to overwrite existing release archive: %s\n' "${OUTPUT_PATH}" >&2
	exit 1
fi

RAW_ARCHIVE_TEMP=''
ARCHIVE_TEMP=''
LISTING_TEMP=''
SYMLINK_LISTING_TEMP=''
RUNTIME_TEMP=''
cleanup() {
	local owned_temp
	for owned_temp in "${RAW_ARCHIVE_TEMP}" "${ARCHIVE_TEMP}" "${LISTING_TEMP}" "${SYMLINK_LISTING_TEMP}"; do
		if [ -n "${owned_temp}" ]; then
			rm -f -- "${owned_temp}"
		fi
	done
	case "${RUNTIME_TEMP}" in
		"${TMPDIR:-/tmp}"/free-library-release-runtime.*)
			rm -rf -- "${RUNTIME_TEMP}"
			;;
	esac
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
trap 'exit 129' HUP
# The templates end in the Xs mktemp requires everywhere; a suffix after them
# is a GNU extension. The temporary ZIP names need no extension.
RAW_ARCHIVE_TEMP="$(mktemp "${OUTPUT_DIRECTORY}/.free-library-release-raw.XXXXXX")"
ARCHIVE_TEMP="$(mktemp "${OUTPUT_DIRECTORY}/.free-library-release.XXXXXX")"
LISTING_TEMP="$(mktemp "${OUTPUT_DIRECTORY}/.free-library-release-listing.XXXXXX")"
SYMLINK_LISTING_TEMP="$(mktemp "${OUTPUT_DIRECTORY}/.free-library-release-symlinks.XXXXXX")"
RUNTIME_TEMP="$(mktemp -d "${TMPDIR:-/tmp}/free-library-release-runtime.XXXXXX")"
readonly RAW_ARCHIVE_TEMP ARCHIVE_TEMP LISTING_TEMP SYMLINK_LISTING_TEMP RUNTIME_TEMP
rm -f -- "${RAW_ARCHIVE_TEMP}" "${ARCHIVE_TEMP}"

# Ambient Info-ZIP options must not remove explicit directory entries.
unset ZIPOPT

# This is the single release-archive exclusion contract. Keep package tests and
# archive consumers pointed at this builder instead of copying the list.
readonly ZIP_EXCLUDES=(
	'*.git*'
	'*/node_modules/*'
	'*/.DS_Store'
	'*/.serena'
	'*/.serena/*'
	'free-library/src/*'
	'free-library/graphify-out/*'
	'*/vendor/composer/tmp-*'
	'*/.env*'
	'*/.gitignore'
	'*/.editorconfig'
	'*/tsconfig.json'
	'*.map'
	# Keys, certificates and database dumps never belong in a distributed
	# plugin. No runtime CA bundle ships in free-library/vendor, so excluding
	# every certificate is safe; a future bundled bundle needs a reviewed
	# exception here.
	'*.pem'
	'*.key'
	'*.p12'
	'*.pfx'
	'*.crt'
	'*.sql'
	'*.sql.gz'
	'*.sqlite'
	'*.db'
)
LANGUAGE_EXCLUDES=()

# Bash 3.2 (the system Bash on macOS) has no ${value,,}; keep the script
# portable with the standard tool instead.
lowercase() {
	printf '%s' "$1" | tr '[:upper:]' '[:lower:]'
}

language_artifact_is_excluded() {
	local relative_path
	relative_path=$(lowercase "$1")
	local basename=${relative_path##*/}
	case "${relative_path}" in
		*/.git/* | */.serena/* | */__fixtures__/* | */__tests__/* | */compiler-maps/* | */fixture/* | */fixtures/* | */node_modules/* | */source-maps/* | */test/* | */tests/*)
			return 0
			;;
	esac
	if [[ "${basename}" == *.map.json || "${basename}" =~ (^|[._-])(compiler|source)[._-]?maps?([._-]|$) || "${basename}" == *fixture* || "${basename}" == *synthetic* ]] || \
		[[ "${basename}" =~ (^|[._-])test([._-]|$) ]]; then
		return 0
	fi
	return 1
}

if [ -d "${PLUGIN_ROOT}/languages" ]; then
	while IFS= read -r -d '' language_file; do
		case "$(lowercase "${language_file}")" in
			*.mo | *.json)
				if language_artifact_is_excluded "${language_file#"${PLUGIN_ROOT}/"}"; then
					LANGUAGE_EXCLUDES+=("free-library/${language_file#"${PLUGIN_ROOT}/"}")
				fi
				;;
		esac
	done < <(find "${PLUGIN_ROOT}/languages" -type f -print0)
fi

(
	cd -- "${PROJECT_ROOT}"
	# -y stores symlinks as symlinks instead of following them, so a link in
	# the source tree cannot silently ship its target (or duplicate a tree).
	zip -q -r -y "${RAW_ARCHIVE_TEMP}" free-library -x "${ZIP_EXCLUDES[@]}" "${LANGUAGE_EXCLUDES[@]}"
)
python3 "${SCRIPT_DIR}/normalize-release-archive.py" "${RAW_ARCHIVE_TEMP}" "${ARCHIVE_TEMP}"
unzip -tqq "${ARCHIVE_TEMP}"
unzip -Z1 "${ARCHIVE_TEMP}" >"${LISTING_TEMP}"

if ! awk '
	{
		if (index($0, "free-library/") != 1 || $0 ~ /[[:cntrl:]]/ || index($0, "\\") != 0) exit 1
		entry = $0
		sub(/\/$/, "", entry)
		count = split(entry, components, "/")
		for (i = 1; i <= count; i++) {
			if (components[i] == "" || components[i] == "." || components[i] == ".." || components[i] ~ /[ .]$/) exit 1
		}
	}
' "${LISTING_TEMP}"; then
	printf '%s\n' 'Release archive contains an unsafe or out-of-scope path.' >&2
	exit 1
fi
if sort "${LISTING_TEMP}" | uniq -d | grep -q .; then
	printf '%s\n' 'Release archive contains duplicate entries.' >&2
	exit 1
fi
unzip -Z -v "${ARCHIVE_TEMP}" >"${SYMLINK_LISTING_TEMP}"
if grep -Eq 'Unix file attributes \(120[0-7]{3} octal\):[[:space:]]+l' "${SYMLINK_LISTING_TEMP}"; then
	printf '%s\n' 'Release archive contains a symlink.' >&2
	exit 1
fi

REQUIRED_ENTRIES=(
	'free-library/free-library.php'
	'free-library/docs/mcp/setup.md'
	'free-library/docs/mcp/files.md'
	'free-library/docs/mcp/catalogue.md'
	'free-library/docs/mcp/translations.md'
	'free-library/LICENSE'
	'free-library/THIRD_PARTY_NOTICES.md'
	'free-library/third-party-components.json'
	'free-library/build/pdfjs-wasm/LICENSE_OPENJPEG'
	'free-library/build/pdfjs-wasm/LICENSE_PDFJS_OPENJPEG'
	'free-library/build/pdfjs-wasm/LICENSE_PDFJS_QCMS'
	'free-library/build/pdfjs-wasm/LICENSE_QCMS'
	'free-library/build/pdfjs-wasm/openjpeg.wasm'
	'free-library/build/pdfjs-wasm/openjpeg_nowasm_fallback.js'
	'free-library/build/pdfjs-wasm/qcms_bg.wasm'
	'free-library/licenses/pdfjs-dist-Apache-2.0.txt'
	'free-library/licenses/lucide-react-ISC-MIT.txt'
	'free-library/licenses/tailwindcss-MIT.txt'
	'free-library/build/reader-fonts/manifest.json'
	'free-library/build/reader-fonts/literata-LICENSE.txt'
	'free-library/build/reader-fonts/source-serif-4-LICENSE.txt'
	'free-library/build/reader-fonts/atkinson-hyperlegible-LICENSE.txt'
	'free-library/build/reader-fonts/lexend-LICENSE.txt'
	'free-library/build/reader-fonts/opendyslexic-LICENSE.txt'
	'free-library/composer.json'
	'free-library/composer.lock'
	'free-library/vendor/autoload.php'
	'free-library/vendor/composer/installed.json'
	'free-library/vendor/ralouphie/getallheaders/src/getallheaders.php'
	'free-library/includes/core/class-free-library-installation-context.php'
	'free-library/includes/core/class-free-library-lms-adapter.php'
	'free-library/includes/core/class-free-library-lms-authoring-adapter.php'
	'free-library/includes/core/interface-free-library-catalogue-source.php'
	'free-library/includes/core/interface-free-library-blob-store.php'
	'free-library/includes/core/interface-free-library-delivery-service.php'
	'free-library/includes/core/interface-free-library-durable-job-store.php'
	'free-library/includes/core/interface-free-library-durable-job-handler.php'
	'free-library/includes/core/interface-free-library-source-configuration-handler.php'
	'free-library/includes/core/interface-free-library-source-secret-key-provider.php'
	'free-library/includes/core/interface-free-library-source-analysis-content-key-provider.php'
	'free-library/includes/core/interface-free-library-ordered-spool-producer.php'
	'free-library/includes/core/class-free-library-ordered-spool-producer-contract.php'
	'free-library/includes/core/class-free-library-private-sqlite-spool-state.php'
	'free-library/includes/core/class-free-library-gnu-find-listing-runner.php'
	'free-library/includes/core/class-free-library-linux-sqlite-find-producer.php'
	'free-library/includes/core/class-free-library-source-canonical-json.php'
	'free-library/includes/core/class-free-library-direct-source-admission-contract.php'
	'free-library/includes/core/class-free-library-direct-source-delivery-proof-contract.php'
	'free-library/includes/core/class-free-library-source-analysis-evidence-contract.php'
	'free-library/includes/core/class-free-library-source-import-review-contract.php'
	'free-library/includes/core/class-free-library-source-import-review-journal-contract.php'
	'free-library/includes/core/class-free-library-source-import-review-authority-contract.php'
	'free-library/includes/core/class-free-library-source-import-direct-probe-authority-contract.php'
	'free-library/includes/core/class-free-library-source-import-review-journal.php'
	'free-library/includes/core/class-free-library-source-import-application-contract.php'
	'free-library/includes/core/class-free-library-direct-source-import-application-execution-contract.php'
	'free-library/includes/core/class-free-library-catalogue-import-policy-contract.php'
	'free-library/includes/core/class-free-library-blob-store-registry.php'
	'free-library/includes/core/class-free-library-managed-blob-stat-probe.php'
	'free-library/includes/core/class-free-library-source-import-application-journal-contract.php'
	'free-library/includes/core/class-free-library-source-import-application-reconciliation-contract.php'
	'free-library/includes/core/class-free-library-source-import-application-execution-contract.php'
	'free-library/includes/core/class-free-library-source-import-application-journal.php'
	'free-library/includes/core/class-free-library-source-import-managed-copy-handler.php'
	'free-library/includes/core/class-free-library-source-import-managed-copy-reconciler.php'
	'free-library/includes/core/class-free-library-local-mount-configuration-handler.php'
	'free-library/includes/core/class-free-library-local-mount-allowlist.php'
	'free-library/includes/core/class-free-library-local-mount-spool-binding.php'
	'free-library/includes/core/class-free-library-local-mount-source.php'
	'free-library/includes/core/class-free-library-direct-source-registry.php'
	'free-library/includes/core/class-free-library-direct-source-delivery-proof-store.php'
	'free-library/includes/core/class-free-library-direct-source-import-application-composer.php'
	'free-library/includes/core/class-free-library-local-mount-ready-spool-scan-enumerator.php'
	'free-library/includes/core/class-free-library-local-private-blob-store.php'
	'free-library/includes/core/class-free-library-local-private-delivery-service.php'
	'free-library/includes/core/class-free-library-source-configuration-handler-registry.php'
	'free-library/includes/core/class-free-library-source-boundary-contract.php'
	'free-library/includes/core/class-free-library-durable-job-handler-registry.php'
	'free-library/includes/core/class-free-library-durable-job-database-store.php'
	'free-library/includes/core/class-free-library-durable-job-executor.php'
	'free-library/includes/core/class-free-library-durable-job-runner.php'
	'free-library/includes/core/class-free-library-durable-job-runner-trigger.php'
	'free-library/includes/class-free-library-jobs-cli.php'
	'free-library/includes/core/class-free-library-managed-copy-job-contract.php'
	'free-library/includes/core/class-free-library-managed-copy-supervised-job-handler.php'
	'free-library/includes/core/class-free-library-managed-copy-job-child.php'
	'free-library/includes/core/class-free-library-managed-copy-job-child-composer.php'
	'free-library/bin/managed-copy-job-child.php'
	'free-library/includes/core/class-free-library-source-link-store.php'
	'free-library/includes/core/class-free-library-source-removal-store.php'
	'free-library/includes/core/class-free-library-source-removal-job-handler.php'
	'free-library/includes/services/interface-free-library-open-file.php'
	'free-library/includes/services/class-free-library-open-handle.php'
	'free-library/includes/services/class-free-library-open-remote-file.php'
	'free-library/includes/services/class-free-library-linked-file-service.php'
	'free-library/includes/core/class-free-library-person-name.php'
	'free-library/includes/core/class-free-library-source-page-text.php'
	'free-library/includes/core/class-free-library-title-text.php'
	'free-library/includes/core/class-free-library-source-work-grouper.php'
	'free-library/includes/core/class-free-library-catalogue-work-matcher.php'
	'free-library/includes/core/class-free-library-source-lookup-rules.php'
	'free-library/includes/core/class-free-library-source-lookup-client.php'
	'free-library/includes/core/class-free-library-source-lookup-store.php'
	'free-library/includes/core/class-free-library-source-matching-job-handler.php'
	'free-library/includes/core/class-free-library-source-enrichment-job-handler.php'
	'free-library/includes/core/class-free-library-source-reconciliation-store.php'
	'free-library/includes/core/class-free-library-source-file-presence.php'
	'free-library/includes/core/class-free-library-source-reconciliation-job-handler.php'
	'free-library/includes/core/class-free-library-source-object-analysis-store.php'
	'free-library/includes/core/class-free-library-source-proposal-store.php'
	'free-library/includes/core/class-free-library-source-review-store.php'
	'free-library/includes/core/class-free-library-source-work-payload.php'
	'free-library/includes/core/trait-free-library-source-store.php'
	'free-library/includes/core/class-free-library-source-folder-store.php'
	'free-library/includes/core/class-free-library-source-scan-analysis-store.php'
	'free-library/includes/core/class-free-library-local-mount-source-analyzer.php'
	'free-library/includes/core/class-free-library-local-mount-import-reader.php'
	'free-library/includes/core/class-free-library-source-boundary-storage.php'
	'free-library/includes/core/class-free-library-source-boundary-migration.php'
	'free-library/includes/core/class-free-library-source-configuration-store.php'
	'free-library/includes/core/class-free-library-source-secret-crypto.php'
	'free-library/includes/core/class-free-library-source-secret-store.php'
	'free-library/includes/core/class-free-library-source-registry.php'
	'free-library/includes/core/class-free-library-catalogue-asset-binding-contract.php'
	'free-library/includes/core/class-free-library-managed-blob-cleanup-request-contract.php'
	'free-library/includes/core/class-free-library-managed-blob-cleanup-request-journal.php'
	'free-library/includes/core/class-free-library-source-retention-review-contract.php'
	'free-library/includes/core/class-free-library-source-retention-local-stat-contract.php'
	'free-library/includes/core/class-free-library-source-retention-quarantine-contract.php'
	'free-library/includes/core/class-free-library-source-retention-journal-contract.php'
	'free-library/includes/core/class-free-library-source-retention-journal.php'
	'free-library/includes/core/class-free-library-source-retention-local-stat-composer.php'
	'free-library/includes/core/class-free-library-source-retention-quarantine-composer.php'
	'free-library/includes/core/class-free-library-catalogue-asset-resolver.php'
	'free-library/includes/core/class-free-library-local-mount-direct-delivery-service.php'
	'free-library/includes/translation-v1/class-translation-contract-v1.php'
	'free-library/includes/review-v1/class-translation-review-v1.php'
	'free-library/includes/services/class-free-library-translation-runs-schema.php'
	'free-library/includes/services/class-free-library-translation-run-domain.php'
	'free-library/includes/services/class-free-library-translation-run-service.php'
	'free-library/includes/rest-api/class-free-library-rest-translation-runs-controller.php'
)
APPEARANCE_RUNTIME_SOURCE="${PLUGIN_ROOT}/includes/appearance-v1"
if [ -L "${APPEARANCE_RUNTIME_SOURCE}" ] || [ ! -d "${APPEARANCE_RUNTIME_SOURCE}" ]; then
		printf '%s\n' 'Appearance runtime path must be a real directory.' >&2
		exit 1
fi
for appearance_file in bootstrap.js provider.php locale.php tokens.css boundary.ts manifest.json; do
		REQUIRED_ENTRIES+=("free-library/includes/appearance-v1/${appearance_file}")
done
readonly REQUIRED_ENTRIES
for required_entry in "${REQUIRED_ENTRIES[@]}"; do
	grep -Fqx -- "${required_entry}" "${LISTING_TEMP}" || {
		printf 'Release archive is missing required entry: %s\n' "${required_entry}" >&2
		exit 1
	}
done

if grep -Eqi '(^|/)node_modules/|^free-library/(src|graphify-out)/|(^|/)vendor/composer/tmp-[^/]*$|(^|/)\.DS_Store$|(^|/)\.serena(/|$)|(^|/)\.env[^/]*$|(^|/)[^/]*(credentials?|service[-_]?account|client[-_]?secret|oauth[-_]?client)[^/]*\.json$|(^|/)\.(gitignore|editorconfig)$|(^|/)tsconfig\.json$|\.map$|\.(pem|key|p12|pfx|crt|sql|sqlite|db)$|\.sql\.gz$' "${LISTING_TEMP}"; then
	printf '%s\n' 'Release archive contains a forbidden development or secret-bearing entry.' >&2
	exit 1
fi

unzip -q "${ARCHIVE_TEMP}" -d "${RUNTIME_TEMP}"
node --input-type=module - "${PLUGIN_ROOT}" "${RUNTIME_TEMP}/free-library" <<'NODE'
import assert from 'node:assert/strict';
import { createHash } from 'node:crypto';
import { existsSync, lstatSync, readdirSync, readFileSync } from 'node:fs';
import path from 'node:path';

const [sourceRoot, archiveRoot] = process.argv.slice(2);
const appearanceAssets = ['bootstrap.js', 'provider.php', 'locale.php', 'tokens.css', 'boundary.ts'];
const excludedLanguageDirectories = new Set([
    '.git', '.serena', '__fixtures__', '__tests__', 'compiler-maps', 'fixture', 'fixtures',
    'node_modules', 'source-maps', 'test', 'tests',
]);

function isCompiledLanguageArtifact(relativePath) {
    const components = relativePath.split('/');
    const basename = components.at(-1).toLowerCase();
    if (components.slice(0, -1).some((component) => excludedLanguageDirectories.has(component.toLowerCase())))
        return false;
    if (!/\.(?:mo|json)$/i.test(basename) || /\.map\.json$/i.test(basename)) return false;
    if (/(^|[._-])(?:compiler|source)[._-]?maps?(?:[._-]|$)/i.test(basename)) return false;
    if (/fixture|synthetic/i.test(basename)) return false;
    return !/(^|[._-])test(?:[._-]|$)/i.test(basename);
}

function listLanguageFiles(root, includeExcluded = false) {
    const languagesRoot = path.join(root, 'languages');
    if (!existsSync(languagesRoot)) return [];
    const rootInfo = lstatSync(languagesRoot);
    assert.ok(rootInfo.isDirectory() && !rootInfo.isSymbolicLink(), 'Languages path must be a real directory');
    const files = [];
    const visit = (directory, relativeDirectory = '') => {
        for (const entry of readdirSync(directory, { withFileTypes: true }).sort((a, b) => a.name.localeCompare(b.name))) {
            const relativePath = relativeDirectory ? `${relativeDirectory}/${entry.name}` : entry.name;
            const absolutePath = path.join(directory, entry.name);
            assert.ok(!entry.isSymbolicLink(), `Symlink in languages: ${relativePath}`);
            if (entry.isDirectory()) {
                if (includeExcluded || !excludedLanguageDirectories.has(entry.name.toLowerCase()))
                    visit(absolutePath, relativePath);
                continue;
            }
            assert.ok(entry.isFile(), `Non-regular language entry: ${relativePath}`);
            if (!/\.(?:mo|json)$/i.test(entry.name)) continue;
            const selected = isCompiledLanguageArtifact(relativePath);
            if (selected || includeExcluded) files.push({ relativePath: `languages/${relativePath}`, selected });
        }
    };
    visit(languagesRoot);
    return files;
}

const sourceLanguageFiles = listLanguageFiles(sourceRoot);
const archivedLanguageFiles = listLanguageFiles(archiveRoot, true);
assert.deepEqual(
    archivedLanguageFiles.filter((file) => file.selected).map((file) => file.relativePath).sort(),
    sourceLanguageFiles.map((file) => file.relativePath).sort(),
    'Packaged language catalogue set differs from source',
);
assert.ok(
    archivedLanguageFiles.every((file) => file.selected),
    'Archive contains a language fixture or compiler map',
);
for (const { relativePath } of sourceLanguageFiles)
    assert.deepEqual(
        readFileSync(path.join(archiveRoot, relativePath)),
        readFileSync(path.join(sourceRoot, relativePath)),
        `Packaged language bytes differ: ${relativePath}`,
    );

const appearanceRelative = 'includes/appearance-v1';
const sourceAppearance = path.join(sourceRoot, appearanceRelative);
const archiveAppearance = path.join(archiveRoot, appearanceRelative);
assert.ok(existsSync(sourceAppearance), 'Required appearance runtime source is missing');
{
    const appearanceInfo = lstatSync(sourceAppearance);
    assert.ok(appearanceInfo.isDirectory() && !appearanceInfo.isSymbolicLink(), 'Appearance runtime must be a real directory');
    const sourceNames = readdirSync(sourceAppearance, { withFileTypes: true }).map((entry) => {
        assert.ok(entry.isFile() && !entry.isSymbolicLink(), `Unexpected appearance runtime entry: ${entry.name}`);
        return entry.name;
    }).sort();
    for (const required of [...appearanceAssets, 'manifest.json'])
        assert.ok(sourceNames.includes(required), `Appearance runtime is missing ${required}`);
    const sourceManifestBytes = readFileSync(path.join(sourceAppearance, 'manifest.json'));
    assert.deepEqual(
        readFileSync(path.join(archiveAppearance, 'manifest.json')),
        sourceManifestBytes,
        'Packaged appearance manifest differs from source bytes',
    );
    const manifest = JSON.parse(sourceManifestBytes.toString('utf8'));
    assert.equal(manifest.contract, '1.0.0', 'Unexpected appearance manifest contract');
    assert.equal(typeof manifest.sourceRevision, 'string');
    assert.ok(manifest.files && typeof manifest.files === 'object' && !Array.isArray(manifest.files));
    const declaredFiles = Object.keys(manifest.files);
    for (const required of appearanceAssets)
        assert.ok(declaredFiles.includes(required), `Appearance manifest is missing ${required}`);
    assert.deepEqual(
        sourceNames.filter((name) => name !== 'manifest.json'),
        declaredFiles.sort(),
        'Appearance manifest file list differs from runtime directory',
    );
    for (const [filename, expectedHash] of Object.entries(manifest.files)) {
        assert.ok(
            filename && !filename.includes('/') && !filename.includes('\\') && filename !== '.' && filename !== '..',
            `Unsafe appearance manifest filename: ${filename}`,
        );
        assert.match(expectedHash, /^[a-f0-9]{64}$/, `Invalid appearance hash for ${filename}`);
        const sourceBytes = readFileSync(path.join(sourceAppearance, filename));
        const archivedBytes = readFileSync(path.join(archiveAppearance, filename));
        assert.deepEqual(archivedBytes, sourceBytes, `Packaged appearance bytes differ: ${filename}`);
        assert.equal(createHash('sha256').update(archivedBytes).digest('hex'), expectedHash, `Appearance hash mismatch: ${filename}`);
    }
}
NODE
node "${PROJECT_ROOT}/scripts/audit-public-documentation.mjs" --plugin-root "${RUNTIME_TEMP}/free-library"
php "${PROJECT_ROOT}/scripts/verify-library-runtime.php" "${RUNTIME_TEMP}/free-library"

if [ "${REPLACE}" = 'yes' ]; then
	mv -f -- "${ARCHIVE_TEMP}" "${OUTPUT_PATH}"
else
	# A hard-link commit is atomic and fails instead of overwriting if another
	# process creates the destination while this archive is being verified.
	ln -- "${ARCHIVE_TEMP}" "${OUTPUT_PATH}" || {
		printf 'Refusing to overwrite release archive created concurrently: %s\n' "${OUTPUT_PATH}" >&2
		exit 1
	}
	rm -f -- "${ARCHIVE_TEMP}"
fi

printf 'Verified Carlina Library release archive: %s\n' "${OUTPUT_PATH}"
