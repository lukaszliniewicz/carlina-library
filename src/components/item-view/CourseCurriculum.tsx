import ItemResourceList from './ItemResourceList';
import { readItemResources } from './itemResources';
import ItemFileLinks from './ItemFileLinks';
import { readItemFileLinks } from './itemFileLinks';
import { readOwnMetadataValue, readParentMetadata } from './metadataFields';
import { useId, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import type { ItemStructure, StructureNode } from './itemStructure';
import { typeLabel } from '../../utils/typeLabels';
import { fieldLabel } from '../../utils/fieldLabels';
import VideoPlayer from './VideoPlayer';
import ContentAccessNotice from './ContentAccessNotice';
import Icon from '../Icon';

interface CourseCurriculumProps {
    model: ItemStructure;
    units?: readonly StructureNode[];
}

const UnitMaterials = ({
    item,
    contentLanguage,
}: {
    item: StructureNode;
    contentLanguage: string | undefined;
}) => {
    if (!item.readContent) return <ContentAccessNotice />;
    const downloads = readItemFileLinks(item.source);
    return (
        <div className="space-y-6">
            <ItemResourceList
                model={readItemResources(item.resources)}
                heading={__('Materials & Downloads', 'free-library')}
            />
            <VideoPlayer item={item.source} placement="unit" contentLanguage={contentLanguage} />
            {(downloads.files.length > 0 || downloads.unavailable) && (
                <div className="rounded border fl-border-border fl-bg-sunken p-4">
                    <ItemFileLinks downloads={downloads} />
                </div>
            )}
        </div>
    );
};

const CourseCurriculum = ({ model, units = model.nodes }: CourseCurriculumProps) => {
    const panelId = useId();
    const [expandedUnits, setExpandedUnits] = useState<{
        owner: ItemStructure;
        ids: ReadonlySet<number>;
    }>({ owner: model, ids: new Set() });
    const typeConfig = model.config;

    const subUnitLabel = fieldLabel(typeConfig.sub_unit_label) || __('Occurrences', 'free-library');

    // Logic from original ItemView - Expanded for generic containers
    // We rely on the presence of structure/units rather than strict type checking
    if (units.length === 0) return null;

    const toggleUnit = (id: number) => {
        setExpandedUnits((previous) => {
            const ids = new Set(previous.owner === model ? previous.ids : []);
            if (ids.has(id)) ids.delete(id);
            else ids.add(id);
            return { owner: model, ids };
        });
    };

    return (
        <div className="mt-2">
            {units.length > 0 && (
                <div>
                    <div className="border fl-border-border rounded-lg fl-bg-surface overflow-hidden">
                        {units.map((unit, idx) => {
                            const isExpanded =
                                expandedUnits.owner === model && expandedUnits.ids.has(unit.id);
                            const subSessions = unit.children;
                            const unitTypeName =
                                typeLabel({ slug: unit.typeSlug, name: unit.typeName }) ||
                                __('Unit', 'free-library');

                            const getUnitIcon = (slug: string) => {
                                if (slug === 'session') return 'calendar-alt';
                                if (slug === 'lesson') return 'welcome-learn-more';
                                if (slug === 'issue') return 'media-document';
                                return 'media-video';
                            };

                            const { primary: primaryMeta, secondary: secondaryMeta } =
                                readParentMetadata(unit.source, true);

                            return (
                                <div
                                    key={unit.id}
                                    className="border-b fl-border-border last:border-0 border-l-4 border-l-transparent hover:border-l-blue-500 transition-colors"
                                >
                                    <button
                                        className={`w-full text-left px-5 sm:px-6 py-4 flex items-start justify-between hover:fl-bg-sunken transition-colors ${isExpanded ? 'fl-bg-selection border-l-blue-500' : ''}`}
                                        type="button"
                                        aria-expanded={isExpanded}
                                        aria-controls={`${panelId}-${unit.id}`}
                                        onClick={() => toggleUnit(unit.id)}
                                    >
                                        <div className="flex items-start gap-3 flex-grow pr-4">
                                            {/* Left Icon */}
                                            <div className="flex-shrink-0 mt-1">
                                                <Icon
                                                    name={getUnitIcon(unit.typeSlug)}
                                                    className="fl-text-muted text-xl"
                                                />
                                            </div>

                                            {/* Right Content Stack */}
                                            <div className="flex flex-col text-left">
                                                {/* ROW 1: "SESSION X" Label & Primary Meta */}
                                                <div className="text-xs font-bold fl-text-muted uppercase tracking-wider mb-1 flex flex-wrap items-center gap-2">
                                                    <span>
                                                        {unitTypeName} {idx + 1}:
                                                    </span>
                                                    {primaryMeta.length > 0 && (
                                                        <span className="fl-text-muted font-normal normal-case tracking-normal">
                                                            (
                                                            {primaryMeta
                                                                .map(
                                                                    (m) =>
                                                                        (m.label
                                                                            ? `${m.label}: `
                                                                            : '') + m.value,
                                                                )
                                                                .join(' • ')}
                                                            )
                                                        </span>
                                                    )}
                                                </div>

                                                {/* ROW 2: Main Title */}
                                                <h4 className="font-bold text-lg fl-text-text leading-snug !mt-0 !mb-0">
                                                    {unit.title}
                                                </h4>

                                                {/* ROW 3: Secondary Meta (Dates) */}
                                                {secondaryMeta.length > 0 && (
                                                    <div className="text-sm fl-text-muted flex flex-wrap items-center gap-x-4 gap-y-1 mt-1.5">
                                                        {secondaryMeta.map((m) => (
                                                            <span
                                                                key={m.key}
                                                                className="flex items-center gap-1.5"
                                                            >
                                                                {m.key.includes('date') && (
                                                                    <Icon
                                                                        name="calendar-alt"
                                                                        className="opacity-75"
                                                                        style={{
                                                                            fontSize: '14px',
                                                                            width: '14px',
                                                                            height: '14px',
                                                                        }}
                                                                    />
                                                                )}
                                                                {m.label && (
                                                                    <span className="font-medium fl-text-muted">
                                                                        {m.label}:{' '}
                                                                    </span>
                                                                )}
                                                                <span>{m.value}</span>
                                                            </span>
                                                        ))}
                                                    </div>
                                                )}
                                            </div>
                                        </div>

                                        {/* Expand Chevron centered vertically in its own column */}
                                        <div className="flex-shrink-0 flex items-center h-full pt-2">
                                            <Icon
                                                name={
                                                    isExpanded ? 'arrow-up-alt2' : 'arrow-down-alt2'
                                                }
                                                className="fl-text-muted"
                                            />
                                        </div>
                                    </button>

                                    {isExpanded && (
                                        <div
                                            id={`${panelId}-${unit.id}`}
                                            className="px-6 pb-6 pt-2 fl-bg-surface"
                                        >
                                            {unit.readContent && unit.description && (
                                                <div
                                                    className="fl-text-muted mb-4 ml-8 prose prose-sm max-w-none"
                                                    dangerouslySetInnerHTML={{
                                                        __html: unit.description,
                                                    }}
                                                />
                                            )}

                                            <div className="ml-8 space-y-6">
                                                <UnitMaterials
                                                    item={unit}
                                                    contentLanguage={model.contentLanguage}
                                                />

                                                {/* Sub-sessions */}
                                                {subSessions.length > 0 && (
                                                    <div>
                                                        <h5 className="font-semibold fl-text-text mb-3 text-sm uppercase tracking-wide">
                                                            {subUnitLabel}
                                                        </h5>
                                                        <div className="grid gap-4">
                                                            {subSessions.map((sub) => (
                                                                <div
                                                                    key={sub.id}
                                                                    className="fl-bg-sunken p-4 rounded border fl-border-border"
                                                                >
                                                                    <div className="font-medium text-sm mb-3">
                                                                        {readOwnMetadataValue(
                                                                            sub.source,
                                                                            'date_display',
                                                                            true,
                                                                        ) ?? sub.title}
                                                                    </div>

                                                                    <UnitMaterials
                                                                        item={sub}
                                                                        contentLanguage={
                                                                            model.contentLanguage
                                                                        }
                                                                    />
                                                                </div>
                                                            ))}
                                                        </div>
                                                    </div>
                                                )}
                                            </div>
                                        </div>
                                    )}
                                </div>
                            );
                        })}
                    </div>
                </div>
            )}
        </div>
    );
};

export default CourseCurriculum;
