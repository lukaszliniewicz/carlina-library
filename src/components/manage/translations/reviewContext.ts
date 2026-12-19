/**
 * What every Translations view shares: the provider's client and summary, the person,
 * and moving between views on Manage's own address.
 */
import { createContext, useContext } from '@wordpress/element';
import type { MutableRefObject } from 'react';
import type { ConfirmOptions } from '../../../contexts/NotificationsContext';
import type { ReviewClient } from './reviewClient';
import type { ReviewView } from './reviewRoute';
import type { ReviewCounts, ReviewSummary, SummaryKind, SummaryLanguage } from './reviewTypes';

export interface GoOptions {
    /** The line the next view shows in its status line: what just happened. */
    status?: string;
    replace?: boolean;
    /** Skip the question asked before unsaved corrections are left behind. */
    force?: boolean;
}

export interface ReviewContextValue {
    client: ReviewClient;
    summary: ReviewSummary;
    loginUrl: string;
    /** The line carried to this view by the act that opened it. */
    status: string;
    go: (view: ReviewView, options?: GoOptions) => Promise<boolean>;
    href: (view: ReviewView) => string;
    /** The question asked before leaving: a function answering whether text is unsaved. */
    setGuard: (guard: (() => boolean) | null) => void;
    /** Says whether unsaved text is on the screen, so Manage arms its leave guard. */
    setUnsaved: (unsaved: boolean) => void;
    /** Read the summary again, after an act changed the counts. */
    refresh: () => void;
    /** Whether the view changed inside the tab, so its heading takes focus once ready. */
    moved: MutableRefObject<boolean>;
    confirm: (options: ConfirmOptions) => Promise<boolean>;
}

export const ReviewContext = createContext<ReviewContextValue | null>(null);

export function useReview(): ReviewContextValue {
    const value = useContext(ReviewContext);
    if (!value) throw new Error('useReview must be used inside the Translations tab');
    return value;
}

/** The languages the person may read, in the provider's order. */
export const languagesOf = (summary: ReviewSummary) =>
    summary.languages.map((entry) => entry.language);

/** The summary's entry for one language, or null. */
export const entryFor = (summary: ReviewSummary, language: string | null) =>
    summary.languages.find((entry) => entry.language === language) ?? null;

/** Counts added over several kinds, with `all` the total. */
export function addCounts(kinds: SummaryKind[]): ReviewCounts & { all: number } {
    const total = {
        all: 0,
        missing: 0,
        to_review: 0,
        reviewed: 0,
        source_changed: 0,
        has_draft: 0,
        submitted: 0,
        suggestions: 0,
    };
    for (const kind of kinds) {
        total.all += kind.total;
        for (const name of Object.keys(kind.counts) as (keyof ReviewCounts)[])
            total[name] += kind.counts[name];
    }
    return total;
}

const hasWorkInLanguage = (entry: SummaryLanguage) => {
    const counts = addCounts(entry.kinds);
    return hasWork(counts);
};

/**
 * Whether any queue state still waits for someone: to review, not
 * translated, handed in or English changed. The summary, the queue and the
 * start language all ask this one question.
 */
export const hasWork = (counts: ReviewCounts): boolean =>
    counts.to_review + counts.missing + counts.submitted + counts.source_changed > 0;

/**
 * The language the start opens in: the interface language when it holds something to
 * review, else the first that does, else the interface language or the first.
 */
export function startLanguage(summary: ReviewSummary, interfaceTag: string): string | null {
    const primary = interfaceTag.split('-')[0]?.toLowerCase() ?? '';
    const own = summary.languages.find((entry) => entry.language.toLowerCase() === primary) ?? null;
    return (
        [own, ...summary.languages].find((entry) => entry && hasWorkInLanguage(entry))?.language ??
        own?.language ??
        summary.languages[0]?.language ??
        null
    );
}
