import { afterEach, beforeEach, describe, expect, jest, test } from '@jest/globals';
import { readFileSync } from 'node:fs';
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { BrowserRouter, MemoryRouter, useLocation } from 'react-router-dom';
import Manage from '../../Manage';
import { RTL_LANGUAGES } from '../translations/reviewDirection';
import {
    FIXTURE_PEOPLE,
    createReviewFixture,
    type ReviewFixture,
} from '../translations/reviewTestFixture';
import type { FreeLibrarySettings } from '../../../types';

interface Sent {
    method: string;
    path: string;
    data: unknown;
}

let mockFixture: ReviewFixture;
let mockUser: number = FIXTURE_PEOPLE.reviewer.id;
let mockRefuse: { code: string; status: number } | null = null;
let mockDeferSave: { promise: Promise<void>; release: () => void } | null = null;
const mockSent: Sent[] = [];
const mockConfirm = jest.fn<(options: unknown) => Promise<boolean>>().mockResolvedValue(true);

jest.mock('../../../utils/libraryRestTransport', () => ({
    libraryRestTransport: async (options: { path: string; method?: string; data?: unknown }) => {
        const method = options.method ?? 'GET';
        mockSent.push({ method, path: options.path, data: options.data });
        if (mockRefuse)
            return {
                ok: false,
                status: mockRefuse.status,
                data: { code: mockRefuse.code, message: '', data: { status: mockRefuse.status } },
                headers: { get: () => null },
            };
        const answer = mockFixture.handle({
            method,
            path: options.path,
            body: options.data,
            userId: mockUser,
        });
        if (
            mockDeferSave &&
            method === 'POST' &&
            (options.data as { intent?: string } | undefined)?.intent === 'save'
        ) {
            const gate = mockDeferSave;
            mockDeferSave = null;
            await gate.promise;
        }
        return {
            ok: answer.status < 400,
            status: answer.status,
            data: answer.data,
            headers: { get: () => null },
        };
    },
}));
jest.mock('../../../contexts/SettingsContext', () => ({
    useSettings: () => mockSettings(),
}));
jest.mock('../../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ confirm: mockConfirm }),
}));

const mockSettings = (): Partial<FreeLibrarySettings> => ({
    rest_url: 'https://library.example/wp-json/free-library/v1/',
    rest_nonce: 'synthetic-nonce',
    login_url: 'https://library.example/wp-login.php',
    translation_review: {
        access: true,
        rest_base: 'free-library/v1/translation-review',
        user_id: mockUser,
        today: '2026-12-12',
        time_zone: 'Europe/Warsaw',
    },
});

const controls = globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT?: boolean };
const originalAct = controls.IS_REACT_ACT_ENVIRONMENT;
let host: HTMLDivElement;
let root: ReturnType<typeof createRoot>;
let location = { search: '', state: null as unknown };

function LocationProbe() {
    const current = useLocation();
    location = { search: current.search, state: current.state };
    return null;
}

const settle = async () => {
    for (let round = 0; round < 6; round++)
        await act(async () => {
            await new Promise((resolve) => setTimeout(resolve, 0));
        });
};

const mount = async (search: string) => {
    await act(async () => {
        root.render(
            <MemoryRouter initialEntries={[`/manage?tab=translations${search}`]}>
                <Manage />
                <LocationProbe />
            </MemoryRouter>,
        );
    });
    await settle();
};

const mountBrowser = async (path: string) => {
    window.history.replaceState(null, '', path);
    await act(async () => {
        root.render(
            <BrowserRouter>
                <Manage />
                <LocationProbe />
            </BrowserRouter>,
        );
    });
    await settle();
};

const deferred = () => {
    let release: () => void = () => undefined;
    const promise = new Promise<void>((resolve) => {
        release = resolve;
    });
    return { promise, release };
};

const text = () => host.textContent ?? '';
const buttons = (scope: ParentNode = host) =>
    [...scope.querySelectorAll<HTMLElement>('.iarf-review-actions__buttons > *')].map(
        (button) => button.firstChild?.textContent?.trim() ?? '',
    );
const byText = <T extends HTMLElement>(selector: string, words: string) => {
    const found = [...host.querySelectorAll<T>(selector)].find((element) =>
        element.textContent?.trim().startsWith(words),
    );
    if (!found) throw new Error(`No ${selector} reading “${words}”.\n${text()}`);
    return found;
};
const click = async (element: HTMLElement) => {
    await act(async () => {
        element.click();
    });
    await settle();
};
const passage = (label: string) => {
    const found = [...host.querySelectorAll<HTMLElement>('.iarf-review-passage')].find((section) =>
        section.querySelector('h3')?.textContent?.startsWith(label),
    );
    if (!found) throw new Error(`No passage ${label}`);
    return found;
};
const field = (label: string) => {
    const element = passage(label).querySelector<HTMLTextAreaElement>(
        '.iarf-review-passage__target textarea.iarf-review-field',
    );
    if (!element) throw new Error(`No field for ${label}`);
    return element;
};
const type = async (label: string, value: string) => {
    await act(async () => {
        const element = field(label);
        element.value = value;
        element.dispatchEvent(new Event('input', { bubbles: true }));
    });
    await settle();
};
const posts = () => mockSent.filter((call) => call.method === 'POST');

beforeEach(() => {
    controls.IS_REACT_ACT_ENVIRONMENT = true;
    // jsdom has no layout: the passage editor's observer and the view's scroll do nothing.
    if (!('ResizeObserver' in globalThis))
        Object.defineProperty(globalThis, 'ResizeObserver', {
            configurable: true,
            value: class {
                observe() {}
                disconnect() {}
            },
        });
    window.scrollTo = jest.fn() as unknown as typeof window.scrollTo;
    mockFixture = createReviewFixture();
    mockUser = FIXTURE_PEOPLE.reviewer.id;
    mockRefuse = null;
    mockDeferSave = null;
    mockSent.length = 0;
    mockConfirm.mockClear();
    mockConfirm.mockResolvedValue(true);
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});

afterEach(async () => {
    await act(async () => {
        root.unmount();
    });
    host.remove();
    window.history.replaceState(null, '', '/');
    document.head
        .querySelectorAll('style[data-free-library-review-padding]')
        .forEach((style) => style.remove());
    if (originalAct === undefined) delete controls.IS_REACT_ACT_ENVIRONMENT;
    else controls.IS_REACT_ACT_ENVIRONMENT = originalAct;
});

describe('the start and the queue', () => {
    test('a reviewer starts in their language, with one row per kind and no People', async () => {
        await mount('');
        expect(host.querySelector('h2')?.textContent).toBe('Everything in Polish');
        expect(text()).toContain('You are a reviewer for Polish.');
        // One language: no language tabs.
        expect(host.querySelector('.iarf-review-langs')).toBeNull();
        expect(
            [...host.querySelectorAll('.iarf-review-row__title')].map((a) => a.textContent),
        ).toEqual(['Library items', 'Course resources']);
        expect(text()).toContain('Course items are reviewed in the course workspace.');
        expect(text()).not.toContain('People');
        // Counts on the filters, the empty ones left out.
        const filters = [...host.querySelectorAll('.iarf-review-filter')].map((a) => a.textContent);
        expect(filters).toEqual(['All 5', 'To review 3', 'Reviewed 1', 'Not translated 1']);
    });

    test('a kind opens its queue: rows of text, the source title under the Polish', async () => {
        await mount('&language=pl');
        await click(byText('a.iarf-review-row__title', 'Library items'));
        expect(location.search).toContain('kind=item');
        expect(location.search).toContain('filter=to_review');
        expect(host.querySelector('h2')?.textContent).toBe('Library items');
        const titles = [...host.querySelectorAll('.iarf-review-row__title')].map(
            (a) => a.textContent,
        );
        expect(titles).toEqual(['Sprawozdanie roczne 2025', 'Listy o wolności sumienia']);
        // The reviewed handbook is not in the queue of what is left to review.
        expect(text()).not.toContain('Podręcznik dialogu międzyreligijnego');
        expect(text()).toContain('Annual report 2025');
        // A queue row does not know the source language, so it never claims English.
        const source = host.querySelector('.iarf-review-row__source');
        expect(source?.getAttribute('lang')).toBeNull();
        // A reviewer cannot tick rows for "Looks right" on several at once.
        expect(host.querySelector('.iarf-review-row__select')).toBeNull();
        const read = mockSent.find((call) => call.path.startsWith('translation-review/items?'));
        expect(read?.path).toBe(
            'translation-review/items?language=pl&filter=to_review&kind=item&page=1&per_page=25',
        );
    });

    test('course resources are rows to open elsewhere, with the provider’s own line', async () => {
        await mount('&language=pl&kind=course_item');
        expect(host.querySelector('a.iarf-review-row__title')).toBeNull();
        const open = byText<HTMLAnchorElement>('.iarf-review-row__action a', 'Open');
        expect(open.href).toBe('https://example.org/lms/course/3/edit');
        expect(open.querySelector('.iarf-review-sr')?.textContent?.trim()).toBe(
            'Opens another screen',
        );
        expect(text()).toContain('Course items are reviewed in the course workspace.');
    });

    test('staff tick rows and confirm them together, each at its revision', async () => {
        mockUser = FIXTURE_PEOPLE.staff.id;
        await mount('&language=pl&kind=item&filter=to_review');
        const boxes = [...host.querySelectorAll<HTMLInputElement>('.iarf-review-row__select')];
        expect(boxes).toHaveLength(2);
        await click(boxes[0]!);
        await click(boxes[1]!);
        expect(text()).toContain('2 selected');
        await click(byText('.iarf-review-bulk button', 'Looks right'));
        const sent = posts().at(-1);
        expect(sent?.path).toBe('translation-review/confirm');
        expect(sent?.data).toEqual({
            language: 'pl',
            items: [
                { ref: 'item.12', revision: 3 },
                { ref: 'item.15', revision: 3 },
            ],
        });
        expect(host.querySelectorAll('.iarf-review-result--confirmed')).toHaveLength(2);
    });

    test('a search goes on the address, and an empty answer says so', async () => {
        await mount('&language=pl&filter=all');
        const input = host.querySelector<HTMLInputElement>('#fl-review-search')!;
        await act(async () => {
            const setter = Object.getOwnPropertyDescriptor(
                HTMLInputElement.prototype,
                'value',
            )!.set!;
            setter.call(input, 'zzz');
            input.dispatchEvent(new Event('input', { bubbles: true }));
        });
        await act(async () => {
            input.form!.requestSubmit();
        });
        await settle();
        expect(location.search).toContain('q=zzz');
        expect(text()).toContain('Nothing matches your search.');
    });
});

describe('the item and what its can allows', () => {
    test('a reviewer: Looks right on untouched text, hand in after a correction', async () => {
        await mount('&language=pl&ref=item.12&kind=item&filter=to_review');
        expect(host.querySelector('h2')?.textContent).toBe('Sprawozdanie roczne 2025');
        expect([...host.querySelectorAll('h3')].map((h) => h.textContent)).toEqual([
            'Title',
            'Description',
        ]);
        expect(buttons()).toEqual(['Looks right', 'Skip']);
        expect(text()).not.toContain('Withdraw from the site');
        await type('Title', 'Sprawozdanie roczne za rok 2025');
        expect(buttons()).toEqual(['Hand in corrections', 'Save for later', 'Skip']);
        expect(passage('Title').classList).toContain('iarf-review-passage--changed');
        expect(text()).toContain('Unsaved changes');
    });

    test('save sends the changed passage only, and stays', async () => {
        await mount('&language=pl&ref=item.12');
        await type('Title', 'Sprawozdanie roczne za rok 2025');
        await click(byText('.iarf-review-actions button', 'Save for later'));
        expect(posts()).toHaveLength(1);
        expect(posts()[0]).toEqual({
            method: 'POST',
            path: 'translation-review/items/item.12',
            data: {
                language: 'pl',
                source_hash: expect.any(String),
                revision: 3,
                intent: 'save',
                passages: [
                    {
                        key: 'title',
                        fingerprint: '7469746c65000001',
                        text: 'Sprawozdanie roczne za rok 2025',
                    },
                ],
            },
        });
        expect(location.search).toContain('ref=item.12');
        expect(host.querySelector('.iarf-review-status')?.textContent).toBe('Saved.');
        // A draft waits now: hand it in, nothing to confirm.
        expect(buttons()).toEqual(['Hand in corrections', 'Skip']);
    });

    test('hand in goes to the next item in the same queue and says what happened', async () => {
        await mount('&language=pl&ref=item.12&kind=item&filter=to_review');
        await type('Title', 'Sprawozdanie roczne za rok 2025');
        await click(byText('.iarf-review-actions button', 'Hand in corrections'));
        expect(posts()[0]?.data).toMatchObject({ intent: 'submit', note: '' });
        expect(location.search).toContain('ref=item.15');
        expect(location.search).toContain('filter=to_review');
        expect(text()).toContain('Handed in. An editor will read your corrections.');
    });

    test('after a save, hand in still follows the queue the item was opened from', async () => {
        await mount('&language=pl&ref=item.12&kind=item&filter=to_review');
        await type('Title', 'Sprawozdanie roczne za rok 2025');
        await click(byText('.iarf-review-actions button', 'Save for later'));
        await click(byText('.iarf-review-actions button', 'Hand in corrections'));
        expect(posts().map((call) => (call.data as { intent: string }).intent)).toEqual([
            'save',
            'submit',
        ]);
        expect(location.search).toContain('ref=item.15');
    });

    test('staff publish corrections, and may withdraw the live text', async () => {
        mockUser = FIXTURE_PEOPLE.staff.id;
        await mount('&language=pl&ref=item.12');
        expect(buttons()).toEqual(['Looks right', 'Skip']);
        expect(byText('.fl-review-withdraw button', 'Withdraw from the site')).toBeTruthy();
        await type('Title', 'Sprawozdanie roczne za rok 2025');
        expect(buttons()).toEqual(['Publish corrections', 'Save for later', 'Skip']);
        await click(byText('.iarf-review-actions button', 'Publish corrections'));
        expect(posts()[0]?.data).toMatchObject({ intent: 'publish', as: 'person' });
    });

    test('staff read what was handed in: accept and publish, or send back with a note', async () => {
        await mount('&language=pl&ref=item.12');
        await type('Title', 'Sprawozdanie roczne za rok 2025');
        await click(byText('.iarf-review-actions button', 'Hand in corrections'));
        await act(async () => root.unmount());
        root = createRoot(host);
        mockUser = FIXTURE_PEOPLE.staff.id;
        mockSent.length = 0;
        await mount('&language=pl&ref=item.12');
        expect(text()).toContain('Handed in by Ewa Kowalska');
        expect(buttons()).toEqual(['Accept and publish', 'Send back', 'Skip']);
        await click(byText('.iarf-review-actions button', 'Send back'));
        const dialog = host.querySelector<HTMLDialogElement>(
            'dialog[aria-labelledby="fl-review-return-title"]',
        )!;
        expect(dialog.open).toBe(true);
        const note = dialog.querySelector('textarea')!;
        await act(async () => {
            const setter = Object.getOwnPropertyDescriptor(
                HTMLTextAreaElement.prototype,
                'value',
            )!.set!;
            setter.call(note, 'Proszę o pełną nazwę.');
            note.dispatchEvent(new Event('input', { bubbles: true }));
        });
        await click(byText('dialog button', 'Send back'));
        expect(posts()[0]?.data).toEqual({
            language: 'pl',
            source_hash: expect.any(String),
            revision: 4,
            intent: 'return',
            note: 'Proszę o pełną nazwę.',
        });
    });

    test('a course resource is read only, with the provider’s line and Open', async () => {
        mockUser = FIXTURE_PEOPLE.staff.id;
        await mount('&language=pl&ref=course_item.3');
        expect(host.querySelector('.iarf-review-passage')).toBeNull();
        expect(text()).toContain('Course items are reviewed in the course workspace.');
        expect(buttons()).toEqual(['Open']);
    });

    test('a passage left empty is refused under it, and the text stays', async () => {
        await mount('&language=pl&ref=item.12');
        await type('Title', '   ');
        await click(byText('.iarf-review-actions button', 'Save for later'));
        const note = passage('Title').querySelector('.iarf-review-passage__note--error');
        expect(note?.textContent).toBe('This cannot be empty.');
        expect(field('Title').value).toBe('   ');
        expect(location.search).toContain('ref=item.12');
    });

    test('a conflict reads the item again and keeps the sent text under its passage', async () => {
        await mount('&language=pl&ref=item.12');
        mockFixture.items[0]!.revision += 1;
        await type('Title', 'Mój tytuł');
        await click(byText('.iarf-review-actions button', 'Save for later'));
        expect(text()).toContain('Someone saved this while you were working.');
        const kept = passage('Title').querySelector('.iarf-review-kept__text');
        expect(kept?.textContent).toBe('Mój tytuł');
        // The item was read again at its new revision.
        expect(field('Title').value).toBe('Sprawozdanie roczne 2025');
    });

    test('a session that ran out asks the person to sign in', async () => {
        await mount('&language=pl&ref=item.12');
        await type('Title', 'Mój tytuł');
        mockRefuse = { code: 'rest_cookie_invalid_nonce', status: 403 };
        await click(byText('.iarf-review-actions button', 'Save for later'));
        expect(text()).toContain('Sign in to review translations.');
        const signIn = byText<HTMLAnchorElement>('a', 'Sign in');
        expect(signIn.href).toContain('wp-login.php?redirect_to=');
        expect(field('Title').value).toBe('Mój tytuł');
    });

    test('a request in flight makes the target editors read-only until it finishes', async () => {
        await mount('&language=pl&ref=item.12');
        await type('Title', 'Sprawozdanie roczne za rok 2025');
        const gate = deferred();
        mockDeferSave = gate;
        await act(async () => {
            byText('.iarf-review-actions button', 'Save for later').click();
        });
        const editor = passage('Title').querySelector(
            '.iarf-review-passage__target iarf-passage-editor',
        );
        expect(editor?.hasAttribute('readonly')).toBe(true);
        await act(async () => {
            gate.release();
            await new Promise((resolve) => setTimeout(resolve, 0));
        });
        await settle();
        expect(host.querySelector('.iarf-review-status')?.textContent).toBe('Saved.');
        expect(editor?.hasAttribute('readonly')).toBe(false);
    });

    test('a non-English source uses its own language, direction and label', async () => {
        const first = mockFixture.items[0]!;
        first.sourceLanguage = 'ar';
        first.sourceTitle = 'تقرير سنوي';
        first.passages[0]!.source = 'تقرير سنوي';
        await mount('&language=pl&ref=item.12');
        const sourceBlock = passage('Title').querySelector('.iarf-review-passage__source');
        expect(sourceBlock?.getAttribute('lang')).toBe('ar');
        expect(sourceBlock?.getAttribute('dir')).toBe('rtl');
        expect(sourceBlock?.querySelector('.iarf-review-passage__lead')?.textContent).toBe(
            'Arabic',
        );
        const sourceEditor = sourceBlock?.querySelector('iarf-passage-editor');
        expect(sourceEditor?.getAttribute('lang')).toBe('ar');
        expect(sourceEditor?.getAttribute('dir')).toBe('rtl');
        const sourceTitle = host.querySelector('.iarf-review-item__source');
        expect(sourceTitle?.getAttribute('lang')).toBe('ar');
        expect(sourceTitle?.getAttribute('dir')).toBe('rtl');
        expect(byText('a', 'Open the Arabic page')).toBeTruthy();
        await click(byText('a', 'Earlier versions'));
        await click(byText('a', 'Show this version'));
        const versionSource = host.querySelector('.iarf-review-passage__source');
        expect(versionSource?.getAttribute('lang')).toBe('ar');
        expect(versionSource?.getAttribute('dir')).toBe('rtl');
        expect(versionSource?.querySelector('.iarf-review-passage__lead')?.textContent).toBe(
            'Arabic',
        );
    });

    test('browser Back asks before dropping unsaved corrections and keeps them on cancel', async () => {
        await mountBrowser('/manage?tab=translations&language=pl&kind=item');
        await click(byText('a.iarf-review-row__title', 'Sprawozdanie roczne 2025'));
        await type('Title', 'Mój nowy tytuł');
        mockConfirm.mockResolvedValueOnce(false);
        await act(async () => {
            window.history.back();
            await new Promise((resolve) => setTimeout(resolve, 20));
        });
        await settle();
        expect(mockConfirm).toHaveBeenCalledTimes(1);
        expect(mockConfirm).toHaveBeenCalledWith(
            expect.objectContaining({ message: 'Leave without saving your changes?' }),
        );
        expect(field('Title').value).toBe('Mój nowy tytuł');
        expect(window.location.search).toContain('ref=item.12');
    });

    test('browser Back leaves the item when the person agrees to discard corrections', async () => {
        await mountBrowser('/manage?tab=translations&language=pl&kind=item');
        await click(byText('a.iarf-review-row__title', 'Sprawozdanie roczne 2025'));
        await type('Title', 'Mój nowy tytuł');
        await act(async () => {
            window.history.back();
            await new Promise((resolve) => setTimeout(resolve, 30));
        });
        await settle();
        expect(mockConfirm).toHaveBeenCalledTimes(1);
        expect(mockConfirm).toHaveBeenCalledWith(
            expect.objectContaining({ message: 'Leave without saving your changes?' }),
        );
        expect(window.location.search).not.toContain('ref=');
        expect(text()).toContain('Sprawozdanie roczne 2025');
    });

    test('browser Back without unsaved corrections leaves at once, without a prompt', async () => {
        await mountBrowser('/manage?tab=translations&language=pl&kind=item');
        await click(byText('a.iarf-review-row__title', 'Sprawozdanie roczne 2025'));
        expect(window.location.search).toContain('ref=item.12');
        await act(async () => {
            window.history.back();
            await new Promise((resolve) => setTimeout(resolve, 30));
        });
        await settle();
        expect(mockConfirm).not.toHaveBeenCalled();
        expect(window.location.search).not.toContain('ref=');
    });

    test('a live item with no draft hides Delete the draft even from a stale can', async () => {
        mockUser = FIXTURE_PEOPLE.staff.id;
        const handle = mockFixture.handle;
        mockFixture.handle = (request) => {
            const answer = handle(request);
            const data = answer.data as {
                item?: {
                    ref?: string;
                    can?: { discard?: boolean };
                    flags?: { has_draft?: boolean };
                };
            };
            if (data.item?.ref === 'item.12') {
                data.item.can!.discard = true;
                data.item.flags!.has_draft = false;
            }
            return answer;
        };
        await mount('&language=pl&ref=item.12');
        expect(host.textContent).not.toContain('Delete the draft');
    });

    test('the status line clears when the last edit is reverted', async () => {
        await mount('&language=pl&ref=item.12');
        const original = field('Title').value;
        await type('Title', 'Mój tytuł');
        expect(host.querySelector('.iarf-review-status')?.textContent).toBe('Unsaved changes');
        await type('Title', original);
        expect(host.querySelector('.iarf-review-status')?.textContent).toBe('');
    });

    test('leaving unsaved corrections asks first', async () => {
        await mount('&language=pl&ref=item.12&kind=item');
        await type('Title', 'Mój tytuł');
        mockConfirm.mockResolvedValueOnce(false);
        await click(byText('a', 'Back to the list'));
        expect(mockConfirm).toHaveBeenCalledWith(
            expect.objectContaining({ message: 'Leave without saving your changes?' }),
        );
        expect(location.search).toContain('ref=item.12');
        await click(byText('a', 'Back to the list'));
        expect(location.search).not.toContain('ref=');
        // One refused and one consented click: the replayed click is not asked again.
        expect(mockConfirm).toHaveBeenCalledTimes(2);
    });
});

describe('the suggestion aside', () => {
    test('left out unless the provider declares suggestions', async () => {
        mockUser = FIXTURE_PEOPLE.staff.id;
        await mount('&language=pl&ref=item.12');
        expect(host.querySelector('.iarf-review-suggestion')).toBeNull();
    });

    test('Use this loads the suggestion; publishing marks it applied', async () => {
        mockFixture = createReviewFixture({ suggestions: true });
        mockUser = FIXTURE_PEOPLE.staff.id;
        await mount('&language=pl&ref=item.12');
        const aside = passage('Title').querySelector<HTMLElement>('.iarf-review-suggestion')!;
        expect(aside.textContent).toContain('Suggested by Anna Reader');
        expect(aside.textContent).toContain('Their note: Brzmi naturalniej.');
        await click(byText('.iarf-review-suggestion button', 'Use this'));
        expect(field('Title').value).toBe('Sprawozdanie roczne za 2025');
        expect(buttons()).toEqual(['Publish corrections', 'Save for later', 'Skip']);
        await click(byText('.iarf-review-actions button', 'Publish corrections'));
        expect(posts().map((call) => call.path)).toEqual([
            'translation-review/items/item.12',
            'translation-review/suggestions/501',
        ]);
        expect(posts()[0]?.data).toMatchObject({
            passages: [{ key: 'title', text: 'Sprawozdanie roczne za 2025' }],
        });
        expect(posts()[1]?.data).toEqual({ state: 'applied' });
    });

    test('a second suggestion keeps the typed text it remembers', async () => {
        mockFixture = createReviewFixture({ suggestions: true });
        mockUser = FIXTURE_PEOPLE.staff.id;
        const first = mockFixture.items[0]!;
        first.suggestions.push({ ...first.suggestions[0]!, id: 502, text: 'Drugi tytuł' });
        await mount('&language=pl&ref=item.12');
        await type('Title', 'Mój własny tytuł');
        const uses = [
            ...passage('Title').querySelectorAll<HTMLButtonElement>(
                '.iarf-review-suggestion button',
            ),
        ].filter((button) => button.textContent === 'Use this');
        expect(uses).toHaveLength(2);
        await click(uses[0]!);
        await click(uses[1]!);
        expect(field('Title').value).toBe('Drugi tytuł');
        expect(passage('Title').querySelector('.iarf-review-kept__text')?.textContent).toBe(
            'Mój własny tytuł',
        );
    });

    test('Dismiss asks for an optional note and sends declined', async () => {
        mockFixture = createReviewFixture({ suggestions: true });
        mockUser = FIXTURE_PEOPLE.staff.id;
        await mount('&language=pl&ref=item.12');
        await click(byText('.iarf-review-suggestion button', 'Dismiss'));
        const dialog = host.querySelector<HTMLDialogElement>(
            'dialog[aria-labelledby="fl-review-dismiss-title"]',
        )!;
        expect(dialog.open).toBe(true);
        await click(byText('dialog button', 'Dismiss'));
        expect(posts().at(-1)).toEqual({
            method: 'POST',
            path: 'translation-review/suggestions/501',
            data: { state: 'declined' },
        });
        expect(host.querySelector('.iarf-review-suggestion')).toBeNull();
        expect(text()).toContain('Dismissed.');
    });

    test('a reviewer sees the suggestion and may use it, but not dismiss it', async () => {
        mockFixture = createReviewFixture({ suggestions: true });
        await mount('&language=pl&ref=item.12');
        const aside = passage('Title').querySelector<HTMLElement>('.iarf-review-suggestion')!;
        expect([...aside.querySelectorAll('button')].map((b) => b.textContent)).toEqual([
            'Use this',
        ]);
    });
});

describe('who holds a role', () => {
    test('staff see the people list, read only, with the command-line line', async () => {
        mockUser = FIXTURE_PEOPLE.staff.id;
        await mount('&language=pl');
        await click(byText('a', 'People'));
        expect(location.search).toContain('view=people');
        expect(host.querySelector('h2')?.textContent).toBe('People');
        const rows = [...host.querySelectorAll('.iarf-review-row')].map((row) => row.textContent);
        expect(rows[0]).toContain('Jan Nowak');
        expect(rows[0]).toContain('Editor');
        expect(rows[0]).toContain('Everything');
        expect(rows[1]).toContain('Ewa Kowalska');
        expect(rows[1]).toContain('Only Library items');
        expect(rows[1]).toContain('Until 31 March 2027');
        expect(rows[1]).toContain('Only these: Sprawozdanie roczne 2025, item.99');
        expect(text()).toContain('wp free-library review');
        expect(host.querySelector('.iarf-review-langs')).not.toBeNull();
        // Nothing here gives or withdraws a role.
        expect(host.querySelectorAll('.iarf-review-section button')).toHaveLength(0);
    });

    test('anyone else gets no list and no request is made', async () => {
        await mount('&language=pl&view=people');
        expect(text()).toContain('You cannot do this.');
        expect(mockSent.some((call) => call.path.includes('/grants'))).toBe(false);
    });
});

describe('source direction', () => {
    test('the right-to-left list is the provider’s is_rtl list', () => {
        const source = readFileSync(
            'free-library/includes/services/class-free-library-translation-review-provider.php',
            'utf8',
        );
        const listed = /function is_rtl[\s\S]*?array\(([^)]*)\)/.exec(source)?.[1] ?? '';
        const php = [...listed.matchAll(/'([a-z]+)'/g)].map((match) => match[1]).sort();
        expect(php).not.toHaveLength(0);
        expect([...RTL_LANGUAGES].sort()).toEqual(php);
    });
});
