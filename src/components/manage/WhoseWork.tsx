/** Whose work a library presents (ADR-0224): somebody of the catalogue, or nobody. */
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import type { AuthorSelection } from '../../utils/authorRecords';
import AuthorPickerModal from '../modals/AuthorPickerModal';
import { secondaryButtonClass } from '../ui/buttonStyles';

/** Somebody who is there already has a number; a name alone makes a new entry when it is saved. */
export interface Presented {
    id: number;
    name: string;
}
export const NOBODY: Presented = { id: 0, name: '' };

export default function WhoseWork({
    id,
    value,
    disabled = false,
    onChange,
}: {
    id: string;
    value: Presented;
    disabled?: boolean;
    onChange: (next: Presented) => void;
}) {
    const [choosing, setChoosing] = useState(false);
    return (
        <div role="group" aria-labelledby={`${id}-label`} aria-describedby={`${id}-help`}>
            <p id={`${id}-label`} className="m-0 text-sm font-semibold">
                {__('Whose work the library presents', 'free-library')}
            </p>
            <div className="mt-2 flex flex-wrap items-center gap-3">
                <span className="min-w-0 break-words text-sm">
                    {value.name || __('Nobody in particular', 'free-library')}
                </span>
                <button
                    type="button"
                    className={secondaryButtonClass}
                    disabled={disabled}
                    onClick={() => setChoosing(true)}
                >
                    {value.name
                        ? __('Choose somebody else', 'free-library')
                        : __('Choose somebody', 'free-library')}
                </button>
                {value.name && (
                    <button
                        type="button"
                        className={secondaryButtonClass}
                        disabled={disabled}
                        onClick={() => onChange(NOBODY)}
                    >
                        {__('Nobody', 'free-library')}
                    </button>
                )}
            </div>
            <p id={`${id}-help`} className="m-0 mt-2 text-sm fl-text-muted">
                {__(
                    'For a library with the work of one person. Their photograph and the start of their biography stand above the catalogue, and the photograph beside the name of the library. Both come from their page under Authors.',
                    'free-library',
                )}
            </p>
            {choosing && (
                <AuthorPickerModal
                    isOpen
                    selectionScope="presented-person"
                    onClose={() => setChoosing(false)}
                    onSelect={(author: AuthorSelection) =>
                        onChange({ id: author.id, name: author.name })
                    }
                />
            )}
        </div>
    );
}
