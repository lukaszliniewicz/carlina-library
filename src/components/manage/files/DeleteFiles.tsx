/** The question before files are deleted: how many, how large, and which of them can come back. */
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { dangerButtonClass, secondaryButtonClass } from '../../ui/buttonStyles';
import { count, errorSentence, size } from '../sources/sourceWords';
import type { DeletionAnswer, FilesClient, StoredFile } from './filesClient';

/** More names than this are counted, not listed. */
const NAMED = 10;

const bytesOf = (files: StoredFile[]) => files.reduce((sum, file) => sum + (file.size ?? 0), 0);

/** What happens to the files, place by place. */
function facts(files: StoredFile[]): string[] {
    const drive = files.filter((file) => file.place === 'google_drive');
    const bucket = files.filter((file) => file.place === 'bucket');
    const server = files.filter(({ place }) => place !== 'google_drive' && place !== 'bucket');
    const trash = files.filter((file) => file.standing === 'trash');
    const said: string[] = [];
    if (server.length)
        said.push(
            sprintf(
                /* translators: 1: number of files, 2: their size, as in "3 MB". */
                _n(
                    '%1$s file on the server, %2$s, is deleted at once and cannot be brought back.',
                    '%1$s files on the server, %2$s, are deleted at once and cannot be brought back.',
                    server.length,
                    'free-library',
                ),
                count(server.length),
                size(bytesOf(server)),
            ),
        );
    if (bucket.length)
        said.push(
            sprintf(
                /* translators: 1: number of files, 2: their size, as in "3 MB". */
                _n(
                    '%1$s file in the S3 bucket, %2$s, is deleted at once and cannot be brought back.',
                    '%1$s files in the S3 bucket, %2$s, are deleted at once and cannot be brought back.',
                    bucket.length,
                    'free-library',
                ),
                count(bucket.length),
                size(bytesOf(bucket)),
            ),
        );
    if (drive.length)
        said.push(
            sprintf(
                /* translators: 1: number of files, 2: their size, as in "3 MB". */
                _n(
                    '%1$s file in Google Drive, %2$s, goes to the bin there. Google empties the bin after 30 days, and until then you can bring the file back in Google Drive.',
                    '%1$s files in Google Drive, %2$s, go to the bin there. Google empties the bin after 30 days, and until then you can bring the files back in Google Drive.',
                    drive.length,
                    'free-library',
                ),
                count(drive.length),
                size(bytesOf(drive)),
            ),
        );
    if (trash.length)
        said.push(
            sprintf(
                /* translators: %s: number of files. */
                _n(
                    '%s of them was removed from an item. It can no longer be put back there.',
                    '%s of them were removed from items. They can no longer be put back there.',
                    trash.length,
                    'free-library',
                ),
                count(trash.length),
            ),
        );
    return said;
}

export function DeleteFiles({
    client,
    files,
    onCancel,
    onAsked,
}: {
    client: FilesClient;
    files: StoredFile[];
    onCancel: () => void;
    onAsked: (answer: DeletionAnswer) => void;
}) {
    const [error, setError] = useState('');
    const [working, setWorking] = useState(false);
    const heading = useRef<HTMLHeadingElement>(null);
    useEffect(() => heading.current?.focus(), []);

    const remove = async () => {
        if (working) return;
        setError('');
        setWorking(true);
        try {
            onAsked(await client.remove(files.map((file) => file.id)));
        } catch (reason) {
            setWorking(false);
            setError(errorSentence(reason));
        }
    };

    const more = files.length - NAMED;
    return (
        <section aria-labelledby="fl-delete-files" className="max-w-2xl">
            <h2
                id="fl-delete-files"
                ref={heading}
                tabIndex={-1}
                className="m-0 scroll-mt-20 text-xl font-bold fl-text-text"
            >
                {sprintf(
                    /* translators: %s: number of files. */
                    _n(
                        'Delete %s file for good?',
                        'Delete %s files for good?',
                        files.length,
                        'free-library',
                    ),
                    count(files.length),
                )}
            </h2>
            <ul className="m-0 mt-4 list-disc space-y-1.5 ps-5 text-sm fl-text-text">
                {facts(files).map((sentence) => (
                    <li key={sentence}>{sentence}</li>
                ))}
            </ul>
            <p className="m-0 mt-4 text-sm fl-text-text">
                {__(
                    'Before a file goes, the Library looks once more whether anything uses it. A file that is used stays.',
                    'free-library',
                )}
            </p>
            <ul
                aria-label={__('Files to delete', 'free-library')}
                className="m-0 mt-5 list-none border-t p-0 text-sm fl-border-border"
            >
                {files.slice(0, NAMED).map((file) => (
                    <li
                        key={file.id}
                        className="m-0 flex items-baseline justify-between gap-6 border-b py-2 fl-border-border"
                    >
                        <span className="min-w-0 break-words fl-text-text [overflow-wrap:anywhere]">
                            {file.name}
                        </span>
                        <span className="shrink-0 tabular-nums fl-text-muted">
                            {file.size === null
                                ? __('size unknown', 'free-library')
                                : size(file.size)}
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
            {error && (
                <p role="alert" className="m-0 mt-4 text-sm fl-text-danger">
                    {error}
                </p>
            )}
            <div className="mt-6 flex flex-wrap gap-3">
                <button
                    type="button"
                    className={dangerButtonClass}
                    disabled={working}
                    onClick={() => void remove()}
                >
                    {sprintf(
                        /* translators: %s: number of files. */
                        _n('Delete %s file', 'Delete %s files', files.length, 'free-library'),
                        count(files.length),
                    )}
                </button>
                <button
                    type="button"
                    className={secondaryButtonClass}
                    disabled={working}
                    onClick={onCancel}
                >
                    {__('Cancel', 'free-library')}
                </button>
            </div>
        </section>
    );
}
