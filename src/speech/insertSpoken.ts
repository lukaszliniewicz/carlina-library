/** Languages written without spaces between words. */
const UNSPACED = /[\p{Script=Han}\p{Script=Hiragana}\p{Script=Katakana}。、！？「」]/u;

export interface SpokenEdit {
    value: string;
    /** Where the cursor goes: behind what was said. */
    cursor: number;
}

/** Brackets and quotation marks that open something, and the marks that Spanish puts before a sentence. */
const OPENS = /[\p{Ps}\p{Pi}¿¡]/u;

/** The marks that look the same at both ends: straight quotes, and those for bold and italic. */
const ENDS_WITH_MARK = /(?:"|\*+|_+)$/;
const STARTS_WITH_MARK = /^(?:"|\*+|_+)/;

/**
 * How many of such marks are open at the end of this text, and of what comes `next`.
 * `**` is not `*`, and `***` can close one of each.
 */
const openMarks = (text: string, next: string[] = []): number => {
    const line = text
        .slice(text.lastIndexOf('\n') + 1)
        .replace(/^\s*\*\s/, '')
        // Many keyboards close a „ with a straight sign. The two are a pair.
        .replace(/„[^“"]*"/g, '');
    const open: string[] = [];
    for (const mark of [...(line.match(/"|\*+|_+/g) ?? []), ...next]) {
        // What stands open inside, such as the sign for inches, does not keep the outer one from closing.
        const at = open.lastIndexOf(mark);
        if (at >= 0) open.length = at;
        else if (open.length > 1 && open.slice(-2).join('') === mark) open.splice(-2);
        else open.push(mark);
    }
    return open.length;
};

/** Whether the last character opens something, so that what follows belongs to it. */
const endsOpen = (before: string): boolean => {
    const last = before.slice(-1);
    const mark = ENDS_WITH_MARK.exec(before)?.[0];
    if (mark) return openMarks(before) > openMarks(before.slice(0, -mark.length));
    // This one opens in English, and closes in German.
    if (last === '“') return !/„[^“]*“$/.test(before);
    return OPENS.test(last);
};

/** Whether the next character closes something or ends a sentence, and needs no space before it. */
const startsClosed = (after: string, before: string): boolean => {
    const next = after.slice(0, 1);
    const mark = STARTS_WITH_MARK.exec(after)?.[0];
    if (mark) return openMarks(before, [mark]) < openMarks(before);
    if (next === '“') return /„[^“]*$/.test(before);
    return /\p{P}/u.test(next) && !OPENS.test(next);
};

/** Put what was said where the cursor is, or behind the marked text, which stays. */
export const insertSpoken = (value: string, cursor: number, spoken: string): SpokenEdit => {
    const at = Math.max(0, Math.min(cursor, value.length));
    const before = value.slice(0, at);
    const after = value.slice(at);
    const text = spoken.trim();
    const touches = (one: string, other: string) =>
        !!one &&
        !!other &&
        !/\s/u.test(one + other) &&
        !UNSPACED.test(one) &&
        !UNSPACED.test(other);
    const lead = !endsOpen(before) && touches(before.slice(-1), text.slice(0, 1)) ? ' ' : '';
    const trail =
        !startsClosed(after, before) && touches(text.slice(-1), after.slice(0, 1)) ? ' ' : '';
    return {
        value: `${before}${lead}${text}${trail}${after}`,
        cursor: at + lead.length + text.length,
    };
};
