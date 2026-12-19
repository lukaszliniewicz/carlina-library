import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { expect, jest, test } from '@jest/globals';
import EmbedModal from '../EmbedModal';

jest.mock('../../Modal', () => ({
    __esModule: true,
    default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}));
jest.mock('../../../contexts/SettingsContext', () => ({
    useSettings: () => ({ prefix: 'free_library' }),
}));
jest.mock('../../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ notify: jest.fn() }),
}));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

test('the read-only shortcode field has an accessible name', () => {
    const host = document.createElement('div');
    document.body.append(host);
    const root = createRoot(host);
    try {
        act(() => root.render(<EmbedModal isOpen onClose={() => {}} itemId={12} />));
        const field = host.querySelector<HTMLInputElement>('input[readonly]');
        expect(field?.value).toBe('[free_library_item id="12"]');
        expect(field?.getAttribute('aria-label')).toBe('Item embed shortcode');
    } finally {
        act(() => root.unmount());
        host.remove();
    }
});
