/** Who sees a work, where people have books of their own (ADR-0226): what the server says and how to change it. */
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';
import { readKeptWork, type KeptWork } from '../../utils/keptWork';

const AUDIENCES = ['me', 'people', 'library', 'internet'] as const;
export type Audience = (typeof AUDIENCES)[number];

export interface AudiencePerson {
    readonly id: number;
    readonly name: string;
}
export interface AudienceShelf {
    readonly id: number;
    readonly title: string;
    readonly people: number;
    readonly link: boolean;
}
export interface WorkAudience {
    readonly audience: Audience;
    readonly choices: readonly Audience[];
    readonly people: readonly AudiencePerson[];
    readonly shelves: readonly AudienceShelf[];
    readonly parts: number;
    /** Of the work, for a form that is open beside the question. */
    readonly revision: number;
    /** What its card says; null for a work that everybody sees. */
    readonly kept: KeptWork | null;
}

const isAudience = (value: unknown): value is Audience =>
    AUDIENCES.some((audience) => audience === value);

/** The choices among what a server or the settings of the page name. */
export const readChoices = (value: unknown): Audience[] =>
    Array.isArray(value) ? AUDIENCES.filter((audience) => value.includes(audience)) : [];

const row = (value: unknown): Record<string, unknown> | null =>
    value !== null && typeof value === 'object' && !Array.isArray(value)
        ? (value as Record<string, unknown>)
        : null;
const whole = (value: unknown): value is number =>
    typeof value === 'number' && Number.isSafeInteger(value) && value >= 0;

export function readWorkAudience(value: unknown): WorkAudience | null {
    const found = row(value);
    if (!found || !isAudience(found.audience) || !whole(found.parts) || !whole(found.revision))
        return null;
    if (!Array.isArray(found.people) || !Array.isArray(found.shelves)) return null;
    const people: AudiencePerson[] = [];
    for (const entry of found.people) {
        const person = row(entry);
        if (!person || !whole(person.id) || typeof person.name !== 'string') return null;
        people.push({ id: person.id, name: person.name });
    }
    const shelves: AudienceShelf[] = [];
    for (const entry of found.shelves) {
        const shelf = row(entry);
        if (!shelf || !whole(shelf.id) || !whole(shelf.people) || typeof shelf.title !== 'string')
            return null;
        shelves.push({
            id: shelf.id,
            title: shelf.title,
            people: shelf.people,
            link: shelf.link === true,
        });
    }
    return {
        audience: found.audience,
        choices: readChoices(found.choices),
        people,
        shelves,
        parts: found.parts,
        revision: found.revision,
        kept: readKeptWork(found.kept),
    };
}

const unreadable = () =>
    new Error(__('Who sees this could not be read. Please try again.', 'free-library'));

export async function fetchWorkAudience(
    id: number,
    nonce: string,
    signal: AbortSignal,
): Promise<WorkAudience> {
    const found = readWorkAudience(
        await apiFetch<unknown>({
            path: `items/${id}/audience`,
            headers: { 'X-WP-Nonce': nonce },
            signal,
        }),
    );
    if (!found) throw unreadable();
    return found;
}

export async function changeWorkAudience(
    id: number,
    audience: Audience,
    people: readonly AudiencePerson[],
    nonce: string,
    signal?: AbortSignal,
): Promise<WorkAudience> {
    const found = readWorkAudience(
        await apiFetch<unknown>({
            path: `items/${id}/audience`,
            method: 'PUT',
            data: {
                audience,
                people: audience === 'people' ? people.map((person) => person.id) : [],
            },
            headers: { 'X-WP-Nonce': nonce },
            ...(signal ? { signal } : {}),
        }),
    );
    if (!found) throw unreadable();
    return found;
}

/** What went wrong, in the server's words when it has some. */
export const audienceFailure = (error: unknown): string => {
    const message = row(error)?.message;
    return typeof message === 'string' && message
        ? message
        : __('This could not be changed. Please try again.', 'free-library');
};
