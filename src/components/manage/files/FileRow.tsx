/** One stored file: its name and size, what uses it, where it is, and what can be done with it. */
import { __, _n, sprintf } from '@wordpress/i18n';
import { count, size } from '../sources/sourceWords';
import type { Purpose } from './ChooseFiles';
import type { FileList, FileUse, StoredFile } from './filesClient';
import {
    day,
    deletedNote,
    ownerLabel,
    placeLabel,
    roleLabel,
    stateNote,
    unusedNote,
} from './fileWords';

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

interface FileRowProps {
    file: StoredFile;
    among: FileList;
    /** What files of this list are chosen for, if for anything. */
    purpose: Purpose | null;
    choosable: boolean;
    chosen: boolean;
    /** Something is being done, so nothing else can be started. */
    busy: boolean;
    onChoose: (file: StoredFile) => void;
    onAside: (file: StoredFile, aside: boolean) => void;
}

/** The list of unused files says once, above, that nothing uses them. */
export function FileRow({
    file,
    among,
    purpose,
    choosable,
    chosen,
    busy,
    onChoose,
    onAside,
}: FileRowProps) {
    const note = stateNote(file);
    const deleting = purpose === 'delete';
    const why = deleting && !file.can_delete && !note ? file.why_not : null;
    const deleted = deletedNote(file);
    const aside = among === 'aside';
    const setsAside = aside || (among === 'unused' && why && file.place === 'google_drive');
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
    const facts = (
        <div className="min-w-0 flex-1">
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
            {deleted && <p className="m-0 mt-1 fl-text-text">{deleted}</p>}
            {why && <p className="m-0 mt-1 fl-text-text">{why}</p>}
            {file.moved && (
                <p className="m-0 mt-1 fl-text-text">
                    {__('It was moved to another place. This is the original.', 'free-library')}
                </p>
            )}
            {deleting && file.can_delete && file.kept && (
                <p className="m-0 mt-1 fl-text-text">
                    {__('It was to be deleted and stayed.', 'free-library')} {file.kept}
                </p>
            )}
            {setsAside && (
                <button
                    type="button"
                    className="mt-1 min-h-[44px] text-sm font-bold fl-text-link hover:underline disabled:opacity-60"
                    disabled={busy}
                    onClick={() => onAside(file, !aside)}
                >
                    {aside
                        ? __('Put it back on the list', 'free-library')
                        : __('Take it off the list', 'free-library')}
                    <span className="sr-only">: {file.name}</span>
                </button>
            )}
        </div>
    );
    return (
        <li className="m-0 flex gap-3 border-b py-4 text-sm fl-border-border">
            {purpose && (
                <label
                    htmlFor={`fl-file-${file.id}`}
                    className={`-m-2 flex h-11 w-9 shrink-0 items-start p-2 pt-3 ${
                        choosable ? 'cursor-pointer' : 'invisible'
                    }`}
                >
                    <input
                        id={`fl-file-${file.id}`}
                        type="checkbox"
                        checked={chosen}
                        disabled={busy || !choosable}
                        onChange={() => onChoose(file)}
                    />
                    <span className="sr-only">
                        {sprintf(
                            /* translators: %s: name of a file. */
                            __('Select %s', 'free-library'),
                            file.name,
                        )}
                    </span>
                </label>
            )}
            {facts}
        </li>
    );
}
