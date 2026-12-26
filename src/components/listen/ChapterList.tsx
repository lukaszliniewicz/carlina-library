import { memo } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import type { Chapter } from './chapters';
import { clockTime } from './listeningTime';

export const chapterName = (chapters: readonly Chapter[], index: number): string =>
    chapters[index]?.title ||
    /* translators: %d: number of a chapter that has no name. */
    sprintf(__('Chapter %d', 'free-library'), index + 1);

interface ChapterListProps {
    chapters: readonly Chapter[];
    current: number;
    onSelect: (index: number) => void;
}

/** Drawn anew when the chapter changes, not with every second that passes. */
export const ChapterList = memo(({ chapters, current, onSelect }: ChapterListProps) => (
    <ol className="m-0 list-none p-0">
        {chapters.map((chapter, index) => {
            const active = index === current;
            return (
                <li key={chapter.start} className="m-0 border-t fl-border-border">
                    <button
                        type="button"
                        aria-current={active ? 'true' : undefined}
                        onClick={() => onSelect(index)}
                        className={`flex min-h-[48px] w-full items-baseline justify-between gap-4 rounded-md px-3 py-3 text-start hover:fl-bg-sunken ${
                            active ? 'fl-bg-selection font-bold fl-text-text' : 'fl-text-text'
                        }`}
                    >
                        <span dir="auto" className="min-w-0 break-words">
                            {chapterName(chapters, index)}
                        </span>
                        <span className="shrink-0 text-sm font-normal tabular-nums fl-text-muted">
                            {clockTime(chapter.start)}
                        </span>
                    </button>
                </li>
            );
        })}
    </ol>
));
ChapterList.displayName = 'ChapterList';
