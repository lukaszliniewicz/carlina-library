import { useEffect, useRef } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Link } from 'react-router-dom';

export interface SavedIssue {
    readonly id: number;
    readonly title: string;
    readonly status: string;
    /** Whether it has a file that can have a table of contents. */
    readonly hasPages: boolean;
    readonly periodical: { id: number; title: string };
}

/** After a new issue was saved: what usually comes next. */
export default function IssueSaved({ issue, onNext }: { issue: SavedIssue; onNext: () => void }) {
    const heading = useRef<HTMLHeadingElement>(null);
    useEffect(() => heading.current?.focus(), []);
    return (
        <section className="mx-auto max-w-5xl px-0 py-8 sm:px-4">
            <h2 ref={heading} tabIndex={-1} className="text-3xl font-bold fl-text-text">
                {issue.status === 'publish'
                    ? sprintf(
                          /* translators: %s: Title of an issue. */
                          __('“%s” is in the library', 'free-library'),
                          issue.title,
                      )
                    : sprintf(
                          /* translators: %s: Title of an issue. */
                          __('“%s” is saved as a draft', 'free-library'),
                          issue.title,
                      )}
            </h2>
            {issue.hasPages && (
                <p className="mt-4 max-w-2xl fl-text-text">
                    {__(
                        'With a table of contents, readers find the articles in it and the people who wrote them.',
                        'free-library',
                    )}
                </p>
            )}
            <div className="mt-6 flex flex-wrap items-center gap-3">
                {issue.hasPages && (
                    <Link
                        to={`/edit-item/${issue.id}?step=content`}
                        className="button button-primary"
                    >
                        {__('Add its table of contents', 'free-library')}
                    </Link>
                )}
                <button
                    type="button"
                    className={issue.hasPages ? 'button' : 'button button-primary'}
                    onClick={onNext}
                >
                    {__('Add the next issue', 'free-library')}
                </button>
                <Link
                    to={`/edit-item/${issue.periodical.id}?step=content`}
                    className="px-2 py-1 fl-text-link underline"
                >
                    {sprintf(
                        /* translators: %s: Title of a periodical. */
                        __('All issues of “%s”', 'free-library'),
                        issue.periodical.title,
                    )}
                </Link>
            </div>
        </section>
    );
}
