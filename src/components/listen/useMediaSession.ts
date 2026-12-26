import { useEffect, useRef } from '@wordpress/element';

export const BACK_SECONDS = 15;
export const FORWARD_SECONDS = 30;

interface Options {
    title: string;
    artist: string;
    album: string;
    cover: string;
    playing: boolean;
    seconds: number;
    duration: number;
    speed: number;
    actions: {
        play: () => void;
        pause: () => void;
        jumpTo: (seconds: number) => void;
        /** Null where there is no chapter to go to. */
        previous: (() => void) | null;
        next: (() => void) | null;
    };
}

const session = (): MediaSession | null =>
    typeof navigator !== 'undefined' && 'mediaSession' in navigator ? navigator.mediaSession : null;

/** The controls of the lock screen, the headphones and the car. */
export function useMediaSession({
    title,
    artist,
    album,
    cover,
    playing,
    seconds,
    duration,
    speed,
    actions,
}: Options): void {
    const latest = useRef({ actions, seconds });
    latest.current = { actions, seconds };
    const hasPrevious = actions.previous !== null;
    const hasNext = actions.next !== null;

    useEffect(() => {
        const media = session();
        if (!media || typeof MediaMetadata === 'undefined') return undefined;
        media.metadata = new MediaMetadata({
            title,
            artist,
            album,
            artwork: cover ? [{ src: new URL(cover, window.location.href).href }] : [],
        });
        return () => {
            media.metadata = null;
        };
    }, [title, artist, album, cover]);

    useEffect(() => {
        const media = session();
        if (!media) return undefined;
        const by = (step: number) => () =>
            latest.current.actions.jumpTo(latest.current.seconds + step);
        const handlers: [MediaSessionAction, MediaSessionActionHandler | null][] = [
            ['play', () => latest.current.actions.play()],
            ['pause', () => latest.current.actions.pause()],
            ['seekbackward', by(-BACK_SECONDS)],
            ['seekforward', by(FORWARD_SECONDS)],
            [
                'seekto',
                ({ seekTime }) => {
                    if (typeof seekTime === 'number') latest.current.actions.jumpTo(seekTime);
                },
            ],
            ['previoustrack', hasPrevious ? () => latest.current.actions.previous?.() : null],
            ['nexttrack', hasNext ? () => latest.current.actions.next?.() : null],
        ];
        const set = (action: MediaSessionAction, handler: MediaSessionActionHandler | null) => {
            try {
                media.setActionHandler(action, handler);
            } catch {
                /* An action that this browser does not know. */
            }
        };
        handlers.forEach(([action, handler]) => set(action, handler));
        return () => handlers.forEach(([action]) => set(action, null));
    }, [hasPrevious, hasNext]);

    // The system counts on by itself from what it was last told: a jump, a pause or
    // another speed is news, every passing second is not.
    const told = useRef({ at: 0, seconds: 0, duration: 0, speed: 0, playing: false });
    useEffect(() => {
        const media = session();
        if (!media) return;
        media.playbackState = playing ? 'playing' : 'paused';
    }, [playing]);
    useEffect(() => {
        const media = session();
        if (!media || typeof media.setPositionState !== 'function' || !(duration > 0)) return;
        const last = told.current;
        const expected = last.seconds + (playing ? ((Date.now() - last.at) / 1000) * speed : 0);
        if (
            last.duration === duration &&
            last.speed === speed &&
            last.playing === playing &&
            Math.abs(expected - seconds) < 2
        )
            return;
        told.current = { at: Date.now(), seconds, duration, speed, playing };
        try {
            media.setPositionState({
                duration,
                playbackRate: speed,
                position: Math.min(Math.max(0, seconds), duration),
            });
        } catch {
            /* A position the browser refuses is one it does not show. */
        }
    }, [seconds, duration, speed, playing]);
}
