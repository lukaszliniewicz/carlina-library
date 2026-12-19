import { describe, expect, test } from '@jest/globals';
import { editorAuthorPayload, readEditorAuthors } from '../editorAuthors';

describe('existing item contributor admission', () => {
    test.each([null, '', '0', 'Printed credit', 'Literal \\ Credit'])(
        'preserves the exact relationship credit %j and omits profile decoration',
        (credit) => {
            const source = Object.freeze({
                id: '42',
                name: 'Canonical name',
                role: 'EDITOR',
                display_name: credit,
                author_type: 'custom',
                slug: 'canonical-name',
                photo_url: false,
                network_user_name: '',
                network_user_id: '91',
                bio: 'Shared profile biography',
                arbitrary_profile_field: { retained: false },
            });
            const [author] = readEditorAuthors([source]);
            expect(author).toEqual({
                id: 42,
                name: 'Canonical name',
                role: 'EDITOR',
                display_name: credit,
                type: 'custom',
                slug: 'canonical-name',
                photo_url: '',
                network_user_name: '',
            });
            if (!author) throw new Error('Missing admitted author.');
            expect(editorAuthorPayload(author)).toEqual({
                author_id: 42,
                role: 'editor',
                display_name: credit,
            });
            expect(source.display_name).toBe(credit);
        },
    );
    test('does not infer a profile classification from a WordPress user link', () => {
        const [author] = readEditorAuthors([
            { id: 42, name: '', role: 'author', display_name: null, network_user_id: '91' },
        ]);
        expect(author).not.toHaveProperty('type');
        expect(author?.name).toBe('');
    });
    test.each([0, '0', '042', '42tail', ' 42', '42\n', true, 1.5, Number.MAX_SAFE_INTEGER + 1])(
        'refuses an unsupported canonical identity %j',
        (id) =>
            expect(() =>
                readEditorAuthors([{ id, name: 'Name', role: 'Author', display_name: null }]),
            ).toThrow(),
    );
    test.each([
        { id: 42, name: 'Name', role: 'Author' },
        { id: 42, name: [], role: 'Author', display_name: null },
        { id: 42, name: 'Name', author_role: 'Author', display_name: null },
        { id: 42, name: 'Name', role: 'Author', display_name: 0 },
        { id: 42, name: 'Name', role: 'Author', display_name: false },
        { id: 42, name: 'Name', role: 'Author', display_name: {} },
        null,
        [],
    ])('refuses malformed or unobserved relationship fields %j', (row) =>
        expect(() => readEditorAuthors([row])).toThrow(),
    );
    test('keeps staged by-name profile inputs while leaving their write admission to the backend', () => {
        const draft = {
            id: 0,
            name: 'New contributor',
            role: 'Author',
            display_name: null,
            type: 'custom',
            first_name: 'New',
            last_name: 'Contributor',
            bio: 'Explicitly imported biography',
        };
        expect(editorAuthorPayload(draft)).toEqual({ ...draft, author_id: 0, role: 'author' });
        expect(draft).not.toHaveProperty('author_id');
    });
    test('canonicalizes legacy stored labels and multi-word staged roles at the save boundary', () => {
        expect(editorAuthorPayload({ id: 42, name: 'Legacy', role: 'translation editor' })).toEqual(
            {
                author_id: 42,
                role: 'translation_editor',
                display_name: undefined,
            },
        );
        expect(
            editorAuthorPayload({ id: 0, name: 'Institution', role: 'Corporate author' }),
        ).toMatchObject({ author_id: 0, role: 'corporate_author' });
    });
    test('does not turn a supplied invalid selector into a by-name profile creation', () => {
        expect(editorAuthorPayload({ id: -1, name: 'Existing name', role: 'Author' })).toEqual({
            author_id: -1,
            role: 'author',
            display_name: undefined,
        });
    });
});
