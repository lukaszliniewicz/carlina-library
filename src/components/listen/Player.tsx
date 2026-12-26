import { useCallback, useEffect, useId, useMemo, useRef } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import SelectField from '../ui/SelectField';
import { ChapterList, chapterName } from './ChapterList';
import { chapterAt, stretchAt } from './chapters';
import { LISTENING_SPEEDS } from './listeningPreferences';
import { listeningPercent } from './listeningPlace';
import { timeLeft } from './listeningTime';
import type { ListeningPayload } from './listeningPayload';
import { PlayerControls } from './PlayerControls';
import { PositionSlider } from './PositionSlider';
import { BACK_SECONDS, FORWARD_SECONDS, useMediaSession } from './useMediaSession';
import type { useListeningPlace } from './useListeningPlace';
import { useRecording } from './useRecording';
import { SLEEP_MINUTES, useSleepTimer, type SleepChoice } from './useSleepTimer';

/** Pressed later than this in a chapter, "previous" means its beginning. */
const CHAPTER_JUST_BEGUN = 4;

const select =
    'h-11 w-full rounded-md border fl-border-control-border fl-bg-surface ps-3 text-sm fl-text-text';

const fieldLabel = 'mb-1 block text-sm font-semibold fl-text-text';

const readSleepChoice = (value: string): SleepChoice =>
    value === 'chapter'
        ? 'chapter'
        : (SLEEP_MINUTES.find((each) => String(each) === value) ?? 'off');

/** Keys belong to what has the focus; a page that only plays takes the free ones. */
const takesKeys = (event: KeyboardEvent): boolean => {
    const target = event.composedPath()[0];
    if (!(target instanceof HTMLElement)) return false;
    if (target.isContentEditable || /^(?:TEXTAREA|SELECT)$/.test(target.tagName)) return true;
    if (target instanceof HTMLInputElement) return target.type !== 'range';
    return event.key === ' ' && target.closest('button, a[href], summary') !== null;
};

interface PlayerProps {
    payload: ListeningPayload;
    byline: string;
    start: number;
    renew: () => Promise<string>;
    place: Pick<ReturnType<typeof useListeningPlace>, 'keep' | 'elsewhere'>;
}

export function Player({ payload, byline, start, renew, place: saved }: PlayerProps) {
    const { chapters, item, cover } = payload;
    const fieldId = useId();
    const { elsewhere: ask } = saved;
    const landed = useRef<(chapter: number) => void>(() => undefined);
    const elsewhere = useCallback(async () => {
        const at = await ask();
        if (at !== null) landed.current(chapterAt(chapters, at));
        return at;
    }, [ask, chapters]);
    const recording = useRecording({
        address: payload.asset_url,
        renew,
        start,
        knownDuration: payload.duration,
        onPlace: saved.keep,
        elsewhere,
    });
    const { element, seconds, duration, status, trouble, speed, play, pause } = recording;
    const playing = status !== 'paused';
    const chapter = chapterAt(chapters, seconds);
    const hasChapters = chapters.length > 1;
    const stretch = useMemo(
        () => stretchAt(hasChapters ? chapters : [], chapter, duration),
        [hasChapters, chapters, chapter, duration],
    );
    const sleep = useSleepTimer({ playing: status === 'playing', chapter, pause });

    const { jumpTo: moveTo } = recording;
    const { jumped } = sleep;
    landed.current = jumped;
    const jumpTo = useCallback(
        (value: number) => {
            jumped(chapterAt(chapters, Math.max(0, value)));
            moveTo(value);
        },
        [chapters, jumped, moveTo],
    );

    const place = useRef({ seconds, chapter });
    place.current = { seconds, chapter };
    const step = useCallback((by: number) => jumpTo(place.current.seconds + by), [jumpTo]);
    const toChapter = useCallback(
        (index: number) => {
            const target = chapters[index];
            if (target) jumpTo(target.start);
        },
        [chapters, jumpTo],
    );
    const selectChapter = useCallback(
        (index: number) => {
            toChapter(index);
            play();
        },
        [toChapter, play],
    );
    const previous = useCallback(() => {
        const { seconds: at, chapter: index } = place.current;
        const begun = chapters[index]?.start ?? 0;
        if (index <= 0 || at - begun > CHAPTER_JUST_BEGUN) jumpTo(begun);
        else toChapter(index - 1);
    }, [chapters, jumpTo, toChapter]);
    const next = useCallback(() => toChapter(place.current.chapter + 1), [toChapter]);
    const hasNext = chapter + 1 < chapters.length;

    const name = hasChapters && chapter >= 0 ? chapterName(chapters, chapter) : '';
    useMediaSession({
        title: name || item.title,
        artist: byline,
        album: name ? item.title : '',
        cover: cover?.url ?? '',
        playing,
        seconds,
        duration,
        speed,
        actions: {
            play,
            pause,
            jumpTo,
            previous: hasChapters ? previous : null,
            next: hasChapters && hasNext ? next : null,
        },
    });

    useEffect(() => {
        const press = (event: KeyboardEvent) => {
            if (event.defaultPrevented || event.altKey || event.ctrlKey || event.metaKey) return;
            if (event.shiftKey || takesKeys(event)) return;
            if (event.key === ' ') {
                if (playing) pause();
                else play();
            } else if (event.key === 'ArrowLeft') step(-BACK_SECONDS);
            else if (event.key === 'ArrowRight') step(FORWARD_SECONDS);
            else return;
            event.preventDefault();
        };
        document.addEventListener('keydown', press);
        return () => document.removeEventListener('keydown', press);
    }, [playing, play, pause, step]);

    return (
        <>
            <section
                aria-label={__('Player', 'free-library')}
                className="@container rounded-xl border fl-border-border fl-bg-surface p-4 sm:p-6"
            >
                {/* The words of a recording are not at hand; the book itself is offered beside it. */}
                <audio ref={element} {...recording.elementProps} />
                {hasChapters && (
                    <div className="mb-1 flex items-baseline justify-between gap-4">
                        <p
                            dir="auto"
                            className="m-0 min-w-0 break-words text-lg font-bold fl-text-text"
                        >
                            {name}
                        </p>
                        {chapter >= 0 && (
                            <p className="m-0 shrink-0 text-sm tabular-nums fl-text-muted">
                                {sprintf(
                                    /* translators: 1: number of the chapter, 2: number of all chapters. */
                                    __('%1$d of %2$d', 'free-library'),
                                    chapter + 1,
                                    chapters.length,
                                )}
                            </p>
                        )}
                    </div>
                )}
                <PositionSlider
                    stretch={stretch}
                    seconds={seconds}
                    label={
                        hasChapters
                            ? __('Place in the chapter', 'free-library')
                            : __('Place in the recording', 'free-library')
                    }
                    onJump={jumpTo}
                />
                <div className="mt-3">
                    <PlayerControls
                        status={status}
                        hasChapters={hasChapters}
                        hasNext={hasNext}
                        onPlay={play}
                        onPause={pause}
                        onBack={() => step(-BACK_SECONDS)}
                        onForward={() => step(FORWARD_SECONDS)}
                        onPrevious={previous}
                        onNext={next}
                    />
                </div>
                {trouble && (
                    <p role="alert" className="m-0 mt-4 text-center fl-text-danger">
                        {trouble === 'unplayable'
                            ? __(
                                  'This browser cannot play the file. You can download it from its page.',
                                  'free-library',
                              )
                            : __(
                                  'The recording stopped loading. Check your connection and press play again.',
                                  'free-library',
                              )}
                    </p>
                )}
                <div className="mt-6 grid grid-cols-[6rem_minmax(0,1fr)] gap-3 @sm:grid-cols-2 @sm:gap-4">
                    <div>
                        <label htmlFor={`${fieldId}-speed`} className={fieldLabel}>
                            {__('Speed', 'free-library')}
                        </label>
                        <SelectField
                            id={`${fieldId}-speed`}
                            className={select}
                            value={speed}
                            onChange={(event) => recording.setSpeed(Number(event.target.value))}
                        >
                            {LISTENING_SPEEDS.map((value) => (
                                <option key={value} value={value}>
                                    {`${value.toLocaleString(document.documentElement.lang || undefined)}×`}
                                </option>
                            ))}
                        </SelectField>
                    </div>
                    <div>
                        <label htmlFor={`${fieldId}-stop`} className={fieldLabel}>
                            {__('Sleep timer', 'free-library')}
                        </label>
                        <SelectField
                            id={`${fieldId}-stop`}
                            className={select}
                            value={sleep.choice}
                            onChange={(event) => sleep.choose(readSleepChoice(event.target.value))}
                        >
                            <option value="off">{__('Off', 'free-library')}</option>
                            {SLEEP_MINUTES.map((minutes) => (
                                <option key={minutes} value={minutes}>
                                    {sprintf(
                                        /* translators: %d: number of minutes. */
                                        _n('%d minute', '%d minutes', minutes, 'free-library'),
                                        minutes,
                                    )}
                                </option>
                            ))}
                            {hasChapters && (
                                <option value="chapter">
                                    {__('End of this chapter', 'free-library')}
                                </option>
                            )}
                        </SelectField>
                    </div>
                </div>
                <p className="m-0 mt-4 flex flex-wrap justify-between gap-x-4 text-sm tabular-nums fl-text-muted">
                    <span>
                        {duration > 0 &&
                            `${Math.round(listeningPercent(seconds, duration))}% · ${timeLeft(duration - seconds)}`}
                    </span>
                    {typeof sleep.choice === 'number' && (
                        <span>
                            {sprintf(
                                /* translators: %d: number of minutes until the recording stops by itself. */
                                __('Stops in %d min', 'free-library'),
                                Math.max(1, Math.ceil(sleep.left / 60)),
                            )}
                        </span>
                    )}
                </p>
            </section>
            {hasChapters && (
                <section aria-labelledby="fl-listen-chapters" className="mt-8">
                    <h2 id="fl-listen-chapters" className="m-0 mb-2 text-xl font-bold fl-text-text">
                        {__('Chapters', 'free-library')}
                    </h2>
                    <ChapterList chapters={chapters} current={chapter} onSelect={selectChapter} />
                </section>
            )}
        </>
    );
}
