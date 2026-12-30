/** What the guided setup asks, what the answers mean to the server, and where they wait until they are applied. */
import { __ } from '@wordpress/i18n';
import { isRecord } from '../guards';
import type {
    CataloguePageCandidates,
    ExposureChoice,
    PresetDescriptor,
    PresetSchema,
    RoleCapabilityCandidates,
} from '../types';

export type Kind =
    | 'personal_vault'
    | 'private_circle'
    | 'family_library'
    | 'personal_publisher'
    | 'organization_library';
export type Audience = 'everyone' | 'readers_sign_in' | 'members';
export type SourceKind = 'folder' | 'server' | 'bucket';
type PageAnswer = { kind: 'create_new' } | { kind: 'use_existing'; page_id: number };

export interface Answers {
    kind: Kind | null;
    audience: Audience | null;
    name: string;
    summary: string;
    sources: SourceKind[];
    /** Null until somebody chose. */
    page: PageAnswer | null;
    /** Role by assignment, as the server names them. What nobody chose is not here. */
    roles: Record<string, string>;
    /** The operation in which this tab set who can see the library. */
    setIn: string | null;
    /** Somebody wants all questions where two would do. */
    detailed: boolean;
}

export const STEPS = ['kind', 'audience', 'name', 'books', 'page', 'roles', 'apply'] as const;
export type Step = (typeof STEPS)[number];

export const noAnswers = (): Answers => ({
    kind: null,
    audience: null,
    name: '',
    summary: '',
    sources: [],
    page: null,
    roles: {},
    setIn: null,
    detailed: false,
});

export const KINDS: readonly Kind[] = [
    'personal_vault',
    'private_circle',
    'family_library',
    'personal_publisher',
    'organization_library',
];
export const AUDIENCES: readonly Audience[] = ['everyone', 'readers_sign_in', 'members'];
const SOURCE_KINDS: readonly SourceKind[] = ['folder', 'server', 'bucket'];

/** The server's limits, in bytes. */
export const NAME_BYTES = 190;
export const SUMMARY_BYTES = 500;
export const bytes = (text: string): number => new TextEncoder().encode(text).length;

export const EXPOSURE: Record<Audience, Required<ExposureChoice>> = {
    everyone: { catalogue_visibility: 'public', access_visibility: 'public' },
    readers_sign_in: { catalogue_visibility: 'public', access_visibility: 'members_only' },
    members: { catalogue_visibility: 'members_only', access_visibility: 'members_only' },
};

export const presetOf = (presets: PresetSchema, kind: Kind | null): PresetDescriptor | null =>
    (kind && presets.presets[kind]) || null;

/** Who sees a library of a kind that leaves no choice, or null when it is asked. */
export function fixedAudience(preset: PresetDescriptor | null): Audience | null {
    const intent = preset?.exposure_intent;
    if (intent?.kind !== 'explicit_default') return null;
    return audienceFrom(intent.catalogue_visibility, intent.access_visibility);
}

/** Who sees the site's library now, by its two settings. */
export const audienceFrom = (catalogue: unknown, access: unknown): Audience | null =>
    AUDIENCES.find(
        (each) =>
            EXPOSURE[each].catalogue_visibility === catalogue &&
            EXPOSURE[each].access_visibility === access,
    ) ?? null;

export const audienceOf = (answers: Answers, presets: PresetSchema): Audience | null =>
    fixedAudience(presetOf(presets, answers.kind)) ?? answers.audience;

export interface SettledAnswers extends Answers {
    page: PageAnswer;
}

/**
 * The answers as this site can carry them out: a role it offers for each assignment, and a page that is there. Where
 * nobody chose, the role the server suggests, and the page that shows the catalogue already.
 */
export function settled(
    answers: Answers,
    candidates: RoleCapabilityCandidates | null,
    pages: CataloguePageCandidates | null,
): SettledAnswers {
    const { page } = answers;
    const candidate = pages?.candidates[0];
    const kept =
        page?.kind === 'create_new' ||
        (page && (!pages || pages.candidates.some((each) => each.page_id === page.page_id)));
    return {
        ...answers,
        roles: Object.fromEntries(
            (candidates?.preset_id === answers.kind ? candidates.assignments : []).map((each) => {
                const chosen = answers.roles[each.assignment_key];
                const offered = each.roles.some((role) => role.role_slug === chosen);
                return [each.assignment_key, (offered ? chosen : each.suggested_role_slug) ?? ''];
            }),
        ),
        page: kept
            ? page
            : candidate
              ? { kind: 'use_existing', page_id: candidate.page_id }
              : { kind: 'create_new' },
    };
}

export function kindWords(kind: Kind): { title: string; line: string } {
    switch (kind) {
        case 'personal_vault':
            return {
                title: __('Just for me', 'free-library'),
                line: __('Private shelves for your own reading.', 'free-library'),
            };
        case 'private_circle':
            return {
                title: __('For me and people I let in', 'free-library'),
                line: __(
                    'For family, friends or a small group. Each of them needs an account on this site.',
                    'free-library',
                ),
            };
        case 'family_library':
            return {
                title: __('For a family or a household', 'free-library'),
                line: __('Some books for all, and everybody can keep their own.', 'free-library'),
            };
        case 'personal_publisher':
            return {
                title: __('I publish for anyone', 'free-library'),
                line: __('Your own books and papers, open to the public.', 'free-library'),
            };
        case 'organization_library':
            return {
                title: __('For an organisation', 'free-library'),
                line: __('Staff look after it. Members or the public read it.', 'free-library'),
            };
    }
}

export function audienceWords(audience: Audience): { title: string; line: string } {
    switch (audience) {
        case 'everyone':
            return {
                title: __('Anyone can find and read the books', 'free-library'),
                line: __('The catalogue and the books are open to everyone.', 'free-library'),
            };
        case 'readers_sign_in':
            return {
                title: __(
                    'Anyone can find the books, and people who sign in read them',
                    'free-library',
                ),
                line: __(
                    'Visitors see titles and covers. Reading needs an account on this site.',
                    'free-library',
                ),
            };
        case 'members':
            return {
                title: __('Only people who sign in can find and read the books', 'free-library'),
                line: __('Visitors are asked to sign in and see no titles.', 'free-library'),
            };
    }
}

/** What somebody does in the library, by the name the server gives the assignment. */
export function roleWords(assignment: string): { title: string; line: string } {
    const runs = __(
        'Does everything in the library. Its settings are for administrators of the site.',
        'free-library',
    );
    switch (assignment) {
        case 'owner':
            return {
                title: __('Who owns the library', 'free-library'),
                line: runs,
            };
        case 'administrators':
            return {
                title: __('Who runs the library', 'free-library'),
                line: runs,
            };
        case 'managers':
            return {
                title: __('Who looks after the catalogue', 'free-library'),
                line: __(
                    'Adds, edits, publishes and removes any book, private ones too, and moderates. Not the settings.',
                    'free-library',
                ),
            };
        case 'contributors':
            return {
                title: __('Who adds their own books', 'free-library'),
                line: __(
                    'Adds books and edits their own. Somebody else publishes them.',
                    'free-library',
                ),
            };
        case 'members':
            return {
                title: __('Who takes part', 'free-library'),
                line: __('Writes notes and comments on what they read.', 'free-library'),
            };
        default:
            return { title: assignment, line: '' };
    }
}

const STORAGE_KEY = 'free-library-guided-setup';

const known = <T extends string>(list: readonly T[], value: unknown): T | null =>
    list.find((each) => each === value) ?? null;

/** Answers of this browser tab. Leaving the page loses nothing, and nothing is on the server yet. */
export function readAnswers(): { answers: Answers; step: Step } | null {
    try {
        const kept: unknown = JSON.parse(window.sessionStorage.getItem(STORAGE_KEY) ?? 'null');
        if (!isRecord(kept) || !isRecord(kept.answers)) return null;
        const { kind, audience, name, summary, sources, page, roles, setIn } = kept.answers;
        const pageId = isRecord(page) && page.kind === 'use_existing' ? page.page_id : null;
        return {
            step: known(STEPS, kept.step) ?? 'kind',
            answers: {
                kind: known(KINDS, kind),
                audience: known(AUDIENCES, audience),
                name: typeof name === 'string' ? name : '',
                summary: typeof summary === 'string' ? summary : '',
                sources: Array.isArray(sources)
                    ? SOURCE_KINDS.filter((each) => sources.includes(each))
                    : [],
                page:
                    typeof pageId === 'number' && Number.isSafeInteger(pageId) && pageId > 0
                        ? { kind: 'use_existing', page_id: pageId }
                        : isRecord(page) && page.kind === 'create_new'
                          ? { kind: 'create_new' }
                          : null,
                roles: isRecord(roles)
                    ? Object.fromEntries(
                          Object.entries(roles).filter(
                              (entry): entry is [string, string] => typeof entry[1] === 'string',
                          ),
                      )
                    : {},
                setIn: typeof setIn === 'string' ? setIn : null,
                // Kept before there was a short way: these answers were given to all of the questions.
                detailed: kept.answers.detailed !== false,
            },
        };
    } catch {
        return null;
    }
}

export function keepAnswers(answers: Answers, step: Step): void {
    try {
        window.sessionStorage.setItem(STORAGE_KEY, JSON.stringify({ answers, step }));
    } catch {
        // Without storage the answers last as long as the page.
    }
}

export function forgetAnswers(): void {
    try {
        window.sessionStorage.removeItem(STORAGE_KEY);
    } catch {
        // Nothing was kept.
    }
}
