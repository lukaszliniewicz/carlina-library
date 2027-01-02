import { useCallback, useEffect, useId, useMemo, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Undo2 } from 'lucide-react';
import { quietButtonClass } from '../ui/buttonStyles';
import SelectField from '../ui/SelectField';
import { ChapterList, chapterName } from './ChapterList';
import { chapterAt, stretchAt } from './chapters';
import { LISTENING_SPEEDS } from './listeningPreferences';
import { listeningPercent } from './listeningPlace';
import { clockTime, timeLeft } from './listeningTime';
import type { ListeningPayload } from './listeningPayload';
import { PlayerControls } from './PlayerControls';
import { PositionSlider } from './PositionSlider';
import { BACK_SECONDS, FORWARD_SECONDS, useMediaSession } from './useMediaSession';
import type { useListeningPlace } from './useListeningPlace';
import { useRecording } from './useRecording';
import { SLEEP_MINUTES, useSleepTimer, type SleepChoice } from './useSleepTimer';

/** Pressed later than this in a chapter, "previous" means its beginning. */
const CHAPTER_JUST_BEGUN = 4;
/** A jump over more seconds than this can be taken back, */
const FAR = 60;
/** until so much was heard from where it led. */
const SETTLED = 300;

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
    const { chapters, parts, item, cover } = payload;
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
        parts,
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
    const whole = useMemo(() => stretchAt([], -1, duration), [duration]);
    const sleep = useSleepTimer({
        playing: status === 'playing',
        wanted: playing,
        chapter,
        pause,
    });

    const { jumpTo: moveTo } = recording;
    const { jumped } = sleep;
    landed.current = jumped;
    const place = useRef({ seconds, chapter });
    place.current = { seconds, chapter };
    const [leap, setLeap] = useState<{ from: number; to: number } | null>(null);
    const canReturn = leap !== null && Math.abs(seconds - leap.to) < SETTLED;
    const returning = useRef(canReturn);
    returning.current = canReturn;
    const jumpTo = useCallback(
        (value: number) => {
            const from = place.current.seconds;
            // Looking for a place takes several jumps: the way back leads to where it began.
            setLeap((last) => {
                const origin = last && returning.current ? last.from : from;
                return Math.abs(value - origin) > FAR ? { from: origin, to: value } : null;
            });
            jumped(chapterAt(chapters, Math.max(0, value)));
            moveTo(value);
        },
        [chapters, jumped, moveTo],
    );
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
    // Where some names need two lines all have the room: the sliders must not move under a thumb.
    const nameHeight = useMemo(() => {
        const longest = Math.max(0, ...chapters.map((_, at) => chapterName(chapters, at).length));
        if (longest > 48) return 'min-h-[3.5rem]';
        return longest > 24 ? 'min-h-[3.5rem] @md:min-h-0' : '';
    }, [chapters]);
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
                    <div className={`mb-1 flex items-end justify-between gap-4 ${nameHeight}`}>
                        <p
                            dir="auto"
                            className="m-0 line-clamp-2 min-w-0 break-words text-lg font-bold fl-text-text"
                        >
                            {name}
                        </p>
                        {chapter >= 0 && (
                            <p className="m-0 shrink-0 text-sm leading-7 tabular-nums fl-text-muted">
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
                            ? parts.length > 0
                                ? __(
                                      'This part of the recording cannot be played here. You can go on with another chapter.',
                                      'free-library',
                                  )
                                : __(
                                      'This browser cannot play the file. You can download it from its page.',
                                      'free-library',
                                  )
                            : __(
                                  'The recording stopped loading. Check your connection and press play again.',
                                  'free-library',
                              )}
                    </p>
                )}
                <div className="mt-5">
                    {hasChapters && (
                        <PositionSlider
                            stretch={whole}
                            seconds={seconds}
                            label={__('Place in the whole recording', 'free-library')}
                            name={(at) =>
                                chapterName(chapters, Math.max(0, chapterAt(chapters, at)))
                            }
                            onJump={jumpTo}
                        />
                    )}
                    {/* As high as the button, so that nothing moves when it comes and goes. */}
                    <div className="flex min-h-[44px] flex-wrap items-center justify-between gap-x-4 text-sm tabular-nums fl-text-muted">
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
                        {leap && canReturn && (
                            <button
                                type="button"
                                onClick={() => {
                                    jumpTo(leap.from);
                                    setLeap(null);
                                }}
                                className={`${quietButtonClass} -me-3`}
                            >
                                <Undo2 aria-hidden="true" size={18} />
                                {sprintf(
                                    /* translators: %s: a time in the recording, such as 1:04:05. */
                                    __('Back to %s', 'free-library'),
                                    clockTime(leap.from),
                                )}
                            </button>
                        )}
                    </div>
                </div>
                <div className="mt-3 grid grid-cols-[6rem_minmax(0,1fr)] gap-3 @sm:grid-cols-2 @sm:gap-4">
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
