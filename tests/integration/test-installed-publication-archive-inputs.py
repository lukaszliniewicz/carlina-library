#!/usr/bin/env python3
"""Bounded archive-input tests for the installed publication control freezer."""

import hashlib
import importlib.util
import io
import json
import subprocess
import tempfile
import unittest
import warnings
import zipfile
from pathlib import Path


HELPER_PATH = Path(__file__).with_name("prepare-installed-publication-control.py")
SPEC = importlib.util.spec_from_file_location("publication_freezer", HELPER_PATH)
if SPEC is None or SPEC.loader is None:
    raise RuntimeError("Could not load installed publication freezer")
freezer = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(freezer)


def composer_metadata(reference_suffix: str = "original") -> tuple[bytes, bytes]:
    package = {
        "name": "fixture/archive-package",
        "version": "1.0.0",
        "source": {"reference": f"source-{reference_suffix}"},
        "dist": {"reference": f"dist-{reference_suffix}"},
    }
    lock = (
        json.dumps({"packages": [package]}, sort_keys=True, indent=2).encode() + b"\n"
    )
    installed = (
        json.dumps({"packages": [package]}, sort_keys=True, indent=2).encode() + b"\n"
    )
    return lock, installed


def package_files(
    plugin: str, reference_suffix: str = "original", version: str | None = None
) -> dict[str, bytes]:
    lock, installed = composer_metadata(reference_suffix)
    if version is None:
        version = "1.7.96" if plugin == "library" else "1.1.650"
    if plugin == "library":
        return {
            "free-library/free-library.php": f"<?php\n/**\n * Version: {version}\n */\n".encode(),
            "free-library/composer.lock": lock,
            "free-library/vendor/autoload.php": b"<?php // fixture autoloader\n",
            "free-library/vendor/composer/installed.json": installed,
            "free-library/includes/fixture.php": b"<?php // committed fixture\n",
        }
    return {
        "iarf-network.php": f"<?php\n/**\n * Version: {version}\n */\n".encode(),
        "vendor/autoload.php": b"<?php // fixture autoloader\n",
        "vendor/composer/installed.json": installed,
        "inc/fixture.php": b"<?php // committed fixture\n",
        "config/fixture.json": b"{}\n",
        "frontend/dist/.vite/manifest.json": b"{}\n",
        "frontend/dist/sw.js": b"/* fixture */\n",
    }


def synthetic_repo(
    root: Path, plugin: str, files: dict[str, bytes], repo_name: str | None = None
) -> tuple[Path, str]:
    repo = root / (repo_name or f"{plugin}-source")
    repo.mkdir()
    prefix = (
        "free-library" if plugin == "library" else "wp-content/plugins/iarf-network"
    )
    for name, contents in files.items():
        if plugin == "library":
            path = repo / prefix / name.removeprefix("free-library/")
        else:
            path = repo / prefix / name
        path.parent.mkdir(parents=True, exist_ok=True)
        path.write_bytes(contents)
    if plugin == "network":
        lock, _ = composer_metadata()
        lock_path = repo / prefix / "composer.lock"
        lock_path.parent.mkdir(parents=True, exist_ok=True)
        lock_path.write_bytes(lock)
    subprocess.run(["git", "-C", str(repo), "init", "--quiet"], check=True)
    subprocess.run(
        ["git", "-C", str(repo), "config", "user.name", "Archive Fixture"], check=True
    )
    subprocess.run(
        [
            "git",
            "-C",
            str(repo),
            "config",
            "user.email",
            "archive-fixture@example.invalid",
        ],
        check=True,
    )
    subprocess.run(["git", "-C", str(repo), "add", "--all"], check=True)
    subprocess.run(
        ["git", "-C", str(repo), "commit", "--quiet", "--no-gpg-sign", "-m", "fixture"],
        check=True,
    )
    commit = subprocess.check_output(
        ["git", "-C", str(repo), "rev-parse", "HEAD"], text=True
    ).strip()
    return repo, commit


def archive_bytes(
    files: dict[str, bytes], extra: list[tuple[str, bytes]] | None = None
) -> bytes:
    output = io.BytesIO()
    with warnings.catch_warnings():
        warnings.simplefilter("ignore", UserWarning)
        with zipfile.ZipFile(output, "w", zipfile.ZIP_DEFLATED) as archive:
            for name, contents in files.items():
                archive.writestr(name, contents)
            for name, contents in extra or []:
                archive.writestr(
                    name,
                    contents,
                    compress_type=zipfile.ZIP_STORED
                    if name.endswith("/")
                    else zipfile.ZIP_DEFLATED,
                )
    return output.getvalue()


def fixture_for(
    root: Path,
    plugin: str,
    extra: list[tuple[str, bytes]] | None = None,
    reference_suffix: str = "original",
    repo_name: str | None = None,
    version: str | None = None,
) -> tuple[Path, str, bytes]:
    files = package_files(plugin, reference_suffix, version)
    repo, commit = synthetic_repo(root, plugin, files, repo_name)
    return repo, commit, archive_bytes(files, extra)


class ArchiveInputTests(unittest.TestCase):
    def setUp(self) -> None:
        self.temporary = tempfile.TemporaryDirectory(
            prefix="installed-publication-archive-"
        )
        self.root = Path(self.temporary.name)
        self.root.chmod(0o700)

    def tearDown(self) -> None:
        self.temporary.cleanup()

    def test_optional_argument_set_is_all_or_none_and_hashes_are_literal(self) -> None:
        self.assertFalse(freezer.archive_mode(None, None, None, None))
        with self.assertRaisesRegex(ValueError, "both_zip_checksum_pairs"):
            freezer.archive_mode("library.zip", "0" * 64, None, None)
        with self.assertRaisesRegex(ValueError, "must_not_be_empty"):
            freezer.archive_mode("", "0" * 64, "network.zip", "0" * 64)
        with self.assertRaisesRegex(ValueError, "lowercase_sha256"):
            freezer.archive_mode("library.zip", "A" * 64, "network.zip", "0" * 64)

    def test_good_library_prefix_and_network_rootless_layout_freeze_exactly(
        self,
    ) -> None:
        for plugin in ("library", "network"):
            with self.subTest(plugin=plugin):
                repo, commit, contents = fixture_for(self.root, plugin, version="3.4.5")
                digest = hashlib.sha256(contents).hexdigest()
                input_path = self.root / f"{plugin}.zip"
                input_path.write_bytes(contents)
                with FreezerInput(input_path, digest) as snapshot:
                    target = self.root / f"{plugin}-frozen"
                    result = freezer.freeze_release_archive(
                        repo, commit, snapshot, plugin, target
                    )
                    self.assertEqual(result["vendor_origin"], "exact_release_archive")
                    self.assertEqual(result["plugin_version"], "3.4.5")
                    self.assertTrue(result["first_party_php_matches_source"])
                    self.assertTrue(result["production_versions_match_lock"])
                    self.assertTrue(result["production_source_references_match_lock"])
                    self.assertTrue(result["production_dist_references_match_lock"])
                    self.assertTrue(result["production_lock_matches_selected_commit"])
                    self.assertEqual(
                        result["release_composer_lock_matches_selected_commit"],
                        True if plugin == "library" else None,
                    )
                    self.assertGreater(result["first_party_php_files_checked"], 0)
                    self.assertGreater(result["files"], 0)
                    self.assertTrue((target / "vendor/autoload.php").is_file())
                    if plugin == "library":
                        self.assertTrue((target / "free-library.php").is_file())
                    else:
                        self.assertTrue(
                            (target / "frontend/dist/.vite/manifest.json").is_file()
                        )
                        self.assertTrue((target / "frontend/dist/sw.js").is_file())

    def test_network_assets_directory_and_payload_follow_the_actual_package(self) -> None:
        repo, commit, contents = fixture_for(
            self.root,
            "network",
            [("assets/", b""), ("assets/fixture.bin", b"packaged fixture bytes")],
        )
        path = self.root / "network-assets.zip"
        path.write_bytes(contents)
        with FreezerInput(path, hashlib.sha256(contents).hexdigest()) as snapshot:
            target = self.root / "network-assets-frozen"
            result = freezer.freeze_release_archive(
                repo, commit, snapshot, "network", target
            )
            self.assertTrue(result["first_party_php_matches_source"])
            self.assertEqual(
                (target / "assets/fixture.bin").read_bytes(), b"packaged fixture bytes"
            )

    def test_checksum_mismatch_and_symlink_input_are_refused(self) -> None:
        path = self.root / "input.zip"
        path.write_bytes(b"archive bytes")
        with self.assertRaisesRegex(ValueError, "checksum_mismatch"):
            freezer.checked_archive_input(path, "0" * 64)
        snapshot = freezer.checked_archive_input(
            path, hashlib.sha256(path.read_bytes()).hexdigest()
        )
        try:
            path.write_bytes(b"changed bytes")
            with self.assertRaisesRegex(ValueError, "changed_after_read"):
                freezer.verify_archive_input_unchanged(snapshot)
        finally:
            snapshot["handle"].close()
        link = self.root / "linked.zip"
        link.symlink_to(path)
        with self.assertRaisesRegex(ValueError, "symlink"):
            freezer.checked_archive_input(
                link, hashlib.sha256(path.read_bytes()).hexdigest()
            )

    def test_compressed_and_expanded_limits_are_enforced(self) -> None:
        path = self.root / "input.zip"
        path.write_bytes(b"three")
        expected = hashlib.sha256(path.read_bytes()).hexdigest()
        original_limit = freezer.MAX_COMPRESSED_ARCHIVE_BYTES
        freezer.MAX_COMPRESSED_ARCHIVE_BYTES = 2
        try:
            with self.assertRaisesRegex(ValueError, "compressed_limit"):
                freezer.checked_archive_input(path, expected)
        finally:
            freezer.MAX_COMPRESSED_ARCHIVE_BYTES = original_limit

        repo, commit, contents = fixture_for(self.root, "library")
        input_path = self.root / "library.zip"
        input_path.write_bytes(contents)
        with FreezerInput(input_path, hashlib.sha256(contents).hexdigest()) as snapshot:
            original_limit = freezer.MAX_BYTES
            freezer.MAX_BYTES = 2
            try:
                with self.assertRaisesRegex(ValueError, "expanded_limit"):
                    freezer.freeze_release_archive(
                        repo, commit, snapshot, "library", self.root / "too-large"
                    )
            finally:
                freezer.MAX_BYTES = original_limit

    def test_declared_member_size_must_match_decompressed_stream(self) -> None:
        data = archive_bytes({"payload.bin": b"abc"})
        for declared_size in (2, 4):
            with self.subTest(declared_size=declared_size):
                with zipfile.ZipFile(io.BytesIO(data)) as archive:
                    info = archive.getinfo("payload.bin")
                    info.file_size = declared_size
                    read_sizes: list[int] = []
                    original_open = archive.open

                    def open_recording(*args, **kwargs):
                        return BoundedReadRecorder(
                            original_open(*args, **kwargs), read_sizes
                        )

                    archive.open = open_recording
                    try:
                        with self.assertRaises((ValueError, zipfile.BadZipFile)):
                            freezer._read_declared_member(archive, info)
                    finally:
                        archive.open = original_open
                    self.assertTrue(read_sizes)
                    self.assertLessEqual(max(read_sizes), declared_size + 1)

    def test_traversal_duplicate_paths_and_symlink_members_are_rejected(self) -> None:
        cases = (
            (
                [("free-library/../escaped.php", b"<?php")],
                "unsafe_release_archive_path",
            ),
            (
                [
                    ("free-library/extra.php", b"one"),
                    ("free-library/extra.php", b"two"),
                ],
                "duplicate_normalized_path",
            ),
        )
        for extra, expected in cases:
            with self.subTest(expected=expected):
                repo, commit, contents = fixture_for(
                    self.root,
                    "library",
                    extra,
                    repo_name=f"library-{expected}-source",
                )
                input_path = self.root / f"{expected}.zip"
                input_path.write_bytes(contents)
                with FreezerInput(
                    input_path, hashlib.sha256(contents).hexdigest()
                ) as snapshot:
                    with self.assertRaisesRegex(ValueError, expected):
                        freezer.freeze_release_archive(
                            repo,
                            commit,
                            snapshot,
                            "library",
                            self.root / f"out-{expected}",
                        )
        files = package_files("library")
        symlink_root = self.root / "symlink-case"
        symlink_root.mkdir()
        repo, commit = synthetic_repo(symlink_root, "library", files)
        payload = io.BytesIO()
        with zipfile.ZipFile(payload, "w", zipfile.ZIP_DEFLATED) as archive:
            for name, contents in files.items():
                archive.writestr(name, contents)
            link = zipfile.ZipInfo("free-library/vendor/link.php")
            link.create_system = 3
            link.external_attr = 0o120777 << 16
            archive.writestr(link, b"vendor/autoload.php")
        contents = payload.getvalue()
        input_path = self.root / "symlink.zip"
        input_path.write_bytes(contents)
        with FreezerInput(input_path, hashlib.sha256(contents).hexdigest()) as snapshot:
            with self.assertRaisesRegex(
                ValueError, "unsupported_release_archive_member_type"
            ):
                freezer.freeze_release_archive(
                    repo, commit, snapshot, "library", self.root / "out-symlink"
                )

    def test_plugin_root_layouts_reject_unexpected_paths(self) -> None:
        cases = (
            ("library", "unexpected.php", "release_archive_library_root_mismatch"),
            ("network", "unexpected.php", "release_archive_network_root_mismatch"),
            ("network", "dist/extra.js", "release_archive_network_root_mismatch"),
            ("network", "assets", "release_archive_network_root_mismatch"),
            (
                "network",
                "frontend/extra.js",
                "release_archive_network_frontend_layout_mismatch",
            ),
        )
        for index, (plugin, name, expected) in enumerate(cases):
            with self.subTest(plugin=plugin, name=name):
                repo, commit, contents = fixture_for(
                    self.root,
                    plugin,
                    [(name, b"payload")],
                    repo_name=f"{plugin}-unexpected-path-{index}-source",
                )
                input_path = self.root / f"{plugin}-unexpected-path-{index}.zip"
                input_path.write_bytes(contents)
                with FreezerInput(
                    input_path, hashlib.sha256(contents).hexdigest()
                ) as snapshot:
                    with self.assertRaisesRegex(ValueError, expected):
                        freezer.freeze_release_archive(
                            repo,
                            commit,
                            snapshot,
                            plugin,
                            self.root / f"{plugin}-unexpected-path-{index}-output",
                        )

    def test_nested_vendor_php_is_first_party_and_must_match_source(self) -> None:
        files = package_files("network")
        files["inc/vendor/nested.php"] = b"<?php // source version\n"
        repo, commit = synthetic_repo(
            self.root, "network", files, "network-nested-vendor-source"
        )
        archive_files = dict(files)
        archive_files["inc/vendor/nested.php"] = b"<?php // archive mismatch\n"
        contents = archive_bytes(archive_files)
        input_path = self.root / "network-nested-vendor.zip"
        input_path.write_bytes(contents)
        with FreezerInput(input_path, hashlib.sha256(contents).hexdigest()) as snapshot:
            with self.assertRaisesRegex(
                ValueError, "release_archive_first_party_php_mismatch"
            ):
                freezer.freeze_release_archive(
                    repo,
                    commit,
                    snapshot,
                    "network",
                    self.root / "out-nested-vendor",
                )

    def test_composer_reference_mismatch_is_rejected(self) -> None:
        files = package_files("library", "wrong-installed-reference")
        # Keep the source lock at its committed value and alter only installed metadata.
        files["free-library/composer.lock"] = package_files("library")[
            "free-library/composer.lock"
        ]
        repo, commit = synthetic_repo(
            self.root, "library", files, "library-reference-mismatch-source"
        )
        contents = archive_bytes(files)
        input_path = self.root / "bad-reference.zip"
        input_path.write_bytes(contents)
        with FreezerInput(input_path, hashlib.sha256(contents).hexdigest()) as snapshot:
            with self.assertRaisesRegex(ValueError, "production_reference_mismatch"):
                freezer.freeze_release_archive(
                    repo,
                    commit,
                    snapshot,
                    "library",
                    self.root / "out-reference-mismatch",
                )


class FreezerInput:
    def __init__(self, path: Path, digest: str) -> None:
        self.path = path
        self.digest = digest
        self.snapshot = None

    def __enter__(self) -> dict:
        self.snapshot = freezer.checked_archive_input(self.path, self.digest)
        return self.snapshot

    def __exit__(self, *_: object) -> None:
        try:
            if self.snapshot is not None:
                freezer.verify_archive_input_unchanged(self.snapshot)
        finally:
            if self.snapshot is not None:
                self.snapshot["handle"].close()


class BoundedReadRecorder:
    def __init__(self, reader, sizes: list[int]) -> None:
        self.reader = reader
        self.sizes = sizes

    def read(self, size: int = -1) -> bytes:
        self.sizes.append(size)
        return self.reader.read(size)

    def close(self) -> None:
        self.reader.close()

    def __enter__(self):
        return self

    def __exit__(self, _exception_type, _exception, _traceback) -> None:
        self.close()


if __name__ == "__main__":
    unittest.main(verbosity=2)
