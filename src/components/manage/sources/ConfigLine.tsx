/** A line for wp-config.php, with what it is for, that can be copied. */
import { __ } from '@wordpress/i18n';
import type { ReactNode } from 'react';
import { useNotifications } from '../../../contexts/NotificationsContext';
import { secondaryButtonClass } from '../../ui/buttonStyles';

export function ConfigLine({ line, children }: { line: string; children: ReactNode }) {
    const { notify } = useNotifications();
    const copy = async () => {
        try {
            await navigator.clipboard.writeText(line);
            notify(__('Copied.', 'free-library'), 'success');
        } catch {
            notify(
                __('Copying did not work. Select the line and copy it.', 'free-library'),
                'error',
            );
        }
    };
    return (
        <div className="max-w-2xl text-sm fl-text-text">
            {children}
            <pre className="mt-3 overflow-x-auto rounded-md border p-3 text-sm fl-border-border fl-bg-sunken fl-text-text">
                <code>{line}</code>
            </pre>
            <button type="button" className={`${secondaryButtonClass} mt-3`} onClick={copy}>
                {__('Copy the line', 'free-library')}
            </button>
        </div>
    );
}
