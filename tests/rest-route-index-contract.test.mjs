import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const root = new URL('../', import.meta.url);
const read = (path) => readFileSync(new URL(path, root), 'utf8');

const METHOD_ORDER = ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE'];
const METHOD_CONSTANTS = {
    READABLE: ['GET'],
    CREATABLE: ['POST'],
    EDITABLE: ['POST', 'PUT', 'PATCH'],
    DELETABLE: ['DELETE'],
};

/** Expand a registered method value, including the WordPress constants. */
const expandMethods = (value) => {
    const raw = String(value).replace('WP_REST_Server::', '');
    const methods = METHOD_CONSTANTS[raw] ?? raw.split(',').map((method) => method.trim());
    assert.ok(
        methods.length > 0 && methods.every((method) => METHOD_ORDER.includes(method)),
        `Unknown registered method: ${value}`,
    );
    return methods;
};

/** Sort and deduplicate methods in the documented order. */
const normalizeMethods = (methods) =>
    [...new Set(methods)].sort((a, b) => METHOD_ORDER.indexOf(a) - METHOD_ORDER.indexOf(b));

/** Turn a registered URL capture into the documented `{name}` form. */
const displayPath = (template) => {
    const shown = String(template).replace(/\(\?P<([A-Za-z_][A-Za-z0-9_]*)>[^)]*\)/g, '{$1}');
    assert.doesNotMatch(shown, /\(\?P</, `Unconverted URL capture in ${template}`);
    return shown;
};

/** Unescape the two escapes PHP single-quoted strings define. */
const unquote = (value) => value.replace(/\\([\\'])/g, '$1');

/**
 * Routes registered by the translation review provider. Its route table is
 * built in PHP from string literals and two local variables, so the test reads
 * the same table statically instead of keeping a second hand-written list.
 */
const translationReviewRoutes = () => {
    const source = read(
        'free-library/includes/services/class-free-library-translation-review-provider.php',
    );
    const start = source.indexOf('public static function route_table');
    assert.notEqual(start, -1, 'route_table() was not found in the review provider');
    const end = source.indexOf('\n\t}', start);
    assert.notEqual(end, -1, 'route_table() has no closing brace at method indentation');
    const body = source.slice(start, end);

    const variables = new Map();
    for (const match of body.matchAll(/\$([a-z]+)\s*=\s*'((?:[^'\\]|\\.)*)';/g)) {
        variables.set(match[1], unquote(match[2]));
    }

    const entry =
        /array\(\s*((?:'(?:[^'\\]|\\.)*'|\$[a-z]+)(?:\s*\.\s*(?:'(?:[^'\\]|\\.)*'|\$[a-z]+))*)\s*,\s*'([A-Z]+)'/g;
    const routes = [];
    for (const match of body.matchAll(entry)) {
        const suffix = match[1]
            .split(/\s*\.\s*/)
            .map((part) =>
                part.startsWith('$') ? variables.get(part.slice(1)) : unquote(part.slice(1, -1)),
            )
            .join('');
        assert.match(suffix, /^\//, 'A review route expression did not resolve to a path');
        routes.push([`/translation-review${suffix}`, match[2]]);
    }
    assert.ok(routes.length > 0, 'No translation review routes were read from route_table()');
    return routes;
};

/** Every route registered under free-library/v1, keyed by its displayed path. */
const registeredRoutes = () => {
    const inventory = JSON.parse(read('docs/inventory/runtime-state.v1.json'));
    const records = inventory.rest?.authorization_route_ownership?.records;
    assert.ok(Array.isArray(records), 'The REST route inventory records are missing');

    const routes = new Map();
    const add = (template, methods) => {
        const path = displayPath(template);
        if (!routes.has(path)) routes.set(path, []);
        routes.get(path).push(...expandMethods(methods));
    };

    for (const record of records) add(record.route_template, record.method);

    // The MCP server owns one route outside the controller inventory. The
    // inventory records its path; the methods are read from its registration.
    const mcpSource = read('free-library/includes/class-free-library-mcp-server.php');
    const mcpStart = mcpSource.indexOf("'/mcp'");
    assert.notEqual(mcpStart, -1, 'The MCP route was not found');
    const mcpBlock = mcpSource.slice(mcpStart, mcpSource.indexOf(');', mcpStart));
    const mcpMethods = [...mcpBlock.matchAll(/WP_REST_Server::([A-Z]+)/g)].flatMap((match) =>
        expandMethods(match[0]),
    );
    add(inventory.rest.mcp.route, mcpMethods);

    for (const [path, method] of translationReviewRoutes()) add(path, method);

    return new Map(
        [...routes]
            .map(([path, methods]) => [path, normalizeMethods(methods)])
            .sort(([a], [b]) => a.localeCompare(b)),
    );
};

/** The route index table in API_REFERENCE.md, keyed by path. */
const indexedRoutes = () => {
    const document = read('free-library/API_REFERENCE.md');
    const start = document.indexOf('## Route index');
    assert.notEqual(start, -1, 'API_REFERENCE.md has no "## Route index" section');
    const next = document.indexOf('\n## ', start + 1);
    const section = document.slice(start, next === -1 ? undefined : next);

    const routes = new Map();
    for (const line of section.split('\n')) {
        const match = line.match(/^\|\s*`([^`]+)`\s*\|\s*`([^`]+)`\s*\|\s*(.*?)\s*\|$/);
        if (!match) continue;
        const [, methods, path, access] = match;
        assert.ok(access, `The route index row for ${path} has no "who may call it" entry`);
        assert.ok(!routes.has(path), `The route index lists ${path} more than once`);
        routes.set(path, normalizeMethods(methods.split(',').map((method) => method.trim())));
    }
    assert.ok(routes.size > 0, 'The route index table is empty');
    return new Map([...routes].sort(([a], [b]) => a.localeCompare(b)));
};

test('the API reference route index matches every registered free-library/v1 route', () => {
    const registered = registeredRoutes();
    const indexed = indexedRoutes();

    const missing = [...registered.keys()].filter((path) => !indexed.has(path));
    const extra = [...indexed.keys()].filter((path) => !registered.has(path));
    const mismatched = [...registered]
        .filter(
            ([path, methods]) => indexed.has(path) && String(indexed.get(path)) !== String(methods),
        )
        .map(([path, methods]) => ({ path, registered: methods, indexed: indexed.get(path) }));

    assert.deepEqual(
        { missing, extra, mismatched },
        { missing: [], extra: [], mismatched: [] },
        'Update the "## Route index" table in free-library/API_REFERENCE.md',
    );
});
