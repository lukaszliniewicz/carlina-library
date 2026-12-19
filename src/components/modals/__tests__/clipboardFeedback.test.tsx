import { act, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import CitationModal from '../CitationModal';
import EmbedModal from '../EmbedModal';
import EmbedCollectionModal from '../EmbedCollectionModal';
import AIModeModal from '../AIModeModal';
import ItemCardActions from '../../ItemCardActions';
import ItemSidebarActions from '../../item-view/ItemSidebarActions';
import { readEditorTypeRegistry } from '../../form/editorTypeRegistry';
import { typeManagementFixture } from '../../manage/test-fixtures/typeManagementFixtures';
import type { ItemViewFixture } from '../../item-view/testFixture';

const mockNotify = jest.fn();
let mockSettings: {
    prefix: string;
    library_page_url: string;
    is_logged_in: boolean;
    user_id: number;
    is_editor_or_admin: boolean;
};
jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ notify: mockNotify, confirm: jest.fn() }),
}));
jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn() }));
jest.mock('../../Modal', () => ({
    __esModule: true,
    default: ({ isOpen, children }: { isOpen: boolean; children: ReactNode }) =>
        isOpen ? <section>{children}</section> : null,
}));
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
jest.mock('../../form/ItemAutocomplete', () => ({ __esModule: true, default: () => null }));
jest.mock('../ShareModal', () => ({ __esModule: true, default: () => null }));
jest.mock('../../reader/ReaderFormatChooser', () => ({ __esModule: true, default: () => null }));
jest.mock('../../../hooks/useShareToken', () => ({
    __esModule: true,
    default: () => '',
    withShareTokenFragment: (value: string) => value,
}));
jest.mock('react-router-dom', () => ({
    Link: ({ to, children }: { to: string; children: ReactNode }) => <a href={to}>{children}</a>,
    useNavigate: () => jest.fn(),
    useLocation: () => ({ pathname: '/', search: '', state: null }),
}));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const clipboardDescriptor = Object.getOwnPropertyDescriptor(navigator, 'clipboard');
const write = jest.fn<(value: string) => Promise<void>>();
let root: Root, host: HTMLDivElement, closed: boolean;
const item = (id = 11): ItemViewFixture => ({
    id,
    title: 'Synthetic book',
    description: '',
    media_type: 'document',
    permalink: `https://library.example/library/item/${id}/`,
    visibility: 'public',
    access_level: 'public',
    is_recommendation: false,
    assets: [],
    capabilities: { read_content: true },
});
const types = readEditorTypeRegistry([
    typeManagementFixture({ id: '7', allowed_roles: 'Author,Editor' }),
]);
const deferred = () => {
    let resolve!: () => void;
    let reject!: (reason: Error) => void;
    return {
        promise: new Promise<void>((accept, refuse) => {
            resolve = accept;
            reject = refuse;
        }),
        resolve: () => resolve(),
        reject: () => reject(new Error('Synthetic clipboard refusal')),
    };
};
const render = (content: ReactNode) => act(async () => root.render(content));
const button = (label: string) => {
    const found = Array.from(host.querySelectorAll<HTMLButtonElement>('button')).find(
        (element) => element.textContent?.trim() === label || element.title === label,
    );
    if (!found) throw new Error(`Missing copy control: ${label}`);
    return found;
};
const click = (label: string) => act(async () => button(label).click());
const input = (element: HTMLInputElement, value: string) =>
    act(async () => {
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')!.set!.call(
            element,
            value,
        );
        element.dispatchEvent(new Event('input', { bubbles: true }));
    });
beforeEach(() => {
    jest.useFakeTimers();
    mockNotify.mockReset();
    write.mockReset().mockResolvedValue();
    Object.defineProperty(navigator, 'clipboard', {
        configurable: true,
        value: { writeText: write },
    });
    mockSettings = {
        prefix: 'free_library',
        library_page_url: 'https://library.example/library/',
        is_logged_in: false,
        user_id: 0,
        is_editor_or_admin: false,
    };
    host = document.createElement('div');
    document.body.append(host);
    root = createRoot(host);
    closed = false;
});
afterEach(() => {
    if (!closed) act(() => root.unmount());
    host.remove();
    jest.useRealTimers();
    if (clipboardDescriptor) Object.defineProperty(navigator, 'clipboard', clipboardDescriptor);
    else Reflect.deleteProperty(navigator, 'clipboard');
});

test('item embedding waits for native completion, retires prefix changes and clears only its own timer', async () => {
    const pending = deferred();
    write.mockReturnValueOnce(pending.promise);
    await render(<EmbedModal isOpen onClose={() => {}} itemId={11} />);
    await click('Copy');
    expect(button('Copy').disabled).toBe(true);
    expect(host.textContent).not.toContain('Copied!');
    mockSettings = { ...mockSettings, prefix: 'neutral_library' };
    await render(<EmbedModal isOpen onClose={() => {}} itemId={11} />);
    await act(async () => pending.resolve());
    expect(host.textContent).not.toContain('Copied!');
    expect(mockNotify).not.toHaveBeenCalled();
    await click('Copy');
    expect(write).toHaveBeenLastCalledWith('[neutral_library_item id="11"]');
    expect(host.textContent).toContain('Copied!');
    act(() => jest.advanceTimersByTime(2000));
    expect(host.textContent).not.toContain('Copied!');
});

test.each(['resolve', 'reject'])(
    'a citation copy cannot report a late %s into a closed/reopened dialog',
    async (outcome) => {
        const pending = deferred();
        write.mockReturnValueOnce(pending.promise);
        const props = { onClose: () => {}, citation: '<em>A printed citation</em>', item: item() };
        await render(<CitationModal {...props} isOpen />);
        await click('Copy Text');
        expect(write).toHaveBeenCalledWith('A printed citation');
        await render(<CitationModal {...props} isOpen={false} />);
        await render(<CitationModal {...props} isOpen />);
        await act(async () => {
            if (outcome === 'resolve') pending.resolve();
            else pending.reject();
        });
        expect(mockNotify).not.toHaveBeenCalled();
        expect(host.textContent).not.toContain('Copied!');
        expect(jest.getTimerCount()).toBe(0);
    },
);

test('citation text/entity replacement suppresses obsolete success and current failure is notified once', async () => {
    const pending = deferred();
    write.mockReturnValueOnce(pending.promise);
    await render(<CitationModal isOpen onClose={() => {}} citation="Old citation" item={item()} />);
    await click('Copy Text');
    await render(
        <CitationModal isOpen onClose={() => {}} citation="Current citation" item={item(12)} />,
    );
    await act(async () => pending.resolve());
    expect(host.textContent).not.toContain('Copied!');
    write.mockRejectedValueOnce(new Error('Denied'));
    await click('Copy Text');
    expect(write).toHaveBeenLastCalledWith('Current citation');
    expect(mockNotify).toHaveBeenCalledTimes(1);
    expect(mockNotify).toHaveBeenCalledWith('Could not copy to the clipboard.', 'error');
});

test('a closed citation dialog leaves export metadata unread and prepares one current export on opening', async () => {
    const description = jest.fn(() => '<p>Synthetic description.</p>');
    const source = item();
    Object.defineProperty(source, 'description', { get: description });
    const props = { onClose: () => {}, citation: '<em>Known citation</em>', item: source };
    await render(<CitationModal {...props} isOpen={false} />);
    expect(description).not.toHaveBeenCalled();
    await render(<CitationModal {...props} isOpen />);
    expect(description).toHaveBeenCalledTimes(1);
    expect(button('Export RIS').disabled).toBe(false);
    await click('Copy Text');
    expect(write).toHaveBeenLastCalledWith('Known citation');
    expect(description).toHaveBeenCalledTimes(1);
    await render(<CitationModal {...props} isOpen={false} />);
    await render(<CitationModal {...props} isOpen />);
    expect(description).toHaveBeenCalledTimes(2);
});

test('unavailable citation metadata keeps closing available without copying or exporting a placeholder', async () => {
    await render(
        <CitationModal
            isOpen
            onClose={() => {}}
            citation=""
            item={{ id: 11, title: { invalid: true } }}
        />,
    );
    expect(host.querySelector('[role="status"]')?.textContent).toBe('Citation is unavailable.');
    expect(button('Copy Text').disabled).toBe(true);
    expect(button('Close').disabled).toBe(false);
    expect(host.textContent).not.toContain('Export RIS');
    await click('Copy Text');
    expect(write).not.toHaveBeenCalled();
    expect(mockNotify).not.toHaveBeenCalled();
});

test('a changed collection preview owns its exact shortcode and suppresses obsolete notifications', async () => {
    const pending = deferred();
    write.mockReturnValueOnce(pending.promise);
    await render(<EmbedCollectionModal collectionId={23} onClose={() => {}} />);
    await click('Copy shortcode');
    const limit = host.querySelector<HTMLInputElement>('input[type="number"]')!;
    await input(limit, '5');
    await act(async () => pending.reject());
    expect(mockNotify).not.toHaveBeenCalled();
    await click('Copy shortcode');
    expect(write.mock.calls.at(-1)?.[0]).toContain('limit="5"');
    expect(mockNotify).toHaveBeenCalledWith('Copied!', 'success');
    mockNotify.mockClear();
    await render(<EmbedCollectionModal collectionId={24} onClose={() => {}} />);
    await click('Copy shortcode');
    expect(write.mock.calls.at(-1)?.[0]).toContain('id="24"');
});

test.each(['card', 'sidebar'])(
    'the %s link copy retains anonymous access and cannot mark a replacement entity',
    async (surface) => {
        const pending = deferred();
        write.mockReturnValueOnce(pending.promise);
        const content = (id: number) =>
            surface === 'card' ? (
                <ItemCardActions item={item(id)} />
            ) : (
                <ItemSidebarActions item={item(id)} />
            );
        await render(content(11));
        await click('Copy Link');
        expect(write).toHaveBeenCalledWith(item(11).permalink);
        await render(content(12));
        await act(async () => pending.resolve());
        expect(host.textContent).not.toContain('Copied!');
        expect(mockNotify).not.toHaveBeenCalled();
        await click('Copy Link');
        expect(write).toHaveBeenLastCalledWith(item(12).permalink);
        expect(button('Copy Link').textContent || button('Copy Link').title).toBeTruthy();
        expect(jest.getTimerCount()).toBe(1);
    },
);

test.each(['card', 'sidebar'])(
    '%s never substitutes the currently open page for a missing or malformed item permalink',
    async (surface) => {
        const content = (permalink: string) =>
            surface === 'card' ? (
                <ItemCardActions item={{ ...item(), permalink }} />
            ) : (
                <ItemSidebarActions item={{ ...item(), permalink }} />
            );
        await render(content(''));
        expect(host.querySelector('button[title="Copy Link"]')).toBeNull();
        expect(write).not.toHaveBeenCalled();
        await render(content('data:text/plain,not-an-item-address'));
        expect(host.textContent).toContain('Some item actions are unavailable.');
        expect(host.querySelector('button[title="Copy Link"]')).toBeNull();
        expect(write).not.toHaveBeenCalled();
    },
);

test('card watch routes encode the native slug while embedded links preserve the emitted address', async () => {
    const value = {
        ...item(),
        slug: 'part/one?x',
        media_type: 'video',
        assets: [
            {
                id: 31,
                version_role: 'main',
                source_type: 'youtube',
                source_value: 'AbCdEfG1234',
                url: 'https://www.youtube.com/watch?v=AbCdEfG1234',
                file_type: 'video/mp4',
                language_code: 'en',
                timeline_group: 'original',
                readiness_status: 'ready',
                is_primary: true,
            },
            {
                id: 32,
                version_role: 'main',
                source_type: 'local_file',
                source_value: '',
                url: '/protected/video.mp4?media_cap=synthetic%2Bcap',
                file_type: 'mp4',
                language_code: 'en',
                timeline_group: 'original',
                readiness_status: 'ready',
                playback_compatible: true,
                is_encrypted: false,
            },
        ],
    };
    await render(<ItemCardActions item={value} />);
    expect(host.querySelector('a[href="/item/part%2fone%3fx#watch-section"]')).not.toBeNull();
    expect(host.querySelector('a[href="/item/part%2fone%3fx#download-section"]')).not.toBeNull();
    await render(<ItemCardActions item={value} isEmbedded />);
    expect(host.querySelector(`a[href="${value.permalink}#watch-section"]`)).not.toBeNull();
    expect(host.querySelector(`a[href="${value.permalink}#download-section"]`)).not.toBeNull();
});

test.each(['embed', 'citation', 'collection', 'card', 'sidebar'])(
    'missing clipboard is a finite current %s failure',
    async (surface) => {
        Reflect.deleteProperty(navigator, 'clipboard');
        const contents = {
            embed: <EmbedModal isOpen onClose={() => {}} itemId={11} />,
            citation: <CitationModal isOpen onClose={() => {}} citation="Citation" item={item()} />,
            collection: <EmbedCollectionModal collectionId={23} onClose={() => {}} />,
            card: <ItemCardActions item={item()} />,
            sidebar: <ItemSidebarActions item={item()} />,
        };
        const control = {
            embed: 'Copy',
            citation: 'Copy Text',
            collection: 'Copy shortcode',
            card: 'Copy Link',
            sidebar: 'Copy Link',
        };
        await render(contents[surface as keyof typeof contents]);
        await click(control[surface as keyof typeof control]);
        expect(mockNotify).toHaveBeenCalledWith('Could not copy to the clipboard.', 'error');
        expect(write).not.toHaveBeenCalled();
        expect(jest.getTimerCount()).toBe(0);
    },
);

test('the AI prompt owns its visible step and current text rather than the modal lifetime alone', async () => {
    const pending = deferred();
    write.mockReturnValueOnce(pending.promise);
    await render(
        <AIModeModal
            isOpen
            onClose={() => {}}
            onDataParsed={() => {}}
            types={types}
            categories={[]}
        />,
    );
    const select = host.querySelector<HTMLSelectElement>('#ai-resource-type')!;
    await act(async () => {
        select.value = '7';
        select.dispatchEvent(new Event('change', { bubbles: true }));
    });
    await click('Generate Instructions →');
    const prompt = host.querySelector<HTMLTextAreaElement>('#ai-generated-prompt')!.value;
    await click('Copy Prompt');
    expect(write).toHaveBeenCalledWith(prompt);
    await click('Back');
    await act(async () => pending.reject());
    expect(mockNotify).not.toHaveBeenCalled();
    await click('Generate Instructions →');
    await click('Copy Prompt');
    expect(host.textContent).toContain('Copied!');
    act(() => root.unmount());
    closed = true;
    expect(jest.getTimerCount()).toBe(0);
});
