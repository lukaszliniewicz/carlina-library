import hashlib
import importlib.util
import json
import os
import stat
import sys
import unicodedata
import zipfile
from pathlib import Path, PurePosixPath

MAX_ZIP_BYTES = 64 * 1024 * 1024
MAX_EXTRACTED_BYTES = 256 * 1024 * 1024
MAX_ENTRIES = 20000
NETWORK_ARCHIVE_CONTROL = "prepare-installed-publication-control.py"
BUDDYPRESS_SHA256 = "36c0cd4bb1fc36b35f04453e4ff1d4ccd3c85371789895ff37057108bfd5cca3"
FIXTURE_FILES = (
    "run.sh",
    "stage.py",
    "test_stage.py",
    "compose.yml",
    "network-pool.compose.yml",
    "composition.compose.yml",
    "Dockerfile",
    "apache.conf",
    "guard.php",
    "acceptance.php",
    "browser-fixture.php",
    "browser-smoke.mjs",
)
OAUTH_FIXTURE_FILES = (
    "oauth.compose.yml",
    "oauth-mu-plugin.php",
    "oauth-acceptance.php",
    "README.md",
)
COMPOSITION_FIXTURE_FILES = (NETWORK_ARCHIVE_CONTROL,)
COMPOSITION_PHP_FIXTURES = (
    "composition-install-bp.php",
    "composition-acceptance.php",
    "composition-read-profile.php",
)


class StageError(Exception):
    pass


def validate_optional_composition(
    connect_source, network_source, network_sha, buddypress_source
):
    values = (network_source, network_sha, buddypress_source)
    present = tuple(bool(value) for value in values)
    if any(present) and not all(present):
        raise StageError("composition_inputs_all_or_none")
    if not any(present):
        return False
    if not connect_source:
        raise StageError("composition_requires_connect")
    checksum = network_sha.lower()
    if len(checksum) != 64 or any(
        character not in "0123456789abcdef" for character in checksum
    ):
        raise StageError("digest_format")
    return True


def digest_file(path):
    digest = hashlib.sha256()
    with open(path, "rb") as stream:
        for chunk in iter(lambda: stream.read(1024 * 1024), b""):
            digest.update(chunk)
    return digest.hexdigest()


def copy_fixture_file(source, destination):
    source_path = Path(source)
    source_stat = source_path.lstat()
    if not stat.S_ISREG(source_stat.st_mode) or stat.S_ISLNK(source_stat.st_mode):
        raise StageError("fixture_file")
    source_fd = os.open(source_path, os.O_RDONLY | getattr(os, "O_NOFOLLOW", 0))
    digest = hashlib.sha256()
    total = 0
    try:
        opened_stat = os.fstat(source_fd)
        if (
            not stat.S_ISREG(opened_stat.st_mode)
            or opened_stat.st_size != source_stat.st_size
        ):
            raise StageError("fixture_file")
        with (
            os.fdopen(os.dup(source_fd), "rb") as incoming,
            destination.open("xb") as outgoing,
        ):
            while True:
                block = incoming.read(1024 * 1024)
                if not block:
                    break
                total += len(block)
                if total > 1024 * 1024:
                    raise StageError("fixture_size")
                digest.update(block)
                outgoing.write(block)
        if total != opened_stat.st_size:
            raise StageError("fixture_changed_during_copy")
    finally:
        os.close(source_fd)
    os.chmod(destination, 0o444)
    return digest.hexdigest()


def tree_digest(root):
    digest = hashlib.sha256()
    for path in sorted(
        root.rglob("*"), key=lambda entry: entry.relative_to(root).as_posix()
    ):
        if path.is_symlink():
            raise StageError("fixture_symlink")
        relative = path.relative_to(root).as_posix()
        if path.is_dir():
            digest.update(b"D\0" + relative.encode("utf-8") + b"\0")
        elif path.is_file():
            file_hash = digest_file(path)
            digest.update(
                b"F\0"
                + relative.encode("utf-8")
                + b"\0"
                + file_hash.encode("ascii")
                + b"\0"
            )
        else:
            raise StageError("fixture_special_file")
    return digest.hexdigest()


def safe_archive_path(name, is_directory, expected_root):
    if not name or "\x00" in name or "\\" in name or name.startswith("/"):
        raise StageError("archive_path")
    normalized = unicodedata.normalize("NFC", name)
    if normalized != name:
        raise StageError("archive_unicode_path")
    if is_directory:
        name = name[:-1] if name.endswith("/") else name
    if not name:
        raise StageError("archive_path")
    parts = name.split("/")
    if any(part in ("", ".", "..") or ":" in part for part in parts):
        raise StageError("archive_path")
    if parts[0] != expected_root:
        raise StageError("archive_root")
    pure = PurePosixPath(*parts)
    if pure.is_absolute() or pure.as_posix() != name:
        raise StageError("archive_path")
    return name, parts


def copy_verified_zip(source, expected_sha, destination):
    expected_sha = expected_sha.lower()
    if len(expected_sha) != 64 or any(
        character not in "0123456789abcdef" for character in expected_sha
    ):
        raise StageError("digest_format")
    source_path = Path(source)
    source_stat = source_path.lstat()
    if (
        not stat.S_ISREG(source_stat.st_mode)
        or stat.S_ISLNK(source_stat.st_mode)
        or source_stat.st_size > MAX_ZIP_BYTES
    ):
        raise StageError("archive_file")

    source_hash = hashlib.sha256()
    source_fd = os.open(source_path, os.O_RDONLY | getattr(os, "O_NOFOLLOW", 0))
    copied_total = 0
    try:
        opened_stat = os.fstat(source_fd)
        if (
            not stat.S_ISREG(opened_stat.st_mode)
            or opened_stat.st_size != source_stat.st_size
        ):
            raise StageError("archive_file")
        with (
            os.fdopen(os.dup(source_fd), "rb") as incoming,
            destination.open("xb") as outgoing,
        ):
            while True:
                block = incoming.read(1024 * 1024)
                if not block:
                    break
                copied_total += len(block)
                if copied_total > MAX_ZIP_BYTES:
                    raise StageError("archive_size")
                source_hash.update(block)
                outgoing.write(block)
        if copied_total != opened_stat.st_size:
            raise StageError("archive_changed_during_copy")
    finally:
        os.close(source_fd)

    actual_sha = source_hash.hexdigest()
    if actual_sha != expected_sha:
        raise StageError("archive_digest_mismatch")
    if destination.stat().st_size > MAX_ZIP_BYTES:
        raise StageError("archive_size")
    os.chmod(destination, 0o400)
    return actual_sha


def extract_verified_archive(archive_path, destination_root, expected_root):
    try:
        archive = zipfile.ZipFile(archive_path, "r")
    except (OSError, zipfile.BadZipFile, zipfile.LargeZipFile) as error:
        raise StageError("archive_invalid") from error

    with archive:
        entries = archive.infolist()
        if not entries or len(entries) > MAX_ENTRIES:
            raise StageError("archive_entries")
        seen = {}
        canonical_entries = []
        extracted_declared = 0
        for entry in entries:
            is_directory = entry.is_dir()
            safe_name, parts = safe_archive_path(
                entry.filename, is_directory, expected_root
            )
            folded = unicodedata.normalize("NFC", safe_name).casefold()
            if folded in seen:
                raise StageError("archive_duplicate_or_collision")
            seen[folded] = is_directory
            mode = (entry.external_attr >> 16) & 0xFFFF
            kind = stat.S_IFMT(mode)
            if kind not in (0, stat.S_IFREG, stat.S_IFDIR):
                raise StageError("archive_special_file")
            if is_directory and kind not in (0, stat.S_IFDIR):
                raise StageError("archive_type_mismatch")
            if not is_directory and kind not in (0, stat.S_IFREG):
                raise StageError("archive_type_mismatch")
            if entry.flag_bits & 1 or entry.compress_type not in (
                zipfile.ZIP_STORED,
                zipfile.ZIP_DEFLATED,
            ):
                raise StageError("archive_encoding")
            if entry.file_size < 0 or entry.compress_size < 0:
                raise StageError("archive_size")
            if not is_directory:
                extracted_declared += entry.file_size
                if extracted_declared > MAX_EXTRACTED_BYTES:
                    raise StageError("archive_expansion")
            canonical_entries.append((entry, parts, is_directory, folded))

        for folded, is_directory in seen.items():
            parts = folded.split("/")
            for index in range(1, len(parts)):
                parent = "/".join(parts[:index])
                if parent in seen and not seen[parent]:
                    raise StageError("archive_file_directory_collision")
            if not is_directory and any(name.startswith(folded + "/") for name in seen):
                raise StageError("archive_file_directory_collision")

        actual_total = 0
        for entry, parts, is_directory, _ in canonical_entries:
            target = destination_root.joinpath(*parts)
            if is_directory:
                target.mkdir(mode=0o700, parents=True, exist_ok=True)
                continue
            target.parent.mkdir(mode=0o700, parents=True, exist_ok=True)
            written = 0
            try:
                with (
                    archive.open(entry, "r") as incoming,
                    target.open("xb") as outgoing,
                ):
                    while True:
                        block = incoming.read(1024 * 1024)
                        if not block:
                            break
                        written += len(block)
                        actual_total += len(block)
                        if (
                            written > entry.file_size
                            or actual_total > MAX_EXTRACTED_BYTES
                        ):
                            raise StageError("archive_expansion")
                        outgoing.write(block)
            except (
                OSError,
                EOFError,
                RuntimeError,
                zipfile.BadZipFile,
                zipfile.LargeZipFile,
            ) as error:
                raise StageError("archive_invalid") from error
            if written != entry.file_size:
                raise StageError("archive_truncated")
            os.chmod(target, 0o444)

    root = destination_root / expected_root
    if not root.is_dir() or root.is_symlink():
        raise StageError("archive_root")
    for path in sorted(
        root.rglob("*"), key=lambda entry: len(entry.parts), reverse=True
    ):
        if path.is_symlink() or (not path.is_file() and not path.is_dir()):
            raise StageError("archive_special_file")
        if path.is_dir():
            os.chmod(path, 0o555)
    os.chmod(root, 0o555)
    return root


def load_network_archive_control(path):
    spec = importlib.util.spec_from_file_location("installed_publication_control", path)
    if spec is None or spec.loader is None:
        raise StageError("network_archive_control_missing")
    module = importlib.util.module_from_spec(spec)
    try:
        spec.loader.exec_module(module)
    except Exception as error:
        raise StageError("network_archive_control_invalid") from error
    required = ("_archive_entry_path", "_release_archive_records", "NETWORK_TOP_LEVEL")
    if not all(hasattr(module, name) for name in required):
        raise StageError("network_archive_control_invalid")
    return module


def network_archive_records(archive, control):
    try:
        records = control._release_archive_records(archive, "network")
    except (OSError, ValueError, zipfile.BadZipFile, zipfile.LargeZipFile) as error:
        raise StageError("network_archive_layout") from error
    if not records or len(records) > MAX_ENTRIES:
        raise StageError("archive_entries")

    seen = {}
    declared_total = 0
    for record in records:
        info = record["info"]
        raw_name = getattr(info, "orig_filename", info.filename)
        try:
            parts, is_directory = control._archive_entry_path(info)
        except (OSError, ValueError) as error:
            raise StageError("network_archive_path") from error
        if (
            tuple(parts) != tuple(record["parts"])
            or is_directory != record["is_directory"]
        ):
            raise StageError("network_archive_path")
        normalized = unicodedata.normalize("NFC", "/".join(parts))
        if normalized != "/".join(parts):
            raise StageError("archive_unicode_path")
        folded = normalized.casefold()
        if folded in seen:
            raise StageError("archive_duplicate_or_collision")
        seen[folded] = is_directory
        if "\x00" in raw_name or "\\" in raw_name:
            raise StageError("network_archive_path")
        if info.flag_bits & 1 or info.compress_type not in (
            zipfile.ZIP_STORED,
            zipfile.ZIP_DEFLATED,
        ):
            raise StageError("archive_encoding")
        if info.file_size < 0 or info.compress_size < 0:
            raise StageError("archive_size")
        if is_directory and (info.file_size != 0 or info.compress_size != 0):
            raise StageError("archive_directory_data")
        if not is_directory:
            declared_total += info.file_size
            if declared_total > MAX_EXTRACTED_BYTES:
                raise StageError("archive_expansion")

    for folded, is_directory in seen.items():
        parts = folded.split("/")
        for index in range(1, len(parts)):
            parent = "/".join(parts[:index])
            if parent in seen and not seen[parent]:
                raise StageError("archive_file_directory_collision")
        if not is_directory and any(name.startswith(folded + "/") for name in seen):
            raise StageError("archive_file_directory_collision")
    return records


def extract_network_archive(archive_path, destination_root, control_path):
    control = load_network_archive_control(control_path)
    try:
        archive = zipfile.ZipFile(archive_path, "r")
    except (OSError, zipfile.BadZipFile, zipfile.LargeZipFile) as error:
        raise StageError("archive_invalid") from error

    root = destination_root / "iarf-network"
    root.mkdir(mode=0o700, parents=True)
    try:
        with archive:
            records = network_archive_records(archive, control)
            written_total = 0
            for record in records:
                info = record["info"]
                parts = record["parts"]
                target = root.joinpath(*parts)
                if record["is_directory"]:
                    target.mkdir(mode=0o700, parents=True, exist_ok=True)
                    continue
                target.parent.mkdir(mode=0o700, parents=True, exist_ok=True)
                written = 0
                try:
                    with (
                        archive.open(info, "r") as incoming,
                        target.open("xb") as outgoing,
                    ):
                        while True:
                            block = incoming.read(1024 * 1024)
                            if not block:
                                break
                            written += len(block)
                            written_total += len(block)
                            if (
                                written > info.file_size
                                or written_total > MAX_EXTRACTED_BYTES
                            ):
                                raise StageError("archive_expansion")
                            outgoing.write(block)
                except (
                    OSError,
                    EOFError,
                    RuntimeError,
                    zipfile.BadZipFile,
                    zipfile.LargeZipFile,
                ) as error:
                    raise StageError("archive_invalid") from error
                if written != info.file_size:
                    raise StageError("archive_truncated")
                os.chmod(target, 0o444)
    except StageError:
        raise
    except (
        OSError,
        EOFError,
        RuntimeError,
        zipfile.BadZipFile,
        zipfile.LargeZipFile,
    ) as error:
        raise StageError("archive_invalid") from error

    required = (
        root / "iarf-network.php",
        root / "inc" / "class-mcp-server.php",
        root / "config" / "route-policy-inventory.json",
    )
    if not all(path.is_file() and not path.is_symlink() for path in required):
        raise StageError("network_required_files")
    for path in sorted(
        root.rglob("*"), key=lambda entry: len(entry.parts), reverse=True
    ):
        if path.is_symlink() or (not path.is_file() and not path.is_dir()):
            raise StageError("archive_special_file")
        if path.is_dir():
            os.chmod(path, 0o555)
    os.chmod(root, 0o555)
    return root


def validate_buddypress_archive(archive_path, control_path):
    control = load_network_archive_control(control_path)
    try:
        with zipfile.ZipFile(archive_path, "r") as archive:
            entries = archive.infolist()
            if not entries or len(entries) > MAX_ENTRIES:
                raise StageError("archive_entries")
            for info in entries:
                try:
                    parts, _ = control._archive_entry_path(info)
                except (OSError, ValueError) as error:
                    raise StageError("buddypress_archive_path") from error
                if parts[0] != "buddypress":
                    raise StageError("archive_root")
    except StageError:
        raise
    except (OSError, zipfile.BadZipFile, zipfile.LargeZipFile) as error:
        raise StageError("archive_invalid") from error


def package_inventory(root):
    lock_path = root / "composer.lock"
    installed_path = root / "vendor" / "composer" / "installed.json"
    if not lock_path.is_file() or not (root / "free-library.php").is_file():
        raise StageError("package_manifest")
    if not (root / "vendor" / "autoload.php").is_file() or not installed_path.is_file():
        raise StageError("locked_vendor_missing")
    try:
        lock = json.loads(lock_path.read_text(encoding="utf-8"))
        installed = json.loads(installed_path.read_text(encoding="utf-8"))
    except (OSError, UnicodeError, json.JSONDecodeError) as error:
        raise StageError("package_manifest") from error
    locked_packages = lock.get("packages")
    if not isinstance(locked_packages, list):
        raise StageError("composer_lock_packages")
    if isinstance(installed, list):
        installed_packages = installed
    elif isinstance(installed, dict) and isinstance(installed.get("packages"), list):
        installed_packages = installed["packages"]
        if installed.get("dev-package-names"):
            raise StageError("vendor_contains_dev_packages")
    else:
        raise StageError("installed_packages")
    locked = {
        package.get("name"): package.get("version")
        for package in locked_packages
        if isinstance(package, dict)
    }
    actual = {
        package.get("name"): package.get("version")
        for package in installed_packages
        if isinstance(package, dict)
    }
    if None in locked or None in actual or not locked or locked != actual:
        raise StageError("locked_vendor_mismatch")
    return len(locked)


def connect_package_inventory(root):
    lock_path = root / "composer.lock"
    installed_path = root / "vendor" / "composer" / "installed.json"
    if not (root / "wp-mcp-connect.php").is_file() or not (root / "src").is_dir():
        raise StageError("connect_package_manifest")
    if (
        not lock_path.is_file()
        or not (root / "vendor" / "autoload.php").is_file()
        or not installed_path.is_file()
    ):
        raise StageError("connect_runtime_vendor_missing")
    try:
        lock = json.loads(lock_path.read_text(encoding="utf-8"))
        installed = json.loads(installed_path.read_text(encoding="utf-8"))
    except (OSError, UnicodeError, json.JSONDecodeError) as error:
        raise StageError("connect_package_manifest") from error
    locked_packages = lock.get("packages")
    if not isinstance(locked_packages, list):
        raise StageError("connect_composer_lock_packages")
    if isinstance(installed, list):
        installed_packages = installed
    elif isinstance(installed, dict) and isinstance(installed.get("packages"), list):
        installed_packages = installed["packages"]
        if installed.get("dev-package-names"):
            raise StageError("connect_vendor_contains_dev_packages")
    else:
        raise StageError("connect_installed_packages")
    locked = {
        package.get("name"): package.get("version")
        for package in locked_packages
        if isinstance(package, dict)
    }
    actual = {
        package.get("name"): package.get("version")
        for package in installed_packages
        if isinstance(package, dict)
    }
    if None in locked or None in actual or not locked or locked != actual:
        raise StageError("connect_locked_vendor_mismatch")
    return len(locked)


def fixture_filenames(fixture_root, oauth_enabled, composition_enabled):
    filenames = list(FIXTURE_FILES)
    if oauth_enabled:
        filenames.extend(OAUTH_FIXTURE_FILES)
    if composition_enabled:
        filenames.extend(COMPOSITION_FIXTURE_FILES)

    present_composition_php = sorted(
        path.name
        for path in fixture_root.glob("composition*.php")
        if os.path.lexists(path)
    )
    if composition_enabled and not set(COMPOSITION_PHP_FIXTURES) <= set(
        present_composition_php
    ):
        raise StageError("composition_parent_scripts_missing")
    filenames.extend(present_composition_php)
    return tuple(dict.fromkeys(filenames))


def main():
    (
        source,
        expected_sha,
        fixture_source,
        destination,
        connect_source,
        connect_sha,
        network_source,
        network_sha,
        buddypress_source,
    ) = sys.argv[1:]
    expected_sha = expected_sha.lower()
    if len(expected_sha) != 64 or any(
        character not in "0123456789abcdef" for character in expected_sha
    ):
        raise StageError("digest_format")
    composition_enabled = validate_optional_composition(
        connect_source, network_source, network_sha, buddypress_source
    )
    fixture_root = Path(fixture_source)
    destination_root = Path(destination)
    staged_fixture = destination_root / "fixture"
    staged_plugin = destination_root / "plugin"
    staged_fixture.mkdir(mode=0o700)
    staged_plugin.mkdir(mode=0o700)

    # Snapshot every input archive before parsing any archive contents.
    copied_zip = destination_root / "source.zip"
    actual_sha = copy_verified_zip(source, expected_sha, copied_zip)
    copied_connect_zip = None
    copied_network_zip = None
    copied_buddypress_zip = None
    connect_actual_sha = None
    network_actual_sha = None
    buddypress_actual_sha = None
    if connect_source:
        connect_sha = connect_sha.lower()
        if len(connect_sha) != 64 or any(
            character not in "0123456789abcdef" for character in connect_sha
        ):
            raise StageError("digest_format")
        copied_connect_zip = destination_root / "connect-source.zip"
        connect_actual_sha = copy_verified_zip(
            connect_source, connect_sha, copied_connect_zip
        )
    if composition_enabled:
        copied_network_zip = destination_root / "network-source.zip"
        network_actual_sha = copy_verified_zip(
            network_source, network_sha, copied_network_zip
        )
        copied_buddypress_zip = destination_root / "buddypress-source.zip"
        buddypress_actual_sha = copy_verified_zip(
            buddypress_source, BUDDYPRESS_SHA256, copied_buddypress_zip
        )

    fixture_files = fixture_filenames(
        fixture_root, bool(connect_source), composition_enabled
    )
    runtime_stage_sha = digest_file(Path(__file__))
    for filename in fixture_files:
        source_file = (
            fixture_root.parent / filename
            if filename == NETWORK_ARCHIVE_CONTROL
            else fixture_root / filename
        )
        target = staged_fixture / filename
        copied_hash = copy_fixture_file(source_file, target)
        if filename == "stage.py" and copied_hash != runtime_stage_sha:
            raise StageError("fixture_stage_changed")
    fixture_digest = tree_digest(staged_fixture)

    plugin_root = extract_verified_archive(copied_zip, staged_plugin, "free-library")
    package_count = package_inventory(plugin_root)
    os.chmod(staged_plugin, 0o555)
    for path in sorted(
        staged_fixture.rglob("*"), key=lambda entry: len(entry.parts), reverse=True
    ):
        if path.is_dir():
            os.chmod(path, 0o555)
    os.chmod(staged_fixture, 0o555)
    package_digest = tree_digest(plugin_root)
    metadata = {
        "source_sha256": actual_sha,
        "fixture_sha256": fixture_digest,
        "package_sha256": package_digest,
        "locked_vendor_packages": package_count,
        "oauth_enabled": bool(connect_source),
        "composition_enabled": composition_enabled,
    }
    if connect_source:
        staged_connect_parent = destination_root / "connect"
        staged_connect_parent.mkdir(mode=0o700)
        connect_root = extract_verified_archive(
            copied_connect_zip, staged_connect_parent, "wp-mcp-connect"
        )
        required = (
            connect_root / "wp-mcp-connect.php",
            connect_root / "src",
            connect_root / "vendor" / "autoload.php",
            connect_root / "composer.lock",
        )
        if not all(
            path.is_file() if path.name != "src" else path.is_dir() for path in required
        ):
            raise StageError("connect_required_files")
        connect_package_count = connect_package_inventory(connect_root)
        os.chmod(staged_connect_parent, 0o555)
        metadata["connect_source_sha256"] = connect_actual_sha
        metadata["connect_tree_sha256"] = tree_digest(connect_root)
        metadata["connect_locked_vendor_packages"] = connect_package_count
    if composition_enabled:
        staged_network_parent = destination_root / "network"
        staged_network_parent.mkdir(mode=0o700)
        network_root = extract_network_archive(
            copied_network_zip,
            staged_network_parent,
            staged_fixture / NETWORK_ARCHIVE_CONTROL,
        )
        os.chmod(staged_network_parent, 0o555)
        network_tree_sha = tree_digest(network_root)

        validate_buddypress_archive(
            copied_buddypress_zip, staged_fixture / NETWORK_ARCHIVE_CONTROL
        )
        staged_buddypress_parent = destination_root / "buddypress"
        staged_buddypress_parent.mkdir(mode=0o700)
        buddypress_root = extract_verified_archive(
            copied_buddypress_zip, staged_buddypress_parent, "buddypress"
        )
        if not (buddypress_root / "bp-loader.php").is_file():
            raise StageError("buddypress_required_files")
        os.chmod(staged_buddypress_parent, 0o555)
        buddypress_tree_sha = tree_digest(buddypress_root)
        metadata["network_source_sha256"] = network_actual_sha
        metadata["network_tree_sha256"] = network_tree_sha
        metadata["buddypress_source_sha256"] = buddypress_actual_sha
        metadata["buddypress_tree_sha256"] = buddypress_tree_sha
    Path(destination_root / "digests.json").write_text(
        json.dumps(metadata, sort_keys=True) + "\n", encoding="ascii"
    )
    os.chmod(destination_root / "digests.json", 0o400)
    print(
        "PASS mcp_editor.stage "
        f"source_sha256={actual_sha} fixture_sha256={fixture_digest} "
        f"package_sha256={package_digest} locked_vendor_packages={package_count}"
    )
    if connect_source:
        print(
            "PASS mcp_editor.oauth_stage "
            f"connect_source_sha256={metadata['connect_source_sha256']} "
            f"connect_tree_sha256={metadata['connect_tree_sha256']} "
            f"locked_vendor_packages={metadata['connect_locked_vendor_packages']}"
        )
    if composition_enabled:
        print(
            "PASS mcp_editor.composition_stage "
            f"network_source_sha256={metadata['network_source_sha256']} "
            f"network_tree_sha256={metadata['network_tree_sha256']} "
            f"buddypress_source_sha256={metadata['buddypress_source_sha256']} "
            f"buddypress_tree_sha256={metadata['buddypress_tree_sha256']}"
        )


if __name__ == "__main__":
    try:
        main()
    except StageError as error:
        label = str(error)
        if not label.replace("_", "").isalnum():
            label = "validation_failed"
        print(f"BLOCKED mcp_editor.stage {label}", file=sys.stderr)
        raise SystemExit(2)
    except Exception:
        print("BLOCKED mcp_editor.stage validation_failed", file=sys.stderr)
        raise SystemExit(2) from None
