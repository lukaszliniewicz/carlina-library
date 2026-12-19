import { readItemFileLinks } from './itemFileLinks';

type File = ReturnType<typeof readItemFileLinks>['files'][number];
interface DownloadRow extends File {
    readonly occurrence: number;
    readonly formatTotal: number;
}
interface DownloadGroup {
    readonly language: string;
    readonly rows: readonly DownloadRow[];
}

/** Root downloads retain active main files and translated documents only. */
export function readRootDownloads(value: unknown): {
    readonly groups: readonly DownloadGroup[];
    readonly unavailable: boolean;
} {
    const unavailable = { groups: [], unavailable: true } as const;
    if (value === null || typeof value !== 'object' || Array.isArray(value)) return unavailable;
    const item = value as Record<string, unknown>;
    if (
        item.language_code !== undefined &&
        item.language_code !== null &&
        typeof item.language_code !== 'string'
    )
        return unavailable;
    const language = item.language_code ?? '';
    const files = readItemFileLinks(item, 'root');
    const groups = new Map<string, { files: File[]; urls: Set<string> }>();
    groups.set('', { files: [], urls: new Set() });
    for (const file of files.files) {
        const key = file.languageCode && file.languageCode !== language ? file.languageCode : '';
        const group = groups.get(key) ?? { files: [], urls: new Set<string>() };
        if (!group.urls.has(file.url)) {
            group.urls.add(file.url);
            group.files.push(file);
        }
        groups.set(key, group);
    }
    return {
        unavailable: files.unavailable,
        groups: Array.from(groups, ([key, { files: rows }]) => {
            const totals = new Map<string, number>();
            const occurrences = new Map<string, number>();
            for (const row of rows) {
                if (!row.external && row.format)
                    totals.set(row.format, (totals.get(row.format) ?? 0) + 1);
            }
            return {
                language: key,
                rows: rows.map((row) => {
                    const occurrence =
                        !row.external && row.format ? (occurrences.get(row.format) ?? 0) + 1 : 1;
                    if (!row.external && row.format) occurrences.set(row.format, occurrence);
                    return {
                        ...row,
                        occurrence,
                        formatTotal: row.external ? 1 : (totals.get(row.format) ?? 1),
                    };
                }),
            };
        }).filter((group) => group.rows.length > 0),
    };
}
