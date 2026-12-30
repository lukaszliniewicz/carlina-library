import { beforeEach, describe, expect, it } from '@jest/globals';
import {
    letGoTo,
    mayGoTo,
    packFor,
    rememberLanguage,
    speechHere,
    speechLanguages,
    usualLanguage,
} from '../speechOffer';
import type { SpeechOffer, SpeechServer, SpeechWays } from '../speechOffer';

const offer: SpeechOffer = {
    detector: { url: '/d.bin', bytes: 1 },
    packs: [
        { id: 'fr-de', url: '/a.bin', bytes: 2, languages: ['de', 'fr'] },
        { id: 'pl-cs-sk', url: '/b.bin', bytes: 3, languages: ['pl', 'cs', 'sk'] },
    ],
};

const server: SpeechServer = { id: 'a1', host: 'speech.example.org', seconds: 120 };
const device: SpeechWays = { device: offer, server: null };

const settings = (speech: SpeechOffer | null, user = 7, service: SpeechServer | null = null) => {
    window.freeLibrarySettings = {
        speech,
        speech_service: service,
        user_id: user,
    } as unknown as typeof window.freeLibrarySettings;
};

describe('what there is to speak with', () => {
    beforeEach(() => {
        window.localStorage.clear();
        document.documentElement.lang = 'pl-PL';
        settings(offer);
    });

    it('finds the pack of a language, and names the languages', () => {
        expect(packFor(offer, 'fr')?.id).toBe('fr-de');
        expect(packFor(offer, 'ja')).toBeUndefined();
        expect(speechLanguages(device).map(({ code }) => code)).toHaveLength(5);
    });

    it('starts with the language of the page and then keeps what somebody chose', () => {
        expect(usualLanguage(device)).toBe('pl');
        rememberLanguage('fr');
        expect(usualLanguage(device)).toBe('fr');
    });

    it('keeps the choice of one person from the next on the same device', () => {
        rememberLanguage('fr');
        settings(offer, 8);
        expect(usualLanguage(device)).toBe('pl');
    });

    it('does not offer a language that has gone', () => {
        rememberLanguage('ja');
        document.documentElement.lang = 'hu';
        expect(usualLanguage(device)).toBe('de');
    });

    it('names the server after the languages, and takes it where the page has another one', () => {
        const both: SpeechWays = { device: offer, server };
        expect(speechLanguages(both).at(-1)).toEqual({
            code: 'server',
            name: 'Any language, by speech.example.org',
        });
        expect(usualLanguage(both)).toBe('pl');
        document.documentElement.lang = 'hu';
        expect(usualLanguage(both)).toBe('server');
        expect(usualLanguage({ device: null, server })).toBe('server');
    });

    it('asks each person on each device, and again for another server', () => {
        expect(mayGoTo(server)).toBe(false);
        letGoTo(server);
        expect(mayGoTo(server)).toBe(true);
        // The same name can stand for another port, or for a way that is not encrypted.
        expect(mayGoTo({ ...server, id: 'b2' })).toBe(false);
        settings(offer, 8, server);
        expect(mayGoTo(server)).toBe(false);
    });

    it('offers nothing where the browser gives no microphone', () => {
        expect(speechHere()).toBeNull();
    });

    it('offers nothing where the site forbids it to its pages', () => {
        const something = () => undefined;
        Object.assign(window, {
            isSecureContext: true,
            AudioWorkletNode: something,
            Worker: something,
            DecompressionStream: something,
        });
        Object.assign(navigator, { mediaDevices: { getUserMedia: something } });
        expect(speechHere()).toEqual({ device: offer, server: null });
        settings(offer, 7, server);
        expect(speechHere()).toEqual({ device: offer, server });
        settings(null, 7, server);
        expect(speechHere()).toEqual({ device: null, server });
        settings(null);
        expect(speechHere()).toBeNull();
        // A browser that can listen, but not write by itself.
        Object.assign(window, { DecompressionStream: undefined });
        settings(offer, 7, server);
        expect(speechHere()).toEqual({ device: null, server });
        Object.assign(document, { featurePolicy: { allowsFeature: () => false } });
        expect(speechHere()).toBeNull();
    });
});
