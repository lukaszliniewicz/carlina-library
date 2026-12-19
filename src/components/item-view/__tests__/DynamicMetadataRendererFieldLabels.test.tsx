import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, it, jest } from '@jest/globals';

jest.mock('@wordpress/i18n', () => ({
    __: (text: string) =>
        (
            ({
                Publisher: 'Wydawca',
                'Publication Date': 'Data publikacji',
                Details: 'Szczegóły',
            }) as Record<string, string>
        )[text] ?? text,
}));

import DynamicMetadataRenderer from '../DynamicMetadataRenderer';

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

let root: Root;
let mount: HTMLDivElement;
beforeEach(() => {
    mount = document.createElement('div');
    document.body.appendChild(mount);
    root = createRoot(mount);
});
afterEach(() => {
    act(() => root.unmount());
    mount.remove();
});

it('translates a seeded stored field label from the item type configuration', () => {
    act(() =>
        root.render(
            <DynamicMetadataRenderer
                item={{
                    publisher: 'Wydawnictwo Naukowe',
                    type_config: {
                        fields: { publisher: { label: 'Publisher', type: 'text' } },
                    },
                }}
            />,
        ),
    );
    expect(mount.textContent).toContain('Wydawca');
    expect(mount.textContent).not.toContain('Publisher');
});

it('keeps an editor-renamed field label exactly as stored', () => {
    act(() =>
        root.render(
            <DynamicMetadataRenderer
                item={{
                    publisher: 'Wydawnictwo Naukowe',
                    type_config: {
                        fields: { publisher: { label: 'Imprint', type: 'text' } },
                    },
                }}
            />,
        ),
    );
    expect(mount.textContent).toContain('Imprint');
    expect(mount.textContent).not.toContain('Wydawca');
});
