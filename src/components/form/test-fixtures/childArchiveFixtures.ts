export const childArchiveRow = (
    id: number,
    fields: Record<string, unknown> = {},
): Record<string, unknown> => ({
    id,
    parent_id: 9,
    title: `Child ${id}`,
    status: 'publish',
    date_display: '2026',
    menu_order: '0',
    terms: { type: [{ name: 'Issue', slug: 'issue' }] },
    capabilities: { edit: true },
    ...fields,
});
export const childArchiveResponse = (
    data: unknown = [childArchiveRow(11), childArchiveRow(12)],
    values: Record<string, string | null> = { 'X-WP-Total': '2', 'X-WP-TotalPages': '1' },
    status = 200,
) => ({
    ok: status >= 200 && status < 300,
    status,
    data,
    headers: {
        get: (name: string) =>
            Object.entries(values).find(([key]) => key.toLowerCase() === name.toLowerCase())?.[1] ??
            null,
    },
});
export const childArchiveAcknowledgement = (ids: readonly number[] = [12, 11], parentId = 9) => ({
    message: 'Order saved.',
    items: ids.map((id, index) => ({ id, parent_id: parentId, menu_order: index + 1 })),
});
