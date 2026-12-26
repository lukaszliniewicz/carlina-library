/** Why a library may publish a work, as an editor stated it once for the item (ADR-0209). */
import { __, sprintf } from '@wordpress/i18n';
import { isRecord } from '../utils/records';

export type Basis = 'public_domain' | 'own' | 'permission';

export interface Rights {
    basis: Basis;
    /** Who gave permission. */
    from: string;
    /** When, in the editor's own words. */
    date: string;
    note: string;
}

/** The same while it is being filled in. */
export interface RightsDraft extends Omit<Rights, 'basis'> {
    basis: Basis | '';
}

export const RIGHTS_LIMITS = { from: 300, date: 50, note: 500 } as const;
export const noRights = (): RightsDraft => ({ basis: '', from: '', date: '', note: '' });

const text = (value: unknown): string => (typeof value === 'string' ? value : '');

/** A statement that cannot be read counts as none. */
export function readRights(value: unknown): Rights | null {
    if (!isRecord(value)) return null;
    const { basis } = value;
    if (basis !== 'public_domain' && basis !== 'own' && basis !== 'permission') return null;
    return { basis, from: text(value.from), date: text(value.date), note: text(value.note) };
}

export const isStated = (draft: RightsDraft): draft is Rights =>
    draft.basis === 'public_domain' ||
    draft.basis === 'own' ||
    (draft.basis === 'permission' && draft.from.trim() !== '');

/** What goes to the server: only a permission has somebody who gave it, and a day. */
export const rightsPayload = (draft: RightsDraft): RightsDraft => ({
    basis: draft.basis,
    from: draft.basis === 'permission' ? draft.from.trim() : '',
    date: draft.basis === 'permission' ? draft.date.trim() : '',
    note: draft.basis === '' ? '' : draft.note.trim(),
});

export const sameRights = (one: RightsDraft, other: RightsDraft): boolean =>
    JSON.stringify(rightsPayload(one)) === JSON.stringify(rightsPayload(other));

/** The statement as readers see it. */
export function rightsSentence({ basis, from, date, note }: Rights): string {
    let sentence: string = __('In the public domain', 'free-library');
    if (basis === 'own') sentence = __('Held by this library', 'free-library');
    else if (basis === 'permission' && date)
        sentence = sprintf(
            /* translators: 1: person or organisation, 2: date as an editor wrote it. */
            __('Published with permission from %1$s (%2$s)', 'free-library'),
            from,
            date,
        );
    else if (basis === 'permission')
        /* translators: %s: person or organisation. */
        sentence = sprintf(__('Published with permission from %s', 'free-library'), from);
    return note ? `${sentence}. ${note}` : sentence;
}
