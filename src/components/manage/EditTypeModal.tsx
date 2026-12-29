import { useState, useRef, useId } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import Modal from '../Modal';
import TypeFieldMappingEditor, { type TypeCustomFieldDraft } from './TypeFieldMappingEditor';
import {
    configurationText,
    configurationList,
    mergeTypeConfiguration,
    validTypeCustomFields,
    type ManagedResourceType,
    type ManagedTypeRegistry,
    type TypeMetadataField,
    type TypeEditPayload,
    type TypeJson,
    type TypeJsonObject,
} from './typeManagementModel';
import { resolveChildSortConfig, resolveChronologyFields } from '../../utils/sorting';

interface Props {
    resourceType: ManagedResourceType;
    registry: ManagedTypeRegistry;
    pending: boolean;
    canSave: boolean;
    onReload?: () => void;
    onClose: () => void;
    onSave: (payload: TypeEditPayload) => void;
}

/** A captured type snapshot owns this draft until explicit completion or dismissal. */
const EditTypeModal = ({
    resourceType,
    registry,
    pending,
    canSave,
    onReload,
    onClose,
    onSave,
}: Props) => {
    const configuration = resourceType.configuration;
    const allTerms = registry.types;
    const [name, setName] = useState(resourceType.name);
    const [description, setDescription] = useState(resourceType.description || '');
    const [mediaType, setMediaType] = useState(resourceType.media_type);
    const [logicalArchetype, setLogicalArchetype] = useState(resourceType.logical_archetype || '');
    const [displayStyle, setDisplayStyle] = useState(() =>
        configurationText(configuration, 'display_style', 'accordion'),
    );
    // Reserved: kept so a stored value round-trips, but nothing consumes it yet.
    const [titleTemplate] = useState(() => configurationText(configuration, 'title_template'));
    const [supportsSubUnits, setSupportsSubUnits] = useState(
        configuration.source.supports_sub_units === true,
    );
    const [unitMode, setUnitMode] = useState(() =>
        configurationText(configuration, 'unit_mode', 'inline'),
    );
    // Reserved: kept so a stored value round-trips, but nothing consumes it yet.
    const [marcLeader] = useState(() => configurationText(configuration, 'marc_leader', 'a'));
    const [childSortField, setChildSortField] = useState(() =>
        configurationText(configuration, 'child_sort_field'),
    );
    const [childSortOrder, setChildSortOrder] = useState<string>(
        () =>
            resolveChildSortConfig(
                configuration.source,
                configurationText(configuration, 'display_style', 'accordion'),
            ).order,
    );
    const chronology = resolveChronologyFields(configuration.source);
    const [yearField, setYearField] = useState(chronology.yearField);
    const [issueField, setIssueField] = useState(chronology.issueField);
    const [volumeField, setVolumeField] = useState(chronology.volumeField);
    const [allowedChildTypes, setAllowedChildTypes] = useState(() => [
        ...configurationList(configuration, 'allowed_child_types'),
    ]);
    const [allowedGrandchildTypes, setAllowedGrandchildTypes] = useState(() => [
        ...configurationList(configuration, 'allowed_grandchild_types'),
    ]);
    const [allowedAuxTypes, setAllowedAuxTypes] = useState(() => [
        ...configurationList(configuration, 'allowed_auxiliary_types'),
    ]);
    const [labelStructure, setLabelStructure] = useState(() =>
        configurationText(configuration, 'label_structure'),
    );
    const [labelAuxiliary, setLabelAuxiliary] = useState(() =>
        configurationText(configuration, 'label_auxiliary'),
    );
    const [fieldsConfig, setFieldsConfig] = useState<Readonly<Record<string, TypeMetadataField>>>(
        configuration.fields,
    );
    const [customFields, setCustomFields] = useState<TypeCustomFieldDraft[]>(() =>
        configuration.customFields.map((value, rowId) => ({ rowId, value })),
    );
    const nextRowId = useRef(configuration.customFields.length);
    const [allowedFormats, setAllowedFormats] = useState(
        () =>
            resourceType.allowed_formats
                ?.split(',')
                .map((format) => format.trim())
                .filter(Boolean) || [],
    );
    const [allowedRoles, setAllowedRoles] = useState(resourceType.allowed_roles || '');
    const idPrefix = useId();
    const controlId = (suffix: string) => `${idPrefix}-${suffix}`;
    const archetypeChanged = logicalArchetype !== (resourceType.logical_archetype || '');
    const subsidiary = logicalArchetype === 'unit' || logicalArchetype === 'auxiliary';
    const subsidiaryFlag = archetypeChanged ? Number(subsidiary) : resourceType.is_subsidiary;
    const catalogueFlag = archetypeChanged ? Number(!subsidiary) : resourceType.show_in_catalogue;
    const isSubsidiary = subsidiaryFlag === 1;
    const showInCatalogue = catalogueFlag === 1;
    const validConfiguration =
        !!name.trim() &&
        !!logicalArchetype.trim() &&
        !!mediaType.trim() &&
        validTypeCustomFields(customFields.map(({ value }) => value));
    const formats: Readonly<Record<string, readonly string[]>> = {
        document: ['pdf', 'epub', 'mobi', 'azw3', 'djvu', 'txt', 'docx', 'ppt', 'pptx'],
        video: ['mp4', 'mov', 'avi', 'mkv', 'webm'],
        audio: ['mp3', 'wav', 'ogg', 'm4a'],
        image: ['jpg', 'jpeg', 'png', 'webp', 'tiff'],
    };
    const currentFormatList = [...new Set([...(formats[mediaType] || []), ...allowedFormats])];
    const storedOption = (value: string, choices: readonly string[]) =>
        value && !choices.includes(value) ? <option value={value}>{value}</option> : null;
    const addCustomField = () => {
        const rowId = nextRowId.current++;
        const base = `custom_${Date.now()}_${rowId}`;
        setCustomFields((current) => {
            const existing = new Set(current.map(({ value }) => value.key.toLowerCase()));
            let key = base;
            let suffix = 0;
            while (existing.has(key)) key = `${base}_${++suffix}`;
            return [
                ...current,
                {
                    rowId,
                    value: { key, label: __('New Field', 'free-library'), marc: '', type: 'text' },
                },
            ];
        });
    };
    const toggleChildType = (slug: string) =>
        setAllowedChildTypes((current) =>
            current.includes(slug) ? current.filter((value) => value !== slug) : [...current, slug],
        );
    const toggleGrandchildType = (slug: string) =>
        setAllowedGrandchildTypes((current) =>
            current.includes(slug) ? current.filter((value) => value !== slug) : [...current, slug],
        );
    const toggleAuxType = (slug: string) =>
        setAllowedAuxTypes((current) =>
            current.includes(slug) ? current.filter((value) => value !== slug) : [...current, slug],
        );
    const handleFormatToggle = (format: string) =>
        setAllowedFormats((current) =>
            current.includes(format)
                ? current.filter((value) => value !== format)
                : [...current, format],
        );
    const ownedConfiguration = (): TypeJsonObject => {
        const result: Record<string, TypeJson> = {
            fields: fieldsConfig,
            custom_fields: customFields.map(({ value }) => value),
            marc_leader: marcLeader,
        };
        if (logicalArchetype === 'unit') result.unit_mode = unitMode;
        if (logicalArchetype === 'container' || logicalArchetype === 'singular') {
            Object.assign(result, {
                display_style: displayStyle,
                title_template: titleTemplate,
                supports_sub_units: supportsSubUnits,
                allowed_child_types: allowedChildTypes,
                allowed_grandchild_types: allowedGrandchildTypes,
                allowed_auxiliary_types: allowedAuxTypes,
                label_structure: labelStructure,
                label_auxiliary: labelAuxiliary,
                child_sort_field: childSortField,
                child_sort_order: childSortOrder,
                child_sort_year_field: yearField,
                child_sort_issue_field: issueField,
                child_sort_volume_field: volumeField,
            });
        }
        return result;
    };
    const currentConfiguration = ownedConfiguration();
    const [initialConfiguration] = useState(() => JSON.stringify(currentConfiguration));
    const handleSave = () => {
        if (pending || !canSave || !validConfiguration) return;
        const payload: TypeEditPayload = {
            name,
            description,
            media_type: mediaType,
            logical_archetype: logicalArchetype,
            allowed_formats: allowedFormats.join(','),
            allowed_roles: allowedRoles,
            is_subsidiary: subsidiaryFlag,
            show_in_catalogue: catalogueFlag,
            ...(JSON.stringify(currentConfiguration) !== initialConfiguration
                ? { type_config: mergeTypeConfiguration(configuration, currentConfiguration) }
                : {}),
        };
        onSave(Object.freeze(payload));
    };

    const getSortableFields = () => {
        const list: Array<{ value: string; label: string }> = [
            {
                value: '',
                label:
                    displayStyle === 'grid'
                        ? __('Automatic — year and issue', 'free-library')
                        : __('Automatic — manual order', 'free-library'),
            },
            { value: 'chronology', label: __('Year and issue', 'free-library') },
            { value: 'id', label: __('ID / Creation Date', 'free-library') },
            { value: 'menu_order', label: __('Manual Order (Drag & Drop)', 'free-library') },
            { value: 'title', label: __('Title', 'free-library') },
            { value: 'date', label: __('Publication date / year', 'free-library') },
            { value: 'volume', label: __('Volume', 'free-library') },
            { value: 'issue', label: __('Issue', 'free-library') },
        ];
        const seen = new Set(list.map(({ value }) => value));
        for (const child of allTerms.filter((candidate) =>
            allowedChildTypes.includes(candidate.slug),
        )) {
            for (const [key, field] of Object.entries(child.configuration.fields)) {
                const value =
                    key === 'date_display'
                        ? 'date'
                        : key === 'part_detail_1'
                          ? 'volume'
                          : key === 'part_detail_2'
                            ? 'issue'
                            : key;
                if (!seen.has(value)) {
                    seen.add(value);
                    list.push({ value, label: field.label || key });
                }
            }
            for (const field of child.configuration.customFields) {
                if (!seen.has(field.key)) {
                    seen.add(field.key);
                    list.push({
                        value: field.key,
                        label: `${field.label || field.key} (${__('Custom', 'free-library')})`,
                    });
                }
            }
        }
        if (childSortField && !seen.has(childSortField))
            list.push({ value: childSortField, label: childSortField });
        return list;
    };

    const metadataFields = getSortableFields().filter(
        (field) => !['', 'chronology', 'id', 'menu_order'].includes(field.value),
    );
    // Retain an explicit mapping even if an administrator later removes its
    // field definition. Merely opening/saving the dialog must not replace it.
    [yearField, issueField, volumeField].filter(Boolean).forEach((value) => {
        if (!metadataFields.some((field) => field.value === value))
            metadataFields.push({ value, label: value });
    });

    return (
        <Modal
            title={__('Edit Item Type', 'free-library')}
            isOpen
            trapFocus
            onClose={onClose}
            className="free-library-modal-xl"
        >
            <div className="space-y-6">
                {!pending && !canSave && (
                    <div role="alert" className="space-y-3 text-sm fl-text-muted">
                        <p>
                            {__(
                                'This type draft needs review. Your values are kept here to copy. Reopen the type before saving again.',
                                'free-library',
                            )}
                        </p>
                        {onReload && (
                            <button type="button" className="button" onClick={onReload}>
                                {__('Reload and review', 'free-library')}
                            </button>
                        )}
                    </div>
                )}
                {!validConfiguration && (
                    <p role="alert" className="text-sm fl-text-danger">
                        {__(
                            'Enter a name, choose an archetype and media format, and give each custom field a unique key before saving.',
                            'free-library',
                        )}
                    </p>
                )}
                <fieldset disabled={pending} aria-busy={pending} className="min-w-0 space-y-6">
                    <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <label
                                htmlFor={controlId('name')}
                                className="block text-sm font-bold mb-1"
                            >
                                {__('Name', 'free-library')}
                            </label>
                            <input
                                id={controlId('name')}
                                type="text"
                                value={name}
                                onChange={(e) => setName(e.target.value)}
                                className="w-full p-2 border fl-border-control-border rounded"
                            />
                        </div>

                        <div>
                            <label
                                htmlFor={controlId('description')}
                                className="block text-sm font-bold mb-1"
                            >
                                {__('Description', 'free-library')}
                            </label>
                            <textarea
                                id={controlId('description')}
                                value={description}
                                onChange={(e) => setDescription(e.target.value)}
                                className="w-full p-2 border fl-border-control-border rounded"
                                rows={1}
                            />
                        </div>
                    </div>

                    <div className="p-4 fl-bg-sunken border fl-border-border rounded space-y-5">
                        <h5 className="font-bold fl-text-text border-b fl-border-border pb-2 mb-4">
                            {__('Type Behavior Configuration', 'free-library')}
                        </h5>

                        <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div>
                                <label
                                    htmlFor={controlId('logical-archetype')}
                                    className="block text-xs font-bold uppercase fl-text-muted mb-1"
                                >
                                    {__('Logic Archetype', 'free-library')}
                                </label>
                                <select
                                    id={controlId('logical-archetype')}
                                    value={logicalArchetype}
                                    onChange={(e) => setLogicalArchetype(e.target.value)}
                                    className="w-full p-2 border fl-border-control-border rounded"
                                >
                                    {!logicalArchetype && (
                                        <option value="" disabled>
                                            {__('Choose an archetype', 'free-library')}
                                        </option>
                                    )}
                                    {storedOption(logicalArchetype, [
                                        'singular',
                                        'container',
                                        'unit',
                                        'auxiliary',
                                    ])}
                                    <option value="singular">
                                        {__('Singular (e.g. Book, Video)', 'free-library')}
                                    </option>
                                    <option value="container">
                                        {__('Container (e.g. Course, Journal)', 'free-library')}
                                    </option>
                                    <option value="unit">
                                        {__('Unit (e.g. Session, Issue)', 'free-library')}
                                    </option>
                                    <option value="auxiliary">
                                        {__('Auxiliary (e.g. Handout)', 'free-library')}
                                    </option>
                                </select>
                                <p className="text-[10px] fl-text-muted mt-1">
                                    {logicalArchetype === 'container' &&
                                        __(
                                            'Holds other items. Shows curriculum view.',
                                            'free-library',
                                        )}
                                    {logicalArchetype === 'unit' &&
                                        __(
                                            'Belongs to a parent record. Omitted from the main catalogue.',
                                            'free-library',
                                        )}
                                    {logicalArchetype === 'singular' &&
                                        __(
                                            'A catalogue record that can optionally have separately described parts.',
                                            'free-library',
                                        )}
                                    {logicalArchetype === 'auxiliary' &&
                                        __(
                                            'Supporting material. Hidden from search.',
                                            'free-library',
                                        )}
                                </p>
                            </div>
                            {logicalArchetype === 'unit' && (
                                <div>
                                    <label
                                        htmlFor={controlId('unit-complexity-primary')}
                                        className="block text-xs font-bold uppercase fl-text-muted mb-1"
                                    >
                                        {__('Unit Complexity', 'free-library')}
                                    </label>
                                    <select
                                        id={controlId('unit-complexity-primary')}
                                        value={unitMode}
                                        onChange={(e) => setUnitMode(e.target.value)}
                                        className="w-full p-2 border fl-border-control-border rounded"
                                    >
                                        {storedOption(unitMode, ['inline', 'standalone'])}
                                        <option value="inline">
                                            {__('Simple / Inline', 'free-library')}
                                        </option>
                                        <option value="standalone">
                                            {__('Complex / Standalone', 'free-library')}
                                        </option>
                                    </select>
                                </div>
                            )}
                            <div>
                                <label
                                    htmlFor={controlId('media-type')}
                                    className="block text-xs font-bold uppercase fl-text-muted mb-1"
                                >
                                    {__('Media Format', 'free-library')}
                                </label>
                                <select
                                    id={controlId('media-type')}
                                    value={mediaType}
                                    onChange={(e) => {
                                        setMediaType(e.target.value);
                                        setAllowedFormats([]);
                                    }}
                                    className="w-full p-2 border fl-border-control-border rounded"
                                >
                                    {!mediaType && (
                                        <option value="" disabled>
                                            {__('Choose a media format', 'free-library')}
                                        </option>
                                    )}
                                    {storedOption(mediaType, [
                                        'document',
                                        'video',
                                        'audio',
                                        'image',
                                    ])}
                                    <option value="document">
                                        {__('Document', 'free-library')}
                                    </option>
                                    <option value="video">{__('Video', 'free-library')}</option>
                                    <option value="audio">{__('Audio', 'free-library')}</option>
                                    <option value="image">{__('Image', 'free-library')}</option>
                                </select>
                            </div>
                        </div>

                        {(logicalArchetype === 'container' || logicalArchetype === 'singular') && (
                            <div className="fl-bg-surface p-4 border fl-border-border rounded-lg shadow-sm mt-4">
                                <h6 className="font-bold text-xs uppercase fl-text-link mb-4 border-b fl-border-border pb-2">
                                    {__('Structure & Resources Configuration', 'free-library')}
                                </h6>

                                <div className="grid grid-cols-1 md:grid-cols-2 gap-5 mb-4">
                                    {(logicalArchetype === 'container' ||
                                        logicalArchetype === 'singular') && (
                                        <div>
                                            <label
                                                htmlFor={controlId('structure-label')}
                                                className="block text-xs font-bold mb-1 fl-text-muted"
                                            >
                                                {__('Structure Section Label', 'free-library')}
                                            </label>
                                            <input
                                                id={controlId('structure-label')}
                                                type="text"
                                                value={labelStructure}
                                                onChange={(e) => setLabelStructure(e.target.value)}
                                                placeholder={__('e.g. Curriculum', 'free-library')}
                                                className="w-full p-2 border rounded text-sm"
                                            />
                                        </div>
                                    )}
                                    <div>
                                        <label
                                            htmlFor={controlId('resources-label')}
                                            className="block text-xs font-bold mb-1 fl-text-muted"
                                        >
                                            {__('Resources Section Label', 'free-library')}
                                        </label>
                                        <input
                                            id={controlId('resources-label')}
                                            type="text"
                                            value={labelAuxiliary}
                                            onChange={(e) => setLabelAuxiliary(e.target.value)}
                                            placeholder={__(
                                                'e.g. Course Materials',
                                                'free-library',
                                            )}
                                            className="w-full p-2 border rounded text-sm"
                                        />
                                    </div>
                                </div>

                                {(logicalArchetype === 'container' ||
                                    logicalArchetype === 'singular') && (
                                    <>
                                        <div className="grid grid-cols-1 md:grid-cols-2 gap-5 mb-4">
                                            <div>
                                                <label
                                                    htmlFor={controlId('display-style')}
                                                    className="block text-xs font-bold mb-1 fl-text-muted"
                                                >
                                                    {__('Display Style', 'free-library')}
                                                </label>
                                                <select
                                                    id={controlId('display-style')}
                                                    value={displayStyle}
                                                    onChange={(e) => {
                                                        setDisplayStyle(e.target.value);
                                                        if (e.target.value === 'parts')
                                                            setAllowedChildTypes((current) =>
                                                                current.slice(0, 1),
                                                            );
                                                    }}
                                                    className="w-full p-2 border rounded text-sm"
                                                >
                                                    {storedOption(
                                                        displayStyle,
                                                        logicalArchetype === 'singular'
                                                            ? ['accordion', 'grid', 'parts']
                                                            : ['accordion', 'grid'],
                                                    )}
                                                    <option value="accordion">
                                                        {__(
                                                            'Accordion (Curriculum)',
                                                            'free-library',
                                                        )}
                                                    </option>
                                                    <option value="grid">
                                                        {__(
                                                            'Grid (Archive/Issues)',
                                                            'free-library',
                                                        )}
                                                    </option>
                                                    {logicalArchetype === 'singular' && (
                                                        <option value="parts">
                                                            {__(
                                                                'Ordered book parts',
                                                                'free-library',
                                                            )}
                                                        </option>
                                                    )}
                                                </select>
                                            </div>
                                        </div>

                                        {displayStyle !== 'parts' ? (
                                            <>
                                                <div className="grid grid-cols-1 md:grid-cols-2 gap-5 mb-4">
                                                    <div>
                                                        <label
                                                            htmlFor={controlId('child-sort-field')}
                                                            className="block text-xs font-bold mb-1 fl-text-muted"
                                                        >
                                                            {__('Sort Children By', 'free-library')}
                                                        </label>
                                                        <select
                                                            id={controlId('child-sort-field')}
                                                            value={childSortField}
                                                            onChange={(e) =>
                                                                setChildSortField(e.target.value)
                                                            }
                                                            className="w-full p-2 border rounded text-sm"
                                                        >
                                                            {getSortableFields().map((option) => (
                                                                <option
                                                                    key={option.value}
                                                                    value={option.value}
                                                                >
                                                                    {option.label}
                                                                </option>
                                                            ))}
                                                        </select>
                                                    </div>
                                                    <div>
                                                        <label
                                                            htmlFor={controlId('child-sort-order')}
                                                            className="block text-xs font-bold mb-1 fl-text-muted"
                                                        >
                                                            {__('Sorting Order', 'free-library')}
                                                        </label>
                                                        <select
                                                            id={controlId('child-sort-order')}
                                                            value={childSortOrder}
                                                            onChange={(e) =>
                                                                setChildSortOrder(e.target.value)
                                                            }
                                                            className="w-full p-2 border rounded text-sm"
                                                        >
                                                            {storedOption(childSortOrder, [
                                                                'asc',
                                                                'desc',
                                                            ])}
                                                            <option value="asc">
                                                                {__('Ascending', 'free-library')}
                                                            </option>
                                                            <option value="desc">
                                                                {__('Descending', 'free-library')}
                                                            </option>
                                                        </select>
                                                    </div>
                                                </div>

                                                <fieldset className="mb-5 space-y-3 rounded-md border fl-border-border p-3">
                                                    <legend className="px-1 text-sm font-bold fl-text-text">
                                                        {__(
                                                            'Year and issue sorting',
                                                            'free-library',
                                                        )}
                                                    </legend>
                                                    <div className="grid grid-cols-1 gap-3 md:grid-cols-3">
                                                        {[
                                                            {
                                                                id: 'year-field',
                                                                label: __(
                                                                    'Year from',
                                                                    'free-library',
                                                                ),
                                                                value: yearField,
                                                                set: setYearField,
                                                            },
                                                            {
                                                                id: 'issue-field',
                                                                label: __(
                                                                    'Issue number from',
                                                                    'free-library',
                                                                ),
                                                                value: issueField,
                                                                set: setIssueField,
                                                            },
                                                            {
                                                                id: 'volume-field',
                                                                label: __(
                                                                    'Volume before issue',
                                                                    'free-library',
                                                                ),
                                                                value: volumeField,
                                                                set: setVolumeField,
                                                            },
                                                        ].map((control) => (
                                                            <div key={control.id}>
                                                                <label
                                                                    htmlFor={controlId(control.id)}
                                                                    className="mb-1 block text-xs font-bold fl-text-muted"
                                                                >
                                                                    {control.label}
                                                                </label>
                                                                <select
                                                                    id={controlId(control.id)}
                                                                    value={control.value}
                                                                    onChange={(event) =>
                                                                        control.set(
                                                                            event.target.value,
                                                                        )
                                                                    }
                                                                    className="w-full rounded border p-2 text-sm"
                                                                >
                                                                    {control.id ===
                                                                        'volume-field' && (
                                                                        <option value="">
                                                                            {__(
                                                                                'Do not use volume',
                                                                                'free-library',
                                                                            )}
                                                                        </option>
                                                                    )}
                                                                    {metadataFields.map(
                                                                        (option) => (
                                                                            <option
                                                                                key={option.value}
                                                                                value={option.value}
                                                                            >
                                                                                {option.label}
                                                                            </option>
                                                                        ),
                                                                    )}
                                                                </select>
                                                            </div>
                                                        ))}
                                                    </div>
                                                    <p className="text-xs fl-text-muted">
                                                        {__(
                                                            'Supports Roman numerals, combined issues and suffixes. Year ranges use their opening year; unclear years stay last. For seasonal labels, use a custom numeric field or manual order.',
                                                            'free-library',
                                                        )}
                                                    </p>
                                                    <p className="text-xs fl-text-muted">
                                                        {__(
                                                            'Applies to all archives of this type. Readers can change the viewing order.',
                                                            'free-library',
                                                        )}
                                                    </p>
                                                </fieldset>
                                            </>
                                        ) : (
                                            <p className="mb-4 text-sm fl-text-muted">
                                                {__(
                                                    'Parts follow their manual reading order. Use the existing Book type; separate part records are optional. Keep chapters in the file’s table of contents.',
                                                    'free-library',
                                                )}
                                            </p>
                                        )}
                                        <div className="mb-4">
                                            <div className="block text-xs font-bold mb-2 fl-text-muted">
                                                {__(
                                                    'Allowed Structure Units (Children)',
                                                    'free-library',
                                                )}
                                            </div>
                                            <div className="grid grid-cols-2 gap-2 max-h-40 overflow-y-auto border p-2 rounded">
                                                {allTerms
                                                    .filter((t) => t.logical_archetype === 'unit')
                                                    .map((u) => (
                                                        <label
                                                            key={u.id}
                                                            htmlFor={controlId(
                                                                `child-type-${u.id}`,
                                                            )}
                                                            className="flex items-center space-x-2"
                                                        >
                                                            <input
                                                                id={controlId(`child-type-${u.id}`)}
                                                                type={
                                                                    displayStyle === 'parts'
                                                                        ? 'radio'
                                                                        : 'checkbox'
                                                                }
                                                                name={
                                                                    displayStyle === 'parts'
                                                                        ? controlId('part-type')
                                                                        : undefined
                                                                }
                                                                checked={allowedChildTypes.includes(
                                                                    u.slug,
                                                                )}
                                                                onChange={() =>
                                                                    displayStyle === 'parts'
                                                                        ? setAllowedChildTypes([
                                                                              u.slug,
                                                                          ])
                                                                        : toggleChildType(u.slug)
                                                                }
                                                                className="rounded fl-text-link"
                                                            />
                                                            <span className="text-sm">
                                                                {u.name}
                                                            </span>
                                                        </label>
                                                    ))}
                                            </div>
                                        </div>
                                    </>
                                )}

                                <div className="mb-4">
                                    <div className="block text-xs font-bold mb-2 fl-text-muted">
                                        {__('Allowed Auxiliary Resources', 'free-library')}
                                    </div>
                                    <div className="grid grid-cols-2 gap-2 max-h-40 overflow-y-auto border p-2 rounded">
                                        {allTerms
                                            .filter((t) => t.logical_archetype === 'auxiliary')
                                            .map((u) => (
                                                <label
                                                    key={u.id}
                                                    htmlFor={controlId(`auxiliary-type-${u.id}`)}
                                                    className="flex items-center space-x-2"
                                                >
                                                    <input
                                                        id={controlId(`auxiliary-type-${u.id}`)}
                                                        type="checkbox"
                                                        checked={allowedAuxTypes.includes(u.slug)}
                                                        onChange={() => toggleAuxType(u.slug)}
                                                        className="rounded fl-text-link"
                                                    />
                                                    <span className="text-sm">{u.name}</span>
                                                </label>
                                            ))}
                                    </div>
                                </div>

                                {logicalArchetype === 'container' && (
                                    <>
                                        <div className="flex items-center gap-4 mt-4 fl-bg-selection p-3 rounded border fl-border-border">
                                            <label
                                                htmlFor={controlId('supports-subunits')}
                                                className="flex items-center cursor-pointer"
                                            >
                                                <input
                                                    id={controlId('supports-subunits')}
                                                    type="checkbox"
                                                    checked={supportsSubUnits}
                                                    onChange={(e) =>
                                                        setSupportsSubUnits(e.target.checked)
                                                    }
                                                    className="mr-2 rounded fl-text-link"
                                                />
                                                <span className="text-sm font-bold fl-text-text">
                                                    {__('Enable Nested Sub-units', 'free-library')}
                                                </span>
                                            </label>
                                        </div>

                                        {supportsSubUnits && (
                                            <div className="mt-3 ml-6">
                                                <div className="block text-xs font-bold mb-2 fl-text-muted">
                                                    {__('Allowed Sub-Unit Types', 'free-library')}
                                                </div>
                                                <div className="grid grid-cols-2 gap-2">
                                                    {allTerms
                                                        .filter(
                                                            (t) => t.logical_archetype === 'unit',
                                                        )
                                                        .map((u) => (
                                                            <label
                                                                key={u.id}
                                                                htmlFor={controlId(
                                                                    `grandchild-type-${u.id}`,
                                                                )}
                                                                className="flex items-center space-x-2"
                                                            >
                                                                <input
                                                                    id={controlId(
                                                                        `grandchild-type-${u.id}`,
                                                                    )}
                                                                    type="checkbox"
                                                                    checked={allowedGrandchildTypes.includes(
                                                                        u.slug,
                                                                    )}
                                                                    onChange={() =>
                                                                        toggleGrandchildType(u.slug)
                                                                    }
                                                                    className="rounded fl-text-link"
                                                                />
                                                                <span className="text-sm">
                                                                    {u.name}
                                                                </span>
                                                            </label>
                                                        ))}
                                                </div>
                                            </div>
                                        )}
                                    </>
                                )}
                            </div>
                        )}

                        <TypeFieldMappingEditor
                            fields={fieldsConfig}
                            customFields={customFields}
                            onChangeField={(key, value) =>
                                setFieldsConfig((current) =>
                                    value
                                        ? { ...current, [key]: value }
                                        : Object.fromEntries(
                                              Object.entries(current).filter(
                                                  ([fieldKey]) => fieldKey !== key,
                                              ),
                                          ),
                                )
                            }
                            onChangeCustom={(rowId, value) =>
                                setCustomFields((current) =>
                                    current.map((row) =>
                                        row.rowId === rowId ? { ...row, value } : row,
                                    ),
                                )
                            }
                            onRemoveCustom={(rowId) =>
                                setCustomFields((current) =>
                                    current.filter((row) => row.rowId !== rowId),
                                )
                            }
                            onAddCustom={addCustomField}
                        />

                        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label
                                    htmlFor={controlId('allowed-roles')}
                                    className="block text-xs font-bold uppercase fl-text-muted mb-1"
                                >
                                    {__('Allowed Roles', 'free-library')}
                                </label>
                                <input
                                    id={controlId('allowed-roles')}
                                    type="text"
                                    value={allowedRoles}
                                    onChange={(e) => setAllowedRoles(e.target.value)}
                                    className="w-full p-2 border fl-border-control-border rounded text-sm"
                                />
                                <p className="text-[10px] fl-text-muted mt-1">
                                    {__('Comma separated. First is default.', 'free-library')}
                                </p>
                            </div>
                            <div>
                                <div className="block text-xs font-bold uppercase fl-text-muted mb-1">
                                    {__('Allowed Formats', 'free-library')}
                                </div>
                                <div className="h-20 overflow-y-auto border fl-border-border fl-bg-surface rounded p-2 text-sm">
                                    {currentFormatList.map((fmt) => (
                                        <label
                                            key={fmt}
                                            htmlFor={controlId(`format-${fmt}`)}
                                            className="flex items-center mb-1"
                                        >
                                            <input
                                                id={controlId(`format-${fmt}`)}
                                                type="checkbox"
                                                checked={allowedFormats.includes(fmt)}
                                                onChange={() => handleFormatToggle(fmt)}
                                                className="mr-2"
                                            />
                                            {fmt.toUpperCase()}
                                        </label>
                                    ))}
                                </div>
                            </div>
                        </div>

                        <div className="flex items-center gap-6 pt-2 border-t fl-border-border">
                            <label
                                htmlFor={controlId('is-subsidiary')}
                                className="flex items-center opacity-70"
                                title={__(
                                    'Changing the archetype updates this setting.',
                                    'free-library',
                                )}
                            >
                                <input
                                    id={controlId('is-subsidiary')}
                                    type="checkbox"
                                    checked={isSubsidiary}
                                    readOnly
                                    disabled
                                    className="mr-2 rounded fl-text-muted fl-bg-sunken"
                                />
                                <span className="text-sm font-medium">
                                    {__('Subsidiary (Hidden from Main)', 'free-library')}
                                </span>
                            </label>
                            <label
                                htmlFor={controlId('show-in-catalogue')}
                                className="flex items-center opacity-70"
                                title={__(
                                    'Changing the archetype updates this setting.',
                                    'free-library',
                                )}
                            >
                                <input
                                    id={controlId('show-in-catalogue')}
                                    type="checkbox"
                                    checked={showInCatalogue}
                                    readOnly
                                    disabled
                                    className="mr-2 rounded fl-text-muted fl-bg-sunken"
                                />
                                <span className="text-sm font-medium">
                                    {__('Show in Catalogue', 'free-library')}
                                </span>
                            </label>
                        </div>
                    </div>
                </fieldset>

                <div className="flex justify-end gap-2 pt-4 border-t fl-border-border">
                    <button type="button" className="button" onClick={onClose} disabled={pending}>
                        {__('Cancel', 'free-library')}
                    </button>
                    <button
                        type="button"
                        className="button button-primary"
                        onClick={handleSave}
                        disabled={pending || !canSave || !validConfiguration}
                    >
                        {pending
                            ? __('Saving...', 'free-library')
                            : __('Save Changes', 'free-library')}
                    </button>
                </div>
            </div>
        </Modal>
    );
};

export default EditTypeModal;
