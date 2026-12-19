/**
 * Dependency-free validator for the review contract's JSON Schema subset.
 *
 * Implements exactly the subset in README section 12 and refuses a schema that
 * uses anything else, so the schema cannot drift silently. The PHP validator in
 * this directory gives the same verdict and error paths.
 */
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

const KEYWORDS = new Set([
    'type',
    'enum',
    'const',
    'properties',
    'required',
    'additionalProperties',
    'items',
    'minItems',
    'maxItems',
    'uniqueItems',
    'minLength',
    'maxLength',
    'pattern',
    'minimum',
    'maximum',
    '$ref',
    'oneOf',
]);
const ROOT_KEYWORDS = new Set(['$schema', '$id', 'title', 'description', '$defs']);
const TYPES = new Set(['object', 'array', 'string', 'integer', 'number', 'boolean', 'null']);
const DEFAULT_SCHEMA_URL = new URL('../schemas/review-v1.schema.json', import.meta.url);

const loaded = new Map();

/**
 * Reads, parses and checks one schema document.
 *
 * @param {string | URL} url Path or file URL.
 * @returns {object}
 */
export function loadSchema(url) {
    const key = String(url);
    if (loaded.has(key)) return loaded.get(key);
    const path = typeof url === 'string' && url.startsWith('file:') ? fileURLToPath(url) : url;
    let schema;
    try {
        schema = JSON.parse(readFileSync(path, 'utf8'));
    } catch (error) {
        throw new Error(`Cannot load the review schema: ${key}: ${error.message}`);
    }
    assertDocument(schema);
    loaded.set(key, schema);
    return schema;
}

/**
 * Validates a value against one $defs entry.
 *
 * @param {string} name
 * @param {unknown} value
 * @returns {{ path: string, message: string }[]}
 */
export function validate(name, value) {
    const schema = loadSchema(DEFAULT_SCHEMA_URL);
    if (!hasOwn(schema.$defs, name) || !isPlainObject(schema.$defs[name]))
        throw new Error(`Unknown review schema name: ${name}`);
    const errors = [];
    check(schema.$defs[name], value, '', schema, errors);
    return errors;
}

function check(node, value, path, document, errors) {
    if (typeof node.$ref === 'string') {
        check(resolve(node.$ref, document), value, path, document, errors);
        return;
    }
    if (node.type !== undefined) {
        const types = Array.isArray(node.type) ? node.type : [node.type];
        if (!types.some((type) => typeMatches(type, value))) {
            errors.push({ path, message: `must be of type ${types.join(' or ')}` });
            return;
        }
    }
    if (Array.isArray(node.enum)) {
        if (!node.enum.some((allowed) => same(allowed, value))) {
            errors.push({ path, message: 'must be one of the allowed values' });
            return;
        }
    }
    if (hasOwn(node, 'const') && !same(node.const, value)) {
        errors.push({ path, message: 'must be the constant value' });
        return;
    }
    if (Array.isArray(node.oneOf)) {
        let matched = 0;
        for (const branch of node.oneOf) {
            if (!isPlainObject(branch)) continue;
            const branchErrors = [];
            check(branch, value, path, document, branchErrors);
            if (branchErrors.length === 0) matched++;
        }
        if (matched !== 1) {
            errors.push({
                path,
                message: `must match exactly one of the allowed shapes (matched ${matched})`,
            });
            return;
        }
    }
    if (objectLike(value)) {
        const properties = isPlainObject(node.properties) ? node.properties : {};
        if (Array.isArray(node.required)) {
            for (const required of node.required) {
                if (typeof required === 'string' && !hasOwn(value, required))
                    errors.push({ path: child(path, required), message: 'is required' });
            }
        }
        for (const [key, childSchema] of Object.entries(properties)) {
            if (hasOwn(value, key) && isPlainObject(childSchema))
                check(childSchema, value[key], child(path, key), document, errors);
        }
        for (const [key, childValue] of Object.entries(value)) {
            if (hasOwn(properties, key)) continue;
            if (node.additionalProperties === false) {
                errors.push({ path: child(path, key), message: 'is not an allowed property' });
            } else if (isPlainObject(node.additionalProperties)) {
                check(node.additionalProperties, childValue, child(path, key), document, errors);
            }
        }
    }
    if (Array.isArray(value)) {
        const count = value.length;
        if (Number.isInteger(node.minItems) && count < node.minItems)
            errors.push({
                path,
                message: `must have at least ${node.minItems} items`,
            });
        if (Number.isInteger(node.maxItems) && count > node.maxItems)
            errors.push({
                path,
                message: `must have at most ${node.maxItems} items`,
            });
        if (node.uniqueItems === true) {
            let repeated = false;
            for (let left = 0; left < count && !repeated; left++)
                for (let right = left + 1; right < count; right++)
                    if (same(value[left], value[right])) {
                        errors.push({ path, message: 'must not repeat items' });
                        repeated = true;
                        break;
                    }
        }
        if (isPlainObject(node.items))
            value.forEach((item, index) =>
                check(node.items, item, child(path, String(index)), document, errors),
            );
    }
    if (typeof value === 'string') {
        const length = [...value].length;
        if (Number.isInteger(node.minLength) && length < node.minLength)
            errors.push({
                path,
                message: `must be at least ${node.minLength} characters`,
            });
        if (Number.isInteger(node.maxLength) && length > node.maxLength)
            errors.push({
                path,
                message: `must be at most ${node.maxLength} characters`,
            });
        if (typeof node.pattern === 'string') {
            // u: code points. A $ matches only at the very end (no m flag), never before a final line feed.
            const regex = new RegExp(node.pattern, 'u');
            if (!regex.test(value)) errors.push({ path, message: 'must match the pattern' });
        }
    }
    if (typeof value === 'number' && Number.isFinite(value)) {
        if (typeof node.minimum === 'number' && value < node.minimum)
            errors.push({ path, message: `must be at least ${node.minimum}` });
        if (typeof node.maximum === 'number' && value > node.maximum)
            errors.push({ path, message: `must be at most ${node.maximum}` });
    }
}

function resolve(reference, document) {
    const name = reference.slice('#/$defs/'.length);
    if (!hasOwn(document.$defs, name) || !isPlainObject(document.$defs[name]))
        throw new Error(`Unresolvable review schema reference: ${reference}`);
    return document.$defs[name];
}

function typeMatches(type, value) {
    switch (type) {
        case 'object':
            return objectLike(value);
        case 'array':
            return Array.isArray(value);
        case 'string':
            return typeof value === 'string';
        case 'integer':
            return typeof value === 'number' && Number.isFinite(value) && Number.isInteger(value);
        case 'number':
            return typeof value === 'number' && Number.isFinite(value);
        case 'boolean':
            return typeof value === 'boolean';
        case 'null':
            return value === null;
    }
    return false;
}

/**
 * Whether a value is a JSON object. An array is never one, empty or not: the
 * PHP validator normalises what it is given into objects and lists first, so
 * `[]` is a list and `{}` an object there as well.
 */
function objectLike(value) {
    return isPlainObject(value);
}

function child(path, key) {
    return `${path}/${key.replaceAll('~', '~0').replaceAll('/', '~1')}`;
}

function same(left, right) {
    if (typeof left === 'number' && typeof right === 'number') return left === right;
    if (Array.isArray(left) && Array.isArray(right)) {
        if (left.length !== right.length) return false;
        return left.every((item, index) => same(item, right[index]));
    }
    if (isPlainObject(left) && isPlainObject(right)) {
        const leftKeys = Object.keys(left);
        const rightKeys = Object.keys(right);
        if (leftKeys.length !== rightKeys.length) return false;
        return leftKeys.every((key) => hasOwn(right, key) && same(left[key], right[key]));
    }
    return left === right;
}

function isLiteral(value) {
    return value === null || ['string', 'number', 'boolean'].includes(typeof value);
}

/** Whether a pattern uses \d, \w, \s or \b (or their negations) outside an escaped backslash. */
function usesClassEscape(pattern) {
    for (let i = 0; i < pattern.length; i++) {
        if (pattern[i] !== '\\') continue;
        const next = pattern[i + 1];
        if (next !== undefined && 'dwsbDWSB'.includes(next)) return true;
        i++;
    }
    return false;
}

function isPlainObject(value) {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function hasOwn(object, key) {
    return (
        typeof object === 'object' &&
        object !== null &&
        Object.prototype.hasOwnProperty.call(object, key)
    );
}

function assertDocument(document) {
    if (!isPlainObject(document)) throw new Error('The review schema is not a JSON object.');
    for (const key of Object.keys(document))
        if (!ROOT_KEYWORDS.has(key))
            throw new Error(`Unsupported schema keyword at the root: ${key}`);
    if (!isPlainObject(document.$defs)) throw new Error('The review schema has no $defs object.');
    for (const [name, node] of Object.entries(document.$defs)) {
        if (!/^[A-Za-z0-9_]+$/.test(name) || !isPlainObject(node))
            throw new Error(`Invalid review schema definition: ${name}`);
        assertNode(node, document.$defs, name);
    }
}

function assertNode(node, defs, path) {
    for (const key of Object.keys(node))
        if (!KEYWORDS.has(key)) throw new Error(`Unsupported schema keyword at ${path}: ${key}`);
    if (hasOwn(node, '$ref')) {
        if (
            Object.keys(node).length !== 1 ||
            typeof node.$ref !== 'string' ||
            !/^#\/\$defs\/[A-Za-z0-9_]+$/.test(node.$ref)
        )
            throw new Error(`Unsupported schema reference at ${path}`);
        const name = node.$ref.slice('#/$defs/'.length);
        if (!hasOwn(defs, name) || !isPlainObject(defs[name]))
            throw new Error(`Unresolvable schema reference at ${path}: ${node.$ref}`);
        return;
    }
    if (hasOwn(node, 'type')) {
        const types = Array.isArray(node.type) ? node.type : [node.type];
        if (types.length === 0 || new Set(types).size !== types.length)
            throw new Error(`Invalid type at ${path}`);
        for (const type of types)
            if (typeof type !== 'string' || !TYPES.has(type))
                throw new Error(`Invalid type at ${path}`);
    }
    if (hasOwn(node, 'enum') && (!Array.isArray(node.enum) || node.enum.length === 0))
        throw new Error(`Invalid enum at ${path}`);
    if (hasOwn(node, 'enum') && !node.enum.every(isLiteral))
        throw new Error(
            `Unsupported enum value at ${path}: only strings, numbers, booleans and null are compared`,
        );
    if (hasOwn(node, 'const') && !isLiteral(node.const))
        throw new Error(
            `Unsupported const at ${path}: only a string, number, boolean or null is compared`,
        );
    if (hasOwn(node, 'properties')) {
        if (!isPlainObject(node.properties)) throw new Error(`Invalid properties at ${path}`);
        for (const childNode of Object.values(node.properties))
            if (!isPlainObject(childNode)) throw new Error(`Invalid property at ${path}`);
        for (const [key, childNode] of Object.entries(node.properties))
            assertNode(childNode, defs, `${path}/properties/${key}`);
    }
    if (hasOwn(node, 'required')) {
        if (
            !Array.isArray(node.required) ||
            new Set(node.required).size !== node.required.length ||
            node.required.some((name) => typeof name !== 'string')
        )
            throw new Error(`Invalid required at ${path}`);
    }
    if (hasOwn(node, 'additionalProperties')) {
        if (typeof node.additionalProperties !== 'boolean') {
            if (!isPlainObject(node.additionalProperties))
                throw new Error(`Invalid additionalProperties at ${path}`);
            assertNode(node.additionalProperties, defs, `${path}/additionalProperties`);
        }
    }
    if (hasOwn(node, 'items')) {
        if (!isPlainObject(node.items)) throw new Error(`Invalid items at ${path}`);
        assertNode(node.items, defs, `${path}/items`);
    }
    for (const numeric of ['minItems', 'maxItems', 'minLength', 'maxLength'])
        if (hasOwn(node, numeric) && (!Number.isInteger(node[numeric]) || node[numeric] < 0))
            throw new Error(`Invalid ${numeric} at ${path}`);
    for (const numeric of ['minimum', 'maximum'])
        if (hasOwn(node, numeric) && typeof node[numeric] !== 'number')
            throw new Error(`Invalid ${numeric} at ${path}`);
    if (hasOwn(node, 'uniqueItems') && typeof node.uniqueItems !== 'boolean')
        throw new Error(`Invalid uniqueItems at ${path}`);
    if (hasOwn(node, 'pattern') && typeof node.pattern !== 'string')
        throw new Error(`Invalid pattern at ${path}`);
    if (hasOwn(node, 'pattern') && usesClassEscape(node.pattern))
        throw new Error(
            `Unsupported pattern at ${path}: \\d, \\w, \\s and \\b mean different things in PCRE and JavaScript; write [0-9] and the like`,
        );
    if (hasOwn(node, 'oneOf')) {
        if (!Array.isArray(node.oneOf) || node.oneOf.length === 0)
            throw new Error(`Invalid oneOf at ${path}`);
        node.oneOf.forEach((branch, index) => {
            if (!isPlainObject(branch)) throw new Error(`Invalid oneOf at ${path}`);
            assertNode(branch, defs, `${path}/oneOf/${index}`);
        });
    }
}
