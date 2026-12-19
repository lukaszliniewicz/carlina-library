import type {
    AdoptionConfirmationAny,
    AdoptionIssuedAction,
    AdoptionOperationAny,
    AdoptionStep,
    CataloguePageStage,
    ExposureChoice,
    PresetDescriptor,
} from './types';

export type AdoptionAction =
    | 'apply_visibility'
    | 'rollback_visibility'
    | 'apply_catalogue_page'
    | 'rollback_catalogue_page'
    | 'apply_role_capabilities'
    | 'rollback_role_capabilities';

export interface LocalAdoptionReview {
    operation_id: string;
    plan_fingerprint: string;
    preset_id: string;
    expected_journal_revision: number;
    expected_operation_revision: number;
    exposure_key: string;
}

export interface ConfirmationBinding extends LocalAdoptionReview {
    action: AdoptionAction;
    confirmation_token: string;
}

export interface RecoveryBinding extends LocalAdoptionReview {
    reason: string;
}

export const presetChoices = (preset: PresetDescriptor, choices: ExposureChoice): ExposureChoice =>
    preset.exposure_intent.kind === 'choice_required' ? choices : {};

const isExposureVisibility = (value: unknown): value is 'public' | 'members_only' =>
    value === 'public' || value === 'members_only';

export const completeExposureChoices = (
    preset: PresetDescriptor | null,
    choices: ExposureChoice,
): boolean => {
    if (!preset) return false;
    return (
        preset.exposure_intent.kind !== 'choice_required' ||
        (isExposureVisibility(choices.catalogue_visibility) &&
            isExposureVisibility(choices.access_visibility))
    );
};

export const exposureStep = (operation: AdoptionOperationAny) =>
    operation.steps.find((step) => step.step_id === 'exposure_visibility');

const cataloguePageCompensated = (
    page: Pick<CataloguePageStage, 'status' | 'rollback'> | null | undefined,
): boolean =>
    !page ||
    page.status === 'planned' ||
    page.status === 'rolled_back' ||
    page.rollback.status === 'rolled_back';

export const abandonEligible = (operation: AdoptionOperationAny): boolean => {
    const page = 'catalogue_page' in operation ? operation.catalogue_page : null;
    const role = 'role_capability' in operation ? operation.role_capability : null;
    return (
        ['previewed', 'confirmation_issued'].includes(operation.status) &&
        operation.rollback.status === 'not_available' &&
        operation.steps.every((step) => step.status === 'planned') &&
        (!page ||
            (page.status === 'planned' &&
                page.rollback.status === 'not_available' &&
                page.verification.status === 'not_started')) &&
        (!role || role.status === 'planned')
    );
};

export const operationStatusFromConfirmation = (
    confirmation: AdoptionConfirmationAny,
): AdoptionOperationAny => {
    const operation = { ...confirmation } as Partial<AdoptionConfirmationAny> &
        Record<string, unknown>;
    delete operation.confirmation_token;
    return operation as AdoptionOperationAny;
};

export const operationBindings = (
    operation: AdoptionOperationAny,
    exposureKey: string,
): LocalAdoptionReview => ({
    operation_id: operation.operation_id,
    plan_fingerprint: operation.plan_fingerprint,
    preset_id: operation.preset_id,
    expected_journal_revision: operation.journal_revision,
    expected_operation_revision: operation.operation_revision,
    exposure_key: exposureKey,
});

export const isSameOperationBinding = (
    operation: AdoptionOperationAny | null,
    binding: LocalAdoptionReview | null,
): boolean =>
    Boolean(
        operation &&
        binding &&
        operation.operation_id === binding.operation_id &&
        operation.plan_fingerprint === binding.plan_fingerprint &&
        operation.preset_id === binding.preset_id &&
        operation.journal_revision === binding.expected_journal_revision &&
        operation.operation_revision === binding.expected_operation_revision,
    );

/** Pure eligibility shared by confirmation handlers and preparation controls. */
export const confirmationActionEligible = (
    operation: AdoptionOperationAny,
    step: AdoptionStep | undefined,
    pageStage: CataloguePageStage | null | undefined,
    action: AdoptionAction,
    issuedAction: AdoptionIssuedAction | null,
): boolean => {
    if (!step) return false;
    const page = pageStage ?? undefined;
    const pageOperation =
        operation.command_version === 2 || operation.command_version === 3 ? operation : null;
    const roleStageAllowsPageApply =
        operation.command_version !== 3 ||
        ['verified', 'rolled_back'].includes(operation.role_capability.status);
    const rollbackPageReady =
        operation.command_version === 1 ||
        (page &&
            ((page.rollback.status === 'rolled_back' &&
                ['verified', 'rolled_back'].includes(page.status)) ||
                (page.status === 'planned' && page.rollback.status === 'not_available'))) ||
        (operation.command_version === 3 &&
            !page &&
            operation.role_capability.status === 'rolled_back');

    return action === 'apply_role_capabilities'
        ? operation.command_version === 3 &&
              (operation.status === 'awaiting_next_step' ||
                  (operation.status === 'confirmation_issued' &&
                      issuedAction === 'apply_role_capabilities')) &&
              operation.role_capability.status === 'planned' &&
              (!operation.catalogue_page ||
                  ['planned', 'verified', 'rolled_back'].includes(operation.catalogue_page.status))
        : action === 'rollback_role_capabilities'
          ? operation.command_version === 3 &&
            (operation.status === 'awaiting_next_step' ||
                (operation.status === 'confirmation_issued' &&
                    issuedAction === 'rollback_role_capabilities' &&
                    ['verified', 'planned'].includes(operation.role_capability.status))) &&
            ['verified', 'planned'].includes(operation.role_capability.status) &&
            cataloguePageCompensated(page)
          : action === 'apply_catalogue_page'
            ? pageOperation !== null &&
              page !== undefined &&
              roleStageAllowsPageApply &&
              (operation.status === 'awaiting_next_step' ||
                  (operation.status === 'confirmation_issued' && page.status === 'planned')) &&
              ['planned', 'failed'].includes(page.status) &&
              operation.rollback.status === 'available' &&
              page.rollback.status === 'not_available'
            : action === 'rollback_catalogue_page'
              ? pageOperation !== null &&
                page !== undefined &&
                (operation.status === 'awaiting_next_step' ||
                    (operation.status === 'confirmation_issued' && page.status === 'verified')) &&
                page.status === 'verified' &&
                page.rollback.status === 'available' &&
                operation.rollback.status === 'not_available'
              : action === 'apply_visibility'
                ? operation.command_version === 1 &&
                  (operation.status === 'previewed' ||
                      operation.status === 'awaiting_next_step' ||
                      operation.status === 'confirmation_issued') &&
                  (step.status === 'planned' || step.status === 'failed') &&
                  operation.rollback.status === 'not_available'
                : rollbackPageReady &&
                  (operation.status === 'awaiting_next_step' ||
                      (operation.status === 'confirmation_issued' &&
                          (operation.command_version !== 3 ||
                              issuedAction === 'rollback_visibility'))) &&
                  step.status === 'verified' &&
                  operation.rollback.status === 'available' &&
                  (operation.command_version !== 3 ||
                      operation.role_capability.status === 'rolled_back');
};
