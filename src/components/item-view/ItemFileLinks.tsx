import { __, sprintf } from '@wordpress/i18n';
import { Link } from 'react-router-dom';
import Icon from '../Icon';
import { joinDownloadLabel } from '../../utils/libraryFiles';
import { getItemLanguageLabel } from './languagePresentation';
import useShareToken, { withShareTokenFragment } from '../../hooks/useShareToken';
import { isInFiles, type readItemFileLinks } from './itemFileLinks';

type Downloads = ReturnType<typeof readItemFileLinks>;
const actionLabel = (file: Downloads['files'][number]): string => {
    switch (file.kind) {
        case 'view':
            if (!file.format) return __('View', 'free-library');
            // translators: %s is a short file-format label, such as PDF.
            return sprintf(__('View %s', 'free-library'), file.format);
        case 'subtitle':
            if (!file.format) return __('Subtitles', 'free-library');
            // translators: %s is a short subtitle-format label, such as VTT.
            return sprintf(__('Subtitles (%s)', 'free-library'), file.format);
        case 'download':
            if (!file.format) return __('Download', 'free-library');
            // translators: %s is a short file-format label, such as MP4.
            return sprintf(__('Download %s', 'free-library'), file.format);
        case 'translation':
            if (!file.format) return __('Translated text', 'free-library');
            // translators: %s is a short file-format label, such as PDF.
            return sprintf(__('Translated text (%s)', 'free-library'), file.format);
        case 'transcript':
            if (!file.format) return __('Transcript', 'free-library');
            // translators: %s is a short file-format label, such as TXT.
            return sprintf(__('Transcript (%s)', 'free-library'), file.format);
    }
};

const linkClass =
    'button button-small min-w-0 max-w-full whitespace-normal break-words fl-bg-surface fl-text-muted fl-border-control-border hover:fl-text-link';

const ItemFileLinks = ({ downloads }: { downloads: Downloads }) => {
    const shareToken = useShareToken();
    if (downloads.files.length === 0 && !downloads.unavailable) return null;
    return (
        <div className="mt-3 pt-3 border-t fl-border-border">
            <div className="flex flex-wrap gap-2">
                {downloads.files.map((file) => {
                    const language =
                        file.languageLabel ||
                        (file.languageCode && file.languageCode !== 'und'
                            ? getItemLanguageLabel(file.languageCode)
                            : '');
                    const secondary = file.variant
                        ? joinDownloadLabel(file.variant, language)
                        : language;
                    // There is no one file to give of a recording that has several. It can be heard.
                    if (isInFiles(file))
                        return (
                            <Link
                                key={file.id}
                                to={withShareTokenFragment(`/listen/${file.id}`, shareToken)}
                                className={linkClass}
                            >
                                <Icon name="headphones" className="mr-1" />
                                {joinDownloadLabel(__('Listen', 'free-library'), secondary)}
                            </Link>
                        );
                    return (
                        <a
                            key={file.id}
                            href={file.url}
                            target="_blank"
                            rel="noopener noreferrer"
                            className={linkClass}
                        >
                            <Icon
                                name={file.kind === 'subtitle' ? 'text-page' : 'download'}
                                className="mr-1"
                            />
                            {joinDownloadLabel(actionLabel(file), secondary)}
                        </a>
                    );
                })}
            </div>
            {downloads.unavailable && (
                <p role="status" className="mt-2 text-sm fl-text-muted">
                    {__('Some files are unavailable.', 'free-library')}
                </p>
            )}
        </div>
    );
};
export default ItemFileLinks;
