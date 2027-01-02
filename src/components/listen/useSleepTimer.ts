import { useCallback, useEffect, useRef, useState } from '@wordpress/element';

/** Minutes, or the end of the chapter one is in. */
export type SleepChoice = 'off' | 'chapter' | 15 | 30 | 45 | 60;
export const SLEEP_MINUTES = [15, 30, 45, 60] as const;

interface Options {
    playing: boolean;
    /** Also true while the next file of the recording loads, which is where a chapter often ends. */
    wanted: boolean;
    /** The chapter one is in; -1 without chapters. */
    chapter: number;
    pause: () => void;
}

/** Stops the recording after a while. The time runs only while something plays. */
export function useSleepTimer({ playing, wanted, chapter, pause }: Options) {
    const [choice, setChoice] = useState<SleepChoice>('off');
    const [left, setLeft] = useState(0);
    const stopAfter = useRef(-1);

    const choose = useCallback(
        (next: SleepChoice) => {
            stopAfter.current = chapter;
            setLeft(typeof next === 'number' ? next * 60 : 0);
            setChoice(next);
        },
        [chapter],
    );

    useEffect(() => {
        if (typeof choice !== 'number' || !playing) return undefined;
        // By the clock: a page in the background is told of passing seconds late.
        let last = Date.now();
        const timer = setInterval(() => {
            const passed = (Date.now() - last) / 1000;
            last = Date.now();
            setLeft((value) => Math.max(0, value - passed));
        }, 1000);
        return () => clearInterval(timer);
    }, [choice, playing]);

    useEffect(() => {
        if (typeof choice !== 'number' || left > 0) return;
        setChoice('off');
        pause();
    }, [choice, left, pause]);

    useEffect(() => {
        if (choice !== 'chapter' || chapter === stopAfter.current) return;
        // Playing on into a later chapter ends it. A short one can be passed between two looks.
        const next = chapter > stopAfter.current && wanted;
        stopAfter.current = chapter;
        if (!next) return;
        setChoice('off');
        pause();
    }, [choice, chapter, wanted, pause]);

    /** A jump only moves the end, also one into the next chapter. */
    const jumped = useCallback((to: number) => {
        stopAfter.current = to;
    }, []);

    return { choice, left, choose, jumped };
}
