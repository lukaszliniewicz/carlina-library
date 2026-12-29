import { __ } from '@wordpress/i18n';
import { secondaryButtonClass } from '../ui/buttonStyles';

export default function FoldersFailed({ onRetry }: { onRetry: () => void }) {
    return (
        <div role="alert" className="my-6 flex flex-wrap items-center gap-3">
            <span>{__('The folders could not be read.', 'free-library')}</span>
            <button type="button" onClick={onRetry} className={secondaryButtonClass}>
                {__('Try again', 'free-library')}
            </button>
        </div>
    );
}
