/**
 * Readers' suggestions beside their passage (anatomy 3.11; contract section 7.6), and
 * which of them a publish settles. A suggestion never changes the text by itself: "Use
 * this" loads it into the passage's editor, and deciding it is a separate request.
 */
import {
    gapsOf,
    serialize,
} from '../../../../free-library/includes/review-v1/ui/passage-editor.js';
import type { ReviewItem, ReviewPassage, ReviewSuggestion } from './reviewTypes';

/** A passage's open suggestions, oldest first, as the item gives them. */
export function suggestionsOf(item: Pick<ReviewItem, 'suggestions'>, key: string) {
    return item.suggestions.filter(
        (suggestion) => suggestion.key === key && suggestion.state === 'open',
    );
}

/** How many open suggestions wait beyond those the item embeds beside its passages. */
export function waitingBeyond(
    item: Pick<ReviewItem, 'suggestions' | 'suggestion_count'> &
        Partial<Pick<ReviewItem, 'passages'>>,
) {
    const passages = item.passages ? new Set(item.passages.map((passage) => passage.key)) : null;
    const shown = item.suggestions.filter(
        (suggestion) =>
            suggestion.state === 'open' && (passages === null || passages.has(suggestion.key)),
    ).length;
    return Math.max(0, item.suggestion_count - shown);
}

/** A text as the passage editor writes it back, so two spellings of the same markup match. */
function canonicalText(
    passage: Pick<ReviewPassage, 'format' | 'source'>,
    text: string | null,
): string | null {
    if (text === null) return null;
    if (passage.format !== 'html') return text;
    return serialize(passage.source, gapsOf(passage.source, text).gaps);
}

/**
 * The open suggestions to mark applied once a publish or an accept went through: each
 * whose passage went live with the text "Use this" last loaded there in this visit,
 * changed afterwards or not, or with exactly its text. `sent` is the act's passages;
 * `used` maps a passage's key to the id of the suggestion last used on it.
 */
export function appliedAfterPublish(
    item: Pick<ReviewItem, 'passages' | 'suggestions'>,
    sent: { key: string; text: string }[],
    used: Map<string, number>,
): number[] {
    const passages = new Map(item.passages.map((passage) => [passage.key, passage]));
    const live = new Map<string, string | null>(
        item.passages.map((passage) => [passage.key, passage.working ?? passage.live]),
    );
    for (const one of sent) live.set(one.key, one.text);
    return item.suggestions
        .filter((suggestion: ReviewSuggestion) => {
            const passage = passages.get(suggestion.key);
            if (!passage || suggestion.state !== 'open') return false;
            if (used.get(suggestion.key) === suggestion.id) return true;
            const text = live.get(suggestion.key) ?? null;
            return (
                text !== null &&
                canonicalText(passage, text) === canonicalText(passage, suggestion.text)
            );
        })
        .map((suggestion) => suggestion.id);
}

/** The id of a suggestion's aside; its by-line's id describes its buttons. */
export const asideId = (suggestion: Pick<ReviewSuggestion, 'id'>) =>
    `fl-review-suggestion-${suggestion.id}`;
