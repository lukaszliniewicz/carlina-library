import { expect, it } from '@jest/globals';
import { readSessionHeaders } from '../editorSession';

it.each(['', 'synthetic-expired-public-nonce'])(
    'omits anonymous cookie credentials, including %p',
    (nonce) => {
        expect(readSessionHeaders({ isLoggedIn: false, nonce })).toEqual({});
    },
);

it.each(['synthetic-captured-principal-nonce', ''])(
    'retains the exact authenticated nonce %p without an anonymous fallback',
    (nonce) => {
        expect(readSessionHeaders({ isLoggedIn: true, nonce })).toEqual({ 'X-WP-Nonce': nonce });
    },
);
