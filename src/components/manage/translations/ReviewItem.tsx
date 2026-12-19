/**
 * One item in one language (anatomy 3.5 and 3.11): the source text beside the translation,
 * corrections in place, and the acts the item's `can` allows. The provider decides every
 * request again; typed text is never lost to a refusal.
 */
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import type { KeyboardEvent as ReactKeyboardEvent } from 'react';
import { codeOf, ReviewRefusal } from './reviewClient';
import {
    acceptIntentBody,
    decisionSettled,
    discardIntentBody,
    intentBase,
    isEditable,
    isReviewing,
    itemActions,
    markReviewedIntentBody,
    publishIntentBody,
    returnIntentBody,
    saveIntentBody,
    submitIntentBody,
    suggestionDecisionBody,
    withdrawIntentBody,
    type IntentBody,
    type ItemAction,
    type SentPassage,
} from './reviewCalls';
import { useReview } from './reviewContext';
import { refusedPassages } from './reviewRead';
import { fromQueue, type QueuePlace, type ReviewView } from './reviewRoute';
import {
    Button,
    Dialog,
    Failure,
    Loading,
    Meta,
    Notice,
    SignInLink,
    ViewLink,
    ViewTitle,
    itemFacts,
    sameText,
    webHref,
} from './reviewParts';
import { PassageEditor, plainText, type PassageEditorElement } from './PassageEditor';
import { SuggestionAside, byLine } from './SuggestionAside';
import { appliedAfterPublish, asideId, suggestionsOf, waitingBeyond } from './reviewSuggestions';
import type { ReviewItem as Item, ReviewPassage, ReviewSuggestion } from './reviewTypes';
import {
    SIGNED_OUT,
    actor,
    day,
    interfaceLang,
    languageName,
    own,
    ownName,
    reasonWords,
    refusalWords,
    tx,
    word,
} from './reviewWords';
import { useRootScrollPadding } from './useRootScrollPadding';
import { directionOf } from './reviewDirection';

/** The text a passage starts from: the saved draft, else the live text. */
const baseline = (passage: ReviewPassage) => passage.working ?? passage.live ?? '';

/** Kept text for a passage: an `html` passage's words without markup, so pasting brings no tags. */
const keptText = (format: string, text: string) =>
    format === 'html' ? plainText('html', text) : text;

/** Ctrl+Enter (Command+Enter on a Mac) does what the filled button offers. */
const isGo = (event: KeyboardEvent) =>
    event.key === 'Enter' &&
    (event.ctrlKey || event.metaKey) &&
    !event.altKey &&
    !event.shiftKey &&
    !event.repeat &&
    !event.isComposing &&
    event.keyCode !== 229;

interface Note {
    reason: string | null;
    kept: string | null;
    error: boolean;
}

/** A person's note on a hand-in or a sending back, in the language of the translation. */
function NoteLine({ note, lang }: { note: string; lang: string }) {
    return <p>{tx('Their note: %s', <span lang={lang}>{note}</span>)}</p>;
}

function Kept({ text, lang, dir }: { text: string; lang: string; dir: string }) {
    return (
        <div className="iarf-review-kept">
            <p className="iarf-review-kept__label" lang={interfaceLang()}>
                {word('Your earlier text:')}
            </p>
            <p className="iarf-review-kept__text" lang={lang} dir={dir}>
                {text}
            </p>
        </div>
    );
}

/** The words each act leaves in the status line. */
const DONE: Record<string, () => string> = {
    save: () => word('Saved.'),
    mark_reviewed: () => word('Marked as right.'),
    submit: () => word('Handed in. An editor will read your corrections.'),
    publish: () => word('Published.'),
    accept: () => word('Accepted and published.'),
    return: () => word('Sent back with your note.'),
    withdraw: () => word('Withdrawn.'),
    discard: () => own.draftDeleted(),
};

export function ReviewItem({
    language,
    itemRef,
    place,
}: {
    language: string;
    itemRef: string;
    place: QueuePlace;
}) {
    const { client, summary, status, go, setGuard, setUnsaved, refresh, confirm } = useReview();
    const ui = interfaceLang();
    const suggestionsOn = summary.features.includes('suggestions');
    const hasHistory = summary.features.includes('history');
    const [state, setState] = useState<{ ready: boolean; error: string | null; item: Item | null }>(
        { ready: false, error: null, item: null },
    );
    const [generation, setGeneration] = useState(0);
    const [line, setLine] = useState(status);
    const [busy, setBusy] = useState(false);
    const [dirty, setDirty] = useState<Set<string>>(() => new Set());
    const [notes, setNotes] = useState<Record<string, Note>>({});
    const [notice, setNotice] = useState<{ words: string; signIn?: boolean } | null>(null);
    const [unplaced, setUnplaced] = useState<{ reason: string; kept: string }[]>([]);
    const [opened, setOpened] = useState<Set<string>>(() => new Set());
    const [returning, setReturning] = useState(false);
    const [returnNote, setReturnNote] = useState('');
    const [dismissing, setDismissing] = useState<ReviewSuggestion | null>(null);
    const [dismissNote, setDismissNote] = useState('');
    const [dismissNotice, setDismissNotice] = useState<string | null>(null);
    const editors = useRef(new Map<string, PassageEditorElement>());
    const focusKey = useRef<string | null>(null);
    const statusRef = useRef<HTMLParagraphElement | null>(null);
    const refocusStatus = useRef(false);
    // "Use this" (anatomy 3.11): the suggestion last loaded into each passage in this visit,
    // each passage's text before the first one, since loading makes it the baseline, and
    // the suggestion text currently loaded, so a second use is not mistaken for typing.
    const used = useRef(new Map<string, number>());
    const usedBase = useRef(new Map<string, string>());
    const loadedSuggestion = useRef(new Map<string, string>());
    const pendingUse = useRef<{ passage: ReviewPassage; suggestion: ReviewSuggestion } | null>(
        null,
    );
    const focusAfter = useRef<{ next: ReviewSuggestion | null; key: string } | null>(null);
    useRootScrollPadding(state.ready && state.item !== null);

    /** Whether a passage's text differs from where it started: typed, or a suggestion used. */
    const changedHere = (key: string, element: PassageEditorElement | undefined) =>
        !!element &&
        (element.dirty ||
            (usedBase.current.has(key) && element.value !== usedBase.current.get(key)));

    const load = useCallback(
        () =>
            client
                .item(itemRef, { language, filter: place.filter, kind: place.kind })
                .then((item) => {
                    editors.current = new Map();
                    used.current = new Map();
                    usedBase.current = new Map();
                    loadedSuggestion.current = new Map();
                    setDirty(new Set());
                    setOpened(new Set());
                    setGeneration((count) => count + 1);
                    setState({ ready: true, error: null, item });
                    return item;
                }),
        [client, itemRef, language, place.filter, place.kind],
    );

    useEffect(() => {
        setState({ ready: false, error: null, item: null });
        setNotes({});
        setNotice(null);
        setUnplaced([]);
        load().catch((error: unknown) =>
            setState({ ready: true, error: codeOf(error), item: null }),
        );
    }, [load]);

    // Ask before unsaved corrections are left in the tab. The page-unload prompt
    // comes from the shared leave guard, armed by the same unsaved signal.
    useEffect(() => {
        const unsaved = () =>
            [...editors.current.entries()].some(([key, element]) => changedHere(key, element));
        setGuard(unsaved);
        return () => {
            setGuard(null);
            setUnsaved(false);
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    // The status line follows the dirty set: it says so while anything is changed, and
    // stops saying it once the last edit is reverted or saved. Manage arms its leave
    // guard from the same signal.
    useEffect(() => {
        setUnsaved(dirty.size > 0);
        if (dirty.size > 0) setLine(word('Unsaved changes'));
        else setLine((current) => (current === word('Unsaved changes') ? '' : current));
    }, [dirty, setUnsaved]);

    // After a refusal, the first refused passage's editor takes focus. After a save whose
    // button went away, focus that fell to the page lands on the status line instead.
    useEffect(() => {
        if (focusKey.current) {
            const element = editors.current.get(focusKey.current);
            focusKey.current = null;
            element?.focus();
        }
        if (refocusStatus.current) {
            refocusStatus.current = false;
            const target = statusRef.current;
            const root = target?.getRootNode() as Document | ShadowRoot | undefined;
            const inside = root?.activeElement ?? null;
            if (!inside || inside === target?.ownerDocument.body) target?.focus();
        }
        if (pendingUse.current && editors.current.get(pendingUse.current.passage.key)) {
            const { passage, suggestion } = pendingUse.current;
            pendingUse.current = null;
            loadSuggestion(passage, suggestion);
        }
        if (focusAfter.current) {
            const { next, key } = focusAfter.current;
            focusAfter.current = null;
            const root = statusRef.current?.getRootNode() as Document | ShadowRoot | undefined;
            const aside = next ? root?.getElementById?.(asideId(next)) : null;
            const target =
                aside?.querySelector<HTMLButtonElement>('button') ||
                editors.current.get(key) ||
                statusRef.current;
            target?.focus();
        }
    });

    // Ctrl+Enter anywhere in the item, a passage included, presses the filled button.
    const onKeyDown = (event: ReactKeyboardEvent<HTMLElement>) => {
        if (!isGo(event.nativeEvent)) return;
        const article = event.currentTarget;
        if (article.querySelector('dialog[open]')) return;
        const button = article.querySelector<HTMLButtonElement | HTMLAnchorElement>(
            '.iarf-review-actions .iarf-review-button--primary',
        );
        if (!button || (button instanceof HTMLButtonElement && button.disabled)) return;
        event.preventDefault();
        button.click();
    };

    if (!state.ready) return <Loading />;
    if (state.error || !state.item)
        return (
            <Failure
                code={state.error || 'unknown'}
                onRetry={() => {
                    setState({ ready: false, error: null, item: null });
                    load().catch((error: unknown) =>
                        setState({ ready: true, error: codeOf(error), item: null }),
                    );
                }}
            />
        );

    const item = state.item;
    const can = item.can;
    const doubts = new Set(item.machine_checked?.doubts ?? []);
    const handedIn = item.flags.submitted ? item.handed_in : null;
    const reviewing = isReviewing(item);
    const editable = isEditable(item);
    const linked = item.opens === 'link';
    const elsewhere = linked ? webHref(item.open_url) : null;
    const queue: ReviewView = fromQueue(place)
        ? { name: 'queue', language, ...place }
        : { name: 'start', language };
    const changed = dirty.size > 0;

    const changedPassages = (): SentPassage[] =>
        item.passages
            .filter((passage) => changedHere(passage.key, editors.current.get(passage.key)))
            .map((passage) => ({
                key: passage.key,
                fingerprint: passage.fingerprint,
                text: editors.current.get(passage.key)?.value ?? '',
            }));

    const onInput = (key: string) => (element: PassageEditorElement) => {
        setDirty((before) => {
            const next = new Set(before);
            if (changedHere(key, element)) next.add(key);
            else next.delete(key);
            return next;
        });
    };

    /** Puts what was sent back on the page after the item is read again: nothing typed is lost. */
    function keep(sent: SentPassage[], refusal: ReviewRefusal | null, fresh: Item) {
        const keys = new Set(fresh.passages.map((passage) => passage.key));
        const byKey = new Map(refusedPassages(refusal?.data).map((each) => [each.key, each]));
        const next: Record<string, Note> = {};
        const lost: { reason: string; kept: string }[] = [];
        for (const one of sent) {
            const answer = byKey.get(one.key);
            const target = answer?.placed ?? one.key;
            const format =
                fresh.passages.find((passage) => passage.key === target)?.format ?? 'plain';
            const text = keptText(format, answer?.text ?? one.text);
            if (keys.has(target))
                next[target] = { reason: answer?.reason || null, kept: text, error: !!answer };
            else lost.push({ reason: answer?.reason || 'unknown_passage', kept: text });
        }
        setNotes(next);
        setUnplaced(lost);
        focusKey.current = fresh.passages.find((passage) => next[passage.key])?.key ?? null;
    }

    /** After a publish or an accept, the open suggestions whose text went live are applied. */
    async function markApplied(sent: SentPassage[]) {
        if (!suggestionsOn) return;
        const ids = appliedAfterPublish(item, sent, used.current);
        await Promise.allSettled(
            ids.map((id) => client.decideSuggestion(id, suggestionDecisionBody('applied'))),
        );
    }

    /**
     * Sends one act. `then` is what follows success: `stay` (a save), `reload` (read the
     * item again here) or `next` (the next item in the same queue, else the queue).
     */
    async function act(body: IntentBody, then: 'stay' | 'reload' | 'next') {
        const sent = 'passages' in body ? body.passages : [];
        const done = (DONE[body.intent] ?? DONE.save!)();
        setBusy(true);
        setNotice(null);
        setLine(word('Saving…'));
        try {
            const answer = await client.act(item.ref, body);
            if (body.intent === 'publish' || body.intent === 'accept') await markApplied(sent);
            setNotes({});
            setUnplaced([]);
            refresh();
            if (then === 'stay') {
                for (const one of sent) {
                    editors.current.get(one.key)?.markClean();
                    usedBase.current.delete(one.key);
                }
                const passages = item.passages.map((passage) => {
                    const one = sent.find((each) => each.key === passage.key);
                    return one ? { ...passage, working: one.text } : passage;
                });
                setState({
                    ready: true,
                    error: null,
                    // An intent's answer has no text, and its next ignores the queue this
                    // item was opened from: both stay as read.
                    item: {
                        ...item,
                        ...answer.item,
                        passages,
                        suggestions: item.suggestions,
                        next: item.next,
                    },
                });
                setDirty(new Set());
                setLine(done);
                refocusStatus.current = true;
                return;
            }
            if (then === 'next') {
                // The item as read for this queue knows its next; an intent's answer does not.
                const next = item.next ?? answer.item.next;
                await go(next ? { name: 'item', language, ref: next.ref, ...place } : queue, {
                    status: done,
                    force: true,
                });
                return;
            }
            await load();
            setLine(done);
            // The button pressed may be gone with what it did: focus that fell to the page
            // lands on the status line.
            refocusStatus.current = true;
        } catch (error) {
            const code = codeOf(error);
            const refusal = error instanceof ReviewRefusal ? error : null;
            setLine('');
            if (code === 'review_passages_invalid') {
                // Nothing was written: the text stays in the editors, each refusal under its passage.
                const next: Record<string, Note> = {};
                for (const refused of refusedPassages(refusal?.data)) {
                    const target = refused.placed ?? refused.key;
                    if (item.passages.some((passage) => passage.key === target))
                        next[target] = { reason: refused.reason, kept: null, error: true };
                }
                setNotes(next);
                const first = item.passages.find((passage) => next[passage.key]);
                focusKey.current = first ? first.key : null;
                if (!first) setNotice({ words: refusalWords('unknown') });
                return;
            }
            if (SIGNED_OUT.includes(code)) {
                setNotice({ words: word('Sign in to review translations.'), signIn: true });
                return;
            }
            if (
                [
                    'review_conflict',
                    'review_source_changed',
                    'review_person_version_present',
                    'review_state_invalid',
                ].includes(code)
            ) {
                try {
                    const fresh = await load();
                    keep(sent, refusal, fresh);
                } catch {
                    // The page keeps what it had; the notice says what happened.
                }
            }
            setNotice({ words: refusalWords(code) });
        } finally {
            setBusy(false);
        }
    }

    /**
     * "Use this": the suggestion goes into the passage's editor, which marks the passage
     * changed and takes focus; nothing is decided or saved. Text typed there is kept under
     * the passage. A passage shown as a comparison opens its editor first.
     */
    function loadSuggestion(passage: ReviewPassage, suggestion: ReviewSuggestion) {
        const element = editors.current.get(passage.key);
        if (!element) {
            pendingUse.current = { passage, suggestion };
            setOpened((before) => new Set(before).add(passage.key));
            return;
        }
        const typed = element.dirty ? element.value : null;
        const wasLoaded = loadedSuggestion.current.get(passage.key) ?? null;
        if (!usedBase.current.has(passage.key)) {
            if (typed !== null) element.reset();
            usedBase.current.set(passage.key, element.value);
        }
        element.value = suggestion.text;
        used.current.set(passage.key, suggestion.id);
        loadedSuggestion.current.set(passage.key, suggestion.text);
        // A second use while the first suggestion is still loaded is not new typed text.
        if (typed !== null && typed !== wasLoaded && typed !== element.value)
            setNotes((before) => ({
                ...before,
                [passage.key]: {
                    reason: null,
                    kept: keptText(passage.format, typed),
                    error: false,
                },
            }));
        onInput(passage.key)(element);
        element.focus();
    }

    /** The suggestion is decided: its aside goes, the status line says so, focus moves on. */
    function dismissed(suggestion: ReviewSuggestion, words: string) {
        const siblings = suggestionsOf(item, suggestion.key);
        const next = siblings[siblings.findIndex((each) => each.id === suggestion.id) + 1];
        focusAfter.current = { next: next ?? null, key: suggestion.key };
        setState((before) =>
            before.item
                ? {
                      ...before,
                      item: {
                          ...before.item,
                          suggestions: before.item.suggestions.filter(
                              (each) => each.id !== suggestion.id,
                          ),
                          suggestion_count: Math.max(0, before.item.suggestion_count - 1),
                      },
                  }
                : before,
        );
        setDismissing(null);
        setLine(words);
        refresh();
    }

    /** "Dismiss" in its dialog: `declined`, with the note when one was written. */
    async function dismiss() {
        const suggestion = dismissing;
        if (!suggestion) return;
        setBusy(true);
        setDismissNotice(null);
        try {
            await client.decideSuggestion(
                suggestion.id,
                suggestionDecisionBody('declined', dismissNote),
            );
            dismissed(suggestion, word('Dismissed.'));
        } catch (error) {
            const code = codeOf(error);
            const data = error instanceof ReviewRefusal ? error.data : {};
            if (decisionSettled({ code, data }, 'declined'))
                dismissed(suggestion, word('Dismissed.'));
            else if (code === 'review_suggestion_decided')
                dismissed(suggestion, word('Someone changed it meanwhile'));
            else setDismissNotice(refusalWords(code));
        } finally {
            setBusy(false);
        }
    }

    /** Sending back, withdrawing and deleting the draft do not take typed corrections. */
    const mayLoseChanges = async () =>
        !changed ||
        (await confirm({
            message: own.lose(),
            confirmLabel: own.discardChanges(),
            destructive: true,
        }));

    async function withdraw() {
        if (!(await mayLoseChanges())) return;
        const yes = await confirm({
            message: __(
                'Take this translation off the site? Readers will see the original text until it is published again.',
                'free-library',
            ),
            confirmLabel: word('Withdraw from the site'),
            destructive: true,
        });
        if (yes) await act(withdrawIntentBody(intentBase(item)), 'reload');
    }

    async function discard() {
        if (!(await mayLoseChanges())) return;
        const yes = await confirm({
            message: own.deleteDraftQuestion(),
            confirmLabel: own.deleteDraft(),
            destructive: true,
        });
        if (yes) await act(discardIntentBody(intentBase(item)), 'reload');
    }

    const base = intentBase(item);
    const run: Record<ItemAction, () => void> = {
        open: () => undefined,
        accept: () => void act(acceptIntentBody(base, changedPassages()), 'next'),
        return: () => {
            void mayLoseChanges().then((yes) => yes && setReturning(true));
        },
        publish: () => void act(publishIntentBody(base, changedPassages()), 'next'),
        submit: () => void act(submitIntentBody(base, changedPassages()), 'next'),
        confirm: () => void act(markReviewedIntentBody(base), 'next'),
        save: () => void act(saveIntentBody(base, changedPassages()), 'stay'),
        skip: () => {
            if (item.next) void go({ name: 'item', language, ref: item.next.ref, ...place });
        },
    };
    const words: Record<ItemAction, () => string> = {
        open: () => word('Open'),
        accept: () => word('Accept and publish'),
        return: () => word('Send back'),
        publish: () => word('Publish corrections'),
        submit: () => word('Hand in corrections'),
        confirm: () => word('Looks right'),
        save: () => word('Save for later'),
        skip: () => word('Skip'),
    };
    const buttons = itemActions(item, changed).map(({ action, kind }) =>
        action === 'open' && elsewhere ? (
            <a
                key="open"
                className="iarf-review-button iarf-review-button--primary"
                href={elsewhere}
                aria-keyshortcuts="Control+Enter Meta+Enter"
            >
                {words.open()}
                <span className="iarf-review-sr"> {word('Opens another screen')}</span>
            </a>
        ) : (
            <Button
                key={action}
                kind={kind === 'default' ? undefined : kind}
                disabled={busy}
                aria-keyshortcuts={kind === 'primary' ? 'Control+Enter Meta+Enter' : undefined}
                onClick={run[action]}
            >
                {words[action]()}
            </Button>
        ),
    );

    const title = item.title || item.source_title;
    const sourceLanguage = item.source_language || 'en';
    const sourceDir = directionOf(sourceLanguage);
    const sourceLabel = sourceLanguage === 'en' ? word('English') : languageName(sourceLanguage);
    const handedBy = handedIn
        ? actor(handedIn.by, handedIn.via) || handedIn.worker || word('Translated by a model')
        : '';
    const mayDelete = can.discard && item.flags.has_draft && item.written_as !== null && !linked;
    const mayWithdraw = can.withdraw && item.live !== null && !linked;

    return (
        // The keys are the passage editor's own; this only listens for Ctrl+Enter.
        // eslint-disable-next-line jsx-a11y/no-noninteractive-element-interactions
        <article
            className="iarf-review-item"
            lang={item.language}
            dir={item.dir}
            onKeyDown={onKeyDown}
        >
            <ViewLink className="iarf-review-item__back" to={queue} lang={ui}>
                {word('Back to the list')}
            </ViewLink>
            <header className="iarf-review-item__head" lang={ui}>
                <ViewTitle
                    className="iarf-review-item__title"
                    lang={item.title ? item.language : sourceLanguage}
                >
                    {title}
                </ViewTitle>
                {item.title && !sameText(item.title, item.source_title) && (
                    <p className="iarf-review-item__source" lang={sourceLanguage} dir={sourceDir}>
                        {item.source_title}
                    </p>
                )}
                <Meta as="p">{itemFacts(item, suggestionsOn)}</Meta>
                {suggestionsOn && waitingBeyond(item) > 0 && (
                    <p className="iarf-review-item__checked">
                        {own.moreWaiting(waitingBeyond(item))}
                    </p>
                )}
                {item.machine_checked?.note && (
                    <p className="iarf-review-item__checked">
                        {word(
                            'Checked by a second model on %1$s: %2$s',
                            day(item.machine_checked.at),
                            item.machine_checked.note,
                        )}
                    </p>
                )}
                <p className="iarf-review-item__links">
                    {webHref(item.urls.source) && (
                        <a href={webHref(item.urls.source) ?? undefined} lang={ui}>
                            {sourceLanguage === 'en'
                                ? word('Open the English page')
                                : word('Open the %s page', languageName(sourceLanguage))}
                        </a>
                    )}
                    {webHref(item.urls.translation) && (
                        <a href={webHref(item.urls.translation) ?? undefined}>
                            {word('Open the %s page', languageName(item.language))}
                        </a>
                    )}
                    {hasHistory && item.live && !linked && (
                        <ViewLink
                            to={{
                                name: 'history',
                                language,
                                ref: item.ref,
                                version: null,
                                ...place,
                            }}
                        >
                            {word('Earlier versions')}
                        </ViewLink>
                    )}
                </p>
            </header>

            <div lang={ui}>
                {notice && (
                    <Notice kind="error">
                        <p>
                            {notice.words}
                            {notice.signIn && <SignInLink />}
                        </p>
                    </Notice>
                )}
                {unplaced.length > 0 && (
                    <Notice kind="error">
                        {unplaced.map((each, index) => (
                            <div key={index}>
                                <p>{reasonWords(each.reason)}</p>
                                <Kept text={each.kept} lang={item.language} dir={item.dir} />
                            </div>
                        ))}
                    </Notice>
                )}
                {linked && (
                    <Notice kind="info">
                        <p>{own.courseLine()}</p>
                    </Notice>
                )}
                {item.flags.source_changed && !linked && (
                    <Notice kind="warning">
                        <p>
                            {sourceLanguage === 'en'
                                ? word('The English changed since this was translated.')
                                : __(
                                      'The source text changed since this was translated.',
                                      'free-library',
                                  )}
                        </p>
                    </Notice>
                )}
                {handedIn && (
                    <Notice kind="info">
                        <p>{word('Handed in by %1$s on %2$s', handedBy, day(handedIn.at))}</p>
                        {handedIn.note && <NoteLine note={handedIn.note} lang={item.language} />}
                        {reviewing && <p>{word('Changes are marked against the live text.')}</p>}
                    </Notice>
                )}
                {!handedIn && item.returned && (
                    <Notice kind="info">
                        <p>
                            {word(
                                'Sent back by %1$s on %2$s',
                                actor(item.returned.by, item.returned.via),
                                day(item.returned.at),
                            )}
                        </p>
                        {item.returned.note && (
                            <NoteLine note={item.returned.note} lang={item.language} />
                        )}
                    </Notice>
                )}
            </div>

            {!linked && (
                <div className="iarf-review-passages">
                    <div className="iarf-review-passages__heads" aria-hidden="true">
                        <span lang={ui}>{sourceLabel}</span>
                        <span lang={item.language}>{ownName(item.language)}</span>
                    </div>
                    {item.passages.map((passage, index) => {
                        const id = `fl-review-passage-${index}`;
                        const sourceId = `${id}-source`;
                        const noteId = `${id}-note`;
                        const kept = notes[passage.key];
                        const doubted = doubts.has(passage.key);
                        const isChanged = dirty.has(passage.key);
                        const compare =
                            reviewing &&
                            !opened.has(passage.key) &&
                            passage.working !== null &&
                            passage.live !== null &&
                            passage.working !== passage.live;
                        const classes = ['iarf-review-passage'];
                        if (isChanged) classes.push('iarf-review-passage--changed');
                        if (doubted) classes.push('iarf-review-passage--doubted');
                        const describedBy = [sourceId, kept ? noteId : '']
                            .filter(Boolean)
                            .join(' ');
                        const openCompare = () => {
                            focusKey.current = passage.key;
                            setOpened((before) => new Set(before).add(passage.key));
                        };
                        return (
                            <section
                                key={passage.key}
                                className={classes.join(' ')}
                                aria-labelledby={id}
                            >
                                <h3 className="iarf-review-passage__label" id={id} lang={ui}>
                                    {passage.label}
                                    {passage.context && (
                                        <span className="iarf-review-passage__context">
                                            {passage.context}
                                        </span>
                                    )}
                                    {isChanged && (
                                        <span className="iarf-review-passage__changed">
                                            {word('Changed')}
                                        </span>
                                    )}
                                </h3>
                                <div
                                    className="iarf-review-passage__source"
                                    id={sourceId}
                                    lang={sourceLanguage}
                                    dir={sourceDir}
                                >
                                    <span className="iarf-review-passage__lead" lang={ui}>
                                        {sourceLabel}
                                    </span>
                                    <PassageEditor
                                        key={`${generation}-source`}
                                        passage={passage}
                                        value={passage.source}
                                        lang={sourceLanguage}
                                        dir={sourceDir}
                                        readOnly
                                    />
                                </div>
                                <div className="iarf-review-passage__target">
                                    <span
                                        className="iarf-review-passage__lead"
                                        lang={item.language}
                                    >
                                        {ownName(item.language)}
                                    </span>
                                    {compare ? (
                                        <div
                                            className="fl-review-compare"
                                            role="button"
                                            tabIndex={0}
                                            aria-label={passage.label}
                                            onClick={openCompare}
                                            onFocus={openCompare}
                                            onKeyDown={(event) => {
                                                if (event.key === 'Enter' || event.key === ' ') {
                                                    event.preventDefault();
                                                    openCompare();
                                                }
                                            }}
                                        >
                                            <PassageEditor
                                                key={`${generation}-compare`}
                                                passage={passage}
                                                value={passage.working ?? ''}
                                                compare={passage.live}
                                                lang={item.language}
                                                dir={item.dir}
                                                readOnly
                                            />
                                        </div>
                                    ) : (
                                        <PassageEditor
                                            key={`${generation}-target`}
                                            passage={passage}
                                            value={baseline(passage)}
                                            lang={item.language}
                                            dir={item.dir}
                                            readOnly={!editable || busy}
                                            placeholder={word('Not translated yet.')}
                                            describedBy={describedBy}
                                            onInput={onInput(passage.key)}
                                            register={(element) => {
                                                if (element)
                                                    editors.current.set(passage.key, element);
                                                else editors.current.delete(passage.key);
                                            }}
                                        />
                                    )}
                                </div>
                                {passage.source_changed && (
                                    <p className="iarf-review-passage__note" lang={ui}>
                                        {sourceLanguage === 'en'
                                            ? word('The English of this passage changed.')
                                            : __(
                                                  'The source text of this passage changed.',
                                                  'free-library',
                                              )}
                                    </p>
                                )}
                                {doubted && (
                                    <p className="iarf-review-passage__note" lang={ui}>
                                        {word('A second model doubted this passage.')}
                                    </p>
                                )}
                                {kept && (
                                    <div lang={ui}>
                                        {(kept.reason || kept.error) && (
                                            <p
                                                className="iarf-review-passage__note iarf-review-passage__note--error"
                                                id={noteId}
                                                role="alert"
                                            >
                                                {reasonWords(kept.reason, passage)}
                                            </p>
                                        )}
                                        {kept.kept !== null && (
                                            <Kept
                                                text={kept.kept}
                                                lang={item.language}
                                                dir={item.dir}
                                            />
                                        )}
                                    </div>
                                )}
                                {suggestionsOn &&
                                    suggestionsOf(item, passage.key).map((suggestion) => (
                                        <SuggestionAside
                                            key={suggestion.id}
                                            item={item}
                                            passage={passage}
                                            suggestion={suggestion}
                                            generation={generation}
                                            ui={ui}
                                            mayUse={can.save}
                                            mayDecide={can.publish || can.accept}
                                            busy={busy}
                                            onUse={loadSuggestion}
                                            onDismiss={(chosen) => {
                                                setDismissNote('');
                                                setDismissNotice(null);
                                                setDismissing(chosen);
                                            }}
                                        />
                                    ))}
                            </section>
                        );
                    })}
                </div>
            )}

            {(mayWithdraw || mayDelete) && (
                <p className="iarf-review-item__links fl-review-withdraw" lang={ui}>
                    {mayDelete && (
                        <Button kind="quiet" disabled={busy} onClick={() => void discard()}>
                            {own.deleteDraft()}
                        </Button>
                    )}
                    {mayWithdraw && (
                        <Button kind="quiet" disabled={busy} onClick={() => void withdraw()}>
                            {word('Withdraw from the site')}
                        </Button>
                    )}
                </p>
            )}

            <div className="iarf-review-actions" lang={ui}>
                <p ref={statusRef} tabIndex={-1} className="iarf-review-status">
                    <span role="status">{line}</span>
                </p>
                <div className="iarf-review-actions__buttons">{buttons}</div>
            </div>

            <Dialog
                open={returning}
                title={word('Send back')}
                titleId="fl-review-return-title"
                onClose={() => setReturning(false)}
                buttons={
                    <>
                        <Button onClick={() => setReturning(false)}>{word('Cancel')}</Button>
                        <Button
                            kind="primary"
                            disabled={busy || !returnNote.trim()}
                            onClick={() => {
                                setReturning(false);
                                void act(returnIntentBody(base, returnNote), 'next');
                            }}
                        >
                            {word('Send back')}
                        </Button>
                    </>
                }
            >
                <label className="iarf-review-label" htmlFor="fl-review-return-note">
                    {word('What should be changed?')}
                </label>
                <textarea
                    id="fl-review-return-note"
                    className="iarf-review-textarea"
                    maxLength={2000}
                    rows={4}
                    value={returnNote}
                    onChange={(event) => setReturnNote(event.target.value)}
                />
            </Dialog>

            <Dialog
                open={dismissing !== null}
                title={word('Dismiss this suggestion?')}
                titleId="fl-review-dismiss-title"
                onClose={() => setDismissing(null)}
                buttons={
                    <>
                        <Button onClick={() => setDismissing(null)}>{word('Cancel')}</Button>
                        <Button kind="primary" disabled={busy} onClick={() => void dismiss()}>
                            {word('Dismiss')}
                        </Button>
                    </>
                }
            >
                {dismissing && <p className="iarf-review-suggestion__by">{byLine(dismissing)}</p>}
                {dismissNotice && (
                    <Notice kind="error">
                        <p>{dismissNotice}</p>
                    </Notice>
                )}
                <label className="iarf-review-label" htmlFor="fl-review-dismiss-note">
                    {word('Note (optional)')}
                </label>
                <textarea
                    id="fl-review-dismiss-note"
                    className="iarf-review-textarea"
                    maxLength={2000}
                    rows={4}
                    value={dismissNote}
                    onChange={(event) => setDismissNote(event.target.value)}
                />
            </Dialog>
        </article>
    );
}
