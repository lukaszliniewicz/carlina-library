import { __, sprintf } from '@wordpress/i18n';
import Modal from '../Modal';
import { secondaryButtonClass } from '../ui/buttonStyles';

interface CoverSelectionModalProps {
    isOpen: boolean;
    onClose: () => void;
    previews: { id: string | number; url: string }[];
    onSelect: (id: string | number) => void;
}

const CoverSelectionModal = ({ isOpen, onClose, previews, onSelect }: CoverSelectionModalProps) => {
    return (
        <Modal
            title={__('Select Cover Image', 'free-library')}
            isOpen={isOpen}
            onClose={onClose}
            className="free-library-modal-large"
        >
            <p className="fl-text-muted mb-4">
                {__(
                    'Click an image to set it as the cover. Unused previews will be deleted.',
                    'free-library',
                )}
            </p>

            <div className="grid grid-cols-2 md:grid-cols-3 gap-4">
                {previews.map((img, index) => (
                    <button
                        type="button"
                        key={img.id}
                        className="cursor-pointer border-2 border-transparent hover:fl-border-action rounded-lg overflow-hidden relative group"
                        onClick={() => onSelect(img.id)}
                    >
                        <img
                            src={img.url}
                            alt={sprintf(
                                /* translators: %s: cover preview number. */
                                __('Page %s', 'free-library'),
                                String(index + 1),
                            )}
                            loading="lazy"
                            decoding="async"
                            className="w-full h-auto object-cover"
                        />
                        <div className="absolute inset-x-0 bottom-0 bg-black/50 text-white text-center text-xs py-1 opacity-0 group-hover:opacity-100 transition-opacity">
                            {__('Page', 'free-library')} {index + 1}
                        </div>
                    </button>
                ))}
            </div>

            <div className="flex justify-end mt-4 pt-4 border-t fl-border-border">
                <button type="button" className={secondaryButtonClass} onClick={onClose}>
                    {__('Cancel (No Cover)', 'free-library')}
                </button>
            </div>
        </Modal>
    );
};

export default CoverSelectionModal;
