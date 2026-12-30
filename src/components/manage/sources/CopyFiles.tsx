/** Copying the files of a source into the Library: what is copied, where to and how much it is. */
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { LoadingStatus } from '../../ui/LoadingStatus';
import { primaryButtonClass, secondaryButtonClass } from '../../ui/buttonStyles';
import type { Copying, Source, SourcesClient } from './sourcesClient';
import { count, errorSentence, placeSentence, size } from './sourceWords';

/** How much is copied. */
function amountSentence({ files, bytes, unsized }: Copying): string {
    // Without any size there is nothing to say but the number.
    if (unsized >= files)
        return sprintf(
            /* translators: %s: number of files. */
            _n('%s file is copied.', '%s files are copied.', files, 'free-library'),
            count(files),
        );
    return sprintf(
        /* translators: 1: number of files, 2: their size, such as 3.2 GB. */
        _n(
            '%1$s file is copied, %2$s.',
            '%1$s files are copied, %2$s together.',
            files,
            'free-library',
        ),
        count(files),
        size(bytes),
    );
}

function destinationSentence({ to, free }: Copying): string {
    if (to === 'google_drive')
        return __('The copies go to Google Drive, as uploads do.', 'free-library');
    if (to === 'bucket')
        return __('The copies go to the S3 bucket, as uploads do.', 'free-library');
    if (to === 'nextcloud')
        return __('The copies go to the Nextcloud, as uploads do.', 'free-library');
    return free === null
        ? __('The copies go to the server of this site.', 'free-library')
        : sprintf(
              /* translators: %s: room on a disk, such as 75 GB. */
              __('The copies go to the server of this site, where %s are free.', 'free-library'),
              size(free),
          );
}

/** What a person should know before copying, one sentence for each number that is not nought. */
function facts(copying: Copying): string[] {
    const { files, unsized, copied, left_out: drafts, waiting, failed } = copying;
    const said: string[] = [];
    if (files) said.push(amountSentence(copying));
    if (files && unsized && unsized < files)
        said.push(
            sprintf(
                /* translators: %s: number of files. */
                _n(
                    'The size of %s of them is not known.',
                    'The sizes of %s of them are not known.',
                    unsized,
                    'free-library',
                ),
                count(unsized),
            ),
        );
    if (files) said.push(destinationSentence(copying));
    if (copied)
        said.push(
            sprintf(
                /* translators: %s: number of files. */
                _n(
                    '%s file from here is in the Library already.',
                    '%s files from here are in the Library already.',
                    copied,
                    'free-library',
                ),
                count(copied),
            ),
        );
    if (drafts)
        said.push(
            sprintf(
                /* translators: %s: number of drafts. */
                _n(
                    '%s draft that nobody has edited is left out, and so can still be taken back.',
                    '%s drafts that nobody has edited are left out, and so can still be taken back.',
                    drafts,
                    'free-library',
                ),
                count(drafts),
            ),
        );
    if (waiting)
        said.push(
            sprintf(
                /* translators: %s: number of files. */
                _n(
                    '%s file has changed and is left out until somebody accepts it.',
                    '%s files have changed and are left out until somebody accepts them.',
                    waiting,
                    'free-library',
                ),
                count(waiting),
            ),
        );
    for (const each of failed)
        said.push(
            sprintf(
                /* translators: 1: number of files, 2: a sentence that says why they were not copied. */
                _n(
                    '%1$s file could not be copied last time. %2$s',
                    '%1$s files could not be copied last time. %2$s',
                    each.files,
                    'free-library',
                ),
                count(each.files),
                each.reason,
            ),
        );
    return said;
}

export function CopyFiles({
    client,
    source,
    onCancel,
    onStarted,
}: {
    client: SourcesClient;
    source: Source;
    onCancel: () => void;
    onStarted: (copying: Copying) => void;
}) {
    const [copying, setCopying] = useState<Copying | null>(null);
    const [error, setError] = useState('');
    const [working, setWorking] = useState(false);
    const heading = useRef<HTMLHeadingElement>(null);
    const latest = useRef(0);
    const id = source.source_id;

    const read = useCallback(async () => {
        const turn = ++latest.current;
        setError('');
        try {
            const answer = await client.copying(id);
            if (turn === latest.current) setCopying(answer);
        } catch (reason) {
            if (turn === latest.current) setError(errorSentence(reason));
        }
    }, [client, id]);
    useEffect(() => {
        heading.current?.focus();
        void read();
        return () => {
            latest.current += 1;
        };
    }, [read]);

    const start = async () => {
        if (working) return;
        setError('');
        setWorking(true);
        try {
            onStarted(await client.copy(id));
        } catch (reason) {
            setWorking(false);
            setError(errorSentence(reason));
        }
    };

    const said = copying ? facts(copying) : [];
    const nothing = copying?.files === 0;
    return (
        <section aria-labelledby="fl-copy-files" className="max-w-2xl">
            <h2
                id="fl-copy-files"
                ref={heading}
                tabIndex={-1}
                className="m-0 scroll-mt-20 text-xl font-bold break-words fl-text-text"
            >
                {sprintf(
                    /* translators: %s: name of a source. */
                    __('Copy the files of %s into the Library?', 'free-library'),
                    source.label,
                )}
            </h2>
            <p className="m-0 mt-1 text-sm break-words fl-text-muted">{placeSentence(source)}</p>
            <p className="m-0 mt-4 text-sm fl-text-text">
                {source.upload
                    ? __(
                          'The items then keep their files when this source is removed.',
                          'free-library',
                      )
                    : __(
                          'The items then keep their files when this source is removed or cannot be reached. The files here stay where they are.',
                          'free-library',
                      )}
            </p>
            {!copying && !error && (
                <LoadingStatus label={__('Looking at the files…', 'free-library')} />
            )}
            {copying?.reason && <p className="m-0 mt-3 text-sm fl-text-danger">{copying.reason}</p>}
            {nothing && (
                <p className="m-0 mt-3 text-sm font-bold fl-text-text">
                    {__('There is nothing to copy now.', 'free-library')}
                </p>
            )}
            {said.length > 0 && (
                <ul className="m-0 mt-3 list-disc space-y-1.5 ps-5 text-sm fl-text-text">
                    {said.map((sentence) => (
                        <li key={sentence}>{sentence}</li>
                    ))}
                </ul>
            )}
            {error && (
                <p role="alert" className="m-0 mt-4 text-sm fl-text-danger">
                    {error}{' '}
                    {!copying && (
                        <button
                            type="button"
                            className="font-bold underline"
                            onClick={() => void read()}
                        >
                            {__('Try again', 'free-library')}
                        </button>
                    )}
                </p>
            )}
            <div className="mt-6 flex flex-wrap gap-3">
                {!nothing && (
                    <button
                        type="button"
                        className={primaryButtonClass}
                        disabled={!copying || working}
                        onClick={() => void start()}
                    >
                        {__('Copy the files', 'free-library')}
                    </button>
                )}
                <button
                    type="button"
                    className={secondaryButtonClass}
                    disabled={working}
                    onClick={onCancel}
                >
                    {nothing ? __('Back', 'free-library') : __('Cancel', 'free-library')}
                </button>
            </div>
        </section>
    );
}
