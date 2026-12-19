/** Public, published-only course cards supplied by the LMS authority through Library. */
export interface AuthorCourse {
    course_id: number;
    published_revision_id: number;
    library_item_id: number;
    title: string;
    description: string;
    type: string;
    url: string;
}

/** Old servers and malformed optional data must not create links or hide Library resources. */
export function getAuthorCourses(value: unknown): AuthorCourse[] {
    if (!Array.isArray(value)) return [];
    const seen = new Set<number>();
    const courses: AuthorCourse[] = [];
    for (const entry of value) {
        if (!entry || typeof entry !== 'object') continue;
        const row = entry as Record<string, unknown>;
        if (
            typeof row.course_id !== 'number' ||
            !Number.isSafeInteger(row.course_id) ||
            row.course_id <= 0 ||
            typeof row.published_revision_id !== 'number' ||
            !Number.isSafeInteger(row.published_revision_id) ||
            row.published_revision_id <= 0 ||
            typeof row.library_item_id !== 'number' ||
            !Number.isSafeInteger(row.library_item_id) ||
            row.library_item_id < 0 ||
            typeof row.title !== 'string' ||
            !row.title.trim() ||
            typeof row.url !== 'string' ||
            seen.has(row.course_id)
        )
            continue;
        try {
            const url = new URL(row.url);
            if (!['https:', 'http:'].includes(url.protocol) || url.username || url.password)
                continue;
        } catch {
            continue;
        }
        seen.add(row.course_id);
        courses.push({
            course_id: row.course_id,
            published_revision_id: row.published_revision_id,
            library_item_id: row.library_item_id,
            title: row.title,
            description: typeof row.description === 'string' ? row.description : '',
            type: typeof row.type === 'string' ? row.type : '',
            url: row.url,
        });
    }
    return courses;
}

/** Replace duplicate course roots with LMS links, but keep recordings and other resources. */
export function withoutAuthorCourseRoots<T extends { id: number | string }>(
    items: T[],
    courses: AuthorCourse[],
): T[] {
    const roots = new Set(courses.map((course) => course.library_item_id).filter((id) => id > 0));
    return items.filter((item) => !roots.has(Number(item.id)));
}
