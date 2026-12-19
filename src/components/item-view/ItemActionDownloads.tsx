import { __ } from '@wordpress/i18n';
import { fileDetailLine, joinDownloadLabel } from '../../utils/libraryFiles';
import { getItemLanguageLabel } from './languagePresentation';
import { getItemDownloadActionLabel } from './downloadPresentation';
import type { ActionDownload } from './itemActionFiles';
import Icon from '../Icon';

const ItemActionDownloads = ({ files }: { files: readonly ActionDownload[] }) => {
    if (files.length === 0) return null;
    return (
        <div role="group" aria-label={__('Download', 'free-library')} className="w-full">
            <p className="mb-1 text-[11px] font-bold uppercase tracking-widest fl-text-muted">
                {__('Download', 'free-library')}
            </p>
            <ul className="fl-download-list m-0 w-full list-none p-0">
                {files.map((file) => {
                    const language = file.groupLanguage
                        ? file.languageLabel || getItemLanguageLabel(file.groupLanguage)
                        : '';
                    const secondary = fileDetailLine(file.variant, language);
                    const visible = getItemDownloadActionLabel(file);
                    return (
                        <li key={file.id}>
                            <a
                                href={file.url}
                                target="_blank"
                                rel="noopener noreferrer"
                                aria-label={joinDownloadLabel(visible, secondary)}
                                className="inline-flex w-full items-center justify-center rounded-md border fl-border-border fl-bg-sunken px-4 py-2 text-sm font-medium fl-text-text hover:fl-bg-elevated"
                            >
                                <Icon
                                    name={file.external ? 'external' : 'download'}
                                    className="mr-2 align-middle"
                                />
                                {visible}
                            </a>
                            {secondary && (
                                <p className="fl-download-caption" title={secondary}>
                                    {secondary}
                                </p>
                            )}
                        </li>
                    );
                })}
            </ul>
        </div>
    );
};
export default ItemActionDownloads;
