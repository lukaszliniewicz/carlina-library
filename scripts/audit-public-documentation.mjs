import { execFileSync } from 'node:child_process';
import { readFile, stat } from 'node:fs/promises';
import { dirname, isAbsolute, posix, relative, resolve, sep } from 'node:path';
import process from 'node:process';
import { fileURLToPath, pathToFileURL } from 'node:url';

const projectRoot = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const manifestRelativePath = 'docs/inventory/public-source-boundary.v1.json';
// The exporter writes this marker into a projected public tree; its presence
// there means private-classified paths are absent by design.
const publicTreeMarkerPath = 'PUBLIC-TREE-MANIFEST.json';
const supportedClassifications = new Set([
    'public',
    'public_runtime_document',
    'public_template',
    'private_operator',
    'private_historical',
    'mixed_requires_projection',
]);
const publicClassifications = new Set(['public', 'public_runtime_document', 'public_template']);
const privateClassifications = new Set([
    'private_operator',
    'private_historical',
    'mixed_requires_projection',
]);
const policyId = 'DOCS-004';
const referenceHosts = new Set([
    'react.dev',
    'developer.wordpress.org',
    'developers.google.com',
    'dev.mysql.com',
    'mariadb.com',
    'docs.aws.amazon.com',
    'docs.docker.com',
    'docs.github.com',
    'docs.nextcloud.com',
    'github.com',
    'hub.docker.com',
    'iarf.net',
    'make.wordpress.org',
    'man7.org',
    'nodejs.org',
    'npmjs.com',
    'opencode.ai',
    'opensource.adobe.com',
    'php.net',
    'pkware.cachefly.net',
    'playground.wordpress.net',
    'pubs.opengroup.org',
    'raw.githubusercontent.com',
    'researchobject.org',
    'rfc-editor.org',
    'schema.org',
    'spdx.dev',
    'specs.opds.io',
    'w3.org',
    'wordpress.org',
    'www.ifla.org',
    'www.loc.gov',
    'www.php.net',
    'www.rfc-editor.org',
    'www.w3.org',
    'w3c.github.io',
    'wordpress-playground-cors-proxy.net',
    'youtube.com',
    'googleapis.com',
]);

export class PublicDocumentationAuditError extends Error {
    constructor(message, details = {}) {
        super(message);
        this.name = 'PublicDocumentationAuditError';
        Object.assign(this, details);
    }
}

const normalizePath = (value) => String(value).replaceAll('\\', '/').replace(/^\.\//, '');

const fail = (path, reason, details = {}) => {
    const relativePath = normalizePath(path);
    throw new PublicDocumentationAuditError(
        `${details.policyId ?? policyId} ${relativePath}: ${reason}`,
        { path: relativePath, policyId: details.policyId ?? policyId, ...details },
    );
};

const isSurfacePath = (path, extensions = ['.md', '.ps1', '.example']) => {
    const normalized = normalizePath(path).toLowerCase();
    return extensions.some((extension) => normalized.endsWith(extension));
};

const matchingRules = (manifest, path) =>
    manifest.rules.filter((rule) =>
        rule.match_type === 'exact' ? path === rule.match : path.startsWith(rule.match),
    );

export const classifyTrackedPath = (manifest, path) => {
    const normalized = normalizePath(path);
    const matches = matchingRules(manifest, normalized);
    if (matches.length !== 1) {
        return null;
    }
    return {
        ...matches[0],
        path: normalized,
    };
};

const rulesOverlap = (left, right) => {
    if (left.match_type === 'exact' && right.match_type === 'exact') {
        return left.match === right.match;
    }
    if (left.match_type === 'prefix' && right.match_type === 'prefix') {
        return left.match.startsWith(right.match) || right.match.startsWith(left.match);
    }
    const exact = left.match_type === 'exact' ? left : right;
    const prefix = left.match_type === 'prefix' ? left : right;
    return exact.match.startsWith(prefix.match);
};

const assertManifestShape = (manifest) => {
    if (!manifest || manifest.schema_version !== 1) {
        throw new PublicDocumentationAuditError(
            `${policyId} ${manifestRelativePath}: unsupported schema version`,
        );
    }
    if (
        JSON.stringify(Object.keys(manifest).sort()) !==
        JSON.stringify(
            [
                'policy_ids',
                'replacements',
                'rules',
                'runtime_documents',
                'schema_version',
                'surface_extensions',
            ].sort(),
        )
    ) {
        throw new PublicDocumentationAuditError(
            `${policyId} ${manifestRelativePath}: unexpected inventory fields`,
        );
    }
    if (
        !Array.isArray(manifest.surface_extensions) ||
        !Array.isArray(manifest.rules) ||
        !Array.isArray(manifest.replacements) ||
        !Array.isArray(manifest.runtime_documents)
    ) {
        throw new PublicDocumentationAuditError(
            `${policyId} ${manifestRelativePath}: malformed classification inventory`,
        );
    }
    if (
        JSON.stringify(manifest.surface_extensions) !== JSON.stringify(['.md', '.ps1', '.example'])
    ) {
        throw new PublicDocumentationAuditError(
            `${policyId} ${manifestRelativePath}: unexpected surface extension contract`,
        );
    }
    if (
        manifest.rules.length === 0 ||
        manifest.replacements.length === 0 ||
        manifest.runtime_documents.length === 0
    ) {
        throw new PublicDocumentationAuditError(
            `${policyId} ${manifestRelativePath}: classification inventory cannot be empty`,
        );
    }
    const ruleIds = new Set();
    const usedClassifications = new Set();
    for (const rule of manifest.rules) {
        if (
            !rule ||
            JSON.stringify(Object.keys(rule).sort()) !==
                JSON.stringify(['classification', 'id', 'match', 'match_type']) ||
            typeof rule.id !== 'string' ||
            typeof rule.match !== 'string' ||
            !['exact', 'prefix'].includes(rule.match_type) ||
            !supportedClassifications.has(rule.classification) ||
            !/^[a-z0-9-]+$/.test(rule.id) ||
            !rule.match ||
            rule.match.startsWith('/') ||
            rule.match.includes('\\') ||
            normalizePath(rule.match) !== rule.match ||
            rule.match.split('/').some((segment) => segment === '.' || segment === '..') ||
            (rule.match_type === 'prefix' && !rule.match.endsWith('/')) ||
            (rule.match_type === 'exact' && !isSurfacePath(rule.match, manifest.surface_extensions))
        ) {
            throw new PublicDocumentationAuditError(
                `${policyId} ${manifestRelativePath}: malformed classification rule`,
            );
        }
        if (ruleIds.has(rule.id)) {
            throw new PublicDocumentationAuditError(
                `${policyId} ${manifestRelativePath}: duplicate classification rule`,
            );
        }
        ruleIds.add(rule.id);
        usedClassifications.add(rule.classification);
    }
    if (
        usedClassifications.size !== supportedClassifications.size ||
        [...supportedClassifications].some((value) => !usedClassifications.has(value))
    ) {
        throw new PublicDocumentationAuditError(
            `${policyId} ${manifestRelativePath}: every supported classification requires an owned surface`,
        );
    }
    for (let index = 0; index < manifest.rules.length; index += 1) {
        for (let other = index + 1; other < manifest.rules.length; other += 1) {
            if (rulesOverlap(manifest.rules[index], manifest.rules[other])) {
                throw new PublicDocumentationAuditError(
                    `${policyId} ${manifestRelativePath}: overlapping classification rules`,
                );
            }
        }
    }
    if (!manifest.policy_ids || typeof manifest.policy_ids !== 'object') {
        throw new PublicDocumentationAuditError(
            `${policyId} ${manifestRelativePath}: missing policy identifiers`,
        );
    }
    const expectedPolicyKeys = [
        'classification',
        'public_link',
        'public_scan',
        'replacement',
        'runtime_document',
    ];
    if (
        JSON.stringify(Object.keys(manifest.policy_ids).sort()) !==
        JSON.stringify(expectedPolicyKeys)
    ) {
        throw new PublicDocumentationAuditError(
            `${policyId} ${manifestRelativePath}: unexpected policy identifier contract`,
        );
    }
    for (const value of Object.values(manifest.policy_ids)) {
        if (value !== policyId) {
            throw new PublicDocumentationAuditError(
                `${policyId} ${manifestRelativePath}: unexpected policy identifier`,
            );
        }
    }
};

const assertInventoryValuesAreNonOperational = (manifest) => {
    const serialized = JSON.stringify(manifest);
    if (
        /https?:\/\//i.test(serialized) ||
        /(?:^|["\\])\/(?:home|srv|var|mnt|tank|opt|etc|root|tmp)\//i.test(serialized) ||
        /[A-Za-z]:\\\\/i.test(serialized) ||
        /\b(?:ssh|scp)\b/i.test(serialized) ||
        /\b(?:password|secret|token|credential|backup)\b/i.test(serialized)
    ) {
        throw new PublicDocumentationAuditError(
            `${policyId} ${manifestRelativePath}: inventory contains operational or secret material`,
        );
    }
};

const assertReplacement = (replacement) => {
    if (
        !replacement ||
        JSON.stringify(Object.keys(replacement).sort()) !==
            JSON.stringify(['policy_id', 'source', 'target']) ||
        typeof replacement.source !== 'string' ||
        typeof replacement.target !== 'string' ||
        replacement.policy_id !== policyId ||
        replacement.source === replacement.target ||
        replacement.source.startsWith('/') ||
        replacement.target.startsWith('/') ||
        replacement.source.includes('\\') ||
        replacement.target.includes('\\')
    ) {
        throw new PublicDocumentationAuditError(
            `${policyId} ${manifestRelativePath}: malformed replacement relationship`,
        );
    }
};

export const validateManifest = (manifest, trackedPaths, { publicTree = false } = {}) => {
    assertManifestShape(manifest);
    assertInventoryValuesAreNonOperational(manifest);
    const normalizedTrackedPaths = new Set(trackedPaths.map(normalizePath));
    const relevantTrackedPaths = [...normalizedTrackedPaths].filter((path) =>
        isSurfacePath(path, manifest.surface_extensions),
    );
    // A projected public tree deliberately omits private-classified paths, so
    // only there may an absent private surface be accepted. Public surfaces
    // must stay present in every tree.
    const mayBeAbsent = (classification) =>
        publicTree && privateClassifications.has(classification);
    for (const rule of manifest.rules.filter((item) => item.match_type === 'exact')) {
        if (!normalizedTrackedPaths.has(rule.match) && !mayBeAbsent(rule.classification)) {
            fail(rule.match, 'classification claims a path that is not tracked');
        }
    }
    for (const rule of manifest.rules.filter((item) => item.match_type === 'prefix')) {
        if (
            !relevantTrackedPaths.some((path) => path.startsWith(rule.match)) &&
            !mayBeAbsent(rule.classification)
        ) {
            fail(rule.match, 'classification prefix owns no tracked documentation surface');
        }
    }
    for (const path of relevantTrackedPaths) {
        const matches = matchingRules(manifest, path);
        if (matches.length === 0) {
            fail(path, 'tracked documentation surface is unclassified');
        }
        if (matches.length > 1) {
            fail(path, 'tracked documentation surface has overlapping classifications');
        }
    }
    const replacementSources = new Set();
    const replacementTargets = new Set();
    for (const replacement of manifest.replacements) {
        assertReplacement(replacement);
        if (
            replacementSources.has(replacement.source) ||
            replacementTargets.has(replacement.target)
        ) {
            throw new PublicDocumentationAuditError(
                `${policyId} ${manifestRelativePath}: duplicate replacement relationship`,
            );
        }
        replacementSources.add(replacement.source);
        replacementTargets.add(replacement.target);
        const source = classifyTrackedPath(manifest, replacement.source);
        const target = classifyTrackedPath(manifest, replacement.target);
        if (
            !normalizedTrackedPaths.has(replacement.source) &&
            !(source && mayBeAbsent(source.classification))
        ) {
            fail(replacement.source, 'replacement source is not tracked');
        }
        if (!normalizedTrackedPaths.has(replacement.target)) {
            fail(replacement.target, 'replacement target is not tracked');
        }
        if (!source || !privateClassifications.has(source.classification)) {
            fail(replacement.source, 'replacement source is not private or mixed');
        }
        if (!target || !['public', 'public_template'].includes(target.classification)) {
            fail(replacement.target, 'replacement target is not public');
        }
    }
    const runtimeSources = new Set();
    const runtimePaths = new Set();
    for (const document of manifest.runtime_documents) {
        if (
            !document ||
            JSON.stringify(Object.keys(document).sort()) !==
                JSON.stringify(['plugin_path', 'policy_id', 'source']) ||
            typeof document.source !== 'string' ||
            typeof document.plugin_path !== 'string' ||
            document.policy_id !== policyId ||
            document.plugin_path.startsWith('/') ||
            document.plugin_path.includes('..') ||
            document.plugin_path.includes('\\')
        ) {
            throw new PublicDocumentationAuditError(
                `${policyId} ${manifestRelativePath}: malformed runtime-document relationship`,
            );
        }
        if (runtimeSources.has(document.source) || runtimePaths.has(document.plugin_path)) {
            throw new PublicDocumentationAuditError(
                `${policyId} ${manifestRelativePath}: duplicate runtime-document relationship`,
            );
        }
        runtimeSources.add(document.source);
        runtimePaths.add(document.plugin_path);
        if (!normalizedTrackedPaths.has(document.source)) {
            fail(document.source, 'runtime document source is not tracked');
        }
        const classification = classifyTrackedPath(manifest, document.source);
        if (!classification || classification.classification !== 'public_runtime_document') {
            fail(document.source, 'runtime document is not classified as public runtime material');
        }
    }
    return {
        relevantTrackedPaths,
        classifications: new Map(
            relevantTrackedPaths.map((path) => [path, classifyTrackedPath(manifest, path)]),
        ),
    };
};

const isReservedOrPlaceholderHost = (host) =>
    host === 'localhost' ||
    host === '127.0.0.1' ||
    host === '0.0.0.0' ||
    host === '::1' ||
    host.endsWith('.example') ||
    host.endsWith('.invalid') ||
    host.endsWith('.test') ||
    host.endsWith('.localhost') ||
    ['example.com', 'example.org', 'example.net'].some(
        (reserved) => host === reserved || host.endsWith(`.${reserved}`),
    );

const isReferenceHost = (host) =>
    referenceHosts.has(host) || [...referenceHosts].some((parent) => host.endsWith(`.${parent}`));

const isPlaceholderToken = (token) =>
    /[<$>{}\[\]]/.test(token) ||
    /^(?:example|example[-_ ]?(?:host|user|site)|your|my|library|site|host|hostname|username|user|site-user|package|packagepath|artifact|path|file|value|none|unknown|yyyy|yyyymmdd|\.\.\.)$/i.test(
        token.replaceAll(/["'`(),.;]+$/g, ''),
    ) ||
    token.startsWith('$');

const scanUrls = (text, path) => {
    const urlPattern = /https?:\/\/[^\s<>"'`\])}]+/gi;
    for (const rawUrl of text.match(urlPattern) ?? []) {
        const candidate = rawUrl.replace(/[.,;:!?]+$/g, '');
        if (candidate.includes('<')) {
            continue;
        }
        let parsed;
        try {
            parsed = new URL(candidate);
        } catch {
            continue;
        }
        const host = parsed.hostname.toLowerCase();
        if (isReservedOrPlaceholderHost(host) || isReferenceHost(host)) {
            continue;
        }
        fail(path, 'non-placeholder deployment endpoint URL', {
            policyId: 'DOCS-004-URL',
        });
    }
};

const scanPaths = (text, path) => {
    // A path is anything that does not continue a word or a relative segment:
    // this also sees `HOME=/home/x`, `path:/srv/x` and `file:///home/x`, while
    // leaving the path part of an ordinary URL (`https://host/home/page`) alone.
    if (/(?<![\w.-])(?:[A-Za-z]:[\\/]|\\\\)[^\s`"')]+/i.test(text)) {
        fail(path, 'Windows host or backup path', { policyId: 'DOCS-004-WINPATH' });
    }
    // The macOS home root is capitalised and checked case-sensitively so that a
    // REST route such as /users/me/bookmarks is not mistaken for a workstation path.
    if (
        /(?<![\w.-])\/(?:home|srv|var(?:\/www|\/lib)?|mnt|tank|opt|etc|root|tmp)\/[^\s`"')]+/i.test(
            text,
        ) ||
        /(?<![\w.-])\/Users\/[^\s`"')]+/.test(text)
    ) {
        fail(path, 'host or deployment path', { policyId: 'DOCS-004-PATH' });
    }
};

const scanCommandsAndArtifacts = (text, path) => {
    const sshCommandPatterns = [
        /\b(?:run|use|execute|invoke|connect\s+(?:with|via)|copy\s+(?:with|via))\s+`?(?:ssh|scp)\s+([^\s'"`]+)/gi,
        /^\s*(?:(?:[-*]|\d+[.)])\s+|[$>#]\s*)?`?(?:ssh|scp)\s+([^\s'"`]+)/gim,
        /`\s*(?:ssh|scp)\s+([^\s'"`]+)/gi,
    ];
    for (const commandPattern of sshCommandPatterns) {
        for (const match of text.matchAll(commandPattern)) {
            if (!isPlaceholderToken(match[1])) {
                fail(path, 'concrete SSH or SCP command example', {
                    policyId: 'DOCS-004-SSH',
                });
            }
        }
    }
    const artifactPattern =
        /(?:^|[\s`"'(])[^\s`"'()]+(?:backup|artifact|release-evidence)[^\s`"'()]*\.(?:sql(?:\.gz)?|dump|zip|tgz|tar\.gz)(?=$|[\s`"')])/gi;
    for (const match of text.matchAll(artifactPattern)) {
        if (
            !isPlaceholderToken(match[0]) &&
            !/(?:yyyy|<|\.\.\.|placeholder|example)/i.test(match[0])
        ) {
            fail(path, 'concrete backup or release artifact path', { policyId: 'DOCS-004-BACKUP' });
        }
    }
};

const scanIarfMcpFraming = (text, path) => {
    if (
        /\bIARF_MCP_AUTH\b/i.test(text) ||
        /\b(?:mcp[_-](?:servers?|client)|mcpServers)\b[^\n]*(?:iarf|free-library)/i.test(text) ||
        /["'\[]iarf[-_]library["'\].:]/i.test(text) ||
        /\biarf[-_ ]mcp\b/i.test(text) ||
        /\b(?:IARF[- ]branded|current IARF deployment|IARF client configuration)\b/i.test(text) ||
        /^\s*#{1,6}[^\n]*\bIARF\b[^\n]*\bMCP\b/im.test(text) ||
        /\bhttps?:\/\/[^\s/]*\.iarf\.net(?:[/:]|$)/i.test(text)
    ) {
        fail(path, 'IARF-specific MCP setup or live deployment framing', {
            policyId: 'DOCS-004-MCP',
        });
    }
};

export const scanPublicText = (text, { path = '<fixture>' } = {}) => {
    if (typeof text !== 'string') {
        fail(path, 'documentation content is not text');
    }
    scanUrls(text, path);
    scanPaths(text, path);
    scanCommandsAndArtifacts(text, path);
    if (normalizePath(path) === 'free-library/MCP.md') {
        scanIarfMcpFraming(text, path);
    }
    return true;
};

const markdownLinkTargets = (text) =>
    [
        ...text.matchAll(/!?\[[^\]]*\]\(\s*<?([^\s)>]+)>?(?:\s+["'][^)]*)?\)/g),
        ...text.matchAll(/^\s*\[[^\]]+\]:\s*<?([^\s>]+)>?/gm),
        ...text.matchAll(/\bhref\s*=\s*["']([^"']+)["']/gi),
    ].map((match) => match[1]);

const resolveDocumentationLink = (sourcePath, rawTarget) => {
    let target = rawTarget.trim().replace(/^<|>$/g, '');
    if (
        !target ||
        target.startsWith('#') ||
        target.startsWith('/') ||
        target.startsWith('//') ||
        /^[a-z][a-z0-9+.-]*:/i.test(target)
    ) {
        return null;
    }
    target = target.split(/[?#]/, 1)[0];
    try {
        target = decodeURIComponent(target);
    } catch {
        fail(sourcePath, 'malformed encoded documentation link', {
            policyId: 'DOCS-004-LINK',
        });
    }
    const resolvedTarget = posix.normalize(
        posix.join(posix.dirname(normalizePath(sourcePath)), target),
    );
    if (
        resolvedTarget === '..' ||
        resolvedTarget.startsWith('../') ||
        posix.isAbsolute(resolvedTarget)
    ) {
        fail(sourcePath, 'documentation link escapes the public source projection', {
            policyId: 'DOCS-004-LINK',
        });
    }
    return resolvedTarget;
};

export const validatePublicLinks = (text, { path, manifest }) => {
    for (const rawTarget of markdownLinkTargets(text)) {
        const target = resolveDocumentationLink(path, rawTarget);
        if (target === null) {
            continue;
        }
        const classification = classifyTrackedPath(manifest, target);
        if (classification && privateClassifications.has(classification.classification)) {
            fail(path, 'public document links outside the public source projection', {
                policyId: 'DOCS-004-LINK',
            });
        }
        if (!classification && isSurfacePath(target, manifest.surface_extensions)) {
            fail(path, 'public document links to an unclassified documentation surface', {
                policyId: 'DOCS-004-LINK',
            });
        }
    }
    return true;
};

const readTrackedPaths = (root) =>
    execFileSync('git', ['ls-files', '-z'], {
        cwd: root,
        encoding: 'utf8',
    })
        .split('\0')
        .filter(Boolean)
        .map(normalizePath);

const readJson = async (path) => JSON.parse(await readFile(path, 'utf8'));

const assertContainedPath = (root, candidate, displayPath) => {
    const resolvedRoot = resolve(root);
    const resolvedCandidate = resolve(candidate);
    const relativeCandidate = relative(resolvedRoot, resolvedCandidate);
    if (
        relativeCandidate === '..' ||
        relativeCandidate.startsWith(`..${sep}`) ||
        isAbsolute(relativeCandidate)
    ) {
        fail(displayPath, 'path escapes the selected root');
    }
    return resolvedCandidate;
};

export const auditProject = async ({
    root = projectRoot,
    pluginRoot = null,
    trackedPaths = null,
} = {}) => {
    const manifest = await readJson(resolve(root, manifestRelativePath));
    const paths = trackedPaths ?? readTrackedPaths(root);
    const inventory = validateManifest(manifest, paths, {
        publicTree: paths.some((path) => normalizePath(path) === publicTreeMarkerPath),
    });
    for (const path of inventory.relevantTrackedPaths) {
        const classification = inventory.classifications.get(path);
        if (!publicClassifications.has(classification.classification)) {
            continue;
        }
        let content;
        try {
            content = await readFile(resolve(root, path), 'utf8');
        } catch (error) {
            if (error?.code === 'ENOENT') {
                fail(path, 'classified documentation surface is missing from the working tree');
            }
            throw error;
        }
        scanPublicText(content, { path });
        validatePublicLinks(content, { path, manifest });
    }
    if (pluginRoot) {
        const resolvedPluginRoot = resolve(root, pluginRoot);
        try {
            const pluginStats = await stat(resolvedPluginRoot);
            if (!pluginStats.isDirectory()) {
                fail('plugin-root', 'plugin root is not a directory');
            }
        } catch (error) {
            if (error instanceof PublicDocumentationAuditError) {
                throw error;
            }
            fail('plugin-root', 'plugin root does not exist');
        }
        for (const document of manifest.runtime_documents) {
            const runtimePath = assertContainedPath(
                resolvedPluginRoot,
                resolve(resolvedPluginRoot, document.plugin_path),
                document.source,
            );
            let runtimeStats;
            try {
                runtimeStats = await stat(runtimePath);
            } catch (error) {
                if (error?.code === 'ENOENT') {
                    fail(document.source, 'runtime document is missing from plugin root');
                }
                throw error;
            }
            if (!runtimeStats.isFile()) {
                fail(document.source, 'runtime document is not a regular file');
            }
            scanPublicText(await readFile(runtimePath, 'utf8'), { path: document.source });
        }
    }
    return {
        manifest,
        trackedSurfaceCount: inventory.relevantTrackedPaths.length,
        publicSurfaceCount: inventory.relevantTrackedPaths.filter((path) =>
            publicClassifications.has(inventory.classifications.get(path).classification),
        ).length,
    };
};

const parseArguments = (argv) => {
    const options = { pluginRoot: null };
    for (let index = 0; index < argv.length; index += 1) {
        if (argv[index] !== '--plugin-root') {
            throw new Error(
                'Usage: node scripts/audit-public-documentation.mjs [--plugin-root <path>]',
            );
        }
        if (options.pluginRoot !== null || !argv[index + 1]) {
            throw new Error(
                'Usage: node scripts/audit-public-documentation.mjs [--plugin-root <path>]',
            );
        }
        options.pluginRoot = argv[index + 1];
        index += 1;
    }
    return options;
};

export const main = async (argv = process.argv.slice(2)) => {
    const { pluginRoot } = parseArguments(argv);
    const result = await auditProject({ pluginRoot });
    console.log(
        `Public documentation boundary audit passed (${result.publicSurfaceCount} public surfaces; ${result.trackedSurfaceCount} classified documentation surfaces).`,
    );
};

if (process.argv[1] && import.meta.url === pathToFileURL(resolve(process.argv[1])).href) {
    main().catch((error) => {
        console.error(error instanceof Error ? error.message : 'Public documentation audit failed');
        process.exitCode = 1;
    });
}
