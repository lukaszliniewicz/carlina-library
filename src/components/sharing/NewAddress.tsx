/** An address with a secret in it, shown once: to copy now or never. */
import { useEffect, useId, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { primaryButtonClass } from '../ui/buttonStyles';
import { ReachNote } from '../ui/ReachNote';

export const inputClass =
    'min-h-[44px] w-full rounded border fl-border-control-border fl-bg-surface px-3 text-sm fl-text-text';

export function NewAddress({ label, url }: { label: string; url: string }) {
    const id = useId();
    const address = useRef<HTMLInputElement>(null);
    const [said, setSaid] = useState('');
    useEffect(() => {
        setSaid('');
        address.current?.select();
    }, [url]);
    const copy = async () => {
        try {
            await navigator.clipboard.writeText(url);
            setSaid(__('Copied.', 'free-library'));
        } catch {
            address.current?.select();
            setSaid(
                __(
                    'Could not copy. The link is selected, so you can copy it yourself.',
                    'free-library',
                ),
            );
        }
    };
    return (
        <div className="mt-3 rounded fl-bg-info-surface p-3">
            <label htmlFor={id} className="block text-sm font-semibold fl-text-text">
                {label}
            </label>
            <div className="mt-2 flex gap-2">
                <input
                    ref={address}
                    id={id}
                    readOnly
                    value={url}
                    onFocus={(event) => event.target.select()}
                    className={`${inputClass} min-w-0 flex-1`}
                />
                <button type="button" onClick={() => void copy()} className={primaryButtonClass}>
                    {__('Copy', 'free-library')}
                </button>
            </div>
            <p role="status" className="m-0 mt-1 text-xs fl-text-muted">
                {said}
            </p>
            <ReachNote url={url} />
        </div>
    );
}
