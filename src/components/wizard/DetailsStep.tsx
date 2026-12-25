import { readEditorTypeConfiguration, type EditorResourceType } from '../form/editorTypeRegistry';
import { __, sprintf } from '@wordpress/i18n';
import RichTextEditor from '../form/RichTextEditor';
import AuthorRepeater, { Author } from '../form/AuthorRepeater';
import LanguagePicker from '../form/LanguagePicker';
import DynamicFieldRenderer from '../form/DynamicFieldRenderer';
import { useId } from '@wordpress/element';
import type { Dispatch, SetStateAction } from 'react';
import type { EditorMetadataDraft } from '../form/editorMetadataDraft';
import ParentItemSelector from './ParentItemSelector';
import Icon from '../Icon';
import RecommendationKindFields from './RecommendationKindFields';
import SmartFileUploader from '../form/SmartFileUploader';
import type { ExtractedDocumentMetadata, SmartUploadResult } from '../../utils/uploadRecords';
import { IssueTitle, SameNumber, SharedFields } from '../form/issue/IssueFields';
import type { Issue } from '../form/issue/useIssue';

export interface DetailsStepDraft extends EditorMetadataDraft {
    title: string;
    description: string;
    parent_id: string | number;
    type_term_id: string;
    language: string;
    is_recommendation: boolean;
    recommendation_kind: 'community' | 'editorial';
    recommendation_provider_name: string;
    recommendation_provider_url: string;
    recommendation_editorial_note: string;
    submission_reason: string;
}
interface DetailsStepProps<T extends DetailsStepDraft> {
    formData: T;
    setFormData: Dispatch<SetStateAction<T>>;
    authors: Author[];
    setAuthors: (authors: Author[]) => void;
    types: readonly EditorResourceType[];
    onOpenBookSearch: () => void;
    onOpenArticleSearch: () => void;
    enableOccurrences?: boolean;
    setEnableOccurrences?: (val: boolean) => void;
    epubUploadFilename?: string | undefined;
    epubExtraction?: ExtractedDocumentMetadata | null;
    onEpubUploadComplete?: (result: SmartUploadResult) => Promise<void> | void;
    onRemoveEpub?: () => void;
    /** Set for an issue of a periodical. */
    issue?: Issue | null;
}

const AutofillCallout = ({
    icon,
    title,
    desc,
    onClick,
    buttonText,
}: {
    icon: string;
    title: string;
    desc: string;
    onClick: () => void;
    buttonText: string;
}) => (
    <div className="fl-bg-info-surface border fl-border-border rounded-lg p-4 flex flex-col sm:flex-row items-center justify-between gap-4 mb-6 shadow-sm">
        <div className="flex items-center gap-4">
            <div className="fl-bg-surface p-2 rounded-full shadow-sm fl-text-info">
                <Icon name={icon} className="text-2xl" />
            </div>
            <div>
                <h5 className="font-bold fl-text-info">{title}</h5>
                <p className="text-sm fl-text-info">{desc}</p>
            </div>
        </div>
        <button
            type="button"
            onClick={onClick}
            className="whitespace-nowrap px-4 py-2 fl-bg-surface fl-text-link border fl-border-control-border rounded-md font-medium hover:fl-bg-action hover:fl-text-on-action transition-colors shadow-sm"
        >
            <Icon name="search" className="mr-1 align-middle" /> {buttonText}
        </button>
    </div>
);

function DetailsStep<T extends DetailsStepDraft>({
    formData,
    setFormData,
    authors,
    setAuthors,
    types,
    onOpenBookSearch,
    onOpenArticleSearch,
    enableOccurrences = false,
    setEnableOccurrences = () => {},
    epubUploadFilename,
    epubExtraction,
    onEpubUploadComplete,
    onRemoveEpub,
    issue = null,
}: DetailsStepProps<T>) {
    const fieldIdPrefix = useId();
    const titleId = `${fieldIdPrefix}-title`;
    const occurrencesId = `${fieldIdPrefix}-occurrences`;
    const recommendationReasonId = `${fieldIdPrefix}-recommendation-reason`;

    // 1. Resolve Type Config
    const selectedTypeObj = types.find((type) => String(type.id) === String(formData.type_term_id));

    const config = selectedTypeObj?.type_config || readEditorTypeConfiguration(null);

    const selectedSlug = selectedTypeObj ? selectedTypeObj.slug : '';
    const archetype = selectedTypeObj?.logical_archetype || 'singular';

    const isPeriodicalIssue = ['periodical-issue', 'issue'].includes(selectedSlug);
    const isEvent = ['event-recording', 'webinar', 'event'].includes(selectedSlug);
    const isVideoType =
        selectedTypeObj?.media_type === 'video' ||
        isEvent ||
        ['video', 'interview', 'documentary', 'film'].includes(selectedSlug);
    const canImportEpub =
        !formData.is_recommendation && !isVideoType && Boolean(onEpubUploadComplete);
    const capabilities = config.capabilities || [];
    const extractedMetadata = epubExtraction?.metadata || {};
    const extractionWarnings = epubExtraction?.warnings || [];
    const warningMessage = (warning: { code: string; message: string }) =>
        warning.message || warning.code || __('Unknown extraction warning', 'free-library');

    // Define needsParent based on archetype
    const needsParent = archetype === 'unit' || archetype === 'auxiliary' || isPeriodicalIssue;

    return (
        <div className="space-y-6 animate-fade-in">
            <h3 className="text-xl font-bold fl-text-text border-b pb-2 mb-6">
                {__('Core Details', 'free-library')}
            </h3>

            {canImportEpub && (
                <div className="rounded-lg border fl-border-border fl-bg-selection p-4 shadow-sm">
                    <div className="mb-3 flex items-start gap-3">
                        <div className="rounded-full fl-bg-surface p-2 fl-text-link shadow-sm">
                            <Icon name="book" className="text-xl" />
                        </div>
                        <div className="min-w-0">
                            <h5 className="font-bold fl-text-info">
                                {__('Have an EPUB? Fill the details from it.', 'free-library')}
                            </h5>
                            <p className="mt-1 text-sm fl-text-link">
                                {__(
                                    'We will securely inspect the book package, fill empty fields, add its authors, and use its cover when available. Anything you already entered stays untouched.',
                                    'free-library',
                                )}
                            </p>
                        </div>
                    </div>
                    <SmartFileUploader
                        accept=".epub,application/epub+zip"
                        buttonText={__('Upload EPUB and extract details', 'free-library')}
                        currentFilename={epubUploadFilename}
                        onUploadComplete={onEpubUploadComplete!}
                        onRemove={onRemoveEpub}
                        uploadOptions={{ autoSelectCover: true }}
                    />
                    {epubExtraction && (
                        <div
                            className={`mt-3 rounded border p-3 text-sm ${epubExtraction.status === 'unavailable' ? 'fl-border-border fl-bg-warning-surface fl-text-warning' : 'fl-border-border fl-bg-success-surface fl-text-success'}`}
                            role="status"
                        >
                            <strong className="block">
                                {epubExtraction.status === 'complete'
                                    ? __('EPUB details extracted.', 'free-library')
                                    : epubExtraction.status === 'partial'
                                      ? __('Some EPUB details were extracted.', 'free-library')
                                      : __(
                                            'The EPUB was uploaded, but its details need manual entry.',
                                            'free-library',
                                        )}
                            </strong>
                            {epubExtraction.status !== 'unavailable' && (
                                <p className="mt-1">
                                    {[
                                        extractedMetadata.title,
                                        Array.isArray(extractedMetadata.authors) &&
                                        extractedMetadata.authors.length > 0
                                            ? sprintf(
                                                  /* translators: %s: number of creators found in an EPUB. */
                                                  __('%s creator(s)', 'free-library'),
                                                  String(extractedMetadata.authors.length),
                                              )
                                            : '',
                                        extractedMetadata.isbn
                                            ? __('ISBN found', 'free-library')
                                            : '',
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')}
                                </p>
                            )}
                            {extractionWarnings.length > 0 && (
                                <ul className="mt-2 list-disc space-y-1 pl-5 text-xs">
                                    {extractionWarnings.slice(0, 4).map((warning, index) => (
                                        <li
                                            key={`${typeof warning === 'string' ? warning : warning.code || warning.message}-${index}`}
                                        >
                                            {warningMessage(warning)}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </div>
                    )}
                </div>
            )}

            {/* Smart Contextual Actions using Capabilities */}
            {capabilities.includes('google_books_import') && (
                <AutofillCallout
                    icon="book"
                    title={__('Save time with Auto-Fill', 'free-library')}
                    desc={__(
                        'Search by ISBN, Title, or Author to automatically import book details.',
                        'free-library',
                    )}
                    buttonText={__('Search / Import Book', 'free-library')}
                    onClick={onOpenBookSearch}
                />
            )}

            {capabilities.includes('openalex_import') && (
                <AutofillCallout
                    icon="media-text"
                    title={__('Import Article Data', 'free-library')}
                    desc={__(
                        'Search by DOI or Title to fetch metadata and citations.',
                        'free-library',
                    )}
                    buttonText={__('Search / Import Article', 'free-library')}
                    onClick={onOpenArticleSearch}
                />
            )}

            <div className="space-y-1">
                <label htmlFor={titleId} className="block font-semibold fl-text-text">
                    {__('Title', 'free-library')} <span className="fl-text-danger">*</span>
                </label>
                <input
                    id={titleId}
                    type="text"
                    value={formData.title}
                    onChange={({ target: { value } }) =>
                        setFormData((current) => ({ ...current, title: value }))
                    }
                    required
                    className="block w-full rounded-md fl-border-control-border shadow-sm focus:fl-border-focus focus:fl-ring-focus sm:text-sm p-3"
                    placeholder={__('Enter the full title of the item', 'free-library')}
                />
                {issue && (
                    <IssueTitle
                        issue={issue}
                        title={formData.title}
                        onUse={(title) => setFormData((current) => ({ ...current, title }))}
                    />
                )}
            </div>

            <DynamicFieldRenderer config={config} formData={formData} setFormData={setFormData} />
            {issue && <SameNumber issue={issue} />}

            {needsParent && (
                <ParentItemSelector
                    typeKey={formData.type_term_id}
                    parentId={formData.parent_id}
                    label={
                        isPeriodicalIssue
                            ? __('Parent Periodical', 'free-library')
                            : __('Parent Item', 'free-library')
                    }
                    onChange={(item) =>
                        setFormData((current) => {
                            if (
                                current.type_term_id !== formData.type_term_id ||
                                current.parent_id !== formData.parent_id
                            )
                                return current;
                            return {
                                ...current,
                                parent_id: item?.id ?? '',
                                // What an issue takes over is decided in useIssue.
                                ...(item?.publisher && !(issue && current.publisher)
                                    ? { publisher: item.publisher }
                                    : {}),
                            };
                        })
                    }
                />
            )}
            {issue && (
                <SharedFields
                    issue={issue}
                    mapped={config.fields}
                    formData={formData}
                    setFormData={setFormData}
                />
            )}

            {/* Common Language Field */}
            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                <LanguagePicker
                    label={__('Language', 'free-library')}
                    value={formData.language}
                    onChange={(code) => setFormData((current) => ({ ...current, language: code }))}
                />
            </div>

            {!isPeriodicalIssue && (
                <AuthorRepeater
                    authors={authors}
                    onChange={setAuthors}
                    selectedTypeId={formData.type_term_id}
                    allTypes={types}
                />
            )}

            <div>
                <div className="block font-bold mb-1">{__('Description', 'free-library')}</div>
                <RichTextEditor
                    value={formData.description}
                    onChange={(description) =>
                        setFormData((current) => ({ ...current, description }))
                    }
                    ariaLabel={__('Description', 'free-library')}
                />
            </div>

            {/* Special Case: Event Occurrences Toggle */}
            {isEvent && (
                <div className="mt-4 mb-4 fl-bg-sunken p-4 rounded border fl-border-border">
                    <label htmlFor={occurrencesId} className="flex items-center cursor-pointer">
                        <input
                            id={occurrencesId}
                            type="checkbox"
                            checked={enableOccurrences}
                            onChange={(e) => setEnableOccurrences(e.target.checked)}
                            className="mr-2"
                        />
                        <span className="font-medium fl-text-text">
                            {__('This event has multiple sessions or recordings', 'free-library')}
                        </span>
                    </label>
                    {enableOccurrences && (
                        <p className="text-sm fl-text-muted mt-1 ml-6">
                            {__(
                                'You will add dates and videos for each recording in the next step.',
                                'free-library',
                            )}
                        </p>
                    )}
                </div>
            )}

            {formData.is_recommendation && (
                <RecommendationKindFields
                    values={formData}
                    onChange={(patch) => setFormData((current) => ({ ...current, ...patch }))}
                />
            )}

            {/* Personal reasons belong only to community recommendations. */}
            {formData.is_recommendation && formData.recommendation_kind !== 'editorial' && (
                <div className="pt-6 border-t fl-border-border mt-6 animate-fade-in">
                    <label
                        htmlFor={recommendationReasonId}
                        className="block font-bold mb-1 fl-text-text"
                    >
                        {__('Why do you recommend this?', 'free-library')}{' '}
                        <span className="fl-text-muted font-normal ml-1">
                            ({__('Optional', 'free-library')})
                        </span>
                    </label>
                    <textarea
                        id={recommendationReasonId}
                        value={formData.submission_reason}
                        onChange={({ target: { value } }) =>
                            setFormData((current) => ({ ...current, submission_reason: value }))
                        }
                        className="w-full p-3 border fl-border-control-border rounded shadow-sm focus:fl-ring-focus focus:fl-border-focus"
                        rows={3}
                        placeholder={__(
                            'Share why this resource is valuable to the community...',
                            'free-library',
                        )}
                    />
                    <p className="text-xs fl-text-muted mt-1">
                        {__(
                            'This note will be displayed publicly with your profile photo in the recommendation box.',
                            'free-library',
                        )}
                    </p>
                </div>
            )}
        </div>
    );
}

export default DetailsStep;
