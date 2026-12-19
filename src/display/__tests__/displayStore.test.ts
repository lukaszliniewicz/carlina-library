import { afterEach, describe, expect, test } from '@jest/globals';
import {
    createDisplayStore,
    type DisplayEnvironment,
    type DisplayPreference,
} from '../displayStore';

interface TestFailures {
    permission: boolean;
    read: boolean;
    write: boolean;
    remove: boolean;
}

interface TestHarness {
    environment: DisplayEnvironment;
    failures: TestFailures;
    calls: { permission: number; read: number; writes: string[]; remove: number };
    emitPermission: () => void;
    emitStorage: () => void;
    setAllowed: (allowed: boolean) => void;
    setStoredValue: (value: string | null) => void;
    getStoredValue: () => string | null;
    listenerCounts: () => { permission: number; storage: number };
}

function createHarness(options?: {
    allowed?: boolean;
    storedValue?: string | null;
    synchronousSubscriptions?: boolean;
}): TestHarness {
    let allowed = options?.allowed ?? true;
    let storedValue = options?.storedValue ?? null;
    const failures: TestFailures = {
        permission: false,
        read: false,
        write: false,
        remove: false,
    };
    const calls = { permission: 0, read: 0, writes: [] as string[], remove: 0 };
    const permissionListeners = new Set<() => void>();
    const storageListeners = new Set<() => void>();

    const environment: DisplayEnvironment = {
        isStorageAllowed: () => {
            calls.permission += 1;
            if (failures.permission) throw new Error('permission check failed');
            return allowed;
        },
        read: () => {
            calls.read += 1;
            if (failures.read) throw new Error('read failed');
            return storedValue;
        },
        write: (value) => {
            calls.writes.push(value);
            if (failures.write) throw new Error('write failed');
            storedValue = value;
        },
        remove: () => {
            calls.remove += 1;
            if (failures.remove) throw new Error('remove failed');
            storedValue = null;
        },
        subscribePermission: (listener) => {
            permissionListeners.add(listener);
            if (options?.synchronousSubscriptions) listener();
            return () => permissionListeners.delete(listener);
        },
        subscribeStorage: (listener) => {
            storageListeners.add(listener);
            if (options?.synchronousSubscriptions) listener();
            return () => storageListeners.delete(listener);
        },
    };

    return {
        environment,
        failures,
        calls,
        emitPermission: () => {
            for (const listener of Array.from(permissionListeners)) listener();
        },
        emitStorage: () => {
            for (const listener of Array.from(storageListeners)) listener();
        },
        setAllowed: (value) => {
            allowed = value;
        },
        setStoredValue: (value) => {
            storedValue = value;
        },
        getStoredValue: () => storedValue,
        listenerCounts: () => ({
            permission: permissionListeners.size,
            storage: storageListeners.size,
        }),
    };
}

const stored = (preference: DisplayPreference) => JSON.stringify({ version: 1, preference });

describe('display preference store', () => {
    const stores: Array<ReturnType<typeof createDisplayStore>> = [];

    afterEach(() => {
        for (const store of stores.splice(0)) store.dispose();
    });

    const createStore = (harness: TestHarness) => {
        const store = createDisplayStore(harness.environment);
        stores.push(store);
        return store;
    };

    test('loads the current preference when storage is allowed', () => {
        const harness = createHarness({ storedValue: stored('eink') });
        const store = createStore(harness);

        expect(store.getSnapshot()).toEqual({ preference: 'eink', persistence: 'available' });
        expect(Object.isFrozen(store.getSnapshot())).toBe(true);
        expect(harness.calls).toEqual({ permission: 1, read: 1, writes: [], remove: 0 });
    });

    test('uses consent-required without touching storage when initially denied', () => {
        const harness = createHarness({ allowed: false, storedValue: stored('eink') });
        const store = createStore(harness);

        expect(store.getSnapshot()).toEqual({
            preference: 'standard',
            persistence: 'consent-required',
        });
        expect(harness.calls.read).toBe(0);
        expect(harness.calls.writes).toEqual([]);
        expect(harness.calls.remove).toBe(0);
    });

    test('fails closed without storage access when the initial permission check throws', () => {
        const harness = createHarness({ storedValue: stored('eink') });
        harness.failures.permission = true;
        const store = createStore(harness);

        expect(store.getSnapshot()).toEqual({ preference: 'standard', persistence: 'unavailable' });
        expect(harness.calls.read).toBe(0);
        expect(harness.calls.writes).toEqual([]);
        expect(harness.calls.remove).toBe(0);
    });

    test.each([
        ['malformed JSON', '{broken'],
        ['primitive JSON', '"eink"'],
        ['null', 'null'],
        ['array', '[]'],
        ['wrong version', '{"version":2,"preference":"eink"}'],
        ['unknown preference', '{"version":1,"preference":"large"}'],
        ['oversized payload', `${stored('eink')}${' '.repeat(257)}`],
    ])('treats %s as standard without cleanup', (_label, value) => {
        const harness = createHarness({ storedValue: value });
        const store = createStore(harness);

        expect(store.getSnapshot()).toEqual({ preference: 'standard', persistence: 'available' });
        expect(harness.calls.remove).toBe(0);
        expect(harness.getStoredValue()).toBe(value);
    });

    test('writes the exact versioned payload and reuses snapshot identity for unchanged state', () => {
        const harness = createHarness();
        const store = createStore(harness);
        const initial = store.getSnapshot();
        let notifications = 0;
        store.subscribe(() => notifications++);

        store.setPreference('standard');
        expect(harness.calls.writes).toEqual(['{"version":1,"preference":"standard"}']);
        expect(store.getSnapshot()).toBe(initial);
        expect(notifications).toBe(0);

        store.setPreference('eink');
        expect(harness.calls.writes.at(-1)).toBe('{"version":1,"preference":"eink"}');
        expect(store.getSnapshot()).toEqual({ preference: 'eink', persistence: 'available' });
        expect(store.getSnapshot()).not.toBe(initial);
        expect(notifications).toBe(1);
    });

    test('ignores invalid runtime values without checking permission or writing', () => {
        const harness = createHarness();
        const store = createStore(harness);
        const initialChecks = harness.calls.permission;

        store.setPreference('dark' as DisplayPreference);

        expect(harness.calls.permission).toBe(initialChecks);
        expect(harness.calls.writes).toEqual([]);
        expect(store.getSnapshot()).toEqual({ preference: 'standard', persistence: 'available' });
    });

    test('retains a chosen preference after a write failure and retries on a same-value set', () => {
        const harness = createHarness();
        const store = createStore(harness);
        harness.failures.write = true;

        store.setPreference('eink');
        expect(store.getSnapshot()).toEqual({ preference: 'eink', persistence: 'unavailable' });
        expect(harness.calls.writes).toEqual(['{"version":1,"preference":"eink"}']);

        harness.failures.write = false;
        store.setPreference('eink');
        expect(store.getSnapshot()).toEqual({ preference: 'eink', persistence: 'available' });
        expect(harness.calls.writes).toEqual([
            '{"version":1,"preference":"eink"}',
            '{"version":1,"preference":"eink"}',
        ]);
    });

    test('retries a pending local choice on still-allowed permission events', () => {
        const harness = createHarness({ storedValue: stored('standard') });
        const store = createStore(harness);
        harness.failures.write = true;

        store.setPreference('eink');
        harness.emitPermission();

        expect(store.getSnapshot()).toEqual({ preference: 'eink', persistence: 'unavailable' });
        expect(harness.calls.read).toBe(1);
        expect(harness.calls.writes).toEqual([
            '{"version":1,"preference":"eink"}',
            '{"version":1,"preference":"eink"}',
        ]);

        harness.failures.write = false;
        harness.emitPermission();

        expect(store.getSnapshot()).toEqual({ preference: 'eink', persistence: 'available' });
        expect(harness.calls.read).toBe(1);
        expect(harness.calls.writes).toEqual([
            '{"version":1,"preference":"eink"}',
            '{"version":1,"preference":"eink"}',
            '{"version":1,"preference":"eink"}',
        ]);
    });

    test('erases after a permission check error followed by confirmed revocation', () => {
        const harness = createHarness({ storedValue: stored('standard') });
        const store = createStore(harness);
        store.setPreference('eink');
        const readCount = harness.calls.read;
        const writesBeforeRevocation = [...harness.calls.writes];

        harness.failures.permission = true;
        harness.emitPermission();
        expect(store.getSnapshot()).toEqual({ preference: 'eink', persistence: 'unavailable' });
        expect(harness.calls.read).toBe(readCount);
        expect(harness.calls.writes).toEqual(writesBeforeRevocation);
        expect(harness.calls.remove).toBe(0);

        harness.failures.permission = false;
        harness.setAllowed(false);
        harness.emitPermission();
        expect(store.getSnapshot()).toEqual({
            preference: 'eink',
            persistence: 'consent-required',
        });
        expect(harness.calls.read).toBe(readCount);
        expect(harness.calls.writes).toEqual(writesBeforeRevocation);
        expect(harness.calls.remove).toBe(1);

        harness.setAllowed(true);
        harness.emitPermission();
        expect(store.getSnapshot()).toEqual({ preference: 'eink', persistence: 'available' });
        expect(harness.calls.read).toBe(readCount);
        expect(harness.calls.writes).toEqual([
            ...writesBeforeRevocation,
            '{"version":1,"preference":"eink"}',
        ]);
        expect(harness.calls.remove).toBe(1);
    });

    test('preserves the current preference when a permission refresh read fails', () => {
        const harness = createHarness({ storedValue: stored('eink') });
        const store = createStore(harness);
        harness.setStoredValue(stored('standard'));
        harness.failures.read = true;

        harness.emitPermission();

        expect(store.getSnapshot()).toEqual({ preference: 'eink', persistence: 'unavailable' });
    });

    test('retries a failed read on a later still-allowed permission event', () => {
        const harness = createHarness();
        harness.failures.read = true;
        const store = createStore(harness);
        expect(store.getSnapshot()).toEqual({ preference: 'standard', persistence: 'unavailable' });

        harness.failures.read = false;
        harness.setStoredValue(stored('eink'));
        harness.emitPermission();

        expect(store.getSnapshot()).toEqual({ preference: 'eink', persistence: 'available' });
        expect(harness.calls.read).toBe(2);
    });

    test('keeps denied choices in memory and writes the latest choice on regrant', () => {
        const harness = createHarness({ storedValue: stored('eink') });
        const store = createStore(harness);
        store.setPreference('standard');
        harness.setAllowed(false);
        harness.emitPermission();

        expect(store.getSnapshot()).toEqual({
            preference: 'standard',
            persistence: 'consent-required',
        });
        expect(harness.calls.remove).toBe(1);
        expect(harness.getStoredValue()).toBeNull();

        store.setPreference('eink');
        expect(store.getSnapshot()).toEqual({
            preference: 'eink',
            persistence: 'consent-required',
        });
        expect(harness.calls.read).toBe(1);
        expect(harness.calls.writes).toEqual(['{"version":1,"preference":"standard"}']);
        expect(harness.calls.remove).toBe(1);

        harness.setAllowed(true);
        harness.emitPermission();

        expect(store.getSnapshot()).toEqual({ preference: 'eink', persistence: 'available' });
        expect(harness.calls.read).toBe(1);
        expect(harness.calls.writes.at(-1)).toBe('{"version":1,"preference":"eink"}');
    });

    test('keeps consent-required after a failed erasure and still writes the visit choice on regrant', () => {
        const harness = createHarness({ storedValue: stored('eink') });
        const store = createStore(harness);
        store.setPreference('standard');
        harness.failures.remove = true;
        harness.setAllowed(false);
        harness.emitPermission();

        expect(store.getSnapshot()).toEqual({
            preference: 'standard',
            persistence: 'consent-required',
        });
        expect(harness.calls.remove).toBe(1);

        store.setPreference('eink');
        harness.setAllowed(true);
        harness.emitPermission();

        expect(store.getSnapshot()).toEqual({ preference: 'eink', persistence: 'available' });
        expect(harness.calls.read).toBe(1);
        expect(harness.calls.writes.at(-1)).toBe('{"version":1,"preference":"eink"}');
    });

    test('a local choice made before first consent takes precedence over stored state', () => {
        const harness = createHarness({ allowed: false, storedValue: stored('standard') });
        const store = createStore(harness);
        store.setPreference('eink');

        expect(harness.calls.read).toBe(0);
        expect(harness.calls.writes).toEqual([]);

        harness.setAllowed(true);
        harness.emitPermission();

        expect(store.getSnapshot()).toEqual({ preference: 'eink', persistence: 'available' });
        expect(harness.calls.read).toBe(0);
        expect(harness.calls.writes).toEqual(['{"version":1,"preference":"eink"}']);
    });

    test('storage events read the current stored value and converge to it', () => {
        const harness = createHarness({ storedValue: stored('standard') });
        const store = createStore(harness);
        store.setPreference('eink');
        harness.setStoredValue(stored('standard'));

        harness.emitStorage();

        expect(store.getSnapshot()).toEqual({ preference: 'standard', persistence: 'available' });
        expect(harness.calls.read).toBe(2);
    });

    test('ignores storage events while denied', () => {
        const harness = createHarness({ allowed: false, storedValue: stored('eink') });
        const store = createStore(harness);

        harness.emitStorage();

        expect(store.getSnapshot()).toEqual({
            preference: 'standard',
            persistence: 'consent-required',
        });
        expect(harness.calls.permission).toBe(1);
        expect(harness.calls.read).toBe(0);
        expect(harness.calls.writes).toEqual([]);
        expect(harness.calls.remove).toBe(0);
    });

    test('does not notify during subscribe, isolates listener failures, and disposes idempotently', () => {
        const harness = createHarness({ synchronousSubscriptions: true });
        const store = createStore(harness);
        expect(harness.calls.read).toBe(1);
        expect(harness.calls.permission).toBe(1);

        const events: string[] = [];
        store.subscribe(() => {
            events.push('throwing');
            throw new Error('listener failed');
        });
        const unsubscribe = store.subscribe(() => events.push('healthy'));

        store.setPreference('eink');
        expect(events).toEqual(['throwing', 'healthy']);

        unsubscribe();
        store.dispose();
        store.dispose();
        expect(harness.listenerCounts()).toEqual({ permission: 0, storage: 0 });

        store.setPreference('standard');
        harness.emitPermission();
        harness.emitStorage();
        expect(events).toEqual(['throwing', 'healthy']);
        expect(harness.calls.writes).toEqual(['{"version":1,"preference":"eink"}']);
    });
});
