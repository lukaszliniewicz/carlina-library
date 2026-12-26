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
    sprintf: (text: string, ...values: string[]) =>
        text.replace(/%(\d)?\$?s/g, (_, place?: string) => values[Number(place ?? 1) - 1] ?? ''),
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

it('says why the work may be published, once somebody stated it', () => {
    const show = (rights: unknown) =>
        act(() => root.render(<DynamicMetadataRenderer item={{ publisher: 'House', rights }} />));
    show({ basis: 'public_domain', from: '', date: '', note: 'The author died in 1901.' });
    expect(mount.textContent).toContain('RightsIn the public domain. The author died in 1901.');
    show({ basis: 'permission', from: 'The estate', date: 'May 2020', note: '' });
    expect(mount.textContent).toContain('Published with permission from The estate (May 2020)');
    show({ basis: 'hearsay' });
    expect(mount.textContent).not.toContain('Rights');
    show(null);
    expect(mount.textContent).not.toContain('Rights');
});
