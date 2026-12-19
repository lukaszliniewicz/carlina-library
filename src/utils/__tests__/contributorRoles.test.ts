import { describe, expect, test } from '@jest/globals';
import { contributorRoleLabel } from '../contributorRoles';

describe('contributor role labels', () => {
    test.each([
        ['author', 'Author'],
        ['editor', 'Editor'],
        ['translator', 'Translator'],
        ['compiler', 'Compiler'],
        ['contributor', 'Contributor'],
        ['corporate_author', 'Corporate author'],
        ['translation_editor', 'Translation editor'],
        ['illustrator', 'Illustrator'],
    ])('labels the stored role %s', (role, expected) => {
        expect(contributorRoleLabel(role)).toBe(expected);
    });

    test('humanises a role outside the stored set instead of showing its slug', () => {
        expect(contributorRoleLabel('producer')).toBe('Producer');
        expect(contributorRoleLabel('copy_editor')).toBe('Copy editor');
        expect(contributorRoleLabel('')).toBe('');
    });

    test('inherited object members are not stored roles', () => {
        expect(contributorRoleLabel('constructor')).toBe('Constructor');
        expect(contributorRoleLabel('toString')).toBe('ToString');
        expect(contributorRoleLabel('__proto__')).toBe('Proto');
        expect(contributorRoleLabel('hasOwnProperty')).toBe('HasOwnProperty');
    });
});
