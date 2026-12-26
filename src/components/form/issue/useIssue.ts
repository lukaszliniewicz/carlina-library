import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import type { Dispatch, SetStateAction } from 'react';
import { useSettings } from '../../../contexts/SettingsContext';
import { SourcesError } from '../../manage/sources/sourcesTransport';
import type { ItemFormState } from '../useItemSave';
import { readIssue, type IssueRead } from './issueRead';
import { NOTHING, sharedBy, takeOver, takeOverCategories } from './takeOver';

/** Long enough to type a number to its end. */
const PAUSE = 400;

export interface Issue {
    /** The periodical, once it was read. Null for somebody who may not edit it. */
    readonly periodical: IssueRead['periodical'] | null;
    /** Whether this form started with what the periodical has. */
    readonly takenOver: boolean;
    readonly suggestedTitle: string;
    readonly sameNumber: IssueRead['same_number'];
    readonly failed: boolean;
    readonly retry: () => void;
}

const NONE: IssueRead['same_number'] = { total: 0, issues: [] };

/** An issue in the form: it takes over what it shares, once, and says when its number is there already. */
export function useIssue({
    isIssue,
    itemId,
    bound,
    formData,
    setFormData,
    setSelectedCategories,
}: {
    isIssue: boolean;
    /** Null for a new item. */
    itemId: number | null;
    bound: boolean;
    formData: ItemFormState;
    setFormData: Dispatch<SetStateAction<ItemFormState>>;
    setSelectedCategories: Dispatch<SetStateAction<number[]>>;
}): Issue | null {
    const { rest_url: restUrl = '', rest_nonce: nonce = '' } = useSettings();
    const periodical = isIssue ? Number(formData.parent_id) || 0 : 0;
    const question = JSON.stringify({
        periodical,
        volume: formData.part_detail_1,
        number: formData.part_detail_2,
        date: formData.date_display,
        except: itemId ?? 0,
    });
    const [answer, setAnswer] = useState<{ question: string; read: IssueRead } | null>(null);
    // The periodical that could not be read, or 0.
    const [failed, setFailed] = useState(0);
    const [attempt, setAttempt] = useState(0);
    const asked = useRef(0);

    useEffect(() => {
        if (!periodical || !restUrl) return;
        let wanted = true;
        const wait = asked.current === periodical ? PAUSE : 0;
        asked.current = periodical;
        const timer = setTimeout(() => {
            readIssue({ rest_url: restUrl, rest_nonce: nonce }, JSON.parse(question))
                .then((read) => {
                    if (!wanted) return;
                    setAnswer({ question, read });
                    setFailed(0);
                })
                .catch((error: unknown) => {
                    if (!wanted) return;
                    // Somebody who may not edit the periodical gets no answer, and needs none.
                    setFailed(
                        error instanceof SourcesError && error.code === 'issue_periodical_not_found'
                            ? 0
                            : periodical,
                    );
                });
        }, wait);
        return () => {
            wanted = false;
            clearTimeout(timer);
        };
    }, [periodical, question, restUrl, nonce, attempt]);

    const read = answer && answer.read.periodical.id === periodical ? answer.read : null;
    const taken = useRef({ from: 0, what: NOTHING });
    const [takenFrom, setTakenFrom] = useState(0);
    useEffect(() => {
        if (itemId !== null || !read || taken.current.from === read.periodical.id) return;
        const before = taken.current.what;
        const next = sharedBy(read);
        taken.current = { from: read.periodical.id, what: next };
        setTakenFrom(read.periodical.id);
        setFormData((form) => takeOver(form, before, next, bound));
        setSelectedCategories((chosen) => takeOverCategories(chosen, before, next));
    }, [itemId, read, bound, setFormData, setSelectedCategories]);

    const retry = useCallback(() => {
        setFailed(0);
        setAttempt((previous) => previous + 1);
    }, []);

    if (!isIssue) return null;
    const current = answer?.question === question ? read : null;
    return {
        periodical: read?.periodical ?? null,
        takenOver: read !== null && takenFrom === read.periodical.id,
        suggestedTitle: current?.suggested_title ?? '',
        sameNumber: current?.same_number ?? NONE,
        failed: periodical > 0 && failed === periodical,
        retry,
    };
}
