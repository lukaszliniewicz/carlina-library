/** What the library offers for spoken notes (ADR-0234): the packs an administrator fetched, and their languages. */
import { getItemLanguageLabel } from '../components/item-view/languagePresentation';

export interface SpeechFile {
    url: string;
    bytes: number;
}

export interface SpeechPack extends SpeechFile {
    id: string;
    languages: string[];
}

export interface SpeechOffer {
    /** Finds speech in a recording; goes with every pack. */
    detector: SpeechFile;
    packs: SpeechPack[];
}

/** The most somebody can say in one go. */
export const MOST_SECONDS = 300;

/** A site can forbid the microphone to its own pages. Browsers that obey such a header can be asked about it. */
export const siteForbidsMicrophone = (): boolean =>
    (
        document as Document & { featurePolicy?: { allowsFeature: (feature: string) => boolean } }
    ).featurePolicy?.allowsFeature('microphone') === false;

/** Everything this needs of a browser. The microphone is there only under HTTPS and on localhost. */
export const canSpeakHere = (): boolean =>
    typeof window !== 'undefined' &&
    window.isSecureContext &&
    typeof navigator.mediaDevices?.getUserMedia === 'function' &&
    !siteForbidsMicrophone() &&
    typeof AudioWorkletNode === 'function' &&
    typeof Worker === 'function' &&
    typeof WebAssembly === 'object' &&
    typeof DecompressionStream === 'function';

/** What there is to speak with here, or null, and then there is no microphone in the note. */
export const speechHere = (): SpeechOffer | null => {
    const offer = window.freeLibrarySettings?.speech;
    return offer && offer.packs.length > 0 && canSpeakHere() ? offer : null;
};

export const packFor = (offer: SpeechOffer, language: string): SpeechPack | undefined =>
    offer.packs.find((pack) => pack.languages.includes(language));

/** The languages somebody can speak, by name. */
export const speechLanguages = (offer: SpeechOffer): Array<{ code: string; name: string }> =>
    offer.packs
        .flatMap((pack) => pack.languages)
        .map((code) => ({ code, name: getItemLanguageLabel(code) }))
        .sort((one, other) => one.name.localeCompare(other.name));

const memory = () => `freeLibrarySpeechLanguage:${window.freeLibrarySettings?.user_id ?? 0}`;

/** What this person spoke here last, else the language of the page, else the first there is. */
export const usualLanguage = (offer: SpeechOffer): string => {
    const known = offer.packs.flatMap((pack) => pack.languages);
    let last: string | null = null;
    try {
        last = window.localStorage.getItem(memory());
    } catch {
        // Browser storage is optional.
    }
    const page = (document.documentElement.lang || '').toLowerCase().split(/[-_]/)[0] ?? '';
    return [last, page].find((code) => !!code && known.includes(code)) ?? known[0] ?? 'en';
};

export const rememberLanguage = (language: string): void => {
    try {
        window.localStorage.setItem(memory(), language);
    } catch {
        // Browser storage is optional.
    }
};
