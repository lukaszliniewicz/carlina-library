import { __ } from '@wordpress/i18n';
import type { CataloguePageChoice, Visibility } from './types';

export const visibilityLabel = (value: Visibility | null | undefined): string => {
    if (value === 'public') return __('Public', 'free-library');
    if (value === 'members_only') return __('Members only', 'free-library');
    return __('Preserve current', 'free-library');
};

export const presetLabel = (presetId: string): string => {
    const labels: Record<string, string> = {
        personal_vault: __('Personal vault', 'free-library'),
        private_circle: __('Private circle', 'free-library'),
        family_library: __('Family library', 'free-library'),
        personal_publisher: __('Personal publisher', 'free-library'),
        organization_library: __('Organization library', 'free-library'),
        iarf_organization: __('Host-managed organization', 'free-library'),
    };
    return labels[presetId] || __('Other setup preset', 'free-library');
};

export const previewDimensionLabel = (dimension: string): string => {
    const labels: Record<string, string> = {
        discovery: __('Discovery', 'free-library'),
        content_read: __('Reading content', 'free-library'),
        content_download: __('Downloading content', 'free-library'),
        interaction: __('Interaction', 'free-library'),
        indexability: __('Search indexing', 'free-library'),
    };
    return labels[dimension] || __('Other preview dimension', 'free-library');
};

export const previewReasonLabel = (reason: string): string => {
    const labels: Record<string, string> = {
        publication_audience_and_discovery_policy_remain_authoritative: __(
            'Publication, audience, and discovery policy remain authoritative.',
            'free-library',
        ),
        resource_authority_and_content_policy_remain_authoritative: __(
            'Resource authority and content policy remain authoritative.',
            'free-library',
        ),
        resource_authority_and_download_policy_remain_authoritative: __(
            'Resource authority and download policy remain authoritative.',
            'free-library',
        ),
        annotation_and_comment_authority_is_deferred: __(
            'Annotation and comment authority remains deferred.',
            'free-library',
        ),
        publication_audience_type_and_index_policy_remain_authoritative: __(
            'Publication, audience, type, and indexing policy remain authoritative.',
            'free-library',
        ),
    };
    return (
        labels[reason] ||
        __('This preview dimension remains governed by existing policy.', 'free-library')
    );
};

export const roleCapabilityLabel = (capability: string): string => {
    const labels: Record<string, string> = {
        free_library_manage_installation: __('Manage installation', 'free-library'),
        free_library_manage_catalogue: __('Manage catalogue', 'free-library'),
        free_library_manage_members: __('Manage members', 'free-library'),
        free_library_manage_workspaces: __('Manage workspaces', 'free-library'),
        free_library_manage_sources: __('Manage sources', 'free-library'),
        free_library_create_items: __('Create items', 'free-library'),
        free_library_edit_own_items: __('Edit own items', 'free-library'),
        free_library_edit_others_items: __('Edit items by others', 'free-library'),
        free_library_delete_own_items: __('Delete own items', 'free-library'),
        free_library_delete_others_items: __('Delete items by others', 'free-library'),
        free_library_publish_items: __('Publish items', 'free-library'),
        free_library_view_private_items: __('View private items', 'free-library'),
        free_library_share_items: __('Share items', 'free-library'),
        free_library_moderate: __('Moderate content', 'free-library'),
        free_library_annotate: __('Annotate items', 'free-library'),
        free_library_comment: __('Comment', 'free-library'),
    };
    return labels[capability] || capability;
};

export const adoptionStatusLabel = (status: string): string => {
    const labels: Record<string, string> = {
        planned: __('Planned', 'free-library'),
        previewed: __('Preview created', 'free-library'),
        confirmation_issued: __('Confirmation ready', 'free-library'),
        applying: __('Application pending', 'free-library'),
        awaiting_next_step: __('Awaiting next step', 'free-library'),
        rollback_pending: __('Rollback pending', 'free-library'),
        verified: __('Verified', 'free-library'),
        failed: __('Failed', 'free-library'),
        drifted: __('State changed', 'free-library'),
        rolled_back: __('Rolled back', 'free-library'),
        abandoned: __('Abandoned', 'free-library'),
    };
    return labels[status] || __('Unknown adoption status', 'free-library');
};

export const adoptionStepLabel = (stepId: string): string => {
    const labels: Record<string, string> = {
        installation_identity: __('Installation identity', 'free-library'),
        exposure_visibility: __('Exposure visibility', 'free-library'),
        role_capability_adoption: __('Roles and capabilities', 'free-library'),
        catalogue_page_configuration: __('Catalogue page', 'free-library'),
    };
    return labels[stepId] || __('Other planned step', 'free-library');
};

export const cataloguePageChoiceLabel = (choice: CataloguePageChoice['kind']): string => {
    if (choice === 'preserve_current') {
        return __('Keep the current catalogue page configuration', 'free-library');
    }
    if (choice === 'use_existing') {
        return __('Use an existing eligible catalogue page', 'free-library');
    }
    return __('Create a new Catalogue page', 'free-library');
};

export const adoptionReasonLabel = (reason: string): string => {
    const labels: Record<string, string> = {
        confirmation_invalid: __(
            'The adoption confirmation is invalid or expired; prepare a new confirmation.',
            'free-library',
        ),
        confirmation_required: __(
            'A current confirmation is required before this adoption action can run.',
            'free-library',
        ),
        iarf_preserve_current: __(
            'Host-managed settings remain under their current authority.',
            'free-library',
        ),
        invalid_command: __('The adoption preview request was not accepted.', 'free-library'),
        journal_unavailable: __(
            'The adoption preview journal is temporarily unavailable.',
            'free-library',
        ),
        multisite_unsupported: __(
            'Adoption previews are not available on multisite installations.',
            'free-library',
        ),
        no_changes_required: __('No changes are required for this installation.', 'free-library'),
        operation_busy: __('Another adoption preview is already active.', 'free-library'),
        option_precondition_conflict: __(
            'The visibility settings changed outside this adoption preview.',
            'free-library',
        ),
        option_write_unverified: __(
            'The visibility settings could not be verified after writing; review the preview and try again.',
            'free-library',
        ),
        preview_expired: __(
            'This adoption preview expired; create a fresh preview.',
            'free-library',
        ),
        rollback_drifted: __(
            'The visibility settings changed outside this adoption preview before rollback.',
            'free-library',
        ),
        setup_revision_conflict: __(
            'The setup state changed; review and preview again.',
            'free-library',
        ),
        state_drifted: __(
            'The installation setup changed outside this adoption preview.',
            'free-library',
        ),
        verification_failed: __(
            'The last adoption action could not be verified; review the preview status.',
            'free-library',
        ),
        catalogue_page_drifted: __(
            'The catalogue page changed outside this adoption preview.',
            'free-library',
        ),
        catalogue_page_precondition_conflict: __(
            'The catalogue page settings changed outside this adoption preview.',
            'free-library',
        ),
        catalogue_page_rollback_drifted: __(
            'The catalogue page changed outside this adoption preview before rollback.',
            'free-library',
        ),
        catalogue_page_unresolved: __(
            'The catalogue page could not be resolved after an interrupted change.',
            'free-library',
        ),
        catalogue_page_write_unverified: __(
            'The catalogue page change could not be verified after writing.',
            'free-library',
        ),
        role_capability_drifted: __(
            'A selected role capability changed outside this adoption preview.',
            'free-library',
        ),
    };
    return (
        labels[reason] ||
        __('This adoption preview reported an unrecognised reason.', 'free-library')
    );
};
