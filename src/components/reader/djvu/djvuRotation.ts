// How far each page of a DjVu file is turned. djvu-rs turns the picture and the text by itself, but does not tell.

/** Clockwise quarter turns for the turn an INFO chunk names: 6 is one to the left, 5 is one to the right. */
const TURNS: Record<number, number> = { 2: 2, 5: 1, 6: 3 };

const tagAt = (view: DataView, offset: number) =>
    String.fromCharCode(
        view.getUint8(offset),
        view.getUint8(offset + 1),
        view.getUint8(offset + 2),
        view.getUint8(offset + 3),
    );

/** Zero for a page without this chunk, or with an old short one: the pages after it keep their numbers. */
const pageRotation = (view: DataView, start: number, end: number): number => {
    for (let pos = start; pos + 8 <= end;) {
        const length = view.getUint32(pos + 4);
        if (tagAt(view, pos) === 'INFO')
            return length >= 10 && pos + 18 <= end ? (TURNS[view.getUint8(pos + 17) % 8] ?? 0) : 0;
        pos += 8 + length + (length % 2);
    }
    return 0;
};

const scanForm = (view: DataView, start: number, end: number, rotations: number[]) => {
    for (let pos = start; pos + 8 <= end;) {
        const id = tagAt(view, pos);
        const length = view.getUint32(pos + 4);
        const data = pos + 8;
        const dataEnd = Math.min(end, data + length);
        if (id === 'FORM' && data + 4 <= dataEnd) {
            const form = tagAt(view, data);
            if (form === 'DJVM') scanForm(view, data + 4, dataEnd, rotations);
            else if (form === 'DJVU') rotations.push(pageRotation(view, data + 4, dataEnd));
        }
        pos = data + length + (length % 2);
    }
};

/** Clockwise quarter turns of every page, in the order of the file. */
export const readRotations = (bytes: Uint8Array): number[] => {
    if (bytes.byteLength < 16) return [];
    const view = new DataView(bytes.buffer, bytes.byteOffset, bytes.byteLength);
    if (tagAt(view, 0) !== 'AT&T' || tagAt(view, 4) !== 'FORM') return [];
    const end = Math.min(bytes.byteLength, 12 + view.getUint32(8));
    const form = tagAt(view, 12);
    if (form === 'DJVU') return [pageRotation(view, 16, end)];
    const rotations: number[] = [];
    if (form === 'DJVM') scanForm(view, 16, end, rotations);
    return rotations;
};
