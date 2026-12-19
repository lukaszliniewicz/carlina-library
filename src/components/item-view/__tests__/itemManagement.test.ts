import { expect, test } from '@jest/globals';
import { readItemManagement } from '../itemManagement';

test('copies only native item operation decisions, independently of read authority', () => {
    const capabilities = {
        edit: true,
        delete: false,
        share: true,
        read_content: 'unconsumed',
    };
    const model = readItemManagement({ capabilities, author_id: 'unconsumed' });
    capabilities.edit = false;
    expect(model).toEqual({
        edit: true,
        delete: false,
        share: true,
        highlight: false,
        unavailable: false,
    });
    expect(Object.isFrozen(model)).toBe(true);
});

test('native false cannot be widened by compatibility fields or ownership hints', () => {
    const model = readItemManagement({
        capabilities: { edit: false, delete: false, share: false, highlight: false },
        can_edit: true,
        can_delete: true,
        can_share: true,
        author_id: 7,
    });
    expect(model).toEqual({
        edit: false,
        delete: false,
        share: false,
        highlight: false,
        unavailable: false,
    });
});

test.each([
    null,
    [],
    { can_edit: true, can_delete: true, can_share: true },
    { capabilities: { manage: true, share: true } },
    { capabilities: [] },
    { capabilities: { edit: false, delete: true } },
    { capabilities: { edit: false, delete: 'false', share: false } },
    { capabilities: { edit: 'unknown', delete: true, share: true } },
    { capabilities: { edit: true, delete: true, share: true, highlight: 1 } },
])('missing or malformed native management state %j holds the complete set', (value) => {
    expect(readItemManagement(value)).toEqual({
        edit: false,
        delete: false,
        share: false,
        highlight: false,
        unavailable: true,
    });
});
