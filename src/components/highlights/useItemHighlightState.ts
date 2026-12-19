import { useEffect, useState } from '@wordpress/element';
import { HIGHLIGHTS_CHANGED, type HighlightChange } from '../../services/highlights';

/**
 * An item's highlight state for a surface that stays mounted (a card's actions),
 * kept current by changes announced anywhere in the app, such as the homepage strip.
 */
export function useItemHighlightState(itemId: number, initial: boolean): boolean {
    const [highlighted, setHighlighted] = useState(initial);
    useEffect(() => setHighlighted(initial), [itemId, initial]);
    useEffect(() => {
        const onChange = (event: Event) => {
            const change = (event as CustomEvent<HighlightChange>).detail;
            if (change?.id === itemId && typeof change.is_highlighted === 'boolean')
                setHighlighted(change.is_highlighted);
        };
        window.addEventListener(HIGHLIGHTS_CHANGED, onChange);
        return () => window.removeEventListener(HIGHLIGHTS_CHANGED, onChange);
    }, [itemId]);
    return highlighted;
}
