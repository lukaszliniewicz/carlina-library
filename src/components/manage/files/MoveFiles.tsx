/** The question before files are stored elsewhere: which ones, where to, and what becomes of the old ones. */
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import type { FormEvent } from 'react';
import { primaryButtonClass, secondaryButtonClass } from '../../ui/buttonStyles';
import { count, errorSentence, size } from '../sources/sourceWords';
import { ChoosePlace } from './ChoosePlace';
import type { FilesAnswer, FilesClient, StoredFile, ToMove } from './filesClient';
import { placeLabel } from './fileWords';
import { NamedFiles } from './NamedFiles';
import { type Destination, destinationOf, type StorageAnswer } from './storageClient';

const bytesOf = (files: StoredFile[]) => files.reduce((sum, file) => sum + (file.size ?? 0), 0);

export function MoveFiles({
    client,
    what,
    choices,
    onCancel,
    onAsked,
}: {
    client: FilesClient;
    what: ToMove;
    choices: StorageAnswer['choices'];
    onCancel: () => void;
    onAsked: (answer: FilesAnswer) => void;
}) {
    const whole = 'place' in what;
    /** The files that are not in a destination yet. */
    const awayFrom = (to: Destination): StoredFile[] =>
        whole ? [] : what.files.filter((file) => destinationOf(file.place) !== to);
    const offered = choices.filter(({ id }) =>
        whole ? destinationOf(what.place) !== id : awayFrom(id).length > 0,
    );
    const usable = offered.filter((choice) => choice.usable);
    const [to, setTo] = useState<Destination | null>(
        usable.length === 1 && usable[0] ? usable[0].id : null,
    );
    const [error, setError] = useState('');
    const [working, setWorking] = useState(false);
    const heading = useRef<HTMLHeadingElement>(null);
    useEffect(() => heading.current?.focus(), []);

    const files = whole ? [] : to ? awayFrom(to) : what.files;
    const number = whole ? what.files : files.length;
    /** 0 when no size is known. */
    const bytes = whole ? what.bytes : bytesOf(files);
    const there = whole ? 0 : what.files.length - files.length;

    const move = async (event: FormEvent) => {
        event.preventDefault();
        if (working || !to) return;
        setError('');
        setWorking(true);
        try {
            onAsked(await client.move(whole ? what : { files }, to));
        } catch (reason) {
            setWorking(false);
            setError(errorSentence(reason));
        }
    };

    return (
        <section aria-labelledby="fl-move-files" className="max-w-2xl text-sm fl-text-text">
            <h2
                id="fl-move-files"
                ref={heading}
                tabIndex={-1}
                className="m-0 scroll-mt-20 text-xl font-bold"
            >
                {sprintf(
                    /* translators: %s: number of files. */
                    _n('Move %s file', 'Move %s files', number, 'free-library'),
                    count(number),
                )}
            </h2>
            <p className="m-0 mt-2">
                {[whole && placeLabel(what.place), bytes > 0 && size(bytes)]
                    .filter(Boolean)
                    .join(', ')}
            </p>
            {there > 0 && (
                <p className="m-0 mt-1">
                    {sprintf(
                        /* translators: %s: number of files. */
                        _n(
                            '%s selected file is already there.',
                            '%s selected files are already there.',
                            there,
                            'free-library',
                        ),
                        count(there),
                    )}
                </p>
            )}
            <form className="mt-5" onSubmit={(event) => void move(event)}>
                <h3 id="fl-move-to" className="m-0 mb-2 text-base font-bold">
                    {__('Where to', 'free-library')}
                </h3>
                <ChoosePlace
                    legend={__('Where to', 'free-library')}
                    choices={offered}
                    chosen={to}
                    disabled={working}
                    onChange={setTo}
                />
                <ul className="m-0 mt-3 list-disc space-y-1.5 ps-5">
                    <li>
                        {__(
                            'The Library copies each file, compares the copy with the original and then uses the copy. Items, notes and reading places stay as they are.',
                            'free-library',
                        )}
                    </li>
                    <li>
                        {__(
                            'The originals stay where they are, under “Not used”, until somebody deletes them.',
                            'free-library',
                        )}
                    </li>
                    <li>
                        {__(
                            'This goes on in the background, also when you leave this page, and you can stop it.',
                            'free-library',
                        )}
                    </li>
                </ul>
                {files.length > 0 && (
                    <NamedFiles label={__('Files to move', 'free-library')} files={files} />
                )}
                {error && (
                    <p role="alert" className="m-0 mt-4 fl-text-danger">
                        {error}
                    </p>
                )}
                <div className="mt-6 flex flex-wrap gap-3">
                    <button type="submit" className={primaryButtonClass} disabled={working || !to}>
                        {sprintf(
                            /* translators: %s: number of files. */
                            _n('Move %s file', 'Move %s files', number, 'free-library'),
                            count(number),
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
            </form>
        </section>
    );
}
