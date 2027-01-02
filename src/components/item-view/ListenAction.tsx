import { __ } from '@wordpress/i18n';
import { useEffect, useState } from '@wordpress/element';
import { Headphones } from 'lucide-react';
import { Link } from 'react-router-dom';
import { withShareTokenFragment } from '../../hooks/useShareToken';
import type { ReadingProgress } from '../../services/readingRecords';
import { getReaderLocatorLocationLabel } from '../my-library/readingLocator';
import { lengthLabel } from '../listen/listeningTime';
import Icon from '../Icon';
import type { ActionRecording } from './itemActionFiles';
import { selectContinueTarget } from './itemReadPanel';
import { readItemPlace } from './useItemReaderState';

interface ListenActionProps {
    itemId: number;
    recording: ActionRecording;
    recordings: readonly ActionRecording[];
    /** 0 for a visitor: only the listening page itself knows the place in the browser. */
    userId: number;
    shareToken: string;
    /** Beside a way to read, which is then the first one. */
    beside: boolean;
}

/** Listen, or go on in the recording that somebody was last in. */
const ListenAction = ({
    itemId,
    recording,
    recordings,
    userId,
    shareToken,
    beside,
}: ListenActionProps) => {
    const [place, setPlace] = useState<ReadingProgress | null>(null);
    useEffect(() => {
        setPlace(null);
        if (userId <= 0 || itemId <= 0) return undefined;
        const request = new AbortController();
        // Without an answer it is "Listen", and the player still finds the place.
        readItemPlace(itemId, shareToken, request.signal)
            .then((value) => {
                if (!request.signal.aborted) setPlace(value);
            })
            .catch(() => undefined);
        return () => request.abort();
    }, [itemId, userId, shareToken]);

    const target = selectContinueTarget(place, recordings);
    return (
        <Link
            to={withShareTokenFragment(`/listen/${(target?.copy ?? recording).id}`, shareToken)}
            className={`inline-flex items-center justify-center px-4 py-2 border text-sm font-medium rounded-md shadow-sm w-full ${
                beside
                    ? 'fl-border-control-border fl-text-text fl-bg-surface hover:fl-bg-sunken'
                    : 'border-transparent fl-text-on-action fl-bg-action hover:fl-bg-action-hover'
            }`}
        >
            <Icon name={Headphones} className="mr-2 align-middle" />
            {target
                ? [
                      __('Continue listening', 'free-library'),
                      getReaderLocatorLocationLabel(target.progress.locator, 'audio'),
                  ].join(' · ')
                : [
                      __('Listen', 'free-library'),
                      ...(recording.seconds > 0 ? [lengthLabel(recording.seconds)] : []),
                  ].join(' · ')}
        </Link>
    );
};

export default ListenAction;
