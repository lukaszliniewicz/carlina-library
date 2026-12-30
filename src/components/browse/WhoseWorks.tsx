/** Where people have books of their own (ADR-0226): everything one finds, or one of three heaps. */
import { __ } from '@wordpress/i18n';
import FilterChip from '../ui/FilterChip';
import type { WhoseChoice } from '../../utils/catalogueMetadata';

/** What to say in place of a heap with nothing on it. */
export const emptyHeap = (whose: Exclude<WhoseChoice, ''>): string =>
    ({
        mine: __('You keep no books of your own here yet.', 'free-library'),
        shared: __('Nobody shares a book with you at present.', 'free-library'),
        everybody: __('There are no books for everybody yet.', 'free-library'),
    })[whose];

export default function WhoseWorks({
    whose,
    onWhose,
}: {
    whose: WhoseChoice;
    onWhose: (whose: WhoseChoice) => void;
}) {
    const choices: readonly [WhoseChoice, string][] = [
        ['', __('Everything I can read', 'free-library')],
        ['mine', __('My own', 'free-library')],
        ['shared', __('Shared with me', 'free-library')],
        ['everybody', __("Everybody's", 'free-library')],
    ];
    return (
        <div
            role="group"
            aria-label={__('Whose books', 'free-library')}
            className="scrollbar-hide -mx-1 flex gap-2 overflow-x-auto px-1 py-1"
        >
            {choices.map(([value, label]) => (
                <FilterChip key={value} pressed={whose === value} onClick={() => onWhose(value)}>
                    {label}
                </FilterChip>
            ))}
        </div>
    );
}
