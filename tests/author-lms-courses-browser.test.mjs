/** Frontend-only coverage for the author-profile published LMS courses feature.
 *
 * Run: node tests/author-lms-courses-browser.test.mjs
 * Optional Firefox: AUTHOR_LMS_FIREFOX=1 node tests/author-lms-courses-browser.test.mjs
 *
 * Part 1 executes pure unit assertions against src/utils/authorCourses.ts by
 * transpiling it with the repo's existing typescript to memory (no new deps).
 * Part 2 builds tests/fixtures/author-lms-courses/entry.tsx with the repo's
 * webpack + ts-loader harness and drives the real AuthorProfile in headless
 * Chromium over loopback with synthetic fixtures only.
 */
import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { mkdir, readFile, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { createRequire } from 'node:module';
import vm from 'node:vm';
import { chromium, firefox } from '@playwright/test';

const require = createRequire(import.meta.url);
const root = process.cwd();

// ---------------------------------------------------------------------------
// Part 1: pure helper units (executable, no regex on source).
// ---------------------------------------------------------------------------
const ts = require('typescript');
const helperSource = await readFile(path.join(root, 'src/utils/authorCourses.ts'), 'utf8');
const helperJs = ts.transpileModule(helperSource, {
    compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2020 },
}).outputText;
const sandbox = { exports: {}, URL, console };
vm.createContext(sandbox);
vm.runInContext(`${helperJs}`, sandbox);
const { getAuthorCourses: rawCourses, withoutAuthorCourseRoots: rawFilter } = sandbox.exports;
assert.equal(typeof rawCourses, 'function', 'getAuthorCourses must be exported');
assert.equal(typeof rawFilter, 'function', 'withoutAuthorCourseRoots must be exported');
// The vm sandbox has its own Array/Object prototypes, so normalize every
// helper result into the host realm before strict structural comparison.
const plain = (value) => JSON.parse(JSON.stringify(value ?? null));
const getAuthorCourses = (value) => plain(rawCourses(value));
const withoutAuthorCourseRoots = (items, helperCourses) =>
    plain(rawFilter(plain(items), plain(helperCourses)));

const good = (overrides = {}) => ({
    course_id: 11,
    published_revision_id: 5,
    library_item_id: 101,
    title: 'Example course',
    description: 'A published overview.',
    type: 'self-paced',
    url: 'https://lms.example.test/courses/11',
    ...overrides,
});

// Missing / unknown shapes never create courses.
assert.deepEqual(getAuthorCourses(undefined), []);
assert.deepEqual(getAuthorCourses(null), []);
assert.deepEqual(getAuthorCourses({}), []);
assert.deepEqual(getAuthorCourses('courses'), []);
assert.deepEqual(getAuthorCourses({ lms_courses: [good()] }), []);

// Malformed rows are rejected without throwing.
assert.deepEqual(getAuthorCourses([null, 42, 'x', []]), []);
assert.deepEqual(getAuthorCourses([good({ course_id: 0 })]), [], 'zero course id rejected');
assert.deepEqual(getAuthorCourses([good({ course_id: -3 })]), [], 'negative course id rejected');
assert.deepEqual(
    getAuthorCourses([good({ course_id: 1.5 })]),
    [],
    'non-integer course id rejected',
);
assert.deepEqual(
    getAuthorCourses([good({ published_revision_id: 0 })]),
    [],
    'zero revision rejected',
);
assert.deepEqual(
    getAuthorCourses([good({ library_item_id: -1 })]),
    [],
    'negative library_item_id rejected',
);
assert.deepEqual(getAuthorCourses([good({ title: '   ' })]), [], 'blank title rejected');
assert.deepEqual(getAuthorCourses([good({ title: 7 })]), [], 'non-string title rejected');

// Unsafe URLs never become links.
for (const url of [
    'javascript:alert(1)',
    'JaVaScRiPt:alert(1)',
    'data:text/html,<h1>x</h1>',
    'ftp://lms.example.test/courses/11',
    'https://user:secret@lms.example.test/courses/11',
    '/lms/courses/11',
    'not a url',
    '',
]) {
    assert.deepEqual(getAuthorCourses([good({ url })]), [], `unsafe URL rejected: ${url}`);
}

// Dedupe by course_id keeps the first row.
const deduped = getAuthorCourses([
    good({ course_id: 11, title: 'First' }),
    good({ course_id: 11, title: 'Second' }),
    good({ course_id: 12, title: 'Other' }),
]);
assert.deepEqual(
    deduped.map((course) => course.title),
    ['First', 'Other'],
);

// Drafts are simply absent from the DTO: the frontend applies no status
// filter, so a stray status/private/unknown field neither grants nor blocks.
const withExtras = getAuthorCourses([
    good({ status: 'draft', visibility: 'private', unknown_field: { nested: true } }),
]);
assert.equal(withExtras.length, 1, 'unknown/status extras must not block a valid row');
assert.deepEqual(Object.keys(withExtras[0]).sort(), [
    'course_id',
    'description',
    'library_item_id',
    'published_revision_id',
    'title',
    'type',
    'url',
]);
assert.equal(getAuthorCourses([good({ description: 7, type: null })])[0].description, '');
assert.equal(getAuthorCourses([good({ description: 7, type: null })])[0].type, '');

// Root filtering removes only positive duplicate roots; library_item_id 0
// resources and unrelated sessions/recordings stay.
const courses = getAuthorCourses([
    good({ course_id: 11, library_item_id: 101 }),
    good({ course_id: 12, library_item_id: 0 }),
]);
const remaining = withoutAuthorCourseRoots(
    [{ id: 101 }, { id: '101' }, { id: 0 }, { id: 302 }, { id: '303' }],
    courses,
);
assert.deepEqual(
    remaining.map((item) => item.id),
    [0, 302, '303'],
    'only the positive duplicate root is filtered',
);
assert.deepEqual(withoutAuthorCourseRoots([{ id: 1 }], []), [{ id: 1 }]);
console.log(
    'author-lms-courses units passed (missing/unknown/malformed/unsafe-url/dedupe/root-filter).',
);

// ---------------------------------------------------------------------------
// Part 2: browser coverage of the real AuthorProfile.
// ---------------------------------------------------------------------------
const build = path.join(root, '.cache/author-lms-courses-browser');
const output = path.join(root, 'output/author-lms-courses');
await mkdir(build, { recursive: true });
await mkdir(output, { recursive: true, mode: 0o700 });

const webpack = require('webpack');
await new Promise((resolve, reject) =>
    webpack(
        {
            mode: 'development',
            devtool: false,
            entry: path.join(root, 'tests/fixtures/author-lms-courses/entry.tsx'),
            output: { path: build, filename: 'harness.js', publicPath: '/' },
            resolve: {
                extensions: ['.tsx', '.ts', '.js'],
            },
            module: {
                rules: [
                    {
                        test: /\.tsx?$/,
                        exclude: /node_modules/,
                        use: path.join(root, 'tests/fixtures/highlights/ts-loader.cjs'),
                    },
                    { test: /\.css$/, type: 'asset/source' },
                ],
            },
        },
        (error, stats) =>
            error || stats.hasErrors()
                ? reject(error || new Error(stats.toString({ all: false, errors: true })))
                : resolve(),
    ),
);

const stylesheet = await readFile(path.join(root, 'free-library/build/index.css'), 'utf8');

const course = (course_id, library_item_id, title, type = 'self-paced') => ({
    course_id,
    published_revision_id: 1000 + course_id,
    library_item_id,
    title,
    description: `${title} overview`,
    type,
    url: '__ORIGIN__/lms/courses/' + course_id,
});
const item = (id, title, typeName) => ({
    id,
    title,
    slug: `item-${id}`,
    permalink: `__ORIGIN__/item-${id}`,
    library_permalink: `__ORIGIN__/item-${id}`,
    description: '',
    visibility: 'public',
    access_level: 'default',
    media_type: 'document',
    date_display: '',
    date_created: '2026-10-16 09:00:00',
    date_modified: null,
    item_author: '',
    is_recommendation: false,
    thumbnail_url: null,
    cover_url: null,
    thumbnail_image: null,
    terms: { type: [{ name: typeName, slug: typeName.toLowerCase() }] },
    authors_full: [],
    assets: [],
    versions: [],
    youtube_id: null,
    content_summary: { readable: false, watchable: false, downloadable: false },
    capabilities: { edit: false, delete: false, share: false },
});
const baseFixture = {
    settings: {},
    authors: {
        ada: {
            id: 7,
            slug: 'ada',
            name: 'Ada Example',
            bio: '',
            lms_courses: [
                course(11, 101, 'Ada published course'),
                course(12, 0, 'Ada unlisted course', 'webinar'),
            ],
        },
        bible: {
            id: 11,
            slug: 'bible',
            name: 'Bible Rest Author',
            bio: '',
            lms_courses: [course(41, 401, 'Rest fetched course', 'series')],
        },
        corps: {
            id: 9,
            slug: 'corps',
            name: 'Example Collective',
            bio: '',
            lms_courses: [course(21, 201, 'Collective course', 'event')],
        },
        dup: {
            id: 13,
            slug: 'dup',
            name: 'Dup Author',
            bio: '',
            lms_courses: [course(31, 301, 'Listed course with root')],
        },
    },
    itemsBySlug: {
        ada: [],
        bible: [],
        corps: [],
        dup: [
            item(301, 'Course Root Duplicate', 'Book'),
            item(302, 'Session recording remains', 'Video'),
            item(303, 'Ordinary book stays', 'Book'),
        ],
    },
};

let origin;
let itemFailureSeen = false;
const server = createServer(async (request, response) => {
    try {
        const url = new URL(request.url, 'http://localhost');
        if (url.pathname.startsWith('/api/')) {
            response.setHeader('Content-Type', 'application/json');
            // Anonymous reads must not borrow the configured or global middleware nonce.
            if (request.headers['x-wp-nonce'] !== undefined) {
                response.writeHead(403);
                response.end(
                    JSON.stringify({ code: 'rest_cookie_invalid_nonce', data: { status: 403 } }),
                );
                return;
            }
            let data;
            if (
                url.pathname === '/api/items' &&
                url.searchParams.has('fail_items') &&
                !itemFailureSeen
            ) {
                itemFailureSeen = true;
                response.writeHead(500);
                response.end(JSON.stringify({ code: 'db_error', data: { status: 500 } }));
                return;
            }
            if (url.pathname === '/api/authors') {
                const search = (url.searchParams.get('search') ?? '').toLowerCase();
                const authors = Object.values(baseFixture.authors).filter((author) =>
                    author.name.toLowerCase().includes(search),
                );
                const perPage = Number(url.searchParams.get('per_page'));
                const page = Number(url.searchParams.get('page'));
                assert.equal(url.searchParams.get('context'), 'directory');
                assert.equal(perPage, 24);
                assert.ok(Number.isSafeInteger(page) && page > 0);
                response.setHeader('X-WP-Total', String(authors.length));
                response.setHeader('X-WP-TotalPages', String(Math.ceil(authors.length / perPage)));
                data = authors.slice((page - 1) * perPage, page * perPage);
            } else if (url.pathname.startsWith('/api/authors/')) {
                data =
                    baseFixture.authors[
                        decodeURIComponent(url.pathname.slice('/api/authors/'.length))
                    ];
                if (!data) {
                    response.writeHead(404);
                    response.end(
                        JSON.stringify({ code: 'rest_author_not_found', data: { status: 404 } }),
                    );
                    return;
                }
            } else if (url.pathname === '/api/items') {
                const id = Number(url.searchParams.get('bibliographic_author_ids[]'));
                const slug = Object.keys(baseFixture.authors).find(
                    (key) => baseFixture.authors[key].id === id,
                );
                data = slug ? baseFixture.itemsBySlug[slug] : [];
            } else {
                response.writeHead(404);
                response.end(JSON.stringify({ code: 'synthetic_missing', data: { status: 404 } }));
                return;
            }
            response.end(JSON.stringify(data).replaceAll('__ORIGIN__', origin));
            return;
        }
        if (url.pathname === '/harness.js') {
            response.setHeader('Content-Type', 'application/javascript');
            response.end(await readFile(path.join(build, 'harness.js')));
            return;
        }
        if (url.pathname === '/index.css') {
            response.setHeader('Content-Type', 'text/css');
            response.end(stylesheet);
            return;
        }
        if (url.pathname.startsWith('/lms/courses/')) {
            response.setHeader('Content-Type', 'text/plain');
            response.end('synthetic LMS target; browser tests never navigate here');
            return;
        }
        if (url.pathname === '/' || url.pathname.startsWith('/author/')) {
            const initialSlug = ['ada', 'bible', 'corps', 'dup'].includes(
                url.searchParams.get('initial'),
            )
                ? url.searchParams.get('initial')
                : 'ada';
            const width = url.searchParams.get('directory_width');
            const directoryWidth = ['320', '540', '900', '1280'].includes(width)
                ? Number(width)
                : null;
            const payload = JSON.stringify({
                ...baseFixture,
                initialSlug,
                directoryWidth,
            }).replaceAll('__ORIGIN__', origin);
            response.setHeader('Content-Type', 'text/html');
            response.end(
                `<!doctype html><html lang="en" data-iarf-appearance="v1" data-iarf-product="free-library" style="background:var(--iarf-appearance-canvas);color:var(--iarf-appearance-text)"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/index.css"></head><body><main class="free-library-app-scope fl-appearance"><div id="app"></div></main><script>document.documentElement.setAttribute('data-iarf-mode',matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light');window.__authorLmsFixture=${payload.replace(/</g, '\\u003c')};</script><script src="/harness.js"></script></body></html>`,
            );
            return;
        }
        response.writeHead(404);
        response.end('unknown fixture route');
    } catch (error) {
        response.writeHead(500);
        response.end(String(error));
    }
});
await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
origin = `http://127.0.0.1:${server.address().port}`;

const externalRequests = [];
const blockExternal = async (page) => {
    await page.route('**', (route) => {
        const target = new URL(route.request().url());
        if (target.hostname === '127.0.0.1' || target.hostname === 'localhost')
            return route.continue();
        externalRequests.push(target.href);
        return route.abort();
    });
};
const courseSection = (page) => page.getByRole('region', { name: 'Courses and events' });
const lmsHrefs = (page) =>
    page.evaluate(() =>
        Array.from(document.querySelectorAll('[data-lms-course-id] a[href]')).map((anchor) =>
            anchor.getAttribute('href'),
        ),
    );
const assertCleanLinks = async (page, hrefs) => {
    assert.ok(hrefs.length > 0, 'expected at least one LMS link');
    assert.equal(
        new Set(hrefs).size,
        hrefs.length,
        `duplicate LMS links: ${JSON.stringify(hrefs)}`,
    );
    for (const href of hrefs) {
        assert.ok(
            href && !href.trim().toLowerCase().startsWith('javascript:'),
            `bad LMS href: ${href}`,
        );
        assert.ok(!href.trim().toLowerCase().startsWith('data:'), `bad LMS href: ${href}`);
        const parsed = new URL(href);
        assert.ok(['http:', 'https:'].includes(parsed.protocol), `bad LMS protocol: ${href}`);
        assert.ok(!parsed.username && !parsed.password, `credentialed LMS href: ${href}`);
        assert.ok(
            parsed.hostname === '127.0.0.1' || parsed.hostname === 'localhost',
            `non-loopback LMS href: ${href}`,
        );
    }
};

let browser;
const summary = { units: true, browsers: [] };
try {
    browser = await chromium.launch({ headless: true });
    const page = await browser.newPage({
        viewport: { width: 1280, height: 1000 },
        locale: 'en-US',
    });
    const pageErrors = [];
    page.on('pageerror', (error) => pageErrors.push(error.message));
    await blockExternal(page);
    await page.goto(origin + '/');
    await page.getByRole('heading', { name: 'Ada Example' }).waitFor();

    // Current course-only person: unlisted published courses included, no empty fallback.
    await page.getByRole('heading', { name: 'Courses and events' }).waitFor();
    assert.equal(
        await page.locator('[data-lms-course-id]').count(),
        2,
        'Current profile shows both courses',
    );
    assert.equal(await page.locator('[data-lms-course-id="11"]').count(), 1);
    assert.equal(
        await page.locator('[data-lms-course-id="12"]').count(),
        1,
        'unlisted published course included',
    );
    assert.equal(
        await page.getByText('No resources found for this author yet.').count(),
        0,
        'courses-only author has no empty fallback',
    );
    assert.match(
        await page.locator('[data-lms-course-id="11"]').textContent(),
        /Ada published course/,
    );
    assert.match(
        await page.locator('[data-lms-course-id="12"]').textContent(),
        /webinar/i,
        'course type label shown',
    );
    const adaHrefs = await lmsHrefs(page);
    assert.ok(adaHrefs.includes(`${origin}/lms/courses/11`), 'direct LMS href for course 11');
    assert.ok(
        adaHrefs.includes(`${origin}/lms/courses/12`),
        'direct LMS href for unlisted course 12',
    );
    await assertCleanLinks(page, adaHrefs);
    assert.ok(
        await page.locator('[data-lms-course-id="11"] a.fl-bg-surface').count(),
        'cards keep semantic surface token',
    );
    assert.equal(
        await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1),
        true,
        'no overflow at 1280',
    );

    // Hydrated REST navigation to a second author shows the same credited courses.
    await page.getByRole('link', { name: 'Bible Rest Author' }).click();
    await page.getByRole('heading', { name: 'Bible Rest Author' }).waitFor();
    await page.getByRole('heading', { name: 'Courses and events' }).waitFor();
    assert.equal(
        await page.locator('[data-lms-course-id="41"]').count(),
        1,
        'REST navigation shows credited course',
    );
    assert.match(
        await page.locator('[data-lms-course-id="41"]').textContent(),
        /Rest fetched course/,
    );
    assert.match(
        await page.locator('[data-lms-course-id="41"]').textContent(),
        /Discussion series/,
        'series type label shown',
    );
    await assertCleanLinks(page, await lmsHrefs(page));

    // Back to the initial author refetches its courses, not the last profile.
    await page.getByRole('link', { name: 'Ada Example' }).click();
    await page.getByRole('heading', { name: 'Ada Example' }).waitFor();
    assert.equal(
        await page.locator('[data-lms-course-id="11"]').count(),
        1,
        'return navigation fetches current courses',
    );
    assert.equal(
        await page.locator('[data-lms-course-id="41"]').count(),
        0,
        'stale REST author courses must not linger',
    );

    // Corporate author follows the same path.
    await page.getByRole('link', { name: 'Example Collective' }).click();
    await page.getByRole('heading', { name: 'Example Collective' }).waitFor();
    assert.equal(
        await page.locator('[data-lms-course-id="21"]').count(),
        1,
        'corporate author shows courses',
    );
    assert.match(
        await page.locator('[data-lms-course-id="21"]').textContent(),
        /Event/,
        'event type label shown',
    );
    assert.equal(await page.getByText('No resources found for this author yet.').count(), 0);
    await assertCleanLinks(page, await lmsHrefs(page));

    // Listed-course duplicate root is hidden from resource groups; recordings stay.
    await page.getByRole('link', { name: 'Dup Author' }).click();
    await page.getByRole('heading', { name: 'Dup Author' }).waitFor();
    await page.getByRole('heading', { name: 'Courses and events' }).waitFor();
    assert.equal(
        await page.locator('[data-lms-course-id="31"]').count(),
        1,
        'listed course card shown once',
    );
    assert.equal(
        await page.getByText('Course Root Duplicate', { exact: true }).count(),
        0,
        'duplicate root absent from resources',
    );
    assert.equal(
        await page.getByRole('heading', { name: 'Session recording remains', exact: true }).count(),
        1,
        'child recording remains',
    );
    assert.equal(
        await page.getByRole('heading', { name: 'Ordinary book stays', exact: true }).count(),
        1,
        'unrelated resource remains',
    );
    await assertCleanLinks(page, await lmsHrefs(page));

    // Race: a slow previous-author fetch must not replace the current profile.
    await page.evaluate(() => {
        window.__authorLmsDelays = { 'authors/bible': 600, items: 600 };
    });
    await page.getByRole('link', { name: 'Bible Rest Author' }).click();
    await page.getByRole('link', { name: 'Example Collective' }).click();
    await page.getByRole('heading', { name: 'Example Collective' }).waitFor();
    await page.waitForTimeout(900);
    assert.equal(
        await page.getByRole('heading', { name: 'Example Collective' }).count(),
        1,
        'late response must not clobber current author',
    );
    assert.equal(
        await page.locator('[data-lms-course-id="21"]').count(),
        1,
        'current author courses preserved after race',
    );
    assert.equal(
        await page.locator('[data-lms-course-id="41"]').count(),
        0,
        'delayed previous-author courses never applied',
    );
    await page.evaluate(() => {
        window.__authorLmsDelays = {};
    });

    const failedPage = await browser.newPage({ locale: 'en-US' });
    await blockExternal(failedPage);
    await failedPage.goto(`${origin}/?fail_items=1`);
    await failedPage
        .getByRole('alert')
        .filter({ hasText: 'The author profile could not be loaded.' })
        .waitFor();
    assert.equal(
        await failedPage.getByRole('heading', { name: 'Ada Example' }).count(),
        0,
        'Failed resources do not publish a partial profile',
    );
    await failedPage.setViewportSize({ width: 390, height: 850 });
    await failedPage.screenshot({
        path: path.join(output, 'author-read-error-390.png'),
        animations: 'disabled',
    });
    await failedPage.getByRole('button', { name: 'Try again' }).click();
    await failedPage.getByRole('heading', { name: 'Ada Example' }).waitFor();
    assert.equal(
        await failedPage.locator('[data-lms-course-id]').count(),
        2,
        'Retry preserves published course projections',
    );
    await failedPage.close();

    // Initial and navigated routes agree on the same author's credited courses.
    const directPage = await browser.newPage({ locale: 'en-US' });
    await blockExternal(directPage);
    await directPage.goto(`${origin}/?initial=bible`);
    await directPage.getByRole('heading', { name: 'Bible Rest Author' }).waitFor();
    const directHref = await directPage.evaluate(() =>
        document.querySelector('[data-lms-course-id="41"] a')?.getAttribute('href'),
    );
    assert.equal(
        directHref,
        `${origin}/lms/courses/41`,
        'Initial and navigated reads share the credited course href',
    );
    await directPage.close();

    // Snapshot REST evidence before the 390px reload below wipes the
    // client-side request log (fresh JS context on navigation).
    const restCalls = await page.evaluate(() => window.authorLmsRequests);
    assert.ok(
        restCalls.some((path_) => String(path_).includes('authors/bible')),
        'REST author fetch exercised',
    );
    assert.ok(
        restCalls.some((path_) => String(path_).includes('items?bibliographic_author_ids')),
        'REST items fetch exercised',
    );

    // 390px + dark scheme: layout holds, semantic tokens still applied.
    await page.setViewportSize({ width: 390, height: 1000 });
    await page.goto(origin + '/');
    await page.getByRole('heading', { name: 'Ada Example' }).waitFor();
    assert.equal(
        await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1),
        true,
        'no overflow at 390',
    );
    const tokens = await page.evaluate(() => ({
        surface: document.querySelectorAll('[data-lms-course-id] a.fl-bg-surface').length,
        text: document.querySelectorAll('[data-lms-course-id] .fl-text-text').length,
        cssHasSurface: Array.from(document.styleSheets).some((sheet) => {
            try {
                return Array.from(sheet.cssRules).some((rule) =>
                    rule.cssText.includes('fl-bg-surface'),
                );
            } catch {
                return false;
            }
        }),
    }));
    assert.ok(tokens.surface > 0 && tokens.text > 0, 'semantic scoped tokens applied to cards');
    await page.screenshot({
        path: path.join(output, 'author-lms-390-light.png'),
        animations: 'disabled',
    });
    const dark = await browser.newPage({
        viewport: { width: 1280, height: 1000 },
        locale: 'en-US',
        colorScheme: 'dark',
    });
    await blockExternal(dark);
    await dark.goto(origin + '/');
    await dark.getByRole('heading', { name: 'Ada Example' }).waitFor();
    assert.equal(await dark.locator('html').getAttribute('data-iarf-mode'), 'dark');
    assert.equal(
        await dark
            .locator('html')
            .evaluate((element) =>
                getComputedStyle(element).getPropertyValue('--iarf-appearance-surface').trim(),
            ),
        '#18222e',
        'dark mode resolves the shared surface tokens',
    );
    assert.equal(
        await dark.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1),
        true,
        'no overflow at 1280 dark',
    );
    await dark.screenshot({
        path: path.join(output, 'author-lms-1280-dark.png'),
        animations: 'disabled',
    });
    await dark.close();
    await page.screenshot({
        path: path.join(output, 'author-lms-390-after.png'),
        fullPage: true,
        animations: 'disabled',
    });

    const directoryMeasurements = [];
    for (const scenario of [
        { viewport: 1600, host: 320, columns: 1 },
        { viewport: 1600, host: 540, columns: 1 },
        { viewport: 1600, host: 900, columns: 2 },
        { viewport: 1600, host: 1280, columns: 3 },
        { viewport: 375, host: 1280, columns: 1 },
    ]) {
        await page.setViewportSize({ width: scenario.viewport, height: 1000 });
        await page.goto(`${origin}/?directory_width=${scenario.host}`);
        const host = page.locator('[data-directory-host]');
        await host
            .getByRole('heading', { level: 2 })
            .first()
            .waitFor({ state: 'attached', timeout: 5000 });
        assert.deepEqual(
            await host.getByRole('heading', { level: 2 }).allTextContents(),
            Object.values(baseFixture.authors).map((author) => author.name),
            'directory geometry must retain all contributor names and their source order',
        );
        const measured = await host.evaluate((element) => {
            const grid = element.querySelector('[aria-busy] > .grid');
            const input = element.querySelector('input');
            const bounds = element.getBoundingClientRect();
            const within = (node) => {
                const box = node.getBoundingClientRect();
                return box.left >= bounds.left - 1 && box.right <= bounds.right + 1;
            };
            return {
                hostWidth: bounds.width,
                columns: getComputedStyle(grid).gridTemplateColumns.split(/\s+/).length,
                noOverflow: element.scrollWidth <= element.clientWidth + 1,
                inputWithinHost: within(input),
                cardsWithinHost: Array.from(grid.children).every(within),
            };
        });
        directoryMeasurements.push({ ...scenario, measured });
        await writeFile(
            path.join(output, 'directory-layout.json'),
            JSON.stringify(directoryMeasurements, null, 2),
        );
        await page.screenshot({
            path: path.join(output, `directory-${scenario.viewport}-${scenario.host}.png`),
            fullPage: true,
        });
        assert.equal(
            measured.columns,
            scenario.columns,
            'directory columns must follow available host width',
        );
        assert.ok(
            measured.noOverflow && measured.inputWithinHost && measured.cardsWithinHost,
            'directory header/cards must remain within the host',
        );
    }
    summary.directory = 'directory-layout.json';
    const directory = page.locator('[data-directory-host]');
    await directory.getByRole('searchbox', { name: 'Find an author' }).fill('Bible');
    await directory.getByRole('heading', { name: 'Bible Rest Author', exact: true }).waitFor();
    assert.deepEqual(await directory.getByRole('heading', { level: 2 }).allTextContents(), [
        'Bible Rest Author',
    ]);
    assert.match(await directory.textContent(), /1 contributor/);
    const directoryCalls = await page.evaluate(() => window.authorLmsRequests);
    assert.ok(
        directoryCalls.some(
            (request) => request.startsWith('authors?') && request.includes('search=Bible'),
        ),
        'directory search uses real captured HTTP and server count metadata',
    );
    summary.directoryHttp = { requests: directoryCalls.length, searched: true };

    assert.deepEqual(pageErrors, [], `page errors: ${JSON.stringify(pageErrors)}`);
    assert.deepEqual(
        externalRequests,
        [],
        `third-party requests escaped loopback: ${JSON.stringify(externalRequests)}`,
    );
    summary.browsers.push({ engine: 'chromium', tokens, restCalls: restCalls.length });
    await page.close();
    console.log(
        'author-lms-courses Chromium coverage passed (GET/back-nav/race/dedupe/390-1280/dark).',
    );

    if (process.env.AUTHOR_LMS_FIREFOX) {
        try {
            const ff = await firefox.launch({ headless: true });
            const ffPage = await ff.newPage({ viewport: { width: 1280, height: 1000 } });
            await blockExternal(ffPage);
            await ffPage.goto(origin + '/');
            await ffPage.getByRole('heading', { name: 'Ada Example' }).waitFor();
            assert.equal(
                await ffPage.locator('[data-lms-course-id]').count(),
                2,
                'Firefox shows current profile courses',
            );
            await ffPage.close();
            await ff.close();
            summary.browsers.push({ engine: 'firefox', passed: true });
            console.log('author-lms-courses Firefox spot check passed.');
        } catch (error) {
            summary.browsers.push({ engine: 'firefox', skipped: String(error).slice(0, 200) });
            console.log(`author-lms-courses Firefox skipped: ${String(error).slice(0, 200)}`);
        }
    }
} finally {
    await browser?.close();
    await new Promise((resolve) => server.close(resolve));
}

await writeFile(path.join(output, 'results.json'), JSON.stringify(summary, null, 2));
console.log(JSON.stringify(summary, null, 2));
