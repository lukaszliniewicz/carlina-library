#!/usr/bin/env python3
"""Exercise release metadata normalization with real ZIP and unzip consumers."""

import hashlib
import importlib.util
import os
from pathlib import Path
import stat
import struct
import subprocess
import sys
import tempfile
import unittest
from unittest.mock import patch
import zipfile


ROOT = Path(__file__).resolve().parents[1]
HELPER = ROOT / "scripts/normalize-release-archive.py"
SPEC = importlib.util.spec_from_file_location("release_archive_normalizer", HELPER)
assert SPEC is not None and SPEC.loader is not None
NORMALIZER = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(NORMALIZER)


def fingerprint(path: Path) -> tuple[str, int]:
    """Capture immutable input bytes and its complete file mode."""
    return hashlib.sha256(path.read_bytes()).hexdigest(), path.stat().st_mode


def entry(name: str, mode: int, creator: int = 3) -> zipfile.ZipInfo:
    """Build a synthetic entry without reading repository payloads."""
    result = zipfile.ZipInfo(name, (2024, 2, 4, 6, 8, 10))
    result.create_system = creator
    result.external_attr = mode << 16
    return result


class ReleaseArchivePermissionsTest(unittest.TestCase):
    """Keep each filesystem experiment inside a private disposable directory."""

    @classmethod
    def setUpClass(cls) -> None:
        cls.previous_umask = os.umask(0o077)

    @classmethod
    def tearDownClass(cls) -> None:
        os.umask(cls.previous_umask)

    def setUp(self) -> None:
        self.temporary = tempfile.TemporaryDirectory(prefix="release-permissions-")
        self.addCleanup(self.temporary.cleanup)
        self.root = Path(self.temporary.name)
        self.raw = self.root / "raw.zip"
        self.output = self.root / "normalized.zip"

    def write_archive(self, entries: list[tuple[zipfile.ZipInfo, bytes]]) -> None:
        with zipfile.ZipFile(self.raw, "w") as archive:
            archive.comment = b"archive comment\x00\xff"
            for metadata, payload in entries:
                archive.writestr(metadata, payload)

    def ordinary_entries(self) -> list[tuple[zipfile.ZipInfo, bytes]]:
        return [
            (entry("free-library/", stat.S_IFDIR | 0o700), b""),
            (entry("free-library/payload.bin", stat.S_IFREG | 0o600), b"payload"),
        ]

    def run_normalizer(self, success: bool = True) -> subprocess.CompletedProcess[str]:
        before = fingerprint(self.raw)
        result = subprocess.run(
            [sys.executable, str(HELPER), str(self.raw), str(self.output)],
            capture_output=True,
            text=True,
            check=False,
        )
        self.assertEqual(fingerprint(self.raw), before, "Input ZIP was mutated")
        self.assertEqual(result.returncode == 0, success, result.stderr)
        if not success:
            self.assertIn("Release archive normalization failed:", result.stderr)
        return result

    def assert_canonical(self, archive: zipfile.ZipFile) -> None:
        for metadata in archive.infolist():
            directory = metadata.is_dir()
            expected = (
                ((stat.S_IFDIR | 0o755) << 16) | 0x10
                if directory
                else (stat.S_IFREG | 0o644) << 16
            )
            self.assertEqual(metadata.create_system, 3)
            self.assertEqual(metadata.external_attr, expected, metadata.filename)

    def test_private_and_unusual_source_modes_extract_canonically(self) -> None:
        source = self.root / "source"
        package = source / "free-library"
        nested = package / "nested"
        nested.mkdir(parents=True, mode=0o700)
        private_file = package / "private.bin"
        unusual_file = nested / "unusual.bin"
        private_file.write_bytes(b"private synthetic bytes\x00")
        unusual_file.write_bytes(b"unusual synthetic bytes\xff")
        unusual_file.chmod(0o6751)
        nested.chmod(0o1750)
        source_paths = [source, package, nested, private_file, unusual_file]
        before = {
            path: (
                path.stat().st_mode,
                fingerprint(path)[0] if path.is_file() else None,
            )
            for path in source_paths
        }
        subprocess.run(
            ["zip", "-q", "-r", str(self.raw), "free-library"],
            cwd=source,
            env={key: value for key, value in os.environ.items() if key != "ZIPOPT"},
            check=True,
            capture_output=True,
        )
        self.run_normalizer()
        self.assertEqual(stat.S_IMODE(self.output.stat().st_mode), 0o600)
        with zipfile.ZipFile(self.output) as archive:
            self.assert_canonical(archive)
            self.assertIn("free-library/", archive.namelist())
            self.assertIn("free-library/nested/", archive.namelist())
        extracted = self.root / "extracted"
        extracted.mkdir()
        subprocess.run(
            ["unzip", "-q", str(self.output), "-d", str(extracted)],
            check=True,
            capture_output=True,
        )
        for path in [package, nested, private_file, unusual_file]:
            actual = extracted / path.relative_to(source)
            self.assertEqual(
                stat.S_IMODE(actual.stat().st_mode), 0o755 if path.is_dir() else 0o644
            )
            if path.is_file():
                self.assertEqual(actual.read_bytes(), path.read_bytes())
        self.assertEqual(
            before,
            {
                path: (
                    path.stat().st_mode,
                    fingerprint(path)[0] if path.is_file() else None,
                )
                for path in source_paths
            },
        )

    def test_preserves_payload_metadata_and_non_unix_name_semantics(self) -> None:
        entries = self.ordinary_entries()
        entries.append((entry("free-library/dos/", 0, creator=0), b""))
        compressed = entry("free-library/dos/compressed.bin", 0, creator=0)
        compressed.compress_type = zipfile.ZIP_DEFLATED
        compressed.comment = b"entry comment\x00\xfe"
        compressed.extra = struct.pack("<HH", 0x7875, 3) + b"\x01\x00\x00"
        entries.append((compressed, bytes(range(256)) * 8193))
        self.write_archive(entries)
        self.run_normalizer()
        with (
            zipfile.ZipFile(self.raw) as raw,
            zipfile.ZipFile(self.output) as normalized,
        ):
            self.assert_canonical(normalized)
            self.assertEqual(normalized.comment, raw.comment)
            self.assertEqual(normalized.namelist(), raw.namelist())
            for original, actual in zip(
                raw.infolist(), normalized.infolist(), strict=True
            ):
                self.assertEqual(actual.compress_type, original.compress_type)
                self.assertEqual(actual.date_time, original.date_time)
                self.assertEqual(actual.comment, original.comment)
                self.assertEqual(actual.extra, b"")
                self.assertEqual(normalized.read(actual), raw.read(original))

    def test_zip64_fields_are_generated_after_source_extras_are_dropped(self) -> None:
        entries = self.ordinary_entries()
        entries[1] = (entries[1][0], b"x" * 128)
        self.write_archive(entries)
        before = fingerprint(self.raw)
        with patch.object(zipfile, "ZIP64_LIMIT", 64):
            NORMALIZER.normalize_archive(self.raw, self.output)
        self.assertEqual(fingerprint(self.raw), before)
        with zipfile.ZipFile(self.output) as archive:
            self.assert_canonical(archive)
            metadata = archive.getinfo("free-library/payload.bin")
            self.assertEqual(metadata.extra[:2], b"\x01\x00")
            self.assertEqual(archive.read(metadata), b"x" * 128)
        subprocess.run(
            ["unzip", "-tqq", str(self.output)], check=True, capture_output=True
        )

    def test_rejects_unix_special_types_and_type_name_mismatches(self) -> None:
        for mode, name in [
            (stat.S_IFLNK | 0o777, "free-library/link"),
            (stat.S_IFIFO | 0o600, "free-library/fifo"),
            (stat.S_IFCHR | 0o600, "free-library/device"),
            (stat.S_IFBLK | 0o600, "free-library/block"),
            (stat.S_IFSOCK | 0o600, "free-library/socket"),
            (stat.S_IFREG | 0o644, "free-library/file/"),
            (stat.S_IFDIR | 0o755, "free-library/directory"),
            (0o600, "free-library/untyped"),
        ]:
            with self.subTest(mode=mode, name=name):
                self.write_archive(
                    self.ordinary_entries() + [(entry(name, mode), b"x")]
                )
                self.run_normalizer(success=False)
                self.assertFalse(self.output.exists())

    def test_rejects_missing_explicit_root_and_parent(self) -> None:
        for entries in [
            self.ordinary_entries()[1:],
            self.ordinary_entries()
            + [(entry("free-library/missing/child", stat.S_IFREG | 0o644), b"x")],
        ]:
            with self.subTest(names=[metadata.filename for metadata, _ in entries]):
                self.write_archive(entries)
                self.run_normalizer(success=False)
                self.assertFalse(self.output.exists())

    def test_corrupt_payload_and_unsupported_compression_remove_owned_output(
        self,
    ) -> None:
        for unsupported in [False, True]:
            with self.subTest(unsupported=unsupported):
                self.write_archive(self.ordinary_entries())
                data = bytearray(self.raw.read_bytes())
                with zipfile.ZipFile(self.raw) as archive:
                    offset = archive.getinfo("free-library/payload.bin").header_offset
                if unsupported:
                    struct.pack_into("<H", data, offset + 8, 99)
                    central = data.index(b"PK\x01\x02", data.index(b"PK\x01\x02") + 4)
                    struct.pack_into("<H", data, central + 10, 99)
                else:
                    name_length, extra_length = struct.unpack_from(
                        "<HH", data, offset + 26
                    )
                    data[offset + 30 + name_length + extra_length] ^= 0xFF
                self.raw.write_bytes(data)
                self.run_normalizer(success=False)
                self.assertFalse(self.output.exists())

    def test_existing_and_symlink_outputs_are_never_overwritten(self) -> None:
        self.write_archive(self.ordinary_entries())
        self.output.write_bytes(b"existing output")
        before = fingerprint(self.output)
        self.run_normalizer(success=False)
        self.assertEqual(fingerprint(self.output), before)
        self.output.unlink()
        target = self.root / "target"
        target.write_bytes(b"symlink target")
        target_before = fingerprint(target)
        self.output.symlink_to(target)
        self.run_normalizer(success=False)
        self.assertTrue(self.output.is_symlink())
        self.assertEqual(fingerprint(target), target_before)
        self.output.unlink()
        self.output.symlink_to(self.root / "absent-target")
        self.run_normalizer(success=False)
        self.assertTrue(self.output.is_symlink())
        self.assertFalse((self.root / "absent-target").exists())
        self.output.unlink()
        self.output = self.raw
        self.run_normalizer(success=False)

    def test_symlink_and_nonregular_inputs_are_refused(self) -> None:
        self.write_archive(self.ordinary_entries())
        original = self.raw
        before = fingerprint(original)
        for kind in ["symlink", "directory", "fifo"]:
            with self.subTest(kind=kind):
                input_path = self.root / kind
                if kind == "symlink":
                    input_path.symlink_to(original)
                elif kind == "directory":
                    input_path.mkdir()
                else:
                    os.mkfifo(input_path)
                result = subprocess.run(
                    [sys.executable, str(HELPER), str(input_path), str(self.output)],
                    capture_output=True,
                    text=True,
                    check=False,
                    timeout=5,
                )
                self.assertNotEqual(result.returncode, 0)
                self.assertIn("Release archive normalization failed:", result.stderr)
                self.assertFalse(self.output.exists())
                self.assertEqual(fingerprint(original), before)


if __name__ == "__main__":
    unittest.main()
