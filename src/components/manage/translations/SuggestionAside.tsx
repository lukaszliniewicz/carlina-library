/**
 * One reader's suggestion beside its passage (anatomy 3.11): the suggested text marked
 * against the live text it was made against, the reader's note, a word when the English
 * changed since, and the buttons the item's `can` allows. Shown only when the provider
 * declares the `suggestions` feature.
 */
import { PassageEditor } from './PassageEditor';
import { Button } from './reviewParts';
import { asideId } from './reviewSuggestions';
import type { ReviewItem, ReviewPassage, ReviewSuggestion } from './reviewTypes';
import { actor, word, tx } from './reviewWords';

const byId = (suggestion: Pick<ReviewSuggestion, 'id'>) => `${asideId(suggestion)}-by`;

/** "Suggested by …", the reader marked when an agent sent it for them. */
export const byLine = (suggestion: ReviewSuggestion) =>
    word('Suggested by %s', actor(suggestion.by, suggestion.by_via) || suggestion.by?.name || '');

export function SuggestionAside({
    item,
    passage,
    suggestion,
    generation,
    ui,
    mayUse,
    mayDecide,
    busy,
    onUse,
    onDismiss,
}: {
    item: Pick<ReviewItem, 'language' | 'dir'>;
    passage: ReviewPassage;
    suggestion: ReviewSuggestion;
    generation: number;
    ui: string;
    mayUse: boolean;
    mayDecide: boolean;
    busy: boolean;
    onUse: (passage: ReviewPassage, suggestion: ReviewSuggestion) => void;
    onDismiss: (suggestion: ReviewSuggestion) => void;
}) {
    const by = byId(suggestion);
    return (
        <aside className="iarf-review-suggestion" id={asideId(suggestion)} aria-labelledby={by}>
            <p className="iarf-review-suggestion__by" id={by} lang={ui}>
                {byLine(suggestion)}
            </p>
            <PassageEditor
                key={`${generation}-suggestion-${suggestion.id}`}
                passage={passage}
                value={suggestion.text}
                compare={suggestion.base_text}
                lang={item.language}
                dir={item.dir}
                readOnly
            />
            {suggestion.note && (
                <p className="iarf-review-suggestion__note" lang={ui}>
                    {tx(
                        'Their note: %s',
                        <span lang={item.language} dir="auto">
                            {suggestion.note}
                        </span>,
                    )}
                </p>
            )}
            {suggestion.fingerprint !== passage.fingerprint && (
                <p className="iarf-review-passage__note" lang={ui}>
                    {word('The English changed after this was suggested.')}
                </p>
            )}
            {(mayUse || mayDecide) && (
                <div className="iarf-review-suggestion__buttons" lang={ui}>
                    {mayUse && (
                        <Button
                            aria-describedby={by}
                            disabled={busy}
                            onClick={() => onUse(passage, suggestion)}
                        >
                            {word('Use this')}
                        </Button>
                    )}
                    {mayDecide && (
                        <Button
                            kind="quiet"
                            aria-describedby={by}
                            disabled={busy}
                            onClick={() => onDismiss(suggestion)}
                        >
                            {word('Dismiss')}
                        </Button>
                    )}
                </div>
            )}
        </aside>
    );
}
