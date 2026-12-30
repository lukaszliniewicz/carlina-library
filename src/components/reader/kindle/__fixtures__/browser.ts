// What a browser has and jsdom lacks, for the parser of Kindle files.
import { Blob as NodeBlob } from 'node:buffer';
import { webcrypto } from 'node:crypto';
import { TextDecoder as NodeTextDecoder, TextEncoder as NodeTextEncoder } from 'node:util';

function installJsdomPolyfills(): void {
    Object.defineProperty(globalThis, 'TextDecoder', {
        configurable: true,
        writable: true,
        value: NodeTextDecoder,
    });
    Object.defineProperty(globalThis, 'TextEncoder', {
        configurable: true,
        writable: true,
        value: NodeTextEncoder,
    });
    Object.defineProperty(globalThis, 'Blob', {
        configurable: true,
        writable: true,
        value: NodeBlob,
    });
    Object.defineProperty(globalThis, 'crypto', {
        configurable: true,
        writable: true,
        value: webcrypto,
    });
    const css = (globalThis.CSS ?? {}) as { escape?: (value: string) => string };
    if (typeof css.escape !== 'function') {
        css.escape = (value: string) =>
            value.replace(
                /(^-?\d)|[^a-zA-Z0-9_-]/g,
                (character, leadingDigit: string | undefined) => {
                    if (leadingDigit) return `\\3${leadingDigit} `;
                    return `\\${character}`;
                },
            );
        Object.defineProperty(globalThis, 'CSS', {
            configurable: true,
            writable: true,
            value: css,
        });
    }
}

installJsdomPolyfills();
