import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { ReviewContext, type ReviewContextValue } from '../reviewContext';
import { ReviewVersions } from '../ReviewVersions';
import { ReviewRefusal, type ReviewClient } from '../reviewClient';
import type { ReviewItem, ReviewVersion } from '../reviewTypes';

const head = (revision: number): ReviewItem =>
    ({
        ref: 'item.12',
        kind: 'item',
        title: 'Tytuł',
        source_title: 'Title',
        state: 'to_review',
        flags: { source_changed: false, has_draft: false, submitted: false },
        suggestion_count: 0,
        revision,
        live: null,
        machine_checked: null,
        urls: { source: null, translation: null },
        within: [],
        opens: 'editor',
        open_url: null,
        updated_at: null,
        language: 'pl',
        dir: 'ltr',
        source_language: 'en',
        source_hash: 'a'.repeat(64),
        passages: [],
        passages_total: 0,
        written_by: null,
        written_as: null,
        handed_in: null,
        returned: null,
        suggestions: [],
        can: { restore: true },
        next: null,
    }) as unknown as ReviewItem;

const version: ReviewVersion = {
    id: 5,
    published_at: '2026-12-01T00:00:00Z',
    mode: 'model',
    written_by: null,
    accepted_by: null,
    accepted_via: null,
    published_by: null,
    machine_checked: null,
    source_hash: 'a'.repeat(64),
    current: false,
};

const controls = globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT?: boolean };
const originalAct = controls.IS_REACT_ACT_ENVIRONMENT;
let host: HTMLDivElement;
let root: Root;

const settle = async () => {
    for (let round = 0; round < 4; round++)
        await act(async () => {
            await new Promise((resolve) => setTimeout(resolve, 0));
        });
};

beforeEach(() => {
    controls.IS_REACT_ACT_ENVIRONMENT = true;
    host = document.createElement('div');
    document.body.append(host);
    root = createRoot(host);
});

afterEach(async () => {
    await act(async () => root.unmount());
    host.remove();
    if (originalAct === undefined) delete controls.IS_REACT_ACT_ENVIRONMENT;
    else controls.IS_REACT_ACT_ENVIRONMENT = originalAct;
});

test('a refused restore reads the head again before the person retries', async () => {
    const client = {
        head: jest
            .fn<ReviewClient['head']>()
            .mockResolvedValueOnce(head(3))
            .mockResolvedValueOnce(head(4)),
        history: jest.fn<ReviewClient['history']>().mockResolvedValue([version]),
        restore: jest
            .fn<ReviewClient['restore']>()
            .mockRejectedValueOnce(new ReviewRefusal('review_conflict', '', 409, {}))
            .mockResolvedValueOnce({} as never),
    } as unknown as ReviewClient;
    const review = {
        client,
        summary: { owner: 'library', label: 'Library', features: [], languages: [] },
        loginUrl: '',
        status: '',
        go: jest.fn(async () => true),
        href: () => '#',
        setGuard: jest.fn(),
        setUnsaved: jest.fn(),
        refresh: jest.fn(),
        moved: { current: false },
        confirm: jest.fn(async () => true),
    } as unknown as ReviewContextValue;
    await act(async () =>
        root.render(
            <ReviewContext.Provider value={review}>
                <ReviewVersions
                    language="pl"
                    itemRef="item.12"
                    place={{ filter: null, kind: null, q: '', page: 1 }}
                />
            </ReviewContext.Provider>,
        ),
    );
    await settle();
    const restoreButton = () =>
        [...host.querySelectorAll('button')].find((button) =>
            button.textContent?.includes('Restore this version'),
        )!;

    await act(async () => restoreButton().click());
    await settle();
    expect(client.restore).toHaveBeenNthCalledWith(1, 'item.12', 5, {
        language: 'pl',
        revision: 3,
    });
    expect(client.head).toHaveBeenCalledTimes(2);

    await act(async () => restoreButton().click());
    await settle();
    expect(client.restore).toHaveBeenNthCalledWith(2, 'item.12', 5, {
        language: 'pl',
        revision: 4,
    });
});
