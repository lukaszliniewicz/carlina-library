/** The one question before an edition is published, for a work whose rights nobody has stated yet. */
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { isStated, noRights, type RightsDraft, rightsPayload } from '../../editions/rights';
import { primaryButtonClass, secondaryButtonClass } from '../ui/buttonStyles';
import { RightsChoice } from './RightsChoice';

/** Cancelling gives the keyboard back to the button that opened the question. */
export const useFocusBack = () => {
    const due = useRef(false);
    const button = useCallback((element: HTMLButtonElement | null) => {
        if (!element || !due.current) return;
        due.current = false;
        element.focus();
    }, []);
    const cancelled = () => {
        due.current = true;
    };
    return { button, cancelled };
};

export function PublishEdition({
    busy,
    onPublish,
    onCancel,
}: {
    busy: boolean;
    onPublish: (rights: RightsDraft) => void;
    onCancel: () => void;
}) {
    const [rights, setRights] = useState<RightsDraft>(noRights());
    const box = useRef<HTMLDivElement>(null);
    useEffect(() => box.current?.querySelector('input')?.focus(), []);
    return (
        <div
            ref={box}
            className="mt-4 max-w-xl rounded-lg border fl-border-border fl-bg-surface p-4"
        >
            <RightsChoice value={rights} onChange={setRights} disabled={busy} />
            <p className="m-0 mt-3 text-sm fl-text-muted">
                {__(
                    'This is asked once for each work. You can change it later when you edit the item, under “Translations, editions and rights”.',
                    'free-library',
                )}
            </p>
            <div className="mt-4 flex flex-wrap gap-3">
                {/* A button and not a form: the item's editor around it is one already. */}
                <button
                    type="button"
                    className={primaryButtonClass}
                    disabled={busy || !isStated(rights)}
                    onClick={() => onPublish(rightsPayload(rights))}
                >
                    {__('Publish', 'free-library')}
                </button>
                <button
                    type="button"
                    className={secondaryButtonClass}
                    disabled={busy}
                    onClick={onCancel}
                >
                    {__('Cancel', 'free-library')}
                </button>
            </div>
        </div>
    );
}
