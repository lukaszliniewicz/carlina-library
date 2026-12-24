import { __ } from '@wordpress/i18n';
import { quietButtonClass } from '../../ui/buttonStyles';
import type { Kept } from './filesClient';
import { keptSentences } from './fileWords';

/** How far the deleting or moving of files is, and what it left. */
export function RunProgress({
    sentence,
    kept,
    onStop,
}: {
    sentence: string;
    kept: Kept;
    onStop?: (() => void) | undefined;
}) {
    return (
        <>
            <div className="mt-4 flex flex-wrap items-center gap-x-4 gap-y-1">
                <p role="status" className="m-0 text-sm font-bold fl-text-text">
                    {sentence}
                </p>
                {onStop && (
                    <button type="button" className={quietButtonClass} onClick={onStop}>
                        {__('Stop', 'free-library')}
                        <span className="sr-only">: {sentence}</span>
                    </button>
                )}
            </div>
            {keptSentences(kept).map((reason) => (
                <p key={reason} className="m-0 mt-1 max-w-2xl text-sm fl-text-text">
                    {reason}
                </p>
            ))}
        </>
    );
}
