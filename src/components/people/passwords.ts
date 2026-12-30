/** Passwords that somebody can read out, and handing one over. */
import { __, sprintf } from '@wordpress/i18n';

// Sixteen by four: every byte counts the same, each syllable is worth six bits, and no letter looks like another.
const CONSONANTS = 'bdfghjkmnprstvwz';
const VOWELS = 'aeiu';
const GROUPS = 5;

/** Five short words that mean nothing, such as "kadu-temi-basi-ruwa-zide". */
export function madeUpPassword(): string {
    const bytes = crypto.getRandomValues(new Uint8Array(GROUPS * 2));
    const syllable = (byte: number) =>
        CONSONANTS.charAt(Math.floor(byte / 4) % 16) + VOWELS.charAt(byte % 4);
    return Array.from(
        { length: GROUPS },
        (_, group) => syllable(bytes[group * 2]!) + syllable(bytes[group * 2 + 1]!),
    ).join('-');
}

/** What to pass on, ready to be pasted into a message. */
export const handOver = (address: string, login: string, password: string): string =>
    [
        /* translators: %s: web address. */
        sprintf(__('The library: %s', 'free-library'), address),
        /* translators: %s: user name. */
        sprintf(__('User name: %s', 'free-library'), login),
        /* translators: %s: password. */
        sprintf(__('Password: %s', 'free-library'), password),
    ].join('\n');
