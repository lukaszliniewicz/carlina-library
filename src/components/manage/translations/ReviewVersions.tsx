/**
 * Earlier versions (contract section 7.5; anatomy 3.5): how each went live, one version's
 * text beside the source text, and restoring one as a draft to publish.
 */
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { PassageEditor } from './PassageEditor';
import { codeOf } from './reviewClient';
import { useReview, type ReviewContextValue } from './reviewContext';
import { Button, Failure, Loading, Meta, Notice, ViewLink, ViewTitle } from './reviewParts';
import type { QueuePlace } from './reviewRoute';
import type { ReviewItem, ReviewVersion, ReviewVersionWithText } from './reviewTypes';
import {
    actor,
    failureWords,
    fullDay,
    interfaceLang,
    languageName,
    own,
    ownName,
    word,
} from './reviewWords';
import { useRootScrollPadding } from './useRootScrollPadding';
import { directionOf } from './reviewDirection';

/** How a version went live, in words; a person's act through an agent is marked. */
function byline(version: ReviewVersion): string {
    const accepter = version.accepted_by ? actor(version.accepted_by, version.accepted_via) : '';
    if (version.mode === 'review') {
        if (!version.written_by && accepter)
            return word('Written by a model, accepted by %s', accepter);
        if (version.written_by && accepter && version.written_by.id === version.accepted_by?.id)
            return word('Written and published by %s', accepter);
        if (version.written_by && accepter)
            return word('Written by %1$s, accepted by %2$s', version.written_by.name, accepter);
    }
    if (accepter) return word('Published by a model, confirmed by %s', accepter);
    if (version.published_by)
        return word('Published by a model on %s’s instruction', version.published_by.name);
    return word('Published by a model');
}

const facts = (version: ReviewVersion) => [
    byline(version),
    version.machine_checked ? word('Checked by a second model') : null,
    version.current ? word('Live now') : null,
];

interface Where {
    language: string;
    itemRef: string;
    place: QueuePlace;
}

/** Restores a version into the draft and opens the item to publish it. */
async function restore(
    review: ReviewContextValue,
    where: Where,
    head: ReviewItem,
    id: number,
    setLine: (line: string) => void,
    setBusy: (busy: boolean) => void,
    reload: () => Promise<void>,
) {
    if (
        (head.flags.has_draft || head.flags.submitted) &&
        !(await review.confirm({
            message: own.replaceDraft(),
            confirmLabel: word('Restore this version'),
        }))
    )
        return;
    setBusy(true);
    setLine(word('Saving…'));
    try {
        await review.client.restore(where.itemRef, id, {
            language: where.language,
            revision: head.revision,
        });
        review.refresh();
        await review.go(
            { name: 'item', language: where.language, ref: where.itemRef, ...where.place },
            { status: word('Restored. Check it and publish it.'), force: true },
        );
    } catch (error) {
        // A refusal may be a revision conflict: read the row again so the
        // next attempt sends the revision that is now current.
        await reload();
        setLine(failureWords(codeOf(error)));
    } finally {
        setBusy(false);
    }
}

export function ReviewVersions({ language, itemRef, place }: Where) {
    const review = useReview();
    const [state, setState] = useState<{
        ready: boolean;
        error: string | null;
        head?: ReviewItem;
        versions?: ReviewVersion[];
    }>({ ready: false, error: null });
    const [line, setLine] = useState('');
    const [busy, setBusy] = useState(false);
    const { client } = review;

    useEffect(() => {
        let live = true;
        setState({ ready: false, error: null });
        Promise.all([client.head(itemRef, language), client.history(itemRef, language)]).then(
            ([head, versions]) => live && setState({ ready: true, error: null, head, versions }),
            (error: unknown) => live && setState({ ready: true, error: codeOf(error) }),
        );
        return () => {
            live = false;
        };
    }, [client, itemRef, language]);

    const reloadHead = async () => {
        try {
            const head = await client.head(itemRef, language);
            setState((before) => (before.ready ? { ...before, head } : before));
        } catch {
            // The refusal line already explains the failed act; keep the row on screen.
        }
    };

    if (!state.ready) return <Loading />;
    if (state.error || !state.head || !state.versions)
        return <Failure code={state.error || 'unknown'} />;
    const { head, versions } = state;
    const title = head.title || head.source_title;
    const where = { language, itemRef, place };
    return (
        <>
            <header className="iarf-review__header">
                <p className="fl-review-back">
                    <ViewLink
                        className="iarf-review-item__back"
                        to={{ name: 'item', language, ref: itemRef, ...place }}
                    >
                        {word('Back to %s', title)}
                    </ViewLink>
                </p>
                <ViewTitle className="iarf-review__title">{word('Earlier versions')}</ViewTitle>
                <p className="iarf-review__role" lang={head.title ? head.language : 'en'}>
                    {title}
                </p>
            </header>
            <p className="iarf-review-status" role="status">
                {line}
            </p>
            <ul className="iarf-review-list">
                {versions.map((version) => (
                    <li key={version.id} className="iarf-review-row">
                        <div className="iarf-review-row__text">
                            <span className="iarf-review-row__title">
                                {word('Published %s', fullDay(version.published_at))}
                            </span>
                            <Meta>{facts(version)}</Meta>
                        </div>
                        <div className="iarf-review-row__action">
                            <ViewLink
                                className="iarf-review-button"
                                to={{
                                    name: 'history',
                                    language,
                                    ref: itemRef,
                                    version: version.id,
                                    ...place,
                                }}
                            >
                                {word('Show this version')}
                            </ViewLink>
                            {!version.current && head.can.restore && (
                                <Button
                                    disabled={busy}
                                    onClick={() =>
                                        void restore(
                                            review,
                                            where,
                                            head,
                                            version.id,
                                            setLine,
                                            setBusy,
                                            reloadHead,
                                        )
                                    }
                                >
                                    {word('Restore this version')}
                                </Button>
                            )}
                        </div>
                    </li>
                ))}
            </ul>
            {!versions.length && <p className="iarf-review-empty">{word('Nothing here.')}</p>}
        </>
    );
}

export function ReviewVersion({ language, itemRef, place, id }: Where & { id: number }) {
    const review = useReview();
    const ui = interfaceLang();
    const [state, setState] = useState<{
        ready: boolean;
        error: string | null;
        item?: ReviewItem;
        version?: ReviewVersionWithText;
    }>({ ready: false, error: null });
    const [line, setLine] = useState('');
    const [busy, setBusy] = useState(false);
    const { client } = review;
    const restorable = Boolean(state.version && !state.version.current && state.item?.can.restore);
    useRootScrollPadding(restorable);

    useEffect(() => {
        let live = true;
        setState({ ready: false, error: null });
        Promise.all([
            client.item(itemRef, { language }),
            client.version(itemRef, id, language),
        ]).then(
            ([item, version]) => live && setState({ ready: true, error: null, item, version }),
            (error: unknown) => live && setState({ ready: true, error: codeOf(error) }),
        );
        return () => {
            live = false;
        };
    }, [client, itemRef, language, id]);

    const reloadItem = async () => {
        try {
            const item = await client.item(itemRef, { language });
            setState((before) => (before.ready ? { ...before, item } : before));
        } catch {
            // The refusal line already explains the failed act; keep the version on screen.
        }
    };

    if (!state.ready) return <Loading />;
    if (state.error || !state.item || !state.version)
        return <Failure code={state.error || 'unknown'} />;
    const { item, version } = state;
    const sourceLanguage = item.source_language || 'en';
    const sourceDir = directionOf(sourceLanguage);
    const sourceLabel = sourceLanguage === 'en' ? word('English') : languageName(sourceLanguage);
    const sourcePassage = new Map(item.passages.map((passage) => [passage.key, passage]));
    return (
        <article className="iarf-review-item" lang={item.language} dir={item.dir}>
            <ViewLink
                className="iarf-review-item__back"
                to={{ name: 'history', language, ref: itemRef, version: null, ...place }}
                lang={ui}
            >
                {word('Back to %s', word('Earlier versions'))}
            </ViewLink>
            <header className="iarf-review-item__head" lang={ui}>
                <ViewTitle className="iarf-review-item__title">
                    {word('Published %s', fullDay(version.published_at))}
                </ViewTitle>
                <p
                    className="iarf-review-item__source"
                    lang={item.title ? item.language : sourceLanguage}
                    dir={item.title ? item.dir : sourceDir}
                >
                    {item.title || item.source_title}
                </p>
                <Meta as="p">{facts(version)}</Meta>
            </header>
            {version.source_hash !== item.source_hash && (
                <Notice kind="info">
                    <p lang={ui}>
                        {sourceLanguage === 'en'
                            ? word('The English changed since this was translated.')
                            : __(
                                  'The source text changed since this was translated.',
                                  'free-library',
                              )}
                    </p>
                </Notice>
            )}
            <div className="iarf-review-passages">
                <div className="iarf-review-passages__heads" aria-hidden="true">
                    <span lang={ui}>{sourceLabel}</span>
                    <span lang={item.language}>{ownName(item.language)}</span>
                </div>
                {version.passages.map((passage, index) => {
                    const source = sourcePassage.get(passage.key);
                    const labelId = `fl-review-version-passage-${index}`;
                    // Its own tags are the frame, so an older layout of the source shows as it was.
                    const shown = {
                        format: passage.format,
                        label: passage.label,
                        source: passage.text,
                        line_breaks: null,
                    };
                    return (
                        <section
                            key={passage.key}
                            className="iarf-review-passage"
                            aria-labelledby={labelId}
                        >
                            <h3 className="iarf-review-passage__label" id={labelId} lang={ui}>
                                {passage.label}
                            </h3>
                            <div
                                className="iarf-review-passage__source"
                                lang={sourceLanguage}
                                dir={sourceDir}
                            >
                                <span className="iarf-review-passage__lead" lang={ui}>
                                    {sourceLabel}
                                </span>
                                {source && (
                                    <PassageEditor
                                        passage={source}
                                        value={source.source}
                                        lang={sourceLanguage}
                                        dir={sourceDir}
                                        readOnly
                                    />
                                )}
                            </div>
                            <div className="iarf-review-passage__target">
                                <span className="iarf-review-passage__lead" lang={item.language}>
                                    {ownName(item.language)}
                                </span>
                                <PassageEditor
                                    passage={shown}
                                    value={passage.text}
                                    lang={item.language}
                                    dir={item.dir}
                                    readOnly
                                />
                            </div>
                            {!source && (
                                <p className="iarf-review-passage__note" lang={ui}>
                                    {sourceLanguage === 'en'
                                        ? word('This passage is no longer in the English.')
                                        : __(
                                              'This passage is no longer in the source text.',
                                              'free-library',
                                          )}
                                </p>
                            )}
                        </section>
                    );
                })}
            </div>
            {restorable && (
                <div className="iarf-review-actions" lang={ui}>
                    <p className="iarf-review-status" role="status">
                        {line}
                    </p>
                    <div className="iarf-review-actions__buttons">
                        <Button
                            kind="primary"
                            disabled={busy}
                            onClick={() =>
                                void restore(
                                    review,
                                    { language, itemRef, place },
                                    item,
                                    version.id,
                                    setLine,
                                    setBusy,
                                    reloadItem,
                                )
                            }
                        >
                            {word('Restore this version')}
                        </Button>
                    </div>
                </div>
            )}
        </article>
    );
}
