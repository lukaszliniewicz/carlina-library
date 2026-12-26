import { __ } from '@wordpress/i18n';
import {
    CERTAINTIES,
    certaintyLabel,
    schemeLabel,
    SCHEMES,
    type Certainty,
    type Scheme,
} from '../../utils/authorCertainty';
import type { AuthorProfileDraft } from './authorProfileDraft';

const meaning = (value: Certainty): string =>
    ({
        printed: __('Only the name in the book is known.', 'free-library'),
        probable: __('Probably this person. The note says why.', 'free-library'),
        confirmed: __('It is known who this is.', 'free-library'),
    })[value];

type Fields = Pick<
    AuthorProfileDraft,
    'entityType' | 'certainty' | 'certaintyNote' | 'identifiers'
>;

/** Who this is, how sure that is, and where else the person is recorded. For editors. */
export default function AuthorIdentityFields({
    draft,
    wrong,
    onChange,
}: {
    draft: Fields;
    /** The register whose number was refused. */
    wrong: Scheme | null;
    onChange: (fields: Partial<Fields>) => void;
}) {
    const schemes = SCHEMES.filter(
        (scheme) =>
            // ORCID is for people only.
            scheme !== 'orcid' || draft.entityType === 'person' || draft.identifiers.orcid,
    );
    return (
        <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
            <fieldset className="m-0 border-0 p-0">
                <legend className="mb-2 w-full border-b p-0 pb-1 text-lg font-bold fl-text-text">
                    {__('Who this is', 'free-library')}
                </legend>
                {CERTAINTIES.map((value) => (
                    <label
                        key={value}
                        htmlFor={`edit-author-certainty-${value}`}
                        className="mb-1 grid cursor-pointer grid-cols-[auto_1fr] items-baseline gap-x-2 text-sm"
                    >
                        <input
                            id={`edit-author-certainty-${value}`}
                            type="radio"
                            name="edit-author-certainty"
                            checked={draft.certainty === value}
                            onChange={() => onChange({ certainty: value })}
                        />
                        <strong>{certaintyLabel(value)}</strong>
                        <span className="col-start-2 fl-text-muted">{meaning(value)}</span>
                    </label>
                ))}
                <label htmlFor="edit-author-certainty-note" className="mt-3 block text-sm">
                    {__('How is it known?', 'free-library')}
                </label>
                <textarea
                    id="edit-author-certainty-note"
                    rows={3}
                    maxLength={2000}
                    value={draft.certaintyNote}
                    onChange={(event) => onChange({ certaintyNote: event.target.value })}
                    className="mt-1 w-full rounded border p-2 text-sm fl-border-control-border"
                />
                <p className="m-0 text-sm fl-text-muted">
                    {__('Only editors see this and the note.', 'free-library')}
                </p>
            </fieldset>
            <fieldset className="m-0 border-0 p-0">
                <legend className="mb-2 w-full border-b p-0 pb-1 text-lg font-bold fl-text-text">
                    {__('Elsewhere', 'free-library')}
                </legend>
                {schemes.map((scheme) => {
                    const id = `edit-author-identifier-${scheme}`;
                    return (
                        <div key={scheme} className="mb-2">
                            <div className="flex items-center gap-2">
                                <label htmlFor={id} className="w-20 shrink-0 text-sm">
                                    {schemeLabel(scheme)}
                                </label>
                                <input
                                    id={id}
                                    type="text"
                                    value={draft.identifiers[scheme] ?? ''}
                                    aria-invalid={wrong === scheme || undefined}
                                    aria-describedby={
                                        wrong === scheme ? `${id}-wrong` : 'edit-author-elsewhere'
                                    }
                                    onChange={(event) =>
                                        onChange({
                                            identifiers: {
                                                ...draft.identifiers,
                                                [scheme]: event.target.value,
                                            },
                                        })
                                    }
                                    className="min-w-0 flex-1 rounded border p-2 text-sm fl-border-control-border"
                                />
                            </div>
                            {wrong === scheme && (
                                <p
                                    id={`${id}-wrong`}
                                    role="alert"
                                    className="m-0 mt-1 text-sm fl-text-danger"
                                >
                                    {__(
                                        'This is not a number of this register. Please check it for a typing mistake.',
                                        'free-library',
                                    )}
                                </p>
                            )}
                        </div>
                    );
                })}
                <p id="edit-author-elsewhere" className="m-0 text-sm fl-text-muted">
                    {__(
                        'Paste the address or the number. Readers and search engines get these links once the person is confirmed.',
                        'free-library',
                    )}
                </p>
            </fieldset>
        </div>
    );
}
