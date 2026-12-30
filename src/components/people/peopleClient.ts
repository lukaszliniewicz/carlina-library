/** The accounts of the library and what each of them sees. */
import apiFetch from '@wordpress/api-fetch';
import type { Role } from '../invitations/invitationsClient';

interface Named {
    id: number;
    name: string;
}
/** What an account is limited to. */
export interface Reach {
    collections: Named[];
    categories: Named[];
}
/** The same as it is sent. */
export interface ReachNumbers {
    collections: number[];
    categories: number[];
}
export interface Account extends Named {
    login: string;
    role: string;
    role_label: string;
    /** Librarians and administrators cannot be limited. */
    sees_all_by_role: boolean;
    /** Null for everything. */
    reach: Reach | null;
    /** Address of their picture, if they have one. */
    photo: string | null;
    /** They have a password that somebody else chose, and have not logged in with it yet. */
    chooses_password: boolean;
    /** Role and password can be changed here, and the account closed. */
    can_be_changed: boolean;
}
/** Somebody who gets an account from an administrator. */
export interface NewAccount {
    login: string;
    display_name: string;
    email: string;
    password: string;
    role: Role;
    reach: ReachNumbers | null;
    /** They choose a password of their own before anything else. */
    choose: boolean;
}
/** What was handed over when an account was closed. */
export interface Handed {
    works: number;
    collections: number;
}
export interface Accounts {
    accounts: Account[];
    total: number;
    page: number;
    per_page: number;
}
/** A collection or category that can be chosen, in the order and depth in which it is shown. */
export interface Choice extends Named {
    parent: number;
    depth: number;
    /** A private collection: its name stays private. */
    hidden: boolean;
}
export type Kind = keyof ReachNumbers;
export type Choices = Record<Kind, Choice[]>;

/** Collections in one answer, and answers before giving up. */
const PAGE = 200;
const PAGES = 100;

const isRecord = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null && !Array.isArray(value);
const unexpected = (): never => {
    throw new Error('Unexpected answer');
};
const areNamed = (value: unknown): boolean =>
    Array.isArray(value) &&
    value.every(
        (each) => isRecord(each) && typeof each.id === 'number' && typeof each.name === 'string',
    );
/** An account whose limit cannot be read must not look as if it had none. */
export const isReach = (value: unknown): value is Reach | null =>
    value === null ||
    (isRecord(value) && areNamed(value.collections) && areNamed(value.categories));
const isAccount = (value: unknown): value is Account =>
    isRecord(value) &&
    typeof value.id === 'number' &&
    typeof value.name === 'string' &&
    typeof value.sees_all_by_role === 'boolean' &&
    isReach(value.reach) &&
    (value.photo === null || typeof value.photo === 'string') &&
    typeof value.chooses_password === 'boolean' &&
    typeof value.can_be_changed === 'boolean';
const isHanded = (value: unknown): value is Handed =>
    isRecord(value) && typeof value.works === 'number' && typeof value.collections === 'number';

/** Each one after what holds it. Those whose holder is gone, or that hold each other, stand by themselves. */
export function inOrder(rows: readonly Omit<Choice, 'depth'>[]): Choice[] {
    const known = new Set(rows.map((row) => row.id));
    const beneath = new Map<number, Omit<Choice, 'depth'>[]>();
    for (const row of rows) {
        const holder = known.has(row.parent) ? row.parent : 0;
        beneath.set(holder, [...(beneath.get(holder) ?? []), row]);
    }
    const seen = new Set<number>();
    const ordered: Choice[] = [];
    const add = (some: readonly Omit<Choice, 'depth'>[], depth: number) => {
        for (const row of some) {
            if (seen.has(row.id)) continue;
            seen.add(row.id);
            ordered.push({ ...row, depth });
            add(beneath.get(row.id) ?? [], depth + 1);
        }
    };
    add(beneath.get(0) ?? [], 0);
    add(rows, 0);
    return ordered;
}

const choicesFrom = (rows: unknown[], name: 'title' | 'name', parent: 'parent_id' | 'parent') =>
    rows.map((row) => {
        const id = isRecord(row) ? Number(row.id) : 0;
        if (!isRecord(row) || !Number.isSafeInteger(id) || id < 1) return unexpected();
        return {
            id,
            name: String(row[name] ?? ''),
            parent: Number(row[parent]) || 0,
            hidden: row.visibility === 'private',
        };
    });

async function allCollections(): Promise<unknown[]> {
    const all: unknown[] = [];
    for (let page = 1; ; page++) {
        // A list that ends too early would look complete.
        if (page > PAGES) return unexpected();
        const rows = await apiFetch<unknown>({
            path: `collections?per_page=${PAGE}&page=${page}`,
        });
        if (!Array.isArray(rows)) return unexpected();
        all.push(...(rows as unknown[]));
        if (rows.length < PAGE) return all;
    }
}

const send = async <T>(
    path: string,
    method: 'POST' | 'PUT' | 'DELETE',
    admit: (value: unknown) => value is T,
    data?: object,
): Promise<T> => {
    const answer = await apiFetch<unknown>({ path, method, ...(data ? { data } : {}) });
    return admit(answer) ? answer : unexpected();
};

export const peopleClient = {
    accounts: async (page: number, search: string): Promise<Accounts> => {
        const query = search ? `&search=${encodeURIComponent(search)}` : '';
        const answer = await apiFetch<unknown>({ path: `accounts?page=${page}${query}` });
        return isRecord(answer) &&
            Array.isArray(answer.accounts) &&
            answer.accounts.every(isAccount)
            ? (answer as unknown as Accounts)
            : unexpected();
    },
    limit: (id: number, reach: ReachNumbers | null) =>
        send(`accounts/${id}/reach`, 'PUT', isAccount, { reach }),
    create: (account: NewAccount) => send('accounts', 'POST', isAccount, account),
    setRole: (id: number, role: Role) => send(`accounts/${id}/role`, 'PUT', isAccount, { role }),
    setPassword: (id: number, password: string, choose: boolean, disconnect: boolean) =>
        send(`accounts/${id}/password`, 'PUT', isAccount, { password, choose, disconnect }),
    close: (id: number) => send(`accounts/${id}`, 'DELETE', isHanded),
    choices: async (): Promise<Choices> => {
        const [collections, categories] = await Promise.all([
            allCollections(),
            apiFetch<unknown>({ path: 'taxonomies/content_category/terms' }),
        ]);
        if (!Array.isArray(categories)) return unexpected();
        return {
            collections: inOrder(choicesFrom(collections, 'title', 'parent_id')),
            categories: inOrder(choicesFrom(categories, 'name', 'parent')),
        };
    },
};
export type PeopleClient = typeof peopleClient;
