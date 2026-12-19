import { describe, expect, test } from '@jest/globals';
import { readFileSync } from 'node:fs';
import path from 'node:path';
import {
    acceptIntentBody,
    confirmBody,
    confirmable,
    decisionSettled,
    describeScope,
    discardIntentBody,
    intentBase,
    itemActions,
    itemCall,
    markReviewedIntentBody,
    publishIntentBody,
    queueCall,
    returnIntentBody,
    reviewRoot,
    rowsCall,
    saveIntentBody,
    submitIntentBody,
    suggestionDecisionBody,
    withdrawIntentBody,
} from '../translations/reviewCalls';
import { readView, viewParams, type ReviewView } from '../translations/reviewRoute';
import type { ReviewCan, ReviewItem } from '../translations/reviewTypes';

const example = (name: string): Record<string, unknown> =>
    JSON.parse(
        readFileSync(
            path.join(__dirname, '../../../../tests/review-v1/examples', `${name}.json`),
            'utf8',
        ),
    ) as Record<string, unknown>;

/** The example without what only an agent sends (contract section 7.4). */
const asPerson = (body: Record<string, unknown>, ...drop: string[]) => {
    const copy = { ...body };
    for (const key of drop) delete copy[key];
    return copy;
};

describe('intent bodies against the contract examples', () => {
    const published = example('intent_request');
    const base = {
        language: published.language as string,
        source_hash: published.source_hash as string,
        revision: published.revision as number,
    };
    const passages = published.passages as { key: string; fingerprint: string; text: string }[];

    test('a person publishes as a person, with nothing an agent sends', () => {
        expect(publishIntentBody(base, passages)).toEqual({
            ...asPerson(published, 'note', 'replace_person_version', 'worker', 'check'),
            as: 'person',
        });
    });

    test('save, accept and hand in carry the passages; hand in an empty note', () => {
        const shared = asPerson(
            published,
            'as',
            'note',
            'replace_person_version',
            'worker',
            'check',
        );
        expect(saveIntentBody(base, passages)).toEqual({ ...shared, intent: 'save' });
        expect(acceptIntentBody(base, passages)).toEqual({ ...shared, intent: 'accept' });
        expect(submitIntentBody(base, passages)).toEqual({ ...shared, intent: 'submit', note: '' });
    });

    test('looks right, send back, withdraw and discard carry no passages', () => {
        expect(markReviewedIntentBody(base)).toEqual({ ...base, intent: 'mark_reviewed' });
        expect(returnIntentBody(base, '  Popraw nazwę.  ')).toEqual({
            ...base,
            intent: 'return',
            note: 'Popraw nazwę.',
        });
        expect(withdrawIntentBody(base)).toEqual(
            asPerson(example('intent_request.withdraw'), 'note', 'replace_person_version'),
        );
        expect(discardIntentBody(base)).toEqual(
            asPerson(example('intent_request.discard'), 'note'),
        );
    });

    test('a note is cut to the contract’s 2000 characters', () => {
        expect((returnIntentBody(base, 'x'.repeat(2100)) as { note: string }).note).toHaveLength(
            2000,
        );
    });

    test('several rows confirmed at once, each at its own revision', () => {
        expect(
            confirmBody('pl', [
                { ref: 'page.42', revision: 7 },
                { ref: 'page.43', revision: 3 },
            ]),
        ).toEqual(example('confirm_request'));
    });

    test('a decision on a suggestion sends its note only when written', () => {
        expect(suggestionDecisionBody('applied', 'Przyjęte, dziękujemy.')).toEqual(
            example('suggestion_decision'),
        );
        expect(suggestionDecisionBody('declined', '   ')).toEqual({ state: 'declined' });
    });

    test('a decided suggestion in the state sent counts as settled', () => {
        const decided = example('error.suggestion_decided') as {
            code: string;
            data: { suggestion: { state: 'applied' | 'declined' } };
        };
        const state = decided.data.suggestion.state;
        expect(decisionSettled(decided, state)).toBe(true);
        expect(decisionSettled(decided, state === 'applied' ? 'declined' : 'applied')).toBe(false);
        expect(decisionSettled({ code: 'review_conflict' }, state)).toBe(false);
    });

    test('the base is read from the item as last read', () => {
        expect(
            intentBase({ language: 'pl', source_hash: 'abc', revision: 4 } as ReviewItem),
        ).toEqual({ language: 'pl', source_hash: 'abc', revision: 4 });
    });
});

describe('request paths', () => {
    test('the provider base loses the Library namespace', () => {
        expect(reviewRoot('free-library/v1/translation-review')).toBe('translation-review');
        expect(reviewRoot('/free-library/v1/translation-review/')).toBe('translation-review');
        expect(reviewRoot(undefined)).toBe('translation-review');
    });

    test('a queue page sends its filter, kind and search, never "all"', () => {
        expect(
            queueCall('translation-review', {
                language: 'pl',
                filter: 'all',
                kind: 'item',
                search: 'raport',
                page: 2,
            }).path,
        ).toBe('translation-review/items?language=pl&kind=item&search=raport&page=2&per_page=25');
    });

    test('refs join with commas, as the route takes them', () => {
        expect(rowsCall('translation-review', 'pl', ['item.12', 'item.14']).path).toBe(
            'translation-review/items?language=pl&refs=item.12,item.14&per_page=2',
        );
        // A malformed ref from a grant scope never reaches the request.
        expect(
            rowsCall('translation-review', 'pl', [
                'item.12',
                'item.1&language=de',
                '../x',
                'item.14',
            ]).path,
        ).toBe(rowsCall('translation-review', 'pl', ['item.12', 'item.14']).path);
    });

    test('an item keeps the queue it was opened from, for next', () => {
        expect(
            itemCall('translation-review', 'item.12', { language: 'pl', filter: 'to_review' }).path,
        ).toBe('translation-review/items/item.12?language=pl&filter=to_review&from=0&limit=200');
    });
});

const NONE: ReviewCan = {
    view: true,
    take: false,
    save: false,
    confirm: false,
    submit: false,
    publish: false,
    publish_model: false,
    check: false,
    accept: false,
    return: false,
    restore: false,
    withdraw: false,
    discard: false,
    suggest: false,
};

const item = (
    can: Partial<ReviewCan>,
    patch: Partial<
        Pick<ReviewItem, 'flags' | 'handed_in' | 'state' | 'next' | 'opens' | 'open_url'>
    > = {},
) => ({
    can: { ...NONE, ...can },
    flags: { source_changed: false, has_draft: false, submitted: false },
    handed_in: null,
    state: 'to_review' as const,
    next: null,
    opens: 'editor' as const,
    open_url: null,
    ...patch,
});

const offered = (input: ReturnType<typeof item>, changed = false) =>
    itemActions(input, changed).map(({ action, kind }) => `${action}:${kind}`);

describe('what the item offers, from its can', () => {
    const reviewer = { save: true, submit: true, confirm: true };
    const editor = { ...reviewer, publish: true, restore: true };

    test('a reviewer confirms untouched text, and hands in corrections', () => {
        expect(offered(item(reviewer))).toEqual(['confirm:primary']);
        expect(offered(item(reviewer), true)).toEqual(['submit:primary', 'save:default']);
        expect(
            offered(
                item(reviewer, {
                    flags: { source_changed: false, has_draft: true, submitted: false },
                }),
            ),
        ).toEqual(['submit:primary']);
    });

    test('an editor publishes corrections instead of handing them in', () => {
        expect(offered(item(editor), true)).toEqual(['publish:primary', 'save:default']);
        expect(offered(item(editor))).toEqual(['confirm:primary']);
    });

    test('nothing to confirm when the English changed or it is already reviewed', () => {
        const changed = { source_changed: true, has_draft: false, submitted: false };
        expect(offered(item(reviewer, { flags: changed }))).toEqual([]);
        expect(offered(item(reviewer, { state: 'reviewed' }))).toEqual([]);
        expect(offered(item({ ...reviewer, confirm: false }))).toEqual([]);
    });

    test('reading what was handed in: accept and send back', () => {
        const handed = {
            flags: { source_changed: false, has_draft: true, submitted: true },
            handed_in: {
                by: { id: 21, name: 'Ewa' },
                via: 'person' as const,
                worker: null,
                at: '',
                note: '',
            },
        };
        expect(offered(item({ ...editor, accept: true, return: true }, handed))).toEqual([
            'accept:primary',
            'return:default',
        ]);
        // A reviewer who handed it in waits: nothing to press but Skip.
        expect(
            offered(item({ view: true }, { ...handed, next: { ref: 'item.14', title: null } })),
        ).toEqual(['skip:quiet']);
    });

    test('read only without save, and a link for course items', () => {
        expect(offered(item({}))).toEqual([]);
        expect(offered(item({}, { opens: 'link', open_url: 'https://example.org/lms/3' }))).toEqual(
            ['open:primary'],
        );
        expect(offered(item({}, { opens: 'link' }))).toEqual([]);
    });

    test('rows are ticked only when there is nothing pending', () => {
        const clean = { source_changed: false, has_draft: false, submitted: false };
        expect(confirmable({ state: 'to_review', opens: 'editor', flags: clean })).toBe(true);
        expect(confirmable({ state: 'reviewed', opens: 'editor', flags: clean })).toBe(false);
        expect(confirmable({ state: 'to_review', opens: 'link', flags: clean })).toBe(false);
        expect(
            confirmable({
                state: 'to_review',
                opens: 'editor',
                flags: { ...clean, has_draft: true },
            }),
        ).toBe(false);
    });
});

describe('scopes', () => {
    test('everything, one owner, one kind, or named things', () => {
        expect(describeScope({})).toEqual({ type: 'everything' });
        expect(describeScope({ owner: 'library' })).toEqual({ type: 'owner', owner: 'library' });
        expect(describeScope({ owner: 'library', kind: 'item' })).toEqual({
            type: 'kind',
            owner: 'library',
            kind: 'item',
        });
        expect(describeScope({ owner: 'library', refs: ['item.12'] })).toEqual({
            type: 'refs',
            owner: 'library',
            refs: ['item.12'],
        });
    });
});

describe('views on Manage’s address', () => {
    const at = (search: string) => readView(new URLSearchParams(search));
    const back = (view: ReviewView) =>
        viewParams(view, new URLSearchParams('tab=translations&other=kept')).toString();

    test('the start, the queue, an item, its versions and the people', () => {
        expect(at('tab=translations&language=pl')).toEqual({ name: 'start', language: 'pl' });
        expect(at('tab=translations&language=pl&filter=to_review&kind=item')).toMatchObject({
            name: 'queue',
            filter: 'to_review',
            kind: 'item',
            page: 1,
        });
        expect(at('tab=translations&language=pl&ref=item.12&filter=to_review')).toMatchObject({
            name: 'item',
            ref: 'item.12',
            filter: 'to_review',
        });
        expect(at('tab=translations&language=pl&ref=item.12&view=history&version=3')).toMatchObject(
            { name: 'history', ref: 'item.12', version: 3 },
        );
        expect(at('tab=translations&language=pl&view=people&page=2')).toEqual({
            name: 'people',
            language: 'pl',
            page: 2,
        });
    });

    test('anything malformed is left out, never guessed', () => {
        expect(at('tab=translations&language=<x>&ref=javascript:alert(1)&filter=nope')).toEqual({
            name: 'start',
            language: null,
        });
        expect(at('tab=translations&page=0&ref=item.12')).toMatchObject({ name: 'item', page: 1 });
    });

    test('an address keeps Manage’s own parameters and round-trips', () => {
        const views: ReviewView[] = [
            { name: 'start', language: 'pl' },
            { name: 'queue', language: 'pl', kind: null, filter: null, q: '', page: 1 },
            { name: 'queue', language: 'pl', kind: 'item', filter: 'to_review', q: 'rok', page: 3 },
            {
                name: 'item',
                language: 'pl',
                ref: 'item.12',
                kind: 'item',
                filter: null,
                q: '',
                page: 1,
            },
            {
                name: 'history',
                language: 'pl',
                ref: 'item.12',
                version: 7,
                kind: null,
                filter: null,
                q: '',
                page: 1,
            },
            { name: 'people', language: 'de', page: 2 },
        ];
        for (const view of views) {
            const address = back(view);
            expect(address).toContain('other=kept');
            expect(address).toContain('tab=translations');
            // A bare queue names itself with filter=all, so it is not read as the start.
            const bare = view.name === 'queue' && view.filter === null && view.kind === null;
            expect(readView(new URLSearchParams(address))).toEqual(
                bare ? { ...view, filter: 'all' } : view,
            );
        }
    });
});
