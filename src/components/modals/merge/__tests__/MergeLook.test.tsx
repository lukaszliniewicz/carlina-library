import { act, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { libraryRestTransport } from '../../../../utils/libraryRestTransport';
import MergeAuthorsModal from '../../MergeAuthorsModal';
import { bestToKeep, inCourses, isMergeLook, type MergeLook } from '../mergeLook';
import { lookedAt, mergeLook, STATE } from '../../test-fixtures/mergeLookFixtures';

const restUrl = `${window.location.origin}/wp-json/free-library/v1/`;
const mockSettings = { is_logged_in: true, user_id: 17, rest_nonce: 'n', rest_url: restUrl };
const mockConfirm = jest.fn<() => Promise<boolean>>();
jest.mock('../../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../../../utils/libraryRestTransport', () => ({ libraryRestTransport: jest.fn() }));
jest.mock('../../../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ notify: jest.fn(), confirm: mockConfirm }),
}));
jest.mock('../../../Modal', () => ({
    __esModule: true,
    default: ({ children }: { children: ReactNode }) => <section>{children}</section>,
}));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

type Options = Parameters<typeof libraryRestTransport>[0];
type Asked = {
    dry_run?: true;
    primary_id: number;
    merge_ids: number[];
    make_pseudonyms: boolean;
    expected_state?: string;
};
const transport = jest.mocked(libraryRestTransport);
const reply = (data: unknown, status = 200) => ({
    ok: status < 300,
    status,
    data,
    headers: { get: () => null },
});
const originalSettings = window.freeLibrarySettings;
const merged = jest.fn();
let host: HTMLDivElement;
let root: Root;
let asked: Asked[];
let writes: Asked[];
let answer: (question: Asked) => ReturnType<typeof reply>;
let write: () => ReturnType<typeof reply>;

const elm = lookedAt(5, 'Josiah Elm Carter', { works: 2, has_bio: true, born: '1880' });
const initials = lookedAt(9, 'J. E. Carter', { entries: 7, aliases: ['Carter, J.'] });
const look = (question: Asked, more: Partial<MergeLook> = {}) =>
    mergeLook(question.primary_id === 5 ? [elm, initials] : [initials, elm], more);
const show = async (people: { id: number; name: string }[] = [initials, elm]) =>
    act(async () =>
        root.render(
            <MergeAuthorsModal
                isOpen
                authorsToMerge={people.map(({ id, name }) => ({ id, name }))}
                onClose={jest.fn()}
                onSuccess={merged}
                isCurrentScope={() => true}
            />,
        ),
    );
const button = (label: string) => {
    const found = [...host.querySelectorAll('button')].find(
        (each) => each.textContent === label || each.getAttribute('aria-label') === label,
    );
    if (!found) throw new Error(`Missing ${label}`);
    return found;
};
const chosen = () => host.querySelector<HTMLInputElement>('input[type="radio"]:checked')?.value;

beforeEach(() => {
    window.freeLibrarySettings = { ...mockSettings } as NonNullable<
        typeof window.freeLibrarySettings
    >;
    asked = [];
    writes = [];
    answer = (question) => reply(look(question));
    write = () => reply({ primary_author: { id: 5 } });
    merged.mockReset();
    mockConfirm.mockReset().mockResolvedValue(true);
    transport.mockReset().mockImplementation(async (options: Options) => {
        if (options.path.startsWith('authors?'))
            return reply([
                {
                    id: 12,
                    name: 'Elm, Josiah',
                    slug: 'elm',
                    author_type: 'custom',
                    entity_type: 'person',
                    is_structured: false,
                    photo_url: '',
                },
            ]);
        const question = options.data as unknown as Asked;
        if (question.dry_run) {
            asked.push(question);
            return answer(question);
        }
        writes.push(question);
        return write();
    });
    host = document.createElement('div');
    document.body.append(host);
    root = createRoot(host);
});
afterEach(() => {
    jest.useRealTimers();
    act(() => root.unmount());
    host.remove();
    window.freeLibrarySettings = originalSettings;
});

test('proposes the record that speaks most for staying and tells the people apart', async () => {
    await show();
    // The name that is written out, once the server has said more about both.
    expect(asked.map(({ primary_id: id }) => id)).toEqual([9, 5]);
    expect(chosen()).toBe('5');
    expect(host.textContent).toContain('7 papers and chapters');
    expect(host.textContent).toContain('Also known as: Carter, J.');
    expect(host.textContent).toContain('2 works · 1880– · As printed · has a biography');
});

test('asks again for another choice and merges with exactly what was shown', async () => {
    await show();
    write = () => reply({ primary_author: { id: 9 } });
    await act(async () => host.querySelector<HTMLInputElement>('input[value="9"]')?.click());
    await act(async () => host.querySelector<HTMLInputElement>('[id$="keep-names"]')?.click());
    expect(asked.slice(2)).toEqual([
        { dry_run: true, primary_id: 9, merge_ids: [5], make_pseudonyms: true },
        { dry_run: true, primary_id: 9, merge_ids: [5], make_pseudonyms: false },
    ]);
    expect(writes).toEqual([]);
    await act(async () => button('Merge Selected').click());
    expect(writes).toEqual([
        { primary_id: 9, merge_ids: [5], make_pseudonyms: false, expected_state: STATE },
    ]);
    expect(merged).toHaveBeenCalledTimes(1);
});

test('shows what changes, what is taken over and what is gone', async () => {
    const item = { id: 3, title: 'A Journal', url: 'https://library.test/item/3', edit_url: null };
    answer = (question) =>
        reply(
            look(question, {
                works: {
                    total: 3,
                    hidden: 1,
                    rows: [{ item, role: 'author', before: 'J. Carter', after: 'J. E. Carter' }],
                },
                contents: {
                    total: 7,
                    lists: 2,
                    hidden: 0,
                    rows: [{ item, label: 'On Reading', printed: 'J. E. C.', draft: true }],
                },
                together: [{ item, role: 'author' }],
                taken: [
                    { what: 'born', from: 9, value: '1880' },
                    { what: 'identifier', from: 9, value: 'isni: 000000012150090X' },
                ],
                lost: [{ what: 'bio', from: 9, value: 'A short life.' }],
                against: ['both_confirmed'],
                elsewhere: { lms_course_contributors: { rows: 2, target_author_id: 9 } },
            }),
        );
    await show();
    const text = host.textContent ?? '';
    for (const part of [
        '3 works are then credited to Josiah Elm Carter.',
        'J. Carter becomes J. E. Carter',
        'Both are named in the same role here, one of the two goes: A Journal',
        '7 papers and chapters lead to the remaining person.',
        'On Reading (J. E. C.), A Journal (Draft)',
        'Courses name them in 2 places.',
        '1 of these is in a private item of somebody else and is not listed.',
        'Year of birth: 1880',
        'ISNI: 0000 0001 2150 090X',
        'Biography: A short life.',
        'Both are marked as confirmed.',
    ])
        expect(text).toContain(part);
    expect(text.indexOf('Taken over')).toBeLessThan(text.indexOf('Gone afterwards'));
});

test('does not merge what the server refuses, and says why', async () => {
    answer = (question) =>
        reply(
            look(question, {
                refused: { code: 'author_merge_different_accounts', message: 'Two accounts.' },
            }),
        );
    await show();
    expect(host.querySelector('[role="alert"]')?.textContent).toBe('Two accounts.');
    expect(button('Merge Selected').disabled).toBe(true);
});

test('looks again when something changed in between, and has merged nothing', async () => {
    await show();
    write = () => reply({ code: 'author_merge_changed', message: 'x', data: { status: 409 } }, 409);
    const before = asked.length;
    await act(async () => button('Merge Selected').click());
    expect(host.textContent).toContain('Nothing was merged. Look again');
    expect(asked).toHaveLength(before + 1);
    expect(merged).not.toHaveBeenCalled();
    write = () => reply({ primary_author: { id: 5 } });
    await act(async () => button('Merge Selected').click());
    expect(merged).toHaveBeenCalledTimes(1);
});

test('without an answer nothing can be merged, and the question can be put again', async () => {
    answer = () => reply({ code: 'rest_forbidden', message: 'Not for you.' }, 403);
    await show();
    expect(host.textContent).toContain('Not for you.');
    expect(button('Merge Selected').disabled).toBe(true);
    answer = (question) => reply(look(question));
    await act(async () => button('Try again').click());
    expect(button('Merge Selected').disabled).toBe(false);
});

test('finds a second record under a name that no list shows beside the first', async () => {
    jest.useFakeTimers();
    answer = () => reply(mergeLook([elm, lookedAt(12, 'Elm, Josiah')]));
    await show([elm]);
    expect(asked).toEqual([]);
    expect(host.textContent).toContain('Look for the second record of this person');
    const input = host.querySelector<HTMLInputElement>('input[type="search"]');
    const setter = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set;
    await act(async () => {
        setter?.call(input, 'elm');
        input?.dispatchEvent(new Event('input', { bubbles: true }));
    });
    await act(async () => jest.advanceTimersByTime(400));
    await act(async () => button('Add Elm, Josiah').click());
    expect(asked).toEqual([
        { dry_run: true, primary_id: 5, merge_ids: [12], make_pseudonyms: true },
    ]);
});

test('gives records of one name their number, and is not stopped by those already there', async () => {
    jest.useFakeTimers();
    const twins = [21, 22].map((id) => lookedAt(id, 'Anna Smith'));
    answer = ({ primary_id: first }) =>
        reply(mergeLook(first === 21 ? twins : [...twins].reverse()));
    const usual = transport.getMockImplementation()!;
    transport.mockImplementation(async (options: Options) => {
        if (!options.path.startsWith('authors?')) return usual(options);
        const most = Number(new URLSearchParams(options.path.split('?')[1]).get('per_page'));
        return reply(
            [21, 22, 23, 24, 25, 26, 27, 28, 29, 30, 31, 32].slice(0, most).map((id) => ({
                id,
                name: 'Anna Smith',
                slug: `anna-smith-${id}`,
                author_type: 'custom',
                entity_type: 'person',
                is_structured: false,
                photo_url: '',
            })),
        );
    });
    await show(twins);
    expect([...host.querySelectorAll('li label strong')].map((each) => each.textContent)).toEqual([
        'Anna Smith (#21)',
        'Anna Smith (#22)',
    ]);
    const search = host.querySelector<HTMLInputElement>('input[type="search"]')!;
    await act(async () => {
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')!.set!.call(
            search,
            'Anna Smith',
        );
        search.dispatchEvent(new Event('input', { bubbles: true }));
    });
    await act(async () => {
        await jest.advanceTimersByTimeAsync(400);
    });
    // Eight others, although the two of the comparison come first.
    expect(host.querySelectorAll('button[aria-label^="Add "]')).toHaveLength(8);
    expect(button('Add Anna Smith (#30)')).toBeTruthy();
});

test('says so when more people are to be compared than can be', async () => {
    await show(Array.from({ length: 102 }, (_, index) => lookedAt(index + 1, `Name ${index}`)));
    expect(asked).toHaveLength(0);
    expect(host.querySelector('[role="alert"]')?.textContent).toBe(
        'At most 101 records can be compared at once.',
    );
});

test('an account, a full name, certainty, then the number of works decide who is proposed', () => {
    const many = lookedAt(1, 'Ann', { works: 9 });
    const probable = lookedAt(2, 'Ben', { certainty: 'probable' });
    const account = lookedAt(3, 'C.', { network: true });
    expect(bestToKeep([many, probable, account])).toBe(3);
    expect(bestToKeep([many, probable])).toBe(2);
    expect(bestToKeep([lookedAt(7, 'Dora'), many])).toBe(1);
    expect(bestToKeep([lookedAt(7, 'Dora'), lookedAt(4, 'Eve')])).toBe(4);
    expect(
        bestToKeep([lookedAt(3, 'J. B. Carter', { certainty: 'probable', works: 9 }), many]),
    ).toBe(1);
    expect(bestToKeep([lookedAt(3, 'JB Carter'), lookedAt(8, 'Josiah Carter')])).toBe(8);
    expect(bestToKeep([])).toBeNull();
});

test('admits only whole answers and counts courses only where there are some', () => {
    const whole = mergeLook([elm, initials]);
    expect(isMergeLook(whole)).toBe(true);
    for (const broken of [
        null,
        { ...whole, state: 'short' },
        { ...whole, people: [{ id: 1 }] },
        { ...whole, works: { total: 1, hidden: 0, rows: [{}] } },
        { ...whole, contents: undefined },
        { ...whole, lost: [{ what: 'bio' }] },
        { ...whole, refused: 'no' },
    ])
        expect(isMergeLook(broken)).toBe(false);
    expect(inCourses({ a: { rows: 2 }, b: { rows: 1 }, c: 'x' })).toBe(3);
    expect(inCourses([])).toBe(0);
});
