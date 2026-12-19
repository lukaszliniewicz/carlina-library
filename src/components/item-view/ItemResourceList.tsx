import { __ } from '@wordpress/i18n';
import Icon from '../Icon';
import ItemFileLinks from './ItemFileLinks';
import ContentAccessNotice from './ContentAccessNotice';
import type { readItemResources } from './itemResources';

const ItemResourceList = ({
    model,
    heading,
}: {
    model: ReturnType<typeof readItemResources>;
    heading?: string;
}) => {
    if (model.resources.length === 0 && !model.unavailable) return null;
    return (
        <div className="grid min-w-0 gap-3">
            {heading && (
                <p className="m-0 text-xs font-bold uppercase tracking-wide fl-text-text">
                    {heading}
                </p>
            )}
            {model.resources.map((resource) => (
                <div
                    key={resource.id}
                    className="min-w-0 rounded-lg border fl-border-border fl-bg-surface p-3 sm:p-4"
                >
                    <div className="flex min-w-0 items-start gap-3">
                        <Icon
                            name="media-document"
                            className="mt-0.5 flex-shrink-0 fl-text-muted"
                        />
                        <div className="min-w-0">
                            <h5 className="break-words text-sm font-bold fl-text-text">
                                {resource.title || __('Document', 'free-library')}
                            </h5>
                            {resource.description && (
                                <p className="mt-1 line-clamp-2 break-words text-xs fl-text-muted">
                                    {resource.description}
                                </p>
                            )}
                        </div>
                    </div>
                    {resource.readContent ? (
                        <ItemFileLinks downloads={resource.downloads} />
                    ) : (
                        <ContentAccessNotice />
                    )}
                    {resource.readContent &&
                        resource.downloads.files.length === 0 &&
                        !resource.downloads.unavailable && (
                            <p className="mt-2 text-xs fl-text-muted">
                                {__('No downloads available.', 'free-library')}
                            </p>
                        )}
                </div>
            ))}
            {model.unavailable && (
                <p role="status" className="text-sm fl-text-muted">
                    {__('Some resources are unavailable.', 'free-library')}
                </p>
            )}
        </div>
    );
};

export default ItemResourceList;
