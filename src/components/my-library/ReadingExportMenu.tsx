import { useId, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import ActionPopover from '../ActionPopover';
import { secondaryButtonClass } from '../ui/buttonStyles';

interface ReadingExportMenuProps {
    /** Export the current filters, or the selection in selection mode. */
    onCopy: () => void | Promise<void>;
    onDownload: () => void | Promise<void>;
    disabled?: boolean;
    /** True briefly after a copy, while the copied confirmation shows. */
    copied?: boolean;
    /** Extra classes on the button, for the breakpoint it shows at. */
    buttonClassName?: string;
}

const menuItemClass =
    'flex min-h-[44px] w-full items-center px-4 text-start fl-text-text hover:fl-bg-sunken disabled:cursor-not-allowed disabled:opacity-60';

/** One Export button opening the download-or-copy choice for the notes list. */
export default function ReadingExportMenu({
    onCopy,
    onDownload,
    disabled = false,
    copied = false,
    buttonClassName,
}: ReadingExportMenuProps) {
    const [open, setOpen] = useState(false);
    const menuId = useId();
    const anchor = useRef<HTMLButtonElement>(null);
    const choose = (action: () => void | Promise<void>) => {
        setOpen(false);
        void action();
    };

    return (
        <>
            <button
                type="button"
                ref={anchor}
                aria-haspopup="dialog"
                aria-expanded={open}
                aria-controls={open ? menuId : undefined}
                disabled={disabled}
                onClick={() => setOpen((current) => !current)}
                className={[secondaryButtonClass, buttonClassName ?? ''].join(' ')}
            >
                {copied ? __('Copied', 'free-library') : __('Export', 'free-library')}
            </button>
            {open && (
                <ActionPopover
                    id={menuId}
                    label={__('Export', 'free-library')}
                    anchor={anchor}
                    onClose={() => setOpen(false)}
                >
                    <button
                        type="button"
                        disabled={disabled}
                        onClick={() => choose(onDownload)}
                        className={menuItemClass}
                    >
                        {__('Download as a file (.md)', 'free-library')}
                    </button>
                    <button
                        type="button"
                        disabled={disabled}
                        onClick={() => choose(onCopy)}
                        className={menuItemClass}
                    >
                        {__('Copy as text', 'free-library')}
                    </button>
                </ActionPopover>
            )}
        </>
    );
}
