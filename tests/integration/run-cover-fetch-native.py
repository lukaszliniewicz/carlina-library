"""Exercise actual pinned cURL against an owned internal HTTP/TLS peer."""

import hashlib
import json
import os
import secrets
import shutil
import subprocess
import sys
import time
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
IMAGE = "wordpress:7.1.3-php8.2-apache@sha256:ebfc4b47343dec0494d947b87ff5fb557645552f1831bece71cb73ac3789b03e"
PROXY_NAMES = (
    "http_proxy",
    "https_proxy",
    "all_proxy",
    "HTTP_PROXY",
    "HTTPS_PROXY",
    "ALL_PROXY",
)
SOURCES = (
    "free-library/includes/services/class-free-library-cover-fetcher.php",
    "free-library/includes/core/class-free-library-network-public-resource-adapter.php",
    "tests/integration/cover-fetch-native.php",
    "tests/integration/cover-fetch-native-server.php",
)


def main() -> int:
    started = time.monotonic()
    token = secrets.token_hex(6)
    project = "flcover-" + token
    evidence = ROOT / ".cache/cover-fetch-native" / project
    evidence.mkdir(mode=0o700, parents=True)
    frozen = evidence / "frozen"
    frozen.mkdir(mode=0o700)
    result = {"project": project, "image": IMAGE, "status": "failed"}
    runner_digest = hashlib.sha256(Path(__file__).read_bytes()).hexdigest()
    result["runner_sha256"] = runner_digest
    timings = []
    label = "com.free-library.cover-native=" + project
    server = project + "-server"
    network_created = False

    def run(command: list[str], timeout: int = 30) -> subprocess.CompletedProcess:
        at = time.monotonic()
        completed = subprocess.run(
            command, capture_output=True, text=True, timeout=timeout, check=False
        )
        timings.append(
            {
                "program": command[0],
                "exit_code": completed.returncode,
                "elapsed_seconds": round(time.monotonic() - at, 3),
            }
        )
        if completed.returncode:
            failure_log = evidence / f"command-{len(timings):02d}-failed.log"
            failure_log.write_text(completed.stdout + completed.stderr)
            os.chmod(failure_log, 0o600)
            raise RuntimeError("Native fixture command failed: " + command[0])
        return completed

    def docker_run(name: str, network: str = "none") -> list[str]:
        command = [
            "docker",
            "run",
            "--rm",
            "--name",
            name,
            "--label",
            label,
            "--network",
            network,
            "--read-only",
            "--user",
            "0:0",
            "--tmpfs",
            "/var/www/html:rw,noexec,nosuid,size=1048576",
            "--dns",
            "127.0.0.1",
            "--volume",
            f"{frozen}:/fixture:ro,z",
            "--entrypoint",
            "php",
        ]
        for variable in PROXY_NAMES:
            command.extend(["--env", variable + "="])
        return command

    try:
        run(["docker", "image", "inspect", IMAGE])
        for kind in (["ps", "--all", "--quiet"], ["network", "ls", "--quiet"]):
            collision = run(["docker", *kind, "--filter", "label=" + label])
            if collision.stdout.strip():
                raise RuntimeError("Owned fixture identity is already in use.")
        hashes = {}
        for relative in SOURCES:
            source = ROOT / relative
            destination = frozen / relative
            destination.parent.mkdir(parents=True, exist_ok=True)
            shutil.copy2(source, destination)
            hashes[relative] = hashlib.sha256(source.read_bytes()).hexdigest()
        (evidence / "inputs.json").write_text(json.dumps(hashes, indent=2) + "\n")
        expected = json.dumps({"/fixture/" + p: h for p, h in hashes.items()})
        probe = (
            "$expected=json_decode("
            + json.dumps(expected)
            + ',true);foreach($expected as $p=>$h){if(hash_file("sha256",$p)!==$h){throw new RuntimeException("Frozen source changed");}token_get_all(file_get_contents($p),TOKEN_PARSE);}define("ABSPATH","/usr/src/wordpress/");define("WPINC","wp-includes");require ABSPATH.WPINC."/plugin.php";require ABSPATH.WPINC."/class-wp-error.php";require ABSPATH.WPINC."/load.php";require ABSPATH.WPINC."/http.php";require "/fixture/free-library/includes/services/class-free-library-cover-fetcher.php";new Free_Library_Cover_Fetcher();$v=curl_version();if($v["version_number"]<0x073b00||!function_exists("gzencode")){throw new RuntimeException("Native capability unavailable");}echo json_encode(["php"=>PHP_VERSION,"curl"=>$v["version"],"parsed"=>count($expected),"inert_constructor"=>true]),"\\n";'
        )
        preflight = run(docker_run(project + "-probe") + [IMAGE, "-r", probe])
        result["preflight"] = json.loads(preflight.stdout)
        tls = frozen / "tls"
        tls.mkdir(mode=0o700)
        run(
            [
                "openssl",
                "req",
                "-x509",
                "-newkey",
                "rsa:2048",
                "-nodes",
                "-keyout",
                str(tls / "ca.key"),
                "-out",
                str(tls / "ca.pem"),
                "-subj",
                "/CN=FreeLibraryNativeFixtureCA",
                "-days",
                "1",
                "-addext",
                "basicConstraints=critical,CA:TRUE",
            ]
        )
        run(
            [
                "openssl",
                "req",
                "-new",
                "-newkey",
                "rsa:2048",
                "-nodes",
                "-keyout",
                str(tls / "server.key"),
                "-out",
                str(tls / "server.csr"),
                "-subj",
                "/CN=cover.fixture.invalid",
            ]
        )
        (tls / "extensions.cnf").write_text(
            "subjectAltName=DNS:cover.fixture.invalid,DNS:cdn.fixture.invalid\n"
            "extendedKeyUsage=serverAuth\nbasicConstraints=CA:FALSE\n"
        )
        run(
            [
                "openssl",
                "x509",
                "-req",
                "-in",
                str(tls / "server.csr"),
                "-CA",
                str(tls / "ca.pem"),
                "-CAkey",
                str(tls / "ca.key"),
                "-CAcreateserial",
                "-out",
                str(tls / "server.pem"),
                "-days",
                "1",
                "-extfile",
                str(tls / "extensions.cnf"),
            ]
        )
        result["tls_fingerprints"] = {
            name: hashlib.sha256((tls / name).read_bytes()).hexdigest()
            for name in ("ca.pem", "server.pem")
        }
        observations = evidence / "observations"
        observations.mkdir(mode=0o700)
        run(
            [
                "docker",
                "network",
                "create",
                "--internal",
                "--label",
                label,
                "--subnet",
                "93.184.216.0/24",
                project,
            ]
        )
        network_created = True
        internal = run(
            ["docker", "network", "inspect", project, "--format", "{{json .Internal}}"]
        )
        if json.loads(internal.stdout) is not True:
            raise RuntimeError("Native network is not isolated.")
        command = docker_run(server, project)
        command.insert(2, "--detach")
        command += [
            "--ip",
            "93.184.216.34",
            "--volume",
            f"{observations}:/evidence:rw,z",
            IMAGE,
            "/fixture/tests/integration/cover-fetch-native-server.php",
        ]
        run(command)
        for _ in range(50):
            if (observations / "ready").is_file():
                break
            time.sleep(0.1)
        else:
            raise RuntimeError("Owned native server did not become ready.")
        base_client = docker_run(project + "-untrusted", project) + [
            "--ip",
            "93.184.216.35",
            "--volume",
            f"{observations}:/evidence:ro,z",
            IMAGE,
            "/fixture/tests/integration/cover-fetch-native.php",
            "untrusted",
        ]
        untrusted = run(base_client, 30)
        result["untrusted_ca"] = json.loads(untrusted.stdout)
        client = docker_run(project + "-client", project) + [
            "--ip",
            "93.184.216.35",
            "--volume",
            f"{observations}:/evidence:ro,z",
            "--volume",
            f"{tls / 'ca.pem'}:/etc/ssl/certs/ca-certificates.crt:ro,z",
            IMAGE,
            "-d",
            "memory_limit=128M",
            "/fixture/tests/integration/cover-fetch-native.php",
        ]
        accepted = run(client, 70)
        result["native"] = json.loads(accepted.stdout)
        if result["native"]["status"] != "passed":
            raise RuntimeError("Native assertions failed.")
        for relative, digest in hashes.items():
            if hashlib.sha256((ROOT / relative).read_bytes()).hexdigest() != digest:
                raise RuntimeError("Source drifted during the frozen native campaign.")
        if hashlib.sha256(Path(__file__).read_bytes()).hexdigest() != runner_digest:
            raise RuntimeError("Native runner drifted during execution.")
        result["status"] = "passed"
    except (OSError, RuntimeError, subprocess.TimeoutExpired, ValueError) as error:
        result["reason"] = str(error)
    finally:
        containers = subprocess.run(
            ["docker", "ps", "--all", "--quiet", "--filter", "label=" + label],
            capture_output=True,
            text=True,
            check=False,
        )
        for container in containers.stdout.split():
            subprocess.run(
                ["docker", "rm", "--force", container], capture_output=True, check=False
            )
        if network_created:
            subprocess.run(
                ["docker", "network", "rm", project], capture_output=True, check=False
            )
        remaining = {}
        for kind, selector in [
            ("containers", ["ps", "--all", "--quiet"]),
            ("networks", ["network", "ls", "--quiet"]),
        ]:
            checked = subprocess.run(
                ["docker", *selector, "--filter", "label=" + label],
                capture_output=True,
                text=True,
                check=False,
            )
            remaining[kind] = (
                checked.stdout.split() if checked.returncode == 0 else ["unverifiable"]
            )
        result["owned_cleanup"] = remaining
        if any(remaining.values()):
            result["status"] = "failed"
        result["elapsed_seconds"] = round(time.monotonic() - started, 3)
        result["timings"] = timings
        result["scope"] = (
            "Actual cURL/TLS against isolated synthetic peer; no database, provider, installed site or support expansion."
        )
        (evidence / "receipt.json").write_text(json.dumps(result, indent=2) + "\n")
        os.chmod(evidence / "receipt.json", 0o600)
        # Private keys are disposable; the frozen source and compact receipt remain.
        if (frozen / "tls").exists():
            shutil.rmtree(frozen / "tls")
        print(
            json.dumps(
                {
                    "status": result["status"],
                    "receipt": str(evidence / "receipt.json"),
                    "elapsed_seconds": result["elapsed_seconds"],
                }
            )
        )
    return 0 if result["status"] == "passed" else 1


if __name__ == "__main__":
    sys.exit(main())
