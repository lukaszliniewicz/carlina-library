/** Choosing files to delete or to move: all of a page at once, and what has been chosen so far. */
import type { Ref } from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import { dangerButtonClass, quietButtonClass, secondaryButtonClass } from '../../ui/buttonStyles';
import { count, size } from '../sources/sourceWords';
import type { StoredFile } from './filesClient';

/** The chosen files by id. They stay chosen while pages are turned. */
export type Chosen = ReadonlyMap<number, StoredFile>;
/** What files are chosen for. */
export type Purpose = 'delete' | 'move';

export function ChoosePage({
    purpose,
    files,
    chosen,
    disabled,
    onChange,
}: {
    purpose: Purpose;
    /** The files of this page that can be chosen. */
    files: StoredFile[];
    chosen: Chosen;
    disabled: boolean;
    onChange: (chosen: Chosen) => void;
}) {
    if (!files.length) return null;
    const whole = files.every((file) => chosen.has(file.id));
    const number = count(files.length);
    const label =
        purpose === 'move'
            ? sprintf(
                  /* translators: %s: number of files. */
                  _n(
                      'Select the %s file on this page that can be moved',
                      'Select the %s files on this page that can be moved',
                      files.length,
                      'free-library',
                  ),
                  number,
              )
            : sprintf(
                  /* translators: %s: number of files. */
                  _n(
                      'Select the %s file on this page that can be deleted',
                      'Select the %s files on this page that can be deleted',
                      files.length,
                      'free-library',
                  ),
                  number,
              );
    return (
        <label
            htmlFor="fl-files-page"
            className="mt-2 inline-flex min-h-[44px] cursor-pointer items-center gap-3 text-sm fl-text-text"
        >
            <input
                id="fl-files-page"
                type="checkbox"
                checked={whole}
                disabled={disabled}
                onChange={() => {
                    const next = new Map(chosen);
                    for (const file of files)
                        if (whole) next.delete(file.id);
                        else next.set(file.id, file);
                    onChange(next);
                }}
            />
            {label}
        </label>
    );
}

export function ChosenBar({
    button,
    purpose,
    chosen,
    onGo,
    onClear,
}: {
    button: Ref<HTMLButtonElement>;
    purpose: Purpose;
    chosen: Chosen;
    /** Ask before anything happens. */
    onGo: () => void;
    onClear: () => void;
}) {
    if (!chosen.size) return null;
    const bytes = [...chosen.values()].reduce((sum, file) => sum + (file.size ?? 0), 0);
    return (
        <div
            role="region"
            aria-label={__('Selected files', 'free-library')}
            className="sticky bottom-0 z-10 flex flex-wrap items-center gap-3 border-t py-3 fl-border-border fl-bg-surface"
        >
            <p aria-live="polite" className="m-0 me-2 text-sm font-bold fl-text-text">
                {sprintf(
                    /* translators: 1: number of files, 2: their size, as in "3 MB". */
                    _n('%1$s selected, %2$s', '%1$s selected, %2$s', chosen.size, 'free-library'),
                    count(chosen.size),
                    size(bytes),
                )}
            </p>
            <button
                ref={button}
                type="button"
                className={purpose === 'move' ? secondaryButtonClass : dangerButtonClass}
                onClick={onGo}
            >
                {purpose === 'move'
                    ? __('Move…', 'free-library')
                    : __('Delete for good…', 'free-library')}
            </button>
            <button type="button" className={quietButtonClass} onClick={onClear}>
                {__('Clear', 'free-library')}
            </button>
        </div>
    );
}
