<?php
/**
 * Metadata-only installation preset descriptors.
 *
 * Presets describe explicit setup intent. The separately confirmed adoption
 * flow owns application; these descriptors do not read or write site state
 * or grant authority.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Metadata-only preset registry for explicit installation setup intent.
 */
final class Free_Library_Preset_Contract {
	const SCHEMA_VERSION = 1;

	/**
	 * Return the ordered, metadata-only preset schema.
	 *
	 * @return array<string,mixed>
	 */
	public static function get_schema(): array {
		return array(
			'schema_version'      => self::SCHEMA_VERSION,
			'metadata_only'       => true,
			'application_posture' => 'preview_only',
			'preset_ids'          => array(
				'personal_vault',
				'private_circle',
				'family_library',
				'personal_publisher',
				'organization_library',
				'iarf_organization',
			),
			'presets'             => array(
				'personal_vault'       => array(
					'preset_id'             => 'personal_vault',
					'label'                 => 'Personal Vault',
					'identity_kind'         => 'personal',
					'compatibility_profile' => 'neutral',
					'application_posture'   => 'preview_only',
					'accounts'              => array(
						'model'        => 'single_owner',
						'owner_policy' => 'one_owner',
					),
					'collaboration'         => array(
						'model'   => 'hidden',
						'sharing' => 'none',
					),
					'configuration_intent'  => array(
						'kind'                 => 'explicit_default',
						'catalogue_visibility' => 'members_only',
						'access_visibility'    => 'members_only',
					),
					'exposure_intent'       => array(
						'kind'                 => 'explicit_default',
						'catalogue_visibility' => 'members_only',
						'access_visibility'    => 'members_only',
					),
					'role_template_intent'  => array(
						'posture'   => 'future_adoption_target',
						'templates' => array(
							'owner' => 'administrator',
						),
					),
					'deferred_capabilities' => array(
						'free_library_manage_members',
						'free_library_manage_workspaces',
						'free_library_manage_sources',
					),
					'deferred_features'     => array(
						'native_workspaces',
						'invitations',
						'source_connectors',
					),
				),
				'private_circle'       => array(
					'preset_id'             => 'private_circle',
					'label'                 => 'Private Circle',
					'identity_kind'         => 'personal',
					'compatibility_profile' => 'neutral',
					'application_posture'   => 'preview_only',
					'accounts'              => array(
						'model'        => 'invited_members',
						'owner_policy' => 'one_owner',
					),
					'collaboration'         => array(
						'model'   => 'invite_oriented',
						'sharing' => 'explicit_invitation',
					),
					'configuration_intent'  => array(
						'kind'                 => 'choice_required',
						'catalogue_visibility' => null,
						'access_visibility'    => null,
					),
					'exposure_intent'       => array(
						'kind'                 => 'choice_required',
						'catalogue_visibility' => null,
						'access_visibility'    => null,
					),
					'role_template_intent'  => array(
						'posture'   => 'future_adoption_target',
						'templates' => array(
							'owner'   => 'administrator',
							'members' => 'member',
						),
					),
					'deferred_capabilities' => array(
						'free_library_manage_members',
						'free_library_manage_workspaces',
						'free_library_manage_sources',
					),
					'deferred_features'     => array(
						'native_workspaces',
						'invitations',
						'source_connectors',
					),
				),
				'family_library'       => array(
					'preset_id'             => 'family_library',
					'label'                 => 'Family Library',
					'identity_kind'         => 'personal',
					'compatibility_profile' => 'neutral',
					'application_posture'   => 'preview_only',
					'accounts'              => array(
						'model'        => 'invited_members',
						'owner_policy' => 'one_owner',
					),
					'collaboration'         => array(
						'model'   => 'invite_oriented',
						'sharing' => 'explicit_invitation',
					),
					'configuration_intent'  => array(
						'kind'                 => 'explicit_default',
						'catalogue_visibility' => 'members_only',
						'access_visibility'    => 'members_only',
					),
					'exposure_intent'       => array(
						'kind'                 => 'explicit_default',
						'catalogue_visibility' => 'members_only',
						'access_visibility'    => 'members_only',
					),
					'role_template_intent'  => array(
						'posture'   => 'future_adoption_target',
						'templates' => array(
							'owner'   => 'administrator',
							'members' => 'member',
						),
					),
					'deferred_capabilities' => array(
						'free_library_manage_members',
						'free_library_manage_workspaces',
						'free_library_manage_sources',
					),
					'deferred_features'     => array(
						'native_workspaces',
						'invitations',
						'source_connectors',
					),
				),
				'personal_publisher'   => array(
					'preset_id'             => 'personal_publisher',
					'label'                 => 'Personal Publisher',
					'identity_kind'         => 'personal',
					'compatibility_profile' => 'neutral',
					'application_posture'   => 'preview_only',
					'accounts'              => array(
						'model'        => 'owner_with_optional_contributors',
						'owner_policy' => 'one_owner',
					),
					'collaboration'         => array(
						'model'   => 'publishing_contributors',
						'sharing' => 'optional_contributors',
					),
					'configuration_intent'  => array(
						'kind'                 => 'explicit_default',
						'catalogue_visibility' => 'public',
						'access_visibility'    => 'public',
					),
					'exposure_intent'       => array(
						'kind'                 => 'explicit_default',
						'catalogue_visibility' => 'public',
						'access_visibility'    => 'public',
					),
					'role_template_intent'  => array(
						'posture'   => 'future_adoption_target',
						'templates' => array(
							'owner'        => 'administrator',
							'contributors' => 'contributor',
						),
					),
					'deferred_capabilities' => array(
						'free_library_publish_items',
						'free_library_manage_sources',
					),
					'deferred_features'     => array(
						'publication_workflow',
						'publication_feed',
						'draft_rules',
					),
				),
				'organization_library' => array(
					'preset_id'             => 'organization_library',
					'label'                 => 'Organization Library',
					'identity_kind'         => 'organization',
					'compatibility_profile' => 'neutral',
					'application_posture'   => 'preview_only',
					'accounts'              => array(
						'model'        => 'managed_members',
						'owner_policy' => 'managed_administrators',
					),
					'collaboration'         => array(
						'model'   => 'workspace_members',
						'sharing' => 'managed_membership',
					),
					'configuration_intent'  => array(
						'kind'                 => 'choice_required',
						'catalogue_visibility' => null,
						'access_visibility'    => null,
					),
					'exposure_intent'       => array(
						'kind'                 => 'choice_required',
						'catalogue_visibility' => null,
						'access_visibility'    => null,
					),
					'role_template_intent'  => array(
						'posture'   => 'future_adoption_target',
						'templates' => array(
							'administrators' => 'administrator',
							'managers'       => 'manager',
							'members'        => 'member',
						),
					),
					'deferred_capabilities' => array(
						'free_library_manage_members',
						'free_library_manage_workspaces',
						'free_library_manage_sources',
					),
					'deferred_features'     => array(
						'native_workspaces',
						'invitations',
						'source_connectors',
					),
				),
				'iarf_organization'    => array(
					'preset_id'             => 'iarf_organization',
					'label'                 => 'Host-managed Organization',
					'identity_kind'         => 'organization',
					'compatibility_profile' => 'iarf',
					'application_posture'   => 'preview_only',
					'accounts'              => array(
						'model'        => 'preserve_current',
						'owner_policy' => 'preserve_current',
					),
					'collaboration'         => array(
						'model'   => 'preserve_current',
						'sharing' => 'preserve_current',
					),
					'configuration_intent'  => array(
						'kind'                 => 'preserve_current',
						'catalogue_visibility' => null,
						'access_visibility'    => null,
					),
					'exposure_intent'       => array(
						'kind'                 => 'preserve_current',
						'catalogue_visibility' => null,
						'access_visibility'    => null,
					),
					'role_template_intent'  => array(
						'posture'   => 'preserve_current',
						'templates' => array(),
					),
					'deferred_capabilities' => array(
						'free_library_manage_members',
						'free_library_manage_workspaces',
						'free_library_manage_sources',
					),
					'deferred_features'     => array(
						'preset_adoption',
						'exposure_migration',
					),
				),
			),
		);
	}
}
