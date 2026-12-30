/** What somebody needs in order to log in, shown once. */
import { useEffect, useId, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { ReachNote } from '../ui/ReachNote';
import { primaryButtonClass, secondaryButtonClass } from '../ui/buttonStyles';
import { handOver } from './passwords';

export default function HandOver({
    name,
    login,
    password,
    address,
    onDone,
}: {
    name: string;
    login: string;
    password: string;
    /** Where one logs in. */
    address: string;
    onDone: () => void;
}) {
    const id = useId();
    const field = useRef<HTMLTextAreaElement>(null);
    const [said, setSaid] = useState('');
    useEffect(() => field.current?.focus(), []);
    const copy = async () => {
        try {
            await navigator.clipboard.writeText(field.current!.value);
            setSaid(__('Copied.', 'free-library'));
        } catch {
            field.current?.select();
            setSaid(
                __(
                    'Could not copy. The text is selected, so you can copy it yourself.',
                    'free-library',
                ),
            );
        }
    };
    return (
        <div className="mb-6 mt-3 max-w-2xl rounded fl-bg-info-surface p-4">
            <label htmlFor={id} className="block text-sm font-semibold fl-text-text">
                {sprintf(
                    /* translators: %s: name of a person. */
                    __('Pass this on to %s. The password is not shown again.', 'free-library'),
                    name,
                )}
            </label>
            <textarea
                ref={field}
                id={id}
                readOnly
                rows={3}
                value={handOver(address, login, password)}
                onFocus={(event) => event.target.select()}
                className="mt-2 w-full rounded border fl-border-control-border fl-bg-surface p-3 text-sm fl-text-text"
            />
            <div className="mt-2 flex flex-wrap gap-2">
                <button type="button" className={primaryButtonClass} onClick={() => void copy()}>
                    {__('Copy', 'free-library')}
                </button>
                <button type="button" className={secondaryButtonClass} onClick={onDone}>
                    {__('Done', 'free-library')}
                </button>
            </div>
            <p role="status" className="my-2 text-xs fl-text-muted empty:my-1">
                {said}
            </p>
            <ReachNote url={address} />
        </div>
    );
}
