/** Library Doctor as search parameters on Manage's own address: `&check=&item=&drafts=&page=`. */
import type { Check, Scope } from './doctorClient';
import { CHECKS } from './doctorWords';

export interface DoctorQuery extends Scope {
    /** Null for the overview. */
    check: Check | null;
    page: number;
}

/** What this tab adds to the keys that other tabs have too. */
export const DOCTOR_KEYS = ['check', 'item', 'drafts'];

const NUMBER = /^[1-9][0-9]{0,9}$/;

export function readDoctorQuery(params: URLSearchParams): DoctorQuery {
    const check = params.get('check') ?? '';
    const item = params.get('item') ?? '';
    const page = params.get('page') ?? '';
    return {
        check: Object.hasOwn(CHECKS, check) ? (check as Check) : null,
        item: NUMBER.test(item) ? Number(item) : 0,
        drafts: params.get('drafts') === '1',
        page: NUMBER.test(page) ? Number(page) : 1,
    };
}

export function doctorParams(before: URLSearchParams, query: DoctorQuery): URLSearchParams {
    const next = new URLSearchParams(before);
    for (const key of [...DOCTOR_KEYS, 'page']) next.delete(key);
    if (query.check) next.set('check', query.check);
    if (query.item) next.set('item', String(query.item));
    if (query.drafts) next.set('drafts', '1');
    if (query.check && query.page > 1) next.set('page', String(query.page));
    return next;
}
