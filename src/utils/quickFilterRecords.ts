export interface QuickFilter {
    label: string;
    icon: string;
    params: Record<string, string>;
}

export interface QuickFilterState {
    schema_version: 1;
    revision: string;
    enabled: boolean;
    filters: QuickFilter[];
}

const record = (value: unknown): value is Record<string, unknown> =>
    value !== null && typeof value === 'object' && !Array.isArray(value);

/** Both readers consume the same complete, versioned configuration. */
export const readQuickFilterState = (value: unknown): QuickFilterState | null => {
    if (
        !record(value) ||
        value.schema_version !== 1 ||
        typeof value.revision !== 'string' ||
        !/^[a-f0-9]{64}$/.test(value.revision) ||
        typeof value.enabled !== 'boolean' ||
        !Array.isArray(value.filters)
    )
        return null;

    const filters: QuickFilter[] = [];
    for (let index = 0; index < value.filters.length; index++) {
        const row: unknown = value.filters[index];
        if (
            !Object.hasOwn(value.filters, index) ||
            !record(row) ||
            Object.keys(row).length !== 3 ||
            !Object.hasOwn(row, 'label') ||
            !Object.hasOwn(row, 'icon') ||
            !Object.hasOwn(row, 'params') ||
            typeof row.label !== 'string' ||
            typeof row.icon !== 'string' ||
            !record(row.params)
        )
            return null;
        const entries: Array<[string, string]> = [];
        for (const [key, entry] of Object.entries(row.params)) {
            if (typeof entry !== 'string') return null;
            entries.push([key, entry]);
        }
        filters.push({ label: row.label, icon: row.icon, params: Object.fromEntries(entries) });
    }
    return {
        schema_version: 1,
        revision: value.revision,
        enabled: value.enabled,
        filters,
    };
};

type QuickFilterFailure =
    | { kind: 'principal' | 'conflict' | 'busy' | 'forbidden' | 'invalid' | 'unconfirmed' }
    | { kind: 'saved-cache-failed'; state: QuickFilterState };

/** Never forward provider/SQL/transport messages into the settings interface. */
export const readQuickFilterFailure = (value: unknown): QuickFilterFailure => {
    if (!record(value) || !record(value.data)) return { kind: 'unconfirmed' };
    const { code, data } = value;
    if (
        (code === 'quick_filters_principal_changed' || code === 'rest_cookie_invalid_nonce') &&
        data.status === 403
    )
        return { kind: 'principal' };
    if (code === 'quick_filters_forbidden' && data.status === 403) return { kind: 'forbidden' };
    if (code === 'quick_filters_conflict' && data.status === 409) return { kind: 'conflict' };
    if (code === 'quick_filters_busy' && data.status === 409) return { kind: 'busy' };
    if (
        (code === 'quick_filters_invalid' || code === 'quick_filters_revision_required') &&
        data.status === 400
    )
        return { kind: 'invalid' };
    if (
        code === 'quick_filters_committed_cache_failed' &&
        data.status === 500 &&
        data.configuration_written === true &&
        Object.keys(data).length === 3
    ) {
        const state = readQuickFilterState(data.state);
        if (state) return { kind: 'saved-cache-failed', state };
    }
    return { kind: 'unconfirmed' };
};
