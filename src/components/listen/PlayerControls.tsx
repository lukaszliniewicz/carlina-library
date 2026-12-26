import { __, sprintf } from '@wordpress/i18n';
import type { LucideIcon } from 'lucide-react';
import {
    LoaderCircle,
    Pause,
    Play,
    RotateCcw,
    RotateCw,
    SkipBack,
    SkipForward,
} from 'lucide-react';
import type { RecordingStatus } from './useRecording';
import { BACK_SECONDS, FORWARD_SECONDS } from './useMediaSession';

interface PlayerControlsProps {
    status: RecordingStatus;
    hasChapters: boolean;
    hasNext: boolean;
    onPlay: () => void;
    onPause: () => void;
    onBack: () => void;
    onForward: () => void;
    onPrevious: () => void;
    onNext: () => void;
}

const round =
    'relative inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-full fl-text-text hover:fl-bg-sunken disabled:cursor-not-allowed disabled:opacity-40 @sm:h-12 @sm:w-12';

function Step({
    icon: Icon,
    seconds,
    label,
    onClick,
}: {
    icon: LucideIcon;
    seconds: number;
    label: string;
    onClick: () => void;
}) {
    return (
        <button type="button" onClick={onClick} aria-label={label} title={label} className={round}>
            <Icon aria-hidden="true" size={36} strokeWidth={1.5} />
            <span
                aria-hidden="true"
                className="absolute inset-0 flex items-center justify-center pt-0.5 text-[0.6875rem] font-bold leading-none"
            >
                {seconds}
            </span>
        </button>
    );
}

/** Time runs from left to right in every language, so the row is never mirrored. */
export function PlayerControls({
    status,
    hasChapters,
    hasNext,
    onPlay,
    onPause,
    onBack,
    onForward,
    onPrevious,
    onNext,
}: PlayerControlsProps) {
    const paused = status === 'paused';
    const previousLabel = __('Previous chapter', 'free-library');
    const nextLabel = __('Next chapter', 'free-library');
    return (
        <div
            dir="ltr"
            className="flex items-center justify-between gap-0.5 @sm:justify-center @sm:gap-4"
        >
            {hasChapters && (
                <button
                    type="button"
                    onClick={onPrevious}
                    aria-label={previousLabel}
                    title={previousLabel}
                    className={round}
                >
                    <SkipBack aria-hidden="true" size={24} />
                </button>
            )}
            <Step
                icon={RotateCcw}
                seconds={BACK_SECONDS}
                label={sprintf(
                    /* translators: %d: number of seconds. */
                    __('Back %d seconds', 'free-library'),
                    BACK_SECONDS,
                )}
                onClick={onBack}
            />
            <button
                type="button"
                onClick={paused ? onPlay : onPause}
                aria-label={paused ? __('Play', 'free-library') : __('Pause', 'free-library')}
                aria-busy={status === 'loading'}
                className="inline-flex h-16 w-16 shrink-0 items-center justify-center rounded-full fl-bg-action fl-text-on-action hover:fl-bg-action-hover @sm:h-[72px] @sm:w-[72px]"
            >
                {status === 'loading' ? (
                    <LoaderCircle
                        aria-hidden="true"
                        size={32}
                        className="animate-spin motion-reduce:animate-none"
                    />
                ) : paused ? (
                    // The triangle looks off centre when it is centred by its box.
                    <Play aria-hidden="true" size={32} className="ms-1 fill-current" />
                ) : (
                    <Pause aria-hidden="true" size={32} className="fill-current" />
                )}
            </button>
            <Step
                icon={RotateCw}
                seconds={FORWARD_SECONDS}
                label={sprintf(
                    /* translators: %d: number of seconds. */
                    __('Forward %d seconds', 'free-library'),
                    FORWARD_SECONDS,
                )}
                onClick={onForward}
            />
            {hasChapters && (
                <button
                    type="button"
                    onClick={onNext}
                    disabled={!hasNext}
                    aria-label={nextLabel}
                    title={nextLabel}
                    className={round}
                >
                    <SkipForward aria-hidden="true" size={24} />
                </button>
            )}
        </div>
    );
}
