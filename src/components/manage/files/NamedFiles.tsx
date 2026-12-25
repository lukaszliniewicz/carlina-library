/** The files that a question is about, by name. Many are counted, not listed. */
import { __, _n, sprintf } from '@wordpress/i18n';
import { count, size } from '../sources/sourceWords';
import type { StoredFile } from './filesClient';

/** More names than this are counted. */
const NAMED = 10;

export function NamedFiles({ label, files }: { label: string; files: StoredFile[] }) {
    const more = files.length - NAMED;
    return (
        <ul aria-label={label} className="m-0 mt-5 list-none border-t p-0 text-sm fl-border-border">
            {files.slice(0, NAMED).map((file) => (
                <li
                    key={file.id}
                    className="m-0 flex items-baseline justify-between gap-6 border-b py-2 fl-border-border"
                >
                    <span className="min-w-0 break-words fl-text-text [overflow-wrap:anywhere]">
                        {file.name}
                    </span>
                    <span className="shrink-0 tabular-nums fl-text-muted">
                        {file.size === null ? __('size unknown', 'free-library') : size(file.size)}
                    </span>
                </li>
            ))}
            {more > 0 && (
                <li className="m-0 py-2 fl-text-muted">
                    {sprintf(
                        /* translators: %s: number of further files. */
                        _n('and %s more', 'and %s more', more, 'free-library'),
                        count(more),
                    )}
                </li>
            )}
        </ul>
    );
}
