import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { MemoryRouter, Route, Routes, useLocation } from 'react-router-dom';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { readerPayload } from '../../reader/__fixtures__/readerState';
import ListenView from '../ListenView';

type Request = { path: string; method?: string; data?: Record<string, unknown> };
const mockCalls: Request[] = [];
let mockAnswer: (request: Request) => unknown;

jest.mock('@wordpress/api-fetch', () => ({
    __esModule: true,
    default: async (request: Request) => {
        mockCalls.push(request);
        return mockAnswer(request);
    },
}));

/** jsdom knows the element and plays nothing: this is the part of a browser the page relies on. */
interface Deck {
    time: number;
    length: number;
    ready: number;
    paused: boolean;
    ended: boolean;
    error: { code: number } | null;
    loads: number;
}
const decks = new WeakMap<HTMLMediaElement, Deck>();
const deck = (element: HTMLMediaElement): Deck => {
    const found = decks.get(element);
    if (found) return found;
    const made: Deck = {
        time: 0,
        length: NaN,
        ready: 0,
        paused: true,
        ended: false,
        error: null,
        loads: 0,
    };
    decks.set(element, made);
    return made;
};
const property = (name: string, read: (d: Deck) => unknown, write?: (d: Deck, v: number) => void) =>
    Object.defineProperty(HTMLMediaElement.prototype, name, {
        configurable: true,
        get(this: HTMLMediaElement) {
            return read(deck(this));
        },
        ...(write && {
            set(this: HTMLMediaElement, value: number) {
                write(deck(this), value);
            },
        }),
    });
property(
    'currentTime',
    (d) => d.time,
    (d, value) => {
        d.time = value;
    },
);
property('duration', (d) => d.length);
property('readyState', (d) => d.ready);
property('error', (d) => d.error);
property('paused', (d) => d.paused);
property('ended', (d) => d.ended);
HTMLMediaElement.prototype.load = function load() {
    deck(this).loads += 1;
};
HTMLMediaElement.prototype.play = async function play() {
    const it = deck(this);
    it.paused = false;
    if (it.ready && !it.error) this.dispatchEvent(new Event('playing'));
};
HTMLMediaElement.prototype.pause = function pause() {
    const it = deck(this);
    if (it.paused) return;
    it.paused = true;
    this.dispatchEvent(new Event('pause'));
};

const chapters = [
    { start: 0, title: 'Opening' },
    { start: 600, title: 'Second' },
    { start: 1200, title: 'Third' },
];
const recording = (id: number, label = '') => ({
    id,
    item_id: 7,
    file_type: 'm4b',
    source_type: 'local_file',
    original_filename: `book-${id}.m4b`,
    language_code: 'en',
    variant_label: label,
    version_role: 'main',
    is_primary: true,
    format: 'audio',
});
let address = 0;
const answer = (changes: Record<string, unknown> = {}) => {
    const base = readerPayload();
    address += 1;
    return {
        ...base,
        format: 'audio',
        asset_url: `/wp-json/free-library/v1/reader/assets/8?media_cap=${address}`,
        version: { ...recording(8), is_encrypted: false, readiness_status: 'ready', edition: null },
        available_versions: [
            { ...base.available_versions[0], id: 9, format: 'epub', file_type: 'epub' },
        ],
        recordings: [recording(8)],
        audio: { duration: 1800, chapters, cover: null },
        toc: null,
        ...changes,
    };
};
const saved = (seconds: number) => ({
    id: 5,
    user_id: 77,
    item_id: 7,
    version_id: 8,
    format: 'audio',
    locator: { format: 'audio', seconds, duration: 1800 },
    progress_percent: Math.round((seconds / 1800) * 10000) / 100,
    last_read_at: '2026-12-26 10:00:00',
    created_at: '2026-12-26 10:00:00',
    updated_at: '2026-12-26 10:00:00',
    updated_at_epoch: 1,
});

const controls = globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT?: boolean };
let host: HTMLDivElement;
let root: Root;
let where = '';
const Where = () => {
    where = useLocation().pathname;
    return null;
};
const settle = () => act(async () => void (await Promise.resolve()));
const signIn = (userId: number) => {
    window.freeLibrarySettings = {
        ...window.freeLibrarySettings,
        is_logged_in: userId > 0,
        user_id: userId,
        rest_nonce: userId ? 'nonce' : '',
        rest_url: 'https://library.example/wp-json/free-library/v1/',
    } as typeof window.freeLibrarySettings;
};
const open = async () => {
    act(() =>
        root.render(
            <MemoryRouter initialEntries={['/listen/8']}>
                <Where />
                <Routes>
                    <Route path="/listen/:versionId" element={<ListenView />} />
                    <Route path="*" element={null} />
                </Routes>
            </MemoryRouter>,
        ),
    );
    await settle();
    await settle();
};
const audio = () => {
    const element = host.querySelector('audio');
    if (!element) throw new Error('No audio element.');
    return element;
};
const say = async (type: string, changes: Partial<Deck> = {}) => {
    Object.assign(deck(audio()), changes);
    act(() => void audio().dispatchEvent(new Event(type)));
    await settle();
};
const known = () => say('loadedmetadata', { length: 1800, ready: 4, error: null });
const button = (name: string) => {
    const found = [...host.querySelectorAll('button')].find((each) =>
        (each.getAttribute('aria-label') ?? each.textContent)?.startsWith(name),
    );
    if (!found) throw new Error(`Missing button: ${name}`);
    return found;
};
const press = async (element: HTMLElement) => {
    act(() => element.click());
    await settle();
};
const select = async (label: string, value: string) => {
    const id = [...host.querySelectorAll('label')].find(
        (each) => each.textContent === label,
    )?.htmlFor;
    const field = host.querySelector<HTMLSelectElement>(`select[id="${id}"]`);
    if (!field) throw new Error(`Missing field: ${label}`);
    act(() => {
        field.value = value;
        field.dispatchEvent(new Event('change', { bubbles: true }));
    });
    await settle();
};
const visitorKey = 'freeLibraryListening:https://library.example/wp-json/free-library/v1/:8';
const saves = () => mockCalls.filter(({ method }) => method === 'PUT').map(({ data }) => data);

beforeEach(() => {
    controls.IS_REACT_ACT_ENVIRONMENT = true;
    jest.useFakeTimers();
    mockCalls.length = 0;
    address = 0;
    localStorage.clear();
    sessionStorage.clear();
    signIn(77);
    mockAnswer = ({ path, method, data }) => {
        if (path.startsWith('reader/versions/8')) return answer();
        if (method === 'PUT')
            return {
                ...saved(0),
                locator: data?.locator,
                progress_percent: data?.progress_percent,
            };
        return null;
    };
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
    jest.useRealTimers();
});

test('opens at the saved place, plays from there and keeps the new one', async () => {
    const usual = mockAnswer;
    mockAnswer = (request) =>
        request.path.startsWith('reader/progress?') ? saved(700) : usual(request);
    await open();
    expect(host.querySelector('h1')?.textContent).toBe('Synthetic reader item');
    expect(host.querySelector('audio')?.getAttribute('src')).toContain('media_cap=1');
    // The browser cannot jump before it knows the file.
    expect(audio().currentTime).toBe(0);
    await known();
    expect(audio().currentTime).toBe(700);
    expect(host.querySelector('[aria-current="true"]')?.textContent).toContain('Second');
    expect(saves()).toHaveLength(0);

    await press(button('Play'));
    expect(button('Pause')).toBeTruthy();
    await say('timeupdate', { time: 708 });
    act(() => void jest.advanceTimersByTime(6000));
    expect(saves()).toHaveLength(0);
    await say('timeupdate', { time: 716 });
    act(() => void jest.advanceTimersByTime(3000));
    await settle();
    expect(saves()).toEqual([
        {
            expected_user_id: 77,
            item_id: 7,
            version_id: 8,
            format: 'audio',
            locator: { format: 'audio', seconds: 716, duration: 1800 },
            progress_percent: 39.78,
        },
    ]);
});

test('opening a recording saves nothing', async () => {
    await open();
    await known();
    await say('timeupdate', { time: 0 });
    act(() => void jest.advanceTimersByTime(60000));
    await settle();
    expect(saves()).toHaveLength(0);
});

test('goes on where the address ran out', async () => {
    await open();
    await known();
    await press(button('Play'));
    await say('timeupdate', { time: 312 });
    await say('error', { error: { code: 2 }, ready: 1 });
    expect(audio().getAttribute('src')).toContain('media_cap=2');
    expect(host.querySelector('[role="alert"]')).toBeNull();
    await say('loadedmetadata', { time: 0, error: null, ready: 4 });
    expect(audio().currentTime).toBe(312);
    expect(button('Pause')).toBeTruthy();
    // Hours later it runs out once more.
    await say('timeupdate', { time: 1300 });
    await say('error', { error: { code: 2 }, ready: 1 });
    expect(audio().getAttribute('src')).toContain('media_cap=3');
});

test('a jump made while a new address is asked for counts', async () => {
    await open();
    await known();
    await press(button('Play'));
    await say('timeupdate', { time: 312 });
    const usual = mockAnswer;
    let send: (value: unknown) => void = () => undefined;
    mockAnswer = () =>
        new Promise((resolve) => {
            send = resolve;
        });
    await say('error', { error: { code: 2 }, ready: 1 });
    mockAnswer = usual;
    await press(button('Third'));
    await act(async () => send(answer()));
    await settle();
    await say('loadedmetadata', { time: 0, error: null, ready: 4 });
    expect(audio().currentTime).toBe(1200);
});

test('a file that no new address helps is not asked for again and again', async () => {
    await open();
    await say('error', { error: { code: 4 } });
    await say('error', { error: { code: 4 } });
    expect(host.querySelector('[role="alert"]')?.textContent).toContain('cannot play the file');
    expect(mockCalls.filter(({ path }) => path.startsWith('reader/versions/8'))).toHaveLength(2);
});

test('says when the connection is gone, and play tries again from the same second', async () => {
    await open();
    await known();
    await press(button('Play'));
    await say('timeupdate', { time: 90 });
    const usual = mockAnswer;
    mockAnswer = () => Promise.reject(new Error('offline'));
    await say('error', { error: { code: 2 }, ready: 1 });
    expect(host.querySelector('[role="alert"]')?.textContent).toContain('stopped loading');
    mockAnswer = usual;
    await press(button('Play'));
    await say('loadedmetadata', { time: 0, error: null, ready: 4 });
    expect(audio().currentTime).toBe(90);
    expect(host.querySelector('[role="alert"]')).toBeNull();
});

test('chapters, steps and the slider jump', async () => {
    await open();
    await known();
    await press(button('Third'));
    expect(audio().currentTime).toBe(1200);
    expect(button('Pause')).toBeTruthy();
    expect(button('Next chapter').disabled).toBe(true);
    await press(button('Forward 30 seconds'));
    expect(audio().currentTime).toBe(1230);
    // Deep in a chapter it means the chapter's beginning, at its beginning the one before.
    await press(button('Previous chapter'));
    expect(audio().currentTime).toBe(1200);
    await press(button('Previous chapter'));
    expect(audio().currentTime).toBe(600);
    await press(button('Back 15 seconds'));
    expect(audio().currentTime).toBe(585);

    const slider = host.querySelector<HTMLInputElement>('input[type="range"]');
    if (!slider) throw new Error('No slider.');
    expect(slider.max).toBe('600');
    expect(slider.getAttribute('aria-valuetext')).toBe('9 minutes 45 seconds of 10 minutes');
    const drag = (value: string) => {
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set?.call(
            slider,
            value,
        );
        slider.dispatchEvent(new Event('input', { bubbles: true }));
    };
    act(() => drag('100'));
    expect(audio().currentTime).toBe(585);
    act(() => void slider.dispatchEvent(new Event('change', { bubbles: true })));
    expect(audio().currentTime).toBe(100);
    // Let go, it follows the recording again.
    await say('timeupdate', { time: 130 });
    expect(slider.value).toBe('130');
    // The recording plays on into the next chapter while the thumb is held.
    act(() => drag('90'));
    await say('timeupdate', { time: 601 });
    expect(slider.value).toBe('90');
    act(() => void slider.dispatchEvent(new Event('change', { bubbles: true })));
    expect(audio().currentTime).toBe(90);
});

test('space and the arrows work from anywhere, and leave a menu its keys', async () => {
    await open();
    await known();
    const key = async (target: Element, name: string) => {
        act(
            () =>
                void target.dispatchEvent(
                    new KeyboardEvent('keydown', { key: name, bubbles: true, cancelable: true }),
                ),
        );
        await settle();
    };
    await key(document.body, ' ');
    expect(button('Pause')).toBeTruthy();
    await key(document.body, 'ArrowRight');
    expect(audio().currentTime).toBe(30);
    await key(document.body, 'ArrowLeft');
    expect(audio().currentTime).toBe(15);
    const menu = host.querySelector('select');
    if (!menu) throw new Error('No menu.');
    await key(menu, 'ArrowRight');
    expect(audio().currentTime).toBe(15);
});

test('the speed is remembered on the device and survives a new address', async () => {
    await open();
    await known();
    await select('Speed', '1.5');
    expect(audio().playbackRate).toBe(1.5);
    expect(localStorage.getItem('freeLibraryListeningSpeed')).toBe('1.5');
    audio().playbackRate = 1;
    await say('error', { error: { code: 2 } });
    await known();
    expect(audio().playbackRate).toBe(1.5);
});

test('stops after the chosen time of listening', async () => {
    await open();
    await known();
    await select('Sleep timer', '15');
    act(() => void jest.advanceTimersByTime(20 * 60000));
    await press(button('Play'));
    expect(host.textContent).toContain('Stops in 15 min');
    act(() => void jest.advanceTimersByTime(14 * 60000));
    expect(button('Pause')).toBeTruthy();
    act(() => void jest.advanceTimersByTime(61000));
    expect(button('Play')).toBeTruthy();
    expect(audio().paused).toBe(true);
});

test('stops at the end of the chapter, not at a jump into another', async () => {
    await open();
    await known();
    await press(button('Play'));
    await select('Sleep timer', 'chapter');
    await press(button('Third'));
    expect(audio().paused).toBe(false);
    await press(button('Opening'));
    await say('timeupdate', { time: 598 });
    expect(audio().paused).toBe(false);
    await say('timeupdate', { time: 600.2 });
    expect(audio().paused).toBe(true);
});

test('a jump into the next chapter moves the end, too', async () => {
    await open();
    await known();
    await press(button('Play'));
    await select('Sleep timer', 'chapter');
    await say('timeupdate', { time: 595 });
    await press(button('Next chapter'));
    await say('timeupdate', { time: 600.1 });
    expect(audio().paused).toBe(false);
    await say('timeupdate', { time: 1200.1 });
    expect(audio().paused).toBe(true);
});

test('leaving the page keeps the very second, without waiting', async () => {
    await open();
    await known();
    await press(button('Play'));
    await say('timeupdate', { time: 20 });
    await say('timeupdate', { time: 29.4 });
    act(() => void window.dispatchEvent(new Event('pagehide')));
    await settle();
    expect(saves().at(-1)?.locator).toMatchObject({ seconds: 29.4 });
    await say('timeupdate', { time: 34 });
    act(() => root.unmount());
    await settle();
    expect(saves().at(-1)?.locator).toMatchObject({ seconds: 34 });
    root = createRoot(host);
});

/** What the account says from now on, as if another device had written it. */
const elsewhere = (seconds: number) => {
    const usual = mockAnswer;
    mockAnswer = (request) =>
        request.path.startsWith('reader/progress?') ? saved(seconds) : usual(request);
};
const show = async () => {
    act(() => void document.dispatchEvent(new Event('visibilitychange')));
    await settle();
};

test('a page looked at again goes to where another device has gone on', async () => {
    await open();
    await known();
    await press(button('Play'));
    await say('timeupdate', { time: 100 });
    await press(button('Pause'));
    act(() => void jest.advanceTimersByTime(5000));
    await settle();
    const before = saves().length;
    elsewhere(1500);
    await show();
    expect(audio().currentTime).toBe(1500);
    act(() => void jest.advanceTimersByTime(60000));
    await settle();
    expect(saves()).toHaveLength(before);
    // While it plays here, this is the place.
    await press(button('Play'));
    elsewhere(300);
    await show();
    expect(audio().currentTime).toBe(1500);
});

test('play after standing still for long looks first, but a chosen chapter stands', async () => {
    await open();
    await known();
    elsewhere(1500);
    await press(button('Play'));
    expect(audio().currentTime).toBe(0);
    await press(button('Pause'));
    act(() => void jest.advanceTimersByTime(3600000));
    await settle();
    await press(button('Play'));
    await settle();
    expect(audio().currentTime).toBe(1500);
    await press(button('Pause'));
    act(() => void jest.advanceTimersByTime(3600000));
    await settle();
    elsewhere(30);
    await press(button('Second'));
    await settle();
    expect(audio().currentTime).toBe(600);
});

/** The account answers this question only when the test says so. */
const slowly = () => {
    const usual = mockAnswer;
    let answerWith: (value: unknown) => void = () => undefined;
    let fail: () => void = () => undefined;
    mockAnswer = (request) =>
        request.path.startsWith('reader/progress?')
            ? new Promise((resolve, reject) => {
                  answerWith = resolve;
                  fail = () => reject(new Error('no'));
              })
            : usual(request);
    return {
        answer: async (seconds: number) => {
            answerWith(saved(seconds));
            await settle();
            await settle();
        },
        fail: async () => {
            fail();
            await settle();
            await settle();
        },
        usual: () => {
            mockAnswer = usual;
        },
    };
};
const standStillAt = async (seconds: number) => {
    await open();
    await known();
    await press(button('Play'));
    await say('timeupdate', { time: seconds });
    await press(button('Pause'));
    act(() => void jest.advanceTimersByTime(3600000));
    await settle();
    mockCalls.length = 0;
};
const later = async () => {
    act(() => void jest.advanceTimersByTime(60000));
    await settle();
};

test('playing on while the account is asked writes nothing over the newer place', async () => {
    await standStillAt(100);
    const account = slowly();
    await press(button('Play'));
    expect(audio().paused).toBe(false);
    await say('timeupdate', { time: 116 });
    await later();
    expect(saves()).toHaveLength(0);
    await account.answer(1500);
    expect(audio().currentTime).toBe(1500);
    await later();
    expect(saves()).toHaveLength(0);
});

test('what played on while the account was asked is kept when nobody went on elsewhere', async () => {
    await standStillAt(100);
    const account = slowly();
    await press(button('Play'));
    await say('timeupdate', { time: 116 });
    await account.answer(100);
    await later();
    expect(audio().currentTime).toBe(116);
    expect(saves().at(-1)?.locator).toMatchObject({ seconds: 116 });
});

test('a later question without an answer is asked again before anything is written', async () => {
    await standStillAt(100);
    const account = slowly();
    await press(button('Play'));
    await account.fail();
    account.usual();
    elsewhere(1500);
    await say('timeupdate', { time: 116 });
    await settle();
    expect(audio().currentTime).toBe(1500);
    await later();
    expect(saves()).toHaveLength(0);
    expect(host.querySelector('[role="alert"]')).toBeNull();
});

test('going away and back to the same second still outdates the answer', async () => {
    await standStillAt(600);
    const account = slowly();
    await show();
    await press(button('Forward 30 seconds'));
    await press(button('Second'));
    // What was kept has reached the account, so nothing unsent speaks for this page.
    await later();
    expect(saves().at(-1)?.locator).toMatchObject({ seconds: 600 });
    await account.answer(1500);
    expect(audio().currentTime).toBe(600);
});

test('what plays on from a place chosen meanwhile is kept', async () => {
    await standStillAt(100);
    const account = slowly();
    await press(button('Play'));
    await press(button('Second'));
    await say('timeupdate', { time: 616 });
    await press(button('Pause'));
    await later();
    await account.answer(1500);
    await later();
    expect(audio().currentTime).toBe(616);
    expect(saves().at(-1)?.locator).toMatchObject({ seconds: 616 });
});

test('going on where another device was does not end the sleep timer', async () => {
    await standStillAt(100);
    await select('Sleep timer', 'chapter');
    elsewhere(1300);
    await press(button('Play'));
    await settle();
    expect(audio().currentTime).toBe(1300);
    await say('timeupdate', { time: 1301 });
    expect(audio().paused).toBe(false);
});

test('the sleep timer stops also when a short chapter was passed unseen', async () => {
    await open();
    await known();
    await press(button('Play'));
    await select('Sleep timer', 'chapter');
    await say('timeupdate', { time: 598 });
    await say('timeupdate', { time: 1200.5 });
    expect(audio().paused).toBe(true);
});

test('somebody who signs in goes on from the place in the browser', async () => {
    localStorage.setItem(
        visitorKey,
        JSON.stringify({ format: 'audio', seconds: 840, duration: 1800 }),
    );
    await open();
    await known();
    expect(audio().currentTime).toBe(840);
});

test('a visitor keeps the place in the browser, and nothing is sent', async () => {
    signIn(0);
    await open();
    await known();
    await press(button('Second'));
    expect(JSON.parse(localStorage.getItem(visitorKey) ?? 'null')).toEqual({
        format: 'audio',
        seconds: 600,
        duration: 1800,
    });
    act(() => root.unmount());
    root = createRoot(host);
    await open();
    await known();
    expect(audio().currentTime).toBe(600);
    act(() => void jest.advanceTimersByTime(60000));
    expect(mockCalls.every(({ path }) => path.startsWith('reader/versions/8'))).toBe(true);
});

test('the place of another library on the same address is left alone', async () => {
    signIn(0);
    const other = 'freeLibraryListening:https://library.example/other/wp-json/free-library/v1/:8';
    localStorage.setItem(other, JSON.stringify({ format: 'audio', seconds: 50, duration: 90 }));
    await open();
    await known();
    expect(audio().currentTime).toBe(0);
    await press(button('Second'));
    expect(localStorage.getItem(other)).toContain('"seconds":50');
});

test('the lock screen is told a corrected length', async () => {
    const setPositionState = jest.fn();
    Object.defineProperty(navigator, 'mediaSession', {
        configurable: true,
        value: { setActionHandler: jest.fn(), setPositionState, playbackState: 'none' },
    });
    await open();
    await say('loadedmetadata', { length: 1805, ready: 4, error: null });
    expect(setPositionState).toHaveBeenLastCalledWith(expect.objectContaining({ duration: 1805 }));
    Reflect.deleteProperty(navigator, 'mediaSession');
});

test('a place that could not be read is said, and can be asked for again', async () => {
    const usual = mockAnswer;
    let failing = true;
    mockAnswer = (request) => {
        if (!request.path.startsWith('reader/progress?')) return usual(request);
        if (failing) throw new Error('no');
        return saved(700);
    };
    await open();
    expect(host.querySelector('[role="alert"]')?.textContent).toContain('could not be read');
    failing = false;
    await press(button('Try again'));
    await settle();
    await known();
    expect(audio().currentTime).toBe(700);
    expect(host.querySelector('[role="alert"]')).toBeNull();
});

test('playing on does not write over a place that could not be read', async () => {
    const usual = mockAnswer;
    let failing = true;
    mockAnswer = (request) => {
        if (!request.path.startsWith('reader/progress?')) return usual(request);
        if (failing) throw new Error('no');
        return saved(1700);
    };
    await open();
    await known();
    await press(button('Play'));
    await say('timeupdate', { time: 16 });
    await settle();
    expect(audio().currentTime).toBe(16);
    failing = false;
    await say('timeupdate', { time: 32 });
    await settle();
    expect(audio().currentTime).toBe(1700);
    expect(host.querySelector('[role="alert"]')).toBeNull();
    act(() => void jest.advanceTimersByTime(10000));
    await settle();
    expect(saves()).toHaveLength(0);
});

test('offers the text, the other recordings, and what a machine made', async () => {
    mockAnswer = ({ path }) =>
        path.startsWith('reader/versions/')
            ? answer({
                  recordings: [recording(8, 'Read by Alex'), recording(12)],
                  version: {
                      ...recording(8, 'Read by Alex'),
                      is_encrypted: false,
                      readiness_status: 'waiting',
                      edition: { kind: 'audio', source_format: 'epub' },
                  },
              })
            : null;
    await open();
    expect(host.textContent).toContain('Listeners do not see this file yet');
    expect(host.textContent).toContain('Read by a synthetic voice from the EPUB.');
    const links = [...host.querySelectorAll('a')].map((each) => each.getAttribute('href'));
    expect(links).toEqual(['/item/synthetic-reader', '/reader/9']);
    await select('Recording', '12');
    expect(where).toBe('/listen/12');
});

test('recordings that read the same are told apart by their files', async () => {
    const usual = mockAnswer;
    mockAnswer = (request) =>
        request.path.startsWith('reader/versions/8')
            ? answer({ recordings: [recording(8), recording(12), recording(13, 'Read by Alex')] })
            : usual(request);
    await open();
    const names = [...host.querySelectorAll('select')]
        .flatMap((field) => [...field.options])
        .filter(({ value }) => ['8', '12', '13'].includes(value))
        .map(({ text }) => text);
    expect(names).toEqual([
        'English · book-8.m4b',
        'English · book-12.m4b',
        'Read by Alex · English',
    ]);
});

test('an answer for something to read is not taken for a recording', async () => {
    mockAnswer = () => readerPayload();
    await open();
    expect(host.querySelector('h1')?.textContent).toBe('Unable to open this recording');
    expect(host.querySelector('audio')).toBeNull();
});

/** Three files: the browser knows one at a time, the page shows one recording. */
const files = [
    { start: 0, duration: 600 },
    { start: 600, duration: 600 },
    { start: 1200, duration: 600 },
];
const asked: string[] = [];
const inFiles = () => {
    asked.length = 0;
    window.fetch = jest.fn(async (target: unknown, options?: RequestInit) => {
        asked.push(`${options?.method} ${String(target)}`);
        return {} as Response;
    }) as typeof window.fetch;
    const usual = mockAnswer;
    mockAnswer = (request) =>
        request.path.startsWith('reader/versions/8')
            ? answer({ audio: { duration: 1800, chapters, parts: files, cover: null } })
            : usual(request);
};
const source = () => audio().getAttribute('src') ?? '';
/** The element has taken a file in and knows its length, which is not that of the whole. */
const loaded = () =>
    say('loadedmetadata', { length: 600, ready: 4, time: 0, ended: false, error: null });
/** As browsers do at the end of a file: they pause first. */
const ends = async () => {
    await say('pause', { time: 600, ended: true, paused: true });
    // The next one has to come first, and plays only then.
    await say('ended', { ready: source().includes('part=3') ? 4 : 0 });
};

test('several files are one recording: a saved place opens the right one', async () => {
    inFiles();
    elsewhere(700);
    await open();
    expect(source()).toContain('media_cap=1&part=2');
    await loaded();
    expect(audio().currentTime).toBe(100);
    const sliders = [...host.querySelectorAll<HTMLInputElement>('input[type="range"]')];
    expect(sliders.map(({ value, max }) => [value, max])).toEqual([
        ['100', '600'],
        ['700', '1800'],
    ]);
    await press(button('Play'));
    await say('timeupdate', { time: 130 });
    act(() => void jest.advanceTimersByTime(20000));
    await settle();
    expect(saves().at(-1)?.locator).toEqual({ format: 'audio', seconds: 730, duration: 1800 });
});

test('at the end of a file the next one plays, and the server was told in time', async () => {
    inFiles();
    await open();
    await loaded();
    await press(button('Play'));
    await say('timeupdate', { time: 300 });
    expect(asked).toEqual([]);
    await say('timeupdate', { time: 575 });
    await say('timeupdate', { time: 585 });
    expect(asked).toEqual([expect.stringMatching(/^HEAD .*part=2$/)]);
    await ends();
    expect(source()).toContain('part=2');
    expect(audio().paused).toBe(false);
    expect(button('Pause')).toBeTruthy();
    await loaded();
    expect(audio().currentTime).toBe(0);
    expect(host.querySelector('[aria-current="true"]')?.textContent).toContain('Second');
    await say('timeupdate', { time: 600 });
    await ends();
    await loaded();
    await say('timeupdate', { time: 599 });
    await ends();
    // The last one ends the recording.
    expect(source()).toContain('part=3');
    expect(button('Play')).toBeTruthy();
    expect(host.textContent).toContain('100%');
    await press(button('Play'));
    expect(source()).toContain('part=1');
});

test('the whole is as long as its last file really is, and opens there again', async () => {
    inFiles();
    elsewhere(1300);
    await open();
    expect(source()).toContain('part=3');
    await say('loadedmetadata', { length: 640, ready: 4, time: 0, ended: false, error: null });
    await press(button('Play'));
    await say('timeupdate', { time: 610 });
    act(() => void jest.advanceTimersByTime(20000));
    await settle();
    // Not as good as over, so that it opens here again and not at its beginning.
    expect(saves().at(-1)?.locator).toEqual({ format: 'audio', seconds: 1810, duration: 1840 });
});

test('a jump into another file plays on from there, and one back returns to the first', async () => {
    inFiles();
    await open();
    await loaded();
    await press(button('Play'));
    await say('timeupdate', { time: 200 });
    await press(button('Third'));
    expect(source()).toContain('part=3');
    // What the old file still says is no news.
    await say('timeupdate', { time: 201, ready: 0 });
    await loaded();
    expect(audio().paused).toBe(false);
    expect(audio().currentTime).toBe(0);
    await press(button('Back 15 seconds'));
    expect(source()).toContain('part=2');
    await loaded();
    expect(audio().currentTime).toBe(585);
    await press(button('Back to 3:20'));
    expect(source()).toContain('part=1');
    await loaded();
    expect(audio().currentTime).toBe(200);
    expect(() => button('Back to')).toThrow();
});

test('a file that cannot be played leaves the others', async () => {
    inFiles();
    await open();
    await say('error', { error: { code: 4 } });
    await say('error', { error: { code: 4 } });
    expect(host.querySelector('[role="alert"]')?.textContent).toContain('another chapter');
    await press(button('Second'));
    expect(host.querySelector('[role="alert"]')).toBeNull();
    await loaded();
    expect(button('Pause')).toBeTruthy();
});

test('an address that runs out is asked for again for the same file', async () => {
    inFiles();
    elsewhere(1300);
    await open();
    await loaded();
    await press(button('Play'));
    await say('timeupdate', { time: 250 });
    await say('error', { error: { code: 2 }, ready: 1 });
    expect(source()).toContain('media_cap=2&part=3');
    await loaded();
    expect(audio().currentTime).toBe(250);
});

test('a jump that played at once stands when the new address comes', async () => {
    inFiles();
    await open();
    await loaded();
    await press(button('Play'));
    await say('timeupdate', { time: 250 });
    const usual = mockAnswer;
    let send: (value: unknown) => void = () => undefined;
    mockAnswer = () =>
        new Promise((resolve) => {
            send = resolve;
        });
    await say('error', { error: { code: 2 }, ready: 1 });
    mockAnswer = usual;
    await press(button('Third'));
    await loaded();
    await say('timeupdate', { time: 4 });
    await act(async () =>
        send(answer({ audio: { duration: 1800, chapters, parts: files, cover: null } })),
    );
    await settle();
    expect(source()).toContain('part=3');
    await loaded();
    expect(audio().currentTime).toBe(4);
});

test('a last file that is longer than it was measured is heard to its end', async () => {
    inFiles();
    elsewhere(1300);
    await open();
    await say('loadedmetadata', { length: 640, ready: 4, time: 0, error: null });
    await press(button('Play'));
    await say('timeupdate', { time: 610 });
    await press(button('Pause'));
    await press(button('Play'));
    expect(source()).toContain('part=3');
    expect(audio().currentTime).toBe(610);
});

test('the sleep timer stops where the chapter and its file end', async () => {
    inFiles();
    await open();
    await loaded();
    await press(button('Play'));
    await select('Sleep timer', 'chapter');
    await say('timeupdate', { time: 590 });
    await ends();
    expect(button('Play')).toBeTruthy();
    await loaded();
    expect(audio().paused).toBe(true);
    expect(source()).toContain('part=2');
});

test('a file that failed for good says nothing of the one that plays by then', async () => {
    inFiles();
    await open();
    await loaded();
    await press(button('Play'));
    await say('timeupdate', { time: 250 });
    let refuse: (reason: Error) => void = () => undefined;
    mockAnswer = () =>
        new Promise((_, reject) => {
            refuse = reject;
        });
    await say('error', { error: { code: 2 }, ready: 1 });
    await press(button('Third'));
    await loaded();
    await act(async () => refuse(new Error('offline')));
    await settle();
    expect(button('Pause')).toBeTruthy();
    expect(host.querySelector('[role="alert"]')).toBeNull();
});

test('the way back is offered after a far jump and goes once somebody listens on', async () => {
    await open();
    await known();
    await say('timeupdate', { time: 20 });
    await press(button('Forward 30 seconds'));
    expect(() => button('Back to')).toThrow();
    await press(button('Third'));
    expect(button('Back to 0:50')).toBeTruthy();
    // Looking on from there does not forget where it began.
    await press(button('Second'));
    expect(button('Back to 0:50')).toBeTruthy();
    await say('timeupdate', { time: 901 });
    expect(() => button('Back to')).toThrow();
});
