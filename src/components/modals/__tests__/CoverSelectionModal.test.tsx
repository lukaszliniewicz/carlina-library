import type { ReactNode } from 'react';
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import CoverSelectionModal from '../CoverSelectionModal';

jest.mock('../../Modal', () => ({
    __esModule: true,
    default: ({ children }: { children: ReactNode }) => <div>{children}</div>,
}));
jest.mock('@wordpress/i18n', () => ({
    __: (text: string) => `translated:${text}`,
    sprintf: (format: string, ...values: unknown[]) => {
        let next = 0;
        return format.replace(/%(\d+\$)?s/g, () => String(values[next++]));
    },
}));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
let host: HTMLDivElement;
let root: ReturnType<typeof createRoot>;

beforeEach(() => {
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});

afterEach(() => {
    act(() => root.unmount());
    host.remove();
});

test('cover preview images carry translated page alt text', () => {
    act(() =>
        root.render(
            <CoverSelectionModal
                isOpen
                onClose={() => {}}
                previews={[
                    { id: 'a', url: 'https://example.test/one.jpg' },
                    { id: 'b', url: 'https://example.test/two.jpg' },
                ]}
                onSelect={() => {}}
            />,
        ),
    );
    // A literal `Page ${n}` would pass the untranslated stub; this only passes
    // when the label goes through __() and sprintf().
    expect(
        Array.from(host.querySelectorAll<HTMLImageElement>('img')).map((image) => image.alt),
    ).toEqual(['translated:Page 1', 'translated:Page 2']);
});
