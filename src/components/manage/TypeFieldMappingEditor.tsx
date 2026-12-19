import { useId, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import Icon from '../Icon';
import type { TypeCustomField, TypeMetadataField } from './typeManagementModel';

export interface TypeCustomFieldDraft {
    readonly rowId: number;
    readonly value: TypeCustomField;
}
interface DisplayPatch {
    readonly is_public?: boolean;
    readonly show_in_parent?: string;
    readonly parent_label?: string;
}
interface DisplayProps {
    config: TypeMetadataField;
    fieldId: string;
    onChange: (patch: DisplayPatch) => void;
}

/** Stable component identity preserves focus while a controlled field changes. */
const FieldDisplaySettings = ({ config, fieldId, onChange }: DisplayProps) => (
    <div className="mt-3 space-y-4 rounded-md border fl-border-border fl-bg-surface p-3 text-sm shadow-inner">
        <label
            htmlFor={`${fieldId}-public`}
            className="flex cursor-pointer items-center font-medium fl-text-text"
        >
            <input
                id={`${fieldId}-public`}
                type="checkbox"
                checked={config.is_public !== false}
                onChange={(event) => onChange({ is_public: event.target.checked })}
                className="mr-2 rounded fl-text-link focus:fl-ring-focus"
            />
            {__('Show in Single Item View (Metadata Grid)', 'free-library')}
        </label>
        <div className="grid grid-cols-1 gap-4 border-t fl-border-border pt-2 sm:grid-cols-2">
            <div>
                <label
                    htmlFor={`${fieldId}-display`}
                    className="mb-1 block text-[10px] font-bold uppercase fl-text-muted"
                >
                    {__('List/Accordion Display', 'free-library')}
                </label>
                <select
                    id={`${fieldId}-display`}
                    value={config.show_in_parent || 'hidden'}
                    onChange={(event) => onChange({ show_in_parent: event.target.value })}
                    className="w-full rounded border fl-border-control-border p-2 text-sm focus:fl-border-focus"
                >
                    <option value="hidden">{__('Hidden', 'free-library')}</option>
                    <option value="primary">{__('Primary (Next to Title)', 'free-library')}</option>
                    <option value="secondary">
                        {__('Secondary (Below Title)', 'free-library')}
                    </option>
                    {config.show_in_parent &&
                        !['hidden', 'primary', 'secondary'].includes(config.show_in_parent) && (
                            <option value={config.show_in_parent}>{config.show_in_parent}</option>
                        )}
                </select>
            </div>
            {config.show_in_parent && config.show_in_parent !== 'hidden' && (
                <div>
                    <label
                        htmlFor={`${fieldId}-parent-label`}
                        className="mb-1 block text-[10px] font-bold uppercase fl-text-muted"
                        title={__('Overrides the main label in lists', 'free-library')}
                    >
                        {__('List Label Override', 'free-library')}
                    </label>
                    <input
                        id={`${fieldId}-parent-label`}
                        type="text"
                        value={config.parent_label || ''}
                        onChange={(event) => onChange({ parent_label: event.target.value })}
                        placeholder={config.label || ''}
                        className="w-full rounded border fl-border-control-border p-2 text-sm"
                    />
                </div>
            )}
        </div>
        <p className="text-[10px] italic fl-text-muted">
            {__(
                'Note: List display settings only apply to units shown inside a parent container (like Sessions in a Course).',
                'free-library',
            )}
        </p>
    </div>
);

interface Props {
    fields: Readonly<Record<string, TypeMetadataField>>;
    customFields: readonly TypeCustomFieldDraft[];
    onChangeField: (key: string, value: TypeMetadataField | null) => void;
    onChangeCustom: (rowId: number, value: TypeCustomField) => void;
    onRemoveCustom: (rowId: number) => void;
    onAddCustom: () => void;
}

/** Field configuration owns its rows; metadata keys never identify React rows. */
const TypeFieldMappingEditor = ({
    fields,
    customFields,
    onChangeField,
    onChangeCustom,
    onRemoveCustom,
    onAddCustom,
}: Props) => {
    const prefix = useId();
    const [expanded, setExpanded] = useState<string | null>(null);
    const columns = [
        ['publisher', __('Publisher', 'free-library')],
        ['container_title', __('Container (Journal/Series)', 'free-library')],
        ['identifier_1', __('Identifier 1 (ISBN/ISSN)', 'free-library')],
        ['identifier_2', __('Identifier 2 (DOI)', 'free-library')],
        ['part_detail_1', __('Part Detail 1 (Volume)', 'free-library')],
        ['part_detail_2', __('Part Detail 2 (Issue)', 'free-library')],
        ['extent', __('Extent (Pages/Duration)', 'free-library')],
        ['date_display', __('Date', 'free-library')],
        ['date_end', __('End Date', 'free-library')],
    ] as const;
    const toggle = (id: string) => setExpanded((current) => (current === id ? null : id));
    return (
        <div className="mt-6 border-t fl-border-border pt-6">
            <h5 className="mb-2 font-bold fl-text-text">{__('Field Mapping', 'free-library')}</h5>
            <p className="mb-4 text-xs fl-text-muted">
                {__(
                    'MARC codes are reserved for a planned MARC export. They are stored but do not affect anything today.',
                    'free-library',
                )}
            </p>
            <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                {columns.map(([key, name]) => {
                    const config = fields[key];
                    const active = config !== undefined;
                    const rowId = `standard-${key}`;
                    return (
                        <div
                            key={key}
                            className={`rounded border p-3 transition-colors ${active ? 'fl-bg-surface fl-border-control-border' : 'fl-bg-sunken fl-border-border opacity-80'}`}
                        >
                            <div className="mb-2 flex items-center justify-between">
                                <span className="text-xs font-bold uppercase fl-text-muted">
                                    {name}
                                </span>
                                {config && (
                                    <button
                                        type="button"
                                        onClick={() => toggle(rowId)}
                                        aria-label={sprintf(
                                            /* translators: %s: field name. */ __(
                                                'Display settings for %s',
                                                'free-library',
                                            ),
                                            name,
                                        )}
                                        aria-expanded={expanded === rowId}
                                        className="rounded p-1 fl-text-muted hover:fl-bg-selection"
                                    >
                                        <Icon name="visibility" />
                                    </button>
                                )}
                            </div>
                            <div className="flex gap-2">
                                <input
                                    aria-label={`${name} ${__('label', 'free-library')}`}
                                    type="text"
                                    placeholder={__('Label (activates field)', 'free-library')}
                                    value={config?.label || ''}
                                    onChange={(event) =>
                                        onChangeField(
                                            key,
                                            event.target.value
                                                ? {
                                                      ...config,
                                                      label: event.target.value,
                                                      type: config?.type || 'text',
                                                  }
                                                : null,
                                        )
                                    }
                                    className="w-full rounded border fl-border-control-border p-1.5 text-sm"
                                />
                                <input
                                    aria-label={`${name} ${__('MARC code', 'free-library')}`}
                                    type="text"
                                    placeholder={__('MARC', 'free-library')}
                                    value={config?.marc || ''}
                                    disabled
                                    className="w-20 rounded border fl-border-control-border p-1.5 font-mono text-sm"
                                />
                            </div>
                            {config && expanded === rowId && (
                                <FieldDisplaySettings
                                    config={config}
                                    fieldId={`${prefix}-${rowId}`}
                                    onChange={(patch) =>
                                        onChangeField(key, { ...config, ...patch })
                                    }
                                />
                            )}
                        </div>
                    );
                })}
            </div>
            <div className="mt-8 border-t fl-border-border pt-6">
                <h6 className="mb-2 font-bold fl-text-text">
                    {__('Custom Extended Fields', 'free-library')}
                </h6>
                <p className="mb-4 text-xs fl-text-muted">
                    {__(
                        'Add extra fields that are not covered by the standard database columns. These are stored as JSON. The "Key" must be unique and lowercase (e.g., "edition", "illustrator").',
                        'free-library',
                    )}
                </p>
                <div className="space-y-4">
                    {customFields.map(({ rowId, value: config }) => {
                        const identity = `custom-${rowId}`;
                        const id = `${prefix}-${identity}`;
                        return (
                            <div
                                key={rowId}
                                className="relative rounded border fl-border-border fl-bg-sunken p-3"
                            >
                                <div className="mb-2 flex items-center justify-between pr-8">
                                    <h6 className="text-xs font-bold uppercase fl-text-muted">
                                        {config.label || __('New Field', 'free-library')}
                                    </h6>
                                    <button
                                        type="button"
                                        onClick={() => toggle(identity)}
                                        aria-label={sprintf(
                                            /* translators: %s: field name. */ __(
                                                'Display settings for %s',
                                                'free-library',
                                            ),
                                            config.label || config.key,
                                        )}
                                        aria-expanded={expanded === identity}
                                        className="rounded p-1 fl-text-muted hover:fl-bg-selection"
                                    >
                                        <Icon name="visibility" />
                                    </button>
                                </div>
                                <div className="mb-3 grid grid-cols-1 gap-3 sm:grid-cols-2">
                                    <div>
                                        <label
                                            htmlFor={`${id}-key`}
                                            className="mb-1 block text-[10px] font-bold uppercase fl-text-muted"
                                        >
                                            {__('Key (Internal)', 'free-library')}
                                        </label>
                                        <input
                                            id={`${id}-key`}
                                            type="text"
                                            value={config.key}
                                            onChange={(event) =>
                                                onChangeCustom(rowId, {
                                                    ...config,
                                                    key: event.target.value
                                                        .toLowerCase()
                                                        .replace(/[^a-z0-9_]/g, ''),
                                                })
                                            }
                                            placeholder="e.g. edition_statement"
                                            className="w-full rounded border fl-border-control-border fl-bg-surface p-2 font-mono text-sm"
                                        />
                                    </div>
                                    <div>
                                        <label
                                            htmlFor={`${id}-label`}
                                            className="mb-1 block text-[10px] font-bold uppercase fl-text-muted"
                                        >
                                            {__('Label (Public)', 'free-library')}
                                        </label>
                                        <input
                                            id={`${id}-label`}
                                            type="text"
                                            value={config.label || ''}
                                            onChange={(event) =>
                                                onChangeCustom(rowId, {
                                                    ...config,
                                                    label: event.target.value,
                                                })
                                            }
                                            placeholder={__('e.g. Edition', 'free-library')}
                                            className="w-full rounded border fl-border-control-border p-2 text-sm"
                                        />
                                    </div>
                                </div>
                                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                    <div>
                                        <label
                                            htmlFor={`${id}-marc`}
                                            className="mb-1 block text-[10px] font-bold uppercase fl-text-muted"
                                        >
                                            {__('MARC Code', 'free-library')}
                                        </label>
                                        <input
                                            id={`${id}-marc`}
                                            type="text"
                                            value={config.marc || ''}
                                            disabled
                                            placeholder="e.g. 250$a"
                                            className="w-full rounded border fl-border-control-border p-2 font-mono text-sm"
                                        />
                                    </div>
                                    <div>
                                        <label
                                            htmlFor={`${id}-type`}
                                            className="mb-1 block text-[10px] font-bold uppercase fl-text-muted"
                                        >
                                            {__('Input Type', 'free-library')}
                                        </label>
                                        <select
                                            id={`${id}-type`}
                                            value={config.type || 'text'}
                                            onChange={(event) =>
                                                onChangeCustom(rowId, {
                                                    ...config,
                                                    type: event.target.value,
                                                })
                                            }
                                            className="w-full rounded border fl-border-control-border p-2 text-sm"
                                        >
                                            <option value="text">
                                                {__('Single Line Text', 'free-library')}
                                            </option>
                                            <option value="textarea">
                                                {__('Multi-line Text', 'free-library')}
                                            </option>
                                            {config.type &&
                                                !['text', 'textarea'].includes(config.type) && (
                                                    <option value={config.type}>
                                                        {config.type}
                                                    </option>
                                                )}
                                        </select>
                                    </div>
                                </div>
                                {expanded === identity && (
                                    <FieldDisplaySettings
                                        config={config}
                                        fieldId={`${id}-display`}
                                        onChange={(patch) =>
                                            onChangeCustom(rowId, { ...config, ...patch })
                                        }
                                    />
                                )}
                                <button
                                    type="button"
                                    onClick={() => onRemoveCustom(rowId)}
                                    className="absolute right-2 top-2 rounded-full p-1 fl-text-muted hover:fl-text-danger"
                                    aria-label={sprintf(
                                        /* translators: %s: field name. */ __(
                                            'Remove custom field %s',
                                            'free-library',
                                        ),
                                        config.label || config.key,
                                    )}
                                >
                                    <Icon name="trash" />
                                </button>
                            </div>
                        );
                    })}
                </div>
                <button
                    type="button"
                    onClick={onAddCustom}
                    className="mt-4 flex items-center gap-1 rounded fl-bg-selection px-3 py-2 text-sm font-medium fl-text-link"
                >
                    <Icon name="plus-alt2" />
                    {__('Add Custom Field', 'free-library')}
                </button>
            </div>
        </div>
    );
};

export default TypeFieldMappingEditor;
