import { __ } from '@wordpress/i18n';
import { useMemo } from '@wordpress/element';
import Modal from '../Modal';
import {
    generateBibtexContent,
    generateCslJsonContent,
    generateRisContent,
} from '../../utils/citation';
import Icon from '../Icon';
import { citationHtmlToText } from '../../utils/citationText';
import { useCopyFeedback } from '../../hooks/useCopyFeedback';
import { useNotifications } from '../../contexts/NotificationsContext';
import { primaryButtonClass, secondaryButtonClass } from '../ui/buttonStyles';

interface CitationModalProps {
    isOpen: boolean;
    onClose: () => void;
    citation: string;
    item: unknown;
}

const record = (value: unknown): value is Record<string, unknown> =>
    value !== null && typeof value === 'object' && !Array.isArray(value);

const CitationModal = ({ isOpen, onClose, citation, item }: CitationModalProps) => {
    const { notify } = useNotifications();
    const source = record(item) ? item : null;
    const itemId =
        typeof source?.id === 'string' ||
        (typeof source?.id === 'number' && Number.isFinite(source.id))
            ? source.id
            : undefined;
    const title =
        typeof source?.title === 'string' ||
        (typeof source?.title === 'number' && Number.isFinite(source.title))
            ? String(source.title || 'citation')
            : 'citation';
    const plainCitation = useMemo(() => citationHtmlToText(citation), [citation]);
    const hasCitation = plainCitation.trim() !== '';
    const exports = useMemo(
        () =>
            isOpen
                ? [
                      {
                          id: 'ris',
                          label: __('Export RIS', 'free-library'),
                          hint: __('Download for EndNote, Zotero, Mendeley', 'free-library'),
                          extension: 'ris',
                          mime: 'application/x-research-info-systems',
                          content: generateRisContent(item),
                      },
                      {
                          id: 'bibtex',
                          label: __('Export BibTeX', 'free-library'),
                          hint: __('Download for LaTeX and JabRef', 'free-library'),
                          extension: 'bib',
                          mime: 'application/x-bibtex',
                          content: generateBibtexContent(item),
                      },
                      {
                          id: 'csl',
                          label: __('Export CSL-JSON', 'free-library'),
                          hint: __('Download for Zotero, Mendeley and Pandoc', 'free-library'),
                          extension: 'json',
                          mime: 'application/vnd.citationstyles.csl+json',
                          content: generateCslJsonContent(item),
                      },
                  ].filter(
                      (entry): entry is typeof entry & { content: string } =>
                          entry.content !== null,
                  )
                : [],
        [isOpen, item],
    );
    const copyOwner = useMemo(() => ({ isCurrent: () => isOpen }), [isOpen]);
    const copyScope = useMemo(() => ({ id: itemId, citation }), [itemId, citation]);
    const clipboard = useCopyFeedback(copyOwner, copyScope, (copied) => {
        if (!copied) notify(__('Could not copy to the clipboard.', 'free-library'), 'error');
    });
    const copySuccess = clipboard.copiedKey === 'citation';
    const handleCopy = () => {
        if (hasCitation) void clipboard.copy(plainCitation, 'citation');
    };

    const fileBase =
        title
            .toLowerCase()
            .replace(/[^a-z0-9]/g, '-')
            .substring(0, 50) || 'citation';
    const download = (entry: { content: string; extension: string; mime: string }) => {
        const blob = new Blob([entry.content], { type: entry.mime });
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = `${fileBase}.${entry.extension}`;
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
        URL.revokeObjectURL(url);
    };

    return (
        <Modal title={__('Cite This Resource', 'free-library')} isOpen={isOpen} onClose={onClose}>
            <h5 className="text-xs font-bold fl-text-muted uppercase mb-2">
                {__('APA 7th Edition', 'free-library')}
            </h5>
            <div className="fl-bg-sunken p-4 rounded border fl-border-border mb-6 font-serif text-lg leading-relaxed fl-text-text">
                {hasCitation ? (
                    <div dangerouslySetInnerHTML={{ __html: citation }} />
                ) : (
                    <p role="status">{__('Citation is unavailable.', 'free-library')}</p>
                )}
            </div>

            <div className="flex justify-between gap-2 border-t fl-border-border pt-4">
                <div className="flex flex-wrap gap-2">
                    {exports.map((entry) => (
                        <button
                            key={entry.id}
                            type="button"
                            className={secondaryButtonClass}
                            onClick={() => download(entry)}
                            title={entry.hint}
                        >
                            <Icon name="download" />
                            {entry.label}
                        </button>
                    ))}
                </div>
                <div className="flex gap-2">
                    <button className={secondaryButtonClass} onClick={onClose}>
                        {__('Close', 'free-library')}
                    </button>
                    <button
                        type="button"
                        className={primaryButtonClass}
                        onClick={handleCopy}
                        disabled={clipboard.pending || !hasCitation}
                    >
                        <Icon
                            name={copySuccess ? 'yes' : 'admin-page'}
                            className="mr-1 align-middle"
                        />
                        {copySuccess
                            ? __('Copied!', 'free-library')
                            : __('Copy Text', 'free-library')}
                    </button>
                </div>
            </div>
        </Modal>
    );
};

export default CitationModal;
