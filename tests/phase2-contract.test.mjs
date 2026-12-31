import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const repoRoot = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');

// Reader presentation now has explicit modules; retain these legacy composition checks.
const readReaderImplementation = () =>
    [
        'ReaderView.tsx',
        'ReaderSelectionToolbar.tsx',
        'ReaderWorkspaceSidebar.tsx',
        'ReaderNotesPanel.tsx',
        'ReaderContents.tsx',
        'ReaderMoreMenu.tsx',
        'ReaderDisplayPanel.tsx',
        'ReaderOverlayPanel.tsx',
        'EpubDisplaySections.tsx',
        'PdfDisplaySections.tsx',
        '../ui/ReaderToast.tsx',
        'readerAnnotationPresentation.ts',
        'readerNavigationTypes.ts',
        'readerSidebarSizing.ts',
        'ReaderPdfEngine.tsx',
        'readerPdfPassage.ts',
        'ReaderEpubEngine.tsx',
        'readerEpubNavigation.ts',
        'readerPdfOutline.ts',
        'readerSelection.ts',
        'readerKeyboard.ts',
        'ReaderEngineControls.tsx',
        'readerAssetUrls.ts',
        'useReaderShellControls.ts',
        'useReaderUrlSync.ts',
        'useReaderAnnotationActions.ts',
    ]
        .map((file) => fs.readFileSync(path.join(repoRoot, 'src/components/reader', file), 'utf8'))
        .join('\n');

test('Library pins patched reader runtime dependencies', async () => {
    const packageJson = JSON.parse(fs.readFileSync(path.join(repoRoot, 'package.json'), 'utf8'));
    const packageLock = JSON.parse(
        fs.readFileSync(path.join(repoRoot, 'package-lock.json'), 'utf8'),
    );
    const { DOMParser, XMLSerializer } = await import('@xmldom/xmldom');
    const document = new DOMParser().parseFromString(
        '<package><metadata>ok</metadata></package>',
        'application/xml',
    );

    assert.equal(document.getElementsByTagName('metadata')[0].textContent, 'ok');
    assert.match(new XMLSerializer().serializeToString(document), /<metadata>ok<\/metadata>/);
    assert.match(packageJson.overrides['@babel/runtime'], /^\^7\.29/);
    assert.match(packageJson.overrides.epubjs['@xmldom/xmldom'], /^\^0\.9/);
    assert.match(packageLock.packages['node_modules/@xmldom/xmldom'].version, /^0\.9\./);
    // The runtime may be absent or nested after dependency deduplication.
    for (const [location, dependency] of Object.entries(packageLock.packages)) {
        if (location.endsWith('node_modules/@babel/runtime')) {
            const [major, minor] = dependency.version.split('.').map(Number);
            assert.ok(major === 7 && minor >= 29, `${location}: ${dependency.version}`);
        }
    }
});

function collectFiles(dir, extensions) {
    const files = [];
    for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
        if (
            entry.name === 'build' ||
            entry.name === 'node_modules' ||
            entry.name === 'dist' ||
            entry.name === '.git'
        ) {
            continue;
        }

        const fullPath = path.join(dir, entry.name);
        if (entry.isDirectory()) {
            files.push(...collectFiles(fullPath, extensions));
        } else if (extensions.includes(path.extname(entry.name))) {
            files.push(fullPath);
        }
    }
    return files;
}

test('Free Library scope exposes IARF-aware app tokens', () => {
    const css = fs.readFileSync(path.join(repoRoot, 'src/index.css'), 'utf8');

    assert.match(css, /\.free-library-app-scope/);
    assert.match(css, /\.iarf-app--free-library/);
    assert.match(css, /\[data-iarf-app=["']free-library["']\]/);
    assert.match(css, /\.free-library-app--free-library/);
    assert.match(css, /\[data-free-library-app=["']free-library["']\]/);
    assert.match(
        css,
        /--free-library-color-primary:\s*var\(\s*--free-library-theme-color-primary,\s*var\(\s*--iarf-color-primary/,
    );
    assert.match(
        css,
        /--free-library-font-body:\s*var\(\s*--free-library-theme-font-body,\s*var\(\s*--iarf-font-body/,
    );
    assert.match(
        css,
        /:where\(\.free-library-app-scope\) :where\(blockquote, figure\)\s*{[\s\S]*margin:\s*0/,
    );
});

test('Free Library neutral theme tokens take precedence over host, WordPress, and defaults', () => {
    const css = fs.readFileSync(path.join(repoRoot, 'src/index.css'), 'utf8');
    const escapeRegExp = (value) => value.replace(/[.*+?^$()|[\]\\]/g, '\\$&');
    const chains = [
        [
            '--free-library-color-primary',
            '--free-library-theme-color-primary',
            '--iarf-color-primary',
            '--wp--preset--color--primary',
            '#2563eb',
        ],
        [
            '--free-library-color-primary-dark',
            '--free-library-theme-color-primary-dark',
            '--iarf-color-primary-dark',
            '--wp--preset--color--primary-dark',
            '#1d4ed8',
        ],
        [
            '--free-library-color-text',
            '--free-library-theme-color-text',
            '--iarf-color-text',
            '--wp--preset--color--foreground',
            '#1f2937',
        ],
        [
            '--free-library-color-heading',
            '--free-library-theme-color-heading',
            '--iarf-color-primary-dark',
            '--wp--preset--color--primary-dark',
            '#1e293b',
        ],
        [
            '--free-library-color-muted',
            '--free-library-theme-color-muted',
            '--iarf-color-muted',
            '--wp--preset--color--text-muted',
            '#64748b',
        ],
        [
            '--free-library-color-border',
            '--free-library-theme-color-border',
            '--iarf-color-border',
            '--wp--preset--color--border',
            '#d1d5db',
        ],
        [
            '--free-library-color-surface',
            '--free-library-theme-color-surface',
            '--iarf-color-surface',
            '--wp--preset--color--white',
            '#ffffff',
        ],
        [
            '--free-library-color-surface-muted',
            '--free-library-theme-color-surface-muted',
            '--iarf-color-surface-muted',
            '--wp--preset--color--background-alt',
            '#f8fafc',
        ],
        [
            '--free-library-font-body',
            '--free-library-theme-font-body',
            '--iarf-font-body',
            '--wp--preset--font-family--primary',
            '-apple-system',
        ],
        [
            '--free-library-font-heading',
            '--free-library-theme-font-heading',
            '--iarf-font-heading',
            '--wp--preset--font-family--heading',
            'var(--free-library-font-body)',
        ],
        ['--free-library-radius', '--free-library-theme-radius', '--iarf-radius-md', '', '0.5rem'],
    ];

    for (const [token, neutral, iarf, wordpress, fallback] of chains) {
        const wordpressFallback = wordpress ? ',\\s*var\\(\\s*' + escapeRegExp(wordpress) : '';
        const iarfFallback = ',\\s*var\\(\\s*' + escapeRegExp(iarf) + wordpressFallback;
        assert.match(
            css,
            new RegExp(
                escapeRegExp(token) +
                    ':\\s*var\\(\\s*' +
                    escapeRegExp(neutral) +
                    iarfFallback +
                    ',\\s*' +
                    escapeRegExp(fallback),
            ),
            token + ' must resolve neutral → host → WordPress/default',
        );
    }

    assert.match(
        css,
        /--free-library-color-border-subtle:\s*var\(\s*--free-library-theme-color-border-subtle,\s*var\(--iarf-appearance-border, #e5e7eb\)\s*\)/,
    );
    assert.match(
        css,
        /--free-library-focus-ring:\s*var\(--free-library-theme-focus-ring,\s*rgba\(36, 111, 189, 0\.16\)\)/,
    );
});

test('Free Library released bundle retains neutral and host presentation seams', () => {
    const builtCss = fs.readFileSync(path.join(repoRoot, 'free-library/build/index.css'), 'utf8');
    const builtJs = fs.readFileSync(path.join(repoRoot, 'free-library/build/index.js'), 'utf8');
    const escapeMarker = (value) => value.replace(/[.*+?^$()|[\]\\]/g, '\\$&');

    for (const marker of [
        '--free-library-theme-color-primary',
        '--free-library-theme-font-body',
        '--iarf-color-primary',
        '[data-free-library-app=free-library]',
        '[data-iarf-app=free-library]',
    ]) {
        assert.match(
            builtCss,
            new RegExp(escapeMarker(marker)),
            `released CSS must retain ${marker}`,
        );
    }

    for (const marker of [
        'free-library-app--free-library',
        'iarf-app--free-library',
        'data-free-library-product',
        'data-iarf-product',
    ]) {
        assert.match(
            builtJs,
            new RegExp(escapeMarker(marker)),
            `released JavaScript must retain ${marker}`,
        );
    }
});

test('Free Library roots emit shared app boundary markers', () => {
    const shortcode = fs.readFileSync(
        path.join(repoRoot, 'free-library/includes/class-free-library-shortcode.php'),
        'utf8',
    );
    const bp = fs.readFileSync(
        path.join(repoRoot, 'free-library/includes/class-free-library-bp-integration.php'),
        'utf8',
    );
    const entry = fs.readFileSync(path.join(repoRoot, 'src/index.tsx'), 'utf8');

    for (const source of [shortcode, bp, entry]) {
        assert.match(source, /iarf-app--free-library/);
        assert.match(source, /data-iarf-product/);
        assert.match(source, /data-iarf-app/);
        assert.match(source, /data-iarf-product-kind/);
        assert.match(source, /free-library-app--free-library/);
        assert.match(source, /data-free-library-product/);
        assert.match(source, /data-free-library-app/);
        assert.match(source, /data-free-library-product-kind/);
    }
    assert.match(shortcode, /free-library-embedded-collection free-library-app-scope/);
    assert.match(shortcode, /free-library-embedded-item free-library-app-scope/);
    assert.match(entry, /applyFreeLibraryBoundary\(container\)/);
    assert.match(entry, /applyFreeLibraryBoundary\(reactRoot\)/);
    assert.match(entry, /classList\.add\([^)]*free-library-app[^)]*free-library-app--free-library/);
});

test('Free Library uses Lucide for React icons', () => {
    const packageJson = JSON.parse(fs.readFileSync(path.join(repoRoot, 'package.json'), 'utf8'));
    const iconComponent = fs.readFileSync(path.join(repoRoot, 'src/components/Icon.tsx'), 'utf8');

    assert.doesNotMatch(JSON.stringify(packageJson), /@fortawesome|font-awesome|fontawesome/i);
    assert.equal(packageJson.dependencies['lucide-react'], '^0.542.0');
    assert.match(iconComponent, /from 'lucide-react'/);
});

test('Free Library does not depend on the WordPress icon font in source', () => {
    const sourceFiles = [
        ...collectFiles(path.join(repoRoot, 'src'), ['.ts', '.tsx', '.css']),
        ...collectFiles(path.join(repoRoot, 'free-library'), ['.php', '.css']),
    ];
    const pluginBootstrap = fs.readFileSync(
        path.join(repoRoot, 'free-library/free-library.php'),
        'utf8',
    );

    assert.doesNotMatch(pluginBootstrap, /array\(\s*['"]dashicons['"]\s*\)/);

    for (const file of sourceFiles) {
        const contents = fs.readFileSync(file, 'utf8');
        assert.doesNotMatch(contents, /dashicons|dashicon/i, path.relative(repoRoot, file));
    }
});

test('Library structure preserves explicit per-session canonical authors', () => {
    const structure = fs.readFileSync(
        path.join(
            repoRoot,
            'free-library/includes/services/class-free-library-structure-service.php',
        ),
        'utf8',
    );
    const reader = fs.readFileSync(
        path.join(
            repoRoot,
            'free-library/includes/services/class-free-library-item-read-service.php',
        ),
        'utf8',
    );
    const writer = fs.readFileSync(
        path.join(
            repoRoot,
            'free-library/includes/services/class-free-library-item-write-service.php',
        ),
        'utf8',
    );

    assert.match(structure, /array_key_exists\( 'authors', \$child \)/);
    assert.match(structure, /\$child_payload\['authors'\] = \$child\['authors'\]/);
    // Exact ordered child credits and malformed-row refusal have behavioral
    // coverage in item-read-editable-canonical-media-regression.php.
    assert.match(reader, /item_author_relationships/);
    assert.match(writer, /Never pass a canonical ID through save_author_details/);
    assert.match(writer, /A referenced Library author does not exist/);
});

// Linked-child preservation, policy refusal and exact detach outcomes are exercised
// by hierarchy-reference-completion.test.php. The old source-only check depended
// on the retired implicit course-range method as its slicing delimiter.

test('Library outline reads do not leak protected LMS child content or media', () => {
    const reader = fs.readFileSync(
        path.join(
            repoRoot,
            'free-library/includes/services/class-free-library-item-read-service.php',
        ),
        'utf8',
    );
    const projection = fs.readFileSync(
        path.join(
            repoRoot,
            'free-library/includes/services/class-free-library-lms-projection-service.php',
        ),
        'utf8',
    );

    assert.match(
        reader,
        /\$content_read\s*=\s*Free_Library_Policy_Service::decide_item_content_read\(\s*\$child_obj,\s*\$share_token\s*\);\s*\$can_access_content\s*=\s*!\s*empty\(\s*\$content_read\['allowed'\]\s*\);/s,
    );
    assert.match(reader, /\$child_obj->versions\s*=\s*\$can_access_content\s*\?/);
    assert.match(
        reader,
        /elseif\s*\(\s*\$can_access_content\s*\)\s*\{\s*\$child_obj->resources\[\]/s,
    );
    assert.match(
        reader,
        /if\s*\(\s*!\s*\$can_access_content\s*\)\s*\{[\s\S]*\$child_obj->description\s*=\s*'';[\s\S]*\$child_obj->youtube_id\s*=\s*null;/,
    );
    assert.match(
        reader,
        /\$content_read\s*=\s*Free_Library_Policy_Service::decide_item_content_read\(\s*\$item,\s*\$share_token\s*\);\s*\$can_access_content\s*=\s*!\s*empty\(\s*\$content_read\['allowed'\]\s*\);/s,
    );
    assert.match(
        projection,
        /'visibility'\s*=>\s*'public',[\s\S]*LMS access policy is authoritative|LMS access policy is authoritative[\s\S]*'visibility'\s*=>\s*'public'/,
    );
});

test('Free Library public bundle does not depend on WordPress date or Moment', () => {
    const sourceFiles = collectFiles(path.join(repoRoot, 'src'), ['.ts', '.tsx']);
    const bootstrap = fs.readFileSync(
        path.join(repoRoot, 'free-library/includes/class-free-library-frontend-assets.php'),
        'utf8',
    );
    const assetManifest = fs.readFileSync(
        path.join(repoRoot, 'free-library/build/index.asset.php'),
        'utf8',
    );

    assert.match(bootstrap, /'locale'\s*=>\s*str_replace\(/);
    assert.doesNotMatch(assetManifest, /['"]wp-date['"]/);

    for (const file of sourceFiles) {
        const contents = fs.readFileSync(file, 'utf8');
        assert.doesNotMatch(
            contents,
            /@wordpress\/date|from ['"]moment['"]|require\(['"]moment['"]\)/,
            path.relative(repoRoot, file),
        );
    }
});

test('Free Library keeps React PDF layer CSS on the lazy reader route', () => {
    const entry = fs.readFileSync(path.join(repoRoot, 'src/index.tsx'), 'utf8');
    const reader = readReaderImplementation();

    const runtime = fs.readFileSync(
        path.join(repoRoot, 'src/components/reader/pdfRuntime.ts'),
        'utf8',
    );
    assert.match(reader, /import\('\.\/pdfRuntime'\)/);
    assert.doesNotMatch(entry, /react-pdf\/dist\/Page\/(?:AnnotationLayer|TextLayer)\.css/);
    assert.match(runtime, /react-pdf\/dist\/Page\/AnnotationLayer\.css/);
    assert.match(runtime, /react-pdf\/dist\/Page\/TextLayer\.css/);
    assert.match(reader, /options:\s*pdfDocumentOptions/);
    assert.match(reader, /freeLibrarySettings\?\.pdfjs_wasm_url/);
    assert.match(reader, /new URL\('pdfjs-wasm\/', readerWorkerUrl\)/);
    assert.match(reader, /onRenderError=\{\(\) =>/);
    assert.match(reader, /pageRenderFailures\[currentPageNumber\]/);
    assert.match(reader, /Unable to render this PDF page\./);
    assert.match(
        entry,
        /:host\(\.free-library-reader-host\) \.react-pdf__Page\s*{[\s\S]*position:\s*relative\s*!important/,
    );
    assert.match(
        entry,
        /:host\(\.free-library-reader-host\) \.react-pdf__Page__canvas\s*{[\s\S]*display:\s*block\s*!important/,
    );
    assert.match(
        entry,
        /:host\(\.free-library-reader-host\) \.react-pdf__Page__textContent,[\s\S]*\.textLayer[\s\S]*position:\s*absolute\s*!important/,
    );
    assert.match(
        entry,
        /:host\(\.free-library-reader-host\) \.react-pdf__Page__textContent,[\s\S]*\.textLayer\s*{[\s\S]*z-index:\s*2\s*!important/,
    );
    assert.match(
        entry,
        /:host\(\.free-library-reader-host\) \.textLayer :is\(span,\s*br\)\s*{[\s\S]*color:\s*transparent/,
    );
    assert.match(
        entry,
        /:host\(\.free-library-reader-host\) \.textLayer :is\(span,\s*br\)::selection\s*{[\s\S]*-webkit-text-fill-color:\s*transparent/,
    );
    assert.match(
        entry,
        /:host\(\.free-library-reader-host\) \.annotationLayer\s*{[\s\S]*pointer-events:\s*none/,
    );
});

test('Free Library reader uses one compact, Markdown-safe note composer', () => {
    const reader = readReaderImplementation();
    const note = fs.readFileSync(
        path.join(repoRoot, 'src/components/reader/ReaderNote.tsx'),
        'utf8',
    );

    assert.match(reader, /export default function ReaderSelectionToolbar\(/);
    assert.doesNotMatch(reader, /const ReaderSelectionModal = \(/);
    assert.match(reader, /role="toolbar"[\s\S]*Selected text actions/);
    assert.match(reader, /onMouseUp=\{\(event\) => event\.stopPropagation\(\)\}/);
    assert.match(reader, /onPointerUp=\{\(event\) => event\.stopPropagation\(\)\}/);
    assert.match(
        reader,
        /target\?\.closest\?\.\(\s*'button, a, input, textarea, select, \[role="toolbar"\], \[role="dialog"\]',?\s*\)/,
    );
    assert.match(reader, /onClick=\{onAnnotate\}/);
    assert.match(reader, /Annotate this selection/);
    assert.match(reader, /onHighlight=\{\(\) => handleCreateSelectionAnnotation\(''\)/);
    assert.match(
        reader,
        /onSaveAnnotation=\{\(\) =>\s*handleCreateSelectionAnnotation\(selectionAnnotationNote\)(\.catch\(\(\) => undefined\))?\s*\}/,
    );
    assert.match(reader, /annotation_type: 'highlight'/);
    assert.match(reader, /setIsSelectionComposerOpen\(true\)/);
    // Mounted copy-feedback tests and the real-reader row prove clipboard and draft lifetimes.
    // The PDF engine's mounted selectionchange test covers delayed touch selections.
    assert.match(reader, /<ReaderNoteComposer[\s\S]*fill=\{isDockedSelection\}/);
    assert.match(reader, /pendingLocationNoteLocation[\s\S]*<ReaderNoteComposer/);
    // Mounted tests in ReaderNote.test.tsx and readerNoteText.test.ts prove the field and the signs of a note.
    assert.doesNotMatch(note, /dangerouslySetInnerHTML/);
    assert.match(reader, /clearSelection\?: \(\) => void/);
    assert.match(reader, /clearReaderTextSelection\(viewportRef\.current\)/);
    // The real-reader mutation row proves current selection clearing and replacement retention.
    assert.match(reader, /m-0 min-w-0 truncate text-base font-semibold leading-tight fl-text-text/);
    assert.doesNotMatch(
        reader,
        /className="mb-3 rounded border border-amber-200 bg-amber-50 p-3"[\s\S]*pendingTextSelection/,
    );
});

test('Free Library PDF saved highlights are clipped to their page bounds', () => {
    const reader = readReaderImplementation();

    assert.match(reader, /const getPdfHighlightRectStyle = \(rect: ReaderPdfHighlightRect\)/);
    assert.match(reader, /width:\s*clampNumber\(width,\s*0,\s*1 - clippedX\)/);
    assert.match(reader, /height:\s*clampNumber\(height,\s*0,\s*1 - clippedY\)/);
    // Only the current page's rectangles are drawn on that page (the entries may be destructured).
    assert.match(reader, /\.filter\(\((?:rect|\{ rect \})\) => rect\.page === currentPageNumber\)/);
    assert.match(reader, /className="pointer-events-none absolute inset-0 z-10 overflow-hidden"/);
    assert.match(reader, /\.\.\.getPdfHighlightRectStyle\(\s*rect,?\s*\)/);
});

test('Free Library turns the layers of a stored-turned PDF page the same way in every language', () => {
    for (const name of ['index.css', 'index-rtl.css']) {
        const css = fs.readFileSync(path.join(repoRoot, 'free-library/build', name), 'utf8');
        assert.match(
            css,
            /\[data-main-rotation="?90"?\]\{--fl-page-turn:\s*rotate\(90deg\)\s*translateY\(-100%\)\}/,
        );
        assert.match(
            css,
            /\[data-main-rotation="?270"?\]\{--fl-page-turn:\s*rotate\(270deg\)\s*translateX\(-100%\)\}/,
        );
    }
});

test('Free Library reader exposes fullscreen and background controls', () => {
    const reader = readReaderImplementation();
    const appearance = fs.readFileSync(
        path.join(repoRoot, 'src/components/reader/epubAppearance.ts'),
        'utf8',
    );
    const iconComponent = fs.readFileSync(path.join(repoRoot, 'src/components/Icon.tsx'), 'utf8');

    assert.match(reader, /requestFullscreen/);
    assert.match(reader, /fullscreenchange/);
    assert.match(reader, /#free-library-app-root\.\$\{READER_HOST_CLASS\}:fullscreen/);
    assert.match(reader, /readerChromeHidden/);
    assert.match(reader, /onToggleControls=\{toggleReaderControls\}/);
    assert.match(reader, /READER_CONTROLS_HIDE_DELAY_MS = 4200/);
    assert.match(reader, /setTimeout\(hideWhenIdle, hideAfterMs\)/);
    assert.match(reader, /revealReaderControls\(READER_CONTROLS_HIDE_DELAY_MS\)/);
    assert.match(reader, /onPointerDownCapture=\{onInteraction\}/);
    assert.match(reader, /onInteraction: onReaderInteraction/);
    assert.match(reader, /details\[open\]/);
    assert.doesNotMatch(reader, /onMouseMove=\{showReaderControls\}/);
    // Fullscreen workspace visibility is exercised by reader-mobile-browser.mjs.
    // One Display panel: each engine portals its own sections into the panel's slot.
    assert.match(reader, /<EpubDisplaySections/);
    assert.match(reader, /<PdfDisplaySections/);
    assert.match(reader, /data-reader-display-slot/);
    assert.match(reader, /setSurfaceTone/);
    assert.match(reader, /colours: \[props\.backgroundColors\.warm\]/);
    assert.match(appearance, /LIVE_STYLE_ID = 'free-library-epub-live-reading-theme'/);
    assert.match(reader, /backgroundColors=\{backgroundColors\}/);
    assert.match(reader, /type="color"/);
    assert.doesNotMatch(reader, /rendition\.clear\(/);
    assert.match(reader, /applyEpubStylesToContents\(contents, readingSettingsRef\.current\)/);
    // Actual contents-array admission and passive theme updates are behavioral
    // cases in epubRuntime.test.ts and epubAppearance.test.ts.
    assert.match(
        appearance,
        /padding:\s*var\(--fl-epub-vertical-padding\) var\(--fl-epub-horizontal-padding\) !important/,
    );
    assert.match(appearance, /manager\.settings\.gap = getEpubPageGap/);
    assert.match(reader, /reflowEpubInPlace\(rendition, cfi, settings, containerRef\.current\)/);
    assert.match(reader, /DisplayStepper/);
    assert.match(reader, /LINE_SPACING_STEPS/);
    assert.match(reader, /lineHeight/);
    assert.match(reader, /pageMargin/);
    assert.match(reader, /surfaceTone=\{surfaceTone\}/);
    assert.doesNotMatch(reader, /ReaderBackgroundControl|AppearanceControl variant="reader"/);
    assert.match(reader, /onReaderInteraction=\{showReaderControls\}/);
    assert.match(iconComponent, /reader-spread['"]:\s*Columns2/);
    assert.match(iconComponent, /palette:\s*Palette/);
    assert.match(iconComponent, /maximize:\s*Maximize2/);
});

test('Free Library reader defaults to a viewport-safe spread with compact fit controls', () => {
    const reader = readReaderImplementation();
    const sizing = fs.readFileSync(
        path.join(repoRoot, 'src/components/reader/readerSizing.ts'),
        'utf8',
    );
    const indexSource = fs.readFileSync(path.join(repoRoot, 'src/index.tsx'), 'utf8');

    assert.match(reader, /matchMedia\('\(min-width: 1280px\) and \(orientation: landscape\)'\)/);
    assert.match(reader, /useState<EpubColumnMode>\(\s*preferences\.pageMode \?\? 'auto',?\s*\)/);
    assert.match(reader, /<EpubDisplaySections/);
    assert.match(reader, /return getDefaultReaderPageMode\(\)/);
    assert.match(reader, /value: 'scroll', label: __\('Scroll', 'free-library'\)/);
    assert.match(sizing, /type ReaderPdfFitMode = 'height' \| 'page' \| 'width'/);
    // With no stored choice the fit follows the screen, and a spread is used only when it fits.
    assert.match(reader, /resolvePdfFitMode\(fitChoice, fitPageWidth\)/);
    assert.match(sizing, /fitWidth < PDF_NARROW_MAX_WIDTH \? 'width' : 'page'/);
    assert.match(reader, /viewMode === 'spread' && spreadAvailable \? 'spread' : 'single'/);
    assert.match(sizing, /const maxHeight = Math\.max/);
    assert.match(sizing, /if \(fitMode === 'height'\) return heightScale/);
    assert.match(sizing, /if \(fitMode === 'width'\) return widthScale/);
    assert.match(sizing, /return Math\.min\(heightScale, widthScale\)/);
    assert.match(reader, /getPdfSpreadScale/);
    assert.match(reader, /currentPageRef\.current/);
    assert.match(reader, /useReaderZoomShortcuts/);
    assert.match(reader, /useReaderDetailsDismissal/);
    assert.ok(indexSource.includes('path="/reader/:versionId"'));
    assert.ok(indexSource.includes('<AppearanceSurface className="h-full min-h-0 w-full">'));
    assert.equal((reader.match(/<PdfDisplaySections\b/g) || []).length, 1);
    assert.match(reader, /const PdfDisplaySections =/);
    assert.match(reader, /label=\{__\('Fit', 'free-library'\)\}/);
    assert.match(reader, /value: 'width', label: __\('Width', 'free-library'\)/);
    assert.match(reader, /floating=\{isFullscreen\}/);
    assert.match(reader, /width=\{pageRenderWidth\}/);
    assert.match(reader, /onLoadSuccess=\{\(page\) =>/);
    assert.doesNotMatch(reader, /const spreadPageWidth =/);
    assert.doesNotMatch(reader, /height=\{pageMode === 'single'/);
});

test('Free Library reader keeps its saved workspace compact and keyboard-accessible', () => {
    const reader = readReaderImplementation();

    assert.match(reader, /type ReaderSidebarTab = 'contents' \| 'annotations'/);
    assert.doesNotMatch(reader, /\{ id: 'library', label:/);
    // Contents and My notes are real tabs; My notes is grouped by chapter with one menu per card.
    assert.match(reader, /role="tab"[\s\S]*aria-selected=\{selected\}/);
    assert.match(reader, /role="tabpanel"/);
    assert.doesNotMatch(reader, /__\('Workspace', 'free-library'\)/);
    assert.doesNotMatch(reader, /%s%% of book/);
    assert.match(reader, /Search my notes/);
    assert.match(reader, /const filterLabel = __\('Filter', 'free-library'\)/);
    assert.match(reader, /readerChapterFor\(format, annotation\.locator, contents, spine\)/);
    assert.match(reader, /Actions for this %s/);
    assert.match(reader, /label: __\('Delete', 'free-library'\),\s*danger: true/);
    assert.match(reader, /aria-current=\{current \? 'location' : undefined\}/);
    assert.match(reader, /Expand all/);
    assert.match(reader, /role="separator"[\s\S]*aria-valuenow=\{sidebarWidth\}/);
    assert.match(
        reader,
        /onResizeChange\(sidebarWidth \+ \(event\.key === 'ArrowRight' \? 16 : -16\)\)/,
    );
    assert.match(
        reader,
        /if \(syncUrl && focusedAnnotationId === annotation\.id\)[\s\S]*updateFocusedAnnotationParam\(null\)/,
    );
    assert.match(reader, /shadow-\[inset_0_-1px_0_var\(--iarf-appearance-warning\)\]/);
    assert.match(reader, /backgroundColor:\s*`color-mix\(in srgb, var\(--iarf-appearance-warning/);
    assert.match(reader, /\{detail && <span className="truncate">· \{detail\}<\/span>\}/);
    assert.match(reader, /Loading your notes…/);
});

test('Free Library reader shortcuts navigate pages and never hijack typing', () => {
    const reader = readReaderImplementation();

    assert.match(reader, /const isReaderKeyboardEventEditable = \(event: KeyboardEvent\)/);
    assert.match(
        reader,
        /input, textarea, select, \[contenteditable="true"\], \[role="textbox"\], \[role="dialog"\]/,
    );
    assert.match(
        reader,
        /event\.key === 'ArrowLeft'[\s\S]*goPrevious\(\)[\s\S]*event\.key === 'ArrowRight'[\s\S]*goNext\(\)/,
    );
    assert.match(
        reader,
        /handleEpubWindowKeyDown[\s\S]*renditionRef\.current\?\.prev\(\)[\s\S]*renditionRef\.current\?\.next\(\)/,
    );
    assert.match(reader, /const LETTERS = 'bcdfghmns';/);
    assert.match(reader, /handleEpubKeyDown[\s\S]*const action = readerActionKey\(event\);/);
    assert.match(reader, /READER_ACTION_SHORTCUT_EVENT/);
    assert.match(reader, /Bookmark this place \(B\)/);
    assert.match(reader, /Add a note here \(N\)/);
    assert.match(reader, /Press F to toggle/);
    assert.match(reader, /<ReaderShortcutsDialog/);
    assert.doesNotMatch(reader, /ctrlKey\s*&&\s*event\.key/);
});

test('Free Library refreshes protected reader assets before opening them', () => {
    const reader = readReaderImplementation();
    const controller = fs.readFileSync(
        path.join(
            repoRoot,
            'free-library/includes/rest-api/class-free-library-rest-reader-controller.php',
        ),
        'utf8',
    );

    // Mounted readerOwnedState tests exercise refresh credentials, exact payloads and late windows.
    assert.doesNotMatch(reader, /href=\{payload\.asset_url\}/);
    assert.match(controller, /header\( 'Cache-Control', 'private, no-store, max-age=0' \)/);
    assert.match(controller, /header\( 'Pragma', 'no-cache' \)/);
});

test('Free Library EPUB reader initializes defensively and styles iframe content', () => {
    const reader = readReaderImplementation();

    const runtime = fs.readFileSync(
        path.join(repoRoot, 'src/components/reader/epubRuntime.ts'),
        'utf8',
    );
    assert.match(reader, /import\('\.\/epubRuntime'\)/);
    // Actual constructor, rejection, resource and load-sharing behavior is
    // covered by epubRuntime.test.ts, rather than requiring an erased SDK cast.
    assert.match(runtime, /request\.responseType = 'arraybuffer'/);
    assert.match(reader, /Unable to initialize the EPUB reader/);
    assert.match(reader, /rendition\.hooks\?\.content\?\.register/);
    assert.match(reader, /readerInteractionRef\.current\?\.\(\)/);
    assert.doesNotMatch(reader, /book\.locations\.generate\(/);
    assert.match(reader, /const getEpubProgressPercent =/);
    // Spine-count progress and current-manager/receiver/dimension behavior are
    // mounted cases in ReaderEpubEngine.test.tsx; real resizes retain their frame
    // in reader-settings-browser.mjs. Do not pin their private SDK access syntax.
});

test('Free Library catalogue cards expose routed read and watch actions', () => {
    const actions = fs.readFileSync(
        path.join(repoRoot, 'src/components/ItemCardActions.tsx'),
        'utf8',
    );
    const scrollHook = fs.readFileSync(
        path.join(repoRoot, 'src/hooks/useScrollToAnchor.ts'),
        'utf8',
    );
    const accessUtils = fs.readFileSync(path.join(repoRoot, 'src/utils/libraryAccess.ts'), 'utf8');
    const sidebarActions = fs.readFileSync(
        path.join(repoRoot, 'src/components/item-view/ItemSidebarActions.tsx'),
        'utf8',
    );

    // Canonical action/chooser mounted cases qualify current file admission,
    // native eligibility, safe IDs and absence of historical/provider fallbacks.
    assert.match(actions, /const canReadItem = hasReadableItem && canAccessFiles/);
    assert.match(actions, /const requiresWatchLogin = Boolean/);
    assert.match(actions, /contentSummary\?\.readable/);
    assert.match(actions, /contentSummary\?\.watchable/);
    assert.match(actions, /contentSummary\?\.downloadable/);
    assert.match(actions, /Log in to Read/);
    assert.match(actions, /Log in to Watch/);
    assert.match(actions, /Log in to Download/);
    assert.match(actions, /withShareTokenFragment\(`\/reader\/\$\{file\.id\}`, shareToken\)/);
    // Mounted action cases prove encoded watch/download routes and exact
    // embedded addresses, without pinning private path construction syntax.
    assert.match(actions, /target="_top"/);
    assert.doesNotMatch(actions, /href="#watch-section"/);
    assert.doesNotMatch(actions, /href="#download-section"/);
    // Active-source admission and absence of flat/history fallbacks are exercised
    // by mounted player cases and actual MP4/VTT delivery in library-bootstrap-browser.mjs.
    assert.match(scrollHook, /appRoot\?\.shadowRoot\?\.getElementById\(id\)/);
    // ContentReadContext and libraryAccess behavioral cases cover current server verdicts,
    // independent descendants and token-safe login links instead of the retired membership guess.
    assert.match(accessUtils, /searchParams\.set\('redirect_to', destination\)/);
    assert.doesNotMatch(sidebarActions, /alert\(__\('You must be logged in to download this file/);
    assert.match(sidebarActions, /Log in to Read/);
    assert.match(sidebarActions, /Log in to Watch/);
    assert.match(sidebarActions, /Log in to Download/);
    assert.match(sidebarActions, /contentSummary\?\.readable/);
    assert.match(sidebarActions, /contentSummary\?\.watchable/);
    assert.match(sidebarActions, /contentSummary\?\.downloadable/);
    // Current content-context and rootDownloads mounted cases qualify acquisition
    // and safe login behavior without requiring the retired per-file login helpers.
});

test('Free Library item sharing retains its authorized current item identity', () => {
    const itemView = fs.readFileSync(path.join(repoRoot, 'src/components/ItemView.tsx'), 'utf8');

    assert.match(itemView, /import ShareModal from '\.\/modals\/ShareModal'/);
    // Strict capability admission is exercised by itemDetailFields.test.ts;
    // its extracted owner must not be replaced by truthy coercion in this view.
    // Rendered Share/Citation opening and current-route dialog lifetime are covered
    // by tests/highlights-browser.mjs; do not couple them to state-variable spelling.
    assert.match(itemView, /entityType="item"/);
    assert.match(itemView, /entityId=\{item\.id\}/);
});

test('Free Library sharing modal uses consistent sections and a marker-free user picker', () => {
    const shareModal = fs.readFileSync(
        path.join(repoRoot, 'src/components/modals/ShareModal.tsx'),
        'utf8',
    );
    const userAutocomplete = fs.readFileSync(
        path.join(repoRoot, 'src/components/form/UserAutocomplete.tsx'),
        'utf8',
    );
    const css = fs.readFileSync(path.join(repoRoot, 'src/index.css'), 'utf8');

    assert.match(shareModal, /aria-label=\{__\('Share link'/);
    assert.match(shareModal, /Send via…/);
    assert.match(shareModal, /canManageAccess &&/);
    assert.match(shareModal, /Manage access/);
    assert.match(shareModal, /withShareTokenFragment\(targetLink, token\)/);
    assert.match(userAutocomplete, /free-library-user-autocomplete-results/);
    assert.match(userAutocomplete, /className="m-0 list-none border-b/);
    assert.match(
        css,
        /\.free-library-user-autocomplete-results > li[\s\S]*list-style: none !important/,
    );
    assert.match(css, /\.free-library-user-autocomplete-results > li::marker[\s\S]*content: ''/);
});

test('Free Library offers an explicit multi-file reader choice and a quiet in-reader switch', () => {
    const actions = fs.readFileSync(
        path.join(repoRoot, 'src/components/ItemCardActions.tsx'),
        'utf8',
    );
    const sidebarActions = fs.readFileSync(
        path.join(repoRoot, 'src/components/item-view/ItemSidebarActions.tsx'),
        'utf8',
    );
    const chooser = fs.readFileSync(
        path.join(repoRoot, 'src/components/reader/ReaderFormatChooser.tsx'),
        'utf8',
    );
    const reader = readReaderImplementation();
    const controller = fs.readFileSync(
        path.join(
            repoRoot,
            'free-library/includes/rest-api/class-free-library-rest-reader-controller.php',
        ),
        'utf8',
    );

    assert.match(actions, /const hasMultipleReadableFiles = readableFiles\.length > 1/);
    assert.match(sidebarActions, /<ReaderFormatChooser/);
    assert.match(chooser, /Choose a reading format/);
    // The mounted chooser consumes checked finite formats and proves labels/paths/keyboard dismissal.
    assert.match(reader, /Switch reading format/);
    assert.match(reader, /nextParams\.delete\('annotation'\)/);
    assert.match(reader, /navigate\(\s*withShareTokenFragment\(\s*`\/reader\/\$\{nextVersionId\}/);
    assert.match(controller, /'available_versions'\s*=>\s*\$available_versions/);
    assert.match(
        controller,
        /\$supported_sources = array\( 'local_file', 'media_library_id', 'google_drive', 'source_object' \)/,
    );
    assert.doesNotMatch(
        controller.slice(
            controller.indexOf('private function get_available_reader_versions'),
            controller.indexOf('private function normalize_reader_role'),
        ),
        /'source_value'\s*=>/,
    );
});

test('Free Library pending-page frontend keeps routing in memory without canonical fabrication', () => {
    const entry = fs.readFileSync(path.join(repoRoot, 'src/index.tsx'), 'utf8');
    const accessUtils = fs.readFileSync(path.join(repoRoot, 'src/utils/libraryAccess.ts'), 'utf8');
    const itemCard = fs.readFileSync(path.join(repoRoot, 'src/components/ItemCard.tsx'), 'utf8');
    const actions = fs.readFileSync(
        path.join(repoRoot, 'src/components/ItemCardActions.tsx'),
        'utf8',
    );
    const shareModal = fs.readFileSync(
        path.join(repoRoot, 'src/components/modals/ShareModal.tsx'),
        'utf8',
    );
    const editCollectionModal = fs.readFileSync(
        path.join(repoRoot, 'src/components/modals/EditCollectionModal.tsx'),
        'utf8',
    );
    const sidebarActions = fs.readFileSync(
        path.join(repoRoot, 'src/components/item-view/ItemSidebarActions.tsx'),
        'utf8',
    );
    const collectionsTab = fs.readFileSync(
        path.join(repoRoot, 'src/components/my-library/CollectionsTab.tsx'),
        'utf8',
    );

    assert.match(entry, /MemoryRouter initialEntries=\{\['\/']\}/);
    assert.match(entry, /hasCanonicalBase/);
    assert.match(entry, /settings\?\.can_manage_settings/);
    assert.match(entry, /settings\?\.settings_url/);
    assert.match(entry, /window\.location\.reload\(\)/);
    assert.doesNotMatch(entry, /library_page_url\s*\|\|\s*'\/'/);
    assert.doesNotMatch(accessUtils, /\/library\//);
    assert.match(accessUtils, /if \(!configuredBase\) return ''/);
    assert.match(itemCard, /hasConfiguredLibraryBase/);
    assert.match(itemCard, /return <span className=\{className\}>\{children\}<\/span>/);
    assert.match(actions, /getLibraryUrl\(settings, path\)/);
    assert.match(actions, /const canCopyLink = hasCanonicalBase/);
    assert.match(actions, /if \(!href\) return null/);
    assert.match(shareModal, /A catalogue page must be configured before links can be shared/);
    assert.match(shareModal, /settings\?\.can_manage_settings && settings\?\.settings_url/);
    assert.match(
        editCollectionModal,
        /const baseUrl = String\(collection\.permalink \|\| ''\)\.trim\(\)/,
    );
    assert.doesNotMatch(editCollectionModal, /`\/collection\/\$\{collection\.slug\}`/);
    assert.match(sidebarActions, /const canCopyLink = hasCanonicalBase/);
    // LibraryNavigation now proves actual header/profile targets with MemoryRouter.
    // ModerationQueue.test.tsx exercises configured and missing catalogue links.
    assert.match(collectionsTab, /const internalCollectionUrl/);
});

test('Free Library scopes native media layering to the active picker class', () => {
    const css = fs.readFileSync(path.join(repoRoot, 'src/index.css'), 'utf8');
    // The ImageUploader component fixtures prove acquisition and release behavior.
    const modal = fs.readFileSync(path.join(repoRoot, 'src/components/Modal.tsx'), 'utf8');
    const host = Number(modal.match(/host\.style\.zIndex\s*=\s*'(\d+)'/)?.[1]);
    const backdrop = Number(
        css.match(
            /body\.free-library-media-frame-open \.media-modal-backdrop\s*{\s*z-index:\s*(\d+)\s*!important/,
        )?.[1],
    );
    const frame = Number(
        css.match(
            /body\.free-library-media-frame-open \.media-modal\s*{\s*z-index:\s*(\d+)\s*!important/,
        )?.[1],
    );
    assert.ok(Number.isSafeInteger(host) && host > 0);
    assert.ok(backdrop > host, 'Native backdrop must clear the actual shadow host.');
    assert.ok(frame > backdrop, 'Native controls must clear their backdrop.');
});

test('Free Library public list thumbnails are lazy and async decoded', () => {
    const itemCard = fs.readFileSync(path.join(repoRoot, 'src/components/ItemCard.tsx'), 'utf8');
    const collections = fs.readFileSync(
        path.join(repoRoot, 'src/components/PublicCollectionsList.tsx'),
        'utf8',
    );
    const authors = fs.readFileSync(path.join(repoRoot, 'src/components/AuthorsList.tsx'), 'utf8');
    const collectionCover = fs.readFileSync(
        path.join(repoRoot, 'src/components/collections/CollectionCover.tsx'),
        'utf8',
    );

    const coverImage = fs.readFileSync(
        path.join(repoRoot, 'src/components/cover/CoverImage.tsx'),
        'utf8',
    );

    assert.match(collections, /<CollectionCover\s/);
    for (const source of [collectionCover, authors]) {
        assert.match(source, /loading="lazy"/);
        assert.match(source, /decoding="async"/);
    }
    // Item cards draw covers through CoverImage, which is lazy unless a page marks its main cover.
    assert.match(itemCard, /<CoverImage\s/);
    assert.doesNotMatch(itemCard, /\bpriority\b/);
    assert.match(coverImage, /priority = false/);
    assert.match(coverImage, /loading=\{priority \? 'eager' : 'lazy'\}/);
    assert.match(coverImage, /decoding="async"/);
});

test('Free Library card thumbnails expose and consume responsive image metadata', () => {
    const helpers = fs.readFileSync(
        path.join(repoRoot, 'free-library/includes/free-library-helpers.php'),
        'utf8',
    );
    const itemReadService = fs.readFileSync(
        path.join(
            repoRoot,
            'free-library/includes/services/class-free-library-item-read-service.php',
        ),
        'utf8',
    );
    const collectionsController = fs.readFileSync(
        path.join(
            repoRoot,
            'free-library/includes/rest-api/class-free-library-rest-collections-controller.php',
        ),
        'utf8',
    );
    const itemCard = fs.readFileSync(path.join(repoRoot, 'src/components/ItemCard.tsx'), 'utf8');
    const collections = fs.readFileSync(
        path.join(repoRoot, 'src/components/PublicCollectionsList.tsx'),
        'utf8',
    );
    const collectionCover = fs.readFileSync(
        path.join(repoRoot, 'src/components/collections/CollectionCover.tsx'),
        'utf8',
    );
    const types = fs.readFileSync(path.join(repoRoot, 'src/types.ts'), 'utf8');

    assert.match(helpers, /function free_library_get_local_file_path\(\s*\$relative_path\s*\)/);
    assert.match(
        helpers,
        /function free_library_get_local_image_dimensions\(\s*\$relative_path\s*\)/,
    );
    assert.match(helpers, /getimagesize\(\s*\$file_path\s*\)/);
    assert.match(
        helpers,
        /function free_library_get_thumbnail_image_data\(\s*\$item,\s*\$size = 'medium'/,
    );
    assert.match(helpers, /\$image\['sizes'\]\s*=\s*\$sizes/);

    assert.match(
        itemReadService,
        /\$data\['thumbnail_image'\]\s*=\s*\$this->thumbnail_image_data\(\s*\$item,\s*'medium'/,
    );
    assert.match(
        itemReadService,
        /\$data\['thumbnail_url'\]\s*=\s*\$data\['thumbnail_image'\]\['src'\]\s*\?\?/,
    );
    assert.match(
        itemReadService,
        /\$this->thumbnail_images\[\s*\$key\s*\]\s*=\s*free_library_get_thumbnail_image_data\(\s*\$item,\s*\$size,\s*\$sizes\s*\)/,
    );
    assert.match(
        itemReadService,
        /\$ref_obj->thumbnail_image\s*=\s*\$this->thumbnail_image_data\(\s*\$ref_obj\s*\)/,
    );
    assert.match(
        itemReadService,
        /\$child_obj->thumbnail_image\s*=\s*\$this->thumbnail_image_data\(\s*\$child_obj\s*\)/,
    );

    assert.match(
        collectionsController,
        /\$data\['preview_images'\]\s*=\s*\$this->get_collection_preview_images\(\s*\$visible_collection_items\s*\)/,
    );
    assert.match(
        collectionsController,
        /\$data\['thumbnail_image'\]\s*=\s*\$data\['preview_images'\]\[0\]\s*\?\?\s*null/,
    );
    assert.match(
        collectionsController,
        /free_library_get_thumbnail_image_data\(\s*\$item,\s*'medium'/,
    );
    assert.doesNotMatch(collectionsController, /wp_get_attachment_url\(\$item->thumbnail_id\)/);

    assert.match(types, /export interface ResponsiveImageData/);
    assert.match(types, /thumbnail_image\?: ResponsiveImageData \| null/);
    assert.match(collections, /<CollectionCover\s/);
    assert.match(collectionCover, /ResponsiveImageData/);
    for (const source of [itemCard, collectionCover]) {
        assert.match(source, /srcSet/);
        assert.match(source, /sizes/);
        assert.match(source, /width/);
        assert.match(source, /height/);
    }
    assert.match(collectionCover, /slice\(0, 4\)/);
    // itemCardPresentation.test.ts owns copied responsive fields and rejects
    // the retired edit-only image_url alias instead of restoring its fallback.
    assert.match(collectionCover, /collection\.thumbnail_image\s*\|\|/);
});

test('Free Library local cover thumbnails prefer modern generated derivatives', () => {
    const helpers = fs.readFileSync(
        path.join(repoRoot, 'free-library/includes/free-library-helpers.php'),
        'utf8',
    );
    const migration = fs.readFileSync(
        path.join(repoRoot, 'free-library/includes/core/class-free-library-migration.php'),
        'utf8',
    );
    const cli = fs.readFileSync(
        path.join(repoRoot, 'free-library/includes/class-free-library-cli.php'),
        'utf8',
    );
    const derivatives = fs.readFileSync(
        path.join(
            repoRoot,
            'free-library/includes/services/class-free-library-cover-derivatives.php',
        ),
        'utf8',
    );

    assert.match(helpers, /function free_library_image_editor_supports_mime\(\s*\$mime_type\s*\)/);
    assert.match(
        helpers,
        /wp_image_editor_supports\(\s*array\(\s*'mime_type' => \$mime_type\s*\)\s*\)/,
    );
    assert.match(derivatives, /class Free_Library_Cover_Derivatives/);
    assert.match(derivatives, /0 !== strpos\( \$relative_path, 'free-library\/' \)/);
    assert.match(derivatives, /\$storage = new Free_Library_Local_Storage\( ! \$read_only \)/);
    assert.match(
        derivatives,
        /\$resolver = \$read_only && method_exists\( \$storage, 'get_readable_path' \)/,
    );
    assert.match(derivatives, /\$storage->\{\$resolver\}\( \$relative_path \)/);
    assert.doesNotMatch(
        derivatives,
        /trailingslashit\( wp_normalize_path\( \$uploads\['basedir'\] \) \) \. ltrim/,
    );
    assert.match(derivatives, /convert_with_cwebp/);
    assert.match(
        migration,
        /migrate_and_generate_thumbnails\(\s*\$dry_run = false,\s*\$regenerate = false,\s*\$delete_source = false,\s*\$offline_confirmed = false\s*\)/,
    );
    assert.match(migration, /Free_Library_Cover_Derivatives::needs_derivative_refresh/);
    assert.match(migration, /Free_Library_Cover_Derivatives::queue_item_cover/);
    assert.match(cli, /\[--regenerate\]/);
    assert.match(cli, /\[--delete-source\]/);
    assert.match(cli, /\[--offline-confirmed\]/);
    assert.match(
        cli,
        /migrate_and_generate_thumbnails\(\s*\$dry_run,\s*\$regenerate,\s*\$delete_source,\s*\$offline_confirmed\s*\)/,
    );
});

test('Free Library encrypted downloads send private no-store headers', () => {
    const downloadsController = fs.readFileSync(
        path.join(
            repoRoot,
            'free-library/includes/rest-api/class-free-library-rest-downloads-controller.php',
        ),
        'utf8',
    );

    assert.match(downloadsController, /function send_private_download_headers\(\)/);
    assert.match(downloadsController, /nocache_headers\(\)/);
    assert.match(
        downloadsController,
        /Cache-Control:\s*private,\s*no-store,\s*no-cache,\s*must-revalidate,\s*max-age=0/,
    );
    assert.match(downloadsController, /Pragma:\s*no-cache/);
    assert.match(downloadsController, /X-Content-Type-Options:\s*nosniff/);
    assert.match(downloadsController, /X-Robots-Tag:\s*noindex,\s*nofollow/);
    assert.match(
        downloadsController,
        /function send_download_headers[\s\S]*\$this->send_private_download_headers\(\);[\s\S]*Content-Disposition/,
    );
    assert.match(downloadsController, /Referrer-Policy:\s*no-referrer/);
    assert.doesNotMatch(downloadsController, /Pragma:\s*public/);
    assert.doesNotMatch(downloadsController, /Cache-Control:\s*must-revalidate'\)/);
});

// Actual authenticated encryption, CBC rejection and explicit conversion execute
// in encryption-helper-regression.php in the default PHP suite.

// Encrypted Drive retention in both visibility states, with zero provider work,
// executes in media-storage-reconciliation.test.php in the default PHP suite.

test('Free Library separates video streaming from original-file storage', () => {
    const settings = fs.readFileSync(
        path.join(repoRoot, 'src/components/manage/LibrarySettings.tsx'),
        'utf8',
    );
    const bootstrap = fs.readFileSync(
        path.join(repoRoot, 'free-library/includes/class-free-library-frontend-assets.php'),
        'utf8',
    );
    const uploader = fs.readFileSync(
        path.join(repoRoot, 'src/components/form/DualVideoUploader.tsx'),
        'utf8',
    );
    const player = fs.readFileSync(
        path.join(repoRoot, 'src/components/item-view/VideoPlayer.tsx'),
        'utf8',
    );
    const smartUpload = fs.readFileSync(path.join(repoRoot, 'src/hooks/useSmartUpload.ts'), 'utf8');

    assert.match(settings, /'video_stream_provider'/);
    assert.match(settings, /'video_archive_provider'/);
    assert.match(
        settings,
        /Unlisted YouTube videos and shareable Google Drive links are not strictly private/,
    );
    assert.match(
        bootstrap,
        /'video_stream_provider'\s*=>\s*get_option\(\s*'free_library_video_stream_provider',\s*'youtube'\s*\)/,
    );
    assert.match(
        bootstrap,
        /'video_archive_provider'\s*=>\s*get_option\(\s*'free_library_video_archive_provider',\s*'google_drive'\s*\)/,
    );
    assert.match(
        uploader,
        /smartUpload\(file, \{\s*storageProvider: archiveProvider,\s*visibility,?\s*\}\)/,
    );
    assert.match(player, /settings\.video_stream_provider === 'original_file'/);
    assert.match(smartUpload, /storageProvider\?: 'auto' \| 'google_drive' \| 'local'/);
});

test('Free Library never encrypts new video archives and audits legacy records', () => {
    const encryption = fs.readFileSync(
        path.join(repoRoot, 'free-library/includes/free-library-encryption.php'),
        'utf8',
    );
    const mediaService = fs.readFileSync(
        path.join(repoRoot, 'free-library/includes/services/class-free-library-media-service.php'),
        'utf8',
    );
    const uploads = fs.readFileSync(
        path.join(
            repoRoot,
            'free-library/includes/rest-api/class-free-library-rest-uploads-controller.php',
        ),
        'utf8',
    );
    const cli = fs.readFileSync(
        path.join(repoRoot, 'free-library/includes/class-free-library-cli.php'),
        'utf8',
    );
    const migrationNotes = fs.readFileSync(
        path.join(repoRoot, 'VIDEO_STORAGE_MIGRATION.md'),
        'utf8',
    );
    const downloads = fs.readFileSync(
        path.join(
            repoRoot,
            'free-library/includes/rest-api/class-free-library-rest-downloads-controller.php',
        ),
        'utf8',
    );

    assert.match(
        encryption,
        /function free_library_is_video_file\(\s*\$mime_type,\s*\$filename = ''\s*\)/,
    );
    assert.match(
        encryption,
        /function free_library_should_encrypt\(\s*\$mime_type,\s*\$file_size,\s*\$filename = ''\s*\)/,
    );
    assert.match(encryption, /free_library_is_video_file\(\s*\$mime_type,\s*\$filename\s*\)/);
    assert.match(
        mediaService,
        /free_library_should_encrypt\( \$file_type, \$file_size, \$original_filename \)/,
    );
    // Uploads and copies from a source are put away, and encrypted, in one place.
    const fileStore = fs.readFileSync(
        path.join(repoRoot, 'free-library/includes/services/class-free-library-file-store.php'),
        'utf8',
    );
    assert.match(uploads, /\$store->put\( \$file_path, \$file_name, \$mime_type,/);
    assert.match(fileStore, /free_library_should_encrypt\( \$media_type, \$size, \$name \)/);
    // Encrypted files are decrypted whole; the rest are streamed, Drive included.
    assert.match(
        downloads,
        /1\s*===\s*\(int\)\s*\$version->is_encrypted[\s\S]*stream_encrypted_download[\s\S]*stream_download_file/,
    );
    const driveFile = fs.readFileSync(
        path.join(
            repoRoot,
            'free-library/includes/services/class-free-library-open-drive-file.php',
        ),
        'utf8',
    );
    assert.match(driveFile, /open_file_stream/);
    assert.match(cli, /function audit_video_storage/);
    assert.match(migrationNotes, /Do not replace encrypted Drive videos in place/);
    const storageMigration = fs.readFileSync(
        path.join(
            repoRoot,
            'free-library/includes/services/class-free-library-media-storage-migration.php',
        ),
        'utf8',
    );
    assert.match(
        storageMigration,
        /free_library_is_video_file\( \$version->file_type, \$version->original_filename \).*free_library_video_archive_provider/s,
    );
});

test('Free Library gates MediaElement to item/media render surfaces', () => {
    const bootstrap = fs.readFileSync(
        path.join(repoRoot, 'free-library/includes/class-free-library-frontend-assets.php'),
        'utf8',
    );
    const helpers = fs.readFileSync(
        path.join(repoRoot, 'free-library/includes/free-library-helpers.php'),
        'utf8',
    );
    const shortcode = fs.readFileSync(
        path.join(repoRoot, 'free-library/includes/class-free-library-shortcode.php'),
        'utf8',
    );
    const bp = fs.readFileSync(
        path.join(repoRoot, 'free-library/includes/class-free-library-bp-integration.php'),
        'utf8',
    );

    assert.match(helpers, /function free_library_enqueue_mediaelement_assets\(\)/);
    assert.match(helpers, /function free_library_should_enqueue_mediaelement_assets\(\)/);
    assert.match(helpers, /get_query_var\(\s*FREE_LIBRARY_PREFIX\s*\.\s*'_item_slug'\s*\)/);
    assert.match(helpers, /'library'\s*===\s*bp_current_component\(\)/);
    assert.match(helpers, /apply_filters\(\s*'free_library_should_enqueue_mediaelement_assets'/);
    assert.doesNotMatch(helpers, /is_page\(\s*\$page_id\s*\)/);
    assert.doesNotMatch(helpers, /'_author_slug'[\s\S]*'_collection_slug'[\s\S]*'_view'/);
    assert.doesNotMatch(helpers, /has_shortcode\(\s*\$post->post_content,\s*\$shortcode\s*\)/);
    assert.match(
        bootstrap,
        /if\s*\(\s*free_library_should_enqueue_mediaelement_assets\(\)\s*\)\s*{\s*free_library_enqueue_mediaelement_assets\(\);/,
    );
    assert.doesNotMatch(bootstrap, /wp_enqueue_(?:script|style)\(\s*['"]wp-mediaelement['"]\s*\)/);
    assert.match(
        shortcode,
        /render_shortcode[\s\S]*if\s*\(\s*free_library_should_enqueue_mediaelement_assets\(\)\s*\)\s*{\s*free_library_enqueue_mediaelement_assets\(\);/,
    );
    assert.doesNotMatch(
        shortcode,
        /render_collection_shortcode[\s\S]*free_library_enqueue_mediaelement_assets\(\);[\s\S]*render_item_shortcode/,
    );
    assert.doesNotMatch(
        shortcode,
        /render_item_shortcode[\s\S]*free_library_enqueue_mediaelement_assets\(\);/,
    );
    assert.match(bp, /get_library_content[\s\S]*free_library_enqueue_mediaelement_assets\(\);/);
    assert.doesNotMatch(bp, /enqueue_embed_script_for_bp/);
});

test('Free Library gates activity-card CSS to activity render surfaces', () => {
    const bootstrap = fs.readFileSync(
        path.join(repoRoot, 'free-library/includes/class-free-library-frontend-assets.php'),
        'utf8',
    );
    const helpers = fs.readFileSync(
        path.join(repoRoot, 'free-library/includes/free-library-helpers.php'),
        'utf8',
    );
    const bp = fs.readFileSync(
        path.join(repoRoot, 'free-library/includes/class-free-library-bp-integration.php'),
        'utf8',
    );

    assert.match(helpers, /function free_library_should_enqueue_activity_assets\(\)/);
    assert.doesNotMatch(helpers, /bp_is_activity_component\(\)/);
    assert.doesNotMatch(helpers, /bp_is_current_component\(\s*'activity'\s*\)/);
    assert.match(helpers, /bp_is_current_component\(\s*'library'\s*\)/);
    assert.match(helpers, /\[free-library-activity-card/);
    assert.match(helpers, /\[free-library-comment-activity-card/);
    assert.match(helpers, /apply_filters\(\s*'free_library_should_enqueue_activity_assets'/);
    assert.match(bootstrap, /wp_register_style\(\s*'free-library-activity'/);
    assert.match(
        bootstrap,
        /if\s*\(\s*free_library_should_enqueue_activity_assets\(\)\s*\)\s*{\s*wp_enqueue_style\(\s*'free-library-activity'\s*\);/,
    );
    assert.doesNotMatch(
        bootstrap,
        /wp_enqueue_style\(\s*'free-library-activity'\s*,\s*FREE_LIBRARY_PLUGIN_URL/,
    );
    assert.match(
        bp,
        /render_library_activity_content[\s\S]*wp_enqueue_style\(\s*'free-library-activity'\s*\);/,
    );
    assert.doesNotMatch(bp, /enqueue_embed_script_for_bp/);
});

test('Free Library catalog callers retain the shared public-cache boundary', () => {
    const itemsController = fs.readFileSync(
        path.join(
            repoRoot,
            'free-library/includes/rest-api/class-free-library-rest-items-controller.php',
        ),
        'utf8',
    );
    const itemWriteService = fs.readFileSync(
        path.join(
            repoRoot,
            'free-library/includes/services/class-free-library-item-write-service.php',
        ),
        'utf8',
    );
    const authorsController = fs.readFileSync(
        path.join(
            repoRoot,
            'free-library/includes/rest-api/class-free-library-rest-authors-controller.php',
        ),
        'utf8',
    );
    const authorWrites = fs.readFileSync(
        path.join(repoRoot, 'free-library/includes/services/trait-free-library-author-writes.php'),
        'utf8',
    );

    // Helper behavior has focused runtime coverage; native option/LMS fixtures
    // cover invalidation. Keep this contract on the remaining caller wiring.
    assert.match(itemsController, /free_library_public_cache_enabled\(\)/);
    assert.match(itemsController, /free_library_public_items_cache_params_are_safe/);
    assert.match(itemsController, /free_library_public_cache_key\(\s*'rest_items_v3'/);
    assert.match(itemsController, /free_library_public_cache_get/);
    assert.match(itemsController, /free_library_public_cache_set/);
    assert.match(itemsController, /X-WP-Total/);
    // Item-order, collection and taxonomy completion have behavioral/fault and native cache
    // coverage; their controllers need not retain an inline raw helper call.
    assert.match(itemWriteService, /free_library_bump_public_cache_version/);
    // Author save/merge/delete completion now shares the checked fixed proof. It stands in
    // the trait that the controller and the merge service use.
    assert.match(authorsController, /use Free_Library_Author_Writes;/);
    assert.match(authorWrites, /Free_Library_Public_Cache_Completion::complete\(\)/);
    for (const source of [authorsController, authorWrites])
        assert.doesNotMatch(source, /free_library_bump_public_cache_version\s*\(/);
});

test('Free Library media deletion is post-commit, durable, and retryable', () => {
    const media = fs.readFileSync(
        path.join(repoRoot, 'free-library/includes/services/class-free-library-media-service.php'),
        'utf8',
    );
    const writer = fs.readFileSync(
        path.join(
            repoRoot,
            'free-library/includes/services/class-free-library-item-write-service.php',
        ),
        'utf8',
    );
    const bootstrap = fs.readFileSync(path.join(repoRoot, 'free-library/free-library.php'), 'utf8');
    const deleteRowsStart = writer.indexOf('private function delete_item_rows');
    const deleteRows = writer.slice(deleteRowsStart);
    const gcStart = bootstrap.indexOf('public function run_garbage_collection');
    const gcEnd = bootstrap.indexOf('private function has_recoverable_lms_upload_claim', gcStart);
    const gc = bootstrap.slice(gcStart, gcEnd);

    assert.match(media, /DELETE_PENDING_STATUS\s*=\s*'pending_delete'/);
    assert.match(media, /stage_versions_for_deletion/);
    assert.match(media, /COMMIT[\s\S]*finalize_pending_deletions/);
    assert.match(media, /library_media_has_derived_versions/);
    assert.match(media, /is_same_asset_reference/);
    assert.match(media, /schedule_deletion_retry/);
    assert.match(deleteRows, /stage_managed_attachment_deletions/);
    assert.doesNotMatch(deleteRows, /wp_delete_attachment\(/);
    assert.match(gc, /finalize_pending_deletions/);
    assert.match(gc, /delete_versions/);
    assert.doesNotMatch(gc, /wp_delete_attachment\(|delete_file\(/);
});

test('Free Library mobile catalogue keeps dense navigation and secondary controls behind Filters', () => {
    const layout = fs.readFileSync(
        path.join(repoRoot, 'src/components/layout/CatalogueLayout.tsx'),
        'utf8',
    );
    const navigation = fs.readFileSync(
        path.join(repoRoot, 'src/components/Navigation.tsx'),
        'utf8',
    );
    const browse = fs.readFileSync(path.join(repoRoot, 'src/components/Browse.tsx'), 'utf8');
    const itemView = fs.readFileSync(path.join(repoRoot, 'src/components/ItemView.tsx'), 'utf8');
    const downloads = fs.readFileSync(
        path.join(repoRoot, 'src/components/item-view/DownloadSection.tsx'),
        'utf8',
    );

    const shell = fs.readFileSync(
        path.join(repoRoot, 'src/components/layout/LibraryLayout.tsx'),
        'utf8',
    );
    assert.match(shell, /<Navigation \/>/);
    assert.match(layout, /px-3 py-4/);
    assert.match(navigation, /touch-auto[\s\S]*overflow-x-auto/);
    // The filters stand at the side of a wide screen; a narrow one opens them from the bar.
    assert.match(
        browse,
        /\{isDesktop && \(\s*<aside[\s\S]*\{filterPanel\}[\s\S]*<CatalogueBar[\s\S]*\{!isDesktop && \(\s*<button[\s\S]*setIsAdvancedFiltersOpen\(true\)[\s\S]*<\/CatalogueBar>[\s\S]*\{!isDesktop && \(\s*<Modal[\s\S]*\{filterPanel\}/,
    );
    assert.match(itemView, /flex min-w-0 flex-col[\s\S]*sm:flex-row/);
    assert.match(downloads, /flex flex-col items-stretch[\s\S]*sm:flex-row/);
});

test('Free Library mobile reader is immersive and guards against full-page PDF selections', () => {
    const reader = readReaderImplementation();

    assert.match(reader, /READER_CONTROLS_HIDE_DELAY_MS = 4200/);
    assert.match(
        reader,
        /getPdfSelectionClientRects = \(selection: Selection, container: HTMLElement\)/,
    );
    assert.match(reader, /\.textLayer span/);
    assert.match(reader, /width >= edges\.width \* 0\.9 && height >= edges\.height \* 0\.3/);
    // Phones: a labelled bottom bar, sheets for Display and More, and a saved hide-controls choice.
    assert.match(reader, /data-reader-bottom-bar/);
    assert.match(
        reader,
        /const \[isMobileImmersive, setIsMobileImmersive\] = useState\(readReaderHideControls\)/,
    );
    assert.match(reader, /Hide controls while I read/);
    // Native and viewport fullscreen are exercised by reader-mobile-browser.mjs.
});

test('Free Library stages EPUBs early, preserves upload identity, and only fills empty fields', () => {
    const itemForm = fs.readFileSync(path.join(repoRoot, 'src/components/ItemForm.tsx'), 'utf8');
    const details = fs.readFileSync(
        path.join(repoRoot, 'src/components/wizard/DetailsStep.tsx'),
        'utf8',
    );
    const uploads = fs.readFileSync(
        path.join(
            repoRoot,
            'free-library/includes/rest-api/class-free-library-rest-uploads-controller.php',
        ),
        'utf8',
    );
    const media = fs.readFileSync(
        path.join(repoRoot, 'free-library/includes/services/class-free-library-media-service.php'),
        'utf8',
    );
    const extractor = fs.readFileSync(
        path.join(repoRoot, 'free-library/includes/services/class-free-library-epub-extractor.php'),
        'utf8',
    );
    const bootstrap = fs.readFileSync(path.join(repoRoot, 'free-library/free-library.php'), 'utf8');
    const epubImport = fs.readFileSync(
        path.join(repoRoot, 'src/components/form/useEpubImport.ts'),
        'utf8',
    );
    const removeImport = epubImport.slice(epubImport.indexOf('const removeImportedEpub'));

    assert.match(details, /accept="\.epub,application\/epub\+zip"/);
    assert.match(details, /Upload EPUB and extract details/);
    assert.match(itemForm, /useEpubImport\(/);
    assert.match(epubImport, /previousData\.title \|\| metadata\.title \|\| ''/);
    // Author resolution and stale-import ownership have behavioral coverage in ItemFormEpubImport.test.tsx.
    assert.match(epubImport, /format\.id === result\.file_id/);
    assert.match(epubImport, /epubImportGenerationRef/);
    assert.match(epubImport, /importedEpubCoverPathRef/);
    assert.match(removeImport, /uploads\/staged-file\/\$\{fileId\}/);
    assert.match(
        removeImport,
        /currentPath === importedCoverPath\s*\? undefined\s*: currentThumbnail/,
    );
    assert.doesNotMatch(removeImport, /handleVersionsChange/);
    // Native extraction DTOs, cover intent and stage continuity have behavioral upload fixtures.
    assert.match(bootstrap, /class-free-library-epub-extractor\.php/);
    assert.match(uploads, /Free_Library_EPUB_Extractor::extract\( \$file_path \)/);
    assert.match(uploads, /'extracted_metadata'\s*=>\s*\$extracted_metadata/);
    assert.match(uploads, /staged-file\/\(\?P<id>/);
    assert.match(uploads, /cancel_staged_upload/);
    assert.match(media, /Free_Library_EPUB_Extractor::extract\( \$temp_file_path \)/);
    assert.match(media, /'extracted_metadata'\s*=>\s*\$extracted_metadata/);
    assert.match(
        media,
        /delete_versions\s*\(\s*(?:\[\s*\$version_id\s*\]|array\s*\(\s*\$version_id\s*\))\s*,\s*0\s*,\s*true\s*\)/,
    );
    assert.match(extractor, /DEFAULT_MAX_COVER_PIXELS = 12000000/);
    assert.match(extractor, /imagecreatefromstring/);
});

test('PHP code does without set_time_limit where a host has switched it off', () => {
    // Since PHP 8 a function that is switched off does not exist, and calling it throws in spite of the `@`.
    const root = path.join(repoRoot, 'free-library');
    const files = fs
        .readdirSync(root, { recursive: true })
        .map(String)
        .filter((name) => name.endsWith('.php') && !/(^|[\\/])(vendor|build)[\\/]/.test(name));
    const calls = files.flatMap((name) => {
        const lines = fs.readFileSync(path.join(root, name), 'utf8').split('\n');
        return lines
            .map((line, index) => ({ line, before: lines.slice(Math.max(0, index - 2), index) }))
            .filter(({ line }) => /^\s*@?set_time_limit\(/.test(line))
            .map(({ before }) => ({
                name,
                guarded: before.some((each) =>
                    each.includes("function_exists( 'set_time_limit' )"),
                ),
            }));
    });
    assert.ok(calls.length > 5);
    assert.deepEqual(
        calls.filter(({ guarded }) => !guarded),
        [],
    );
});
