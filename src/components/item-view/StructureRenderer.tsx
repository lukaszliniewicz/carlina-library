import type { ItemStructure } from './itemStructure';
import CourseCurriculum from './CourseCurriculum'; // The Accordion
import PeriodicalArchive from './PeriodicalArchive'; // The Grid
import PartsList from './PartsList';
import { withShareTokenFragment } from '../../hooks/useShareToken';
import { itemPath } from '../../utils/itemPath';
import { useId, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
    readChildSortValue,
    resolveChildSortConfig,
    resolveChronologyFields,
    sortChildItems,
} from '../../utils/sorting';

interface StructureRendererProps {
    model: ItemStructure;
    shareToken?: string;
}

const StructureRenderer = ({ model, shareToken = '' }: StructureRendererProps) => {
    const orderId = useId();
    const [choice, setChoice] = useState<{ owner: ItemStructure; value: string }>({
        owner: model,
        value: 'default',
    });
    const selectedOrder = choice.owner === model ? choice.value : 'default';
    const typeConfig = model.config;

    const displayStyle = typeConfig.display_style;
    const lmsMode = model.lmsManaged;
    const { field: childSortField, order: childSortOrder } = resolveChildSortConfig(
        typeConfig,
        displayStyle,
        lmsMode,
    );

    const readerOverride = displayStyle === 'grid' && !lmsMode && selectedOrder !== 'default';
    const field = readerOverride
        ? selectedOrder === 'manual'
            ? 'menu_order'
            : 'chronology'
        : childSortField;
    const order = readerOverride ? (selectedOrder === 'newest' ? 'desc' : 'asc') : childSortOrder;
    const structure = sortChildItems(
        model.nodes,
        field,
        order,
        resolveChronologyFields(typeConfig),
        (node, key) => readChildSortValue(node.source, key),
    );

    if (displayStyle === 'parts' && !lmsMode) {
        return (
            <PartsList
                parts={structure.map((part) => ({
                    id: part.id,
                    title: part.title,
                    detail: part.partDetail,
                    to: part.slug
                        ? withShareTokenFragment(itemPath(part.slug), shareToken)
                        : undefined,
                    action: part.slug
                        ? __('View part', 'free-library')
                        : __('Catalogue details only', 'free-library'),
                }))}
            />
        );
    }

    if (displayStyle === 'grid') {
        return (
            <div className="free-library-structure-grid-container mt-2">
                {!lmsMode && structure.length > 1 && (
                    <div className="mb-5 flex flex-wrap items-center justify-end gap-2 text-sm">
                        <label htmlFor={orderId} className="fl-text-muted">
                            {__('Issue order', 'free-library')}
                        </label>
                        <select
                            id={orderId}
                            value={selectedOrder}
                            onChange={(event) =>
                                setChoice({ owner: model, value: event.target.value })
                            }
                            className="max-w-full rounded-md border fl-border-control-border fl-bg-surface px-3 py-2 text-sm"
                        >
                            <option value="default">{__('Library default', 'free-library')}</option>
                            <option value="newest">
                                {__('Year and issue — newest first', 'free-library')}
                            </option>
                            <option value="oldest">
                                {__('Year and issue — oldest first', 'free-library')}
                            </option>
                            <option value="manual">{__('Manual order', 'free-library')}</option>
                        </select>
                    </div>
                )}
                <PeriodicalArchive
                    issues={structure}
                    parentThumbnail={model.thumbnail}
                    parentTitle={model.title}
                />
            </div>
        );
    }

    return <CourseCurriculum model={model} units={structure} />;
};

export default StructureRenderer;
