/**
 * A synthetic Library review provider for tests: the contract's shapes (sections 7 and
 * 11.3) over a few items in memory, with the provider's `can` rules for staff and a
 * reviewer. Jest answers the Library's REST transport with it and the browser test serves
 * it over HTTP, so both drive the screens against the same answers. No imports: Node runs
 * this file directly.
 */

export interface FixturePerson {
    id: number;
    name: string;
}

export const FIXTURE_PEOPLE = {
    reviewer: { id: 21, name: 'Ewa Kowalska' },
    editor: { id: 22, name: 'Jan Nowak' },
    staff: { id: 1, name: 'Library Staff' },
} as const;

interface FixturePassage {
    key: string;
    label: string;
    format: 'plain' | 'html';
    source: string;
    live: string | null;
    working: string | null;
}

interface FixtureVersion {
    id: number;
    published_at: string;
    mode: 'model' | 'review';
    written_by: FixturePerson | null;
    accepted_by: FixturePerson | null;
    texts: Record<string, string>;
}

interface FixtureSuggestion {
    id: number;
    key: string;
    text: string;
    note: string;
    state: 'open' | 'applied' | 'declined';
    by: FixturePerson;
    at: string;
    base_text: string | null;
    decided: { by: FixturePerson; at: string; note: string | null } | null;
}

interface FixtureItem {
    kind: 'item' | 'course_item';
    id: number;
    sourceTitle: string;
    sourceLanguage?: string;
    passages: FixturePassage[];
    revision: number;
    publishedAt: string | null;
    mode: 'model' | 'review';
    reviewedBy: FixturePerson | null;
    reviewedAt: string | null;
    writtenAs: 'person' | 'model' | null;
    writtenBy: FixturePerson | null;
    handedIn: { by: FixturePerson; at: string; note: string } | null;
    returned: { by: FixturePerson; at: string; note: string } | null;
    versions: FixtureVersion[];
    suggestions: FixtureSuggestion[];
    openUrl?: string;
}

export interface FixtureRequest {
    method: string;
    /** Relative to the Library namespace, query included: `translation-review/summary`. */
    path: string;
    body?: unknown;
    /** The signed-in person. */
    userId: number;
}

export interface FixtureAnswer {
    status: number;
    data: unknown;
}

const AT = '2026-11-30T14:05:00Z';
/** Each passage's fingerprint, as the contract writes them: hexadecimal. */
const FIXTURE_FINGERPRINTS: Record<string, string> = {
    title: '7469746c65000001',
    description: '6465736372697074',
};
const HASH = 'a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6e7f8a9b0c1d2e3f4a5b6c7d8e9f0a1b2';

function passage(
    key: string,
    label: string,
    format: 'plain' | 'html',
    source: string,
    live: string | null,
): FixturePassage {
    return { key, label, format, source, live, working: null };
}

function libraryItem(
    id: number,
    sourceTitle: string,
    title: string | null,
    source: string,
    description: string | null,
    extra: Partial<FixtureItem> = {},
): FixtureItem {
    const live = title !== null;
    return {
        kind: 'item',
        id,
        sourceTitle,
        passages: [
            passage('title', 'Title', 'plain', sourceTitle, title),
            passage('description', 'Description', 'html', source, description),
        ],
        revision: 3,
        publishedAt: live ? AT : null,
        mode: 'model',
        reviewedBy: null,
        reviewedAt: null,
        writtenAs: null,
        writtenBy: null,
        handedIn: null,
        returned: null,
        versions: live
            ? [
                  {
                      id: id * 10 + 1,
                      published_at: AT,
                      mode: 'model',
                      written_by: null,
                      accepted_by: null,
                      texts: { title: title ?? '', description: description ?? '' },
                  },
              ]
            : [],
        suggestions: [],
        ...extra,
    };
}

/** The items a fresh fixture holds, Polish only. */
function seed(): FixtureItem[] {
    return [
        libraryItem(
            12,
            'Annual report 2025',
            'Sprawozdanie roczne 2025',
            '<p>The year in <a href="https://example.org/report">one report</a>, with <em>every</em> project.</p>',
            '<p>Rok w <a href="https://example.org/report">jednym sprawozdaniu</a>, ze <em>wszystkimi</em> projektem.</p>',
        ),
        libraryItem(
            14,
            'Interfaith dialogue handbook',
            'Podręcznik dialogu międzyreligijnego',
            '<p>A practical guide for local groups.</p>',
            '<p>Praktyczny przewodnik dla grup lokalnych.</p>',
            { mode: 'review', reviewedBy: FIXTURE_PEOPLE.editor, reviewedAt: AT },
        ),
        libraryItem(
            15,
            'Letters on freedom of conscience',
            'Listy o wolności sumienia',
            '<p>Collected letters from the 1950s.</p>',
            '<p>Zebrane listy z lat pięćdziesiątych.</p>',
        ),
        libraryItem(
            16,
            'Youth congress photographs',
            null,
            '<p>Photographs from Berlin.</p>',
            null,
        ),
        {
            ...libraryItem(
                3,
                'Course reading list',
                'Lista lektur kursu',
                '<p>Readings.</p>',
                null,
            ),
            kind: 'course_item',
            openUrl: 'https://example.org/lms/course/3/edit',
        },
    ];
}

const json = (status: number, data: Record<string, unknown>): FixtureAnswer => ({
    status,
    data: { contract: 1, ...data },
});

const refusal = (
    status: number,
    code: string,
    message: string,
    data: Record<string, unknown> = {},
) => ({
    status,
    data: { code, message, data: { status, ...data } },
});

export interface FixtureOptions {
    /** Declare `suggestions`, with one open suggestion on item.12's title. */
    suggestions?: boolean;
    /** Languages staff may review; a reviewer holds only Polish. */
    staffLanguages?: string[];
}

export function createReviewFixture(options: FixtureOptions = {}) {
    const items = seed();
    const staffLanguages = options.staffLanguages ?? ['pl', 'de'];
    let clock = Date.parse('2026-12-12T09:00:00Z');
    let nextVersion = 1000;
    // Contract times are whole seconds in UTC.
    const now = () => new Date((clock += 60_000)).toISOString().replace(/\.\d{3}Z$/, 'Z');
    const log: FixtureRequest[] = [];
    if (options.suggestions) {
        const first = items[0]!;
        first.suggestions.push({
            id: 501,
            key: 'title',
            text: 'Sprawozdanie roczne za 2025',
            note: 'Brzmi naturalniej.',
            state: 'open',
            by: { id: 40, name: 'Anna Reader' },
            at: AT,
            base_text: first.passages[0]!.live,
            decided: null,
        });
    }

    const roleOf = (userId: number, language: string): 'staff' | 'editor' | 'reviewer' | null => {
        if (userId === FIXTURE_PEOPLE.staff.id)
            return staffLanguages.includes(language) ? 'staff' : null;
        if (userId === FIXTURE_PEOPLE.editor.id) return language === 'pl' ? 'editor' : null;
        if (userId === FIXTURE_PEOPLE.reviewer.id) return language === 'pl' ? 'reviewer' : null;
        return null;
    };
    const refOf = (item: FixtureItem) => `${item.kind}.${item.id}`;
    const find = (ref: string) => items.find((item) => refOf(item) === ref) ?? null;
    const live = (item: FixtureItem) => item.publishedAt !== null;
    const hasDraft = (item: FixtureItem) => item.passages.some((one) => one.working !== null);
    const stateOf = (item: FixtureItem) =>
        !live(item) ? 'missing' : item.reviewedBy ? 'reviewed' : 'to_review';
    const titleOf = (item: FixtureItem, language: string) =>
        language === 'pl' ? (item.passages[0]!.working ?? item.passages[0]!.live) : null;
    const openSuggestions = (item: FixtureItem) =>
        options.suggestions ? item.suggestions.filter((one) => one.state === 'open') : [];
    const flags = (item: FixtureItem) => ({
        source_changed: false,
        has_draft: hasDraft(item),
        submitted: item.handedIn !== null,
    });

    function row(item: FixtureItem, language: string) {
        const pl = language === 'pl';
        return {
            ref: refOf(item),
            kind: item.kind,
            title: titleOf(item, language),
            source_title: item.sourceTitle,
            state: pl ? stateOf(item) : 'missing',
            flags: pl ? flags(item) : { source_changed: false, has_draft: false, submitted: false },
            suggestion_count: pl ? openSuggestions(item).length : 0,
            revision: item.revision,
            live:
                pl && live(item)
                    ? {
                          mode: item.mode,
                          version: item.versions.length,
                          published_at: item.publishedAt,
                          published_by: null,
                          worker: item.mode === 'model' ? 'agent-1' : null,
                          reviewed_by: item.reviewedBy,
                          reviewed_at: item.reviewedAt,
                          reviewed_via: item.reviewedBy ? 'person' : null,
                      }
                    : null,
            machine_checked: null,
            urls: {
                source:
                    item.kind === 'item' ? `https://example.org/library/item/${item.id}/` : null,
                translation:
                    pl && live(item) && item.kind === 'item'
                        ? `https://example.org/pl/library/item/${item.id}/`
                        : null,
            },
            within: [],
            opens: item.kind === 'course_item' ? 'link' : 'editor',
            open_url: item.openUrl ?? null,
            updated_at: AT,
        };
    }

    function can(item: FixtureItem, userId: number, language: string) {
        const role = roleOf(userId, language);
        const none = {
            view: true,
            take: false,
            save: false,
            confirm: false,
            submit: false,
            publish: false,
            publish_model: false,
            check: false,
            accept: false,
            return: false,
            restore: false,
            withdraw: false,
            discard: false,
            suggest: false,
        };
        if (!role || item.kind === 'course_item' || language !== 'pl') return none;
        const staff = role === 'staff';
        const editor = staff || role === 'editor';
        const submitted = item.handedIn !== null;
        const accept = editor;
        const publish = editor && !(submitted && item.handedIn?.by.id !== userId);
        return {
            ...none,
            take: true,
            save: !submitted || accept,
            confirm:
                live(item) &&
                item.mode === 'model' &&
                !item.reviewedBy &&
                !hasDraft(item) &&
                !submitted,
            submit: !submitted,
            publish,
            publish_model: staff,
            check: live(item) && staff,
            accept: accept && submitted,
            return: accept && submitted,
            restore: publish,
            withdraw: live(item) && staff,
            discard:
                hasDraft(item) &&
                (staff
                    ? item.writtenAs === 'model'
                    : item.writtenAs === 'model' || item.writtenBy?.id === userId) &&
                (!submitted || accept),
        };
    }

    function queue(language: string, filter: string, kind: string | null, search: string) {
        return items
            .filter((item) => !kind || item.kind === kind)
            .filter((item) =>
                search
                    ? `${item.sourceTitle} ${titleOf(item, language) ?? ''}`
                          .toLowerCase()
                          .includes(search.toLowerCase())
                    : true,
            )
            .filter((item) => {
                const shown = row(item, language);
                if (!filter || filter === 'all') return true;
                if (filter === 'suggestions') return shown.suggestion_count > 0;
                if (filter in shown.flags) return shown.flags[filter as keyof typeof shown.flags];
                return shown.state === filter;
            })
            .sort((a, b) => a.sourceTitle.localeCompare(b.sourceTitle));
    }

    function full(
        item: FixtureItem,
        userId: number,
        language: string,
        filter: string,
        kind: string | null,
    ) {
        const order = queue(language, filter, kind, '');
        const at = order.indexOf(item);
        const next = order.find((each, index) => each !== item && (at < 0 || index > at)) ?? null;
        return {
            ...row(item, language),
            language,
            dir: 'ltr',
            source_language: item.sourceLanguage ?? 'en',
            source_hash: HASH,
            passages: item.passages.map((one) => ({
                key: one.key,
                label: one.label,
                context: null,
                format: one.format,
                line_breaks: null,
                source: one.source,
                working: language === 'pl' ? one.working : null,
                live: language === 'pl' ? one.live : null,
                fingerprint: FIXTURE_FINGERPRINTS[one.key] ?? '0000000000000000',
                source_changed: false,
            })),
            passages_total: item.passages.length,
            written_by: item.writtenBy,
            written_as: item.writtenAs,
            handed_in: item.handedIn ? { ...item.handedIn, via: 'person', worker: null } : null,
            returned: item.returned ? { ...item.returned, via: 'person' } : null,
            suggestions: openSuggestions(item).map((one) => shownSuggestion(item, one)),
            can: can(item, userId, language),
            next: next ? { ref: refOf(next), title: titleOf(next, language) } : null,
        };
    }

    /** A suggestion as the contract shows it (section 7.6). */
    function shownSuggestion(item: FixtureItem, one: FixtureSuggestion) {
        return {
            id: one.id,
            language: 'pl',
            ref: refOf(item),
            kind: item.kind,
            key: one.key,
            fingerprint: FIXTURE_FINGERPRINTS[one.key] ?? '0000000000000000',
            text: one.text,
            note: one.note,
            state: one.state,
            by: one.by,
            by_via: 'person',
            at: one.at,
            decided_by: one.decided?.by ?? null,
            decided_via: one.decided ? 'person' : null,
            decided_at: one.decided?.at ?? null,
            decided_note: one.decided?.note ?? null,
            base_text: one.base_text,
        };
    }

    function publishTexts(item: FixtureItem, by: FixturePerson, writer: FixturePerson | null) {
        const at = now();
        for (const one of item.passages) {
            if (one.working !== null) one.live = one.working;
            one.working = null;
        }
        item.publishedAt = at;
        item.mode = 'review';
        item.reviewedBy = by;
        item.reviewedAt = at;
        item.handedIn = null;
        item.returned = null;
        item.writtenAs = null;
        item.writtenBy = null;
        item.versions.unshift({
            id: nextVersion++,
            published_at: at,
            mode: 'review',
            written_by: writer,
            accepted_by: by,
            texts: Object.fromEntries(item.passages.map((one) => [one.key, one.live ?? ''])),
        });
    }

    function intent(
        item: FixtureItem,
        userId: number,
        body: Record<string, unknown>,
    ): FixtureAnswer {
        const language = String(body.language ?? '');
        const person = Object.values(FIXTURE_PEOPLE).find((each) => each.id === userId) ?? null;
        if (!person || !roleOf(userId, language))
            return refusal(403, 'review_forbidden', 'Forbidden.');
        if (body.revision !== item.revision)
            return refusal(409, 'review_conflict', 'Changed meanwhile.', {
                item: { ...full(item, userId, language, '', null), passages: [] },
            });
        const allowed = can(item, userId, language);
        const name = String(body.intent);
        const gate: Record<string, boolean> = {
            save: allowed.save,
            mark_reviewed: allowed.confirm,
            submit: allowed.submit,
            publish: allowed.publish,
            accept: allowed.accept,
            return: allowed.return,
            withdraw: allowed.withdraw,
            discard: allowed.discard,
        };
        if (!gate[name]) return refusal(403, 'review_forbidden', 'Forbidden.');
        const sent = Array.isArray(body.passages)
            ? (body.passages as Record<string, unknown>[])
            : [];
        const refused = sent
            .filter((one) => typeof one.text !== 'string' || !String(one.text).trim())
            .map((one) => ({
                key: one.key,
                reason: 'empty',
                text: one.text ?? null,
                placed: null,
            }));
        if (refused.length)
            return refusal(422, 'review_passages_invalid', 'Some passages were refused.', {
                passages: refused,
            });
        for (const one of sent) {
            const target = item.passages.find((each) => each.key === one.key);
            if (target) target.working = String(one.text);
        }
        if (sent.length) {
            item.writtenAs = 'person';
            item.writtenBy = person;
        }
        const results: Record<string, string> = {
            save: 'saved',
            mark_reviewed: 'confirmed',
            submit: 'handed_in',
            publish: 'published',
            accept: 'accepted',
            return: 'returned',
            withdraw: 'withdrawn',
            discard: 'discarded',
        };
        if (name === 'mark_reviewed') {
            item.reviewedBy = person;
            item.reviewedAt = now();
        }
        if (name === 'submit')
            item.handedIn = { by: person, at: now(), note: String(body.note ?? '') };
        if (name === 'publish') publishTexts(item, person, person);
        if (name === 'accept') publishTexts(item, person, item.handedIn?.by ?? null);
        if (name === 'return') {
            item.returned = { by: person, at: now(), note: String(body.note ?? '') };
            item.handedIn = null;
        }
        if (name === 'withdraw') {
            item.publishedAt = null;
            item.reviewedBy = null;
            for (const one of item.passages) one.live = null;
        }
        if (name === 'discard') {
            for (const one of item.passages) one.working = null;
            item.writtenAs = null;
            item.writtenBy = null;
        }
        item.revision += 1;
        const answer = full(item, userId, language, '', null) as Record<string, unknown>;
        // An intent's answer carries the item without its text (section 7.4).
        answer.passages = [];
        answer.passages_total = 0;
        return json(200, { result: results[name], item: answer });
    }

    function handle(request: FixtureRequest): FixtureAnswer {
        log.push(request);
        const url = new URL(request.path, 'https://fixture.invalid/');
        const parts = url.pathname.replace(/^\/+/, '').split('/');
        if (parts[0] !== 'translation-review') return refusal(404, 'rest_no_route', 'No route.');
        const query = url.searchParams;
        const language = query.get('language') ?? '';
        const body = (request.body ?? {}) as Record<string, unknown>;
        const userId = request.userId;
        const route = parts.slice(1);
        const method = request.method.toUpperCase();

        if (method === 'GET' && route[0] === 'summary') {
            const languages = ['pl', 'de'].filter((tag) => roleOf(userId, tag));
            const kinds = (tag: string) =>
                (['item', 'course_item'] as const).map((kind) => {
                    const rows = items
                        .filter((item) => item.kind === kind)
                        .map((item) => row(item, tag));
                    const count = (test: (shown: ReturnType<typeof row>) => boolean) =>
                        rows.filter(test).length;
                    return {
                        kind,
                        label: kind === 'item' ? 'Library items' : 'Course resources',
                        opens: kind === 'item' ? 'editor' : 'link',
                        total: rows.length,
                        counts: {
                            missing: count((shown) => shown.state === 'missing'),
                            to_review: count((shown) => shown.state === 'to_review'),
                            reviewed: count((shown) => shown.state === 'reviewed'),
                            source_changed: count((shown) => shown.flags.source_changed),
                            has_draft: count((shown) => shown.flags.has_draft),
                            submitted: count((shown) => shown.flags.submitted),
                            suggestions: count((shown) => shown.suggestion_count > 0),
                        },
                    };
                });
            return json(200, {
                owner: 'library',
                label: 'Library',
                features: options.suggestions ? ['history', 'suggestions'] : ['history'],
                languages: languages.map((tag) => ({
                    language: tag,
                    role: roleOf(userId, tag),
                    kinds: kinds(tag),
                })),
            });
        }
        if (!roleOf(userId, language) && method === 'GET')
            return refusal(403, 'review_forbidden', 'Forbidden.');

        if (method === 'GET' && route[0] === 'items' && route.length === 1) {
            const refs = query.get('refs');
            const perPage = Number(query.get('per_page') ?? 25);
            const page = Number(query.get('page') ?? 1);
            const found = refs
                ? refs
                      .split(',')
                      .map(find)
                      .filter((item): item is FixtureItem => item !== null)
                : queue(
                      language,
                      query.get('filter') ?? '',
                      query.get('kind'),
                      query.get('search') ?? '',
                  );
            return json(200, {
                owner: 'library',
                language,
                page,
                per_page: perPage,
                total: found.length,
                items: found
                    .slice((page - 1) * perPage, page * perPage)
                    .map((item) => row(item, language)),
            });
        }
        if (method === 'POST' && route[0] === 'confirm') {
            const chosen = Array.isArray(body.items)
                ? (body.items as Record<string, unknown>[])
                : [];
            return json(200, {
                language: body.language,
                results: chosen.map((one) => {
                    const item = find(String(one.ref));
                    if (!item)
                        return { ref: one.ref, error: { code: 'review_not_found', message: '' } };
                    const answer = intent(item, userId, {
                        language: body.language,
                        revision: one.revision,
                        intent: 'mark_reviewed',
                    });
                    const data = answer.data as Record<string, unknown>;
                    return answer.status === 200
                        ? { ref: one.ref, result: 'confirmed' }
                        : { ref: one.ref, error: { code: data.code, message: data.message } };
                }),
            });
        }
        if (method === 'GET' && route[0] === 'grants') {
            if (roleOf(userId, language) !== 'staff')
                return refusal(403, 'review_forbidden', 'Forbidden.');
            const given = {
                granted_by: FIXTURE_PEOPLE.staff.id,
                granted_at: AT,
                granted_via: 'person',
                note: '',
            };
            return json(200, {
                page: 1,
                per_page: 50,
                total: language === 'pl' ? 2 : 0,
                people:
                    language === 'pl'
                        ? [
                              {
                                  user: FIXTURE_PEOPLE.editor,
                                  grants: [
                                      {
                                          id: 'g0000000000a1',
                                          language: 'pl',
                                          role: 'editor',
                                          scope: {},
                                          expires_at: null,
                                          assignment: null,
                                          ...given,
                                      },
                                  ],
                              },
                              {
                                  user: FIXTURE_PEOPLE.reviewer,
                                  grants: [
                                      {
                                          id: 'g0000000000a2',
                                          language: 'pl',
                                          role: 'reviewer',
                                          scope: { owner: 'library', kind: 'item' },
                                          expires_at: '2027-03-31T21:59:59Z',
                                          assignment: null,
                                          ...given,
                                      },
                                      {
                                          id: 'g0000000000a3',
                                          language: 'pl',
                                          role: 'reviewer',
                                          scope: { owner: 'library', refs: ['item.12', 'item.99'] },
                                          expires_at: null,
                                          assignment: null,
                                          ...given,
                                      },
                                  ],
                              },
                          ]
                        : [],
            });
        }
        if (method === 'POST' && route[0] === 'suggestions' && options.suggestions) {
            const id = Number(route[1]);
            const owner = items.find((item) => item.suggestions.some((one) => one.id === id));
            const suggestion = owner?.suggestions.find((one) => one.id === id);
            const person = Object.values(FIXTURE_PEOPLE).find((each) => each.id === userId);
            if (!owner || !suggestion || !person)
                return refusal(404, 'review_not_found', 'Not found.');
            if (suggestion.state !== 'open')
                return refusal(409, 'review_suggestion_decided', 'Decided.', {
                    suggestion: shownSuggestion(owner, suggestion),
                });
            suggestion.state = body.state === 'applied' ? 'applied' : 'declined';
            suggestion.decided = {
                by: person,
                at: now(),
                note: typeof body.note === 'string' ? body.note : null,
            };
            return json(200, { suggestion: shownSuggestion(owner, suggestion) });
        }

        const item = route[0] === 'items' && route[1] ? find(route[1]) : null;
        if (!item) return refusal(404, 'review_not_found', 'Not found.');
        if (method === 'GET' && route.length === 2) {
            const shown = full(
                item,
                userId,
                language,
                query.get('filter') ?? '',
                query.get('kind'),
            );
            const from = Number(query.get('from') ?? 0);
            const limit = Number(query.get('limit') ?? 200);
            return json(200, { ...shown, passages: shown.passages.slice(from, from + limit) });
        }
        if (method === 'POST' && route.length === 2) return intent(item, userId, body);
        if (route[2] === 'history') {
            const version = route[3]
                ? item.versions.find((one) => one.id === Number(route[3]))
                : null;
            const facts = (one: FixtureVersion, index: number) => ({
                id: one.id,
                published_at: one.published_at,
                mode: one.mode,
                written_by: one.written_by,
                accepted_by: one.accepted_by,
                accepted_via: one.accepted_by ? 'person' : null,
                published_by: null,
                machine_checked: null,
                source_hash: HASH,
                current: index === 0 && live(item),
            });
            if (method === 'GET' && route.length === 3)
                return json(200, { versions: item.versions.map(facts) });
            if (!version) return refusal(404, 'review_not_found', 'Not found.');
            if (method === 'GET' && route.length === 4)
                return json(200, {
                    version: {
                        ...facts(version, item.versions.indexOf(version)),
                        passages: item.passages.map((one) => ({
                            key: one.key,
                            label: one.label,
                            format: one.format,
                            text: version.texts[one.key] ?? '',
                        })),
                    },
                });
            if (method === 'POST' && route[4] === 'restore') {
                if (!can(item, userId, String(body.language)).restore)
                    return refusal(403, 'review_forbidden', 'Forbidden.');
                if (body.revision !== item.revision)
                    return refusal(409, 'review_conflict', 'Changed meanwhile.');
                for (const one of item.passages) one.working = version.texts[one.key] ?? null;
                item.writtenAs = 'person';
                item.writtenBy =
                    Object.values(FIXTURE_PEOPLE).find((each) => each.id === userId) ?? null;
                item.revision += 1;
                const answer = full(item, userId, String(body.language), '', null) as Record<
                    string,
                    unknown
                >;
                // An intent's answer carries the item without its text (section 7.4).
                answer.passages = [];
                answer.passages_total = 0;
                return json(200, { result: 'restored', item: answer });
            }
        }
        return refusal(404, 'rest_no_route', 'No route.');
    }

    return { handle, items, log, refOf };
}

export type ReviewFixture = ReturnType<typeof createReviewFixture>;
