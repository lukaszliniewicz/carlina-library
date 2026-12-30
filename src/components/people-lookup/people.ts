/** People as Wikidata, Commons and Wikipedia know them, and what may be taken over from there (ADR-0228). */
import { __, sprintf } from '@wordpress/i18n';
import { isRecord } from '../../utils/records';

/** What can be taken over from one entry. */
const TAKINGS = ['photo', 'bio', 'dates', 'number'] as const;
export type Taking = (typeof TAKINGS)[number];

export interface PhotoCredit {
    readonly by: string;
    readonly licence: string;
    readonly licence_url: string;
    readonly page: string;
}
export interface BioCredit {
    readonly title: string;
    readonly page: string;
    readonly licence: string;
    readonly licence_url: string;
    /** Somebody has changed the text since. */
    readonly changed: boolean;
}

export interface Candidate {
    readonly wikidata: string;
    readonly label: string;
    readonly description: string;
    readonly born: string;
    readonly died: string;
    readonly occupations: readonly string[];
    readonly picture: (PhotoCredit & { readonly thumb: string }) | null;
    readonly bio: { readonly text: string; readonly page: string } | null;
    /** How the entry was found: by the name, by the ISBN of a book, or by the number that was noted before. */
    readonly ways: readonly string[];
}

export interface Look {
    readonly name: string;
    /** What the person in the library has now. */
    readonly has: {
        readonly photo: string;
        readonly bio: string;
        readonly born: string;
        readonly died: string;
        readonly number: string;
    };
    /** Goes back with what is taken, so that nobody's change is overwritten unseen. */
    readonly seen: string;
    readonly candidates: readonly Candidate[];
}

export interface Suggestion {
    readonly id: number;
    readonly name: string;
    readonly slug: string;
    readonly candidates: readonly Candidate[];
}

export interface PeopleLookup {
    readonly state: 'idle' | 'running' | 'paused' | 'stopped' | 'done' | 'failed';
    readonly looked_at: number;
    readonly taken: number;
    readonly waiting: number;
    readonly none: number;
    readonly left: number;
    readonly suggestions: readonly Suggestion[];
    readonly total: number;
}

const invalid = (): never => {
    throw new Error('Invalid answer of the lookup.');
};
const text = (value: unknown): string => (typeof value === 'string' ? value : invalid());
const count = (value: unknown): number =>
    typeof value === 'number' && Number.isSafeInteger(value) && value >= 0 ? value : invalid();
const record = (raw: unknown): Record<string, unknown> => (isRecord(raw) ? raw : invalid());
const list = (raw: unknown): unknown[] => (Array.isArray(raw) ? raw : invalid());
/** An address that a link or a picture may have; anything else is left out. */
const address = (raw: unknown): string => {
    const value = text(raw);
    return /^https:\/\//i.test(value) ? value : '';
};

export function readPhotoCredit(raw: unknown): PhotoCredit | null {
    if (!isRecord(raw)) return null;
    return {
        by: text(raw.by),
        licence: text(raw.licence),
        licence_url: address(raw.licence_url),
        page: address(raw.page),
    };
}

export function readBioCredit(raw: unknown): BioCredit | null {
    if (!isRecord(raw)) return null;
    return {
        title: text(raw.title),
        page: address(raw.page),
        licence: text(raw.licence),
        licence_url: address(raw.licence_url),
        changed: raw.changed === true,
    };
}

function readCandidate(raw: unknown): Candidate {
    const row = record(raw);
    const credit = readPhotoCredit(row.picture);
    const thumb = isRecord(row.picture) ? address(row.picture.thumb) : '';
    return {
        wikidata: text(row.wikidata),
        label: text(row.label),
        description: text(row.description),
        born: text(row.born),
        died: text(row.died),
        occupations: list(row.occupations).map(text),
        picture: credit && thumb ? { ...credit, thumb } : null,
        bio: isRecord(row.bio) ? { text: text(row.bio.text), page: address(row.bio.page) } : null,
        ways: list(row.ways).map(text),
    };
}

export function readLook(raw: unknown): Look {
    const row = record(raw);
    const has = record(row.has);
    return {
        name: text(row.name),
        has: {
            photo: text(has.photo),
            bio: text(has.bio),
            born: text(has.born),
            died: text(has.died),
            number: text(has.number),
        },
        seen: text(row.seen),
        candidates: list(row.candidates).map(readCandidate),
    };
}

export function readPeopleLookup(raw: unknown): PeopleLookup {
    const row = record(raw);
    const states = ['idle', 'running', 'paused', 'stopped', 'done', 'failed'] as const;
    return {
        state: states.find((state) => state === row.state) ?? invalid(),
        looked_at: count(row.looked_at),
        taken: count(row.taken),
        waiting: count(row.waiting),
        none: count(row.none),
        left: count(row.left),
        total: count(row.total),
        suggestions: list(row.suggestions).map((each) => {
            const one = record(each);
            return {
                id: count(one.id),
                name: text(one.name),
                slug: text(one.slug),
                candidates: list(one.candidates).map(readCandidate),
            };
        }),
    };
}

/** "1929 to 2018", "born 1951", "died 1820", or nothing. */
export function lifetime({ born, died }: { born: string; died: string }): string {
    if (born && died)
        /* translators: 1: year or date of birth, 2: year or date of death. */
        return sprintf(__('%1$s to %2$s', 'free-library'), born, died);
    /* translators: %s: year or date of birth. */
    if (born) return sprintf(__('born %s', 'free-library'), born);
    /* translators: %s: year or date of death. */
    return died ? sprintf(__('died %s', 'free-library'), died) : '';
}

/** The years in which somebody lived, unless the few words about them already say so. */
export function years({ born, died, description }: Candidate): string {
    const [from, until] = [born, died].map((date) => /\d{3,4}/.exec(date)?.[0] ?? date);
    if ([from, until].some((year) => year && description.includes(year))) return '';
    return lifetime({ born: from ?? '', died: until ?? '' });
}

/** Why this entry stands in the list. */
export function wayWords(ways: Candidate['ways']): string {
    if (ways.includes('number'))
        return __('This is the entry noted for this person.', 'free-library');
    if (ways.includes('isbn') && ways.includes('name'))
        return __('Has the same name, and wrote one of these books.', 'free-library');
    return ways.includes('isbn')
        ? __('Wrote one of these books, under another form of the name.', 'free-library')
        : __('Has the same name. Whether it is the same person is for you to say.', 'free-library');
}

/** What the entry offers that is not there already in the same words. */
export function offered(candidate: Candidate, has: Look['has']): readonly Taking[] {
    return TAKINGS.filter((taking) => {
        switch (taking) {
            case 'photo':
                return candidate.picture !== null;
            case 'bio':
                return candidate.bio !== null && candidate.bio.text !== has.bio;
            case 'dates':
                return (
                    Boolean(candidate.born || candidate.died) &&
                    (candidate.born !== has.born || candidate.died !== has.died)
                );
            default:
                return candidate.wikidata !== has.number;
        }
    });
}

/** What is empty is filled; what would be replaced is for the person to say. */
export function missing(candidate: Candidate, has: Look['has']): ReadonlySet<Taking> {
    const empty: Record<Taking, boolean> = {
        photo: !has.photo,
        bio: !has.bio,
        dates: !has.born && !has.died,
        number: !has.number,
    };
    return new Set(offered(candidate, has).filter((taking) => empty[taking]));
}
