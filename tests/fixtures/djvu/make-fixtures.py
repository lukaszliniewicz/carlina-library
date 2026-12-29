#!/usr/bin/env python3
"""Build the small DjVu reader fixtures with DjVuLibre and Pillow.

Produces book.djvu (four black-and-white pages with hidden text and page 3
rotated 90 degrees) and colour.djvu (one IW44 colour page). Together they must
stay under 80 KB. All text is invented.
"""
import os
import subprocess
import tempfile

from PIL import Image, ImageDraw, ImageFont

HERE = os.path.dirname(os.path.abspath(__file__))
DPI = 150
WIDTH, HEIGHT = 600, 800
FONT_PATH = "/usr/share/fonts/liberation-sans-fonts/LiberationSans-Regular.ttf"
FONT_BOLD = "/usr/share/fonts/liberation-sans-fonts/LiberationSans-Bold.ttf"


def run(args):
    subprocess.run(args, check=True)


def font(size, bold=False):
    path = FONT_BOLD if bold and os.path.exists(FONT_BOLD) else FONT_PATH
    return ImageFont.truetype(path, size)


def text_layer(lines):
    """S-expression hidden text layer from top-origin word boxes. DjVu counts from the bottom."""
    line_nodes = []
    all_boxes = []
    for line in lines:
        word_nodes = []
        line_boxes = []
        for word, x, y, w, h in line:
            box = (x, HEIGHT - y - h, x + w, HEIGHT - y)
            word_nodes.append('(word %d %d %d %d "%s")' % (*box, word))
            line_boxes.append(box)
        all_boxes.extend(line_boxes)
        line_nodes.append((min(b[0] for b in line_boxes), min(b[1] for b in line_boxes),
                           max(b[2] for b in line_boxes), max(b[3] for b in line_boxes),
                           word_nodes))
    x0 = min(box[0] for box in all_boxes)
    y0 = min(box[1] for box in all_boxes)
    x1 = max(box[2] for box in all_boxes)
    y1 = max(box[3] for box in all_boxes)
    body = []
    for lx0, ly0, lx1, ly1, nodes in line_nodes:
        body.append("    (line %d %d %d %d\n      %s)" % (lx0, ly0, lx1, ly1, "\n      ".join(nodes)))
    return (
        "(page 0 0 %d %d\n"
        " (column %d %d %d %d\n"
        "  (region %d %d %d %d\n"
        "   (para %d %d %d %d\n"
        "%s))))\n"
        % (WIDTH, HEIGHT, x0, y0, x1, y1, x0, y0, x1, y1, x0, y0, x1, y1, "\n".join(body))
    )


def draw_word_page(page_no, lines):
    image = Image.new("1", (WIDTH, HEIGHT), 1)
    draw = ImageDraw.Draw(image)
    draw.rectangle([24, 24, WIDTH - 24, HEIGHT - 24], outline=0, width=4)
    draw.rectangle([40, 40, WIDTH - 40, 110], outline=0, width=3)
    draw.text((56, 52), f"DjVu fixture page {page_no}", fill=0, font=font(36, True))
    word_font = font(34)
    boxes = []
    for line_index, words in enumerate(lines):
        y = 220 + line_index * 80
        x = 60
        line_boxes = []
        for word in words:
            bbox = word_font.getbbox(word)
            width = bbox[2] - bbox[0] + 16
            height = 44
            draw.text((x + 8, y + 2), word, fill=0, font=word_font)
            line_boxes.append((word, x, y, width, height))
            x += width + 26
        boxes.append(line_boxes)
    draw.rectangle([60, 620, 540, 700], outline=0, width=5)
    draw.ellipse([180, 630, 260, 690], outline=0, width=5)
    return image, text_layer(boxes)


def main():
    book_pages = []
    text_files = []
    with tempfile.TemporaryDirectory() as tmp:
        page_lines = [
            [["Pelican", "amber", "quiet", "harbour"], ["Cobalt", "lantern", "under", "willow"]],
            [["Second", "page", "holds", "saffron"], ["Meadow", "beneath", "evening", "cloud"]],
            [["Rotated", "page", "measures", "landscape"], ["Turned", "quarter", "reads", "clearly"]],
            [["Fourth", "page", "closes", "quietly"], ["Final", "line", "keeps", "watch"]],
        ]
        for index in range(4):
            page_no = index + 1
            image, layer = draw_word_page(page_no, page_lines[index])
            pbm = os.path.join(tmp, f"page-{page_no}.pbm")
            page_djvu = os.path.join(tmp, f"page-{page_no}.djvu")
            image.save(pbm)
            run(["cjb2", "-dpi", str(DPI), pbm, page_djvu])
            if page_no == 3:
                run(["djvused", page_djvu, "-e", "set-rotation 1", "-s"])
            text_path = os.path.join(tmp, f"page-{page_no}.txt")
            with open(text_path, "w", encoding="utf-8") as handle:
                handle.write(layer)
            text_files.append(text_path)
            book_pages.append(page_djvu)

        book = os.path.join(HERE, "book.djvu")
        if os.path.exists(book):
            os.remove(book)
        run(["djvm", "-c", book] + book_pages)
        script_path = os.path.join(tmp, "text.dsed")
        with open(script_path, "w", encoding="utf-8") as handle:
            for index, text_path in enumerate(text_files, start=1):
                handle.write(f"select {index}\nset-txt {text_path}\n")
            handle.write("save\n")
        run(["djvused", book, "-f", script_path, "-s"])

        colour = Image.new("RGB", (WIDTH, HEIGHT), (250, 248, 240))
        pixels = colour.load()
        for y in range(HEIGHT):
            for x in range(WIDTH):
                pixels[x, y] = (
                    120 + int(100 * x / WIDTH),
                    110 + int(90 * y / HEIGHT),
                    160 + int(70 * ((x + y) / (WIDTH + HEIGHT))),
                )
        draw = ImageDraw.Draw(colour)
        draw.rectangle([50, 80, 550, 200], fill=(196, 70, 48), outline=(30, 20, 20), width=4)
        draw.ellipse([160, 300, 440, 580], fill=(50, 110, 190), outline=(20, 30, 40), width=5)
        draw.text((80, 40), "Colour fixture", fill=(20, 20, 30), font=font(44, True))
        draw.text((90, 640), "Invented IW44 test page", fill=(20, 20, 30), font=font(30))
        ppm = os.path.join(tmp, "colour.ppm")
        colour_path = os.path.join(HERE, "colour.djvu")
        if os.path.exists(colour_path):
            os.remove(colour_path)
        colour.save(ppm)
        run(["c44", "-dpi", str(DPI), ppm, colour_path])

    total = os.path.getsize(book) + os.path.getsize(colour_path)
    if total >= 80 * 1024:
        raise SystemExit(f"fixtures are too large: {total} bytes")
    print(f"book.djvu: {os.path.getsize(book)} bytes")
    print(f"colour.djvu: {os.path.getsize(colour_path)} bytes")
    print(f"total: {total} bytes")


if __name__ == "__main__":
    main()
