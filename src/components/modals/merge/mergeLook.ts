/** What a merge would change, as the server works it out without changing anything. */
import { createSend, isRecord, type SessionSettings } from '../../manage/sources/sourcesTransport';

export interface LookedAtPerson {
    id: number;
    name: string;
    slug: string;
    entity_type: string;
    certainty: string;
    certainty_note: string;
    network: boolean;
    aliases: string[];
    identifiers: Record<string, string>;
    born: string;
    died: string;
    has_bio: boolean;
    has_photo: boolean;
    works: number;
    entries: number;
}
export interface LookedAtItem {
    id: number;
    title: string;
    url: string | null;
    edit_url: string | null;
}
export interface Kept {
    what: string;
    from: number;
    value: string;
}
export interface MergeLook {
    /** Changes with everything that the answer was worked out from. */
    state: string;
    people: LookedAtPerson[];
    works: {
        total: number;
        hidden: number;
        rows: { item: LookedAtItem; role: string; before: string; after: string }[];
    };
    contents: {
        total: number;
        lists: number;
        hidden: number;
        rows: { item: LookedAtItem; label: string; printed: string; draft: boolean }[];
    };
    together: { item: LookedAtItem; role: string }[];
    taken: Kept[];
    lost: Kept[];
    against: string[];
    elsewhere: unknown;
    refused: { code: string; message: string } | null;
}

export interface MergeQuestion {
    primary: number;
    others: readonly number[];
    keepNames: boolean;
}

const all = (value: unknown, admit: (each: Record<string, unknown>) => boolean) =>
    Array.isArray(value) && value.every((each) => isRecord(each) && admit(each));
const isItem = (value: unknown) =>
    isRecord(value) && typeof value.id === 'number' && typeof value.title === 'string';
const isKept = (each: Record<string, unknown>) =>
    typeof each.what === 'string' &&
    typeof each.from === 'number' &&
    typeof each.value === 'string';

export const isMergeLook = (value: unknown): value is MergeLook =>
    isRecord(value) &&
    typeof value.state === 'string' &&
    /^[a-f0-9]{64}$/.test(value.state) &&
    all(
        value.people,
        (each) =>
            typeof each.id === 'number' &&
            typeof each.name === 'string' &&
            typeof each.certainty === 'string' &&
            typeof each.works === 'number' &&
            typeof each.entries === 'number' &&
            Array.isArray(each.aliases) &&
            isRecord(each.identifiers),
    ) &&
    isRecord(value.works) &&
    typeof value.works.total === 'number' &&
    all(
        value.works.rows,
        (each) =>
            isItem(each.item) && typeof each.before === 'string' && typeof each.after === 'string',
    ) &&
    isRecord(value.contents) &&
    typeof value.contents.total === 'number' &&
    typeof value.contents.lists === 'number' &&
    all(
        value.contents.rows,
        (each) =>
            isItem(each.item) && typeof each.label === 'string' && typeof each.printed === 'string',
    ) &&
    all(value.together, (each) => isItem(each.item)) &&
    all(value.taken, isKept) &&
    all(value.lost, isKept) &&
    Array.isArray(value.against) &&
    (value.refused === null ||
        (isRecord(value.refused) && typeof value.refused.message === 'string'));

export const mergeRequest = ({ primary, others, keepNames }: MergeQuestion) => ({
    primary_id: primary,
    merge_ids: [...others],
    make_pseudonyms: keepNames,
});

export const lookAtMerge = (settings: SessionSettings, question: MergeQuestion) =>
    createSend(settings)('POST', 'authors/merge', isMergeLook, {
        ...mergeRequest(question),
        dry_run: true,
    });

/** Whether a name has a letter standing for a word, as in "J. Carter" or "JB Carter". */
const hasInitials = (name: string): boolean =>
    /(^|[\s.])\p{L}(\.|\s|$)/u.test(name) || /(^|\s)\p{Lu}{2,3}(\s|$)/u.test(name);

/**
 * The record that most speaks for staying: an account, a confirmed person, the name that is
 * written out, then the surer one, then the one that most is credited to.
 */
export function bestToKeep(people: readonly LookedAtPerson[]): number | null {
    const sure = ['printed', 'probable', 'confirmed'];
    const [best] = [...people].sort(
        (a, b) =>
            Number(b.network) - Number(a.network) ||
            Number(b.certainty === 'confirmed') - Number(a.certainty === 'confirmed') ||
            Number(hasInitials(a.name)) - Number(hasInitials(b.name)) ||
            sure.indexOf(b.certainty) - sure.indexOf(a.certainty) ||
            b.works + b.entries - (a.works + a.entries) ||
            a.id - b.id,
    );
    return best?.id ?? null;
}

/** How many entries of courses name one of the people, when the site has courses. */
export const inCourses = (elsewhere: unknown): number =>
    isRecord(elsewhere)
        ? Object.values(elsewhere).reduce<number>(
              (sum, each) =>
                  sum + (isRecord(each) && typeof each.rows === 'number' ? each.rows : 0),
              0,
          )
        : 0;
