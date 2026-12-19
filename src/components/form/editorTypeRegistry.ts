/** Copied editor presentation only; registry configuration grants no write authority. */
export interface EditorMetadataField {
    readonly label: string;
    readonly type: 'text' | 'number' | 'date' | 'textarea';
    readonly marc: string;
}
export interface EditorCustomField extends EditorMetadataField {
    readonly key: string;
}
export interface EditorTypeConfiguration {
    readonly icon: string;
    readonly group: string;
    readonly desc: string;
    readonly display_style: string;
    readonly unit_mode: string;
    readonly child_label: string;
    readonly sub_unit_label: string;
    readonly label_auxiliary: string;
    readonly media_type: string;
    readonly supports_sub_units: boolean;
    readonly capabilities: readonly string[];
    readonly allowed_child_types: readonly string[];
    readonly allowed_grandchild_types: readonly string[];
    readonly allowed_auxiliary_types: readonly string[];
    readonly fields: Readonly<Record<string, EditorMetadataField>>;
    readonly custom_fields: readonly EditorCustomField[];
}
export interface EditorResourceType {
    readonly id: number;
    readonly name: string;
    readonly slug: string;
    readonly media_type: string;
    readonly logical_archetype: string | null;
    readonly allowed_roles: string | null;
    readonly is_subsidiary: number;
    readonly type_config: EditorTypeConfiguration;
}

const record = (value: unknown): value is Record<string, unknown> =>
    value !== null && typeof value === 'object' && !Array.isArray(value);
const text = (value: unknown): string => (typeof value === 'string' ? value : '');
const strings = (value: unknown): string[] =>
    Array.isArray(value) ? value.filter((entry): entry is string => typeof entry === 'string') : [];
const integer = (value: unknown): number | null => {
    if (typeof value !== 'string' && typeof value !== 'number') return null;
    const number = Number(value);
    return Number.isSafeInteger(number) && String(number) === String(value) ? number : null;
};
const field = (value: unknown): EditorMetadataField | null => {
    if (!record(value) || typeof value.label !== 'string') return null;
    return {
        label: value.label,
        type:
            value.type === 'number' || value.type === 'date' || value.type === 'textarea'
                ? value.type
                : 'text',
        marc: text(value.marc),
    };
};

/** The service also emits decoded scalar/list values; none are editor settings. */
export function readEditorTypeConfiguration(value: unknown): EditorTypeConfiguration {
    if (typeof value === 'string') {
        try {
            value = JSON.parse(value) as unknown;
        } catch {
            value = null;
        }
    }
    const raw = record(value) ? value : {};
    const fields: Array<[string, EditorMetadataField]> = [];
    if (record(raw.fields)) {
        for (const [key, candidate] of Object.entries(raw.fields)) {
            const checked = field(candidate);
            if (checked) fields.push([key, checked]);
        }
    }
    const customFields: EditorCustomField[] = [];
    if (Array.isArray(raw.custom_fields)) {
        for (const candidate of raw.custom_fields) {
            const checked = field(candidate);
            if (checked && record(candidate) && typeof candidate.key === 'string' && candidate.key)
                customFields.push({ ...checked, key: candidate.key });
        }
    }
    return {
        icon: text(raw.icon),
        group: text(raw.group),
        desc: text(raw.desc),
        display_style: text(raw.display_style),
        unit_mode: text(raw.unit_mode),
        child_label: text(raw.child_label),
        sub_unit_label: text(raw.sub_unit_label),
        label_auxiliary: text(raw.label_auxiliary),
        media_type: text(raw.media_type),
        supports_sub_units: raw.supports_sub_units === true,
        capabilities: strings(raw.capabilities),
        allowed_child_types: strings(raw.allowed_child_types),
        allowed_grandchild_types: strings(raw.allowed_grandchild_types),
        allowed_auxiliary_types: strings(raw.allowed_auxiliary_types),
        fields: Object.fromEntries(fields),
        custom_fields: customFields,
    };
}

/** The current taxonomy endpoint is flat and emits id, never a term_id alias. */
export function readEditorTypeRegistry(value: unknown): EditorResourceType[] {
    if (!Array.isArray(value)) throw new Error('Invalid editor type registry.');
    const ids = new Set<number>();
    return value.map((candidate: unknown) => {
        if (!record(candidate)) throw new Error('Invalid editor type.');
        const id = integer(candidate.id);
        const subsidiary = integer(candidate.is_subsidiary);
        if (
            id === null ||
            id < 1 ||
            ids.has(id) ||
            subsidiary === null ||
            typeof candidate.name !== 'string' ||
            typeof candidate.slug !== 'string' ||
            typeof candidate.media_type !== 'string' ||
            (candidate.logical_archetype !== null &&
                typeof candidate.logical_archetype !== 'string') ||
            (candidate.allowed_roles !== null && typeof candidate.allowed_roles !== 'string') ||
            !Object.prototype.hasOwnProperty.call(candidate, 'type_config')
        )
            throw new Error('Invalid editor type.');
        ids.add(id);
        return {
            id,
            name: candidate.name,
            slug: candidate.slug,
            media_type: candidate.media_type,
            logical_archetype: candidate.logical_archetype,
            allowed_roles: candidate.allowed_roles,
            is_subsidiary: subsidiary,
            type_config: readEditorTypeConfiguration(candidate.type_config),
        };
    });
}

/** Retained until stored seed rows have explicit archetype conversion evidence. */
export const isAuxiliaryEditorType = (type: EditorResourceType): boolean =>
    type.logical_archetype === 'auxiliary' ||
    ['transcript', 'presentation-slides', 'handout', 'related-reading'].includes(type.slug);
