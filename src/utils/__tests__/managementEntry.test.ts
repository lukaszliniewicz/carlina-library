import { expect, test } from '@jest/globals';
import { managementEntry } from '../managementEntry';

test('the address decides which screen of Library Management opens', () => {
    expect(managementEntry('?free_library_manage=1')).toBe('/manage?tab=settings');
    expect(managementEntry('?free_library_manage=1&tab=settings&section=setup')).toBe(
        '/manage?tab=settings&section=setup',
    );
    expect(managementEntry('?free_library_manage=1&tab=sources')).toBe('/manage?tab=sources');
});
