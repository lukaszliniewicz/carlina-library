import { useMemo } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import Modal from '../Modal';
import { primaryButtonClass } from '../ui/buttonStyles';
import { useSettings } from '../../contexts/SettingsContext';
import { useCopyFeedback } from '../../hooks/useCopyFeedback';
import { useNotifications } from '../../contexts/NotificationsContext';

interface EmbedModalProps {
    isOpen: boolean;
    onClose: () => void;
    itemId: number;
}

const EmbedModal = ({ isOpen, onClose, itemId }: EmbedModalProps) => {
    const settings = useSettings();
    const prefix = settings?.prefix || 'free_library';
    const shortcode = `[${prefix}_item id="${itemId}"]`;
    const { notify } = useNotifications();
    const owner = useMemo(() => ({ isCurrent: () => isOpen }), [isOpen]);
    const clipboard = useCopyFeedback(owner, shortcode, (copied) => {
        if (!copied) notify(__('Could not copy to the clipboard.', 'free-library'), 'error');
    });
    const copied = clipboard.copiedKey === 'shortcode';
    const handleCopy = () => {
        void clipboard.copy(shortcode, 'shortcode');
    };

    return (
        <Modal title={__('Embed Item', 'free-library')} isOpen={isOpen} onClose={onClose}>
            <p className="mb-2 text-sm fl-text-muted">
                {__(
                    'Copy the shortcode below to embed this item anywhere on your site.',
                    'free-library',
                )}
            </p>
            <div className="flex gap-2">
                <input
                    type="text"
                    readOnly
                    aria-label={__('Item embed shortcode', 'free-library')}
                    value={shortcode}
                    className="w-full p-2 border fl-bg-sunken rounded font-mono text-sm"
                    onFocus={(e) => e.target.select()}
                />
                <button
                    type="button"
                    onClick={handleCopy}
                    className={`${primaryButtonClass} whitespace-nowrap`}
                    disabled={clipboard.pending}
                >
                    {copied ? __('Copied!', 'free-library') : __('Copy', 'free-library')}
                </button>
            </div>
        </Modal>
    );
};
export default EmbedModal;
