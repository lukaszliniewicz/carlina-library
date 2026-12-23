import { createHash } from 'node:crypto';

const SENSITIVE_JSON_KEYS = new Set([
    'access_token',
    'api_key',
    'api_token',
    'authorization',
    'bearer_token',
    'client_secret',
    'consumer_secret',
    'password',
    'private_key',
    'refresh_token',
    'secret_access_key',
]);

const normalizeJsonKey = (key) =>
    String(key)
        .replace(/([a-z0-9])([A-Z])/g, '$1_$2')
        .replace(/[.\s-]+/g, '_')
        .toLowerCase();

export const redactedPathId = (kind, path) =>
    `${kind}#${createHash('sha256').update(String(path)).digest('hex').slice(0, 12)}`;

export const isForbiddenTrackedPath = (path) =>
    /(^|\/)(?:\.env(?:\.|$)|\.serena(?:\/|$)|wp-config\.php$)|\.(?:pem|p12|pfx|key|sql|sqlite|sqlite3)$/i.test(
        path,
    ) ||
    /(^|\/)[^/]*(?:credentials?|service[-_]?account|client[-_]?secret|oauth[-_]?client)[^/]*\.json$/i.test(
        path,
    );

export const hasSensitiveJsonKey = (value) => {
    if (Array.isArray(value)) {
        return value.some(hasSensitiveJsonKey);
    }
    if (!value || typeof value !== 'object') {
        return false;
    }
    return Object.entries(value).some(
        ([key, child]) =>
            SENSITIVE_JSON_KEYS.has(normalizeJsonKey(key)) || hasSensitiveJsonKey(child),
    );
};

/**
 * A compiled language file keys its translations by the English text, so a field
 * label such as "Password" is a key there. What those keys lead to, and everything
 * else in the file, still counts.
 */
export const withoutTranslationKeys = (path, value) =>
    /^free-library\/languages\/[^/]+\.json$/.test(path) && value?.locale_data?.messages
        ? {
              ...value,
              locale_data: {
                  ...value.locale_data,
                  messages: Object.values(value.locale_data.messages),
              },
          }
        : value;

export const collectHistoricalZipObjects = (rawHistory) => {
    const archiveObjects = new Map();
    const fields = String(rawHistory).split('\0');
    for (let index = 0; index < fields.length - 1; index += 1) {
        const header = fields[index].replace(/^\n+/, '');
        const match = /^:\d{6} \d{6} [0-9a-f]+ ([0-9a-f]+) [AM]$/.exec(header);
        if (!match) {
            continue;
        }
        const objectId = match[1];
        const path = fields[index + 1];
        index += 1;
        if (!/\.zip$/i.test(path)) {
            continue;
        }
        if (!archiveObjects.has(objectId)) {
            archiveObjects.set(objectId, new Set());
        }
        archiveObjects.get(objectId).add(path);
    }
    return archiveObjects;
};

export const parseZipSummary = (summary) => {
    const match = /(\d+) files?, (\d+) bytes uncompressed, (\d+) bytes compressed:/.exec(summary);
    if (!match) {
        throw new Error('could not parse historical ZIP size summary');
    }
    return {
        entryCount: Number.parseInt(match[1], 10),
        uncompressedBytes: Number.parseInt(match[2], 10),
        compressedBytes: Number.parseInt(match[3], 10),
    };
};

export const parseZipListing = (listing) => {
    const entries = [];
    for (const line of listing.split('\n')) {
        const match =
            /^([dl-][rwx-]{9})\s+\S+\s+\S+\s+(\d+)\s+\S+\s+(\d+)\s+\S+\s+\S+\s+\S+\s+(.+)$/.exec(
                line,
            );
        if (!match) {
            continue;
        }
        entries.push({
            mode: match[1],
            uncompressedBytes: Number.parseInt(match[2], 10),
            compressedBytes: Number.parseInt(match[3], 10),
            path: match[4],
        });
    }
    return entries;
};
