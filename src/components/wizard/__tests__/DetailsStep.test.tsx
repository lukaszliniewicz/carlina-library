import { act, useState, type Dispatch, type SetStateAction } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, it, jest } from '@jest/globals';
import DetailsStep, { type DetailsStepDraft } from '../DetailsStep';
import { editorType } from '../../form/test-fixtures/editorTypeFixtures';
import { commentSettingsFixture } from '../../comments/commentTestFixture';
import { libraryRestTransport } from '../../../utils/libraryRestTransport';

const mockSettings = commentSettingsFixture({
    rest_url: '/parent-api/',
    rest_nonce: 'details-owner',
});
jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../../utils/libraryRestTransport', () => ({ libraryRestTransport: jest.fn() }));
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
jest.mock('../../form/AuthorRepeater', () => ({ __esModule: true, default: () => null }));
jest.mock('../../form/SmartFileUploader', () => ({ __esModule: true, default: () => null }));
jest.mock('../../form/RichTextEditor', () => ({
    __esModule: true,
    default: ({
        value,
        ariaLabel,
        onChange,
    }: {
        value: string;
        ariaLabel: string;
        onChange: (value: string) => void;
    }) => (
        <textarea
            aria-label={ariaLabel}
            value={value}
            onChange={(event) => onChange(event.target.value)}
        />
    ),
}));
jest.mock('../../form/LanguagePicker', () => ({
    __esModule: true,
    default: ({
        value,
        label,
        onChange,
    }: {
        value: string;
        label: string;
        onChange: (value: string) => void;
    }) => (
        <input
            aria-label={label}
            value={value}
            onChange={(event) => onChange(event.target.value)}
        />
    ),
}));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
type Draft = DetailsStepDraft & { retained: { marker: string } };
const makeDraft = (): Draft => ({
    title: 'Original title',
    description: 'Original description',
    parent_id: '',
    type_term_id: '7',
    language: 'en',
    is_recommendation: false,
    recommendation_kind: 'community',
    recommendation_provider_name: '',
    recommendation_provider_url: '',
    recommendation_editorial_note: '',
    submission_reason: '',
    publisher: 'Existing publisher',
    extra_data: { opaque: { keep: [0, false, null] } },
    retained: { marker: 'Keep' },
});
const types = [
    editorType({ id: 7, slug: 'chapter', logical_archetype: 'unit' }),
    editorType({
        id: 8,
        slug: 'book',
        logical_archetype: 'singular',
        type_config: { capabilities: ['google_books_import'] },
    }),
    editorType({ id: 9, slug: 'issue', logical_archetype: 'unit' }),
];
const originalSettings = window.freeLibrarySettings;
const transport = jest.mocked(libraryRestTransport);
const response = (data: unknown) => ({ ok: true, status: 200, data, headers: { get: () => null } });
const onBookSearch = jest.fn();
let root: Root;
let mount: HTMLDivElement;
let initial: Draft;
let current: Draft;
let setCurrent: Dispatch<SetStateAction<Draft>>;
let defer: boolean;
let pending: SetStateAction<Draft>[];
function Fixture() {
    const [data, setData] = useState(initial);
    current = data;
    setCurrent = setData;
    const change: Dispatch<SetStateAction<Draft>> = (update) => {
        if (defer) pending.push(update);
        else setData(update);
    };
    return (
        <DetailsStep
            formData={data}
            setFormData={change}
            authors={[]}
            setAuthors={() => {}}
            types={types}
            onOpenBookSearch={onBookSearch}
            onOpenArticleSearch={() => {}}
        />
    );
}
const render = () =>
    act(async () => {
        root.render(<Fixture />);
    });
const input = (label: string) => {
    const node = Array.from(
        mount.querySelectorAll<HTMLInputElement | HTMLTextAreaElement>('input,textarea'),
    ).find(
        (element) =>
            element.getAttribute('aria-label') === label ||
            Array.from(mount.querySelectorAll('label')).some(
                (name) => name.htmlFor === element.id && name.textContent?.trim().startsWith(label),
            ),
    );
    if (!node) throw new Error(`Missing field ${label}`);
    return node;
};
const fill = (label: string, value: string) =>
    act(async () => {
        const node = input(label),
            proto =
                node instanceof HTMLTextAreaElement
                    ? HTMLTextAreaElement.prototype
                    : HTMLInputElement.prototype;
        Object.getOwnPropertyDescriptor(proto, 'value')!.set!.call(node, value);
        node.dispatchEvent(new Event('input', { bubbles: true }));
    });
const commit = () =>
    act(async () => {
        defer = false;
        const updates = pending;
        pending = [];
        for (const update of updates) setCurrent(update);
    });
const search = async (publisher: string) => {
    transport.mockResolvedValueOnce(response([{ id: 12, title: 'Chosen parent', publisher }]));
    await fill('Parent Item', 'Native');
    await act(async () => {
        jest.advanceTimersByTime(300);
    });
    const node = mount.querySelector<HTMLButtonElement>('[role="option"]');
    if (!node) throw new Error('Missing parent choice');
    await act(async () => node.click());
};
beforeEach(() => {
    jest.useFakeTimers();
    jest.clearAllMocks();
    defer = false;
    pending = [];
    initial = makeDraft();
    window.freeLibrarySettings = { ...mockSettings };
    transport.mockImplementation(async ({ path }) =>
        response(
            path.startsWith('items/')
                ? {
                      id: Number(path.slice(6)),
                      title: 'Chosen parent',
                      publisher: 'Native publisher',
                  }
                : [],
        ),
    );
    mount = document.createElement('div');
    document.body.appendChild(mount);
    root = createRoot(mount);
});
afterEach(() => {
    act(() => root.unmount());
    mount.remove();
    window.freeLibrarySettings = originalSettings;
    jest.clearAllTimers();
    jest.useRealTimers();
});

it('composes ordinary fields before a controlled parent commits and retains unowned data', async () => {
    await render();
    defer = true;
    await fill('Title', 'New title');
    await fill('Language', 'pl');
    await fill('Description', 'New description');
    await commit();
    expect(current).toMatchObject({
        title: 'New title',
        language: 'pl',
        description: 'New description',
        publisher: 'Existing publisher',
        retained: { marker: 'Keep' },
        extra_data: { opaque: { keep: [0, false, null] } },
    });
});
it('keeps the autofill button and its focus across ordinary draft renders', async () => {
    initial.type_term_id = '8';
    await render();
    const button = Array.from(mount.querySelectorAll('button')).find((node) =>
        node.textContent?.includes('Search / Import Book'),
    )!;
    button.focus();
    await act(async () =>
        setCurrent((previous) => ({ ...previous, title: 'Changed independently' })),
    );
    expect(mount.contains(button)).toBe(true);
    expect(button.ownerDocument.activeElement).toBe(button);
    await act(async () => button.click());
    expect(onBookSearch).toHaveBeenCalledTimes(1);
});
it.each(['Native publisher', ''])(
    'applies a parent and its established %p publisher behavior in one current update',
    async (publisher) => {
        await render();
        defer = true;
        await search(publisher);
        await fill('Title', 'Composed title');
        await commit();
        expect(current.parent_id).toBe(12);
        expect(current.publisher).toBe(publisher || 'Existing publisher');
        expect(current.title).toBe('Composed title');
        const remove = mount.querySelector<HTMLButtonElement>('[aria-label="Remove parent item"]')!;
        await act(async () => remove.click());
        expect(current.parent_id).toBe('');
        expect(input('Parent Item').ownerDocument.activeElement).toBe(input('Parent Item'));
        expect(current.publisher).toBe(publisher || 'Existing publisher');
        expect(current.retained).toEqual({ marker: 'Keep' });
    },
);
it.each(['type', 'parent'])(
    'refuses a deferred parent selection after its %s context changed',
    async (changed) => {
        await render();
        defer = true;
        await search('Selected publisher');
        await act(async () =>
            setCurrent((previous) => ({
                ...previous,
                ...(changed === 'type' ? { type_term_id: '9' } : { parent_id: 13 }),
            })),
        );
        await commit();
        expect(current.parent_id).toBe(changed === 'type' ? '' : 13);
        expect(current.publisher).toBe('Existing publisher');
    },
);
