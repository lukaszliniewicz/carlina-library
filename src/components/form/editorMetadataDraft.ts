const metadataKeys = [
    'publisher',
    'container_title',
    'identifier_1',
    'identifier_2',
    'part_detail_1',
    'part_detail_2',
    'extent',
    'date_display',
    'date_end',
] as const;
type MetadataKey = (typeof metadataKeys)[number];
const supported = new Set<string>(metadataKeys);

/** Fields remain untrusted until the owning control admits their display value. */
export type EditorMetadataDraft = Partial<Record<MetadataKey, unknown>> & { extra_data?: unknown };
type MetadataPatch = Partial<Record<MetadataKey, string>> & {
    extra_data?: Record<string, unknown>;
};
export type EditorMetadataUpdate = (current: EditorMetadataDraft) => MetadataPatch;
interface TextValue {
    readonly available: boolean;
    readonly text: string;
}
const unavailable: TextValue = { available: false, text: '' };
const textValue = (value: unknown): TextValue => {
    if (value === undefined || value === null) return { available: true, text: '' };
    if (typeof value === 'string' || (typeof value === 'number' && Number.isFinite(value)))
        return { available: true, text: String(value) };
    return unavailable;
};
const bag = (value: unknown): Readonly<Record<string, unknown>> | null => {
    if (value === undefined || value === null) return {};
    // Native empty PHP arrays and indexed extension keys remain readable/preserved.
    return typeof value === 'object' ? (value as Readonly<Record<string, unknown>>) : null;
};
const own = (value: Readonly<Record<string, unknown>>, key: string): unknown =>
    Object.prototype.propertyIsEnumerable.call(value, key) ? value[key] : undefined;

export function readMetadataField(data: EditorMetadataDraft, key: string): TextValue {
    return supported.has(key) ? textValue(own(data, key)) : unavailable;
}
export function readCustomMetadataField(data: EditorMetadataDraft, key: string): TextValue {
    const values = bag(data.extra_data);
    return values === null ? unavailable : textValue(own(values, key));
}
export const changeMetadataField =
    (key: string, value: string): EditorMetadataUpdate =>
    (current) =>
        readMetadataField(current, key).available ? { [key]: value } : {};
export const changeCustomMetadataField =
    (key: string, value: string): EditorMetadataUpdate =>
    (current) => {
        const values = bag(current.extra_data);
        return values !== null && readCustomMetadataField(current, key).available
            ? { extra_data: { ...values, [key]: value } }
            : {};
    };
