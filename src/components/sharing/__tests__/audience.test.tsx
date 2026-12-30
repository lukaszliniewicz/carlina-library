import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, jest, test } from '@jest/globals';
import WhoSeesDialog from '../WhoSeesDialog';
import OwnAudience from '../../form/OwnAudience';
import { readChoices, readWorkAudience, type Audience, type AudiencePerson } from '../audience';

const mockFetch = jest.fn<(options: Record<string, unknown>) => Promise<unknown>>();
const mockNotify = jest.fn();
jest.mock('@wordpress/api-fetch', () => ({
    __esModule: true,
    default: (options: Record<string, unknown>) => mockFetch(options),
}));
jest.mock('../../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ notify: mockNotify }),
}));
jest.mock('../../../contexts/SettingsContext', () => ({
    useSettings: () => ({ rest_nonce: 'nonce' }),
}));
jest.mock('../../Modal', () => ({
    __esModule: true,
    default: ({ title, children }: { title: string; children: React.ReactNode }) => (
        <div role="dialog" aria-label={title}>
            {children}
        </div>
    ),
}));
jest.mock('../../form/UserAutocomplete', () => ({
    __esModule: true,
    default: ({ onSelect }: { onSelect: (user: { id: number; name: string }) => void }) => (
        <button type="button" onClick={() => onSelect({ id: 4, name: 'Cleo' })}>
            find Cleo
        </button>
    ),
}));
(globalThis as any).IS_REACT_ACT_ENVIRONMENT = true;

const answer = (changes: Record<string, unknown> = {}) => ({
    audience: 'me',
    choices: ['me', 'people', 'library'],
    people: [],
    shelves: [],
    parts: 0,
    revision: 3,
    kept: { mine: true, people: 0, link: false, from: '' },
    ...changes,
});
let root: Root;
const closed = jest.fn();
const changed = jest.fn();
const text = () => document.body.textContent ?? '';
const button = (label: string) =>
    Array.from(document.querySelectorAll('button')).find(
        (element) => (element.getAttribute('aria-label') ?? element.textContent) === label,
    )!;
const press = (label: string) => act(async () => button(label).click());
const choose = (label: string) =>
    act(async () =>
        document.querySelector<HTMLInputElement>(`label[aria-label="${label}"] input`)!.click(),
    );
const open = (links?: () => void) =>
    act(async () =>
        root.render(
            <WhoSeesDialog
                itemId={9}
                title="A book"
                onClose={closed}
                onChanged={changed}
                {...(links ? { onLinks: links } : {})}
            />,
        ),
    );

beforeEach(() => {
    document.body.innerHTML = '<div id="test-root"></div>';
    root = createRoot(document.getElementById('test-root')!);
    jest.resetAllMocks();
});
afterEach(() => act(async () => root.unmount()));

describe('what the server says', () => {
    test('is taken only when it is whole', () => {
        expect(readWorkAudience(answer())).toMatchObject({ audience: 'me', revision: 3 });
        for (const broken of [
            null,
            answer({ audience: 'everyone' }),
            answer({ people: [{ id: '4', name: 'Cleo' }] }),
            answer({ shelves: [{ id: 1, title: 'Shelf' }] }),
            answer({ revision: undefined }),
        ])
            expect(readWorkAudience(broken)).toBeNull();
    });

    test('names choices in one order and leaves out what nobody knows', () => {
        expect(readChoices(['internet', 'me', 'friends'])).toEqual(['me', 'internet']);
        expect(readChoices(undefined)).toEqual([]);
    });
});

describe('who sees a work that is there', () => {
    test('it is given to people that are chosen, in one request', async () => {
        mockFetch.mockResolvedValueOnce(answer());
        await open();
        expect(button('Save').disabled).toBe(true);
        await choose('People I choose');
        expect(button('Save').disabled).toBe(true);
        await press('find Cleo');
        await press('find Cleo');
        mockFetch.mockResolvedValueOnce(
            answer({ audience: 'people', people: [{ id: 4, name: 'Cleo' }], revision: 4 }),
        );
        await press('Save');
        expect(mockFetch).toHaveBeenLastCalledWith(
            expect.objectContaining({
                path: 'items/9/audience',
                method: 'PUT',
                data: { audience: 'people', people: [4] },
            }),
        );
        expect(changed).toHaveBeenCalledWith(expect.objectContaining({ revision: 4 }));
        expect(closed).toHaveBeenCalledTimes(1);
    });

    test('it stays open to say on which collections others still find it', async () => {
        mockFetch.mockResolvedValueOnce(answer({ audience: 'library', kept: null, parts: 2 }));
        await open();
        expect(text()).toContain('Its 2 parts go along.');
        await choose('Only me');
        const shelves = [
            { id: 1, title: 'Travel', people: 2, link: true },
            { id: 2, title: 'Maps', people: 0, link: true },
        ];
        mockFetch.mockResolvedValueOnce(answer({ shelves }));
        await press('Save');
        expect(closed).not.toHaveBeenCalled();
        expect(text()).toContain('“Travel”, shared with 2 people and whoever has the link');
        expect(text()).toContain('“Maps”, for whoever has the link');
        // Said aloud too: nothing else tells that the dialog stayed open for a reason.
        expect(document.querySelector('[role="status"]')?.textContent).toContain('“Maps”');
        expect(button('Close')).toBeTruthy();
    });

    test('a refusal is told in the words of the server, and nothing is taken for changed', async () => {
        mockFetch.mockResolvedValueOnce(answer());
        await open();
        await choose('Everybody in this library');
        mockFetch.mockRejectedValueOnce({ code: 'audience_part', message: 'It is a part.' });
        await press('Save');
        expect(document.querySelector('[role="alert"]')?.textContent).toBe('It is a part.');
        expect(changed).not.toHaveBeenCalled();
        expect(button('Save').disabled).toBe(false);
    });

    test('links are offered only for a work that not everybody sees', async () => {
        const links = jest.fn();
        mockFetch.mockResolvedValueOnce(answer());
        await open(links);
        await press('Links for people without an account');
        expect(links).toHaveBeenCalledTimes(1);
        await choose('Everybody in this library');
        expect(button('Links for people without an account')).toBeUndefined();
    });
});

describe('who sees a new work', () => {
    const form = (changes: { itemId?: number | null; isPart?: boolean; value?: Audience }) => {
        const chosen = jest.fn<(audience: Audience) => void>();
        const people = jest.fn<(people: readonly AudiencePerson[]) => void>();
        return {
            chosen,
            people,
            shown: act(async () =>
                root.render(
                    <OwnAudience
                        itemId={changes.itemId ?? null}
                        title="A book"
                        isPart={changes.isPart ?? false}
                        choices={['me', 'people']}
                        audience={changes.value ?? 'me'}
                        onAudience={chosen}
                        people={[{ id: 4, name: 'Cleo' }]}
                        onPeople={people}
                        onRevision={() => undefined}
                    />,
                ),
            ),
        };
    };

    test('only what is offered can be chosen, and people can be taken away again', async () => {
        const { chosen, people, shown } = form({ value: 'people' });
        await shown;
        expect(document.querySelectorAll('input[type="radio"]')).toHaveLength(2);
        await choose('Only me');
        expect(chosen).toHaveBeenCalledWith('me');
        await press('Remove Cleo');
        expect(people).toHaveBeenCalledWith([]);
    });

    test('whoever takes somebody away with the keyboard stands at the next one', async () => {
        mockFetch.mockResolvedValueOnce(
            answer({
                audience: 'people',
                people: [
                    { id: 4, name: 'Cleo' },
                    { id: 5, name: 'Dan' },
                ],
            }),
        );
        await open();
        await press('Remove Cleo');
        await act(() => new Promise((done) => window.setTimeout(done, 30)));
        expect(button('Remove Dan').ownerDocument.activeElement).toBe(button('Remove Dan'));
    });

    test('a part is not asked about, and one that is there has its own question', async () => {
        await form({ isPart: true }).shown;
        expect(document.querySelector('input')).toBeNull();
        expect(text()).toContain('Whoever sees the whole sees it too.');
        mockFetch.mockResolvedValueOnce(answer());
        await form({ itemId: 9 }).shown;
        await press('Who sees it?');
        expect(document.querySelector('[role="dialog"]')).not.toBeNull();
    });
});
