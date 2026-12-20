import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const repoRoot = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const read = (file) => fs.readFileSync(path.join(repoRoot, file), 'utf8');

function readTsxFiles(dir) {
    return fs.readdirSync(path.join(repoRoot, dir), { withFileTypes: true }).flatMap((entry) => {
        const relative = path.join(dir, entry.name);
        if (entry.isDirectory()) return readTsxFiles(relative);
        if (entry.isFile() && entry.name.endsWith('.tsx')) return [relative];
        return [];
    });
}

// Hard light-only Tailwind tokens that must not appear in converted Library
// chrome. Each is matched as a full class token only.
const HARD_TOKENS = [
    'bg-white',
    'bg-gray-50',
    'bg-gray-100',
    'bg-slate-50',
    'bg-slate-100',
    'bg-blue-50',
    'bg-blue-50/40',
    'bg-blue-100',
    'bg-blue-200',
    'focus:bg-blue-50',
    'focus:ring-blue-200',
    'bg-yellow-50',
    'bg-yellow-100',
    'bg-yellow-200',
    'border-yellow-200',
    'bg-red-50',
    'bg-red-100',
    'bg-green-50',
    'bg-green-100',
    'bg-amber-50',
    'bg-amber-100',
    'bg-emerald-50',
    'bg-emerald-100',
    'bg-indigo-50',
    'bg-indigo-50/30',
    'bg-indigo-50/50',
    'focus:ring-indigo-500',
    'hover:text-gray-600',
    'hover:text-red-700',
    'text-amber-600',
    'text-gray-900',
    'text-gray-800',
    'text-gray-700',
    'text-gray-600',
    'text-gray-500',
    'text-slate-900',
    'text-slate-800',
    'text-slate-700',
    'text-slate-500',
    'text-blue-700',
    'text-blue-600',
    'text-red-700',
    'text-red-800',
    'text-green-700',
    'text-amber-800',
    'border-gray-200',
    'border-gray-100',
    'border-slate-200',
    'border-slate-100',
    'border-gray-300',
    'border-slate-300',
    'bg-blue-600',
    'divide-gray-200',
    'divide-slate-200',
];

// Lines matching any of these keep intentional hard values: media overlays,
// self-contained solid indicators, reader paper/ink, and annotation washes.
const PRESERVE_RES = [
    /bg-gray-900/,
    /gray-950/,
    /white\/90/,
    /border-white/,
    /bg-\[/,
    /bg-amber-300/,
    /backgroundColor/,
    /text-green-400/,
    /bg-amber-500/,
    /border-amber-500/,
    /bg-green-500/,
    /border-green-500/,
    /bg-emerald-600/,
    /border-emerald-600/,
    /bg-green-600/,
    /hover:bg-(emerald|green|indigo|red)-700/,
    /READER_BODY_CLASS/,
    /header-placeholder-spacer/,
    /textLayer|annotationLayer/,
    /tone\.id|Neutral background|surfaceTone|[^a-z]paper/i,
    /neutral: 'bg-gray-200'|cool: 'bg-slate-200'|dark: 'bg-gray-800'|warm: 'bg-/,
    /button border-none bg-blue-600/,
    /hover:border-gray-500/,
    /prose/,
];

const tokenPattern = (token) =>
    new RegExp(`(?<=[\\s"'\\\`])${token.replace(/-/g, '\\-')}(?=[\\s"'\\\`])`);

test('Library keeps no legacy-light appearance islands in owned UI', () => {
    const offenders = [];
    for (const file of readTsxFiles('src')) {
        if (file.endsWith('src/utils/appearanceBoundary.ts')) continue;
        const content = read(file);
        if (content.includes('data-iarf-appearance="legacy-light"')) offenders.push(file);
    }
    assert.deepEqual(offenders, [], `legacy-light islands remain: ${offenders.join(', ')}`);
});

test('Library chrome avoids hard light-only classes outside documented preserves', () => {
    const offenders = [];
    for (const file of readTsxFiles('src')) {
        const lines = read(file).split('\n');
        lines.forEach((line, index) => {
            if (PRESERVE_RES.some((pattern) => pattern.test(line))) return;
            for (const token of HARD_TOKENS) {
                if (tokenPattern(token).test(line)) {
                    offenders.push(`${file}:${index + 1} ${token}`);
                    break;
                }
            }
        });
    }
    assert.deepEqual(offenders, [], `hard light classes remain:\n${offenders.join('\n')}`);
});

test('Shared Modal defaults to the v1 appearance boundary', () => {
    const modal = read('src/components/Modal.tsx');
    assert.match(modal, /appearance\s*=\s*'v1'/);
});

test('Every top-level Library route renders inside an appearance surface', () => {
    const index = read('src/index.tsx');
    for (const component of [
        'ItemView',
        'AuthorProfile',
        'CollectionView',
        'Manage',
        'ItemForm',
        'MyLibrary',
        'ReaderView',
        'EmbedItem',
        'EmbedCollection',
    ]) {
        assert.ok(index.includes(`<${component}`), `${component} is still routed`);
    }
    const surfaces = (index.match(/<AppearanceSurface(?:\s|>)/g) || []).length;
    assert.ok(surfaces >= 10, `expected route-level surfaces, found ${surfaces}`);
});

test('Action popovers bind the appearance boundary and use semantic classes', () => {
    const popover = read('src/components/ActionPopover.tsx');
    assert.match(popover, /bindLibraryAppearanceBoundary\(menu, owner, localeContext\)/);
    assert.match(popover, /fl-bg-surface/);
    assert.match(popover, /fl-border-border/);
    assert.doesNotMatch(popover, /bg-white/);
});

test('Every semantic utility variant used in source is defined', () => {
    const css = read('src/components/appearance/catalogue.css');
    const escapeClass = (name) => name.replace(/:/g, '\\:');
    const expectedSelector = (usage) => {
        if (usage.startsWith('group-hover:')) return `.group:hover .${escapeClass(usage)}`;
        if (usage.startsWith('group-open:')) return `.group[open] .${escapeClass(usage)}`;
        if (usage.startsWith('hover:')) return `.${escapeClass(usage)}:hover`;
        if (usage.startsWith('focus-visible:')) return `.${escapeClass(usage)}:focus-visible`;
        if (usage.startsWith('focus:')) return `.${escapeClass(usage)}:focus`;
        if (usage.startsWith('disabled:')) return `.${escapeClass(usage)}:disabled`;
        return `.${usage}`;
    };
    const usages = new Set();
    const collect = (dir) => {
        for (const file of readTsxFiles(dir)) {
            const content = read(file);
            const pattern =
                /((?:hover|focus|disabled|group-hover|group-open|focus-visible):)?fl-(bg|text|border|ring|placeholder)-([\w-]+)/g;
            let match;
            while ((match = pattern.exec(content)) !== null) usages.add(match[0]);
        }
    };
    collect('src/components');
    collect('src/contexts');
    // Divide utilities pair with the same border token.
    for (const file of readTsxFiles('src')) {
        const content = read(file);
        const pattern = /divide-fl-border-border/g;
        if (pattern.test(content)) usages.add('divide-fl-border-border');
    }
    const missing = [...usages]
        .map((usage) => ({ usage, selector: expectedSelector(usage) }))
        .filter(({ selector }) => !css.includes(selector));
    assert.deepEqual(
        missing,
        [],
        `undefined semantic utilities (Tailwind ignores these):\n${missing.map((entry) => `${entry.usage} -> ${entry.selector}`).join('\n')}`,
    );
});

test('Catalogue stylesheet defines the semantic pairs this slice uses', () => {
    const css = read('src/components/appearance/catalogue.css');
    for (const utility of [
        '.fl-bg-canvas',
        '.fl-bg-elevated',
        '.fl-bg-danger-surface',
        '.fl-bg-info-surface',
        '.fl-bg-success-surface',
        '.fl-bg-warning-surface',
        '.fl-border-danger',
        '.fl-border-focus',
        '.fl-text-info',
        '.fl-text-danger',
        '.fl-text-success',
        '.fl-text-warning',
        '.divide-fl-border-border',
        '.group:hover .group-hover\\:fl-text-link',
        '.focus\\:fl-bg-selection:focus',
        '.fl-appearance .prose',
    ]) {
        assert.ok(css.includes(utility), `catalogue.css is missing ${utility}`);
    }
});

test('Editions, embedded collections and download chrome follow appearance tokens', () => {
    const css = read('src/index.css');
    const ruleBody = (selector) => {
        const escaped = selector.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        const match = css.match(new RegExp(`(?:^|\\n)\\s*${escaped}\\s*\\{([^{}]*)\\}`));
        assert.ok(match, `missing selector ${selector}`);
        return match[1];
    };
    const expectColor = (selector, token, fallback) => {
        const body = ruleBody(selector);
        assert.match(
            body,
            new RegExp(`color:\\s*var\\(--iarf-appearance-${token},\\s*${fallback}\\)`),
            `${selector} must use the ${token} appearance token`,
        );
    };

    expectColor('.fl-editions-intro', 'text', '#334155');
    expectColor('.fl-editions-hint', 'muted', '#64748b');
    expectColor('.fl-editions-footer', 'link', '#1d4ed8');
    expectColor('.fl-collection-description', 'muted', '#64748b');
    expectColor('.free-library-loader', 'muted', '#6b7280');
    expectColor('.fl-collection-child p', 'muted', '#64748b');
    expectColor('.free-library-app-scope .fl-collection-child h4', 'text', '#334155');
    expectColor('.free-library-app-scope .fl-download-caption', 'muted', '#6b7280');
    assert.doesNotMatch(
        ruleBody('.free-library-app-scope .fl-download-caption'),
        /color:[^;]*!important/,
        'download caption colour must not block host correction',
    );

    const arrows = ruleBody('.fl-collection-arrows button');
    assert.match(arrows, /border:\s*1px solid var\(--iarf-appearance-border,\s*#cbd5e1\)/);
    assert.match(arrows, /background:\s*var\(--iarf-appearance-surface,\s*#fff\)/);
    assert.match(arrows, /color:\s*var\(--iarf-appearance-text,\s*#334155\)/);
    assert.match(
        ruleBody('.fl-collection-arrows button:hover:not(:disabled)'),
        /background:\s*var\(--iarf-appearance-sunken,\s*#f1f5f9\)/,
    );

    const child = ruleBody('.fl-collection-child');
    assert.match(child, /border:\s*1px solid var\(--iarf-appearance-border,\s*#e2e8f0\)/);
    assert.match(child, /background:\s*var\(--iarf-appearance-surface,\s*#fff\)/);
    const status = ruleBody('.fl-collection-status');
    assert.match(status, /border:\s*1px solid var\(--iarf-appearance-border,\s*#e2e8f0\)/);
    assert.match(status, /color:\s*var\(--iarf-appearance-muted,\s*#475569\)/);
    assert.match(
        ruleBody('.fl-item-card--embedded .fl-item-card-cover'),
        /background:\s*var\(--iarf-appearance-sunken,\s*#f1f5f9\)/,
    );
    assert.match(
        css,
        /\.fl-collection-embed :is\(a, button, \[tabindex\]\):focus-visible,\s*\.fl-action-popover :is\(a, button\):focus-visible \{\s*outline: 2px solid var\(--iarf-appearance-focus,\s*#2563eb\);/,
    );
});

test('Neutral font defaults do not name a host brand font', () => {
    for (const file of ['src/index.css', 'free-library/assets/css/free-library-boot.css']) {
        assert.doesNotMatch(read(file), /['"](Lato|Instrument Sans)['"]/, file);
    }
});

test('Retired card, embed, form and reader more-menu selectors stay out of the Library stylesheets', () => {
    const stylesheets = [
        'src/index.css',
        'src/display/eink.css',
        'src/components/appearance/controls.css',
        'src/components/appearance/catalogue.css',
    ].map((file) => ({ file, css: read(file) }));
    for (const retired of [
        'button-danger',
        'fl-reader-appearance-control',
        'fl-overflow-trigger',
        'free-library-issue-card',
        'free-library-form-field',
        'fl-embed-desc',
        'fl-relative-frame',
        'fl-card-wrapper',
        'fl-card-vertical',
        'fl-card-horizontal',
        'fl-card-thumb',
        'fl-thumb-vertical',
        'fl-thumb-horizontal',
        'fl-card-content',
        'fl-aspect-doc',
        'fl-aspect-video',
        'fl-aspect-audio',
        'fl-aspect-image',
        'fl-epub-wide-controls',
        'fl-epub-compact-controls',
        'reader-more-menu',
        'reader-desktop-label',
        'group-open:fl-bg-selection',
        'group-open:fl-text-link',
        'group-open:fl-border-border',
        'hover:fl-text-success',
        'group-hover:fl-bg-selection',
        'group-hover:fl-border-control-border',
    ]) {
        for (const { file, css } of stylesheets) {
            // Compare unescaped too, so a variant rule such as .group-open\:fl-x is caught.
            assert.ok(
                !css.replace(/\\/g, '').includes(retired),
                `retired selector remains in ${file}: ${retired}`,
            );
        }
    }
});

test('Highlight chrome follows semantic tokens instead of hard hex', () => {
    const css = read('src/components/highlights/highlights.css');
    assert.match(css, /var\(--iarf-appearance-focus/);
    assert.match(css, /var\(--iarf-appearance-muted/);
    assert.match(css, /var\(--iarf-appearance-elevated/);
    assert.doesNotMatch(css, /background:\s*#(fff|ffffff)\b/);
    assert.doesNotMatch(css, /outline:\s*2px solid #2563eb/);
});

test('App roots carry the explicit v1 owner marker before provider mount', () => {
    const entry = read('src/index.tsx');
    assert.match(entry, /element\.setAttribute\('data-iarf-appearance', 'v1'\)/);
    assert.match(entry, /applyFreeLibraryBoundary\(container\)/);
    assert.match(entry, /applyFreeLibraryBoundary\(reactRoot\)/);
});

test('Root self-bind keeps v1 ownership and portals inherit resolved tokens', async () => {
    const { createRequire } = await import('node:module');
    const vm = await import('node:vm');
    const require = createRequire(path.join(repoRoot, 'tests/appearance-dark-coverage.test.mjs'));
    const ts = require('typescript');
    const source = read('src/utils/appearanceBoundary.ts');
    const compiled = ts.transpileModule(source, {
        compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2020 },
    }).outputText;

    const makeStyle = () => {
        const props = new Map();
        return {
            getPropertyValue: (name) => props.get(name)?.value ?? '',
            getPropertyPriority: (name) => props.get(name)?.priority ?? '',
            setProperty: (name, value, priority = '') => props.set(name, { value, priority }),
            removeProperty: (name) => props.delete(name),
        };
    };
    const makeElement = (view) => {
        const attributes = new Map();
        const listeners = new Map();
        return {
            style: makeStyle(),
            ownerDocument: { defaultView: view },
            getAttribute: (name) => (attributes.has(name) ? attributes.get(name) : null),
            setAttribute: (name, value) => attributes.set(name, value),
            removeAttribute: (name) => attributes.delete(name),
            addEventListener: (type, listener) => listeners.set(type, listener),
            removeEventListener: (type) => listeners.delete(type),
        };
    };
    const makeView = ({ dark = false, runtime = null, vars = {} } = {}) => ({
        matchMedia: () => ({
            matches: dark,
            addEventListener: () => {},
            removeEventListener: () => {},
        }),
        MutationObserver: class {
            observe() {}
            disconnect() {}
        },
        getComputedStyle: () => ({
            *[Symbol.iterator]() {
                yield* Object.keys(vars);
            },
            getPropertyValue: (name) => vars[name] ?? '',
        }),
        ...(runtime ? { IARFAppearanceV1: runtime } : {}),
    });
    const darkRuntime = () => {
        const state = {
            preference: 'dark',
            mode: 'dark',
            persistence: 'available',
            revision: 1,
        };
        return {
            version: '1.0.0',
            scope: 'products',
            getState: () => state,
            setPreference: () => true,
            subscribe: (listener) => {
                listener(state);
                return () => {};
            },
        };
    };
    const loadBinder = () => {
        const sandbox = {};
        vm.createContext(sandbox);
        const factory = vm.runInContext(
            `(function(exports, module){${compiled}; return module.exports; })`,
            sandbox,
        );
        const module = { exports: {} };
        return factory(module.exports, module).bindAppearanceBoundary;
    };
    const bind = loadBinder();

    // 1. Root self-bind with the explicit marker keeps v1 and applies the mode.
    {
        const view = makeView({ runtime: darkRuntime() });
        const root = makeElement(view);
        root.setAttribute('data-iarf-appearance', 'v1');
        const unbind = bind(root, root, undefined);
        assert.equal(root.getAttribute('data-iarf-appearance'), 'v1');
        assert.equal(root.getAttribute('data-iarf-mode'), 'dark');
        unbind();
        assert.equal(root.getAttribute('data-iarf-appearance'), 'v1');
    }

    // 2. The downgrade guard still fires for genuinely unowned hosts.
    {
        const view = makeView({ runtime: darkRuntime() });
        const host = makeElement(view);
        bind(host, null, undefined);
        assert.equal(host.getAttribute('data-iarf-appearance'), 'legacy-light');
    }

    // 3. Portal targets inherit resolved semantic tokens, never aliases.
    {
        const view = makeView({
            runtime: darkRuntime(),
            vars: {
                '--iarf-appearance-surface': '#18222e',
                '--iarf-appearance-text': '#edf2f7',
                color: 'rgb(0, 0, 0)',
            },
        });
        const owner = makeElement(view);
        owner.setAttribute('data-iarf-appearance', 'v1');
        const portal = makeElement(view);
        const unbind = bind(portal, owner, undefined);
        assert.equal(portal.getAttribute('data-iarf-appearance'), 'v1');
        assert.equal(portal.style.getPropertyValue('--iarf-appearance-surface'), '#18222e');
        assert.equal(portal.style.getPropertyValue('--iarf-appearance-text'), '#edf2f7');
        assert.equal(portal.style.getPropertyValue('color'), '');
        unbind();
        assert.equal(portal.style.getPropertyValue('--iarf-appearance-surface'), '');
    }

    // 4. Without a runtime the marked root still opts into v1 via system preference.
    {
        const view = makeView({ dark: true });
        const root = makeElement(view);
        root.setAttribute('data-iarf-appearance', 'v1');
        bind(root, root, undefined);
        assert.equal(root.getAttribute('data-iarf-appearance'), 'v1');
        assert.equal(root.getAttribute('data-iarf-mode'), 'dark');
    }
});

test('Dark outer Library canvas follows a coordinated page without flattening purposeful surfaces', () => {
    const css = read('src/components/appearance/catalogue.css');
    const bare = css.replace(/\/\*[\s\S]*?\*\//g, '');
    const rules = [...bare.matchAll(/([^{}]+)\{([^{}]*)\}/g)].map((match) => ({
        selector: match[1].replace(/\s+/g, ' ').trim(),
        body: match[2],
    }));
    const transparent = rules.filter((rule) =>
        /background(?:-color)?\s*:\s*transparent/.test(rule.body),
    );

    // Outer wrappers go transparent behind a dark-mode guard only.
    for (const target of [
        '.free-library-react-app.fl-bg-surface',
        '.free-library-browse',
        '.free-library-catalogue-layout',
    ]) {
        const hits = transparent.filter((rule) => rule.selector.includes(target));
        assert.ok(hits.length > 0, `expected a transparent dark rule for ${target}`);
        for (const rule of hits) {
            assert.ok(
                rule.selector.includes("[data-iarf-mode='dark']") ||
                    rule.selector.includes('[data-iarf-mode="dark"]') ||
                    rule.selector.includes('html:not([data-iarf-mode])'),
                `outer transparency must stay dark-guarded (${rule.selector})`,
            );
        }
    }

    // The app root leaves the dark canvas to the page only where the appearance
    // owner themes the whole document; on any other host it paints the canvas
    // itself, so no text sits on a page that stayed light.
    for (const rule of transparent.filter((r) => r.selector.includes('.free-library-react-app')))
        assert.ok(
            rule.selector.includes("[data-free-library-canvas='page']"),
            `root transparency must require a document-scope owner (${rule.selector})`,
        );
    assert.ok(
        rules.some(
            (rule) =>
                rule.selector === "[data-iarf-mode='dark'] .free-library-react-app.fl-bg-surface" &&
                /background-color\s*:\s*var\(--iarf-appearance-canvas\)/.test(rule.body),
        ),
        'the dark app root paints its own canvas by default',
    );
    const mount = read('src/index.tsx');
    assert.match(mount, /data-free-library-canvas', libraryCanvasSource\(\)/);

    // No global surface reset: transparency must name an outer wrapper, and
    // the base .fl-appearance surface must remain.
    for (const rule of transparent) {
        assert.ok(
            rule.selector.includes('.free-library-react-app') ||
                rule.selector.includes('.free-library-browse') ||
                rule.selector.includes('.free-library-catalogue-layout'),
            `no global transparent reset allowed (${rule.selector})`,
        );
        assert.doesNotMatch(rule.selector, /reader/i);
    }
    assert.match(
        bare,
        /\.fl-appearance\s*\{\s*background-color:\s*var\(--iarf-appearance-surface\)/,
        'base .fl-appearance surface must remain for purposeful panels',
    );

    // Catalogue layout carries the hook the dark rule binds to.
    const layout = read('src/components/layout/CatalogueLayout.tsx');
    assert.match(layout, /free-library-catalogue-layout/);
});

test('Dark navigation uses the page canvas while retaining its opaque sticky backing', () => {
    const css = read('src/components/appearance/catalogue.css');
    const navigation = read('src/components/Navigation.tsx');
    assert.match(navigation, /free-library-navigation[^"\n]*sticky/);
    assert.match(
        css,
        /\.fl-appearance\.free-library-navigation\[data-iarf-mode='dark'\]\s*\{\s*background-color:\s*var\(--iarf-appearance-canvas\)/,
    );
});
