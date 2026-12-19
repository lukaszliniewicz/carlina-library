import { __ } from '@wordpress/i18n';
import type { AdoptionDriftReason, SetupApiError } from './types';

export const isSetupConflict = (error: unknown): boolean => {
    const candidate = error as SetupApiError | null;
    const status = candidate?.status ?? candidate?.data?.status;
    return status === 409 || candidate?.code === 'free_library_setup_revision_conflict';
};

export const isPublicPresentationConflict = (error: unknown): boolean => {
    const candidate = error as SetupApiError | null;
    const status = candidate?.status ?? candidate?.data?.status;
    return (
        status === 409 || candidate?.code === 'free_library_public_presentation_revision_conflict'
    );
};

const errorCode = (error: unknown): string | undefined => {
    const candidate = error as SetupApiError | null;
    return candidate?.code;
};

export const isAdoptionRevisionConflict = (error: unknown): boolean =>
    errorCode(error) === 'free_library_setup_adoption_setup_revision_conflict';

export const isAdoptionOperationBusy = (error: unknown): boolean =>
    errorCode(error) === 'free_library_setup_adoption_operation_busy';

export const isAdoptionConflict = (error: unknown): boolean => {
    const candidate = error as SetupApiError | null;
    const status = candidate?.status ?? candidate?.data?.status;
    return status === 409 || isAdoptionOperationBusy(error) || isAdoptionRevisionConflict(error);
};

export const adoptionDriftReason = (error: unknown): AdoptionDriftReason | null => {
    const code = errorCode(error);
    if (code === 'free_library_setup_adoption_state_drifted') {
        return 'state_drifted';
    }
    if (code === 'free_library_setup_adoption_option_precondition_conflict') {
        return 'option_precondition_conflict';
    }
    if (code === 'free_library_setup_adoption_rollback_drifted') {
        return 'rollback_drifted';
    }
    if (code === 'free_library_setup_adoption_catalogue_page_drifted') {
        return 'catalogue_page_drifted';
    }
    if (code === 'free_library_setup_adoption_catalogue_page_precondition_conflict') {
        return 'catalogue_page_precondition_conflict';
    }
    if (code === 'free_library_setup_adoption_catalogue_page_rollback_drifted') {
        return 'catalogue_page_rollback_drifted';
    }
    if (code === 'free_library_setup_adoption_catalogue_page_unresolved') {
        return 'catalogue_page_unresolved';
    }
    if (code === 'free_library_setup_adoption_role_capability_drifted') {
        return 'role_capability_drifted';
    }
    return null;
};

export const isAdoptionDriftNotProven = (error: unknown): boolean =>
    errorCode(error) === 'free_library_setup_adoption_drift_not_proven';

export const adoptionErrorMessage = (
    error: unknown,
    operation:
        | 'status'
        | 'preview'
        | 'confirm'
        | 'apply'
        | 'rollback'
        | 'archive'
        | 'abandon'
        | 'finalize'
        | 'role_candidates'
        | 'role_prepare',
): string => {
    const candidate = error as SetupApiError | null;
    const status = candidate?.status ?? candidate?.data?.status;
    const code = errorCode(error);
    if (status === 401 || status === 403) {
        return __('You are not allowed to manage adoption previews on this site.', 'free-library');
    }
    if (code === 'free_library_setup_adoption_setup_revision_conflict') {
        return __(
            'The setup state changed. It was reloaded; refresh the exposure preview before trying again.',
            'free-library',
        );
    }
    if (code === 'free_library_setup_adoption_operation_busy') {
        return __(
            'Another adoption preview is active. Refresh its status before trying again.',
            'free-library',
        );
    }
    if (code === 'free_library_setup_adoption_multisite_unsupported') {
        return __(
            'Adoption previews are not available on multisite installations.',
            'free-library',
        );
    }
    if (code === 'free_library_setup_adoption_role_capability_drifted') {
        return __(
            'The selected role capabilities changed outside this preview. Review the drift and archive this preview before starting again.',
            'free-library',
        );
    }
    if (adoptionDriftReason(error)) {
        return __(
            'The visibility settings changed outside this preview. Review the drift and archive this preview before starting again.',
            'free-library',
        );
    }
    if (code === 'free_library_setup_adoption_drift_not_proven') {
        return __(
            'The server checked this preview and found no proven drift. Nothing was archived; refresh the status before continuing.',
            'free-library',
        );
    }
    if (operation === 'archive') {
        return __(
            'The drifted preview could not be archived. Refresh its status before trying again.',
            'free-library',
        );
    }
    if (operation === 'abandon') {
        return __(
            'The preview could not be abandoned. Refresh its status before trying again; nothing was applied.',
            'free-library',
        );
    }
    if (operation === 'finalize') {
        return __(
            'The adoption record could not be finalized. Refresh its status and review the operation; its rollback and recovery controls remain available when the server can prove them.',
            'free-library',
        );
    }
    if (operation === 'confirm') {
        return __(
            'The one-time adoption confirmation could not be prepared. Refresh the preview and try again.',
            'free-library',
        );
    }
    if (operation === 'role_candidates') {
        return __(
            'The available roles could not be verified. Refresh the adoption status and try again.',
            'free-library',
        );
    }
    if (operation === 'role_prepare') {
        return __(
            'The role and capability stage could not be prepared. Refresh the adoption status and review the operation.',
            'free-library',
        );
    }
    if (operation === 'apply' || operation === 'rollback') {
        return __(
            'The requested adoption stage could not be completed. Refresh the adoption status and review the operation.',
            'free-library',
        );
    }
    if (operation === 'status') {
        return __(
            'The adoption preview status could not be loaded. Retry the status check.',
            'free-library',
        );
    }
    return __(
        'The adoption preview could not be created. Review the exposure preview and try again.',
        'free-library',
    );
};

export const cataloguePageErrorMessage = (
    error: unknown,
    operation: 'candidates' | 'prepare' | 'apply' | 'rollback' | 'resume',
): string => {
    const candidate = error as SetupApiError | null;
    const status = candidate?.status ?? candidate?.data?.status;
    const code = errorCode(error);
    if (status === 401 || status === 403) {
        return __('You are not allowed to manage the catalogue page on this site.', 'free-library');
    }
    if (code === 'free_library_setup_adoption_operation_busy') {
        return __(
            'Another adoption action is active. Refresh the adoption status before trying again.',
            'free-library',
        );
    }
    if (
        code === 'free_library_setup_adoption_catalogue_page_drifted' ||
        code === 'free_library_setup_adoption_catalogue_page_precondition_conflict' ||
        code === 'free_library_setup_adoption_catalogue_page_rollback_drifted' ||
        code === 'free_library_setup_adoption_catalogue_page_unresolved'
    ) {
        return __(
            'The recorded catalogue page no longer matches the reviewed state. Review the drift and archive this preview before starting again.',
            'free-library',
        );
    }
    if (code === 'free_library_setup_adoption_catalogue_page_write_unverified') {
        return __(
            'The catalogue page change could not be verified. Refresh the adoption status and review the operation.',
            'free-library',
        );
    }
    if (operation === 'candidates') {
        return __(
            'Eligible catalogue pages could not be loaded. Use Retry to load them again.',
            'free-library',
        );
    }
    if (operation === 'prepare') {
        return __(
            'The catalogue page choice could not be prepared. Refresh the adoption status and try again.',
            'free-library',
        );
    }
    if (operation === 'resume') {
        return __(
            'The interrupted catalogue page change could not be resumed. Refresh the adoption status and review the operation.',
            'free-library',
        );
    }
    return __(
        'The catalogue page change could not be completed. Refresh the adoption status and review the operation.',
        'free-library',
    );
};

export const setupErrorMessage = (
    error: unknown,
    operation: 'load' | 'save' | 'preview',
): string => {
    const candidate = error as SetupApiError | null;
    const status = candidate?.status ?? candidate?.data?.status;
    if (status === 401 || status === 403)
        return __('You are not allowed to manage setup on this site.', 'free-library');
    if (isSetupConflict(error))
        return __(
            'The setup state changed in another session. The current revision was reloaded; review your draft and retry.',
            'free-library',
        );
    if (operation === 'preview')
        return __(
            'The exposure preview could not be loaded. Review the selection and try again.',
            'free-library',
        );
    if (operation === 'save')
        return __(
            'The installation identity could not be saved. Review the fields and try again.',
            'free-library',
        );
    return __(
        'The setup assistant could not load the current configuration. Please retry.',
        'free-library',
    );
};

export const publicPresentationErrorMessage = (
    error: unknown,
    operation: 'load' | 'save',
): string => {
    const candidate = error as SetupApiError | null;
    const status = candidate?.status ?? candidate?.data?.status;
    if (status === 401 || status === 403) {
        return __(
            'You are not allowed to manage public catalogue copy on this site.',
            'free-library',
        );
    }
    if (isPublicPresentationConflict(error)) {
        return __(
            'The public catalogue copy changed in another session. The current revision was reloaded; review your draft and retry.',
            'free-library',
        );
    }
    if (operation === 'save') {
        return __(
            'The public catalogue copy could not be saved. Review the fields and try again.',
            'free-library',
        );
    }
    return __(
        'The setup assistant could not load the public catalogue copy. Please retry.',
        'free-library',
    );
};
