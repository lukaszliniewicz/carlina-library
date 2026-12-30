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

/** What such a mark stands for. One star is italic, two are bold, three are both, and four are nothing. */
const partsOf = (mark: string): string[] => {
    if (mark === '"') return ['quote'];
    const parts: string[] = [];
    if (mark.length % 2 === 1) parts.push(`italic ${mark[0]}`);
    if (Math.floor(mark.length / 2) % 2 === 1) parts.push(`bold ${mark[0]}`);
    return parts;
};

/** What is open at the end of this text. Each kind counts for itself, so an inch sign keeps nothing else open. */
const openAt = (text: string): Set<string> => {
    const line = text.slice(text.lastIndexOf('\n') + 1).replace(/^\s*\*\s/, '');
    const open = new Set<string>();
    for (const mark of line.match(/["„“]|\*+|_+/g) ?? []) {
        // Many keyboards close a „ with a straight sign.
        if (mark === '„') open.add('quote');
        else if (mark === '“') open.delete('quote');
        else for (const part of partsOf(mark)) if (!open.delete(part)) open.add(part);
    }
    return open;
};

/** Whether this mark, straight after this text, closes what is open there. */
const closes = (mark: string, text: string): boolean => {
    const open = openAt(text);
    return partsOf(mark).every((part) => open.has(part));
};

/** Whether the last character opens something, so that what follows belongs to it. */
const endsOpen = (before: string): boolean => {
    const last = before.slice(-1);
    const mark = ENDS_WITH_MARK.exec(before)?.[0];
    if (mark) return !closes(mark, before.slice(0, -mark.length));
    // This one opens in English, and closes in German.
    if (last === '“') return !/„[^“]*“$/.test(before);
    return OPENS.test(last);
};

/** Whether the next character closes something or ends a sentence, and needs no space before it. */
const startsClosed = (after: string, before: string): boolean => {
    const next = after.slice(0, 1);
    const mark = STARTS_WITH_MARK.exec(after)?.[0];
    if (mark) return closes(mark, before);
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
