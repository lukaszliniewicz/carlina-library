import { __ } from '@wordpress/i18n';
import Modal from '../Modal';
import { isApplePlatform } from '../../utils/platform';

const Keys = ({ keys }: { keys: readonly string[] }) => (
    <span className="flex shrink-0 items-center gap-1">
        {keys.map((key) => (
            <kbd
                key={key}
                className="inline-flex h-7 min-w-7 items-center justify-center rounded border fl-border-control-border fl-bg-sunken px-1.5 font-sans text-xs font-semibold leading-none fl-text-text"
            >
                {key}
            </kbd>
        ))}
    </span>
);

/** The reader's keys, for people who prefer the keyboard. */
export const ReaderShortcutsDialog = ({
    open,
    onClose,
    format,
}: {
    open: boolean;
    onClose: () => void;
    format: 'pdf' | 'epub';
}) => {
    const mod = isApplePlatform() ? '⌘' : 'Ctrl';
    const rows: { keys: string[]; label: string }[] = [
        { keys: ['←', '→'], label: __('Previous or next page', 'free-library') },
        { keys: [mod, 'F'], label: __('Search the book', 'free-library') },
        { keys: ['B'], label: __('Bookmark this place', 'free-library') },
        { keys: ['N'], label: __('Add a note here', 'free-library') },
        { keys: ['S'], label: __('Show or hide the side panel', 'free-library') },
        { keys: ['F'], label: __('Full screen', 'free-library') },
        ...(format === 'pdf'
            ? [
                  { keys: [mod, '+'], label: __('Zoom in', 'free-library') },
                  { keys: [mod, '−'], label: __('Zoom out', 'free-library') },
                  { keys: [mod, '0'], label: __('Reset zoom', 'free-library') },
              ]
            : []),
        { keys: ['Esc'], label: __('Close a panel or menu', 'free-library') },
        { keys: ['?'], label: __('This list', 'free-library') },
    ];
    return (
        <Modal title={__('Keyboard shortcuts', 'free-library')} isOpen={open} onClose={onClose}>
            <dl className="m-0 grid gap-0">
                {rows.map((row) => (
                    <div
                        key={row.label}
                        className="flex items-center justify-between gap-6 border-b fl-border-border py-2 last:border-b-0"
                    >
                        <dt className="text-sm fl-text-text">{row.label}</dt>
                        <dd className="m-0">
                            <Keys keys={row.keys} />
                        </dd>
                    </div>
                ))}
            </dl>
        </Modal>
    );
};
