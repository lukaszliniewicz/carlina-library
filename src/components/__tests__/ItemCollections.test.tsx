import { act, type AnchorHTMLAttributes } from 'react';
import { createRoot } from 'react-dom/client';
import { describe, expect, test, jest } from '@jest/globals';
import ItemCollections from '../item-view/ItemCollections';

jest.mock('react-router-dom', () => ({
    Link: ({ to, children, ...rest }: AnchorHTMLAttributes<HTMLAnchorElement> & { to: string }) => (
        <a href={to} {...rest}>
            {children}
        </a>
    ),
}));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

describe('authorized item collection navigation', () => {
    test.each([
        null,
        {},
        true,
        'collections',
        [null],
        [{ id: 2, title: {}, slug: 'bad', visibility: 'private' }],
        [
            {
                id: 2,
                title: 'Name',
                slug: 'bad',
                visibility: 'private',
                requires_share_token: 'true',
            },
        ],
    ])(
        'withholds malformed membership navigation without a render failure: %p',
        async (collections) => {
            const host = document.createElement('div');
            const root = createRoot(host);
            await act(async () => root.render(<ItemCollections collections={collections} />));
            expect(host.querySelector('section')).toBeNull();
            await act(async () => root.unmount());
        },
    );
    test('only the token-dependent collection receives the current bearer', async () => {
        const host = document.createElement('div');
        const root = createRoot(host);
        const collections = [
            { id: 1, title: 'Public reading', slug: 'public', visibility: 'public' as const },
            { id: 2, title: 'My private reading', slug: 'owned', visibility: 'private' as const },
            {
                id: 3,
                title: 'Shared reading',
                slug: 'shared',
                visibility: 'private' as const,
                requires_share_token: true,
            },
        ];
        await act(async () =>
            root.render(
                <ItemCollections collections={collections} shareToken="only-this-collection" />,
            ),
        );
        expect(
            Array.from(host.querySelectorAll('a')).map((link) => link.getAttribute('href')),
        ).toEqual([
            '/collection/public',
            '/collection/owned',
            '/collection/shared#share_token=only-this-collection',
        ]);
        expect(host.textContent).toContain('Private');
        await act(async () => root.render(<ItemCollections collections={collections} />));
        expect(host.querySelectorAll('a')).toHaveLength(2);
        await act(async () => root.render(<ItemCollections />));
        expect(host.querySelector('section')).toBeNull();
        await act(async () => root.unmount());
    });
});
