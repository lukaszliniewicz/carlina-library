/**
 * Carries the answers out through the server's own stages. Each stage is confirmed by itself with a token of the
 * server, as on the advanced screen, and asked for in the order the server allows.
 */
import {
    abandonEligible,
    exposureStep,
    operationStatusFromConfirmation,
} from '../adoptionEligibility';
import {
    adoptionFinalizationOutcome,
    commandFromDraft,
    publicPresentationCommandFromDraft,
    type AdoptionConfirmationCommand,
    type AdoptionOperationAny,
    type PresetSchema,
    type PublicPresentationState,
    type SetupApiClient,
    type SetupRun,
    type SetupState,
} from '../types';
import {
    audienceOf,
    EXPOSURE,
    fixedAudience,
    presetOf,
    type Answers,
    type SettledAnswers,
} from './answers';

export interface Snapshot {
    state: SetupState;
    presentation: PublicPresentationState;
    operation: AdoptionOperationAny | null;
    run: SetupRun;
}

export type Change = 'details' | 'audience' | 'roles' | 'page';
/** What the wizard may be doing on the server. */
export type Work = Change | 'undo' | 'finish' | 'run';
export const CHANGES: readonly Change[] = ['details', 'audience', 'roles', 'page'];

export interface Progress {
    done: Record<Change, boolean>;
    /** Something on the site was changed that an undo takes back. */
    applied: boolean;
    /** An undo began and did not end: it can only go on. */
    undoing: boolean;
    /** The server holds a state that this screen has no answer to. */
    stuck: boolean;
}

export async function readSnapshot(client: SetupApiClient): Promise<Snapshot> {
    const [state, presentation, adoption, run] = await Promise.all([
        client.getState(),
        client.getPresentation(),
        client.getAdoptionStatus(),
        client.getRun(),
    ]);
    return { state, presentation, operation: adoption.active_operation, run };
}

/** Whether two questions are enough: a library for one person that is not set up yet. */
export const isQuick = ({ run }: Snapshot, answers: Answers): boolean =>
    answers.kind === 'personal_vault' &&
    !answers.detailed &&
    // Begun without a type: it broke off before its first stage, and any type can go on with it.
    (run.status === 'open' ||
        (run.status === 'begun' && (run.type ?? answers.kind) === 'personal_vault'));

const pageStage = (operation: AdoptionOperationAny) =>
    operation.command_version === 1 ? undefined : operation.catalogue_page;
const roleStage = (operation: AdoptionOperationAny) =>
    operation.command_version === 3 ? operation.role_capability : undefined;

const detailsSaved = (
    { state, presentation }: Snapshot,
    answers: Answers,
    presets: PresetSchema,
): boolean => {
    const { installation } = state;
    const preset = presetOf(presets, answers.kind);
    return (
        preset !== null &&
        installation.setup_status === 'configured' &&
        installation.compatibility_profile === preset.compatibility_profile &&
        installation.identity.kind === preset.identity_kind &&
        presentation.presentation?.catalogue_name === answers.name.trim() &&
        presentation.presentation.catalogue_summary === answers.summary.trim()
    );
};

type Action = AdoptionConfirmationCommand['action'];
const isApply = (action: Action | null): action is Action => action?.startsWith('apply_') === true;

export function progressOf(snapshot: Snapshot, answers: Answers, presets: PresetSchema): Progress {
    const { operation } = snapshot;
    const page = operation ? pageStage(operation) : undefined;
    const roles = operation ? roleStage(operation) : undefined;
    // A page that was the catalogue already is verified, with nothing to take back.
    const pageUndone = page?.status !== 'verified' && page?.rollback.status === 'rolled_back';
    const visible =
        operation !== null &&
        exposureStep(operation)?.status === 'verified' &&
        operation.rollback.status !== 'rolled_back';
    const undoing =
        pageUndone ||
        [page?.status, roles?.status, operation?.rollback.status].includes('rolled_back') ||
        // Confirmed and not carried out, which the server holds on to. Without roles there is nothing else to confirm.
        (visible && operation.status === 'confirmation_issued' && interrupted(operation) === null);
    return {
        done: {
            details: visible || detailsSaved(snapshot, answers, presets),
            audience: visible,
            roles: roles?.status === 'verified',
            page:
                page?.status === 'verified' &&
                ['available', 'rolled_back'].includes(page.rollback.status),
        },
        applied: visible,
        undoing,
        stuck: operation
            ? // Only the advanced screen sets up a page without roles.
              operation.command_version === 2 ||
              // An operation of another kind of library was begun on the advanced screen.
              (!abandonEligible(operation) && operation.preset_id !== answers.kind) ||
              !['previewed', 'confirmation_issued', 'awaiting_next_step'].includes(
                  operation.status,
              ) ||
              [page?.status, roles?.status, exposureStep(operation)?.status].some(
                  (status) => status === 'failed' || status === 'drifted',
              )
            : snapshot.run.status === 'stuck',
    };
}

const bindings = (operation: AdoptionOperationAny) => ({
    expected_journal_revision: operation.journal_revision,
    expected_operation_revision: operation.operation_revision,
    operation_id: operation.operation_id,
    plan_fingerprint: operation.plan_fingerprint,
});

/** Take a confirmation for one action and use it at once. */
async function confirmed(
    client: SetupApiClient,
    operation: AdoptionOperationAny,
    action: Action,
): Promise<AdoptionOperationAny> {
    const confirmation = await client.confirmAdoption({
        ...bindings(operation),
        action,
        command: 'installation_adoption.confirm',
        command_version: 1,
    });
    const command = {
        ...bindings(operationStatusFromConfirmation(confirmation)),
        confirmation_token: confirmation.confirmation_token,
    };
    switch (action) {
        case 'apply_visibility':
            return client.applyAdoptionVisibility({
                ...command,
                command: 'installation_adoption.apply_visibility',
                command_version: 1,
            });
        case 'rollback_visibility':
            return client.rollbackAdoptionVisibility({
                ...command,
                command: 'installation_adoption.rollback_visibility',
                command_version: 1,
            });
        case 'apply_role_capabilities':
            return client.applyAdoptionRoleCapabilities({
                ...command,
                command: 'installation_adoption.apply_role_capabilities',
                command_version: 3,
            });
        case 'rollback_role_capabilities':
            return client.rollbackAdoptionRoleCapabilities({
                ...command,
                command: 'installation_adoption.rollback_role_capabilities',
                command_version: 3,
            });
        case 'apply_catalogue_page':
            return client.applyAdoptionCataloguePage({
                ...command,
                command: 'installation_adoption.apply_catalogue_page',
                command_version: 2,
            });
        case 'rollback_catalogue_page':
            return client.rollbackAdoptionCataloguePage({
                ...command,
                command: 'installation_adoption.rollback_catalogue_page',
                command_version: 2,
            });
    }
}

const unexpected = (): Error =>
    Object.assign(new Error('The setup is in another state.'), {
        code: 'free_library_setup_invalid_response',
    });

async function abandon(client: SetupApiClient, operation: AdoptionOperationAny): Promise<void> {
    await client.abandonAdoption({
        ...bindings(operation),
        command: 'installation_adoption.abandon',
        command_version: 1,
    });
}

/**
 * Carry one change out and give back the answers that the server wrote another way. The caller reads a new snapshot
 * afterwards, whatever came of it.
 */
export async function applyChange(
    client: SetupApiClient,
    change: Change,
    snapshot: Snapshot,
    answers: SettledAnswers,
    presets: PresetSchema,
): Promise<Partial<Answers>> {
    const { state, presentation, operation } = snapshot;
    const preset = presetOf(presets, answers.kind);
    if (!preset || !answers.kind) throw unexpected();
    if (change === 'details') {
        // A preview that changed nothing would hold on to the details from before.
        if (operation && abandonEligible(operation)) await abandon(client, operation);
        await client.replaceState(
            commandFromDraft(state, {
                compatibilityProfile: preset.compatibility_profile,
                identityKind: preset.identity_kind,
                identityName: answers.name,
                identitySlug: state.installation.identity.slug,
            }),
        );
        const saved = await client.replacePresentation(
            publicPresentationCommandFromDraft(presentation, {
                catalogueName: answers.name,
                catalogueSummary: answers.summary,
            }),
        );
        // As the server wrote them, which is how they are recognised later.
        return {
            name: saved.presentation?.catalogue_name ?? answers.name,
            summary: saved.presentation?.catalogue_summary ?? answers.summary,
        };
    }
    if (change === 'audience') {
        const audience = audienceOf(answers, presets);
        if (!audience) throw unexpected();
        // The answers may have changed since it was made.
        if (operation && abandonEligible(operation)) await abandon(client, operation);
        const planned = await client.previewAdoption({
            command: 'installation_adoption.preview',
            command_version: 1,
            expected_setup_revision: state.revision,
            preset_id: answers.kind,
            exposure_choices: fixedAudience(preset) ? {} : EXPOSURE[audience],
        });
        await confirmed(client, planned, 'apply_visibility');
        return { setIn: planned.operation_id };
    }
    if (!operation) throw unexpected();
    if (change === 'roles') {
        const prepared = roleStage(operation)
            ? operation
            : await client.prepareAdoptionRoleCapabilities({
                  ...bindings(operation),
                  command: 'installation_adoption.prepare_role_capabilities',
                  command_version: 1,
                  role_assignments: Object.entries(answers.roles).map(([key, role]) => ({
                      assignment_key: key,
                      role_slug: role,
                  })),
              });
        await confirmed(client, prepared, 'apply_role_capabilities');
        return {};
    }
    const prepared = pageStage(operation)
        ? operation
        : await client.prepareAdoptionCataloguePage({
              ...bindings(operation),
              command: 'installation_adoption.prepare_catalogue_page',
              command_version: 1,
              page_choice: answers.page,
          });
    await confirmed(client, prepared, 'apply_catalogue_page');
    return {};
}

/**
 * A change that was confirmed and then not applied, as when the connection broke. Until it is, the server takes no
 * other step, so an undo has to carry it out first.
 */
export const interrupted = (operation: AdoptionOperationAny | null): Action | null =>
    operation?.command_version === 3 &&
    operation.status === 'confirmation_issued' &&
    isApply(operation.issued_action)
        ? operation.issued_action
        : null;

/**
 * Take back everything, last change first, and close the record of it. The server applies a stage once in an
 * operation, so taking back only the last change would leave nothing to go on with.
 */
export async function undoChanges(
    client: SetupApiClient,
    started: AdoptionOperationAny,
): Promise<void> {
    let operation = started;
    if (abandonEligible(operation)) return abandon(client, operation);
    const pending = interrupted(operation);
    if (pending) operation = await confirmed(client, operation, pending);
    const page = pageStage(operation);
    if (page?.status === 'verified' && page.rollback.status === 'available')
        operation = await confirmed(client, operation, 'rollback_catalogue_page');
    if (['verified', 'planned'].includes(roleStage(operation)?.status ?? ''))
        operation = await confirmed(client, operation, 'rollback_role_capabilities');
    if (operation.rollback.status === 'available')
        operation = await confirmed(client, operation, 'rollback_visibility');
    await closeSetup(client, operation);
}

/** Whether everything is in place and the record can be closed. */
export const canFinish = (operation: AdoptionOperationAny | null): boolean =>
    operation !== null && adoptionFinalizationOutcome(operation) === 'verified';

export async function closeSetup(
    client: SetupApiClient,
    operation: AdoptionOperationAny,
): Promise<void> {
    await client.finalizeAdoption({
        ...bindings(operation),
        command: 'installation_adoption.finalize',
        command_version: 1,
    });
}
