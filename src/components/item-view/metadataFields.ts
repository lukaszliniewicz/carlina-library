import { isRecord as record } from '../../utils/records';
import { formatDate } from '../../utils/date';
import { fieldLabel } from '../../utils/fieldLabels';
import { readItemTypeConfiguration } from './typeConfiguration';

/** Admit display text before React or date formatting; retain existing zero/empty behavior. */
export function readMetadataValue(value: unknown, date = false): string | null {
    if (
        (typeof value !== 'string' || !value) &&
        (typeof value !== 'number' || !Number.isFinite(value) || value === 0)
    )
        return null;
    const text = String(value);
    return date ? formatDate(text) : text;
}
export function readOwnMetadataValue(value: unknown, key: string, date = false): string | null {
    return record(value) && Object.prototype.hasOwnProperty.call(value, key)
        ? readMetadataValue(value[key], date)
        : null;
}

/** A malformed optional subject list must not become a partial or object-string label. */
export function readMetadataSubjects(value: unknown): string | null {
    if (!Array.isArray(value) || value.length === 0) return null;
    const names: string[] = [];
    for (const candidate of value) {
        if (!record(candidate) || typeof candidate.name !== 'string' || !candidate.name)
            return null;
        names.push(candidate.name);
    }
    return names.join(', ');
}
interface ParentMetadataEntry {
    readonly key: string;
    readonly label: string;
    readonly value: string;
}

/** Project both parent-list positions once, preserving each caller's unconfigured fallback. */
export function readParentMetadata(
    value: unknown,
    includeUnplacedCustom = false,
): {
    primary: readonly ParentMetadataEntry[];
    secondary: readonly ParentMetadataEntry[];
} {
    const result: { primary: ParentMetadataEntry[]; secondary: ParentMetadataEntry[] } = {
        primary: [],
        secondary: [],
    };
    if (!record(value)) return result;
    const config = readItemTypeConfiguration(value.type_config);
    for (const [key, field] of Object.entries(config.fields)) {
        const placement = field.show_in_parent;
        if (placement !== 'primary' && placement !== 'secondary') continue;
        const text = readOwnMetadataValue(value, key, field.type === 'date');
        if (text !== null)
            result[placement].push({
                key: `column:${key}`,
                label: fieldLabel(field.parent_label ?? field.label),
                value: text,
            });
    }
    config.custom_fields.forEach((field, index) => {
        const placement = field.show_in_parent;
        if (placement !== 'primary' && placement !== 'secondary') return;
        const text = readOwnMetadataValue(value.extra_data, field.key);
        if (text !== null)
            result[placement].push({
                key: `custom:${index}:${field.key}`,
                label: fieldLabel(field.parent_label ?? field.label),
                value: text,
            });
    });
    if (!config.hasParentConfiguration) {
        const date = readOwnMetadataValue(value, 'date_display', true);
        if (date !== null)
            result.secondary.push({ key: 'column:date_display', label: '', value: date });
        if (includeUnplacedCustom)
            config.custom_fields.forEach((field, index) => {
                if (field.is_public === false) return;
                const text = readOwnMetadataValue(value.extra_data, field.key);
                if (text !== null)
                    result.secondary.push({
                        key: `custom:${index}:${field.key}`,
                        label: fieldLabel(field.label),
                        value: text,
                    });
            });
    }
    return result;
}
