import { useId, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import RichTextEditor from './RichTextEditor';
import Icon from '../Icon';
import { useCatalogueLocalizationEditor } from './useCatalogueLocalizationEditor';
import { useNotifications } from '../../contexts/NotificationsContext';

const ItemLocalizationPanel = ({ itemId }: { itemId: number | string }) => {
    const idPrefix = useId();
    const [open, setOpen] = useState(false);
    const [activated, setActivated] = useState(false);
    const editor = useCatalogueLocalizationEditor(itemId, activated);
    const { confirm } = useNotifications();
    const view = editor.value;
    const item = view?.model;
    const target = view?.target ?? '';
    const title = view?.title ?? '';
    const description = view?.description ?? '';
    const pendingTarget = view?.pendingTarget ?? null;
    const current = editor.current;
    const workflowStatus = current?.status ?? 'draft';
    const statusLabel = {
        draft: __('Draft', 'free-library'),
        in_review: __('Awaiting review', 'free-library'),
        approved: __('Approved', 'free-library'),
        published: __('Published', 'free-library'),
    }[workflowStatus];
    const targets =
        item?.languages.filter(
            (language) => language.code !== item.sourceLanguage && language.code !== 'und',
        ) ?? [];
    const sourceLanguageName =
        item?.languages.find((language) => language.code === item.sourceLanguage)?.label ??
        item?.sourceLanguage ??
        '';
    const isLmsProjection = current?.managedBy === 'lms';
    const lmsTranslationUrl = item?.lmsUrl;
    return (
        <section className="overflow-hidden rounded-xl border fl-border-border fl-bg-surface">
            <button
                type="button"
                aria-expanded={open}
                aria-controls={`${idPrefix}-catalogue-translations`}
                onClick={() => {
                    setActivated(true);
                    setOpen((value) => !value);
                }}
                className="flex w-full items-center gap-3 p-4 text-left"
            >
                <Icon name="translation" className="text-xl fl-text-link" />
                <span className="flex-1">
                    <strong className="block fl-text-text">
                        {__('Catalogue text translations', 'free-library')}
                    </strong>
                    <span className="text-xs fl-text-link">
                        {__(
                            'Translate the listing’s title and description. This does not translate its files or create another edition.',
                            'free-library',
                        )}
                    </span>
                </span>
                <Icon name={open ? 'arrow-up-alt2' : 'arrow-down-alt2'} className="fl-text-link" />
            </button>
            {open && (
                <div
                    id={`${idPrefix}-catalogue-translations`}
                    className="border-t fl-border-border fl-bg-surface p-4"
                >
                    {editor.status === 'session' && (
                        <div role="alert" className="mb-4 fl-text-danger">
                            <p>
                                {__(
                                    'Your account or connection changed. Reload the library before editing catalogue translations.',
                                    'free-library',
                                )}
                            </p>
                            <button
                                type="button"
                                className="button mt-2"
                                onClick={() => window.location.reload()}
                            >
                                {__('Reload library', 'free-library')}
                            </button>
                        </div>
                    )}
                    {editor.status === 'error' && (
                        <div role="alert" className="mb-4 fl-text-danger">
                            <p>
                                {__(
                                    'Could not load catalogue translations. Any existing edits are kept below.',
                                    'free-library',
                                )}
                            </p>
                            <button type="button" className="button mt-2" onClick={editor.reload}>
                                {__('Try again', 'free-library')}
                            </button>
                        </div>
                    )}
                    {editor.requiresReview && item && (
                        <div
                            role="alert"
                            className="mb-4 rounded border fl-border-border fl-bg-warning-surface p-3 text-sm fl-text-warning"
                        >
                            <p>
                                {__(
                                    'The request could not be confirmed. Your text is kept below. Reload and review the saved translation before trying again.',
                                    'free-library',
                                )}
                            </p>
                            <p className="mt-2">
                                {__(
                                    'A successful reload replaces these edits with the saved version. Copy anything you want to keep first.',
                                    'free-library',
                                )}
                            </p>
                            <button
                                type="button"
                                className="button mt-2"
                                disabled={editor.busy || editor.status === 'loading'}
                                onClick={editor.reload}
                            >
                                {__('Reload and review', 'free-library')}
                            </button>
                        </div>
                    )}
                    {editor.conflict && item && (
                        <div
                            role="alert"
                            className="mb-4 rounded border fl-border-border fl-bg-warning-surface p-3 text-sm fl-text-warning"
                        >
                            <p>
                                {__(
                                    'This translation or its English listing changed after you opened it, so nothing was saved. Your text is still in the fields and the English shown is current. Check it, then save again to replace the newer version.',
                                    'free-library',
                                )}
                            </p>
                        </div>
                    )}
                    {editor.validation && (
                        <p role="alert" className="mb-4 fl-text-danger">
                            {editor.validation}
                        </p>
                    )}
                    {editor.status === 'loading' && (
                        <p role="status" className="mb-4 text-sm fl-text-muted">
                            {__('Loading catalogue translations…', 'free-library')}
                        </p>
                    )}
                    {item ? (
                        <>
                            <div className="mb-4 flex flex-wrap items-end gap-3">
                                <label
                                    htmlFor={`${idPrefix}-target-language`}
                                    className="text-xs font-bold uppercase fl-text-muted"
                                >
                                    {__('Translate the listing into', 'free-library')}
                                    <select
                                        id={`${idPrefix}-target-language`}
                                        value={target}
                                        onChange={(event) => editor.select(event.target.value)}
                                        disabled={editor.locked}
                                        className="mt-1 block rounded border fl-border-control-border fl-bg-surface p-2 text-sm normal-case"
                                    >
                                        <option value="">
                                            {__('Choose a language…', 'free-library')}
                                        </option>
                                        {targets.map((language) => (
                                            <option key={language.code} value={language.code}>
                                                {language.label}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                                {target && (
                                    <span className="rounded-full border fl-border-border fl-bg-sunken px-2 py-1 text-xs font-bold fl-text-text">
                                        {current
                                            ? statusLabel
                                            : __('New translation', 'free-library')}
                                    </span>
                                )}
                                {current?.stale && (
                                    <span className="rounded-full fl-bg-danger-surface px-2 py-1 text-xs font-bold fl-text-danger">
                                        {__('Source changed', 'free-library')}
                                    </span>
                                )}
                            </div>
                            {pendingTarget !== null && (
                                <div
                                    role="alert"
                                    className="mb-4 rounded-lg border fl-border-border fl-bg-warning-surface p-3 text-sm fl-text-warning"
                                >
                                    <p>
                                        {__(
                                            'You have unsaved text. Save the draft before changing languages, or discard these edits.',
                                            'free-library',
                                        )}
                                    </p>
                                    <div className="mt-2 flex flex-wrap gap-2">
                                        <button
                                            type="button"
                                            className="button"
                                            disabled={editor.locked}
                                            onClick={() => editor.resolveTarget(false)}
                                        >
                                            {__('Keep editing', 'free-library')}
                                        </button>
                                        <button
                                            type="button"
                                            className="button"
                                            disabled={editor.locked}
                                            onClick={() => editor.resolveTarget(true)}
                                        >
                                            {__('Discard edits & switch', 'free-library')}
                                        </button>
                                    </div>
                                </div>
                            )}
                            {isLmsProjection ? (
                                <div className="rounded-lg border fl-border-border fl-bg-warning-surface p-4 text-sm fl-text-warning">
                                    <strong>{__('Managed in the LMS', 'free-library')}</strong>
                                    <p className="mt-1">
                                        {__(
                                            'This is a read-only course projection. Open its LMS course editor to translate or review it.',
                                            'free-library',
                                        )}
                                    </p>
                                    {lmsTranslationUrl && (
                                        <a
                                            href={lmsTranslationUrl}
                                            className="mt-2 inline-block font-bold underline"
                                        >
                                            {__('Open LMS translation workspace', 'free-library')}
                                        </a>
                                    )}
                                </div>
                            ) : target ? (
                                <div className="grid grid-cols-1 gap-5 lg:grid-cols-2">
                                    <div className="rounded-lg fl-bg-sunken p-4">
                                        <div className="mb-2 text-xs font-bold uppercase fl-text-muted">
                                            {__('Original listing', 'free-library')} ·{' '}
                                            {sourceLanguageName}
                                        </div>
                                        <h3 className="mb-3 font-bold fl-text-text">
                                            {item.title}
                                        </h3>
                                        <div
                                            className="prose prose-sm"
                                            dangerouslySetInnerHTML={{
                                                __html: item.description,
                                            }}
                                        />
                                    </div>
                                    <div className="space-y-3">
                                        <label
                                            htmlFor={`${idPrefix}-translated-title`}
                                            className="block text-sm font-bold"
                                        >
                                            {__('Translated title', 'free-library')}
                                            <input
                                                id={`${idPrefix}-translated-title`}
                                                value={title}
                                                readOnly={editor.locked}
                                                onChange={(event) =>
                                                    editor.edit('title', event.target.value)
                                                }
                                                className="mt-1 w-full rounded border fl-border-control-border p-2"
                                            />
                                        </label>
                                        <div>
                                            <div className="mb-1 text-sm font-bold">
                                                {__('Translated description', 'free-library')}
                                            </div>
                                            <RichTextEditor
                                                value={description}
                                                disabled={editor.locked}
                                                onChange={(value) =>
                                                    editor.edit('description', value)
                                                }
                                                ariaLabel={__(
                                                    'Translated description',
                                                    'free-library',
                                                )}
                                            />
                                        </div>
                                        <p className="text-xs fl-text-muted" role="status">
                                            {editor.dirty
                                                ? current && current.status !== 'draft'
                                                    ? __(
                                                          'Unsaved changes. Saving creates a new draft that needs review.',
                                                          'free-library',
                                                      )
                                                    : __('Unsaved changes', 'free-library')
                                                : current
                                                  ? statusLabel
                                                  : __(
                                                        'Save a draft first, then request review. Only published text appears in the catalogue.',
                                                        'free-library',
                                                    )}
                                        </p>
                                        <div className="flex flex-wrap gap-2">
                                            <button
                                                type="button"
                                                onClick={() => void editor.command('save')}
                                                disabled={
                                                    editor.locked ||
                                                    (!editor.dirty && !current?.stale) ||
                                                    !title.trim()
                                                }
                                                className="button button-primary"
                                            >
                                                {editor.busy
                                                    ? __('Saving…', 'free-library')
                                                    : __('Save draft', 'free-library')}
                                            </button>
                                            {workflowStatus === 'draft' &&
                                                (current || editor.dirty) && (
                                                    <button
                                                        type="button"
                                                        disabled={editor.locked || !title.trim()}
                                                        onClick={() =>
                                                            void editor.command('in_review')
                                                        }
                                                        className="button"
                                                    >
                                                        {__('Request review', 'free-library')}
                                                    </button>
                                                )}
                                            {editor.canApprove &&
                                                workflowStatus === 'in_review' && (
                                                    <button
                                                        type="button"
                                                        disabled={editor.locked || editor.dirty}
                                                        onClick={() =>
                                                            void editor.command('approved')
                                                        }
                                                        className="button"
                                                    >
                                                        {__('Approve', 'free-library')}
                                                    </button>
                                                )}
                                            {editor.canApprove && workflowStatus === 'approved' && (
                                                <button
                                                    type="button"
                                                    disabled={
                                                        editor.locked ||
                                                        editor.dirty ||
                                                        current?.stale
                                                    }
                                                    onClick={() => void editor.command('published')}
                                                    className="button button-primary"
                                                >
                                                    {__('Publish', 'free-library')}
                                                </button>
                                            )}
                                            {editor.canApprove &&
                                                workflowStatus === 'published' && (
                                                    <button
                                                        type="button"
                                                        disabled={editor.locked || editor.dirty}
                                                        onClick={async () => {
                                                            const confirmed = await confirm({
                                                                title: __(
                                                                    'Unpublish this translation?',
                                                                    'free-library',
                                                                ),
                                                                message: __(
                                                                    'The published translation is taken off the catalogue. Its text stays here as a draft you can edit and publish again.',
                                                                    'free-library',
                                                                ),
                                                                confirmLabel: __(
                                                                    'Unpublish',
                                                                    'free-library',
                                                                ),
                                                                cancelLabel: __(
                                                                    'Keep published',
                                                                    'free-library',
                                                                ),
                                                                destructive: true,
                                                            });
                                                            if (confirmed)
                                                                void editor.command('unpublish');
                                                        }}
                                                        className="button fl-bg-surface border fl-border-danger fl-text-danger hover:fl-bg-danger-surface"
                                                    >
                                                        {__('Unpublish', 'free-library')}
                                                    </button>
                                                )}
                                            {editor.saved && (
                                                <span className="self-center text-xs font-bold fl-text-success">
                                                    {__('Saved', 'free-library')}
                                                </span>
                                            )}
                                        </div>
                                    </div>
                                </div>
                            ) : (
                                <p className="text-sm fl-text-muted">
                                    {targets.length
                                        ? __(
                                              'Choose a language above to add or edit its title and description. The original listing stays unchanged.',
                                              'free-library',
                                          )
                                        : __(
                                              'No additional languages are enabled.',
                                              'free-library',
                                          )}
                                </p>
                            )}
                        </>
                    ) : null}
                </div>
            )}
        </section>
    );
};

export default ItemLocalizationPanel;
