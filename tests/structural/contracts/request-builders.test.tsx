/* eslint-disable prettier/prettier -- The repository Prettier config uses four spaces; the inherited default expects tabs. */
/**
 * App/REST contract fixtures.
 *
 * The request fixtures under `tests/fixtures/contracts/requests/` are the exact
 * bodies the app's own builders send; the native structural rehearsal dispatches
 * them through the registered routes. Regenerate them after a deliberate app
 * change with:
 *
 *     CONTRACT_UPDATE=1 npx wp-scripts test-unit-jest --runInBand tests/structural/contracts/request-builders.test.tsx
 *
 * `translation-run-start.json` is hand-authored: no app module starts passive
 * translation runs. It carries `submit_for_review: true` without an `ending`
 * (LIB-R-656), and the native rehearsal reports that start as skipped, never
 * passed, while the route cannot complete it on the synthetic catalogue.
 *
 * The response fixtures under `tests/fixtures/contracts/responses/` are real
 * registered-route responses written by the same rehearsal and fed to the app
 * parsers by `response-parsers.test.ts`. Regenerate them with:
 *
 *     FL_STRUCTURAL_UPDATE_RESPONSES=1 FL_STRUCTURAL_REHEARSAL_SCOPES=contracts npm run test:structural-rehearsal
 *
 * Datetime values are normalized to `<datetime>` and non-empty sharing tokens
 * to `<redacted>`; every other value is the real response.
 */
import { readFileSync, writeFileSync, mkdirSync } from 'node:fs';
import { join } from 'node:path';
import { act } from 'react';
import { createRoot, Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, jest, test } from '@jest/globals';
import apiFetch from '@wordpress/api-fetch';
import ShareModal from '../../../src/components/modals/ShareModal';
import {
    editorItemPayload,
    type EditorItemPayloadInput,
} from '../../../src/components/form/editorSavePayload';
import { createCollection } from '../../../src/services/collectionCreation';
import { updateCollectionMetadata } from '../../../src/services/collectionMetadata';
import { requestCommentWrite } from '../../../src/services/commentRequest';
import { libraryRestTransport } from '../../../src/utils/libraryRestTransport';

// The dialog's own requests are the subject here; the list of links asks for itself.
jest.mock('../../../src/components/sharing/ShareLinks', () => ({ ShareLinks: () => null }));
jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn() }));
jest.mock('../../../src/components/Modal', () => ({
    __esModule: true,
    default: ({ isOpen, children }: { isOpen: boolean; children: unknown }) =>
        isOpen ? <div>{children as never}</div> : null,
}));
jest.mock('../../../src/contexts/SettingsContext', () => ({
    useSettings: () => ({
        library_page_url: 'https://library.example/books/',
        is_logged_in: true,
        user_id: 7,
        rest_nonce: 'contract-nonce',
        rest_url: 'https://library.example/wp-json/',
    }),
}));
jest.mock('../../../src/components/form/UserAutocomplete', () => ({
    __esModule: true,
    default: () => <div>Invite picker</div>,
}));
jest.mock('../../../src/utils/libraryRestTransport', () => ({
    libraryRestTransport: jest.fn(),
}));

(globalThis as unknown as { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT = true;

const UPDATE = process.env.CONTRACT_UPDATE === '1';
const FIXTURES = join(__dirname, '..', '..', 'fixtures', 'contracts', 'requests');

const writeFixture = (name: string, value: unknown) => {
    expect(UPDATE).toBe(true);
    if (!UPDATE) {
        return;
    }
    mkdirSync(FIXTURES, { recursive: true });
    writeFileSync(join(FIXTURES, `${name}.json`), `${JSON.stringify(value, null, 4)}\n`);
};

const compareFixture = (name: string, value: unknown) => {
    if (UPDATE) {
        writeFixture(name, value);
        return;
    }
    expect(JSON.parse(readFileSync(join(FIXTURES, `${name}.json`), 'utf8'))).toEqual(value);
};

const itemPayloadInput = (): EditorItemPayloadInput =>
    ({
        isEditMode: false,
        loadedRevision: null,
        isContainer: false,
        hasEndDateField: true,
        bookParts: false,
        translationOf: null,
        itemStatus: 'publish',
        formData: {
            title: 'The Lantern and the Ledger',
            description: 'A synthetic book used by the request contract.',
            parent_id: 0,
            type_term_id: '9005',
            tags: 'contract, synthetic',
            is_recommendation: false,
            recommendation_kind: 'community',
            recommendation_provider_name: '',
            recommendation_provider_url: '',
            recommendation_editorial_note: '',
            is_unlisted: false,
            post_to_activity: false,
            access_level: 'default',
            visibility: 'private',
            language: 'en',
            youtube_privacy: 'unlisted',
            publisher: 'Contract Press',
            identifier_1: 'ISBN 000-0-000000-00-0',
            identifier_2: 'DOI 10.0000/contract',
            container_title: 'Contract Series',
            part_detail_1: 'Part 1',
            part_detail_2: 'Part 2',
            extent: '123 pages',
            date_display: '2026',
            date_end: '2026-12-31',
            submission_reason: 'Contract regression',
            // The real stored shape carried by an item read, not a fabricated object.
            extra_data: {
                bibliography_provenance: {
                    prepared_by: 'Contract Fixture',
                    supplied_by: 'Contract Fixture',
                    authorisation: {
                        basis: 'synthetic',
                        issuer: 'Contract Fixture',
                        evidence: 'synthetic',
                    },
                    review_scope: 'synthetic',
                },
                bibliography_language_codes: ['en', 'de'],
            },
        },
        selectedCategories: [9003, 9004],
        selectedCollections: [8],
        thumbnail: undefined,
        authors: [{ author_id: 2, role: 'author', display_name: null }],
        versions: [],
        referenceIds: [],
        structureItems: [],
        auxiliaryItems: [],
        deletedAuthors: [],
        deleteVersions: [],
    }) as unknown as EditorItemPayloadInput;

const fetchMock = apiFetch as unknown as jest.Mock;

describe('app request contracts', () => {
    beforeEach(() => fetchMock.mockReset());

    test('item save payload', () => {
        expect.hasAssertions();
        compareFixture('item-save', editorItemPayload(itemPayloadInput()));
    });

    test('collection create payload', async () => {
        expect.hasAssertions();
        fetchMock.mockResolvedValue({ id: 1 });
        await createCollection(
            {
                title: '  Contract Collection  ',
                description: 'A synthetic collection.',
                parent_id: 0,
                visibility: 'private',
                display_mode: 'items',
            },
            new AbortController().signal,
        );
        const request = fetchMock.mock.calls[0]?.[0] as {
            path: string;
            method: string;
            data: unknown;
        };
        compareFixture('collection-create', {
            path: request.path,
            method: request.method,
            data: request.data,
        });
    });

    test('collection update payload', async () => {
        expect.hasAssertions();
        fetchMock.mockResolvedValue({ id: 1 });
        await updateCollectionMetadata(
            1,
            {
                title: 'Contract Collection',
                description: 'A synthetic collection, revised.',
                visibility: 'public',
                display_mode: 'subcollections',
            },
            new AbortController().signal,
        );
        const request = fetchMock.mock.calls[0]?.[0] as {
            path: string;
            method: string;
            data: unknown;
        };
        compareFixture('collection-update', {
            path: request.path,
            method: request.method,
            data: request.data,
        });
    });

    test('comment create payload', async () => {
        expect.hasAssertions();
        const transport = libraryRestTransport as unknown as jest.Mock;
        transport.mockResolvedValue({ ok: true, status: 201, data: { comment_id: 1 } });
        (window as unknown as { freeLibrarySettings: unknown }).freeLibrarySettings = {
            is_logged_in: true,
            user_id: 7,
            rest_nonce: 'contract-nonce',
            rest_url: 'https://library.example/wp-json/free-library/v1/',
        };
        await requestCommentWrite(
            {
                session: { isLoggedIn: true, userId: 7, nonce: 'contract-nonce' },
                restUrl: 'https://library.example/wp-json/free-library/v1/',
                shareToken: '',
            },
            {
                kind: 'create',
                itemId: 1,
                parentId: 0,
                content: 'A synthetic note.',
                type: 'comment',
                rating: 0,
            },
        );
        const request = transport.mock.calls[0]?.[0] as {
            path: string;
            method: string;
            data: unknown;
        };
        compareFixture('comment-create', {
            path: request.path,
            method: request.method,
            data: request.data,
        });
    });

    // No app module starts passive translation runs; the route contract is
    // dispatched natively. This guards the LIB-R-656 shape itself.
    test('translation run start keeps submit_for_review without an ending', () => {
        const fixture = JSON.parse(
            readFileSync(join(FIXTURES, 'translation-run-start.json'), 'utf8'),
        ) as Record<string, unknown>;
        expect(fixture.submit_for_review).toBe(true);
        expect(fixture).not.toHaveProperty('ending');
    });
});

describe('sparse item patch contract', () => {
    let root: Root;
    beforeEach(() => {
        document.body.innerHTML = '<div id="contract-root"></div>';
        root = createRoot(document.getElementById('contract-root') as HTMLElement);
        fetchMock.mockReset();
    });
    afterEach(() => act(() => root.unmount()));

    test('Share visibility switch sends the sparse revisioned PATCH', async () => {
        fetchMock
            .mockResolvedValueOnce({
                id: 1,
                visibility: 'private',
                sharing_token: 'item-secret',
                shared_users: [],
                content_revision: 1,
            })
            .mockResolvedValueOnce({
                id: 1,
                content_revision: 2,
                changed: true,
                command: 'item_patch',
                changes: { visibility: 'public' },
            })
            .mockResolvedValueOnce({
                id: 1,
                visibility: 'public',
                sharing_token: null,
                shared_users: [],
                content_revision: 2,
            });
        await act(async () => {
            root.render(
                <ShareModal
                    isOpen
                    onClose={() => {}}
                    entityId={1}
                    entityType="item"
                    entityTitle="The Lantern and the Ledger"
                    entitySlug="the-lantern-and-the-ledger"
                    visibility="private"
                    canManageAccess
                    canChangeVisibility
                />,
            );
        });
        await act(async () => {
            await Promise.resolve();
        });
        const makePublic = Array.from(document.querySelectorAll('button')).find(
            (element) => element.textContent === 'Make public',
        );
        expect(makePublic).toBeDefined();
        await act(async () => makePublic?.click());
        const patch = fetchMock.mock.calls.find(
            ([request]) => (request as { method?: string }).method === 'PATCH',
        )?.[0] as { path: string; method: string; data: unknown };
        compareFixture('item-patch-visibility', {
            path: patch.path,
            method: patch.method,
            data: patch.data,
        });
    });
});
