// Turn djvu-rs text zones into pdf.js text content. Zones are in display pixels, already turned
// with the page and counted from its top; a PDF counts from the bottom, and so does all code below.
import type { TextContent, TextItem, TextStyle } from 'pdfjs-dist/types/src/display/api';
import type { DjvuPageText, DjvuWorkerZone } from './djvu.worker';

const TEXT_STYLE: TextStyle = {
    fontFamily: 'sans-serif',
    ascent: 0.8,
    descent: -0.2,
    vertical: false,
};

interface Word {
    text: string;
    x: number;
    y: number;
    w: number;
    h: number;
}

interface Line {
    axisStart: number;
    axisSize: number;
    words: Word[];
}

const overlaps = (start: number, size: number, otherStart: number, otherSize: number) =>
    Math.min(start + size, otherStart + otherSize) - Math.max(start, otherStart) >
    Math.min(size, otherSize) * 0.5;

const splitZone = (zone: DjvuWorkerZone, rotation: number): Word[] | null => {
    const text = zone.t.replace(/\s+/g, ' ').trim();
    if (!text || zone.w <= 0 || zone.h <= 0) return null;
    const tokens = text.split(' ');
    const total = tokens.reduce((sum, token) => sum + token.length, 0) || tokens.length;
    if (rotation === 0 || rotation === 2) {
        let cursor = rotation === 2 ? zone.x + zone.w : zone.x;
        return tokens.map((token) => {
            const width = (zone.w * token.length) / total;
            if (rotation === 2) cursor -= width;
            const word = { text: token, x: cursor, y: zone.y, w: width, h: zone.h };
            if (rotation === 0) cursor += width;
            return word;
        });
    }
    let cursor = rotation === 1 ? zone.y + zone.h : zone.y;
    return tokens.map((token) => {
        const height = (zone.h * token.length) / total;
        if (rotation === 1) cursor -= height;
        const word = { text: token, x: zone.x, y: cursor, w: zone.w, h: height };
        if (rotation === 3) cursor += height;
        return word;
    });
};

/** Where a box begins and ends in the direction of reading. */
const along = ({ x, y, w, h }: Omit<Word, 'text'>, rotation: number): [number, number] => {
    if (rotation === 1) return [-y - h, -y];
    if (rotation === 2) return [-x - w, -x];
    return rotation === 3 ? [y, y + h] : [x, x + w];
};

const isLetter = ({ t }: DjvuWorkerZone) => [...t.trim()].length === 1;

/** Some files hold a box for each letter. Letters that stand close together are one word. */
const joinLetters = (zones: readonly DjvuWorkerZone[], rotation: number): DjvuWorkerZone[] => {
    if (zones.filter(isLetter).length * 2 <= zones.length) return [...zones];
    const vertical = rotation === 1 || rotation === 3;
    const words: DjvuWorkerZone[] = [];
    let open = false;
    for (const zone of zones) {
        const last = words[words.length - 1];
        const size = vertical ? zone.w : zone.h;
        if (last && open && isLetter(zone)) {
            const lastSize = vertical ? last.w : last.h;
            const gap = along(zone, rotation)[0] - along(last, rotation)[1];
            const near = Math.max(size, lastSize) * 0.25;
            const sameLine = vertical
                ? overlaps(last.x, last.w, zone.x, zone.w)
                : overlaps(last.y, last.h, zone.y, zone.h);
            if (sameLine && gap < near && gap > -near * 2) {
                const x = Math.min(last.x, zone.x);
                const y = Math.min(last.y, zone.y);
                words[words.length - 1] = {
                    t: last.t.trim() + zone.t.trim(),
                    x,
                    y,
                    w: Math.max(last.x + last.w, zone.x + zone.w) - x,
                    h: Math.max(last.y + last.h, zone.y + zone.h) - y,
                };
                continue;
            }
        }
        open = isLetter(zone);
        words.push(zone);
    }
    return words;
};

const lineWords = (zones: readonly DjvuWorkerZone[], rotation: number): Word[][] => {
    const vertical = rotation === 1 || rotation === 3;
    const lines: Line[] = [];
    for (const zone of zones) {
        const words = splitZone(zone, rotation);
        if (!words) continue;
        const start = vertical ? zone.x : zone.y;
        const size = vertical ? zone.w : zone.h;
        const current = lines[lines.length - 1];
        if (current && overlaps(current.axisStart, current.axisSize, start, size)) {
            current.words.push(...words);
        } else {
            lines.push({ axisStart: start, axisSize: size, words });
        }
    }
    return lines.map((line) =>
        line.words.sort((a, b) => along(a, rotation)[0] - along(b, rotation)[0]),
    );
};

const wordTransform = (word: Word, rotation: number, pxToPt: number) => {
    const x = word.x * pxToPt;
    const y = word.y * pxToPt;
    const w = word.w * pxToPt;
    const h = word.h * pxToPt;
    const ascent = TEXT_STYLE.ascent;
    if (rotation === 1) {
        return {
            transform: [0, -w, w, 0, x + (1 - ascent) * w, y + h],
            width: h,
            height: w,
        };
    }
    if (rotation === 2) {
        return {
            transform: [-h, 0, 0, -h, x + w, y + ascent * h],
            width: w,
            height: h,
        };
    }
    if (rotation === 3) {
        return {
            transform: [0, w, -w, 0, x + ascent * w, y],
            width: h,
            height: w,
        };
    }
    return {
        transform: [h, 0, 0, h, x, y + (1 - ascent) * h],
        width: w,
        height: h,
    };
};

export const textContentFromZones = (result: DjvuPageText, rotation: number): TextContent => {
    const dpi = Number.isFinite(result.dpi) && result.dpi > 0 ? result.dpi : 72;
    const pxToPt = 72 / dpi;
    const items: TextItem[] = [];
    const zones = result.zones.map((zone) => ({ ...zone, y: result.height - zone.y - zone.h }));
    for (const words of lineWords(joinLetters(zones, rotation), rotation)) {
        words.forEach((word, index) => {
            const last = index === words.length - 1;
            const box = wordTransform(word, rotation, pxToPt);
            items.push({
                str: last ? word.text : `${word.text} `,
                dir: 'ltr',
                transform: box.transform,
                width: box.width,
                height: box.height,
                fontName: 'djvu-sans',
                hasEOL: last,
            });
        });
    }
    return { items, styles: { 'djvu-sans': { ...TEXT_STYLE } }, lang: null };
};
