import { __ } from '@wordpress/i18n';
import type { Dispatch, SetStateAction } from 'react';
import type { EditorTypeConfiguration } from './editorTypeRegistry';
import { CustomMetadataFields, MappedMetadataFields } from './MetadataFields';
import type { EditorMetadataDraft, EditorMetadataUpdate } from './editorMetadataDraft';

interface DynamicFieldRendererProps<T extends EditorMetadataDraft> {
    config: EditorTypeConfiguration;
    formData: T;
    setFormData: Dispatch<SetStateAction<T>>;
}

function DynamicFieldRenderer<T extends EditorMetadataDraft>({
    config,
    formData,
    setFormData,
}: DynamicFieldRendererProps<T>) {
    if (Object.keys(config.fields).length === 0 && config.custom_fields.length === 0) return null;
    const update = (change: EditorMetadataUpdate) =>
        setFormData((current) => ({ ...current, ...change(current) }));
    return (
        <div className="fl-bg-sunken p-5 rounded-lg border fl-border-border mt-4 animate-fade-in">
            <h4 className="font-bold fl-text-text border-b fl-border-border pb-2 mb-4">
                {__('Metadata Details', 'free-library')}
            </h4>
            <div className="grid grid-cols-1 md:grid-cols-2 gap-5">
                <MappedMetadataFields fields={config.fields} data={formData} onChange={update} />
                <CustomMetadataFields
                    fields={config.custom_fields}
                    data={formData}
                    onChange={update}
                />
            </div>
        </div>
    );
}
export default DynamicFieldRenderer;
