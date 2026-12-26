import type { LookedAtPerson, MergeLook } from '../merge/mergeLook';

export const STATE = 'a'.repeat(64);

export const lookedAt = (
    id: number,
    name: string,
    more: Partial<LookedAtPerson> = {},
): LookedAtPerson => ({
    id,
    name,
    slug: `person-${id}`,
    entity_type: 'person',
    certainty: 'printed',
    certainty_note: '',
    network: false,
    aliases: [],
    identifiers: {},
    born: '',
    died: '',
    has_bio: false,
    has_photo: false,
    works: 0,
    entries: 0,
    ...more,
});

/** What the server answers to a look, with the person who stays first. */
export const mergeLook = (
    people: LookedAtPerson[],
    more: Partial<MergeLook> = {},
): MergeLook & { dry_run: true } => ({
    dry_run: true,
    state: STATE,
    people,
    works: { total: 0, hidden: 0, rows: [] },
    contents: { total: 0, lists: 0, hidden: 0, rows: [] },
    together: [],
    taken: [],
    lost: [],
    against: [],
    elsewhere: {},
    refused: null,
    ...more,
});

/** Answers a look for whoever was asked about. */
export const answerLook = (data: unknown): ReturnType<typeof mergeLook> | null => {
    const asked = data as
        { dry_run?: boolean; primary_id: number; merge_ids: number[] } | undefined;
    return asked?.dry_run
        ? mergeLook([asked.primary_id, ...asked.merge_ids].map((id) => lookedAt(id, `Name ${id}`)))
        : null;
};
