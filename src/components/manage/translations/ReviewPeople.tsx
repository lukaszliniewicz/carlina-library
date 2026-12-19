/**
 * Who holds a role in a language (anatomy 3.8), for staff and read only, from the Library's
 * own `GET grants`. Roles are given and withdrawn on the command line, which one quiet line
 * says; the provider leaves out entries scoped to other owners.
 */
import { useEffect, useState } from '@wordpress/element';
import { codeOf } from './reviewClient';
import { describeScope } from './reviewCalls';
import { entryFor, languagesOf, useReview } from './reviewContext';
import {
    Button,
    Failure,
    LanguageTabs,
    Loading,
    Meta,
    Notice,
    Pager,
    ViewLink,
    ViewTitle,
} from './reviewParts';
import type { GrantEntry, GrantsPage, ReviewSummary } from './reviewTypes';
import { failureWords, fill, interfaceLang, languageName, own, word } from './reviewWords';

const PER_PAGE = 50;

/** An end date in words, in the site's time zone, with the year when it is not this year. */
function untilDay(instant: string): string {
    const date = new Date(instant);
    if (Number.isNaN(date.getTime())) return '';
    const review = window.freeLibrarySettings?.translation_review;
    const timeZone = review?.time_zone || undefined;
    const sameYear = (review?.today || '').slice(0, 4) === instant.slice(0, 4);
    const tag = interfaceLang();
    const locale = /^en(?:-|$)/i.test(tag) ? 'en-GB' : tag;
    const options: Intl.DateTimeFormatOptions = sameYear
        ? { day: 'numeric', month: 'long' }
        : { dateStyle: 'long' };
    try {
        return new Intl.DateTimeFormat(locale, { ...options, timeZone }).format(date);
    } catch {
        return new Intl.DateTimeFormat('en-GB', options).format(date);
    }
}

/** What one entry covers, in words; named things by their titles, else by their refs. */
function coverageWords(entry: GrantEntry, summary: ReviewSummary, titles: Record<string, string>) {
    const described = describeScope(entry.scope);
    if (described.type === 'everything') return word('Everything');
    if (described.type === 'refs')
        return word('Only these: %s', described.refs.map((ref) => titles[ref] || ref).join(', '));
    if (described.type === 'kind') {
        const label = summary.languages
            .flatMap((language) => language.kinds)
            .find((kind) => kind.kind === described.kind)?.label;
        return word('Only %s', label || described.kind);
    }
    return word('Only %s', summary.label || described.owner);
}

export function ReviewPeople({ language, page }: { language: string; page: number }) {
    const { client, summary } = useReview();
    const staff = entryFor(summary, language)?.role === 'staff';
    const [list, setList] = useState<{
        ready: boolean;
        error: string | null;
        reply: GrantsPage | null;
    }>({ ready: false, error: null, reply: null });
    const [titles, setTitles] = useState<Record<string, string>>({});
    const [attempt, setAttempt] = useState(0);

    useEffect(() => {
        if (!staff) return undefined;
        let live = true;
        setList({ ready: false, error: null, reply: null });
        client.grants({ language, page, per_page: PER_PAGE }).then(
            (reply) => live && setList({ ready: true, error: null, reply }),
            (error: unknown) => live && setList({ ready: true, error: codeOf(error), reply: null }),
        );
        return () => {
            live = false;
        };
    }, [client, staff, language, page, attempt]);

    // Titles for named things, 50 refs a call; a ref that is not returned shows itself.
    useEffect(() => {
        const refs = new Set<string>();
        for (const person of list.reply?.people ?? [])
            for (const entry of person.grants) {
                const described = describeScope(entry.scope);
                if (described.type === 'refs') described.refs.forEach((ref) => refs.add(ref));
            }
        if (!refs.size) return undefined;
        let live = true;
        const all = [...refs];
        for (let at = 0; at < all.length; at += PER_PAGE)
            client.rows(language, all.slice(at, at + PER_PAGE)).then(
                (reply) =>
                    live &&
                    setTitles((before) => {
                        const next = { ...before };
                        for (const row of reply.items)
                            next[row.ref] = row.title || row.source_title;
                        return next;
                    }),
                () => undefined,
            );
        return () => {
            live = false;
        };
    }, [client, list.reply, language]);

    // Only staff see who holds a role (anatomy 7.2); an editor or a reviewer is told so.
    if (!staff) return <Failure code="review_forbidden" />;

    const total = list.reply?.total ?? 0;
    const pages = Math.max(1, Math.ceil(total / PER_PAGE));
    const rows = (list.reply?.people ?? []).map((person) => (
        <li key={person.user.id} className="iarf-review-row">
            <div className="iarf-review-row__text">
                <span className="iarf-review-row__title">{person.user.name}</span>
                {person.grants.map((entry) => (
                    <Meta key={entry.id}>
                        {[
                            word(entry.role === 'editor' ? 'Editor' : 'Reviewer'),
                            coverageWords(entry, summary, titles),
                            entry.expires_at ? word('Until %s', untilDay(entry.expires_at)) : null,
                        ]}
                    </Meta>
                ))}
            </div>
        </li>
    ));

    return (
        <>
            <header className="iarf-review__header">
                <p className="fl-review-back">
                    <ViewLink className="iarf-review-item__back" to={{ name: 'start', language }}>
                        {word('Back to %s', word('Translations'))}
                    </ViewLink>
                </p>
                <ViewTitle className="iarf-review__title">{word('People')}</ViewTitle>
                <LanguageTabs
                    languages={languagesOf(summary)}
                    current={language}
                    viewFor={(tag) => ({ name: 'people', language: tag, page: 1 })}
                />
            </header>
            <div className="iarf-review-section">
                <p className="fl-review-cli">
                    {fill(own.rolesOnCommandLine(), <code key="cli">wp free-library review</code>)}
                </p>
                {!list.ready && <Loading />}
                {list.ready && list.error && (
                    <>
                        <Notice kind="error">
                            <p>
                                {['malformed', 'offline', 'unknown'].includes(list.error)
                                    ? own.loadFailed()
                                    : failureWords(list.error)}
                            </p>
                        </Notice>
                        <p>
                            <Button onClick={() => setAttempt((count) => count + 1)}>
                                {word('Try again')}
                            </Button>
                        </p>
                    </>
                )}
                {list.ready && !list.error && !rows.length && (
                    <p className="iarf-review-empty">
                        {word('No one reviews %s yet.', languageName(language))}
                    </p>
                )}
                {rows.length > 0 && <ul className="iarf-review-list">{rows}</ul>}
                {list.ready && (
                    <Pager
                        page={page}
                        pages={pages}
                        viewFor={(next) => ({ name: 'people', language, page: next })}
                    />
                )}
            </div>
        </>
    );
}
