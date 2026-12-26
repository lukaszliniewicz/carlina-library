import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import type { Dispatch, SetStateAction } from 'react';
import { useSettings } from '../../../contexts/SettingsContext';
import { SourcesError } from '../../manage/sources/sourcesTransport';
import type { ItemFormState } from '../useItemSave';
import { readIssue, type IssueRead } from './issueRead';
import { NOTHING, sharedBy, takeOver, takeOverCategories } from './takeOver';

/** Long enough to type a number to its end. */
const PAUSE = 400;
/** After this the form can be saved without an answer, and says that there was none. */
const PATIENCE = 15_000;

export interface Issue {
    /** The periodical, once it was read. Null for somebody who may not edit it. */
    readonly periodical: IssueRead['periodical'] | null;
    /** Whether this form started with what the periodical has. */
    readonly takenOver: boolean;
    /** A new issue whose periodical has not answered yet. Saved now, it would lack what it takes over. */
    readonly pending: boolean;
    readonly suggestedTitle: string;
    readonly sameNumber: IssueRead['same_number'];
    readonly failed: boolean;
    readonly retry: () => void;
}

/** Answers to somebody for whom there is nothing to take over. */
const REFUSALS = ['issue_periodical_not_found', 'issue_forbidden', 'issue_parent_not_periodical'];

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
    // The periodical that this person may not edit, or 0.
    const [refused, setRefused] = useState(0);
    const [attempt, setAttempt] = useState(0);
    const asked = useRef(0);

    useEffect(() => {
        if (!periodical || !restUrl) return;
        let wanted = true;
        const wait = asked.current === periodical ? PAUSE : 0;
        asked.current = periodical;
        let late: ReturnType<typeof setTimeout> | undefined;
        const timer = setTimeout(() => {
            late = setTimeout(() => setFailed(periodical), PATIENCE);
            readIssue({ rest_url: restUrl, rest_nonce: nonce }, JSON.parse(question))
                .then((read) => {
                    if (!wanted) return;
                    setAnswer({ question, read });
                    setFailed(0);
                })
                .catch((error: unknown) => {
                    if (!wanted) return;
                    // Somebody who may not edit the periodical gets no answer, and needs none.
                    const theirs = error instanceof SourcesError && REFUSALS.includes(error.code);
                    setRefused(theirs ? periodical : 0);
                    setFailed(theirs ? 0 : periodical);
                })
                .finally(() => clearTimeout(late));
        }, wait);
        return () => {
            wanted = false;
            clearTimeout(timer);
            clearTimeout(late);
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
        pending:
            itemId === null &&
            periodical > 0 &&
            restUrl !== '' &&
            ![takenFrom, failed, refused].includes(periodical),
        suggestedTitle: current?.suggested_title ?? '',
        sameNumber: current?.same_number ?? NONE,
        failed: periodical > 0 && failed === periodical,
        retry,
    };
}
