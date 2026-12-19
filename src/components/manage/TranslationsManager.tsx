/**
 * The Translations tab in Manage: the Library's own translation review screens
 * (contract v1, ui/anatomy.md sections 3 and 7). Its views are further search
 * parameters on Manage's address (reviewRoute.ts); every request goes to the Library's
 * provider with the person's own session, and the provider decides each one again.
 */
import { useCallback, useEffect, useMemo, useRef, useState } from '@wordpress/element';
import type { MutableRefObject } from 'react';
import { useHref, useLocation, useSearchParams } from 'react-router-dom';
import { useNotifications } from '../../contexts/NotificationsContext';
import { useSettings } from '../../contexts/SettingsContext';
import { codeOf, createReviewClient } from './translations/reviewClient';
import {
    ReviewContext,
    entryFor,
    startLanguage,
    type GoOptions,
    type ReviewContextValue,
} from './translations/reviewContext';
import { Failure, Loading } from './translations/reviewParts';
import { placeOf, readView, viewParams, type ReviewView } from './translations/reviewRoute';
import type { ReviewSummary } from './translations/reviewTypes';
import { interfaceLang, own, word } from './translations/reviewWords';
import { ReviewItem } from './translations/ReviewItem';
import { ReviewPeople } from './translations/ReviewPeople';
import { ReviewQueue } from './translations/ReviewQueue';
import { ReviewStart } from './translations/ReviewStart';
import { ReviewVersion, ReviewVersions } from './translations/ReviewVersions';

interface Props {
    /**
     * Set to the question Manage asks before it changes tab: it answers whether the tab may
     * be left, asking first when corrections are not saved.
     */
    leaveGuard?: MutableRefObject<(() => Promise<boolean>) | null>;
    /** Told when unsaved corrections appear or go, so Manage arms its leave guard then. */
    onDirtyChange?: (dirty: boolean) => void;
}

const TranslationsManager = ({ leaveGuard, onDirtyChange }: Props) => {
    const settings = useSettings();
    const { confirm } = useNotifications();
    const [params, setParams] = useSearchParams();
    const location = useLocation();
    const base = useHref({ pathname: location.pathname });
    const client = useMemo(
        () =>
            createReviewClient({
                rest_url: settings.rest_url,
                rest_nonce: settings.rest_nonce,
                rest_base: settings.translation_review?.rest_base,
            }),
        [settings.rest_url, settings.rest_nonce, settings.translation_review?.rest_base],
    );
    const [summary, setSummary] = useState<{
        ready: boolean;
        error: string | null;
        value: ReviewSummary | null;
    }>({ ready: false, error: null, value: null });
    const [attempt, setAttempt] = useState(0);
    const guard = useRef<(() => boolean) | null>(null);
    const moved = useRef(false);
    const dirty = useRef(false);
    const setUnsaved = useCallback(
        (next: boolean) => {
            if (dirty.current === next) return;
            dirty.current = next;
            onDirtyChange?.(next);
        },
        [onDirtyChange],
    );
    useEffect(() => () => onDirtyChange?.(false), [onDirtyChange]);

    useEffect(() => {
        let live = true;
        setSummary({ ready: false, error: null, value: null });
        client.summary().then(
            (value) => live && setSummary({ ready: true, error: null, value }),
            (error: unknown) =>
                live && setSummary({ ready: true, error: codeOf(error), value: null }),
        );
        return () => {
            live = false;
        };
    }, [client, attempt]);

    const refresh = useCallback(() => {
        client.summary().then(
            (value) => setSummary({ ready: true, error: null, value }),
            () => undefined,
        );
    }, [client]);

    /** Whether unsaved corrections may be left: asks first when there are some. */
    const mayLeave = useCallback(async () => {
        if (!guard.current?.()) return true;
        const leave = await confirm({
            message: own.leave(),
            confirmLabel: own.discardChanges(),
            destructive: true,
        });
        // Consent is spent here: a click replayed after it must not ask again.
        if (leave) guard.current = null;
        return leave;
    }, [confirm]);

    useEffect(() => {
        if (!leaveGuard) return undefined;
        leaveGuard.current = mayLeave;
        return () => {
            leaveGuard.current = null;
        };
    }, [leaveGuard, mayLeave]);

    const go = useCallback(
        async (view: ReviewView, options: GoOptions = {}) => {
            if (!options.force && !(await mayLeave())) return false;
            guard.current = null;
            moved.current = true;
            setParams(viewParams(view, params), {
                replace: options.replace ?? false,
                state: options.status ? { reviewStatus: options.status } : null,
            });
            if (!options.replace) window.scrollTo(0, 0);
            return true;
        },
        [mayLeave, params, setParams],
    );

    const href = useCallback(
        (view: ReviewView) => `${base}?${viewParams(view, params).toString()}`,
        [base, params],
    );

    const setGuard = useCallback((next: (() => boolean) | null) => {
        guard.current = next;
    }, []);

    const state = location.state as { reviewStatus?: unknown } | null;
    const status = typeof state?.reviewStatus === 'string' ? state.reviewStatus : '';

    if (!summary.ready) return <Loading />;
    if (summary.error || !summary.value)
        return (
            <div className="iarf-review fl-review">
                <Failure
                    code={summary.error || 'unknown'}
                    onRetry={() => setAttempt((count) => count + 1)}
                    back={false}
                />
            </div>
        );

    const value: ReviewContextValue = {
        client,
        summary: summary.value,
        loginUrl: settings.login_url || '',
        status,
        go,
        href,
        setGuard,
        setUnsaved,
        refresh,
        moved,
        confirm,
    };
    const view = readView(params);
    const language = view.language ?? startLanguage(summary.value, interfaceLang());
    const known = entryFor(summary.value, language) !== null;
    const place = placeOf(view);
    const key = `${view.name}|${params.toString()}`;

    let screen;
    if (!language) screen = <p className="iarf-review-empty">{word('Nothing here.')}</p>;
    else if (!known) screen = <Failure code="review_language_unknown" />;
    else if (view.name === 'item')
        screen = <ReviewItem key={key} language={language} itemRef={view.ref} place={place} />;
    else if (view.name === 'history' && view.version !== null)
        screen = (
            <ReviewVersion
                key={key}
                language={language}
                itemRef={view.ref}
                place={place}
                id={view.version}
            />
        );
    else if (view.name === 'history')
        screen = <ReviewVersions key={key} language={language} itemRef={view.ref} place={place} />;
    else if (view.name === 'people')
        screen = <ReviewPeople key={key} language={language} page={view.page} />;
    else if (view.name === 'queue')
        screen = <ReviewQueue key={key} language={language} place={place} />;
    else screen = <ReviewStart key={key} language={language} />;

    return (
        <ReviewContext.Provider value={value}>
            <div className="iarf-review fl-review">{screen}</div>
        </ReviewContext.Provider>
    );
};

export default TranslationsManager;
