import { __, sprintf } from '@wordpress/i18n';
import {
    adoptionReasonLabel,
    adoptionStatusLabel,
    adoptionStepLabel,
    cataloguePageChoiceLabel,
    presetLabel,
    roleCapabilityLabel,
    visibilityLabel,
} from './labels';
import { ROLE_TEMPLATE_CAPABILITIES, type PresetSchema } from './types';
import { productName } from '../utils/productName';
import type { AdoptionWorkflow } from './useAdoptionWorkflow';

export function AdoptionPanel({
    workflow,
    presets,
}: {
    workflow: AdoptionWorkflow;
    presets: PresetSchema | null;
}) {
    const {
        adoptionStatus,
        adoptionRequestStatus,
        adoptionStatusLoading,
        adoptionErrorText,
        cataloguePageChoice,
        setCataloguePageChoice,
        adoptionFeedbackRef,
        clearConfirmation,
        clearLocalReview,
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
    } = workflow;
    const activePresetDescriptor =
        currentAdoptionOperation && presets
            ? presets.presets[currentAdoptionOperation.preset_id] || null
            : null;
    const activeExposureIntent = activePresetDescriptor?.exposure_intent || null;
    const cataloguePageChoiceAvailable =
        cataloguePageChoice.kind !== 'use_existing' ||
        cataloguePageCandidates.some(
            (candidate) => candidate.page_id === cataloguePageChoice.page_id,
        );

    return (
        <section
            className="free-library-setup-adoption-status"
            aria-labelledby="free-library-setup-adoption-status-heading"
        >
            <div
                ref={adoptionFeedbackRef}
                id="free-library-setup-adoption-status-feedback"
                tabIndex={-1}
                aria-live="polite"
                className="free-library-setup-adoption-feedback"
            >
                <h3 id="free-library-setup-adoption-status-heading">
                    {__('Adoption preview status', 'free-library')}
                </h3>
                <p>
                    {__(
                        'Adoption stages are separately reviewed and confirmed. Visibility, selected existing-role capabilities, and catalogue-page changes never share a confirmation or bypass the server policy boundary.',
                        'free-library',
                    )}
                </p>
                {adoptionErrorText && (
                    <div className="free-library-setup-error" role="alert">
                        <p>{adoptionErrorText}</p>
                    </div>
                )}
                <button
                    type="button"
                    className="button"
                    onClick={() => void refreshAdoptionStatus(true)}
                    aria-busy={adoptionStatusLoading}
                >
                    {adoptionStatusLoading
                        ? __('Refreshing status…', 'free-library')
                        : __('Refresh adoption status', 'free-library')}
                </button>
            </div>

            {adoptionStatus?.active_operation && (
                <div className="free-library-setup-adoption-active">
                    <h4>{__('Active preview', 'free-library')}</h4>
                    <p>
                        {presetLabel(adoptionStatus.active_operation.preset_id)} —{' '}
                        {adoptionStatusLabel(adoptionStatus.active_operation.status)}
                    </p>
                    {adoptionStatus.active_operation.steps.length > 0 && (
                        <ul>
                            {adoptionStatus.active_operation.steps.map((step) => (
                                <li key={step.step_id}>
                                    {adoptionStepLabel(step.step_id)} —{' '}
                                    {adoptionStatusLabel(step.status)}
                                </li>
                            ))}
                        </ul>
                    )}
                    {adoptionStatus.active_operation.reason_codes.length > 0 && (
                        <ul>
                            {adoptionStatus.active_operation.reason_codes.map((reason) => (
                                <li key={reason}>{adoptionReasonLabel(reason)}</li>
                            ))}
                        </ul>
                    )}
                    {finalizationOutcome && !finalizationReviewMatches && (
                        <div className="free-library-setup-adoption-review-gate">
                            <p className="free-library-setup-help">
                                {__(
                                    'This stable adoption record was loaded from the protected journal. Review its represented stages before enabling the control that permanently closes its rollback and recovery window.',
                                    'free-library',
                                )}
                            </p>
                            <button
                                type="button"
                                className="button"
                                onClick={reviewLoadedAdoption}
                                disabled={adoptionRequestStatus === 'loading'}
                            >
                                {__('I have reviewed this adoption record', 'free-library')}
                            </button>
                        </div>
                    )}
                    {visibilityReviewGateShowing && (
                        <div className="free-library-setup-adoption-review-gate free-library-setup-visibility-review-gate">
                            <p className="free-library-setup-help">
                                {__(
                                    'This adoption preview was loaded from the protected journal. Review its recorded exposure target and visibility stage before enabling confirmation controls.',
                                    'free-library',
                                )}
                            </p>
                            {activeExposureIntent &&
                                activeExposureIntent.kind !== 'choice_required' && (
                                    <dl className="free-library-setup-preview-target">
                                        <div>
                                            <dt>
                                                {__('Recorded catalogue target', 'free-library')}
                                            </dt>
                                            <dd>
                                                {visibilityLabel(
                                                    activeExposureIntent.catalogue_visibility,
                                                )}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt>
                                                {__(
                                                    'Recorded content access target',
                                                    'free-library',
                                                )}
                                            </dt>
                                            <dd>
                                                {visibilityLabel(
                                                    activeExposureIntent.access_visibility,
                                                )}
                                            </dd>
                                        </div>
                                    </dl>
                                )}
                            {activeExposureIntent?.kind === 'choice_required' && (
                                <p className="free-library-setup-help">
                                    {__(
                                        'The visibility choices for this preset are recorded privately. Reload the exposure preview with the same choices to see them again, or use the status refresh after reviewing this stage.',
                                        'free-library',
                                    )}
                                </p>
                            )}
                            <button
                                type="button"
                                className="button"
                                onClick={reviewLoadedOperation}
                                disabled={adoptionRequestStatus === 'loading'}
                            >
                                {__('I have reviewed this visibility operation', 'free-library')}
                            </button>
                        </div>
                    )}

                    {(adoptionStatus.active_operation.status === 'applying' ||
                        adoptionStatus.active_operation.status === 'rollback_pending') && (
                        <div className="free-library-setup-adoption-controls">
                            <p className="free-library-setup-help">
                                {adoptionStatus.active_operation.command_version === 3 &&
                                adoptionStatus.active_operation.role_capability &&
                                ['applying', 'drifted', 'rollback_pending'].includes(
                                    adoptionStatus.active_operation.role_capability.status,
                                )
                                    ? __(
                                          'A confirmed role-capability change was interrupted after its one-time confirmation was consumed. Resume the recorded action explicitly; this does not select new roles or capabilities.',
                                          'free-library',
                                      )
                                    : activeCataloguePage &&
                                        (adoptionStatus.active_operation.status === 'applying' ||
                                            activeCataloguePage.rollback.status === 'pending')
                                      ? __(
                                            'A confirmed catalogue page change was interrupted after its one-time confirmation was consumed. Resume the recorded action explicitly; this does not create a new target or confirmation.',
                                            'free-library',
                                        )
                                      : __(
                                            'A confirmed visibility change was interrupted after its one-time confirmation was consumed. Resume the recorded action explicitly; this does not create a new target or confirmation.',
                                            'free-library',
                                        )}
                            </p>
                            <button
                                type="button"
                                className="button button-primary"
                                onClick={() => void resumeAdoptionVisibility()}
                                disabled={adoptionRequestStatus === 'loading'}
                                aria-busy={adoptionRequestStatus === 'loading'}
                            >
                                {adoptionRequestStatus === 'loading'
                                    ? __('Resuming…', 'free-library')
                                    : adoptionStatus.active_operation.command_version === 3 &&
                                        adoptionStatus.active_operation.role_capability &&
                                        ['applying', 'drifted', 'rollback_pending'].includes(
                                            adoptionStatus.active_operation.role_capability.status,
                                        )
                                      ? __(
                                            'Resume interrupted role-capability change',
                                            'free-library',
                                        )
                                      : activeCataloguePage &&
                                          (adoptionStatus.active_operation.status === 'applying' ||
                                              activeCataloguePage.rollback.status === 'pending')
                                        ? __(
                                              'Resume interrupted catalogue-page change',
                                              'free-library',
                                          )
                                        : __(
                                              'Resume interrupted visibility change',
                                              'free-library',
                                          )}
                            </button>
                        </div>
                    )}

                    {(roleCapabilityStageAvailable || roleCapabilityStage) && (
                        <section
                            className="free-library-setup-role-capability-stage"
                            aria-labelledby="free-library-setup-role-capability-heading"
                        >
                            <h5 id="free-library-setup-role-capability-heading">
                                {__('Roles and capabilities', 'free-library')}
                            </h5>
                            {!roleReviewMatches && (
                                <div className="free-library-setup-role-review-gate">
                                    <p className="free-library-setup-help">
                                        {roleCapabilityStage
                                            ? __(
                                                  'These role assignments were loaded from the protected adoption journal. Review the recorded assignments before enabling confirmation controls.',
                                                  'free-library',
                                              )
                                            : __(
                                                  'Review the server-derived role choices and assignments before preparing this stage. The browser will submit only assignment keys and existing role slugs.',
                                                  'free-library',
                                              )}
                                    </p>
                                    {roleCapabilityCandidatesStatus === 'ready' ||
                                    roleCapabilityStage ? (
                                        <button
                                            type="button"
                                            className="button"
                                            onClick={reviewLoadedRoleOperation}
                                            disabled={adoptionRequestStatus === 'loading'}
                                        >
                                            {roleCapabilityStage
                                                ? __(
                                                      'I have reviewed these role assignments',
                                                      'free-library',
                                                  )
                                                : __(
                                                      'I have reviewed the available roles',
                                                      'free-library',
                                                  )}
                                        </button>
                                    ) : null}
                                </div>
                            )}
                            {roleCapabilityCandidatesStatus === 'loading' && (
                                <p>{__('Loading available roles…', 'free-library')}</p>
                            )}
                            {roleCapabilityCandidatesStatus === 'error' && (
                                <p className="free-library-setup-field-error" role="alert">
                                    {roleCapabilityErrorText}
                                </p>
                            )}
                            {roleCapabilityCandidates && roleCapabilityStageAvailable && (
                                <>
                                    {roleCapabilityCandidates.truncated && (
                                        <p className="free-library-setup-help" role="status">
                                            {__(
                                                'The server returned a bounded role list. Only the displayed roles can be selected in this review.',
                                                'free-library',
                                            )}
                                        </p>
                                    )}
                                    <div className="free-library-setup-role-assignments">
                                        {roleCapabilityCandidates.assignments.map((assignment) => (
                                            <div
                                                className="free-library-setup-role-assignment"
                                                key={assignment.assignment_key}
                                            >
                                                <label
                                                    htmlFor={`free-library-role-${assignment.assignment_key}`}
                                                >
                                                    {assignment.assignment_key} (
                                                    {assignment.template})
                                                </label>
                                                <p className="free-library-setup-help">
                                                    {sprintf(
                                                        /* translators: %s: Library name. */
                                                        __(
                                                            'The selected role receives these %s capabilities if it does not already have them:',
                                                            'free-library',
                                                        ),
                                                        productName(),
                                                    )}
                                                </p>
                                                <ul className="free-library-setup-role-capabilities">
                                                    {(
                                                        ROLE_TEMPLATE_CAPABILITIES[
                                                            assignment.template
                                                        ] || []
                                                    ).map((capability) => (
                                                        <li key={capability}>
                                                            {roleCapabilityLabel(capability)}
                                                        </li>
                                                    ))}
                                                </ul>
                                                <select
                                                    id={`free-library-role-${assignment.assignment_key}`}
                                                    value={
                                                        roleAssignments[
                                                            assignment.assignment_key
                                                        ] || ''
                                                    }
                                                    onChange={(event) => {
                                                        clearLocalReview();
                                                        setRoleAssignments((current) => ({
                                                            ...current,
                                                            [assignment.assignment_key]:
                                                                event.target.value,
                                                        }));
                                                    }}
                                                    disabled={adoptionRequestStatus === 'loading'}
                                                >
                                                    <option value="">
                                                        {__(
                                                            'Choose an existing role',
                                                            'free-library',
                                                        )}
                                                    </option>
                                                    {assignment.roles.map((role) => {
                                                        const usedByAnother = Object.entries(
                                                            roleAssignments,
                                                        ).some(
                                                            ([key, slug]) =>
                                                                key !== assignment.assignment_key &&
                                                                slug === role.role_slug,
                                                        );
                                                        return (
                                                            <option
                                                                key={role.role_slug}
                                                                value={role.role_slug}
                                                                disabled={usedByAnother}
                                                            >
                                                                {role.role_name} ({role.role_slug})
                                                            </option>
                                                        );
                                                    })}
                                                </select>
                                            </div>
                                        ))}
                                    </div>
                                    <button
                                        type="button"
                                        className="button button-primary"
                                        onClick={() => void prepareAdoptionRoleCapabilities()}
                                        disabled={
                                            !canPrepareRole || adoptionRequestStatus === 'loading'
                                        }
                                        aria-busy={adoptionRequestStatus === 'loading'}
                                    >
                                        {adoptionRequestStatus === 'loading'
                                            ? __('Preparing role stage…', 'free-library')
                                            : __(
                                                  'Prepare role and capability stage',
                                                  'free-library',
                                              )}
                                    </button>
                                </>
                            )}
                            {roleCapabilityStage && (
                                <div className="free-library-setup-role-review">
                                    <ul>
                                        {roleCapabilityStage.assignments.map((assignment) => (
                                            <li key={assignment.assignment_key}>
                                                <strong>{assignment.assignment_key}</strong>:{' '}
                                                {assignment.role_name} ({assignment.role_slug}) —{' '}
                                                {assignment.template};{' '}
                                                {assignment.summary.additions}{' '}
                                                {__('capabilities planned', 'free-library')}
                                                {assignment.progress.completed > 0 && (
                                                    <span>
                                                        {' '}
                                                        ({assignment.progress.completed}/
                                                        {assignment.summary.additions}{' '}
                                                        {__('completed', 'free-library')})
                                                    </span>
                                                )}
                                                {assignment.additions.length > 0 ? (
                                                    <ul className="free-library-setup-role-capabilities">
                                                        {assignment.additions.map((capability) => (
                                                            <li key={capability}>
                                                                {roleCapabilityLabel(capability)}
                                                            </li>
                                                        ))}
                                                    </ul>
                                                ) : (
                                                    <span>
                                                        {' '}
                                                        {__(
                                                            'No new capabilities are needed for this role.',
                                                            'free-library',
                                                        )}
                                                    </span>
                                                )}
                                            </li>
                                        ))}
                                    </ul>
                                    <p>
                                        {__('Stage status:', 'free-library')}{' '}
                                        {adoptionStatusLabel(roleCapabilityStage.status)}
                                    </p>
                                    {canPrepareRoleApply && (
                                        <button
                                            type="button"
                                            className="button button-primary"
                                            onClick={() =>
                                                void confirmAdoption('apply_role_capabilities')
                                            }
                                            disabled={adoptionRequestStatus === 'loading'}
                                            aria-busy={adoptionRequestStatus === 'loading'}
                                        >
                                            {adoptionRequestStatus === 'loading'
                                                ? __('Preparing…', 'free-library')
                                                : __(
                                                      'Prepare role-capability confirmation',
                                                      'free-library',
                                                  )}
                                        </button>
                                    )}
                                    {canPrepareRoleRollback && (
                                        <button
                                            type="button"
                                            className="button"
                                            onClick={() =>
                                                void confirmAdoption('rollback_role_capabilities')
                                            }
                                            disabled={adoptionRequestStatus === 'loading'}
                                            aria-busy={adoptionRequestStatus === 'loading'}
                                        >
                                            {__(
                                                'Prepare no-write role-stage reversal',
                                                'free-library',
                                            )}
                                        </button>
                                    )}
                                    {canApplyRole && (
                                        <>
                                            <button
                                                type="button"
                                                className="button button-primary"
                                                onClick={() =>
                                                    void executeAdoption('apply_role_capabilities')
                                                }
                                                disabled={adoptionRequestStatus === 'loading'}
                                                aria-busy={adoptionRequestStatus === 'loading'}
                                            >
                                                {__('Apply role capabilities', 'free-library')}
                                            </button>
                                            <button
                                                type="button"
                                                className="button"
                                                onClick={() =>
                                                    void confirmAdoption('apply_role_capabilities')
                                                }
                                                disabled={adoptionRequestStatus === 'loading'}
                                            >
                                                {__(
                                                    'Request replacement role confirmation',
                                                    'free-library',
                                                )}
                                            </button>
                                        </>
                                    )}
                                    {canRollbackRole && (
                                        <>
                                            <button
                                                type="button"
                                                className="button"
                                                onClick={() =>
                                                    void executeAdoption(
                                                        'rollback_role_capabilities',
                                                    )
                                                }
                                                disabled={adoptionRequestStatus === 'loading'}
                                                aria-busy={adoptionRequestStatus === 'loading'}
                                            >
                                                {__(
                                                    'Apply role-capability rollback',
                                                    'free-library',
                                                )}
                                            </button>
                                            <button
                                                type="button"
                                                className="button"
                                                onClick={() =>
                                                    void confirmAdoption(
                                                        'rollback_role_capabilities',
                                                    )
                                                }
                                                disabled={adoptionRequestStatus === 'loading'}
                                            >
                                                {__(
                                                    'Request replacement role rollback confirmation',
                                                    'free-library',
                                                )}
                                            </button>
                                        </>
                                    )}
                                </div>
                            )}
                        </section>
                    )}

                    {(cataloguePageStageAvailable || cataloguePage) && (
                        <section
                            className="free-library-setup-catalogue-page-stage"
                            aria-labelledby="free-library-setup-catalogue-page-heading"
                        >
                            <h5 id="free-library-setup-catalogue-page-heading">
                                {__('Catalogue page', 'free-library')}
                            </h5>
                            {cataloguePage &&
                                !localReviewMatches &&
                                !recoveryMatches &&
                                ['awaiting_next_step', 'confirmation_issued'].includes(
                                    currentAdoptionOperation?.status || '',
                                ) && (
                                    <div className="free-library-setup-catalogue-page-review-gate">
                                        <p className="free-library-setup-help">
                                            {__(
                                                'This page choice was loaded from the protected adoption journal. Review the recorded choice below before enabling any confirmation controls in this tab.',
                                                'free-library',
                                            )}
                                        </p>
                                        <button
                                            type="button"
                                            className="button"
                                            onClick={reviewLoadedCatalogueOperation}
                                            disabled={adoptionRequestStatus === 'loading'}
                                        >
                                            {__(
                                                'I have reviewed this page operation',
                                                'free-library',
                                            )}
                                        </button>
                                    </div>
                                )}
                            {cataloguePageStageAvailable && (
                                <>
                                    <p className="free-library-setup-help">
                                        {__(
                                            'Choose how this installation should identify its catalogue page. Your choice is only sent when you explicitly prepare this stage. Creating a page uses the current administrator and the fixed [free_library] shortcode.',
                                            'free-library',
                                        )}
                                    </p>
                                    {!localReviewMatches && !recoveryMatches && (
                                        <div className="free-library-setup-catalogue-page-choice-review-gate">
                                            <p className="free-library-setup-help">
                                                {__(
                                                    'This adoption operation was loaded from the protected journal. Review it before preparing a catalogue page choice.',
                                                    'free-library',
                                                )}
                                            </p>
                                            <button
                                                type="button"
                                                className="button"
                                                onClick={reviewLoadedOperation}
                                                disabled={adoptionRequestStatus === 'loading'}
                                            >
                                                {__(
                                                    'I have reviewed this page choice',
                                                    'free-library',
                                                )}
                                            </button>
                                        </div>
                                    )}
                                    <fieldset
                                        disabled={
                                            adoptionRequestStatus === 'loading' ||
                                            cataloguePageCandidatesStatus === 'loading'
                                        }
                                    >
                                        <legend>
                                            {__('Catalogue page configuration', 'free-library')}
                                        </legend>
                                        <div className="free-library-setup-choice">
                                            <label htmlFor="free-library-setup-catalogue-page-preserve">
                                                <input
                                                    id="free-library-setup-catalogue-page-preserve"
                                                    type="radio"
                                                    name="free-library-setup-catalogue-page-choice"
                                                    value="preserve_current"
                                                    checked={
                                                        cataloguePageChoice.kind ===
                                                        'preserve_current'
                                                    }
                                                    onChange={() => {
                                                        clearConfirmation();
                                                        setCataloguePageChoice({
                                                            kind: 'preserve_current',
                                                        });
                                                    }}
                                                />
                                                {cataloguePageChoiceLabel('preserve_current')}
                                            </label>
                                        </div>
                                        <div className="free-library-setup-choice">
                                            <label htmlFor="free-library-setup-catalogue-page-existing">
                                                <input
                                                    id="free-library-setup-catalogue-page-existing"
                                                    type="radio"
                                                    name="free-library-setup-catalogue-page-choice"
                                                    value="use_existing"
                                                    checked={
                                                        cataloguePageChoice.kind === 'use_existing'
                                                    }
                                                    onChange={() => {
                                                        clearConfirmation();
                                                        const first = cataloguePageCandidates[0];
                                                        setCataloguePageChoice({
                                                            kind: 'use_existing',
                                                            page_id: first?.page_id || 0,
                                                        });
                                                    }}
                                                    disabled={
                                                        cataloguePageCandidatesStatus !== 'ready' ||
                                                        cataloguePageCandidates.length === 0
                                                    }
                                                />
                                                {cataloguePageChoiceLabel('use_existing')}
                                            </label>
                                            {cataloguePageChoice.kind === 'use_existing' && (
                                                <select
                                                    aria-label={__(
                                                        'Eligible existing catalogue page',
                                                        'free-library',
                                                    )}
                                                    value={
                                                        cataloguePageChoice.page_id > 0
                                                            ? String(cataloguePageChoice.page_id)
                                                            : ''
                                                    }
                                                    onChange={(event) => {
                                                        clearConfirmation();
                                                        setCataloguePageChoice({
                                                            kind: 'use_existing',
                                                            page_id: Number(event.target.value),
                                                        });
                                                    }}
                                                    disabled={
                                                        cataloguePageCandidatesStatus !== 'ready' ||
                                                        cataloguePageCandidates.length === 0
                                                    }
                                                >
                                                    <option value="">
                                                        {__(
                                                            'Choose an eligible page',
                                                            'free-library',
                                                        )}
                                                    </option>
                                                    {cataloguePageCandidates.map((candidate) => (
                                                        <option
                                                            key={candidate.page_id}
                                                            value={String(candidate.page_id)}
                                                        >
                                                            {candidate.title} ({candidate.page_id})
                                                        </option>
                                                    ))}
                                                </select>
                                            )}
                                        </div>
                                        <div className="free-library-setup-choice">
                                            <label htmlFor="free-library-setup-catalogue-page-create">
                                                <input
                                                    id="free-library-setup-catalogue-page-create"
                                                    type="radio"
                                                    name="free-library-setup-catalogue-page-choice"
                                                    value="create_new"
                                                    checked={
                                                        cataloguePageChoice.kind === 'create_new'
                                                    }
                                                    onChange={() => {
                                                        clearConfirmation();
                                                        setCataloguePageChoice({
                                                            kind: 'create_new',
                                                        });
                                                    }}
                                                />
                                                {cataloguePageChoiceLabel('create_new')}
                                            </label>
                                        </div>
                                    </fieldset>
                                    {cataloguePageCandidatesStatus === 'loading' && (
                                        <p>{__('Loading eligible pages…', 'free-library')}</p>
                                    )}
                                    {cataloguePageCandidatesStatus === 'error' && (
                                        <div
                                            className="free-library-setup-field-error"
                                            role="alert"
                                        >
                                            <p>{cataloguePageErrorText}</p>
                                            <button
                                                id="free-library-setup-retry-catalogue-page-candidates"
                                                type="button"
                                                className="button"
                                                onClick={() => reloadCataloguePageCandidates()}
                                            >
                                                {__('Retry', 'free-library')}
                                            </button>
                                        </div>
                                    )}
                                    {cataloguePageCandidatesTruncated && (
                                        <p className="free-library-setup-help" role="status">
                                            {__(
                                                'Only the first 200 eligible pages are shown. Pages outside this list cannot yet be selected in the setup assistant.',
                                                'free-library',
                                            )}
                                        </p>
                                    )}
                                    <button
                                        type="button"
                                        className="button button-primary"
                                        onClick={() => void prepareAdoptionCataloguePage()}
                                        disabled={
                                            adoptionRequestStatus === 'loading' ||
                                            !localReviewMatches ||
                                            !cataloguePageChoiceAvailable
                                        }
                                        aria-busy={adoptionRequestStatus === 'loading'}
                                    >
                                        {adoptionRequestStatus === 'loading'
                                            ? __('Preparing…', 'free-library')
                                            : __('Prepare catalogue page choice', 'free-library')}
                                    </button>
                                    {!cataloguePageChoiceAvailable && (
                                        <p className="free-library-setup-field-error" role="alert">
                                            {__(
                                                'Choose an eligible existing page from the current list.',
                                                'free-library',
                                            )}
                                        </p>
                                    )}
                                </>
                            )}
                            {cataloguePage && (
                                <div className="free-library-setup-catalogue-page-review">
                                    <p>
                                        <strong>{__('Recorded choice:', 'free-library')}</strong>{' '}
                                        {cataloguePageChoiceLabel(cataloguePage.choice.kind)}
                                    </p>
                                    {cataloguePage.page && (
                                        <p>
                                            {cataloguePage.page.title} ({cataloguePage.page.page_id}
                                            )
                                        </p>
                                    )}
                                    <p>
                                        {__('Stage status:', 'free-library')}{' '}
                                        {adoptionStatusLabel(cataloguePage.status)}
                                    </p>
                                    {canPrepareCataloguePage && (
                                        <button
                                            type="button"
                                            className="button button-primary"
                                            onClick={() =>
                                                void confirmAdoption('apply_catalogue_page')
                                            }
                                            disabled={adoptionRequestStatus === 'loading'}
                                            aria-busy={adoptionRequestStatus === 'loading'}
                                        >
                                            {adoptionRequestStatus === 'loading'
                                                ? __('Preparing…', 'free-library')
                                                : __(
                                                      'Prepare catalogue page confirmation',
                                                      'free-library',
                                                  )}
                                        </button>
                                    )}
                                    {canApplyCataloguePage && (
                                        <>
                                            <button
                                                type="button"
                                                className="button button-primary"
                                                onClick={() =>
                                                    void executeAdoption('apply_catalogue_page')
                                                }
                                                disabled={adoptionRequestStatus === 'loading'}
                                                aria-busy={adoptionRequestStatus === 'loading'}
                                            >
                                                {adoptionRequestStatus === 'loading'
                                                    ? __('Applying…', 'free-library')
                                                    : __(
                                                          'Apply catalogue page change',
                                                          'free-library',
                                                      )}
                                            </button>
                                            <button
                                                type="button"
                                                className="button"
                                                onClick={() =>
                                                    void confirmAdoption('apply_catalogue_page')
                                                }
                                                disabled={adoptionRequestStatus === 'loading'}
                                                aria-busy={adoptionRequestStatus === 'loading'}
                                            >
                                                {__(
                                                    'Request replacement confirmation',
                                                    'free-library',
                                                )}
                                            </button>
                                        </>
                                    )}
                                    {canPrepareCataloguePageRollback && (
                                        <button
                                            type="button"
                                            className="button"
                                            onClick={() =>
                                                void confirmAdoption('rollback_catalogue_page')
                                            }
                                            disabled={adoptionRequestStatus === 'loading'}
                                            aria-busy={adoptionRequestStatus === 'loading'}
                                        >
                                            {adoptionRequestStatus === 'loading'
                                                ? __('Preparing…', 'free-library')
                                                : __(
                                                      'Prepare catalogue page rollback',
                                                      'free-library',
                                                  )}
                                        </button>
                                    )}
                                    {canRollbackCataloguePage && (
                                        <>
                                            <button
                                                type="button"
                                                className="button"
                                                onClick={() =>
                                                    void executeAdoption('rollback_catalogue_page')
                                                }
                                                disabled={adoptionRequestStatus === 'loading'}
                                                aria-busy={adoptionRequestStatus === 'loading'}
                                            >
                                                {adoptionRequestStatus === 'loading'
                                                    ? __('Rolling back…', 'free-library')
                                                    : __(
                                                          'Apply catalogue page rollback',
                                                          'free-library',
                                                      )}
                                            </button>
                                            <button
                                                type="button"
                                                className="button"
                                                onClick={() =>
                                                    void confirmAdoption('rollback_catalogue_page')
                                                }
                                                disabled={adoptionRequestStatus === 'loading'}
                                                aria-busy={adoptionRequestStatus === 'loading'}
                                            >
                                                {__(
                                                    'Request replacement rollback confirmation',
                                                    'free-library',
                                                )}
                                            </button>
                                        </>
                                    )}
                                </div>
                            )}
                        </section>
                    )}

                    {adoptionStatus.active_operation.status === 'awaiting_next_step' &&
                        visibility?.status === 'verified' &&
                        adoptionStatus.active_operation.verification.status === 'verified' &&
                        adoptionStatus.active_operation.rollback.status === 'available' && (
                            <p className="free-library-setup-help">
                                {__(
                                    'Visibility was verified. Other planned setup stages remain unchanged.',
                                    'free-library',
                                )}
                            </p>
                        )}

                    {localReviewMatches && visibility && !recoveryMatches && (
                        <div className="free-library-setup-adoption-controls">
                            {canPrepareApply && (
                                <button
                                    type="button"
                                    className="button button-primary"
                                    onClick={() => void confirmAdoption('apply_visibility')}
                                    disabled={adoptionRequestStatus === 'loading'}
                                    aria-busy={adoptionRequestStatus === 'loading'}
                                >
                                    {adoptionRequestStatus === 'loading'
                                        ? __('Preparing…', 'free-library')
                                        : __(
                                              'Prepare one-time visibility confirmation',
                                              'free-library',
                                          )}
                                </button>
                            )}
                            {canApply && (
                                <>
                                    <button
                                        type="button"
                                        className="button button-primary"
                                        onClick={() => void executeAdoption('apply_visibility')}
                                        disabled={adoptionRequestStatus === 'loading'}
                                        aria-busy={adoptionRequestStatus === 'loading'}
                                    >
                                        {adoptionRequestStatus === 'loading'
                                            ? __('Applying…', 'free-library')
                                            : __('Apply visibility settings', 'free-library')}
                                    </button>
                                    <button
                                        type="button"
                                        className="button"
                                        onClick={() => void confirmAdoption('apply_visibility')}
                                        disabled={adoptionRequestStatus === 'loading'}
                                        aria-busy={adoptionRequestStatus === 'loading'}
                                    >
                                        {__('Request replacement confirmation', 'free-library')}
                                    </button>
                                </>
                            )}
                            {canPrepareRollback && (
                                <>
                                    <p className="free-library-setup-help">
                                        {__(
                                            'The verified visibility change can be rolled back safely while the recorded target remains unchanged.',
                                            'free-library',
                                        )}
                                    </p>
                                    <button
                                        type="button"
                                        className="button"
                                        onClick={() => void confirmAdoption('rollback_visibility')}
                                        disabled={adoptionRequestStatus === 'loading'}
                                        aria-busy={adoptionRequestStatus === 'loading'}
                                    >
                                        {adoptionRequestStatus === 'loading'
                                            ? __('Preparing…', 'free-library')
                                            : __('Prepare rollback confirmation', 'free-library')}
                                    </button>
                                </>
                            )}
                            {canRollback && (
                                <>
                                    <button
                                        type="button"
                                        className="button"
                                        onClick={() => void executeAdoption('rollback_visibility')}
                                        disabled={adoptionRequestStatus === 'loading'}
                                        aria-busy={adoptionRequestStatus === 'loading'}
                                    >
                                        {adoptionRequestStatus === 'loading'
                                            ? __('Rolling back…', 'free-library')
                                            : __(
                                                  'Apply rollback visibility settings',
                                                  'free-library',
                                              )}
                                    </button>
                                    <button
                                        type="button"
                                        className="button"
                                        onClick={() => void confirmAdoption('rollback_visibility')}
                                        disabled={adoptionRequestStatus === 'loading'}
                                        aria-busy={adoptionRequestStatus === 'loading'}
                                    >
                                        {__(
                                            'Request replacement rollback confirmation',
                                            'free-library',
                                        )}
                                    </button>
                                </>
                            )}
                        </div>
                    )}
                    {canArchive && (
                        <div className="free-library-setup-adoption-recovery" role="status">
                            <p>
                                {__(
                                    'Ask the server to check this preview for one uniquely proven setup, visibility, catalogue-page, or role-capability drift. A healthy or ambiguous preview stays active, and the check changes no setup state.',
                                    'free-library',
                                )}
                            </p>
                            <button
                                type="button"
                                className="button"
                                onClick={() => void archiveDriftedAdoption()}
                                disabled={adoptionRequestStatus === 'loading'}
                                aria-busy={adoptionRequestStatus === 'loading'}
                            >
                                {adoptionRequestStatus === 'loading'
                                    ? __('Archiving…', 'free-library')
                                    : __('Check and archive stale preview', 'free-library')}
                            </button>
                        </div>
                    )}
                    {canAbandon && (
                        <div className="free-library-setup-adoption-abandon" role="status">
                            <p>
                                {__(
                                    'No adoption stage has been applied. Abandoning closes this preview and frees the single adoption slot without changing any setting.',
                                    'free-library',
                                )}
                            </p>
                            <button
                                type="button"
                                className="button"
                                onClick={() => void abandonAdoption()}
                                disabled={adoptionRequestStatus === 'loading'}
                                aria-busy={adoptionRequestStatus === 'loading'}
                            >
                                {adoptionRequestStatus === 'loading'
                                    ? __('Abandoning…', 'free-library')
                                    : __('Abandon preview', 'free-library')}
                            </button>
                        </div>
                    )}
                    {canFinalize && finalizationOutcome && (
                        <div className="free-library-setup-adoption-finalization" role="status">
                            <p>
                                {finalizationOutcome === 'verified'
                                    ? __(
                                          "The represented adoption stages are verified. Completing adoption keeps the recorded setup and permanently closes this operation's rollback and recovery window.",
                                          'free-library',
                                      )
                                    : __(
                                          'The represented adoption stages are fully compensated. Closing this record permanently ends its rollback and recovery window.',
                                          'free-library',
                                      )}
                            </p>
                            <button
                                type="button"
                                className="button button-primary"
                                onClick={() => void finalizeAdoption()}
                                disabled={adoptionRequestStatus === 'loading'}
                                aria-busy={adoptionRequestStatus === 'loading'}
                            >
                                {adoptionRequestStatus === 'loading'
                                    ? __('Finalizing…', 'free-library')
                                    : finalizationOutcome === 'verified'
                                      ? __('Complete adoption', 'free-library')
                                      : __('Close rolled-back adoption', 'free-library')}
                            </button>
                        </div>
                    )}
                </div>
            )}

            {adoptionStatus && adoptionStatus.terminal_summaries.length > 0 ? (
                <div className="free-library-setup-adoption-terminal">
                    <h4>{__('Completed adoption records', 'free-library')}</h4>
                    <ul>
                        {adoptionStatus.terminal_summaries.map((summary) => (
                            <li key={`${summary.operation_revision}-${summary.status}`}>
                                <strong>{presetLabel(summary.preset_id)}</strong> —{' '}
                                {adoptionStatusLabel(summary.status)}
                                {summary.reason_codes.length > 0 && (
                                    <ul>
                                        {summary.reason_codes.map((reason) => (
                                            <li key={reason}>{adoptionReasonLabel(reason)}</li>
                                        ))}
                                    </ul>
                                )}
                            </li>
                        ))}
                    </ul>
                </div>
            ) : (
                adoptionStatus && <p>{__('No completed adoption records yet.', 'free-library')}</p>
            )}
        </section>
    );
}
