type Header = ReturnType<typeof parseHeader>;

export function failUnreadable(): never {
    throw new Error('kindle_unreadable');
}

function need(condition: boolean): asserts condition {
    if (!condition) failUnreadable();
}

const asciiDecoder = new TextDecoder('latin1');

function asciiAt(bytes: Uint8Array, offset: number, text: string) {
    return (
        offset >= 0 &&
        offset + text.length <= bytes.length &&
        asciiDecoder.decode(bytes.subarray(offset, offset + text.length)) === text
    );
}

function readInt(view: DataView, offset: number, size: 2 | 4) {
    need(offset >= 0 && offset + size <= view.byteLength);
    return size === 2 ? view.getUint16(offset, false) : view.getUint32(offset, false);
}

function validateExth(bytes: Uint8Array, view: DataView, start: number, end: number) {
    need(start >= 0 && start + 12 <= end && asciiAt(bytes, start, 'EXTH'));
    const total = readInt(view, start + 4, 4);
    const count = readInt(view, start + 8, 4);
    need(total >= 12 && start + total <= end && count <= 10000);
    let offset = start + 12;
    let boundary: number | undefined;
    for (let i = 0; i < count; i++) {
        need(offset + 8 <= end);
        const type = readInt(view, offset, 4);
        const length = readInt(view, offset + 4, 4);
        need(length >= 8 && offset + length <= end);
        if (type === 121 && length >= 12) boundary = readInt(view, offset + 8, 4);
        offset += length;
    }
    return boundary;
}

function parseHeader(bytes: Uint8Array, view: DataView, start: number, end: number) {
    const length = end - start;
    need(length >= 132 && asciiAt(bytes, start + 16, 'MOBI'));
    const headerLength = view.getUint32(start + 20, false);
    need(headerLength >= 24 && 16 + headerLength <= length);
    const version = view.getUint32(start + 36, false);
    const exthFlag = view.getUint32(start + 128, false);
    const boundary =
        exthFlag >= 0x40 && Math.floor(exthFlag / 0x40) % 2 === 1
            ? validateExth(bytes, view, start + 16 + headerLength, end)
            : undefined;
    need(version < 8 || length >= 264);
    return {
        compression: view.getUint16(start, false),
        numTextRecords: view.getUint16(start + 8, false),
        encryption: view.getUint16(start + 12, false),
        version,
        encoding: view.getUint32(start + 28, false),
        resourceStart: view.getUint32(start + 108, false),
        indx: length >= 248 ? view.getUint32(start + 244, false) : 0xffffffff,
        boundary,
        kf8:
            version >= 8
                ? ([
                      view.getUint32(start + 192, false),
                      view.getUint32(start + 248, false),
                      view.getUint32(start + 252, false),
                      view.getUint32(start + 260, false),
                  ] as const)
                : null,
    };
}

function validateIndxChain(
    bytes: Uint8Array,
    view: DataView,
    records: readonly [number, number][],
    base: number,
    relativeIndex: number,
) {
    if (relativeIndex === 0xffffffff) return;
    const absolute = base + relativeIndex;
    const rec = records[absolute];
    need(rec !== undefined);
    const [start, end] = rec;
    const length = end - start;
    need(length >= 56 && asciiAt(bytes, start, 'INDX'));
    const indxLength = view.getUint32(start + 4, false);
    need(
        indxLength >= 12 && indxLength + 12 <= length && asciiAt(bytes, start + indxLength, 'TAGX'),
    );
    const tagxLength = view.getUint32(start + indxLength + 4, false);
    need(tagxLength >= 12 && indxLength + tagxLength <= length);
    const firstCount = view.getUint32(start + 24, false);
    const numCncx = view.getUint32(start + 52, false);
    need(
        firstCount <= 100000 &&
            numCncx <= 100000 &&
            absolute + firstCount + numCncx < records.length,
    );
    for (let i = 0; i < firstCount; i++) {
        const [s, e] = records[absolute + 1 + i]!;
        need(e - s >= 40 && asciiAt(bytes, s, 'INDX'));
        const idxt = view.getUint32(s + 20, false);
        const count = view.getUint32(s + 24, false);
        need(idxt >= 0 && idxt + 4 <= e - s);
        need(count <= Math.floor((e - s - idxt - 4) / 2) && count <= 100000);
    }
}

function validateKf8Tables(
    bytes: Uint8Array,
    view: DataView,
    records: readonly [number, number][],
    base: number,
    header: Header,
) {
    need(header.kf8 !== null);
    const maxRaw = Math.min(
        header.numTextRecords * 8192,
        Math.max(64 * 1024, bytes.length * 16),
        64 * 1024 * 1024,
    );
    const [fdst, frag, skel, guide] = header.kf8;
    if (fdst !== 0xffffffff) {
        const rec = records[base + fdst];
        need(rec !== undefined && rec[1] - rec[0] >= 12 && asciiAt(bytes, rec[0], 'FDST'));
        const entries = readInt(view, rec[0] + 8, 4);
        need(entries <= (rec[1] - rec[0] - 12) / 8 && entries <= 100000);
        let previousEnd = 0;
        for (let i = 0; i < entries; i++) {
            const entryStart = readInt(view, rec[0] + 12 + i * 8, 4);
            const entryEnd = readInt(view, rec[0] + 16 + i * 8, 4);
            need(entryStart <= entryEnd && entryEnd <= maxRaw && entryStart >= previousEnd);
            previousEnd = entryEnd;
        }
    }
    need(frag !== 0xffffffff && skel !== 0xffffffff);
    validateIndxChain(bytes, view, records, base, frag);
    validateIndxChain(bytes, view, records, base, skel);
    if (guide !== 0xffffffff) validateIndxChain(bytes, view, records, base, guide);
    if (header.indx !== 0xffffffff) validateIndxChain(bytes, view, records, base, header.indx);
}

function readRecords(bytes: Uint8Array, view: DataView): [number, number][] {
    const count = readInt(view, 76, 2);
    const tableEnd = 78 + count * 8;
    need(count >= 1 && tableEnd <= bytes.length);
    const records: [number, number][] = [];
    let previousStart = tableEnd;
    for (let i = 0; i < count; i++) {
        const start = readInt(view, 78 + i * 8, 4);
        need(start >= tableEnd && start >= previousStart && start <= bytes.length);
        const previous = records[records.length - 1];
        if (previous) previous[1] = start;
        records.push([start, bytes.length]);
        previousStart = start;
    }
    return records;
}

function chooseHeader(data: Uint8Array, view: DataView, records: readonly [number, number][]) {
    const first = records[0];
    need(first !== undefined && first[1] - first[0] >= 16);
    const initial = parseHeader(data, view, first[0], first[1]);
    if (initial.version < 8 && initial.boundary && initial.boundary < records.length) {
        const rec = records[initial.boundary];
        try {
            const candidate = parseHeader(data, view, rec![0], rec![1]);
            if (candidate.version >= 8) {
                return { initial, chosen: candidate, base: initial.boundary, isKf8: true };
            }
        } catch {
            // Fall back to the MOBI 6 part, as mobi.js does.
        }
    }
    return { initial, chosen: initial, base: 0, isKf8: initial.version >= 8 };
}

export function preflightKindle(bytes: ArrayBuffer) {
    need(bytes.byteLength >= 78);
    const data = new Uint8Array(bytes);
    const view = new DataView(bytes);
    need(asciiAt(data, 60, 'BOOKMOBI'));
    const records = readRecords(data, view);
    const first = records[0];
    need(first !== undefined);
    const encryption = readInt(view, first[0] + 12, 2);
    if (encryption === 1 || encryption === 2) throw new Error('kindle_protected');
    need(encryption === 0);
    const { initial, chosen, base, isKf8 } = chooseHeader(data, view, records);
    if (chosen.encryption === 1 || chosen.encryption === 2) throw new Error('kindle_protected');
    need(chosen.encryption === 0);
    need([1, 2, 17480].includes(chosen.compression));
    need(chosen.numTextRecords >= 1 && chosen.numTextRecords <= 32768);
    need(base + chosen.numTextRecords < records.length);
    need(chosen.encoding === 1252 || chosen.encoding === 65001);
    need(initial.resourceStart === 0xffffffff || initial.resourceStart <= records.length);
    if (isKf8) validateKf8Tables(data, view, records, base, chosen);
}
