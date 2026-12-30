import { expect, jest, test } from '@jest/globals';
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { MemoryRouter } from 'react-router-dom';
import { ItemHeader } from '../HeroSection';
import { readItemHeader } from '../itemHeader';
import fixture from '../../../../tests/fixtures/first-paint/header-credits.json';

// The server prints an item's credits before the application runs
// (free-library-first-paint.php, checked against the same file by
// tests/first-paint.test.php). The header the application then draws must
// name the same people, with the same role labels, linked where the server
// reserved a link's line.

jest.mock('react-router-dom', () => {
    const { TextEncoder } = jest.requireActual<typeof import('node:util')>('node:util');
    Object.assign(globalThis, { TextEncoder });
    return jest.requireActual('react-router-dom');
});

const controls = globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT?: boolean };

test.each(fixture.cases.map((entry) => [entry.item.title, entry] as const))(
    'the header draws the credits the server printed: %s',
    async (_title, entry) => {
        const original = controls.IS_REACT_ACT_ENVIRONMENT;
        controls.IS_REACT_ACT_ENVIRONMENT = true;
        const host = document.createElement('div');
        document.body.appendChild(host);
        const root = createRoot(host);
        await act(async () => {
            root.render(
                <MemoryRouter>
                    <ItemHeader header={readItemHeader(entry.item)} />
                </MemoryRouter>,
            );
        });
        const credits = [...host.querySelectorAll('h1 + div span.inline-flex')].map((row) => {
            const name = row.firstElementChild;
            const role = row.querySelector('span.italic')?.textContent ?? '';
            return [
                name?.textContent ?? '',
                role.replace(/^\((.*)\)$/, '$1'),
                name?.tagName === 'A',
            ];
        });
        expect(credits).toEqual(entry.credits);
        // Without credits the header prints the plain author line, as the server does.
        expect(
            entry.credits.length
                ? entry.fallback
                : host.querySelector('h1 + div')?.textContent?.trim(),
        ).toBe(entry.fallback);
        await act(async () => root.unmount());
        host.remove();
        if (original === undefined) delete controls.IS_REACT_ACT_ENVIRONMENT;
        else controls.IS_REACT_ACT_ENVIRONMENT = original;
    },
);

test('a sibling edition link keeps the share token the page was opened with', async () => {
    const original = controls.IS_REACT_ACT_ENVIRONMENT;
    controls.IS_REACT_ACT_ENVIRONMENT = true;
    window.history.replaceState(null, '', '/item/book/#share_token=collection-token');
    const host = document.createElement('div');
    document.body.appendChild(host);
    const root = createRoot(host);
    await act(async () => {
        root.render(
            <MemoryRouter>
                <ItemHeader
                    header={{
                        title: 'Book',
                        credits: [],
                        fallbackCredit: '',
                        editions: [
                            {
                                id: 2,
                                title: 'Buch',
                                label: 'German',
                                language: 'de',
                                target: '/item/buch/',
                            },
                        ],
                        isRecommendation: false,
                        isUnlisted: false,
                        kept: null,
                        editorial: null,
                        reason: '',
                        submitter: null,
                    }}
                />
            </MemoryRouter>,
        );
    });
    expect(host.querySelector('a[href="/item/buch/#share_token=collection-token"]')).not.toBeNull();
    await act(async () => root.unmount());
    host.remove();
    window.history.replaceState(null, '', '/');
    if (original === undefined) delete controls.IS_REACT_ACT_ENVIRONMENT;
    else controls.IS_REACT_ACT_ENVIRONMENT = original;
});
