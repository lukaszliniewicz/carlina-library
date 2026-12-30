/** The question before files are deleted: how many, how large, and which of them can come back. */
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { dangerButtonClass, secondaryButtonClass } from '../../ui/buttonStyles';
import { count, errorSentence, size } from '../sources/sourceWords';
import type { FilesAnswer, FilesClient, StoredFile } from './filesClient';
import { NamedFiles } from './NamedFiles';

const bytesOf = (files: StoredFile[]) => files.reduce((sum, file) => sum + (file.size ?? 0), 0);

/** What happens to the files, place by place. */
function facts(files: StoredFile[]): string[] {
    const drive = files.filter((file) => file.place === 'google_drive');
    const bucket = files.filter((file) => file.place === 'bucket');
    const nextcloud = files.filter((file) => file.place === 'nextcloud');
    const server = files.filter(
        ({ place }) => place !== 'google_drive' && place !== 'bucket' && place !== 'nextcloud',
    );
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
    if (nextcloud.length)
        said.push(
            sprintf(
                /* translators: 1: number of files, 2: their size, as in "3 MB". */
                _n(
                    '%1$s file in the Nextcloud, %2$s, is deleted there. A Nextcloud keeps it among its deleted files for a while; another WebDAV server may not.',
                    '%1$s files in the Nextcloud, %2$s, are deleted there. A Nextcloud keeps them among its deleted files for a while; another WebDAV server may not.',
                    nextcloud.length,
                    'free-library',
                ),
                count(nextcloud.length),
                size(bytesOf(nextcloud)),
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
    onAsked: (answer: FilesAnswer) => void;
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
            <NamedFiles label={__('Files to delete', 'free-library')} files={files} />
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
