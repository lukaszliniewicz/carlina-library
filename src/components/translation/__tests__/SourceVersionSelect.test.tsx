import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';

jest.mock('@wordpress/i18n', () => ({
    __: (text: string) => `translated:${text}`,
    sprintf: (format: string, ...args: unknown[]) =>
        format.replace(/%s/g, () => String(args.shift())),
}));
jest.mock('../../../utils/libraryReadRequest', () => ({
    ...jest.requireActual<typeof import('../../../utils/libraryReadRequest')>(
        '../../../utils/libraryReadRequest',
    ),
    libraryReadRequest: jest.fn(),
    isLibraryReadSessionError: jest.fn(() => false),
}));

import { libraryReadRequest } from '../../../utils/libraryReadRequest';
import SourceVersionSelect from '../SourceVersionSelect';
import type { BibliographyOwner } from '../useBibliographyOwner';

Reflect.set(globalThis, 'IS_REACT_ACT_ENVIRONMENT', true);

const readMock = jest.mocked(libraryReadRequest);

const owner = (): BibliographyOwner => {
    const controller = new AbortController();
    return {
        itemId: 1,
        restUrl: 'https://library.example/wp-json/free-library/v1/',
        nonce: 'fixture-nonce',
        owns: () => true,
        current: () => true,
        refuse: () => undefined,
        request: () => controller,
        release: () => undefined,
    };
};

let root: Root;
let host: HTMLDivElement;

beforeEach(() => {
    readMock.mockReset();
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
});

test('a version with no label or type is named as a translated file number', async () => {
    readMock.mockResolvedValue({
        item_id: 1,
        metadata_only: false,
        versions: [{ id: 7, label: '', file_type: '', language_codes: [] }],
    });
    await act(async () =>
        root.render(
            <SourceVersionSelect
                id="source-version"
                sourceId={1}
                value={0}
                onChange={() => undefined}
                owner={owner()}
            />,
        ),
    );
    const select = host.querySelector<HTMLSelectElement>('#source-version');
    if (!select) throw new Error('Missing source version selector.');
    await act(async () => select.focus());
    expect(readMock).toHaveBeenCalledTimes(1);
    expect(select.textContent).toContain('translated:File 7');
});
