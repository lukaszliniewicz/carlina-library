import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import url from 'node:url';
import ts from 'typescript';

const root = path.resolve(path.dirname(url.fileURLToPath(import.meta.url)), '..');
const read = (relativePath) => fs.readFileSync(path.join(root, relativePath), 'utf8');

const nativeDialogCalls = (sourcePath, source) => {
    const parsed = ts.createSourceFile(sourcePath, source, ts.ScriptTarget.Latest, true);
    const calls = [];
    const visit = (node) => {
        if (ts.isCallExpression(node)) {
            let callee = node.expression;
            while (ts.isParenthesizedExpression(callee)) callee = callee.expression;
            const directAlert = ts.isIdentifier(callee) && callee.text === 'alert';
            const member = ts.isPropertyAccessExpression(callee)
                ? callee.name.text
                : ts.isElementAccessExpression(callee) &&
                    callee.argumentExpression &&
                    ts.isStringLiteralLike(callee.argumentExpression)
                  ? callee.argumentExpression.text
                  : null;
            const nativeMember =
                member !== null &&
                ['alert', 'confirm', 'prompt'].includes(member) &&
                ts.isIdentifier(callee.expression) &&
                ['window', 'globalThis'].includes(callee.expression.text);
            if (directAlert || nativeMember) {
                const { line } = parsed.getLineAndCharacterOfPosition(node.getStart(parsed));
                calls.push({ line: line + 1, method: directAlert ? 'alert' : member });
            }
        }
        ts.forEachChild(node, visit);
    };
    visit(parsed);
    return calls;
};

test('native dialog inspection distinguishes calls from content and notification callbacks', () => {
    const content = `
        // alert('comment'); window.confirm('comment');
        const unsafeUrl = 'javascript:alert(1)';
        const prose = "window.prompt('text')";
        const view = <span title="alert(1)">window.confirm('text')</span>;
        notifications.confirm({ message: 'Continue?' });
        confirm({ message: 'Continue?' });
        prompt({ message: 'Name?' });
    `;
    assert.deepEqual(nativeDialogCalls('content.tsx', content), []);
    for (const expression of [
        "alert('text')",
        "window.alert('text')",
        "window.confirm('text')",
        "window.prompt('text')",
        "window['alert']('text')",
        "globalThis.prompt('text')",
        "(window.confirm)('text')",
        "window?.alert?.('text')",
        '<button onClick={() => alert("text")} />',
        '`interpolated ${window.alert("text")}`',
    ]) {
        assert.equal(nativeDialogCalls('call.tsx', expression).length, 1, expression);
    }
});

test('notifications provider is mounted inside SettingsProvider for every shadow-root route', () => {
    const source = read('src/index.tsx');
    assert.match(
        source,
        /import\s*\{\s*NotificationsProvider\s*\}\s*from ['"]\.\/contexts\/NotificationsContext['"]/,
    );
    assert.match(
        source,
        /<SettingsProvider[\s\S]*?<NotificationsProvider>[\s\S]*?\{routeComponent\}[\s\S]*?<\/NotificationsProvider>[\s\S]*?<\/SettingsProvider>/,
    );
});

test('notifications contract exposes fail-closed methods and the requested dialog APIs', () => {
    const source = read('src/contexts/NotificationsContext.tsx');
    assert.match(source, /export const NotificationsProvider/);
    assert.match(source, /export const useNotifications/);
    assert.match(
        source,
        /notify:\s*\(message:\s*string,\s*options\?:\s*NotificationOptions \| NotificationKind\)/,
    );
    assert.match(source, /confirm:\s*\(options:\s*ConfirmOptions\).*Promise<boolean>/s);
    assert.match(source, /prompt:\s*\(options:\s*PromptOptions\).*Promise<string \| null>/s);
    assert.match(source, /confirm:\s*\(\)\s*=>\s*Promise\.resolve\(false\)/);
    assert.match(source, /prompt:\s*\(\)\s*=>\s*Promise\.resolve\(null\)/);
});

test('notification portal carries isolated shadow styles', () => {
    const source = read('src/contexts/NotificationsContext.tsx');
    // Body/fullscreen placement and inert restoration are behavioral unit and browser checks.
    assert.match(source, /host\.attachShadow\(\{\s*mode:\s*['"]open['"]\s*\}\)/);
    assert.match(source, /free-library-react-css/);
    assert.match(source, /host\.style\.zIndex\s*=\s*['"]1000000['"]/);
    assert.doesNotMatch(source, /body\.style\.overflow/);
});

test('toasts have stable separate polite and assertive live regions and optional timer cleanup', () => {
    const source = read('src/contexts/NotificationsContext.tsx');
    assert.match(source, /aria-live="polite"[\s\S]*?role="status"/);
    assert.match(source, /aria-live="assertive"[\s\S]*?role="alert"/);
    assert.match(source, /politeAnnouncement &&\s*\(?\s*<span key=\{politeAnnouncement\.id\}>/);
    assert.match(
        source,
        /assertiveAnnouncement &&\s*\(?\s*<span key=\{assertiveAnnouncement\.id\}>/,
    );
    assert.doesNotMatch(source, /toasts\.filter\([\s\S]*?\.at\(-1\)/);
    assert.match(source, /aria-label=\{__\(['"]Dismiss notification/);
    assert.match(source, /role="region"/);
    assert.match(source, /durationMs !== undefined/);
    assert.match(source, /clearTimeout\(timer\)/);
    assert.match(source, /timers\.forEach/);
});

test('dialogs enforce accessible naming, modal semantics, focus behavior, and safe concurrency', () => {
    const source = read('src/contexts/NotificationsContext.tsx');
    assert.match(source, /aria-modal="true"/);
    assert.match(
        source,
        /role=\{\s*dialog\.kind === ['"]confirm['"] && dialog\.destructive\s*\? ['"]alertdialog['"]\s*:\s*['"]dialog['"]\s*\}/,
    );
    assert.match(source, /aria-labelledby=\{`\$\{dialog\.id\}-title`\}/);
    assert.match(
        source,
        /aria-describedby=\{dialog\.message \? `\$\{dialog\.id\}-message` : undefined\}/,
    );
    assert.match(source, /let activeDialogOwner: symbol \| null = null/);
    assert.match(
        source,
        /dialogRef\.current \|\| activeDialogOwner !== null[\s\S]*?Promise\.resolve\(false\)/,
    );
    assert.match(
        source,
        /dialogRef\.current \|\| activeDialogOwner !== null[\s\S]*?Promise\.resolve\(null\)/,
    );
    assert.match(source, /dialogInputRef\.current\?\.select\(\)/);
    assert.match(source, /dialog\.destructive/);
    assert.match(source, /event\.key === ['"]Escape['"]/);
    assert.match(source, /event\.key === ['"]Enter['"][\s\S]*?finishDialog\(current\.value\)/);
    assert.match(source, /event\.key !== ['"]Tab['"]/);
    assert.match(source, /getDeepestActiveElement/);
    assert.match(source, /setAttribute\(['"]inert['"]/);
    assert.match(source, /removeAttribute\(['"]inert['"]/);
    assert.match(source, /pending\.resolve\(false\)/);
    assert.match(source, /pending\.resolve\(null\)/);
});

test('application source no longer invokes native browser dialogs', () => {
    const sourceRoot = path.join(root, 'src');
    const pending = [sourceRoot];
    const sources = [];
    while (pending.length > 0) {
        const directory = pending.pop();
        for (const entry of fs.readdirSync(directory, { withFileTypes: true })) {
            const entryPath = path.join(directory, entry.name);
            if (entry.isDirectory()) pending.push(entryPath);
            else if (/\.[jt]sx?$/.test(entry.name)) sources.push(entryPath);
        }
    }

    for (const sourcePath of sources) {
        const source = fs.readFileSync(sourcePath, 'utf8');
        assert.deepEqual(nativeDialogCalls(sourcePath, source), [], sourcePath);
    }
});
