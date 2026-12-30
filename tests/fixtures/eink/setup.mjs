// Synthetic read-only setup responses; no live installation state or mutation.
const ids = [
    'personal_vault',
    'private_circle',
    'family_library',
    'personal_publisher',
    'organization_library',
    'iarf_organization',
];
export function setupResponse(endpoint, presetId = 'personal_vault') {
    if (endpoint === 'state')
        return {
            schema_version: 1,
            command_version: 1,
            revision: 1,
            configuration_source: 'explicit',
            installation: {
                setup_status: 'configured',
                compatibility_profile: 'neutral',
                identity: {
                    kind: 'personal',
                    name: 'Display fixture library',
                    slug: 'display-fixture',
                },
            },
        };
    if (endpoint === 'presentation')
        return {
            schema_version: 1,
            command_version: 1,
            configured: true,
            revision: 1,
            presentation: {
                catalogue_name: 'Display fixture catalogue',
                catalogue_summary: 'Synthetic resources.',
            },
        };
    if (endpoint === 'adoption')
        return {
            schema_version: 1,
            command_version: 1,
            journal_revision: 0,
            active_operation: null,
            terminal_summaries: [],
        };
    if (endpoint === 'presets')
        return {
            schema_version: 1,
            metadata_only: true,
            application_posture: 'preview_only',
            preset_ids: ids,
            presets: Object.fromEntries(
                ids.map((id) => [
                    id,
                    {
                        preset_id: id,
                        label: id,
                        identity_kind: id === 'personal_vault' ? 'personal' : 'organization',
                        compatibility_profile: 'neutral',
                        application_posture: 'preview_only',
                        accounts: { model: 'managed', owner_policy: 'one_owner' },
                        collaboration: { model: 'members', sharing: 'explicit' },
                        configuration_intent: {
                            kind: 'explicit_default',
                            catalogue_visibility: 'members_only',
                            access_visibility: 'members_only',
                        },
                        exposure_intent: {
                            kind: 'explicit_default',
                            catalogue_visibility: 'members_only',
                            access_visibility: 'members_only',
                        },
                        role_template_intent: { posture: 'future_adoption_target', templates: {} },
                        deferred_capabilities: [],
                        deferred_features: [],
                    },
                ]),
            ),
        };
    if (endpoint === 'exposure-preview' && ids.includes(presetId))
        return {
            schema_version: 1,
            preset_contract_schema_version: 1,
            preview_only: true,
            preview_ready: true,
            apply_ready: false,
            preset_id: presetId,
            exposure_target: {
                kind: 'explicit_default',
                catalogue_visibility: 'members_only',
                access_visibility: 'members_only',
            },
            cards: [
                {
                    dimension: 'discovery',
                    intent: 'members_only_catalogue_discovery_default',
                    legacy_setting_effect: 'catalogue_visibility',
                    effective_status: 'conditional',
                    requires: [],
                    deferred_reason:
                        'publication_audience_and_discovery_policy_remain_authoritative',
                },
            ],
            posture: {
                applied: false,
                persisted: false,
                policy_decision: false,
                legacy_policy_authoritative: true,
            },
            reason_codes: [],
        };
    return [];
}
