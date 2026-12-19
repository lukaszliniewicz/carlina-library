<?php
/**
 * Metadata-only capability vocabulary for explicit adoption.
 *
 * This contract describes a neutral vocabulary and legacy authority map. It
 * does not register, assign, check, persist, or otherwise invoke a capability
 * at runtime.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Expose the metadata-only capability vocabulary and legacy authority map.
 */
final class Free_Library_Capability_Contract {
	const SCHEMA_VERSION = 1;

	/**
	 * Return the capability vocabulary without consulting runtime state.
	 *
	 * @return array{
	 *     schema_version:int,
	 *     metadata_only:bool,
	 *     capabilities:array<int,string>,
	 *     role_templates:array{
	 *         administrator:array<int,string>,
	 *         manager:array<int,string>,
	 *         editor:array<int,string>,
	 *         contributor:array<int,string>,
	 *         member:array<int,string>
	 *     },
	 *     legacy_authorities:array{
	 *         wordpress_administrator:array{kind:string,factor:string,posture:string},
	 *         wordpress_editor:array{kind:string,factor:string,posture:string},
	 *         wordpress_uploader:array{kind:string,factor:string,posture:string},
	 *         member_access:array{kind:string,factor:string,posture:string},
	 *         workspace_management:array{kind:string,factor:string,posture:string},
	 *         lms_projection:array{kind:string,factor:string,posture:string}
	 *     },
	 *     assignment:array{
	 *         runtime_registration:bool,
	 *         activation_assignment:bool,
	 *         upgrade_assignment:bool,
	 *         identity_driven:bool,
	 *         integration_detection_driven:bool,
	 *         legacy_checks_authoritative:bool,
	 *         authority:string
	 *     }
	 * }
	 */
	public static function get_schema() {
		return array(
			'schema_version'     => self::SCHEMA_VERSION,
			'metadata_only'      => true,
			'capabilities'       => array(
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
			),
			'role_templates'     => array(
				'administrator' => array(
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
				),
				'manager'       => array(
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
				),
				'editor'        => array(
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
				),
				'contributor'   => array(
					'free_library_create_items',
					'free_library_edit_own_items',
					'free_library_delete_own_items',
					'free_library_share_items',
					'free_library_annotate',
					'free_library_comment',
				),
				'member'        => array(
					'free_library_annotate',
					'free_library_comment',
				),
			),
			'legacy_authorities' => array(
				'wordpress_administrator' => array(
					'kind'    => 'wordpress_capability',
					'factor'  => 'manage_options',
					'posture' => 'legacy_authoritative',
				),
				'wordpress_editor'        => array(
					'kind'    => 'wordpress_capability',
					'factor'  => 'edit_others_posts',
					'posture' => 'legacy_authoritative',
				),
				'wordpress_uploader'      => array(
					'kind'    => 'wordpress_capability',
					'factor'  => 'upload_files',
					'posture' => 'legacy_authoritative',
				),
				'member_access'           => array(
					'kind'    => 'wordpress_authentication_with_optional_iarf_approval',
					'factor'  => 'free_library_current_user_has_member_access',
					'posture' => 'legacy_authoritative',
				),
				'workspace_management'    => array(
					'kind'    => 'optional_buddypress_group_authority',
					'factor'  => 'group_admin_or_moderator',
					'posture' => 'legacy_authoritative',
				),
				'lms_projection'          => array(
					'kind'    => 'external_gateway',
					'factor'  => 'iarf_lms_library_gateway_v1',
					'posture' => 'external_authoritative',
				),
			),
			'assignment'         => array(
				'runtime_registration'         => false,
				'activation_assignment'        => false,
				'upgrade_assignment'           => false,
				'identity_driven'              => false,
				'integration_detection_driven' => false,
				'legacy_checks_authoritative'  => true,
				'authority'                    => 'future_explicit_adoption',
			),
		);
	}
}
