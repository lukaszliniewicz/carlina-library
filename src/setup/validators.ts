import { __ } from '@wordpress/i18n';
import { isRecord } from './guards';
import type {
    AbandonAdoptionCommand,
    AdoptionAbandonResult,
    AdoptionActiveStatus,
    AdoptionArchiveResult,
    AdoptionConfirmationAny,
    AdoptionFinalizeCommand,
    AdoptionFinalizeResult,
    AdoptionLifecycle,
    AdoptionOperation,
    AdoptionOperationAny,
    AdoptionOperationV2,
    AdoptionOperationV3,
    AdoptionStatus,
    AdoptionStep,
    AdoptionSummary,
    CataloguePageCandidate,
    CataloguePageCandidates,
    CataloguePageStage,
    CompatibilityProfile,
    ExposurePreview,
    IdentityKind,
    PresetDescriptor,
    PresetExposureIntent,
    PresetSchema,
    PublicPresentationCommand,
    PublicPresentationDraft,
    PublicPresentationState,
    RoleCandidate,
    RoleCapabilityAssignment,
    RoleCapabilityCandidates,
    RoleCapabilityProgress,
    RoleCapabilityStage,
    SetupCommand,
    SetupDraft,
    SetupRun,
    SetupState,
    Visibility,
} from './types';

const hasExactKeys = (value: Record<string, unknown>, expected: readonly string[]): boolean => {
    const actual = Object.keys(value).sort();
    return (
        actual.length === expected.length &&
        actual.every((key, index) => key === [...expected].sort()[index])
    );
};

const isFiniteCode = (value: unknown): value is string =>
    typeof value === 'string' && /^[a-z0-9][a-z0-9_:-]{0,63}$/.test(value);

const isBoundedText = (value: unknown, maxLength: number): value is string =>
    typeof value === 'string' &&
    value.length <= maxLength &&
    !/[\u0000-\u0008\u000b\u000c\u000e-\u001f]/.test(value);

const utf8ByteLength = (value: string): number => {
    let bytes = 0;
    for (const character of value) {
        const codePoint = character.codePointAt(0);
        if (codePoint === undefined || (codePoint >= 0xd800 && codePoint <= 0xdfff)) {
            return Number.POSITIVE_INFINITY;
        }
        bytes += codePoint <= 0x7f ? 1 : codePoint <= 0x7ff ? 2 : codePoint <= 0xffff ? 3 : 4;
    }
    return bytes;
};

// PHP's default trim() character list is deliberately narrower than
// JavaScript's Unicode-aware String.prototype.trim(). Keep the browser client
// byte-for-byte compatible with the authoritative PHP validation contract.
const trimPhpWhitespace = (value: string): string =>
    value.replace(
        /^[\u0000\u0009\u000a\u000b\u000d\u0020]+|[\u0000\u0009\u000a\u000b\u000d\u0020]+$/gu,
        '',
    );

const isPublicPresentationText = (value: unknown, maximumBytes: number): value is string =>
    typeof value === 'string' &&
    value.length > 0 &&
    trimPhpWhitespace(value) === value &&
    utf8ByteLength(value) <= maximumBytes &&
    !/[\u0000-\u001f\u007f\u0085\u2028\u2029<>]/u.test(value) &&
    !/(?:[a-z][a-z0-9+.-]*:\/\/|www\.|(?:mailto|tel|sms|javascript|data|file|webcal|ws|wss|urn|doi):)/iu.test(
        value,
    );

export const validatePublicPresentationState = (value: unknown): PublicPresentationState | null => {
    if (
        !isRecord(value) ||
        !hasExactKeys(value, [
            'schema_version',
            'command_version',
            'configured',
            'revision',
            'presentation',
        ]) ||
        value.schema_version !== 1 ||
        value.command_version !== 1 ||
        typeof value.configured !== 'boolean' ||
        !isNonNegativeInteger(value.revision)
    ) {
        return null;
    }

    if (!value.configured) {
        return value.revision === 0 && value.presentation === null
            ? (value as unknown as PublicPresentationState)
            : null;
    }
    if (
        !isPositiveInteger(value.revision) ||
        !isRecord(value.presentation) ||
        !hasExactKeys(value.presentation, ['catalogue_name', 'catalogue_summary']) ||
        !isPublicPresentationText(value.presentation.catalogue_name, 190) ||
        !isPublicPresentationText(value.presentation.catalogue_summary, 500)
    ) {
        return null;
    }
    return value as unknown as PublicPresentationState;
};

const isNonNegativeInteger = (value: unknown): value is number =>
    typeof value === 'number' && Number.isSafeInteger(value) && value >= 0;

const isPositiveInteger = (value: unknown): value is number =>
    isNonNegativeInteger(value) && value > 0;

const isVisibility = (value: unknown): value is Visibility =>
    value === 'public' || value === 'members_only';

const isExposureIntent = (value: unknown): value is PresetExposureIntent => {
    if (!isRecord(value) || !isFiniteCode(value.kind)) return false;
    if (
        value.kind !== 'explicit_default' &&
        value.kind !== 'choice_required' &&
        value.kind !== 'preserve_current'
    ) {
        return false;
    }
    return (
        (value.catalogue_visibility === null || isVisibility(value.catalogue_visibility)) &&
        (value.access_visibility === null || isVisibility(value.access_visibility))
    );
};

export const validateSetupState = (value: unknown): SetupState | null => {
    if (!isRecord(value)) return null;
    const installation = value.installation;
    if (!isRecord(installation) || !isRecord(installation.identity)) return null;
    const identity = installation.identity;
    if (
        !isNonNegativeInteger(value.schema_version) ||
        value.schema_version !== 1 ||
        !isNonNegativeInteger(value.command_version) ||
        value.command_version !== 1 ||
        !isNonNegativeInteger(value.revision) ||
        (value.configuration_source !== 'legacy' && value.configuration_source !== 'explicit') ||
        !['legacy', 'unconfigured', 'configured'].includes(String(installation.setup_status)) ||
        !['legacy', 'neutral', 'iarf'].includes(String(installation.compatibility_profile)) ||
        (identity.kind !== null &&
            identity.kind !== 'personal' &&
            identity.kind !== 'organization') ||
        !isBoundedText(identity.name, 255) ||
        !isBoundedText(identity.slug, 200)
    ) {
        return null;
    }
    return value as unknown as SetupState;
};

const isPresetDescriptor = (value: unknown): value is PresetDescriptor => {
    if (!isRecord(value)) return false;
    if (
        !isFiniteCode(value.preset_id) ||
        typeof value.label !== 'string' ||
        !['personal', 'organization'].includes(String(value.identity_kind)) ||
        !['neutral', 'iarf'].includes(String(value.compatibility_profile)) ||
        value.application_posture !== 'preview_only' ||
        !isRecord(value.accounts) ||
        typeof value.accounts.model !== 'string' ||
        typeof value.accounts.owner_policy !== 'string' ||
        !isRecord(value.collaboration) ||
        typeof value.collaboration.model !== 'string' ||
        typeof value.collaboration.sharing !== 'string' ||
        !isExposureIntent(value.configuration_intent) ||
        !isExposureIntent(value.exposure_intent) ||
        !isRecord(value.role_template_intent) ||
        typeof value.role_template_intent.posture !== 'string' ||
        !(
            isRecord(value.role_template_intent.templates) ||
            (value.preset_id === 'iarf_organization' &&
                value.role_template_intent.posture === 'preserve_current' &&
                Array.isArray(value.role_template_intent.templates) &&
                value.role_template_intent.templates.length === 0)
        ) ||
        !Array.isArray(value.deferred_capabilities) ||
        value.deferred_capabilities.length > 32 ||
        !value.deferred_capabilities.every(isFiniteCode) ||
        !Array.isArray(value.deferred_features) ||
        value.deferred_features.length > 32 ||
        !value.deferred_features.every(isFiniteCode)
    ) {
        return false;
    }
    return true;
};

export const validatePresetSchema = (value: unknown): PresetSchema | null => {
    if (!isRecord(value) || !isRecord(value.presets)) return null;
    const presetMap = value.presets;
    if (
        value.schema_version !== 1 ||
        value.metadata_only !== true ||
        value.application_posture !== 'preview_only' ||
        !Array.isArray(value.preset_ids) ||
        value.preset_ids.length !== ADOPTION_PRESET_IDS.length ||
        !value.preset_ids.every((presetId, index) => presetId === ADOPTION_PRESET_IDS[index])
    ) {
        return null;
    }
    const presetIds = value.preset_ids as string[];
    if (
        Object.keys(presetMap).length !== presetIds.length ||
        presetIds.some(
            (presetId) =>
                !Object.prototype.hasOwnProperty.call(presetMap, presetId) ||
                !isPresetDescriptor(presetMap[presetId]) ||
                (presetMap[presetId] as unknown as Record<string, unknown>).preset_id !== presetId,
        )
    ) {
        return null;
    }
    return value as unknown as PresetSchema;
};

const ADOPTION_PRESET_IDS = [
    'personal_vault',
    'private_circle',
    'family_library',
    'personal_publisher',
    'organization_library',
    'iarf_organization',
] as const;

export const ADOPTION_REASON_CODES = [
    'confirmation_invalid',
    'confirmation_required',
    'iarf_preserve_current',
    'invalid_command',
    'journal_unavailable',
    'multisite_unsupported',
    'no_changes_required',
    'operation_busy',
    'option_precondition_conflict',
    'option_write_unverified',
    'preview_expired',
    'rollback_drifted',
    'setup_revision_conflict',
    'state_drifted',
    'verification_failed',
    'catalogue_page_drifted',
    'catalogue_page_precondition_conflict',
    'catalogue_page_rollback_drifted',
    'catalogue_page_unresolved',
    'catalogue_page_write_unverified',
    'role_capability_drifted',
] as const;

const EXPOSURE_REASON_CODES = [
    'invalid_choice_shape',
    'invalid_exposure_choice',
    'invalid_request_shape',
    'missing_or_extra_exposure_choice',
    'unexpected_exposure_choice',
    'unknown_preset',
] as const;

const ADOPTION_STEP_IDS = [
    'installation_identity',
    'exposure_visibility',
    'role_capability_adoption',
    'catalogue_page_configuration',
] as const;

const ROLE_TEMPLATES = ['administrator', 'manager', 'editor', 'contributor', 'member'] as const;

const ROLE_PRESET_TEMPLATES: Record<
    Exclude<(typeof ADOPTION_PRESET_IDS)[number], 'iarf_organization'>,
    readonly [string, string][]
> = {
    personal_vault: [['owner', 'administrator']],
    private_circle: [
        ['owner', 'administrator'],
        ['members', 'member'],
    ],
    family_library: [
        ['owner', 'administrator'],
        ['members', 'member'],
    ],
    personal_publisher: [
        ['owner', 'administrator'],
        ['contributors', 'contributor'],
    ],
    organization_library: [
        ['administrators', 'administrator'],
        ['managers', 'manager'],
        ['members', 'member'],
    ],
};

const ROLE_CAPABILITIES = [
    'free_library_manage_installation',
    'free_library_manage_catalogue',
    'free_library_manage_members',
    'free_library_manage_workspaces',
    'free_library_manage_sources',
    'free_library_create_items',
    'free_library_edit_own_items',
    'free_library_edit_others_items',
    'free_library_delete_own_items',
    'free_library_delete_others_items',
    'free_library_publish_items',
    'free_library_view_private_items',
    'free_library_share_items',
    'free_library_moderate',
    'free_library_annotate',
    'free_library_comment',
] as const;

export const ROLE_TEMPLATE_CAPABILITIES: Record<string, readonly string[]> = {
    administrator: [
        'free_library_manage_installation',
        'free_library_manage_catalogue',
        'free_library_manage_members',
        'free_library_manage_workspaces',
        'free_library_manage_sources',
        'free_library_create_items',
        'free_library_edit_own_items',
        'free_library_edit_others_items',
        'free_library_delete_own_items',
        'free_library_delete_others_items',
        'free_library_publish_items',
        'free_library_view_private_items',
        'free_library_share_items',
        'free_library_moderate',
        'free_library_annotate',
        'free_library_comment',
    ],
    manager: [
        'free_library_manage_catalogue',
        'free_library_manage_members',
        'free_library_manage_workspaces',
        'free_library_manage_sources',
        'free_library_create_items',
        'free_library_edit_own_items',
        'free_library_edit_others_items',
        'free_library_delete_own_items',
        'free_library_delete_others_items',
        'free_library_publish_items',
        'free_library_view_private_items',
        'free_library_share_items',
        'free_library_moderate',
        'free_library_annotate',
        'free_library_comment',
    ],
    editor: [
        'free_library_create_items',
        'free_library_edit_own_items',
        'free_library_edit_others_items',
        'free_library_delete_own_items',
        'free_library_delete_others_items',
        'free_library_publish_items',
        'free_library_view_private_items',
        'free_library_share_items',
        'free_library_moderate',
        'free_library_annotate',
        'free_library_comment',
    ],
    contributor: [
        'free_library_create_items',
        'free_library_edit_own_items',
        'free_library_delete_own_items',
        'free_library_share_items',
        'free_library_annotate',
        'free_library_comment',
    ],
    member: ['free_library_annotate', 'free_library_comment'],
};

const isSafeRoleSlug = (value: unknown): value is string =>
    typeof value === 'string' &&
    value.length > 0 &&
    value.length <= 64 &&
    /^[a-z0-9]+(?:[_-][a-z0-9]+)*$/.test(value);

const isRoleTemplate = (value: unknown): value is string =>
    typeof value === 'string' && ROLE_TEMPLATES.some((template) => template === value);

const isRoleCapability = (value: unknown): value is string =>
    typeof value === 'string' && ROLE_CAPABILITIES.some((capability) => capability === value);

const isRoleName = (value: unknown): value is string =>
    isBoundedText(value, 255) && value.trim().length > 0;

const isRoleCandidate = (value: unknown): value is RoleCandidate =>
    isRecord(value) &&
    hasExactKeys(value, ['role_name', 'role_slug']) &&
    isSafeRoleSlug(value.role_slug) &&
    isRoleName(value.role_name);

const rolePresetTemplates = (presetId: unknown): readonly [string, string][] | null =>
    typeof presetId === 'string' &&
    presetId !== 'iarf_organization' &&
    Object.prototype.hasOwnProperty.call(ROLE_PRESET_TEMPLATES, presetId)
        ? ROLE_PRESET_TEMPLATES[
              presetId as Exclude<(typeof ADOPTION_PRESET_IDS)[number], 'iarf_organization'>
          ]
        : null;

const sameRoleCandidateList = (
    left: readonly RoleCandidate[],
    right: readonly RoleCandidate[],
): boolean =>
    left.length === right.length &&
    left.every(
        (candidate, index) =>
            candidate.role_slug === right[index]?.role_slug &&
            candidate.role_name === right[index]?.role_name,
    );

export const validateRoleCapabilityCandidates = (
    value: unknown,
): RoleCapabilityCandidates | null => {
    if (
        !isRecord(value) ||
        !hasExactKeys(value, [
            'assignments',
            'preset_id',
            'schema_version',
            'summary',
            'truncated',
        ]) ||
        value.schema_version !== 1 ||
        !ADOPTION_PRESET_IDS.includes(value.preset_id as (typeof ADOPTION_PRESET_IDS)[number]) ||
        value.preset_id === 'iarf_organization' ||
        !Array.isArray(value.assignments) ||
        value.assignments.length < 1 ||
        value.assignments.length > 8 ||
        typeof value.truncated !== 'boolean' ||
        !isRecord(value.summary) ||
        !hasExactKeys(value.summary, ['assignments', 'roles']) ||
        !isNonNegativeInteger(value.summary.assignments) ||
        !isNonNegativeInteger(value.summary.roles) ||
        value.summary.assignments !== value.assignments.length
    ) {
        return null;
    }

    const expectedTemplates = rolePresetTemplates(value.preset_id);
    if (!expectedTemplates || value.assignments.length !== expectedTemplates.length) {
        return null;
    }
    const assignmentKeys = new Set<string>();
    let sharedRoles: RoleCandidate[] | null = null;
    for (const [index, [expectedAssignmentKey, expectedTemplate]] of expectedTemplates.entries()) {
        const rawAssignment = value.assignments[index];
        if (
            !isRecord(rawAssignment) ||
            !hasExactKeys(rawAssignment, [
                'assignment_key',
                'roles',
                'suggested_role_slug',
                'template',
            ]) ||
            rawAssignment.assignment_key !== expectedAssignmentKey ||
            rawAssignment.template !== expectedTemplate ||
            !isSafeRoleSlug(rawAssignment.assignment_key) ||
            assignmentKeys.has(rawAssignment.assignment_key) ||
            !isRoleTemplate(rawAssignment.template) ||
            (rawAssignment.suggested_role_slug !== null &&
                !isSafeRoleSlug(rawAssignment.suggested_role_slug)) ||
            !Array.isArray(rawAssignment.roles) ||
            rawAssignment.roles.length > 64
        ) {
            return null;
        }
        assignmentKeys.add(rawAssignment.assignment_key);
        const candidates: RoleCandidate[] = [];
        let previous: RoleCandidate | undefined;
        for (const role of rawAssignment.roles) {
            if (!isRoleCandidate(role) || (previous && previous.role_slug >= role.role_slug))
                return null;
            candidates.push(role);
            previous = role;
        }
        if (
            rawAssignment.suggested_role_slug !== null &&
            !candidates.some((role) => role.role_slug === rawAssignment.suggested_role_slug)
        ) {
            return null;
        }
        if (sharedRoles === null) {
            sharedRoles = candidates;
        } else if (!sameRoleCandidateList(sharedRoles, candidates)) {
            return null;
        }
    }
    return value.summary.roles === (sharedRoles?.length || 0)
        ? (value as unknown as RoleCapabilityCandidates)
        : null;
};

const isRoleProgress = (value: unknown): value is RoleCapabilityProgress =>
    isRecord(value) &&
    hasExactKeys(value, ['changed', 'completed', 'in_flight', 'pending', 'restored']) &&
    ['completed', 'changed', 'restored', 'pending'].every((key) =>
        isNonNegativeInteger(value[key]),
    ) &&
    typeof value.in_flight === 'boolean';

const isRoleStageLifecycle = (
    value: unknown,
    statuses: readonly string[],
): value is AdoptionLifecycle => isLifecycle(value, statuses);

const isRoleAssignment = (value: unknown): value is RoleCapabilityAssignment => {
    if (
        !isRecord(value) ||
        !hasExactKeys(value, [
            'additions',
            'assignment_key',
            'progress',
            'role_name',
            'role_slug',
            'status',
            'summary',
            'template',
            'verification',
        ]) ||
        !isSafeRoleSlug(value.assignment_key) ||
        !isSafeRoleSlug(value.role_slug) ||
        !isRoleName(value.role_name) ||
        !isRoleTemplate(value.template) ||
        !Array.isArray(value.additions) ||
        !isRoleProgress(value.progress) ||
        !isRecord(value.summary) ||
        !hasExactKeys(value.summary, ['additions']) ||
        !isNonNegativeInteger(value.summary.additions) ||
        value.summary.additions !== value.additions.length ||
        !['planned', 'applying', 'verified', 'rollback_pending', 'rolled_back', 'drifted'].includes(
            String(value.status),
        ) ||
        !isRoleStageLifecycle(value.verification, ['not_started', 'verified', 'failed', 'drifted'])
    ) {
        return false;
    }
    const additions = value.additions;
    if (
        additions.length > ROLE_CAPABILITIES.length ||
        !Array.from(additions).every(isRoleCapability) ||
        additions.some((capability, index) => additions.indexOf(capability) !== index)
    ) {
        return false;
    }
    const max = additions.length;
    return (
        value.progress.completed <= max &&
        value.progress.changed <= value.progress.completed &&
        value.progress.restored <= value.progress.changed &&
        value.progress.pending <= max &&
        value.progress.completed + value.progress.pending === max
    );
};

const isRoleCapabilityStage = (value: unknown): value is RoleCapabilityStage => {
    if (
        !isRecord(value) ||
        !hasExactKeys(value, ['assignments', 'rollback', 'status', 'summary', 'verification']) ||
        !Array.isArray(value.assignments) ||
        value.assignments.length < 1 ||
        value.assignments.length > 8 ||
        !isRoleStageLifecycle(value.rollback, [
            'not_available',
            'available',
            'pending',
            'rolled_back',
            'drifted',
        ]) ||
        !['planned', 'applying', 'verified', 'rollback_pending', 'rolled_back', 'drifted'].includes(
            String(value.status),
        ) ||
        !isRecord(value.summary) ||
        !hasExactKeys(value.summary, ['additions', 'assignments']) ||
        !isNonNegativeInteger(value.summary.assignments) ||
        !isNonNegativeInteger(value.summary.additions) ||
        value.summary.assignments !== value.assignments.length ||
        !isRoleStageLifecycle(value.verification, ['not_started', 'verified', 'failed', 'drifted'])
    ) {
        return false;
    }
    const assignmentKeys = new Set<string>();
    const roleSlugs = new Set<string>();
    let additions = 0;
    for (const assignment of value.assignments) {
        if (
            !isRoleAssignment(assignment) ||
            assignmentKeys.has(assignment.assignment_key) ||
            roleSlugs.has(assignment.role_slug)
        ) {
            return false;
        }
        assignmentKeys.add(assignment.assignment_key);
        roleSlugs.add(assignment.role_slug);
        additions += assignment.additions.length;
    }
    return additions === value.summary.additions;
};

const isRoleCapabilityStageForPreset = (value: RoleCapabilityStage, presetId: unknown): boolean => {
    const expectedTemplates = rolePresetTemplates(presetId);
    if (!expectedTemplates || value.assignments.length !== expectedTemplates.length) {
        return false;
    }
    return expectedTemplates.every(([key, template], index) => {
        const assignment = value.assignments[index];
        return assignment?.assignment_key === key && assignment.template === template;
    });
};

const isOrderedUniqueAllowlist = <T extends string>(
    value: unknown,
    allowlist: readonly T[],
): value is T[] => {
    if (!Array.isArray(value) || value.length > allowlist.length) return false;
    let previous = '';
    for (const item of value) {
        if (typeof item !== 'string' || !allowlist.includes(item as T) || item <= previous) {
            return false;
        }
        previous = item;
    }
    return true;
};

const isReasonCodes = (value: unknown): value is string[] =>
    isOrderedUniqueAllowlist(value, ADOPTION_REASON_CODES);

const isFingerprint = (value: unknown): value is string =>
    typeof value === 'string' && /^[a-f0-9]{64}$/.test(value);

const isLifecycle = (
    value: unknown,
    allowedStatuses: readonly string[],
): value is AdoptionLifecycle =>
    isRecord(value) &&
    hasExactKeys(value, ['reason_codes', 'status']) &&
    typeof value.status === 'string' &&
    allowedStatuses.includes(value.status) &&
    isReasonCodes(value.reason_codes);

const isAdoptionStep = (value: unknown): value is AdoptionStep =>
    isRecord(value) &&
    hasExactKeys(value, ['reason_codes', 'status', 'step_id']) &&
    ADOPTION_STEP_IDS.includes(value.step_id as (typeof ADOPTION_STEP_IDS)[number]) &&
    ['planned', 'verified', 'failed', 'drifted'].includes(String(value.status)) &&
    isReasonCodes(value.reason_codes);

const isCataloguePageCandidate = (value: unknown): value is CataloguePageCandidate =>
    isRecord(value) &&
    hasExactKeys(value, ['page_id', 'title']) &&
    isPositiveInteger(value.page_id) &&
    isBoundedText(value.title, 255);

const isCataloguePageStage = (value: unknown): value is CataloguePageStage =>
    isRecord(value) &&
    hasExactKeys(value, ['choice', 'page', 'rollback', 'status', 'verification']) &&
    isRecord(value.choice) &&
    hasExactKeys(value.choice, ['kind']) &&
    ['preserve_current', 'use_existing', 'create_new'].includes(String(value.choice.kind)) &&
    (value.page === null || isCataloguePageCandidate(value.page)) &&
    isLifecycle(value.rollback, [
        'not_available',
        'available',
        'pending',
        'rolled_back',
        'drifted',
    ]) &&
    [
        'planned',
        'create_pending',
        'applying',
        'verified',
        'failed',
        'rollback_pending',
        'rolled_back',
        'drifted',
    ].includes(String(value.status)) &&
    isLifecycle(value.verification, ['not_started', 'verified', 'failed', 'drifted']);

export const validateCataloguePageCandidates = (value: unknown): CataloguePageCandidates | null => {
    if (
        !isRecord(value) ||
        !hasExactKeys(value, ['candidates', 'schema_version', 'truncated']) ||
        value.schema_version !== 1 ||
        typeof value.truncated !== 'boolean' ||
        !Array.isArray(value.candidates) ||
        value.candidates.length > 200 ||
        !value.candidates.every(isCataloguePageCandidate)
    ) {
        return null;
    }
    return value as unknown as CataloguePageCandidates;
};

const validateAdoptionOperationV1 = (value: unknown): AdoptionOperation | null => {
    const activeStatuses: AdoptionActiveStatus[] = [
        'previewed',
        'confirmation_issued',
        'applying',
        'awaiting_next_step',
        'rollback_pending',
    ];
    const valid =
        isRecord(value) &&
        hasExactKeys(value, [
            'apply_ready',
            'before_fingerprint',
            'command_version',
            'confirmation_posture',
            'expected_setup_revision',
            'journal_revision',
            'operation_id',
            'operation_revision',
            'plan_fingerprint',
            'preset_id',
            'reason_codes',
            'rollback',
            'schema_version',
            'status',
            'steps',
            'target_fingerprint',
            'verification',
        ]) &&
        typeof value.apply_ready === 'boolean' &&
        isFingerprint(value.before_fingerprint) &&
        value.command_version === 1 &&
        ['not_issued_preview_only', 'issued_once', 'consumed'].includes(
            String(value.confirmation_posture),
        ) &&
        isNonNegativeInteger(value.expected_setup_revision) &&
        isPositiveInteger(value.journal_revision) &&
        typeof value.operation_id === 'string' &&
        /^fl_adopt_[a-f0-9]{32}$/.test(value.operation_id) &&
        isPositiveInteger(value.operation_revision) &&
        value.operation_revision <= value.journal_revision &&
        isFingerprint(value.plan_fingerprint) &&
        ADOPTION_PRESET_IDS.includes(value.preset_id as (typeof ADOPTION_PRESET_IDS)[number]) &&
        isReasonCodes(value.reason_codes) &&
        isLifecycle(value.rollback, [
            'not_available',
            'available',
            'pending',
            'rolled_back',
            'drifted',
        ]) &&
        value.schema_version === 1 &&
        activeStatuses.includes(value.status as AdoptionActiveStatus) &&
        Array.isArray(value.steps) &&
        value.steps.length <= 4 &&
        Array.from(value.steps).every(isAdoptionStep) &&
        isFingerprint(value.target_fingerprint) &&
        isLifecycle(value.verification, ['not_started', 'verified', 'failed', 'drifted']);
    if (!valid) return null;
    const operation = value as unknown as AdoptionOperation;
    let previousStep = -1;
    for (const step of operation.steps) {
        const stepIndex = ADOPTION_STEP_IDS.indexOf(
            step.step_id as (typeof ADOPTION_STEP_IDS)[number],
        );
        if (stepIndex <= previousStep) return null;
        previousStep = stepIndex;
    }
    const visibilityStep = operation.steps.find((step) => step.step_id === 'exposure_visibility');
    const visibilityStatus = visibilityStep?.status;
    const rollbackStatus = operation.rollback.status;
    const verificationStatus = operation.verification.status;
    const allStepsPlanned = operation.steps.every((step) => step.status === 'planned');
    if (operation.status === 'previewed') {
        if (
            operation.apply_ready ||
            operation.confirmation_posture !== 'not_issued_preview_only' ||
            verificationStatus !== 'not_started' ||
            rollbackStatus !== 'not_available' ||
            !allStepsPlanned
        ) {
            return null;
        }
    } else if (operation.status === 'confirmation_issued') {
        const applyConfirmation =
            (visibilityStatus === 'planned' || visibilityStatus === 'failed') &&
            rollbackStatus === 'not_available';
        const rollbackConfirmation =
            visibilityStatus === 'verified' && rollbackStatus === 'available';
        if (
            !operation.apply_ready ||
            operation.confirmation_posture !== 'issued_once' ||
            (!applyConfirmation && !rollbackConfirmation)
        ) {
            return null;
        }
    } else if (operation.status === 'applying') {
        if (
            operation.apply_ready ||
            operation.confirmation_posture !== 'consumed' ||
            (visibilityStatus !== 'planned' && visibilityStatus !== 'failed') ||
            rollbackStatus !== 'not_available'
        ) {
            return null;
        }
    } else if (operation.status === 'rollback_pending') {
        if (
            operation.apply_ready ||
            operation.confirmation_posture !== 'consumed' ||
            visibilityStatus !== 'verified' ||
            rollbackStatus !== 'available'
        ) {
            return null;
        }
    } else if (operation.status === 'awaiting_next_step') {
        if (operation.apply_ready || operation.confirmation_posture !== 'consumed') {
            return null;
        }
        if (rollbackStatus === 'not_available') {
            if (visibilityStatus !== 'planned' && visibilityStatus !== 'failed') {
                return null;
            }
        } else if (rollbackStatus === 'available') {
            if (visibilityStatus !== 'verified') return null;
        } else if (rollbackStatus === 'rolled_back') {
            if (visibilityStatus !== 'verified' || verificationStatus !== 'verified') {
                return null;
            }
        } else {
            return null;
        }
    }
    return operation;
};

const validateAdoptionOperationV2 = (value: unknown): AdoptionOperationV2 | null => {
    if (
        !isRecord(value) ||
        !hasExactKeys(value, [
            'apply_ready',
            'before_fingerprint',
            'catalogue_page',
            'command_version',
            'confirmation_posture',
            'expected_setup_revision',
            'journal_revision',
            'operation_id',
            'operation_revision',
            'plan_fingerprint',
            'preset_id',
            'reason_codes',
            'rollback',
            'schema_version',
            'status',
            'steps',
            'target_fingerprint',
            'verification',
        ]) ||
        value.command_version !== 2 ||
        typeof value.apply_ready !== 'boolean' ||
        !isFingerprint(value.before_fingerprint) ||
        !['not_issued_preview_only', 'issued_once', 'consumed'].includes(
            String(value.confirmation_posture),
        ) ||
        !isNonNegativeInteger(value.expected_setup_revision) ||
        !isPositiveInteger(value.journal_revision) ||
        typeof value.operation_id !== 'string' ||
        !/^fl_adopt_[a-f0-9]{32}$/.test(value.operation_id) ||
        !isPositiveInteger(value.operation_revision) ||
        value.operation_revision > value.journal_revision ||
        !isFingerprint(value.plan_fingerprint) ||
        !ADOPTION_PRESET_IDS.includes(value.preset_id as (typeof ADOPTION_PRESET_IDS)[number]) ||
        !isReasonCodes(value.reason_codes) ||
        !isLifecycle(value.rollback, [
            'not_available',
            'available',
            'pending',
            'rolled_back',
            'drifted',
        ]) ||
        value.schema_version !== 1 ||
        ![
            'previewed',
            'confirmation_issued',
            'applying',
            'awaiting_next_step',
            'rollback_pending',
        ].includes(String(value.status)) ||
        !Array.isArray(value.steps) ||
        value.steps.length > 4 ||
        !Array.from(value.steps).every(isAdoptionStep) ||
        !isFingerprint(value.target_fingerprint) ||
        !isLifecycle(value.verification, ['not_started', 'verified', 'failed', 'drifted']) ||
        !isCataloguePageStage(value.catalogue_page)
    ) {
        return null;
    }
    const operation = value as unknown as AdoptionOperationV2;
    let previousStep = -1;
    for (const step of operation.steps) {
        const stepIndex = ADOPTION_STEP_IDS.indexOf(
            step.step_id as (typeof ADOPTION_STEP_IDS)[number],
        );
        if (stepIndex <= previousStep) return null;
        previousStep = stepIndex;
    }
    const visibilityStep = operation.steps.find((step) => step.step_id === 'exposure_visibility');
    const pageStep = operation.steps.find(
        (step) => step.step_id === 'catalogue_page_configuration',
    );
    const pageStatus = operation.catalogue_page.status;
    const pageRollback = operation.catalogue_page.rollback.status;
    const rootRollback = operation.rollback.status;
    if (!pageStep || visibilityStep?.status !== 'verified') return null;

    const expectedPageStepStatus = ['planned', 'create_pending', 'applying'].includes(pageStatus)
        ? 'planned'
        : pageStatus === 'failed'
          ? 'failed'
          : ['verified', 'rolled_back'].includes(pageStatus)
            ? 'verified'
            : null;
    if (expectedPageStepStatus === null || pageStep.status !== expectedPageStepStatus) {
        return null;
    }

    if (operation.status === 'confirmation_issued') {
        if (!operation.apply_ready || operation.confirmation_posture !== 'issued_once') {
            return null;
        }
        const pageApply =
            ['planned', 'failed'].includes(pageStatus) &&
            rootRollback === 'available' &&
            pageRollback === 'not_available';
        const pageRollbackConfirmation =
            pageStatus === 'verified' &&
            rootRollback === 'not_available' &&
            pageRollback === 'available';
        const visibilityRollbackConfirmation =
            rootRollback === 'available' &&
            ((['verified', 'rolled_back'].includes(pageStatus) && pageRollback === 'rolled_back') ||
                (pageStatus === 'planned' && pageRollback === 'not_available'));
        return pageApply || pageRollbackConfirmation || visibilityRollbackConfirmation
            ? operation
            : null;
    }

    if (operation.apply_ready || operation.confirmation_posture !== 'consumed') {
        return null;
    }
    if (operation.status === 'applying') {
        return ['planned', 'create_pending', 'applying', 'failed'].includes(pageStatus) &&
            rootRollback === 'available' &&
            pageRollback === 'not_available'
            ? operation
            : null;
    }
    if (operation.status === 'rollback_pending') {
        const pageRollbackPending =
            pageStatus === 'verified' &&
            rootRollback === 'not_available' &&
            pageRollback === 'pending';
        const visibilityRollbackPending =
            rootRollback === 'available' &&
            ((['verified', 'rolled_back'].includes(pageStatus) && pageRollback === 'rolled_back') ||
                (pageStatus === 'planned' && pageRollback === 'not_available'));
        return pageRollbackPending || visibilityRollbackPending ? operation : null;
    }
    if (operation.status !== 'awaiting_next_step') return null;

    const pagePrepared =
        pageStatus === 'planned' &&
        pageRollback === 'not_available' &&
        (rootRollback === 'available' ||
            (rootRollback === 'rolled_back' && operation.verification.status === 'verified'));
    const pageApplied =
        pageStatus === 'verified' &&
        rootRollback === 'not_available' &&
        pageRollback === 'available';
    const pageNoopOrVisibilityAvailable =
        pageStatus === 'verified' &&
        ['available', 'rolled_back'].includes(rootRollback) &&
        pageRollback === 'rolled_back' &&
        (rootRollback !== 'rolled_back' || operation.verification.status === 'verified');
    const pageRolledBack =
        pageStatus === 'rolled_back' &&
        ['available', 'rolled_back'].includes(rootRollback) &&
        pageRollback === 'rolled_back' &&
        (rootRollback !== 'rolled_back' || operation.verification.status === 'verified');
    return pagePrepared || pageApplied || pageNoopOrVisibilityAvailable || pageRolledBack
        ? operation
        : null;
};

const validateAdoptionOperationV3 = (value: unknown): AdoptionOperationV3 | null => {
    if (!isRecord(value) || !isRoleCapabilityStage(value.role_capability)) {
        return null;
    }
    const keys = Object.keys(value).sort();
    const baseKeys = [
        'apply_ready',
        'before_fingerprint',
        'command_version',
        'confirmation_posture',
        'issued_action',
        'expected_setup_revision',
        'journal_revision',
        'operation_id',
        'operation_revision',
        'plan_fingerprint',
        'preset_id',
        'reason_codes',
        'role_capability',
        'rollback',
        'schema_version',
        'status',
        'steps',
        'target_fingerprint',
        'verification',
    ];
    const expectedKeys = Object.prototype.hasOwnProperty.call(value, 'catalogue_page')
        ? [...baseKeys, 'catalogue_page'].sort()
        : baseKeys.sort();
    if (
        keys.length !== expectedKeys.length ||
        keys.some((key, index) => key !== expectedKeys[index]) ||
        value.command_version !== 3 ||
        typeof value.apply_ready !== 'boolean' ||
        !isFingerprint(value.before_fingerprint) ||
        !['not_issued_preview_only', 'issued_once', 'consumed'].includes(
            String(value.confirmation_posture),
        ) ||
        (value.issued_action !== null &&
            ![
                'apply_visibility',
                'rollback_visibility',
                'apply_catalogue_page',
                'rollback_catalogue_page',
                'apply_role_capabilities',
                'rollback_role_capabilities',
            ].includes(String(value.issued_action))) ||
        !isNonNegativeInteger(value.expected_setup_revision) ||
        !isPositiveInteger(value.journal_revision) ||
        typeof value.operation_id !== 'string' ||
        !/^fl_adopt_[a-f0-9]{32}$/.test(value.operation_id) ||
        !isPositiveInteger(value.operation_revision) ||
        value.operation_revision > value.journal_revision ||
        !isFingerprint(value.plan_fingerprint) ||
        !ADOPTION_PRESET_IDS.includes(value.preset_id as (typeof ADOPTION_PRESET_IDS)[number]) ||
        value.preset_id === 'iarf_organization' ||
        !isReasonCodes(value.reason_codes) ||
        value.schema_version !== 1 ||
        !['confirmation_issued', 'applying', 'awaiting_next_step', 'rollback_pending'].includes(
            String(value.status),
        ) ||
        !Array.isArray(value.steps) ||
        value.steps.length > 4 ||
        !Array.from(value.steps).every(isAdoptionStep) ||
        !isFingerprint(value.target_fingerprint) ||
        !isLifecycle(value.rollback, [
            'not_available',
            'available',
            'pending',
            'rolled_back',
            'drifted',
        ]) ||
        !isLifecycle(value.verification, ['not_started', 'verified', 'failed', 'drifted']) ||
        (Object.prototype.hasOwnProperty.call(value, 'catalogue_page') &&
            !isCataloguePageStage(value.catalogue_page))
    ) {
        return null;
    }
    const operation = value as unknown as AdoptionOperationV3;
    if (!isRoleCapabilityStageForPreset(operation.role_capability, operation.preset_id)) {
        return null;
    }
    let previousStep = -1;
    for (const step of operation.steps) {
        const stepIndex = ADOPTION_STEP_IDS.indexOf(
            step.step_id as (typeof ADOPTION_STEP_IDS)[number],
        );
        if (stepIndex <= previousStep) return null;
        previousStep = stepIndex;
    }
    const visibilityStep = operation.steps.find((step) => step.step_id === 'exposure_visibility');
    const roleStep = operation.steps.find((step) => step.step_id === 'role_capability_adoption');
    if (!roleStep || visibilityStep?.status !== 'verified') return null;
    const roleStatus = operation.role_capability.status;
    const roleStepStatus = roleStep.status;
    const roleVerification = operation.role_capability.verification.status;
    const roleRollback = operation.role_capability.rollback.status;
    const roleAssignments = operation.role_capability.assignments;
    const allAssignments = (statuses: readonly string[]) =>
        roleAssignments.every((assignment) => statuses.includes(assignment.status));
    const allProgress = (predicate: (progress: RoleCapabilityProgress, max: number) => boolean) =>
        roleAssignments.every((assignment) =>
            predicate(assignment.progress, assignment.additions.length),
        );
    const roleStepMatches =
        (roleStatus === 'planned' && roleStepStatus === 'planned') ||
        (roleStatus === 'applying' && ['planned', 'failed'].includes(roleStepStatus)) ||
        (roleStatus === 'verified' && roleStepStatus === 'verified') ||
        (roleStatus === 'rollback_pending' && ['verified', 'failed'].includes(roleStepStatus)) ||
        (roleStatus === 'rolled_back' && roleStepStatus === 'verified') ||
        (roleStatus === 'drifted' && roleStepStatus === 'failed');
    if (!roleStepMatches) return null;
    if (
        roleStatus === 'planned' &&
        (roleVerification !== 'not_started' ||
            roleRollback !== 'not_available' ||
            !['awaiting_next_step', 'confirmation_issued'].includes(operation.status) ||
            !allAssignments(['planned']) ||
            !allProgress(
                (progress) =>
                    progress.completed === 0 &&
                    progress.changed === 0 &&
                    progress.restored === 0 &&
                    !progress.in_flight,
            ))
    ) {
        return null;
    }
    if (
        roleStatus === 'verified' &&
        (roleVerification !== 'verified' ||
            roleRollback !== 'available' ||
            !['awaiting_next_step', 'confirmation_issued'].includes(operation.status) ||
            !allAssignments(['verified']) ||
            !allProgress(
                (progress, max) =>
                    progress.completed === max &&
                    progress.changed === max &&
                    progress.restored === 0 &&
                    !progress.in_flight,
            ))
    ) {
        return null;
    }
    if (
        roleStatus === 'rolled_back' &&
        (roleVerification !== 'verified' ||
            roleRollback !== 'rolled_back' ||
            !['awaiting_next_step', 'confirmation_issued', 'rollback_pending'].includes(
                operation.status,
            ) ||
            !allAssignments(['rolled_back']) ||
            !allProgress(
                (progress) =>
                    progress.completed === progress.changed &&
                    progress.restored === progress.changed &&
                    !progress.in_flight,
            ))
    ) {
        return null;
    }
    if (
        roleStatus === 'applying' &&
        (operation.status !== 'applying' ||
            roleRollback !== 'not_available' ||
            roleVerification === 'verified' ||
            !allAssignments(['planned', 'applying', 'verified']) ||
            !allProgress((progress, max) => (progress.in_flight ? progress.completed < max : true)))
    ) {
        return null;
    }
    if (
        roleStatus === 'rollback_pending' &&
        (operation.status !== 'rollback_pending' ||
            roleRollback !== 'pending' ||
            !allAssignments(['verified', 'rollback_pending', 'rolled_back']) ||
            !allProgress((progress, max) => (progress.in_flight ? progress.restored < max : true)))
    ) {
        return null;
    }
    if (
        roleStatus === 'drifted' &&
        ((operation.status !== 'applying' && operation.status !== 'rollback_pending') ||
            roleStepStatus !== 'failed' ||
            roleVerification !== 'drifted' ||
            (operation.status === 'applying' && roleRollback !== 'not_available') ||
            (operation.status === 'rollback_pending' && roleRollback !== 'pending'))
    ) {
        return null;
    }
    const page = operation.catalogue_page;
    const pageStep = operation.steps.find(
        (step) => step.step_id === 'catalogue_page_configuration',
    );
    if (page) {
        if (!pageStep) return null;
        const expectedPageStepStatus = ['planned', 'create_pending', 'applying'].includes(
            page.status,
        )
            ? 'planned'
            : page.status === 'failed'
              ? 'failed'
              : ['verified', 'rolled_back'].includes(page.status)
                ? 'verified'
                : null;
        if (expectedPageStepStatus === null || pageStep.status !== expectedPageStepStatus) {
            return null;
        }
    }
    if (operation.status === 'confirmation_issued') {
        if (
            !operation.apply_ready ||
            operation.confirmation_posture !== 'issued_once' ||
            operation.issued_action === null
        ) {
            return null;
        }
        const pageStable = !page || ['planned', 'verified', 'rolled_back'].includes(page.status);
        const applyRole =
            operation.issued_action === 'apply_role_capabilities' &&
            roleStatus === 'planned' &&
            pageStable &&
            roleRollback === 'not_available';
        const rollbackRole =
            operation.issued_action === 'rollback_role_capabilities' &&
            ['planned', 'verified'].includes(roleStatus) &&
            (!page ||
                page.status === 'planned' ||
                page.status === 'rolled_back' ||
                page.rollback.status === 'rolled_back') &&
            (roleStatus === 'planned'
                ? roleRollback === 'not_available'
                : roleRollback === 'available');
        const applyPage =
            operation.issued_action === 'apply_catalogue_page' &&
            page !== undefined &&
            ['planned', 'failed'].includes(page.status) &&
            operation.rollback.status === 'available' &&
            page.rollback.status === 'not_available' &&
            ['verified', 'rolled_back'].includes(roleStatus);
        const rollbackPage =
            operation.issued_action === 'rollback_catalogue_page' &&
            page !== undefined &&
            page.status === 'verified' &&
            operation.rollback.status === 'not_available' &&
            page.rollback.status === 'available';
        const rollbackVisibility =
            operation.issued_action === 'rollback_visibility' &&
            roleStatus === 'rolled_back' &&
            operation.rollback.status === 'available' &&
            (!page ||
                (['verified', 'rolled_back'].includes(page.status) &&
                    page.rollback.status === 'rolled_back') ||
                (page.status === 'planned' && page.rollback.status === 'not_available'));
        return applyRole || rollbackRole || applyPage || rollbackPage || rollbackVisibility
            ? operation
            : null;
    }
    if (
        operation.apply_ready ||
        operation.confirmation_posture !== 'consumed' ||
        operation.issued_action !== null
    ) {
        return null;
    }
    if (operation.status === 'applying') {
        const pageApplying =
            page &&
            ['planned', 'create_pending', 'applying', 'failed'].includes(page.status) &&
            operation.rollback.status === 'available' &&
            page.rollback.status === 'not_available' &&
            ['verified', 'rolled_back'].includes(roleStatus);
        const roleApplying = ['applying', 'drifted'].includes(roleStatus);
        return roleApplying || pageApplying ? operation : null;
    }
    if (operation.status === 'rollback_pending') {
        const pageRollbackPending =
            page &&
            page.status === 'verified' &&
            operation.rollback.status === 'not_available' &&
            page.rollback.status === 'pending';
        const visibilityRollbackPending =
            roleStatus === 'rolled_back' &&
            operation.rollback.status === 'available' &&
            (!page ||
                (['verified', 'rolled_back'].includes(page.status) &&
                    page.rollback.status === 'rolled_back') ||
                (page.status === 'planned' && page.rollback.status === 'not_available'));
        const roleRollbackPending =
            ['rollback_pending', 'drifted'].includes(roleStatus) &&
            (!page ||
                page.status === 'planned' ||
                page.status === 'rolled_back' ||
                page.rollback.status === 'rolled_back');
        return roleRollbackPending || pageRollbackPending || visibilityRollbackPending
            ? operation
            : null;
    }
    if (operation.status !== 'awaiting_next_step') return null;
    if (!['planned', 'verified', 'rolled_back'].includes(roleStatus)) {
        return null;
    }
    const visibilityRolledBack =
        operation.rollback.status === 'rolled_back' &&
        operation.verification.status === 'verified' &&
        roleStatus === 'rolled_back' &&
        (!page ||
            (['verified', 'rolled_back'].includes(page.status) &&
                page.rollback.status === 'rolled_back' &&
                page.verification.status === 'verified') ||
            (page.status === 'planned' &&
                page.rollback.status === 'not_available' &&
                page.verification.status === 'not_started'));
    if (visibilityRolledBack) return operation;
    if (!page) {
        return operation.rollback.status === 'available' ? operation : null;
    }
    const pagePrepared =
        page.status === 'planned' &&
        operation.rollback.status === 'available' &&
        page.rollback.status === 'not_available';
    const pageApplied =
        page.status === 'verified' &&
        operation.rollback.status === 'not_available' &&
        page.rollback.status === 'available';
    const pageNoop =
        page.status === 'verified' &&
        operation.rollback.status === 'available' &&
        page.rollback.status === 'rolled_back';
    const pageRolledBack =
        page.status === 'rolled_back' &&
        operation.rollback.status === 'available' &&
        page.rollback.status === 'rolled_back';
    return pagePrepared || pageApplied || pageNoop || pageRolledBack ? operation : null;
};

export const validateAdoptionOperation = (value: unknown): AdoptionOperationAny | null =>
    isRecord(value) && value.command_version === 3
        ? validateAdoptionOperationV3(value)
        : isRecord(value) && value.command_version === 2
          ? validateAdoptionOperationV2(value)
          : validateAdoptionOperationV1(value);

const isConfirmationToken = (value: unknown): value is string =>
    typeof value === 'string' && /^[a-f0-9]{64}$/.test(value);

export const validateAdoptionFinalizeCommand = (value: unknown): AdoptionFinalizeCommand | null => {
    if (
        !isRecord(value) ||
        !hasExactKeys(value, [
            'command',
            'command_version',
            'expected_journal_revision',
            'expected_operation_revision',
            'operation_id',
            'plan_fingerprint',
        ]) ||
        value.command !== 'installation_adoption.finalize' ||
        value.command_version !== 1 ||
        !isPositiveInteger(value.expected_journal_revision) ||
        !isPositiveInteger(value.expected_operation_revision) ||
        typeof value.operation_id !== 'string' ||
        !/^fl_adopt_[a-f0-9]{32}$/.test(value.operation_id) ||
        !isFingerprint(value.plan_fingerprint)
    ) {
        return null;
    }
    return value as unknown as AdoptionFinalizeCommand;
};

export const validateAdoptionAbandonCommand = (value: unknown): AbandonAdoptionCommand | null => {
    if (
        !isRecord(value) ||
        !hasExactKeys(value, [
            'command',
            'command_version',
            'expected_journal_revision',
            'expected_operation_revision',
            'operation_id',
            'plan_fingerprint',
        ]) ||
        value.command !== 'installation_adoption.abandon' ||
        value.command_version !== 1 ||
        !isPositiveInteger(value.expected_journal_revision) ||
        !isPositiveInteger(value.expected_operation_revision) ||
        typeof value.operation_id !== 'string' ||
        !/^fl_adopt_[a-f0-9]{32}$/.test(value.operation_id) ||
        !isFingerprint(value.plan_fingerprint)
    ) {
        return null;
    }
    return value as unknown as AbandonAdoptionCommand;
};

export const validateAdoptionConfirmation = (value: unknown): AdoptionConfirmationAny | null => {
    if (!isRecord(value) || !isConfirmationToken(value.confirmation_token)) {
        return null;
    }
    const operation = { ...value } as Record<string, unknown>;
    delete operation.confirmation_token;
    const validated = validateAdoptionOperation(operation);
    if (!validated || validated.status !== 'confirmation_issued') return null;
    return value as unknown as AdoptionConfirmationAny;
};

const isAdoptionSummary = (value: unknown): value is AdoptionSummary =>
    isRecord(value) &&
    hasExactKeys(value, [
        'before_fingerprint',
        'operation_id',
        'operation_revision',
        'plan_fingerprint',
        'preset_id',
        'reason_codes',
        'status',
        'target_fingerprint',
    ]) &&
    isFingerprint(value.before_fingerprint) &&
    typeof value.operation_id === 'string' &&
    /^fl_adopt_[a-f0-9]{32}$/.test(value.operation_id) &&
    isPositiveInteger(value.operation_revision) &&
    isFingerprint(value.plan_fingerprint) &&
    ADOPTION_PRESET_IDS.includes(value.preset_id as (typeof ADOPTION_PRESET_IDS)[number]) &&
    isReasonCodes(value.reason_codes) &&
    ['verified', 'failed', 'drifted', 'rolled_back', 'abandoned'].includes(String(value.status)) &&
    isFingerprint(value.target_fingerprint);

export const validateAdoptionArchiveResult = (value: unknown): AdoptionArchiveResult | null => {
    if (
        !isRecord(value) ||
        !hasExactKeys(value, [
            'active_operation',
            'before_fingerprint',
            'command_version',
            'journal_revision',
            'operation_id',
            'operation_revision',
            'plan_fingerprint',
            'preset_id',
            'reason_codes',
            'schema_version',
            'status',
            'target_fingerprint',
        ]) ||
        value.active_operation !== null ||
        value.command_version !== 1 ||
        !isPositiveInteger(value.journal_revision) ||
        value.schema_version !== 1 ||
        value.status !== 'drifted' ||
        !isAdoptionSummary({
            before_fingerprint: value.before_fingerprint,
            operation_id: value.operation_id,
            operation_revision: value.operation_revision,
            plan_fingerprint: value.plan_fingerprint,
            preset_id: value.preset_id,
            reason_codes: value.reason_codes,
            status: value.status,
            target_fingerprint: value.target_fingerprint,
        }) ||
        !Array.isArray(value.reason_codes) ||
        value.reason_codes.length !== 1 ||
        ![
            'state_drifted',
            'option_precondition_conflict',
            'rollback_drifted',
            'catalogue_page_precondition_conflict',
            'catalogue_page_write_unverified',
            'catalogue_page_drifted',
            'catalogue_page_rollback_drifted',
            'catalogue_page_unresolved',
            'role_capability_drifted',
        ].includes(String(value.reason_codes[0]))
    ) {
        return null;
    }
    return value as unknown as AdoptionArchiveResult;
};

export const validateAdoptionFinalizeResult = (value: unknown): AdoptionFinalizeResult | null => {
    if (!isRecord(value)) return null;
    const summary = {
        before_fingerprint: value.before_fingerprint,
        operation_id: value.operation_id,
        operation_revision: value.operation_revision,
        plan_fingerprint: value.plan_fingerprint,
        preset_id: value.preset_id,
        reason_codes: value.reason_codes,
        status: value.status,
        target_fingerprint: value.target_fingerprint,
    };
    if (
        !hasExactKeys(value, [
            'active_operation',
            'before_fingerprint',
            'command_version',
            'journal_revision',
            'operation_id',
            'operation_revision',
            'plan_fingerprint',
            'preset_id',
            'reason_codes',
            'schema_version',
            'status',
            'target_fingerprint',
        ]) ||
        value.active_operation !== null ||
        value.command_version !== 1 ||
        !isPositiveInteger(value.journal_revision) ||
        value.schema_version !== 1 ||
        !isAdoptionSummary(summary) ||
        summary.operation_revision > value.journal_revision
    ) {
        return null;
    }
    return value as unknown as AdoptionFinalizeResult;
};

export const validateAdoptionAbandonResult = (value: unknown): AdoptionAbandonResult | null => {
    if (!isRecord(value)) return null;
    const summary = {
        before_fingerprint: value.before_fingerprint,
        operation_id: value.operation_id,
        operation_revision: value.operation_revision,
        plan_fingerprint: value.plan_fingerprint,
        preset_id: value.preset_id,
        reason_codes: value.reason_codes,
        status: value.status,
        target_fingerprint: value.target_fingerprint,
    };
    if (
        !hasExactKeys(value, [
            'active_operation',
            'before_fingerprint',
            'command_version',
            'journal_revision',
            'operation_id',
            'operation_revision',
            'plan_fingerprint',
            'preset_id',
            'reason_codes',
            'schema_version',
            'status',
            'target_fingerprint',
        ]) ||
        value.active_operation !== null ||
        value.command_version !== 1 ||
        !isPositiveInteger(value.journal_revision) ||
        value.schema_version !== 1 ||
        value.status !== 'abandoned' ||
        !isAdoptionSummary(summary) ||
        summary.operation_revision > value.journal_revision
    ) {
        return null;
    }
    return value as unknown as AdoptionAbandonResult;
};

export const validateAdoptionStatus = (value: unknown): AdoptionStatus | null => {
    if (
        !isRecord(value) ||
        !hasExactKeys(value, [
            'active_operation',
            'command_version',
            'journal_revision',
            'schema_version',
            'terminal_summaries',
        ]) ||
        (value.command_version !== 1 &&
            value.command_version !== 2 &&
            value.command_version !== 3) ||
        !isNonNegativeInteger(value.journal_revision) ||
        value.schema_version !== 1 ||
        (value.active_operation !== null && !validateAdoptionOperation(value.active_operation)) ||
        !Array.isArray(value.terminal_summaries) ||
        value.terminal_summaries.length > 20 ||
        !value.terminal_summaries.every(isAdoptionSummary)
    ) {
        return null;
    }
    const active = value.active_operation as AdoptionOperationAny | null;
    if (active !== null && active.journal_revision !== value.journal_revision) {
        return null;
    }
    if (
        (active === null && value.command_version !== 1) ||
        (active !== null && active.command_version !== value.command_version)
    ) {
        return null;
    }
    let previousRevision = 0;
    for (const summary of value.terminal_summaries) {
        if (
            summary.operation_revision <= previousRevision ||
            summary.operation_revision > value.journal_revision
        ) {
            return null;
        }
        previousRevision = summary.operation_revision;
    }
    if (active !== null && active.operation_revision <= previousRevision) {
        return null;
    }
    return value as unknown as AdoptionStatus;
};

type AdoptionFinalizationOutcome = 'verified' | 'rolled_back';

const adoptionStepHasStatus = (
    operation: AdoptionOperationAny,
    stepId: AdoptionStep['step_id'],
    status: AdoptionStep['status'],
): boolean => operation.steps.some((step) => step.step_id === stepId && step.status === status);

const adoptionHasStep = (
    operation: AdoptionOperationAny,
    stepId: AdoptionStep['step_id'],
): boolean => operation.steps.some((step) => step.step_id === stepId);

const adoptionPageIsNoEffect = (stage: CataloguePageStage): boolean =>
    stage.status === 'planned' &&
    stage.rollback.status === 'not_available' &&
    stage.verification.status === 'not_started';

const adoptionPageIsCompensated = (stage: CataloguePageStage): boolean =>
    adoptionPageIsNoEffect(stage) ||
    (stage.verification.status === 'verified' &&
        stage.rollback.status === 'rolled_back' &&
        (stage.status === 'rolled_back' || stage.status === 'verified'));

const adoptionRoleIsVerified = (stage: RoleCapabilityStage): boolean =>
    stage.status === 'verified' &&
    stage.rollback.status === 'available' &&
    stage.verification.status === 'verified' &&
    stage.summary.assignments === stage.assignments.length &&
    stage.summary.additions ===
        stage.assignments.reduce(
            (additions, assignment) => additions + assignment.summary.additions,
            0,
        ) &&
    stage.assignments.every(
        (assignment) =>
            assignment.status === 'verified' &&
            assignment.verification.status === 'verified' &&
            assignment.progress.completed === assignment.summary.additions &&
            assignment.progress.changed === assignment.summary.additions &&
            assignment.progress.restored === 0 &&
            assignment.progress.pending === 0 &&
            !assignment.progress.in_flight,
    );

const adoptionRoleIsCompensated = (stage: RoleCapabilityStage): boolean =>
    stage.status === 'rolled_back' &&
    stage.rollback.status === 'rolled_back' &&
    stage.verification.status === 'verified' &&
    stage.summary.assignments === stage.assignments.length &&
    stage.summary.additions ===
        stage.assignments.reduce(
            (additions, assignment) => additions + assignment.summary.additions,
            0,
        ) &&
    stage.assignments.every(
        (assignment) =>
            assignment.status === 'rolled_back' &&
            assignment.verification.status === 'verified' &&
            assignment.progress.completed === assignment.progress.changed &&
            assignment.progress.restored === assignment.progress.changed &&
            assignment.progress.completed + assignment.progress.pending ===
                assignment.summary.additions &&
            !assignment.progress.in_flight,
    );

/**
 * Return the only terminal outcomes the assistant may offer locally.  This
 * intentionally recognizes only the redacted, stable state shape; the server
 * remains authoritative for setup facts and external postconditions.
 */
export const adoptionFinalizationOutcome = (
    operation: AdoptionOperationAny,
): AdoptionFinalizationOutcome | null => {
    if (operation.command_version === 1) {
        if (
            operation.status === 'previewed' &&
            operation.preset_id === 'iarf_organization' &&
            operation.steps.length === 0 &&
            operation.reason_codes.length === 2 &&
            operation.reason_codes[0] === 'iarf_preserve_current' &&
            operation.reason_codes[1] === 'no_changes_required' &&
            !operation.apply_ready &&
            operation.confirmation_posture === 'not_issued_preview_only' &&
            operation.rollback.status === 'not_available' &&
            operation.verification.status === 'not_started'
        ) {
            return 'verified';
        }
        if (
            operation.status === 'awaiting_next_step' &&
            adoptionStepHasStatus(operation, 'exposure_visibility', 'verified') &&
            operation.verification.status === 'verified' &&
            operation.rollback.status === 'rolled_back'
        ) {
            return 'rolled_back';
        }
        return null;
    }

    if (
        operation.status !== 'awaiting_next_step' ||
        !adoptionStepHasStatus(operation, 'exposure_visibility', 'verified') ||
        operation.verification.status !== 'verified'
    ) {
        return null;
    }

    if (operation.command_version === 2) {
        return operation.rollback.status === 'rolled_back' &&
            operation.catalogue_page !== undefined &&
            adoptionPageIsCompensated(operation.catalogue_page)
            ? 'rolled_back'
            : null;
    }

    const role = operation.role_capability;
    const page = operation.catalogue_page;
    const hasPageStep = adoptionHasStep(operation, 'catalogue_page_configuration');
    const roleStepVerified = adoptionStepHasStatus(
        operation,
        'role_capability_adoption',
        'verified',
    );

    if (roleStepVerified && adoptionRoleIsVerified(role)) {
        if (!page) {
            return operation.rollback.status === 'available' && !hasPageStep ? 'verified' : null;
        }
        if (adoptionPageIsNoEffect(page)) {
            return operation.rollback.status === 'available' ? 'verified' : null;
        }
        if (page.status !== 'verified' || page.verification.status !== 'verified') {
            return null;
        }
        if (page.rollback.status === 'rolled_back' && operation.rollback.status === 'available') {
            return 'verified';
        }
        if (page.rollback.status === 'available' && operation.rollback.status === 'not_available') {
            return 'verified';
        }
    }

    if (
        roleStepVerified &&
        operation.rollback.status === 'rolled_back' &&
        adoptionRoleIsCompensated(role)
    ) {
        if (
            !page &&
            (!hasPageStep ||
                adoptionStepHasStatus(operation, 'catalogue_page_configuration', 'planned'))
        ) {
            return 'rolled_back';
        }
        if (page && adoptionPageIsCompensated(page)) {
            return 'rolled_back';
        }
    }
    return null;
};

export const validateExposurePreview = (value: unknown): ExposurePreview | null => {
    if (!isRecord(value) || !isRecord(value.exposure_target)) return null;
    const target = value.exposure_target;
    if (
        value.schema_version !== 1 ||
        value.preset_contract_schema_version !== 1 ||
        value.preview_only !== true ||
        typeof value.preview_ready !== 'boolean' ||
        value.apply_ready !== false ||
        (value.preset_id !== null && !isFiniteCode(value.preset_id)) ||
        !isFiniteCode(target.kind) ||
        (target.catalogue_visibility !== null && !isVisibility(target.catalogue_visibility)) ||
        (target.access_visibility !== null && !isVisibility(target.access_visibility)) ||
        !Array.isArray(value.cards) ||
        value.cards.length > 20 ||
        !value.cards.every(
            (card) =>
                isRecord(card) &&
                isFiniteCode(card.dimension) &&
                typeof card.intent === 'string' &&
                typeof card.legacy_setting_effect === 'string' &&
                typeof card.effective_status === 'string' &&
                Array.isArray(card.requires) &&
                card.requires.length <= 20 &&
                card.requires.every(isFiniteCode) &&
                isFiniteCode(card.deferred_reason),
        ) ||
        !isRecord(value.posture) ||
        value.posture.applied !== false ||
        value.posture.persisted !== false ||
        value.posture.policy_decision !== false ||
        value.posture.legacy_policy_authoritative !== true ||
        !isOrderedUniqueAllowlist(value.reason_codes, EXPOSURE_REASON_CODES)
    ) {
        return null;
    }
    return value as unknown as ExposurePreview;
};

export const draftFromState = (state: SetupState): SetupDraft => ({
    identityKind: state.installation.identity.kind,
    identityName: state.installation.identity.name,
    identitySlug: state.installation.identity.slug,
    compatibilityProfile:
        state.installation.setup_status !== 'configured' ||
        state.installation.compatibility_profile === 'legacy'
            ? null
            : state.installation.compatibility_profile,
});

export const publicPresentationDraftFromState = (
    state: PublicPresentationState,
): PublicPresentationDraft => ({
    catalogueName: state.presentation?.catalogue_name ?? '',
    catalogueSummary: state.presentation?.catalogue_summary ?? '',
});

export const publicPresentationCommandFromDraft = (
    state: PublicPresentationState,
    draft: PublicPresentationDraft,
): PublicPresentationCommand => ({
    command: 'public_presentation.replace',
    command_version: 1,
    expected_revision: state.revision,
    presentation: {
        catalogue_name: trimPhpWhitespace(draft.catalogueName),
        catalogue_summary: trimPhpWhitespace(draft.catalogueSummary),
    },
});

export const validatePublicPresentationDraft = (
    draft: PublicPresentationDraft,
): Partial<Record<keyof PublicPresentationDraft, string>> => {
    const errors: Partial<Record<keyof PublicPresentationDraft, string>> = {};
    const name = trimPhpWhitespace(draft.catalogueName);
    const summary = trimPhpWhitespace(draft.catalogueSummary);
    if (!isPublicPresentationText(name, 190)) {
        errors.catalogueName = __(
            'Enter a single-line plain-text public catalogue name without links (maximum 190 bytes).',
            'free-library',
        );
    }
    if (!isPublicPresentationText(summary, 500)) {
        errors.catalogueSummary = __(
            'Enter a single-line plain-text public catalogue summary without links (maximum 500 bytes).',
            'free-library',
        );
    }
    return errors;
};

export const commandFromDraft = (state: SetupState, draft: SetupDraft): SetupCommand => ({
    command: 'installation_context.replace',
    command_version: state.command_version,
    expected_revision: state.revision,
    installation: {
        setup_status: 'configured',
        compatibility_profile: draft.compatibilityProfile as Exclude<
            CompatibilityProfile,
            'legacy'
        >,
        identity: {
            kind: draft.identityKind as IdentityKind,
            name: draft.identityName.trim(),
            slug: draft.identitySlug.trim(),
        },
    },
});

export const validateDraft = (draft: SetupDraft): Partial<Record<keyof SetupDraft, string>> => {
    const errors: Partial<Record<keyof SetupDraft, string>> = {};
    if (!draft.identityKind)
        errors.identityKind = __(
            'Choose whether this installation represents a person or an organization.',
            'free-library',
        );
    if (!draft.identityName.trim())
        errors.identityName = __('Enter a name for this installation.', 'free-library');
    if (!draft.compatibilityProfile)
        errors.compatibilityProfile = __('Choose a compatibility profile.', 'free-library');
    return errors;
};

const runPage = (value: unknown): SetupRun['page'] =>
    isRecord(value) &&
    typeof value.id === 'number' &&
    Number.isSafeInteger(value.id) &&
    value.id > 0 &&
    typeof value.title === 'string'
        ? { id: value.id, title: value.title }
        : null;

/** What the screen needs of the setup in one go. The rest of the answer is for commands and agents. */
export const validateSetupRun = (value: unknown): SetupRun | null => {
    if (!isRecord(value)) return null;
    const status = (['open', 'begun', 'finished', 'unavailable', 'stuck'] as const).find(
        (each) => each === value.status,
    );
    if (!status) return null;
    return {
        status,
        type: typeof value.type === 'string' ? value.type : null,
        name: typeof value.name === 'string' ? value.name : null,
        page: runPage(value.page),
        defaultPage: isRecord(value.choices) ? runPage(value.choices.page) : null,
    };
};
