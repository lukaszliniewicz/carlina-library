import {
    compareNaturalText,
    normalizeSortText,
    parseIssueDesignation,
    parsePublicationYear,
} from './periodicalLabels';

type ChildSortOrder = 'asc' | 'desc';
interface ChronologyFields {
    yearField?: string;
    issueField?: string;
    volumeField?: string;
}
interface ChildSortConfiguration {
    child_sort_field?: unknown;
    child_sort_order?: unknown;
    child_sort_year_field?: unknown;
    child_sort_issue_field?: unknown;
    child_sort_volume_field?: unknown;
}
const record = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null && !Array.isArray(value);
const configuredText = (value: unknown, fallback: string): string =>
    typeof value === 'string' && value ? value : fallback;

export const resolveChronologyFields = (
    config: ChildSortConfiguration = {},
): Required<ChronologyFields> => ({
    yearField: configuredText(config.child_sort_year_field, 'date'),
    issueField: configuredText(config.child_sort_issue_field, 'issue'),
    // Chosen as empty, it leaves the volume out. Never chosen, the volume counts.
    volumeField:
        config.child_sort_volume_field === ''
            ? ''
            : configuredText(config.child_sort_volume_field, 'volume'),
});

export const isLmsManagedStructure = (item: unknown): boolean => {
    if (!record(item)) return false;

    // Structure follows the current server classification. The structural
    // lms_mode flag does not establish external ownership.
    if (item.lms_managed === true || item.lms_managed === 1 || item.lms_managed === '1')
        return true;
    if (item.lms_managed === false || item.lms_managed === 0 || item.lms_managed === '0')
        return false;

    const authority = normalizeSortText(item.lms_authority_kind).toLowerCase();
    return ['owned', 'ambiguous'].includes(authority);
};

export const resolveChildSortConfig = (
    typeConfig: ChildSortConfiguration = {},
    displayStyle = 'accordion',
    lmsMode = false,
): { field: string; order: ChildSortOrder } => {
    // An LMS syllabus always retains its author's explicit order.
    if (lmsMode) return { field: 'menu_order', order: 'asc' };
    // Parts are a reading sequence, even if an older archive config survives.
    if (displayStyle === 'parts') return { field: 'menu_order', order: 'asc' };
    const isCurriculum = displayStyle !== 'grid';
    return {
        field: configuredText(
            typeConfig.child_sort_field,
            isCurriculum ? 'menu_order' : 'chronology',
        ),
        order:
            typeConfig.child_sort_order === 'asc' || typeConfig.child_sort_order === 'desc'
                ? typeConfig.child_sort_order
                : isCurriculum
                  ? 'asc'
                  : 'desc',
    };
};

export const readChildSortValue = (item: unknown, key: string): unknown => {
    if (!record(item)) return '';
    if (key === 'menu_order') return item.menu_order || 0;
    // Retain the configured selector while reading only canonical metadata.
    if (key === 'date') return item.date_display ?? '';
    if (key === 'volume') return item.part_detail_1 ?? '';
    if (key === 'issue') return item.part_detail_2 ?? '';
    return item[key] ?? (record(item.extra_data) ? item.extra_data[key] : undefined) ?? '';
};

// The archive's year/issue mode never lets month/day precision outrank a volume
// or an issue. It only decides between issues whose numbers do not.
const calendarPosition = (value: string, year: number | null): number => {
    if (year === null) return 0;
    const iso = /^(\d{4})[-/.](\d{1,2})(?:[-/.](\d{1,2}))?$/.exec(value);
    if (iso && Number(iso[2]) >= 1 && Number(iso[2]) <= 12)
        return Number(iso[2]) * 32 + Number(iso[3] || 0);
    const numeric = /^(\d{1,2})[-/.](\d{1,2})[-/.]\d{4}$/.exec(value);
    if (numeric) {
        const a = Number(numeric[1]),
            b = Number(numeric[2]);
        // When both conventions are valid, retain year precision instead of
        // silently choosing a locale. Equal day/month is unambiguous.
        if (a > 12) return b * 32 + a;
        if (b > 12 || a === b) return a * 32 + b;
        return 0;
    }
    const months = [
        'jan(?:uary)?',
        'feb(?:ruary)?',
        'mar(?:ch)?',
        'apr(?:il)?',
        'may',
        'jun(?:e)?',
        'jul(?:y)?',
        'aug(?:ust)?',
        'sep(?:t(?:ember)?)?',
        'oct(?:ober)?',
        'nov(?:ember)?',
        'dec(?:ember)?',
    ];
    for (let month = 0; month < months.length; month += 1) {
        const pattern = months[month];
        const match = new RegExp(
            `^(?:(\\d{1,2})\\s+)?${pattern}\\.?\\s+(?:(\\d{1,2}),?\\s+)?${year}$`,
        ).exec(value);
        if (match) {
            const day = Number(match[1] || match[2] || 0);
            if (
                !day ||
                parsePublicationYear(
                    `${year}-${String(month + 1).padStart(2, '0')}-${String(day).padStart(2, '0')}`,
                ) !== null
            )
                return (month + 1) * 32 + day;
        }
    }
    return 0;
};

// Parse each record independently, once. Pair-dependent date/number guessing can
// violate transitivity and silently discard suffixes or combined issue numbers.
// The server puts issues in the same order (Free_Library_Issue_Order): both are
// tested with tests/fixtures/issue-order.json.
export const sortChildItems = <T extends { readonly id?: unknown; readonly title?: unknown }>(
    items: readonly T[],
    sortField: string,
    sortOrder: ChildSortOrder,
    fields: ChronologyFields = {},
    valueFor: (item: T, key: string) => unknown = readChildSortValue,
) => {
    if (!sortField) return items;
    const direction = sortOrder === 'desc' ? -1 : 1;
    const tie = (a: T, b: T) =>
        direction * compareNaturalText(String(a.id ?? ''), String(b.id ?? ''));
    if (sortField === 'chronology') {
        const rows = items.map((item) => {
            const issue = parseIssueDesignation(valueFor(item, fields.issueField || 'issue'));
            const yearLabel = valueFor(item, fields.yearField || 'date');
            // An explicit ambiguous year is not missing metadata. Only absence
            // allows a combined issue/year label to supply the year instead.
            const year = normalizeSortText(yearLabel)
                ? parsePublicationYear(yearLabel)
                : issue.year;
            const known = year !== null && issue.year !== null && year !== issue.year ? null : year;
            return {
                item,
                year: known,
                calendar: calendarPosition(normalizeSortText(yearLabel), known),
                issue,
                volume: fields.volumeField
                    ? parseIssueDesignation(valueFor(item, fields.volumeField))
                    : null,
            };
        });
        const designation = (
            a: ReturnType<typeof parseIssueDesignation>,
            b: ReturnType<typeof parseIssueDesignation>,
        ) => {
            // Known numbers precede unrecognised labels; missing values stay last
            // in either direction. Never manufacture a number for prose labels.
            const rank = (v: typeof a) => (v.sequence !== null ? 0 : v.label ? 1 : 2);
            const rankDiff = rank(a) - rank(b);
            if (rankDiff) return rankDiff;
            return direction * compareNaturalText(a.sequence ?? a.label, b.sequence ?? b.label);
        };
        return rows
            .sort((a, b) => {
                if ((a.year === null) !== (b.year === null)) return a.year === null ? 1 : -1;
                if (a.year !== b.year) return direction * ((a.year ?? 0) - (b.year ?? 0));
                if (a.volume && b.volume) {
                    const volume = designation(a.volume, b.volume);
                    if (volume) return volume;
                }
                const issue = designation(a.issue, b.issue);
                if (issue) return issue;
                if (a.calendar !== b.calendar) return direction * (a.calendar - b.calendar);
                return (
                    direction *
                        compareNaturalText(
                            normalizeSortText(a.item.title),
                            normalizeSortText(b.item.title),
                        ) || tie(a.item, b.item)
                );
            })
            .map((row) => row.item);
    }

    // Retain scalar-number ordering outside archive mode. Parse only complete
    // numbers and use fixed buckets: pair-dependent coercion breaks transitivity.
    const rows = items.map((item) => {
        const value = normalizeSortText(valueFor(item, sortField));
        const isDesignation = sortField === 'issue' || sortField === 'volume';
        const key = isDesignation ? (parseIssueDesignation(value).sequence ?? value) : value;
        const numeric = !isDesignation && /^[+-]?\d+(?:\.\d+)?$/.test(value) ? Number(value) : NaN;
        const year = sortField === 'date' ? parsePublicationYear(value) : null;
        return {
            item,
            value,
            key,
            numeric,
            year,
            calendar: sortField === 'date' ? calendarPosition(value, year) : 0,
        };
    });
    return rows
        .sort((a, b) => {
            // Preserve missing-value placement for existing single-field sorts.
            // Chronology deliberately keeps unknowns last in either direction.
            if (!a.value && b.value) return -direction;
            if (a.value && !b.value) return direction;
            if (sortField === 'date') {
                if ((a.year === null) !== (b.year === null)) return a.year === null ? 1 : -1;
                if (a.year !== b.year) return direction * ((a.year ?? 0) - (b.year ?? 0));
                if (a.calendar !== b.calendar) return direction * (a.calendar - b.calendar);
                return direction * compareNaturalText(a.key, b.key) || tie(a.item, b.item);
            }
            if (Number.isFinite(a.numeric) !== Number.isFinite(b.numeric))
                return Number.isFinite(a.numeric) ? -direction : direction;
            if (Number.isFinite(a.numeric) && Number.isFinite(b.numeric)) {
                return direction * (a.numeric - b.numeric) || tie(a.item, b.item);
            }
            return direction * compareNaturalText(a.key, b.key) || tie(a.item, b.item);
        })
        .map((row) => row.item);
};
