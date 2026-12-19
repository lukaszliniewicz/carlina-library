import { useId } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import type { EditorCustomField, EditorMetadataField } from './editorTypeRegistry';
import {
    changeCustomMetadataField,
    changeMetadataField,
    readCustomMetadataField,
    readMetadataField,
    type EditorMetadataDraft,
    type EditorMetadataUpdate,
} from './editorMetadataDraft';

interface Props {
    data: EditorMetadataDraft;
    onChange: (update: EditorMetadataUpdate) => void;
    compact?: boolean;
}
const UnavailableValue = ({ id }: { id: string }) => (
    <p id={id} className="mt-1 text-xs fl-text-warning">
        {__('This field cannot be edited here.', 'free-library')}
    </p>
);

/** Shared field controls; callers retain their root or logical-row update owner. */
export function MappedMetadataFields({
    fields,
    data,
    onChange,
    compact = false,
}: Props & { fields: Readonly<Record<string, EditorMetadataField>> }) {
    const prefix = useId();
    return (
        <>
            {Object.entries(fields).map(([key, field]) => {
                const id = `${prefix}-mapped-${encodeURIComponent(key)}`;
                const value = readMetadataField(data, key);
                return (
                    <div key={key}>
                        <label
                            htmlFor={id}
                            className={
                                compact
                                    ? 'block text-xs font-bold fl-text-muted uppercase mb-1'
                                    : 'block text-sm font-bold mb-1'
                            }
                        >
                            {field.label}
                            {!compact && field.marc && (
                                <span className="ml-2 text-[10px] fl-text-muted font-mono font-normal">
                                    MARC: {field.marc}
                                </span>
                            )}
                        </label>
                        <input
                            id={id}
                            type={
                                key === 'date_display' || key === 'date_end'
                                    ? 'text'
                                    : field.type === 'date'
                                      ? 'date'
                                      : field.type === 'number'
                                        ? 'number'
                                        : 'text'
                            }
                            value={value.text}
                            disabled={!value.available}
                            aria-describedby={!value.available ? `${id}-unavailable` : undefined}
                            placeholder={
                                key === 'date_display'
                                    ? __('Year or date', 'free-library')
                                    : key === 'date_end'
                                      ? __('YYYY-MM-DD or YYYY-MM-DD HH:MM:SS', 'free-library')
                                      : undefined
                            }
                            onChange={(event) =>
                                onChange(changeMetadataField(key, event.target.value))
                            }
                            className={
                                compact
                                    ? 'w-full p-2 border rounded'
                                    : 'w-full p-2 border fl-border-control-border rounded focus:fl-ring-focus'
                            }
                        />
                        {!value.available && <UnavailableValue id={`${id}-unavailable`} />}
                    </div>
                );
            })}
        </>
    );
}

export function CustomMetadataFields({
    fields,
    data,
    onChange,
    compact = false,
}: Props & { fields: readonly EditorCustomField[] }) {
    const prefix = useId();
    return (
        <>
            {fields.map((field) => {
                const id = `${prefix}-custom-${encodeURIComponent(field.key)}`;
                const value = readCustomMetadataField(data, field.key);
                const control = {
                    id,
                    value: value.text,
                    disabled: !value.available,
                    'aria-describedby': !value.available ? `${id}-unavailable` : undefined,
                    onChange: (event: React.ChangeEvent<HTMLInputElement | HTMLTextAreaElement>) =>
                        onChange(changeCustomMetadataField(field.key, event.target.value)),
                    className: compact
                        ? 'w-full p-2 border fl-border-border rounded'
                        : 'w-full p-2 border fl-border-border fl-bg-info-surface rounded focus:fl-ring-focus',
                };
                return (
                    <div
                        key={field.key}
                        className={field.type === 'textarea' ? 'col-span-full' : ''}
                    >
                        <label
                            htmlFor={id}
                            className={
                                compact
                                    ? 'block text-xs font-bold fl-text-muted uppercase mb-1'
                                    : 'block text-sm font-bold mb-1 fl-text-info'
                            }
                        >
                            {field.label}
                            {!compact && field.marc && (
                                <span className="ml-2 text-[10px] fl-text-muted font-mono font-normal">
                                    MARC: {field.marc}
                                </span>
                            )}
                        </label>
                        {field.type === 'textarea' ? (
                            <textarea {...control} rows={compact ? 2 : 3} />
                        ) : (
                            <input {...control} type="text" />
                        )}
                        {!value.available && <UnavailableValue id={`${id}-unavailable`} />}
                    </div>
                );
            })}
        </>
    );
}
