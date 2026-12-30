import { act, type ReactElement, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { BioCreditLine, PhotoCreditLine } from '../Credits';
import PeopleLookupPanel from '../PeopleLookupPanel';
import PersonLookupDialog from '../PersonLookupDialog';
import { missing, readLook, readPhotoCredit, wayWords } from '../people';

type Request = { path: string; method?: string; data?: Record<string, unknown> };
const mockRequest = jest.fn<(options: Request) => Promise<unknown>>();
jest.mock('@wordpress/api-fetch', () => ({
    __esModule: true,
    default: (options: Request) => mockRequest(options),
}));
jest.mock('../../Modal', () => ({
    __esModule: true,
    default: ({
        title,
        onClose,
        children,
    }: {
        title: string;
        onClose: () => void;
        children: ReactNode;
    }) => (
        <div role="dialog" aria-label={title}>
            <button onClick={onClose}>Escape</button>
            {children}
        </div>
    ),
}));
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

const dahl = {
    wikidata: 'Q25161',
    label: 'Roald Dahl',
    description: 'British writer',
    born: '13 September 1916',
    died: '23 November 1990',
    occupations: ['novelist', 'screenwriter'],
    picture: {
        thumb: 'https://upload.wikimedia.org/dahl-250.jpg',
        by: 'Carl Van Vechten',
        licence: 'Public domain',
        licence_url: '',
        page: 'https://commons.wikimedia.org/wiki/File:Dahl.jpg',
    },
    bio: { text: 'Roald Dahl was a writer.', page: 'https://en.wikipedia.org/wiki/Roald_Dahl' },
    ways: ['name', 'isbn'],
};
const namesake = {
    ...dahl,
    wikidata: 'Q1',
    description: 'Norwegian rower',
    born: '',
    died: '',
    occupations: [],
    picture: null,
    bio: null,
    ways: ['name'],
};
const look = (has: Record<string, string> = {}, seen = 'mark-1') => ({
    name: 'Roald Dahl',
    has: { photo: '', bio: '', born: '', died: '', number: '', ...has },
    seen,
    candidates: [dahl, namesake],
});

let root: Root;
let host: HTMLDivElement;
const closed = jest.fn<(changed: boolean) => void>();
const text = () => host.textContent ?? '';
const show = (element: ReactElement) => act(async () => root.render(element));
const button = (label: string) => {
    const found = [...host.querySelectorAll('button')].find(
        (each) => (each.getAttribute('aria-label') ?? each.textContent) === label,
    );
    if (!found) throw new Error(`No button “${label}” in: ${text()}`);
    return found;
};
const press = (label: string) => act(async () => button(label).click());
const ticked = () =>
    [...host.querySelectorAll<HTMLInputElement>('input[type="checkbox"]')].map(
        ({ checked }) => checked,
    );
const dialog = (
    <PersonLookupDialog author={{ id: 5, name: 'Roald Dahl' }} waiting onClose={closed} />
);

beforeEach(() => {
    mockRequest.mockReset();
    closed.mockReset();
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
    jest.useRealTimers();
});

test('one picks a person, and what is empty is ticked to be filled', async () => {
    mockRequest.mockResolvedValueOnce(look({ bio: 'Our own words.' }));
    await show(dialog);
    // Whoever waits was looked up already.
    expect(mockRequest).toHaveBeenLastCalledWith({
        path: 'authors/5/lookup',
        method: 'POST',
        data: { suggested: true },
    });
    expect(text()).toContain('1916 to 1990; novelist, screenwriter');
    expect(text()).toContain('Has the same name, and wrote one of these books.');
    await press('Choose Roald Dahl, 1916 to 1990, British writer');
    // Photograph, biography, dates, number: only the text is there already.
    expect(ticked()).toEqual([true, false, true, true]);
    expect(text()).toContain('Now: Our own words.');
    expect(text()).toContain('Carl Van Vechten, Public domain');
    mockRequest.mockResolvedValueOnce({});
    await press('Take over what is ticked');
    expect(mockRequest).toHaveBeenLastCalledWith({
        path: 'authors/5/lookup/take',
        method: 'POST',
        data: { wikidata: 'Q25161', take: ['photo', 'dates', 'number'], seen: 'mark-1' },
    });
    expect(closed).toHaveBeenCalledWith(true);
});

test('somebody was faster: the new state is shown, and nothing is ticked over it', async () => {
    mockRequest.mockResolvedValueOnce(look());
    await show(dialog);
    await press('Choose Roald Dahl, 1916 to 1990, British writer');
    mockRequest.mockRejectedValueOnce({ code: 'people_changed', message: 'Changed meanwhile.' });
    mockRequest.mockResolvedValueOnce(look({ photo: 'https://library.example/a.jpg' }, 'mark-2'));
    await press('Take over what is ticked');
    expect(text()).toContain('Changed meanwhile.');
    expect(ticked()).toEqual([false, true, true, true]);
    expect(closed).not.toHaveBeenCalled();
    mockRequest.mockResolvedValueOnce({});
    await press('Take over what is ticked');
    expect(mockRequest.mock.lastCall?.[0].data).toMatchObject({ seen: 'mark-2' });
});

test('a suggestion can be put away, and an entry without anything new offers nothing', async () => {
    mockRequest.mockResolvedValueOnce(look());
    await show(dialog);
    mockRequest.mockResolvedValueOnce(null);
    await press('None of them');
    expect(mockRequest).toHaveBeenLastCalledWith({ path: 'authors/5/lookup', method: 'DELETE' });
    expect(closed).toHaveBeenCalledWith(true);
    const [, other] = readLook(look()).candidates;
    expect([...missing(other!, readLook(look({ number: 'Q1' })).has)]).toEqual([]);
});

/** A request whose answer the test gives when it likes. */
const later = () => {
    let answer: (value: unknown) => void = () => undefined;
    const request = new Promise<unknown>((resolve) => {
        answer = resolve;
    });
    return { request, answer: (value: unknown) => act(async () => answer(value)) };
};

test('the dialog stays while something is written, and says so once it is', async () => {
    mockRequest.mockResolvedValueOnce(look());
    await show(dialog);
    const away = later();
    mockRequest.mockReturnValueOnce(away.request);
    await press('None of them');
    expect(button('Close').disabled).toBe(true);
    await press('Escape');
    expect(closed).not.toHaveBeenCalled();
    await away.answer(null);
    expect(closed.mock.calls).toEqual([[true]]);
});

test('an answer after the dialog has gone closes nothing', async () => {
    mockRequest.mockResolvedValueOnce(look());
    await show(dialog);
    const away = later();
    mockRequest.mockReturnValueOnce(away.request);
    await press('None of them');
    await show(<p>Another page</p>);
    await away.answer(null);
    expect(closed).not.toHaveBeenCalled();
});

test('nobody found, and a service that does not answer, are said', async () => {
    mockRequest.mockResolvedValueOnce({ ...look(), candidates: [] });
    await show(dialog);
    expect(text()).toContain('Wikidata knows nobody by this name who fits.');
    act(() => root.unmount());
    root = createRoot(host);
    mockRequest.mockRejectedValueOnce(new Error('offline'));
    await show(dialog);
    expect(host.querySelector('[role="alert"]')?.textContent).toBe(
        'That did not work. Please try again.',
    );
});

const state = (overrides: Record<string, unknown> = {}) => ({
    state: 'idle',
    looked_at: 0,
    taken: 0,
    waiting: 0,
    none: 0,
    left: 1200,
    total: 0,
    suggestions: [],
    ...overrides,
});

test('an administrator starts and stops the look through everybody', async () => {
    jest.useFakeTimers();
    mockRequest.mockResolvedValueOnce(state());
    await show(<PeopleLookupPanel mayStart onChanged={() => undefined} />);
    expect(text()).toContain('1,200 authors to go.');
    mockRequest.mockResolvedValueOnce(state({ state: 'running', left: 1200 }));
    await press('Look everybody up');
    expect(mockRequest).toHaveBeenLastCalledWith({
        path: 'people-lookup',
        method: 'POST',
        data: { action: 'start' },
    });
    mockRequest.mockResolvedValueOnce(
        state({ state: 'paused', looked_at: 30, taken: 9, left: 1170 }),
    );
    await act(async () => {
        await jest.advanceTimersByTimeAsync(10000);
    });
    expect(text()).toContain('30 looked at, 9 filled in. 1,170 authors to go. Wikimedia asked');
    mockRequest.mockResolvedValueOnce(
        state({ state: 'stopped', looked_at: 30, taken: 9, left: 1170 }),
    );
    await press('Stop');
    expect(button('Go on')).toBeTruthy();
    const asked = mockRequest.mock.calls.length;
    await act(async () => {
        await jest.advanceTimersByTimeAsync(60000);
    });
    expect(mockRequest.mock.calls).toHaveLength(asked);
});

test('an answer that was asked for before Stop does not bring the run back', async () => {
    jest.useFakeTimers();
    mockRequest.mockResolvedValueOnce(state({ state: 'running' }));
    await show(<PeopleLookupPanel mayStart onChanged={() => undefined} />);
    const [poll, stop] = [later(), later()];
    mockRequest.mockReturnValueOnce(poll.request);
    await act(async () => {
        await jest.advanceTimersByTimeAsync(10000);
    });
    mockRequest.mockReturnValueOnce(stop.request);
    await press('Stop');
    const asked = mockRequest.mock.calls.length;
    await act(async () => {
        await jest.advanceTimersByTimeAsync(10000);
    });
    expect(mockRequest.mock.calls).toHaveLength(asked);
    await stop.answer(state({ state: 'stopped', looked_at: 30 }));
    await poll.answer(state({ state: 'running', looked_at: 29 }));
    expect(button('Go on').disabled).toBe(false);
    expect(text()).toContain('30 looked at');
});

test('a slow answer is waited for, and shown', async () => {
    jest.useFakeTimers();
    mockRequest.mockResolvedValueOnce(state({ state: 'running' }));
    await show(<PeopleLookupPanel mayStart onChanged={() => undefined} />);
    const slow = later();
    mockRequest.mockReturnValueOnce(slow.request);
    await act(async () => {
        await jest.advanceTimersByTimeAsync(35000);
    });
    expect(mockRequest.mock.calls).toHaveLength(2);
    await slow.answer(state({ state: 'running', looked_at: 40 }));
    expect(text()).toContain('40 looked at');
});

test('what somebody decides beside Stop is read once Stop has answered', async () => {
    const one = { id: 5, name: 'R. Dahl', slug: 'r-dahl', candidates: [dahl, namesake] };
    const before = { state: 'stopped', looked_at: 30, total: 1, waiting: 1, suggestions: [one] };
    mockRequest.mockResolvedValueOnce(state({ ...before, state: 'running' }));
    await show(<PeopleLookupPanel mayStart onChanged={() => undefined} />);
    const stop = later();
    mockRequest.mockReturnValueOnce(stop.request);
    await press('Stop');
    mockRequest.mockResolvedValueOnce(look()).mockResolvedValueOnce(null);
    await press('Who is R. Dahl?');
    await press('None of them');
    expect(text()).toContain('1 person to pick');
    mockRequest.mockResolvedValueOnce(state({ state: 'stopped', looked_at: 30 }));
    await stop.answer(state(before));
    expect(text()).not.toContain('to pick');
});

test('who may not start it still picks among the suggestions', async () => {
    const changed = jest.fn();
    const one = { id: 5, name: 'R. Dahl', slug: 'r-dahl', candidates: [dahl, namesake] };
    mockRequest.mockResolvedValueOnce(state({ total: 31, waiting: 31, suggestions: [one] }));
    await show(<PeopleLookupPanel mayStart={false} onChanged={changed} />);
    expect(text()).toContain('31 people to pick');
    expect(text()).not.toContain('Look everybody up');
    mockRequest.mockResolvedValueOnce(look());
    await press('Who is R. Dahl?');
    mockRequest.mockResolvedValueOnce(null).mockResolvedValueOnce(state());
    await press('None of them');
    expect(changed).toHaveBeenCalledTimes(1);
    expect(text()).not.toContain('people to pick');
});

test('credit and licence are links, and a changed text is only based on the article', async () => {
    const credit = {
        title: 'Roald <Dahl>',
        page: 'https://en.wikipedia.org/wiki/Roald_Dahl',
        licence: 'CC BY-SA 4.0',
        licence_url: 'https://creativecommons.org/licenses/by-sa/4.0/',
        changed: false,
    };
    await show(
        <>
            <PhotoCreditLine credit={readPhotoCredit({ ...dahl.picture, page: 'javascript:1' })!} />
            <BioCreditLine credit={credit} />
            <BioCreditLine credit={{ ...credit, changed: true }} />
        </>,
    );
    const lines = [...host.querySelectorAll('p')].map((line) => line.textContent);
    expect(lines).toEqual([
        'Photograph: Carl Van Vechten, Public domain',
        'From the article Roald Dahl in Wikipedia, CC BY-SA 4.0',
        'Based on the article Roald Dahl in Wikipedia, CC BY-SA 4.0',
    ]);
    expect([...host.querySelectorAll('a')].map((link) => link.href)).toEqual([
        credit.page,
        credit.licence_url,
        credit.page,
        credit.licence_url,
    ]);
    expect(wayWords(['isbn'])).toBe('Wrote one of these books, under another form of the name.');
});
