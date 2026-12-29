#!/usr/bin/env python3
"""Build the small invented EPUB and turn it into the Kindle test books.

Requires calibre's ``ebook-convert``. The books contain only invented text and
images drawn by this script; no real people or existing works are involved.
"""

from __future__ import annotations

import os
import struct
import subprocess
import tempfile
import zipfile
import zlib
from pathlib import Path

HERE = Path(__file__).resolve().parent

TITLE = "The Lantern of Quiet Harbour"
AUTHOR = "Mara Fenwick"
LANGUAGE = "en"

SPECIAL_TEXT = "Polish letters: ąęłóśż ĄĘŁÓŚŻ. 日本語の文章。 Emoji: 😊📚"
TARGET_TEXT = (
    "This is the amber paragraph in chapter three. "
    "Its anchor is the place chapter one points to."
)


def png_chunk(kind: bytes, data: bytes) -> bytes:
    checksum = zlib.crc32(kind + data) & 0xFFFFFFFF
    return struct.pack(">I", len(data)) + kind + data + struct.pack(">I", checksum)


def make_png(width: int, height: int, pixels: list[tuple[int, int, int, int]]) -> bytes:
    raw = bytearray()
    for y in range(height):
        raw.append(0)
        for x in range(width):
            raw.extend(pixels[y * width + x])
    header = struct.pack(">IIBBBBB", width, height, 8, 6, 0, 0, 0)
    return (
        b"\x89PNG\r\n\x1a\n"
        + png_chunk(b"IHDR", header)
        + png_chunk(b"IDAT", zlib.compress(bytes(raw), 9))
        + png_chunk(b"IEND", b"")
    )


def make_picture_png() -> bytes:
    colours = [
        (236, 196, 92, 255),
        (236, 196, 92, 255),
        (74, 111, 165, 255),
        (74, 111, 165, 255),
        (236, 196, 92, 255),
        (236, 196, 92, 255),
        (74, 111, 165, 255),
        (74, 111, 165, 255),
    ]
    return make_png(2, 2, colours)


def make_cover_png() -> bytes:
    colours = [(45, 78, 110, 255)] * 16
    colours[5] = (245, 214, 106, 255)
    colours[6] = (245, 214, 106, 255)
    colours[9] = (245, 214, 106, 255)
    colours[10] = (245, 214, 106, 255)
    return make_png(4, 4, colours)


def xhtml(title: str, body: str) -> str:
    return f"""<?xml version="1.0" encoding="utf-8"?>
<!DOCTYPE html>
<html xmlns="http://www.w3.org/1999/xhtml" xmlns:epub="http://www.idpf.org/2007/ops" xml:lang="{LANGUAGE}" lang="{LANGUAGE}">
<head>
<meta charset="utf-8"/>
<title>{title}</title>
<link rel="stylesheet" type="text/css" href="../styles/book.css"/>
</head>
<body>
{body}
</body>
</html>
"""


CHAPTER_1 = xhtml(
    "Chapter One: The Lamplighter",
    """<section id="chapter-one">
<h1 id="ch1">Chapter One: The Lamplighter</h1>
<p id="opening">Every evening the lamplighter walked the stone quay with a small ladder and a pocket of matches.</p>
<p id="jump">You can read the <a href="ch3.xhtml#amber-paragraph">amber paragraph in chapter three</a> whenever you like.</p>
<p>She carried a brass compass that pointed not north but toward the nearest kettle of tea.<sup><a id="ref-fn1" href="#fn1" epub:type="noteref">1</a></sup></p>
<aside id="fn1" epub:type="footnote"><p>Footnote: The brass compass always swung toward warm tea and quiet company. <a href="#ref-fn1">Return to the text.</a></p></aside>
<p id="letters">""" + SPECIAL_TEXT + """</p>
</section>
""",
)

CHAPTER_2 = xhtml(
    "Chapter Two: A Map of Small Things",
    """<section id="chapter-two">
<h1 id="ch2">Chapter Two: A Map of Small Things</h1>
<p id="map">The map showed a harbour drawn with three blue lines and one very determined yellow lantern.</p>
<h2 id="sub-two">A Note on Paper Boats</h2>
<p id="boats">Paper boats were folded from old tide tables and launched in the gutter after rain.</p>
<figure id="picture">
<img src="../images/picture.png" alt="A tiny geometric lantern in yellow and blue"/>
<figcaption>A tiny lantern drawn for the harbour map.</figcaption>
</figure>
</section>
""",
)

CHAPTER_3 = xhtml(
    "Chapter Three: The Amber Paragraph",
    """<section id="chapter-three">
<h1 id="ch3">Chapter Three: The Amber Paragraph</h1>
<p id="amber-paragraph">""" + TARGET_TEXT + """ <a id="back-to-one" href="ch1.xhtml#jump">Return to chapter one.</a></p>
<p id="closing">At dawn the lamps went out one by one, and the harbour kept their warm colour in the water.</p>
</section>
""",
)

NAV = f"""<?xml version="1.0" encoding="utf-8"?>
<!DOCTYPE html>
<html xmlns="http://www.w3.org/1999/xhtml" xmlns:epub="http://www.idpf.org/2007/ops" xml:lang="{LANGUAGE}" lang="{LANGUAGE}">
<head>
<meta charset="utf-8"/>
<title>Contents</title>
</head>
<body>
<nav epub:type="toc" id="toc">
<h1>Contents</h1>
<ol>
<li><a href="text/ch1.xhtml#ch1">Chapter One: The Lamplighter</a>
<ol>
<li><a href="text/ch1.xhtml#letters">A Line of Many Letters</a></li>
</ol>
</li>
<li><a href="text/ch2.xhtml#ch2">Chapter Two: A Map of Small Things</a>
<ol>
<li><a href="text/ch2.xhtml#sub-two">A Note on Paper Boats</a></li>
</ol>
</li>
<li><a href="text/ch3.xhtml#ch3">Chapter Three: The Amber Paragraph</a></li>
</ol>
</nav>
</body>
</html>
"""

NCX = f"""<?xml version="1.0" encoding="utf-8"?>
<ncx xmlns="http://www.daisy.org/z3986/2005/ncx/" version="2005-1">
<head>
<meta name="dtb:uid" content="urn:uuid:7b1e9a2c-5d43-4f7a-9c61-2e8b0d4a6f10"/>
<meta name="dtb:depth" content="2"/>
<meta name="dtb:totalPageCount" content="0"/>
<meta name="dtb:maxPageNumber" content="0"/>
</head>
<docTitle><text>{TITLE}</text></docTitle>
<docAuthor><text>{AUTHOR}</text></docAuthor>
<navMap>
<navPoint id="nav-1" playOrder="1">
<navLabel><text>Chapter One: The Lamplighter</text></navLabel>
<content src="text/ch1.xhtml#ch1"/>
<navPoint id="nav-1-1" playOrder="2">
<navLabel><text>A Line of Many Letters</text></navLabel>
<content src="text/ch1.xhtml#letters"/>
</navPoint>
</navPoint>
<navPoint id="nav-2" playOrder="3">
<navLabel><text>Chapter Two: A Map of Small Things</text></navLabel>
<content src="text/ch2.xhtml#ch2"/>
<navPoint id="nav-2-1" playOrder="4">
<navLabel><text>A Note on Paper Boats</text></navLabel>
<content src="text/ch2.xhtml#sub-two"/>
</navPoint>
</navPoint>
<navPoint id="nav-3" playOrder="5">
<navLabel><text>Chapter Three: The Amber Paragraph</text></navLabel>
<content src="text/ch3.xhtml#ch3"/>
</navPoint>
</navMap>
</ncx>
"""

OPF = f"""<?xml version="1.0" encoding="utf-8"?>
<package xmlns="http://www.idpf.org/2007/opf" version="3.0" unique-identifier="book-id" xml:lang="{LANGUAGE}">
<metadata xmlns:dc="http://purl.org/dc/elements/1.1/">
<dc:identifier id="book-id">urn:uuid:7b1e9a2c-5d43-4f7a-9c61-2e8b0d4a6f10</dc:identifier>
<dc:title>{TITLE}</dc:title>
<dc:creator>{AUTHOR}</dc:creator>
<dc:language>{LANGUAGE}</dc:language>
<meta property="dcterms:modified">2024-01-02T03:04:05Z</meta>
<meta name="cover" content="cover-image"/>
</metadata>
<manifest>
<item id="nav" href="nav.xhtml" media-type="application/xhtml+xml" properties="nav"/>
<item id="ncx" href="toc.ncx" media-type="application/x-dtbncx+xml"/>
<item id="css" href="styles/book.css" media-type="text/css"/>
<item id="ch1" href="text/ch1.xhtml" media-type="application/xhtml+xml"/>
<item id="ch2" href="text/ch2.xhtml" media-type="application/xhtml+xml"/>
<item id="ch3" href="text/ch3.xhtml" media-type="application/xhtml+xml"/>
<item id="picture" href="images/picture.png" media-type="image/png"/>
<item id="cover-image" href="images/cover.png" media-type="image/png" properties="cover-image"/>
</manifest>
<spine toc="ncx">
<itemref idref="ch1"/>
<itemref idref="ch2"/>
<itemref idref="ch3"/>
</spine>
</package>
"""

CSS = """body { font-family: serif; line-height: 1.4; margin: 0 5%; }
h1 { font-size: 1.4em; margin-top: 1.2em; }
h2 { font-size: 1.15em; margin-top: 1em; }
p { margin: 0 0 0.7em 0; }
figure { margin: 1em 0; }
img { max-width: 100%; }
"""

CONTAINER = """<?xml version="1.0" encoding="utf-8"?>
<container version="1.0" xmlns="urn:oasis:names:tc:opendocument:xmlns:container">
<rootfiles>
<rootfile full-path="OEBPS/content.opf" media-type="application/oebps-package+xml"/>
</rootfiles>
</container>
"""


def write_epub(path: Path) -> None:
    entries = [
        ("mimetype", b"application/epub+zip", zipfile.ZIP_STORED),
        ("META-INF/container.xml", CONTAINER.encode("utf-8"), zipfile.ZIP_DEFLATED),
        ("OEBPS/content.opf", OPF.encode("utf-8"), zipfile.ZIP_DEFLATED),
        ("OEBPS/nav.xhtml", NAV.encode("utf-8"), zipfile.ZIP_DEFLATED),
        ("OEBPS/toc.ncx", NCX.encode("utf-8"), zipfile.ZIP_DEFLATED),
        ("OEBPS/styles/book.css", CSS.encode("utf-8"), zipfile.ZIP_DEFLATED),
        ("OEBPS/text/ch1.xhtml", CHAPTER_1.encode("utf-8"), zipfile.ZIP_DEFLATED),
        ("OEBPS/text/ch2.xhtml", CHAPTER_2.encode("utf-8"), zipfile.ZIP_DEFLATED),
        ("OEBPS/text/ch3.xhtml", CHAPTER_3.encode("utf-8"), zipfile.ZIP_DEFLATED),
        ("OEBPS/images/picture.png", make_picture_png(), zipfile.ZIP_STORED),
        ("OEBPS/images/cover.png", make_cover_png(), zipfile.ZIP_STORED),
    ]
    with zipfile.ZipFile(path, "w") as archive:
        for name, data, compression in entries:
            info = zipfile.ZipInfo(name, date_time=(2024, 1, 2, 3, 4, 6))
            info.compress_type = compression
            archive.writestr(info, data)


def convert(source: Path, target: Path, file_type: str) -> None:
    command = [
        "ebook-convert",
        str(source),
        str(target),
        "--disable-font-rescaling",
        "--pretty-print",
    ]
    # The AZW3 output plugin is always KF8 and does not take --mobi-file-type.
    if file_type != "new":
        command += ["--mobi-file-type", file_type]
    subprocess.run(
        command,
        check=True,
        # Keep user-site packages from shadowing calibre's own lxml build.
        env={**os.environ, "PYTHONNOUSERSITE": "1"},
    )


def main() -> None:
    with tempfile.TemporaryDirectory() as temp:
        epub = Path(temp) / "source.epub"
        write_epub(epub)
        convert(epub, HERE / "book.mobi", "old")
        convert(epub, HERE / "book.azw3", "new")
        convert(epub, HERE / "both.mobi", "both")
    for name in ("book.mobi", "book.azw3", "both.mobi"):
        print(f"{name}: {(HERE / name).stat().st_size} bytes")


if __name__ == "__main__":
    main()
