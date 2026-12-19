// The Translations screens' requests and their test provider against the vendored review
// contract (tests/review-v1/schemas): every body the screens send validates, and every answer
// the synthetic provider gives the Jest and browser tests is contract-shaped.
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { validate } from './review-v1/conformance/validator.mjs';
import {
    acceptIntentBody,
    confirmBody,
    discardIntentBody,
    markReviewedIntentBody,
    publishIntentBody,
    returnIntentBody,
    saveIntentBody,
    submitIntentBody,
    suggestionDecisionBody,
    withdrawIntentBody,
} from '../src/components/manage/translations/reviewCalls.ts';
import {
    FIXTURE_PEOPLE,
    createReviewFixture,
} from '../src/components/manage/translations/reviewTestFixture.ts';

const valid = (name, value) => assert.deepEqual(validate(name, value), [], `${name} is valid`);

const base = {
    language: 'pl',
    source_hash: 'a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6e7f8a9b0c1d2e3f4a5b6c7d8e9f0a1b2',
    revision: 3,
};
const passages = [{ key: 'title', fingerprint: '7469746c65000001', text: 'Sprawozdanie roczne' }];

test('every intent body the screens send is an intent_request', () => {
    for (const body of [
        saveIntentBody(base, passages),
        markReviewedIntentBody(base),
        submitIntentBody(base, passages),
        publishIntentBody(base, passages),
        acceptIntentBody(base, passages),
        returnIntentBody(base, 'Proszę o pełną nazwę.'),
        withdrawIntentBody(base),
        discardIntentBody(base),
    ])
        valid('intent_request', body);
});

test('confirm, restore and suggestion decisions match their schemas', () => {
    valid('confirm_request', confirmBody('pl', [{ ref: 'item.12', revision: 3 }]));
    valid('restore_request', { language: 'pl', revision: 3 });
    valid('suggestion_decision', suggestionDecisionBody('declined'));
    valid('suggestion_decision', suggestionDecisionBody('applied', 'Dziękujemy.'));
});

const answered = (data) => {
    assert.equal(data.contract, 1, 'every answer says contract 1');
    return data;
};

test('the test provider answers in the contract’s shapes', () => {
    const fixture = createReviewFixture({ suggestions: true });
    const ask = (method, path, body, userId = FIXTURE_PEOPLE.staff.id) => {
        const answer = fixture.handle({ method, path: `translation-review/${path}`, body, userId });
        assert.ok(answer.status < 400, `${method} ${path} answered ${answer.status}`);
        return answered(answer.data);
    };
    valid('summary', ask('GET', 'summary'));
    valid('summary', ask('GET', 'summary', undefined, FIXTURE_PEOPLE.reviewer.id));
    valid('items_response', ask('GET', 'items?language=pl&kind=item&page=1&per_page=25'));
    valid('items_response', ask('GET', 'items?language=pl&refs=item.12,item.99&per_page=2'));
    // GET items/{ref} answers the item itself, with the contract key beside its fields.
    const itemAnswer = (ref) => {
        const { contract, ...shape } = ask('GET', `items/${ref}?language=pl&from=0&limit=200`);
        assert.equal(contract, 1);
        return shape;
    };
    const item = itemAnswer('item.12');
    valid('item', item);
    valid('item', itemAnswer('course_item.3'));
    valid(
        'intent_response',
        ask(
            'POST',
            'items/item.12',
            saveIntentBody({ ...base, revision: item.revision }, passages),
        ),
    );
    valid('history_list', ask('GET', 'items/item.14/history?language=pl'));
    valid('version_response', ask('GET', 'items/item.14/history/141?language=pl'));
    valid(
        'confirm_response',
        ask('POST', 'confirm', confirmBody('pl', [{ ref: 'item.15', revision: 3 }])),
    );
    valid('grants_list', ask('GET', 'grants?language=pl&page=1&per_page=50'));
    valid('grants_list', ask('GET', 'grants?language=de&page=1&per_page=50'));
    valid('suggestion_response', ask('POST', 'suggestions/501', { state: 'declined' }));
});

test('the test provider refuses in the contract’s error shape', () => {
    const fixture = createReviewFixture();
    const refused = (method, path, body, userId) => {
        const answer = fixture.handle({ method, path: `translation-review/${path}`, body, userId });
        assert.ok(answer.status >= 400);
        valid('error', answer.data);
        return answer.data;
    };
    // A reviewer cannot see who holds a role, nor publish.
    assert.equal(
        refused('GET', 'grants?language=pl', undefined, FIXTURE_PEOPLE.reviewer.id).code,
        'review_forbidden',
    );
    assert.equal(
        refused(
            'POST',
            'items/item.12',
            publishIntentBody(base, passages),
            FIXTURE_PEOPLE.reviewer.id,
        ).code,
        'review_forbidden',
    );
    const stale = refused(
        'POST',
        'items/item.12',
        saveIntentBody({ ...base, revision: 2 }, passages),
        FIXTURE_PEOPLE.reviewer.id,
    );
    assert.equal(stale.code, 'review_conflict');
    const empty = refused(
        'POST',
        'items/item.12',
        saveIntentBody(base, [{ key: 'title', fingerprint: '7469746c65000001', text: ' ' }]),
        FIXTURE_PEOPLE.reviewer.id,
    );
    assert.equal(empty.code, 'review_passages_invalid');
    assert.equal(empty.data.passages[0].reason, 'empty');
});
