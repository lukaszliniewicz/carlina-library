/** Where new files are stored, and the way to move those that are there already (ADR-0200). */
import { useEffect, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useNavigate } from 'react-router-dom';
import { quietButtonClass } from '../../ui/buttonStyles';
import { size } from '../sources/sourceWords';
import type { FilesSummary, ToMove } from './filesClient';
import { filesNumber, placeLabel } from './fileWords';
import { PlacesForFiles } from './PlacesForFiles';
import {
    type Destination,
    destinationOf,
    type StorageAnswer,
    type StorageClient,
} from './storageClient';

/** Said instead while the chosen place cannot be used. */
export const fallbackSentence = (chosen: Exclude<Destination, 'server'>): string =>
    ({
        google_drive: __(
            'New files should go to Google Drive, which cannot be used at the moment. They are stored on this server instead.',
            'free-library',
        ),
        bucket: __(
            'New files should go to the S3 bucket, which cannot be used at the moment. They are stored on this server instead.',
            'free-library',
        ),
        nextcloud: __(
            'New files should go to the Nextcloud, which cannot be used at the moment. They are stored on this server instead.',
            'free-library',
        ),
    })[chosen];

/** The files of each place that could be stored somewhere else. */
function StoredFiles({
    storage,
    places,
    working,
    onMove,
}: {
    storage: StorageAnswer;
    places: FilesSummary['places'];
    working: boolean;
    onMove: (what: ToMove, choices: StorageAnswer['choices']) => void;
}) {
    const movable = places.filter(
        ({ place, movable: sum }) =>
            sum.files > 0 &&
            storage.choices.some(({ id, usable }) => usable && id !== destinationOf(place)),
    );
    if (!movable.length) return null;
    return (
        <div className="max-w-2xl">
            <h3 className="m-0 mt-10 text-base font-bold">
                {__('Files that are already stored', 'free-library')}
            </h3>
            <p className="m-0 mt-2">
                {__(
                    'They stay where they are until you move them. To move only some, choose them in the list under “Used”.',
                    'free-library',
                )}
            </p>
            <ul className="m-0 mt-3 list-none p-0">
                {movable.map(({ place, movable: { files, bytes } }) => (
                    <li
                        key={place}
                        className="m-0 flex flex-wrap items-center justify-between gap-x-6 gap-y-1 border-t py-2 fl-border-border"
                    >
                        <span>
                            {placeLabel(place)}
                            <span className="fl-text-muted">
                                {`: ${filesNumber(files)}${bytes > 0 ? `, ${size(bytes)}` : ''}`}
                            </span>
                        </span>
                        <button
                            type="button"
                            className={quietButtonClass}
                            disabled={working}
                            onClick={() => onMove({ place, files, bytes }, storage.choices)}
                        >
                            {__('Move…', 'free-library')}
                            <span className="sr-only"> {placeLabel(place)}</span>
                        </button>
                    </li>
                ))}
            </ul>
        </div>
    );
}

export function WhereFilesGo({
    client,
    places,
    filesIn,
    onMove,
    onClose,
}: {
    client: StorageClient;
    /** What is stored in each place, as far as it is known. */
    places: FilesSummary['places'];
    /** Address of the list of files in a place. */
    filesIn: (place: 'bucket' | 'nextcloud') => string;
    onMove: (what: ToMove, choices: StorageAnswer['choices']) => void;
    onClose: () => void;
}) {
    const navigate = useNavigate();
    const heading = useRef<HTMLHeadingElement>(null);
    useEffect(() => heading.current?.focus(), []);
    return (
        <section aria-labelledby="fl-where-files-go" className="text-sm fl-text-text">
            <button type="button" className={`${quietButtonClass} -ms-3`} onClick={onClose}>
                {__('Back to the files', 'free-library')}
            </button>
            <h2
                id="fl-where-files-go"
                ref={heading}
                tabIndex={-1}
                className="m-0 mt-2 mb-5 scroll-mt-20 text-xl font-bold"
            >
                {__('Where new files are stored', 'free-library')}
            </h2>
            <PlacesForFiles
                heading="h3"
                client={client}
                filesIn={filesIn}
                onConnectDrive={() => navigate('?tab=settings&section=google')}
            >
                {(storage, working) => (
                    <StoredFiles
                        storage={storage}
                        places={places}
                        working={working}
                        onMove={onMove}
                    />
                )}
            </PlacesForFiles>
        </section>
    );
}
