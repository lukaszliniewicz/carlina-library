import { useId, useMemo, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { parseCollectionPreview } from '../../utils/collectionPreview';
import Modal from '../Modal';
import { useSettings } from '../../contexts/SettingsContext';
import { useNotifications } from '../../contexts/NotificationsContext';
import { useCopyFeedback } from '../../hooks/useCopyFeedback';
import { primaryButtonClass } from '../ui/buttonStyles';

interface EmbedCollectionModalProps {
    collectionId: number;
    onClose: () => void;
}

const EmbedCollectionModal = ({ collectionId, onClose }: EmbedCollectionModalProps) => {
    const settings = useSettings();
    const { notify } = useNotifications();
    const id = useId();
    const [display, setDisplay] = useState('list');
    const [view, setView] = useState('default');
    const [width, setWidth] = useState('content');
    const [showHeader, setShowHeader] = useState(true);
    const [limit, setLimit] = useState('');
    const [itemIds, setItemIds] = useState('');
    const preview = parseCollectionPreview(limit, itemIds);
    const options = [
        `id="${collectionId}"`,
        display === 'carousel' ? 'display="carousel"' : '',
        view === 'compact' ? 'view="compact"' : '',
        width === '90vw' ? 'width="90vw"' : '',
        !showHeader ? 'show_header="false"' : '',
        preview?.limit ? `limit="${preview.limit}"` : '',
        preview?.itemIds ? `item_ids="${preview.itemIds.join(',')}"` : '',
    ]
        .filter(Boolean)
        .join(' ');
    const shortcode = !preview
        ? ''
        : `[${settings.prefix || 'free_library'}_collection ${options}]`;
    const canCopy = Boolean(preview);
    const owner = useMemo(() => ({ isCurrent: () => canCopy }), [canCopy]);
    const clipboard = useCopyFeedback(owner, shortcode, (copied) => {
        notify(
            copied
                ? __('Copied!', 'free-library')
                : __('Could not copy to the clipboard.', 'free-library'),
            copied ? 'success' : 'error',
        );
    });
    const copy = () => {
        if (preview) void clipboard.copy(shortcode, 'shortcode');
    };

    return (
        <Modal
            title={__('Embed Collection', 'free-library')}
            isOpen
            onClose={onClose}
            trapFocus
            className="fl-collection-embed-dialog"
        >
            <p className="text-sm fl-text-muted mb-5">
                {__(
                    'Choose how this collection appears, then copy the shortcode into your post or page.',
                    'free-library',
                )}
            </p>
            <div className="fl-collection-embed-options">
                <div>
                    <label htmlFor={`${id}-display`}>{__('Layout', 'free-library')}</label>
                    <select
                        id={`${id}-display`}
                        value={display}
                        onChange={(event) => setDisplay(event.target.value)}
                    >
                        <option value="list">{__('Grid', 'free-library')}</option>
                        <option value="carousel">{__('Carousel', 'free-library')}</option>
                    </select>
                </div>
                <div>
                    <label htmlFor={`${id}-view`}>{__('Card style', 'free-library')}</label>
                    <select
                        id={`${id}-view`}
                        value={view}
                        onChange={(event) => setView(event.target.value)}
                    >
                        <option value="default">{__('Regular', 'free-library')}</option>
                        <option value="compact">{__('Compact', 'free-library')}</option>
                    </select>
                </div>
                <div className="fl-collection-embed-width">
                    <label htmlFor={`${id}-width`}>{__('Width', 'free-library')}</label>
                    <select
                        id={`${id}-width`}
                        value={width}
                        aria-describedby={`${id}-width-help`}
                        onChange={(event) => setWidth(event.target.value)}
                    >
                        <option value="content">{__('Fit article', 'free-library')}</option>
                        <option value="90vw">{__('Wide — 90% of window', 'free-library')}</option>
                    </select>
                </div>
            </div>
            <p id={`${id}-width-help`} className="text-xs fl-text-muted mt-2 mb-4">
                {__(
                    'Wide centres the collection across the page, beyond the article column.',
                    'free-library',
                )}
            </p>
            <label htmlFor={`${id}-header`} className="flex items-center gap-2 text-sm mb-5">
                <input
                    id={`${id}-header`}
                    type="checkbox"
                    checked={showHeader}
                    onChange={(event) => setShowHeader(event.target.checked)}
                />
                {__('Show collection title and description', 'free-library')}
            </label>
            <fieldset className="mb-5 rounded-lg border fl-border-border p-3">
                <legend className="px-1 text-sm font-semibold">
                    {__('Preview selection (optional)', 'free-library')}
                </legend>
                <label htmlFor={`${id}-limit`} className="mb-1 block text-sm font-medium">
                    {__('Maximum resources', 'free-library')}
                </label>
                <input
                    id={`${id}-limit`}
                    type="number"
                    min="1"
                    max="100"
                    step="1"
                    value={limit}
                    placeholder={__('All resources', 'free-library')}
                    aria-describedby={`${id}-selection-help`}
                    onChange={(event) => setLimit(event.target.value)}
                    className="mb-3 w-full rounded-md border fl-border-control-border p-2 text-sm"
                />
                <label htmlFor={`${id}-ids`} className="mb-1 block text-sm font-medium">
                    {__('Selected resource IDs', 'free-library')}
                </label>
                <input
                    id={`${id}-ids`}
                    type="text"
                    value={itemIds}
                    placeholder="12, 34, 56"
                    aria-describedby={`${id}-selection-help`}
                    onChange={(event) => setItemIds(event.target.value)}
                    className="w-full rounded-md border fl-border-control-border p-2 text-sm"
                />
                <p
                    id={`${id}-selection-help`}
                    className="mt-2 text-xs leading-relaxed fl-text-muted"
                >
                    {__(
                        'Leave blank to include all resources. A preview can show up to 100 resources; selected IDs keep the collection’s order. These options do not change subcollection lists.',
                        'free-library',
                    )}
                </p>
                {!preview && (
                    <p role="alert" className="mt-2 text-sm fl-text-danger">
                        {__(
                            'Use a whole-number limit from 1 to 100 and up to 100 positive resource IDs separated by commas.',
                            'free-library',
                        )}
                    </p>
                )}
            </fieldset>
            <label htmlFor={`${id}-shortcode`} className="block text-sm font-semibold mb-2">
                {__('Shortcode', 'free-library')}
            </label>
            <textarea
                id={`${id}-shortcode`}
                readOnly
                rows={3}
                value={shortcode}
                className="w-full p-3 border fl-bg-sunken rounded-lg font-mono text-sm resize-none"
                onFocus={(event) => event.target.select()}
            />
            <div className="flex justify-end mt-3">
                <button
                    type="button"
                    onClick={copy}
                    disabled={!preview || clipboard.pending}
                    className={primaryButtonClass}
                >
                    {__('Copy shortcode', 'free-library')}
                </button>
            </div>
        </Modal>
    );
};

export default EmbedCollectionModal;
