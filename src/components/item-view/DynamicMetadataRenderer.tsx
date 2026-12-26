import { __ } from '@wordpress/i18n';
import { isRecord } from '../../utils/records';
import { readItemTypeConfiguration, type MetadataField } from './typeConfiguration';
import { readMetadataValue, readOwnMetadataValue, readMetadataSubjects } from './metadataFields';
import { fieldLabel } from '../../utils/fieldLabels';
import SectionHeading from './SectionHeading';
import { readRights, rightsSentence } from '../../editions/rights';

interface DynamicMetadataRendererProps {
    item: unknown;
}

const DynamicMetadataRenderer = ({ item }: DynamicMetadataRendererProps) => {
    if (!isRecord(item)) return null;
    const source = item;
    const config = readItemTypeConfiguration(source.type_config);
    const displayedFields: Readonly<Record<string, MetadataField>> = config.hasMetadataConfiguration
        ? config.fields
        : {
              publisher: { label: __('Publisher', 'free-library'), type: 'text' },
              date_display: { label: __('Date', 'free-library'), type: 'text' },
              identifier_1: { label: __('ISBN/Identifier', 'free-library'), type: 'text' },
              extent: { label: __('Pages/Duration', 'free-library'), type: 'text' },
          };

    // 2. Build Fields List
    const fields: { label: string; value: string; fullWidth?: boolean }[] = [];

    Object.entries(displayedFields).forEach(([dbColumn, fieldConfig]) => {
        // The single-item display setting is independent of parent-list placement.
        if (fieldConfig.is_public === false) return;

        const value = readOwnMetadataValue(item, dbColumn, fieldConfig.type === 'date');
        if (value !== null) fields.push({ label: fieldLabel(fieldConfig.label), value });
    });

    // Custom Fields
    config.custom_fields.forEach((cf) => {
        // Apply this view's display setting; it grants no field authority.
        if (cf.is_public === false) return;

        const value = readOwnMetadataValue(source.extra_data, cf.key);
        if (value !== null)
            fields.push({ label: fieldLabel(cf.label), value, fullWidth: cf.type === 'textarea' });
    });

    const language = readMetadataValue(source.language);
    if (
        language !== null &&
        !fields.some((field) => field.label === __('Language', 'free-library'))
    )
        fields.push({ label: __('Language', 'free-library'), value: language });
    const terms = source.terms;
    const subjects = readMetadataSubjects(isRecord(terms) ? terms.content_category : undefined);
    if (subjects !== null) fields.push({ label: __('Subject', 'free-library'), value: subjects });

    const rights = readRights(source.rights);
    if (rights)
        fields.push({
            label: __('Rights', 'free-library'),
            value: rightsSentence(rights),
            fullWidth: true,
        });

    if (fields.length === 0) return null;

    return (
        <div className="mb-10">
            <SectionHeading title={__('Details', 'free-library')} icon="info" />

            <div className="rounded-xl border fl-border-border overflow-hidden">
                <dl className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 divide-y sm:divide-y-0 sm:divide-x fl-metadata-fields m-0">
                    {fields.map((field, i) => (
                        <div
                            key={i}
                            className={`p-4 sm:p-5 hover:fl-bg-sunken transition-colors ${field.fullWidth ? 'col-span-full sm:border-t fl-border-border sm:divide-x-0' : ''}`}
                        >
                            <dt className="text-[10px] font-bold fl-text-muted uppercase tracking-wider mb-1">
                                {field.label}
                            </dt>
                            <dd className="text-sm font-medium fl-text-text leading-snug break-words m-0">
                                {field.value}
                            </dd>
                        </div>
                    ))}
                </dl>
            </div>
        </div>
    );
};

export default DynamicMetadataRenderer;
