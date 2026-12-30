/** One's own account on the server: name, address, picture, password, and what is connected to it. */
import { libraryRestTransport } from '../../utils/libraryRestTransport';

export interface Connection {
    /** A reading app, or a password of WordPress for a program such as an assistant. */
    kind: 'app' | 'password';
    id: string;
    name: string;
    created: string | null;
    last_used: string | null;
}
export interface OwnAccount {
    login: string;
    name: string;
    email: string;
    photo: string | null;
    /** Further places where somebody is logged in with this account. */
    elsewhere: number;
    connections: Connection[];
}
/** What the server answers. After a change that is saved, it may not be able to say what is connected. */
export type AnsweredAccount = Omit<OwnAccount, 'connections'> & {
    connections: Connection[] | null;
};
export interface AccountChanges {
    display_name?: string;
    email?: string;
    new_password?: string;
    /** The present one, for a new address or password. */
    password?: string;
}

const isRecord = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null && !Array.isArray(value);
const isTime = (value: unknown) => value === null || typeof value === 'string';
const isConnection = (value: unknown): value is Connection =>
    isRecord(value) &&
    (value.kind === 'app' || value.kind === 'password') &&
    typeof value.id === 'string' &&
    typeof value.name === 'string' &&
    isTime(value.created) &&
    isTime(value.last_used);
const isAnswered = (value: unknown): value is AnsweredAccount =>
    isRecord(value) &&
    typeof value.login === 'string' &&
    typeof value.name === 'string' &&
    typeof value.email === 'string' &&
    (value.photo === null || typeof value.photo === 'string') &&
    typeof value.elsewhere === 'number' &&
    (value.connections === null ||
        (Array.isArray(value.connections) && value.connections.every(isConnection)));

export function accountClient(settings: { rest_url: string; rest_nonce: string }) {
    const send = async (
        method: 'GET' | 'POST' | 'PUT' | 'DELETE',
        path = '',
        data?: AccountChanges | FormData,
    ): Promise<AnsweredAccount> => {
        const response = await libraryRestTransport({
            restUrl: settings.rest_url,
            path: `account${path}`,
            method,
            headers: { 'X-WP-Nonce': settings.rest_nonce },
            ...(data ? { data } : {}),
        });
        if (response.ok && isAnswered(response.data)) return response.data;
        // The answer of a refusal says why, in the person's language.
        throw !response.ok && isRecord(response.data)
            ? response.data
            : new Error('Unexpected answer');
    };
    return {
        read: () => send('GET'),
        change: (changes: AccountChanges) => send('PUT', '', changes),
        setPhoto: (file: File) => {
            const form = new FormData();
            form.append('photo', file);
            return send('POST', '/photo', form);
        },
        removePhoto: () => send('DELETE', '/photo'),
        logOutElsewhere: () => send('DELETE', '/logins'),
        disconnect: ({ kind, id }: Connection) => send('DELETE', `/connections/${kind}/${id}`),
    };
}
export type AccountClient = ReturnType<typeof accountClient>;
