import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import type { AudioHTMLAttributes } from 'react';
import { readListeningSpeed, rememberListeningSpeed } from './listeningPreferences';
import type { Keeping } from './useListeningPlace';

/** How far the place may move, in seconds of the recording, before it is kept again. */
const KEEP_EVERY = 15;
/** Standing still for longer, in milliseconds, another device may have gone on. */
const STOOD_STILL = 60_000;
/** A second failure within this many seconds of the first is no expired address. */
const SAME_SPOT = 1;
const DECODE = 3;
const NOT_SUPPORTED = 4;

export type RecordingStatus = 'paused' | 'loading' | 'playing';
export type RecordingTrouble = '' | 'connection' | 'unplayable';

interface Options {
    address: string;
    /** Asks the server for a new address of the same file: signed ones run out while one listens. */
    renew: () => Promise<string>;
    start: number;
    /** What the file says of its own length; the browser's figure wins once it has one. */
    knownDuration: number | null;
    /** Keeps the place; false when it did not, because the saved one is not known. */
    onPlace: (seconds: number, duration: number, why: Keeping) => boolean;
    /** Where the person has gone on since on another device, or null. */
    elsewhere: () => Promise<number | null>;
}

const known = (value: number | null | undefined): number =>
    typeof value === 'number' && Number.isFinite(value) && value > 0 ? value : 0;

/** One audio element: play, jump, speed, and going on where an address ran out. */
export function useRecording({
    address,
    renew,
    start,
    knownDuration,
    onPlace,
    elsewhere,
}: Options) {
    const element = useRef<HTMLAudioElement | null>(null);
    const [source, setSource] = useState(address);
    const [seconds, setSeconds] = useState(start);
    const [duration, setDuration] = useState(known(knownDuration));
    const [status, setStatus] = useState<RecordingStatus>('paused');
    const [trouble, setTrouble] = useState<RecordingTrouble>('');
    const [speed, setSpeedState] = useState(readListeningSpeed);

    const now = useRef({ seconds: start, duration: known(knownDuration), kept: start });
    // Where to go, and whether to play, once the element knows its file again.
    const goTo = useRef<number | null>(start > 0 ? start : null);
    const wantsPlay = useRef(false);
    const failedAt = useRef<number | null>(null);
    const renewing = useRef(false);
    const mounted = useRef(true);
    const place = useRef({ keep: onPlace, elsewhere });
    place.current = { keep: onPlace, elsewhere };
    const stillSince = useRef(Date.now());

    const moveTo = useCallback((value: number) => {
        now.current.seconds = value;
        setSeconds(value);
    }, []);

    const seek = useCallback(
        (value: number) => {
            const audio = element.current;
            // Before the file is known the browser cannot jump; it does so when it is.
            if (audio?.readyState && !audio.error) audio.currentTime = value;
            else goTo.current = value;
            moveTo(value);
        },
        [moveTo],
    );

    const catchUp = useCallback(async () => {
        const at = await place.current.elsewhere();
        if (at === null || !mounted.current) return;
        now.current.kept = at;
        seek(at);
    }, [seek]);

    const keep = useCallback(
        (why: Keeping = 'played') => {
            const { seconds: at, duration: length } = now.current;
            now.current.kept = at;
            // The saved place could not be read before: ask again rather than write over it.
            if (!place.current.keep(at, length, why) && why === 'played') void catchUp();
        },
        [catchUp],
    );

    useEffect(() => {
        mounted.current = true;
        const leave = () => {
            if (Math.abs(now.current.seconds - now.current.kept) >= 1) keep('leaving');
        };
        const show = () => {
            if (document.visibilityState === 'visible' && !wantsPlay.current) void catchUp();
        };
        window.addEventListener('pagehide', leave);
        document.addEventListener('visibilitychange', show);
        return () => {
            mounted.current = false;
            window.removeEventListener('pagehide', leave);
            document.removeEventListener('visibilitychange', show);
            leave();
        };
    }, [keep, catchUp]);

    const begin = useCallback(async () => {
        const audio = element.current;
        if (!audio) return;
        wantsPlay.current = true;
        setStatus('loading');
        try {
            await audio.play();
        } catch (error: unknown) {
            // A new address interrupts play() and starts it again itself; a file that fails
            // is reported by the element. Only a refusal by the browser ends the wish.
            if (error instanceof DOMException && error.name === 'NotAllowedError') {
                wantsPlay.current = false;
                if (mounted.current) setStatus('paused');
            }
        }
    }, []);

    const recover = useCallback(async () => {
        const audio = element.current;
        if (!audio || renewing.current) return;
        const at = goTo.current ?? now.current.seconds;
        const code = audio.error?.code;
        const stop = (reason: RecordingTrouble) => {
            wantsPlay.current = false;
            setStatus('paused');
            setTrouble(reason);
        };
        if (failedAt.current !== null && Math.abs(at - failedAt.current) <= SAME_SPOT) {
            stop(code === DECODE || code === NOT_SUPPORTED ? 'unplayable' : 'connection');
            return;
        }
        failedAt.current = at;
        renewing.current = true;
        if (wantsPlay.current) setStatus('loading');
        try {
            const next = await renew();
            if (!mounted.current) return;
            // A jump made meanwhile counts.
            goTo.current ??= at;
            setSource(next);
            // The same address again is no change to the element, so it is told to load.
            if (next === audio.getAttribute('src')) audio.load();
        } catch {
            if (mounted.current) stop('connection');
        } finally {
            renewing.current = false;
        }
    }, [renew]);

    const play = useCallback(() => {
        if (!wantsPlay.current && Date.now() - stillSince.current > STOOD_STILL) void catchUp();
        if (trouble || element.current?.error) {
            failedAt.current = null;
            wantsPlay.current = true;
            setTrouble('');
            setStatus('loading');
            void recover();
            return;
        }
        // From the top again after the end.
        if (now.current.duration && now.current.seconds >= now.current.duration - 0.5) {
            moveTo(0);
            if (element.current?.readyState) element.current.currentTime = 0;
            else goTo.current = 0;
        }
        void begin();
    }, [trouble, recover, begin, moveTo, catchUp]);

    const pause = useCallback(() => {
        wantsPlay.current = false;
        stillSince.current = Date.now();
        element.current?.pause();
        setStatus('paused');
    }, []);

    const jumpTo = useCallback(
        (value: number) => {
            const end = now.current.duration;
            stillSince.current = Date.now();
            seek(Math.max(0, end ? Math.min(value, end) : value));
            keep('moved');
        },
        [keep, seek],
    );

    const setSpeed = useCallback((value: number) => {
        rememberListeningSpeed(value);
        setSpeedState(value);
        const audio = element.current;
        if (audio) {
            audio.defaultPlaybackRate = value;
            audio.playbackRate = value;
        }
    }, []);

    const readDuration = () => {
        const length = known(element.current?.duration);
        if (!length) return;
        now.current.duration = length;
        setDuration(length);
    };

    const elementProps: AudioHTMLAttributes<HTMLAudioElement> = {
        src: source,
        preload: 'metadata',
        onLoadedMetadata: () => {
            const audio = element.current;
            if (!audio) return;
            readDuration();
            audio.defaultPlaybackRate = speed;
            audio.playbackRate = speed;
            if (goTo.current !== null) {
                audio.currentTime = goTo.current;
                goTo.current = null;
            }
            if (wantsPlay.current) void begin();
        },
        onDurationChange: readDuration,
        onTimeUpdate: () => {
            const audio = element.current;
            if (!audio || goTo.current !== null || audio.error) return;
            moveTo(audio.currentTime);
            if (failedAt.current !== null && Math.abs(audio.currentTime - failedAt.current) > 10)
                failedAt.current = null;
            if (wantsPlay.current && Math.abs(audio.currentTime - now.current.kept) >= KEEP_EVERY)
                keep();
        },
        onPlaying: () => {
            wantsPlay.current = true;
            setTrouble('');
            setStatus('playing');
        },
        onWaiting: () => {
            if (wantsPlay.current) setStatus('loading');
        },
        onPause: () => {
            // Also the headphones' and the lock screen's pause. A new address pauses too,
            // while the wish to play stands.
            if (renewing.current || goTo.current !== null) return;
            wantsPlay.current = false;
            stillSince.current = Date.now();
            setStatus('paused');
            keep();
        },
        onEnded: () => {
            wantsPlay.current = false;
            if (now.current.duration) moveTo(now.current.duration);
            setStatus('paused');
            keep();
        },
        onError: () => void recover(),
    };

    return {
        element,
        elementProps,
        seconds,
        duration,
        status,
        trouble,
        speed,
        play,
        pause,
        jumpTo,
        setSpeed,
    };
}
