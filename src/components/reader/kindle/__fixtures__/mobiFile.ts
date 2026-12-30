/** A MOBI 6 file made of one text record and some pictures, just enough for the parser. */
interface Parts {
    text: string | Uint8Array;
    resources?: readonly (string | Uint8Array)[];
    /** A HUFF record and its dictionaries, where the text is packed with them. */
    huff?: readonly Uint8Array[];
}

const encode = (value: string | Uint8Array) =>
    typeof value === 'string' ? new TextEncoder().encode(value) : value;

export function mobiFile({ text, resources = [], huff = [] }: Parts): ArrayBuffer {
    const title = encode('A small book');
    const header = new Uint8Array(248 + title.length);
    const view = new DataView(header.buffer);
    const body = encode(text);
    view.setUint16(0, huff.length ? 17480 : 1);
    view.setUint32(4, body.length);
    view.setUint16(8, 1);
    view.setUint16(10, 4096);
    header.set(encode('MOBI'), 16);
    view.setUint32(20, 232);
    view.setUint32(24, 2);
    view.setUint32(28, 65001);
    view.setUint32(36, 6);
    view.setUint32(84, 248);
    view.setUint32(88, title.length);
    view.setUint32(108, 2 + huff.length);
    view.setUint32(112, huff.length ? 2 : 0);
    view.setUint32(116, huff.length);
    view.setUint32(244, 0xffffffff);
    header.set(title, 248);

    const records = [header, body, ...huff, ...resources.map(encode)];
    const start = 78 + records.length * 8;
    const size = records.reduce((sum, record) => sum + record.length, start);
    const file = new Uint8Array(size);
    const table = new DataView(file.buffer);
    file.set(encode('small'), 0);
    file.set(encode('BOOKMOBI'), 60);
    table.setUint16(76, records.length);
    let offset = start;
    records.forEach((record, index) => {
        table.setUint32(78 + index * 8, offset);
        file.set(record, offset);
        offset += record.length;
    });
    return file.buffer;
}
