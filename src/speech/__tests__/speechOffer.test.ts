import { beforeEach, describe, expect, it } from '@jest/globals';
import {
    canSpeakHere,
    packFor,
    rememberLanguage,
    speechHere,
    speechLanguages,
    usualLanguage,
} from '../speechOffer';
import type { SpeechOffer } from '../speechOffer';

const offer: SpeechOffer = {
    detector: { url: '/d.bin', bytes: 1 },
    packs: [
        { id: 'fr-de', url: '/a.bin', bytes: 2, languages: ['de', 'fr'] },
        { id: 'pl-cs-sk', url: '/b.bin', bytes: 3, languages: ['pl', 'cs', 'sk'] },
    ],
};

const settings = (speech: SpeechOffer | null, user = 7) => {
    window.freeLibrarySettings = {
        speech,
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
        expect(speechLanguages(offer).map(({ code }) => code)).toHaveLength(5);
    });

    it('starts with the language of the page and then keeps what somebody chose', () => {
        expect(usualLanguage(offer)).toBe('pl');
        rememberLanguage('fr');
        expect(usualLanguage(offer)).toBe('fr');
    });

    it('keeps the choice of one person from the next on the same device', () => {
        rememberLanguage('fr');
        settings(offer, 8);
        expect(usualLanguage(offer)).toBe('pl');
    });

    it('does not offer a language that has gone', () => {
        rememberLanguage('ja');
        document.documentElement.lang = 'hu';
        expect(usualLanguage(offer)).toBe('de');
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
        expect(canSpeakHere()).toBe(true);
        expect(speechHere()).toBe(offer);
        Object.assign(document, { featurePolicy: { allowsFeature: () => false } });
        expect(speechHere()).toBeNull();
    });
});
