/** One sentence for each way the server can refuse, with what to do about it. */
import { __ } from '@wordpress/i18n';
import type { SetupApiError } from '../types';

export function failureSentence(error: unknown): string {
    const { code, status, data } = (error ?? {}) as Partial<SetupApiError>;
    const http = status ?? data?.status;
    if (http === 401)
        return __('You were signed out. Sign in and load this page again.', 'free-library');
    if (http === 403)
        return __(
            'Only the administrator who began this setup can go on with it, and they have to be allowed to publish pages.',
            'free-library',
        );
    switch (code) {
        case 'free_library_setup_adoption_multisite_unsupported':
            return __(
                'The guided setup does not work in a network of sites. Use Settings instead.',
                'free-library',
            );
        case 'free_library_setup_adoption_operation_busy':
        case 'free_library_setup_busy':
            return __(
                'Another setup is under way, perhaps in another window. Load this page again.',
                'free-library',
            );
        case 'free_library_setup_adoption_option_precondition_conflict':
        case 'free_library_setup_adoption_rollback_drifted':
        case 'free_library_setup_adoption_catalogue_page_drifted':
        case 'free_library_setup_adoption_catalogue_page_precondition_conflict':
        case 'free_library_setup_adoption_catalogue_page_rollback_drifted':
        case 'free_library_setup_adoption_catalogue_page_unresolved':
        case 'free_library_setup_adoption_role_capability_drifted':
        case 'free_library_setup_adoption_state_drifted':
            return __(
                'Somebody changed these settings in the meantime. The advanced setup shows what is different.',
                'free-library',
            );
        default:
            return http === 409
                ? __(
                      'The setup changed in another window. What you see now is how it stands. Try again.',
                      'free-library',
                  )
                : __('That did not work. Try again in a moment.', 'free-library');
    }
}
