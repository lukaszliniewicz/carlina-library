'use strict';

const IMPORT_META = 'createRequire(import.meta.url)';
const PORTABLE = 'createRequire(process.cwd() + "/pdfjs-dist/build/pdf.mjs")';

/**
 * webpack writes import.meta.url as the absolute path of the module, here for a branch of pdf.js
 * that only runs under Node. The path has to go before webpack hashes the chunk: index.js carries
 * the chunk hashes, and Terser chooses its short names by counting characters, those of the hashes
 * included. Replacing the path afterwards left names in index.js that changed with the build folder.
 */
module.exports = function pdfjsBuildPathLoader(source) {
    const found = source.split('import.meta').length - 1;
    if (found !== 1 || !source.includes(IMPORT_META)) {
        throw new Error(
            `Expected one import.meta in pdf.mjs, inside createRequire(), found ${found}; review this loader before releasing.`,
        );
    }
    return source.replace(IMPORT_META, () => PORTABLE);
};
