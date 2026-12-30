/** What the library offers for spoken notes: language packs for this device (ADR-0234), and a server (ADR-0235). */
import { __, sprintf } from '@wordpress/i18n';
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

/** A server that writes down what somebody says. */
export interface SpeechServer {
    /** What this person agrees to: this server, and no other. The library compares it with each recording. */
    id: string;
    host: string;
    /** The most somebody can say in one go. */
    seconds: number;
}

/** The ways there are here. At least one of them. */
export interface SpeechWays {
    device: SpeechOffer | null;
    server: SpeechServer | null;
}

/** The most somebody can say in one go on their own device. */
export const MOST_SECONDS = 300;

/** Stands among the languages for the server, which finds out by itself what is spoken. */
export const BY_SERVER = 'server';

/** A site can forbid the microphone to its own pages. Browsers that obey such a header can be asked about it. */
export const siteForbidsMicrophone = (): boolean =>
    (
        document as Document & { featurePolicy?: { allowsFeature: (feature: string) => boolean } }
    ).featurePolicy?.allowsFeature('microphone') === false;

/** Whether the browser can listen. The microphone is there only under HTTPS and on localhost. */
const canListen = (): boolean =>
    typeof window !== 'undefined' &&
    window.isSecureContext &&
    typeof navigator.mediaDevices?.getUserMedia === 'function' &&
    !siteForbidsMicrophone() &&
    typeof AudioWorkletNode === 'function';

/** Whether it can write down by itself what it hears. */
const canWrite = (): boolean =>
    typeof Worker === 'function' &&
    typeof WebAssembly === 'object' &&
    typeof DecompressionStream === 'function';

/** What there is to speak with here, or null, and then there is no microphone in the note. */
export const speechHere = (): SpeechWays | null => {
    const { speech, speech_service: service } = window.freeLibrarySettings ?? {};
    const device = speech && speech.packs.length > 0 && canWrite() ? speech : null;
    const server = service ?? null;
    return (device || server) && canListen() ? { device, server } : null;
};

export const packFor = (offer: SpeechOffer, language: string): SpeechPack | undefined =>
    offer.packs.find((pack) => pack.languages.includes(language));

/** The languages somebody can speak, by name, and the server at the end. */
export const speechLanguages = ({
    device,
    server,
}: SpeechWays): Array<{ code: string; name: string }> => [
    ...(device?.packs ?? [])
        .flatMap((pack) => pack.languages)
        .map((code) => ({ code, name: getItemLanguageLabel(code) }))
        .sort((one, other) => one.name.localeCompare(other.name)),
    ...(server
        ? [
              {
                  code: BY_SERVER,
                  /* translators: %s: address of a server, such as speech.example.org. */
                  name: sprintf(__('Any language, by %s', 'free-library'), server.host),
              },
          ]
        : []),
];

const memory = () => `freeLibrarySpeechLanguage:${window.freeLibrarySettings?.user_id ?? 0}`;

const read = (key: string): string | null => {
    try {
        return window.localStorage.getItem(key);
    } catch {
        // Browser storage is optional.
        return null;
    }
};
const write = (key: string, value: string): void => {
    try {
        window.localStorage.setItem(key, value);
    } catch {
        // Browser storage is optional.
    }
};

/** What this person spoke here last, else the language of the page, else the server, else the first there is. */
export const usualLanguage = (ways: SpeechWays): string => {
    const languages = ways.device?.packs.flatMap((pack) => pack.languages) ?? [];
    const known = [...languages, ...(ways.server ? [BY_SERVER] : [])];
    const page = (document.documentElement.lang || '').toLowerCase().split(/[-_]/)[0] ?? '';
    return (
        [read(memory()), page, BY_SERVER].find((code) => !!code && known.includes(code)) ??
        known[0] ??
        'en'
    );
};

export const rememberLanguage = (language: string): void => write(memory(), language);

const agreement = () => `freeLibrarySpeechServer:${window.freeLibrarySettings?.user_id ?? 0}`;

/** Whether this person said on this device that what they say may go to this server. */
export const mayGoTo = (server: SpeechServer): boolean => read(agreement()) === server.id;

export const letGoTo = (server: SpeechServer): void => write(agreement(), server.id);

/** The library has another server than this page knew. Everything on the page goes by it from now on. */
export const nowOffers = (server: SpeechServer): void => {
    window.freeLibrarySettings.speech_service = server;
};
