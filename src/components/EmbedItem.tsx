import { __ } from '@wordpress/i18n';
import ItemCard from './ItemCard';
import { CompactSkeleton } from './ui/Skeleton';
import { useEmbeddedItemRead } from '../hooks/useEmbeddedItemRead';

interface EmbedItemProps {
    id: number;
    shareToken?: string;
}

const EmbedItem = ({ id, shareToken = '' }: EmbedItemProps) => {
    const { item, status, retry } = useEmbeddedItemRead(id, shareToken);
    if (status === 'loading') return <CompactSkeleton label={__('Loading...', 'free-library')} />;
    if (status !== 'ready')
        return (
            <div className="free-library-error">
                <p role="status">
                    {status === 'missing'
                        ? __('Item not found.', 'free-library')
                        : __('Unable to load item', 'free-library')}
                </p>
                {status !== 'missing' && (
                    <button
                        type="button"
                        className="button fl-secondary-control"
                        onClick={status === 'session' ? () => window.location.reload() : retry}
                    >
                        {status === 'session'
                            ? __('Reload library', 'free-library')
                            : __('Try again', 'free-library')}
                    </button>
                )}
            </div>
        );

    return (
        <div className="free-library-embed-item-wrapper">
            <ItemCard
                key={id}
                item={item}
                useAbsoluteLinks={true}
                layout="vertical"
                isEmbedded={true}
            />
        </div>
    );
};

export default EmbedItem;
