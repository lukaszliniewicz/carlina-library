import { isRecord as record } from '../../utils/records';
/** Checked presentation fields only; these settings grant no item or field authority. */
export interface MetadataField {
    readonly label: string;
    readonly type: 'text' | 'number' | 'date' | 'textarea';
    readonly is_public?: boolean;
    readonly show_in_parent?: 'primary' | 'secondary' | 'hidden';
    readonly parent_label?: string;
}
interface CustomMetadataField extends MetadataField {
    readonly key: string;
}
interface ItemTypeConfiguration {
    readonly display_style: 'accordion' | 'grid' | 'parts';
    readonly label_structure: string;
    readonly label_auxiliary: string;
    readonly sub_unit_label: string;
    readonly child_sort_field: string;
    readonly child_sort_order?: 'asc' | 'desc';
    readonly child_sort_year_field: string;
    readonly child_sort_issue_field: string;
    readonly child_sort_volume_field: string;
    readonly fields: Readonly<Record<string, MetadataField>>;
    readonly custom_fields: readonly CustomMetadataField[];
    readonly hasMetadataConfiguration: boolean;
    readonly hasParentConfiguration: boolean;
}
const text = (value: unknown): string => (typeof value === 'string' ? value : '');
const field = (value: unknown): MetadataField | null => {
    if (!record(value) || typeof value.label !== 'string') return null;
    return {
        label: value.label,
        type:
            value.type === 'date' || value.type === 'number' || value.type === 'textarea'
                ? value.type
                : 'text',
        is_public: value.is_public !== false,
        show_in_parent:
            value.show_in_parent === 'primary' || value.show_in_parent === 'secondary'
                ? value.show_in_parent
                : 'hidden',
        ...(typeof value.parent_label === 'string' ? { parent_label: value.parent_label } : {}),
    };
};

/** Root type_config is canonical on both detail roots and children; never consult term aliases. */
export function readItemTypeConfiguration(value: unknown): ItemTypeConfiguration {
    let decoded: unknown = value;
    if (typeof value === 'string') {
        try {
            decoded = JSON.parse(value);
        } catch {
            decoded = null;
        }
    }
    const raw = record(decoded) ? decoded : {};
    const rawFields = record(raw.fields) ? raw.fields : {};
    const rawCustom: unknown[] = Array.isArray(raw.custom_fields) ? raw.custom_fields : [];
    const entries: Array<[string, MetadataField]> = [];
    for (const [key, candidate] of Object.entries(rawFields)) {
        const checked = field(candidate);
        if (checked) entries.push([key, checked]);
    }
    const fields = Object.fromEntries(entries);
    const customFields: CustomMetadataField[] = rawCustom.flatMap((candidate) => {
        const checked = field(candidate);
        return checked && record(candidate) && typeof candidate.key === 'string' && candidate.key
            ? [{ ...checked, key: candidate.key }]
            : [];
    });
    // Invalid descriptors must not turn an explicitly configured view into the default grid.
    const hasFields =
        (typeof raw.fields === 'object' && raw.fields !== null) || typeof raw.fields === 'string'
            ? Object.keys(raw.fields).length > 0
            : false;
    const hasParentConfiguration = [...Object.values(rawFields), ...rawCustom].some(
        (candidate) =>
            record(candidate) &&
            Boolean(candidate.show_in_parent) &&
            candidate.show_in_parent !== 'hidden',
    );
    return {
        display_style:
            raw.display_style === 'grid' || raw.display_style === 'parts'
                ? raw.display_style
                : 'accordion',
        label_structure: text(raw.label_structure),
        label_auxiliary: text(raw.label_auxiliary),
        sub_unit_label: text(raw.sub_unit_label),
        child_sort_field: text(raw.child_sort_field),
        ...(raw.child_sort_order === 'asc' || raw.child_sort_order === 'desc'
            ? { child_sort_order: raw.child_sort_order }
            : {}),
        child_sort_year_field: text(raw.child_sort_year_field),
        child_sort_issue_field: text(raw.child_sort_issue_field),
        child_sort_volume_field: text(raw.child_sort_volume_field),
        fields,
        custom_fields: customFields,
        hasMetadataConfiguration: hasFields || rawCustom.length > 0,
        hasParentConfiguration,
    };
}
