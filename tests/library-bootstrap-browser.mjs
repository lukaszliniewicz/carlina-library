import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { execFileSync } from 'node:child_process';
import { mkdir, readFile, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { createRequire } from 'node:module';
import { chromium, expect } from '@playwright/test';
import { commentFixture } from '../src/components/comments/commentTestFixture.ts';
import { categoryFixture } from '../src/utils/categoryTestFixture.ts';
const require = createRequire(import.meta.url);
const webpack = require('webpack');
const root = process.cwd();
// Project-generated synthetic video, no external/user media. Regenerate with:
// ffmpeg -nostdin -f lavfi -i color=c=black:s=64x64:r=2 -t 2 -an -c:v libx264
// -profile:v baseline -level 1 -pix_fmt yuv420p -map_metadata -1 -fflags +bitexact
// -flags:v +bitexact -movflags +faststart tests/fixtures/library-bootstrap/black-video.mp4
const syntheticVideo = await readFile(
    path.join(root, 'tests/fixtures/library-bootstrap/black-video.mp4'),
);
const build = path.join(root, '.cache/library-bootstrap-browser');
const output = path.join(root, 'output/library-bootstrap');
await mkdir(build, { recursive: true, mode: 0o700 });
await mkdir(output, { recursive: true, mode: 0o700 });
await new Promise((resolve, reject) =>
    webpack(
        {
            mode: 'development',
            devtool: false,
            entry: path.join(root, 'tests/fixtures/library-bootstrap/wordpress.js'),
            output: { path: build, filename: 'wordpress.js' },
            resolve: { tsconfig: false },
        },
        (error, stats) =>
            error || stats.hasErrors()
                ? reject(error || new Error(stats.toString({ all: false, errors: true })))
                : resolve(),
    ),
);
let origin;
let editorDestination = 'group';
let itemPresentation = null;
let relatedPresentation = null;
let coverAvailable = false;
let coverRequests = 0;
let malformedEditorSource = false;
let categoryScenario = false;
let malformedCategories = false;
let partialCategoryImport = false;
let categoryState = [];
const categoryWrites = [];
const freshCategories = () => [
    categoryFixture({ id: '10', name: 'Research', slug: 'research' }),
    categoryFixture({
        id: '11',
        name: 'History',
        slug: 'history',
        parent: '10',
        description: 'Retain this description',
        item_count: '1',
    }),
    categoryFixture({ id: '12', name: 'Journals', slug: 'journals', parent: '11' }),
    categoryFixture({ id: '13', name: 'Unparented collection', slug: 'unparented', parent: '99' }),
];

const editorSourceReads = [];
const bibliographyFixture = () => ({
    item_id: 23,
    expected_revision: 7,
    language_codes: ['en'],
    relations: [
        {
            relation_type: 'translation_of',
            source_item_id: 11,
            source_version_id: 0,
            source_citation: '',
            source_scope: 'full',
            scope_note: '',
            toc_citation: '',
        },
    ],
    provenance: {
        prepared_by: '',
        supplied_by: '',
        authorisation: { basis: '', issuer: '', evidence: '' },
        review_scope: '',
    },
});
let bibliographyState = bibliographyFixture();
let bibliographyReply = 'normal';
let malformedSourceChoices = false;
let editorTypeScenario = false;
let malformedEditorTypes = false;
const bibliographyWrites = [];
const mainEditorWrites = [];
const bibliographySourceReads = [];

const presentationReads = [];
let discussion = [];
let nextDiscussionFailure = null;
let nextCommentFailure = null;
let nextCommentId = 20;
const discussionRequests = [];
const commentWrites = [];
const serverErrors = [];
const playbackRequests = [];
const readBody = async (request) => {
    const chunks = [];
    let bytes = 0;
    for await (const chunk of request) {
        bytes += chunk.length;
        assert.ok(bytes <= 65536);
        chunks.push(chunk);
    }
    return JSON.parse(Buffer.concat(chunks).toString('utf8'));
};
const commentNode = (rows, id) => {
    for (const row of rows) {
        if (row.id === id) return row;
        const child = commentNode(row.children, id);
        if (child) return child;
    }
    return null;
};
const json = (value) => JSON.stringify(value).replace(/</g, '\\u003c');
const server = createServer(async (request, response) => {
    try {
        const url = new URL(request.url, 'http://localhost');
        if (url.pathname === '/synthetic-cover.svg') {
            coverRequests++;
            response.setHeader('Cache-Control', 'no-store');
            response.writeHead(coverAvailable ? 200 : 404, { 'Content-Type': 'image/svg+xml' });
            response.end(
                coverAvailable
                    ? '<svg xmlns="http://www.w3.org/2000/svg" width="200" height="300" viewBox="0 0 200 300"><rect width="200" height="300" fill="#24445b"/><text x="100" y="145" text-anchor="middle" fill="white" font-size="18">Current cover</text></svg>'
                    : '',
            );
            return;
        }
        if (/^\/synthetic-playback\/(71|72)$/.test(url.pathname)) {
            assert.equal(url.searchParams.get('media_cap'), 'synthetic+cap');
            const range = request.headers.range;
            playbackRequests.push({ path: url.pathname, range: range || null });
            const match = range ? /^bytes=(\d+)-(\d*)$/.exec(range) : null;
            const start = match ? Number(match[1]) : 0;
            const end = match?.[2]
                ? Math.min(Number(match[2]), syntheticVideo.length - 1)
                : syntheticVideo.length - 1;
            if ((range && !match) || start > end || start >= syntheticVideo.length) {
                response.writeHead(416, { 'Content-Range': `bytes */${syntheticVideo.length}` });
                response.end();
                return;
            }
            response.writeHead(range ? 206 : 200, {
                'Content-Type': 'video/mp4',
                'Accept-Ranges': 'bytes',
                'Content-Length': end - start + 1,
                ...(range
                    ? { 'Content-Range': `bytes ${start}-${end}/${syntheticVideo.length}` }
                    : {}),
            });
            response.end(
                request.method === 'HEAD' ? undefined : syntheticVideo.subarray(start, end + 1),
            );
            return;
        }
        if (/^\/synthetic-captions\/(en|fr)$/.test(url.pathname)) {
            assert.equal(request.headers.range, undefined, 'VTT captions use a full-body GET.');
            response.setHeader('Content-Type', 'text/vtt');
            response.end('WEBVTT\n\n00:00.000 --> 00:01.900\nSynthetic caption.\n');
            return;
        }
        if (
            ['/site/network/groups/circle/library/', '/books/collection/circle/'].includes(
                url.pathname,
            )
        ) {
            response.setHeader('Content-Type', 'text/html');
            response.end('<!doctype html><h1>Authorized collection destination</h1>');
            return;
        }
        const manager = url.pathname === '/books/manage';
        const editor = ['/books/edit-item/23', '/books/add-item'].includes(url.pathname);
        if (editor || manager || url.pathname === '/' || url.pathname.startsWith('/item/')) {
            const mode = url.pathname.startsWith('/item/') ? 'item' : 'catalogue';
            const fixture = JSON.parse(
                execFileSync('php', ['tests/fixtures/library-bootstrap/render.php', mode, origin], {
                    cwd: root,
                    encoding: 'utf8',
                }),
            );
            const seed = {
                seed_version: 2,
                items: [fixture.item],
                total: 1,
                pages: 1,
                page: 1,
                lang: 'en',
                fresh_until:
                    Math.floor(Date.now() / 1000) + (url.searchParams.has('expired') ? -60 : 60),
            };
            const discussionUser = mode === 'item' && url.searchParams.has('discussion');
            const presentationUser = mode === 'item' && url.searchParams.has('presentation');
            const settings = {
                library_page_url: origin + (editor || manager ? '/books/' : '/'),
                app_base_path: editor || manager ? '/books' : '/',
                is_logged_in: editor || manager || discussionUser,
                user_id: editor || manager || discussionUser ? 7 : 0,
                is_editor_or_admin: manager,
                locale: 'en',
                languages: ['en'],
                login_url: '/login',
                features: { localization: mode === 'catalogue' || presentationUser },
                rest_url: origin + '/api/',
                rest_nonce: 'fixture-only',
            };
            const initial = {
                route: mode,
                params: { slug: 'fixture-book' },
                data: mode === 'catalogue' ? seed : fixture.item,
            };
            // `appearance=products` is the Library's own packaged provider, as on
            // any theme without appearance integration (Twenty Twenty-Five);
            // `appearance=document` stands for a theme that owns the whole page.
            const appearanceScope = url.searchParams.get('appearance');
            const appearance = ['products', 'document'].includes(appearanceScope)
                ? `<script src="/appearance-bootstrap.js" data-iarf-owner="${appearanceScope === 'document' ? 'iarf-theme' : 'free-library'}" data-iarf-scope="${appearanceScope}" data-iarf-storage-policy="allowed"></script>`
                : '';
            response.setHeader('Content-Type', 'text/html');
            response.end(
                `<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">${appearance}<link id="free-library-react-css" rel="stylesheet" href="/build/index.css"><style>body{margin:0;font-family:Arial,sans-serif}.theme-shell{padding-top:120px}</style></head><body><main class="theme-shell"><div id="free-library-app-root" class="free-library-app-scope">${fixture.html}</div></main><script>window.freeLibrarySettings=${json(settings)};window.freeLibraryInitialState=${json(initial)};history.replaceState(null,'',${json(url.pathname + (editor || manager || categoryScenario || presentationUser ? url.search : ''))}+location.hash);</script><script src="/wordpress.js"></script><script src="/build/index.js"></script></body></html>`,
            );
            return;
        }
        if (url.pathname.startsWith('/api/')) {
            const fixture = JSON.parse(
                execFileSync(
                    'php',
                    ['tests/fixtures/library-bootstrap/render.php', 'catalogue', origin],
                    { cwd: root, encoding: 'utf8' },
                ),
            );
            let data = [];
            let status = 200;
            if (url.pathname.includes('/taxonomies/content_category/')) {
                const nonce = request.headers['x-wp-nonce'];
                if (request.method === 'GET')
                    assert.ok(nonce === undefined || nonce === 'fixture-only');
                else assert.equal(nonce, 'fixture-only');
                if (request.method === 'GET') {
                    assert.ok(url.pathname.endsWith('/terms'));
                    assert.equal(url.search, '');
                    data = malformedCategories
                        ? [categoryFixture({ parent: 1 })]
                        : categoryScenario
                          ? categoryState
                          : [];
                } else {
                    assert.ok(categoryScenario);
                    const body = await readBody(request);
                    categoryWrites.push({ method: request.method, path: url.pathname, body });
                    if (url.pathname.endsWith('/bulk-add')) {
                        assert.deepEqual(Object.keys(body), ['terms']);
                        categoryState.push(
                            categoryFixture({
                                id: '15',
                                name: body.terms[0].name,
                                slug: 'created-prefix',
                            }),
                        );
                        status = partialCategoryImport ? 500 : 200;
                        data = {
                            message: partialCategoryImport
                                ? 'Synthetic partial import failure.'
                                : 'Categories imported.',
                        };
                    } else if (request.method === 'POST') {
                        assert.deepEqual(Object.keys(body).sort(), ['name', 'parent']);
                        categoryState.push(
                            categoryFixture({
                                id: '14',
                                name: body.name,
                                slug: 'new-subject',
                                parent: body.parent,
                            }),
                        );
                        status = 201;
                        data = { id: '14', message: 'Term added successfully.' };
                    } else {
                        assert.equal(request.method, 'PUT');
                        assert.equal(url.pathname, '/api/taxonomies/content_category/terms/11');
                        assert.deepEqual(Object.keys(body).sort(), [
                            'description',
                            'name',
                            'parent',
                        ]);
                        categoryState = categoryState.map((row) =>
                            Number(row.id) === 11 ? { ...row, ...body } : row,
                        );
                        data = { id: '11', message: 'Term updated successfully.' };
                    }
                }
            } else if (
                url.pathname === '/api/comments' ||
                /^\/api\/comments\/\d+$/.test(url.pathname)
            ) {
                const headers = {
                    nonce: request.headers['x-wp-nonce'],
                    share: request.headers['x-free-library-share-token'],
                };
                if (request.method === 'GET' && headers.nonce === undefined) {
                    data = [];
                    response.writeHead(200, { 'Content-Type': 'application/json' });
                    response.end(JSON.stringify(data));
                    return;
                }
                assert.equal(headers.nonce, 'fixture-only');
                if (request.method === 'GET') {
                    assert.equal(url.searchParams.get('item_id'), String(fixture.item.id));
                    discussionRequests.push({ ...headers, method: 'GET' });
                    if (nextDiscussionFailure) {
                        const failure = nextDiscussionFailure;
                        nextDiscussionFailure = null;
                        response.writeHead(failure.data.status, {
                            'Content-Type': 'application/json',
                        });
                        response.end(JSON.stringify(failure));
                        return;
                    }
                    data = discussion;
                } else {
                    assert.equal(headers.share, 'synthetic-discussion');
                    const body = request.method === 'DELETE' ? null : await readBody(request);
                    if (request.method === 'DELETE') {
                        const chunks = [];
                        for await (const chunk of request) chunks.push(chunk);
                        assert.equal(Buffer.concat(chunks).length, 0);
                    }
                    commentWrites.push({
                        method: request.method,
                        path: url.pathname,
                        ...headers,
                        body,
                    });
                    if (nextCommentFailure) {
                        const failure = nextCommentFailure;
                        nextCommentFailure = null;
                        response.writeHead(failure.data.status, {
                            'Content-Type': 'application/json',
                        });
                        response.end(JSON.stringify(failure));
                        return;
                    }
                    const id = Number(url.pathname.split('/').at(-1));
                    if (request.method === 'POST') {
                        assert.equal(url.pathname, '/api/comments');
                        assert.deepEqual(Object.keys(body).sort(), [
                            'content',
                            'item_id',
                            'parent_id',
                            'rating',
                            'type',
                        ]);
                        assert.equal(body.item_id, fixture.item.id);
                        data = commentFixture({
                            item_id: fixture.item.id,
                            id: nextCommentId++,
                            content: `<p>${body.content}</p>`,
                            parent_id: body.parent_id,
                            type: body.type,
                            rating: body.rating,
                        });
                        if (body.parent_id === 0) discussion.push(data);
                        else commentNode(discussion, body.parent_id).children.push(data);
                        status = 201;
                    } else if (request.method === 'PUT') {
                        assert.deepEqual(Object.keys(body), ['content']);
                        const row = commentNode(discussion, id);
                        assert.ok(row);
                        row.content = `<p>${body.content}</p>`;
                        data = { ...row, children: [] };
                    } else {
                        assert.equal(request.method, 'DELETE');
                        const row = commentNode(discussion, id);
                        assert.ok(row);
                        data = { ...row, children: [] };
                        if (row.children.length > 0) {
                            // A comment with replies stays as an authorless placeholder.
                            Object.assign(row, {
                                content: '',
                                status: 'removed',
                                user_id: 0,
                                author_name: '',
                                author_avatar_url: '',
                                rating: 0,
                            });
                        } else if ((row.parent_id ?? 0) === 0)
                            discussion = discussion.filter((entry) => entry.id !== id);
                        else {
                            const parent = commentNode(discussion, row.parent_id);
                            parent.children = parent.children.filter((entry) => entry.id !== id);
                        }
                    }
                }
                response.writeHead(status, { 'Content-Type': 'application/json' });
                response.end(JSON.stringify(data));
                return;
            }
            if (url.pathname.endsWith('/collections/4')) {
                assert.equal(url.searchParams.get('navigation_only'), 'true');
                assert.equal(request.headers['x-wp-nonce'], 'fixture-only');
                if (editorDestination === 'unavailable') {
                    response.writeHead(500, { 'Content-Type': 'application/json' });
                    response.end(JSON.stringify({ code: 'synthetic_navigation_unavailable' }));
                    return;
                }
                data = {
                    id: 4,
                    group_library_url:
                        editorDestination === 'group'
                            ? origin + '/site/network/groups/circle/library/'
                            : 'https://other.invalid/groups/circle/',
                    permalink: origin + '/books/collection/circle/',
                };
            } else if (url.pathname === '/api/items/23/bibliography') {
                assert.equal(request.headers['x-wp-nonce'], 'fixture-only');
                assert.equal(request.headers['x-free-library-share-token'], undefined);
                if (request.method === 'PATCH') {
                    const body = await readBody(request);
                    assert.deepEqual(Object.keys(body).sort(), [
                        'expected_revision',
                        'language_codes',
                        'provenance',
                        'relations',
                    ]);
                    assert.equal(body.expected_revision, bibliographyState.expected_revision);
                    assert.equal(JSON.stringify(body).includes('draftKey'), false);
                    bibliographyWrites.push({
                        method: request.method,
                        path: url.pathname,
                        nonce: request.headers['x-wp-nonce'],
                        body,
                    });
                    bibliographyState = {
                        item_id: 23,
                        ...body,
                        expected_revision:
                            body.expected_revision + (bibliographyReply === 'newer' ? 2 : 1),
                    };
                } else assert.equal(request.method, 'GET');
                data = bibliographyState;
            } else if (url.pathname.endsWith('/items/23')) {
                if (request.method === 'POST') {
                    assert.equal(request.headers['x-wp-nonce'], 'fixture-only');
                    const chunks = [];
                    let bytes = 0;
                    for await (const chunk of request) {
                        bytes += chunk.length;
                        assert.ok(bytes <= 65536);
                        chunks.push(chunk);
                    }
                    const saved = JSON.parse(Buffer.concat(chunks).toString('utf8'));
                    mainEditorWrites.push(saved);
                    assert.deepEqual(saved.item_collections, [4]);
                    if (saved.expected_revision !== bibliographyState.expected_revision) {
                        status = 409;
                        data = {
                            code: 'item_revision_conflict',
                            data: {
                                status: 409,
                                expected_revision: bibliographyState.expected_revision,
                            },
                        };
                    } else data = { id: 23, status: 'publish' };
                } else {
                    data = {
                        id: 23,
                        title: 'Owned editor navigation',
                        description: '',
                        tags: '',
                        content_revision: bibliographyState.expected_revision,
                        is_recommendation: false,
                        recommendation_kind: 'community',
                        recommendation_provider_name: '',
                        recommendation_provider_url: '',
                        recommendation_editorial_note: '',
                        is_unlisted: false,
                        access_level: 'default',
                        visibility: 'public',
                        language_code: 'en',
                        youtube_id: '',
                        youtube_privacy: '',
                        publisher: '',
                        identifier_1: '',
                        identifier_2: '',
                        container_title: '',
                        part_detail_1: '',
                        part_detail_2: '',
                        extent: '',
                        date_display: '',
                        date_end: null,
                        submission_reason: '',
                        extra_data: null,
                        type_term_id: 1,
                        status: 'publish',
                        parent_id: 0,
                        thumbnail_path: null,
                        image_url: null,
                        thumbnail_url: null,
                        cover_url: null,
                        terms: { type: [{ term_id: 1, slug: 'book', name: 'Books' }] },
                        collections: [4],
                        authors: [],
                        versions: [],
                        structure: [],
                        auxiliary: [],
                    };
                }
            } else if (url.pathname === '/api/items/11') {
                assert.equal(request.method, 'GET');
                assert.equal(request.headers['x-wp-nonce'], 'fixture-only');
                assert.equal(url.searchParams.has('context'), false);
                editorSourceReads.push({
                    path: url.pathname,
                    context: url.searchParams.get('context'),
                    malformed: malformedEditorSource,
                });
                data = {
                    id: 11,
                    title: 'Current source work',
                    description: '<p>Source template description.</p>',
                    terms: { type: [{ name: 'Books', slug: 'book' }] },
                    tags: 'history',
                    is_unlisted: false,
                    access_level: 'default',
                    visibility: 'public',
                    authors_full: malformedEditorSource
                        ? { id: 21 }
                        : [
                              {
                                  id: '21',
                                  name: 'Source author',
                                  display_name: 'Printed source author',
                                  role: 'author',
                                  slug: 'source-author',
                                  photo_url: '',
                              },
                              {
                                  id: '22',
                                  name: 'Former source translator',
                                  display_name: 'Former source translator',
                                  role: 'translator',
                                  slug: 'source-translator',
                                  photo_url: '',
                              },
                          ],
                    publisher: 'Source publisher',
                    parent_id: 3,
                    collections: [4],
                    references: [{ id: 30, title: 'Source citation' }],
                    thumbnail_path: 'source/cover.jpg',
                    versions: [
                        {
                            id: 31,
                            file_type: 'pdf',
                            source_type: 'file',
                            source_value: 'source.pdf',
                        },
                    ],
                };
            } else if (url.pathname.endsWith('/items/facets'))
                data = {
                    type: [{ value: 'book', count: 1 }],
                    content_category: categoryScenario
                        ? [
                              { value: 'history', count: 1 },
                              { value: 'unlisted-choice', count: 1 },
                          ]
                        : [],
                    language: [{ value: 'en', count: 1 }],
                    author: [],
                };
            else if (url.pathname.endsWith('/languages'))
                data = {
                    languages: [
                        {
                            language_code: 'en',
                            native_name: 'English',
                            english_name: 'English',
                            enabled: true,
                            is_default: true,
                        },
                    ],
                };
            else if (url.pathname.endsWith('/taxonomies/type/terms')) {
                const nativeType = (overrides) => ({
                    id: 1,
                    name: 'Books',
                    slug: 'book',
                    description: null,
                    parent: 0,
                    media_type: 'document',
                    allowed_formats: null,
                    allowed_roles: null,
                    is_subsidiary: '0',
                    show_in_catalogue: '1',
                    logical_archetype: 'singular',
                    type_config: null,
                    item_count: '0',
                    ...overrides,
                });
                data = [
                    nativeType({
                        id: malformedEditorSource || malformedEditorTypes ? '1broken' : '1',
                        ...(editorTypeScenario
                            ? {
                                  allowed_roles: 'Compiler,Translator',
                                  type_config: JSON.stringify({
                                      fields: {
                                          publisher: { label: 'Imprint', type: 'text' },
                                          invalid: null,
                                      },
                                      custom_fields: [
                                          {
                                              key: 'editorial_note',
                                              label: 'Editorial note',
                                              type: 'textarea',
                                          },
                                          null,
                                      ],
                                      allowed_auxiliary_types: ['handout', 'related-reading'],
                                  }),
                              }
                            : {}),
                    }),
                ];
                if (editorTypeScenario)
                    data.push(
                        nativeType({ id: '7', name: 'Handout', slug: 'handout', is_subsidiary: 1 }),
                        nativeType({
                            id: '8',
                            name: 'Related reading',
                            slug: 'related-reading',
                            is_subsidiary: 1,
                        }),
                    );
            } else if (url.pathname.endsWith('/items')) {
                data = [fixture.item];
                response.setHeader('X-WP-TotalPages', '1');
                response.setHeader('X-WP-Total', '1');
            } else if (/\/items\/[1-9]\d*\/document-resource$/.test(url.pathname)) {
                if (!url.pathname.endsWith('/items/9/document-resource'))
                    assert.equal(request.headers['x-wp-nonce'], 'fixture-only');
                data = {
                    item_id: Number(url.pathname.split('/').at(-2)),
                    language_codes: [],
                    related_items: [],
                    ...relatedPresentation,
                };
                if (data.item_id === 11) {
                    bibliographySourceReads.push({
                        path: url.pathname,
                        nonce: request.headers['x-wp-nonce'],
                        malformed: malformedSourceChoices,
                    });
                    Object.assign(data, {
                        metadata_only: false,
                        versions: malformedSourceChoices
                            ? {}
                            : [
                                  {
                                      id: 51,
                                      file_type: 'pdf',
                                      label: 'Current source file',
                                      language_codes: ['en'],
                                  },
                              ],
                    });
                }
            } else if (url.pathname.includes('/items/slug/')) {
                data = fixture.item;
                if (itemPresentation) {
                    const nonce = request.headers['x-wp-nonce'];
                    assert.ok(nonce === undefined || nonce === 'fixture-only');
                    const requested = url.searchParams.get('lang') || 'en';
                    presentationReads.push(requested);
                    data = {
                        ...data,
                        ...itemPresentation,
                        source_language: 'en',
                        requested_language: requested,
                        resolved_language: ['en', 'fr'].includes(requested) ? requested : 'en',
                    };
                }
            }
            response.statusCode = status;
            response.setHeader('Content-Type', 'application/json');
            response.end(JSON.stringify(data));
            return;
        }
        const filename = path.basename(url.pathname);
        const file =
            url.pathname === '/wordpress.js'
                ? path.join(build, filename)
                : url.pathname === '/appearance-bootstrap.js'
                  ? path.join(root, 'free-library/includes/appearance-v1/bootstrap.js')
                  : path.join(root, 'free-library/build', filename);
        response.setHeader(
            'Content-Type',
            filename.endsWith('.css') ? 'text/css' : 'application/javascript',
        );
        response.end(await readFile(file));
    } catch (error) {
        serverErrors.push(error.message);
        response.writeHead(500);
        response.end(String(error));
    }
});
await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
origin = `http://127.0.0.1:${server.address().port}`;
let browser;
const results = [];
try {
    browser = await chromium.launch({ headless: true });
    for (const width of [1440, 390])
        for (const mode of ['catalogue', 'item']) {
            const page = await browser.newPage({
                viewport: { width, height: 1000 },
                locale: 'en-US',
                reducedMotion: 'reduce',
            });
            const errors = [],
                requests = [];
            page.on('pageerror', (error) => errors.push(error.message));
            page.on('request', (request) => {
                if (request.url().includes('/api/')) requests.push(new URL(request.url()).pathname);
            });
            let release;
            const delayed = new Promise((resolve) => {
                release = resolve;
            });
            await page.route('**/build/index.js', async (route) => {
                await delayed;
                await route.continue();
            });
            await page.goto(origin + (mode === 'item' ? '/item/fixture-book' : '/'), {
                waitUntil: 'commit',
            });
            await expect(page.getByRole('status')).toHaveText('Loading Library...');
            const skeleton = page.locator(`#free-library-app-root > .free-library-boot--${mode}`);
            await expect(skeleton).toBeVisible();
            const label = await page
                .locator('.free-library-boot__label')
                .evaluate((node) => node.getBoundingClientRect().width);
            assert.ok(label <= 1, 'The loading text is visually hidden behind the skeleton.');
            assert.ok(
                (await skeleton.boundingBox()).height >= 600,
                'The skeleton reserves roughly the height of the first view.',
            );
            await expect(skeleton.locator('[aria-hidden="true"]').first()).toBeAttached();
            await expect(page.locator('h1')).toHaveCount(0);
            await expect(page.locator('img, .fl-item-card, .fl-faux-cover')).toHaveCount(0);
            await expect(page.locator('.free-library-public-fallback')).toHaveCount(0);
            await page.screenshot({ path: path.join(output, `${mode}-${width}-loading.png`) });
            release();
            await page.locator('#free-library-app-root.mounted').waitFor();
            await expect(page.locator('h1')).toHaveCount(1);
            await expect(page.locator('h1')).toHaveText(
                mode === 'item' ? 'Collected essays on freedom of belief' : 'Carlina Library',
            );
            await expect(
                page.locator('#free-library-app-root > .free-library-loading'),
            ).not.toBeVisible();
            await expect(page.locator('.free-library-ssr, .fl-collection-ssr')).toHaveCount(0);
            await expect(page.locator('.fl-faux-cover:visible').first()).toBeVisible();
            const rendered = await page.locator('h1').innerText();
            assert.ok(rendered.length > 0, 'Public text must exist in the rendered Shadow DOM.');
            assert.equal(
                await page.evaluate(() => document.documentElement.scrollWidth),
                width,
                'No horizontal overflow.',
            );
            const listReads = requests.filter((value) => value.endsWith('/items')).length;
            if (mode === 'catalogue')
                assert.equal(
                    listReads,
                    0,
                    'A fresh matching initial seed avoids a duplicate list request.',
                );
            assert.deepEqual(errors, []);
            await page.screenshot({ path: path.join(output, `${mode}-${width}-react.png`) });
            results.push({ width, mode, rendered, listReads, errors });
            await page.close();
        }
    const stale = await browser.newPage({ locale: 'en-US' });
    const staleRequests = [];
    stale.on('request', (request) => staleRequests.push(new URL(request.url()).pathname));
    await stale.goto(origin + '/?expired=1');
    await stale.locator('#free-library-app-root.mounted').waitFor();
    assert.equal(
        staleRequests.filter((value) => value.endsWith('/items')).length,
        1,
        'An expired seed makes exactly one list request.',
    );
    await stale.close();
    const nojs = await browser.newPage({
        javaScriptEnabled: false,
        viewport: { width: 390, height: 844 },
    });
    await nojs.goto(origin);
    await expect(nojs.locator('.free-library-public-fallback h1')).toHaveText('Carlina Library');
    await expect(nojs.locator('.free-library-public-fallback li')).toHaveCount(10);
    await expect(nojs.getByRole('link', { name: 'Next page', exact: true })).toHaveAttribute(
        'href',
        origin + '/?fl_page=2',
    );
    await expect(nojs.locator('.free-library-loading')).not.toBeVisible();
    await expect(nojs.locator('img, button')).toHaveCount(0);
    await nojs.goto(origin + '/item/fixture-book');
    await expect(nojs.locator('h1')).toHaveText('Collected essays on freedom of belief');
    await nojs.getByText('Table of contents', { exact: true }).click();
    await expect(nojs.getByText('Communities and ideas', { exact: true })).toBeVisible();
    await nojs.screenshot({ path: path.join(output, 'item-390-noscript.png') });
    await nojs.close();
    const broken = await browser.newPage();
    await broken.route('**/build/index.css', (route) => route.abort());
    await broken.goto(origin);
    await expect(broken.getByRole('alert')).toHaveText(
        'The Library could not be loaded. Reload this page to try again.',
    );
    await expect(broken.locator('.free-library-boot-error')).toBeVisible();
    await expect(broken.locator('.free-library-loading')).toHaveCount(0);
    await expect(broken.getByRole('status')).toHaveCount(0);
    await expect(broken.locator('h1:visible')).toHaveCount(0);
    await broken.close();
    // A light host page keeps its own background when the Library is dark, so
    // the app root paints the dark canvas: no text may sit on the light page.
    // The ratio composites the text over every background up to the page, the
    // shadow host included, over a white browser canvas.
    const contrastOnPage = (locator) =>
        locator.evaluate((element) => {
            const context = document.createElement('canvas').getContext('2d', {
                willReadFrequently: true,
            });
            const rgba = (value) => {
                context.clearRect(0, 0, 1, 1);
                context.fillStyle = value;
                context.fillRect(0, 0, 1, 1);
                const [r, g, b, a] = context.getImageData(0, 0, 1, 1).data;
                return [r, g, b, a / 255];
            };
            const layers = [];
            for (let node = element; node; node = node.parentElement ?? node.getRootNode().host)
                layers.push(rgba(getComputedStyle(node).backgroundColor));
            const over = (top, bottom) =>
                top.slice(0, 3).map((c, i) => c * top[3] + bottom[i] * (1 - top[3]));
            let background = [255, 255, 255];
            for (const layer of layers.reverse()) background = over(layer, background);
            const text = over(rgba(getComputedStyle(element).color), background);
            const luminance = (rgb) => {
                const [r, g, b] = rgb.map((c) => {
                    const v = c / 255;
                    return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4;
                });
                return 0.2126 * r + 0.7152 * g + 0.0722 * b;
            };
            const [lighter, darker] = [luminance(text), luminance(background)].sort(
                (a, b) => b - a,
            );
            return Math.round(((lighter + 0.05) / (darker + 0.05)) * 100) / 100;
        });
    const appearanceEvidence = [];
    for (const scenario of [
        { appearance: 'none', scheme: 'dark' },
        { appearance: 'products', scheme: 'dark' },
        { appearance: 'products', scheme: 'light', choose: 'Dark' },
        { appearance: 'document', scheme: 'dark' },
    ]) {
        const page = await browser.newPage({
            viewport: { width: 1280, height: 900 },
            locale: 'en-US',
            colorScheme: scenario.scheme,
        });
        const errors = [];
        page.on('pageerror', (error) => errors.push(error.message));
        await page.goto(origin + `/?appearance=${scenario.appearance}`);
        await page.locator('#free-library-app-root.mounted').waitFor();
        await page.locator('.fl-item-card').first().waitFor();
        if (scenario.choose) {
            await page.locator('summary[aria-label="Theme"]').click();
            await page.getByRole('radio', { name: scenario.choose, exact: true }).check();
            await page.keyboard.press('Escape');
        }
        const appRoot = page.locator('.free-library-react-app');
        await expect(
            page.locator('.free-library-app-scope[data-iarf-mode]').first(),
        ).toHaveAttribute('data-iarf-mode', 'dark');
        const canvas = await page
            .locator('.free-library-app-scope[data-free-library-canvas]')
            .last()
            .getAttribute('data-free-library-canvas');
        const rootBackground = await appRoot.evaluate(
            (element) => getComputedStyle(element).backgroundColor,
        );
        const evidence = { ...scenario, canvas, rootBackground };
        if (scenario.appearance === 'document') {
            // The coordinating theme darkens the page; the root still follows it.
            assert.equal(canvas, 'page');
            assert.equal(rootBackground, 'rgba(0, 0, 0, 0)');
        } else {
            assert.equal(canvas, 'own');
            evidence.title = await contrastOnPage(
                page.getByRole('heading', { level: 1, name: 'Carlina Library' }),
            );
            evidence.count = await contrastOnPage(page.getByText(/^\d+ results?$/).first());
            assert.ok(evidence.title >= 4.5, `${JSON.stringify(evidence)}: catalogue title`);
            assert.ok(evidence.count >= 4.5, `${JSON.stringify(evidence)}: results count`);
            await page.screenshot({
                path: path.join(
                    output,
                    `catalogue-light-host-${scenario.appearance}-${scenario.choose ? 'chosen' : 'system'}-dark.png`,
                ),
            });
        }
        assert.deepEqual(errors, []);
        appearanceEvidence.push(evidence);
        await page.close();
    }
    const editorNavigation = [];
    for (const destination of ['group', 'local', 'unavailable']) {
        editorDestination = destination;
        const page = await browser.newPage({ viewport: { width: 1000, height: 900 } });
        const errors = [];
        page.on('pageerror', (error) => errors.push(error.message));
        await page.goto(
            origin + '/books/edit-item/23?collection_id=4&group_slug=obsolete-untrusted-slug',
        );
        const save = page.getByRole('button', { name: 'Save Changes', exact: true });
        await expect(save).toBeEnabled();
        await page.screenshot({ path: path.join(output, `editor-${destination}-before-save.png`) });
        await save.click();
        const expected =
            destination === 'group'
                ? '/site/network/groups/circle/library/'
                : destination === 'local'
                  ? '/books/collection/circle/'
                  : '/books';
        await page.waitForURL(origin + expected);
        if (destination !== 'unavailable')
            await expect(page.getByRole('heading')).toHaveText('Authorized collection destination');
        assert.deepEqual(errors, []);
        editorNavigation.push({ destination, path: new URL(page.url()).pathname });
        await page.close();
    }
    const editorPrefill = [];
    for (const width of [1440, 390]) {
        const page = await browser.newPage({ viewport: { width, height: 1000 }, locale: 'en-US' });
        const errors = [];
        page.on('pageerror', (error) => errors.push(error.message));
        malformedEditorSource = true;
        await page.goto(origin + '/books/add-item?translation_of=11');
        await expect(
            page.getByRole('region', { name: 'Item editor', exact: true }).getByRole('alert'),
        ).toHaveText('Could not load the item editor. Please try again.');
        await expect(page.getByPlaceholder('Enter the full title of the item')).toHaveCount(0);
        malformedEditorSource = false;
        await page.getByRole('button', { name: 'Try again', exact: true }).click();
        await expect(page.getByPlaceholder('Enter the full title of the item')).toHaveValue(
            'Current source work [Translation]',
        );
        await expect(page.getByText('Printed source author', { exact: true })).toBeVisible();
        await expect(page.getByText('Former source translator', { exact: true })).toHaveCount(0);
        assert.equal(
            await page
                .locator('input')
                .evaluateAll((inputs) =>
                    inputs.some((input) => input.value === 'Source publisher'),
                ),
            false,
        );
        const geometry = await page.locator('.free-library-react-app').evaluate((element) => ({
            client: element.clientWidth,
            scroll: element.scrollWidth,
        }));
        assert.ok(geometry.scroll <= geometry.client + 1);
        await page.screenshot({
            path: path.join(output, `editor-prefill-${width}.png`),
            fullPage: true,
        });
        await page.getByRole('button', { name: 'Next', exact: true }).click();
        await expect(page.getByText('source.pdf', { exact: true })).toHaveCount(0);
        assert.deepEqual(errors, []);
        editorPrefill.push({
            width,
            malformedReadRetry: true,
            currentPublicContributor: true,
            freshEditionFields: true,
            geometry,
        });
        await page.close();
    }
    const editorTypeEvidence = [];
    editorTypeScenario = true;
    for (const width of [1440, 390]) {
        const page = await browser.newPage({ viewport: { width, height: 1000 }, locale: 'en-US' });
        const errors = [];
        page.on('pageerror', (error) => errors.push(error.message));
        malformedEditorTypes = true;
        await page.goto(origin + '/books/add-item?translation_of=11');
        await expect(
            page.getByRole('region', { name: 'Item editor', exact: true }).getByRole('alert'),
        ).toContainText('Could not load');
        await expect(page.getByPlaceholder('Enter the full title of the item')).toHaveCount(0);
        malformedEditorTypes = false;
        await page.getByRole('button', { name: 'Try again', exact: true }).click();
        await expect(page.getByPlaceholder('Enter the full title of the item')).toHaveValue(
            'Current source work [Translation]',
        );
        await page
            .getByRole('textbox', { name: 'Imprint', exact: true })
            .fill('Independent publisher');
        await page
            .getByRole('textbox', { name: 'Editorial note', exact: true })
            .fill('Keep this metadata');
        await page.getByRole('button', { name: 'Next', exact: true }).click();
        await page.getByRole('button', { name: 'Add Auxiliary Material', exact: true }).click();
        const materialType = page.getByRole('combobox', { name: 'Type', exact: true });
        await expect(materialType).toHaveValue('7');
        await materialType.selectOption('8');
        await expect(materialType).toHaveValue('8');
        const geometry = await page
            .locator('.free-library-react-app')
            .evaluate((element) => ({ client: element.clientWidth, scroll: element.scrollWidth }));
        assert.ok(geometry.scroll <= geometry.client + 1);
        await page.screenshot({
            path: path.join(output, `editor-type-registry-${width}.png`),
            fullPage: true,
        });
        assert.deepEqual(errors, []);
        editorTypeEvidence.push({
            width,
            nativeNumericStringIds: true,
            malformedRegistryRetry: true,
            metadataConfiguration: true,
            auxiliarySlugCompatibility: true,
            geometry,
        });
        await page.close();
    }
    editorTypeScenario = false;
    const categoryEvidence = [];
    categoryScenario = true;
    for (const width of [1440, 390]) {
        categoryState = freshCategories();
        malformedCategories = true;
        const page = await browser.newPage({ viewport: { width, height: 1000 }, locale: 'en-US' });
        const errors = [];
        page.on('pageerror', (error) => errors.push(error.message));
        await page.goto(origin + '/books/manage?tab=categories');
        await expect(
            page.getByRole('alert').filter({ hasText: 'Could not load categories' }),
        ).toBeVisible();
        await page.getByRole('textbox', { name: 'Category Name', exact: true }).fill('New subject');
        await expect(page.getByRole('button', { name: 'Add', exact: true })).toBeDisabled();
        malformedCategories = false;
        await page.getByRole('button', { name: 'Reload categories', exact: true }).click();
        await expect(page.getByRole('textbox', { name: 'Category Name', exact: true })).toHaveValue(
            'New subject',
        );
        await page.getByRole('button', { name: 'Add', exact: true }).click();
        await expect(
            page.getByRole('button', { name: 'Edit New subject', exact: true }),
        ).toBeVisible();
        const editorial = await browser.newPage({
            viewport: { width, height: 1000 },
            locale: 'en-US',
        });
        editorial.on('pageerror', (error) => errors.push(error.message));
        await editorial.goto(origin + '/books/add-item?translation_of=11');
        await editorial.getByRole('button', { name: 'Next', exact: true }).click();
        await editorial.getByRole('checkbox', { name: /^Catalogue record only:/ }).check();
        await editorial.getByRole('button', { name: 'Next', exact: true }).click();
        await editorial.getByRole('button', { name: 'Expand Research', exact: true }).click();
        await editorial.getByRole('checkbox', { name: 'History', exact: true }).check();
        await expect(
            editorial.getByRole('checkbox', { name: 'History', exact: true }),
        ).toBeChecked();
        await editorial.screenshot({
            path: path.join(output, `category-selector-${width}.png`),
            fullPage: true,
        });
        await editorial.close();
        await page.getByRole('button', { name: 'Edit History', exact: true }).click();
        const dialog = page.getByRole('dialog', { name: 'Edit category', exact: true });
        const parent = dialog.getByRole('combobox', { name: 'Parent Category', exact: true });
        await expect(parent.locator('option[value="11"], option[value="12"]')).toHaveCount(0);
        await dialog
            .getByRole('textbox', { name: 'Description', exact: true })
            .fill('Revised category description');
        await parent.selectOption('0');
        await dialog.screenshot({ path: path.join(output, `category-editor-${width}.png`) });
        await dialog.getByRole('button', { name: 'Save', exact: true }).click();
        await expect(dialog).toHaveCount(0);
        await page.getByRole('button', { name: 'Bulk Import Mode', exact: true }).click();
        await page
            .getByRole('textbox', { name: 'Bulk Import (Hierarchy via dashes)', exact: true })
            .fill('Created prefix\n- Remaining child');
        partialCategoryImport = true;
        const writesBefore = categoryWrites.length;
        await page.getByRole('button', { name: 'Import Categories', exact: true }).click();
        await expect(
            page.getByRole('alert').filter({ hasText: 'The change could not be confirmed' }),
        ).toBeVisible();
        partialCategoryImport = false;
        await page.getByRole('button', { name: 'Reload categories', exact: true }).click();
        await expect(
            page.getByRole('button', { name: 'Edit Created prefix', exact: true }),
        ).toBeVisible();
        await expect(
            page.getByRole('textbox', { name: 'Bulk Import (Hierarchy via dashes)', exact: true }),
        ).toHaveValue('Created prefix\n- Remaining child');
        assert.equal(categoryWrites.length, writesBefore + 1);
        await expect(
            page.getByRole('button', { name: 'Import Categories', exact: true }),
        ).toBeEnabled();
        const geometry = await page
            .locator('.free-library-react-app')
            .evaluate((element) => ({ client: element.clientWidth, scroll: element.scrollWidth }));
        assert.ok(geometry.scroll <= geometry.client + 1);
        await page.screenshot({
            path: path.join(output, `category-management-${width}.png`),
            fullPage: true,
        });
        await page.goto(origin + '/?category=missing-choice');
        let filters = page;
        if (width < 1024) {
            await page.getByRole('button', { name: /^Filters/ }).click();
            filters = page.getByRole('dialog', { name: 'Catalogue filters', exact: true });
        }
        malformedCategories = true;
        await filters.getByRole('button', { name: '1 selected', exact: true }).click();
        const choices = page.getByRole('dialog', { name: 'Categories', exact: true });
        await expect(choices.getByRole('alert')).toContainText('Could not load category names');
        await expect(
            choices.getByRole('checkbox', { name: 'missing-choice', exact: true }),
        ).toBeChecked();
        await expect(
            choices.getByRole('checkbox', { name: 'unlisted-choice', exact: true }),
        ).toBeVisible();
        malformedCategories = false;
        await choices.getByRole('button', { name: 'Try again', exact: true }).click();
        await expect(choices.getByRole('checkbox', { name: 'History', exact: true })).toBeVisible();
        await choices.getByRole('checkbox', { name: 'unlisted-choice', exact: true }).click();
        await expect
            .poll(() => new URL(page.url()).searchParams.get('category'))
            .toBe('missing-choice,unlisted-choice');
        // Router-driven facet/layout refresh may dismiss the compact popover.
        // Reload proves URL-owned choices survive independently of that overlay.
        await page.reload();
        filters = page;
        if (width < 1024) {
            await page.getByRole('button', { name: /^Filters/ }).click();
            filters = page.getByRole('dialog', { name: 'Catalogue filters', exact: true });
        }
        await filters.getByRole('button', { name: '2 selected', exact: true }).click();
        await expect(choices.getByRole('checkbox', { name: 'History', exact: true })).toBeVisible();
        await expect(
            choices.getByRole('checkbox', { name: 'unlisted-choice', exact: true }),
        ).toBeChecked();
        await expect(
            choices.getByRole('checkbox', { name: 'missing-choice', exact: true }),
        ).toBeChecked();
        await choices.screenshot({ path: path.join(output, `category-filter-${width}.png`) });
        await choices.getByRole('checkbox', { name: 'unlisted-choice', exact: true }).focus();
        await page.keyboard.press('Escape');
        await expect(choices).toHaveCount(0);
        if (width < 1024) await expect(filters).toBeVisible();
        await expect(
            filters.getByRole('button', { name: '2 selected', exact: true }),
        ).toBeFocused();

        assert.deepEqual(errors, []);
        categoryEvidence.push({
            width,
            malformedRegistryRetry: true,
            canonicalCreateAndUpdate: true,
            selfAndDescendantExclusion: true,
            partialImportReviewWithoutReplay: true,
            unknownChoiceRetention: true,
            geometry,
        });
        await page.close();
    }
    categoryScenario = false;
    const bibliographyEvidence = [];
    for (const width of [1440, 390]) {
        bibliographyState = bibliographyFixture();
        bibliographyReply = 'normal';
        editorDestination = 'group';
        malformedSourceChoices = true;
        const page = await browser.newPage({ viewport: { width, height: 1100 }, locale: 'en-US' });
        const errors = [];
        page.on('pageerror', (error) => errors.push(error.message));
        await page.goto(origin + '/books/edit-item/23?collection_id=4');
        const title = page.getByPlaceholder('Enter the full title of the item');
        await expect(title).toHaveValue('Owned editor navigation');
        await title.fill('My unsaved editorial text');
        const panel = page.getByRole('region', {
            name: 'Translations, editions and rights',
            exact: true,
        });
        await panel.getByRole('button', { name: /^Translations, editions and rights/ }).click();
        await panel.getByText('Edition, scope & citation details', { exact: true }).click();
        const source = panel.getByRole('combobox', { name: /Pinned source version/ });
        await source.focus();
        await expect(panel.getByRole('alert')).toContainText('Could not load source files.');
        await expect(
            panel.getByText('No pinnable files found on the source record.', { exact: true }),
        ).toHaveCount(0);
        malformedSourceChoices = false;
        await panel.getByRole('button', { name: 'Try again', exact: true }).click();
        await expect(source.locator('option[value="51"]')).toHaveText(
            '#51 · Current source file · en',
        );
        await source.selectOption('51');
        const before = bibliographyWrites.length;
        await panel.getByRole('button', { name: 'Save these details', exact: true }).click();
        await expect.poll(() => bibliographyWrites.length).toBe(before + 1);
        await expect(
            page.getByText('These details are saved.', { exact: true }).first(),
        ).toBeVisible();
        await expect(source).toHaveValue('51');
        await expect(title).toHaveValue('My unsaved editorial text');
        assert.equal(bibliographyWrites.at(-1).body.relations[0].source_version_id, 51);
        const geometry = await page
            .locator('.free-library-react-app')
            .evaluate((element) => ({ client: element.clientWidth, scroll: element.scrollWidth }));
        assert.ok(geometry.scroll <= geometry.client + 1);
        await page.screenshot({
            path: path.join(output, `bibliography-${width}.png`),
            fullPage: true,
        });
        // The following full-form POST must use revision 8 and retain the local title.
        await page.getByRole('button', { name: 'Save Changes', exact: true }).click();
        await page.waitForURL(origin + '/site/network/groups/circle/library/');
        assert.equal(mainEditorWrites.at(-1).expected_revision, 8);
        assert.equal(mainEditorWrites.at(-1).item_title, 'My unsaved editorial text');
        assert.deepEqual(errors, []);
        await page.close();
        bibliographyState = bibliographyFixture();
        bibliographyReply = 'newer';
        const uncertain = await browser.newPage({ viewport: { width, height: 1100 } });
        await uncertain.goto(origin + '/books/edit-item/23?collection_id=4');
        const recovery = uncertain.getByRole('region', {
            name: 'Translations, editions and rights',
            exact: true,
        });
        await recovery.getByRole('button', { name: /^Translations, editions and rights/ }).click();
        const savesBefore = bibliographyWrites.length;
        const save = recovery.getByRole('button', {
            name: 'Save these details',
            exact: true,
        });
        await save.click();
        await expect(recovery.getByRole('alert')).toContainText(
            'The bibliography save could not be confirmed.',
        );
        await expect(save).toBeDisabled();
        await expect(save).toHaveCSS('opacity', '0.6');
        const comparison = recovery.getByRole('link', {
            name: 'Open latest version in a new tab',
            exact: true,
        });
        await expect(comparison).toHaveAttribute('target', '_blank');
        await expect(comparison).toHaveAttribute('rel', 'noopener noreferrer');
        await expect(comparison).toHaveAttribute('href', uncertain.url());
        assert.equal(bibliographyWrites.length, savesBefore + 1);
        await expect(
            recovery.getByRole('button', { name: 'Reopen item', exact: true }),
        ).toBeVisible();
        await uncertain.screenshot({
            path: path.join(output, `bibliography-recovery-${width}.png`),
            fullPage: true,
        });
        await uncertain.close();
        bibliographyEvidence.push({
            width,
            sourceFailureRetry: true,
            capturedPatch: true,
            pinRetained: true,
            parentDraftAndRevisionPreserved: true,
            newerPostimageReopen: true,
            geometry,
        });
    }
    bibliographyState = bibliographyFixture();
    bibliographyReply = 'normal';
    malformedSourceChoices = false;
    // Real production bundle and native fetch against a loopback synthetic REST server.
    // This qualifies the client wire contract, not WordPress authorization or transaction behavior.
    discussion = [
        commentFixture({
            item_id: 9,
            children: [
                commentFixture({
                    id: 13,
                    item_id: 9,
                    parent_id: 11,
                    content: '<p>Retained child reply</p>',
                }),
            ],
        }),
    ];
    nextDiscussionFailure = {
        code: 'db_error',
        message: 'Private discussion diagnostic',
        data: { status: 500 },
    };
    const commentsPage = await browser.newPage({
        viewport: { width: 390, height: 844 },
        reducedMotion: 'reduce',
    });
    const commentErrors = [];
    commentsPage.on('pageerror', (error) => commentErrors.push(error.message));
    await commentsPage.goto(
        origin + '/item/fixture-book?discussion=1#share_token=synthetic-discussion',
    );
    await expect(commentsPage.locator('p[role="alert"]')).toHaveText(
        'Could not load the discussion.',
    );
    await expect(commentsPage.getByText('No comments yet', { exact: false })).toHaveCount(0);
    await commentsPage.evaluate(() =>
        window.wp.apiFetch.use(window.wp.apiFetch.createNonceMiddleware('different-sdk-nonce')),
    );
    await commentsPage.getByRole('button', { name: 'Retry', exact: true }).click();
    const rootDraft = commentsPage
        .getByRole('textbox', { name: 'Comment content', exact: true })
        .first();
    await rootDraft.fill('Unrelated root draft');
    const rootComment = commentsPage.locator('.free-library-comment-item').first();
    await rootComment.getByRole('button', { name: 'Edit', exact: true }).first().click();
    const editDraft = commentsPage
        .getByRole('textbox', { name: 'Comment content', exact: true })
        .nth(1);
    await editDraft.fill('Edited existing comment');
    await commentsPage.getByRole('button', { name: 'Update', exact: true }).click();
    await expect(commentsPage.getByText('Edited existing comment', { exact: true })).toBeVisible();
    await expect(commentsPage.getByText('Retained child reply', { exact: true })).toBeVisible();
    await expect(rootDraft).toHaveValue('Unrelated root draft');
    await rootDraft.fill('A wire-confirmed new comment');
    await commentsPage.getByRole('button', { name: 'Post', exact: true }).click();
    await expect(
        commentsPage.getByText('A wire-confirmed new comment', { exact: true }),
    ).toBeVisible();
    await expect(rootDraft).toHaveValue('');
    await rootComment.getByRole('button', { name: 'Reply', exact: true }).first().click();
    const replyDraft = commentsPage
        .getByRole('textbox', { name: 'Comment content', exact: true })
        .nth(1);
    await replyDraft.fill('A wire-confirmed reply');
    await commentsPage
        .locator('form')
        .nth(1)
        .getByRole('button', { name: 'Reply', exact: true })
        .click();
    await expect(commentsPage.getByText('A wire-confirmed reply', { exact: true })).toBeVisible();
    await rootComment.getByRole('button', { name: 'Delete', exact: true }).first().click();
    await commentsPage
        .getByRole('alertdialog')
        .getByRole('button', { name: 'Delete', exact: true })
        .click();
    await expect(commentsPage.getByText('Edited existing comment', { exact: true })).toHaveCount(0);
    // Deleting a comment with replies leaves a removed placeholder and keeps the replies.
    await expect(
        commentsPage.getByText('This comment has been removed.', { exact: true }),
    ).toBeVisible();
    await expect(commentsPage.getByText('Retained child reply', { exact: true })).toBeVisible();
    nextCommentFailure = {
        code: 'db_error',
        message: 'Private save diagnostic',
        data: { status: 500, comment_saved: true, comment_id: 22 },
    };
    await rootDraft.fill('A draft whose save needs review');
    await commentsPage.getByRole('button', { name: 'Post', exact: true }).click();
    await expect(commentsPage.locator('form [role="alert"]')).toHaveText(
        'Your comment was saved, but could not be reloaded. Refresh this page before trying again.',
    );
    await expect(rootDraft).toHaveValue('A draft whose save needs review');
    await expect(rootDraft).toHaveAttribute('readonly', '');
    await expect(commentsPage.getByRole('button', { name: 'Post', exact: true })).toBeDisabled();
    assert.ok(discussionRequests.every((request) => request.nonce === 'fixture-only'));
    assert.equal(discussionRequests.at(-1).share, 'synthetic-discussion');
    assert.deepEqual(
        commentWrites.map((request) => request.method),
        ['PUT', 'POST', 'POST', 'DELETE', 'POST'],
    );
    assert.equal(await commentsPage.evaluate(() => document.documentElement.scrollWidth), 390);
    assert.deepEqual(commentErrors, []);
    await commentsPage.screenshot({
        path: path.join(output, 'discussion-390-saved-review.png'),
        fullPage: true,
    });
    await commentsPage.close();
    const refusedPage = await browser.newPage({
        viewport: { width: 1440, height: 900 },
        reducedMotion: 'reduce',
    });
    refusedPage.on('pageerror', (error) => commentErrors.push(error.message));
    await refusedPage.goto(
        origin + '/item/fixture-book?discussion=1#share_token=synthetic-discussion',
    );
    const refusedDraft = refusedPage
        .getByRole('textbox', { name: 'Comment content', exact: true })
        .first();
    await refusedDraft.fill('Copyable refused draft');
    nextCommentFailure = { code: 'rest_cookie_invalid_nonce', data: { status: 403 } };
    await refusedPage.getByRole('button', { name: 'Post', exact: true }).click();
    await expect(refusedPage.locator('form [role="alert"]')).toHaveText(
        'Your session could not be verified. Copy your draft and reload the library before trying again.',
    );
    await expect(refusedDraft).toHaveValue('Copyable refused draft');
    await expect(refusedPage.getByRole('button', { name: 'Post', exact: true })).toBeDisabled();
    assert.equal(commentWrites.length, 6, 'Nonce refusal is sent once with no refresh/replay.');
    await refusedPage.screenshot({
        path: path.join(output, 'discussion-1440-session-refusal.png'),
        fullPage: true,
    });
    await refusedPage.close();
    const resourceFile = (id, overrides = {}) => ({
        id,
        version_role: 'main',
        source_type: 'local_file',
        file_type: 'application/pdf',
        readiness_status: 'ready',
        language_code: 'en',
        url: `/synthetic-delivery/${id}?inline=1&media_cap=synthetic%2Bcap`,
        ...overrides,
    });
    const canonicalResources = [
        {
            id: 31,
            title: 'Companion readings for the session',
            capabilities: { read_content: true },
            description: 'Canonical shared resource',
            assets: [
                resourceFile(41, {
                    original_filename: 'opaque-stored.pdf',
                    variant_label: 'opaque-stored.pdf',
                }),
            ],
            translations: [
                resourceFile(42, {
                    version_role: 'translated_document',
                    language_code: 'fr',
                    variant_label: 'Revised study edition',
                }),
            ],
            download_url: '/obsolete-resource-link',
        },
    ];
    itemPresentation = {
        capabilities: { read_content: true },
        publisher: 'Current imprint',
        type_config: { fields: { publisher: { label: 'Imprint', type: 'text' } } },
        available_languages: [
            { language: 'en', delivery_level: 'text', text: true, subtitles: false, audio: false },
            { language: 'fr', delivery_level: 'dubbed', text: true, subtitles: false, audio: true },
        ],
        auxiliary: canonicalResources,
        structure: [
            {
                id: 32,
                title: 'Resource session',
                capabilities: { read_content: true },
                language_code: 'en',
                assets: [resourceFile(43)],
                subtitles: [resourceFile(44, { version_role: 'subtitle', file_type: 'vtt' })],
                resources: [
                    {
                        id: 33,
                        title: 'Session reading',
                        capabilities: { read_content: true },
                        assets: [resourceFile(45)],
                    },
                ],
            },
        ],
    };
    const presentation = await browser.newPage({
        viewport: { width: 390, height: 844 },
        reducedMotion: 'reduce',
        locale: 'en-US',
    });
    const presentationErrors = [];
    presentation.on('pageerror', (error) => presentationErrors.push(error.message));
    await presentation.goto(origin + '/item/fixture-book?presentation=1&lang=fr');
    const language = presentation.getByRole('combobox', { name: /Content language/ });
    await expect(language).toHaveValue('fr');
    await expect(language.locator('option[value="fr"]')).toHaveText('French — Dubbed audio');
    await expect(presentation.locator('dt').filter({ hasText: /^Imprint$/ })).toBeVisible();
    await expect(presentation.locator('dd').filter({ hasText: /^Current imprint$/ })).toBeVisible();
    const sharedResources = presentation.locator('section').filter({
        has: presentation.getByRole('heading', { name: 'Shared Resources', exact: true }),
    });
    const rootFile = sharedResources.getByRole('link', {
        name: 'Download PDF - English',
        exact: true,
    });
    await expect(rootFile).toHaveAttribute('href', resourceFile(41).url);
    await expect(
        sharedResources.getByRole('link', {
            name: 'Translated text (PDF) - Revised study edition - French',
            exact: true,
        }),
    ).toBeVisible();
    await expect(sharedResources).not.toContainText('opaque-stored.pdf');
    await expect(presentation.locator('a[href="/obsolete-resource-link"]')).toHaveCount(0);
    await language.selectOption('en');
    await expect(language).toHaveValue('en');
    assert.deepEqual(presentationReads, ['fr', 'en']);
    assert.equal(await presentation.evaluate(() => document.documentElement.scrollWidth), 390);
    const session = presentation.getByRole('button', { name: /Resource session/ });
    await session.click();
    await expect(
        session.locator('..').getByRole('heading', { name: 'Session reading', exact: true }),
    ).toBeVisible();
    await expect(
        session.locator('..').getByRole('link', { name: 'Subtitles (VTT) - English', exact: true }),
    ).toHaveAttribute('href', resourceFile(44).url);
    assert.equal(await presentation.evaluate(() => document.documentElement.scrollWidth), 390);
    await sharedResources.screenshot({ path: path.join(output, 'resources-390-canonical.png') });
    await presentation.screenshot({
        path: path.join(output, 'presentation-390-canonical.png'),
        fullPage: true,
    });
    itemPresentation.type_config = '{broken';
    await presentation.reload();
    await expect(presentation.locator('h1')).toHaveText('Collected essays on freedom of belief');
    await expect(presentation.locator('dt').filter({ hasText: /^Publisher$/ })).toBeVisible();
    await expect(language).toHaveValue('en');
    itemPresentation.auxiliary = undefined;
    itemPresentation.resources = [
        { id: 34, title: 'Obsolete root mirror', download_url: '/obsolete-root-link' },
    ];
    itemPresentation.related_materials = [
        {
            id: 35,
            title: 'Obsolete mixed mirror',
            type_slug: 'document',
            download_url: '/obsolete-mixed-link',
        },
    ];
    await presentation.reload();
    await expect(presentation.locator('h1')).toHaveText('Collected essays on freedom of belief');
    await expect(presentation.getByText('Obsolete root mirror', { exact: true })).toHaveCount(0);
    await expect(presentation.getByText('Obsolete mixed mirror', { exact: true })).toHaveCount(0);
    itemPresentation.auxiliary = canonicalResources;
    await presentation.setViewportSize({ width: 1440, height: 1000 });
    await presentation.reload();
    await expect(rootFile).toHaveAttribute('href', resourceFile(41).url);
    await sharedResources.screenshot({ path: path.join(output, 'resources-1440-canonical.png') });
    assert.equal(await presentation.evaluate(() => document.documentElement.scrollWidth), 1440);
    itemPresentation.assets = [];
    itemPresentation.translations = [
        resourceFile(63, {
            version_role: 'translated_document',
            language_code: 'fr',
            language_label: 'French',
        }),
    ];
    await presentation.reload();
    const readPanel = presentation.getByRole('region', { name: 'Read', exact: true });
    await expect(readPanel.getByRole('link', { name: /^Read\b/ })).toHaveAttribute(
        'href',
        '/reader/63',
    );
    await readPanel.getByRole('button', { name: 'Download', exact: true }).click();
    await expect(
        readPanel.getByRole('link', { name: 'Download PDF', exact: true }),
    ).toHaveAttribute('href', resourceFile(63).url);
    await readPanel.getByRole('button', { name: 'Download', exact: true }).click();
    await readPanel.screenshot({
        path: path.join(output, 'root-downloads-1440-translated-only.png'),
    });
    await presentation.setViewportSize({ width: 390, height: 844 });
    await readPanel.screenshot({
        path: path.join(output, 'root-downloads-390-translated-only.png'),
    });
    assert.equal(await presentation.evaluate(() => document.documentElement.scrollWidth), 390);
    await presentation.setViewportSize({ width: 1440, height: 1000 });
    itemPresentation.translations = [];
    const sidebarActions = presentation.locator('.fl-area-sidebar');
    const rootDownloads = presentation.locator('#download-section');
    // Root courses keep their own canonical documents even though their root
    // recording player is suppressed in favor of the ordered curriculum.
    itemPresentation.terms = { type: [{ slug: 'course', name: 'Course' }] };
    itemPresentation.assets = [resourceFile(64)];
    await presentation.reload();
    await expect(
        rootDownloads.getByRole('link', { name: 'Download PDF', exact: true }),
    ).toHaveAttribute('href', resourceFile(64).url);
    await expect(sidebarActions.getByRole('link', { name: 'Read', exact: true })).toHaveAttribute(
        'href',
        '/reader/64',
    );
    await expect(
        sidebarActions.getByRole('link', { name: 'Watch Video', exact: true }),
    ).toHaveCount(0);
    delete itemPresentation.terms;
    itemPresentation.assets = [
        resourceFile(65, { variant_label: 'Scan edition', is_primary: true }),
        resourceFile(66, { file_type: 'epub', variant_label: 'Text edition', is_primary: false }),
    ];
    await presentation.reload();
    await expect(readPanel.getByRole('link', { name: /^Read PDF\b/ })).toHaveAttribute(
        'href',
        '/reader/65',
    );
    await expect(readPanel.getByRole('link', { name: /^Read EPUB\b/ })).toHaveAttribute(
        'href',
        '/reader/66',
    );
    await readPanel.getByRole('button', { name: 'Download', exact: true }).click();
    await expect(
        readPanel.getByRole('link', { name: 'Download PDF - Scan edition', exact: true }),
    ).toHaveAttribute('href', resourceFile(65).url);
    await expect(
        readPanel.getByRole('link', { name: 'Download EPUB - Text edition', exact: true }),
    ).toHaveAttribute('href', resourceFile(66).url);
    await expect(readPanel.getByText('Primary', { exact: true })).toHaveCount(0);
    await readPanel.screenshot({ path: path.join(output, 'action-reader-choice-1440.png') });
    await readPanel.getByRole('button', { name: 'Download', exact: true }).click();
    const relatedRecord = {
        item_id: 101,
        slug: 'source-edition',
        relation: 'translation_of',
        title: 'Original source edition',
        language_codes: ['fr'],
        translators: ['Synthetic contributor'],
        edition_label: 'Revised edition',
    };
    relatedPresentation = {
        language_codes: ['en', 'fr'],
        related_items: [
            relatedRecord,
            {
                ...relatedRecord,
                item_id: 102,
                slug: 'peer-edition',
                relation: 'group',
                title: 'Peer edition',
            },
        ],
    };
    await presentation.reload();
    const editions = presentation.getByRole('region', {
        name: 'Translations and editions',
        exact: true,
    });
    await expect(editions).toContainText('Sources and originals');
    await expect(editions).toContainText('Related editions');
    await expect(editions).toContainText('English, French');
    await expect(
        editions.getByRole('link').filter({ hasText: 'Original source edition' }),
    ).toHaveAttribute('href', '/item/source-edition');
    await editions.screenshot({ path: path.join(output, 'related-editions-1440.png') });
    await presentation.setViewportSize({ width: 390, height: 844 });
    await editions.screenshot({ path: path.join(output, 'related-editions-390.png') });
    assert.equal(await presentation.evaluate(() => document.documentElement.scrollWidth), 390);
    relatedPresentation = { language_codes: [], related_items: [{ ...relatedRecord, slug: '' }] };
    await presentation.reload();
    await expect(editions).toContainText('Original source edition');
    await expect(editions).not.toContainText('Language:');
    await expect(editions.getByRole('link')).toHaveCount(0);
    relatedPresentation = {
        language_codes: [],
        related_items: [{ ...relatedRecord, translators: {} }],
    };
    await presentation.reload();
    await expect(
        presentation.getByText('Could not load related editions.', { exact: true }),
    ).toBeVisible();
    relatedPresentation = { language_codes: ['fr'], related_items: [relatedRecord] };
    await presentation.getByRole('button', { name: 'Retry', exact: true }).click();
    await expect(editions).toContainText('Original source edition');
    relatedPresentation = null;

    const previousHeaderFields = {
        authors_full: itemPresentation.authors_full,
        sibling_translations: itemPresentation.sibling_translations,
        is_recommendation: itemPresentation.is_recommendation,
        recommendation_kind: itemPresentation.recommendation_kind,
        submission_reason: itemPresentation.submission_reason,
        submitter: itemPresentation.submitter,
    };
    const currentCredit = {
        id: '7',
        name: 'Canonical contributor name',
        display_name: 'Printed editor credit',
        role: 'editor',
        permalink: origin + '/author/current-contributor',
        bio: '<p>Current public contributor biography.</p>',
        photo_url: false,
    };
    Object.assign(itemPresentation, {
        authors_full: [currentCredit],
        sibling_translations: [
            {
                id: 105,
                title: 'French sibling',
                slug: 'edition/french',
                language_code: 'fr',
                language_label: 'French',
                permalink: '',
            },
            {
                id: 106,
                title: 'Japanese sibling',
                slug: 'japanese-edition',
                language_code: 'ja',
                language_label: 'Japanese',
                permalink: origin + '/item/japanese-edition',
            },
        ],
        is_recommendation: true,
        recommendation_kind: 'community',
        submission_reason: null,
        submitter: {
            id: 33,
            name: 'Current recommender',
            avatar_url: false,
            profile_url: '/members/current-recommender/',
        },
    });
    await presentation.reload();
    const itemHeader = presentation.locator('.fl-area-header');
    for (const width of [390, 1440]) {
        await presentation.setViewportSize({ width, height: 1000 });
        await expect(
            itemHeader.getByRole('link', { name: 'Printed editor credit', exact: true }),
        ).toHaveAttribute('href', currentCredit.permalink);
        await expect(itemHeader).toContainText('(Ed.)');
        await expect(
            itemHeader.getByRole('link', { name: 'Français', exact: true }),
        ).toHaveAttribute('href', '/item/edition%2ffrench');
        await expect(itemHeader.getByRole('link', { name: '日本語', exact: true })).toHaveAttribute(
            'href',
            origin + '/item/japanese-edition',
        );
        await expect(
            itemHeader.getByRole('link', { name: 'Current recommender', exact: true }),
        ).toHaveAttribute('href', '/members/current-recommender/');
        await expect(
            presentation
                .getByRole('heading', { name: 'Printed editor credit', exact: true })
                .getByRole('link'),
        ).toHaveAttribute('href', currentCredit.permalink);
        await expect(
            presentation.getByText('Current public contributor biography.', { exact: true }),
        ).toBeVisible();
        assert.equal(
            await presentation.evaluate(() => document.documentElement.scrollWidth),
            width,
        );
        await itemHeader.screenshot({ path: path.join(output, `item-header-${width}.png`) });
    }
    itemPresentation.authors_full = [{ ...currentCredit, display_name: { malformed: true } }];
    await presentation.reload();
    await expect(
        presentation.getByRole('alert').filter({ hasText: /^Error loading item\.$/ }),
    ).toBeVisible();
    await expect(presentation.getByText('Printed editor credit', { exact: true })).toHaveCount(0);
    itemPresentation.authors_full = [currentCredit];
    await presentation.getByRole('button', { name: 'Try again', exact: true }).click();
    await expect(
        itemHeader.getByRole('link', { name: 'Printed editor credit', exact: true }),
    ).toBeVisible();
    Object.assign(itemPresentation, previousHeaderFields);

    const previousStructureFields = Object.fromEntries(
        [
            'type_config',
            'structure',
            'cover_url',
            'thumbnail_url',
            'parent_title',
            'parent_slug',
        ].map((key) => [key, itemPresentation[key]]),
    );
    Object.assign(itemPresentation, {
        type_config: { display_style: 'grid' },
        structure: [
            { id: '201', title: 'Later issue', slug: 'issue/one?x=1', date_display: '2026' },
            { id: 202, title: 'Earlier issue', slug: '', date_display: '2024' },
        ],
        parent_title: 'Archive parent',
        parent_slug: 'archive/parent?x=1',
        cover_url: '/synthetic-cover.svg',
        thumbnail_url: null,
    });
    await presentation.reload();
    const sidebarCover = presentation.locator('.fl-area-sidebar');
    await expect(sidebarCover.locator('.fl-faux-cover')).toBeVisible();
    await expect.poll(() => coverRequests).toBeGreaterThan(0);
    coverAvailable = true;
    await presentation.reload();
    await expect(sidebarCover.locator('img')).toHaveAttribute('src', '/synthetic-cover.svg');
    await expect
        .poll(() => sidebarCover.locator('img').evaluate((image) => image.naturalWidth))
        .toBe(200);
    await expect.poll(() => coverRequests).toBeGreaterThan(1);
    await expect(
        presentation.getByRole('link', { name: 'Archive parent', exact: true }),
    ).toHaveAttribute('href', '/item/archive%2fparent%3fx%3d1');
    const archive = presentation.locator('.free-library-structure-grid-container');
    const archiveOrder = archive.getByRole('combobox', { name: 'Issue order', exact: true });
    await expect(archive.locator('h4')).toHaveText(['Later issue', 'Earlier issue']);
    await expect(archive.getByRole('link')).toHaveCount(1);
    await expect(archive.getByRole('link')).toHaveAttribute('href', '/item/issue%2fone%3fx%3d1');
    await archiveOrder.selectOption('oldest');
    await expect(archive.locator('h4')).toHaveText(['Earlier issue', 'Later issue']);
    await presentation.reload();
    await expect(archiveOrder).toHaveValue('default');
    await expect(archive.locator('h4')).toHaveText(['Later issue', 'Earlier issue']);
    for (const width of [390, 1440]) {
        await presentation.setViewportSize({ width, height: 1000 });
        assert.equal(
            await presentation.evaluate(() => document.documentElement.scrollWidth),
            width,
        );
        await archive.screenshot({ path: path.join(output, `hierarchy-archive-${width}.png`) });
        await presentation
            .locator('.fl-cover-frame:visible')
            .first()
            .screenshot({ path: path.join(output, `item-cover-${width}.png`) });
    }
    itemPresentation.type_config = { display_style: 'parts' };
    await presentation.reload();
    const parts = presentation.locator('section').filter({
        has: presentation.getByRole('heading', { name: 'Available parts', exact: true }),
    });
    await expect(parts.getByRole('link')).toHaveCount(1);
    await expect(parts.getByRole('link')).toHaveAttribute('href', '/item/issue%2fone%3fx%3d1');
    await expect(parts).toContainText('Catalogue details only');
    await presentation.setViewportSize({ width: 390, height: 844 });
    await parts.screenshot({ path: path.join(output, 'hierarchy-parts-390.png') });
    itemPresentation.type_config = { display_style: 'accordion' };
    itemPresentation.structure = [
        {
            id: '201',
            title: 'Denied outline',
            capabilities: { read_content: false },
            structure: [
                {
                    id: 203,
                    title: 'Readable descendant',
                    capabilities: { read_content: true },
                    language_code: 'en',
                    assets: [resourceFile(43)],
                },
            ],
        },
    ];
    await presentation.reload();
    const outline = presentation.getByRole('button').filter({ hasText: 'Denied outline' });
    await outline.click();
    await expect(outline).toHaveAttribute('aria-expanded', 'true');
    const expanded = outline.locator('..');
    await expect(expanded).toContainText('Readable descendant');
    await expect(
        expanded.getByRole('link', { name: 'Download PDF - English', exact: true }),
    ).toHaveAttribute('href', resourceFile(43).url);
    await presentation.reload();
    await expect(outline).toHaveAttribute('aria-expanded', 'false');
    itemPresentation.structure = { malformed: true };
    await presentation.reload();
    await expect(
        presentation.getByRole('alert').filter({ hasText: /^Error loading item\.$/ }),
    ).toBeVisible();
    Object.assign(itemPresentation, previousStructureFields);
    await presentation.getByRole('button', { name: 'Try again', exact: true }).click();
    await expect(presentation.locator('h1')).toHaveText('Collected essays on freedom of belief');

    await presentation.setViewportSize({ width: 1440, height: 1000 });
    itemPresentation.is_recommendation = true;
    itemPresentation.recommendation_kind = 'editorial';
    itemPresentation.recommendation = {
        kind: 'editorial',
        label: 'Selection',
        provider_name: 'Example provider',
        provider_url: 'https://provider.example/about',
    };
    itemPresentation.terms = { type: [{ slug: 'course', name: 'Course' }] };
    const currentDestination = 'https://provider.example/course?reference=synthetic%2Bcap';
    itemPresentation.assets = [
        resourceFile(67, {
            source_type: 'url',
            file_type: 'url',
            url: currentDestination,
            is_primary: true,
        }),
    ];
    itemPresentation.versions = [
        resourceFile(68, {
            source_type: 'url',
            url: 'https://provider.example/history',
            is_primary: true,
            superseded_by: 67,
        }),
    ];
    await presentation.reload();
    await expect(
        sidebarActions.getByRole('link', { name: 'Continue to provider', exact: true }),
    ).toHaveAttribute('href', currentDestination);
    itemPresentation.is_recommendation = false;
    delete itemPresentation.recommendation_kind;
    delete itemPresentation.recommendation;
    delete itemPresentation.terms;
    const nativeFile = (id, language) => ({
        ...resourceFile(id),
        file_type: 'video/mp4',
        playback_compatible: true,
        is_encrypted: false,
        language_code: language,
        timeline_group: 'original',
        url: `/synthetic-playback/${id}?inline=1&media_cap=synthetic%2Bcap`,
    });
    itemPresentation.media_type = 'video';
    itemPresentation.content_summary = { readable: false, watchable: true, downloadable: false };
    itemPresentation.assets = [nativeFile(71, 'en'), nativeFile(72, 'fr')];
    itemPresentation.subtitles = ['en', 'fr'].map((code, index) => ({
        ...resourceFile(81 + index),
        version_role: 'subtitle',
        file_type: 'vtt',
        is_encrypted: true,
        language_code: code,
        timeline_group: 'original',
        url: `/synthetic-captions/${code}?inline=1&media_cap=synthetic%2Bcap`,
    }));
    await presentation.reload();
    const watch = presentation.locator('#watch-section');
    const nativeVideo = watch.locator('video');
    await expect(nativeVideo).toHaveAttribute('src', nativeFile(71, 'en').url);
    await expect(
        sidebarActions.getByRole('link', { name: 'Watch Video', exact: true }),
    ).toHaveAttribute('href', '#watch-section');
    await expect.poll(() => nativeVideo.evaluate((video) => video.videoWidth)).toBe(64);
    await expect
        .poll(() => nativeVideo.evaluate((video) => video.textTracks[0]?.cues?.length))
        .toBe(1);
    const captionChoice = watch.getByRole('combobox', { name: 'Captions', exact: true });
    await expect(captionChoice).toHaveValue('en');
    await nativeVideo.evaluate((video) => {
        video.currentTime = 0.25;
    });
    await captionChoice.selectOption('off');
    await watch
        .getByRole('combobox', { name: 'Audio', exact: true })
        .selectOption({ label: 'French' });
    await expect(nativeVideo).toHaveAttribute('src', nativeFile(72, 'fr').url);
    await expect.poll(() => nativeVideo.evaluate((video) => video.videoWidth)).toBe(64);
    await expect.poll(() => nativeVideo.evaluate((video) => video.currentTime)).toBe(0.25);
    await expect(captionChoice).toHaveValue('off');
    await watch.screenshot({ path: path.join(output, 'playback-1440-canonical.png') });
    await presentation.setViewportSize({ width: 390, height: 844 });
    await watch.screenshot({ path: path.join(output, 'playback-390-canonical.png') });
    assert.equal(await presentation.evaluate(() => document.documentElement.scrollWidth), 390);
    await language.selectOption('fr');
    await expect(nativeVideo).toHaveAttribute('src', nativeFile(72, 'fr').url);
    await expect(captionChoice).toHaveValue('fr');
    // These API responses model already-authorized private sharing and then a
    // fresh denial. The PHP fixture separately proves the actual policy verdict.
    itemPresentation.visibility = 'private';
    itemPresentation.access_level = 'members_only';
    await presentation.reload();
    await expect(nativeVideo).toBeVisible();
    await expect(watch.getByRole('link', { name: 'Log in to view', exact: true })).toHaveCount(0);
    await expect.poll(() => nativeVideo.evaluate((video) => video.videoWidth)).toBe(64);
    await expect
        .poll(() =>
            nativeVideo.evaluate((video) =>
                Array.from(video.textTracks).some((track) => track.cues?.length === 1),
            ),
        )
        .toBe(true);
    const beforeDeniedPlayback = playbackRequests.length;
    itemPresentation.capabilities = { read_content: false };
    await presentation.reload();
    await expect(presentation.locator('video')).toHaveCount(0);
    await expect(rootFile).toHaveCount(0);
    await expect(watch.getByRole('link', { name: 'Log in to view', exact: true })).toBeVisible();
    assert.equal(playbackRequests.length, beforeDeniedPlayback);
    await watch.screenshot({ path: path.join(output, 'content-access-390-denied.png') });
    itemPresentation.capabilities = { read_content: true };
    await presentation.reload();
    await expect(nativeVideo).toBeVisible();
    itemPresentation.versions = itemPresentation.assets;
    itemPresentation.media_tracks = [
        {
            role: 'main',
            language: 'en',
            timeline_group: 'original',
            status: 'ready',
            is_primary: true,
            sources: [
                {
                    version_id: 71,
                    source_type: 'local_file',
                    source_value: '',
                    url: nativeFile(71, 'en').url,
                    playback_compatible: true,
                },
            ],
        },
    ];
    itemPresentation.youtube_id = 'AbCdEfG1234';
    itemPresentation.assets = [];
    itemPresentation.subtitles = [];
    await presentation.reload();
    await expect(presentation.locator('h1')).toHaveText('Collected essays on freedom of belief');
    await expect(presentation.locator('video')).toHaveCount(0);
    await expect(presentation.getByRole('heading', { name: 'Watch', exact: true })).toHaveCount(0);
    await expect(
        sidebarActions.getByRole('link', { name: 'Watch Video', exact: true }),
    ).toHaveCount(0);
    assert.ok(playbackRequests.some(({ path }) => path === '/synthetic-playback/71'));
    assert.ok(playbackRequests.some(({ path }) => path === '/synthetic-playback/72'));
    assert.deepEqual(presentationErrors, []);
    await presentation.close();
    itemPresentation = null;
    const itemPresentationEvidence = {
        canonicalConfiguration: true,
        malformedConfigurationContained: true,
        canonicalRootAndNestedResources: true,
        emittedDeliveryUrlsPreserved: true,
        legacyResourceMirrorsIgnored: true,
        canonicalNativeMetadataAndCaptions: true,
        currentPlaybackChoices: true,
        ignoredHistoricalDerivedAndFlatPlayback: true,
        currentHeaderCreditsAndSiblingEditions: true,
        headerMalformedReadRecovery: true,
        checkedHierarchyArchivePartsAndParentLinks: true,
        outlineIndependentContentAndFreshReadState: true,
        currentCoverFailureAndRetry: true,
        playbackRequests,
        languageReads: presentationReads,
        errors: presentationErrors,
    };
    assert.deepEqual(serverErrors, []);
    assert.deepEqual(commentErrors, []);
    const discussionWire = {
        reads: discussionRequests,
        writes: commentWrites,
        savedDraftRetained: true,
        nonceRefusal: true,
        commentsErrors: commentErrors,
    };
    await writeFile(
        path.join(output, 'results.json'),
        JSON.stringify(
            {
                results,
                staleSeed: true,
                noJavaScript: true,
                stylesheetFailure: true,
                editorNavigation,
                editorPrefill,
                editorTypeEvidence,
                categoryEvidence,
                categoryWrites,
                editorSourceReads,
                bibliographyEvidence,
                bibliographyWrites,
                bibliographySourceReads,
                discussionWire,
                itemPresentationEvidence,
                appearanceEvidence,
            },
            null,
            2,
        ),
    );
    console.log(
        JSON.stringify(
            {
                results,
                staleSeed: true,
                noJavaScript: true,
                stylesheetFailure: true,
                editorNavigation,
                editorPrefill,
                editorTypeEvidence,
                categoryEvidence,
                categoryWrites,
                editorSourceReads,
                bibliographyEvidence,
                bibliographyWrites,
                bibliographySourceReads,
                discussionWire,
                itemPresentationEvidence,
                appearanceEvidence,
            },
            null,
            2,
        ),
    );
} finally {
    await browser?.close();
    await new Promise((resolve) => server.close(resolve));
}
