import { __ } from '@wordpress/i18n';
import type { Step } from './answers';

/** What the short way asks in one page. */
export const quickName = (): string => __('Name and books', 'free-library');

/** What a question is called in the list of steps and among the answers. */
export const stepName = (step: Step): string =>
    ({
        kind: __('Library type', 'free-library'),
        audience: __('Who can see it', 'free-library'),
        name: __('Name', 'free-library'),
        books: __('Where the books are', 'free-library'),
        page: __('Catalogue page', 'free-library'),
        roles: __('Who looks after it', 'free-library'),
        apply: __('Check and apply', 'free-library'),
    })[step];
