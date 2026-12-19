import { act, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { describe, expect, it, jest } from '@jest/globals';
import AuthorRepeater, { type Author } from '../AuthorRepeater';
import { editorType } from '../test-fixtures/editorTypeFixtures';
import type { AuthorSelection } from '../../../utils/authorRecords';
import type { AuthorProfileResult } from '../../modals/authorProfileDraft';

function required<T>(value: T | undefined | null): T {
    if (value === undefined || value === null)
        throw new Error('Missing AuthorRepeaterSelection fixture value.');
    return value;
}

const mockNotify = jest.fn();
let mockSelection: AuthorSelection;
jest.mock('../../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ notify: mockNotify }),
}));
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
let mockProfileSaved: AuthorProfileResult;
let mockProfileCallback: ((profile: AuthorProfileResult) => void) | null = null;
jest.mock('../../modals/EditAuthorModal', () => ({
    __esModule: true,
    default: ({
        authorSlug,
        onSuccess,
        onClose,
    }: {
        authorSlug: string;
        onSuccess: (profile: AuthorProfileResult) => void;
        onClose: () => void;
    }) => {
        mockProfileCallback = onSuccess;
        return (
            <button
                type="button"
                data-profile-slug={authorSlug}
                onClick={() => {
                    onSuccess(mockProfileSaved);
                    onClose();
                }}
            >
                Accept profile
            </button>
        );
    },
}));
jest.mock('../../modals/EditItemAuthorNameModal', () => ({
    __esModule: true,
    default: () => null,
}));
jest.mock('../../modals/AuthorPickerModal', () => ({
    __esModule: true,
    default: ({
        isOpen,
        onSelect,
        onClose,
    }: {
        isOpen: boolean;
        onSelect: (value: AuthorSelection) => void;
        onClose: () => void;
    }) =>
        isOpen ? (
            <button
                type="button"
                onClick={() => {
                    onSelect(mockSelection);
                    onClose();
                }}
            >
                Choose profile
            </button>
        ) : null,
}));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

describe('author selection integration', () => {
    it('does not use the unsaved zero ID as a shared identity, while refusing a repeated canonical ID', async () => {
        mockNotify.mockClear();
        const mount = document.createElement('div');
        document.body.appendChild(mount);
        const root = createRoot(mount);
        const Editor = () => {
            const [authors, setAuthors] = useState<Author[]>([]);
            return (
                <>
                    <AuthorRepeater authors={authors} onChange={setAuthors} />
                    <output>{JSON.stringify(authors)}</output>
                </>
            );
        };
        const choose = async (value: AuthorSelection) => {
            mockSelection = value;
            const add = Array.from(mount.querySelectorAll('button')).find((node) =>
                node.textContent?.includes('Add New'),
            )!;
            await act(async () => add.click());
            const select = Array.from(mount.querySelectorAll('button')).find(
                (node) => node.textContent === 'Choose profile',
            )!;
            await act(async () => select.click());
        };
        try {
            await act(async () => root.render(<Editor />));
            await choose({ id: 0, name: 'First custom name', author_type: 'custom' });
            await choose({ id: 0, name: 'Second custom name', author_type: 'custom' });
            const linked = {
                id: 11,
                name: 'Linked name',
                slug: 'linked',
                photo_url: '',
                network_user_name: '',
            };
            await choose(linked);
            await choose(linked);
            const authors = JSON.parse(mount.querySelector('output')!.textContent!) as Author[];
            expect(authors.map((author) => author.name)).toEqual([
                'First custom name',
                'Second custom name',
                'Linked name',
            ]);
            expect(required(authors[0]).type).toBe('custom');
            expect(required(authors[2])).toMatchObject({ id: 11, slug: 'linked', role: 'author' });
            expect(required(authors[2]).type).toBeUndefined();
            expect(mockNotify).toHaveBeenCalledTimes(1);
        } finally {
            act(() => root.unmount());
            mount.remove();
        }
    });
});

describe('contributor role values', () => {
    it('stores canonical option values while legacy stored labels still select their display label', async () => {
        const mount = document.createElement('div');
        document.body.appendChild(mount);
        const root = createRoot(mount);
        const type = editorType({
            id: 7,
            allowed_roles: 'Author,Editor,Translation editor,Corporate author',
        });
        const original: Author[] = [
            { id: 42, name: 'Legacy label', role: 'translation editor' },
            { id: 43, name: 'Institution', role: 'corporate_author' },
            { id: 0, name: 'Draft', role: 'Author' },
        ];
        const Editor = () => {
            const [authors, setAuthors] = useState(original);
            return (
                <>
                    <AuthorRepeater
                        authors={authors}
                        onChange={setAuthors}
                        selectedTypeId={7}
                        allTypes={[type]}
                    />
                    <output>{JSON.stringify(authors)}</output>
                </>
            );
        };
        try {
            await act(async () => root.render(<Editor />));
            const selects = Array.from(
                mount.querySelectorAll<HTMLSelectElement>('select[aria-label="Select Role"]'),
            );
            expect(selects).toHaveLength(3);
            const options = Array.from(required(selects[0]).options);
            expect(options.map((option) => option.value)).toEqual(
                expect.arrayContaining([
                    'author',
                    'editor',
                    'translator',
                    'translation_editor',
                    'corporate_author',
                ]),
            );
            expect(
                options.find((option) => option.value === 'translation_editor')?.textContent,
            ).toBe('Translation editor');
            expect(required(selects[0]).value).toBe('translation_editor');
            expect(required(selects[0]).selectedOptions[0]?.textContent).toBe('Translation editor');
            expect(required(selects[1]).value).toBe('corporate_author');
            expect(required(selects[2]).value).toBe('author');
            await act(async () => {
                required(selects[0]).value = 'editor';
                required(selects[0]).dispatchEvent(new Event('change', { bubbles: true }));
            });
            const authors = JSON.parse(
                required(mount.querySelector('output')?.textContent),
            ) as Author[];
            expect(required(authors[0]).role).toBe('editor');
        } finally {
            act(() => root.unmount());
            mount.remove();
        }
    });
    it('stores the canonical default role when adding an author', async () => {
        const mount = document.createElement('div');
        document.body.appendChild(mount);
        const root = createRoot(mount);
        const type = editorType({ id: 7, allowed_roles: 'Corporate author,Author' });
        const Editor = () => {
            const [authors, setAuthors] = useState<Author[]>([]);
            return (
                <>
                    <AuthorRepeater
                        authors={authors}
                        onChange={setAuthors}
                        selectedTypeId={7}
                        allTypes={[type]}
                    />
                    <output>{JSON.stringify(authors)}</output>
                </>
            );
        };
        try {
            await act(async () => root.render(<Editor />));
            mockSelection = { id: 0, name: 'Institution', author_type: 'custom' };
            const add = Array.from(mount.querySelectorAll('button')).find((node) =>
                node.textContent?.includes('Add New'),
            )!;
            await act(async () => add.click());
            const select = Array.from(mount.querySelectorAll('button')).find(
                (node) => node.textContent === 'Choose profile',
            )!;
            await act(async () => select.click());
            const authors = JSON.parse(
                required(mount.querySelector('output')?.textContent),
            ) as Author[];
            expect(required(authors[0]).role).toBe('corporate_author');
        } finally {
            act(() => root.unmount());
            mount.remove();
        }
    });
});

describe('canonical profile save completion', () => {
    it.each([
        ['Ada Lovelace', 'Augusta Lovelace'],
        ['Printed Ada', 'Printed Ada'],
        [undefined, undefined],
        [null, null],
        ['', ''],
        ['0', '0'],
    ])(
        'updates a renamed profile by ID and preserves credit %s',
        async (credit, expectedCredit) => {
            const mount = document.createElement('div');
            document.body.appendChild(mount);
            const root = createRoot(mount);
            const original: Author[] = [
                {
                    id: 42,
                    slug: 'ada',
                    name: 'Ada Lovelace',
                    ...(credit === undefined ? {} : { display_name: credit }),
                    role: 'Editor',
                    type: 'network',
                },
                { id: 0, name: 'Unsaved author', role: 'Author' },
                { id: 43, slug: 'other', name: 'Other author', role: 'Translator' },
            ];
            mockProfileSaved = {
                id: 42,
                slug: 'augusta-lovelace',
                name: 'Augusta Lovelace',
                ...(credit === undefined ? {} : { author_type: 'custom' }),
                photo_url: 'https://example.test/author.jpg',
                network_user_name: '',
            };
            const Editor = () => {
                const [authors, setAuthors] = useState(original);
                return (
                    <>
                        <AuthorRepeater authors={authors} onChange={setAuthors} />
                        <output>{JSON.stringify(authors)}</output>
                    </>
                );
            };
            const edit = () =>
                required(mount.querySelector<HTMLButtonElement>('[title="Edit Global Profile"]'));
            try {
                await act(async () => root.render(<Editor />));
                await act(async () => edit().click());
                expect(
                    mount.querySelector('[data-profile-slug]')?.getAttribute('data-profile-slug'),
                ).toBe('ada');
                await act(async () =>
                    required(mount.querySelector<HTMLButtonElement>('[data-profile-slug]')).click(),
                );
                expect(JSON.parse(required(mount.querySelector('output')?.textContent))).toEqual([
                    {
                        ...original[0],
                        name: 'Augusta Lovelace',
                        slug: 'augusta-lovelace',
                        ...(expectedCredit === undefined ? {} : { display_name: expectedCredit }),
                        photo_url: mockProfileSaved.photo_url,
                        type: credit === undefined ? 'network' : 'custom',
                    },
                    original[1],
                    original[2],
                ]);
                await act(async () => edit().click());
                expect(
                    mount.querySelector('[data-profile-slug]')?.getAttribute('data-profile-slug'),
                ).toBe('augusta-lovelace');
            } finally {
                act(() => root.unmount());
                mount.remove();
            }
        },
    );
    it('does not restore removed rows from an earlier profile completion', async () => {
        const mount = document.createElement('div');
        document.body.appendChild(mount);
        const root = createRoot(mount);
        let replaceRows: ((rows: Author[]) => void) | null = null;
        const changed = jest.fn();
        const remaining: Author[] = [{ id: 43, name: 'Current author', role: 'Author' }];
        const Editor = () => {
            const [authors, setAuthors] = useState<Author[]>([
                { id: 42, name: 'Ada Lovelace', slug: 'ada', role: 'Author' },
            ]);
            replaceRows = setAuthors;
            return (
                <>
                    <AuthorRepeater
                        authors={authors}
                        onChange={(next) => {
                            changed(next);
                            setAuthors(next);
                        }}
                    />
                    <output>{JSON.stringify(authors)}</output>
                </>
            );
        };
        try {
            await act(async () => root.render(<Editor />));
            await act(async () =>
                required(
                    mount.querySelector<HTMLButtonElement>('[title="Edit Global Profile"]'),
                ).click(),
            );
            const previousCompletion = required(mockProfileCallback);
            act(() => required(replaceRows)(remaining));
            act(() =>
                previousCompletion({
                    id: 42,
                    name: 'Augusta Lovelace',
                    slug: 'augusta-lovelace',
                    photo_url: '',
                    network_user_name: '',
                }),
            );
            expect(changed).not.toHaveBeenCalled();
            expect(JSON.parse(required(mount.querySelector('output')?.textContent))).toEqual(
                remaining,
            );
        } finally {
            act(() => root.unmount());
            mount.remove();
        }
    });
});
