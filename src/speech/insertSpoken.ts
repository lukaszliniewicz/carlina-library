/** Languages written without spaces between words. */
const UNSPACED = /[\p{Script=Han}\p{Script=Hiragana}\p{Script=Katakana}。、！？「」]/u;

export interface SpokenEdit {
    value: string;
    /** Where the cursor goes: behind what was said. */
    cursor: number;
}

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
    const lead = touches(before.slice(-1), text.slice(0, 1)) ? ' ' : '';
    // A full stop or a comma that is there already needs no space before it.
    const trail = !/^[\p{P}]/u.test(after) && touches(text.slice(-1), after.slice(0, 1)) ? ' ' : '';
    return {
        value: `${before}${lead}${text}${trail}${after}`,
        cursor: at + lead.length + text.length,
    };
};
