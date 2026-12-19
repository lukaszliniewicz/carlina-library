#!/usr/bin/env python3
"""Stream a release ZIP into canonical Unix file and directory metadata."""

import argparse
from contextlib import contextmanager
import os
from pathlib import Path
import shutil
import stat
import sys
import zipfile
from collections.abc import Iterator


def canonical_attributes(is_directory: bool) -> int:
    """Return the complete external attributes permitted in release archives."""
    if is_directory:
        return ((stat.S_IFDIR | 0o755) << 16) | 0x10
    return (stat.S_IFREG | 0o644) << 16


def validate_input_type(entry: zipfile.ZipInfo) -> None:
    """Reject Unix special files and type/name disagreements before rewriting."""
    if entry.create_system != 3:
        return
    expected_type = stat.S_IFDIR if entry.is_dir() else stat.S_IFREG
    if stat.S_IFMT(entry.external_attr >> 16) != expected_type:
        raise ValueError(
            f"Unsupported Unix entry type or directory name: {entry.filename!r}"
        )


def verify_archive(path: Path) -> None:
    """Verify final metadata and explicit parents without duplicating path policy."""
    with zipfile.ZipFile(path) as archive:
        entries = archive.infolist()
        directories = {entry.filename for entry in entries if entry.is_dir()}
        if "free-library/" not in directories:
            raise ValueError(
                "Release archive is missing explicit free-library/ directory"
            )
        for entry in entries:
            if entry.create_system != 3 or entry.external_attr != canonical_attributes(
                entry.is_dir()
            ):
                raise ValueError(f"Noncanonical release metadata: {entry.filename!r}")
            components = entry.filename.rstrip("/").split("/")
            for index in range(1, len(components)):
                parent = "/".join(components[:index]) + "/"
                if parent not in directories:
                    raise ValueError(f"Missing explicit parent directory: {parent!r}")


@contextmanager
def open_descriptor(path: Path, flags: int) -> Iterator[int]:
    """Close the descriptor even if wrapping it in a binary stream fails."""
    descriptor = os.open(path, flags, 0o600)
    try:
        yield descriptor
    finally:
        os.close(descriptor)


def normalize_archive(input_path: Path, output_path: Path) -> None:
    """Create an exclusive private candidate, removing only our output on failure."""
    # O_NOFOLLOW and O_NONBLOCK are POSIX-only; elsewhere the regular-file
    # check below still rejects anything that is not an ordinary file.
    input_flags = (
        os.O_RDONLY
        | getattr(os, "O_NOFOLLOW", 0)
        | getattr(os, "O_NONBLOCK", 0)
    )
    with (
        open_descriptor(input_path, input_flags) as input_fd,
        os.fdopen(input_fd, "rb", closefd=False) as source,
    ):
        if not stat.S_ISREG(os.fstat(source.fileno()).st_mode):
            raise ValueError("Input archive must be a regular file")
        with zipfile.ZipFile(source) as raw:
            for entry in raw.infolist():
                validate_input_type(entry)
            created: os.stat_result | None = None
            try:
                with open_descriptor(
                    output_path, os.O_RDWR | os.O_CREAT | os.O_EXCL
                ) as output_fd:
                    created = os.fstat(output_fd)
                    if hasattr(os, "fchmod"):
                        os.fchmod(output_fd, 0o600)
                    with (
                        os.fdopen(output_fd, "w+b", closefd=False) as destination,
                        zipfile.ZipFile(
                            destination, "w", allowZip64=True
                        ) as normalized,
                    ):
                        normalized.comment = raw.comment
                        for entry in raw.infolist():
                            canonical = zipfile.ZipInfo(entry.filename, entry.date_time)
                            canonical.create_system = 3
                            canonical.external_attr = canonical_attributes(
                                entry.is_dir()
                            )
                            canonical.compress_type = entry.compress_type
                            canonical.comment = entry.comment
                            canonical.file_size = entry.file_size
                            with (
                                raw.open(entry) as member,
                                normalized.open(
                                    canonical,
                                    "w",
                                    force_zip64=entry.file_size >= zipfile.ZIP64_LIMIT,
                                ) as target,
                            ):
                                shutil.copyfileobj(member, target, length=1024 * 1024)
                verify_archive(output_path)
            except BaseException:
                # Do not remove a different file if the path was replaced externally.
                if created is not None:
                    try:
                        current = output_path.lstat()
                        if (current.st_dev, current.st_ino) == (
                            created.st_dev,
                            created.st_ino,
                        ):
                            output_path.unlink()
                    except FileNotFoundError:
                        pass
                raise


def main() -> int:
    """Normalize the two positional archive paths, reporting finite CLI failure."""
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("input", type=Path)
    parser.add_argument("output", type=Path)
    args = parser.parse_args()
    try:
        normalize_archive(args.input, args.output)
    except (OSError, ValueError, RuntimeError, zipfile.BadZipFile) as error:
        print(f"Release archive normalization failed: {error}", file=sys.stderr)
        return 1
    return 0


if __name__ == "__main__":
    sys.exit(main())
