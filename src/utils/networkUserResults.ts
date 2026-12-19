export interface NetworkUserResult {
    id: number;
    name: string;
    avatar: string;
}

const invalid = (): never => {
    throw new Error('Invalid user search response.');
};
const record = (value: unknown): Record<string, unknown> =>
    value !== null && typeof value === 'object' && !Array.isArray(value)
        ? (value as Record<string, unknown>)
        : invalid();

export const readNetworkUserSelection = (value: unknown): NetworkUserResult => {
    const row = record(value);
    const id = typeof row.id === 'string' && /^[1-9][0-9]*$/.test(row.id) ? Number(row.id) : row.id;
    const name = row.name ?? row.label;
    if (
        typeof id !== 'number' ||
        !Number.isSafeInteger(id) ||
        id < 1 ||
        typeof name !== 'string' ||
        !name.trim()
    )
        return invalid();
    let avatar = '';
    if (
        row.avatar !== undefined &&
        row.avatar !== null &&
        row.avatar !== false &&
        row.avatar !== ''
    ) {
        if (typeof row.avatar !== 'string' || row.avatar.trim() !== row.avatar) return invalid();
        const protocolRelative = row.avatar.startsWith('//');
        const authority = protocolRelative ? (row.avatar.slice(2).split(/[/?#]/, 1)[0] ?? '') : '';
        if (protocolRelative && (!authority || authority.includes('\\'))) return invalid();
        const url = new URL(protocolRelative ? `https:${row.avatar}` : row.avatar);
        if (!['http:', 'https:'].includes(url.protocol) || url.username || url.password)
            return invalid();
        avatar = protocolRelative ? url.href : row.avatar;
    }
    return { id, name, avatar };
};

export const readNetworkUserResults = (value: unknown): NetworkUserResult[] => {
    if (!Array.isArray(value) || value.length > 10) return invalid();
    const seen = new Set<number>();
    return Array.from(value, (candidate: unknown) => {
        const row = record(candidate);
        if (typeof row.label !== 'string') return invalid();
        const user = readNetworkUserSelection({ ...row, name: row.label });
        if (seen.has(user.id)) return invalid();
        seen.add(user.id);
        return user;
    });
};

export const readNetworkPreview = (value: unknown, userId: number): string => {
    try {
        const matches = readNetworkUserResults(value).filter((user) => user.id === userId);
        return matches.length === 1 ? (matches[0]?.avatar ?? '') : '';
    } catch {
        return '';
    }
};
