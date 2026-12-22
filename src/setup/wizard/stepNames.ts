import { __ } from '@wordpress/i18n';
import type { Step } from './answers';

/** What a question is called in the list of steps and among the answers. */
export const stepName = (step: Step): string =>
    ({
        kind: __('Kind of library', 'free-library'),
        audience: __('Who can see it', 'free-library'),
        name: __('Name', 'free-library'),
        books: __('Where the books are', 'free-library'),
        page: __('Catalogue page', 'free-library'),
        roles: __('Who looks after it', 'free-library'),
        apply: __('Check and apply', 'free-library'),
    })[step];
