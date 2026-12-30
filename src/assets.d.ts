// CSS is loaded by webpack; it has no JavaScript exports.
declare module '*.css';

// The shared passage editor (contract v1, ui/anatomy.md section 4), vendored byte for
// byte under free-library/includes/review-v1/ui/. Importing it defines
// <iarf-passage-editor> once; these are the helpers the Translations screens use.
declare module '*/review-v1/ui/passage-editor.js' {
    export function plainText(format: string, value: string | null): string;
    export function gapsOf(
        source: string,
        value: string | null,
    ): { gaps: string[]; mismatch: boolean };
    export function serialize(source: string, gaps: string[]): string;
}

declare module 'jszip/dist/jszip' {
    import JSZip from 'jszip';
    export default JSZip;
}
