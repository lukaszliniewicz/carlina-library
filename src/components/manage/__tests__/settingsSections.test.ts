import { expect, test } from '@jest/globals';
import { askedSection, openingSection, settingsSections } from '../settingsSections';

test('an address opens the part it names, and nothing that is not there', () => {
    expect(openingSection(undefined, 'files')).toBe('files');
    expect(openingSection(undefined, 'setup')).toBe('setup');
    expect(openingSection(undefined, null)).toBe('general');
    expect(askedSection('elsewhere')).toBeNull();
    // Somebody who comes back from Google sees how that went.
    expect(openingSection({ auth_success: '1' }, 'files')).toBe('google');
});

test('where files are kept comes right after the general settings', () => {
    expect(settingsSections().map(([id]) => id)).toEqual([
        'general',
        'files',
        'offers',
        'presentation',
        'google',
        'encryption',
        'assistant',
        'setup',
    ]);
});
