import { __ } from '@wordpress/i18n';

/** How sure the library is who somebody is. */
export const CERTAINTIES = ['printed', 'probable', 'confirmed'] as const;
export type Certainty = (typeof CERTAINTIES)[number];

export const readCertainty = (value: unknown): Certainty =>
    CERTAINTIES.find((each) => each === value) ?? 'printed';

export const certaintyLabel = (value: string): string =>
    ({
        printed: __('As printed', 'free-library'),
        probable: __('Probable', 'free-library'),
        confirmed: __('Confirmed', 'free-library'),
    })[value] ?? '';

/** Names of the registers, which are the same in every language. */
export const SCHEMES = ['viaf', 'wikidata', 'isni', 'orcid'] as const;
export type Scheme = (typeof SCHEMES)[number];

export const schemeLabel = (scheme: string): string =>
    ({ viaf: 'VIAF', wikidata: 'Wikidata', isni: 'ISNI', orcid: 'ORCID' })[scheme] ?? scheme;
