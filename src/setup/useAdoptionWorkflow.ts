import { useCallback, useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import type { NotificationsContextValue } from '../contexts/NotificationsContext';
import {
    adoptionDriftReason,
    adoptionErrorMessage,
    adoptionFinalizationOutcome,
    cataloguePageErrorMessage,
    isAdoptionConflict,
    isAdoptionDriftNotProven,
    isAdoptionOperationBusy,
    isAdoptionRevisionConflict,
    setupErrorMessage,
    validateAdoptionAbandonResult,
    validateAdoptionConfirmation,
    validateAdoptionFinalizeResult,
    validateAdoptionOperation,
    validateAdoptionStatus,
    validateExposurePreview,
    validateSetupState,
    type AbandonAdoptionCommand,
    type AdoptionConfirmationCommand,
    type AdoptionFinalizeCommand,
    type AdoptionOperationAny,
    type AdoptionPageExecutionCommand,
    type AdoptionPagePreparationCommand,
    type AdoptionPreviewCommand,
    type AdoptionRoleExecutionCommand,
    type AdoptionRolePreparationCommand,
    type AdoptionStatus,
    type AdoptionVisibilityCommand,
    type ArchiveDriftedAdoptionCommand,
    type CataloguePageChoice,
    type ExposureChoice,
    type ExposurePreview,
    type PresetDescriptor,
    type PresetSchema,
    type ResumeCataloguePageCommand,
    type ResumeRoleCapabilitiesCommand,
    type ResumeVisibilityCommand,
    type SetupApiClient,
    type SetupState,
} from './types';
import { useAdoptionCandidates } from './useAdoptionCandidates';
import {
    abandonEligible,
    completeExposureChoices,
    confirmationActionEligible,
    exposureStep,
    isSameOperationBinding,
    operationBindings,
    operationStatusFromConfirmation,
    presetChoices,
    type AdoptionAction,
    type ConfirmationBinding,
    type LocalAdoptionReview,
    type RecoveryBinding,
} from './adoptionEligibility';

type PreviewStatus = 'idle' | 'loading' | 'ready' | 'error';

type AdoptionRequestStatus = 'idle' | 'loading' | 'error';

interface AdoptionStatusRequestResult {
    generation: number;
    stale: boolean;
    status: AdoptionStatus | null;
}

interface AdoptionWorkflowOptions {
    client: SetupApiClient;
    isCurrent: () => boolean;
    state: SetupState | null;
    presets: PresetSchema | null;
    setState: (state: SetupState) => void;
    notify: NotificationsContextValue['notify'];
    requestConfirmation: NotificationsContextValue['confirm'];
}

/** Own adoption preview, review, confirmations and recovery under the current management lifetime. */
export function useAdoptionWorkflow({
    client,
    isCurrent,
    state,
    presets,
    setState,
    notify,
    requestConfirmation,
}: AdoptionWorkflowOptions) {
    const [previewStatus, setPreviewStatus] = useState<PreviewStatus>('idle');

    const [selectedPresetId, setSelectedPresetId] = useState('');

    const [exposureChoices, setExposureChoices] = useState<ExposureChoice>({});

    const [preview, setPreview] = useState<ExposurePreview | null>(null);

    const [adoptionStatus, setAdoptionStatus] = useState<AdoptionStatus | null>(null);

    const [adoptionRequestStatus, setAdoptionRequestStatus] =
        useState<AdoptionRequestStatus>('idle');

    const [adoptionStatusLoading, setAdoptionStatusLoading] = useState(false);

    const [adoptionErrorText, setAdoptionErrorText] = useState('');

    const [adoptionResult, setAdoptionResult] = useState<AdoptionOperationAny | null>(null);

    const [cataloguePageChoice, setCataloguePageChoice] = useState<CataloguePageChoice>({
        kind: 'preserve_current',
    });

    const [adoptionFeedbackRevision, setAdoptionFeedbackRevision] = useState(0);

    const [exposureRefreshRequired, setExposureRefreshRequired] = useState(false);

    const [previewErrorMessage, setPreviewErrorMessage] = useState('');

    const [, setAdoptionControlsRevision] = useState(0);

    const previewRequest = useRef(0);

    const adoptionRequest = useRef(0);

    const adoptionStatusRequest = useRef(0);

    const adoptionFeedbackRef = useRef<HTMLDivElement | null>(null);

    const adoptionFocusPending = useRef(false);

    const localReviewRef = useRef<LocalAdoptionReview | null>(null);

    const roleReviewRef = useRef<LocalAdoptionReview | null>(null);

    const confirmationRef = useRef<ConfirmationBinding | null>(null);

    const recoveryRef = useRef<RecoveryBinding | null>(null);

    const touchAdoptionControls = useCallback(
        () => setAdoptionControlsRevision((current) => current + 1),
        [],
    );

    const clearConfirmation = useCallback(() => {
        confirmationRef.current = null;
        touchAdoptionControls();
    }, [touchAdoptionControls]);

    const clearLocalReview = useCallback(() => {
        localReviewRef.current = null;
        roleReviewRef.current = null;
        confirmationRef.current = null;
        recoveryRef.current = null;
        touchAdoptionControls();
    }, [touchAdoptionControls]);

    const clearRecovery = useCallback(() => {
        recoveryRef.current = null;
        touchAdoptionControls();
    }, [touchAdoptionControls]);

    useEffect(() => {
        if (!adoptionFocusPending.current) return;
        adoptionFocusPending.current = false;
        adoptionFeedbackRef.current?.focus();
    }, [adoptionFeedbackRevision, adoptionStatus, adoptionErrorText, adoptionResult]);

    useEffect(
        () => () => {
            localReviewRef.current = null;
            confirmationRef.current = null;
            recoveryRef.current = null;
        },
        [],
    );

    const requestAdoptionStatus = useCallback(async (): Promise<AdoptionStatusRequestResult> => {
        const generation = ++adoptionStatusRequest.current;
        if (!isCurrent()) return { generation, stale: true, status: null };
        setAdoptionStatusLoading(true);
        try {
            const rawStatus = await client.getAdoptionStatus();
            if (!isCurrent() || generation !== adoptionStatusRequest.current) {
                return { generation, stale: true, status: null };
            }
            const nextStatus = validateAdoptionStatus(rawStatus);
            if (!nextStatus) throw { code: 'free_library_setup_invalid_response' };
            return { generation, stale: false, status: nextStatus };
        } catch (error) {
            if (!isCurrent() || generation !== adoptionStatusRequest.current) {
                return { generation, stale: true, status: null };
            }
            throw error;
        } finally {
            if (isCurrent() && generation === adoptionStatusRequest.current) {
                setAdoptionStatusLoading(false);
            }
        }
    }, [client, isCurrent]);

    const selectedPreset = useMemo<PresetDescriptor | null>(() => {
        if (!presets || !selectedPresetId) return null;
        return presets.presets[selectedPresetId] || null;
    }, [presets, selectedPresetId]);

    useEffect(() => {
        if (!isCurrent()) return undefined;
        if (exposureRefreshRequired) {
            previewRequest.current += 1;
            setPreview(null);
            setPreviewStatus('idle');
            setPreviewErrorMessage('');
            return undefined;
        }
        if (!selectedPreset) {
            previewRequest.current += 1;
            setPreview(null);
            setPreviewStatus('idle');
            setPreviewErrorMessage('');
            return undefined;
        }
        if (!completeExposureChoices(selectedPreset, exposureChoices)) {
            previewRequest.current += 1;
            setPreview(null);
            setPreviewStatus('idle');
            setPreviewErrorMessage('');
            return undefined;
        }

        const requestNumber = ++previewRequest.current;
        setPreviewStatus('loading');
        setPreview(null);
        setAdoptionResult(null);
        setPreviewErrorMessage('');
        const choices = presetChoices(selectedPreset, exposureChoices);
        void client
            .previewExposure(selectedPreset.preset_id, choices)
            .then((rawPreview) => {
                if (!isCurrent() || requestNumber !== previewRequest.current) return;
                const nextPreview = validateExposurePreview(rawPreview);
                if (!nextPreview) {
                    setPreviewStatus('error');
                    setPreviewErrorMessage(
                        __('The exposure preview response could not be verified.', 'free-library'),
                    );
                    return;
                }
                if (!nextPreview.preview_ready) {
                    setPreviewStatus('error');
                    setPreviewErrorMessage(
                        __(
                            'This preset does not have a valid exposure preview for the selected choices.',
                            'free-library',
                        ),
                    );
                    return;
                }
                setPreview(nextPreview);
                setPreviewStatus('ready');
                setAdoptionErrorText('');
                setAdoptionRequestStatus('idle');
            })
            .catch((error: unknown) => {
                if (!isCurrent() || requestNumber !== previewRequest.current) return;
                setPreviewStatus('error');
                const message = setupErrorMessage(error, 'preview');
                setPreviewErrorMessage(message);
                notify(message, { kind: 'error' });
            });

        return undefined;
    }, [client, exposureChoices, exposureRefreshRequired, notify, selectedPreset, isCurrent]);

    const focusAdoptionFeedback = () => {
        adoptionFocusPending.current = true;
        setAdoptionFeedbackRevision((current) => current + 1);
    };

    const refreshAdoptionStatus = useCallback(
        async (focus = false) => {
            if (!isCurrent()) return;
            clearConfirmation();
            const pendingStatus = requestAdoptionStatus();
            const generation = adoptionStatusRequest.current;
            try {
                const result = await pendingStatus;
                if (
                    !isCurrent() ||
                    generation !== adoptionStatusRequest.current ||
                    result.stale ||
                    !result.status
                )
                    return;
                const nextActive = result.status.active_operation;
                const currentActive = adoptionStatus?.active_operation || null;
                if (
                    localReviewRef.current &&
                    currentActive &&
                    (nextActive === null ||
                        !isSameOperationBinding(nextActive, localReviewRef.current))
                ) {
                    clearLocalReview();
                }
                setAdoptionStatus(result.status);
                setAdoptionErrorText('');
                if (focus) focusAdoptionFeedback();
            } catch (error) {
                if (!isCurrent() || generation !== adoptionStatusRequest.current) return;
                const message = adoptionErrorMessage(error, 'status');
                setAdoptionErrorText(message);
                notify(message, { kind: 'error' });
                if (focus) focusAdoptionFeedback();
            }
        },
        [
            adoptionStatus?.active_operation,
            clearConfirmation,
            clearLocalReview,
            notify,
            requestAdoptionStatus,
            isCurrent,
        ],
    );

    const currentAdoptionOperation = useMemo(
        () => adoptionStatus?.active_operation || adoptionResult,
        [adoptionResult, adoptionStatus],
    );

    const currentExposureKey = useMemo(
        () =>
            JSON.stringify({
                access_visibility: exposureChoices.access_visibility || null,
                catalogue_visibility: exposureChoices.catalogue_visibility || null,
                exposure_target: preview?.exposure_target || null,
                preset_id: selectedPresetId || null,
            }),
        [
            exposureChoices.access_visibility,
            exposureChoices.catalogue_visibility,
            preview?.exposure_target,
            selectedPresetId,
        ],
    );

    const localReviewMatches = Boolean(
        currentAdoptionOperation &&
        localReviewRef.current &&
        localReviewRef.current.exposure_key === currentExposureKey &&
        isSameOperationBinding(currentAdoptionOperation, localReviewRef.current),
    );

    const visibility = currentAdoptionOperation
        ? exposureStep(currentAdoptionOperation)
        : undefined;

    const confirmation = confirmationRef.current;

    const confirmationMatches = Boolean(
        confirmation &&
        currentAdoptionOperation &&
        localReviewMatches &&
        confirmation.exposure_key === currentExposureKey &&
        confirmation.operation_id === currentAdoptionOperation.operation_id &&
        confirmation.plan_fingerprint === currentAdoptionOperation.plan_fingerprint &&
        confirmation.expected_journal_revision === currentAdoptionOperation.journal_revision &&
        confirmation.expected_operation_revision === currentAdoptionOperation.operation_revision,
    );

    const recovery = recoveryRef.current;

    const recoveryMatches = Boolean(
        recovery &&
        currentAdoptionOperation &&
        recovery.exposure_key === currentExposureKey &&
        isSameOperationBinding(currentAdoptionOperation, recovery),
    );

    const roleReviewMatches = Boolean(
        currentAdoptionOperation &&
        roleReviewRef.current &&
        roleReviewRef.current.exposure_key === currentExposureKey &&
        isSameOperationBinding(currentAdoptionOperation, roleReviewRef.current),
    );

    const roleCapabilityStage =
        currentAdoptionOperation?.command_version === 3
            ? currentAdoptionOperation.role_capability
            : null;

    const cataloguePage =
        currentAdoptionOperation?.command_version === 2 ||
        currentAdoptionOperation?.command_version === 3
            ? currentAdoptionOperation.catalogue_page
            : null;

    const activeCataloguePage =
        adoptionStatus?.active_operation?.command_version === 2 ||
        adoptionStatus?.active_operation?.command_version === 3
            ? adoptionStatus.active_operation.catalogue_page
            : null;

    const cataloguePageStep = currentAdoptionOperation?.steps.find(
        (step) => step.step_id === 'catalogue_page_configuration',
    );

    const cataloguePageStageAvailable = Boolean(
        currentAdoptionOperation &&
        (currentAdoptionOperation.command_version === 1 ||
            (currentAdoptionOperation.command_version === 3 &&
                !currentAdoptionOperation.catalogue_page &&
                ['verified', 'rolled_back'].includes(
                    currentAdoptionOperation.role_capability.status,
                ))) &&
        currentAdoptionOperation.status === 'awaiting_next_step' &&
        visibility?.status === 'verified' &&
        currentAdoptionOperation.verification.status === 'verified' &&
        currentAdoptionOperation.rollback.status === 'available' &&
        cataloguePageStep?.status === 'planned',
    );

    const roleCapabilityStageAvailable = Boolean(
        currentAdoptionOperation &&
        [1, 2].includes(currentAdoptionOperation.command_version) &&
        currentAdoptionOperation.status === 'awaiting_next_step' &&
        visibility?.status === 'verified' &&
        (currentAdoptionOperation.rollback.status === 'available' ||
            Boolean(
                currentAdoptionOperation.command_version === 2 &&
                currentAdoptionOperation.rollback.status === 'not_available' &&
                currentAdoptionOperation.catalogue_page?.status === 'verified' &&
                currentAdoptionOperation.catalogue_page.rollback.status === 'available',
            )) &&
        (currentAdoptionOperation.command_version === 1 ||
            Boolean(
                currentAdoptionOperation.catalogue_page &&
                ['planned', 'verified', 'rolled_back'].includes(
                    currentAdoptionOperation.catalogue_page.status,
                ) &&
                ['not_available', 'available', 'rolled_back'].includes(
                    currentAdoptionOperation.catalogue_page.rollback.status,
                ),
            )) &&
        currentAdoptionOperation.steps.some(
            (step) => step.step_id === 'role_capability_adoption' && step.status === 'planned',
        ),
    );

    const {
        cataloguePageCandidates,
        cataloguePageCandidatesTruncated,
        cataloguePageCandidatesStatus,
        cataloguePageErrorText,
        reloadCataloguePageCandidates,
        roleCapabilityCandidates,
        roleCapabilityCandidatesStatus,
        roleCapabilityErrorText,
        roleAssignments,
        setRoleAssignments,
    } = useAdoptionCandidates({
        client,
        isCurrent,
        cataloguePageStageAvailable,
        roleCapabilityStageAvailable,
        currentAdoptionOperation,
    });

    const setAdoptionOperation = (operation: AdoptionOperationAny) => {
        setAdoptionResult(operation);
        setAdoptionStatus((current) =>
            current
                ? {
                      ...current,
                      command_version: operation.command_version,
                      active_operation: operation,
                      journal_revision: operation.journal_revision,
                  }
                : current,
        );
    };

    const setLocalReviewForOperation = (operation: AdoptionOperationAny) => {
        if (!exposureStep(operation)) {
            clearLocalReview();
            return;
        }
        localReviewRef.current = operationBindings(operation, currentExposureKey);
        recoveryRef.current = null;
        touchAdoptionControls();
    };

    const reviewLoadedRoleOperation = () => {
        const operation = currentAdoptionOperation;
        if (
            !operation ||
            (!roleCapabilityStageAvailable && !roleCapabilityStage) ||
            adoptionRequestStatus === 'loading'
        ) {
            return;
        }
        const binding = operationBindings(operation, currentExposureKey);
        localReviewRef.current = binding;
        roleReviewRef.current = binding;
        touchAdoptionControls();
        focusAdoptionFeedback();
    };

    const reviewLoadedAdoption = () => {
        const operation = currentAdoptionOperation;
        if (
            !operation ||
            !adoptionFinalizationOutcome(operation) ||
            adoptionRequestStatus === 'loading'
        ) {
            return;
        }
        const binding = operationBindings(operation, currentExposureKey);
        localReviewRef.current = binding;
        roleReviewRef.current = operation.command_version === 3 ? binding : null;
        touchAdoptionControls();
        focusAdoptionFeedback();
    };

    const reviewLoadedOperation = () => {
        const operation = currentAdoptionOperation;
        if (
            !operation ||
            !exposureStep(operation) ||
            !['previewed', 'confirmation_issued', 'awaiting_next_step'].includes(
                operation.status,
            ) ||
            adoptionRequestStatus === 'loading'
        ) {
            return;
        }
        confirmationRef.current = null;
        localReviewRef.current = operationBindings(operation, currentExposureKey);
        recoveryRef.current = null;
        touchAdoptionControls();
        focusAdoptionFeedback();
    };

    const reviewLoadedCatalogueOperation = () => {
        const operation = currentAdoptionOperation;
        if (
            !operation ||
            (operation.command_version !== 2 && operation.command_version !== 3) ||
            !operation.catalogue_page ||
            !['awaiting_next_step', 'confirmation_issued'].includes(operation.status) ||
            adoptionRequestStatus === 'loading'
        ) {
            return;
        }
        confirmationRef.current = null;
        localReviewRef.current = operationBindings(operation, currentExposureKey);
        recoveryRef.current = null;
        touchAdoptionControls();
        focusAdoptionFeedback();
    };

    const recordAdoptionFailure = (
        error: unknown,
        operation: AdoptionOperationAny,
        binding: LocalAdoptionReview,
    ) => {
        const reason = adoptionDriftReason(error);
        if (reason && isSameOperationBinding(operation, binding)) {
            recoveryRef.current = { ...binding, reason };
            confirmationRef.current = null;
            touchAdoptionControls();
        } else {
            clearConfirmation();
        }
    };

    const confirmAdoption = async (action: AdoptionAction) => {
        if (!isCurrent()) return;
        const operation = currentAdoptionOperation;
        const step = operation ? exposureStep(operation) : undefined;
        const pageStage =
            operation && (operation.command_version === 2 || operation.command_version === 3)
                ? operation.catalogue_page
                : undefined;
        const issuedAction = operation?.command_version === 3 ? operation.issued_action : null;
        const roleAction =
            action === 'apply_role_capabilities' || action === 'rollback_role_capabilities';
        if (
            !operation ||
            !step ||
            !localReviewMatches ||
            (roleAction && !roleReviewMatches) ||
            (operation?.command_version === 3 &&
                operation.status === 'confirmation_issued' &&
                issuedAction !== action) ||
            recoveryMatches ||
            adoptionRequestStatus === 'loading'
        ) {
            return;
        }
        const eligible = confirmationActionEligible(
            operation,
            step,
            pageStage,
            action,
            issuedAction,
        );
        if (!eligible) return;

        const binding = operationBindings(operation, currentExposureKey);
        const command: AdoptionConfirmationCommand = {
            action,
            command: 'installation_adoption.confirm',
            command_version: 1,
            expected_journal_revision: binding.expected_journal_revision,
            expected_operation_revision: binding.expected_operation_revision,
            operation_id: binding.operation_id,
            plan_fingerprint: binding.plan_fingerprint,
        };
        const requestNumber = ++adoptionRequest.current;
        setAdoptionRequestStatus('loading');
        setAdoptionErrorText('');
        clearRecovery();
        try {
            const rawConfirmation = await client.confirmAdoption(command);
            if (!isCurrent() || requestNumber !== adoptionRequest.current) return;
            const confirmationResult = validateAdoptionConfirmation(rawConfirmation);
            if (!confirmationResult) {
                throw { code: 'free_library_setup_invalid_response' };
            }
            const nextOperation = operationStatusFromConfirmation(confirmationResult);
            confirmationRef.current = {
                ...operationBindings(nextOperation, currentExposureKey),
                action,
                confirmation_token: confirmationResult.confirmation_token,
            };
            setAdoptionOperation(nextOperation);
            localReviewRef.current = operationBindings(nextOperation, currentExposureKey);
            if (roleAction) {
                roleReviewRef.current = operationBindings(nextOperation, currentExposureKey);
            }
            setAdoptionRequestStatus('idle');
            focusAdoptionFeedback();
        } catch (error) {
            if (!isCurrent() || requestNumber !== adoptionRequest.current) return;
            const message =
                action === 'apply_catalogue_page' || action === 'rollback_catalogue_page'
                    ? cataloguePageErrorMessage(error, 'prepare')
                    : adoptionErrorMessage(error, 'confirm');
            setAdoptionRequestStatus('error');
            setAdoptionErrorText(message);
            recordAdoptionFailure(error, operation, binding);
            notify(message, { kind: 'error' });
            focusAdoptionFeedback();
        }
    };

    const executeAdoption = async (action: AdoptionAction) => {
        if (!isCurrent()) return;
        const operation = currentAdoptionOperation;
        const binding = confirmationRef.current;
        if (
            !operation ||
            !binding ||
            !localReviewMatches ||
            ((action === 'apply_role_capabilities' || action === 'rollback_role_capabilities') &&
                !roleReviewMatches) ||
            !confirmationMatches ||
            binding.action !== action ||
            adoptionRequestStatus === 'loading'
        ) {
            return;
        }
        const requestNumber = ++adoptionRequest.current;
        const command:
            | AdoptionVisibilityCommand
            | AdoptionPageExecutionCommand
            | AdoptionRoleExecutionCommand =
            action === 'apply_role_capabilities' || action === 'rollback_role_capabilities'
                ? {
                      command:
                          action === 'apply_role_capabilities'
                              ? 'installation_adoption.apply_role_capabilities'
                              : 'installation_adoption.rollback_role_capabilities',
                      command_version: 3,
                      confirmation_token: binding.confirmation_token,
                      expected_journal_revision: binding.expected_journal_revision,
                      expected_operation_revision: binding.expected_operation_revision,
                      operation_id: binding.operation_id,
                      plan_fingerprint: binding.plan_fingerprint,
                  }
                : action === 'apply_catalogue_page' || action === 'rollback_catalogue_page'
                  ? {
                        command:
                            action === 'apply_catalogue_page'
                                ? 'installation_adoption.apply_catalogue_page'
                                : 'installation_adoption.rollback_catalogue_page',
                        command_version: 2,
                        confirmation_token: binding.confirmation_token,
                        expected_journal_revision: binding.expected_journal_revision,
                        expected_operation_revision: binding.expected_operation_revision,
                        operation_id: binding.operation_id,
                        plan_fingerprint: binding.plan_fingerprint,
                    }
                  : {
                        command:
                            action === 'apply_visibility'
                                ? 'installation_adoption.apply_visibility'
                                : 'installation_adoption.rollback_visibility',
                        command_version: 1,
                        confirmation_token: binding.confirmation_token,
                        expected_journal_revision: binding.expected_journal_revision,
                        expected_operation_revision: binding.expected_operation_revision,
                        operation_id: binding.operation_id,
                        plan_fingerprint: binding.plan_fingerprint,
                    };
        setAdoptionRequestStatus('loading');
        setAdoptionErrorText('');
        try {
            const rawOperation =
                action === 'apply_role_capabilities' || action === 'rollback_role_capabilities'
                    ? action === 'apply_role_capabilities'
                        ? await client.applyAdoptionRoleCapabilities(
                              command as AdoptionRoleExecutionCommand,
                          )
                        : await client.rollbackAdoptionRoleCapabilities(
                              command as AdoptionRoleExecutionCommand,
                          )
                    : action === 'apply_catalogue_page' || action === 'rollback_catalogue_page'
                      ? action === 'apply_catalogue_page'
                          ? await client.applyAdoptionCataloguePage(
                                command as AdoptionPageExecutionCommand,
                            )
                          : await client.rollbackAdoptionCataloguePage(
                                command as AdoptionPageExecutionCommand,
                            )
                      : action === 'apply_visibility'
                        ? await client.applyAdoptionVisibility(command as AdoptionVisibilityCommand)
                        : await client.rollbackAdoptionVisibility(
                              command as AdoptionVisibilityCommand,
                          );
            if (!isCurrent() || requestNumber !== adoptionRequest.current) return;
            const nextOperation = validateAdoptionOperation(rawOperation);
            if (!nextOperation) {
                throw { code: 'free_library_setup_invalid_response' };
            }
            confirmationRef.current = null;
            setAdoptionOperation(nextOperation);
            setLocalReviewForOperation(nextOperation);
            if (action === 'apply_role_capabilities' || action === 'rollback_role_capabilities') {
                roleReviewRef.current = null;
            }
            setAdoptionRequestStatus('idle');
            focusAdoptionFeedback();
        } catch (error) {
            if (!isCurrent() || requestNumber !== adoptionRequest.current) return;
            const message =
                action === 'apply_catalogue_page' || action === 'rollback_catalogue_page'
                    ? cataloguePageErrorMessage(
                          error,
                          action === 'apply_catalogue_page' ? 'apply' : 'rollback',
                      )
                    : adoptionErrorMessage(
                          error,
                          action === 'apply_visibility' ? 'apply' : 'rollback',
                      );
            setAdoptionRequestStatus('error');
            setAdoptionErrorText(message);
            recordAdoptionFailure(error, operation, binding);
            if (!adoptionDriftReason(error) && !isAdoptionOperationBusy(error)) {
                clearLocalReview();
            }
            notify(message, { kind: 'error' });
            focusAdoptionFeedback();
        }
    };

    const prepareAdoptionCataloguePage = async () => {
        if (!isCurrent()) return;
        const operation = currentAdoptionOperation;
        if (
            !operation ||
            (operation.command_version !== 1 && operation.command_version !== 3) ||
            !cataloguePageStageAvailable ||
            !localReviewMatches ||
            adoptionRequestStatus === 'loading' ||
            (cataloguePageChoice.kind === 'use_existing' &&
                !cataloguePageCandidates.some(
                    (candidate) => candidate.page_id === cataloguePageChoice.page_id,
                ))
        ) {
            return;
        }
        const binding = operationBindings(operation, currentExposureKey);
        const command: AdoptionPagePreparationCommand = {
            command: 'installation_adoption.prepare_catalogue_page',
            command_version: 1,
            expected_journal_revision: binding.expected_journal_revision,
            expected_operation_revision: binding.expected_operation_revision,
            operation_id: binding.operation_id,
            page_choice: cataloguePageChoice,
            plan_fingerprint: binding.plan_fingerprint,
        };
        const requestNumber = ++adoptionRequest.current;
        setAdoptionRequestStatus('loading');
        setAdoptionErrorText('');
        clearConfirmation();
        clearRecovery();
        try {
            const rawOperation = await client.prepareAdoptionCataloguePage(command);
            if (!isCurrent() || requestNumber !== adoptionRequest.current) return;
            const nextOperation = validateAdoptionOperation(rawOperation);
            if (
                !nextOperation ||
                (nextOperation.command_version !== 2 && nextOperation.command_version !== 3)
            ) {
                throw { code: 'free_library_setup_invalid_response' };
            }
            setAdoptionOperation(nextOperation);
            setLocalReviewForOperation(nextOperation);
            setAdoptionRequestStatus('idle');
            focusAdoptionFeedback();
        } catch (error) {
            if (!isCurrent() || requestNumber !== adoptionRequest.current) return;
            const message = cataloguePageErrorMessage(error, 'prepare');
            setAdoptionRequestStatus('error');
            setAdoptionErrorText(message);
            if (!isAdoptionDriftNotProven(error) && !isAdoptionOperationBusy(error)) {
                recordAdoptionFailure(error, operation, binding);
            }
            notify(message, { kind: 'error' });
            focusAdoptionFeedback();
        }
    };

    const prepareAdoptionRoleCapabilities = async () => {
        if (!isCurrent()) return;
        const operation = currentAdoptionOperation;
        if (
            !operation ||
            !roleCapabilityStageAvailable ||
            !roleCapabilityCandidates ||
            roleCapabilityCandidatesStatus !== 'ready' ||
            !roleReviewMatches ||
            adoptionRequestStatus === 'loading'
        ) {
            return;
        }
        const selectedAssignments = roleCapabilityCandidates.assignments.map((assignment) => ({
            assignment_key: assignment.assignment_key,
            role_slug: roleAssignments[assignment.assignment_key] || '',
        }));
        if (
            selectedAssignments.some((assignment) => !assignment.role_slug) ||
            new Set(selectedAssignments.map((assignment) => assignment.role_slug)).size !==
                selectedAssignments.length
        ) {
            return;
        }
        const binding = operationBindings(operation, currentExposureKey);
        const command: AdoptionRolePreparationCommand = {
            command: 'installation_adoption.prepare_role_capabilities',
            command_version: 1,
            expected_journal_revision: binding.expected_journal_revision,
            expected_operation_revision: binding.expected_operation_revision,
            operation_id: binding.operation_id,
            plan_fingerprint: binding.plan_fingerprint,
            role_assignments: selectedAssignments,
        };
        const requestNumber = ++adoptionRequest.current;
        setAdoptionRequestStatus('loading');
        setAdoptionErrorText('');
        clearConfirmation();
        clearRecovery();
        try {
            const rawOperation = await client.prepareAdoptionRoleCapabilities(command);
            if (!isCurrent() || requestNumber !== adoptionRequest.current) return;
            const nextOperation = validateAdoptionOperation(rawOperation);
            if (!nextOperation || nextOperation.command_version !== 3) {
                throw { code: 'free_library_setup_invalid_response' };
            }
            setAdoptionOperation(nextOperation);
            setLocalReviewForOperation(nextOperation);
            roleReviewRef.current = null;
            setAdoptionRequestStatus('idle');
            focusAdoptionFeedback();
        } catch (error) {
            if (!isCurrent() || requestNumber !== adoptionRequest.current) return;
            const message = adoptionErrorMessage(error, 'role_prepare');
            setAdoptionRequestStatus('error');
            setAdoptionErrorText(message);
            notify(message, { kind: 'error' });
            focusAdoptionFeedback();
        }
    };

    const archiveDriftedAdoption = async () => {
        if (!isCurrent()) return;
        const operation = currentAdoptionOperation;
        const binding = operation ? operationBindings(operation, currentExposureKey) : null;
        if (!operation || !binding || adoptionRequestStatus === 'loading') {
            return;
        }
        const command: ArchiveDriftedAdoptionCommand = {
            command: 'installation_adoption.archive_drifted',
            command_version: 1,
            expected_journal_revision: binding.expected_journal_revision,
            expected_operation_revision: binding.expected_operation_revision,
            operation_id: binding.operation_id,
            plan_fingerprint: binding.plan_fingerprint,
        };
        const requestNumber = ++adoptionRequest.current;
        setAdoptionRequestStatus('loading');
        setAdoptionErrorText('');
        clearConfirmation();
        clearRecovery();
        try {
            await client.archiveDriftedAdoption(command);
            if (!isCurrent() || requestNumber !== adoptionRequest.current) return;
            clearLocalReview();
            setAdoptionResult(null);
            setPreview(null);
            setPreviewStatus('idle');
            setExposureRefreshRequired(true);
            setAdoptionRequestStatus('idle');
            await refreshAdoptionStatus(true);
        } catch (error) {
            if (!isCurrent() || requestNumber !== adoptionRequest.current) return;
            const message = adoptionErrorMessage(error, 'archive');
            if (!isAdoptionDriftNotProven(error) && !isAdoptionOperationBusy(error)) {
                clearLocalReview();
            }
            setAdoptionRequestStatus('error');
            setAdoptionErrorText(message);
            notify(message, { kind: 'error' });
            await refreshAdoptionStatus(false);
            if (!isCurrent() || requestNumber !== adoptionRequest.current) return;
            setAdoptionErrorText(message);
            focusAdoptionFeedback();
        }
    };

    const abandonAdoption = async () => {
        if (!isCurrent()) return;
        const operation = currentAdoptionOperation;
        const binding = operation ? operationBindings(operation, currentExposureKey) : null;
        if (
            !operation ||
            !binding ||
            !abandonEligible(operation) ||
            adoptionRequestStatus === 'loading'
        ) {
            return;
        }

        const confirmed = await requestConfirmation({
            title: __('Abandon adoption preview', 'free-library'),
            message: __(
                'This closes the preview without changing any setup setting, because no adoption stage has been applied. The journal slot becomes free for a new preview.',
                'free-library',
            ),
            confirmLabel: __('Abandon preview', 'free-library'),
            cancelLabel: __('Keep preview', 'free-library'),
            destructive: true,
        });
        if (!confirmed || !isCurrent()) return;

        const command: AbandonAdoptionCommand = {
            command: 'installation_adoption.abandon',
            command_version: 1,
            expected_journal_revision: binding.expected_journal_revision,
            expected_operation_revision: binding.expected_operation_revision,
            operation_id: binding.operation_id,
            plan_fingerprint: binding.plan_fingerprint,
        };
        const requestNumber = ++adoptionRequest.current;
        setAdoptionRequestStatus('loading');
        setAdoptionErrorText('');
        try {
            const rawResult = await client.abandonAdoption(command);
            if (!isCurrent() || requestNumber !== adoptionRequest.current) return;
            const result = validateAdoptionAbandonResult(rawResult);
            if (!result) {
                throw { code: 'free_library_setup_invalid_response' };
            }
            clearLocalReview();
            setAdoptionResult(null);
            setPreview(null);
            setPreviewStatus('idle');
            setExposureRefreshRequired(true);
            setAdoptionRequestStatus('idle');
            await refreshAdoptionStatus(true);
        } catch (error) {
            if (!isCurrent() || requestNumber !== adoptionRequest.current) return;
            const message = adoptionErrorMessage(error, 'abandon');
            setAdoptionRequestStatus('error');
            setAdoptionErrorText(message);
            notify(message, { kind: 'error' });
            await refreshAdoptionStatus(false);
            if (!isCurrent() || requestNumber !== adoptionRequest.current) return;
            setAdoptionErrorText(message);
            focusAdoptionFeedback();
        }
    };

    const finalizeAdoption = async () => {
        if (!isCurrent()) return;
        const operation = currentAdoptionOperation;
        const outcome = operation ? adoptionFinalizationOutcome(operation) : null;
        const binding = operation ? operationBindings(operation, currentExposureKey) : null;
        if (
            !operation ||
            !binding ||
            !outcome ||
            !localReviewMatches ||
            recoveryMatches ||
            adoptionRequestStatus === 'loading'
        ) {
            return;
        }

        const confirmed = await requestConfirmation({
            title:
                outcome === 'verified'
                    ? __('Complete adoption', 'free-library')
                    : __('Close rolled-back adoption', 'free-library'),
            message:
                outcome === 'verified'
                    ? __(
                          "This records the represented adoption as complete and permanently surrenders this operation's future rollback and recovery authority. No further setup changes will be made by this action.",
                          'free-library',
                      )
                    : __(
                          'This closes the fully compensated adoption record and permanently surrenders its future rollback and recovery authority. No further setup changes will be made by this action.',
                          'free-library',
                      ),
            confirmLabel:
                outcome === 'verified'
                    ? __('Complete adoption', 'free-library')
                    : __('Close rolled-back adoption', 'free-library'),
            cancelLabel: __('Keep rollback available', 'free-library'),
            destructive: true,
        });
        if (!confirmed || !isCurrent()) return;

        const command: AdoptionFinalizeCommand = {
            command: 'installation_adoption.finalize',
            command_version: 1,
            expected_journal_revision: binding.expected_journal_revision,
            expected_operation_revision: binding.expected_operation_revision,
            operation_id: binding.operation_id,
            plan_fingerprint: binding.plan_fingerprint,
        };
        const requestNumber = ++adoptionRequest.current;
        setAdoptionRequestStatus('loading');
        setAdoptionErrorText('');
        try {
            const rawResult = await client.finalizeAdoption(command);
            if (!isCurrent() || requestNumber !== adoptionRequest.current) return;
            const result = validateAdoptionFinalizeResult(rawResult);
            if (!result) {
                throw { code: 'free_library_setup_invalid_response' };
            }
            clearLocalReview();
            setAdoptionResult(null);
            setPreview(null);
            setPreviewStatus('idle');
            setExposureRefreshRequired(true);
            setAdoptionRequestStatus('idle');
            await refreshAdoptionStatus(true);
        } catch (error) {
            if (!isCurrent() || requestNumber !== adoptionRequest.current) return;
            const message = adoptionErrorMessage(error, 'finalize');
            setAdoptionRequestStatus('error');
            setAdoptionErrorText(message);
            // A failed proof must leave the operation-bound review and every safe
            // rollback/recovery path intact for an explicit retry.
            notify(message, { kind: 'error' });
            focusAdoptionFeedback();
        }
    };

    const resumeAdoptionVisibility = async () => {
        if (!isCurrent()) return;
        const operation = currentAdoptionOperation;
        if (
            !operation ||
            (operation.status !== 'applying' && operation.status !== 'rollback_pending') ||
            adoptionRequestStatus === 'loading'
        ) {
            return;
        }
        const resumeRole =
            operation.command_version === 3 &&
            operation.role_capability &&
            ['applying', 'drifted', 'rollback_pending'].includes(operation.role_capability.status);
        const resumePage =
            !resumeRole &&
            (operation.command_version === 2 || operation.command_version === 3) &&
            operation.catalogue_page &&
            (operation.status === 'applying' ||
                operation.catalogue_page.rollback.status === 'pending');
        const command:
            ResumeVisibilityCommand | ResumeCataloguePageCommand | ResumeRoleCapabilitiesCommand =
            resumeRole
                ? {
                      command: 'installation_adoption.resume_role_capabilities',
                      command_version: 3,
                      expected_journal_revision: operation.journal_revision,
                      expected_operation_revision: operation.operation_revision,
                      operation_id: operation.operation_id,
                      plan_fingerprint: operation.plan_fingerprint,
                  }
                : resumePage
                  ? {
                        command: 'installation_adoption.resume_catalogue_page',
                        command_version: 1,
                        expected_journal_revision: operation.journal_revision,
                        expected_operation_revision: operation.operation_revision,
                        operation_id: operation.operation_id,
                        plan_fingerprint: operation.plan_fingerprint,
                    }
                  : {
                        command: 'installation_adoption.resume_visibility',
                        command_version: 1,
                        expected_journal_revision: operation.journal_revision,
                        expected_operation_revision: operation.operation_revision,
                        operation_id: operation.operation_id,
                        plan_fingerprint: operation.plan_fingerprint,
                    };
        const requestNumber = ++adoptionRequest.current;
        setAdoptionRequestStatus('loading');
        setAdoptionErrorText('');
        clearConfirmation();
        clearRecovery();
        try {
            const rawOperation = resumePage
                ? await client.resumeAdoptionCataloguePage(command as ResumeCataloguePageCommand)
                : resumeRole
                  ? await client.resumeAdoptionRoleCapabilities(
                        command as ResumeRoleCapabilitiesCommand,
                    )
                  : await client.resumeAdoptionVisibility(command as ResumeVisibilityCommand);
            if (!isCurrent() || requestNumber !== adoptionRequest.current) return;
            const nextOperation = validateAdoptionOperation(rawOperation);
            if (!nextOperation) {
                throw { code: 'free_library_setup_invalid_response' };
            }
            setAdoptionOperation(nextOperation);
            if (
                localReviewRef.current &&
                isSameOperationBinding(operation, localReviewRef.current)
            ) {
                setLocalReviewForOperation(nextOperation);
            }
            setAdoptionRequestStatus('idle');
            focusAdoptionFeedback();
        } catch (error) {
            if (!isCurrent() || requestNumber !== adoptionRequest.current) return;
            const message = resumePage
                ? cataloguePageErrorMessage(error, 'resume')
                : adoptionErrorMessage(error, 'apply');
            clearLocalReview();
            setAdoptionRequestStatus('error');
            setAdoptionErrorText(message);
            notify(message, { kind: 'error' });
            await refreshAdoptionStatus(false);
            focusAdoptionFeedback();
        }
    };

    const previewAdoption = async () => {
        if (!isCurrent()) return;
        if (
            !state ||
            !selectedPreset ||
            previewStatus !== 'ready' ||
            !preview?.preview_ready ||
            !completeExposureChoices(selectedPreset, exposureChoices) ||
            adoptionRequestStatus === 'loading'
        ) {
            return;
        }

        const choices = presetChoices(selectedPreset, exposureChoices);
        const command: AdoptionPreviewCommand = {
            command: 'installation_adoption.preview',
            command_version: 1,
            expected_setup_revision: state.revision,
            preset_id: selectedPreset.preset_id,
            exposure_choices: choices,
        };
        const requestNumber = ++adoptionRequest.current;
        setAdoptionRequestStatus('loading');
        setAdoptionErrorText('');
        setAdoptionResult(null);
        try {
            const rawOperation = await client.previewAdoption(command);
            if (!isCurrent() || requestNumber !== adoptionRequest.current) return;
            const operation = validateAdoptionOperation(rawOperation);
            if (!operation) throw { code: 'free_library_setup_invalid_response' };
            setAdoptionResult(operation);
            setAdoptionStatus((current) =>
                current
                    ? {
                          ...current,
                          active_operation: operation,
                          journal_revision: operation.journal_revision,
                      }
                    : current,
            );
            setLocalReviewForOperation(operation);
            setAdoptionRequestStatus('idle');
            focusAdoptionFeedback();
        } catch (error) {
            if (!isCurrent() || requestNumber !== adoptionRequest.current) return;
            const message = adoptionErrorMessage(error, 'preview');
            setAdoptionRequestStatus('error');
            setAdoptionErrorText(message);
            if (isAdoptionRevisionConflict(error)) {
                clearLocalReview();
                setExposureRefreshRequired(true);
                setPreview(null);
                setPreviewStatus('idle');
                setAdoptionResult(null);
                try {
                    const [rawState, statusResult] = await Promise.all([
                        client.getState(),
                        requestAdoptionStatus(),
                    ]);
                    if (!isCurrent() || requestNumber !== adoptionRequest.current) return;
                    const nextState = validateSetupState(rawState);
                    const nextStatus = statusResult.status;
                    if (statusResult.stale || !nextState || !nextStatus)
                        throw { code: 'free_library_setup_invalid_response' };
                    setState(nextState);
                    setAdoptionStatus(nextStatus);
                } catch (reloadError) {
                    if (!isCurrent() || requestNumber !== adoptionRequest.current) return;
                    setAdoptionErrorText(adoptionErrorMessage(reloadError, 'status'));
                }
            } else if (isAdoptionConflict(error)) {
                clearConfirmation();
                void refreshAdoptionStatus();
            } else {
                // A non-conflict failure leaves the ready exposure preview untouched.
            }
            notify(message, { kind: 'error' });
            focusAdoptionFeedback();
        }
    };

    const currentIssuedAction =
        currentAdoptionOperation?.command_version === 3
            ? currentAdoptionOperation.issued_action
            : null;

    const canPrepareApply = Boolean(
        localReviewMatches &&
        visibility &&
        !recoveryMatches &&
        !confirmationMatches &&
        currentAdoptionOperation &&
        confirmationActionEligible(
            currentAdoptionOperation,
            visibility,
            cataloguePage,
            'apply_visibility',
            currentIssuedAction,
        ),
    );

    const canApply = Boolean(confirmationMatches && confirmation?.action === 'apply_visibility');

    const canPrepareRollback = Boolean(
        localReviewMatches &&
        visibility &&
        !recoveryMatches &&
        !confirmationMatches &&
        currentAdoptionOperation &&
        confirmationActionEligible(
            currentAdoptionOperation,
            visibility,
            cataloguePage,
            'rollback_visibility',
            currentIssuedAction,
        ),
    );

    const canRollback = Boolean(
        confirmationMatches && confirmation?.action === 'rollback_visibility',
    );

    const canPrepareCataloguePage = Boolean(
        localReviewMatches &&
        !recoveryMatches &&
        !confirmationMatches &&
        currentAdoptionOperation &&
        visibility &&
        cataloguePage &&
        confirmationActionEligible(
            currentAdoptionOperation,
            visibility,
            cataloguePage,
            'apply_catalogue_page',
            currentIssuedAction,
        ),
    );

    const canApplyCataloguePage = Boolean(
        confirmationMatches && confirmation?.action === 'apply_catalogue_page',
    );

    const canPrepareCataloguePageRollback = Boolean(
        localReviewMatches &&
        !recoveryMatches &&
        !confirmationMatches &&
        currentAdoptionOperation &&
        visibility &&
        cataloguePage &&
        confirmationActionEligible(
            currentAdoptionOperation,
            visibility,
            cataloguePage,
            'rollback_catalogue_page',
            currentIssuedAction,
        ),
    );

    const canRollbackCataloguePage = Boolean(
        confirmationMatches && confirmation?.action === 'rollback_catalogue_page',
    );

    const roleAssignmentsComplete = Boolean(
        roleCapabilityCandidates &&
        roleCapabilityCandidates.assignments.length > 0 &&
        roleCapabilityCandidates.assignments.every((assignment) =>
            Boolean(roleAssignments[assignment.assignment_key]),
        ) &&
        new Set(Object.values(roleAssignments)).size ===
            roleCapabilityCandidates.assignments.length,
    );

    const canPrepareRole = Boolean(
        roleCapabilityStageAvailable &&
        roleCapabilityCandidatesStatus === 'ready' &&
        roleAssignmentsComplete &&
        roleReviewMatches &&
        localReviewMatches &&
        !recoveryMatches &&
        !confirmationMatches,
    );

    const canPrepareRoleApply = Boolean(
        roleCapabilityStage &&
        roleReviewMatches &&
        localReviewMatches &&
        !recoveryMatches &&
        !confirmationMatches &&
        currentAdoptionOperation &&
        visibility &&
        confirmationActionEligible(
            currentAdoptionOperation,
            visibility,
            cataloguePage,
            'apply_role_capabilities',
            currentIssuedAction,
        ),
    );

    const canPrepareRoleRollback = Boolean(
        roleCapabilityStage &&
        roleReviewMatches &&
        localReviewMatches &&
        !recoveryMatches &&
        !confirmationMatches &&
        currentAdoptionOperation &&
        visibility &&
        confirmationActionEligible(
            currentAdoptionOperation,
            visibility,
            cataloguePage,
            'rollback_role_capabilities',
            currentIssuedAction,
        ),
    );

    const canApplyRole = Boolean(
        confirmationMatches &&
        confirmation?.action === 'apply_role_capabilities' &&
        roleReviewMatches,
    );

    const canRollbackRole = Boolean(
        confirmationMatches &&
        confirmation?.action === 'rollback_role_capabilities' &&
        roleReviewMatches,
    );

    const finalizationOutcome = currentAdoptionOperation
        ? adoptionFinalizationOutcome(currentAdoptionOperation)
        : null;

    const finalizationReviewMatches = Boolean(
        localReviewMatches &&
        currentAdoptionOperation &&
        (currentAdoptionOperation.command_version !== 3 || roleReviewMatches),
    );

    const canFinalize = Boolean(
        currentAdoptionOperation &&
        finalizationOutcome &&
        finalizationReviewMatches &&
        !recoveryMatches &&
        adoptionRequestStatus !== 'loading',
    );

    const finalizationGateShowing = Boolean(finalizationOutcome && !finalizationReviewMatches);
    const roleGateShowing = Boolean(
        (roleCapabilityStageAvailable || roleCapabilityStage) && !roleReviewMatches,
    );
    const cataloguePageGateShowing = Boolean(
        cataloguePage &&
        !localReviewMatches &&
        !recoveryMatches &&
        ['awaiting_next_step', 'confirmation_issued'].includes(
            currentAdoptionOperation?.status || '',
        ),
    );
    const visibilityReviewGateShowing = Boolean(
        currentAdoptionOperation &&
        visibility &&
        ['previewed', 'confirmation_issued', 'awaiting_next_step'].includes(
            currentAdoptionOperation.status,
        ) &&
        !localReviewMatches &&
        !recoveryMatches &&
        !finalizationGateShowing &&
        !roleGateShowing &&
        !cataloguePageGateShowing,
    );

    const canArchive = Boolean(currentAdoptionOperation);
    const canAbandon = Boolean(
        currentAdoptionOperation &&
        abandonEligible(currentAdoptionOperation) &&
        adoptionRequestStatus !== 'loading',
    );

    return {
        completeExposureChoices,
        previewStatus,
        selectedPresetId,
        setSelectedPresetId,
        exposureChoices,
        setExposureChoices,
        preview,
        adoptionStatus,
        setAdoptionStatus,
        adoptionRequestStatus,
        adoptionStatusLoading,
        adoptionErrorText,
        setAdoptionErrorText,
        cataloguePageChoice,
        setCataloguePageChoice,
        exposureRefreshRequired,
        setExposureRefreshRequired,
        previewErrorMessage,
        adoptionFeedbackRef,
        clearConfirmation,
        clearLocalReview,
        requestAdoptionStatus,
        selectedPreset,
        refreshAdoptionStatus,
        currentAdoptionOperation,
        localReviewMatches,
        visibility,
        recoveryMatches,
        roleReviewMatches,
        roleCapabilityStage,
        cataloguePage,
        activeCataloguePage,
        cataloguePageStageAvailable,
        roleCapabilityStageAvailable,
        cataloguePageCandidates,
        cataloguePageCandidatesTruncated,
        cataloguePageCandidatesStatus,
        cataloguePageErrorText,
        reloadCataloguePageCandidates,
        roleCapabilityCandidates,
        roleCapabilityCandidatesStatus,
        roleCapabilityErrorText,
        roleAssignments,
        setRoleAssignments,
        reviewLoadedRoleOperation,
        reviewLoadedAdoption,
        reviewLoadedOperation,
        reviewLoadedCatalogueOperation,
        confirmAdoption,
        executeAdoption,
        prepareAdoptionCataloguePage,
        prepareAdoptionRoleCapabilities,
        archiveDriftedAdoption,
        abandonAdoption,
        finalizeAdoption,
        resumeAdoptionVisibility,
        previewAdoption,
        canPrepareApply,
        canApply,
        canPrepareRollback,
        canRollback,
        canPrepareCataloguePage,
        canApplyCataloguePage,
        canPrepareCataloguePageRollback,
        canRollbackCataloguePage,
        canPrepareRole,
        canPrepareRoleApply,
        canPrepareRoleRollback,
        canApplyRole,
        canRollbackRole,
        finalizationOutcome,
        finalizationReviewMatches,
        visibilityReviewGateShowing,
        canFinalize,
        canArchive,
        canAbandon,
    };
}

export type AdoptionWorkflow = ReturnType<typeof useAdoptionWorkflow>;
