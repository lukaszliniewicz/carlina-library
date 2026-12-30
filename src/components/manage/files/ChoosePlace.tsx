/** The places that a file can be stored in, with what each one means and why one cannot be used. */
import { __ } from '@wordpress/i18n';
import type { Destination, StorageAnswer } from './storageClient';

export const placeOf = (destination: Destination): string =>
    ({
        server: __('On this server', 'free-library'),
        google_drive: __('In Google Drive', 'free-library'),
        bucket: __('In an S3 bucket', 'free-library'),
        nextcloud: __('In a Nextcloud', 'free-library'),
    })[destination];

export const whatItMeans = (destination: Destination): string =>
    ({
        server: __(
            'Files that everybody may read lie in an open folder, all others in a private one.',
            'free-library',
        ),
        google_drive: __(
            'In the account that is connected. Files that everybody may read can be opened there by anyone who has the link.',
            'free-library',
        ),
        bucket: __(
            'With Amazon, Backblaze, Cloudflare or another provider, or on your own MinIO. The bucket stays private, and readers get every file through this site. The Library does not encrypt files there.',
            'free-library',
        ),
        nextcloud: __(
            'In a folder that the Library makes there, on a Nextcloud or another WebDAV server. Readers get every file through this site. The Library does not encrypt files there.',
            'free-library',
        ),
    })[destination];

export function ChoosePlace({
    legend,
    choices,
    chosen,
    disabled,
    onChange,
}: {
    legend: string;
    choices: StorageAnswer['choices'];
    chosen: Destination | null;
    disabled: boolean;
    onChange: (destination: Destination) => void;
}) {
    return (
        <fieldset className="m-0 border-0 p-0" disabled={disabled}>
            <legend className="sr-only">{legend}</legend>
            {choices.map(({ id, usable, why_not: whyNot }) => (
                <div key={id} className="border-t py-3 fl-border-border">
                    <label
                        htmlFor={`fl-store-${id}`}
                        className={`flex items-start gap-3 ${usable ? 'cursor-pointer' : ''}`}
                    >
                        <input
                            id={`fl-store-${id}`}
                            type="radio"
                            name="fl-store"
                            value={id}
                            disabled={!usable}
                            checked={chosen === id}
                            aria-describedby={`fl-store-${id}-help`}
                            onChange={() => onChange(id)}
                            className="mt-0.5 h-[18px] w-[18px] shrink-0"
                        />
                        <span className={`font-bold ${usable ? '' : 'fl-text-muted'}`}>
                            {placeOf(id)}
                        </span>
                    </label>
                    <div id={`fl-store-${id}-help`} className="ps-[30px]">
                        <p className="m-0 mt-1 fl-text-muted">{whatItMeans(id)}</p>
                        {whyNot && <p className="m-0 mt-1">{whyNot}</p>}
                    </div>
                </div>
            ))}
        </fieldset>
    );
}
