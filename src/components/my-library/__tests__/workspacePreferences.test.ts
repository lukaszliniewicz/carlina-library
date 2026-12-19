import { afterEach, describe, expect, jest, test } from '@jest/globals';
import {
    LIBRARY_SIDEBAR_DEFAULT_WIDTH,
    persistLibrarySidebarWidth,
    readLibrarySidebarWidth,
} from '../workspacePreferences';

const originalStorage = Object.getOwnPropertyDescriptor(window, 'localStorage');
const key = 'freeLibraryWorkspaceSidebarWidth';

afterEach(() => {
    if (originalStorage) Object.defineProperty(window, 'localStorage', originalStorage);
    window.localStorage.clear();
    jest.restoreAllMocks();
});

describe('library sidebar preference', () => {
    test('a new visit and invalid values use the intended default width', () => {
        expect(readLibrarySidebarWidth()).toBe(LIBRARY_SIDEBAR_DEFAULT_WIDTH);
        for (const value of ['', '  ', 'unknown', 'Infinity', 'NaN']) {
            window.localStorage.setItem(key, value);
            expect(readLibrarySidebarWidth()).toBe(LIBRARY_SIDEBAR_DEFAULT_WIDTH);
        }
    });

    test('existing widths survive a reload and out-of-range values are bounded', () => {
        persistLibrarySidebarWidth(340);
        expect(readLibrarySidebarWidth()).toBe(340);
        window.localStorage.setItem(key, '100');
        expect(readLibrarySidebarWidth()).toBe(240);
        window.localStorage.setItem(key, '900');
        expect(readLibrarySidebarWidth()).toBe(420);
        persistLibrarySidebarWidth(900);
        expect(window.localStorage.getItem(key)).toBe('420');
    });

    test('a denied storage getter cannot prevent opening or resizing the workspace', () => {
        Object.defineProperty(window, 'localStorage', {
            configurable: true,
            get: () => {
                throw new DOMException('Storage is unavailable', 'SecurityError');
            },
        });
        expect(readLibrarySidebarWidth()).toBe(LIBRARY_SIDEBAR_DEFAULT_WIDTH);
        expect(() => persistLibrarySidebarWidth(320)).not.toThrow();
    });

    test('failed reads and quota-exceeded writes remain optional', () => {
        jest.spyOn(Storage.prototype, 'getItem').mockImplementation(() => {
            throw new Error('Storage read failed');
        });
        jest.spyOn(Storage.prototype, 'setItem').mockImplementation(() => {
            throw new DOMException('Storage is full', 'QuotaExceededError');
        });
        expect(readLibrarySidebarWidth()).toBe(LIBRARY_SIDEBAR_DEFAULT_WIDTH);
        expect(() => persistLibrarySidebarWidth(320)).not.toThrow();
    });
});
