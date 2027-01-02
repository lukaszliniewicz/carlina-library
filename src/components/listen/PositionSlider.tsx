import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import type { CSSProperties } from 'react';
import type { Stretch } from './chapters';
import { clockTime, spokenTime } from './listeningTime';

interface PositionSliderProps {
    /** What the slider covers: a chapter, or the whole recording. */
    stretch: Stretch;
    seconds: number;
    label: string;
    /** What lies at a moment of the recording, said while somebody looks for a place. */
    name?: (seconds: number) => string;
    onJump: (seconds: number) => void;
}

/** Where one is. While it is dragged only the times move; the recording jumps on release. */
export function PositionSlider({ stretch, seconds, label, name, onJump }: PositionSliderProps) {
    // What is dragged keeps its chapter, though the recording may play on into the next.
    const [held, setHeld] = useState<{ value: number; stretch: Stretch } | null>(null);
    const input = useRef<HTMLInputElement | null>(null);
    const jump = useRef(onJump);
    jump.current = onJump;
    const { start, end } = held?.stretch ?? stretch;
    const length = Math.max(0, end - start);
    const at = held?.value ?? Math.min(length, Math.max(0, seconds - start));
    const filled: CSSProperties & Record<'--fl-slider-at', string> = {
        '--fl-slider-at': `${length > 0 ? Math.min(100, (at / length) * 100) : 0}%`,
    };

    const time = sprintf(
        /* translators: 1: time heard, such as "4 minutes 5 seconds", 2: length of the chapter or recording. */
        __('%1$s of %2$s', 'free-library'),
        spokenTime(at),
        spokenTime(length),
    );

    // React's onChange follows every pixel. The browser's own "change" comes once, when the
    // thumb is let go, for a mouse, a finger, a key and a screen reader alike.
    useEffect(() => {
        const slider = input.current;
        if (!slider) return undefined;
        const release = () => {
            setHeld(null);
            jump.current(start + Number(slider.value));
        };
        slider.addEventListener('change', release);
        return () => slider.removeEventListener('change', release);
    }, [start]);

    return (
        <div dir="ltr">
            {/* Above the track, where a finger does not cover them. */}
            <div
                aria-hidden="true"
                className="flex h-6 items-end justify-between gap-3 text-sm tabular-nums fl-text-muted"
            >
                <span className={held ? 'text-base font-bold fl-text-text' : ''}>
                    {clockTime(at)}
                </span>
                {held && name && (
                    <span dir="auto" className="min-w-0 truncate fl-text-text">
                        {name(start + at)}
                    </span>
                )}
                <span>{length > 0 ? `−${clockTime(length - at)}` : ''}</span>
            </div>
            <input
                ref={input}
                type="range"
                min={0}
                max={Math.max(1, Math.floor(length))}
                step={1}
                value={Math.floor(at)}
                disabled={length <= 0}
                aria-label={label}
                aria-valuetext={held && name ? `${time}, ${name(start + at)}` : time}
                onChange={(event) =>
                    setHeld({
                        value: Number(event.target.value),
                        stretch: held?.stretch ?? stretch,
                    })
                }
                style={filled}
                className="fl-slider"
            />
        </div>
    );
}
