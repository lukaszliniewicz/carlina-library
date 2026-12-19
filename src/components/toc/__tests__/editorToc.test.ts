import { expect, test } from '@jest/globals';
import { readEditorTocReferences, readEditorTocState, tocValidationMessage } from '../editorToc';
import { editorEntry, editorState } from '../test-fixtures/editorTocFixtures';
import { toTocDraftEntries, type TocEntry } from '../types';

test('copies bounded editable fields without treating computed metadata as write fields', () => {
    const source = editorState();
    source.draft!.entries[0]!.contributors = [
        {
            name: '',
            role: 'editor',
            author_id: 31,
            display_name: 'Printed credit',
            author_name: 'Canonical name',
            author_slug: 'canonical',
            author_url: '/authors/canonical',
        },
    ];
    source.draft!.entries[0]!.reader_path = '/reader/11?toc=opaque';
    source.draft!.entries[0]!.children = [editorEntry(2)];
    const model = readEditorTocState(source, 11);
    source.draft!.entries[0]!.children[0]!.label = 'Later input mutation';
    expect(model.draft!.entries[0]!.children[0]!.label).toBe('Chapter 2');
    expect(model.draft!.entries[0]).not.toHaveProperty('reader_path');
    expect(toTocDraftEntries(model.draft!.entries)[0]!.contributors).toEqual([
        { name: '', role: 'editor', author_id: 31, display_name: 'Printed credit' },
    ]);
    expect(() => model.draft!.entries.push(editorEntry(3))).toThrow();
});

test('accepts the stored pdf_outline source kind returned for course-resource copies', () => {
    const source = editorState();
    source.draft!.source_kind = 'pdf_outline';
    expect(readEditorTocState(source, 11).draft!.source_kind).toBe('pdf_outline');
});

test('keeps safe unpublishable draft values available for editing without canonicalizing them', () => {
    const source = editorState();
    source.can_publish = false;
    source.draft!.content_hash = 'retained invalid digest';
    source.draft!.entries[0]!.label = '';
    source.draft!.entries[0]!.target = { type: 'pdf', page: 0, page_label: '' };
    const model = readEditorTocState(source, 11);
    expect(model.draft).toEqual(source.draft);
    expect(model.can_publish).toBe(false);
});

test('admits native empty revision zero and the matching published/draft state', () => {
    const source = editorState();
    expect(
        readEditorTocState(
            { ...source, content_revision: 0, state: 'empty', draft: null, can_publish: false },
            11,
        ).draft,
    ).toBeNull();
    source.published = { ...source.draft! };
    source.state = 'published';
    source.can_publish = false;
    expect(readEditorTocState(source, 11).state).toBe('published');
    source.state = 'published_with_draft';
    source.can_publish = true;
    expect(readEditorTocState(source, 11).can_publish).toBe(true);
});

test.each([
    { version_id: 12 },
    { item_id: '23' },
    { content_revision: -1 },
    { content_revision: '1' },
    { draft_stale: 0 },
    { published_stale: null },
    { can_publish: 1 },
    { state: 'unknown' },
    { draft: null },
    { draft_stale: true },
])('refuses a mismatching or nonnative edit envelope: %j', (patch) => {
    expect(() => readEditorTocState({ ...editorState(), ...patch }, 11)).toThrow();
});

test('refuses unsupported owned fields rather than silently turning recovery data into a writable tree', () => {
    const source = editorState();
    const malformed = {
        ...source,
        draft: {
            ...source.draft,
            entries: [{ ...editorEntry(), unknown_credit: 'Retain in storage' }],
        },
    };
    expect(() => readEditorTocState(malformed, 11)).toThrow();
    expect(malformed.draft.entries[0]).toHaveProperty('unknown_credit', 'Retain in storage');
});

test('optional malformed computed credit links stay unlinked', () => {
    const source = editorState();
    source.draft!.entries[0]!.contributors = [
        { name: 'Credit', role: 'author', author_url: 'javascript:unsafe' },
    ];
    expect(readEditorTocState(source, 11).draft!.entries[0]!.contributors![0]).not.toHaveProperty(
        'author_url',
    );
});

test('rejects duplicate identities and excessive trees without slicing them', () => {
    const source = editorState();
    source.draft!.entries.push(editorEntry());
    expect(() => readEditorTocState(source, 11)).toThrow();
    source.draft!.entries = Array.from({ length: 512 }, (_, index) => editorEntry(index + 1));
    expect(readEditorTocState(source, 11).draft!.entries).toHaveLength(512);
    source.draft!.entries.push(editorEntry(513));
    expect(() => readEditorTocState(source, 11)).toThrow();
    const first = editorEntry();
    let last: TocEntry = first;
    for (let depth = 2; depth <= 8; depth++) {
        const next = editorEntry(depth);
        last.children.push(next);
        last = next;
    }
    source.draft!.entries = [first];
    expect(readEditorTocState(source, 11).draft!.entries).toHaveLength(1);
    last.children.push(editorEntry(9));
    expect(() => readEditorTocState(source, 11)).toThrow();
});

test('keeps native warning/credit bounds and rejects excess without truncation', () => {
    const source = editorState();
    source.draft!.warnings = Array.from({ length: 64 }, () => ({
        code: '',
        message: 'Extraction warning',
    }));
    source.draft!.entries[0]!.contributors = Array.from({ length: 20 }, () => ({
        name: 'Credit',
        role: 'author',
    }));
    expect(readEditorTocState(source, 11).draft!.warnings).toHaveLength(64);
    source.draft!.warnings.push({ message: 'Excess' });
    expect(() => readEditorTocState(source, 11)).toThrow();
    source.draft!.warnings = [];
    source.draft!.entries[0]!.contributors!.push({ name: 'Excess', role: 'editor' });
    expect(() => readEditorTocState(source, 11)).toThrow();
});

test('editor eligibility preserves retained and pending copies separately from public-current rules', () => {
    const versions = [
        { id: 11, format: 'pdf', superseded_by: 12 },
        { id: 12, format: 'pdf', readiness_status: 'pending' },
        { id: 13, format: 'epub', version_role: 'transcript' },
    ];
    const references = readEditorTocReferences(versions);
    versions[0]!.id = 99;
    expect(references.map((reference) => reference.id)).toEqual([11, 12]);
});

test('only native TOC validation400 messages permit correction without an uncertain-write review', () => {
    const error = {
        code: 'toc_label_empty',
        message: 'TOC labels cannot be empty.',
        data: { status: 400 },
    };
    expect(tocValidationMessage(400, error)).toBe(error.message);
    expect(tocValidationMessage(409, { ...error, data: { status: 409 } })).toBeNull();
    expect(tocValidationMessage(400, { ...error, data: { status: 503 } })).toBeNull();
    expect(tocValidationMessage(400, { ...error, code: 'other_source' })).toBeNull();
});
