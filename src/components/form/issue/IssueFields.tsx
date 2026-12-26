import { __, _n, sprintf } from '@wordpress/i18n';
import type { Dispatch, SetStateAction } from 'react';
import type { EditorMetadataDraft, EditorMetadataUpdate } from '../editorMetadataDraft';
import type { EditorMetadataField } from '../editorTypeRegistry';
import { MappedMetadataFields } from '../MetadataFields';
import type { Issue } from './useIssue';

/** Under the title: the usual way to name an issue, for a click. */
export const IssueTitle = ({
    issue,
    title,
    onUse,
}: {
    issue: Issue;
    title: string;
    onUse: (title: string) => void;
}) =>
    title.trim() === '' && issue.suggestedTitle ? (
        <button
            type="button"
            className="text-left text-sm fl-text-link underline"
            onClick={() => onUse(issue.suggestedTitle)}
        >
            {sprintf(
                /* translators: %s: Suggested title of an issue, such as "The Open Door, Vol. 2, No. 3". */
                __('Use “%s”', 'free-library'),
                issue.suggestedTitle,
            )}
        </button>
    ) : null;

/** Below volume and number: this issue may be there already. */
export const SameNumber = ({ issue }: { issue: Issue }) => {
    const { total, issues } = issue.sameNumber;
    const more = total - issues.length;
    return (
        <div role="status">
            {total > 0 && (
                <div className="rounded-lg border fl-border-border fl-bg-warning-surface p-4 text-sm fl-text-warning">
                    <p className="m-0 font-semibold">
                        {sprintf(
                            /* translators: %s: Title of a periodical. */
                            __('This issue seems to be in “%s” already:', 'free-library'),
                            issue.periodical?.title ?? '',
                        )}
                    </p>
                    <ul className="my-2 list-disc space-y-1 pl-5">
                        {issues.map((each) => (
                            <li key={each.id}>
                                {each.edit_url ? (
                                    <a
                                        href={each.edit_url}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="underline"
                                    >
                                        {each.title}
                                    </a>
                                ) : (
                                    each.title
                                )}
                                {each.status !== 'publish' && (
                                    <>
                                        {' '}
                                        (
                                        {each.status === 'draft'
                                            ? __('Draft', 'free-library')
                                            : __('Pending', 'free-library')}
                                        )
                                    </>
                                )}
                            </li>
                        ))}
                    </ul>
                    {more > 0 && (
                        <p className="m-0">
                            {sprintf(
                                /* translators: %d: Number of further issues. */
                                _n('And %d more.', 'And %d more.', more, 'free-library'),
                                more,
                            )}
                        </p>
                    )}
                    <p className="m-0">{__('You can save it all the same.', 'free-library')}</p>
                </div>
            )}
        </div>
    );
};

const sharedFields = (): Record<string, EditorMetadataField> => ({
    publisher: { label: __('Publisher', 'free-library'), type: 'text', marc: '' },
    identifier_1: { label: __('ISSN', 'free-library'), type: 'text', marc: '' },
    container_title: {
        label: __('Title of the periodical', 'free-library'),
        type: 'text',
        marc: '',
    },
});

/** Says that nothing was taken over: where it would show, and where the issue is saved. */
export const NotTakenOver = ({ issue }: { issue: Issue }) =>
    issue.failed ? (
        <p role="alert" className="text-sm fl-text-danger">
            {__('What this issue shares with its periodical could not be read.', 'free-library')}{' '}
            <button type="button" className="underline" onClick={issue.retry}>
                {__('Try again', 'free-library')}
            </button>
        </p>
    ) : null;

/** What an issue shares with its periodical, even where the settings of its type do not ask for it. */
export function SharedFields<T extends EditorMetadataDraft>({
    issue,
    mapped,
    formData,
    setFormData,
}: {
    issue: Issue;
    /** Fields that the settings of the type show already. */
    mapped: Readonly<Record<string, EditorMetadataField>>;
    formData: T;
    setFormData: Dispatch<SetStateAction<T>>;
}) {
    const fields = Object.fromEntries(
        Object.entries(sharedFields()).filter(([key]) => !(key in mapped)),
    );
    return (
        <div className="space-y-4">
            <NotTakenOver issue={issue} />
            {issue.takenOver && (
                <p role="status" className="text-sm fl-text-muted">
                    {sprintf(
                        /* translators: %s: Title of a periodical. */
                        __(
                            'Publisher, ISSN, language, categories, tags and access are taken over from “%s”. Change what is different in this issue.',
                            'free-library',
                        ),
                        issue.periodical?.title ?? '',
                    )}
                </p>
            )}
            {Object.keys(fields).length > 0 && (
                <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <MappedMetadataFields
                        fields={fields}
                        data={formData}
                        onChange={(change: EditorMetadataUpdate) =>
                            setFormData((current) => ({ ...current, ...change(current) }))
                        }
                    />
                </div>
            )}
        </div>
    );
}
