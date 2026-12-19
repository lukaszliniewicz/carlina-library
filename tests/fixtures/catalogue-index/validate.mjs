/**
 * Dependency-free validator for the catalogue index schema subset.
 *
 * Implements exactly the keywords the vendored schema.json uses and
 * refuses anything else, so the schema cannot drift silently. It is a
 * test helper, not a general JSON Schema validator: a reader that needs
 * the whole vocabulary should use a full validator. Copy of Site
 * Platform contracts/catalogue-index/v1/tests/validate.mjs (TR-40a).
 */

const KEYWORDS = new Set([
    'type',
    'const',
    'properties',
    'required',
    'additionalProperties',
    'items',
    'minItems',
    'pattern',
    'minLength',
    'minimum',
    'oneOf',
    'not',
    'contains',
    '$ref',
]);
const ANNOTATIONS = new Set(['title', 'description', '$comment']);
const ROOT_KEYWORDS = new Set(['$schema', '$id', '$defs', '$ref', ...ANNOTATIONS]);
const TYPES = new Set(['object', 'array', 'string', 'integer', 'null']);

function isPlainObject(value) {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function hasOwn(object, key) {
    return isPlainObject(object) && Object.prototype.hasOwnProperty.call(object, key);
}

function same(left, right) {
    if (Array.isArray(left) && Array.isArray(right))
        return left.length === right.length && left.every((item, i) => same(item, right[i]));
    if (isPlainObject(left) && isPlainObject(right)) {
        const keys = Object.keys(left);
        return (
            keys.length === Object.keys(right).length &&
            keys.every((key) => hasOwn(right, key) && same(left[key], right[key]))
        );
    }
    return left === right;
}

function child(path, key) {
    return `${path}/${String(key).replaceAll('~', '~0').replaceAll('/', '~1')}`;
}

function resolve(reference, document) {
    const name = reference.startsWith('#/$defs/') ? reference.slice('#/$defs/'.length) : null;
    if (!name || !hasOwn(document.$defs, name))
        throw new Error(`Unresolvable catalogue index schema reference: ${reference}`);
    return document.$defs[name];
}

function typeMatches(type, value) {
    switch (type) {
        case 'object':
            return isPlainObject(value);
        case 'array':
            return Array.isArray(value);
        case 'string':
            return typeof value === 'string';
        case 'integer':
            return typeof value === 'number' && Number.isInteger(value);
        case 'null':
            return value === null;
    }
    return false;
}

/**
 * Checks one schema document uses only the supported subset.
 *
 * @param {object} document Parsed schema.json.
 * @returns {void}
 */
export function assertSupportedSchema(document) {
    if (!isPlainObject(document)) throw new Error('The catalogue index schema is not an object.');
    for (const key of Object.keys(document))
        if (!ROOT_KEYWORDS.has(key))
            throw new Error(`Unsupported catalogue index schema keyword at the root: ${key}`);
    if (!isPlainObject(document.$defs))
        throw new Error('The catalogue index schema has no $defs object.');
    const visit = (node, path) => {
        if (!isPlainObject(node)) throw new Error(`Schema node at ${path} is not an object.`);
        for (const key of Object.keys(node))
            if (!KEYWORDS.has(key) && !ANNOTATIONS.has(key))
                throw new Error(`Unsupported catalogue index schema keyword at ${path}: ${key}`);
        if (hasOwn(node, 'type')) {
            const types = Array.isArray(node.type) ? node.type : [node.type];
            if (!types.length || types.some((type) => !TYPES.has(type)))
                throw new Error(`Invalid type at ${path}`);
        }
        if (hasOwn(node, 'properties'))
            for (const [key, childNode] of Object.entries(node.properties))
                visit(childNode, `${path}/properties/${key}`);
        if (isPlainObject(node.items)) visit(node.items, `${path}/items`);
        if (isPlainObject(node.not)) visit(node.not, `${path}/not`);
        if (isPlainObject(node.contains)) visit(node.contains, `${path}/contains`);
        if (Array.isArray(node.oneOf))
            node.oneOf.forEach((branch, index) => visit(branch, `${path}/oneOf/${index}`));
        if (hasOwn(node, '$ref')) resolve(node.$ref, document);
    };
    for (const [name, node] of Object.entries(document.$defs)) visit(node, `#/$defs/${name}`);
}

/**
 * Validates a value against the schema document.
 *
 * @param {object} schema Parsed schema.json.
 * @param {unknown} value Candidate catalogue index.
 * @returns {{path: string, message: string}[]} Errors, empty when valid.
 */
export function validateCatalogueIndex(schema, value) {
    assertSupportedSchema(schema);
    const errors = [];
    check(schema, value, '', schema, errors);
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
    if (hasOwn(node, 'const') && !same(node.const, value))
        errors.push({ path, message: 'must be the constant value' });
    if (Array.isArray(node.oneOf)) {
        let matched = 0;
        for (const branch of node.oneOf) {
            const branchErrors = [];
            check(branch, value, path, document, branchErrors);
            if (!branchErrors.length) matched += 1;
        }
        if (matched !== 1)
            errors.push({
                path,
                message: `must match exactly one of the allowed shapes (matched ${matched})`,
            });
    }
    if (hasOwn(node, 'not')) {
        const branchErrors = [];
        check(node.not, value, path, document, branchErrors);
        if (!branchErrors.length) errors.push({ path, message: 'must not match the forbidden shape' });
    }
    if (hasOwn(node, 'contains') && Array.isArray(value)) {
        const found = value.some((item) => {
            const branchErrors = [];
            check(node.contains, item, path, document, branchErrors);
            return !branchErrors.length;
        });
        if (!found) errors.push({ path, message: 'must contain a matching item' });
    }
    if (isPlainObject(value)) {
        const properties = isPlainObject(node.properties) ? node.properties : {};
        if (Array.isArray(node.required))
            for (const required of node.required)
                if (!hasOwn(value, required))
                    errors.push({ path: child(path, required), message: 'is required' });
        for (const [key, childSchema] of Object.entries(properties))
            if (hasOwn(value, key) && isPlainObject(childSchema))
                check(childSchema, value[key], child(path, key), document, errors);
        for (const key of Object.keys(value)) {
            if (hasOwn(properties, key)) continue;
            if (node.additionalProperties === false)
                errors.push({ path: child(path, key), message: 'is not an allowed property' });
            else if (isPlainObject(node.additionalProperties))
                check(node.additionalProperties, value[key], child(path, key), document, errors);
        }
    }
    if (Array.isArray(value)) {
        if (Number.isInteger(node.minItems) && value.length < node.minItems)
            errors.push({ path, message: `must have at least ${node.minItems} items` });
        if (isPlainObject(node.items))
            value.forEach((item, index) =>
                check(node.items, item, child(path, String(index)), document, errors),
            );
    }
    if (typeof value === 'string') {
        if (Number.isInteger(node.minLength) && [...value].length < node.minLength)
            errors.push({ path, message: `must be at least ${node.minLength} characters` });
        if (typeof node.pattern === 'string' && !new RegExp(node.pattern, 'u').test(value))
            errors.push({ path, message: 'must match the pattern' });
    }
    if (typeof value === 'number' && typeof node.minimum === 'number' && value < node.minimum)
        errors.push({ path, message: `must be at least ${node.minimum}` });
}
