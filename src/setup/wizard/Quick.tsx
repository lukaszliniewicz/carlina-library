/** A library for one person: two questions and one button. What else a setup decides has one sensible answer here. */
import { useId } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
    primaryButtonClass,
    quietButtonClass,
    secondaryButtonClass,
} from '../../components/ui/buttonStyles';
import type { Answers } from './answers';
import { TextField } from './fields';
import { BookPlaces } from './Questions';

export function Quick({
    answers,
    change,
    nameError,
    page,
    working,
    onBack,
    onDetails,
    onRun,
}: {
    answers: Answers;
    change: (answers: Partial<Answers>) => void;
    nameError: string;
    /** Title of the page that shows the catalogue already. */
    page: string;
    working: boolean;
    /** Nothing where the library type cannot be changed any more. */
    onBack: (() => void) | null;
    onDetails: () => void;
    onRun: () => void;
}) {
    const id = useId();
    return (
        <form
            noValidate
            onSubmit={(event) => {
                event.preventDefault();
                onRun();
            }}
        >
            <div className="max-w-xl">
                <TextField
                    label={__('Name', 'free-library')}
                    value={answers.name}
                    error={nameError}
                    readOnly={working}
                    onChange={(name) => change({ name })}
                />
            </div>
            <h3 className="m-0 mt-8 mb-3 text-base font-bold fl-text-text">
                {__('Where are your books?', 'free-library')}
            </h3>
            <BookPlaces answers={answers} change={change} />
            <p id={`${id}-what`} className="m-0 mt-8 max-w-2xl text-sm fl-text-muted">
                {page
                    ? sprintf(
                          /* translators: %s: title of a page. */
                          __('The catalogue opens on the page “%s”.', 'free-library'),
                          page,
                      )
                    : __('The library gets a page of its own, “Catalogue”.', 'free-library')}{' '}
                {__(
                    'Visitors are asked to sign in and see no titles. Comments are off. You can change all of it later in Settings.',
                    'free-library',
                )}
            </p>
            <div className="mt-4 flex flex-wrap items-center gap-3">
                {onBack && (
                    <button
                        type="button"
                        className={secondaryButtonClass}
                        disabled={working}
                        onClick={onBack}
                    >
                        {__('Back', 'free-library')}
                    </button>
                )}
                <button
                    type="submit"
                    className={primaryButtonClass}
                    disabled={working}
                    aria-describedby={`${id}-what`}
                >
                    {working
                        ? __('Setting up…', 'free-library')
                        : __('Set up my library', 'free-library')}
                </button>
                <button
                    type="button"
                    className={quietButtonClass}
                    disabled={working}
                    onClick={onDetails}
                >
                    {__('Decide everything myself', 'free-library')}
                </button>
            </div>
        </form>
    );
}
