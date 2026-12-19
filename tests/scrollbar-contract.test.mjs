import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const walk = (dir) =>
    fs.readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
        const file = path.join(dir, entry.name);
        if (entry.isDirectory())
            return ['node_modules', 'build', 'dist', 'vendor'].includes(entry.name)
                ? []
                : walk(file);
        return /\.(s?css|jsx?|tsx?|svelte)$/.test(entry.name) && !/\.test\./.test(entry.name)
            ? [file]
            : [];
    });

// Chrome ignores the -webkit- scrollbar parts and draws a thin bar with arrow buttons once
// scrollbar-width or scrollbar-color is set (scrollbar-color is inherited), so those belong
// inside @supports not selector(::-webkit-scrollbar), for Firefox, and the -webkit- parts
// style the bar everywhere else. Returns each declaration or utility class that breaks this.
function chromeScrollbarTraps(text, file) {
    const found = [];
    if (/\.(jsx?|tsx?|svelte|html|php)$/.test(file)) {
        for (const m of text.matchAll(/\[scrollbar-(width|color):([^\]]+)\]/g)) {
            found.push(`${file}: utility class [scrollbar-${m[1]}:${m[2]}]`);
        }
        const styles = [...text.matchAll(/<style[^>]*>([\s\S]*?)<\/style>/g)].map((m) => m[1]);
        if (!file.endsWith('.svelte') && !file.endsWith('.html')) return found;
        text = styles.join('\n}\n');
    }
    const src = text
        .replace(/\/\*[\s\S]*?\*\//g, (m) => m.replace(/[^\n]/g, ' '))
        .replace(/(^|[^:])\/\/[^\n]*/g, (m, p) => p + ' '.repeat(m.length - p.length));
    const stack = [];
    let start = 0;
    const check = (chunk) => {
        const m = chunk.match(/(?:^|[\s;{])scrollbar-(width|color)\s*:\s*([^;}]+)/);
        if (!m) return;
        const value = m[2].trim().toLowerCase();
        if (m[1] === 'width' ? ['none', 'auto'].includes(value) : value === 'auto') return;
        if (stack.some((h) => /@supports\s+not\s+selector\(\s*::-webkit-scrollbar\s*\)/.test(h)))
            return;
        found.push(`${file}: scrollbar-${m[1]}: ${value} in ${stack.at(-1) ?? '(top level)'}`);
    };
    for (let i = 0; i < src.length; i++) {
        const c = src[i];
        if (c === '{') {
            stack.push(src.slice(start, i).trim());
            start = i + 1;
        } else if (c === '}') {
            check(src.slice(start, i));
            stack.pop();
            start = i + 1;
        } else if (c === ';') {
            check(src.slice(start, i + 1));
            start = i + 1;
        }
    }
    return found;
}

test('Scrollbars: standard properties only for Firefox, so Chrome keeps the -webkit- styling', () => {
    const found = ['src'].flatMap((dir) =>
        walk(path.join(root, dir)).flatMap((file) =>
            chromeScrollbarTraps(fs.readFileSync(file, 'utf8'), path.relative(root, file)),
        ),
    );
    assert.deepEqual(found, []);
});
