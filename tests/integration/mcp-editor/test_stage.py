import contextlib
import hashlib
import importlib.util
import io
import json
import shutil
import stat
import sys
import tempfile
import unittest
import zipfile
from pathlib import Path
from unittest import mock

STAGE_PATH = Path(__file__).with_name("stage.py")
SPEC = importlib.util.spec_from_file_location("mcp_editor_stage", STAGE_PATH)
if SPEC is None or SPEC.loader is None:
    raise RuntimeError("could not load stage.py")
stage = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(stage)

CONTROL_PATH = STAGE_PATH.parents[1] / "prepare-installed-publication-control.py"


def write_zip(path, entries, compression=zipfile.ZIP_STORED):
    with zipfile.ZipFile(path, "w", compression=compression) as archive:
        for name, contents in entries.items():
            info = zipfile.ZipInfo(name)
            info.compress_type = compression
            if name.endswith("/"):
                info.external_attr = (stat.S_IFDIR | 0o755) << 16
            else:
                info.external_attr = (stat.S_IFREG | 0o644) << 16
            archive.writestr(info, contents)
    return path


def library_entries():
    lock = {"packages": [{"name": "example/library", "version": "1.0.0"}]}
    installed = [{"name": "example/library", "version": "1.0.0"}]
    return {
        "free-library/free-library.php": b"<?php // fixture\n",
        "free-library/composer.lock": json.dumps(lock).encode(),
        "free-library/vendor/autoload.php": b"<?php // autoload fixture\n",
        "free-library/vendor/composer/installed.json": json.dumps(installed).encode(),
    }


def connect_entries():
    lock = {"packages": [{"name": "example/connect", "version": "2.0.0"}]}
    installed = [{"name": "example/connect", "version": "2.0.0"}]
    return {
        "wp-mcp-connect/wp-mcp-connect.php": b"<?php // fixture\n",
        "wp-mcp-connect/src/bootstrap.php": b"<?php // source fixture\n",
        "wp-mcp-connect/composer.lock": json.dumps(lock).encode(),
        "wp-mcp-connect/vendor/autoload.php": b"<?php // autoload fixture\n",
        "wp-mcp-connect/vendor/composer/installed.json": json.dumps(installed).encode(),
    }


def network_entries():
    return {
        "iarf-network.php": b"<?php // plugin header fixture\n",
        "inc/": b"",
        "inc/class-mcp-server.php": b"<?php // MCP fixture\n",
        "config/": b"",
        "config/route-policy-inventory.json": b'{"routes":[]}\n',
        "frontend/": b"",
        "frontend/dist/": b"",
        "vendor/": b"",
        "assets/opaque.bin": b"\x00opaque asset bytes\xff",
    }


class StageTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.root = Path(self.temp.name)

    def tearDown(self):
        self.temp.cleanup()

    def zip_path(self, name, entries, compression=zipfile.ZIP_STORED):
        return write_zip(self.root / name, entries, compression)

    def test_valid_library_and_connect_package_inventory(self):
        library_zip = self.zip_path("library.zip", library_entries())
        connect_zip = self.zip_path("connect.zip", connect_entries())
        library_root = stage.extract_verified_archive(
            library_zip, self.root / "library", "free-library"
        )
        connect_root = stage.extract_verified_archive(
            connect_zip, self.root / "connect", "wp-mcp-connect"
        )

        self.assertEqual(stage.package_inventory(library_root), 1)
        self.assertEqual(stage.connect_package_inventory(connect_root), 1)
        self.assertEqual(
            (library_root / "free-library.php").read_bytes(), b"<?php // fixture\n"
        )
        self.assertEqual(
            (connect_root / "src" / "bootstrap.php").read_bytes(),
            b"<?php // source fixture\n",
        )

    def test_composition_inputs_are_optional_all_or_none_and_require_connect(self):
        self.assertFalse(stage.validate_optional_composition("", "", "", ""))
        with self.assertRaisesRegex(stage.StageError, "composition_inputs_all_or_none"):
            stage.validate_optional_composition("connect.zip", "network.zip", "", "")
        with self.assertRaisesRegex(stage.StageError, "composition_requires_connect"):
            stage.validate_optional_composition(
                "", "network.zip", "a" * 64, "buddypress.zip"
            )
        self.assertTrue(
            stage.validate_optional_composition(
                "connect.zip", "network.zip", "A" * 64, "buddypress.zip"
            )
        )

    def test_valid_rootless_network_and_prefixed_buddypress_use_direct_test_digest(
        self,
    ):
        network_zip = self.zip_path("network.zip", network_entries())
        network_digest = hashlib.sha256(network_zip.read_bytes()).hexdigest()
        copied_network = self.root / "network-source.zip"
        stage.copy_verified_zip(network_zip, network_digest, copied_network)
        network_root = stage.extract_network_archive(
            copied_network, self.root / "network", CONTROL_PATH
        )
        self.assertTrue((network_root / "inc" / "class-mcp-server.php").is_file())
        self.assertTrue(
            (network_root / "config" / "route-policy-inventory.json").is_file()
        )
        self.assertEqual(
            (network_root / "assets" / "opaque.bin").read_bytes(),
            b"\x00opaque asset bytes\xff",
        )

        buddypress_zip = self.zip_path(
            "buddypress.zip",
            {"buddypress/bp-loader.php": b"<?php // BuddyPress fixture\n"},
        )
        local_test_digest = hashlib.sha256(buddypress_zip.read_bytes()).hexdigest()
        copied_buddypress = self.root / "buddypress-source.zip"
        stage.copy_verified_zip(buddypress_zip, local_test_digest, copied_buddypress)
        stage.validate_buddypress_archive(copied_buddypress, CONTROL_PATH)
        buddypress_root = stage.extract_verified_archive(
            copied_buddypress, self.root / "buddypress", "buddypress"
        )
        self.assertTrue((buddypress_root / "bp-loader.php").is_file())
        self.assertNotEqual(local_test_digest, stage.BUDDYPRESS_SHA256)

    def test_wrong_digest_and_symlink_input_are_rejected(self):
        archive = self.zip_path("library.zip", library_entries())
        with self.assertRaisesRegex(stage.StageError, "archive_digest_mismatch"):
            stage.copy_verified_zip(archive, "0" * 64, self.root / "wrong-copy.zip")

        symlink = self.root / "library-link.zip"
        symlink.symlink_to(archive)
        with self.assertRaisesRegex(stage.StageError, "archive_file"):
            stage.copy_verified_zip(
                symlink,
                hashlib.sha256(archive.read_bytes()).hexdigest(),
                self.root / "link-copy.zip",
            )

    def test_traversal_special_collision_and_file_directory_conflict_are_rejected(self):
        traversal = self.zip_path("traversal.zip", {"free-library/../escape": b"x"})
        with self.assertRaisesRegex(stage.StageError, "archive_path"):
            stage.extract_verified_archive(
                traversal, self.root / "traversal", "free-library"
            )

        special = self.root / "special.zip"
        with zipfile.ZipFile(special, "w") as archive:
            info = zipfile.ZipInfo("free-library/link")
            info.external_attr = (stat.S_IFLNK | 0o777) << 16
            archive.writestr(info, b"target")
        with self.assertRaisesRegex(stage.StageError, "archive_special_file"):
            stage.extract_verified_archive(
                special, self.root / "special", "free-library"
            )

        collision = self.zip_path(
            "collision.zip",
            {"free-library/Name": b"a", "free-library/name": b"b"},
        )
        with self.assertRaisesRegex(stage.StageError, "archive_duplicate_or_collision"):
            stage.extract_verified_archive(
                collision, self.root / "collision", "free-library"
            )

        parent_conflict = self.zip_path(
            "parent-conflict.zip",
            {"free-library/file": b"a", "free-library/file/child": b"b"},
        )
        with self.assertRaisesRegex(
            stage.StageError, "archive_file_directory_collision"
        ):
            stage.extract_verified_archive(
                parent_conflict, self.root / "parent-conflict", "free-library"
            )

    def test_corrupt_crc_and_unsupported_compression_are_rejected(self):
        archive = self.zip_path("crc.zip", {"free-library/file": b"original bytes"})
        raw = bytearray(archive.read_bytes())
        filename_length = int.from_bytes(raw[26:28], "little")
        extra_length = int.from_bytes(raw[28:30], "little")
        raw[30 + filename_length + extra_length] ^= 0x01
        archive.write_bytes(raw)
        with self.assertRaisesRegex(stage.StageError, "archive_invalid"):
            stage.extract_verified_archive(archive, self.root / "crc", "free-library")

        compressed = self.zip_path(
            "bzip.zip",
            {"free-library/file": b"unsupported compression"},
            zipfile.ZIP_BZIP2,
        )
        with self.assertRaisesRegex(stage.StageError, "archive_encoding"):
            stage.extract_verified_archive(
                compressed, self.root / "bzip", "free-library"
            )

    def test_entry_expansion_environment_and_required_file_bounds_are_enforced(self):
        empty = self.zip_path("empty.zip", {})
        with self.assertRaisesRegex(stage.StageError, "archive_entries"):
            stage.extract_verified_archive(empty, self.root / "empty", "free-library")

        bounded = self.zip_path(
            "bounded.zip",
            {"free-library/a": b"a", "free-library/b": b"b"},
        )
        with mock.patch.object(stage, "MAX_ENTRIES", 1):
            with self.assertRaisesRegex(stage.StageError, "archive_entries"):
                stage.extract_verified_archive(
                    bounded, self.root / "bounded", "free-library"
                )
        with mock.patch.object(stage, "MAX_EXTRACTED_BYTES", 1):
            with self.assertRaisesRegex(stage.StageError, "archive_expansion"):
                stage.extract_verified_archive(
                    bounded, self.root / "expanded", "free-library"
                )
        with mock.patch.object(stage, "MAX_ZIP_BYTES", 1):
            with self.assertRaisesRegex(stage.StageError, "archive_file"):
                stage.copy_verified_zip(
                    bounded,
                    hashlib.sha256(bounded.read_bytes()).hexdigest(),
                    self.root / "compressed-limit.zip",
                )

        incomplete_network = self.zip_path(
            "incomplete-network.zip",
            {
                "iarf-network.php": b"header",
                "inc/": b"",
                "config/": b"",
                "frontend/": b"",
                "frontend/dist/": b"",
                "vendor/": b"",
                "assets/.env.secret": b"private",
            },
        )
        with self.assertRaisesRegex(stage.StageError, "network_archive_layout"):
            stage.extract_network_archive(
                incomplete_network, self.root / "bad-network", CONTROL_PATH
            )

        missing_required = self.zip_path(
            "missing-network.zip",
            {
                "iarf-network.php": b"header",
                "inc/": b"",
                "config/": b"",
                "frontend/": b"",
                "frontend/dist/": b"",
                "vendor/": b"",
            },
        )
        with self.assertRaisesRegex(stage.StageError, "network_required_files"):
            stage.extract_network_archive(
                missing_required, self.root / "missing-network", CONTROL_PATH
            )

    def test_buddypress_pin_cannot_be_overridden_by_environment_style_input(self):
        self.assertEqual(
            stage.BUDDYPRESS_SHA256,
            "36c0cd4bb1fc36b35f04453e4ff1d4ccd3c85371789895ff37057108bfd5cca3",
        )
        archive = self.zip_path(
            "buddypress.zip",
            {"buddypress/bp-loader.php": b"<?php // BuddyPress fixture\n"},
        )
        digest = hashlib.sha256(archive.read_bytes()).hexdigest()
        with self.assertRaisesRegex(stage.StageError, "archive_digest_mismatch"):
            stage.copy_verified_zip(
                archive, stage.BUDDYPRESS_SHA256, self.root / "pinned-copy.zip"
            )
        self.assertEqual(digest, hashlib.sha256(archive.read_bytes()).hexdigest())

    def test_main_snapshots_every_archive_before_parsing_any_archive(self):
        fixture_source = self.root / "fixture-source"
        fixture_source.mkdir()
        actual_fixture = STAGE_PATH.parent
        for filename in (
            stage.FIXTURE_FILES
            + stage.OAUTH_FIXTURE_FILES
            + stage.COMPOSITION_FIXTURE_FILES
        ):
            if filename == stage.NETWORK_ARCHIVE_CONTROL:
                shutil.copyfile(CONTROL_PATH, fixture_source.parent / filename)
                continue
            source = actual_fixture / filename
            if source.is_file():
                shutil.copyfile(source, fixture_source / filename)
            else:
                (fixture_source / filename).write_bytes(b"fixture")
        for filename in stage.COMPOSITION_PHP_FIXTURES:
            (fixture_source / filename).write_bytes(b"<?php // parent-owned fixture\n")

        library_zip = self.zip_path("main-library.zip", library_entries())
        connect_zip = self.zip_path("main-connect.zip", connect_entries())
        network_zip = self.zip_path("main-network.zip", network_entries())
        buddypress_zip = self.zip_path(
            "main-buddypress.zip",
            {"buddypress/bp-loader.php": b"<?php // BuddyPress fixture\n"},
        )
        output_root = self.root / "stage-output"
        output_root.mkdir()
        digests = [
            hashlib.sha256(path.read_bytes()).hexdigest()
            for path in (library_zip, connect_zip, network_zip)
        ]
        events = []
        original_copy = stage.copy_verified_zip
        original_extract = stage.extract_verified_archive
        original_network_extract = stage.extract_network_archive

        def record_copy(*args, **kwargs):
            events.append("snapshot")
            if Path(args[0]) == buddypress_zip:
                args = (
                    args[0],
                    hashlib.sha256(buddypress_zip.read_bytes()).hexdigest(),
                    *args[2:],
                )
            return original_copy(*args, **kwargs)

        def record_extract(*args, **kwargs):
            events.append("parse")
            return original_extract(*args, **kwargs)

        def record_network_extract(*args, **kwargs):
            events.append("parse")
            return original_network_extract(*args, **kwargs)

        argv = [
            str(STAGE_PATH),
            str(library_zip),
            hashlib.sha256(library_zip.read_bytes()).hexdigest(),
            str(fixture_source),
            str(output_root),
            str(connect_zip),
            hashlib.sha256(connect_zip.read_bytes()).hexdigest(),
            str(network_zip),
            digests[2],
            str(buddypress_zip),
        ]
        with (
            mock.patch.object(stage, "copy_verified_zip", side_effect=record_copy),
            mock.patch.object(
                stage, "extract_verified_archive", side_effect=record_extract
            ),
            mock.patch.object(
                stage, "extract_network_archive", side_effect=record_network_extract
            ),
            mock.patch.object(sys, "argv", argv),
            contextlib.redirect_stdout(io.StringIO()),
        ):
            stage.main()

        self.assertEqual(events[:4], ["snapshot"] * 4)
        self.assertIn("parse", events[4:])


if __name__ == "__main__":
    unittest.main()
