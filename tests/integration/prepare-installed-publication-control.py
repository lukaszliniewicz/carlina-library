#!/usr/bin/env python3
"""Freeze committed plugins and bounded local dependencies for a disposable control."""

import argparse
import hashlib
import io
import json
import os
import re
import shutil
import stat
import subprocess
import tarfile
import unicodedata
import zipfile
from pathlib import Path, PurePosixPath

BUDDYPRESS_SHA256 = "36c0cd4bb1fc36b35f04453e4ff1d4ccd3c85371789895ff37057108bfd5cca3"
MAX_FILES = 30000
MAX_BYTES = 512 * 1024 * 1024
MAX_COMPRESSED_ARCHIVE_BYTES = 64 * 1024 * 1024
NETWORK_TOP_LEVEL = {
    "iarf-network.php",
    "inc",
    "config",
    "assets",
    "frontend",
    "vendor",
    "languages",
}
SHA256_PATTERN = re.compile(r"[0-9a-f]{64}\Z")
SEMANTIC_NUMERIC_VERSION_PATTERN = re.compile(
    r"(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)\Z"
)


def git(root: Path, *arguments: str) -> bytes:
    return subprocess.check_output(["git", "-C", str(root), *arguments])


def safe_path(name: str) -> PurePosixPath:
    path = PurePosixPath(name)
    if path.is_absolute() or ".." in path.parts or "\\" in name:
        raise ValueError("unsafe_input_path")
    if any(part == ".env" or part.startswith(".env.") for part in path.parts):
        raise ValueError("environment_file_not_admitted")
    return path


def write_file(root: Path, name: str, contents: bytes) -> None:
    target = root.joinpath(*safe_path(name).parts)
    target.parent.mkdir(parents=True, exist_ok=True)
    target.write_bytes(contents)
    target.chmod(0o644)


def archive_mode(
    library_zip: str | None,
    library_sha256: str | None,
    network_zip: str | None,
    network_sha256: str | None,
) -> bool:
    values = (library_zip, library_sha256, network_zip, network_sha256)
    if all(value is None for value in values):
        return False
    if any(value is None for value in values):
        raise ValueError("release_archives_require_both_zip_checksum_pairs")
    if any(value == "" for value in values):
        raise ValueError("release_archive_arguments_must_not_be_empty")
    for checksum in (library_sha256, network_sha256):
        if not SHA256_PATTERN.fullmatch(checksum or ""):
            raise ValueError("release_archive_checksum_must_be_lowercase_sha256")
    return True


def _read_bounded(handle, maximum: int) -> bytes:
    chunks = []
    total = 0
    while total <= maximum:
        chunk = handle.read(min(1024 * 1024, maximum + 1 - total))
        if not chunk:
            break
        chunks.append(chunk)
        total += len(chunk)
    if total > maximum:
        raise ValueError("release_archive_compressed_limit")
    return b"".join(chunks)


def _same_file(left: os.stat_result, right: os.stat_result) -> bool:
    return left.st_dev == right.st_dev and left.st_ino == right.st_ino


def _assert_no_symlink_components(path: Path) -> None:
    absolute = path.absolute()
    for component in (absolute, *absolute.parents):
        try:
            mode = component.lstat().st_mode
        except OSError as error:
            raise ValueError("release_archive_input_unavailable") from error
        if stat.S_ISLNK(mode):
            raise ValueError("release_archive_input_symlink")


def checked_archive_input(path: Path, expected_sha256: str):
    if not SHA256_PATTERN.fullmatch(expected_sha256):
        raise ValueError("release_archive_checksum_must_be_lowercase_sha256")
    _assert_no_symlink_components(path)
    try:
        initial_path_stat = path.lstat()
        if not stat.S_ISREG(initial_path_stat.st_mode):
            raise ValueError("release_archive_input_must_be_regular_file")
        if initial_path_stat.st_size > MAX_COMPRESSED_ARCHIVE_BYTES:
            raise ValueError("release_archive_compressed_limit")
        flags = os.O_RDONLY | getattr(os, "O_NOFOLLOW", 0)
        descriptor = os.open(path, flags)
        handle = os.fdopen(descriptor, "rb")
    except ValueError:
        raise
    except OSError as error:
        raise ValueError("release_archive_input_unavailable") from error

    try:
        opened_stat = os.fstat(handle.fileno())
        if not stat.S_ISREG(opened_stat.st_mode) or not _same_file(
            initial_path_stat, opened_stat
        ):
            raise ValueError("release_archive_input_changed_before_read")
        contents = _read_bounded(handle, MAX_COMPRESSED_ARCHIVE_BYTES)
        if len(contents) != opened_stat.st_size:
            raise ValueError("release_archive_input_size_changed")
        digest = hashlib.sha256(contents).hexdigest()
        if digest != expected_sha256:
            raise ValueError("release_archive_checksum_mismatch")
        snapshot = {
            "path": path.absolute(),
            "handle": handle,
            "stat": opened_stat,
            "contents": contents,
            "sha256": digest,
        }
    except Exception:
        handle.close()
        raise
    return snapshot


def verify_archive_input_unchanged(snapshot: dict) -> None:
    handle = snapshot["handle"]
    original_stat = snapshot["stat"]
    try:
        path_stat = snapshot["path"].lstat()
        current_stat = os.fstat(handle.fileno())
        handle.seek(0)
        current = _read_bounded(handle, MAX_COMPRESSED_ARCHIVE_BYTES)
    except OSError as error:
        raise ValueError("release_archive_input_changed_after_read") from error
    if (
        not stat.S_ISREG(path_stat.st_mode)
        or not _same_file(original_stat, path_stat)
        or not _same_file(original_stat, current_stat)
        or len(current) != original_stat.st_size
        or hashlib.sha256(current).hexdigest() != snapshot["sha256"]
    ):
        raise ValueError("release_archive_input_changed_after_read")


def _archive_entry_path(info: zipfile.ZipInfo) -> tuple[tuple[str, ...], bool]:
    raw_name = getattr(info, "orig_filename", info.filename)
    if (
        not raw_name
        or raw_name.startswith("/")
        or "\\" in raw_name
        or re.match(r"^[A-Za-z]:", raw_name)
        or any(unicodedata.category(character) == "Cc" for character in raw_name)
    ):
        raise ValueError("unsafe_release_archive_path")

    is_directory = raw_name.endswith("/")
    name = raw_name[:-1] if is_directory else raw_name
    parts = tuple(name.split("/"))
    if (
        not name
        or any(part in ("", ".", "..") for part in parts)
        or any(part == ".env" or part.startswith(".env.") for part in parts)
    ):
        raise ValueError("unsafe_release_archive_path")

    mode = (info.external_attr >> 16) & 0xFFFF
    kind = stat.S_IFMT(mode)
    if kind not in (0, stat.S_IFREG, stat.S_IFDIR):
        raise ValueError("unsupported_release_archive_member_type")
    if kind == stat.S_IFDIR and not is_directory:
        raise ValueError("release_archive_directory_marker_mismatch")
    if kind == stat.S_IFREG and is_directory:
        raise ValueError("release_archive_file_marker_mismatch")
    if is_directory and (info.file_size != 0 or info.compress_size != 0):
        raise ValueError("release_archive_directory_has_data")

    return parts, is_directory


def _release_archive_records(archive: zipfile.ZipFile, plugin: str) -> list[dict]:
    members = archive.infolist()
    if len(members) > MAX_FILES:
        raise ValueError("release_archive_file_limit")
    seen: dict[str, bool] = {}
    records = []
    expanded = 0
    for info in members:
        if info.flag_bits & 0x41:
            raise ValueError("release_archive_encryption_not_admitted")
        parts, is_directory = _archive_entry_path(info)
        normalized = unicodedata.normalize("NFC", "/".join(parts))
        if normalized in seen:
            raise ValueError("release_archive_duplicate_normalized_path")
        seen[normalized] = is_directory
        if info.file_size < 0 or info.compress_size < 0:
            raise ValueError("release_archive_invalid_member_size")
        if not is_directory:
            expanded += info.file_size
            if expanded > MAX_BYTES:
                raise ValueError("release_archive_expanded_limit")
        records.append(
            {
                "info": info,
                "parts": parts,
                "normalized": normalized,
                "is_directory": is_directory,
            }
        )

    for record in records:
        components = record["normalized"].split("/")
        for index in range(1, len(components)):
            parent = "/".join(components[:index])
            if seen.get(parent) is False:
                raise ValueError("release_archive_file_parent_conflict")

    top_level = {record["normalized"].split("/", maxsplit=1)[0] for record in records}
    if plugin == "library":
        if top_level != {"free-library"}:
            raise ValueError("release_archive_library_root_mismatch")
        root = seen.get("free-library")
        if root is False:
            raise ValueError("release_archive_library_root_mismatch")
    elif plugin == "network":
        if top_level - NETWORK_TOP_LEVEL:
            raise ValueError("release_archive_network_root_mismatch")
        if not {"iarf-network.php", "inc", "config", "frontend", "vendor"} <= top_level:
            raise ValueError("release_archive_network_root_mismatch")
        for record in records:
            components = record["normalized"].split("/")
            first = components[0]
            if first in {"inc", "config", "assets", "frontend", "vendor", "languages"}:
                if len(components) == 1 and not record["is_directory"]:
                    raise ValueError("release_archive_network_root_mismatch")
            if first == "frontend" and (
                (len(components) == 1 and not record["is_directory"])
                or (len(components) > 1 and components[1] != "dist")
                or (len(components) == 2 and not record["is_directory"])
            ):
                raise ValueError("release_archive_network_frontend_layout_mismatch")
    else:
        raise ValueError("unknown_release_archive_plugin")

    return records


def _read_declared_member(archive: zipfile.ZipFile, info: zipfile.ZipInfo) -> bytes:
    if info.file_size > MAX_BYTES:
        raise ValueError("release_archive_expanded_limit")
    declared_size = info.file_size
    chunks = []
    total = 0
    with archive.open(info, "r") as handle:
        while total <= declared_size:
            chunk = handle.read(min(1024 * 1024, declared_size + 1 - total))
            if not chunk:
                break
            chunks.append(chunk)
            total += len(chunk)
        if total != declared_size:
            raise ValueError("release_archive_declared_size_mismatch")
    return b"".join(chunks)


def _composer_lock(repo: Path, commit: str, prefix: str) -> bytes:
    try:
        return git(repo, "show", f"{commit}:{prefix}/composer.lock")
    except subprocess.CalledProcessError as error:
        raise ValueError("release_archive_source_lock_missing") from error


def _installed_packages(archive_root: Path, lock_bytes: bytes) -> dict:
    try:
        lock = json.loads(lock_bytes)
        installed_data = json.loads(
            (archive_root / "vendor/composer/installed.json").read_bytes()
        )
    except (OSError, UnicodeDecodeError, json.JSONDecodeError) as error:
        raise ValueError("release_archive_composer_metadata_invalid") from error
    expected_packages = lock.get("packages") if isinstance(lock, dict) else None
    actual_packages = (
        installed_data.get("packages")
        if isinstance(installed_data, dict)
        else installed_data
    )
    if not isinstance(expected_packages, list) or not isinstance(actual_packages, list):
        raise ValueError("release_archive_composer_metadata_invalid")

    expected = {}
    actual = {}
    for package in expected_packages:
        if not isinstance(package, dict) or not isinstance(package.get("name"), str):
            raise ValueError("release_archive_composer_metadata_invalid")
        if package["name"] in expected:
            raise ValueError("release_archive_composer_duplicate_package")
        expected[package["name"]] = package
    for package in actual_packages:
        if not isinstance(package, dict) or not isinstance(package.get("name"), str):
            raise ValueError("release_archive_composer_metadata_invalid")
        if package["name"] in actual:
            raise ValueError("release_archive_composer_duplicate_package")
        actual[package["name"]] = package

    if expected.keys() != actual.keys():
        raise ValueError("release_archive_production_package_set_mismatch")
    source_references = 0
    dist_references = 0
    for name, locked in expected.items():
        installed = actual[name]
        if installed.get("version") != locked.get("version"):
            raise ValueError("release_archive_production_package_version_mismatch")
        for kind in ("source", "dist"):
            locked_metadata = locked.get(kind)
            installed_metadata = installed.get(kind)
            if not isinstance(locked_metadata, dict) or not isinstance(
                installed_metadata, dict
            ):
                raise ValueError(
                    "release_archive_production_reference_missing_from_lock"
                )
            locked_reference = locked_metadata.get("reference")
            installed_reference = installed_metadata.get("reference")
            if not isinstance(locked_reference, str) or not locked_reference:
                raise ValueError(
                    "release_archive_production_reference_missing_from_lock"
                )
            if installed_reference != locked_reference:
                raise ValueError("release_archive_production_reference_mismatch")
            if kind == "source":
                source_references += 1
            else:
                dist_references += 1
    return {
        "production_packages": len(expected),
        "production_versions_match_lock": True,
        "production_source_references_match_lock": True,
        "production_dist_references_match_lock": True,
        "production_source_references_checked": source_references,
        "production_dist_references_checked": dist_references,
        "production_lock_sha256": hashlib.sha256(lock_bytes).hexdigest(),
    }


def freeze_release_archive(
    repo: Path, commit: str, snapshot: dict, plugin: str, target: Path
) -> dict:
    prefix = (
        "free-library" if plugin == "library" else "wp-content/plugins/iarf-network"
    )
    required = {
        "library": (
            "free-library.php",
            "composer.lock",
            "vendor/autoload.php",
            "vendor/composer/installed.json",
        ),
        "network": (
            "iarf-network.php",
            "vendor/autoload.php",
            "vendor/composer/installed.json",
            "frontend/dist/.vite/manifest.json",
            "frontend/dist/sw.js",
        ),
    }
    archive_relative = {
        "library": lambda parts: parts[1:],
        "network": lambda parts: parts,
    }[plugin]
    lock_bytes = _composer_lock(repo, commit, prefix)
    php_count = 0
    php_bytes = 0
    file_count = 0
    total_bytes = 0

    try:
        with zipfile.ZipFile(io.BytesIO(snapshot["contents"])) as archive:
            records = _release_archive_records(archive, plugin)
            files = [record for record in records if not record["is_directory"]]
            names = set()
            for record in files:
                relative = PurePosixPath(*archive_relative(record["parts"]))
                name = relative.as_posix()
                if not name or name == ".":
                    raise ValueError("release_archive_root_file_not_admitted")
                names.add(name)
            if any(path not in names for path in required[plugin]):
                raise ValueError("release_archive_required_file_missing")

            target.mkdir(parents=True, exist_ok=False)
            for record in files:
                contents = _read_declared_member(archive, record["info"])
                relative = PurePosixPath(*archive_relative(record["parts"]))
                name = relative.as_posix()
                if plugin == "library" and name == "composer.lock":
                    if contents != lock_bytes:
                        raise ValueError("release_archive_library_lock_mismatch")
                if relative.suffix.lower() == ".php" and (
                    not relative.parts or relative.parts[0] != "vendor"
                ):
                    source_path = f"{prefix}/{name}"
                    try:
                        source_contents = git(repo, "show", f"{commit}:{source_path}")
                    except subprocess.CalledProcessError as error:
                        raise ValueError(
                            "release_archive_first_party_php_missing_from_source"
                        ) from error
                    if source_contents != contents:
                        raise ValueError("release_archive_first_party_php_mismatch")
                    php_count += 1
                    php_bytes += len(contents)
                write_file(target, name, contents)
                file_count += 1
                total_bytes += len(contents)
    except zipfile.BadZipFile as error:
        raise ValueError("release_archive_invalid_zip") from error

    if not (target / "vendor/autoload.php").is_file():
        raise ValueError("release_archive_vendor_autoload_missing")
    plugin_file = "free-library.php" if plugin == "library" else "iarf-network.php"
    try:
        header = (target / plugin_file).read_bytes()[:8192].decode("utf-8")
    except (OSError, UnicodeDecodeError) as error:
        raise ValueError("release_archive_plugin_header_invalid") from error
    version_match = re.search(
        r"^\s*\*\s*Version:\s*([^\s*]+)\s*$", header, re.MULTILINE
    )
    version = version_match.group(1) if version_match else ""
    if not SEMANTIC_NUMERIC_VERSION_PATTERN.fullmatch(version):
        raise ValueError("release_archive_plugin_version_mismatch")

    production = _installed_packages(target, lock_bytes)
    return {
        "commit": commit,
        "vendor_origin": "exact_release_archive",
        "archive_sha256": snapshot["sha256"],
        "plugin_version": version,
        "production_lock_source": (
            "archive_composer_lock"
            if plugin == "library"
            else "selected_commit_composer_lock"
        ),
        "production_lock_matches_selected_commit": True,
        "release_composer_lock_matches_selected_commit": (
            True if plugin == "library" else None
        ),
        "first_party_php_matches_source": True,
        "first_party_php_files_checked": php_count,
        "first_party_php_bytes_checked": php_bytes,
        "files": file_count,
        "bytes": total_bytes,
        **production,
    }


def freeze_plugin(repo: Path, commit: str, prefix: str, target: Path) -> dict:
    data = git(repo, "archive", "--format=tar", commit, prefix)
    total = 0
    count = 0
    with tarfile.open(fileobj=io.BytesIO(data)) as archive:
        for member in archive:
            path = safe_path(member.name)
            if member.isdir():
                continue
            relative = path.relative_to(PurePosixPath(prefix))
            if not member.isfile() or member.size > MAX_BYTES:
                raise ValueError("unsupported_archive_member")
            count += 1
            total += member.size
            if count > MAX_FILES or total > MAX_BYTES:
                raise ValueError("plugin_archive_limit")
            handle = archive.extractfile(member)
            if handle is None:
                raise ValueError("archive_member_unreadable")
            write_file(target, str(relative), handle.read())
    vendor = repo / prefix / "vendor"
    if not (vendor / "autoload.php").is_file():
        raise ValueError("composer_vendor_unavailable")
    lock = json.loads(git(repo, "show", f"{commit}:{prefix}/composer.lock"))
    installed = json.loads((vendor / "composer/installed.json").read_text())
    packages = installed["packages"] if isinstance(installed, dict) else installed
    expected = {package["name"]: package["version"] for package in lock["packages"]}
    actual = {package["name"]: package["version"] for package in packages}
    if expected != actual:
        raise ValueError("composer_production_versions_differ_from_lock")
    # Only this explicit Composer directory is read; no operator files or .env.
    for path in sorted(vendor.rglob("*")):
        if path.is_symlink():
            raise ValueError("vendor_symlink_not_admitted")
        if not path.is_file():
            continue
        count += 1
        total += path.stat().st_size
        if count > MAX_FILES or total > MAX_BYTES:
            raise ValueError("plugin_vendor_limit")
        write_file(
            target, str(Path("vendor") / path.relative_to(vendor)), path.read_bytes()
        )
    return {
        "commit": commit,
        "vendor_origin": "local_ignored_composer_tree",
        "production_versions_match_lock": True,
        "production_packages": len(expected),
        "files": count,
        "bytes": total,
    }


def freeze_buddypress(source: Path, target: Path) -> None:
    if source.stat().st_size > 32 * 1024 * 1024:
        raise ValueError("buddypress_archive_limit")
    if hashlib.sha256(source.read_bytes()).hexdigest() != BUDDYPRESS_SHA256:
        raise ValueError("buddypress_checksum_mismatch")
    total = 0
    with zipfile.ZipFile(source) as archive:
        if len(archive.infolist()) > MAX_FILES:
            raise ValueError("buddypress_file_limit")
        for member in archive.infolist():
            path = safe_path(member.filename).relative_to("buddypress")
            if member.is_dir():
                continue
            mode = member.external_attr >> 16
            if (mode & 0o170000) not in (0, 0o100000):
                raise ValueError("buddypress_member_type")
            total += member.file_size
            if total > MAX_BYTES:
                raise ValueError("buddypress_expanded_limit")
            write_file(target, str(path), archive.read(member))


def manifest(root: Path) -> dict:
    rows = {}
    for path in sorted(root.rglob("*")):
        if path.is_symlink():
            raise ValueError("frozen_symlink")
        if path.is_file():
            rows[path.relative_to(root).as_posix()] = hashlib.sha256(
                path.read_bytes()
            ).hexdigest()
    return rows


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--destination", type=Path, required=True)
    parser.add_argument("--buddypress-zip", type=Path, required=True)
    parser.add_argument("--network-commit", required=True)
    parser.add_argument("--network-repository", type=Path)
    parser.add_argument("--library-zip")
    parser.add_argument("--library-sha256")
    parser.add_argument("--network-zip")
    parser.add_argument("--network-sha256")
    args = parser.parse_args()
    use_release_archives = archive_mode(
        args.library_zip,
        args.library_sha256,
        args.network_zip,
        args.network_sha256,
    )
    os.umask(0o077)
    root = Path(__file__).resolve().parents[2]
    network = (args.network_repository or root.parent / "iarf_network").resolve()
    archive_snapshots = []
    try:
        if use_release_archives:
            library_input = checked_archive_input(
                Path(args.library_zip), args.library_sha256
            )
            archive_snapshots.append(library_input)
            network_input = checked_archive_input(
                Path(args.network_zip), args.network_sha256
            )
            archive_snapshots.append(network_input)
        else:
            library_input = None
            network_input = None

        destination = args.destination.resolve()
        if destination.exists():
            raise ValueError("destination_must_be_new")
        library_commit = git(root, "rev-parse", "HEAD^{commit}").decode().strip()
        network_commit = (
            git(network, "rev-parse", f"{args.network_commit}^{{commit}}")
            .decode()
            .strip()
        )
        for arguments in (
            ("diff", "--quiet", library_commit, "--", "free-library"),
            ("diff", "--cached", "--quiet", "--", "free-library"),
        ):
            subprocess.run(["git", "-C", str(root), *arguments], check=True)
        destination.mkdir(parents=True, mode=0o700)
        plugins = destination / "plugins"
        plugins.mkdir()
        if use_release_archives:
            distribution = "exact_release_archives"
            library_provenance = freeze_release_archive(
                root, library_commit, library_input, "library", plugins / "free-library"
            )
            network_provenance = freeze_release_archive(
                network,
                network_commit,
                network_input,
                "network",
                plugins / "iarf-network",
            )
        else:
            distribution = (
                "installed_committed_source_with_frozen_local_vendor_not_release_zip"
            )
            library_provenance = freeze_plugin(
                root, library_commit, "free-library", plugins / "free-library"
            )
            network_provenance = freeze_plugin(
                network,
                network_commit,
                "wp-content/plugins/iarf-network",
                plugins / "iarf-network",
            )
        provenance = {
            "schema": 1,
            "distribution": distribution,
            "library": library_provenance,
            "network": network_provenance,
            "buddypress": {"version": "14.5.2", "archive_sha256": BUDDYPRESS_SHA256},
        }
        freeze_buddypress(args.buddypress_zip, plugins / "buddypress")
        fixture = destination / "fixtures"
        fixture.mkdir()
        for name in (
            "installed-publication-control.php",
            "installed-share-notifications.php",
            "installed-publication-version-admission.php",
            "installed-publication-io-guard.php",
            "installed-publication-files.php",
            "installed-publication-control.compose.yml",
            "run-installed-publication-control.sh",
            Path(__file__).name,
        ):
            shutil.copyfile(root / "tests/integration" / name, fixture / name)
        for path in destination.rglob("*"):
            if path.is_dir() and path != destination:
                path.chmod(0o755)
            elif path.is_file():
                path.chmod(0o644)
        provenance["inputs"] = manifest(destination)
        payload = json.dumps(provenance, sort_keys=True, indent=2) + "\n"
        (destination / "inputs.json").write_text(payload)
        (destination / "inputs.json").chmod(0o600)
        receipt = {
            "schema": 1,
            "input_count": len(provenance["inputs"]),
            "manifest_sha256": hashlib.sha256(payload.encode()).hexdigest(),
            "library_commit": library_commit,
            "network_commit": network_commit,
        }
        if use_release_archives:
            receipt["library_archive_sha256"] = library_input["sha256"]
            receipt["network_archive_sha256"] = network_input["sha256"]
        print(json.dumps(receipt))
    finally:
        try:
            for snapshot in archive_snapshots:
                verify_archive_input_unchanged(snapshot)
        finally:
            for snapshot in archive_snapshots:
                snapshot["handle"].close()


if __name__ == "__main__":
    main()
