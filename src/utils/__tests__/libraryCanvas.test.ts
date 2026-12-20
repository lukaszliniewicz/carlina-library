import { afterEach, expect, test } from '@jest/globals';
import { libraryCanvasSource } from '../libraryCanvas';

const capability = (version: string, scope: 'document' | 'products') =>
    ({ version, scope }) as unknown as NonNullable<Window['IARFAppearanceV1']>;

afterEach(() => {
    delete window.IARFAppearanceV1;
});

test('only a document-scope v1 owner lets the page paint the canvas', () => {
    window.IARFAppearanceV1 = capability('1.0.0', 'document');
    expect(libraryCanvasSource()).toBe('page');
});

test('the Library paints its own canvas under a product owner, a foreign owner or none', () => {
    expect(libraryCanvasSource()).toBe('own');
    window.IARFAppearanceV1 = capability('1.0.0', 'products');
    expect(libraryCanvasSource()).toBe('own');
    window.IARFAppearanceV1 = capability('2.0.0', 'document');
    expect(libraryCanvasSource()).toBe('own');
});
