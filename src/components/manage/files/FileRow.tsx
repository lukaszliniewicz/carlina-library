/** One stored file: its name and size, what uses it, and where it is. */
import { __, _n, sprintf } from '@wordpress/i18n';
import { count, size } from '../sources/sourceWords';
import type { FileList, FileUse, StoredFile } from './filesClient';
import { day, ownerLabel, placeLabel, roleLabel, stateNote, unusedNote } from './fileWords';

const NewTab = () => <span className="sr-only"> {__('(opens in a new tab)', 'free-library')}</span>;

function Use({ use }: { use: FileUse }) {
    const title = use.title || ownerLabel(use.owner);
    const role = roleLabel(use.role);
    const address = use.url || use.edit_url;
    return (
        <li className="m-0">
            {address ? (
                <a
                    href={address}
                    target="_blank"
                    rel="noreferrer"
                    className="font-bold fl-text-link"
                >
                    {title}
                    <NewTab />
                </a>
            ) : (
                <span className="font-bold">{title}</span>
            )}
            {role && <span className="fl-text-muted">, {role}</span>}
        </li>
    );
}

/** The list of unused files says once, above, that nothing uses them. */
export function FileRow({ file, among }: { file: StoredFile; among: FileList }) {
    const note = stateNote(file);
    const unused = among === 'unused' ? '' : unusedNote(file);
    const more = file.uses_total - file.uses.length;
    const where = [
        placeLabel(file.place),
        file.folder,
        file.place === 'google_drive' && file.visibility === 'public'
            ? __('anyone with the link can open it', 'free-library')
            : null,
        file.modified_at && day(file.modified_at),
    ].filter(Boolean);
    return (
        <li className="m-0 border-b py-4 text-sm fl-border-border">
            <div className="flex items-baseline justify-between gap-6">
                <span className="min-w-0 break-words font-bold fl-text-text [overflow-wrap:anywhere]">
                    {file.drive_url ? (
                        <a
                            href={file.drive_url}
                            target="_blank"
                            rel="noreferrer"
                            className="fl-text-link"
                        >
                            {file.name}
                            <NewTab />
                        </a>
                    ) : (
                        file.name
                    )}
                </span>
                <span className="shrink-0 tabular-nums fl-text-text">
                    {file.size === null ? __('size unknown', 'free-library') : size(file.size)}
                </span>
            </div>
            {note && <p className="m-0 mt-1 fl-text-danger">{note}</p>}
            {unused && <p className="m-0 mt-1 fl-text-text">{unused}</p>}
            {file.uses.length > 0 && (
                <ul
                    className="m-0 mt-1 flex list-none flex-wrap gap-x-5 gap-y-1 p-0 fl-text-text"
                    aria-label={__('Used by', 'free-library')}
                >
                    {file.uses.map((use, index) => (
                        <Use key={index} use={use} />
                    ))}
                    {more > 0 && (
                        <li className="m-0 fl-text-muted">
                            {sprintf(
                                /* translators: %s: number of further items that use a file. */
                                _n('and %s more', 'and %s more', more, 'free-library'),
                                count(more),
                            )}
                        </li>
                    )}
                </ul>
            )}
            <p className="m-0 mt-1 break-words fl-text-muted [overflow-wrap:anywhere]">
                {where.join(' · ')}
            </p>
        </li>
    );
}
