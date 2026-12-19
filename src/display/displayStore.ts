export type DisplayPreference = 'standard' | 'eink';

type DisplayPersistence = 'available' | 'consent-required' | 'unavailable';

interface DisplaySnapshot {
    readonly preference: DisplayPreference;
    readonly persistence: DisplayPersistence;
}

export interface DisplayEnvironment {
    isStorageAllowed: () => boolean;
    read: () => string | null;
    write: (value: string) => void;
    remove: () => void;
    subscribePermission: (listener: () => void) => () => void;
    subscribeStorage: (listener: () => void) => () => void;
}

export interface DisplayStore {
    getSnapshot: () => Readonly<DisplaySnapshot>;
    setPreference: (value: DisplayPreference) => void;
    subscribe: (listener: () => void) => () => void;
    dispose: () => void;
}

const STORAGE_VALUE_LIMIT = 256;
const INITIAL_PREFERENCE: DisplayPreference = 'standard';

function readPreference(value: string | null): DisplayPreference {
    if (value === null || value.length > STORAGE_VALUE_LIMIT) return INITIAL_PREFERENCE;

    try {
        const parsed: unknown = JSON.parse(value);
        if (parsed === null || typeof parsed !== 'object' || Array.isArray(parsed)) {
            return INITIAL_PREFERENCE;
        }

        const record = parsed as { version?: unknown; preference?: unknown };
        if (
            record.version !== 1 ||
            (record.preference !== 'standard' && record.preference !== 'eink')
        ) {
            return INITIAL_PREFERENCE;
        }

        return record.preference;
    } catch {
        return INITIAL_PREFERENCE;
    }
}

function serializePreference(preference: DisplayPreference): string {
    return JSON.stringify({ version: 1, preference });
}

function isDisplayPreference(value: unknown): value is DisplayPreference {
    return value === 'standard' || value === 'eink';
}

export function createDisplayStore(environment: DisplayEnvironment): DisplayStore {
    let snapshot: Readonly<DisplaySnapshot> = Object.freeze({
        preference: INITIAL_PREFERENCE,
        persistence: 'unavailable',
    });
    let permissionState: 'unknown' | 'allowed' | 'denied' = 'unknown';
    let hasLocalChoice = false;
    let initializing = true;
    let disposed = false;
    const listeners = new Set<() => void>();
    let unsubscribePermission: () => void = () => {};
    let unsubscribeStorage: () => void = () => {};

    const notify = () => {
        for (const listener of Array.from(listeners)) {
            if (!listeners.has(listener)) continue;
            try {
                listener();
            } catch {
                // One consumer must not prevent other store subscribers from updating.
            }
        }
    };

    const updateSnapshot = (preference: DisplayPreference, persistence: DisplayPersistence) => {
        if (snapshot.preference === preference && snapshot.persistence === persistence) return;

        snapshot = Object.freeze({ preference, persistence });
        notify();
    };

    const readStoredPreference = (clearLocalChoice: boolean) => {
        try {
            const preference = readPreference(environment.read());
            if (clearLocalChoice) hasLocalChoice = false;
            updateSnapshot(preference, 'available');
        } catch {
            updateSnapshot(snapshot.preference, 'unavailable');
        }
    };

    const writeCurrentPreference = () => {
        try {
            environment.write(serializePreference(snapshot.preference));
            hasLocalChoice = false;
            updateSnapshot(snapshot.preference, 'available');
        } catch {
            updateSnapshot(snapshot.preference, 'unavailable');
        }
    };

    const markDenied = (preference: DisplayPreference = snapshot.preference) => {
        const wasAllowed = permissionState === 'allowed';
        permissionState = 'denied';

        if (wasAllowed) {
            hasLocalChoice = true;
            try {
                environment.remove();
            } catch {
                // Revocation still takes effect when erasure is unavailable.
            }
        }

        updateSnapshot(preference, 'consent-required');
    };

    const readPermission = (): boolean | undefined => {
        try {
            return environment.isStorageAllowed();
        } catch {
            // Keep the last confirmed state so a later revocation can still erase storage.
            return undefined;
        }
    };

    const onPermissionChange = () => {
        if (disposed || initializing) return;

        const allowed = readPermission();
        if (allowed === undefined) {
            updateSnapshot(snapshot.preference, 'unavailable');
            return;
        }
        if (!allowed) {
            markDenied();
            return;
        }

        permissionState = 'allowed';
        if (hasLocalChoice) {
            writeCurrentPreference();
            return;
        }

        // A still-allowed event also refreshes storage, including after a read failure.
        readStoredPreference(false);
    };

    const onStorageChange = () => {
        if (disposed || initializing || permissionState !== 'allowed') return;

        const allowed = readPermission();
        if (allowed === undefined) {
            updateSnapshot(snapshot.preference, 'unavailable');
            return;
        }
        if (!allowed) {
            markDenied();
            return;
        }

        permissionState = 'allowed';
        // Read the current owned value; event payloads are intentionally not used.
        readStoredPreference(true);
    };

    try {
        const unsubscribe = environment.subscribePermission(onPermissionChange);
        if (typeof unsubscribe === 'function') unsubscribePermission = unsubscribe;
    } catch {
        // The store remains usable in memory if an environment cannot subscribe.
    }

    try {
        const unsubscribe = environment.subscribeStorage(onStorageChange);
        if (typeof unsubscribe === 'function') unsubscribeStorage = unsubscribe;
    } catch {
        // The store remains usable in memory if an environment cannot subscribe.
    }

    const initiallyAllowed = readPermission();
    if (initiallyAllowed === true) {
        permissionState = 'allowed';
        readStoredPreference(false);
    } else if (initiallyAllowed === false) {
        permissionState = 'denied';
        updateSnapshot(INITIAL_PREFERENCE, 'consent-required');
    } else {
        updateSnapshot(INITIAL_PREFERENCE, 'unavailable');
    }
    initializing = false;

    return {
        getSnapshot: () => snapshot,
        setPreference: (value) => {
            if (disposed || !isDisplayPreference(value)) return;

            hasLocalChoice = true;
            const allowed = readPermission();
            if (allowed === undefined) {
                updateSnapshot(value, 'unavailable');
                return;
            }

            if (!allowed) {
                markDenied(value);
                return;
            }

            permissionState = 'allowed';
            try {
                environment.write(serializePreference(value));
                hasLocalChoice = false;
                updateSnapshot(value, 'available');
            } catch {
                updateSnapshot(value, 'unavailable');
            }
        },
        subscribe: (listener) => {
            if (disposed) return () => undefined;
            listeners.add(listener);
            return () => listeners.delete(listener);
        },
        dispose: () => {
            if (disposed) return;
            disposed = true;

            try {
                unsubscribePermission();
            } catch {
                // Disposal still attempts to release both environment subscriptions.
            }
            try {
                unsubscribeStorage();
            } catch {
                // Disposal is idempotent even when an environment cleanup throws.
            }
            listeners.clear();
        },
    };
}
