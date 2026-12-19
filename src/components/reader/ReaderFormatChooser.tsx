import { __, sprintf } from '@wordpress/i18n';
import { Link } from 'react-router-dom';
import { useMemo } from '@wordpress/element';
import { getItemLanguageLabel } from '../item-view/languagePresentation';
import { fileDetailLine } from '../../utils/libraryFiles';
import type { ActionReadingCopy } from '../item-view/itemActionFiles';
import Icon from '../Icon';
import Modal from '../Modal';

interface ReaderFormatChooserProps {
    isOpen: boolean;
    onClose: () => void;
    files: readonly ActionReadingCopy[];
    itemTitle?: string;
    getReaderPath: (file: ActionReadingCopy) => string;
    getReaderHref?: (file: ActionReadingCopy) => string;
    isEmbedded?: boolean;
}

const ReaderFormatChooser = ({
    isOpen,
    onClose,
    files,
    itemTitle = '',
    getReaderPath,
    getReaderHref,
    isEmbedded = false,
}: ReaderFormatChooserProps) => {
    const choices = useMemo(() => {
        const totals = new Map<string, number>();
        const seen = new Map<string, number>();
        const perFormat = new Map<string, number>();
        files.forEach((file) => perFormat.set(file.format, (perFormat.get(file.format) ?? 0) + 1));
        const projected = files.map((file) => {
            const language =
                file.language_label ||
                (file.language_code && file.language_code !== 'und'
                    ? getItemLanguageLabel(file.language_code)
                    : '');
            const detail = fileDetailLine(file.variant_label, language);
            const key = JSON.stringify([file.format, detail]);
            totals.set(key, (totals.get(key) ?? 0) + 1);
            return { file, detail, key };
        });
        return projected.map(({ file, detail, key }) => {
            const occurrence = (seen.get(key) ?? 0) + 1;
            seen.set(key, occurrence);
            return {
                file,
                detail: (totals.get(key) ?? 0) > 1 ? `${detail} (${occurrence})`.trim() : detail,
                // Every format has a primary file, so the badge only helps when it picks one
                // copy out of several in the same format.
                showPrimary: file.is_primary && (perFormat.get(file.format) ?? 0) > 1,
            };
        });
    }, [files]);
    const title = itemTitle
        ? sprintf(
              /* translators: %s: item title. */
              __('Choose how to read %s', 'free-library'),
              itemTitle,
          )
        : __('Choose a reading format', 'free-library');

    return (
        <Modal title={title} isOpen={isOpen} onClose={onClose} className="free-library-modal-small">
            <p className="mb-4 text-sm leading-6 fl-text-muted">
                {__('Your place is saved separately for each copy.', 'free-library')}
            </p>
            <div className="grid gap-3 sm:grid-cols-2" role="list">
                {choices.map(({ file, detail, showPrimary }) => {
                    const format = file.format;
                    const content = (
                        <>
                            <span className="flex items-center justify-between gap-3">
                                <span className="inline-flex items-center text-base font-semibold fl-text-text">
                                    <Icon name="book-alt" className="mr-2 fl-text-link" />
                                    {format}
                                </span>
                                {showPrimary && (
                                    <span className="rounded-full fl-bg-selection px-2 py-0.5 text-[11px] font-semibold fl-text-link">
                                        {__('Primary', 'free-library')}
                                    </span>
                                )}
                            </span>
                            {detail && (
                                <span className="mt-2 block break-words text-xs leading-5 fl-text-muted">
                                    {detail}
                                </span>
                            )}
                        </>
                    );
                    const className =
                        'block min-h-24 rounded-lg border fl-border-border fl-bg-surface p-4 text-left shadow-sm transition hover:fl-border-control-border hover:fl-bg-selection focus:outline-none focus:ring-2 focus:fl-ring-focus';

                    if (isEmbedded) {
                        const href = getReaderHref?.(file) || '';
                        if (!href) return null;
                        return (
                            <div key={file.id} role="listitem">
                                <a
                                    href={href}
                                    target="_top"
                                    className={className}
                                    onClick={onClose}
                                >
                                    {content}
                                </a>
                            </div>
                        );
                    }

                    return (
                        <div key={file.id} role="listitem">
                            <Link to={getReaderPath(file)} className={className} onClick={onClose}>
                                {content}
                            </Link>
                        </div>
                    );
                })}
            </div>
        </Modal>
    );
};

export default ReaderFormatChooser;
