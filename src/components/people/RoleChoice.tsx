/** Choosing what somebody can do, each role with what it allows. */
import { useId } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { roles } from '../invitations/invitationWords';
import type { Role } from '../invitations/invitationsClient';

export default function RoleChoice({
    value,
    onChange,
    titled = false,
}: {
    /** Null while none is chosen: an account can have lost its role. */
    value: Role | null;
    onChange: (role: Role) => void;
    /** A title above already says what is chosen here. */
    titled?: boolean;
}) {
    const id = useId();
    return (
        <fieldset className="mx-0 min-w-0 border-0 p-0">
            <legend className={titled ? 'sr-only' : 'p-0 text-sm font-semibold fl-text-text'}>
                {__('What can they do?', 'free-library')}
            </legend>
            {roles().map((each) => (
                <div key={each.role} className="mt-2 flex items-start gap-2 text-sm">
                    <input
                        id={`${id}-${each.role}`}
                        type="radio"
                        name={`${id}-role`}
                        className="mt-0.5 shrink-0"
                        aria-describedby={`${id}-${each.role}-can`}
                        checked={value === each.role}
                        onChange={() => onChange(each.role)}
                    />
                    <div>
                        <label
                            htmlFor={`${id}-${each.role}`}
                            className="font-semibold fl-text-text"
                        >
                            {each.label}
                        </label>
                        <p id={`${id}-${each.role}-can`} className="m-0 fl-text-muted">
                            {each.can}
                        </p>
                    </div>
                </div>
            ))}
        </fieldset>
    );
}
