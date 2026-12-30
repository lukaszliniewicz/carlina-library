import { validateManagementBootstrap } from '../../utils/managementSession';
import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, jest, test } from '@jest/globals';
import type { APIFetchOptions } from '@wordpress/api-fetch';
import { NotificationsProvider } from '../../contexts/NotificationsContext';
import {
    SetupAssistant,
    SetupBootstrapError,
    adoptionReasonLabel,
    presetLabel,
    previewDimensionLabel,
    previewReasonLabel,
} from '../SetupAssistant';
import {
    ADOPTION_REASON_CODES,
    createSetupApiClient,
    adoptionErrorMessage,
    draftFromState,
    isSetupConflict,
    isPublicPresentationConflict,
    publicPresentationCommandFromDraft,
    validatePresetSchema,
    validateAdoptionConfirmation,
    validateAdoptionFinalizeCommand,
    validateAdoptionFinalizeResult,
    adoptionFinalizationOutcome,
    validateAdoptionOperation,
    validateAdoptionStatus,
    validateCataloguePageCandidates,
    validateExposurePreview,
    validateRoleCapabilityCandidates,
    validatePublicPresentationDraft,
    validatePublicPresentationState,
} from '../types';
import visibilityRollbackPendingFixture from '../../../tests/fixtures/setup-adoption/v3-visibility-rollback-pending.json';
import finalizationFixture from '../../../tests/fixtures/setup-adoption/v3-finalization.json';
import type {
    AdoptionAbandonResult,
    AdoptionOperation,
    AdoptionArchiveResult,
    AdoptionFinalizeCommand,
    AdoptionFinalizeResult,
    AdoptionConfirmation,
    AdoptionConfirmationCommand,
    AdoptionPreviewCommand,
    AdoptionStatus,
    AdoptionVisibilityCommand,
    AdoptionPageExecutionCommand,
    AdoptionPagePreparationCommand,
    ArchiveDriftedAdoptionCommand,
    CataloguePageCandidates,
    AdoptionOperationAny,
    AdoptionOperationV2,
    AdoptionOperationV3,
    RoleCapabilityCandidates,
    AdoptionRoleExecutionCommand,
    ResumeRoleCapabilitiesCommand,
    ResumeVisibilityCommand,
    ResumeCataloguePageCommand,
    ExposureChoice,
    ExposurePreview,
    PresetDescriptor,
    PresetSchema,
    PublicPresentationCommand,
    PublicPresentationState,
    SetupApiClient,
    SetupCommand,
    SetupState,
} from '../types';

function required<T>(value: T | undefined | null): T {
    if (value === undefined || value === null)
        throw new Error('Missing SetupAssistant fixture value.');
    return value;
}

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

const state = (revision = 4): SetupState => ({
    schema_version: 1,
    command_version: 1,
    revision,
    configuration_source: 'explicit',
    installation: {
        setup_status: 'configured',
        compatibility_profile: 'neutral',
        identity: {
            kind: 'personal',
            name: 'Existing Library',
            slug: 'existing-library',
        },
    },
});

const publicPresentationState = (revision = 2, configured = true): PublicPresentationState => ({
    schema_version: 1,
    command_version: 1,
    configured,
    revision: configured ? revision : 0,
    presentation: configured
        ? {
              catalogue_name: 'Research Catalogue',
              catalogue_summary: 'Public research resources and reading.',
          }
        : null,
});

const preset = (
    id: string,
    kind: PresetDescriptor['configuration_intent']['kind'] = 'explicit_default',
): PresetDescriptor => ({
    preset_id: id,
    label: id === 'personal_vault' ? 'Personal Vault' : 'Organization Library',
    identity_kind: id === 'personal_vault' ? 'personal' : 'organization',
    compatibility_profile: 'neutral',
    application_posture: 'preview_only',
    accounts: { model: 'managed', owner_policy: 'one_owner' },
    collaboration: { model: 'members', sharing: 'explicit' },
    configuration_intent: {
        kind,
        catalogue_visibility: kind === 'explicit_default' ? 'members_only' : null,
        access_visibility: kind === 'explicit_default' ? 'members_only' : null,
    },
    exposure_intent: {
        kind,
        catalogue_visibility: kind === 'explicit_default' ? 'members_only' : null,
        access_visibility: kind === 'explicit_default' ? 'members_only' : null,
    },
    role_template_intent: { posture: 'future_adoption_target', templates: {} },
    deferred_capabilities: ['free_library_manage_sources'],
    deferred_features: ['source_connectors'],
});

const presets = (): PresetSchema => ({
    schema_version: 1,
    metadata_only: true,
    application_posture: 'preview_only',
    preset_ids: [
        'personal_vault',
        'private_circle',
        'family_library',
        'personal_publisher',
        'organization_library',
        'iarf_organization',
    ],
    presets: {
        personal_vault: preset('personal_vault'),
        private_circle: preset('private_circle', 'choice_required'),
        family_library: preset('family_library'),
        personal_publisher: preset('personal_publisher'),
        organization_library: preset('organization_library', 'choice_required'),
        iarf_organization: preset('iarf_organization', 'preserve_current'),
    },
});

const adoptionOperation = (presetId = 'personal_vault'): AdoptionOperation => ({
    apply_ready: false,
    before_fingerprint: 'a'.repeat(64),
    command_version: 1,
    confirmation_posture: 'not_issued_preview_only',
    expected_setup_revision: 4,
    journal_revision: 1,
    operation_id: 'fl_adopt_' + 'b'.repeat(32),
    operation_revision: 1,
    plan_fingerprint: 'c'.repeat(64),
    preset_id: presetId,
    reason_codes: [],
    rollback: { status: 'not_available', reason_codes: [] },
    schema_version: 1,
    status: 'previewed',
    steps: [],
    target_fingerprint: 'd'.repeat(64),
    verification: { status: 'not_started', reason_codes: [] },
});

const cataloguePageOperation = (): AdoptionOperationV2 => ({
    ...visibilityOperation({
        steps: visibilityOperation().steps.map((step) =>
            step.step_id === 'exposure_visibility' ? { ...step, status: 'verified' } : step,
        ),
    }),
    command_version: 2,
    status: 'awaiting_next_step',
    journal_revision: 4,
    operation_revision: 4,
    confirmation_posture: 'consumed',
    rollback: { status: 'available', reason_codes: [] },
    verification: { status: 'verified', reason_codes: [] },
    catalogue_page: {
        choice: { kind: 'preserve_current' },
        page: null,
        rollback: { status: 'not_available', reason_codes: [] },
        status: 'planned',
        verification: { status: 'not_started', reason_codes: [] },
    },
});

const roleCapabilityCandidates = (): RoleCapabilityCandidates => ({
    schema_version: 1,
    preset_id: 'personal_vault',
    assignments: [
        {
            assignment_key: 'owner',
            template: 'administrator',
            suggested_role_slug: 'administrator',
            roles: [{ role_slug: 'administrator', role_name: 'Administrator' }],
        },
    ],
    truncated: false,
    summary: { assignments: 1, roles: 1 },
});

const organizationRoleCapabilityCandidates = (): RoleCapabilityCandidates => {
    const roles = [
        { role_slug: 'administrator', role_name: 'Administrator' },
        { role_slug: 'editor', role_name: 'Editor' },
        { role_slug: 'subscriber', role_name: 'Subscriber' },
    ];
    return {
        schema_version: 1,
        preset_id: 'organization_library',
        assignments: [
            {
                assignment_key: 'administrators',
                template: 'administrator',
                suggested_role_slug: 'administrator',
                roles,
            },
            {
                assignment_key: 'managers',
                template: 'manager',
                suggested_role_slug: 'editor',
                roles,
            },
            {
                assignment_key: 'members',
                template: 'member',
                suggested_role_slug: 'subscriber',
                roles,
            },
        ],
        truncated: false,
        summary: { assignments: 3, roles: roles.length },
    };
};

const roleCapabilityOperation = (): AdoptionOperationV3 => ({
    ...visibilityOperation({
        status: 'awaiting_next_step',
        journal_revision: 3,
        operation_revision: 3,
        confirmation_posture: 'consumed',
        rollback: { status: 'available', reason_codes: [] },
        verification: { status: 'verified', reason_codes: [] },
        steps: visibilityOperation().steps.map((step) =>
            step.step_id === 'exposure_visibility' ? { ...step, status: 'verified' } : step,
        ),
    }),
    command_version: 3,
    issued_action: null,
    role_capability: {
        assignments: [
            {
                assignment_key: 'owner',
                role_slug: 'administrator',
                role_name: 'Administrator',
                template: 'administrator',
                additions: ['free_library_manage_catalogue'],
                progress: {
                    completed: 0,
                    changed: 0,
                    restored: 0,
                    pending: 1,
                    in_flight: false,
                },
                summary: { additions: 1 },
                status: 'planned',
                verification: { status: 'not_started', reason_codes: [] },
            },
        ],
        rollback: { status: 'not_available', reason_codes: [] },
        status: 'planned',
        summary: { assignments: 1, additions: 1 },
        verification: { status: 'not_started', reason_codes: [] },
    },
});

const roleConfirmationOperation = (
    action: 'apply_role_capabilities' | 'rollback_role_capabilities' = 'apply_role_capabilities',
): AdoptionOperationV3 => ({
    ...roleCapabilityOperation(),
    apply_ready: true,
    confirmation_posture: 'issued_once',
    issued_action: action,
    status: 'confirmation_issued',
});

const roleAppliedOperation = (): AdoptionOperationV3 => {
    const operation = roleCapabilityOperation();
    return {
        ...operation,
        journal_revision: 4,
        operation_revision: 4,
        steps: operation.steps.map((step) =>
            step.step_id === 'role_capability_adoption' ? { ...step, status: 'verified' } : step,
        ),
        role_capability: {
            ...operation.role_capability,
            assignments: operation.role_capability.assignments.map((assignment) => ({
                ...assignment,
                progress: {
                    completed: assignment.summary.additions,
                    changed: assignment.summary.additions,
                    restored: 0,
                    pending: 0,
                    in_flight: false,
                },
                status: 'verified',
                verification: { status: 'verified', reason_codes: [] },
            })),
            rollback: { status: 'available', reason_codes: [] },
            status: 'verified',
            verification: { status: 'verified', reason_codes: [] },
        },
    };
};

const roleRolledBackOperation = (): AdoptionOperationV3 => {
    const operation = roleAppliedOperation();
    return {
        ...operation,
        role_capability: {
            ...operation.role_capability,
            assignments: operation.role_capability.assignments.map((assignment) => ({
                ...assignment,
                progress: {
                    ...assignment.progress,
                    restored: assignment.summary.additions,
                },
                status: 'rolled_back',
            })),
            rollback: { status: 'rolled_back', reason_codes: [] },
            status: 'rolled_back',
        },
    };
};

const roleAppliedWithChangedCataloguePageOperation = (): AdoptionOperationV3 => {
    const operation = roleAppliedOperation();
    const page = appliedCataloguePageOperation().catalogue_page;
    return {
        ...operation,
        rollback: { status: 'not_available', reason_codes: [] },
        steps: operation.steps.map((step) =>
            step.step_id === 'catalogue_page_configuration'
                ? { ...step, status: 'verified' }
                : step,
        ),
        catalogue_page: {
            ...page,
            rollback: { status: 'available', reason_codes: [] },
            status: 'verified',
            verification: { status: 'verified', reason_codes: [] },
        },
    };
};

const roleNoWriteRolledBackOperation = (): AdoptionOperationV3 => {
    const operation = roleCapabilityOperation();
    return {
        ...operation,
        steps: operation.steps.map((step) =>
            step.step_id === 'role_capability_adoption' ? { ...step, status: 'verified' } : step,
        ),
        role_capability: {
            ...operation.role_capability,
            assignments: operation.role_capability.assignments.map((assignment) => ({
                ...assignment,
                status: 'rolled_back',
                verification: { status: 'verified', reason_codes: [] },
            })),
            rollback: { status: 'rolled_back', reason_codes: [] },
            status: 'rolled_back',
            verification: { status: 'verified', reason_codes: [] },
        },
    };
};

const roleApplyingOperation = (): AdoptionOperationV3 => {
    const operation = roleCapabilityOperation();
    return {
        ...operation,
        status: 'applying',
        role_capability: {
            ...operation.role_capability,
            assignments: operation.role_capability.assignments.map((assignment) => ({
                ...assignment,
                progress: { ...assignment.progress, in_flight: true },
                status: 'applying',
            })),
            status: 'applying',
        },
    };
};

const cataloguePageConfirmation = () => ({
    ...cataloguePageOperation(),
    apply_ready: true,
    confirmation_posture: 'issued_once' as const,
    status: 'confirmation_issued' as const,
    confirmation_token: '7'.repeat(64),
});

const appliedCataloguePageOperation = (): AdoptionOperationV2 => ({
    ...cataloguePageOperation(),
    rollback: { status: 'not_available', reason_codes: [] },
    steps: cataloguePageOperation().steps.map((step) =>
        step.step_id === 'catalogue_page_configuration' ? { ...step, status: 'verified' } : step,
    ),
    catalogue_page: {
        choice: { kind: 'use_existing' },
        page: { page_id: 42, title: 'Catalogue' },
        rollback: { status: 'available', reason_codes: [] },
        status: 'verified',
        verification: { status: 'verified', reason_codes: [] },
    },
});

const plannedRoleWithAppliedCataloguePageOperation = (): AdoptionOperationV3 => {
    const operation = roleCapabilityOperation();
    const pageOperation = appliedCataloguePageOperation();
    return {
        ...operation,
        rollback: { status: 'not_available', reason_codes: [] },
        steps: operation.steps.map((step) =>
            step.step_id === 'catalogue_page_configuration'
                ? { ...step, status: 'verified' }
                : step,
        ),
        catalogue_page: pageOperation.catalogue_page,
    };
};

const roleWithNoopCataloguePageOperation = (
    roleStatus: 'planned' | 'verified',
): AdoptionOperationV3 => {
    const operation = roleStatus === 'planned' ? roleCapabilityOperation() : roleAppliedOperation();
    return {
        ...operation,
        rollback: { status: 'available', reason_codes: [] },
        steps: operation.steps.map((step) =>
            step.step_id === 'catalogue_page_configuration'
                ? { ...step, status: 'verified' }
                : step,
        ),
        catalogue_page: {
            choice: { kind: 'preserve_current' },
            page: null,
            rollback: { status: 'rolled_back', reason_codes: [] },
            status: 'verified',
            verification: { status: 'verified', reason_codes: [] },
        },
    };
};

const plannedRolePageRollbackConfirmation = () => ({
    ...plannedRoleWithAppliedCataloguePageOperation(),
    apply_ready: true,
    confirmation_posture: 'issued_once' as const,
    issued_action: 'rollback_catalogue_page' as const,
    status: 'confirmation_issued' as const,
    confirmation_token: '8'.repeat(64),
});

const rolledBackCataloguePageOperation = (): AdoptionOperationV2 => ({
    ...appliedCataloguePageOperation(),
    rollback: { status: 'available', reason_codes: [] },
    catalogue_page: {
        ...appliedCataloguePageOperation().catalogue_page,
        rollback: { status: 'rolled_back', reason_codes: [] },
        status: 'rolled_back',
    },
});

const pendingV2VisibilityRollback = (): AdoptionOperationV2 => ({
    ...rolledBackCataloguePageOperation(),
    status: 'rollback_pending',
});

const rolledBackV2VisibilityOperation = (): AdoptionOperationV2 => {
    const operation = cataloguePageOperation();
    return {
        ...operation,
        rollback: { status: 'rolled_back', reason_codes: [] },
        verification: { status: 'verified', reason_codes: [] },
        steps: operation.steps.map((step) =>
            step.step_id === 'exposure_visibility' ||
            step.step_id === 'catalogue_page_configuration'
                ? { ...step, status: 'verified' }
                : step,
        ),
        catalogue_page: {
            choice: { kind: 'preserve_current' },
            page: null,
            rollback: { status: 'rolled_back', reason_codes: [] },
            status: 'verified',
            verification: { status: 'verified', reason_codes: [] },
        },
    };
};

const visibilityOperation = (overrides: Partial<AdoptionOperation> = {}): AdoptionOperation => ({
    ...adoptionOperation(),
    steps: [
        {
            step_id: 'installation_identity',
            status: 'planned',
            reason_codes: [],
        },
        {
            step_id: 'exposure_visibility',
            status: 'planned',
            reason_codes: [],
        },
        {
            step_id: 'role_capability_adoption',
            status: 'planned',
            reason_codes: [],
        },
        {
            step_id: 'catalogue_page_configuration',
            status: 'planned',
            reason_codes: [],
        },
    ],
    ...overrides,
});

const adoptionConfirmation = (
    action: 'apply_visibility' | 'rollback_visibility' = 'apply_visibility',
): AdoptionConfirmation => ({
    ...visibilityOperation({ journal_revision: 2, operation_revision: 2 }),
    apply_ready: true,
    confirmation_posture: 'issued_once',
    confirmation_token: 'e'.repeat(64),
    status: 'confirmation_issued',
    steps: [
        {
            step_id: 'installation_identity',
            status: 'planned',
            reason_codes: [],
        },
        {
            step_id: 'exposure_visibility',
            status: action === 'rollback_visibility' ? 'verified' : 'planned',
            reason_codes: [],
        },
    ],
});

const appliedVisibilityOperation = (): AdoptionOperation =>
    visibilityOperation({
        journal_revision: 3,
        operation_revision: 3,
        confirmation_posture: 'consumed',
        status: 'awaiting_next_step',
        rollback: { status: 'available', reason_codes: [] },
        steps: visibilityOperation().steps.map((step) =>
            step.step_id === 'exposure_visibility' ? { ...step, status: 'verified' } : step,
        ),
        verification: { status: 'verified', reason_codes: [] },
    });

const visibilityApplyConfirmationOperation = (): AdoptionOperation =>
    visibilityOperation({
        journal_revision: 2,
        operation_revision: 2,
        apply_ready: true,
        confirmation_posture: 'issued_once',
        status: 'confirmation_issued',
    });

const applyingVisibilityOperation = (): AdoptionOperation =>
    visibilityOperation({
        journal_revision: 3,
        operation_revision: 3,
        confirmation_posture: 'consumed',
        status: 'applying',
        steps: visibilityOperation().steps.map((step) =>
            step.step_id === 'exposure_visibility' ? { ...step, status: 'failed' } : step,
        ),
        verification: { status: 'failed', reason_codes: ['verification_failed'] },
    });

const rollbackConfirmation = (): AdoptionConfirmation => ({
    ...appliedVisibilityOperation(),
    journal_revision: 4,
    operation_revision: 4,
    apply_ready: true,
    confirmation_posture: 'issued_once',
    status: 'confirmation_issued',
    confirmation_token: 'f'.repeat(64),
});

const rolledBackVisibilityOperation = (): AdoptionOperation => ({
    ...appliedVisibilityOperation(),
    journal_revision: 5,
    operation_revision: 5,
    rollback: { status: 'rolled_back', reason_codes: [] },
});

const adoptionArchiveResult = (): AdoptionArchiveResult => ({
    active_operation: null,
    before_fingerprint: 'a'.repeat(64),
    command_version: 1,
    journal_revision: 3,
    operation_id: 'fl_adopt_' + 'b'.repeat(32),
    operation_revision: 3,
    plan_fingerprint: 'c'.repeat(64),
    preset_id: 'personal_vault',
    reason_codes: ['state_drifted'],
    schema_version: 1,
    status: 'drifted',
    target_fingerprint: 'd'.repeat(64),
});

const adoptionFinalizeResult = (
    status: 'verified' | 'rolled_back' = 'verified',
): AdoptionFinalizeResult => ({
    active_operation: null,
    before_fingerprint: 'a'.repeat(64),
    command_version: 1,
    journal_revision: 3,
    operation_id: 'fl_adopt_' + 'b'.repeat(32),
    operation_revision: 3,
    plan_fingerprint: 'c'.repeat(64),
    preset_id: 'personal_vault',
    reason_codes: [],
    schema_version: 1,
    status,
    target_fingerprint: 'd'.repeat(64),
});

const adoptionAbandonResult = (): AdoptionAbandonResult => ({
    ...adoptionFinalizeResult(),
    status: 'abandoned',
});

const emptyAdoptionStatus = (): AdoptionStatus => ({
    command_version: 1,
    journal_revision: 0,
    schema_version: 1,
    active_operation: null,
    terminal_summaries: [],
});

const activeAdoptionStatus = (): AdoptionStatus => ({
    command_version: 1,
    journal_revision: 2,
    schema_version: 1,
    active_operation: {
        ...adoptionOperation(),
        journal_revision: 2,
        operation_revision: 2,
    },
    terminal_summaries: [
        {
            before_fingerprint: 'e'.repeat(64),
            operation_id: 'fl_adopt_' + 'f'.repeat(32),
            operation_revision: 0 + 1,
            plan_fingerprint: '1'.repeat(64),
            preset_id: 'personal_vault',
            reason_codes: ['no_changes_required'],
            status: 'verified',
            target_fingerprint: '2'.repeat(64),
        },
    ],
});

const adoptionStatusWithActive = (operation: AdoptionOperationAny): AdoptionStatus => ({
    command_version: operation.command_version,
    journal_revision: operation.journal_revision,
    schema_version: 1,
    active_operation: operation,
    terminal_summaries: [],
});

const preview = (
    presetId: string,
    catalogue: 'public' | 'members_only' = 'members_only',
): ExposurePreview => ({
    schema_version: 1,
    preset_contract_schema_version: 1,
    preview_only: true,
    preview_ready: true,
    apply_ready: false,
    preset_id: presetId,
    exposure_target: {
        kind: 'explicit_default',
        catalogue_visibility: catalogue,
        access_visibility: 'members_only',
    },
    cards: [
        {
            dimension: 'discovery',
            intent: 'members_only_catalogue_discovery_default',
            legacy_setting_effect: 'catalogue_visibility',
            effective_status: 'conditional',
            requires: [],
            deferred_reason: 'publication_audience_and_discovery_policy_remain_authoritative',
        },
    ],
    posture: {
        applied: false,
        persisted: false,
        policy_decision: false,
        legacy_policy_authoritative: true,
    },
    reason_codes: [],
});

const deferred = <T,>() => {
    let resolve!: (value: T) => void;
    let reject!: (error: unknown) => void;
    const promise = new Promise<T>((nextResolve, nextReject) => {
        resolve = nextResolve;
        reject = nextReject;
    });
    return { promise, resolve, reject };
};

const createClient = (overrides: Partial<SetupApiClient> = {}): SetupApiClient => ({
    isCurrent: () => true,
    getRun: async () => ({ status: 'open', type: null, name: null, page: null, defaultPage: null }),
    runSetup: async () => Promise.reject(new Error('The advanced setup goes step by step.')),
    getState: async () => state(),
    getPresentation: async () => publicPresentationState(),
    getPresets: async () => presets(),
    getCataloguePageCandidates: async (): Promise<CataloguePageCandidates> => ({
        schema_version: 1,
        candidates: [],
        truncated: false,
    }),
    getRoleCapabilityCandidates: async () => roleCapabilityCandidates(),
    getAdoptionStatus: async () => emptyAdoptionStatus(),
    previewExposure: async (presetId: string, choices: ExposureChoice) => {
        void choices;
        return preview(presetId);
    },
    replaceState: async (command: SetupCommand) => {
        void command;
        return state(5);
    },
    replacePresentation: async (command: PublicPresentationCommand) => {
        void command;
        return publicPresentationState(3);
    },
    previewAdoption: async (command: AdoptionPreviewCommand) => {
        void command;
        return adoptionOperation();
    },
    confirmAdoption: async (command: AdoptionConfirmationCommand) => {
        void command;
        return adoptionConfirmation();
    },
    applyAdoptionVisibility: async (command: AdoptionVisibilityCommand) => {
        void command;
        return adoptionOperation();
    },
    rollbackAdoptionVisibility: async (command: AdoptionVisibilityCommand) => {
        void command;
        return adoptionOperation();
    },
    prepareAdoptionCataloguePage: async (command: AdoptionPagePreparationCommand) => {
        void command;
        return cataloguePageOperation();
    },
    applyAdoptionCataloguePage: async (command: AdoptionPageExecutionCommand) => {
        void command;
        return cataloguePageOperation();
    },
    rollbackAdoptionCataloguePage: async (command: AdoptionPageExecutionCommand) => {
        void command;
        return cataloguePageOperation();
    },
    archiveDriftedAdoption: async (command: ArchiveDriftedAdoptionCommand) => {
        void command;
        return adoptionArchiveResult();
    },
    finalizeAdoption: async () => adoptionFinalizeResult(),
    abandonAdoption: async () => adoptionAbandonResult(),
    resumeAdoptionVisibility: async (command: ResumeVisibilityCommand) => {
        void command;
        return adoptionOperation();
    },
    resumeAdoptionCataloguePage: async (command: ResumeCataloguePageCommand) => {
        void command;
        return cataloguePageOperation();
    },
    prepareAdoptionRoleCapabilities: async () => roleCapabilityOperation(),
    applyAdoptionRoleCapabilities: async () => roleCapabilityOperation(),
    rollbackAdoptionRoleCapabilities: async () => roleCapabilityOperation(),
    resumeAdoptionRoleCapabilities: async () => roleCapabilityOperation(),
    ...overrides,
});

// These contract fixtures supply their own transport and lifetime; live capture is tested separately.
const createFixtureSetupApiClient = (
    bootstrap: Parameters<typeof createSetupApiClient>[0],
    fetcher: Parameters<typeof createSetupApiClient>[1],
) => createSetupApiClient(bootstrap, fetcher, () => true);

const validBootstrap = {
    rest_url: 'https://example.test/wp-json/free-library/v1/',
    rest_nonce: 'nonce-value',
};

const settle = async () => {
    await act(async () => {
        await Promise.resolve();
        await Promise.resolve();
        await Promise.resolve();
    });
};

const input = (mount: HTMLElement, selector: string, value: string) => {
    const element = mount.querySelector<HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement>(
        selector,
    );
    if (!element) throw new Error(`Missing ${selector}`);
    const descriptor = Object.getOwnPropertyDescriptor(Object.getPrototypeOf(element), 'value');
    descriptor?.set?.call(element, value);
    act(() =>
        element.dispatchEvent(
            new Event(element instanceof HTMLSelectElement ? 'change' : 'input', {
                bubbles: true,
            }),
        ),
    );
    return element;
};

let roots: Root[] = [];

const renderAssistant = (client: SetupApiClient, onUnsaved?: (unsaved: boolean) => void) => {
    const mount = document.createElement('div');
    document.body.appendChild(mount);
    const root = createRoot(mount);
    roots.push(root);
    act(() => {
        root.render(
            <NotificationsProvider>
                <SetupAssistant client={client} {...(onUnsaved && { onUnsaved })} />
            </NotificationsProvider>,
        );
    });
    return mount;
};

const renderAssistantWithoutNotifications = (client: SetupApiClient) => {
    const mount = document.createElement('div');
    document.body.appendChild(mount);
    const root = createRoot(mount);
    roots.push(root);
    act(() => {
        root.render(<SetupAssistant client={client} />);
    });
    return mount;
};

const clickNotificationButton = (label: string) => {
    const host = document.querySelector<HTMLElement>('[data-free-library-notifications="true"]');
    const button = Array.from(host?.shadowRoot?.querySelectorAll('button') || []).find(
        (candidate) => candidate.textContent === label,
    ) as HTMLButtonElement | undefined;
    expect(button).toBeDefined();
    act(() => button?.click());
};

const renderBootstrapError = () => {
    const mount = document.createElement('div');
    document.body.appendChild(mount);
    const root = createRoot(mount);
    roots.push(root);
    act(() =>
        root.render(
            <NotificationsProvider>
                <SetupBootstrapError />
            </NotificationsProvider>,
        ),
    );
    return mount;
};

beforeEach(() => document.body.replaceChildren());
afterEach(() => {
    act(() => roots.forEach((root) => root.unmount()));
    roots = [];
    document.body.replaceChildren();
});

describe('setup assistant', () => {
    test('validates bootstrap strictly and fails closed without a client', () => {
        expect(validateManagementBootstrap(validBootstrap)).toEqual(validBootstrap);
        for (const candidate of [
            undefined,
            null,
            {},
            { ...validBootstrap, unexpected: true },
            { rest_url: '/wp-json/free-library/v1/', rest_nonce: 'nonce-value' },
            { rest_url: 'javascript:void(0)', rest_nonce: 'nonce-value' },
            {
                rest_url: 'https://user:pass@example.test/wp-json/free-library/v1/',
                rest_nonce: 'nonce-value',
            },
            {
                rest_url: 'https://example.test/wp-json/free-library/v1/#',
                rest_nonce: 'nonce-value',
            },
            {
                rest_url: 'https://example.test/wp-json/free-library/v1/#fragment',
                rest_nonce: 'nonce-value',
            },
            { rest_url: validBootstrap.rest_url, rest_nonce: ' ' },
        ]) {
            expect(validateManagementBootstrap(candidate)).toBeNull();
        }
        const mount = renderBootstrapError();
        expect(mount.querySelector('[role="alert"]')?.textContent).toContain(
            'could not verify its secure connection settings',
        );
    });

    test('validates the exact public-presentation envelope and public text constraints', () => {
        expect(validatePublicPresentationState(publicPresentationState())).toEqual(
            publicPresentationState(),
        );
        expect(validatePublicPresentationState(publicPresentationState(0, false))).toEqual(
            publicPresentationState(0, false),
        );

        const configured = publicPresentationState() as unknown as Record<string, unknown>;
        expect(validatePublicPresentationState({ ...configured, extra: true })).toBeNull();
        expect(
            validatePublicPresentationState({
                ...publicPresentationState(0, false),
                revision: 1,
            }),
        ).toBeNull();
        expect(
            validatePublicPresentationState({
                ...publicPresentationState(),
                configured: false,
            }),
        ).toBeNull();
        expect(
            validatePublicPresentationState({
                ...publicPresentationState(),
                presentation: {
                    ...publicPresentationState().presentation,
                    unexpected: true,
                },
            }),
        ).toBeNull();

        for (const catalogueName of [
            'https://example.test',
            'mailto:library@example.test',
            'Markup <bad>',
            'Line\u2028break',
            'x'.repeat(191),
            '🙂'.repeat(48),
        ]) {
            expect(
                validatePublicPresentationState({
                    ...publicPresentationState(),
                    presentation: {
                        catalogue_name: catalogueName,
                        catalogue_summary: 'A valid summary.',
                    },
                }),
            ).toBeNull();
        }
        expect(
            validatePublicPresentationDraft({
                catalogueName: 'javascript:alert',
                catalogueSummary: 'A valid summary.',
            }).catalogueName,
        ).toBeTruthy();
        expect(
            validatePublicPresentationDraft({
                catalogueName: 'Valid catalogue',
                catalogueSummary: 'Line\ncopy',
            }).catalogueSummary,
        ).toBeTruthy();
        const phpTrimCompatible = {
            ...publicPresentationState(),
            presentation: {
                catalogue_name: '\u00a0Research Catalogue',
                catalogue_summary: 'Public summary.\ufeff',
            },
        };
        expect(validatePublicPresentationState(phpTrimCompatible)).toEqual(phpTrimCompatible);
        expect(
            validatePublicPresentationDraft({
                catalogueName: '\u00a0Research Catalogue',
                catalogueSummary: 'Public summary.\ufeff',
            }),
        ).toEqual({});
        expect(
            publicPresentationCommandFromDraft(publicPresentationState(), {
                catalogueName: '  \u00a0Research Catalogue  ',
                catalogueSummary: '  Public summary.\ufeff  ',
            }).presentation,
        ).toEqual({
            catalogue_name: '\u00a0Research Catalogue',
            catalogue_summary: 'Public summary.\ufeff',
        });
        expect(isPublicPresentationConflict({ status: 409 })).toBe(true);
        expect(
            isPublicPresentationConflict({
                code: 'free_library_public_presentation_revision_conflict',
            }),
        ).toBe(true);
        expect(isPublicPresentationConflict({ status: 500 })).toBe(false);
    });

    test('uses one protected presentation endpoint with exact GET and PUT contracts', async () => {
        const calls: APIFetchOptions<true>[] = [];
        const fetcher = async <T,>(options: APIFetchOptions<true>): Promise<T> => {
            calls.push(options);
            return publicPresentationState(options.method === 'PUT' ? 3 : 2) as T;
        };
        const client = createFixtureSetupApiClient(validBootstrap, fetcher);
        await client.getPresentation();
        const command: PublicPresentationCommand = {
            command: 'public_presentation.replace',
            command_version: 1,
            expected_revision: 2,
            presentation: {
                catalogue_name: 'Updated catalogue',
                catalogue_summary: 'Updated public summary.',
            },
        };
        await client.replacePresentation(command);

        expect(calls.map((call) => call.url)).toEqual([
            'https://example.test/wp-json/free-library/v1/setup/presentation',
            'https://example.test/wp-json/free-library/v1/setup/presentation',
        ]);
        expect(calls.map((call) => call.method)).toEqual([undefined, 'PUT']);
        expect(calls[1]?.data).toEqual(command);
        expect(
            calls.every(
                (call) => !call.path && call.headers?.['X-WP-Nonce'] === validBootstrap.rest_nonce,
            ),
        ).toBe(true);

        const invalidClient = createFixtureSetupApiClient(
            validBootstrap,
            async <T,>() => ({ ...publicPresentationState(), unexpected: true }) as T,
        );
        await expect(invalidClient.getPresentation()).rejects.toMatchObject({
            code: 'free_library_setup_invalid_response',
        });
        await expect(invalidClient.replacePresentation(command)).rejects.toMatchObject({
            code: 'free_library_setup_invalid_response',
        });
    });

    test('uses absolute setup URLs and a per-request nonce without global middleware', async () => {
        const calls: APIFetchOptions<true>[] = [];
        const fetcher = async <T,>(options: APIFetchOptions<true>): Promise<T> => {
            calls.push(options);
            const url = String(options.url);
            if (url.includes('setup/exposure-preview')) return preview('personal_vault') as T;
            if (url.includes('setup/adoption/preview')) {
                return adoptionOperation() as T;
            }
            if (url.includes('setup/adoption')) {
                return emptyAdoptionStatus() as T;
            }
            return state() as T;
        };
        const client = createFixtureSetupApiClient(validBootstrap, fetcher);
        await client.getState();
        await client.getAdoptionStatus();
        await client.previewExposure('personal_vault', {});
        await client.previewAdoption({
            command: 'installation_adoption.preview',
            command_version: 1,
            expected_setup_revision: 4,
            preset_id: 'personal_vault',
            exposure_choices: {},
        });
        await client.replaceState({
            command: 'installation_context.replace',
            command_version: 1,
            expected_revision: 4,
            installation: {
                setup_status: 'configured',
                compatibility_profile: 'neutral',
                identity: { kind: 'personal', name: 'A', slug: '' },
            },
        });
        expect(calls.map((call) => call.url)).toEqual([
            'https://example.test/wp-json/free-library/v1/setup/state',
            'https://example.test/wp-json/free-library/v1/setup/adoption',
            'https://example.test/wp-json/free-library/v1/setup/exposure-preview',
            'https://example.test/wp-json/free-library/v1/setup/adoption/preview',
            'https://example.test/wp-json/free-library/v1/setup/state',
        ]);
        expect(
            calls.every(
                (call) => !call.path && call.headers?.['X-WP-Nonce'] === validBootstrap.rest_nonce,
            ),
        ).toBe(true);
        expect(calls[3]?.data).toEqual({
            command: 'installation_adoption.preview',
            command_version: 1,
            expected_setup_revision: 4,
            preset_id: 'personal_vault',
            exposure_choices: {},
        });
    });

    test('finalizes through the exact protected endpoint and rejects malformed commands/results', async () => {
        const calls: APIFetchOptions<true>[] = [];
        const command: AdoptionFinalizeCommand = {
            command: 'installation_adoption.finalize',
            command_version: 1,
            expected_journal_revision: 2,
            expected_operation_revision: 2,
            operation_id: 'fl_adopt_' + 'b'.repeat(32),
            plan_fingerprint: 'c'.repeat(64),
        };
        const fetcher = async <T,>(options: APIFetchOptions<true>): Promise<T> => {
            calls.push(options);
            return adoptionFinalizeResult() as T;
        };
        const client = createFixtureSetupApiClient(validBootstrap, fetcher);
        await client.finalizeAdoption(command);
        expect(calls).toHaveLength(1);
        expect(calls[0]?.url).toBe(
            'https://example.test/wp-json/free-library/v1/setup/adoption/finalize',
        );
        expect(calls[0]?.method).toBe('POST');
        expect(calls[0]?.data).toEqual(command);
        expect(calls[0]?.headers?.['X-WP-Nonce']).toBe(validBootstrap.rest_nonce);
        expect(validateAdoptionFinalizeCommand(command)).toEqual(command);
        expect(validateAdoptionFinalizeCommand({ ...command, unexpected: true })).toBeNull();
        expect(
            validateAdoptionFinalizeResult({
                ...adoptionFinalizeResult(),
                finalization_command_version: 2,
            }),
        ).toBeNull();
        const invalidClient = createFixtureSetupApiClient(
            validBootstrap,
            async <T,>() =>
                ({
                    ...adoptionFinalizeResult(),
                    active_operation: {},
                }) as T,
        );
        await expect(invalidClient.finalizeAdoption(command)).rejects.toMatchObject({
            code: 'free_library_setup_invalid_response',
        });
    });

    test('recognizes only the bounded stable finalization states', () => {
        const iarf = adoptionOperation('iarf_organization');
        iarf.reason_codes = ['iarf_preserve_current', 'no_changes_required'];
        expect(adoptionFinalizationOutcome(iarf)).toBe('verified');
        expect(
            adoptionFinalizationOutcome({
                ...iarf,
                reason_codes: [],
            }),
        ).toBeNull();

        expect(adoptionFinalizationOutcome(rolledBackVisibilityOperation())).toBe('rolled_back');

        const v2 = rolledBackCataloguePageOperation();
        expect(
            adoptionFinalizationOutcome({
                ...v2,
                rollback: { status: 'rolled_back', reason_codes: [] },
                verification: { status: 'verified', reason_codes: [] },
            }),
        ).toBe('rolled_back');

        const roleAppliedNoPage = roleAppliedOperation();
        roleAppliedNoPage.steps = roleAppliedNoPage.steps.filter(
            (step) => step.step_id !== 'catalogue_page_configuration',
        );
        expect(adoptionFinalizationOutcome(roleAppliedNoPage)).toBe('verified');
        expect(adoptionFinalizationOutcome(roleAppliedWithChangedCataloguePageOperation())).toBe(
            'verified',
        );

        const noWriteRolledBack = roleNoWriteRolledBackOperation();
        expect(
            adoptionFinalizationOutcome({
                ...noWriteRolledBack,
                rollback: { status: 'rolled_back', reason_codes: [] },
            }),
        ).toBe('rolled_back');

        const partialCompensation = roleRolledBackOperation();
        partialCompensation.role_capability = {
            ...partialCompensation.role_capability,
            assignments: partialCompensation.role_capability.assignments.map((assignment) => ({
                ...assignment,
                additions: ['free_library_manage_catalogue', 'free_library_manage_members'],
                summary: { additions: 2 },
                progress: {
                    completed: 1,
                    changed: 1,
                    restored: 1,
                    pending: 1,
                    in_flight: false,
                },
            })),
            summary: { assignments: 1, additions: 2 },
        };
        partialCompensation.rollback = {
            status: 'rolled_back',
            reason_codes: [],
        };
        expect(adoptionFinalizationOutcome(partialCompensation)).toBe('rolled_back');
        expect(
            adoptionFinalizationOutcome({
                ...partialCompensation,
                role_capability: {
                    ...partialCompensation.role_capability,
                    assignments: partialCompensation.role_capability.assignments.map(
                        (assignment) => ({
                            ...assignment,
                            progress: {
                                ...assignment.progress,
                                completed: 0,
                                changed: 0,
                                restored: 0,
                                pending: 1,
                            },
                        }),
                    ),
                },
            }),
        ).toBeNull();
        expect(
            adoptionFinalizationOutcome({
                ...partialCompensation,
                role_capability: {
                    ...partialCompensation.role_capability,
                    assignments: partialCompensation.role_capability.assignments.map(
                        (assignment) => ({
                            ...assignment,
                            progress: {
                                ...assignment.progress,
                                restored: 0,
                            },
                        }),
                    ),
                },
            }),
        ).toBeNull();

        const v3RolledBack = roleRolledBackOperation();
        expect(
            adoptionFinalizationOutcome({
                ...v3RolledBack,
                rollback: { status: 'rolled_back', reason_codes: [] },
                verification: { status: 'verified', reason_codes: [] },
            }),
        ).toBe('rolled_back');
    });

    test('accepts the empty PHP template list only for the organisation preserve-current preset', () => {
        const schema = presets();
        const iarf = schema.presets.iarf_organization;
        const withTemplates = (templates: unknown) => ({
            ...schema,
            presets: {
                ...schema.presets,
                iarf_organization: {
                    ...iarf,
                    role_template_intent: { posture: 'preserve_current', templates },
                },
            },
        });
        expect(validatePresetSchema(withTemplates([]))).not.toBeNull();
        expect(validatePresetSchema(withTemplates(['administrator']))).toBeNull();
        expect(
            validatePresetSchema({
                ...schema,
                presets: {
                    ...schema.presets,
                    personal_vault: {
                        ...schema.presets.personal_vault,
                        role_template_intent: { posture: 'future_adoption_target', templates: [] },
                    },
                },
            }),
        ).toBeNull();
    });

    test('appends setup endpoints to a plain rest_route URL while preserving other query parameters', async () => {
        const calls: APIFetchOptions<true>[] = [];
        const fetcher = async <T,>(options: APIFetchOptions<true>): Promise<T> => {
            calls.push(options);
            const url = decodeURIComponent(String(options.url));
            if (url.includes('setup/presets')) return presets() as T;
            if (url.includes('setup/exposure-preview')) return preview('personal_vault') as T;
            if (url.includes('setup/adoption/preview')) {
                return adoptionOperation() as T;
            }
            if (url.includes('setup/adoption')) {
                return emptyAdoptionStatus() as T;
            }
            return state() as T;
        };
        const client = createFixtureSetupApiClient(
            {
                rest_url: 'https://example.test/?rest_route=/free-library/v1/&context=admin',
                rest_nonce: 'nonce-value',
            },
            fetcher,
        );

        await client.getState();
        await client.getPresets();
        await client.getAdoptionStatus();
        await client.previewExposure('personal_vault', {});
        await client.previewAdoption({
            command: 'installation_adoption.preview',
            command_version: 1,
            expected_setup_revision: 4,
            preset_id: 'personal_vault',
            exposure_choices: {},
        });
        await client.replaceState({
            command: 'installation_context.replace',
            command_version: 1,
            expected_revision: 4,
            installation: {
                setup_status: 'configured',
                compatibility_profile: 'neutral',
                identity: { kind: 'personal', name: 'A', slug: '' },
            },
        });

        const urls = calls.map((call) => new URL(String(call.url)));
        expect(urls.map((url) => url.searchParams.get('rest_route'))).toEqual([
            '/free-library/v1/setup/state',
            '/free-library/v1/setup/presets',
            '/free-library/v1/setup/adoption',
            '/free-library/v1/setup/exposure-preview',
            '/free-library/v1/setup/adoption/preview',
            '/free-library/v1/setup/state',
        ]);
        expect(
            urls.every(
                (url) => url.pathname === '/' && url.searchParams.get('context') === 'admin',
            ),
        ).toBe(true);
        expect(
            calls.every((call) => !call.path && call.headers?.['X-WP-Nonce'] === 'nonce-value'),
        ).toBe(true);
    });

    test('recognizes conflicts only from bounded status or code', () => {
        expect(isSetupConflict({ status: 409 })).toBe(true);
        expect(isSetupConflict({ data: { status: 409 } })).toBe(true);
        expect(isSetupConflict({ code: 'free_library_setup_revision_conflict' })).toBe(true);
        expect(
            isSetupConflict({
                status: 500,
                message: 'The setup state changed in another session.',
            }),
        ).toBe(false);
    });

    test('maps every known preview dimension and reason, with generic unknown fallbacks', () => {
        for (const dimension of [
            'discovery',
            'content_read',
            'content_download',
            'interaction',
            'indexability',
        ]) {
            expect(previewDimensionLabel(dimension)).not.toBe(dimension);
        }
        expect(previewDimensionLabel('future_dimension')).toBe('Other preview dimension');
        expect(previewReasonLabel('future_reason')).toBe(
            'This preview dimension remains governed by existing policy.',
        );
        for (const presetId of [
            'personal_vault',
            'private_circle',
            'family_library',
            'personal_publisher',
            'organization_library',
            'iarf_organization',
        ]) {
            expect(presetLabel(presetId)).not.toBe(presetId);
        }
        expect(presetLabel('future_preset')).toBe('Other setup preset');
    });

    test('labels every bounded adoption reason code', () => {
        const fallback = adoptionReasonLabel('future_reason');
        for (const code of ADOPTION_REASON_CODES) {
            const label = adoptionReasonLabel(code);
            expect(label.length).toBeGreaterThan(0);
            expect(label).not.toBe(fallback);
        }
    });

    test('does not infer a compatibility profile for an unconfigured installation', () => {
        const unconfigured = state(0);
        unconfigured.configuration_source = 'legacy';
        unconfigured.installation.setup_status = 'unconfigured';
        unconfigured.installation.compatibility_profile = 'neutral';
        unconfigured.installation.identity = { kind: null, name: '', slug: '' };
        expect(draftFromState(unconfigured).compatibilityProfile).toBeNull();
        expect(draftFromState(unconfigured).identityKind).toBeNull();
    });

    test('loads state and presets and keeps preset selection preview-only', async () => {
        const replaceCalls: SetupCommand[] = [];
        const mount = renderAssistant(
            createClient({
                replaceState: async (command) => {
                    replaceCalls.push(command);
                    return state(5);
                },
            }),
        );
        await settle();

        expect(mount.querySelector<HTMLInputElement>('#free-library-setup-name')?.value).toBe(
            'Existing Library',
        );
        expect(mount.textContent).toContain('Preview only');
        expect(mount.textContent).toContain(
            'No settings, permissions, or capabilities have been changed.',
        );
        expect(mount.textContent).not.toContain('Apply preset');
        expect(replaceCalls).toHaveLength(0);
    });

    test('renders active and terminal adoption status without private identifiers', async () => {
        const mount = renderAssistant(
            createClient({ getAdoptionStatus: async () => activeAdoptionStatus() }),
        );
        await settle();
        expect(mount.textContent).toContain('Active preview');
        expect(mount.textContent).toContain('Preview created');
        expect(mount.textContent).toContain('Completed adoption records');
        expect(mount.textContent).toContain('Verified');
        expect(mount.textContent).not.toContain('fl_adopt_');
        expect(mount.textContent).not.toContain('e'.repeat(64));
        expect(mount.textContent).not.toContain('Prepare one-time visibility confirmation');
        expect(mount.textContent).not.toContain('Apply visibility settings');
    });

    test('renders the bounded role-capability drift summary', async () => {
        const status = activeAdoptionStatus();
        status.active_operation = null;
        status.terminal_summaries = [
            {
                ...required(status.terminal_summaries[0]),
                reason_codes: ['role_capability_drifted'],
                status: 'drifted',
            },
        ];
        const mount = renderAssistant(createClient({ getAdoptionStatus: async () => status }));
        await settle();
        expect(mount.textContent).toContain(
            'A selected role capability changed outside this adoption preview.',
        );
    });

    test('does not expose visibility controls for a preserve-current organisation preview', async () => {
        const mount = renderAssistant(
            createClient({
                previewAdoption: async () => adoptionOperation('iarf_organization'),
            }),
        );
        await settle();
        input(mount, '#free-library-setup-preset', 'iarf_organization');
        await settle();
        const previewButton = mount.querySelector<HTMLButtonElement>(
            '#free-library-setup-adoption-preview',
        );
        act(() => previewButton?.click());
        await settle();
        expect(mount.textContent).not.toContain('Prepare one-time visibility confirmation');
        expect(mount.textContent).not.toContain('Apply visibility settings');
    });

    test('offers explicit completion for an exact zero-step organisation record', async () => {
        const operation = adoptionOperation('iarf_organization');
        operation.reason_codes = ['iarf_preserve_current', 'no_changes_required'];
        const mount = renderAssistant(
            createClient({
                getAdoptionStatus: async () => adoptionStatusWithActive(operation),
            }),
        );
        await settle();
        expect(mount.textContent).toContain('I have reviewed this adoption record');
        expect(mount.textContent).not.toContain('Complete adoption');
        act(() =>
            Array.from(mount.querySelectorAll('button'))
                .find((button) => button.textContent === 'I have reviewed this adoption record')
                ?.click(),
        );
        await settle();
        expect(mount.textContent).toContain('Complete adoption');
    });

    test('creates an explicit adoption preview with exact fixed and choice payloads', async () => {
        const calls: AdoptionPreviewCommand[] = [];
        const mount = renderAssistant(
            createClient({
                previewAdoption: async (command) => {
                    calls.push(command);
                    return adoptionOperation(command.preset_id);
                },
            }),
        );
        await settle();
        const button = () =>
            mount.querySelector<HTMLButtonElement>('#free-library-setup-adoption-preview');
        expect(button()?.disabled).toBe(false);
        expect(calls).toHaveLength(0);
        act(() => button()?.click());
        await settle();
        expect(calls[0]).toEqual({
            command: 'installation_adoption.preview',
            command_version: 1,
            expected_setup_revision: 4,
            preset_id: 'personal_vault',
            exposure_choices: {},
        });

        input(mount, '#free-library-setup-preset', 'organization_library');
        await settle();
        input(mount, '#free-library-setup-catalogue-visibility', 'public');
        input(mount, '#free-library-setup-access-visibility', 'members_only');
        await settle();
        act(() => button()?.click());
        await settle();
        expect(calls[1]).toEqual({
            command: 'installation_adoption.preview',
            command_version: 1,
            expected_setup_revision: 4,
            preset_id: 'organization_library',
            exposure_choices: {
                catalogue_visibility: 'public',
                access_visibility: 'members_only',
            },
        });
    });

    test('the preset chooser names the features a preset defers', async () => {
        const mount = renderAssistant(createClient());
        await settle();
        expect(mount.textContent).toContain('Not available yet for this preset:');
        expect(mount.textContent).toContain('Source connectors');
        input(mount, '#free-library-setup-preset', 'private_circle');
        await settle();
        expect(mount.textContent).toContain('Not available yet for this preset:');
        expect(mount.textContent).toContain('Source connectors');
        input(mount, '#free-library-setup-preset', 'family_library');
        await settle();
        expect(mount.textContent).toContain('Family library');
        expect(mount.textContent).toContain('Source connectors');
    });

    test('does not request a choice-required exposure preview until both choices are valid', async () => {
        const previewCalls: Array<{ presetId: string; choices: ExposureChoice }> = [];
        const mount = renderAssistant(
            createClient({
                previewExposure: async (presetId, choices) => {
                    previewCalls.push({ presetId, choices });
                    const complete =
                        (choices.catalogue_visibility === 'public' ||
                            choices.catalogue_visibility === 'members_only') &&
                        (choices.access_visibility === 'public' ||
                            choices.access_visibility === 'members_only');
                    if (presetId === 'private_circle' && !complete) {
                        throw { status: 400, code: 'free_library_setup_exposure_preview_invalid' };
                    }
                    return preview(
                        presetId,
                        choices.catalogue_visibility === 'public' ? 'public' : 'members_only',
                    );
                },
            }),
        );
        await settle();
        expect(previewCalls).toEqual([{ presetId: 'personal_vault', choices: {} }]);

        input(mount, '#free-library-setup-preset', 'private_circle');
        await settle();
        expect(previewCalls).toHaveLength(1);
        expect(mount.textContent).not.toContain('exposure preview could not be loaded');

        input(mount, '#free-library-setup-catalogue-visibility', 'public');
        await settle();
        expect(previewCalls).toHaveLength(1);

        input(mount, '#free-library-setup-access-visibility', 'members_only');
        await settle();
        expect(previewCalls).toHaveLength(2);
        expect(previewCalls[1]).toEqual({
            presetId: 'private_circle',
            choices: {
                catalogue_visibility: 'public',
                access_visibility: 'members_only',
            },
        });
        expect(mount.textContent).toContain('Preview only');

        input(mount, '#free-library-setup-catalogue-visibility', '');
        await settle();
        expect(previewCalls).toHaveLength(2);
        expect(mount.textContent).not.toContain('Preview only');
        expect(
            mount.querySelector<HTMLButtonElement>('#free-library-setup-adoption-preview')
                ?.disabled,
        ).toBe(true);
    });

    test.each([
        { state: 'previewed', build: visibilityOperation },
        { state: 'confirmation-issued', build: visibilityApplyConfirmationOperation },
    ])('offers local review for a reloaded $state visibility operation', async ({ build }) => {
        const mount = renderAssistant(
            createClient({
                getAdoptionStatus: async () => adoptionStatusWithActive(build()),
            }),
        );
        await settle();
        expect(mount.textContent).not.toContain('Prepare one-time visibility confirmation');
        const gate = mount.querySelector<HTMLElement>('.free-library-setup-visibility-review-gate');
        expect(gate).not.toBeNull();
        expect(gate?.textContent).toContain('Recorded catalogue target');
        expect(gate?.textContent).toContain('Members only');
        const review = gate?.querySelector<HTMLButtonElement>('button');
        expect(review).toBeDefined();
        act(() => review?.click());
        await settle();
        expect(mount.textContent).toContain('Prepare one-time visibility confirmation');
        expect(mount.querySelector('.free-library-setup-visibility-review-gate')).toBeNull();
    });

    test('keeps the existing review gate for an awaiting v1 visibility operation', async () => {
        const mount = renderAssistant(
            createClient({
                getAdoptionStatus: async () =>
                    adoptionStatusWithActive(appliedVisibilityOperation()),
            }),
        );
        await settle();
        expect(mount.textContent).toContain('I have reviewed the available roles');
        expect(mount.querySelector('.free-library-setup-visibility-review-gate')).toBeNull();
    });

    test('requires a local visibility review for two-stage apply and rollback', async () => {
        const confirmations: string[] = [];
        const applications: AdoptionVisibilityCommand[] = [];
        const mount = renderAssistant(
            createClient({
                previewAdoption: async () => visibilityOperation(),
                confirmAdoption: async (command) => {
                    confirmations.push(command.action);
                    return command.action === 'apply_visibility'
                        ? adoptionConfirmation()
                        : rollbackConfirmation();
                },
                applyAdoptionVisibility: async (command) => {
                    applications.push(command);
                    return appliedVisibilityOperation();
                },
                rollbackAdoptionVisibility: async (command) => {
                    applications.push(command);
                    return rolledBackVisibilityOperation();
                },
            }),
        );
        await settle();
        const clickText = async (text: string) => {
            const button = Array.from(mount.querySelectorAll('button')).find(
                (candidate) => candidate.textContent === text,
            ) as HTMLButtonElement | undefined;
            expect(button).toBeDefined();
            act(() => button?.click());
            await settle();
        };

        await clickText('Create adoption preview');
        expect(mount.textContent).toContain('Prepare one-time visibility confirmation');
        expect(mount.textContent).not.toContain('Apply visibility settings');
        await clickText('Prepare one-time visibility confirmation');
        expect(confirmations).toEqual(['apply_visibility']);
        expect(mount.textContent).toContain('Apply visibility settings');
        expect(mount.textContent).not.toContain('e'.repeat(64));
        await clickText('Apply visibility settings');
        expect(required(applications[0])).toMatchObject({
            command: 'installation_adoption.apply_visibility',
            confirmation_token: 'e'.repeat(64),
        });
        expect(mount.textContent).toContain('Prepare rollback confirmation');
        await clickText('Prepare rollback confirmation');
        expect(confirmations).toEqual(['apply_visibility', 'rollback_visibility']);
        expect(mount.textContent).toContain('Apply rollback visibility settings');
        expect(mount.textContent).not.toContain('f'.repeat(64));
        await clickText('Apply rollback visibility settings');
        expect(required(applications[1])).toMatchObject({
            command: 'installation_adoption.rollback_visibility',
            confirmation_token: 'f'.repeat(64),
        });
        expect(mount.textContent).not.toContain('Apply rollback visibility settings');
    });

    test('archives an exact locally bound drift failure and clears it after refresh', async () => {
        const archiveCommands: ArchiveDriftedAdoptionCommand[] = [];
        let statusCalls = 0;
        const mount = renderAssistant(
            createClient({
                getAdoptionStatus: async () => {
                    statusCalls += 1;
                    return emptyAdoptionStatus();
                },
                previewAdoption: async () => visibilityOperation(),
                confirmAdoption: async () => adoptionConfirmation(),
                applyAdoptionVisibility: async () => {
                    throw {
                        status: 409,
                        code: 'free_library_setup_adoption_option_precondition_conflict',
                    };
                },
                archiveDriftedAdoption: async (command) => {
                    archiveCommands.push(command);
                    return adoptionArchiveResult();
                },
            }),
        );
        await settle();
        const clickText = async (text: string) => {
            const button = Array.from(mount.querySelectorAll('button')).find(
                (candidate) => candidate.textContent === text,
            ) as HTMLButtonElement | undefined;
            expect(button).toBeDefined();
            act(() => button?.click());
            await settle();
        };
        await clickText('Create adoption preview');
        await clickText('Prepare one-time visibility confirmation');
        await clickText('Apply visibility settings');
        expect(mount.textContent).toContain('Check and archive stale preview');
        expect(mount.textContent).toContain('server');
        await clickText('Check and archive stale preview');
        expect(archiveCommands).toEqual([
            {
                command: 'installation_adoption.archive_drifted',
                command_version: 1,
                expected_journal_revision: 2,
                expected_operation_revision: 2,
                operation_id: 'fl_adopt_' + 'b'.repeat(32),
                plan_fingerprint: 'c'.repeat(64),
            },
        ]);
        expect(statusCalls).toBe(2);
        expect(mount.textContent).not.toContain('Check and archive stale preview');
    });

    test('keeps a healthy preview and its local review after archive is refused', async () => {
        const operation = visibilityOperation();
        let statusCalls = 0;
        const mount = renderAssistant(
            createClient({
                getAdoptionStatus: async () => {
                    statusCalls += 1;
                    return statusCalls === 1
                        ? emptyAdoptionStatus()
                        : adoptionStatusWithActive(operation);
                },
                previewAdoption: async () => operation,
                archiveDriftedAdoption: async () => {
                    throw {
                        status: 409,
                        code: 'free_library_setup_adoption_drift_not_proven',
                    };
                },
            }),
        );
        await settle();
        const clickText = async (text: string) => {
            const button = Array.from(mount.querySelectorAll('button')).find(
                (candidate) => candidate.textContent === text,
            ) as HTMLButtonElement | undefined;
            expect(button).toBeDefined();
            act(() => button?.click());
            await settle();
        };
        await clickText('Create adoption preview');
        expect(mount.textContent).toContain('Prepare one-time visibility confirmation');
        await clickText('Check and archive stale preview');
        expect(statusCalls).toBe(2);
        expect(mount.textContent).toContain('found no proven drift');
        expect(mount.textContent).toContain('Prepare one-time visibility confirmation');
    });

    test('offers server-proven archive recovery for a loaded zero-step organisation preview', async () => {
        const operation = adoptionOperation('iarf_organization');
        const mount = renderAssistant(
            createClient({
                getAdoptionStatus: async () => adoptionStatusWithActive(operation),
            }),
        );
        await settle();
        expect(mount.textContent).toContain('Host-managed organization');
        expect(mount.textContent).toContain('Check and archive stale preview');
        expect(mount.textContent).not.toContain('Prepare one-time visibility confirmation');
    });

    test('requires review and asynchronously confirms finalization before cleaning up and refreshing', async () => {
        const operation = rolledBackVisibilityOperation();
        const finalizeCommands: AdoptionFinalizeCommand[] = [];
        let statusCalls = 0;
        const result = adoptionFinalizeResult('rolled_back');
        const terminalStatus: AdoptionStatus = {
            ...emptyAdoptionStatus(),
            journal_revision: result.journal_revision,
            terminal_summaries: [
                {
                    before_fingerprint: result.before_fingerprint,
                    operation_id: result.operation_id,
                    operation_revision: result.operation_revision,
                    plan_fingerprint: result.plan_fingerprint,
                    preset_id: result.preset_id,
                    reason_codes: result.reason_codes,
                    status: result.status,
                    target_fingerprint: result.target_fingerprint,
                },
            ],
        };
        const mount = renderAssistant(
            createClient({
                getAdoptionStatus: async () => {
                    statusCalls += 1;
                    return statusCalls === 1 ? adoptionStatusWithActive(operation) : terminalStatus;
                },
                finalizeAdoption: async (command) => {
                    finalizeCommands.push(command);
                    return result;
                },
            }),
        );
        await settle();
        expect(mount.textContent).toContain('I have reviewed this adoption record');
        expect(mount.textContent).not.toContain('Close rolled-back adoption');
        act(() =>
            Array.from(mount.querySelectorAll('button'))
                .find((button) => button.textContent === 'I have reviewed this adoption record')
                ?.click(),
        );
        await settle();
        expect(mount.textContent).toContain('Close rolled-back adoption');
        act(() =>
            Array.from(mount.querySelectorAll('button'))
                .find((button) => button.textContent === 'Close rolled-back adoption')
                ?.click(),
        );
        await settle();
        expect(finalizeCommands).toHaveLength(0);
        clickNotificationButton('Keep rollback available');
        await settle();
        expect(finalizeCommands).toHaveLength(0);
        act(() =>
            Array.from(mount.querySelectorAll('button'))
                .find((button) => button.textContent === 'Close rolled-back adoption')
                ?.click(),
        );
        await settle();
        clickNotificationButton('Close rolled-back adoption');
        await settle();
        expect(finalizeCommands).toEqual([
            {
                command: 'installation_adoption.finalize',
                command_version: 1,
                expected_journal_revision: 5,
                expected_operation_revision: 5,
                operation_id: 'fl_adopt_' + 'b'.repeat(32),
                plan_fingerprint: 'c'.repeat(64),
            },
        ]);
        expect(statusCalls).toBe(2);
        expect(mount.textContent).toContain('Completed adoption records');
        expect(mount.textContent).not.toContain('I have reviewed this adoption record');
        expect(mount.textContent).not.toContain('Close rolled-back adoption');
    });

    test('finalization review satisfies the v3 role review requirement', async () => {
        const operation =
            finalizationFixture.role_applied_with_catalogue_page as unknown as AdoptionOperationV3;
        const mount = renderAssistant(
            createClient({
                getAdoptionStatus: async () => adoptionStatusWithActive(operation),
            }),
        );
        await settle();
        const review = Array.from(mount.querySelectorAll('button')).find(
            (button) => button.textContent === 'I have reviewed this adoption record',
        ) as HTMLButtonElement | undefined;
        expect(review).toBeDefined();
        expect(mount.textContent).not.toContain('Complete adoption');
        act(() => review?.click());
        await settle();
        expect(mount.textContent).toContain('Complete adoption');
    });

    test('preserves the active operation and local review when finalization is rejected', async () => {
        const operation = rolledBackVisibilityOperation();
        const mount = renderAssistant(
            createClient({
                getAdoptionStatus: async () => adoptionStatusWithActive(operation),
                finalizeAdoption: async () => {
                    throw {
                        status: 409,
                        code: 'free_library_setup_adoption_lifecycle_conflict',
                    };
                },
            }),
        );
        await settle();
        act(() =>
            Array.from(mount.querySelectorAll('button'))
                .find((button) => button.textContent === 'I have reviewed this adoption record')
                ?.click(),
        );
        await settle();
        act(() =>
            Array.from(mount.querySelectorAll('button'))
                .find((button) => button.textContent === 'Close rolled-back adoption')
                ?.click(),
        );
        await settle();
        clickNotificationButton('Close rolled-back adoption');
        await settle();
        expect(mount.textContent).toContain('Close rolled-back adoption');
        expect(mount.textContent).toContain('The adoption record could not be finalized.');
        expect(mount.textContent).toContain('Active preview');
    });

    test('abandons a previewed adoption that has no applied stage', async () => {
        const operation = adoptionOperation();
        const abandonAdoption = jest.fn(async () => adoptionAbandonResult());
        const mount = renderAssistant(
            createClient({
                getAdoptionStatus: async () => adoptionStatusWithActive(operation),
                abandonAdoption,
            }),
        );
        await settle();
        const abandon = Array.from(mount.querySelectorAll('button')).find(
            (button) => button.textContent === 'Abandon preview',
        ) as HTMLButtonElement | undefined;
        expect(abandon).toBeDefined();
        act(() => abandon?.click());
        await settle();
        clickNotificationButton('Abandon preview');
        await settle();
        expect(abandonAdoption).toHaveBeenCalledTimes(1);
    });

    test('fails closed when the notification provider is absent', async () => {
        const operation = rolledBackVisibilityOperation();
        const finalizeAdoption = jest.fn(async () => adoptionFinalizeResult('rolled_back'));
        const mount = renderAssistantWithoutNotifications(
            createClient({
                getAdoptionStatus: async () => adoptionStatusWithActive(operation),
                finalizeAdoption,
            }),
        );
        await settle();
        act(() =>
            Array.from(mount.querySelectorAll('button'))
                .find((button) => button.textContent === 'I have reviewed this adoption record')
                ?.click(),
        );
        await settle();
        act(() =>
            Array.from(mount.querySelectorAll('button'))
                .find((button) => button.textContent === 'Close rolled-back adoption')
                ?.click(),
        );
        await settle();
        expect(finalizeAdoption).not.toHaveBeenCalled();
    });

    test('resumes a cross-session applying checkpoint without a local confirmation', async () => {
        const pending = applyingVisibilityOperation();
        const resumed: AdoptionOperation = {
            ...appliedVisibilityOperation(),
            journal_revision: 5,
            operation_revision: 5,
        };
        const commands: ResumeVisibilityCommand[] = [];
        const mount = renderAssistant(
            createClient({
                getAdoptionStatus: async () => adoptionStatusWithActive(pending),
                resumeAdoptionVisibility: async (command) => {
                    commands.push(command);
                    return resumed;
                },
            }),
        );
        await settle();
        const button = Array.from(mount.querySelectorAll('button')).find(
            (candidate) => candidate.textContent === 'Resume interrupted visibility change',
        ) as HTMLButtonElement | undefined;
        expect(button).toBeDefined();
        act(() => button?.click());
        await settle();
        expect(commands).toEqual([
            {
                command: 'installation_adoption.resume_visibility',
                command_version: 1,
                expected_journal_revision: 3,
                expected_operation_revision: 3,
                operation_id: pending.operation_id,
                plan_fingerprint: pending.plan_fingerprint,
            },
        ]);
        expect(mount.textContent).toContain(
            'Visibility was verified. Other planned setup stages remain unchanged.',
        );
        expect(mount.textContent).toContain('Exposure visibility — Verified');
    });

    test('resumes a v2 visibility rollback through the visibility endpoint', async () => {
        const pending = pendingV2VisibilityRollback();
        const resumed: AdoptionOperationV2 = {
            ...rolledBackCataloguePageOperation(),
            journal_revision: 6,
            operation_revision: 6,
            rollback: { status: 'rolled_back', reason_codes: [] },
        };
        const visibilityCommands: ResumeVisibilityCommand[] = [];
        const pageCommands: ResumeCataloguePageCommand[] = [];
        const mount = renderAssistant(
            createClient({
                getAdoptionStatus: async () => adoptionStatusWithActive(pending),
                resumeAdoptionVisibility: async (command) => {
                    visibilityCommands.push(command);
                    return resumed;
                },
                resumeAdoptionCataloguePage: async (command) => {
                    pageCommands.push(command);
                    return resumed;
                },
            }),
        );
        await settle();
        const button = Array.from(mount.querySelectorAll('button')).find(
            (candidate) => candidate.textContent === 'Resume interrupted visibility change',
        ) as HTMLButtonElement | undefined;
        expect(button).toBeDefined();
        act(() => button?.click());
        await settle();
        expect(visibilityCommands).toEqual([
            {
                command: 'installation_adoption.resume_visibility',
                command_version: 1,
                expected_journal_revision: pending.journal_revision,
                expected_operation_revision: pending.operation_revision,
                operation_id: pending.operation_id,
                plan_fingerprint: pending.plan_fingerprint,
            },
        ]);
        expect(pageCommands).toEqual([]);
    });

    test('loads an interrupted v3 visibility rollback without a catalogue page', async () => {
        const operation = visibilityRollbackPendingFixture as unknown as AdoptionOperationV3;
        const mount = renderAssistant(
            createClient({
                getAdoptionStatus: async () => adoptionStatusWithActive(operation),
            }),
        );
        await settle();
        expect(mount.textContent).not.toContain('could not load the current configuration');
        expect(mount.textContent).toContain('Resume interrupted visibility change');
    });

    test('requires local review before enabling a reloaded catalogue page choice', async () => {
        const prepareCommands: AdoptionPagePreparationCommand[] = [];
        const mount = renderAssistant(
            createClient({
                getAdoptionStatus: async () =>
                    adoptionStatusWithActive(appliedVisibilityOperation()),
                prepareAdoptionCataloguePage: async (command) => {
                    prepareCommands.push(command);
                    return cataloguePageOperation();
                },
            }),
        );
        await settle();
        const findPrepare = () =>
            Array.from(mount.querySelectorAll('button')).find(
                (button) => button.textContent === 'Prepare catalogue page choice',
            ) as HTMLButtonElement | undefined;
        expect(findPrepare()?.disabled).toBe(true);
        act(() => findPrepare()?.click());
        await settle();
        expect(prepareCommands).toHaveLength(0);
        const gate = mount.querySelector<HTMLElement>(
            '.free-library-setup-catalogue-page-choice-review-gate',
        );
        expect(gate).not.toBeNull();
        const review = gate?.querySelector<HTMLButtonElement>('button');
        expect(review).toBeDefined();
        act(() => review?.click());
        await settle();
        expect(findPrepare()?.disabled).toBe(false);
        act(() => findPrepare()?.click());
        await settle();
        expect(prepareCommands).toEqual([
            expect.objectContaining({
                command: 'installation_adoption.prepare_catalogue_page',
                page_choice: { kind: 'preserve_current' },
            }),
        ]);
    });

    test('a failed catalogue page candidate read can be retried from its error', async () => {
        let reads = 0;
        const mount = renderAssistant(
            createClient({
                getAdoptionStatus: async () =>
                    adoptionStatusWithActive(appliedVisibilityOperation()),
                getCataloguePageCandidates: async () => {
                    reads += 1;
                    if (reads === 1) throw { status: 503, code: 'free_library_setup_unavailable' };
                    return {
                        schema_version: 1 as const,
                        candidates: [{ page_id: 42, title: 'Library' }],
                        truncated: false,
                    };
                },
            }),
        );
        await settle();
        expect(reads).toBe(1);
        expect(mount.textContent).toContain('Eligible catalogue pages could not be loaded');
        expect(mount.textContent).toContain('Use Retry');
        const retry = mount.querySelector<HTMLButtonElement>(
            '#free-library-setup-retry-catalogue-page-candidates',
        );
        expect(retry).not.toBeNull();
        act(() => retry?.click());
        await settle();
        expect(reads).toBe(2);
        expect(mount.textContent).not.toContain('Eligible catalogue pages could not be loaded');
    });

    test('treats planned page stages as no-effect in rollback and finalization', () => {
        const v2: AdoptionOperationV2 = {
            ...cataloguePageOperation(),
            rollback: { status: 'rolled_back', reason_codes: [] },
        };
        expect(validateAdoptionOperation(v2)).toBe(v2);
        expect(adoptionFinalizationOutcome(v2)).toBe('rolled_back');

        const v3Verified = roleAppliedOperation();
        v3Verified.catalogue_page = {
            choice: { kind: 'preserve_current' },
            page: null,
            rollback: { status: 'not_available', reason_codes: [] },
            status: 'planned',
            verification: { status: 'not_started', reason_codes: [] },
        };
        expect(validateAdoptionOperation(v3Verified)).toBe(v3Verified);
        expect(adoptionFinalizationOutcome(v3Verified)).toBe('verified');

        const v3RolledBack = roleRolledBackOperation();
        v3RolledBack.rollback = { status: 'rolled_back', reason_codes: [] };
        v3RolledBack.catalogue_page = {
            choice: { kind: 'preserve_current' },
            page: null,
            rollback: { status: 'not_available', reason_codes: [] },
            status: 'planned',
            verification: { status: 'not_started', reason_codes: [] },
        };
        expect(validateAdoptionOperation(v3RolledBack)).toBe(v3RolledBack);
        expect(adoptionFinalizationOutcome(v3RolledBack)).toBe('rolled_back');
    });

    test('offers visibility rollback for a loaded v2 operation with a planned page stage', async () => {
        const mount = renderAssistant(
            createClient({
                getAdoptionStatus: async () => adoptionStatusWithActive(cataloguePageOperation()),
            }),
        );
        await settle();
        const review = Array.from(mount.querySelectorAll('button')).find(
            (button) => button.textContent === 'I have reviewed this page operation',
        ) as HTMLButtonElement | undefined;
        expect(review).toBeDefined();
        act(() => review?.click());
        await settle();
        expect(mount.textContent).toContain('Prepare rollback confirmation');
    });

    test('offers role preparation while an applied page stage awaits compensation', async () => {
        const mount = renderAssistant(
            createClient({
                getAdoptionStatus: async () =>
                    adoptionStatusWithActive(appliedCataloguePageOperation()),
            }),
        );
        await settle();
        const review = Array.from(mount.querySelectorAll('button')).find(
            (button) => button.textContent === 'I have reviewed the available roles',
        ) as HTMLButtonElement | undefined;
        expect(review).toBeDefined();
        act(() => review?.click());
        await settle();
        const prepare = Array.from(mount.querySelectorAll('button')).find(
            (button) => button.textContent === 'Prepare role and capability stage',
        ) as HTMLButtonElement | undefined;
        expect(prepare?.disabled).toBe(false);
    });

    test('requires an explicit local review after reloading a prepared page stage', async () => {
        const loaded = cataloguePageOperation();
        const confirmations: AdoptionConfirmationCommand[] = [];
        const mount = renderAssistant(
            createClient({
                getAdoptionStatus: async () => adoptionStatusWithActive(loaded),
                confirmAdoption: async (command) => {
                    confirmations.push(command);
                    return cataloguePageConfirmation();
                },
            }),
        );
        await settle();
        expect(mount.textContent).toContain('I have reviewed this page operation');
        expect(mount.textContent).not.toContain('Prepare catalogue page confirmation');
        const review = Array.from(mount.querySelectorAll('button')).find(
            (candidate) => candidate.textContent === 'I have reviewed this page operation',
        ) as HTMLButtonElement | undefined;
        act(() => review?.click());
        await settle();
        expect(mount.textContent).toContain('Prepare catalogue page confirmation');
        const confirm = Array.from(mount.querySelectorAll('button')).find(
            (candidate) => candidate.textContent === 'Prepare catalogue page confirmation',
        ) as HTMLButtonElement | undefined;
        act(() => confirm?.click());
        await settle();
        expect(confirmations).toHaveLength(1);
        expect(confirmations[0]?.action).toBe('apply_catalogue_page');
    });

    test('rotates a same-action confirmation and executes only the replacement token', async () => {
        const confirmations: AdoptionConfirmationCommand[] = [];
        const applications: AdoptionVisibilityCommand[] = [];
        const mount = renderAssistant(
            createClient({
                previewAdoption: async () => visibilityOperation(),
                confirmAdoption: async (command) => {
                    confirmations.push(command);
                    if (confirmations.length === 1) return adoptionConfirmation();
                    return {
                        ...adoptionConfirmation(),
                        confirmation_token: '9'.repeat(64),
                        journal_revision: 3,
                        operation_revision: 3,
                    };
                },
                applyAdoptionVisibility: async (command) => {
                    applications.push(command);
                    return {
                        ...appliedVisibilityOperation(),
                        journal_revision: 4,
                        operation_revision: 4,
                    };
                },
            }),
        );
        await settle();
        const clickText = async (text: string) => {
            const button = Array.from(mount.querySelectorAll('button')).find(
                (candidate) => candidate.textContent === text,
            ) as HTMLButtonElement | undefined;
            expect(button).toBeDefined();
            act(() => button?.click());
            await settle();
        };
        await clickText('Create adoption preview');
        await clickText('Prepare one-time visibility confirmation');
        expect(mount.textContent).toContain('Request replacement confirmation');
        await clickText('Request replacement confirmation');
        expect(confirmations).toHaveLength(2);
        expect(confirmations[1]).toMatchObject({
            action: 'apply_visibility',
            expected_journal_revision: 2,
            expected_operation_revision: 2,
        });
        expect(mount.textContent).not.toContain('e'.repeat(64));
        expect(mount.textContent).not.toContain('9'.repeat(64));
        await clickText('Apply visibility settings');
        expect(applications).toHaveLength(1);
        expect(required(applications[0]).confirmation_token).toBe('9'.repeat(64));
    });

    test('rotates a v1 rollback confirmation from the replacement control', async () => {
        const confirmations: AdoptionConfirmationCommand[] = [];
        const rollbackTokens: string[] = [];
        const mount = renderAssistant(
            createClient({
                previewAdoption: async () => visibilityOperation(),
                confirmAdoption: async (command) => {
                    confirmations.push(command);
                    if (command.action === 'apply_visibility') return adoptionConfirmation();
                    if (
                        confirmations.filter(
                            (candidate) => candidate.action === 'rollback_visibility',
                        ).length === 1
                    ) {
                        return rollbackConfirmation();
                    }
                    return {
                        ...rollbackConfirmation(),
                        journal_revision: 5,
                        operation_revision: 5,
                        confirmation_token: '9'.repeat(64),
                    };
                },
                applyAdoptionVisibility: async () => appliedVisibilityOperation(),
                rollbackAdoptionVisibility: async (command) => {
                    rollbackTokens.push(command.confirmation_token);
                    return rolledBackVisibilityOperation();
                },
            }),
        );
        await settle();
        const clickText = async (text: string) => {
            const button = Array.from(mount.querySelectorAll('button')).find(
                (candidate) => candidate.textContent === text,
            ) as HTMLButtonElement | undefined;
            expect(button).toBeDefined();
            act(() => button?.click());
            await settle();
        };
        await clickText('Create adoption preview');
        await clickText('Prepare one-time visibility confirmation');
        await clickText('Apply visibility settings');
        await clickText('Prepare rollback confirmation');
        expect(confirmations.map((candidate) => candidate.action)).toEqual([
            'apply_visibility',
            'rollback_visibility',
        ]);
        await clickText('Request replacement rollback confirmation');
        expect(confirmations.map((candidate) => candidate.action)).toEqual([
            'apply_visibility',
            'rollback_visibility',
            'rollback_visibility',
        ]);
        await clickText('Apply rollback visibility settings');
        expect(rollbackTokens).toEqual(['9'.repeat(64)]);
    });

    test('reissues a reloaded v1 rollback confirmation without an issued action field', async () => {
        const confirmations: AdoptionConfirmationCommand[] = [];
        const onReload = { ...rollbackConfirmation() } as Partial<AdoptionConfirmation> &
            Record<string, unknown>;
        delete onReload.confirmation_token;
        const loadedOperation = onReload as AdoptionOperation;
        const mount = renderAssistant(
            createClient({
                getAdoptionStatus: async () => adoptionStatusWithActive(loadedOperation),
                confirmAdoption: async (command) => {
                    confirmations.push(command);
                    return {
                        ...rollbackConfirmation(),
                        journal_revision: 5,
                        operation_revision: 5,
                        confirmation_token: '9'.repeat(64),
                    };
                },
            }),
        );
        await settle();
        const review = Array.from(mount.querySelectorAll('button')).find(
            (button) => button.textContent === 'I have reviewed this visibility operation',
        ) as HTMLButtonElement | undefined;
        expect(review).toBeDefined();
        act(() => review?.click());
        await settle();
        const prepare = Array.from(mount.querySelectorAll('button')).find(
            (button) => button.textContent === 'Prepare rollback confirmation',
        ) as HTMLButtonElement | undefined;
        expect(prepare).toBeDefined();
        act(() => prepare?.click());
        await settle();
        expect(confirmations).toEqual([expect.objectContaining({ action: 'rollback_visibility' })]);
    });

    test('preserves the reviewed operation when a live executor holds its lock', async () => {
        const mount = renderAssistant(
            createClient({
                previewAdoption: async () => visibilityOperation(),
                confirmAdoption: async () => adoptionConfirmation(),
                applyAdoptionVisibility: async () => {
                    throw {
                        status: 409,
                        code: 'free_library_setup_adoption_operation_busy',
                    };
                },
            }),
        );
        await settle();
        const clickText = async (text: string) => {
            const button = Array.from(mount.querySelectorAll('button')).find(
                (candidate) => candidate.textContent === text,
            ) as HTMLButtonElement | undefined;
            expect(button).toBeDefined();
            act(() => button?.click());
            await settle();
        };
        await clickText('Create adoption preview');
        await clickText('Prepare one-time visibility confirmation');
        await clickText('Apply visibility settings');
        expect(mount.textContent).toContain('Another adoption preview is active');
        expect(mount.textContent).toContain('Prepare one-time visibility confirmation');
        expect(mount.textContent).not.toContain('e'.repeat(64));
    });

    test('refreshes adoption status only after an explicit action', async () => {
        let calls = 0;
        const mount = renderAssistant(
            createClient({
                getAdoptionStatus: async () => {
                    calls += 1;
                    return calls === 1 ? emptyAdoptionStatus() : activeAdoptionStatus();
                },
            }),
        );
        await settle();
        expect(calls).toBe(1);
        expect(mount.textContent).toContain('No completed adoption records yet.');
        act(() =>
            mount
                .querySelector<HTMLButtonElement>(
                    'button:not([type="submit"]):not(#free-library-setup-adoption-preview)',
                )
                ?.click(),
        );
        await settle();
        expect(calls).toBe(2);
        expect(mount.textContent).toContain('Active preview');
        expect(mount.ownerDocument.activeElement?.id).toBe(
            'free-library-setup-adoption-status-feedback',
        );
    });

    test('uses exact mutation endpoints, payloads, nonces, and strict response validators', async () => {
        const calls: APIFetchOptions<true>[] = [];
        const fetcher = async <T,>(options: APIFetchOptions<true>): Promise<T> => {
            calls.push(options);
            const url = String(options.url);
            if (url.endsWith('/setup/adoption/confirm')) {
                return adoptionConfirmation() as T;
            }
            if (url.endsWith('/setup/adoption/apply-visibility')) {
                return appliedVisibilityOperation() as T;
            }
            if (url.endsWith('/setup/adoption/rollback-visibility')) {
                return rolledBackVisibilityOperation() as T;
            }
            if (url.endsWith('/setup/adoption/archive-drifted')) {
                return adoptionArchiveResult() as T;
            }
            if (url.endsWith('/setup/adoption/resume-visibility')) {
                return appliedVisibilityOperation() as T;
            }
            throw new Error(`Unexpected URL ${url}`);
        };
        const client = createFixtureSetupApiClient(validBootstrap, fetcher);
        const bindings = {
            expected_journal_revision: 1,
            expected_operation_revision: 1,
            operation_id: 'fl_adopt_' + 'b'.repeat(32),
            plan_fingerprint: 'c'.repeat(64),
        } as const;
        await client.confirmAdoption({
            ...bindings,
            action: 'apply_visibility',
            command: 'installation_adoption.confirm',
            command_version: 1,
        });
        await client.applyAdoptionVisibility({
            ...bindings,
            command: 'installation_adoption.apply_visibility',
            command_version: 1,
            confirmation_token: 'e'.repeat(64),
        });
        await client.rollbackAdoptionVisibility({
            ...bindings,
            command: 'installation_adoption.rollback_visibility',
            command_version: 1,
            confirmation_token: 'f'.repeat(64),
        });
        await client.archiveDriftedAdoption({
            ...bindings,
            command: 'installation_adoption.archive_drifted',
            command_version: 1,
        });
        await client.resumeAdoptionVisibility({
            ...bindings,
            command: 'installation_adoption.resume_visibility',
            command_version: 1,
        });
        expect(calls.map((call) => call.url)).toEqual([
            'https://example.test/wp-json/free-library/v1/setup/adoption/confirm',
            'https://example.test/wp-json/free-library/v1/setup/adoption/apply-visibility',
            'https://example.test/wp-json/free-library/v1/setup/adoption/rollback-visibility',
            'https://example.test/wp-json/free-library/v1/setup/adoption/archive-drifted',
            'https://example.test/wp-json/free-library/v1/setup/adoption/resume-visibility',
        ]);
        expect(calls.every((call) => call.method === 'POST')).toBe(true);
        expect(
            calls.every((call) => call.headers?.['X-WP-Nonce'] === validBootstrap.rest_nonce),
        ).toBe(true);
        expect(calls[0]?.data).toEqual({
            ...bindings,
            action: 'apply_visibility',
            command: 'installation_adoption.confirm',
            command_version: 1,
        });
        expect(calls[1]?.data).toEqual({
            ...bindings,
            command: 'installation_adoption.apply_visibility',
            command_version: 1,
            confirmation_token: 'e'.repeat(64),
        });
    });

    test('accepts only one bounded role drift reason in an archive result', async () => {
        let response: unknown = {
            ...adoptionArchiveResult(),
            reason_codes: ['role_capability_drifted'],
        };
        const fetcher = async <T,>(): Promise<T> => response as T;
        const client = createFixtureSetupApiClient(validBootstrap, fetcher);
        const command: ArchiveDriftedAdoptionCommand = {
            command: 'installation_adoption.archive_drifted',
            command_version: 1,
            expected_journal_revision: 2,
            expected_operation_revision: 2,
            operation_id: 'fl_adopt_' + 'b'.repeat(32),
            plan_fingerprint: 'c'.repeat(64),
        };

        await expect(client.archiveDriftedAdoption(command)).resolves.toEqual(response);
        response = {
            ...adoptionArchiveResult(),
            reason_codes: ['future_role_drift'],
        };
        await expect(client.archiveDriftedAdoption(command)).rejects.toMatchObject({
            code: 'free_library_setup_invalid_response',
        });
        response = {
            ...adoptionArchiveResult(),
            reason_codes: ['role_capability_drifted', 'role_capability_drifted'],
        };
        await expect(client.archiveDriftedAdoption(command)).rejects.toMatchObject({
            code: 'free_library_setup_invalid_response',
        });
    });

    test('uses the protected catalogue-page endpoints and rejects malformed candidate or v2 DTOs', async () => {
        const calls: APIFetchOptions<true>[] = [];
        const fetcher = async <T,>(options: APIFetchOptions<true>): Promise<T> => {
            calls.push(options);
            const url = String(options.url);
            if (url.endsWith('/setup/catalogue-page-candidates')) {
                return {
                    schema_version: 1,
                    candidates: [{ page_id: 42, title: 'Catalogue' }],
                    truncated: false,
                } as T;
            }
            if (url.endsWith('/setup/adoption/confirm')) {
                return cataloguePageConfirmation() as T;
            }
            return cataloguePageOperation() as T;
        };
        const client = createFixtureSetupApiClient(validBootstrap, fetcher);
        expect(validateAdoptionOperation(cataloguePageOperation())).not.toBeNull();
        expect(validateAdoptionOperation(appliedCataloguePageOperation())).not.toBeNull();
        expect(
            validateAdoptionOperation({
                ...appliedCataloguePageOperation(),
                rollback: { status: 'available', reason_codes: [] },
            }),
        ).toBeNull();
        const bindings = {
            expected_journal_revision: 4,
            expected_operation_revision: 4,
            operation_id: 'fl_adopt_' + 'b'.repeat(32),
            plan_fingerprint: 'c'.repeat(64),
        } as const;
        await expect(client.getCataloguePageCandidates()).resolves.toEqual({
            schema_version: 1,
            candidates: [{ page_id: 42, title: 'Catalogue' }],
            truncated: false,
        });
        await client.prepareAdoptionCataloguePage({
            ...bindings,
            command: 'installation_adoption.prepare_catalogue_page',
            command_version: 1,
            page_choice: { kind: 'use_existing', page_id: 42 },
        });
        await client.confirmAdoption({
            ...bindings,
            action: 'apply_catalogue_page',
            command: 'installation_adoption.confirm',
            command_version: 1,
        });
        await client.applyAdoptionCataloguePage({
            ...bindings,
            command: 'installation_adoption.apply_catalogue_page',
            command_version: 2,
            confirmation_token: '7'.repeat(64),
        });
        await client.rollbackAdoptionCataloguePage({
            ...bindings,
            command: 'installation_adoption.rollback_catalogue_page',
            command_version: 2,
            confirmation_token: '8'.repeat(64),
        });
        await client.resumeAdoptionCataloguePage({
            ...bindings,
            command: 'installation_adoption.resume_catalogue_page',
            command_version: 1,
        });
        await client.rollbackAdoptionVisibility({
            ...bindings,
            command: 'installation_adoption.rollback_visibility',
            command_version: 1,
            confirmation_token: '9'.repeat(64),
        });
        await client.resumeAdoptionVisibility({
            ...bindings,
            command: 'installation_adoption.resume_visibility',
            command_version: 1,
        });
        expect(calls.map((call) => call.url)).toEqual([
            'https://example.test/wp-json/free-library/v1/setup/catalogue-page-candidates',
            'https://example.test/wp-json/free-library/v1/setup/adoption/prepare-catalogue-page',
            'https://example.test/wp-json/free-library/v1/setup/adoption/confirm',
            'https://example.test/wp-json/free-library/v1/setup/adoption/apply-catalogue-page',
            'https://example.test/wp-json/free-library/v1/setup/adoption/rollback-catalogue-page',
            'https://example.test/wp-json/free-library/v1/setup/adoption/resume-catalogue-page',
            'https://example.test/wp-json/free-library/v1/setup/adoption/rollback-visibility',
            'https://example.test/wp-json/free-library/v1/setup/adoption/resume-visibility',
        ]);
        expect(calls[1]?.data).toEqual({
            ...bindings,
            command: 'installation_adoption.prepare_catalogue_page',
            command_version: 1,
            page_choice: { kind: 'use_existing', page_id: 42 },
        });
        expect(calls[3]?.data).toMatchObject({
            command: 'installation_adoption.apply_catalogue_page',
            command_version: 2,
            confirmation_token: '7'.repeat(64),
        });
        expect(
            validateCataloguePageCandidates({
                schema_version: 1,
                candidates: [{ page_id: 0, title: 'bad' }],
                truncated: false,
            }),
        ).toBeNull();
        expect(
            validateAdoptionOperation({
                ...cataloguePageOperation(),
                unexpected: true,
            }),
        ).toBeNull();
    });

    test('uses bounded role candidates and command-v3 endpoints without accepting private DTO fields', async () => {
        const calls: APIFetchOptions<true>[] = [];
        const fetcher = async <T,>(options: APIFetchOptions<true>): Promise<T> => {
            calls.push(options);
            const url = String(options.url);
            if (url.includes('role-capability-candidates')) {
                return roleCapabilityCandidates() as T;
            }
            if (url.endsWith('/setup/adoption/confirm')) {
                return {
                    ...roleCapabilityOperation(),
                    apply_ready: true,
                    confirmation_posture: 'issued_once',
                    issued_action: 'apply_role_capabilities',
                    status: 'confirmation_issued',
                    confirmation_token: '9'.repeat(64),
                } as T;
            }
            return roleCapabilityOperation() as T;
        };
        const client = createFixtureSetupApiClient(validBootstrap, fetcher);
        const candidate = roleCapabilityCandidates();
        expect(validateRoleCapabilityCandidates(candidate)).not.toBeNull();
        expect(validateRoleCapabilityCandidates({ ...candidate, private_map: {} })).toBeNull();
        expect(
            validateRoleCapabilityCandidates({
                ...candidate,
                preset_id: 'iarf_organization',
            }),
        ).toBeNull();
        expect(
            validateRoleCapabilityCandidates({
                ...candidate,
                assignments: [
                    candidate.assignments[0],
                    {
                        ...candidate.assignments[0],
                        assignment_key: 'owner',
                        template: 'member',
                    },
                ],
                summary: { assignments: 2, roles: 2 },
            }),
        ).toBeNull();
        const roleOperation = roleCapabilityOperation();
        expect(
            validateAdoptionOperation({
                ...roleOperation,
                role_capability: {
                    ...roleOperation.role_capability,
                    assignments: [
                        {
                            ...roleOperation.role_capability.assignments[0],
                            preconditions: {},
                        },
                    ],
                },
            }),
        ).toBeNull();

        const bindings = {
            expected_journal_revision: 3,
            expected_operation_revision: 3,
            operation_id: 'fl_adopt_' + 'b'.repeat(32),
            plan_fingerprint: 'c'.repeat(64),
        } as const;
        await client.getRoleCapabilityCandidates('personal_vault');
        await client.prepareAdoptionRoleCapabilities({
            ...bindings,
            command: 'installation_adoption.prepare_role_capabilities',
            command_version: 1,
            role_assignments: [{ assignment_key: 'owner', role_slug: 'administrator' }],
        });
        await client.confirmAdoption({
            ...bindings,
            action: 'apply_role_capabilities',
            command: 'installation_adoption.confirm',
            command_version: 1,
        });
        const execution = {
            ...bindings,
            command: 'installation_adoption.apply_role_capabilities' as const,
            command_version: 3 as const,
            confirmation_token: '9'.repeat(64),
        };
        await client.applyAdoptionRoleCapabilities(execution);
        await client.rollbackAdoptionRoleCapabilities({
            ...execution,
            command: 'installation_adoption.rollback_role_capabilities',
        });
        await client.resumeAdoptionRoleCapabilities({
            ...bindings,
            command: 'installation_adoption.resume_role_capabilities',
            command_version: 3,
        });

        expect(calls.map((call) => call.url)).toEqual([
            'https://example.test/wp-json/free-library/v1/setup/role-capability-candidates?preset_id=personal_vault',
            'https://example.test/wp-json/free-library/v1/setup/adoption/prepare-role-capabilities',
            'https://example.test/wp-json/free-library/v1/setup/adoption/confirm',
            'https://example.test/wp-json/free-library/v1/setup/adoption/apply-role-capabilities',
            'https://example.test/wp-json/free-library/v1/setup/adoption/rollback-role-capabilities',
            'https://example.test/wp-json/free-library/v1/setup/adoption/resume-role-capabilities',
        ]);
        expect(calls[0]?.method).toBe('GET');
        expect(calls.slice(1).every((call) => call.method === 'POST')).toBe(true);
        expect(
            calls.every((call) => call.headers?.['X-WP-Nonce'] === validBootstrap.rest_nonce),
        ).toBe(true);
        expect(calls[1]?.data).toEqual({
            ...bindings,
            command: 'installation_adoption.prepare_role_capabilities',
            command_version: 1,
            role_assignments: [{ assignment_key: 'owner', role_slug: 'administrator' }],
        });
        expect(calls[3]?.data).toEqual(execution);
    });

    test('does not offer role preparation after a v2 visibility rollback', async () => {
        let candidateReads = 0;
        const mount = renderAssistant(
            createClient({
                getAdoptionStatus: async () =>
                    adoptionStatusWithActive(rolledBackV2VisibilityOperation()),
                getRoleCapabilityCandidates: async () => {
                    candidateReads += 1;
                    return roleCapabilityCandidates();
                },
            }),
        );
        await settle();
        expect(candidateReads).toBe(0);
        expect(mount.textContent).not.toContain('I have reviewed the available roles');
    });

    test('reviews a neutral multi-assignment candidate matrix and submits only ordered role slugs', async () => {
        const commands: Record<string, unknown>[] = [];
        const operation: AdoptionOperationV2 = {
            ...cataloguePageOperation(),
            preset_id: 'organization_library',
        };
        const mount = renderAssistant(
            createClient({
                getAdoptionStatus: async () => adoptionStatusWithActive(operation),
                getRoleCapabilityCandidates: async () => organizationRoleCapabilityCandidates(),
                prepareAdoptionRoleCapabilities: async (command) => {
                    commands.push(command as unknown as Record<string, unknown>);
                    return roleCapabilityOperation();
                },
            }),
        );
        await settle();
        const review = Array.from(mount.querySelectorAll('button')).find(
            (button) => button.textContent === 'I have reviewed the available roles',
        ) as HTMLButtonElement | undefined;
        expect(review).toBeDefined();
        act(() => review?.click());
        await settle();
        const prepare = Array.from(mount.querySelectorAll('button')).find(
            (button) => button.textContent === 'Prepare role and capability stage',
        ) as HTMLButtonElement | undefined;
        expect(prepare).toBeDefined();
        act(() => prepare?.click());
        await settle();
        expect(commands).toEqual([
            expect.objectContaining({
                command: 'installation_adoption.prepare_role_capabilities',
                command_version: 1,
                role_assignments: [
                    { assignment_key: 'administrators', role_slug: 'administrator' },
                    { assignment_key: 'managers', role_slug: 'editor' },
                    { assignment_key: 'members', role_slug: 'subscriber' },
                ],
            }),
        ]);
        expect(JSON.stringify(commands[0])).not.toContain('template');
    });

    test('a status refresh keeps the administrator edited role selections', async () => {
        let candidateReads = 0;
        const operation: AdoptionOperationV2 = {
            ...cataloguePageOperation(),
            preset_id: 'organization_library',
        };
        const mount = renderAssistant(
            createClient({
                // A status read is parsed again: equal content, a fresh object.
                getAdoptionStatus: async () =>
                    adoptionStatusWithActive({ ...operation, steps: [...operation.steps] }),
                getRoleCapabilityCandidates: async () => {
                    candidateReads += 1;
                    return organizationRoleCapabilityCandidates();
                },
            }),
        );
        await settle();
        expect(candidateReads).toBe(1);
        const memberSelect = () =>
            required(mount.querySelector<HTMLSelectElement>('#free-library-role-members'));
        act(() => {
            memberSelect().value = 'editor';
            memberSelect().dispatchEvent(new Event('change', { bubbles: true }));
        });
        expect(memberSelect().value).toBe('editor');
        const refresh = required(
            Array.from(mount.querySelectorAll('button')).find(
                (button) => button.textContent === 'Refresh adoption status',
            ),
        ) as HTMLButtonElement;
        act(() => refresh.click());
        await settle();
        expect(candidateReads).toBe(1);
        expect(memberSelect().value).toBe('editor');
    });

    test('shows each template capability set before role preparation', async () => {
        const operation: AdoptionOperationV2 = {
            ...cataloguePageOperation(),
            preset_id: 'organization_library',
        };
        const mount = renderAssistant(
            createClient({
                getAdoptionStatus: async () => adoptionStatusWithActive(operation),
                getRoleCapabilityCandidates: async () => organizationRoleCapabilityCandidates(),
            }),
        );
        await settle();
        expect(mount.textContent).toContain('Manage installation');
        expect(mount.textContent).toContain('Moderate content');
        expect(mount.textContent).toContain('Annotate items');
        expect(mount.textContent).toContain('Comment');
    });

    test('lists each planned capability label in the prepared role review', async () => {
        const operation = roleCapabilityOperation();
        const assignment = required(operation.role_capability.assignments[0]);
        assignment.additions = ['free_library_manage_catalogue', 'free_library_annotate'];
        assignment.summary.additions = 2;
        assignment.progress = {
            completed: 0,
            changed: 0,
            restored: 0,
            pending: 2,
            in_flight: false,
        };
        operation.role_capability.summary.additions = 2;
        const mount = renderAssistant(
            createClient({
                getAdoptionStatus: async () => adoptionStatusWithActive(operation),
            }),
        );
        await settle();
        expect(mount.textContent).toContain('Manage catalogue');
        expect(mount.textContent).toContain('Annotate items');
        expect(mount.textContent).toContain('2 capabilities planned');
    });

    test('requires local review for a loaded v3 role operation and rotates only its issued action', async () => {
        const confirmations: AdoptionConfirmationCommand[] = [];
        const applications: AdoptionRoleExecutionCommand[] = [];
        const mount = renderAssistant(
            createClient({
                getAdoptionStatus: async () => adoptionStatusWithActive(roleCapabilityOperation()),
                confirmAdoption: async (command) => {
                    confirmations.push(command);
                    return {
                        ...roleConfirmationOperation(),
                        confirmation_token:
                            confirmations.length === 1 ? 'a'.repeat(64) : 'b'.repeat(64),
                    };
                },
                applyAdoptionRoleCapabilities: async (command) => {
                    applications.push(command);
                    return roleAppliedOperation();
                },
            }),
        );
        await settle();
        expect(mount.textContent).toContain('I have reviewed these role assignments');
        expect(mount.textContent).not.toContain('Prepare role-capability confirmation');
        const review = Array.from(mount.querySelectorAll('button')).find(
            (button) => button.textContent === 'I have reviewed these role assignments',
        ) as HTMLButtonElement | undefined;
        act(() => review?.click());
        await settle();
        const prepare = Array.from(mount.querySelectorAll('button')).find(
            (button) => button.textContent === 'Prepare role-capability confirmation',
        ) as HTMLButtonElement | undefined;
        expect(prepare).toBeDefined();
        act(() => prepare?.click());
        await settle();
        expect(confirmations[0]?.action).toBe('apply_role_capabilities');
        expect(mount.textContent).toContain('Request replacement role confirmation');
        const replacement = Array.from(mount.querySelectorAll('button')).find(
            (button) => button.textContent === 'Request replacement role confirmation',
        ) as HTMLButtonElement | undefined;
        act(() => replacement?.click());
        await settle();
        expect(confirmations).toHaveLength(2);
        const apply = Array.from(mount.querySelectorAll('button')).find(
            (button) => button.textContent === 'Apply role capabilities',
        ) as HTMLButtonElement | undefined;
        act(() => apply?.click());
        await settle();
        expect(required(applications[0])).toMatchObject({
            command: 'installation_adoption.apply_role_capabilities',
            command_version: 3,
            confirmation_token: 'b'.repeat(64),
        });
    });

    test('loaded v3 confirmation replacement is limited to the server-issued action', async () => {
        const confirmations: AdoptionConfirmationCommand[] = [];
        const mount = renderAssistant(
            createClient({
                getAdoptionStatus: async () =>
                    adoptionStatusWithActive(roleConfirmationOperation()),
                confirmAdoption: async (command) => {
                    confirmations.push(command);
                    return {
                        ...roleConfirmationOperation(),
                        confirmation_token: 'd'.repeat(64),
                    };
                },
            }),
        );
        await settle();
        const review = Array.from(mount.querySelectorAll('button')).find(
            (button) => button.textContent === 'I have reviewed these role assignments',
        ) as HTMLButtonElement | undefined;
        act(() => review?.click());
        await settle();
        expect(mount.textContent).toContain('Prepare role-capability confirmation');
        const prepare = Array.from(mount.querySelectorAll('button')).find(
            (button) => button.textContent === 'Prepare role-capability confirmation',
        ) as HTMLButtonElement | undefined;
        act(() => prepare?.click());
        await settle();
        expect(confirmations).toEqual([
            expect.objectContaining({ action: 'apply_role_capabilities' }),
        ]);
        expect(confirmations).not.toEqual([
            expect.objectContaining({ action: 'rollback_role_capabilities' }),
        ]);
    });

    test('offers planned no-write role reversal and rejects page/visibility order violations', async () => {
        const confirmations: AdoptionConfirmationCommand[] = [];
        const mount = renderAssistant(
            createClient({
                getAdoptionStatus: async () => adoptionStatusWithActive(roleCapabilityOperation()),
                confirmAdoption: async (command) => {
                    confirmations.push(command);
                    return {
                        ...roleConfirmationOperation('rollback_role_capabilities'),
                        confirmation_token: 'c'.repeat(64),
                    };
                },
            }),
        );
        await settle();
        const review = Array.from(mount.querySelectorAll('button')).find(
            (button) => button.textContent === 'I have reviewed these role assignments',
        ) as HTMLButtonElement | undefined;
        act(() => review?.click());
        await settle();
        const reversal = Array.from(mount.querySelectorAll('button')).find(
            (button) => button.textContent === 'Prepare no-write role-stage reversal',
        ) as HTMLButtonElement | undefined;
        expect(reversal).toBeDefined();
        act(() => reversal?.click());
        await settle();
        expect(confirmations).toEqual([
            expect.objectContaining({ action: 'rollback_role_capabilities' }),
        ]);

        const pageBeforeRole = {
            ...roleCapabilityOperation(),
            catalogue_page: cataloguePageOperation().catalogue_page,
        };
        const pageMount = renderAssistant(
            createClient({
                getAdoptionStatus: async () => adoptionStatusWithActive(pageBeforeRole),
            }),
        );
        await settle();
        expect(pageMount.textContent).not.toContain('Prepare catalogue page confirmation');

        const compensatedMount = renderAssistant(
            createClient({
                getAdoptionStatus: async () => adoptionStatusWithActive(roleRolledBackOperation()),
            }),
        );
        await settle();
        const compensatedReview = Array.from(compensatedMount.querySelectorAll('button')).find(
            (button) => button.textContent === 'I have reviewed these role assignments',
        ) as HTMLButtonElement | undefined;
        act(() => compensatedReview?.click());
        await settle();
        expect(compensatedMount.textContent).toContain('Prepare rollback confirmation');
    });

    test.each(['planned', 'verified'] as const)(
        'offers role rollback after a verified no-op catalogue page for a %s role stage',
        async (roleStatus) => {
            const confirmations: AdoptionConfirmationCommand[] = [];
            const mount = renderAssistant(
                createClient({
                    getAdoptionStatus: async () =>
                        adoptionStatusWithActive(roleWithNoopCataloguePageOperation(roleStatus)),
                    confirmAdoption: async (command) => {
                        confirmations.push(command);
                        return {
                            ...roleConfirmationOperation('rollback_role_capabilities'),
                            confirmation_token: 'c'.repeat(64),
                        };
                    },
                }),
            );
            await settle();
            const review = Array.from(mount.querySelectorAll('button')).find(
                (button) => button.textContent === 'I have reviewed these role assignments',
            ) as HTMLButtonElement | undefined;
            expect(review).toBeDefined();
            act(() => review?.click());
            await settle();
            const reversal = Array.from(mount.querySelectorAll('button')).find(
                (button) => button.textContent === 'Prepare no-write role-stage reversal',
            ) as HTMLButtonElement | undefined;
            expect(reversal).toBeDefined();
            act(() => reversal?.click());
            await settle();
            expect(confirmations).toEqual([
                expect.objectContaining({
                    action: 'rollback_role_capabilities',
                    command: 'installation_adoption.confirm',
                }),
            ]);
        },
    );

    test('allows an already-applied page to roll back before a newly planned role stage', async () => {
        const confirmations: AdoptionConfirmationCommand[] = [];
        const mount = renderAssistant(
            createClient({
                getAdoptionStatus: async () =>
                    adoptionStatusWithActive(plannedRoleWithAppliedCataloguePageOperation()),
                confirmAdoption: async (command) => {
                    confirmations.push(command);
                    return plannedRolePageRollbackConfirmation();
                },
            }),
        );
        await settle();
        const review = Array.from(mount.querySelectorAll('button')).find(
            (button) => button.textContent === 'I have reviewed this page operation',
        ) as HTMLButtonElement | undefined;
        expect(review).toBeDefined();
        act(() => review?.click());
        await settle();
        const prepare = Array.from(mount.querySelectorAll('button')).find(
            (button) => button.textContent === 'Prepare catalogue page rollback',
        ) as HTMLButtonElement | undefined;
        expect(prepare).toBeDefined();
        act(() => prepare?.click());
        await settle();
        expect(confirmations).toEqual([
            expect.objectContaining({ action: 'rollback_catalogue_page' }),
        ]);
    });

    test('resumes an interrupted role checkpoint through the role endpoint', async () => {
        const commands: ResumeRoleCapabilitiesCommand[] = [];
        const mount = renderAssistant(
            createClient({
                getAdoptionStatus: async () => adoptionStatusWithActive(roleApplyingOperation()),
                resumeAdoptionRoleCapabilities: async (command) => {
                    commands.push(command);
                    return roleAppliedOperation();
                },
            }),
        );
        await settle();
        const resume = Array.from(mount.querySelectorAll('button')).find(
            (button) => button.textContent === 'Resume interrupted role-capability change',
        ) as HTMLButtonElement | undefined;
        expect(resume).toBeDefined();
        act(() => resume?.click());
        await settle();
        expect(commands[0]).toMatchObject({
            command: 'installation_adoption.resume_role_capabilities',
            command_version: 3,
        });
    });

    test('accepts the bounded truncated candidate signal but rejects an inconsistent shared role list', () => {
        const candidate = organizationRoleCapabilityCandidates();
        expect(validateRoleCapabilityCandidates({ ...candidate, truncated: true })).not.toBeNull();
        expect(
            validateRoleCapabilityCandidates({
                ...candidate,
                assignments: candidate.assignments.map((assignment, index) =>
                    index === 1
                        ? {
                              ...assignment,
                              roles: assignment.roles.slice(1),
                          }
                        : assignment,
                ),
            }),
        ).toBeNull();
    });

    test('rejects sparse role candidate lists before presenting role choices', () => {
        const candidate = organizationRoleCapabilityCandidates();
        expect(validateRoleCapabilityCandidates(candidate)).toBe(candidate);
        candidate.assignments = candidate.assignments.map((assignment) => ({
            ...assignment,
            suggested_role_slug: null,
            roles: new Array(1),
        }));
        candidate.summary.roles = 1;
        expect(validateRoleCapabilityCandidates(candidate)).toBeNull();
    });

    test('rejects sparse role operation assignments with a finite result', () => {
        const operation = roleCapabilityOperation();
        expect(validateAdoptionOperation(operation)).toBe(operation);
        operation.role_capability.assignments = new Array(1);
        expect(validateAdoptionOperation(operation)).toBeNull();
    });

    test('rejects sparse capability additions without presenting a complete plan', () => {
        const operation = roleCapabilityOperation();
        expect(validateAdoptionOperation(operation)).toBe(operation);
        operation.role_capability.assignments = operation.role_capability.assignments.map(
            (assignment) => ({ ...assignment, additions: new Array(1) }),
        );
        expect(validateAdoptionOperation(operation)).toBeNull();
    });

    test.each([
        { version: 1, build: adoptionOperation },
        { version: 2, build: cataloguePageOperation },
        { version: 3, build: roleCapabilityOperation },
    ])('rejects sparse command-v$version step lists finitely', ({ build }) => {
        const operation = build();
        expect(validateAdoptionOperation(operation)).toBe(operation);
        operation.steps = new Array(4);
        expect(validateAdoptionOperation(operation)).toBeNull();
    });

    test('rejects a v3 visibility rollback until roles are rolled back', () => {
        const operation = roleAppliedOperation();
        expect(
            validateAdoptionOperation({
                ...operation,
                issued_action: 'rollback_visibility',
                status: 'confirmation_issued',
                apply_ready: true,
                confirmation_posture: 'issued_once',
            }),
        ).toBeNull();
    });

    test('accepts finite no-write reversal and rollback checkpoint DTOs', () => {
        expect(validateAdoptionOperation(roleNoWriteRolledBackOperation())).not.toBeNull();

        const applied = roleAppliedOperation();
        const rollbackPending: AdoptionOperationV3 = {
            ...applied,
            status: 'rollback_pending',
            role_capability: {
                ...applied.role_capability,
                assignments: applied.role_capability.assignments.map((assignment) => ({
                    ...assignment,
                    progress: { ...assignment.progress, in_flight: true },
                    status: 'rollback_pending',
                })),
                rollback: { status: 'pending', reason_codes: [] },
                status: 'rollback_pending',
                verification: { status: 'not_started', reason_codes: [] },
            },
        };
        expect(validateAdoptionOperation(rollbackPending)).not.toBeNull();
        expect(
            validateAdoptionOperation({
                ...rollbackPending,
                role_capability: {
                    ...rollbackPending.role_capability,
                    rollback: { status: 'available', reason_codes: [] },
                },
            }),
        ).toBeNull();
    });

    test('accepts all finite v3 visibility-rollback completion shapes', () => {
        const operation = roleRolledBackOperation();
        const noPage: AdoptionOperationV3 = {
            ...operation,
            rollback: { status: 'rolled_back', reason_codes: [] },
        };
        const page = appliedCataloguePageOperation().catalogue_page;
        const withPage = (status: 'verified' | 'rolled_back'): AdoptionOperationV3 => ({
            ...noPage,
            steps: noPage.steps.map((step) =>
                step.step_id === 'catalogue_page_configuration'
                    ? { ...step, status: 'verified' }
                    : step,
            ),
            catalogue_page: {
                ...page,
                rollback: { status: 'rolled_back', reason_codes: [] },
                status,
            },
        });

        expect(validateAdoptionOperation(noPage)).not.toBeNull();
        expect(validateAdoptionOperation(withPage('verified'))).not.toBeNull();
        expect(validateAdoptionOperation(withPage('rolled_back'))).not.toBeNull();
        expect(
            validateAdoptionOperation({
                ...withPage('rolled_back'),
                catalogue_page: page,
            }),
        ).toBeNull();
    });

    test('rejects malformed adoption DTOs at the API client boundary', async () => {
        const fetcher = async <T,>(options: APIFetchOptions<true>): Promise<T> => {
            if (String(options.url).endsWith('/setup/adoption')) {
                return {
                    ...emptyAdoptionStatus(),
                    unexpected: 'private field',
                } as T;
            }
            return adoptionOperation() as T;
        };
        const client = createFixtureSetupApiClient(validBootstrap, fetcher);
        await expect(client.getAdoptionStatus()).rejects.toMatchObject({
            code: 'free_library_setup_invalid_response',
        });
        await expect(
            client.previewAdoption({
                command: 'installation_adoption.preview',
                command_version: 1,
                expected_setup_revision: 4,
                preset_id: 'personal_vault',
                exposure_choices: {},
            }),
        ).resolves.toMatchObject({ operation_id: expect.any(String) });
    });

    test('keeps the adoption preview button disabled while a request is pending', async () => {
        const pending = deferred<AdoptionOperation>();
        const mount = renderAssistant(
            createClient({ previewAdoption: async () => pending.promise }),
        );
        await settle();
        const button = mount.querySelector<HTMLButtonElement>(
            '#free-library-setup-adoption-preview',
        );
        act(() => button?.click());
        expect(button?.disabled).toBe(true);
        expect(button?.getAttribute('aria-busy')).toBe('true');
        await act(async () => pending.resolve(adoptionOperation()));
        await settle();
        expect(button?.disabled).toBe(false);
    });

    test('fails closed on unknown or extra adoption DTO fields and maps unknown errors safely', async () => {
        const unknown = activeAdoptionStatus() as unknown as Record<string, unknown>;
        const unknownActive = {
            ...(unknown.active_operation as Record<string, unknown>),
            status: 'future_status',
        };
        expect(
            validateAdoptionStatus({
                ...unknown,
                active_operation: unknownActive,
            }),
        ).toBeNull();
        expect(
            validateAdoptionOperation({
                ...unknownActive,
                unexpected: 'private field',
            }),
        ).toBeNull();
        const confirmation = adoptionConfirmation();
        expect(validateAdoptionConfirmation(confirmation)).toEqual(confirmation);
        expect(
            validateAdoptionConfirmation({
                ...confirmation,
                confirmation_token: 'E'.repeat(64),
            }),
        ).toBeNull();
        expect(
            validateAdoptionStatus({
                ...emptyAdoptionStatus(),
                confirmation_token: 'e'.repeat(64),
            }),
        ).toBeNull();
        expect(
            validateAdoptionOperation({
                ...unknownActive,
                rollback: { status: 'future_lifecycle', reason_codes: [] },
            }),
        ).toBeNull();
        const invalidConfirmedLifecycle = {
            ...adoptionConfirmation(),
            rollback: { status: 'available', reason_codes: [] },
        } as Partial<AdoptionConfirmation> & Record<string, unknown>;
        delete invalidConfirmedLifecycle.confirmation_token;
        expect(validateAdoptionOperation(invalidConfirmedLifecycle)).toBeNull();
        expect(
            validateAdoptionOperation({
                ...appliedVisibilityOperation(),
                verification: {
                    status: 'failed',
                    reason_codes: ['verification_failed'],
                },
            }),
        ).not.toBeNull();
        expect(
            validateAdoptionOperation({
                ...unknownActive,
                preset_id: 'future_preset',
            }),
        ).toBeNull();
        const valid = activeAdoptionStatus();
        expect(
            validateAdoptionStatus({
                ...valid,
                active_operation: {
                    ...valid.active_operation!,
                    reason_codes: ['operation_busy', 'operation_busy'],
                },
            }),
        ).toBeNull();
        expect(
            validateAdoptionStatus({
                ...valid,
                active_operation: {
                    ...valid.active_operation!,
                    steps: [
                        {
                            step_id: 'role_capability_adoption',
                            status: 'planned',
                            reason_codes: [],
                        },
                        {
                            step_id: 'installation_identity',
                            status: 'planned',
                            reason_codes: [],
                        },
                    ],
                },
            }),
        ).toBeNull();
        expect(
            validateAdoptionStatus({
                ...valid,
                active_operation: {
                    ...valid.active_operation!,
                    operation_revision: 2,
                    journal_revision: 1,
                },
            }),
        ).toBeNull();
        expect(
            validateAdoptionStatus({
                ...valid,
                terminal_summaries: [
                    valid.terminal_summaries[0],
                    { ...valid.terminal_summaries[0], operation_revision: 1 },
                ],
            }),
        ).toBeNull();
        const mount = renderAssistant(
            createClient({
                previewAdoption: async () => {
                    throw {
                        status: 500,
                        code: 'private_adoption_failure',
                        message: 'database password and internal details',
                    };
                },
            }),
        );
        await settle();
        act(() =>
            mount.querySelector<HTMLButtonElement>('#free-library-setup-adoption-preview')?.click(),
        );
        await settle();
        expect(mount.textContent).toContain('adoption preview could not be created');
        expect(mount.textContent).not.toContain('private_adoption_failure');
        expect(mount.textContent).not.toContain('database password');

        const malformedMount = renderAssistant(
            createClient({
                getAdoptionStatus: async () => ({
                    ...emptyAdoptionStatus(),
                    unexpected: 'private field',
                }),
            }),
        );
        await settle();
        expect(malformedMount.textContent).toContain('could not load the current configuration');
        expect(malformedMount.textContent).not.toContain('private field');
    });

    test("accepts only the exposure preview contract's bounded reason codes", () => {
        const invalidPreview = {
            ...preview('personal_vault'),
            preview_ready: false,
            preset_id: null,
            cards: [],
            reason_codes: ['invalid_exposure_choice'],
        };
        expect(validateExposurePreview(invalidPreview)).toEqual(invalidPreview);
        expect(
            validateExposurePreview({
                ...invalidPreview,
                reason_codes: ['operation_busy'],
            }),
        ).toBeNull();
    });

    test('refreshes state and status after revision drift without resubmitting or losing the draft', async () => {
        const calls: AdoptionPreviewCommand[] = [];
        const mount = renderAssistant(
            createClient({
                previewAdoption: async (command) => {
                    calls.push(command);
                    throw {
                        status: 409,
                        code: 'free_library_setup_adoption_setup_revision_conflict',
                    };
                },
                getState: async () => state(9),
                getAdoptionStatus: async () => emptyAdoptionStatus(),
            }),
        );
        await settle();
        input(mount, '#free-library-setup-name', 'Draft preserved');
        act(() =>
            mount.querySelector<HTMLButtonElement>('#free-library-setup-adoption-preview')?.click(),
        );
        await settle();
        expect(calls).toHaveLength(1);
        expect(mount.querySelector<HTMLInputElement>('#free-library-setup-name')?.value).toBe(
            'Draft preserved',
        );
        expect(mount.textContent).toContain('refresh the exposure preview');
        expect(mount.textContent).not.toContain('Creating preview…');
        expect(calls).toHaveLength(1);
        expect(
            mount.querySelector<HTMLButtonElement>('#free-library-setup-adoption-preview')
                ?.disabled,
        ).toBe(true);
    });

    test.each(['owner', 'newer-status'] as const)(
        'a status failure cannot announce after %s changes at the outer continuation',
        async (kind) => {
            let current = true;
            let calls = 0;
            let rejectStatus!: (reason: unknown) => void;
            const pending = new Promise<AdoptionStatus>((_resolve, reject) => {
                rejectStatus = reject;
            });
            const failure = { code: 'free_library_setup_adoption_unavailable' };
            const mount = renderAssistant(
                createClient({
                    isCurrent: () => current,
                    getAdoptionStatus: () => {
                        calls += 1;
                        return calls === 2 ? pending : Promise.resolve(emptyAdoptionStatus());
                    },
                }),
            );
            await settle();
            const refresh = required(
                Array.from(mount.querySelectorAll('button')).find(
                    (button) => button.textContent === 'Refresh adoption status',
                ),
            );
            act(() => refresh.click());
            // The inner await observes the original owner; the outer catch runs later.
            void pending.catch(() => {
                if (kind === 'owner') current = false;
                else {
                    refresh.disabled = false;
                    refresh.click();
                }
            });
            await act(async () => rejectStatus(failure));
            await settle();
            const notices = document.querySelector(
                '[data-free-library-notifications="true"]',
            )?.shadowRoot;
            expect(notices?.textContent || '').not.toContain(
                adoptionErrorMessage(failure, 'status'),
            );
        },
    );

    test('ignores stale adoption status responses', async () => {
        const first = deferred<AdoptionStatus>();
        const second = deferred<AdoptionStatus>();
        let calls = 0;
        const mount = renderAssistant(
            createClient({
                getAdoptionStatus: async () => {
                    calls += 1;
                    if (calls === 1) return emptyAdoptionStatus();
                    if (calls === 2) return first.promise;
                    return second.promise;
                },
            }),
        );
        await settle();
        const refresh = mount.querySelector<HTMLButtonElement>(
            'button:not([type="submit"]):not(#free-library-setup-adoption-preview)',
        );
        act(() => refresh?.click());
        const refreshAgain = mount.querySelector<HTMLButtonElement>(
            'button:not([type="submit"]):not(#free-library-setup-adoption-preview)',
        );
        refreshAgain?.removeAttribute('disabled');
        if (refreshAgain) refreshAgain.disabled = false;
        act(() => refreshAgain?.click());
        expect(calls).toBe(3);
        await act(async () => second.resolve(activeAdoptionStatus()));
        await settle();
        expect(mount.textContent).toContain('Active preview');
        await act(async () => first.resolve(emptyAdoptionStatus()));
        await settle();
        expect(mount.textContent).toContain('Active preview');
    });

    test('does not let a pending manual status refresh overwrite a conflict reload', async () => {
        const manualStatus = deferred<AdoptionStatus>();
        let statusCalls = 0;
        const mount = renderAssistant(
            createClient({
                getAdoptionStatus: async () => {
                    statusCalls += 1;
                    if (statusCalls === 1) return emptyAdoptionStatus();
                    if (statusCalls === 2) return manualStatus.promise;
                    return activeAdoptionStatus();
                },
                getState: async () => state(9),
                previewAdoption: async () => {
                    throw {
                        status: 409,
                        code: 'free_library_setup_adoption_setup_revision_conflict',
                    };
                },
            }),
        );
        await settle();
        const refresh = Array.from(mount.querySelectorAll('button')).find(
            (button) => button.textContent === 'Refresh adoption status',
        ) as HTMLButtonElement | undefined;
        act(() => refresh?.click());
        const previewButton = mount.querySelector<HTMLButtonElement>(
            '#free-library-setup-adoption-preview',
        );
        act(() => previewButton?.click());
        await settle();
        expect(statusCalls).toBe(3);
        expect(mount.textContent).toContain('Active preview');

        await act(async () => manualStatus.resolve(emptyAdoptionStatus()));
        await settle();
        expect(mount.textContent).toContain('Active preview');
        expect(mount.textContent).not.toContain('No completed preview records yet.');
    });

    test('loads configured and unconfigured public copy without copying installation identity', async () => {
        const configuredMount = renderAssistant(createClient());
        await settle();
        expect(
            configuredMount.querySelector<HTMLInputElement>(
                '#free-library-setup-public-catalogue-name',
            )?.value,
        ).toBe('Research Catalogue');
        expect(
            configuredMount.querySelector<HTMLTextAreaElement>(
                '#free-library-setup-public-catalogue-summary',
            )?.value,
        ).toBe('Public research resources and reading.');

        const unconfiguredMount = renderAssistant(
            createClient({
                getPresentation: async () => publicPresentationState(0, false),
            }),
        );
        await settle();
        expect(
            unconfiguredMount.querySelector<HTMLInputElement>(
                '#free-library-setup-public-catalogue-name',
            )?.value,
        ).toBe('');
        expect(unconfiguredMount.textContent).toContain('never filled in from it');
        expect(
            unconfiguredMount.querySelector<HTMLInputElement>('#free-library-setup-name')?.value,
        ).toBe('Existing Library');
    });

    test('keeps identity and adoption setup available when public copy needs an independent retry', async () => {
        let presentationReads = 0;
        let setupReads = 0;
        let adoptionReads = 0;
        const mount = renderAssistant(
            createClient({
                getState: async () => {
                    setupReads += 1;
                    return state();
                },
                getAdoptionStatus: async () => {
                    adoptionReads += 1;
                    return emptyAdoptionStatus();
                },
                getPresentation: async () => {
                    presentationReads += 1;
                    if (presentationReads === 1) {
                        throw {
                            status: 500,
                            code: 'free_library_public_presentation_malformed',
                            message: 'private persistence detail',
                        };
                    }
                    return publicPresentationState();
                },
            }),
        );
        await settle();

        expect(mount.querySelector<HTMLInputElement>('#free-library-setup-name')?.value).toBe(
            'Existing Library',
        );
        expect(mount.textContent).toContain('Explore setup presets');
        expect(mount.textContent).toContain('heading and description could not be loaded');
        expect(mount.textContent).not.toContain('private persistence detail');
        expect(mount.querySelector('#free-library-setup-public-catalogue-name')).toBeNull();

        act(() =>
            mount
                .querySelector<HTMLButtonElement>('#free-library-setup-retry-public-presentation')
                ?.click(),
        );
        await settle();

        expect(
            mount.querySelector<HTMLInputElement>('#free-library-setup-public-catalogue-name')
                ?.value,
        ).toBe('Research Catalogue');
        expect(presentationReads).toBe(2);
        expect(setupReads).toBe(1);
        expect(adoptionReads).toBe(1);
    });

    test('saves exact public copy without invoking identity or adoption mutations', async () => {
        const presentationCalls: PublicPresentationCommand[] = [];
        let identityCalls = 0;
        let adoptionCalls = 0;
        const mount = renderAssistant(
            createClient({
                replacePresentation: async (command) => {
                    presentationCalls.push(command);
                    return {
                        ...publicPresentationState(3),
                        presentation: command.presentation,
                    };
                },
                replaceState: async () => {
                    identityCalls += 1;
                    return state(5);
                },
                previewAdoption: async () => {
                    adoptionCalls += 1;
                    return adoptionOperation();
                },
            }),
        );
        await settle();
        input(mount, '#free-library-setup-public-catalogue-name', '  Circle Library  ');
        input(
            mount,
            '#free-library-setup-public-catalogue-summary',
            '  Books and articles shared with our circle.  ',
        );
        act(() =>
            mount
                .querySelector<HTMLButtonElement>('#free-library-setup-save-public-presentation')
                ?.click(),
        );
        await settle();

        expect(presentationCalls).toEqual([
            {
                command: 'public_presentation.replace',
                command_version: 1,
                expected_revision: 2,
                presentation: {
                    catalogue_name: 'Circle Library',
                    catalogue_summary: 'Books and articles shared with our circle.',
                },
            },
        ]);
        expect(identityCalls).toBe(0);
        expect(adoptionCalls).toBe(0);
        expect(
            mount.querySelector<HTMLButtonElement>('#free-library-setup-save-public-presentation')
                ?.textContent,
        ).toBe('Saved');
    });

    test('says whether something on it is not saved', async () => {
        const told: boolean[] = [];
        const mount = renderAssistant(
            createClient({ replacePresentation: async () => publicPresentationState(3) }),
            (unsaved) => told.push(unsaved),
        );
        await settle();
        expect(told.at(-1)).toBe(false);
        input(mount, '#free-library-setup-public-catalogue-name', 'Another name');
        expect(told.at(-1)).toBe(true);
        act(() =>
            mount
                .querySelector<HTMLButtonElement>('#free-library-setup-save-public-presentation')
                ?.click(),
        );
        await settle();
        expect(told.at(-1)).toBe(false);
        input(mount, '#free-library-setup-name', 'Another title');
        expect(told.at(-1)).toBe(true);
    });

    test('does not submit invalid public copy and keeps server details bounded', async () => {
        let calls = 0;
        const invalidMount = renderAssistant(
            createClient({
                replacePresentation: async () => {
                    calls += 1;
                    return publicPresentationState(3);
                },
            }),
        );
        await settle();
        input(
            invalidMount,
            '#free-library-setup-public-catalogue-name',
            'https://private.example.test',
        );
        act(() =>
            invalidMount
                .querySelector<HTMLButtonElement>('#free-library-setup-save-public-presentation')
                ?.click(),
        );
        await settle();
        expect(calls).toBe(0);
        expect(invalidMount.textContent).toContain('single-line plain-text public catalogue name');

        const errorMount = renderAssistant(
            createClient({
                replacePresentation: async () => {
                    throw {
                        status: 500,
                        code: 'private_database_code',
                        message: 'secret provider detail',
                    };
                },
            }),
        );
        await settle();
        act(() =>
            errorMount
                .querySelector<HTMLButtonElement>('#free-library-setup-save-public-presentation')
                ?.click(),
        );
        await settle();
        expect(errorMount.textContent).toContain('heading and description could not be saved');
        expect(errorMount.textContent).not.toContain('private_database_code');
        expect(errorMount.textContent).not.toContain('secret provider detail');
    });

    test('preserves the public-copy draft on conflict and retries only against the reloaded revision', async () => {
        const firstSave = deferred<PublicPresentationState>();
        const calls: PublicPresentationCommand[] = [];
        let saveCalls = 0;
        let readCalls = 0;
        const mount = renderAssistant(
            createClient({
                getPresentation: async () => {
                    readCalls += 1;
                    return publicPresentationState(readCalls === 1 ? 2 : 5);
                },
                replacePresentation: async (command) => {
                    calls.push(command);
                    saveCalls += 1;
                    if (saveCalls === 1) {
                        await firstSave.promise;
                        throw {
                            status: 409,
                            code: 'free_library_public_presentation_revision_conflict',
                        };
                    }
                    return {
                        ...publicPresentationState(6),
                        presentation: command.presentation,
                    };
                },
            }),
        );
        await settle();
        input(mount, '#free-library-setup-public-catalogue-name', 'Conflict-safe draft');
        const saveButton = mount.querySelector<HTMLButtonElement>(
            '#free-library-setup-save-public-presentation',
        );
        act(() => saveButton?.click());
        expect(saveButton?.disabled).toBe(true);
        await act(async () => firstSave.resolve(publicPresentationState(5)));
        await settle();

        expect(calls).toHaveLength(1);
        expect(readCalls).toBe(2);
        expect(
            mount.querySelector<HTMLInputElement>('#free-library-setup-public-catalogue-name')
                ?.value,
        ).toBe('Conflict-safe draft');
        expect(mount.textContent).toContain('Your draft is still here');
        expect(mount.textContent).toContain('Public copy revision:');
        expect(
            mount.querySelector('#free-library-setup-public-presentation-revision')?.textContent,
        ).toContain('5');

        act(() => saveButton?.click());
        await settle();
        expect(calls).toHaveLength(2);
        expect(calls[1]?.expected_revision).toBe(5);
    });

    test('validates identity locally and sends the exact identity replacement command', async () => {
        const replaceCalls: SetupCommand[] = [];
        const mount = renderAssistant(
            createClient({
                replaceState: async (command) => {
                    replaceCalls.push(command);
                    return state(5);
                },
            }),
        );
        await settle();

        input(mount, '#free-library-setup-kind', 'organization');
        input(mount, '#free-library-setup-name', 'Research Circle');
        input(mount, '#free-library-setup-slug', 'research-circle');
        input(mount, '#free-library-setup-profile', 'neutral');
        act(() => mount.querySelector<HTMLButtonElement>('button[type="submit"]')?.click());
        await settle();

        expect(replaceCalls).toEqual([
            {
                command: 'installation_context.replace',
                command_version: 1,
                expected_revision: 4,
                installation: {
                    setup_status: 'configured',
                    compatibility_profile: 'neutral',
                    identity: {
                        kind: 'organization',
                        name: 'Research Circle',
                        slug: 'research-circle',
                    },
                },
            },
        ]);
        expect(mount.textContent).toContain('Saved');
    });

    test('accepts an idempotent same-revision response without inventing a new revision', async () => {
        const replaceCalls: SetupCommand[] = [];
        const mount = renderAssistant(
            createClient({
                replaceState: async (command) => {
                    replaceCalls.push(command);
                    return state(4);
                },
            }),
        );
        await settle();
        act(() => mount.querySelector<HTMLButtonElement>('button[type="submit"]')?.click());
        await settle();
        expect(replaceCalls[0]?.expected_revision).toBe(4);
        expect(mount.textContent).toContain('Saved');
    });

    test('does not submit invalid identity fields', async () => {
        const replaceCalls: SetupCommand[] = [];
        const mount = renderAssistant(
            createClient({
                replaceState: async (command) => {
                    replaceCalls.push(command);
                    return state(5);
                },
            }),
        );
        await settle();
        input(mount, '#free-library-setup-name', '');
        act(() => mount.querySelector<HTMLButtonElement>('button[type="submit"]')?.click());
        await settle();
        expect(replaceCalls).toHaveLength(0);
        expect(mount.textContent).toContain('Enter a name for this installation.');
    });

    test('announces validation errors, focuses the first invalid field, and retains help plus error descriptions', async () => {
        const mount = renderAssistant(createClient());
        await settle();
        input(mount, '#free-library-setup-name', '');
        input(mount, '#free-library-setup-profile', '');
        act(() => mount.querySelector<HTMLButtonElement>('button[type="submit"]')?.click());
        await settle();
        expect(mount.querySelector('[role="alert"]')?.textContent).toContain(
            'Review required fields',
        );
        expect(mount.ownerDocument.activeElement?.id).toBe('free-library-setup-name');
        expect(
            mount.querySelector('#free-library-setup-profile')?.getAttribute('aria-describedby'),
        ).toBe('free-library-setup-profile-help free-library-setup-profile-error');
    });

    test('preserves the draft on revision conflict and requires an explicit retry', async () => {
        const saveAttempt = deferred<SetupState>();
        const replaceCalls: SetupCommand[] = [];
        let calls = 0;
        const mount = renderAssistant(
            createClient({
                replaceState: async (command) => {
                    replaceCalls.push(command);
                    calls += 1;
                    if (calls === 1) {
                        await saveAttempt.promise;
                        throw { status: 409, code: 'free_library_setup_revision_conflict' };
                    }
                    return state(6);
                },
                getState: async () => state(5),
            }),
        );
        await settle();
        input(mount, '#free-library-setup-name', 'Draft Name');
        act(() => mount.querySelector<HTMLButtonElement>('button[type="submit"]')?.click());
        await settle();
        expect(mount.querySelector<HTMLButtonElement>('button[type="submit"]')?.disabled).toBe(
            true,
        );
        await act(async () => saveAttempt.resolve(state(5)));
        await settle();

        expect(mount.querySelector<HTMLInputElement>('#free-library-setup-name')?.value).toBe(
            'Draft Name',
        );
        expect(mount.textContent).toContain('review your draft and retry');
        expect(replaceCalls).toHaveLength(1);
        act(() => mount.querySelector<HTMLButtonElement>('button[type="submit"]')?.click());
        await settle();
        expect(replaceCalls[1]?.expected_revision).toBe(5);
        expect(calls).toBe(2);
    });

    test('maps load, save, and preview failures without exposing raw server data', async () => {
        const loadMount = renderAssistant(
            createClient({
                getState: async () => {
                    throw {
                        status: 500,
                        code: 'secret_internal_code',
                        message: 'private database detail',
                    };
                },
            }),
        );
        await settle();
        expect(loadMount.textContent).toContain('could not load the current configuration');
        expect(loadMount.textContent).not.toContain('secret_internal_code');
        expect(loadMount.textContent).not.toContain('private database detail');

        const previewMount = renderAssistant(
            createClient({
                previewExposure: async () => {
                    throw { status: 500, code: 'secret_preview_code' };
                },
            }),
        );
        await settle();
        expect(previewMount.textContent).toContain('exposure preview could not be loaded');
        expect(previewMount.textContent).not.toContain('secret_preview_code');
    });

    test('captures setup bootstrap values instead of borrowing later mutations', async () => {
        const bootstrap = { ...validBootstrap };
        const calls: APIFetchOptions<true>[] = [];
        const client = createFixtureSetupApiClient(
            bootstrap,
            async <T,>(options: APIFetchOptions<true>) => {
                calls.push(options);
                return publicPresentationState() as T;
            },
        );
        bootstrap.rest_url = 'https://other.test/wp-json/free-library/v1/';
        bootstrap.rest_nonce = 'replacement-nonce';
        await client.getPresentation();
        expect(calls[0]?.url).toBe(`${validBootstrap.rest_url}setup/presentation`);
        expect(calls[0]?.headers?.['X-WP-Nonce']).toBe(validBootstrap.rest_nonce);
    });

    test('retires a public-copy save when the setup client changes', async () => {
        const pending = deferred<PublicPresentationState>();
        const firstClient = createClient({ replacePresentation: async () => pending.promise });
        const mount = renderAssistant(firstClient);
        await settle();
        input(mount, '#free-library-setup-public-catalogue-name', 'Previous account draft');
        act(() =>
            mount
                .querySelector<HTMLButtonElement>('#free-library-setup-save-public-presentation')
                ?.click(),
        );
        const nextState = {
            ...publicPresentationState(7),
            presentation: {
                catalogue_name: 'Current account catalogue',
                catalogue_summary: 'Current public summary.',
            },
        };
        const nextClient = createClient({ getPresentation: async () => nextState });
        act(() =>
            roots[0]?.render(
                <NotificationsProvider>
                    <SetupAssistant client={nextClient} />
                </NotificationsProvider>,
            ),
        );
        await settle();
        await act(async () =>
            pending.resolve({
                ...publicPresentationState(3),
                presentation: {
                    catalogue_name: 'Previous account draft',
                    catalogue_summary: 'Old public summary.',
                },
            }),
        );
        await settle();
        expect(
            mount.querySelector<HTMLInputElement>('#free-library-setup-public-catalogue-name')
                ?.value,
        ).not.toBe('Previous account draft');
        const notices =
            document.querySelector('[data-free-library-notifications="true"]')?.shadowRoot
                ?.textContent || '';
        expect(notices).not.toContain('Heading and description saved.');
    });

    test('keeps the save control disabled while a save is pending', async () => {
        const pending = deferred<SetupState>();
        const mount = renderAssistant(createClient({ replaceState: async () => pending.promise }));
        await settle();
        act(() => mount.querySelector<HTMLButtonElement>('button[type="submit"]')?.click());
        expect(mount.querySelector<HTMLButtonElement>('button[type="submit"]')?.disabled).toBe(
            true,
        );
        await act(async () => pending.resolve(state(5)));
        await settle();
        expect(mount.querySelector<HTMLButtonElement>('button[type="submit"]')?.disabled).toBe(
            false,
        );
    });

    test('ignores stale preview responses after a newer preset selection', async () => {
        const first = deferred<ExposurePreview>();
        const second = deferred<ExposurePreview>();
        let count = 0;
        const mount = renderAssistant(
            createClient({
                previewExposure: async (presetId) => {
                    count += 1;
                    if (count === 1) return first.promise;
                    return second.promise.then((result) => ({
                        ...result,
                        preset_id: presetId,
                    }));
                },
            }),
        );
        await settle();
        input(mount, '#free-library-setup-preset', 'personal_publisher');
        await act(async () => second.resolve(preview('personal_publisher', 'public')));
        await settle();
        expect(mount.textContent).toContain('Public');
        await act(async () => first.resolve(preview('personal_vault', 'members_only')));
        await settle();
        expect(mount.querySelector<HTMLSelectElement>('#free-library-setup-preset')?.value).toBe(
            'personal_publisher',
        );
    });
});
