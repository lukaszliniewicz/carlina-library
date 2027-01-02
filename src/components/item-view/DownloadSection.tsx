import { isRecord as record } from '../../utils/records';
import { getItemDownloadActionLabel } from './downloadPresentation';
import { __, _n, sprintf } from '@wordpress/i18n';
import { useMemo } from '@wordpress/element';
import { Link } from 'react-router-dom';
import { canReadLibraryItemContent } from '../../utils/libraryAccess';
import {
    isListenableFormat,
    joinDownloadLabel,
    labelNamesLanguage,
} from '../../utils/libraryFiles';
import useShareToken, { withShareTokenFragment } from '../../hooks/useShareToken';
import { readRootDownloads } from './rootDownloads';
import { isInFiles } from './itemFileLinks';
import { lengthLabel } from '../listen/listeningTime';
import { getItemLanguageLabel } from './languagePresentation';
import ContentAccessNotice from './ContentAccessNotice';
import SectionHeading from './SectionHeading';
import Icon from '../Icon';
import { machineNote } from '../../editions/edition';

type Row = ReturnType<typeof readRootDownloads>['groups'][number]['rows'][number];
/** Under the name: an address, or how long a recording is and in how many files. */
const detail = (file: Row): string => {
    if (file.external) return file.url;
    if (!file.recording) return file.variant || file.format;
    const { files, seconds } = file.recording;
    return [
        file.format,
        lengthLabel(seconds),
        /* translators: %d: number of files. */
        ...(files > 1 ? [sprintf(_n('%d file', '%d files', files, 'free-library'), files)] : []),
    ].join(' · ');
};
const fileIcon = (file: Row) => {
    if (file.external) return 'admin-links';
    if (file.format === 'PDF') return 'pdf';
    if (isListenableFormat(file.format)) return 'media-audio';
    if (['MP4', 'WEBM', 'MKV', 'MOV'].includes(file.format)) return 'video-alt3';
    return 'media-default';
};

interface DownloadSectionProps {
    item: unknown;
    /**
     * Files already offered by the Read panel. When given, the section lists only
     * the rest, as a closed "Other versions and files" disclosure.
     */
    exclude?: ReadonlySet<number>;
}

const DownloadSection = ({ item, exclude }: DownloadSectionProps) => {
    const rootModel = useMemo(() => readRootDownloads(item), [item]);
    const model = useMemo(
        () =>
            exclude
                ? {
                      ...rootModel,
                      groups: rootModel.groups
                          .map((group) => ({
                              ...group,
                              rows: group.rows.filter((row) => !exclude.has(row.id)),
                          }))
                          .filter((group) => group.rows.length > 0),
                  }
                : rootModel,
        [rootModel, exclude],
    );
    const shareToken = useShareToken();
    const canRead = canReadLibraryItemContent(item);
    const downloadable =
        record(item) && record(item.content_summary) && item.content_summary.downloadable === true;
    if (model.groups.length === 0 && !model.unavailable && !(downloadable && !canRead)) return null;
    const fileCount = model.groups.reduce((total, group) => total + group.rows.length, 0);
    if (exclude && canRead) {
        if (fileCount === 0 && !model.unavailable) return null;
        return (
            <section id="download-section" className="mb-10 scroll-mt-32">
                <details className="group rounded-xl border fl-border-border fl-bg-surface">
                    <summary className="flex min-h-[52px] cursor-pointer list-none items-center justify-between gap-3 px-4 py-3 sm:px-5 [&::-webkit-details-marker]:hidden">
                        <span className="text-base font-bold fl-text-text">
                            {__('Other versions and files', 'free-library')}
                            <span className="ml-2 font-normal fl-text-muted">
                                {sprintf(
                                    /* translators: %d: number of files. */
                                    _n('%d file', '%d files', fileCount, 'free-library'),
                                    fileCount,
                                )}
                            </span>
                        </span>
                        <Icon
                            name="arrow-down-alt2"
                            className="fl-text-muted transition-transform group-open:rotate-180"
                        />
                    </summary>
                    <div className="border-t fl-border-border p-3 sm:p-4">
                        {renderRows(model, shareToken)}
                    </div>
                </details>
            </section>
        );
    }
    return (
        <section id="download-section" className="mb-10 scroll-mt-32">
            <SectionHeading title={__('Downloads & Resources', 'free-library')} icon="download" />
            {!canRead ? <ContentAccessNotice /> : renderRows(model, shareToken)}
        </section>
    );
};

function renderRows(model: ReturnType<typeof readRootDownloads>, shareToken: string) {
    return (
        <div className="animate-fade-in">
            {model.groups.map((group) =>
                group.rows.map((file) => {
                    const language = group.language
                        ? file.languageLabel || getItemLanguageLabel(group.language)
                        : '';
                    const title = file.variant || file.format || __('Resource', 'free-library');
                    const label = getItemDownloadActionLabel(file);
                    return (
                        <div
                            key={file.id}
                            className="mb-3 flex flex-col items-stretch rounded-lg border fl-border-border fl-bg-surface p-3 transition-all last:mb-0 hover:fl-border-control-border sm:flex-row sm:items-center sm:justify-between sm:p-4"
                        >
                            <div className="flex min-w-0 items-center gap-3 overflow-hidden sm:gap-4">
                                <div className="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-full fl-bg-sunken fl-text-muted">
                                    <Icon name={fileIcon(file)} className="text-xl" />
                                </div>
                                <div className="min-w-0">
                                    <h5 className="truncate text-sm font-bold fl-text-text">
                                        {language && !labelNamesLanguage(title, language)
                                            ? `${language} · `
                                            : ''}
                                        {title}
                                        {file.formatTotal > 1 ? ` (${file.occurrence})` : ''}
                                    </h5>
                                    <p className="truncate text-xs fl-text-muted">{detail(file)}</p>
                                    {file.machine && (
                                        <p className="mt-0.5 text-xs fl-text-muted">
                                            {machineNote(file.machine)}
                                        </p>
                                    )}
                                </div>
                            </div>
                            <div className="mt-3 grid w-full flex-shrink-0 grid-cols-2 gap-2 sm:ml-4 sm:mt-0 sm:flex sm:w-auto sm:flex-wrap sm:justify-end">
                                {file.readerFormat && (
                                    <Link
                                        to={withShareTokenFragment(
                                            `/reader/${file.id}`,
                                            shareToken,
                                        )}
                                        className="button button-small fl-primary-control justify-center fl-bg-action text-center fl-text-on-action hover:fl-bg-action-hover"
                                    >
                                        {__('Read', 'free-library')}
                                    </Link>
                                )}
                                {file.listenable && (
                                    <Link
                                        to={withShareTokenFragment(
                                            `/listen/${file.id}`,
                                            shareToken,
                                        )}
                                        className="button button-small fl-primary-control justify-center fl-bg-action text-center fl-text-on-action hover:fl-bg-action-hover"
                                    >
                                        {__('Listen', 'free-library')}
                                    </Link>
                                )}
                                {!isInFiles(file) && (
                                    <a
                                        href={file.url}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        aria-label={joinDownloadLabel(label, file.variant)}
                                        className="button button-small fl-secondary-control justify-center text-center"
                                    >
                                        {label}
                                    </a>
                                )}
                            </div>
                        </div>
                    );
                }),
            )}
            {model.unavailable && (
                <p role="status" className="mt-2 text-sm fl-text-muted">
                    {__('Some files are unavailable.', 'free-library')}
                </p>
            )}
        </div>
    );
}
export default DownloadSection;
