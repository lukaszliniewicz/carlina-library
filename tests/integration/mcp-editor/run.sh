#!/usr/bin/env bash
# This disposable lane consumes one already-built plugin archive. Never enable
# xtrace: the generated Application Passwords and database credentials are private.
set -euo pipefail
umask 077

php_version='8.2'
oauth_subpath=''
browser_smoke=${FL_MCP_EDITOR_BROWSER_SMOKE:-0}
retain_failed=${FL_MCP_EDITOR_RETAIN_FAILED_ENGINE:-0}
network_default=${FL_MCP_EDITOR_DEFAULT_SUBNET:-}
network_ingress=${FL_MCP_EDITOR_INGRESS_SUBNET:-}
case "$browser_smoke" in
    0|1) ;;
    *) printf 'BLOCKED mcp_editor.browser invalid_selector\n' >&2; exit 2 ;;
esac
case "$retain_failed" in
    0|1) ;;
    *) printf 'BLOCKED mcp_editor.retention invalid_selector\n' >&2; exit 2 ;;
esac
for argument in "$@"; do
    case "$argument" in
        --php=8.2|--php=8.5) php_version=${argument#--php=} ;;
        --oauth-subpath=/) oauth_subpath='' ;;
        --oauth-subpath=/cms) oauth_subpath='/cms' ;;
        *) printf 'BLOCKED mcp_editor.arguments invalid_arguments\n' >&2; exit 2 ;;
    esac
done

source_zip=${FL_MCP_EDITOR_PLUGIN_ZIP:-}
expected_sha=${FL_MCP_EDITOR_PLUGIN_SHA256:-}
connect_zip=${FL_MCP_EDITOR_CONNECT_ZIP:-}
connect_sha=${FL_MCP_EDITOR_CONNECT_SHA256:-}
network_zip=${FL_MCP_EDITOR_NETWORK_ZIP:-}
network_sha=${FL_MCP_EDITOR_NETWORK_SHA256:-}
buddypress_zip=${FL_MCP_EDITOR_BUDDYPRESS_ZIP:-}
composition_enabled=0
fixture_directory=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)
library_node_root=$(cd -- "$fixture_directory/../../.." && pwd -P)
if [[ $browser_smoke == 1 ]] && ! command -v node >/dev/null 2>&1; then
    printf 'BLOCKED mcp_editor.browser node_required\n' >&2
    exit 2
fi
if [[ $source_zip != /* || ! -f $source_zip || -L $source_zip ]]; then
    printf 'BLOCKED mcp_editor.input absolute_regular_non_symlink_required\n' >&2
    exit 2
fi
if [[ ! $expected_sha =~ ^[[:xdigit:]]{64}$ ]]; then
    printf 'BLOCKED mcp_editor.input sha256_required\n' >&2
    exit 2
fi
if [[ -n $connect_zip || -n $connect_sha ]]; then
    if [[ -z $connect_zip || -z $connect_sha ]]; then
        printf 'BLOCKED mcp_editor.connect paired_inputs_required\n' >&2
        exit 2
    fi
    if [[ $connect_zip != /* || ! -f $connect_zip || -L $connect_zip ]]; then
        printf 'BLOCKED mcp_editor.connect absolute_regular_non_symlink_required\n' >&2
        exit 2
    fi
    if [[ ! $connect_sha =~ ^[[:xdigit:]]{64}$ ]]; then
        printf 'BLOCKED mcp_editor.connect sha256_required\n' >&2
        exit 2
    fi
fi
if [[ -n $network_zip || -n $network_sha || -n $buddypress_zip ]]; then
    if [[ -z $network_zip || -z $network_sha || -z $buddypress_zip ]]; then
        printf 'BLOCKED mcp_editor.composition paired_inputs_required\n' >&2
        exit 2
    fi
    if [[ -z $connect_zip ]]; then
        printf 'BLOCKED mcp_editor.composition requires_connect\n' >&2
        exit 2
    fi
    if [[ $network_zip != /* || ! -f $network_zip || -L $network_zip ]]; then
        printf 'BLOCKED mcp_editor.composition absolute_regular_non_symlink_required\n' >&2
        exit 2
    fi
    if [[ $buddypress_zip != /* || ! -f $buddypress_zip || -L $buddypress_zip ]]; then
        printf 'BLOCKED mcp_editor.composition absolute_regular_non_symlink_required\n' >&2
        exit 2
    fi
    if [[ ! $network_sha =~ ^[[:xdigit:]]{64}$ ]]; then
        printf 'BLOCKED mcp_editor.composition sha256_required\n' >&2
        exit 2
    fi
    for parent_fixture in composition-install-bp.php composition-acceptance.php composition-read-profile.php; do
        if [[ ! -f $fixture_directory/$parent_fixture || -L $fixture_directory/$parent_fixture ]]; then
            printf 'BLOCKED mcp_editor.composition parent_php_fixtures_missing\n' >&2
            exit 2
        fi
    done
    composition_enabled=1
fi
if [[ -n $oauth_subpath && -z $connect_zip ]]; then
    printf 'BLOCKED mcp_editor.oauth subpath_requires_connect\n' >&2
    exit 2
fi

for tool in python3 openssl docker; do
    if ! command -v "$tool" >/dev/null 2>&1; then
        printf 'BLOCKED mcp_editor.tools required_tool_unavailable\n' >&2
        exit 2
    fi
done
if [[ -n $network_default || -n $network_ingress ]]; then
    python3 - "$network_default" "$network_ingress" <<'PY'
import ipaddress
import sys

try:
    first, second = (ipaddress.IPv4Network(value, strict=True) for value in sys.argv[1:])
    reserved = ipaddress.IPv4Network("198.18.0.0/15")
    if any(net.prefixlen != 28 or not net.subnet_of(reserved) for net in (first, second)) or first.overlaps(second):
        raise ValueError("invalid_pair")
except ValueError:
    print("BLOCKED mcp_editor.network_pool invalid_subnets", file=sys.stderr)
    raise SystemExit(2) from None
PY
fi

private_directory=$(mktemp -d "${TMPDIR:-/tmp}/free-library-mcp-editor.XXXXXXXX")
chmod 0700 "$private_directory"
stage_directory="$private_directory/stage"
mkdir -m 0700 "$stage_directory"
project=''
project_checked=0
evidence_directory=''
compose=()

cleanup() {
    local status=$? cleared=0 _cleanup_attempt
    trap - EXIT INT TERM
    set +e
    if (( status != 0 && project_checked )) && [[ $retain_failed == 1 ]]; then
        printf 'BLOCKED mcp_editor.cleanup diagnostic_engine_retained=1\n' | tee -a "$private_directory/assertions.log" >&2
        if [[ -n $evidence_directory ]]; then
            install -m 0600 "$private_directory/assertions.log" "$evidence_directory/assertions.log"
            python3 - "$project" "$private_directory" "$evidence_directory/diagnostic-runtime.json" <<'PY'
import json
import os
import sys
from pathlib import Path

os.umask(0o077)
project, private, destination = sys.argv[1:]
Path(destination).write_text(json.dumps({"project": project, "private_directory": private, "diagnostic_only": True}) + "\n")
PY
        fi
        exit "$status"
    fi
    if (( project_checked )); then
        # Retry only the generated Compose project and exact generated image.
        # Two separated absence checks catch resources still settling after down.
        for _ in 1 2 3; do
            if ((${#compose[@]})); then
                "${compose[@]}" down --volumes --remove-orphans >/dev/null 2>&1
            fi
            docker image rm "${project}-runtime:latest" >/dev/null 2>&1
            if ! owned_resources_remain; then
                sleep 1
                if ! owned_resources_remain; then cleared=1; break; fi
            fi
            sleep 1
        done
        if (( cleared )); then
            printf 'PASS mcp_editor.cleanup owned_resources=0\n' | tee -a "$private_directory/assertions.log"
        else
            printf 'FAIL mcp_editor.cleanup owned_resources_remain=1\n' | tee -a "$private_directory/assertions.log" >&2
            status=1
        fi
    fi

    if [[ -n $evidence_directory && -f $private_directory/assertions.log ]]; then
        install -m 0600 "$private_directory/assertions.log" "$evidence_directory/assertions.log" >/dev/null 2>&1 || status=1
    fi

    chmod -R u+w "$private_directory" >/dev/null 2>&1
    rm -rf -- "$private_directory" >/dev/null 2>&1
    if [[ -e $private_directory ]]; then
        printf 'FAIL mcp_editor.cleanup private_scratch_remains=1\n' >&2
        status=1
    else
        printf 'PASS mcp_editor.cleanup private_scratch=removed\n'
        if [[ -n $evidence_directory ]]; then
            printf 'PASS mcp_editor.cleanup private_scratch=removed\n' >>"$evidence_directory/assertions.log" || status=1
        fi
    fi
    exit "$status"
}

owned_resources_remain() {
    local found name
    found=$(docker ps -aq --filter "label=com.docker.compose.project=$project" 2>/dev/null) || return 0
    [[ -z $found ]] || return 0
    found=$(docker volume ls -q --filter "label=com.docker.compose.project=$project" 2>/dev/null) || return 0
    [[ -z $found ]] || return 0
    found=$(docker network ls -q --filter "label=com.docker.compose.project=$project" 2>/dev/null) || return 0
    [[ -z $found ]] || return 0
    for name in db wordpress cli; do
        docker container inspect "${project}-${name}-1" >/dev/null 2>&1 && return 0
    done
    for name in database wordpress_files editor_runtime; do
        docker volume inspect "${project}_${name}" >/dev/null 2>&1 && return 0
    done
    for name in default ingress; do
        docker network inspect "${project}_${name}" >/dev/null 2>&1 && return 0
    done
    docker image inspect "${project}-runtime:latest" >/dev/null 2>&1 && return 0
    return 1
}

trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

safe_run() {
    local phase=$1
    shift
    if ! "$@" >"$private_directory/raw.log" 2>&1; then
        LC_ALL=C sed -n \
            '/^PASS mcp_editor\.[a-z0-9_.]* [a-zA-Z0-9_=.,:-]*$/p; /^FAIL mcp_editor\.[a-z0-9_.]* [a-z0-9_=.,:-]*$/p; /^BLOCKED mcp_editor\.[a-z0-9_.]* [a-z0-9_=.,:-]*$/p' \
            "$private_directory/raw.log" | tee -a "$private_directory/assertions.log" >&2
        printf 'FAIL mcp_editor.runner phase=%s\n' "$phase" | tee -a "$private_directory/assertions.log" >&2
        return 1
    fi
    LC_ALL=C sed -n '/^PASS mcp_editor\.[a-z0-9_.]* [a-zA-Z0-9_=.,:-]*$/p' \
        "$private_directory/raw.log" | tee -a "$private_directory/assertions.log"
    rm -f -- "$private_directory/raw.log"
}
# Execute an immutable private copy of the extracted staging program. The
# program verifies its copied fixture counterpart against the running bytes.
safe_run stage_script_snapshot python3 - "$fixture_directory/stage.py" "$private_directory/stage.py" <<'PY'
import os
import stat
import sys

try:
    source, destination = sys.argv[1:]
    before = os.stat(source, follow_symlinks=False)
    if not stat.S_ISREG(before.st_mode):
        raise OSError("not a regular file")
    source_fd = os.open(source, os.O_RDONLY | getattr(os, "O_NOFOLLOW", 0))
    target_fd = os.open(destination, os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o400)
    try:
        opened = os.fstat(source_fd)
        if not stat.S_ISREG(opened.st_mode) or opened.st_size != before.st_size:
            raise OSError("source changed")
        copied = 0
        while True:
            block = os.read(source_fd, 1024 * 1024)
            if not block:
                break
            copied += len(block)
            view = memoryview(block)
            while view:
                written = os.write(target_fd, view)
                view = view[written:]
        if copied != opened.st_size:
            raise OSError("short read")
    finally:
        os.close(source_fd)
        os.close(target_fd)
except Exception:
    print("BLOCKED mcp_editor.stage script_snapshot_failed")
    raise SystemExit(2)

print("PASS mcp_editor.stage script_snapshot=1")
PY

# This is deliberately the first substantive operation: complete archive and
# package validation before asking Docker anything, including `docker info`.
if ! safe_run stage python3 "$private_directory/stage.py" \
    "$source_zip" "$expected_sha" "$fixture_directory" "$stage_directory" \
    "$connect_zip" "$connect_sha" "$network_zip" "$network_sha" "$buddypress_zip"; then
    exit 2
fi
cp "$stage_directory/digests.json" "$private_directory/digests.json"
if [[ $browser_smoke == 1 ]]; then
    safe_run browser_preflight node "$stage_directory/fixture/browser-smoke.mjs" preflight "$library_node_root/package.json"
fi
read -r source_digest fixture_digest package_digest package_count oauth_enabled connect_source_digest connect_tree_digest composition_enabled network_source_digest network_tree_digest buddypress_source_digest buddypress_tree_digest < <(
    python3 - "$private_directory/digests.json" <<'PY'
import json
import sys

record = json.load(open(sys.argv[1], encoding="ascii"))
print(
    record["source_sha256"],
    record["fixture_sha256"],
    record["package_sha256"],
    record["locked_vendor_packages"],
    "1" if record["oauth_enabled"] else "0",
    record.get("connect_source_sha256", "-"),
    record.get("connect_tree_sha256", "-"),
    "1" if record["composition_enabled"] else "0",
    record.get("network_source_sha256", "-"),
    record.get("network_tree_sha256", "-"),
    record.get("buddypress_source_sha256", "-"),
    record.get("buddypress_tree_sha256", "-"),
)
PY
)
printf 'PASS mcp_editor.input consumed_sha256=%s\n' "$source_digest" | tee -a "$private_directory/assertions.log"
printf 'PASS mcp_editor.stage frozen_fixture_sha256=%s package_tree_sha256=%s locked_vendor_packages=%s\n' \
    "$fixture_digest" "$package_digest" "$package_count" | tee -a "$private_directory/assertions.log"
if [[ $oauth_enabled == 1 ]]; then
    connect_directory="$stage_directory/connect/wp-mcp-connect"
    printf 'PASS mcp_editor.oauth_stage connect_source_sha256=%s connect_tree_sha256=%s\n' \
        "$connect_source_digest" "$connect_tree_digest" | tee -a "$private_directory/assertions.log"
else
    connect_directory=''
fi
if [[ $composition_enabled == 1 ]]; then
    network_directory="$stage_directory/network/iarf-network"
    buddypress_directory="$stage_directory/buddypress/buddypress"
    printf 'PASS mcp_editor.composition_stage network_source_sha256=%s network_tree_sha256=%s buddypress_source_sha256=%s buddypress_tree_sha256=%s\n' \
        "$network_source_digest" "$network_tree_digest" "$buddypress_source_digest" "$buddypress_tree_digest" \
        | tee -a "$private_directory/assertions.log"
else
    network_directory=''
    buddypress_directory=''
fi

if [[ -n ${FL_MCP_EDITOR_EVIDENCE_DIR:-} ]]; then
    evidence_base=${FL_MCP_EDITOR_EVIDENCE_DIR}
    if [[ $evidence_base != /* || -L $evidence_base || ! -d $evidence_base ]]; then
        printf 'BLOCKED mcp_editor.evidence absolute_real_directory_required\n' >&2
        exit 2
    fi
    evidence_directory=$(mktemp -d "$evidence_base/mcp-editor-${php_version}.XXXXXXXX")
    chmod 0700 "$evidence_directory"
    # Retain frozen sources before any credentials are created so a failing
    # eval-file line remains reproducible after owned cleanup.
    cp -a -- "$stage_directory/fixture" "$evidence_directory/frozen-fixture"
    cp -a -- "$stage_directory/plugin/free-library" "$evidence_directory/frozen-plugin"
    cp -- "$stage_directory/source.zip" "$evidence_directory/frozen-plugin.zip"
    if [[ $oauth_enabled == 1 ]]; then
        cp -a -- "$stage_directory/connect/wp-mcp-connect" "$evidence_directory/frozen-connect"
        cp -- "$stage_directory/connect-source.zip" "$evidence_directory/frozen-connect.zip"
    fi
    if [[ $composition_enabled == 1 ]]; then
        cp -a -- "$stage_directory/network/iarf-network" "$evidence_directory/frozen-network"
        cp -a -- "$stage_directory/buddypress/buddypress" "$evidence_directory/frozen-buddypress"
        cp -- "$stage_directory/network-source.zip" "$evidence_directory/frozen-network.zip"
        cp -- "$stage_directory/buddypress-source.zip" "$evidence_directory/frozen-buddypress.zip"
    fi
fi

case "$php_version" in
    8.2)
        php_patch='8.2.34'
        wordpress_base='wordpress:7.1.3-php8.2-apache@sha256:ebfc4b47343dec0494d947b87ff5fb557645552f1831bece71cb73ac3789b03e'
        cli_base='wordpress:cli-2.12.0-php8.2@sha256:837d55d02196b5f4c92d236317c6d089ab1471348b31d1708888d444a0390979'
        ;;
    8.5)
        php_patch='8.5.11'
        wordpress_base='wordpress:7.1.3-php8.5-apache@sha256:c12bed9c5af9d76261221c2af3a6216a074dd80b4fc2459588b3cbf2dd8e1798'
        cli_base='wordpress:cli-2.12.0-php8.5@sha256:c2685291859c333b38afdbf882c5b9abdc0423703f3a8c6539bfd5ee3e7e2656'
        ;;
esac
mysql_image='mysql:8.0.45@sha256:4af1f8815716546f5b12410f7621f37f93db8dd11a184706ef59111930b8c2ff'

if ! docker info >/dev/null 2>&1; then
    printf 'BLOCKED mcp_editor.docker unavailable\n' >&2
    exit 2
fi

collision() {
    local candidate=$1 found name
    found=$(docker ps -aq --filter "label=com.docker.compose.project=$candidate" 2>/dev/null) || return 0
    [[ -z $found ]] || return 0
    found=$(docker volume ls -q --filter "label=com.docker.compose.project=$candidate" 2>/dev/null) || return 0
    [[ -z $found ]] || return 0
    found=$(docker network ls -q --filter "label=com.docker.compose.project=$candidate" 2>/dev/null) || return 0
    [[ -z $found ]] || return 0
    for name in db wordpress cli; do
        docker container inspect "${candidate}-${name}-1" >/dev/null 2>&1 && return 0
    done
    for name in database wordpress_files editor_runtime; do
        docker volume inspect "${candidate}_${name}" >/dev/null 2>&1 && return 0
    done
    for name in default ingress; do
        docker network inspect "${candidate}_${name}" >/dev/null 2>&1 && return 0
    done
    docker image inspect "${candidate}-runtime:latest" >/dev/null 2>&1 && return 0
    return 1
}

for _ in {1..8}; do
    candidate="flmcped-$(openssl rand -hex 8)"
    if ! collision "$candidate"; then
        project=$candidate
        project_checked=1
        break
    fi
done
if [[ -z $project ]]; then
    printf 'BLOCKED mcp_editor.identity unavailable\n' >&2
    exit 2
fi
printf 'PASS mcp_editor.identity project=%s preflighted=1\n' "$project" | tee -a "$private_directory/assertions.log"

mkdir -m 0700 "$private_directory/tls"
openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj '/CN=Disposable Free Library CA' \
    -addext 'basicConstraints=critical,CA:TRUE,pathlen:0' -addext 'keyUsage=critical,keyCertSign,cRLSign' \
    -keyout "$private_directory/tls/ca-key.pem" -out "$private_directory/tls/ca.pem" >/dev/null 2>&1
openssl req -new -newkey rsa:2048 -nodes -subj '/CN=localhost' \
    -keyout "$private_directory/tls/key.pem" -out "$private_directory/tls/server.csr" >/dev/null 2>&1
cat >"$private_directory/tls/server.ext" <<'EXT'
subjectAltName=DNS:localhost
basicConstraints=critical,CA:FALSE
keyUsage=critical,digitalSignature,keyEncipherment
extendedKeyUsage=serverAuth
EXT
openssl x509 -req -in "$private_directory/tls/server.csr" -CA "$private_directory/tls/ca.pem" \
    -CAkey "$private_directory/tls/ca-key.pem" -CAcreateserial -days 1 -sha256 \
    -extfile "$private_directory/tls/server.ext" -out "$private_directory/tls/cert.pem" >/dev/null 2>&1
rm -f -- "$private_directory/tls/ca-key.pem" "$private_directory/tls/ca.srl" \
    "$private_directory/tls/server.csr" "$private_directory/tls/server.ext"
chmod 0600 "$private_directory/tls/ca.pem" "$private_directory/tls/cert.pem" "$private_directory/tls/key.pem"

env_file="$private_directory/compose.env"
{
    printf 'QUAL_PROJECT=%s\n' "$project"
    printf 'QUAL_IMAGE=%s-runtime:latest\n' "$project"
    printf 'QUAL_WORDPRESS_BASE=%s\n' "$wordpress_base"
    printf 'QUAL_CLI_BASE=%s\n' "$cli_base"
    printf 'QUAL_MYSQL_IMAGE=%s\n' "$mysql_image"
    printf 'QUAL_PHP_VERSION=%s\n' "$php_patch"
    printf 'QUAL_DB_PASSWORD=%s\n' "$(openssl rand -hex 32)"
    printf 'QUAL_DB_ROOT_PASSWORD=%s\n' "$(openssl rand -hex 32)"
    printf 'QUAL_TLS_DIRECTORY=%s\n' "$private_directory/tls"
    printf 'QUAL_PLUGIN_DIRECTORY=%s\n' "$stage_directory/plugin/free-library"
    if [[ -n $network_default ]]; then
        printf 'QUAL_DEFAULT_SUBNET=%s\n' "$network_default"
        printf 'QUAL_INGRESS_SUBNET=%s\n' "$network_ingress"
    fi
    if [[ $oauth_enabled == 1 ]]; then
        printf 'QUAL_CONNECT_DIRECTORY=%s\n' "$connect_directory"
        printf 'QUAL_OAUTH_SUBPATH=%s\n' "$oauth_subpath"
    fi
    if [[ $composition_enabled == 1 ]]; then
        printf 'QUAL_NETWORK_DIRECTORY=%s\n' "$network_directory"
        printf 'QUAL_BUDDYPRESS_DIRECTORY=%s\n' "$buddypress_directory"
    fi
} >"$env_file"
chmod 0600 "$env_file"
compose=(docker compose --project-name "$project" --env-file "$env_file" --file "$stage_directory/fixture/compose.yml")
if [[ -n $network_default ]]; then compose+=(--file "$stage_directory/fixture/network-pool.compose.yml"); fi

# Compose interpolation is validated from the staged files before the runner
# builds or starts anything. The OAuth overlay uses a harmless validation-only
# port here; the final config is checked again with the actual allocated port
# immediately before that overlay recreates WordPress.
validation_env="$private_directory/compose-validation.env"
cp -- "$env_file" "$validation_env"
printf 'QUAL_PORT=49153\n' >>"$validation_env"
chmod 0600 "$validation_env"
validation_compose=(docker compose --project-name "$project" --env-file "$validation_env" --file "$stage_directory/fixture/compose.yml")
if [[ -n $network_default ]]; then validation_compose+=(--file "$stage_directory/fixture/network-pool.compose.yml"); fi
safe_run base_compose_config "${validation_compose[@]}" config --quiet
if [[ $oauth_enabled == 1 ]]; then
    validation_compose+=(--file "$stage_directory/fixture/oauth.compose.yml")
    safe_run oauth_compose_config_preflight "${validation_compose[@]}" config --quiet
fi
if [[ $composition_enabled == 1 ]]; then
    validation_compose+=(--file "$stage_directory/fixture/composition.compose.yml")
    safe_run composition_compose_config_preflight "${validation_compose[@]}" config --quiet
fi
rm -f -- "$validation_env"

safe_run wordpress_pin printf 'PASS mcp_editor.pins wordpress=7.1.3\n'
safe_run php_pin printf 'PASS mcp_editor.pins php=%s\n' "$php_patch"
safe_run mysql_pin printf 'PASS mcp_editor.pins mysql=8.0.45\n'
safe_run build "${compose[@]}" build wordpress
safe_run apache_config "${compose[@]}" run --rm --no-deps --entrypoint sh wordpress -ec 'apache2-foreground -t; printf "PASS mcp_editor.runtime apache_config=1\n"'
# PHP variables below belong only to the isolated service-UID consumer.
# shellcheck disable=SC2016
safe_run runtime_sdk "${compose[@]}" run --rm --no-deps --entrypoint php cli -r '
require "/usr/src/wordpress/wp-includes/version.php";
if ($wp_version !== "7.1.3" || PHP_VERSION !== $argv[1] || posix_geteuid() !== 33) { exit(1); }
require "/var/www/html/wp-content/plugins/free-library/vendor/autoload.php";
$client = new Google_Client();
$drive = new Google_Service_Drive($client);
$youtube = new Google_Service_YouTube($client);
$file = new Google_Service_Drive_DriveFile(array("id" => "synthetic-sdk"));
$permission = new Google_Service_Drive_Permission(array("type" => "user", "role" => "reader"));
$caption = new Google_Service_YouTube_Caption();
if ($file->getId() !== "synthetic-sdk" || $permission->getRole() !== "reader" || !($caption instanceof Google_Service_YouTube_Caption)) { exit(1); }
echo "PASS mcp_editor.runtime sdk_models=1,uid=33\n";
' "$php_patch"
safe_run startup "${compose[@]}" up --detach --wait --wait-timeout 120 db wordpress

web_address=$("${compose[@]}" port wordpress 443 2>/dev/null || true)
web_port=${web_address##*:}
if [[ $web_address != 127.0.0.1:* || ! $web_port =~ ^[0-9]+$ || $web_port -le 1024 || $web_port -gt 65535 ]]; then
    printf 'BLOCKED mcp_editor.tls loopback_binding_invalid\n' >&2
    exit 2
fi
printf 'PASS mcp_editor.tls loopback_published=1\n' | tee -a "$private_directory/assertions.log"
printf 'QUAL_PORT=%s\n' "$web_port" >>"$env_file"
safe_run tls_ca_copy "${compose[@]}" exec -T --user 0:0 wordpress sh -ec 'install -o 33 -g 33 -m 0600 /run/mcp-editor-tls/ca.pem /run/mcp-editor-runtime/ca.pem && printf "PASS mcp_editor.tls ca_ready=1\n"'
printf 'https://localhost:%s\n' "$web_port" >"$private_directory/origin"
chmod 0400 "$private_directory/origin"
safe_run origin_configure "${compose[@]}" exec -T --user 33:33 wordpress sh -ec 'umask 077; cat > /run/mcp-editor-runtime/origin; printf "PASS mcp_editor.tls canonical_origin=1\n"' <"$private_directory/origin"
printf '%s\n' "$web_port" >"$private_directory/web-port"
chmod 0400 "$private_directory/web-port"

cat >"$private_directory/safety.php" <<'PHP'
<?php
add_filter(
    'pre_http_request',
    static function ($preempt, $args, $url) {
        if (false !== $preempt) {
            return $preempt;
        }
        $parts = wp_parse_url($url);
        if ('enabled' === get_option('mcp_editor_fixture_google_transport', '')
            && is_array($parts) && 'https' === ($parts['scheme'] ?? '')
            && 'www.googleapis.com' === ($parts['host'] ?? '')
            && 1 === preg_match('#^/upload/drive/v3/files/mcp-editor-drive-stage-000([123])$#D', (string) ($parts['path'] ?? ''), $file)) {
            $method = strtoupper((string) ($args['method'] ?? 'GET'));
            $query = array();
            parse_str((string) ($parts['query'] ?? ''), $query);
            $headers = array_change_key_case((array) ($args['headers'] ?? array()), CASE_LOWER);
            $range = (string) ($headers['content-range'] ?? '');
            $response = null;
            // Session N belongs to file N; the third file is the private PDF.
            $number = (int) $file[1];
            if ('PATCH' === $method && array('uploadType' => 'resumable') === $query && '{}' === ($args['body'] ?? null)) {
                $initializations = (int) get_option('mcp_editor_fixture_google_init_count', 0) + 1;
                if ($number !== $initializations) {
                    return new WP_Error('mcp_editor_fixture_google_limit', 'The fixture allows only three upload sessions.');
                }
                // No session before the file is proved closed to everybody else.
                if (sprintf('mcp-editor-drive-stage-%04d', $number) !== get_option('mcp_editor_fixture_google_proved', '')) {
                    return new WP_Error('mcp_editor_fixture_google_order', 'The file was not proved private before its upload session.');
                }
                $session = sprintf('mcp-editor-session-%04d', $initializations);
                update_option('mcp_editor_fixture_google_init_count', $initializations, false);
                update_option('mcp_editor_fixture_google_last_session', $session, false);
                $response = array(
                    'headers' => array('location' => 'https://www.googleapis.com' . $parts['path'] . '?upload_id=' . $session),
                    'body' => '',
                    'response' => array('code' => 200, 'message' => 'OK'),
                    'cookies' => array(),
                );
            } elseif ('PUT' === $method && array('upload_id' => sprintf('mcp-editor-session-%04d', $number)) === $query) {
                update_option('mcp_editor_fixture_google_last_session', $query['upload_id'], false);
                $auth_headers = array();
                foreach ((array) ($args['headers'] ?? array()) as $header_name => $header_value) {
                    unset($header_value);
                    if (in_array(strtolower((string) $header_name), array('authorization', 'cookie'), true)
                        || (is_string($header_name) && preg_match('/^(?:authorization|cookie):/i', $header_name))) {
                        $auth_headers[] = strtolower((string) $header_name);
                    }
                }
                update_option('mcp_editor_fixture_google_forward_auth_header_count', count($auth_headers), false);
                update_option('mcp_editor_fixture_google_forward_redirect_count', (int) ($args['redirection'] ?? -1), false);
                update_option('mcp_editor_fixture_google_forward_method', $method, false);
                if ('bytes */512000' === $range) {
                $response = array(
                    'headers' => array(),
                    'body' => '',
                    'response' => array('code' => 308, 'message' => 'Resume Incomplete'),
                    'cookies' => array(),
                );
                } elseif ('mcp-editor-session-0001' === $query['upload_id']
                    && 'bytes 0-262143/512000' === $range && 262144 === strlen((string) ($args['body'] ?? ''))) {
                $response = array(
                    'headers' => array('range' => 'bytes=0-262143'),
                    'body' => '',
                    'response' => array('code' => 308, 'message' => 'Resume Incomplete'),
                    'cookies' => array(),
                );
                } elseif ('mcp-editor-session-0001' === $query['upload_id']
                    && 'bytes 262144-511999/512000' === $range && 249856 === strlen((string) ($args['body'] ?? ''))) {
                $response = array(
                    'headers' => array(),
                    'body' => '{"id":"mcp-editor-drive-stage-0001"}',
                    'response' => array('code' => 200, 'message' => 'OK'),
                    'cookies' => array(),
                );
                }
            }
            if (is_array($response)) {
                update_option(
                    'mcp_editor_fixture_google_http_count',
                    (int) get_option('mcp_editor_fixture_google_http_count', 0) + 1,
                    false
                );
                return $response;
            }
        }
        return new WP_Error('mcp_editor_external_http_blocked', 'The fixture blocks external HTTP.');
    },
    1,
    3
);
add_filter('pre_wp_mail', static function () { return false; }, 1);
PHP
chmod 0444 "$private_directory/safety.php"
safe_run mu_plugin_directory "${compose[@]}" exec -T --user 0:0 wordpress sh -ec 'install -d -o 33 -g 33 -m 0755 /var/www/html/wp-content/mu-plugins'
safe_run safety_mu_plugin_copy "${compose[@]}" cp "$private_directory/safety.php" wordpress:/var/www/html/wp-content/mu-plugins/mcp-editor-safety.php
safe_run safety_mu_plugin_permissions "${compose[@]}" exec -T --user 0:0 wordpress sh -ec 'chown 33:33 /var/www/html/wp-content/mu-plugins/mcp-editor-safety.php && chmod 0444 /var/www/html/wp-content/mu-plugins/mcp-editor-safety.php'

# Expanded only in the isolated CLI container. The CLI service runs as UID 33.
# Keep the native acceptance under the original compose view: it explicitly
# asserts that the optional Connect package is absent from wp-content/plugins.
# shellcheck disable=SC2016
safe_run install "${compose[@]}" run --rm --no-deps --entrypoint sh cli -ec '
set -eu
origin=$(cat /run/mcp-editor-runtime/origin)
admin_password=$(php -r '\''echo bin2hex(random_bytes(32));'\'')
wp core install --url="$origin" --title="Disposable Free Library MCP fixture" --admin_user=fixture-admin --admin_password="$admin_password" --admin_email=admin@example.invalid --skip-email --quiet
unset admin_password
wp rewrite structure '\''/%postname%/'\'' --quiet
wp plugin activate free-library --quiet
printf "PASS mcp_editor.install wordpress=ready plugin=active\n"
wp eval-file /qualification/acceptance.php
'

if [[ $oauth_enabled == 1 || $browser_smoke == 1 ]]; then
    # Native acceptance installs its own approval seam and deliberately leaves
    # an administrator denied. Replace that exact fixture-owned seam before
    # ordinary neutral requests or the OAuth overlay load fresh processes.
    safe_run oauth_approval_handoff "${compose[@]}" exec -T --user 33:33 wordpress sh -ec 'cmp /qualification/guard.php /var/www/html/wp-content/mu-plugins/mcp-editor-fixture-approval.php && rm /var/www/html/wp-content/mu-plugins/mcp-editor-fixture-approval.php'
fi

run_browser() {
    local site_path=$1 label=$2 path_label=root browser_directory catalogue_url
    [[ -z $site_path ]] || path_label=subpath
    browser_directory="${evidence_directory:-$private_directory}/browser/${label}-${path_label}"
    mkdir -p -- "$browser_directory"
    safe_run browser_fixture "${compose[@]}" run --rm --no-deps cli eval-file /qualification/browser-fixture.php
    # The fixture explicitly prepares a mount; fresh activation creates no page.
    # The captured public URL stays private and contains no authentication material.
    # shellcheck disable=SC2016
    catalogue_url=$("${compose[@]}" run --rm --no-deps cli eval 'flush_rewrite_rules(false); echo get_permalink((int) get_option("free_library_page_id", 0));' --quiet)
    safe_run browser_verify node "$stage_directory/fixture/browser-smoke.mjs" verify "$library_node_root/package.json" \
        "$catalogue_url" "$browser_directory" "$label" "$site_path" "$private_directory/tls/cert.pem"
}

if [[ $browser_smoke == 1 ]]; then run_browser '' neutral; fi

if [[ $oauth_enabled == 1 ]]; then
    safe_run oauth_mu_plugin_copy "${compose[@]}" cp "$stage_directory/fixture/oauth-mu-plugin.php" wordpress:/var/www/html/wp-content/mu-plugins/mcp-editor-oauth.php
    safe_run oauth_mu_plugin_permissions "${compose[@]}" exec -T --user 0:0 wordpress sh -ec 'chown 33:33 /var/www/html/wp-content/mu-plugins/mcp-editor-oauth.php && chmod 0444 /var/www/html/wp-content/mu-plugins/mcp-editor-oauth.php'
    # The native acceptance checks the original lane exactly. Recreate only the
    # WordPress service with the optional read-only plugin mount; named volumes
    # retain the same fresh database, files, and runtime custody.
    compose+=(--file "$stage_directory/fixture/oauth.compose.yml")
    safe_run oauth_compose_config "${compose[@]}" config --quiet
    safe_run oauth_mount_update "${compose[@]}" up --detach --wait --wait-timeout 120 wordpress
    # shellcheck disable=SC2016
    safe_run oauth_acceptance "${compose[@]}" run --rm --no-deps --entrypoint sh cli -ec '
set -eu
wp plugin activate wp-mcp-connect --quiet
printf "PASS mcp_editor.oauth plugin=active\n"
wp --user=fixture-admin mcp-connect provision
printf "PASS mcp_editor.oauth provisioned=1\n"
wp eval-file /qualification/oauth-acceptance.php
'
    if [[ $browser_smoke == 1 && -n $oauth_subpath ]]; then run_browser "$oauth_subpath" neutral; fi
fi

if [[ $composition_enabled == 1 ]]; then
    # Keep the same disposable database, TLS runtime, and owned volumes from
    # native/OAuth acceptance while adding the two frozen read-only packages.
    compose+=(--file "$stage_directory/fixture/composition.compose.yml")
    safe_run composition_compose_config "${compose[@]}" config --quiet
    safe_run composition_mount_update "${compose[@]}" up --detach --wait --wait-timeout 120 wordpress
    # Each wp command runs in a fresh CLI process. The installer persists the
    # groups component selection before the host and acceptance are loaded.
    # shellcheck disable=SC2016
    safe_run composition_acceptance "${compose[@]}" run --rm --no-deps --entrypoint sh cli -ec '
set -eu
test "${MCP_EDITOR_COMPOSITION:-}" = 1
wp plugin activate buddypress --quiet
printf "PASS mcp_editor.composition buddypress=active\n"
wp eval-file /qualification/composition-install-bp.php
wp plugin activate iarf-network --quiet
printf "PASS mcp_editor.composition network=active\n"
wp eval-file /qualification/composition-acceptance.php
'
    if [[ $browser_smoke == 1 ]]; then run_browser "$oauth_subpath" integrated; fi
fi

safe_run complete printf 'PASS mcp_editor.runner assertions=complete\n'
