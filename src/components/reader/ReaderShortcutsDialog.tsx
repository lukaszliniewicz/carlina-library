import { useId, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import Modal from '../Modal';
import { isApplePlatform } from '../../utils/platform';
import { readReaderSingleKeys, saveReaderSingleKeys } from './readerPreferences';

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

interface Row {
    keys: string[];
    label: string;
}

const Rows = ({ rows }: { rows: readonly Row[] }) => (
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
    const id = useId();
    const [singleKeys, setSingleKeys] = useState(readReaderSingleKeys);
    const mod = isApplePlatform() ? '⌘' : 'Ctrl';
    const pdf = format === 'pdf';
    const always: Row[] = [
        { keys: ['←', '→'], label: __('Previous or next page', 'free-library') },
        { keys: [mod, 'F'], label: __('Search the book', 'free-library') },
        ...(pdf
            ? [
                  { keys: [mod, '+'], label: __('Zoom in', 'free-library') },
                  { keys: [mod, '−'], label: __('Zoom out', 'free-library') },
                  { keys: [mod, '0'], label: __('Reset zoom', 'free-library') },
              ]
            : []),
        { keys: ['Esc'], label: __('Close a panel, or clear a selection', 'free-library') },
    ];
    const single: Row[] = [
        { keys: ['D'], label: __('Display: theme, page and text', 'free-library') },
        {
            keys: ['+'],
            label: pdf ? __('Zoom in', 'free-library') : __('Larger text', 'free-library'),
        },
        {
            keys: ['−'],
            label: pdf ? __('Zoom out', 'free-library') : __('Smaller text', 'free-library'),
        },
        { keys: ['F'], label: __('Full screen', 'free-library') },
        { keys: ['C'], label: __('Contents', 'free-library') },
        { keys: ['M'], label: __('My notes', 'free-library') },
        { keys: ['S'], label: __('Show or hide the side panel', 'free-library') },
        ...(pdf ? [{ keys: ['G'], label: __('Go to page', 'free-library') }] : []),
        { keys: ['/'], label: __('Search the book', 'free-library') },
        { keys: ['B'], label: __('Bookmark this place', 'free-library') },
        { keys: ['N'], label: __('Add a note here', 'free-library') },
        {
            keys: ['H'],
            label: pdf
                ? __('Highlight the selected text', 'free-library')
                : __('Highlight the selected text, or turn the marker on or off', 'free-library'),
        },
        { keys: ['?'], label: __('This list', 'free-library') },
    ];
    return (
        <Modal title={__('Keyboard shortcuts', 'free-library')} isOpen={open} onClose={onClose}>
            <Rows rows={always} />
            <div className="mt-5 border-t pt-4 fl-border-control-border">
                <label htmlFor={`${id}-single`} className="flex cursor-pointer items-start gap-2">
                    <input
                        id={`${id}-single`}
                        type="checkbox"
                        className="mt-0.5 shrink-0"
                        checked={singleKeys}
                        aria-describedby={`${id}-help`}
                        onChange={(event) => {
                            saveReaderSingleKeys(event.target.checked);
                            setSingleKeys(event.target.checked);
                        }}
                    />
                    <span className="text-sm font-semibold fl-text-text">
                        {__('Use single keys too', 'free-library')}
                    </span>
                </label>
                <p id={`${id}-help`} className="mb-2 mt-1 ps-6 text-xs fl-text-muted">
                    {__(
                        'Switch them off if you dictate, or if letters you type by accident get in the way.',
                        'free-library',
                    )}
                </p>
                {singleKeys && <Rows rows={single} />}
            </div>
        </Modal>
    );
};
