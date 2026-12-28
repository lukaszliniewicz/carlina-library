type SetupStatus = 'legacy' | 'unconfigured' | 'configured';
export type CompatibilityProfile = 'legacy' | 'neutral' | 'iarf';
export type IdentityKind = 'personal' | 'organization';
export type Visibility = 'public' | 'members_only';

interface SetupIdentity {
    kind: IdentityKind | null;
    name: string;
    slug: string;
}

interface SetupInstallation {
    setup_status: SetupStatus;
    compatibility_profile: CompatibilityProfile;
    identity: SetupIdentity;
}

export interface SetupState {
    schema_version: number;
    command_version: number;
    revision: number;
    configuration_source: 'legacy' | 'explicit';
    installation: SetupInstallation;
}

export interface SetupDraft {
    identityKind: IdentityKind | null;
    identityName: string;
    identitySlug: string;
    compatibilityProfile: Exclude<CompatibilityProfile, 'legacy'> | null;
}

export interface PresetExposureIntent {
    kind: 'explicit_default' | 'choice_required' | 'preserve_current';
    catalogue_visibility: Visibility | null;
    access_visibility: Visibility | null;
}

export interface PresetDescriptor {
    preset_id: string;
    label: string;
    identity_kind: IdentityKind;
    compatibility_profile: Exclude<CompatibilityProfile, 'legacy'>;
    application_posture: 'preview_only';
    accounts: { model: string; owner_policy: string };
    collaboration: { model: string; sharing: string };
    configuration_intent: PresetExposureIntent;
    exposure_intent: PresetExposureIntent;
    role_template_intent: { posture: string; templates: Record<string, string> };
    deferred_capabilities: string[];
    deferred_features: string[];
}

export interface PresetSchema {
    schema_version: number;
    metadata_only: true;
    application_posture: 'preview_only';
    preset_ids: string[];
    presets: Record<string, PresetDescriptor>;
}

export interface ExposureChoice {
    catalogue_visibility?: Visibility;
    access_visibility?: Visibility;
}

export interface ExposurePreview {
    schema_version: number;
    preset_contract_schema_version: number;
    preview_only: true;
    preview_ready: boolean;
    apply_ready: false;
    preset_id: string | null;
    exposure_target: {
        kind: string;
        catalogue_visibility: Visibility | null;
        access_visibility: Visibility | null;
    } | null;
    cards: Array<{
        dimension: string;
        intent: string;
        legacy_setting_effect: string;
        effective_status: string;
        requires: string[];
        deferred_reason: string;
    }>;
    posture: {
        applied: false;
        persisted: false;
        policy_decision: false;
        legacy_policy_authoritative: true;
    };
    reason_codes: string[];
}

export type AdoptionActiveStatus =
    'previewed' | 'confirmation_issued' | 'applying' | 'awaiting_next_step' | 'rollback_pending';
type AdoptionTerminalStatus = 'verified' | 'failed' | 'drifted' | 'rolled_back' | 'abandoned';
type AdoptionStepStatus = 'planned' | 'verified' | 'failed' | 'drifted';
type AdoptionVerificationStatus = 'not_started' | 'verified' | 'failed' | 'drifted';
type AdoptionRollbackStatus = 'not_available' | 'available' | 'pending' | 'rolled_back' | 'drifted';
type AdoptionConfirmationPosture = 'not_issued_preview_only' | 'issued_once' | 'consumed';

export type AdoptionIssuedAction =
    | 'apply_visibility'
    | 'rollback_visibility'
    | 'apply_catalogue_page'
    | 'rollback_catalogue_page'
    | 'apply_role_capabilities'
    | 'rollback_role_capabilities';

export interface AdoptionStep {
    step_id: string;
    status: AdoptionStepStatus;
    reason_codes: string[];
}

export interface AdoptionLifecycle {
    status: AdoptionVerificationStatus | AdoptionRollbackStatus;
    reason_codes: string[];
}

export interface AdoptionOperation {
    apply_ready: boolean;
    before_fingerprint: string;
    command_version: 1;
    confirmation_posture: AdoptionConfirmationPosture;
    expected_setup_revision: number;
    journal_revision: number;
    operation_id: string;
    operation_revision: number;
    plan_fingerprint: string;
    preset_id: string;
    reason_codes: string[];
    rollback: AdoptionLifecycle & { status: AdoptionRollbackStatus };
    schema_version: 1;
    status: AdoptionActiveStatus;
    steps: AdoptionStep[];
    target_fingerprint: string;
    verification: AdoptionLifecycle & { status: AdoptionVerificationStatus };
}

export interface CataloguePageCandidate {
    page_id: number;
    title: string;
}

export interface CataloguePageCandidates {
    schema_version: 1;
    candidates: CataloguePageCandidate[];
    truncated: boolean;
}

export type CataloguePageChoice =
    | { kind: 'preserve_current' }
    | { kind: 'create_new' }
    | { kind: 'use_existing'; page_id: number };

type CataloguePageStatus =
    | 'planned'
    | 'create_pending'
    | 'applying'
    | 'verified'
    | 'failed'
    | 'rollback_pending'
    | 'rolled_back'
    | 'drifted';

export interface CataloguePageStage {
    choice: { kind: CataloguePageChoice['kind'] };
    page: CataloguePageCandidate | null;
    rollback: AdoptionLifecycle & { status: AdoptionRollbackStatus };
    status: CataloguePageStatus;
    verification: AdoptionLifecycle & { status: AdoptionVerificationStatus };
}

export interface AdoptionOperationV2 extends Omit<AdoptionOperation, 'command_version'> {
    command_version: 2;
    catalogue_page: CataloguePageStage;
}

export interface RoleCandidate {
    role_slug: string;
    role_name: string;
}

export interface RoleCapabilityCandidates {
    schema_version: 1;
    preset_id: string;
    assignments: Array<{
        assignment_key: string;
        template: string;
        suggested_role_slug: string | null;
        roles: RoleCandidate[];
    }>;
    truncated: boolean;
    summary: { assignments: number; roles: number };
}

type RoleCapabilityStageStatus =
    'planned' | 'applying' | 'verified' | 'rollback_pending' | 'rolled_back' | 'drifted';

export interface RoleCapabilityProgress {
    completed: number;
    changed: number;
    restored: number;
    pending: number;
    in_flight: boolean;
}

export interface RoleCapabilityAssignment {
    assignment_key: string;
    role_slug: string;
    role_name: string;
    template: string;
    additions: string[];
    progress: RoleCapabilityProgress;
    summary: { additions: number };
    status: RoleCapabilityStageStatus;
    verification: AdoptionLifecycle & { status: AdoptionVerificationStatus };
}

export interface RoleCapabilityStage {
    assignments: RoleCapabilityAssignment[];
    rollback: AdoptionLifecycle & { status: AdoptionRollbackStatus };
    status: RoleCapabilityStageStatus;
    summary: { assignments: number; additions: number };
    verification: AdoptionLifecycle & { status: AdoptionVerificationStatus };
}

export interface AdoptionOperationV3 extends Omit<AdoptionOperation, 'command_version'> {
    command_version: 3;
    issued_action: AdoptionIssuedAction | null;
    role_capability: RoleCapabilityStage;
    catalogue_page?: CataloguePageStage;
}

export type AdoptionOperationAny = AdoptionOperation | AdoptionOperationV2 | AdoptionOperationV3;

export interface AdoptionConfirmation extends AdoptionOperation {
    confirmation_token: string;
}

interface AdoptionConfirmationV2 extends AdoptionOperationV2 {
    confirmation_token: string;
}

interface AdoptionConfirmationV3 extends AdoptionOperationV3 {
    confirmation_token: string;
}

export type AdoptionConfirmationAny =
    AdoptionConfirmation | AdoptionConfirmationV2 | AdoptionConfirmationV3;

export interface AdoptionSummary {
    before_fingerprint: string;
    operation_id: string;
    operation_revision: number;
    plan_fingerprint: string;
    preset_id: string;
    reason_codes: string[];
    status: AdoptionTerminalStatus;
    target_fingerprint: string;
}

export interface AdoptionStatus {
    command_version: 1 | 2 | 3;
    journal_revision: number;
    schema_version: 1;
    active_operation: AdoptionOperationAny | null;
    terminal_summaries: AdoptionSummary[];
}

interface AdoptionStageBindings {
    command_version: 1;
    expected_journal_revision: number;
    expected_operation_revision: number;
    operation_id: string;
    plan_fingerprint: string;
}

export interface AdoptionPagePreparationCommand extends AdoptionStageBindings {
    command: 'installation_adoption.prepare_catalogue_page';
    page_choice: CataloguePageChoice;
}

export interface AdoptionConfirmationCommand extends AdoptionStageBindings {
    command: 'installation_adoption.confirm';
    action:
        | 'apply_visibility'
        | 'rollback_visibility'
        | 'apply_catalogue_page'
        | 'rollback_catalogue_page'
        | 'apply_role_capabilities'
        | 'rollback_role_capabilities';
}

export interface AdoptionVisibilityCommand extends AdoptionStageBindings {
    command: 'installation_adoption.apply_visibility' | 'installation_adoption.rollback_visibility';
    confirmation_token: string;
}

export interface AdoptionPageExecutionCommand extends Omit<
    AdoptionStageBindings,
    'command_version'
> {
    command:
        | 'installation_adoption.apply_catalogue_page'
        | 'installation_adoption.rollback_catalogue_page';
    command_version: 2;
    confirmation_token: string;
}

export interface ArchiveDriftedAdoptionCommand extends AdoptionStageBindings {
    command: 'installation_adoption.archive_drifted';
}

export interface ResumeVisibilityCommand extends AdoptionStageBindings {
    command: 'installation_adoption.resume_visibility';
}

export interface ResumeCataloguePageCommand extends AdoptionStageBindings {
    command: 'installation_adoption.resume_catalogue_page';
}

export interface AdoptionRolePreparationCommand extends AdoptionStageBindings {
    command: 'installation_adoption.prepare_role_capabilities';
    role_assignments: Array<{ assignment_key: string; role_slug: string }>;
}

export interface AdoptionRoleExecutionCommand extends Omit<
    AdoptionStageBindings,
    'command_version'
> {
    command:
        | 'installation_adoption.apply_role_capabilities'
        | 'installation_adoption.rollback_role_capabilities';
    command_version: 3;
    confirmation_token: string;
}

export interface ResumeRoleCapabilitiesCommand extends Omit<
    AdoptionStageBindings,
    'command_version'
> {
    command: 'installation_adoption.resume_role_capabilities';
    command_version: 3;
}

export interface AdoptionArchiveResult extends AdoptionSummary {
    active_operation: null;
    command_version: 1;
    journal_revision: number;
    schema_version: 1;
}

export interface AdoptionFinalizeCommand extends AdoptionStageBindings {
    command: 'installation_adoption.finalize';
}

export interface AdoptionFinalizeResult extends AdoptionSummary {
    active_operation: null;
    command_version: 1;
    journal_revision: number;
    schema_version: 1;
}

export interface AbandonAdoptionCommand extends AdoptionStageBindings {
    command: 'installation_adoption.abandon';
}

export interface AdoptionAbandonResult extends AdoptionSummary {
    active_operation: null;
    command_version: 1;
    journal_revision: number;
    schema_version: 1;
}

export interface AdoptionPreviewCommand {
    command: 'installation_adoption.preview';
    command_version: 1;
    expected_setup_revision: number;
    preset_id: string;
    exposure_choices: ExposureChoice;
}

export interface SetupCommand {
    command: 'installation_context.replace';
    command_version: number;
    expected_revision: number;
    installation: {
        setup_status: 'configured';
        compatibility_profile: Exclude<CompatibilityProfile, 'legacy'>;
        identity: {
            kind: IdentityKind;
            name: string;
            slug: string;
        };
    };
}

interface PublicPresentation {
    catalogue_name: string;
    catalogue_summary: string;
}

export interface PublicPresentationState {
    schema_version: 1;
    command_version: 1;
    configured: boolean;
    revision: number;
    presentation: PublicPresentation | null;
}

export interface PublicPresentationDraft {
    catalogueName: string;
    catalogueSummary: string;
}

export interface PublicPresentationCommand {
    command: 'public_presentation.replace';
    command_version: 1;
    expected_revision: number;
    presentation: PublicPresentation;
}

/** How far the setup of this library is, as the setup in one go sees it. */
export interface SetupRun {
    /** `begun`: broken off, and the same answers go on with it. */
    status: 'open' | 'begun' | 'finished' | 'unavailable' | 'stuck';
    type: string | null;
    name: string | null;
    page: { id: number; title: string } | null;
    /** The page that the setup takes when nothing is said. Nothing: it makes one. */
    defaultPage: { id: number; title: string } | null;
}

export interface SetupApiClient {
    isCurrent: () => boolean;
    getRun: () => Promise<SetupRun>;
    /** The whole setup in one go, with the server's own choice for what is not said. */
    runSetup: (answers: { type: string; name: string }) => Promise<SetupRun>;
    getState: () => Promise<SetupState>;
    getPresentation: () => Promise<PublicPresentationState>;
    getPresets: () => Promise<PresetSchema>;
    getCataloguePageCandidates: () => Promise<CataloguePageCandidates>;
    getRoleCapabilityCandidates: (presetId: string) => Promise<RoleCapabilityCandidates>;
    getAdoptionStatus: () => Promise<AdoptionStatus>;
    previewExposure: (presetId: string, choices: ExposureChoice) => Promise<ExposurePreview>;
    previewAdoption: (command: AdoptionPreviewCommand) => Promise<AdoptionOperation>;
    confirmAdoption: (command: AdoptionConfirmationCommand) => Promise<AdoptionConfirmationAny>;
    applyAdoptionVisibility: (command: AdoptionVisibilityCommand) => Promise<AdoptionOperation>;
    rollbackAdoptionVisibility: (
        command: AdoptionVisibilityCommand,
    ) => Promise<AdoptionOperationAny>;
    prepareAdoptionCataloguePage: (
        command: AdoptionPagePreparationCommand,
    ) => Promise<AdoptionOperationV2 | AdoptionOperationV3>;
    applyAdoptionCataloguePage: (
        command: AdoptionPageExecutionCommand,
    ) => Promise<AdoptionOperationV2 | AdoptionOperationV3>;
    rollbackAdoptionCataloguePage: (
        command: AdoptionPageExecutionCommand,
    ) => Promise<AdoptionOperationV2 | AdoptionOperationV3>;
    archiveDriftedAdoption: (
        command: ArchiveDriftedAdoptionCommand,
    ) => Promise<AdoptionArchiveResult>;
    finalizeAdoption: (command: AdoptionFinalizeCommand) => Promise<AdoptionFinalizeResult>;
    abandonAdoption: (command: AbandonAdoptionCommand) => Promise<AdoptionAbandonResult>;
    resumeAdoptionVisibility: (command: ResumeVisibilityCommand) => Promise<AdoptionOperationAny>;
    resumeAdoptionCataloguePage: (
        command: ResumeCataloguePageCommand,
    ) => Promise<AdoptionOperationV2 | AdoptionOperationV3>;
    prepareAdoptionRoleCapabilities: (
        command: AdoptionRolePreparationCommand,
    ) => Promise<AdoptionOperationV3>;
    applyAdoptionRoleCapabilities: (
        command: AdoptionRoleExecutionCommand,
    ) => Promise<AdoptionOperationV3>;
    rollbackAdoptionRoleCapabilities: (
        command: AdoptionRoleExecutionCommand,
    ) => Promise<AdoptionOperationV3>;
    resumeAdoptionRoleCapabilities: (
        command: ResumeRoleCapabilitiesCommand,
    ) => Promise<AdoptionOperationV3>;
    replaceState: (command: SetupCommand) => Promise<SetupState>;
    replacePresentation: (command: PublicPresentationCommand) => Promise<PublicPresentationState>;
}

export interface SetupApiError extends Error {
    status?: number;
    code?: string;
    data?: { status?: number; current_revision?: number };
}

export type AdoptionDriftReason =
    | 'state_drifted'
    | 'option_precondition_conflict'
    | 'rollback_drifted'
    | 'catalogue_page_drifted'
    | 'catalogue_page_precondition_conflict'
    | 'catalogue_page_rollback_drifted'
    | 'catalogue_page_unresolved'
    | 'role_capability_drifted';

export { createSetupApiClient } from './client';
export * from './validators';
export * from './errors';
