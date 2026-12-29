import { useRef, useState } from '@wordpress/element';
import type { KeyboardEvent as ReactKeyboardEvent } from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';

interface StarRatingProps {
    rating: number;
    onChange?: (rating: number) => void;
    readOnly?: boolean;
    /** What is rated; read out in place of the usual words. */
    label?: string;
    /** As high as the text around it. */
    small?: boolean;
}

const STAR_INDEXES = [1, 2, 3, 4, 5] as const;

const clampRating = (rating: number): number =>
    Number.isFinite(rating) ? Math.min(5, Math.max(0, rating)) : 0;

const ratingText = (rating: number): string =>
    sprintf(
        /* translators: %d: star rating value, from 0 to 5. */
        __('Rated %d of 5', 'free-library'),
        rating,
    );

const StarRating = ({
    rating,
    onChange,
    readOnly = false,
    label,
    small = false,
}: StarRatingProps) => {
    const [hoverRating, setHoverRating] = useState(0);
    const buttons = useRef<Array<HTMLButtonElement | null>>([]);
    const value = clampRating(rating);

    if (readOnly) {
        return (
            <span className="inline-flex items-center gap-2">
                <span
                    aria-hidden="true"
                    className={`inline-flex items-center ${small ? '' : 'space-x-1'}`}
                >
                    {STAR_INDEXES.map((index) => (
                        <span
                            key={index}
                            className={`${small ? 'text-sm leading-none' : 'text-2xl'} ${value >= index ? 'fl-text-warning fl-star' : 'fl-text-muted'}`}
                        >
                            {value >= index ? '★' : '☆'}
                        </span>
                    ))}
                </span>
                <span className="sr-only">{label ?? ratingText(value)}</span>
            </span>
        );
    }

    const selectRating = (next: number) => {
        const clamped = Math.min(5, Math.max(1, next));
        onChange?.(clamped);
        buttons.current[clamped - 1]?.focus();
    };

    const handleKeyDown = (event: ReactKeyboardEvent<HTMLDivElement>) => {
        let next: number | null = null;
        if (event.key === 'ArrowRight' || event.key === 'ArrowDown') {
            next = value >= 5 ? 1 : Math.max(1, Math.round(value) + 1);
        } else if (event.key === 'ArrowLeft' || event.key === 'ArrowUp') {
            next = value <= 1 ? 5 : Math.min(5, Math.round(value) - 1);
        } else if (event.key === 'Home') {
            next = 1;
        } else if (event.key === 'End') {
            next = 5;
        }
        if (next === null) return;
        event.preventDefault();
        selectRating(next);
    };

    const tabStop = Number.isInteger(value) && value >= 1 ? value : 1;

    return (
        <div
            role="radiogroup"
            aria-label={label ?? __('Rating', 'free-library')}
            tabIndex={-1}
            className="flex items-center space-x-1"
            onMouseLeave={() => setHoverRating(0)}
            onKeyDown={handleKeyDown}
        >
            {STAR_INDEXES.map((index) => {
                const isFilled = (hoverRating || value) >= index;

                return (
                    <button
                        key={index}
                        ref={(node) => {
                            buttons.current[index - 1] = node;
                        }}
                        type="button"
                        role="radio"
                        aria-checked={value === index}
                        tabIndex={index === tabStop ? 0 : -1}
                        onClick={() => onChange?.(index)}
                        onMouseEnter={() => setHoverRating(index)}
                        className={`cursor-pointer rounded text-2xl transition-colors focus-visible:ring-2 focus-visible:fl-ring-focus ${isFilled ? 'fl-text-warning fl-star' : 'fl-text-muted'}`}
                        aria-label={sprintf(
                            /* translators: %d: star rating index, from 1 to 5. */
                            _n('%d star', '%d stars', index, 'free-library'),
                            index,
                        )}
                    >
                        {isFilled ? '★' : '☆'}
                    </button>
                );
            })}
        </div>
    );
};

export default StarRating;
