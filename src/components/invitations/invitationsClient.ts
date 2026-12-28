/** Invitations into the library: what administrators see of them, and what the person invited sends. */
import apiFetch from '@wordpress/api-fetch';
import { isReach, type Reach, type ReachNumbers } from '../people/peopleClient';

export type Role = 'subscriber' | 'contributor' | 'editor';

export interface Invitation {
    id: number;
    name: string;
    email: string;
    role: Role;
    created_at: string;
    by_name: string;
    ends_at: string;
    /** `over`: past its last day. `resting`: whoever made it is no administrator any more. */
    state: 'open' | 'used' | 'ended' | 'over' | 'resting';
    used_at: string | null;
    user_name: string | null;
    mail: 'none' | 'sent' | 'failed';
    /** What the account will be limited to; null for everything. */
    reach: Reach | null;
}

export interface Invitations {
    invitations: Invitation[];
    total: number;
    page: number;
    per_page: number;
    /** Whether the last mail went out; null when none was sent yet. */
    mail_works: boolean | null;
}

export interface NewInvitation {
    name: string;
    role: Role;
    email: string;
    reach: ReachNumbers | null;
}

/** What an invitation says to whoever opens it. */
export interface Welcome {
    library: string;
    name: string;
    email: string;
    ends_at: string;
}

export interface NewAccount {
    login: string;
    email: string;
    password: string;
    display_name: string;
}

const isRecord = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null && !Array.isArray(value);

const isInvitation = (value: unknown): value is Invitation =>
    isRecord(value) &&
    typeof value.id === 'number' &&
    typeof value.name === 'string' &&
    typeof value.role === 'string' &&
    isReach(value.reach) &&
    ['open', 'used', 'ended', 'over', 'resting'].includes(String(value.state));

const unexpected = (): never => {
    throw new Error('Unexpected answer');
};

export const invitationsClient = {
    all: async (page: number): Promise<Invitations> => {
        const answer = await apiFetch<unknown>({ path: `invitations?page=${page}` });
        return isRecord(answer) &&
            Array.isArray(answer.invitations) &&
            answer.invitations.every(isInvitation)
            ? (answer as unknown as Invitations)
            : unexpected();
    },
    create: async (data: NewInvitation): Promise<{ invitation: Invitation; url: string }> => {
        const answer = await apiFetch<unknown>({ path: 'invitations', method: 'POST', data });
        return isInvitation(answer) && 'url' in answer && typeof answer.url === 'string'
            ? { invitation: answer, url: answer.url }
            : unexpected();
    },
    end: (id: number): Promise<unknown> =>
        apiFetch({ path: `invitations/${id}`, method: 'DELETE' }),
};
export type InvitationsClient = typeof invitationsClient;

const header = (token: string) => ({ 'X-Free-Library-Invitation-Token': token });

export const invitedClient = {
    read: async (token: string): Promise<Welcome> => {
        const answer = await apiFetch<unknown>({ path: 'invitation', headers: header(token) });
        return isRecord(answer) && typeof answer.library === 'string'
            ? (answer as unknown as Welcome)
            : unexpected();
    },
    /** Makes the account, logs in and answers where to go. */
    accept: async (token: string, data: NewAccount): Promise<string> => {
        const answer = await apiFetch<unknown>({
            path: 'invitation',
            method: 'POST',
            headers: header(token),
            data,
        });
        return isRecord(answer) && typeof answer.url === 'string' ? answer.url : unexpected();
    },
};
export type InvitedClient = typeof invitedClient;
