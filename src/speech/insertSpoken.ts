/** Languages written without spaces between words. */
const UNSPACED = /[\p{Script=Han}\p{Script=Hiragana}\p{Script=Katakana}。、！？「」]/u;

export interface SpokenPiece {
    /** What was said, with the spaces it needs where it goes. */
    text: string;
    /** Where the cursor goes, counted from the start of this text: behind what was said. */
    cursor: number;
}

/** Brackets and quotation marks that open something, and the marks that Spanish puts before a sentence. */
const OPENS = /[\p{Ps}\p{Pi}¿¡]/u;

/** Whether a quotation is open at the end of this text. A straight sign looks the same at both ends. */
const isQuoting = (text: string): boolean => {
    let straight = false;
    let low = false;
    for (const mark of text.slice(text.lastIndexOf('\n') + 1).match(/["„“]/g) ?? []) {
        // “ closes a „, and opens a quotation of its own in English. Many keyboards close a „ with a straight sign.
        if (mark !== '"') low = mark === '„';
        else if (low) low = false;
        else straight = !straight;
    }
    return straight || low;
};

/** Whether the last character opens something, so that what follows belongs to it. */
const endsOpen = (before: string): boolean => {
    const last = before.slice(-1);
    if (last === '"') return !isQuoting(before.slice(0, -1));
    // This one opens in English, and closes in German.
    if (last === '“') return !/„[^“]*“$/.test(before);
    return OPENS.test(last);
};

/** Whether the next character closes something or ends a sentence, and needs no space before it. */
const startsClosed = (after: string, before: string): boolean => {
    const next = after.slice(0, 1);
    if (next === '"') return isQuoting(before);
    if (next === '“') return /„[^“]*$/.test(before);
    return /\p{P}/u.test(next) && !OPENS.test(next);
};

/** What was said, ready to go between these two pieces of text. */
export const spokenPiece = (before: string, after: string, spoken: string): SpokenPiece => {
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
    return { text: `${lead}${text}${trail}`, cursor: lead.length + text.length };
};
