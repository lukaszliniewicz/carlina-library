import { __ } from '@wordpress/i18n';
import { itemPath as itemPagePath } from '../../utils/itemPath';
import type { LibraryListItem } from '../../utils/itemListRecords';
import { readItemActionFiles } from '../item-view/itemActionFiles';
import { readItemManagement } from '../item-view/itemManagement';
import { quietButtonClass, secondaryButtonClass } from '../ui/buttonStyles';

/** Open and Edit stay on the card; the rest stays in its menu. */
export default function ResourceItemActions({
    item,
    resolveDestination,
}: {
    item: LibraryListItem;
    resolveDestination: (destination: string) => string;
}) {
    const detail = item.permalink || resolveDestination(itemPagePath(item.slug));
    const canEdit = readItemManagement(item).edit;
    if (!detail && !canEdit) return undefined;
    const openHref = readItemActionFiles(item, false).watchable
        ? `${detail.split('#')[0]}#watch-section`
        : detail;
    return (
        <>
            {detail && (
                <a href={openHref} className={secondaryButtonClass}>
                    {__('Open', 'free-library')}
                </a>
            )}
            {canEdit && (
                <a href={resolveDestination(`/edit-item/${item.id}`)} className={quietButtonClass}>
                    {__('Edit', 'free-library')}
                </a>
            )}
        </>
    );
}
