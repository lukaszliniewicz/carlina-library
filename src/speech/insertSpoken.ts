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
const BOTH_ENDS = /["*_]/;

/** Whether one of those marks is open at the end of this text: it stands there an odd number of times. */
const isOpen = (before: string, mark: string): boolean => {
    const line = before.slice(before.lastIndexOf('\n') + 1).replace(/^\s*\*\s/, '');
    return (line.match(new RegExp(`\\${mark}+`, 'g'))?.length ?? 0) % 2 === 1;
};

/** Whether the last character opens something, so that what follows belongs to it. */
const endsOpen = (before: string): boolean => {
    const last = before.slice(-1);
    if (BOTH_ENDS.test(last)) return isOpen(before, last);
    // This one opens in English, and closes in German.
    if (last === '“') return !/„[^“]*“$/.test(before);
    return OPENS.test(last);
};

/** Whether the next character closes something or ends a sentence, and needs no space before it. */
const startsClosed = (after: string, before: string): boolean => {
    const next = after.slice(0, 1);
    if (BOTH_ENDS.test(next)) return isOpen(before, next);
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
