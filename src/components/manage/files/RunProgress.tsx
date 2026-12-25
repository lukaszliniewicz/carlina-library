import type { Ref } from 'react';
import { __ } from '@wordpress/i18n';
import { quietButtonClass } from '../../ui/buttonStyles';
import type { Kept } from './filesClient';
import { keptSentences } from './fileWords';

/** How far the deleting or moving of files is, and what it left. */
export function RunProgress({
    holder,
    sentence,
    kept,
    onStop,
    stopping = false,
}: {
    /** Where the keyboard goes on after the question. */
    holder: Ref<HTMLDivElement>;
    sentence: string;
    kept: Kept;
    onStop?: (() => void) | undefined;
    /** Whether it has been asked to stop. The button keeps the keyboard meanwhile. */
    stopping?: boolean;
}) {
    return (
        <div ref={holder} tabIndex={-1}>
            <div className="mt-4 flex flex-wrap items-center gap-x-4 gap-y-1">
                <p role="status" className="m-0 text-sm font-bold fl-text-text">
                    {sentence}
                </p>
                {onStop && (
                    <button
                        type="button"
                        className={`${quietButtonClass} aria-disabled:opacity-60`}
                        aria-disabled={stopping}
                        onClick={stopping ? undefined : onStop}
                    >
                        {__('Stop', 'free-library')}
                        <span className="sr-only">: {sentence}</span>
                    </button>
                )}
            </div>
            <div role="status">
                {keptSentences(kept).map((reason) => (
                    <p key={reason} className="m-0 mt-1 max-w-2xl text-sm fl-text-text">
                        {reason}
                    </p>
                ))}
            </div>
        </div>
    );
}
