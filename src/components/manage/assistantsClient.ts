/**
 * The assistants a person has connected. Each has an application password of WordPress, made and withdrawn through
 * WordPress's own addresses. They carry one mark, so that passwords made elsewhere are not listed here.
 */
import { libraryRestTransport } from '../../utils/libraryRestTransport';

const MARK = '6f0c2a52-7d0e-4c0b-9a55-3b1f6f2f8c11';

export interface Assistant {
    uuid: string;
    name: string;
    created: string;
    last_used: string | null;
}

/** A refusal; WordPress's sentence is already in the person's language. */
export class AssistantsError extends Error {}

const isRecord = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null && !Array.isArray(value);

const isAssistant = (value: unknown): value is Assistant =>
    isRecord(value) &&
    typeof value.uuid === 'string' &&
    typeof value.name === 'string' &&
    typeof value.created === 'string' &&
    (value.last_used === null || typeof value.last_used === 'string');

/** WordPress gives times in UTC, but does not say so. */
const inUtc = (time: string) => (/(Z|[+-]\d\d:\d\d)$/.test(time) ? time : `${time}Z`);

const read = ({ uuid, name, created, last_used: lastUsed }: Assistant): Assistant => ({
    uuid,
    name,
    created: inUtc(created),
    last_used: lastUsed && inUtc(lastUsed),
});

/** Where an assistant finds the library. */
export const assistantAddress = (restUrl: string) => `${restUrl.replace(/\/$/, '')}/mcp`;

/** `Authorization` as an assistant has to send it. */
const authorization = (userName: string, password: string) =>
    `Basic ${btoa(String.fromCharCode(...new TextEncoder().encode(`${userName}:${password}`)))}`;

export function assistantsClient(settings: { rest_url: string; rest_nonce: string }) {
    const restUrl = settings.rest_url.replace(/free-library\/v1\/?$/, 'wp/v2/');
    const send = async (method: 'GET' | 'POST' | 'DELETE', path: string, data?: object) => {
        let response: Awaited<ReturnType<typeof libraryRestTransport>>;
        try {
            response = await libraryRestTransport({
                restUrl,
                path,
                method,
                headers: { 'X-WP-Nonce': settings.rest_nonce },
                ...(data ? { data } : {}),
            });
        } catch {
            throw new AssistantsError();
        }
        if (response.ok) return response.data;
        throw new AssistantsError(
            isRecord(response.data) && typeof response.data.message === 'string'
                ? response.data.message
                : '',
        );
    };
    const passwords = 'users/me/application-passwords';
    return {
        list: async (): Promise<Assistant[]> => {
            const answer = await send('GET', passwords);
            if (!Array.isArray(answer)) throw new AssistantsError();
            return answer
                .filter((each) => isRecord(each) && each.app_id === MARK)
                .filter(isAssistant)
                .map(read);
        },
        connect: async (name: string) => {
            const me = await send('GET', 'users/me?context=edit');
            if (!isRecord(me) || typeof me.username !== 'string') throw new AssistantsError();
            const made = await send('POST', passwords, { name, app_id: MARK });
            if (!isAssistant(made) || !isRecord(made) || typeof made.password !== 'string')
                throw new AssistantsError();
            return {
                assistant: read(made),
                authorization: authorization(me.username, made.password),
            };
        },
        disconnect: (uuid: string) => send('DELETE', `${passwords}/${encodeURIComponent(uuid)}`),
    };
}
