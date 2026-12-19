import { act, type AnchorHTMLAttributes, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { libraryReadRequest } from '../../../utils/libraryReadRequest';
import { editionDescriptor, editionRecord } from '../../../translation/relatedEditionTestFixture';
import { commentSettingsFixture } from '../../comments/commentTestFixture';
import TranslationsAndEditionsPanel from '../TranslationsAndEditionsPanel';

const mockSettings = commentSettingsFixture();
jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../../utils/libraryReadRequest', () => ({
    ...jest.requireActual<typeof import('../../../utils/libraryReadRequest')>(
        '../../../utils/libraryReadRequest',
    ),
    libraryReadRequest: jest.fn(),
}));
jest.mock('react-router-dom', () => ({
    Link: ({
        to,
        children,
        ...props
    }: { to: string; children?: ReactNode } & AnchorHTMLAttributes<HTMLAnchorElement>) => (
        <a href={to} {...props}>
            {children}
        </a>
    ),
}));
const readMock = jest.mocked(libraryReadRequest);
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
let root: Root;
let mount: HTMLDivElement;
const priorSettings = window.freeLibrarySettings;
beforeEach(() => {
    readMock.mockReset();
    window.freeLibrarySettings = mockSettings;
    mount = document.createElement('div');
    document.body.appendChild(mount);
    root = createRoot(mount);
});
afterEach(() => {
    act(() => root.unmount());
    mount.remove();
    window.freeLibrarySettings = priorSettings;
});
const render = async () => {
    await act(async () => root.render(<TranslationsAndEditionsPanel itemId={10} />));
};

test('renders directed sources and group discovery from checked descriptor links and actual languages', async () => {
    readMock.mockResolvedValueOnce(
        editionDescriptor(10, {
            related_items: [
                editionRecord(),
                editionRecord({
                    item_id: 11,
                    relation: 'group',
                    slug: 'traduction',
                    title: 'Traduction',
                    translators: ['J. Dupont'],
                    edition_label: '',
                }),
            ],
        }),
    );
    await render();
    expect(mount.textContent).toContain('Sources and originals');
    expect(mount.textContent).toContain('Related editions');
    expect(mount.textContent).toContain('Translation of');
    expect(mount.textContent).toContain('J. Dupont');
    expect(mount.textContent).toContain('1854');
    expect(mount.textContent).toContain('French');
    expect(
        Array.from(mount.querySelectorAll('a')).map((link) => link.getAttribute('href')),
    ).toEqual(['/item/source-edition', '/item/traduction']);
});
test('keeps an empty current slug unlinked and does not infer absent content languages', async () => {
    readMock.mockResolvedValueOnce(
        editionDescriptor(10, { language_codes: [], related_items: [editionRecord({ slug: '' })] }),
    );
    await render();
    expect(mount.textContent).toContain('Original work');
    expect(mount.textContent).not.toContain('Language:');
    expect(mount.querySelectorAll('a')).toHaveLength(0);
});
test('shows a finite malformed-read failure and retries without treating it as an empty list', async () => {
    readMock.mockResolvedValueOnce({}).mockResolvedValueOnce(editionDescriptor());
    await render();
    expect(mount.textContent).toContain('Could not load related editions.');
    const retry = mount.querySelector('button');
    if (!retry) throw new Error('Missing edition retry.');
    await act(async () => retry.click());
    expect(readMock).toHaveBeenCalledTimes(2);
    expect(mount.textContent).toContain('Original work');
    expect(mount.textContent).not.toContain('Could not load');
});
test('renders nothing for a valid current empty list', async () => {
    readMock.mockResolvedValueOnce(editionDescriptor(10, { related_items: [] }));
    await render();
    expect(mount.innerHTML).toBe('');
});
