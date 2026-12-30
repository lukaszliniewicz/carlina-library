<?php
/**
 * Canonical item write orchestration.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/core/class-free-library-own-works.php';

if ( ! class_exists( 'Free_Library_Sharing_Token' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-sharing-token.php';
}

if ( ! class_exists( 'Free_Library_Item_Input' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-item-input.php';
}
if ( ! class_exists( 'Free_Library_Group_Adapter' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-group-adapter.php';
}
if ( ! class_exists( 'Free_Library_Item_Activity_Adapter' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-item-activity-adapter.php';
}
if ( ! class_exists( 'Free_Library_Transaction_State' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-transaction-state.php';
}
if ( ! class_exists( 'Free_Library_Policy_Service' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-policy-service.php';
}
if ( ! class_exists( 'Free_Library_Author_Profile_Input', false ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-author-profile-input.php';
}

require_once dirname( __DIR__ ) . '/core/class-free-library-recommendations.php';
require_once __DIR__ . '/class-free-library-ratings.php';
require_once dirname( __DIR__ ) . '/core/class-free-library-youtube-alias-retirement.php';
require_once __DIR__ . '/class-free-library-item-type-proof.php';

/**
 * Persist item operations through their established boundaries.
 *
 * @phpstan-type StagedCoverLifecycle array{
 *     owned: bool,
 *     start_uncertain: bool,
 *     commit_attempted: bool,
 *     committed: bool,
 *     receipt: array<array-key,mixed>|null,
 *     storage: Free_Library_Local_Storage|null,
 *     target_id: int,
 *     created: bool,
 *     nonce: string,
 *     author_failed: bool,
 *     primary_uncertain: bool,
 *     prior_cover_cleared: bool,
 *     cache_attempted: bool,
 *     finalizers_complete: bool
 * }
 */
class Free_Library_Item_Write_Service {

	/**
	 * Item structure persistence service.
	 *
	 * @var Free_Library_Structure_Service
	 */
	protected $structure_service;
	/**
	 * Item media persistence service.
	 *
	 * @var Free_Library_Media_Service
	 */
	protected $media_service;
	/**
	 * Item taxonomy persistence service.
	 *
	 * @var Free_Library_Taxonomy_Service
	 */
	protected $taxonomy_service;

	/**
	 * Whether the item being created keeps its files elsewhere.
	 *
	 * @var bool
	 */
	private $without_provider_folder = false;

	/** Construct the item write service. */
	/**
	 * Of several people with a name, take the oldest instead of asking: the
	 * Library is making a draft, and somebody reads it before it is published.
	 *
	 * @var bool
	 */
	private $oldest_namesake = false;

	/**
	 * Set up the services that item writes use.
	 *
	 * @param bool $oldest_namesake Whether an ambiguous name takes the oldest person.
	 */
	public function __construct( bool $oldest_namesake = false ) {
		$this->oldest_namesake = $oldest_namesake;
		$this->structure_service = new Free_Library_Structure_Service();
		$this->media_service     = new Free_Library_Media_Service();
		$this->taxonomy_service  = new Free_Library_Taxonomy_Service();
	}

	/**
	 * Validate an item payload before its persistence effects begin.
	 *
	 * @param mixed $data Raw item input.
	 * @param mixed $item_id Existing item identity supplied to the validator.
	 * @return true|WP_Error Admission or the established validation failure.
	 */
	public function validate_item_payload( $data, $item_id = 0 ) {
		$media_input = Free_Library_Item_Input::validate( $data );
		if ( is_wp_error( $media_input ) ) {
			return $media_input;
		}

		$title_value = null;
		foreach ( array( 'title', 'item_title' ) as $title_key ) {
			if ( array_key_exists( $title_key, $data ) ) {
				$title_value = $data[ $title_key ];
				break;
			}
		}
		if ( ! is_string( $title_value ) || '' === trim( sanitize_text_field( wp_unslash( $title_value ) ) ) ) {
			return new WP_Error( 'rest_title_required', __( 'Title is required.', 'free-library' ), array( 'status' => 400 ) );
		}

		// Policy-bearing enums are admitted exactly; a malformed value must
		// never fall through to the most permissive default.
		foreach ( array(
			'visibility'   => array( 'public', 'private' ),
			'access_level' => array( '', 'default', 'public', 'public_view_private_access', 'members_only' ),
		) as $enum_field => $allowed_values ) {
			if ( ! array_key_exists( $enum_field, $data ) ) {
				continue;
			}
			if ( ! is_string( $data[ $enum_field ] ) || ! in_array( $data[ $enum_field ], $allowed_values, true ) ) {
				return new WP_Error(
					'rest_invalid_param',
					__( 'The item visibility settings are invalid.', 'free-library' ),
					array(
						'status' => 400,
						'field'  => $enum_field,
					)
				);
			}
		}
		foreach ( array( 'status', 'item_status' ) as $status_key ) {
			if ( array_key_exists( $status_key, $data ) && ( ! is_string( $data[ $status_key ] ) || ! in_array( $data[ $status_key ], array( 'publish', 'draft', 'pending', 'private' ), true ) ) ) {
				return new WP_Error(
					'rest_invalid_param',
					__( 'The item status is invalid.', 'free-library' ),
					array(
						'status' => 400,
						'field'  => $status_key,
					)
				);
			}
		}

		// Validate Parent/Child Archetypes for the item itself.
		$parent_id = isset( $data['parent_id'] ) ? intval( $data['parent_id'] ) : ( isset( $data['item_parent_id'] ) ? intval( $data['item_parent_id'] ) : 0 );
		$archetype = $this->resolve_archetype( $data );
		if ( is_wp_error( $archetype ) ) {
			return $archetype;
		}

		$relationship_validation = $this->validate_cross_item_relationships( (int) $item_id, $parent_id, (int) ( $data['translation_of'] ?? 0 ) );
		if ( is_wp_error( $relationship_validation ) ) {
			return $relationship_validation;
		}

		$cover_validation = $this->validate_cover_claim( $data, (int) $item_id );
		if ( is_wp_error( $cover_validation ) ) {
			return $cover_validation;
		}

		// Units must have a parent.
		if ( 'unit' === $archetype && 0 === $parent_id && empty( $data['lms_mode'] ) ) {
			return new WP_Error( 'rest_parent_required', __( 'This item type requires a parent (e.g., Course).', 'free-library' ), array( 'status' => 400 ) );
		}

		// Validate Structure Children.
		if ( ! empty( $data['structure'] ) && is_array( $data['structure'] ) ) {
			foreach ( $data['structure'] as $child ) {
				$child_archetype = $this->resolve_archetype( $child );
				if ( is_wp_error( $child_archetype ) ) {
					return $child_archetype;
				}
				if ( $child_archetype && 'unit' !== $child_archetype && ! Free_Library_Type_Registry::is_container( $child_archetype ) ) {
					/* translators: %s: Item title. */
					return new WP_Error( 'rest_invalid_structure_type', sprintf( __( 'Item "%s" cannot be in structure. Structure items must be Units or Containers.', 'free-library' ), $child['title'] ?? 'Unknown' ), array( 'status' => 400 ) );
				}
			}
		}

		// Validate Auxiliary Children.
		if ( ! empty( $data['auxiliary'] ) && is_array( $data['auxiliary'] ) ) {
			foreach ( $data['auxiliary'] as $child ) {
				$child_archetype = $this->resolve_archetype( $child );
				if ( is_wp_error( $child_archetype ) ) {
					return $child_archetype;
				}
				if ( $child_archetype && 'auxiliary' !== $child_archetype ) {
					/* translators: %s: Item title. */
					return new WP_Error( 'rest_invalid_auxiliary_type', sprintf( __( 'Item "%s" cannot be auxiliary. Auxiliary items must be of auxiliary type (e.g. Handout).', 'free-library' ), $child['title'] ?? 'Unknown' ), array( 'status' => 400 ) );
				}
			}
		}

		// A canonical author reference is relationship-only. Validate it before
		// saving the item so an invalid reference cannot leave a partial write.
		if ( array_key_exists( 'authors', $data ) && ! is_array( $data['authors'] ) ) {
			return new WP_Error(
				'rest_invalid_author',
				__( 'Authors must be an array of author objects.', 'free-library' ),
				array(
					'status'       => 400,
					'field'        => 'authors',
					'field_path'   => 'authors',
					'index'        => null,
					'author_index' => null,
				)
			);
		}
		$author_preflight = $this->preflight_author_selectors( $data['authors'] ?? null );
		if ( is_wp_error( $author_preflight ) ) {
			return $author_preflight;
		}
		$told = $this->assert_authors_told( $data['authors'] ?? null, (int) $item_id, $parent_id );
		if ( is_wp_error( $told ) ) {
			return $told;
		}
		if ( ! empty( $data['authors'] ) ) {
			global $wpdb;
			$authors_table = Free_Library_Database::instance()->get_table_name( 'authors' );
			foreach ( $data['authors'] as $index => $author ) {
				$author_id = $this->author_payload_id( $author );

				if ( $author_id > 0 ) {
					$exists = $wpdb->get_var(
						$wpdb->prepare(
							'SELECT id FROM %i WHERE id = %d',
							$authors_table,
							$author_id
						)
					);
					if ( ! $exists ) {
						return new WP_Error(
							'rest_author_not_found',
							__( 'A referenced Library author does not exist.', 'free-library' ),
							array(
								'status'    => 400,
								'author_id' => $author_id,
							)
						);
					}
					continue;
				}

				$author_type = 'custom';
				if ( array_key_exists( 'type', $author ) ) {
					$author_type = sanitize_text_field( is_scalar( $author['type'] ) ? $author['type'] : '' );
					if ( ! in_array( $author_type, array( 'custom', 'network' ), true ) ) {
						return $this->author_payload_error( $index, 'type', __( 'Author type must be network or custom.', 'free-library' ), 'rest_invalid_author_type' );
					}
				}

				if ( 'network' === $author_type && 0 === $this->author_payload_network_user_id( $author ) ) {
					return $this->author_payload_error( $index, 'network_user_id', __( 'A valid network user is required for a network author.', 'free-library' ), 'rest_invalid_network_author' );
				}
			}
		}

		return $this->preflight_author_names( $data );
	}

	/**
	 * Find a name that several people have before anything is written, so that
	 * the question does not leave half an item behind.
	 *
	 * @param mixed $data Item input, with the items saved along with it.
	 * @param int   $depth How far below the saved item this one is.
	 * @return true|WP_Error
	 */
	private function preflight_author_names( $data, int $depth = 0 ): true|WP_Error {
		// Too deep or circular input is refused by the hierarchy's own checks,
		// and of an item that is only taken away nothing is saved.
		if ( ! is_array( $data ) || $depth >= 256 || ( $depth > 0 && $this->is_terminal_structure_child( $data ) ) ) {
			return true;
		}
		foreach ( is_array( $data['authors'] ?? null ) ? $data['authors'] : array() as $author ) {
			if ( ! is_array( $author ) || 0 !== $this->author_payload_id( $author ) ) {
				continue;
			}
			$named = $this->named_person( $author );
			if ( is_wp_error( $named ) ) {
				return $named;
			}
		}
		foreach ( array( 'structure', 'auxiliary', 'related_materials', 'children' ) as $family ) {
			foreach ( is_array( $data[ $family ] ?? null ) ? $data[ $family ] : array() as $child ) {
				$found = $this->preflight_author_names( $child, $depth + 1 );
				if ( is_wp_error( $found ) ) {
					return $found;
				}
			}
		}
		return true;
	}

	/**
	 * The person a by-name author stands for, when that is not the record that
	 * saving the name would find or make.
	 *
	 * @param array<array-key,mixed> $author Author without a picked person.
	 * @return array{id:int,alias:bool,name:string}|WP_Error
	 */
	private function named_person( array $author ): array|WP_Error {
		$name = $this->author_payload_identity( $author );
		// A slug picks the record as a number does.
		if ( '' === $name || ! empty( $author['slug'] ) ) {
			return array(
				'id'    => 0,
				'alias' => false,
				'name'  => $name,
			);
		}
		$found = ( new Free_Library_Author_Service() )->resolve_name(
			$name,
			free_library_is_editor_or_admin() ? $this->author_payload_network_user_id( $author ) : 0,
			$this->oldest_namesake
		);
		return is_wp_error( $found ) ? $found : $found + array( 'name' => $name );
	}

	/**
	 * Answer for people whom a limited account is not told of as for nobody (ADR-0220).
	 *
	 * @param mixed $authors Checked author entries, or null for none.
	 * @param int   $item_id Work that names them, or zero for a new one.
	 * @param int   $whole   Work that it is saved as a part of, or zero.
	 * @return true|WP_Error
	 */
	private function assert_authors_told( $authors, int $item_id, int $whole = 0 ) {
		$named = array_values( array_filter( array_map( array( $this, 'author_payload_id' ), is_array( $authors ) ? $authors : array() ) ) );
		if ( array() === $named ) {
			return true;
		}
		$untold = Free_Library_Policy_Service::untold_authors( $named, $item_id, $whole );
		if ( null === $untold ) {
			return $this->relationship_failure( 'save' );
		}
		if ( array() === $untold ) {
			return true;
		}
		return new WP_Error(
			'rest_author_not_found',
			__( 'A referenced Library author does not exist.', 'free-library' ),
			array(
				'status'    => 400,
				'author_id' => $untold[0],
			)
		);
	}

	/**
	 * Preflight author structure, selectors and scalar relation metadata without lookups or effects.
	 *
	 * @param mixed $authors Raw optional author family.
	 * @return true|WP_Error Admitted family or an addressed input failure.
	 */
	private function preflight_author_selectors( $authors ): true|WP_Error {
		if ( null === $authors ) {
			return true;
		}
		if ( ! is_array( $authors ) ) {
			return new WP_Error(
				'rest_invalid_author',
				__( 'Authors must be an array of author objects.', 'free-library' ),
				array(
					'status'       => 400,
					'field'        => 'authors',
					'field_path'   => 'authors',
					'index'        => null,
					'author_index' => null,
				)
			);
		}
		foreach ( $authors as $index => $author ) {
			if ( ! is_array( $author ) ) {
				return $this->author_payload_error( $index, '', __( 'Each author must be an object.', 'free-library' ) );
			}
			$author_id = $this->author_payload_id( $author );
			if ( null === $author_id ) {
				return $this->author_payload_error( $index, 'author_id', __( 'A valid author identity is required.', 'free-library' ) );
			}
			if ( array_key_exists( 'role', $author ) && null !== $author['role'] && ! is_scalar( $author['role'] ) ) {
				return $this->author_payload_error( $index, 'role', __( 'Provide one role per author entry.', 'free-library' ) );
			}
			if ( array_key_exists( 'display_name', $author ) && null !== $author['display_name'] && ! is_scalar( $author['display_name'] ) ) {
				return $this->author_payload_error( $index, 'display_name', __( 'Provide one printed credit per author entry.', 'free-library' ) );
			}
			if ( 0 === $author_id && null === $this->optional_payload_id( $author['photo_id'] ?? null ) ) {
				return $this->author_payload_error( $index, 'photo_id', __( 'Select a valid photo attachment.', 'free-library' ) );
			}
			if ( 0 === $author_id && null === $this->optional_payload_id( $author['network_user_id'] ?? null ) ) {
				return $this->author_payload_error( $index, 'network_user_id', __( 'Select a valid linked user.', 'free-library' ), 'rest_invalid_network_author' );
			}
			if ( 0 === $author_id && array_key_exists( 'user_email', $author ) && null !== $author['user_email'] && ! is_string( $author['user_email'] ) ) {
				return $this->author_payload_error( $index, 'user_email', __( 'Provide one email address.', 'free-library' ) );
			}
			if ( 0 === $author_id ) {
				foreach ( array( 'honorific_prefix', 'first_name', 'middle_name', 'last_name_prefix', 'last_name', 'honorific_suffix' ) as $field ) {
					if ( isset( $author[ $field ] ) && ! is_scalar( $author[ $field ] ) ) {
						return $this->author_payload_error( $index, $field, __( 'Provide one value per name component.', 'free-library' ) );
					}
				}
				$profile_admission = Free_Library_Author_Profile_Input::validate( $author );
				if ( is_wp_error( $profile_admission ) ) {
					$profile_data = $profile_admission->get_error_data();
					$field        = 'rest_author_photo_path_invalid' === $profile_admission->get_error_code() ? 'photo_path' : ( is_array( $profile_data ) && is_string( $profile_data['field'] ?? null ) ? $profile_data['field'] : '' );
					return $this->author_payload_error( $index, $field, $profile_admission->get_error_message(), $profile_admission->get_error_code() );
				}
				if ( '' === $this->author_payload_identity( $author ) ) {
					return $this->author_payload_error( $index, 'name', __( 'A by-name author requires a nonempty name or structured person identity.', 'free-library' ) );
				}
			}
		}
		return true;
	}

	/**
	 * Admit only an optional canonical incoming author selector.
	 *
	 * @param array<array-key,mixed> $author Raw author payload row.
	 * @return int|null Zero for no selector, an exact positive identity, or malformed input.
	 */
	private function author_payload_id( array $author ): ?int {
		return $this->optional_payload_id( $author['author_id'] ?? null );
	}

	/**
	 * Admit an optional exact positive payload identity without lossy coercion.
	 *
	 * @param mixed $value Raw optional selector.
	 * @return int|null Zero for no selector, an exact positive identity, or malformed input.
	 */
	private function optional_payload_id( $value ): ?int {
		if ( null === $value || 0 === $value || '0' === $value ) {
			return 0;
		}
		if ( is_int( $value ) ) {
			return $value > 0 ? $value : null;
		}
		if ( ! is_string( $value ) || 1 !== preg_match( '/\A[1-9][0-9]*\z/', $value ) ) {
			return null;
		}
		return $this->reference_item_id( $value );
	}

	/**
	 * Build a stable field/index address for an invalid by-name author.
	 *
	 * @param array-key $index Author payload key.
	 * @param string    $field Author field name, or an empty string for the row.
	 * @param string    $message Localized validation message.
	 * @param string    $code Error code returned to the caller.
	 * @return WP_Error Addressed author validation failure.
	 */
	private function author_payload_error( $index, $field, $message, $code = 'rest_invalid_author' ) {
		$path = 'authors[' . (int) $index . ']';
		if ( '' !== (string) $field ) {
			$path .= '.' . (string) $field;
		}
		return new WP_Error(
			$code,
			$message,
			array(
				'status'       => 400,
				'field'        => $path,
				'field_path'   => $path,
				'index'        => (int) $index,
				'author_index' => (int) $index,
			)
		);
	}

	/**
	 * Derive the same sanitized by-name identity that the author service will
	 * persist, without changing the caller's author payload.
	 *
	 * @param array<array-key,mixed> $author Admitted author payload.
	 * @return string Sanitized by-name identity, or an empty string when absent.
	 */
	private function author_payload_identity( array $author ) {
		$is_structured = ! empty( $author['is_structured'] );
		$entity_type   = array_key_exists( 'entity_type', $author ) && is_scalar( $author['entity_type'] )
			? sanitize_text_field( $author['entity_type'] )
			: 'person';
		if ( $is_structured && 'person' === $entity_type ) {
			$parts = array();
			foreach ( array( 'honorific_prefix', 'first_name', 'middle_name', 'last_name_prefix', 'last_name' ) as $field ) {
				if ( ! array_key_exists( $field, $author ) || ! is_scalar( $author[ $field ] ) ) {
					continue;
				}
				$value = sanitize_text_field( wp_unslash( $author[ $field ] ) );
				if ( '' !== $value ) {
					$parts[] = $value;
				}
			}
			$identity = implode( ' ', $parts );
			if ( array_key_exists( 'honorific_suffix', $author ) && is_scalar( $author['honorific_suffix'] ) ) {
				$suffix = sanitize_text_field( wp_unslash( $author['honorific_suffix'] ) );
				if ( '' !== $suffix ) {
					$identity .= ( '' !== $identity ? ', ' : '' ) . $suffix;
				}
			}
			return trim( $identity );
		}

		if ( ! array_key_exists( 'name', $author ) || ! is_scalar( $author['name'] ) ) {
			return '';
		}
		return trim( preg_replace( '/ \((Ed\\.|Editor|Speaker|Organiser)\)$/i', '', sanitize_text_field( wp_unslash( $author['name'] ) ) ) );
	}

	/**
	 * Resolve an existing WordPress user from an explicit host identity.
	 *
	 * @param array<array-key,mixed> $author Author input.
	 * @return int Positive user identity, or zero when unresolved.
	 */
	private function author_payload_network_user_id( array $author ): int {
		$network_user_id = $this->optional_payload_id( $author['network_user_id'] ?? null ) ?? 0;
		if ( $network_user_id > 0 && get_userdata( $network_user_id ) ) {
			return $network_user_id;
		}

		if ( array_key_exists( 'user_email', $author ) && is_scalar( $author['user_email'] ) && '' !== trim( (string) $author['user_email'] ) ) {
			$user = get_user_by( 'email', $author['user_email'] );
			if ( $user && (int) $user->ID > 0 && get_userdata( (int) $user->ID ) ) {
				return (int) $user->ID;
			}
		}

		return 0;
	}

	/**
	 * Validate the supplied parent and translation relationships.
	 *
	 * @param int $item_id Current item identity after the caller's cast.
	 * @param int $parent_id Proposed parent identity after the caller's cast.
	 * @param int $translation_of_id Proposed source identity after the caller's cast.
	 * @return true|WP_Error Admission or the established relationship failure.
	 */
	private function validate_cross_item_relationships( $item_id, $parent_id, $translation_of_id ) {
		global $wpdb;
		$items_table        = Free_Library_Database::instance()->get_table_name( 'items' );
		$existing_parent_id = $item_id > 0 ? (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT parent_id FROM %i WHERE id = %d',
				$items_table,
				$item_id
			)
		) : 0;

		if ( $parent_id > 0 && ( $item_id < 1 || $parent_id !== $existing_parent_id ) ) {
			$parent = $wpdb->get_row(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE id = %d',
					$items_table,
					$parent_id
				)
			);
			if ( ! $parent || Free_Library_Policy_Service::conceals_item( $parent ) ) {
				return new WP_Error( 'rest_parent_not_found', __( 'The selected parent item does not exist.', 'free-library' ), array( 'status' => 400 ) );
			}
			if ( ! free_library_user_can_edit_item( $parent ) ) {
				return new WP_Error( 'rest_parent_forbidden', __( 'You do not have permission to add content to the selected parent.', 'free-library' ), array( 'status' => 403 ) );
			}

			$visited   = array();
			$candidate = $parent_id;
			for ( $depth = 0; $candidate > 0 && $depth < 256; $depth++ ) {
				if ( $candidate === $item_id || isset( $visited[ $candidate ] ) ) {
					return new WP_Error( 'rest_parent_cycle', __( 'The selected parent would create a circular item hierarchy.', 'free-library' ), array( 'status' => 409 ) );
				}
				$visited[ $candidate ] = true;
				$candidate             = (int) $wpdb->get_var(
					$wpdb->prepare(
						'SELECT parent_id FROM %i WHERE id = %d',
						$items_table,
						$candidate
					)
				);
			}
			if ( $candidate > 0 ) {
				return new WP_Error( 'rest_parent_depth_exceeded', __( 'The selected item hierarchy is too deep.', 'free-library' ), array( 'status' => 409 ) );
			}
		}

		if ( $translation_of_id > 0 ) {
			$translation_target    = null;
			$source_read_succeeded = $this->checked_database_call(
				static function () use ( $wpdb, $items_table, $translation_of_id ) {
					return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $items_table, $translation_of_id ) );
				},
				$translation_target
			);
			if ( ! $source_read_succeeded ) {
				return $this->relationship_failure( 'save' );
			}
			if ( ! $translation_target || Free_Library_Policy_Service::conceals_item( $translation_target ) ) {
				return new WP_Error( 'rest_translation_not_found', __( 'The selected translation source does not exist.', 'free-library' ), array( 'status' => 400 ) );
			}
			if ( $translation_of_id === $item_id ) {
				return new WP_Error( 'rest_translation_self', __( 'An item cannot be a translation of itself.', 'free-library' ), array( 'status' => 409 ) );
			}
			if ( ! $this->translation_source_row_is_valid( $translation_target, $translation_of_id ) ) {
				return $this->relationship_failure( 'save' );
			}
			// A translation source needs readable metadata, not edit rights:
			// the directed relation only mutates the owned item and never the
			// source record.
			$metadata_readable = null;
			$policy_probe      = null;
			$policy_checked    = $this->checked_database_call(
				function () use ( $translation_target, &$metadata_readable ) {
					$metadata_readable = $this->translation_source_metadata_readable( $translation_target );
					return true;
				},
				$policy_probe
			);
			if ( ! $policy_checked ) {
				return $this->relationship_failure( 'save' );
			}
			if ( true !== $metadata_readable ) {
				return new WP_Error( 'rest_translation_forbidden', __( 'The selected translation source is not available to you.', 'free-library' ), array( 'status' => 403 ) );
			}
		}
		return true;
	}

	/**
	 * Check source metadata readability without requiring source edit rights.
	 *
	 * @param object $translation_target Admitted stored source row.
	 * @return bool Whether the current principal can read its metadata.
	 */
	private function translation_source_metadata_readable( $translation_target ): bool {
		if ( ! class_exists( 'Free_Library_Policy_Service' ) ) {
			return false;
		}
		$decision = Free_Library_Policy_Service::decide_item_metadata_view( $translation_target );
		return array_key_exists( 'allowed', $decision ) && true === $decision['allowed'];
	}

	/**
	 * Validate the full stored source row before using its policy fields.
	 *
	 * @param mixed $source_row Stored source row.
	 * @param int   $source_id  Expected source ID.
	 * @return bool
	 */
	private function translation_source_row_is_valid( $source_row, $source_id ) {
		if ( ! is_object( $source_row ) ) {
			return false;
		}
		foreach ( array( 'id', 'author_id', 'visibility', 'access_level', 'sharing_token', 'extra_data', 'translation_group_id' ) as $field ) {
			if ( ! property_exists( $source_row, $field ) ) {
				return false;
			}
		}
		if ( ! $this->translation_source_positive_integer( $source_row->id ) || (int) $source_row->id !== (int) $source_id ) {
			return false;
		}
		if ( ! $this->translation_source_nonnegative_integer( $source_row->author_id ) ) {
			return false;
		}
		if ( null !== $source_row->visibility && ! is_string( $source_row->visibility ) ) {
			return false;
		}
		if ( ! is_string( $source_row->access_level ) ) {
			return false;
		}
		if ( null !== $source_row->sharing_token && ! is_string( $source_row->sharing_token ) ) {
			return false;
		}
		if ( null !== $source_row->extra_data && ! is_string( $source_row->extra_data ) ) {
			return false;
		}
		return null === $source_row->translation_group_id || is_string( $source_row->translation_group_id );
	}

	/**
	 * Accept a positive SQL integer returned as an int or decimal string.
	 *
	 * @param mixed $value Stored ID.
	 * @return bool
	 */
	private function translation_source_positive_integer( $value ) {
		if ( is_int( $value ) ) {
			return $value > 0;
		}
		if ( ! is_string( $value ) || 1 !== preg_match( '/^[0-9]+$/D', $value ) ) {
			return false;
		}
		$digits = ltrim( $value, '0' );
		if ( '' === $digits ) {
			return false;
		}
		$maximum = (string) PHP_INT_MAX;
		return strlen( $digits ) < strlen( $maximum )
			|| ( strlen( $digits ) === strlen( $maximum ) && strcmp( $digits, $maximum ) <= 0 );
	}

	/**
	 * Accept a nonnegative SQL integer returned as an int or decimal string.
	 *
	 * @param mixed $value Stored author ID.
	 * @return bool
	 */
	private function translation_source_nonnegative_integer( $value ) {
		if ( is_int( $value ) ) {
			return $value >= 0;
		}
		if ( ! is_string( $value ) || 1 !== preg_match( '/^[0-9]+$/D', $value ) ) {
			return false;
		}
		$digits = ltrim( $value, '0' );
		if ( '' === $digits ) {
			return true;
		}
		$maximum = (string) PHP_INT_MAX;
		return strlen( $digits ) < strlen( $maximum )
			|| ( strlen( $digits ) === strlen( $maximum ) && strcmp( $digits, $maximum ) <= 0 );
	}

	/**
	 * Re-apply stored protected bibliography keys over a main-form
	 * extra_data payload. Best-effort by design: a merge failure must never
	 * break the unrelated item save, so the prepared payload is kept as-is.
	 *
	 * @param string|null $previous_raw Stored extra_data JSON (or null on create).
	 * @param string|null $prepared_json Prepared extra_data JSON (or null).
	 * @return string|null
	 */
	private function preserve_protected_bibliography_extra( $previous_raw, $prepared_json ) {
		if ( ! class_exists( 'Free_Library_Bibliography_Service' ) ) {
			return $prepared_json;
		}
		if ( null === $prepared_json && ( ! is_string( $previous_raw ) || '' === $previous_raw ) ) {
			return null;
		}
		$merged = Free_Library_Bibliography_Service::preserve_protected_extra( $previous_raw, $prepared_json );
		if ( ! is_wp_error( $merged ) ) {
			return $merged;
		}
		// A payload that cannot be merged must not cost what is stored. A stored
		// value that is damaged is replaced, without a statement from the payload.
		return is_array( json_decode( (string) $previous_raw, true ) )
			? $previous_raw
			: Free_Library_Bibliography_Service::preserve_protected_extra( null, $prepared_json );
	}

	/**
	 * Reuse attachment and temp-path admission with an optional checked row.
	 *
	 * @param mixed       $data Raw item payload.
	 * @param int         $item_id Existing item ID, when updating.
	 * @param object|null $existing_cover Already checked row when supplied.
	 * @return true|WP_Error Existing admission or finite refusal.
	 */
	private function validate_cover_claim( $data, $item_id = 0, $existing_cover = null ) {
		global $wpdb;
		if ( $item_id > 0 && func_num_args() < 3 ) {
			$items_table = Free_Library_Database::instance()->get_table_name( 'items' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Current attachment claim admission must read the target's current cover.
			$existing_cover = $wpdb->get_row(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE id = %d',
					$items_table,
					$item_id
				)
			);
		}
		$attachment_id          = (int) ( $data['thumbnail_id'] ?? ( $data['item_image_id'] ?? 0 ) );
		$is_existing_attachment = $existing_cover && (int) ( $existing_cover->thumbnail_id ?? 0 ) === $attachment_id;
		if ( $attachment_id > 0 && ! $is_existing_attachment && ! free_library_is_editor_or_admin() ) {
			if ( 'attachment' !== get_post_type( $attachment_id ) || (int) get_post_field( 'post_author', $attachment_id ) !== get_current_user_id() ) {
				return $this->attachment_cover_forbidden_error();
			}
		}

		$temp_path = trim( (string) ( $data['thumbnail_path'] ?? '' ) );
		if ( '' !== $temp_path ) {
			if ( $existing_cover && hash_equals( (string) $existing_cover->thumbnail_path, $temp_path ) ) {
				return true;
			}
			if ( ! preg_match( '#^(?:free-library/)?temp/[A-Za-z0-9._-]+\.(?:jpe?g|png|gif|webp)$#i', $temp_path ) ) {
				return new WP_Error( 'rest_cover_path_invalid', __( 'The selected cover is not a valid staged image.', 'free-library' ), array( 'status' => 400 ) );
			}
			if ( ! free_library_current_user_owns_temp_preview( $temp_path ) ) {
				return new WP_Error( 'rest_cover_path_forbidden', __( 'You may only use a staged cover generated by your upload.', 'free-library' ), array( 'status' => 403 ) );
			}
			if ( ! class_exists( 'Free_Library_Local_Storage' ) ) {
				require_once __DIR__ . '/class-free-library-local-storage.php';
			}
			$cover_storage             = new Free_Library_Local_Storage();
			$temp_path_exists          = $cover_storage->get_path( $temp_path );
			$protected_recovery_exists = $cover_storage->get_path( $this->staged_cover_recovery_reference( $temp_path ) );
			if ( ! $temp_path_exists && ! $protected_recovery_exists ) {
				return new WP_Error( 'rest_cover_path_missing', __( 'The selected staged cover no longer exists.', 'free-library' ), array( 'status' => 409 ) );
			}
		}
		return true;
	}

	/** Return the established finite attachment authority failure. */
	private function attachment_cover_forbidden_error(): WP_Error {
		return new WP_Error( 'rest_cover_attachment_forbidden', __( 'You may only use an attachment you uploaded as the item cover.', 'free-library' ), array( 'status' => 403 ) );
	}

	/**
	 * Resolve an item's type archetype from its raw taxonomy values.
	 *
	 * @param mixed $item_data Raw item data or child input.
	 * @return mixed Resolved archetype, raw taxonomy value, or finite error.
	 */
	private function resolve_archetype( $item_data ) {
		$taxonomies   = isset( $item_data['taxonomies'] ) ? $item_data['taxonomies'] : ( isset( $item_data['item_taxonomies'] ) ? $item_data['item_taxonomies'] : null );
		$type_term_id = 0;

		if ( $taxonomies && ! empty( $taxonomies[ FREE_LIBRARY_PREFIX . '_type' ] ) ) {
			$val          = $taxonomies[ FREE_LIBRARY_PREFIX . '_type' ];
			$type_term_id = is_array( $val ) ? $val[0] : $val;

			if ( ! is_numeric( $type_term_id ) ) {
				$type_result = $this->taxonomy_service->get_term_id_by_slug_result( $type_term_id );
				if ( $type_result['query_failed'] ) {
					return $this->taxonomy_database_error();
				}
				$type_term_id = $type_result['found'] ? $type_result['value'] : 0;
			}
		} elseif ( ! empty( $item_data['type_term_id'] ) ) {
			$type_term_id = intval( $item_data['type_term_id'] );
		} elseif ( ! empty( $item_data['type_slug'] ) ) {
			$type_result = $this->taxonomy_service->get_term_id_by_slug_result( $item_data['type_slug'] );
			if ( $type_result['query_failed'] ) {
				return $this->taxonomy_database_error();
			}
			$type_term_id = $type_result['found'] ? $type_result['value'] : 0;
		}

		if ( $type_term_id ) {
			$archetype_result = $this->taxonomy_service->get_term_archetype_result( $type_term_id );
			if ( $archetype_result['query_failed'] ) {
				return $this->taxonomy_database_error();
			}
			return $archetype_result['found'] ? $archetype_result['value'] : '';
		}
		return '';
	}

	/**
	 * Resolve a write payload's type slug before item persistence begins.
	 *
	 * @param array<array-key,mixed> $item_data Locally admitted item payload.
	 * @param mixed                  $internal_context Private operation context.
	 * @return array{provided:bool,from_slug:bool,term_id:int}|WP_Error Type selection or finite failure.
	 */
	private function resolve_type_term_for_write( $item_data, $internal_context = null ) {
		if ( $this->is_item_pdf_cover_context( $internal_context ) ) {
			return array(
				'provided'  => false,
				'from_slug' => false,
				'term_id'   => 0,
			);
		}
		if ( null !== $internal_context ) {
			$resolution = is_array( $internal_context ) && isset( $internal_context['taxonomy_resolution'] )
				? $internal_context['taxonomy_resolution']
				: null;
			$validated  = Free_Library_Item_Type_Proof::validate_context( $item_data, $resolution );
			if ( is_wp_error( $validated ) ) {
				return $validated;
			}
			return array(
				'provided'  => true,
				'from_slug' => false,
				'term_id'   => (int) $validated['term_id'],
			);
		}

		$taxonomy_key = FREE_LIBRARY_PREFIX . '_type';
		$taxonomies   = isset( $item_data['taxonomies'] )
			? $item_data['taxonomies']
			: ( isset( $item_data['item_taxonomies'] ) ? $item_data['item_taxonomies'] : array() );
		$provided     = false;
		$from_slug    = false;
		$raw_value    = null;

		if ( is_array( $taxonomies ) && ! empty( $taxonomies[ $taxonomy_key ] ) ) {
			$raw_value = is_array( $taxonomies[ $taxonomy_key ] )
				? ( $taxonomies[ $taxonomy_key ][0] ?? null )
				: $taxonomies[ $taxonomy_key ];
			$provided  = null !== $raw_value && '' !== (string) $raw_value;
		} elseif ( ! empty( $item_data['type_term_id'] ) ) {
			$raw_value = (int) $item_data['type_term_id'];
			$provided  = true;
		} elseif ( ! empty( $item_data['type_slug'] ) ) {
			$raw_value = $item_data['type_slug'];
			$provided  = true;
			$from_slug = true;
		}

		if ( ! $provided ) {
			return array(
				'provided'  => false,
				'from_slug' => false,
				'term_id'   => 0,
			);
		}

		if ( ! $from_slug && ! is_numeric( $raw_value ) ) {
			$from_slug = true;
		}
		if ( $from_slug ) {
			$type_result = $this->taxonomy_service->get_term_id_by_slug_result( $raw_value );
			if ( $type_result['query_failed'] ) {
				return $this->taxonomy_database_error();
			}

			return array(
				'provided'  => true,
				'from_slug' => true,
				'term_id'   => $type_result['found'] ? (int) $type_result['value'] : 0,
			);
		}

		return array(
			'provided'  => true,
			'from_slug' => false,
			'term_id'   => (int) $raw_value,
		);
	}

	/**
	 * Identify the exact private context used by the item PDF-cover service.
	 *
	 * @param mixed $internal_context Candidate private operation context.
	 * @return bool Whether the context has the exact constructed PDF-cover shape.
	 */
	private function is_item_pdf_cover_context( $internal_context ) {
		if ( ! is_array( $internal_context ) ) {
			return false;
		}
		$keys = array_keys( $internal_context );
		sort( $keys );
		return array( 'operation', 'source_fingerprint', 'version_id' ) === $keys
			&& 'item_pdf_cover' === ( $internal_context['operation'] ?? '' )
			&& is_string( $internal_context['source_fingerprint'] ?? null )
			&& 1 === preg_match( '/^[a-f0-9]{64}$/', $internal_context['source_fingerprint'] )
			&& is_int( $internal_context['version_id'] ?? null )
			&& $internal_context['version_id'] > 0;
	}

	/**
	 * Lock and reauthenticate the rendered PDF source inside the item-CAS
	 * transaction. The version row is deliberately locked before the item row
	 * so deletion cannot detach it between rendering and cover attachment.
	 *
	 * @param int                                                              $item_id Existing item identity.
	 * @param array{operation:string,source_fingerprint:string,version_id:int} $internal_context Constructed PDF-cover context.
	 * @return true|WP_Error Reauthenticated version or finite refusal.
	 */
	private function lock_item_pdf_cover_version( $item_id, $internal_context ) {
		global $wpdb;
		$version_id     = (int) $internal_context['version_id'];
		$versions_table = Free_Library_Database::instance()->get_table_name( 'item_versions' );
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier is canonical and the version ID is prepared.
		$version = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$versions_table} WHERE id = %d FOR UPDATE", $version_id ) );
		if ( ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'item_pdf_cover_version_check_failed', __( 'The PDF source could not be checked before attaching its cover.', 'free-library' ), array( 'status' => 503 ) );
		}
		$fingerprint = $version
			? Free_Library_Item_PDF_Cover_Service::version_source_fingerprint( $item_id, $version_id, $version )
			: '';
		if (
			! $version
			|| (int) ( $version->id ?? 0 ) !== $version_id
			|| (int) ( $version->item_id ?? 0 ) !== (int) $item_id
			|| ! hash_equals( (string) $internal_context['source_fingerprint'], $fingerprint )
		) {
			return new WP_Error( 'item_pdf_cover_version_changed', __( 'The PDF source changed while its cover was being generated.', 'free-library' ), array( 'status' => 409 ) );
		}
		return true;
	}

	/**
	 * Keep the internal PDF-cover writer incapable of carrying catalogue,
	 * relationship, version, or policy mutations alongside the staged image.
	 *
	 * @param mixed $data Decoded item-writer payload.
	 * @return true|WP_Error
	 */
	private function validate_item_pdf_cover_update_payload( $data ) {
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'item_pdf_cover_payload_invalid', __( 'The PDF cover write payload is invalid.', 'free-library' ), array( 'status' => 500 ) );
		}
		$keys = array_keys( $data );
		sort( $keys );
		if ( array( 'expected_revision', 'extra_data', 'thumbnail_path' ) !== $keys
			|| ! is_int( $data['expected_revision'] )
			|| $data['expected_revision'] < 1
			|| ! is_array( $data['extra_data'] )
			|| ! is_string( $data['thumbnail_path'] )
			|| 1 !== preg_match( '#^(?:free-library/)?temp/[A-Za-z0-9._-]+\.(?:jpe?g|png|gif|webp)$#i', str_replace( '\\', '/', trim( $data['thumbnail_path'] ) ) ) ) {
			return new WP_Error( 'item_pdf_cover_payload_invalid', __( 'The PDF cover write payload is invalid.', 'free-library' ), array( 'status' => 500 ) );
		}
		return true;
	}

	/**
	 * Return the generic, translated item-write taxonomy database error.
	 *
	 * @return WP_Error Redacted taxonomy lookup failure.
	 */
	private function taxonomy_database_error() {
		return Free_Library_Item_Type_Proof::database_error();
	}

	/**
	 * Create an item using an explicit server-owned secret-link policy.
	 *
	 * @param mixed $data Raw item input.
	 * @param mixed $internal_context Existing internal operation context.
	 * @param bool  $allow_secret_links Policy of the root; no link is made at creation.
	 * @return int|WP_Error
	 */
	public function create_item( $data, $internal_context = null, bool $allow_secret_links = true ) {
		$schema_error = $this->require_1_7_schema();
		if ( is_wp_error( $schema_error ) ) {
			return $schema_error;
		}
		$media_input = Free_Library_Item_Input::validate( $data );
		if ( is_wp_error( $media_input ) ) {
			return $media_input;
		}
		// Pre-process programmatic inputs (decodes entities/unicode escapes safely).
		$data                 = free_library_decode_input( $data );
		$recommendation_guard = Free_Library_Recommendations::validate_write( $data );
		if ( is_wp_error( $recommendation_guard ) ) {
			return $recommendation_guard;
		}

		// The private PDF-cover operation updates an existing item only.
		if ( $this->is_item_pdf_cover_context( $internal_context ) ) {
			return new WP_Error(
				'item_pdf_cover_payload_invalid',
				__( 'The PDF cover write payload is invalid.', 'free-library' ),
				array( 'status' => 500 )
			);
		}

		$type_resolution = $this->resolve_type_term_for_write( $data, $internal_context );
		if ( is_wp_error( $type_resolution ) ) {
			return $type_resolution;
		}

		$projection_guard = $this->assert_no_external_projection_claim( $data );
		if ( is_wp_error( $projection_guard ) ) {
			return $projection_guard;
		}

		$cover_path_guard = $this->assert_managed_cover_path_owned( $data );
		if ( is_wp_error( $cover_path_guard ) ) {
			return $cover_path_guard;
		}
		$cover_transaction_guard = $this->assert_cover_write_transaction_available( $data );
		if ( is_wp_error( $cover_transaction_guard ) ) {
			return $cover_transaction_guard;
		}

		// Resolve canonical Google Drive version claims before persistence.
		$structure_depth = $this->validate_structure_preprocessing_depth( $data );
		if ( is_wp_error( $structure_depth ) ) {
			return $structure_depth;
		}
		$data = $this->resolve_version_claims_in_payload( $data );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		return $this->save_item_logic( $data, $type_resolution, $internal_context, $allow_secret_links );
	}

	/**
	 * Create an item without making its folder at a storage provider.
	 *
	 * For an item whose files stay elsewhere and that is created inside the
	 * caller's transaction, where no outside call may be made.
	 *
	 * @param array<string,mixed> $data Raw item input, without a cover.
	 * @return int|WP_Error
	 */
	public function create_item_without_provider_folder( array $data ) {
		// Only drafts are made this way.
		$oldest_namesake               = $this->oldest_namesake;
		$this->oldest_namesake         = true;
		$this->without_provider_folder = true;
		try {
			return $this->create_item( $data );
		} finally {
			$this->without_provider_folder = false;
			$this->oldest_namesake         = $oldest_namesake;
		}
	}

	/**
	 * Ask, before anything is written, whether a new item may take an uploaded file.
	 *
	 * The writer asks the same while saving, which for some files is after the
	 * item row is there. This reads only.
	 *
	 * @param int  $version_id Uploaded file.
	 * @param bool $private    Whether the new item is private.
	 * @return array<string,mixed>|WP_Error The version row to give the writer, or its refusal.
	 */
	public function check_new_item_version( int $version_id, bool $private ): array|WP_Error {
		global $wpdb;
		$table = Free_Library_Database::instance()->get_table_name( 'item_versions' );
		$row   = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $version_id ) );
		if ( '' !== (string) $wpdb->last_error ) {
			return new WP_Error( 'staged_version_unavailable', __( 'The uploaded file could not be read.', 'free-library' ), array( 'status' => 503 ) );
		}
		if ( ! $row ) {
			return new WP_Error( 'media_version_not_found', __( 'The requested media version no longer exists.', 'free-library' ), array( 'status' => 404 ) );
		}
		$version = array(
			'id'             => (int) $row->id,
			'source_type'    => (string) $row->source_type,
			'version_role'   => 'main',
			'timeline_group' => 'original',
			'is_primary'     => 1,
		);
		if ( 'google_drive' === $version['source_type'] ) {
			$claimed = $this->resolve_claimed_gdrive_version( $version, 0 );
			if ( is_wp_error( $claimed ) ) {
				return $claimed;
			}
		}
		$allowed = $this->media_service->assert_staged_version_claimable( $row, $private );
		return is_wp_error( $allowed ) ? $allowed : $version;
	}

	/**
	 * Save metadata while preserving links unless server policy revokes them.
	 *
	 * @param int   $item_id Existing identity.
	 * @param mixed $data Raw item input.
	 * @param mixed $internal_context Existing internal operation context.
	 * @param bool  $allow_secret_links Whether this ordinary save may retain existing links.
	 * @return int|WP_Error
	 */
	public function update_item( $item_id, $data, $internal_context = null, bool $allow_secret_links = true ) {
		$schema_error = $this->require_1_7_schema();
		if ( is_wp_error( $schema_error ) ) {
			return $schema_error;
		}

		$existing_item = free_library_get_item_for_permissions( $item_id );
		$writable      = free_library_assert_item_library_writable( $existing_item ? $existing_item : $item_id );
		if ( is_wp_error( $writable ) ) {
			return $writable;
		}
		$hierarchy_authority = $this->assert_hierarchy_update_authority( $existing_item, $internal_context );
		if ( is_wp_error( $hierarchy_authority ) ) {
			return $hierarchy_authority;
		}
		// Private PDF-cover input retains its separate exact-field guard below.
		if ( ! $this->is_item_pdf_cover_context( $internal_context ) ) {
			$media_input = Free_Library_Item_Input::validate( $data );
			if ( is_wp_error( $media_input ) ) {
				return $media_input;
			}
		}

		// The private PDF-cover operation only touches its provenance key: its
		// extra_data is the stored row value and must keep its exact bytes.
		if ( ! $this->is_item_pdf_cover_context( $internal_context ) ) {
			$data = free_library_decode_input( $data );
		}
		$recommendation_guard = Free_Library_Recommendations::validate_write( $data, $existing_item );
		if ( is_wp_error( $recommendation_guard ) ) {
			return $recommendation_guard;
		}
		if ( $this->is_item_pdf_cover_context( $internal_context ) ) {
			$cover_payload = $this->validate_item_pdf_cover_update_payload( $data );
			if ( is_wp_error( $cover_payload ) ) {
				return $cover_payload;
			}
		}
		$type_resolution = $this->resolve_type_term_for_write( $data, $internal_context );
		if ( is_wp_error( $type_resolution ) ) {
			return $type_resolution;
		}
		$projection_guard = $this->assert_no_external_projection_claim( $data, $existing_item );
		if ( is_wp_error( $projection_guard ) ) {
			return $projection_guard;
		}

		$cover_path_guard = $this->assert_managed_cover_path_owned( $data, $existing_item );
		if ( is_wp_error( $cover_path_guard ) ) {
			return $cover_path_guard;
		}
		$cover_transaction_guard = $this->assert_cover_write_transaction_available( $data, $existing_item );
		if ( is_wp_error( $cover_transaction_guard ) ) {
			return $cover_transaction_guard;
		}

		$data['item_id'] = $item_id;

		$delete_ids = array_merge(
			(array) ( $data['delete_versions'] ?? array() ),
			array()
		);
		if ( ! empty( $delete_ids ) ) {
			$delete_guard = $this->media_service->assert_versions_deletable( $delete_ids, array( (int) $item_id ) );
			if ( is_wp_error( $delete_guard ) ) {
				return $delete_guard;
			}
		}

		// Resolve canonical Google Drive version claims before persistence.
		$structure_depth = $this->validate_structure_preprocessing_depth( $data );
		if ( is_wp_error( $structure_depth ) ) {
			return $structure_depth;
		}
		$data = $this->resolve_version_claims_in_payload( $data );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$storage_lock = Free_Library_Media_Storage_Migration::acquire_item_storage_lock( $item_id );
		if ( is_wp_error( $storage_lock ) ) {
			return $storage_lock;
		}
		try {
			$locked_item     = free_library_get_item_for_permissions( $item_id );
			$locked_writable = free_library_assert_item_library_writable( $locked_item ? $locked_item : $item_id );
			if ( is_wp_error( $locked_writable ) ) {
				return $locked_writable;
			}
			$hierarchy_authority = $this->assert_hierarchy_update_authority( $locked_item, $internal_context );
			if ( is_wp_error( $hierarchy_authority ) ) {
				return $hierarchy_authority;
			}
			$locked_projection_guard = $this->assert_no_external_projection_claim( $data, $locked_item );
			if ( is_wp_error( $locked_projection_guard ) ) {
				return $locked_projection_guard;
			}

			$locked_cover_path_guard = $this->assert_managed_cover_path_owned( $data, $locked_item );
			if ( is_wp_error( $locked_cover_path_guard ) ) {
				return $locked_cover_path_guard;
			}
			$locked_cover_transaction_guard = $this->assert_cover_write_transaction_available( $data, $locked_item );
			if ( is_wp_error( $locked_cover_transaction_guard ) ) {
				return $locked_cover_transaction_guard;
			}

			$requested_visibility = array_key_exists( 'visibility', $data )
				? sanitize_text_field( $data['visibility'] )
				: (string) ( $locked_item->visibility ?? 'public' );
			$candidate_versions   = array_merge( (array) ( $data['versions'] ?? array() ), array() );
			if ( 'private' === $requested_visibility && ! empty( $candidate_versions ) ) {
				$private_version_claims = $this->media_service->assert_private_version_claims_safe( $item_id, $candidate_versions );
				if ( is_wp_error( $private_version_claims ) ) {
					return $private_version_claims;
				}
			}
			$is_private_transition = 'private' !== (string) ( $locked_item->visibility ?? 'public' ) && 'private' === $requested_visibility;
			if ( $is_private_transition ) {
				$private_transition = Free_Library_Media_Storage_Migration::assert_private_transition_safe( $locked_item, $data );
				if ( is_wp_error( $private_transition ) ) {
					return $private_transition;
				}
			}
			return $this->save_item_logic( $data, $type_resolution, $internal_context, $allow_secret_links );
		} finally {
			Free_Library_Media_Storage_Migration::release_item_storage_lock( $item_id );
		}
	}

	/**
	 * Resolve the existing cover field precedence without persistence effects.
	 *
	 * @param mixed       $data Raw item payload.
	 * @param object|null $existing_item Existing item row, when updating.
	 * @return array{thumbnail_id:int,thumbnail_path:mixed} Effective cover fields.
	 */
	private function cover_input_for_write( $data, $existing_item = null ) {
		$cover = array(
			'thumbnail_id'   => isset( $data['thumbnail_id'] ) ? intval( $data['thumbnail_id'] ) : ( isset( $data['item_image_id'] ) ? intval( $data['item_image_id'] ) : 0 ),
			'thumbnail_path' => isset( $data['thumbnail_path'] ) ? sanitize_text_field( $data['thumbnail_path'] ) : ( $existing_item ? $existing_item->thumbnail_path : '' ),
		);
		if ( ! empty( $cover['thumbnail_path'] ) ) {
			$cover['thumbnail_id'] = 0;
		}
		return $cover;
	}

	/**
	 * Return the finite attachment staging failure without source details.
	 *
	 * @return WP_Error Selected cover copy failure.
	 */
	private function attachment_cover_copy_error(): WP_Error {
		return new WP_Error(
			'library_cover_migration_storage_failed',
			__( 'The selected cover image could not be copied into item storage.', 'free-library' ),
			array( 'status' => 500 )
		);
	}

	/**
	 * Turn an explicit attachment selector into the existing owned temp input.
	 *
	 * @param mixed       $data Raw item payload, returned unchanged when attachment staging is skipped.
	 * @param object|null $existing_item Already checked current item row.
	 * @return mixed Transformed payload, unchanged raw input, or a finite authority/storage failure.
	 */
	private function stage_attachment_cover_input( $data, $existing_item = null ) {
		$attachment_id = isset( $data['thumbnail_id'] ) ? intval( $data['thumbnail_id'] ) : ( isset( $data['item_image_id'] ) ? intval( $data['item_image_id'] ) : 0 );
		$cover         = $this->cover_input_for_write( $data, $existing_item );
		if ( $attachment_id <= 0 || $attachment_id !== (int) $cover['thumbnail_id'] ) {
			return $data;
		}
		$user_id = (int) get_current_user_id();
		if ( $user_id <= 0 || 'attachment' !== get_post_type( $attachment_id ) ) {
			return $this->attachment_cover_forbidden_error();
		}
		$claim = $this->validate_cover_claim( array( 'thumbnail_id' => $attachment_id ), (int) ( $existing_item->id ?? 0 ), $existing_item );
		if ( is_wp_error( $claim ) ) {
			return $claim;
		}
		$idle = $this->assert_cover_transaction_idle();
		if ( is_wp_error( $idle ) ) {
			return $idle;
		}
		$storage = null;
		$copy    = null;
		try {
			$file = get_attached_file( $attachment_id );
			if ( ! is_string( $file ) || '' === $file || ! is_file( $file ) || ! is_readable( $file ) ) {
				return $this->attachment_cover_copy_error();
			}
			$image      = wp_getimagesize( $file );
			$extensions = array(
				'image/jpeg' => 'jpg',
				'image/png'  => 'png',
				'image/gif'  => 'gif',
				'image/webp' => 'webp',
			);
			if ( ! is_array( $image ) || $image[0] <= 0 || $image[1] <= 0 || ! isset( $extensions[ $image['mime'] ] ) ) {
				return $this->attachment_cover_copy_error();
			}
			$nonce = wp_generate_password( 12, false, false );
			if ( 1 !== preg_match( '/^[A-Za-z0-9]{12}$/D', $nonce ) ) {
				return $this->attachment_cover_copy_error();
			}
			$name      = 'u' . $user_id . '-' . $nonce . '-cover.' . $extensions[ $image['mime'] ];
			$reference = 'free-library/temp/' . $name;
			if ( ! class_exists( 'Free_Library_Local_Storage' ) ) {
				require_once __DIR__ . '/class-free-library-local-storage.php';
			}
			$storage = new Free_Library_Local_Storage();
			$copy    = $storage->upload_file_with_ownership(
				array(
					'name'     => $name,
					'tmp_name' => $file,
					'type'     => $image['mime'],
				),
				'temp/',
				$name,
				'public'
			);
			if ( ! is_array( $copy ) || ! isset( $copy['reference'] ) || ! is_string( $copy['reference'] ) || ! hash_equals( $reference, $copy['reference'] ) || ! free_library_current_user_owns_temp_preview( $copy['reference'] ) ) {
				return $this->attachment_cover_copy_error();
			}
			$data['thumbnail_path']      = $reference;
			$data['thumbnail_id']        = 0;
			$data['thumbnail_gdrive_id'] = '';
			$data['og_thumbnail_id']     = 0;
			return $data;
		} catch ( Throwable $error ) {
			return $this->attachment_cover_copy_error();
		} finally {
			if ( $storage && is_array( $copy ) ) {
				try {
					$storage->release_upload_ownership( $copy );
				} catch ( Throwable $error ) {
					return $this->attachment_cover_copy_error();
				}
			}
		}
	}

	/**
	 * Admit a staged cover or the target's exact existing managed path.
	 *
	 * @param mixed       $data Raw item payload.
	 * @param object|null $existing_item Existing target item row, when updating.
	 * @return true|WP_Error Admission or finite path failure.
	 */
	private function assert_managed_cover_path_owned( $data, $existing_item = null ) {
		$cover = $this->cover_input_for_write( $data, $existing_item );
		$path  = $cover['thumbnail_path'];
		if ( empty( $path ) || ( $existing_item && ( $existing_item->thumbnail_path ?? '' ) === $path )
			|| 1 === preg_match( '#^(?:free-library/)?temp/[A-Za-z0-9._-]+\.(?:jpe?g|png|gif|webp)$#i', $path ) ) {
			return true;
		}
		return new WP_Error( 'rest_cover_path_invalid', __( 'The selected cover is not a valid staged image.', 'free-library' ), array( 'status' => 400 ) );
	}

	/**
	 * Admit only cover writes that can own their migration transaction.
	 *
	 * @param mixed       $data Raw item payload.
	 * @param object|null $existing_item Existing item row, when updating.
	 * @return true|WP_Error Admission or finite transaction failure.
	 */
	private function assert_cover_write_transaction_available( $data, $existing_item = null ) {
		$cover = $this->cover_input_for_write( $data, $existing_item );
		if ( ( ! empty( $cover['thumbnail_path'] ) && false !== strpos( $cover['thumbnail_path'], 'temp/' ) ) || $cover['thumbnail_id'] > 0 ) {
			return $this->assert_cover_transaction_idle();
		}
		return true;
	}

	/**
	 * Prove idle without taking ownership of a caller's transaction.
	 *
	 * @return true|WP_Error Idle or finite transaction failure.
	 */
	private function assert_cover_transaction_idle() {
		global $wpdb;
		try {
			$active = Free_Library_Transaction_State::is_active( $wpdb );
		} catch ( Throwable $error ) {
			$active = null;
		}
		if ( false === $active ) {
			return true;
		}
		return new WP_Error( 'library_cover_migration_transaction_failed', __( 'The cover migration transaction could not be started.', 'free-library' ), array( 'status' => 500 ) );
	}

	/**
	 * Refuse generic writes that claim an LMS-owned projection.
	 *
	 * The projection service persists those rows through its internal staged
	 * and promoted contract instead of the public write surface.
	 *
	 * @param mixed       $data Raw item payload.
	 * @param object|null $existing_item Existing stored item row, when present.
	 * @return true|WP_Error Admission or the established projection refusal.
	 */
	private function assert_no_external_projection_claim( $data, $existing_item = null ) {
		$existing_item = $existing_item ? (object) $existing_item : null;
		$lms_mode      = array_key_exists( 'lms_mode', $data )
			? ! empty( $data['lms_mode'] )
			: ( $existing_item ? ! empty( $existing_item->lms_mode ) : false );
		$extra_data    = array_key_exists( 'extra_data', $data )
			? $data['extra_data']
			: ( $existing_item->extra_data ?? null );

		return free_library_assert_item_library_writable(
			(object) array(
				'id'         => (int) ( $existing_item->id ?? 0 ),
				'lms_mode'   => $lms_mode ? 1 : 0,
				'extra_data' => $extra_data,
			)
		);
	}

	/**
	 * Prove the current principal may edit one existing normal hierarchy child.
	 *
	 * @param object|null $item Current stored child, never the submitted metadata.
	 * @return true|WP_Error Current authority or the existing finite child refusal.
	 */
	private function assert_hierarchy_child_editable( $item ) {
		try {
			$writable = free_library_assert_item_library_writable( $item );
			if ( is_wp_error( $writable ) ) {
				return $writable;
			}
			if ( true === free_library_user_can_edit_item( $item ) ) {
				return true;
			}
		} catch ( Throwable $error ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- Unavailable child authority must refuse without changing the item.
		}
		return new WP_Error( 'rest_invalid_child_item', __( 'You do not have permission to update this child item from the current parent.', 'free-library' ), array( 'status' => 403 ) );
	}

	/**
	 * Reprove the server-supplied hierarchy boundary around the storage lock.
	 *
	 * @param object|null $item Current stored child.
	 * @param mixed       $context Private caller context, not the REST payload.
	 * @return true|WP_Error Exact membership/current edit authority or refusal.
	 */
	private function assert_hierarchy_update_authority( $item, $context ) {
		if ( ! is_array( $context ) || ! array_key_exists( 'hierarchy_parent_id', $context ) ) {
			return true;
		}
		$parent_id = $context['hierarchy_parent_id'];
		if ( ! is_int( $parent_id ) || $parent_id < 1 || ! is_object( $item ) || (string) ( $item->parent_id ?? '' ) !== (string) $parent_id ) {
			return new WP_Error( 'rest_invalid_child_item', __( 'You do not have permission to update this child item from the current parent.', 'free-library' ), array( 'status' => 403 ) );
		}
		return $this->assert_hierarchy_child_editable( $item );
	}

	/**
	 * Guard recursive preprocessing against malformed or cyclic structures.
	 *
	 * @param mixed $item_data Candidate item payload.
	 * @param int   $depth Current recursive preprocessing depth.
	 * @param bool  $is_child Whether this payload is a structure child.
	 * @return true|WP_Error Admission or the established structure refusal.
	 */
	private function validate_structure_preprocessing_depth( $item_data, $depth = 0, $is_child = false ) {
		if ( ! is_array( $item_data ) ) {
			return true;
		}
		if ( $depth >= 256 ) {
			return new WP_Error( 'rest_structure_depth_exceeded', __( 'The selected item hierarchy is too deep.', 'free-library' ), array( 'status' => 409 ) );
		}
		$terminal_child = $is_child && $this->is_terminal_structure_child( $item_data );
		if ( $is_child ) {
			// One resolver: the canonical id wins over item_id, matching the
			// structure service and terminal detection.
			$child_id       = Free_Library_Item_Input::node_id( $item_data );
			$existing_child = $child_id > 0 ? free_library_get_item_for_permissions( $child_id ) : null;
			// A detach/delete is terminal: validate authority, not stale nested payloads.
			$recommendation_guard = Free_Library_Recommendations::validate_write( $terminal_child ? array() : $item_data, $existing_child );
			if ( is_wp_error( $recommendation_guard ) ) {
				return $recommendation_guard;
			}
			if ( $child_id > 0 ) {
				// Updates and terminal removals (detach/delete) share one
				// stored-child authority check; a parent edit right is not a
				// per-child edit right.
				$child_authority = $this->assert_hierarchy_child_editable( $existing_child );
				if ( is_wp_error( $child_authority ) ) {
					return $child_authority;
				}
			}
		}
		if ( $terminal_child ) {
			return true;
		}

		foreach ( array( 'structure', 'auxiliary', 'related_materials', 'children' ) as $group ) {
			if ( ! isset( $item_data[ $group ] ) || ! is_array( $item_data[ $group ] ) ) {
				continue;
			}
			foreach ( $item_data[ $group ] as $child ) {
				if ( ! is_array( $child ) ) {
					continue;
				}
				$result = $this->validate_structure_preprocessing_depth( $child, $depth + 1, true );
				if ( is_wp_error( $result ) ) {
					return $result;
				}
			}
		}
		return true;
	}

	/**
	 * Resolve claimed provider-backed versions through their canonical Library rows.
	 *
	 * Provider processing belongs to the staged upload endpoints, where the
	 * actor, row and provider object are bound before any external side effect.
	 * Item writes only claim those rows; they never process a raw Drive ID.
	 *
	 * @param mixed $item_data Raw item payload, preserved outside Drive claims.
	 * @param bool  $is_child Whether this payload is a structure child.
	 * @return mixed Payload with canonical claimed Drive versions or a finite failure.
	 */
	private function resolve_version_claims_in_payload( $item_data, $is_child = false ) {
		if ( $is_child && $this->is_terminal_structure_child( $item_data ) ) {
			return $item_data;
		}
		$target_item_id = absint( $item_data['item_id'] ?? ( $item_data['id'] ?? 0 ) );

		// Resolve Google Drive claims in this payload.
		if ( isset( $item_data['versions'] ) && is_array( $item_data['versions'] ) ) {
			foreach ( $item_data['versions'] as &$version ) {
				if ( isset( $version['source_type'] ) && 'google_drive' === $version['source_type'] ) {
					$resolved = $this->resolve_claimed_gdrive_version( $version, $target_item_id );
					if ( is_wp_error( $resolved ) ) {
						return $resolved;
					}
					$version = $resolved;
				}
			}
		}

		// Resolve claims recursively in the ordered item child groups.
		$child_groups = array( 'structure', 'auxiliary', 'related_materials', 'children' );
		foreach ( $child_groups as $group ) {
			if ( isset( $item_data[ $group ] ) && is_array( $item_data[ $group ] ) ) {
				foreach ( $item_data[ $group ] as &$child ) {
					// Resolve against the child's concrete item ID.
					$child = $this->resolve_version_claims_in_payload( $child, true );
					if ( is_wp_error( $child ) ) {
						return $child;
					}
				}
			}
		}

		return $item_data;
	}

	/**
	 * Determine whether an item payload describes a terminal structure child.
	 *
	 * @param mixed $item_data Candidate item payload.
	 * @return bool Whether the payload is a terminal child.
	 */
	private function is_terminal_structure_child( $item_data ) {
		if ( ! is_array( $item_data ) ) {
			return false;
		}
		$item_id = isset( $item_data['id'] ) ? (int) $item_data['id'] : ( isset( $item_data['item_id'] ) ? (int) $item_data['item_id'] : 0 );
		return $item_id > 0 && ( ( isset( $item_data['detach'] ) && '1' == $item_data['detach'] ) || ( isset( $item_data['delete'] ) && '1' == $item_data['delete'] ) );
	}

	/**
	 * Prove one required common cover write under the caller's existing boundary.
	 *
	 * @param mixed               $item_id Fixed positive native-integer item identity.
	 * @param array<string,mixed> $updates Canonical path tuple and optional PDF provenance bytes.
	 * @param bool                $allow_private_clear Admit only the explicit durable empty private tuple.
	 * @return true|WP_Error Exact current persisted tuple or the finite migration failure.
	 */
	private function persist_current_cover_tuple( $item_id, array $updates, $allow_private_clear = false ) {
		global $wpdb;
		$failure = new WP_Error( 'library_cover_migration_update_failed', __( 'The migrated cover could not be attached to the item.', 'free-library' ), array( 'status' => 500 ) );
		$fields  = array( 'thumbnail_path', 'og_image_path' );
		if ( ! is_int( $item_id ) || $item_id < 1 || array_diff( $fields, array_keys( $updates ) ) || array_diff( array_keys( $updates ), array_merge( $fields, array( 'extra_data' ) ) )
			|| ! is_string( $updates['thumbnail_path'] ) || ! is_string( $updates['og_image_path'] )
			|| ( ( '' === $updates['thumbnail_path'] || '' === $updates['og_image_path'] ) && ( ! $allow_private_clear || '' !== $updates['thumbnail_path'] || '' !== $updates['og_image_path'] ) )
			|| ( array_key_exists( 'extra_data', $updates ) && ! is_string( $updates['extra_data'] ) ) ) {
			return $failure;
		}
		$table    = Free_Library_Database::instance()->get_table_name( 'items' );
		$has_pdf  = array_key_exists( 'extra_data', $updates );
		$prepared = null;
		if ( ! $this->checked_cover_database_call(
			static function () use ( $wpdb, $table, $item_id, $updates, $has_pdf ) {
				if ( $has_pdf ) {
					return $wpdb->prepare( 'UPDATE %i SET thumbnail_path = %s, og_image_path = %s, extra_data = %s WHERE id = %d', $table, $updates['thumbnail_path'], $updates['og_image_path'], $updates['extra_data'], $item_id );
				}
				return $wpdb->prepare( 'UPDATE %i SET thumbnail_path = %s, og_image_path = %s WHERE id = %d', $table, $updates['thumbnail_path'], $updates['og_image_path'], $item_id );
			},
			$prepared
		) || ! is_string( $prepared ) || '' === $prepared ) {
			return $failure;
		}
		$updated = null;
		if ( ! $this->checked_cover_database_call(
			static function () use ( $wpdb, $prepared ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Required cover persistence uses the checked prepared fixed-target statement above.
				return $wpdb->query( $prepared );
			},
			$updated
		) || ! is_int( $updated ) || $updated < 0 || $updated > 1 ) {
			return $failure;
		}
		if ( ! $this->checked_cover_database_call(
			static function () use ( $wpdb, $table, $item_id ) {
				return $wpdb->prepare( 'SELECT id, thumbnail_path, og_image_path, extra_data FROM %i WHERE id = %d FOR UPDATE', $table, $item_id );
			},
			$prepared
		) || ! is_string( $prepared ) || '' === $prepared ) {
			return $failure;
		}
		$stored = null;
		if ( ! $this->checked_cover_database_call(
			static function () use ( $wpdb, $prepared ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Prove this exact current target and tuple using the checked prepared statement above, including zero-row writes.
				return $wpdb->get_row( $prepared );
			},
			$stored
		) ) {
			return $failure;
		}
		if ( ! $stored instanceof stdClass || stdClass::class !== get_class( $stored ) ) {
			return $failure;
		}
		if ( ! property_exists( $stored, 'extra_data' ) || ( null !== $stored->extra_data && ! is_string( $stored->extra_data ) ) ) {
			return $failure;
		}
		if ( ! $this->cover_database_id_matches( $stored->id ?? null, $item_id ) ) {
			return $failure;
		}
		foreach ( array( 'thumbnail_path', 'og_image_path' ) as $field ) {
			if ( ( $stored->{$field} ?? null ) !== $updates[ $field ] ) {
				return $failure;
			}
		}
		if ( $has_pdf && ( $stored->extra_data ?? null ) !== $updates['extra_data'] ) {
			return $failure;
		}
		return true;
	}

	/**
	 * Match a database identity without narrowing malformed or overflowing values.
	 *
	 * @param mixed $actual Database value.
	 * @param int   $expected Native expected identity.
	 * @return bool Whether the canonical database integer exactly matches.
	 */
	private function cover_database_id_matches( $actual, $expected ) {
		if ( is_int( $actual ) ) {
			return $actual === $expected;
		}
		if ( ! is_string( $actual ) || 1 !== preg_match( '/^(?:0|[1-9][0-9]*)$/D', $actual ) ) {
			return false;
		}
		$maximum = (string) PHP_INT_MAX;
		if ( strlen( $actual ) > strlen( $maximum ) || ( strlen( $actual ) === strlen( $maximum ) && strcmp( $actual, $maximum ) > 0 ) ) {
			return false;
		}
		return $actual === (string) $expected;
	}

	/**
	 * Contain cover database diagnostics and restore the caller's suppression.
	 *
	 * @param callable $call Finite cover database operation.
	 * @param mixed    $result Observed return value.
	 * @param-out mixed $result
	 * @phpstan-impure
	 * @return bool Whether the operation and exact diagnostic cell are clean.
	 */
	private function checked_cover_database_call( callable $call, &$result ) {
		global $wpdb;
		$result = null;
		try {
			$previous_suppression = $wpdb->suppress_errors( true );
			try {
				$wpdb->last_error = '';
				$result           = $call();
				$diagnostics      = get_object_vars( $wpdb );
				return false !== $result && array_key_exists( 'last_error', $diagnostics ) && is_string( $diagnostics['last_error'] ) && '' === $diagnostics['last_error'];
			} finally {
				$wpdb->suppress_errors( $previous_suppression );
			}
		} catch ( Throwable $error ) {
			return false;
		}
	}

	/**
	 * Read passive transaction state without taking ownership of unknown work.
	 *
	 * @return bool|null Exact active/idle or unknown state.
	 */
	private function attachment_cover_transaction_state() {
		global $wpdb;
		try {
			return Free_Library_Transaction_State::is_active( $wpdb );
		} catch ( Throwable $error ) {
			return null;
		}
	}

	/**
	 * Validate the current target identity and canonical cover fields.
	 *
	 * @param mixed $row Checked database row.
	 * @param int   $item_id Expected native target identity.
	 * @return bool Whether the tuple is complete and structurally valid.
	 */
	private function attachment_cover_row_valid( $row, $item_id ) {
		if ( ! $row instanceof stdClass || stdClass::class !== get_class( $row ) || ! $this->cover_database_id_matches( $row->id ?? null, $item_id ) ) {
			return false;
		}
		foreach ( array( 'thumbnail_path', 'og_image_path' ) as $field ) {
			if ( ! property_exists( $row, $field ) || ( null !== $row->{$field} && ! is_string( $row->{$field} ) ) ) {
				return false;
			}
		}
		if ( property_exists( $row, 'thumbnail_gdrive_id' ) && null !== $row->thumbnail_gdrive_id && ! is_string( $row->thumbnail_gdrive_id ) ) {
			return false;
		}
		foreach ( array( 'thumbnail_id', 'og_thumbnail_id' ) as $field ) {
			if ( ! property_exists( $row, $field ) ) {
				continue;
			}
			$value = $row->{$field};
			if ( null !== $value && ! ( is_int( $value ) && $value >= 0 ) && ! ( is_string( $value ) && 1 === preg_match( '/^[0-9]+$/D', $value ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Inspect only current persisted nonce references after proven owned failure.
	 *
	 * @param int    $item_id Target item that must still exist.
	 * @param string $nonce Unpredictable unpublished copy nonce.
	 * @param bool   $allow_missing_created_target Admit an absent target only after proved rollback of this save's new native item.
	 * @return bool Whether every fixed current-reference read proves absence.
	 */
	private function attachment_cover_copy_unreferenced( $item_id, $nonce, $allow_missing_created_target = false ) {
		global $wpdb;
		if ( false !== $this->attachment_cover_transaction_state() ) {
			return false;
		}
		$db    = Free_Library_Database::instance();
		$table = $db->get_table_name( 'items' );
		$row   = null;
		if ( ! $this->checked_cover_database_call(
			static function () use ( $wpdb, $table, $item_id ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This owned transaction/current reference proof requires uncached reads and controls on the current connection.
				return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d LIMIT 1', $table, $item_id ) );
			},
			$row
		) || ( null === $row ? ! $allow_missing_created_target : ! $this->attachment_cover_row_valid( $row, $item_id ) ) ) {
			return false;
		}
		foreach ( array( 'thumbnail_path', 'og_image_path', 'thumbnail_id', 'thumbnail_gdrive_id', 'og_thumbnail_id' ) as $field ) {
			if ( null !== $row && false !== strpos( (string) ( $row->{$field} ?? null ), $nonce ) ) {
				return false;
			}
		}
		$like    = '%' . $nonce . '%';
		$queries = array(
			static function () use ( $wpdb, $table, $like ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This owned transaction/current reference proof requires uncached reads and controls on the current connection.
				return $wpdb->get_results( $wpdb->prepare( "SELECT id FROM %i WHERE thumbnail_path LIKE %s OR og_image_path LIKE %s OR extra_data LIKE %s OR (extra_data IS NOT NULL AND extra_data <> '' AND CASE WHEN JSON_VALID(extra_data) THEN JSON_SEARCH(extra_data, 'one', %s) IS NOT NULL ELSE 1 END) LIMIT 1", $table, $like, $like, $like, $like ) );
			},
			static function () use ( $wpdb, $db, $like ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This owned transaction/current reference proof requires uncached reads and controls on the current connection.
				return $wpdb->get_results( $wpdb->prepare( 'SELECT id FROM %i WHERE photo_path LIKE %s OR og_photo_path LIKE %s LIMIT 1', $db->get_table_name( 'authors' ), $like, $like ) );
			},
			static function () use ( $wpdb, $db, $like ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This owned transaction/current reference proof requires uncached reads and controls on the current connection.
				return $wpdb->get_results( $wpdb->prepare( "SELECT id FROM %i WHERE source_value LIKE %s OR source_metadata LIKE %s OR (source_metadata IS NOT NULL AND source_metadata <> '' AND CASE WHEN JSON_VALID(source_metadata) THEN JSON_SEARCH(source_metadata, 'one', %s) IS NOT NULL ELSE 1 END) LIMIT 1", $db->get_table_name( 'item_versions' ), $like, $like, $like ) );
			},
		);
		foreach ( $queries as $query ) {
			$found = null;
			if ( ! $this->checked_cover_database_call( $query, $found ) || ! is_array( $found ) || array() !== $found ) {
				return false;
			}
		}
		$queue = null;
		if ( ! $this->checked_cover_database_call(
			static function () use ( $wpdb ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This owned transaction/current reference proof requires uncached reads and controls on the current connection.
				return $wpdb->get_results( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s LIMIT 1', $wpdb->options, 'free_library_cover_derivative_queue' ) );
			},
			$queue
		) || ! is_array( $queue ) || count( $queue ) > 1 ) {
			return false;
		}
		if ( $queue ) {
			$record = $queue[0];
			if ( ! $record instanceof stdClass || stdClass::class !== get_class( $record ) || ! isset( $record->option_value ) || ! is_string( $record->option_value ) || false !== strpos( $record->option_value, $nonce ) || ! is_serialized( $record->option_value ) ) {
				return false;
			}
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize, WordPress.PHP.NoSilencedErrors.Discouraged -- Inspect the raw current queue without cached options or object instantiation; malformed values retain the copy.
			$decoded = @unserialize(
				$record->option_value,
				array(
					'allowed_classes' => false,
					'max_depth'       => 32,
				)
			);
			$budget  = 1024;
			if ( ! is_array( $decoded ) || ! $this->attachment_cover_queue_value_safe( $decoded, $budget ) ) {
				return false;
			}
		}
		return false === $this->attachment_cover_transaction_state();
	}

	/**
	 * Conservatively admit bounded serialized queue arrays containing only scalar values.
	 *
	 * @param mixed $value Decoded queue value.
	 * @param int   $budget Remaining bounded entries.
	 * @param int   $depth Current nested depth.
	 * @return bool Whether the queue is known data without objects or excessive nesting.
	 */
	private function attachment_cover_queue_value_safe( $value, &$budget, $depth = 0 ) {
		if ( --$budget < 0 || $depth > 32 ) {
			return false;
		}
		if ( ! is_array( $value ) ) {
			return null === $value || is_scalar( $value );
		}
		foreach ( $value as $child ) {
			if ( ! $this->attachment_cover_queue_value_safe( $child, $budget, $depth + 1 ) ) {
				return false;
			}
		}
		return true;
	}
	/**
	 * Resolve one client version to an actor-authorized canonical Drive row.
	 *
	 * @param array<array-key,mixed> $version Admitted submitted version map.
	 * @param int                    $target_item_id Target item identity.
	 * @return array<array-key,mixed>|WP_Error Resolved version with extra keys retained, or refusal.
	 */
	private function resolve_claimed_gdrive_version( $version, $target_item_id ) {
		$version_id = absint( $version['id'] ?? 0 );
		if ( $version_id < 1 ) {
			return new WP_Error(
				'staged_version_required',
				__( 'Google Drive files must be uploaded and processed before they can be attached.', 'free-library' ),
				array( 'status' => 409 )
			);
		}

		global $wpdb;
		$versions_table = Free_Library_Database::instance()->get_table_name( 'item_versions' );
		$existing       = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE id = %d',
				$versions_table,
				$version_id
			)
		);
		if ( ! $existing || 'google_drive' !== (string) $existing->source_type ) {
			return new WP_Error( 'provider_claim_not_found', __( 'The claimed Google Drive upload was not found.', 'free-library' ), array( 'status' => 404 ) );
		}
		// An edition that waits to be published is saved with its item, and goes on waiting (ADR-0209).
		$state = (string) ( $existing->readiness_status ?? 'ready' );
		$waits = Free_Library_Derived_Editions::WAITING === $state && $target_item_id > 0 && (int) $existing->item_id === (int) $target_item_id;
		if ( 'ready' !== $state && ! $waits ) {
			return new WP_Error( 'provider_claim_not_ready', __( 'The claimed Google Drive upload is not ready.', 'free-library' ), array( 'status' => 409 ) );
		}

		$supplied_value = isset( $version['source_value'] ) ? (string) $version['source_value'] : '';
		if ( '' !== $supplied_value && ! hash_equals( (string) $existing->source_value, $supplied_value ) ) {
			return new WP_Error( 'provider_reference_mismatch', __( 'The provider object does not match the claimed Library version.', 'free-library' ), array( 'status' => 409 ) );
		}

		$existing_item_id = (int) $existing->item_id;
		$current_user_id  = get_current_user_id();
		if ( 0 === $existing_item_id ) {
			if ( (int) $existing->author_id !== $current_user_id && ! free_library_is_editor_or_admin() && ! $this->is_lms_staged_media_claim_allowed( $current_user_id ) ) {
				return new WP_Error( 'rest_forbidden_staged_version', __( 'You do not have permission to claim this staged file.', 'free-library' ), array( 'status' => 403 ) );
			}
		} elseif ( $target_item_id < 1 || $existing_item_id !== (int) $target_item_id ) {
			return new WP_Error( 'rest_forbidden_version_reference', __( 'This media version belongs to another item.', 'free-library' ), array( 'status' => 403 ) );
		}

		return array_merge(
			$version,
			array(
				'id'                => (int) $existing->id,
				'source_type'       => 'google_drive',
				'source_value'      => (string) $existing->source_value,
				'is_encrypted'      => (int) $existing->is_encrypted,
				'original_filename' => (string) $existing->original_filename,
				'file_type'         => (string) $existing->file_type,
				'readiness_status'  => (string) ( $existing->readiness_status ?? 'ready' ),
			)
		);
	}

	/**
	 * Check the finite LMS manager override without exposing its envelope.
	 *
	 * @param mixed $user_id Explicit WordPress principal.
	 * @return bool Whether the adapter grants this exact operation.
	 */
	private function is_lms_staged_media_claim_allowed( $user_id ): bool {
		if ( (int) $user_id < 1 || ! class_exists( 'Free_Library_LMS_Authoring_Adapter' ) ) {
			return false;
		}
		try {
			$decision = Free_Library_LMS_Authoring_Adapter::authorize_library_operation( 'lms_staged_media_claim', (int) $user_id );
		} catch ( Throwable $error ) {
			return false;
		}
		$keys = array_keys( $decision );
		sort( $keys );
		$expected = array( 'action', 'contract_version', 'decision', 'reason', 'source' );
		if ( $keys !== $expected ) {
			return false;
		}
		return 'allow' === $decision['decision']
			&& 'legacy_global_lms_authoring' === $decision['reason']
			&& 'lms_staged_media_claim' === $decision['action']
			&& 1 === $decision['contract_version']
			&& 'gateway' === ( $decision['source'] ?? null );
	}

	/**
	 * Complete only this call's staged transaction and held destination receipt.
	 *
	 * @param array<string,mixed>      $item_data_raw Existing full-save input.
	 * @param array<string,mixed>|null $type_resolution Existing resolved taxonomy.
	 * @param array<string,mixed>|null $internal_context Existing internal PDF-cover context.
	 * @param bool                     $allow_secret_links Server-owned policy for this root save.
	 * @return int|WP_Error Existing item identity or finite save failure.
	 * @throws Throwable For ordinary failures before a known item write.
	 */
	private function save_item_logic( $item_data_raw, $type_resolution = null, $internal_context = null, bool $allow_secret_links = true ) {
		global $wpdb;
		$staged      = array(
			'owned'               => false,
			'start_uncertain'     => false,
			'commit_attempted'    => false,
			'committed'           => false,
			'receipt'             => null,
			'storage'             => null,
			'target_id'           => 0,
			'created'             => false,
			'nonce'               => '',
			'author_failed'       => false,
			'primary_uncertain'   => false,
			'prior_cover_cleared' => false,
			'cache_attempted'     => false,
			'finalizers_complete' => false,
		);
		$result      = null;
		$rolled_back = false;
		$unverified  = false;
		try {
			$result = $this->save_item_logic_body( $item_data_raw, $type_resolution, $internal_context, $staged, $allow_secret_links );
		} catch ( Throwable $error ) {
			if ( ! $staged['owned'] && $staged['target_id'] < 1 ) {
				throw $error;
			}
			$result = $this->item_persistence_failure();
		} finally {
			if ( $staged['owned'] && ! $staged['committed'] && true === $this->attachment_cover_transaction_state() ) {
				$rollback_result = null;
				$rolled_back     = $this->checked_cover_database_call(
					static function () use ( $wpdb ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Complete only this call's proved active staged transaction on the current connection.
						return $wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
					},
					$rollback_result
				) && is_int( $rollback_result ) && $rollback_result >= 0 && $rollback_result <= 1 && false === $this->attachment_cover_transaction_state();
			}
			$unverified = ! $staged['committed'] && ( $staged['commit_attempted'] || $staged['start_uncertain'] || ( $staged['owned'] && ! $rolled_back ) );
			if ( $unverified && is_wp_error( $result ) && is_array( $result->get_error_data() ) ) {
				$result->add_data( array_merge( $result->get_error_data(), array( 'transaction_outcome' => 'unverified' ) ) );
			}
			if ( null !== $staged['receipt'] && null !== $staged['storage'] ) {
				try {
					if ( $rolled_back && ! $staged['commit_attempted'] && ! $staged['start_uncertain'] && '' !== $staged['nonce']
					&& isset( $staged['receipt']['reference'] ) && is_string( $staged['receipt']['reference'] )
					&& false !== strpos( basename( $staged['receipt']['reference'] ), $staged['nonce'] )
					&& $this->attachment_cover_copy_unreferenced( $staged['target_id'], $staged['nonce'], $staged['created'] ) ) {
						$staged['storage']->delete_owned_upload( $staged['receipt'] );
					}
				} catch ( Throwable $error ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- Uncertain reference or file identity retains the copy and original outcome.
					// Retain the destination and retry source on uncertain compensation.
				} finally {
					$staged['storage']->release_upload_ownership( $staged['receipt'] );
				}
			}
		}
		if ( is_wp_error( $result ) && ! $staged['finalizers_complete'] ) {
			if ( $staged['target_id'] > 0 ) {
				$result = $this->finish_failed_item_save(
					$result,
					$staged['target_id'],
					$this->is_item_pdf_cover_context( $internal_context ),
					$rolled_back && $staged['created'] && ! $staged['prior_cover_cleared'],
					$staged['cache_attempted']
				);
			} elseif ( $staged['owned'] || $unverified || $staged['primary_uncertain'] ) {
				$this->invalidate_failed_item_save_cache( $result, $staged['cache_attempted'] );
			}
		}
		// Required families may fail after primary or durable corrective writes.
		// A proved precommit rollback retains retry behavior, not a whole-form claim.
		if ( is_wp_error( $result ) && ( $staged['target_id'] > 0 || $staged['primary_uncertain'] )
			&& ( ! $staged['owned'] || ! $rolled_back || $staged['prior_cover_cleared'] || $unverified )
		) {
			$error_data = $result->get_error_data();
			if ( is_array( $error_data ) ) {
				// Keep a child/version/family item_id intact. Recovery belongs to
				// this form's root, and an unacknowledged create has no proved ID.
				$recovery_data = array(
					'recovery_item_id' => $staged['target_id'] > 0 ? $staged['target_id'] : null,
					'save_state'       => 'partial_or_unverified',
					'failed_step'      => $staged['author_failed'] ? 'authors' : 'save',
				);
				if ( $staged['author_failed'] && ! array_key_exists( 'item_id', $error_data ) ) {
					$recovery_data['item_id'] = $staged['target_id'];
				}
				$result->add_data( array_merge( $error_data, $recovery_data ) );
			}
		}
		return $result;
	}

	/**
	 * Finalize required privacy/cache effects after a failed save's owned closure.
	 *
	 * @param WP_Error $failure Original family failure, retained unchanged in precedence.
	 * @param int      $item_id Known existing or acknowledged new item identity.
	 * @param bool     $skip_activity Exact internal PDF-cover operation.
	 * @param bool     $expected_absence Proved rollback of this call's new item.
	 * @param bool     $cache_attempted Whether this save already attempted invalidation.
	 * @return WP_Error Original failure with finite uncertainty metadata when applicable.
	 */
	private function finish_failed_item_save( WP_Error $failure, int $item_id, bool $skip_activity, bool $expected_absence, bool &$cache_attempted ): WP_Error {
		$uncertainty = array();
		if ( ! $skip_activity ) {
			// A caller's active transaction or unknown closure cannot authorize
			// irreversible provider effects from an uncommitted view of the item.
			if ( false !== $this->attachment_cover_transaction_state() ) {
				$uncertainty['activity_cleanup'] = 'unverified';
			} else {
				$item = $this->read_failed_save_activity_item( $item_id );
				if ( false === $item || ( null === $item && ! $expected_absence ) ) {
					$uncertainty['activity_cleanup'] = 'unverified';
				} elseif ( null !== $item ) {
					try {
						$eligible = free_library_item_allows_public_activity( $item );
						$removed  = $eligible || true === Free_Library_Item_Activity_Adapter::remove_ineligible_item_activity(
							array(
								'component' => FREE_LIBRARY_PREFIX,
								'item_id'   => $item_id,
							)
						);
					} catch ( Throwable $error ) {
						$removed = false;
					}
					if ( true !== $removed ) {
						$uncertainty['activity_cleanup'] = 'unverified';
					}
				}
			}
		}
		$error_data = $failure->get_error_data();
		if ( is_array( $error_data ) && array() !== $uncertainty ) {
			$failure->add_data( array_merge( $error_data, $uncertainty ) );
		}
		$this->invalidate_failed_item_save_cache( $failure, $cache_attempted );
		return $failure;
	}

	/**
	 * Read complete activity inputs from the state remaining after owned closure.
	 *
	 * @param int $item_id Known existing or acknowledged new item identity.
	 * @return stdClass|false|null Valid current row, unavailable proof, or clean absence.
	 */
	private function read_failed_save_activity_item( int $item_id ) {
		global $wpdb;
		$item = null;
		if ( ! $this->checked_cover_database_call(
			static function () use ( $wpdb, $item_id ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Required failure finalization must inspect the current stored state, not request defaults or a cached preimage.
				return $wpdb->get_row( $wpdb->prepare( 'SELECT id, status, visibility, access_level, is_unlisted, lms_mode, extra_data FROM %i WHERE id = %d', $wpdb->prefix . FREE_LIBRARY_PREFIX . '_items', $item_id ) );
			},
			$item
		) ) {
			return false;
		}
		if ( null === $item ) {
			return null;
		}
		if ( ! $item instanceof stdClass || stdClass::class !== get_class( $item )
			|| ! isset( $item->id ) || ( ! is_int( $item->id ) && ! is_string( $item->id ) )
			|| (string) $item_id !== (string) $item->id
		) {
			return false;
		}
		foreach ( array( 'status', 'visibility', 'access_level' ) as $field ) {
			if ( ! property_exists( $item, $field ) || ! is_string( $item->{$field} ) ) {
				return false;
			}
		}
		if ( ! property_exists( $item, 'is_unlisted' ) || ! in_array( $item->is_unlisted, array( 0, 1, '0', '1', false, true ), true )
			|| ! property_exists( $item, 'lms_mode' ) || ! in_array( $item->lms_mode, array( null, 0, 1, '0', '1', false, true ), true )
			|| ! property_exists( $item, 'extra_data' ) || ( null !== $item->extra_data && ! is_string( $item->extra_data ) )
		) {
			return false;
		}
		if ( null !== $item->extra_data && '' !== $item->extra_data ) {
			$extra_data = json_decode( $item->extra_data );
			if ( JSON_ERROR_NONE !== json_last_error() || ( ! is_object( $extra_data ) && ! is_array( $extra_data ) ) ) {
				return false;
			}
		}
		return $item;
	}

	/**
	 * Attempt failure-path invalidation once, only with a proved idle connection.
	 *
	 * @param WP_Error $failure Original failure whose array metadata may be extended.
	 * @param bool     $attempted Whether this save already attempted invalidation.
	 * @return void
	 */
	private function invalidate_failed_item_save_cache( WP_Error $failure, bool &$attempted ): void {
		if ( $attempted ) {
			return;
		}
		$verified = false;
		if ( false === $this->attachment_cover_transaction_state() ) {
			$attempted = true;
			try {
				free_library_bump_public_cache_version();
				$verified = true;
			} catch ( Throwable $error ) {
				$verified = false;
			}
		}
		$error_data = $failure->get_error_data();
		if ( ! $verified && is_array( $error_data ) ) {
			$failure->add_data( array_merge( $error_data, array( 'cache_invalidation' => 'unverified' ) ) );
		}
	}

	/**
	 * Execute the existing ordered full-save body with operation-local staged state.
	 *
	 * @param array<string,mixed>      $item_data_raw Existing full-save input.
	 * @param array<string,mixed>|null $type_resolution Existing resolved taxonomy.
	 * @param array<string,mixed>|null $internal_context Existing internal PDF-cover context.
	 * @param array                    $staged Per-call staged transaction and held copy.
	 * @param bool                     $allow_secret_links Server-owned policy for this root save.
	 * @phpstan-param StagedCoverLifecycle $staged
	 * @phpstan-param-out StagedCoverLifecycle $staged
	 * @return int|WP_Error Existing item identity or finite save failure.
	 */
	private function save_item_logic_body( $item_data_raw, $type_resolution, $internal_context, array &$staged, bool $allow_secret_links ) {
		$input_validation = Free_Library_Item_Input::validate( $item_data_raw );
		if ( is_wp_error( $input_validation ) ) {
			return $input_validation;
		}
		$author_preflight = $this->preflight_author_selectors( $item_data_raw['authors'] ?? null );
		if ( is_wp_error( $author_preflight ) ) {
			return $author_preflight;
		}
		$name_preflight = $this->preflight_author_names( $item_data_raw );
		if ( is_wp_error( $name_preflight ) ) {
			return $name_preflight;
		}
		global $wpdb;
		$db_manager             = Free_Library_Database::instance();
		$items_table            = $db_manager->get_table_name( 'items' );
		$item_pdf_cover_context = $this->is_item_pdf_cover_context( $internal_context );

		$item_id       = isset( $item_data_raw['item_id'] ) ? intval( $item_data_raw['item_id'] ) : 0;
		$existing_item = null;

		// Asked here as well, because the parts that come with a work are saved
		// without a check of their own. They may name whoever stands on the whole.
		$told = $this->assert_authors_told( $item_data_raw['authors'] ?? null, $item_id, (int) ( $item_data_raw['parent_id'] ?? 0 ) );
		if ( is_wp_error( $told ) ) {
			return $told;
		}
		if ( $item_id > 0 ) {
			$existing_item_read = $this->checked_database_call(
				static function () use ( $wpdb, $items_table, $item_id ) {
					return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $items_table, $item_id ) );
				},
				$existing_item
			);
			if ( ! $existing_item_read ) {
				return $this->item_persistence_failure();
			}
			if ( null === $existing_item ) {
				return new WP_Error( 'rest_item_not_found', __( 'Invalid item ID for update.', 'free-library' ), array( 'status' => 404 ) );
			}
			$existing_id         = is_object( $existing_item ) && property_exists( $existing_item, 'id' ) ? $existing_item->id : null;
			$existing_id_matches = is_int( $existing_id )
				? $existing_id === $item_id
				// phpcs:ignore WordPress.PHP.YodaConditions.NotYoda -- Preserve the admitted item identity comparison and canonicalization order.
				: ( is_string( $existing_id ) && 1 === preg_match( '/^\d+$/D', $existing_id ) && (string) $item_id === ltrim( $existing_id, '0' ) );
			if ( ! is_object( $existing_item ) || ! $existing_id_matches ) {
				return $this->item_persistence_failure();
			}
			// phpcs:ignore WordPress.PHP.YodaConditions.NotYoda -- Preserve request revision admission before observing the current row revision.
			if ( isset( $item_data_raw['expected_revision'] ) && (int) $item_data_raw['expected_revision'] !== (int) ( $existing_item->content_revision ?? 1 ) ) {
				return new WP_Error(
					'item_revision_conflict',
					__( 'The item was changed by another editor.', 'free-library' ),
					array(
						'status'            => 409,
						'expected_revision' => (int) ( $existing_item->content_revision ?? 1 ),
					)
				);
			}
		}
		$retire_youtube_alias = false;
		if ( $existing_item && ! $item_pdf_cover_context ) {
			$youtube_retirement = new Free_Library_YouTube_Alias_Retirement();
			if ( ! property_exists( $existing_item, 'youtube_id' ) ) {
				$column_absent = $youtube_retirement->verify_column_absent( $item_id );
				if ( is_wp_error( $column_absent ) ) {
					return $column_absent;
				}
			} elseif ( null !== $existing_item->youtube_id && ! is_string( $existing_item->youtube_id ) ) {
				return new WP_Error( 'library_youtube_retirement_unavailable', __( "The item's legacy YouTube identity could not be verified.", 'free-library' ), array( 'status' => 500 ) );
			}
			if ( property_exists( $existing_item, 'youtube_id' ) && null !== $existing_item->youtube_id ) {
				$alias = $youtube_retirement->inspect( $item_id );
				if ( is_wp_error( $alias ) ) {
					return $alias;
				}
				if ( $alias !== $existing_item->youtube_id ) {
					return new WP_Error( 'library_youtube_retirement_unavailable', __( "The item's legacy YouTube identity could not be verified.", 'free-library' ), array( 'status' => 500 ) );
				}
				$retire_youtube_alias = true;
			}
		}
		$cover_path_guard = $this->assert_managed_cover_path_owned( $item_data_raw, $existing_item );
		if ( is_wp_error( $cover_path_guard ) ) {
			return $cover_path_guard;
		}
		$recommendation_guard = Free_Library_Recommendations::validate_write( $item_data_raw, $existing_item );
		if ( is_wp_error( $recommendation_guard ) ) {
			return $recommendation_guard;
		}
		$item_data_raw           = Free_Library_Recommendations::prepare_storage( $item_data_raw, $existing_item );
		$cover_transaction_guard = $this->assert_cover_write_transaction_available( $item_data_raw, $existing_item );
		if ( is_wp_error( $cover_transaction_guard ) ) {
			return $cover_transaction_guard;
		}
		$previous_youtube_id = null;
		if ( $existing_item && ! $item_pdf_cover_context ) {
			// Compare canonical media under the existing item storage lock,
			// before version changes; a stale compatibility column is not a source.
			$previous_youtube_rows = $this->read_canonical_youtube_rows( $item_id, false );
			if ( is_wp_error( $previous_youtube_rows ) ) {
				return $previous_youtube_rows;
			}
			$previous_youtube_id = $previous_youtube_rows ? reset( $previous_youtube_rows )->source_value : null;
		}
		$previous_item       = $existing_item ? clone $existing_item : null;
		$cover_claim_changed = false;
		$prepared_extra_data = isset( $item_data_raw['extra_data'] )
			? wp_json_encode( $item_data_raw['extra_data'] )
			: ( $previous_item ? ( $previous_item->extra_data ?? null ) : null );
		if ( class_exists( 'Free_Library_Periodical_Cover_Collage' ) ) {
			$cover_claim_changed = Free_Library_Periodical_Cover_Collage::cover_claim_changed( $item_data_raw, $previous_item );
			$prepared_extra_data = Free_Library_Periodical_Cover_Collage::prepare_extra_data_json( $item_data_raw, $previous_item, $cover_claim_changed );
		}

		// The main item form never manages bibliography; its extra_data blob
		// may be stale. Protected bibliography keys always survive a full
		// save from the stored row. PATCH bibliography is their only writer.
		$prepared_extra_data = $this->preserve_protected_bibliography_extra(
			$previous_item ? ( $previous_item->extra_data ?? null ) : null,
			$prepared_extra_data
		);
		if ( $previous_item && class_exists( 'Free_Library_Issues' ) ) {
			$prepared_extra_data = Free_Library_Issues::preserve_request_marker( $previous_item->extra_data ?? null, $prepared_extra_data );
		}

		$localization_service = new Free_Library_Localization_Service();
		$old_source_hash      = $existing_item ? $localization_service->get_source_hash( (array) $existing_item ) : '';

		// --- Data Extraction & Sanitization ---
		// Helper to check standard key first, then legacy key, then existing value
		$get_val = function ( $key, $legacy_key, $existing_field ) use ( $item_data_raw, $existing_item ) {
			if ( isset( $item_data_raw[ $key ] ) ) {
				return $item_data_raw[ $key ];
			}
			if ( null !== $legacy_key && isset( $item_data_raw[ $legacy_key ] ) ) {
				return $item_data_raw[ $legacy_key ];
			}
			if ( $existing_item && isset( $existing_item->$existing_field ) ) {
				return $existing_item->$existing_field;
			}
			return null;
		};

		$title       = sanitize_text_field( wp_unslash( $get_val( 'title', 'item_title', 'title' ) ) );
		if ( '' === trim( $title ) ) {
			return new WP_Error( 'rest_title_required', __( 'Title is required.', 'free-library' ), array( 'status' => 400 ) );
		}
		$description = wp_kses_post( wp_unslash( $get_val( 'description', 'item_description', 'description' ) ) );
		// Preserve the established create fallback, but distinguish an
		// omitted display date from an explicit canonical value on updates.
		// An explicit canonical value may clear or replace the
		// derived sort date; omission must never rewrite it.
		$date_display_supplied = array_key_exists( 'date_display', $item_data_raw );
		$date_display_value    = $get_val( 'date_display', null, 'date_display' );
		$parent_id             = intval( $get_val( 'parent_id', 'item_parent_id', 'parent_id' ) );
		// A supplied policy-bearing enum is admitted exactly; it never falls
		// through to a permissive default. Omitted fields keep stored state.
		$supplied_status = array_key_exists( 'status', $item_data_raw )
			? $item_data_raw['status']
			: ( array_key_exists( 'item_status', $item_data_raw ) ? $item_data_raw['item_status'] : null );
		if ( null !== $supplied_status && ( ! is_string( $supplied_status ) || ! in_array( $supplied_status, array( 'publish', 'draft', 'pending', 'private' ), true ) ) ) {
			return new WP_Error( 'rest_invalid_param', __( 'The item status is invalid.', 'free-library' ), array( 'status' => 400, 'field' => 'status' ) );
		}
		$status                = sanitize_key( $get_val( 'status', 'item_status', 'status' ) );
		// Default for new items.
		if ( ! $status ) {
			$status = 'publish';
		}

		$post_to_activity = false;
		if ( isset( $item_data_raw['post_to_activity'] ) ) {
			$post_to_activity = 1 == $item_data_raw['post_to_activity'];
		} elseif ( isset( $item_data_raw['item_buddypress_activity'] ) ) {
			$post_to_activity = 1 == $item_data_raw['item_buddypress_activity'];
		} elseif ( $existing_item ) {
			$post_to_activity = (bool) $existing_item->post_to_activity;
		}

		// Boolean fields.
		$is_recommendation = isset( $item_data_raw['is_recommendation'] ) ? ( 1 == $item_data_raw['is_recommendation'] ) : ( $existing_item ? (bool) $existing_item->is_recommendation : false );
		$is_unlisted       = isset( $item_data_raw['is_unlisted'] ) ? ( 1 == $item_data_raw['is_unlisted'] ) : ( $existing_item ? (bool) $existing_item->is_unlisted : false );
		$lms_mode          = isset( $item_data_raw['lms_mode'] ) ? ( 1 == $item_data_raw['lms_mode'] ) : ( $existing_item ? (bool) $existing_item->lms_mode : false );

		$supplied_access_level = array_key_exists( 'access_level', $item_data_raw ) ? $item_data_raw['access_level'] : null;
		if ( null !== $supplied_access_level && ( ! is_string( $supplied_access_level ) || ! in_array( $supplied_access_level, array( '', 'default', 'public', 'public_view_private_access', 'members_only' ), true ) ) ) {
			return new WP_Error( 'rest_invalid_param', __( 'The item visibility settings are invalid.', 'free-library' ), array( 'status' => 400, 'field' => 'access_level' ) );
		}
		$access_level = sanitize_text_field( $get_val( 'access_level', 'access_level', 'access_level' ) );
		if ( ! $access_level ) {
			$access_level = 'default';
		}

		$supplied_visibility = array_key_exists( 'visibility', $item_data_raw ) ? $item_data_raw['visibility'] : null;
		if ( null !== $supplied_visibility && ( ! is_string( $supplied_visibility ) || ! in_array( $supplied_visibility, array( 'public', 'private' ), true ) ) ) {
			return new WP_Error( 'rest_invalid_param', __( 'The item visibility settings are invalid.', 'free-library' ), array( 'status' => 400, 'field' => 'visibility' ) );
		}
		$visibility = sanitize_text_field( $get_val( 'visibility', 'visibility', 'visibility' ) );
		if ( ! $visibility ) {
			$visibility = 'public';
		}
		$whole = $existing_item ? null : Free_Library_Own_Works::as_whole( $parent_id );
		if ( is_wp_error( $whole ) ) {
			return $whole;
		}
		if ( null !== $whole ) {
			$visibility   = $whole['visibility'];
			$is_unlisted  = $whole['is_unlisted'];
			$access_level = $whole['access_level'];
		}

		$publication_stored = null;
		if ( $existing_item ) {
			$stored_status     = isset( $existing_item->status ) && is_scalar( $existing_item->status ) ? sanitize_key( (string) $existing_item->status ) : '';
			$stored_visibility = isset( $existing_item->visibility ) && is_scalar( $existing_item->visibility ) ? sanitize_text_field( (string) $existing_item->visibility ) : '';
			$stored_access     = isset( $existing_item->access_level ) && is_scalar( $existing_item->access_level ) ? sanitize_text_field( (string) $existing_item->access_level ) : '';
			$publication_stored = array(
				'status'            => '' === $stored_status ? 'publish' : $stored_status,
				'visibility'        => '' === $stored_visibility ? 'public' : $stored_visibility,
				'is_unlisted'       => ! empty( $existing_item->is_unlisted ),
				'access_level'      => '' === $stored_access ? 'default' : $stored_access,
				'lms_mode'          => ! empty( $existing_item->lms_mode ),
				'is_recommendation' => ! empty( $existing_item->is_recommendation ),
				'extra_data'        => $existing_item->extra_data ?? null,
			);
		}
		if ( $existing_item && $visibility !== $publication_stored['visibility'] ) {
			$settled = Free_Library_Own_Works::visibility_change( $existing_item );
			if ( is_wp_error( $settled ) ) {
				return $settled;
			}
		}
		$publication_guard = Free_Library_Policy_Service::assert_item_publication_write(
			array(
				'status'            => $status,
				'visibility'        => $visibility,
				'is_unlisted'       => $is_unlisted,
				'access_level'      => $access_level,
				'lms_mode'          => $lms_mode,
				'is_recommendation' => $is_recommendation ? 1 : 0,
				'extra_data'        => $prepared_extra_data,
			),
			$publication_stored,
			0
		);
		if ( is_wp_error( $publication_guard ) ) {
			return $publication_guard;
		}

		$item_data_raw = $this->stage_attachment_cover_input( $item_data_raw, $existing_item );
		if ( is_wp_error( $item_data_raw ) ) {
			return $item_data_raw;
		}

		// Resolve request aliases while inheriting only the canonical stored path.
		$cover              = $this->cover_input_for_write( $item_data_raw, $existing_item );
		$thumbnail_path_raw = $cover['thumbnail_path'];

		// A staged cover is not an item-owned storage reference yet. Keep it
		// out of the item row until the protected/public destination move has
		// succeeded below. Existing items retain a safe current cover during
		// the move; a new-item insert remains provisional until attachment.
		$is_staged_thumbnail_path = ! empty( $thumbnail_path_raw ) && false !== strpos( $thumbnail_path_raw, 'temp/' );

		// Do not carry an already-unsafe public cover forward on a private
		// item while attempting a replacement. This corrective clear is
		// intentionally durable even when the later staged move fails.
		if ( $is_staged_thumbnail_path && $existing_item && 'private' === $visibility ) {
			$existing_thumbnail_path  = (string) ( $existing_item->thumbnail_path ?? '' );
			$existing_og_image_path   = (string) ( $existing_item->og_image_path ?? '' );
			$existing_cover_is_unsafe = ( '' !== $existing_thumbnail_path && 0 !== strpos( $existing_thumbnail_path, 'protected-local://' ) )
				|| ( '' !== $existing_og_image_path && 0 !== strpos( $existing_og_image_path, 'protected-local://' ) );
			if ( $existing_cover_is_unsafe ) {
				$clear_guard = $this->assert_cover_transaction_idle();
				if ( is_wp_error( $clear_guard ) ) {
					return $clear_guard;
				}
				$unsafe_cover_cleared = $this->persist_current_cover_tuple(
					$item_id,
					array(
						'thumbnail_path' => '',
						'og_image_path'  => '',
					),
					true
				);
				if ( is_wp_error( $unsafe_cover_cleared ) ) {
					free_library_bump_public_cache_version();
					return new WP_Error( 'library_unsafe_cover_clear_failed', __( 'The unsafe existing cover could not be detached.', 'free-library' ), array( 'status' => 500 ) );
				}
				$staged['prior_cover_cleared'] = true;
				$staged['target_id']           = $item_id;
				$existing_item->thumbnail_path = '';
				$existing_item->og_image_path  = '';
			}
		}

		$persisted_thumbnail_path = $thumbnail_path_raw;
		if ( $is_staged_thumbnail_path ) {
			$persisted_thumbnail_path = $existing_item ? (string) ( $existing_item->thumbnail_path ?? '' ) : '';
		}

		// --- DB Insert/Update ---
		// Ordinary saves omit physical root source columns entirely. Explicit
		// maintenance owns their retirement; canonical media remains in versions.

		$data = array(
			'parent_id'         => $parent_id,
			'title'             => $title,
			'description'       => $description,
			'status'            => $status,
			'is_recommendation' => $is_recommendation ? 1 : 0,
			'is_unlisted'       => $is_unlisted ? 1 : 0,
			'lms_mode'          => $lms_mode ? 1 : 0,
			'access_level'      => $access_level,
			'visibility'        => $visibility,
			'post_to_activity'  => $post_to_activity ? 1 : 0,
			'date_modified'     => current_time( 'mysql' ),

			// phpcs:ignore Universal.Operators.DisallowShortTernary.Found -- Evaluate the sanitizer and its filter once at this exact payload field position.
			'youtube_privacy'   => sanitize_text_field( $get_val( 'youtube_privacy', 'item_youtube_privacy', 'youtube_privacy' ) ) ?: 'unlisted',
			'menu_order'        => intval( $get_val( 'menu_order', 'menu_order', 'menu_order' ) ),
			'thumbnail_path'    => $persisted_thumbnail_path,
			'submission_reason' => sanitize_textarea_field( wp_unslash( $get_val( 'submission_reason', 'submission_reason', 'submission_reason' ) ) ),

			'publisher'         => sanitize_text_field( $get_val( 'publisher', null, 'publisher' ) ),
			'container_title'   => sanitize_text_field( $get_val( 'container_title', null, 'container_title' ) ),
			'identifier_1'      => $this->normalize_standard_identifier( sanitize_text_field( $get_val( 'identifier_1', null, 'identifier_1' ) ) ),
			'identifier_2'      => $this->normalize_standard_identifier( sanitize_text_field( $get_val( 'identifier_2', null, 'identifier_2' ) ) ),
			'part_detail_1'     => sanitize_text_field( $get_val( 'part_detail_1', null, 'part_detail_1' ) ),
			'part_detail_2'     => sanitize_text_field( $get_val( 'part_detail_2', null, 'part_detail_2' ) ),
			'extent'            => sanitize_text_field( $get_val( 'extent', null, 'extent' ) ),
			'date_display'      => sanitize_text_field( $get_val( 'date_display', null, 'date_display' ) ),

			// Ordinary writes derive sorting from the display date. Cover-only
			// attachment preserves the exact existing catalogue sort value.
			'date_start'        => ( $item_pdf_cover_context && $existing_item )
				? ( $existing_item->date_start ?? null )
				: ( $existing_item && ! $date_display_supplied
					? ( $existing_item->date_start ?? null )
					: ( $date_display_supplied
						? ( $existing_item
							? free_library_parse_date_for_sql( $date_display_value )
							: ( ! empty( $date_display_value ) ? free_library_parse_date_for_sql( $date_display_value ) : current_time( 'mysql' ) ) )
						: current_time( 'mysql' ) ) ),
			'extra_data'        => $prepared_extra_data,
			'language_code'     => free_library_normalize_language_code( $get_val( 'language_code', 'language', 'language_code' ) ),
			'content_revision'  => $existing_item ? (int) ( $existing_item->content_revision ?? 1 ) + 1 : 1,
		);
		if ( ! $existing_item || ! $allow_secret_links ) {
			// Policy hardening may revoke; ordinary updates never replay a stale token.
			$data['sharing_token'] = null;
		}
		if (
			! $item_pdf_cover_context
			&& array_key_exists( 'date_end', $item_data_raw )
			&& null !== $item_data_raw['date_end']
		) {
			$date_end = Free_Library_Item_Input::normalize_date_end( $item_data_raw['date_end'] );
			if ( is_wp_error( $date_end ) ) {
				return $date_end;
			}
			$data['date_end'] = $date_end;
		}
		if ( $retire_youtube_alias ) {
			$data['youtube_id'] = null;
		}
		if ( $cover_claim_changed ) {
			// A manual cover change supersedes any generated pair. A staged
			// replacement attaches its new OG derivative later in the same
			// transaction; the old generated OG must not survive the claim.
			$data['og_image_path'] = '';
		}

		// Tags. One called "0" is a tag.
		$filled = static fn( string $tag ): bool => '' !== $tag;
		if ( isset( $item_data_raw['tags'] ) ) {
			$tags         = is_array( $item_data_raw['tags'] ) ? $item_data_raw['tags'] : explode( ',', $item_data_raw['tags'] );
			$data['tags'] = implode( ', ', array_filter( array_map( 'trim', array_map( 'sanitize_text_field', $tags ) ), $filled ) );
		} elseif ( isset( $item_data_raw['item_tags'] ) ) {
			$tags         = explode( ',', $item_data_raw['item_tags'] );
			$data['tags'] = implode( ', ', array_filter( array_map( 'trim', array_map( 'sanitize_text_field', $tags ) ), $filled ) );
		}

		if ( $is_staged_thumbnail_path ) {
			$cover_transaction_guard = $this->assert_cover_transaction_idle();
			if ( is_wp_error( $cover_transaction_guard ) ) {
				return $cover_transaction_guard;
			}
			$started                   = null;
			$start_ok                  = $this->checked_cover_database_call(
				static function () use ( $wpdb ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Begin only this save's just-proved idle staged boundary.
					return $wpdb->query( 'START TRANSACTION' );
				},
				$started
			) && is_int( $started ) && $started >= 0 && $started <= 1;
			$active                    = $this->attachment_cover_transaction_state();
			$staged['owned']           = true === $active;
			$staged['start_uncertain'] = null === $active;
			if ( ! $start_ok || true !== $active ) {
				return new WP_Error( 'library_cover_migration_transaction_failed', __( 'The cover migration transaction could not be started.', 'free-library' ), array( 'status' => 500 ) );
			}

			if ( $item_pdf_cover_context ) {
				$locked_cover_version = $this->lock_item_pdf_cover_version( $item_id, $internal_context );
				if ( is_wp_error( $locked_cover_version ) ) {
					return $locked_cover_version;
				}
			}
		}
		if ( $item_id > 0 ) {
			$where = array( 'id' => $item_id );
			if ( isset( $item_data_raw['expected_revision'] ) ) {
				$where['content_revision'] = (int) $item_data_raw['expected_revision'];
			}
			// The exact internal PDF-cover operation must not rewrite fields
			// merely because the generic item pipeline normalized them. Its
			// first transaction write is limited to revisioned provenance;
			// the final cover tuple is attached below in the same transaction.
			$persisted_data   = $item_pdf_cover_context
				? array_intersect_key(
					$data,
					array(
						'date_modified'    => true,
						'extra_data'       => true,
						'content_revision' => true,
					)
				)
				: $data;
			$updated          = null;
			$update_succeeded = $this->checked_database_call(
				static function () use ( $wpdb, $items_table, $persisted_data, $where ) {
					return $wpdb->update( $items_table, $persisted_data, $where );
				},
				$updated
			);
			if ( ! $update_succeeded ) {
				$staged['primary_uncertain'] = true;
				$staged['target_id']         = $item_id;
				return $this->item_persistence_failure();
			}
			if ( 0 === $updated ) {
				if ( ! isset( $item_data_raw['expected_revision'] ) ) {
					return $this->item_persistence_failure();
				}
				return new WP_Error( 'item_revision_conflict', __( 'The item was changed by another editor.', 'free-library' ), array( 'status' => 409 ) );
			}
			if ( 1 !== $updated ) {
				$staged['primary_uncertain'] = true;
				$staged['target_id']         = $item_id;
				return $this->item_persistence_failure();
			}
		} else {
			$data['author_id']    = get_current_user_id();
			$data['date_created'] = current_time( 'mysql' );

			// Slug generation.
			$slug_base = Free_Library_Own_Works::address( sanitize_title( $title ), $data['visibility'], 'work' );
			$slug      = $slug_base;
			$i         = 2;
			while ( true ) {
				$slug_collision_id     = null;
				$slug_lookup_succeeded = $this->checked_database_call(
					static function () use ( $wpdb, $items_table, $slug ) {
						return $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE slug = %s', $items_table, $slug ) );
					},
					$slug_collision_id
				);
				if ( ! $slug_lookup_succeeded ) {
					return $this->item_persistence_failure();
				}
				if ( null === $slug_collision_id ) {
					break;
				}

				$slug_collision_is_valid = is_int( $slug_collision_id )
					? $slug_collision_id > 0
					: ( is_string( $slug_collision_id ) && 1 === preg_match( '/^\d+$/D', $slug_collision_id ) && '' !== trim( $slug_collision_id, '0' ) );
				if ( ! $slug_collision_is_valid ) {
					return $this->item_persistence_failure();
				}
				$slug = $slug_base . '-' . ( $i++ );
			}
			$data['slug'] = $slug;

			// Do not mistake a previous query's insert_id for this create.
			$wpdb->insert_id  = 0;
			$insert_result    = null;
			$insert_succeeded = $this->checked_database_call(
				static function () use ( $wpdb, $items_table, $data ) {
					return $wpdb->insert( $items_table, $data );
				},
				$insert_result
			);
			$inserted_item_id = $insert_succeeded && 1 === $insert_result ? $this->current_inserted_item_id( $wpdb ) : null;
			if ( null === $inserted_item_id ) {
				$staged['primary_uncertain'] = true;
				return $this->item_persistence_failure();
			}
			$item_id           = $inserted_item_id;
			$staged['created'] = true;
		}

		$staged['target_id'] = $item_id;
		if ( $retire_youtube_alias ) {
			$retired = ( new Free_Library_YouTube_Alias_Retirement() )->verify_retired( $item_id );
			if ( is_wp_error( $retired ) ) {
				return $retired;
			}
		}

		$new_source_hash = $localization_service->get_source_hash(
			array(
				'id'            => $item_id,
				'language_code' => $data['language_code'],
				'title'         => $data['title'],
				'description'   => $data['description'],
			)
		);
		if ( $existing_item && ! $item_pdf_cover_context ) {
			$stale_result = $localization_service->mark_item_localizations_stale( $item_id, $old_source_hash, $new_source_hash );
			if ( is_wp_error( $stale_result ) ) {
				return $stale_result;
			}
		}
		if ( ! $existing_item ) {
			// A newly stored item has no earlier localization write to bring
			// its hash forward, so the row that created it stores it too.
			$stored_hash = $localization_service->write_item_source_hash(
				array(
					'id'            => $item_id,
					'language_code' => (string) $data['language_code'],
					'title'         => (string) $data['title'],
					'description'   => (string) $data['description'],
				)
			);
			if ( is_wp_error( $stored_hash ) ) {
				return $stored_hash;
			}
		}

		// Update parent sorting dates only when a child is created or reassigned.
		if ( $parent_id > 0 && ( ! $existing_item || intval( $existing_item->parent_id ) !== $parent_id ) ) {
			$parent_dates_result = $this->refresh_parent_sort_dates( $parent_id );
			if ( is_wp_error( $parent_dates_result ) ) {
				return $parent_dates_result;
			}
		}

		// Fetch final metadata needed for folder naming.
		$final_item      = null;
		$final_item_read = $this->checked_database_call(
			static function () use ( $wpdb, $items_table, $item_id ) {
				return $wpdb->get_row( $wpdb->prepare( 'SELECT title, item_author FROM %i WHERE id = %d', $items_table, $item_id ) );
			},
			$final_item
		);
		if ( ! $final_item_read
			|| ! is_object( $final_item )
			|| ! property_exists( $final_item, 'title' )
			|| ! is_string( $final_item->title )
			|| ! property_exists( $final_item, 'item_author' )
			|| ( null !== $final_item->item_author && ! is_string( $final_item->item_author ) )
		) {
			return $this->item_persistence_failure();
		}

		// Handle Translation Group.
		if ( ! empty( $item_data_raw['translation_of'] ) ) {
			$translation_group_result = $this->handle_translation_group( $item_id, intval( $item_data_raw['translation_of'] ) );
			if ( is_wp_error( $translation_group_result ) ) {
				return $translation_group_result;
			}
		}

		// --- Post-Save Handling ---

		// 1. Taxonomies
		$taxonomy_input_supplied = array_key_exists( 'taxonomies', $item_data_raw ) || array_key_exists( 'item_taxonomies', $item_data_raw );
		$taxonomies              = isset( $item_data_raw['taxonomies'] ) ? $item_data_raw['taxonomies'] : ( isset( $item_data_raw['item_taxonomies'] ) ? $item_data_raw['item_taxonomies'] : array() );

		// Merge type into taxonomies if not explicitly set.
		$taxonomy_key = FREE_LIBRARY_PREFIX . '_type';
		if ( is_array( $type_resolution ) && ! empty( $type_resolution['from_slug'] ) ) {
			// Normalize a slug supplied through either the direct or taxonomy
			// shape so the intended relationship is not lost to an integer cast.
			$taxonomies[ $taxonomy_key ] = (int) $type_resolution['term_id'];
		}
		if ( empty( $taxonomies[ $taxonomy_key ] ) ) {
			if ( ! empty( $item_data_raw['type_term_id'] ) ) {
				$taxonomies[ $taxonomy_key ] = intval( $item_data_raw['type_term_id'] );
			} elseif ( ! empty( $item_data_raw['type_slug'] ) ) {
				$type_id = is_array( $type_resolution ) && ! empty( $type_resolution['provided'] )
					? (int) $type_resolution['term_id']
					: 0;
				if ( $type_id ) {
					$taxonomies[ $taxonomy_key ] = $type_id;
				}
			}
		}

		$clear_all_taxonomies = $taxonomy_input_supplied && array() === $taxonomies;
		if ( ! empty( $taxonomies ) || $clear_all_taxonomies ) {
			$taxonomy_result = $this->save_taxonomies( $item_id, $taxonomies, $clear_all_taxonomies );
			if ( is_wp_error( $taxonomy_result ) ) {
				return $taxonomy_result;
			}
		}

		// 2. Authors
		if ( isset( $item_data_raw['authors'] ) ) {
			try {
				$author_result = $this->handle_authors( $item_id, $item_data_raw );
			} catch ( Throwable ) {
				$author_result = $this->relationship_failure( 'save' );
			}
			if ( is_wp_error( $author_result ) ) {
				$staged['author_failed'] = true;
				return $author_result;
			}
		}

		// --- Structured Local Storage for Covers ---
		$terms_table      = $db_manager->get_table_name( 'terms' );
		$rel_table        = $db_manager->get_table_name( 'term_relationships' );
		$type_slug_result = $this->resolve_saved_item_type_slug( $item_id, $terms_table, $rel_table );
		if ( is_wp_error( $type_slug_result ) ) {
			return $type_slug_result;
		}

		if ( ! class_exists( 'Free_Library_Local_Storage' ) ) {
			require_once __DIR__ . '/class-free-library-local-storage.php';
		}
		$local_storage         = new Free_Library_Local_Storage();
		$type_slug_for_folder  = $type_slug_result['found'] ? $type_slug_result['value'] : '';
		$local_folder_rel      = $local_storage->get_item_folder_path( $item_id, $final_item->title, $final_item->item_author, $type_slug_for_folder ? $type_slug_for_folder : '' );
		$cover_updates         = array();
		$cover_source_to_queue = '';

		// 1. Copy a Temp Preview Image to a unique item-owned destination.
		// Keep a retry source until the database transaction commits (moving
		// private retries behind the protected boundary first) so a failed
		// write never consumes the only copy or overwrites the old cover bytes.
		if ( $is_staged_thumbnail_path ) {
			$ext                       = pathinfo( $thumbnail_path_raw, PATHINFO_EXTENSION );
			$staged_source_reference   = $thumbnail_path_raw;
			$staged_recovery_reference = '';
			if ( 'private' === $visibility ) {
				$staged_recovery_reference = $this->staged_cover_recovery_reference( $thumbnail_path_raw );
				$recovery_path             = $local_storage->get_path( $staged_recovery_reference );
				if ( ! $recovery_path ) {
					/**
					 * A public storage lookup is overridable; the caller checks errors and empty results.
					 *
					 * @var mixed $public_source_path Storage lookup result.
					 */
					$public_source_path = $local_storage->get_path( $thumbnail_path_raw );
					if ( is_wp_error( $public_source_path ) || ! $public_source_path ) {
						return new WP_Error(
							'library_cover_migration_storage_failed',
							__( 'The staged cover could not be read from temporary storage.', 'free-library' ),
							array( 'status' => 500 )
						);
					}
					$recovery_name = basename( substr( $staged_recovery_reference, strlen( 'protected-local://' ) ) );
					$recovery_copy = $local_storage->upload_file(
						array(
							'name'     => $recovery_name,
							'tmp_name' => $public_source_path,
							'type'     => '',
						),
						'staged-covers/',
						$recovery_name,
						'private'
					);
					if ( is_wp_error( $recovery_copy ) || ! hash_equals( $staged_recovery_reference, (string) $recovery_copy ) ) {
						if ( ! is_wp_error( $recovery_copy ) ) {
							$local_storage->delete_file( $recovery_copy );
						}
						return new WP_Error(
							'library_cover_migration_storage_failed',
							__( 'The staged cover could not be secured for private storage.', 'free-library' ),
							array( 'status' => 500 )
						);
					}
					/**
					 * A public storage lookup is overridable; the caller checks errors and empty results.
					 *
					 * @var mixed $recovery_path Storage lookup result.
					 */
					$recovery_path = $local_storage->get_path( $staged_recovery_reference );
				}
				if ( is_wp_error( $recovery_path ) || ! $recovery_path ) {
					return new WP_Error(
						'library_cover_migration_storage_failed',
						__( 'The secured staged cover could not be verified.', 'free-library' ),
						array( 'status' => 500 )
					);
				}
				$public_staged_cleanup = $local_storage->delete_file( $thumbnail_path_raw );
				if ( is_wp_error( $public_staged_cleanup ) ) {
					return new WP_Error(
						'library_cover_public_stage_cleanup_failed',
						__( 'The public staged cover could not be removed before private attachment.', 'free-library' ),
						array( 'status' => 500 )
					);
				}
				$staged_source_reference = $staged_recovery_reference;
			}

			/**
			 * A public storage lookup is overridable; the caller checks errors and empty results.
			 *
			 * @var mixed $source_path Storage lookup result.
			 */
			$source_path = $local_storage->get_path( $staged_source_reference );
			if ( is_wp_error( $source_path ) || ! $source_path ) {
				return new WP_Error(
					'library_cover_migration_storage_failed',
					__( 'The staged cover could not be read from temporary storage.', 'free-library' ),
					array( 'status' => 500 )
				);
			}
			$staged['nonce'] = bin2hex( random_bytes( 16 ) );
			$target_name     = 'cover-' . $staged['nonce'] . '.' . $ext;
			$copy            = $local_storage->upload_file_with_ownership(
				array(
					'name'     => $target_name,
					'tmp_name' => $source_path,
					'type'     => '',
				),
				$local_folder_rel,
				$target_name,
				$visibility
			);
			if ( is_wp_error( $copy ) ) {
				return new WP_Error(
					'library_cover_migration_storage_failed',
					__( 'The staged cover could not be copied into item storage.', 'free-library' ),
					array( 'status' => 500 )
				);
			}
			$staged['receipt']               = $copy;
			$staged['storage']               = $local_storage;
			$moved                           = $copy['reference'];
			$fallback                        = Free_Library_Cover_Derivatives::build_fallback_paths( $moved );
			$cover_updates['thumbnail_path'] = $fallback['thumbnail_path'];
			$cover_updates['og_image_path']  = $fallback['og_image_path'];
			$cover_source_to_queue           = $moved;
		}

		if ( ! empty( $cover_updates ) ) {
			if ( $item_pdf_cover_context ) {
				$cover_extra        = isset( $item_data_raw['extra_data'] ) && is_array( $item_data_raw['extra_data'] )
					? $item_data_raw['extra_data']
					: array();
				$cover_marker       = $cover_extra[ Free_Library_Item_PDF_Cover_Service::PROVENANCE_KEY ] ?? null;
				$source_fingerprint = (string) $internal_context['source_fingerprint'];
				if ( ! is_array( $cover_marker ) || ! isset( $cover_marker['fingerprint'] ) || ! is_string( $cover_marker['fingerprint'] ) || ! hash_equals( $source_fingerprint, $cover_marker['fingerprint'] ) ) {
					return new WP_Error( 'item_pdf_cover_provenance_invalid', __( 'The generated cover provenance could not be bound safely.', 'free-library' ), array( 'status' => 500 ) );
				}
				// Bind the pending paths to the preserved compatibility values from the current locked item row.
				$prepared_cover_preimage = null;
				if ( ! $this->checked_cover_database_call(
					static function () use ( $wpdb, $items_table, $item_id ) {
						return $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d FOR UPDATE', $items_table, $item_id );
					},
					$prepared_cover_preimage
				) || ! is_string( $prepared_cover_preimage ) || '' === $prepared_cover_preimage ) {
					return new WP_Error( 'item_pdf_cover_provenance_invalid', __( 'The generated cover provenance could not be bound safely.', 'free-library' ), array( 'status' => 500 ) );
				}
				$current_cover_preimage = null;
				if ( ! $this->checked_cover_database_call(
					static function () use ( $wpdb, $prepared_cover_preimage ) {
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Read only the locked item preimage from the checked prepared statement above.
						return $wpdb->get_row( $prepared_cover_preimage );
					},
					$current_cover_preimage
				) || ! $current_cover_preimage instanceof stdClass || stdClass::class !== get_class( $current_cover_preimage )
					|| ! $this->cover_database_id_matches( $current_cover_preimage->id ?? null, $item_id ) ) {
					return new WP_Error( 'item_pdf_cover_provenance_invalid', __( 'The generated cover provenance could not be bound safely.', 'free-library' ), array( 'status' => 500 ) );
				}
				$cover_identity_input = array(
					'thumbnail_path'      => $cover_updates['thumbnail_path'],
					'thumbnail_id'        => $current_cover_preimage->thumbnail_id ?? 0,
					'thumbnail_gdrive_id' => $current_cover_preimage->thumbnail_gdrive_id ?? '',
					'og_image_path'       => $cover_updates['og_image_path'],
					'og_thumbnail_id'     => $current_cover_preimage->og_thumbnail_id ?? 0,
				);
				$cover_identity       = Free_Library_Item_PDF_Cover_Service::cover_identity_fingerprint( $cover_identity_input, $source_fingerprint );
				if ( '' === $cover_identity ) {
					return new WP_Error( 'item_pdf_cover_provenance_invalid', __( 'The generated cover provenance could not be bound safely.', 'free-library' ), array( 'status' => 500 ) );
				}
				$cover_marker['cover_identity']                                     = $cover_identity;
				$cover_extra[ Free_Library_Item_PDF_Cover_Service::PROVENANCE_KEY ] = $cover_marker;
				$cover_updates['extra_data']                                        = wp_json_encode( $cover_extra );
			}
			$cover_updated = $this->persist_current_cover_tuple( $item_id, $cover_updates );
			if ( is_wp_error( $cover_updated ) ) {
				return $cover_updated;
			}
			$data = array_merge( $data, $cover_updates );

			if ( $staged['owned'] ) {
				$staged['commit_attempted'] = true;
				$committed                  = null;
				if ( ! $this->checked_cover_database_call(
					static function () use ( $wpdb ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Commit only this save's staged boundary without inherited chaining or release.
						return $wpdb->query( 'COMMIT AND NO CHAIN NO RELEASE' );
					},
					$committed
				) || ! is_int( $committed ) || $committed < 0 || $committed > 1 || false !== $this->attachment_cover_transaction_state() ) {
					return new WP_Error( 'library_cover_migration_commit_failed', __( 'The cover migration could not be committed.', 'free-library' ), array( 'status' => 500 ) );
				}
				$staged['owned']     = false;
				$staged['committed'] = true;
				try {
					$staged_cover_cleanup = $local_storage->delete_file( $staged_source_reference );
					if ( is_wp_error( $staged_cover_cleanup ) ) {
                        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Finite deferred staged-source cleanup diagnostic after proved commit.
						error_log( 'Free Library staged cover cleanup deferred.' );
					}
				} catch ( Throwable $error ) {
                    // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Finite deferred staged-source cleanup diagnostic after proved commit.
					error_log( 'Free Library staged cover cleanup deferred.' );
				}
			}
			if ( ! empty( $cover_source_to_queue ) ) {
				try {
					$queued = Free_Library_Cover_Derivatives::queue_item_cover( $item_id, $cover_source_to_queue, 'item_saved', true );
					if ( is_wp_error( $queued ) ) {
                        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Optional derivative dispatch failure has no raw provider diagnostic.
						error_log( 'Free Library cover derivative follow-up deferred.' );
					}
				} catch ( Throwable $error ) {
                    // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Optional derivative dispatch failure has no raw provider diagnostic.
					error_log( 'Free Library cover derivative follow-up deferred.' );
				}
			}
		}
		// GDrive Logic for Main Item.
		$gdrive_api        = ! $item_pdf_cover_context && ! $this->without_provider_folder && class_exists( 'Free_Library_Google_Drive_API' ) ? Free_Library_Google_Drive_API::instance() : null;
		$item_subfolder_id = null;
		if ( $gdrive_api && $gdrive_api->is_authorized() ) {
			$type_term_slug_check = $type_slug_for_folder;

			$item_subfolder_id = $this->media_service->resolve_item_folder( $item_id, $title, $type_term_slug_check, $parent_id );
			if ( is_wp_error( $item_subfolder_id ) ) {
				if ( 'free_library_taxonomy_resolution_failed' === $item_subfolder_id->get_error_code() ) {
					return $item_subfolder_id;
				}
				$item_subfolder_id = null;
			}
		}

		// 3. Canonical Versions (Media)
		$versions_input = isset( $item_data_raw['versions'] ) ? $item_data_raw['versions'] : array();

		if ( ! empty( $versions_input ) || isset( $item_data_raw['delete_versions'] ) ) {
			/**
			 * The public media service result is overridable; retain caller error and completion checks.
			 *
			 * @var mixed $save_versions_result Media service result.
			 */
			$save_versions_result = $this->media_service->save_versions( $item_id, $versions_input, $gdrive_api, $item_subfolder_id );
			if ( true !== $save_versions_result ) {
				// Earlier item metadata may already have persisted.
				if ( is_wp_error( $save_versions_result ) ) {
					return $save_versions_result;
				}
				return new WP_Error(
					'media_version_save_failed',
					__( 'The media version could not be saved.', 'free-library' ),
					array(
						'status'  => 500,
						'item_id' => (int) $item_id,
					)
				);
			}

			// Handle explicit canonical version deletions.
			$ids_to_delete = array();
			if ( ! empty( $item_data_raw['delete_versions'] ) ) {
				$ids_to_delete = array_merge( $ids_to_delete, $item_data_raw['delete_versions'] );
			}

			if ( ! empty( $ids_to_delete ) ) {
				$delete_result = $this->media_service->delete_versions( $ids_to_delete, $item_id );
				if ( true !== $delete_result ) {
					return is_wp_error( $delete_result ) ? $delete_result : $this->media_compatibility_failure( $item_id );
				}
			}
		}

		if ( $item_pdf_cover_context ) {
			// Cover-only saves do not read media or schedule subtitle work.
			$current_youtube_id = null;
		} else {
			$current_youtube_rows = $this->read_canonical_youtube_rows( $item_id, true );
			if ( is_wp_error( $current_youtube_rows ) ) {
				return $current_youtube_rows;
			}
			$current_youtube_id = $current_youtube_rows ? reset( $current_youtube_rows )->source_value : null;
		}

		// 5. Structure (Structure / Auxiliary / Related Materials / References)
		$structure_update = array();
		$children         = array();

		if ( isset( $item_data_raw['structure'] ) && is_array( $item_data_raw['structure'] ) ) {
			$children = array_merge( $children, $item_data_raw['structure'] );
		}
		if ( isset( $item_data_raw['auxiliary'] ) && is_array( $item_data_raw['auxiliary'] ) ) {
			$children = array_merge( $children, $item_data_raw['auxiliary'] );
		}
		// Legacy support.
		if ( isset( $item_data_raw['related_materials'] ) && is_array( $item_data_raw['related_materials'] ) ) {
			$children = array_merge( $children, $item_data_raw['related_materials'] );
		}
		if ( isset( $item_data_raw['children'] ) && is_array( $item_data_raw['children'] ) ) {
			$children = array_merge( $children, $item_data_raw['children'] );
		}

		if ( ! empty( $children ) ) {
			$structure_update['children'] = $children;
		}

		if ( isset( $item_data_raw['references'] ) ) {
			$structure_update['references'] = $item_data_raw['references'];
		}

		if ( array_key_exists( 'reference_additions', $item_data_raw ) ) {
			$structure_update['reference_additions'] = $item_data_raw['reference_additions'];
		}

		if ( ! empty( $structure_update ) ) {
			$structure_context = array(
				'gdrive_api'       => $gdrive_api,
				'parent_folder_id' => $item_subfolder_id, // Pass the folder we just resolved/created.
				'lms_mode'         => $lms_mode,
				'write_service'    => $this,
			);
			if ( is_array( $internal_context ) && isset( $internal_context['taxonomy_resolution'] ) && is_array( $internal_context['taxonomy_resolution'] ) ) {
				$resolution_node                          = $internal_context['taxonomy_resolution'];
				$structure_context['taxonomy_resolution'] = array(
					'version'  => 1,
					'path'     => $resolution_node['path'],
					'children' => $resolution_node['children'],
				);
			}
			$structure_result = $this->structure_service->update_structure( $item_id, $structure_update, $structure_context );

			if ( is_wp_error( $structure_result ) ) {
				return $structure_result;
			}
		}

		// 6. Collections
		$collections = isset( $item_data_raw['collections'] ) ? $item_data_raw['collections'] : ( isset( $item_data_raw['item_collections'] ) ? $item_data_raw['item_collections'] : null );
		if ( null !== $collections ) {
			$collection_result = $this->handle_collections( $item_id, $collections, $item_data_raw );
			if ( is_wp_error( $collection_result ) ) {
				return $collection_result;
			}
		}

		// Legacy Drive cover fields have no provider-ownership bit. Detach
		// them after migration, but never delete an unproven Drive object.

		// Schedule Subtitle Sync if needed.
		$should_sync_subtitles = false;
		if ( ! empty( $current_youtube_id ) ) {
			if ( ! $existing_item ) {
				$should_sync_subtitles = true;
			} else {
				if ( $previous_youtube_id !== $current_youtube_id ) {
					$should_sync_subtitles = true;
				}

				// Check for subtitle/translation changes in versions.
				if ( ! empty( $versions_input ) ) {
					foreach ( $versions_input as $v ) {
						if ( 'youtube' === ( $v['source_type'] ?? '' )
							|| in_array( $v['version_role'] ?? '', array( 'subtitle', 'translated_document' ), true ) ) {
							$should_sync_subtitles = true;
							break;
						}
					}
				}

				if ( ! empty( $ids_to_delete ) ) {
					$should_sync_subtitles = true;
				}
			}
		}

		if ( $should_sync_subtitles ) {
			try {
				free_library_schedule_subtitle_sync( $item_id, 0, 15 );
			} catch ( Throwable $error ) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Optional subtitle scheduling has a finite diagnostic.
				error_log( 'Free Library subtitle sync follow-up deferred.' );
			}
		}

		// 7. Activity. Remove stale site-wide entries as soon as the item is
		// no longer safe for a public feed; the activity action itself may
		// contain the title, so render-time card filtering alone is not enough.
		$required_failure = null;
		if ( ! $item_pdf_cover_context ) {
			if ( ! free_library_item_allows_public_activity( $data ) ) {
				try {
					$activity_removed = Free_Library_Item_Activity_Adapter::remove_ineligible_item_activity(
						array(
							'component' => FREE_LIBRARY_PREFIX,
							'item_id'   => (int) $item_id,
						)
					);
				} catch ( Throwable $error ) {
					$activity_removed = false;
				}
				if ( true !== $activity_removed ) {
					$required_failure = new WP_Error(
						'item_activity_cleanup_failed',
						__( 'Public activity removal could not be verified.', 'free-library' ),
						array(
							'status'  => 500,
							'item_id' => (int) $item_id,
						)
					);
				}
			}
			// phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual, WordPress.PHP.YodaConditions.NotYoda -- Preserve the existing loose persisted-marker compatibility gate.
			if ( free_library_item_allows_public_activity( $data ) && $data['post_to_activity'] == 1 && function_exists( 'bp_activity_add' ) && function_exists( 'bp_core_get_userlink' ) ) {
				try {
					$this->_add_buddypress_activity( $item_id );
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Preserve the existing ordered legacy marker write after publication.
					$publication_marker_write = $wpdb->update( $items_table, array( 'post_to_activity' => 0 ), array( 'id' => $item_id ) );
					if ( ! is_int( $publication_marker_write ) || $publication_marker_write < 0 || $publication_marker_write > 1 ) {
						// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- An unknown legacy marker write is logged without retry or changing its result disposition.
						error_log( 'Free Library public activity follow-up deferred.' );
					}
				} catch ( Throwable $error ) {
                    // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Publication or marker uncertainty is recorded without retry or provider detail.
					error_log( 'Free Library public activity follow-up deferred.' );
				}
			}
		}

		$staged['cache_attempted'] = true;
		try {
			free_library_bump_public_cache_version();
		} catch ( Throwable $error ) {
			if ( is_wp_error( $required_failure ) ) {
				$required_failure->add_data( array_merge( $required_failure->get_error_data(), array( 'cache_invalidation' => 'unverified' ) ) );
			} else {
				$required_failure = new WP_Error(
					'item_cache_invalidation_failed',
					__( 'Public cache invalidation could not be completed.', 'free-library' ),
					array(
						'status'             => 500,
						'item_id'            => (int) $item_id,
						'cache_invalidation' => 'unverified',
					)
				);
			}
		}
		$staged['finalizers_complete'] = true;

		if ( class_exists( 'Free_Library_Periodical_Cover_Collage' ) ) {
			try {
				$collage_queued = Free_Library_Periodical_Cover_Collage::after_item_saved( $item_id, $previous_item );
				if ( is_wp_error( $collage_queued ) ) {
                    // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Optional collage failure has a finite diagnostic.
					error_log( 'Free Library periodical cover follow-up deferred.' );
				}
			} catch ( Throwable $error ) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Optional collage failure has a finite diagnostic.
				error_log( 'Free Library periodical cover follow-up deferred.' );
			}
		}

		return is_wp_error( $required_failure ) ? $required_failure : $item_id;
	}

	/**
	 * Resolve the saved relationship used by local and Drive folder naming.
	 *
	 * A null result is a clean absence and retains the historical singular
	 * fallback. Strict false or a nonempty wpdb error is a taxonomy failure and
	 * must stop before any local/provider side effect or cache success claim.
	 *
	 * @param int   $item_id Saved item identity.
	 * @param mixed $terms_table Resolved taxonomy table value.
	 * @param mixed $rel_table Resolved relationship table value.
	 * @return array{value:mixed,found:bool}|WP_Error Stored type result or finite failure.
	 */
	private function resolve_saved_item_type_slug( $item_id, $terms_table, $rel_table ) {
		global $wpdb;
		$value = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT t.slug
			 FROM %i t
			 JOIN %i r ON t.term_id = r.term_id
             WHERE r.item_id = %d AND t.taxonomy = 'type'
             LIMIT 1",
				$terms_table,
				$rel_table,
				$item_id
			)
		);
		if ( false === $value || ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'free_library_taxonomy_resolution_failed', __( 'The item type could not be resolved.', 'free-library' ), array( 'status' => 500 ) );
		}

		return array(
			'value' => $value,
			'found' => null !== $value,
		);
	}

	/**
	 * Check a raw provider value against the compatibility sentinel values.
	 *
	 * @param mixed $value Raw stored or submitted provider value.
	 * @return bool Whether the value is a usable scalar provider identifier.
	 */
	private function valid_provider_value( $value ) {
		if ( ! is_scalar( $value ) ) {
			return false;
		}
		$value = trim( (string) $value );
		return '' !== $value && ! in_array( strtolower( $value ), array( '0', 'null', 'undefined' ), true );
	}

	/**
	 * Build the finite failure for compatibility stages after primary persistence.
	 *
	 * @param mixed $item_id Item identity carried by the existing operation.
	 * @return WP_Error Compatibility persistence failure.
	 */
	private function media_compatibility_failure( $item_id ) {
		return new WP_Error(
			'media_compatibility_save_failed',
			__( 'The video attachment changes could not be saved.', 'free-library' ),
			array(
				'status'  => 500,
				'item_id' => (int) $item_id,
			)
		);
	}

	/**
	 * Observe the raw diagnostic on the exact connection used by an operation.
	 *
	 * @param wpdb $database Existing operation connection, including a captured owner.
	 * @phpstan-impure
	 * @return bool Whether the current diagnostic is exactly the empty string.
	 */
	private function database_diagnostic_is_clear( $database ): bool {
		return '' === $database->last_error;
	}

	/**
	 * Scope diagnostics for one canonical compatibility database operation.
	 *
	 * @param callable $operation Existing native operation.
	 * @param mixed    $item_id Owning item identity.
	 * @return mixed Operation result or the finite compatibility failure.
	 */
	private function checked_youtube_database_operation( $operation, $item_id ) {
		global $wpdb;
		$previous_suppression = $wpdb->suppress_errors( true );
		try {
			$wpdb->last_error = '';
			$result           = $operation();
			if ( is_wp_error( $result ) || ! $this->database_diagnostic_is_clear( $wpdb ) ) {
				return $this->media_compatibility_failure( $item_id );
			}
			return $result;
		} catch ( Throwable $error ) {
			return $this->media_compatibility_failure( $item_id );
		} finally {
			$wpdb->suppress_errors( $previous_suppression );
		}
	}

	/**
	 * Check whether a raw value is a canonical positive database identity.
	 *
	 * @param mixed $value Candidate stored ID.
	 * @return bool Whether the value is a positive integer or canonical digit string.
	 */
	private function is_youtube_database_id( $value ) {
		return ( is_int( $value ) && $value > 0 )
			|| ( is_string( $value ) && preg_match( '/^[1-9][0-9]*$/D', $value ) && (string) (int) $value === $value );
	}

	/**
	 * Admit one fresh public identity from the checked item INSERT.
	 *
	 * @param wpdb $database Database object examined by the existing create guard.
	 * @return int|null Positive native identity, or an inadmissible receipt.
	 * @phpstan-impure The preceding native write changes this public cell.
	 */
	private function current_inserted_item_id( $database ): ?int {
		$properties = get_object_vars( $database );
		$insert_id  = $properties['insert_id'] ?? null;
		return is_int( $insert_id ) && $insert_id > 0 ? $insert_id : null;
	}

	/**
	 * Read the one selected current canonical source, never guessed absence.
	 *
	 * @param int  $item_id    Owning item ID.
	 * @param bool $for_update Retain row locks for the post-write canonical selection only.
	 * @return array<array-key,stdClass>|WP_Error Checked canonical rows or a finite failure.
	 */
	private function read_canonical_youtube_rows( $item_id, $for_update = true ) {
		global $wpdb;
		$versions_table = Free_Library_Database::instance()->get_table_name( 'item_versions' );
		$result         = $this->checked_youtube_database_operation(
			function () use ( $wpdb, $versions_table, $item_id, $for_update ) {
				$query = "SELECT id, item_id, source_type, source_value, version_role, readiness_status FROM %i
                 WHERE item_id = %d AND source_type = 'youtube' AND version_role IN ('main','dub')
                   AND readiness_status = 'ready' AND source_value IS NOT NULL AND source_value NOT IN ('', '0', 'null', 'undefined')
                 ORDER BY is_primary DESC, id ASC LIMIT 1";
				if ( $for_update ) {
					$query .= ' FOR UPDATE';
				}
				// This exact current preimage/projection read must not use cached rows.
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The template above and optional lock clause are fixed literals; table and item values remain prepared placeholders.
				return $wpdb->query( $wpdb->prepare( $query, $versions_table, $item_id ) );
			},
			$item_id
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( ! is_int( $result ) || $result < 0 || $result > 1 || ! is_array( $wpdb->last_result ) || count( $wpdb->last_result ) !== $result ) {
			return $this->media_compatibility_failure( $item_id );
		}
		$ids = array();
		foreach ( $wpdb->last_result as $row ) {
			if ( ! $row instanceof stdClass || stdClass::class !== get_class( $row ) ) {
				return $this->media_compatibility_failure( $item_id );
			}
			$fields = get_object_vars( $row );
			if ( ! $this->is_youtube_database_id( $fields['id'] ?? null ) || ! $this->is_youtube_database_id( $fields['item_id'] ?? null ) || (int) $fields['item_id'] !== (int) $item_id
				|| 'youtube' !== ( $fields['source_type'] ?? null ) || ! is_string( $fields['source_value'] ?? null ) || ! $this->valid_provider_value( $fields['source_value'] )
				|| ! in_array( $fields['version_role'] ?? null, array( 'main', 'dub' ), true ) || 'ready' !== ( $fields['readiness_status'] ?? null )
				|| isset( $ids[ (int) $fields['id'] ] ) ) {
				return $this->media_compatibility_failure( $item_id );
			}
			$ids[ (int) $fields['id'] ] = true;
		}
		return $wpdb->last_result;
	}

	/**
	 * Derive the private, path-safe retry copy for one server-owned temp cover.
	 *
	 * @param mixed $temp_path Existing staged cover path value.
	 * @return string Protected recovery reference derived from the path.
	 */
	private function staged_cover_recovery_reference( $temp_path ) {
		$canonical_temp_path = trim( str_replace( '\\', '/', (string) $temp_path ), '/' );
		if ( 0 === strpos( $canonical_temp_path, 'free-library/' ) ) {
			$canonical_temp_path = substr( $canonical_temp_path, strlen( 'free-library/' ) );
		}
		$extension = strtolower( (string) pathinfo( $canonical_temp_path, PATHINFO_EXTENSION ) );
		return 'protected-local://staged-covers/' . hash( 'sha256', $canonical_temp_path ) . '.' . $extension;
	}

	/**
	 * Do what the creation of an item still owed when it stopped after the item
	 * row: the hash of its text and the dates of its parent.
	 *
	 * @param int $item_id Item.
	 * @return true|WP_Error
	 */
	public function complete_new_item( int $item_id ): true|WP_Error {
		global $wpdb;
		// As for every save, so that the hash is that of the text as it stands.
		$storage_lock = Free_Library_Media_Storage_Migration::acquire_item_storage_lock( $item_id );
		if ( is_wp_error( $storage_lock ) ) {
			return $storage_lock;
		}
		try {
			$item        = null;
			$items_table = Free_Library_Database::instance()->get_table_name( 'items' );
			$read        = $this->checked_database_call(
				static function () use ( $wpdb, $items_table, $item_id ) {
					return $wpdb->get_row( $wpdb->prepare( 'SELECT id, parent_id, language_code, title, description FROM %i WHERE id = %d', $items_table, $item_id ), ARRAY_A );
				},
				$item
			);
			if ( ! $read || ! is_array( $item ) ) {
				return $this->item_persistence_failure();
			}
			$item['id'] = $item_id;
			$hashed     = ( new Free_Library_Localization_Service() )->write_item_source_hash( $item );
			if ( is_wp_error( $hashed ) ) {
				return $hashed;
			}
			return (int) $item['parent_id'] > 0 ? $this->refresh_parent_sort_dates( (int) $item['parent_id'] ) : true;
		} finally {
			Free_Library_Media_Storage_Migration::release_item_storage_lock( $item_id );
		}
	}

	/**
	 * Persist and verify the existing container sorting-date effect.
	 *
	 * @param int $parent_id Selected parent item.
	 * @return true|WP_Error Whether the required date effect completed.
	 */
	private function refresh_parent_sort_dates( int $parent_id ): true|WP_Error {
		global $wpdb;
		$failure = new WP_Error( 'item_parent_dates_failed', __( 'The parent item dates could not be saved.', 'free-library' ), array( 'status' => 500 ) );
		try {
			$db_manager       = Free_Library_Database::instance();
			$items_table      = $db_manager->get_table_name( 'items' );
			$terms_table      = $db_manager->get_table_name( 'terms' );
			$rel_table        = $db_manager->get_table_name( 'term_relationships' );
			$wpdb->last_error = '';
			$type_query       = $wpdb->prepare(
				"SELECT t.logical_archetype FROM %i t JOIN %i r ON t.term_id = r.term_id WHERE r.item_id = %d AND t.taxonomy = 'type' LIMIT 1",
				$terms_table,
				$rel_table,
				$parent_id
			);
			if ( ! is_string( $type_query ) || ! $this->database_diagnostic_is_clear( $wpdb ) ) {
				return $failure;
			}
			$wpdb->last_error = '';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Current type admission for a required write must not use cached facts. The prepared query and diagnostic were checked immediately above.
			$parent_archetype = $wpdb->get_var( $type_query );
			if ( ! $this->database_diagnostic_is_clear( $wpdb ) || ( null !== $parent_archetype && ! is_string( $parent_archetype ) ) ) {
				return $failure;
			}
			if ( 'container' !== $parent_archetype ) {
				return true;
			}

			$now              = current_time( 'mysql' );
			$wpdb->last_error = '';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Preserve the existing required parent write and verify its current fields below.
			$updated = $wpdb->update(
				$items_table,
				array(
					'date_created'  => $now,
					'date_modified' => $now,
				),
				array( 'id' => $parent_id )
			);
			if ( ! $this->database_diagnostic_is_clear( $wpdb ) || ( 0 !== $updated && 1 !== $updated ) ) {
				return $failure;
			}
			$wpdb->last_error = '';
			$date_query       = $wpdb->prepare( 'SELECT date_created, date_modified FROM %i WHERE id = %d', $items_table, $parent_id );
			if ( ! is_string( $date_query ) || ! $this->database_diagnostic_is_clear( $wpdb ) ) {
				return $failure;
			}
			$wpdb->last_error = '';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Read back this exact current parent write, including unchanged writes. The prepared query and diagnostic were checked immediately above.
			$stored = $wpdb->get_row( $date_query );
			if ( ! $this->database_diagnostic_is_clear( $wpdb ) || ! is_object( $stored ) || ! isset( $stored->date_created, $stored->date_modified )
				|| $now !== $stored->date_created || $now !== $stored->date_modified ) {
				return $failure;
			}
		} catch ( Throwable $error ) {
			return $failure;
		}
		return true;
	}

	/**
	 * Require the current item-write schema before persistence.
	 *
	 * @return true|WP_Error Schema admission or finite readiness failure.
	 */
	private function require_1_7_schema() {
		return free_library_localization_migration_ready()
			? true
			: new WP_Error( 'free_library_migration_required', __( 'The controlled Library 1.7 migration must be applied and verified before editing items.', 'free-library' ), array( 'status' => 503 ) );
	}

	/**
	 * Execute one wpdb call while treating false results, last_error, and
	 * thrown database exceptions as failure. A null read remains a valid
	 * no-row result and a zero-row write remains valid.
	 *
	 * @param callable():mixed $call Database operation executed on the current connection.
	 * @param mixed            &$result Captured operation result, including a failure value.
	 * @return bool Whether the operation completed under the established database checks.
	 */
	private function checked_database_call( callable $call, &$result ) {
		global $wpdb;
		$result = null;
		try {
			$wpdb->last_error = '';
			$result           = $call();
		} catch ( Throwable $error ) {
			return false;
		}
		return false !== $result && empty( $wpdb->last_error );
	}

	/**
	 * Normalize an unambiguous pasted DOI spelling to its bare identifier.
	 *
	 * The meaning of identifier_1 and identifier_2 is seed-driven per item
	 * type, so only DOI URL and scheme spellings are rewritten; every other
	 * value, including an unchecked ISBN or ISSN, is retained exactly.
	 *
	 * @param mixed $value Sanitized identifier value.
	 * @return string
	 */
	private function normalize_standard_identifier( $value ) {
		$value = trim( (string) $value );
		if ( 1 === preg_match( '#^(?:https?://(?:dx\.)?doi\.org/|doi:\s*)(\S.*)$#i', $value, $match ) ) {
			return trim( $match[1] );
		}
		return $value;
	}

	/**
	 * Return the generic item persistence error for the save wrapper.
	 *
	 * @return WP_Error Item persistence failure.
	 */
	private function item_persistence_failure() {
		return new WP_Error( 'item_save_failed', __( 'The item could not be saved.', 'free-library' ), array( 'status' => 500 ) );
	}

	/**
	 * Return a redacted relationship failure without database diagnostics.
	 *
	 * @param string $kind Established relationship failure category.
	 * @return WP_Error Redacted relationship failure.
	 */
	private function relationship_failure( $kind = 'save' ) {
		if ( 'storage' === $kind ) {
			return new WP_Error( 'rest_item_relationship_storage_unavailable', __( 'The item relationship tables are not ready for transactional writes.', 'free-library' ), array( 'status' => 503 ) );
		}
		if ( 'transaction' === $kind ) {
			return new WP_Error( 'rest_item_relationship_transaction_failed', __( 'The item relationship transaction could not be checked.', 'free-library' ), array( 'status' => 503 ) );
		}
		if ( 'commit' === $kind ) {
			return new WP_Error( 'rest_item_relationship_commit_failed', __( 'The item relationships could not be committed.', 'free-library' ), array( 'status' => 500 ) );
		}
		if ( 'rollback' === $kind ) {
			return new WP_Error( 'rest_item_relationship_rollback_failed', __( 'The item relationship changes could not be rolled back.', 'free-library' ), array( 'status' => 500 ) );
		}
		if ( 'locked' === $kind ) {
			return new WP_Error( 'rest_item_relationship_lock_failed', __( 'The item could not be locked for relationship changes.', 'free-library' ), array( 'status' => 500 ) );
		}
		return new WP_Error( 'rest_item_relationship_save_failed', __( 'The item relationships could not be saved.', 'free-library' ), array( 'status' => 500 ) );
	}

	/**
	 * Run a finite relationship-family replacement in its own transaction or
	 * in a savepoint owned by the caller's existing transaction.
	 *
	 * @param int                     $item_id         Item row that anchors this family.
	 * @param array<int, string|null> $required_tables Resolved table names, admitted before writes.
	 * @param callable                $operation       Relation mutation with passive authority checks.
	 * @return true|WP_Error
	 */
	private function run_relationship_transaction( $item_id, array $required_tables, callable $operation ) {
		global $wpdb;
		$db_manager  = Free_Library_Database::instance();
		$item_id     = (int) $item_id;
		$items_table = $db_manager->get_table_name( 'items' );
		if ( $item_id < 1 || ! is_string( $items_table ) || '' === $items_table ) {
			return $this->relationship_failure( 'save' );
		}

		try {
			$transaction_active = Free_Library_Transaction_State::is_active( $wpdb );
		} catch ( Throwable $error ) {
			$transaction_active = null;
		}
		if ( null === $transaction_active ) {
			return $this->relationship_failure( 'transaction' );
		}

		$checked_tables = array();
		foreach ( $required_tables as $table ) {
			if ( ! is_string( $table ) || '' === $table ) {
				return $this->relationship_failure( 'storage' );
			}
			if ( isset( $checked_tables[ $table ] ) ) {
				continue;
			}
			$checked_tables[ $table ] = true;
			$engine                   = null;
			$engine_read              = $this->checked_database_call(
				static function () use ( $wpdb, $table ) {
					return $wpdb->get_var(
						$wpdb->prepare(
							'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s',
							$table
						)
					);
				},
				$engine
			);
			if ( ! $engine_read || ! is_string( $engine ) || 0 !== strcasecmp( 'InnoDB', $engine ) ) {
				return $this->relationship_failure( 'storage' );
			}
		}
		if ( empty( $checked_tables ) ) {
			return $this->relationship_failure( 'storage' );
		}

		$owns_transaction = false;
		$savepoint        = '';
		if ( false === $transaction_active ) {
			$started = null;
			if ( ! $this->checked_database_call(
				static function () use ( $wpdb ) {
					return $wpdb->query( 'START TRANSACTION' ); },
				$started
			) ) {
				return $this->relationship_failure( 'transaction' );
			}
			$owns_transaction = true;
		} else {
			try {
				$savepoint = 'free_library_relationship_' . bin2hex( random_bytes( 16 ) );
			} catch ( Throwable $error ) {
				return $this->relationship_failure( 'transaction' );
			}
			$savepoint_created = null;
			if ( ! $this->checked_database_call(
				static function () use ( $wpdb, $savepoint ) {
					return $wpdb->query( $wpdb->prepare( 'SAVEPOINT %i', $savepoint ) ); },
				$savepoint_created
			) ) {
				return $this->relationship_failure( 'transaction' );
			}
		}

		$rollback = function () use ( $owns_transaction, $savepoint, $wpdb ) {
			try {
				if ( $owns_transaction ) {
					$result = null;
					return $this->checked_database_call(
						static function () use ( $wpdb ) {
							return $wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
						},
						$result
					);
				}

				$rollback_result = null;
				$rolled_back     = $this->checked_database_call(
					static function () use ( $wpdb, $savepoint ) {
						return $wpdb->query( $wpdb->prepare( 'ROLLBACK TO SAVEPOINT %i', $savepoint ) );
					},
					$rollback_result
				);
				if ( ! $rolled_back ) {
					return false;
				}
				$release_result = null;
				$released       = $this->checked_database_call(
					static function () use ( $wpdb, $savepoint ) {
						return $wpdb->query( $wpdb->prepare( 'RELEASE SAVEPOINT %i', $savepoint ) );
					},
					$release_result
				);
				return $released;
			} catch ( Throwable $error ) {
				return false;
			}
		};

		$locked_item_id = null;
		$item_locked    = $this->checked_database_call(
			static function () use ( $wpdb, $items_table, $item_id ) {
				return $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE id = %d FOR UPDATE', $items_table, $item_id ) );
			},
			$locked_item_id
		);
		if ( ! $item_locked || (int) $locked_item_id !== $item_id ) {
			return $rollback() ? $this->relationship_failure( 'locked' ) : $this->relationship_failure( 'rollback' );
		}

		try {
			$result = $operation();
		} catch ( Throwable $error ) {
			$result = $this->relationship_failure( 'save' );
		}
		if ( is_wp_error( $result ) || true !== $result ) {
			if ( ! $rollback() ) {
				return $this->relationship_failure( 'rollback' );
			}
			return is_wp_error( $result ) ? $result : $this->relationship_failure( 'save' );
		}

		if ( $owns_transaction ) {
			$committed = null;
			if ( $this->checked_database_call(
				static function () use ( $wpdb ) {
					return $wpdb->query( 'COMMIT AND NO CHAIN NO RELEASE' ); },
				$committed
			) ) {
				return true;
			}
			return $rollback() ? $this->relationship_failure( 'commit' ) : $this->relationship_failure( 'rollback' );
		}

		$release_result = null;
		if ( $this->checked_database_call(
			static function () use ( $wpdb, $savepoint ) {
				return $wpdb->query( $wpdb->prepare( 'RELEASE SAVEPOINT %i', $savepoint ) ); },
			$release_result
		) ) {
			return true;
		}
		return $rollback() ? $this->relationship_failure( 'transaction' ) : $this->relationship_failure( 'rollback' );
	}

	/**
	 * Admit one positive reference identifier without lossy coercion.
	 *
	 * @param mixed $value Supplied or stored identifier.
	 * @return int|null Exact positive identifier or malformed input.
	 */
	private function reference_item_id( $value ) {
		if ( is_int( $value ) ) {
			return $value > 0 ? $value : null;
		}
		if ( ! is_string( $value ) || 1 !== preg_match( '/\A[0-9]+\z/', $value ) ) {
			return null;
		}
		$digits = ltrim( $value, '0' );
		$limit  = (string) PHP_INT_MAX;
		if ( '' === $digits || strlen( $digits ) > strlen( $limit ) || ( strlen( $digits ) === strlen( $limit ) && strcmp( $digits, $limit ) > 0 ) ) {
			return null;
		}
		return (int) $value;
	}

	/**
	 * Replace only the ordered reference family under its existing transaction owner.
	 *
	 * Callers retain their edit authority; targets receive no visibility grant.
	 *
	 * @param mixed $parent_id Current parent item, admitted as a positive integer.
	 * @param mixed $child_ids Ordered targets, preserving duplicate references.
	 * @return true|WP_Error Verified family completion or finite failure.
	 */
	public function save_item_references( $parent_id, $child_ids ) {
		global $wpdb;
		$invalid = new WP_Error( 'rest_invalid_item_references', __( 'The item references are invalid.', 'free-library' ), array( 'status' => 400 ) );
		if ( ! is_int( $parent_id ) || $parent_id < 1 || ! is_array( $child_ids ) || ! array_is_list( $child_ids ) ) {
			return $invalid;
		}
		$references = array();
		foreach ( $child_ids as $value ) {
			$target = $this->reference_item_id( $value );
			if ( null === $target ) {
				return $invalid;
			}
			$references[] = $target;
		}
		try {
			$writable = free_library_assert_item_library_writable( $parent_id );
			if ( is_wp_error( $writable ) ) {
				return $writable;
			}
			$items_table     = Free_Library_Database::instance()->get_table_name( 'items' );
			$relations_table = Free_Library_Database::instance()->get_table_name( 'item_relations' );
			$targets         = array_values( array_unique( $references ) );
			sort( $targets, SORT_NUMERIC );
			return $this->run_relationship_transaction(
				$parent_id,
				array( $items_table, $relations_table ),
				function () use ( $wpdb, $items_table, $relations_table, $parent_id, $references, $targets, $invalid ) {
					foreach ( $targets as $target ) {
						$wpdb->last_error = '';
						$query            = $wpdb->prepare( 'SELECT id FROM %i WHERE id = %d FOR UPDATE', $items_table, $target );
						if ( ! is_string( $query ) || ! $this->database_diagnostic_is_clear( $wpdb ) ) {
							return $this->relationship_failure( 'save' );
						}
						$wpdb->last_error = '';
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Lock and prove each sorted unique target using the checked prepared statement before deleting any references.
						$stored_id = $wpdb->get_var( $query );
						if ( ! $this->database_diagnostic_is_clear( $wpdb ) ) {
							return $this->relationship_failure( 'save' );
						}
						if ( null === $stored_id ) {
							return $invalid;
						}
						if ( $target !== $this->reference_item_id( $stored_id ) ) {
							return $this->relationship_failure( 'save' );
						}
					}
					$wpdb->last_error = '';
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Replace only this parent's reference family, retaining every other typed relation.
					$deleted = $wpdb->delete(
						$relations_table,
						array(
							'parent_item_id' => $parent_id,
							'relation_type'  => 'reference',
						),
						array( '%d', '%s' )
					);
					if ( ! $this->database_diagnostic_is_clear( $wpdb ) || ! is_int( $deleted ) || $deleted < 0 ) {
						return $this->relationship_failure( 'save' );
					}
					foreach ( $references as $order => $target ) {
						$wpdb->last_error = '';
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Preserve the supplied order and duplicates in this required reference-family insert.
						$inserted = $wpdb->insert(
							$relations_table,
							array(
								'parent_item_id' => $parent_id,
								'child_item_id'  => $target,
								'relation_type'  => 'reference',
								'menu_order'     => $order,
							),
							array( '%d', '%d', '%s', '%d' )
						);
						if ( ! $this->database_diagnostic_is_clear( $wpdb ) || 1 !== $inserted ) {
							return $this->relationship_failure( 'save' );
						}
					}
					$wpdb->last_error = '';
					$query            = $wpdb->prepare( "SELECT child_item_id, menu_order FROM %i WHERE parent_item_id = %d AND relation_type = 'reference' ORDER BY menu_order ASC, id ASC", $relations_table, $parent_id );
					if ( ! is_string( $query ) || ! $this->database_diagnostic_is_clear( $wpdb ) ) {
						return $this->relationship_failure( 'save' );
					}
					$wpdb->last_error = '';
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Verify the exact current ordered reference family using the checked prepared query, including explicit empty replacement.
					$stored = $wpdb->get_results( $query );
					if ( ! $this->database_diagnostic_is_clear( $wpdb ) || ! is_array( $stored ) || ! array_is_list( $stored ) || count( $stored ) !== count( $references ) ) {
						return $this->relationship_failure( 'save' );
					}
					foreach ( $stored as $order => $row ) {
						if ( ! is_object( $row ) || $references[ $order ] !== $this->reference_item_id( $row->child_item_id ?? null )
							|| ! property_exists( $row, 'menu_order' ) || ( $order !== $row->menu_order && (string) $order !== $row->menu_order ) ) {
							return $this->relationship_failure( 'save' );
						}
					}
					return true;
				}
			);
		} catch ( Throwable $error ) {
			return $this->relationship_failure( 'save' );
		}
	}
	/**
	 * Ensure requested reference targets exist without replacing historical edges.
	 *
	 * Callers retain edit authority; target existence grants no read permission.
	 *
	 * @param mixed $parent_id Exact positive native parent identity.
	 * @param mixed $child_ids Finite ordered additions.
	 * @return true|WP_Error Verified operation or finite failure.
	 */
	public function add_item_references( $parent_id, $child_ids ) {
		global $wpdb;
		$references = Free_Library_Item_Input::normalize_reference_additions( $child_ids );
		if ( is_wp_error( $references ) ) {
			return $references;
		}
		$invalid = new WP_Error(
			'rest_invalid_item_reference_additions',
			__( 'The item reference additions are invalid.', 'free-library' ),
			array(
				'status'     => 400,
				'field_path' => 'reference_additions',
			)
		);
		if ( ! is_int( $parent_id ) || $parent_id < 1 ) {
			return $invalid;
		}
		try {
			$writable = free_library_assert_item_library_writable( $parent_id );
			if ( is_wp_error( $writable ) ) {
				return $writable;
			}
			$items_table     = Free_Library_Database::instance()->get_table_name( 'items' );
			$relations_table = Free_Library_Database::instance()->get_table_name( 'item_relations' );
			$targets         = $references;
			sort( $targets, SORT_NUMERIC );
			return $this->run_relationship_transaction(
				$parent_id,
				array( $items_table, $relations_table ),
				function () use ( $wpdb, $items_table, $relations_table, $parent_id, $references, $targets, $invalid ) {
					foreach ( $targets as $target ) {
						$stored_id = null;
						$checked   = $this->checked_database_call(
							function () use ( $wpdb, $items_table, $target ) {
								$query = $wpdb->prepare( 'SELECT id FROM %i WHERE id = %d FOR UPDATE', $items_table, $target );
								if ( ! is_string( $query ) || '' === $query || ! $this->database_diagnostic_is_clear( $wpdb ) ) {
									return false;
								}
								// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Lock sorted current targets with the checked prepared statement under the existing relationship owner.
								return $wpdb->get_var( $query );
							},
							$stored_id
						);
						if ( ! $checked || ! $this->database_diagnostic_is_clear( $wpdb ) ) {
							return $this->relationship_failure( 'save' );
						}
						if ( null === $stored_id ) {
							return $invalid;
						}
						if ( ( ! is_int( $stored_id ) && ! is_string( $stored_id ) ) || (string) $target !== (string) $stored_id ) {
							return $this->relationship_failure( 'save' );
						}
					}
					if ( array() === $references ) {
						return true;
					}
					$members = null;
					$checked = $this->checked_database_call(
						function () use ( $wpdb, $relations_table, $parent_id, $targets ) {
							$query = $wpdb->prepare( "SELECT DISTINCT child_item_id FROM %i WHERE parent_item_id = %d AND relation_type = 'reference' AND child_item_id IN (" . implode( ',', array_fill( 0, count( $targets ), '%d' ) ) . ')', array_merge( array( $relations_table, $parent_id ), $targets ) );
							if ( ! is_string( $query ) || '' === $query || ! $this->database_diagnostic_is_clear( $wpdb ) ) {
								return false;
							}
							// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Observe only requested membership using the checked bounded prepared query.
							return $wpdb->get_results( $query );
						},
						$members
					);
					if ( ! $checked || ! $this->database_diagnostic_is_clear( $wpdb ) || ! is_array( $members ) || ! array_is_list( $members ) || count( $members ) > count( $targets ) ) {
						return $this->relationship_failure( 'save' );
					}
					$present = array();
					foreach ( $members as $row ) {
						if ( ! $row instanceof stdClass || stdClass::class !== get_class( $row ) || array( 'child_item_id' ) !== array_keys( get_object_vars( $row ) ) ) {
							return $this->relationship_failure( 'save' );
						}
						$ids = Free_Library_Item_Input::normalize_reference_additions( array( $row->child_item_id ) );
						if ( is_wp_error( $ids ) || ! in_array( $ids[0], $targets, true ) || isset( $present[ $ids[0] ] ) ) {
							return $this->relationship_failure( 'save' );
						}
						$present[ $ids[0] ] = true;
					}
					$absent = array_values( array_filter( $references, static fn( $id ) => ! isset( $present[ $id ] ) ) );
					if ( array() === $absent ) {
						return true;
					}
					$maximum = null;
					$checked = $this->checked_database_call(
						function () use ( $wpdb, $relations_table, $parent_id ) {
							$query = $wpdb->prepare( "SELECT MAX(menu_order) AS maximum_order FROM %i WHERE parent_item_id = %d AND relation_type = 'reference'", $relations_table, $parent_id );
							if ( ! is_string( $query ) || '' === $query || ! $this->database_diagnostic_is_clear( $wpdb ) ) {
								return false;
							}
							// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Read one aggregate under the parent lock without loading historical references.
							return $wpdb->get_results( $query );
						},
						$maximum
					);
					if ( ! $checked || ! $this->database_diagnostic_is_clear( $wpdb ) || ! is_array( $maximum ) || array( 0 ) !== array_keys( $maximum ) || ! $maximum[0] instanceof stdClass || stdClass::class !== get_class( $maximum[0] ) || array( 'maximum_order' ) !== array_keys( get_object_vars( $maximum[0] ) ) ) {
						return $this->relationship_failure( 'save' );
					}
					$max = $maximum[0]->maximum_order;
					if ( null !== $max && ( ( ! is_int( $max ) && ! is_string( $max ) ) || (string) (int) $max !== (string) $max || (int) $max < -2147483648 || (int) $max > 2147483647 ) ) {
						return $this->relationship_failure( 'save' );
					}
					$order = max( -1, null === $max ? -1 : (int) $max ) + 1;
					if ( $order > 2147483647 - count( $absent ) + 1 ) {
						return $this->relationship_failure( 'save' );
					}
					$expected = array();
					foreach ( $absent as $target ) {
						$data     = array(
							'parent_item_id'    => $parent_id,
							'child_item_id'     => $target,
							'relation_type'     => 'reference',
							'relation_metadata' => null,
							'menu_order'        => $order++,
						);
						$inserted = null;
						$checked  = $this->checked_database_call(
							static function () use ( $wpdb, $relations_table, $data ) {
								// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Insert only previously absent targets, leaving every existing tuple untouched.
								return $wpdb->insert( $relations_table, $data, array( '%d', '%d', '%s', '%s', '%d' ) );
							},
							$inserted
						);
						$ack      = get_object_vars( $wpdb )['insert_id'] ?? null;
						$ids      = Free_Library_Item_Input::normalize_reference_additions( array( $ack ) );
						if ( ! $checked || ! $this->database_diagnostic_is_clear( $wpdb ) || 1 !== $inserted || is_wp_error( $ids ) || isset( $expected[ $ids[0] ] ) ) {
							return $this->relationship_failure( 'save' );
						}
						$expected[ $ids[0] ] = array_merge( array( 'id' => $ids[0] ), $data );
					}
					$stored  = null;
					$checked = $this->checked_database_call(
						function () use ( $wpdb, $relations_table, $parent_id, $expected ) {
							$query = $wpdb->prepare( "SELECT id, parent_item_id, child_item_id, relation_type, relation_metadata, menu_order FROM %i WHERE parent_item_id = %d AND relation_type = 'reference' AND id IN (" . implode( ',', array_fill( 0, count( $expected ), '%d' ) ) . ')', array_merge( array( $relations_table, $parent_id ), array_keys( $expected ) ) );
							if ( ! is_string( $query ) || '' === $query || ! $this->database_diagnostic_is_clear( $wpdb ) ) {
								return false;
							}
							// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Verify only acknowledged new tuples under the existing parent lock.
							return $wpdb->get_results( $query );
						},
						$stored
					);
					if ( ! $checked || ! $this->database_diagnostic_is_clear( $wpdb ) || ! is_array( $stored ) || ! array_is_list( $stored ) || count( $stored ) !== count( $expected ) ) {
						return $this->relationship_failure( 'save' );
					}
					foreach ( $stored as $row ) {
						if ( ! $row instanceof stdClass || stdClass::class !== get_class( $row ) || array( 'id', 'parent_item_id', 'child_item_id', 'relation_type', 'relation_metadata', 'menu_order' ) !== array_keys( get_object_vars( $row ) ) ) {
							return $this->relationship_failure( 'save' );
						}
						$ids = Free_Library_Item_Input::normalize_reference_additions( array( $row->id ) );
						if ( is_wp_error( $ids ) || ! isset( $expected[ $ids[0] ] ) ) {
							return $this->relationship_failure( 'save' );
						}
						foreach ( $expected[ $ids[0] ] as $field => $value ) {
							$actual = $row->$field;
							if ( is_int( $value ) ? ( ( ! is_int( $actual ) && ! is_string( $actual ) ) || (string) $value !== (string) $actual ) : $value !== $actual ) {
								return $this->relationship_failure( 'save' );
							}
						}
						unset( $expected[ $ids[0] ] );
					}
					return array() === $expected ? true : $this->relationship_failure( 'save' );
				}
			);
		} catch ( Throwable $error ) {
			return $this->relationship_failure( 'save' );
		}
	}

	/**
	 * Admit the saved author identity before linking an item relationship.
	 *
	 * @param mixed $result Native author-service result.
	 * @return int|null Exact positive identity or an invalid result.
	 */
	private function saved_author_id( $result ): ?int {
		return is_array( $result ) ? $this->reference_item_id( $result['id'] ?? null ) : null;
	}

	/**
	 * Persist the supplied author relations for one item.
	 *
	 * @param int   $item_id Owning item identity.
	 * @param mixed $data Raw author payload from the item write.
	 * @return true|WP_Error Completed relationship write or finite failure.
	 */
	private function handle_authors( $item_id, $data ) {
		$authors_input = isset( $data['authors'] ) ? $data['authors'] : null;

		if ( null !== $authors_input && ! is_array( $authors_input ) ) {
			return $this->relationship_failure( 'save' );
		}
		foreach ( null !== $authors_input ? $authors_input : array() as $author_data ) {
			if ( ! is_array( $author_data ) ) {
				return $this->relationship_failure( 'save' );
			}
		}
		$author_preflight = $this->preflight_author_selectors( $authors_input );
		if ( is_wp_error( $author_preflight ) ) {
			return $author_preflight;
		}
		$prepared_authors = array();
		foreach ( null !== $authors_input ? $authors_input : array() as $index => $author_data ) {
			$author_id = $this->author_payload_id( $author_data );
			if ( null === $author_id ) {
				return $this->author_payload_error( $index, 'author_id', __( 'A valid author identity is required.', 'free-library' ) );
			}
			$prepared_authors[] = array(
				'data' => $author_data,
				'id'   => $author_id,
			);
		}

		global $wpdb;
		$db_manager            = Free_Library_Database::instance();
		$item_author_rel_table = $db_manager->get_table_name( 'item_author_relationships' );
		$authors_table         = $db_manager->get_table_name( 'authors' );
		$authors_service       = new Free_Library_Author_Service();

		$append           = isset( $data['append_authors'] ) && $data['append_authors'];
		$delete_authors   = isset( $data['delete_authors'] ) ? $data['delete_authors'] : array();
		$resolved_authors = array();
		foreach ( $prepared_authors as $prepared_author ) {
			$author_data = $prepared_author['data'];
			$author_id   = $prepared_author['id'];
			$printed     = '';
			if ( 0 === $author_id ) {
				$named = $this->named_person( $author_data );
				if ( is_wp_error( $named ) ) {
					return $named;
				}
				$author_id = $named['id'];
				// A name they are also known by stays as it is printed here.
				$printed = $named['alias'] ? $named['name'] : '';
			}
			if ( $author_id > 0 ) {
				// Never pass a canonical ID through save_author_details():
				// relationship payloads must not edit names, bios, photos, or
				// host mappings on the shared profile.
				$author_exists    = null;
				$author_lookup_ok = $this->checked_database_call(
					static function () use ( $wpdb, $authors_table, $author_id ) {
						return $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE id = %d', $authors_table, $author_id ) );
					},
					$author_exists
				);
				if ( ! $author_lookup_ok ) {
					return $this->relationship_failure( 'save' );
				}
				if ( null === $author_exists || (int) $author_exists !== $author_id ) {
					return new WP_Error(
						'rest_author_not_found',
						__( 'A referenced Library author does not exist.', 'free-library' ),
						array(
							'status'    => 400,
							'author_id' => $author_id,
						)
					);
				}
			} else {
				// A normal item edit may create or link a by-name author,
				// but only editors may mutate shared canonical profile data.
				$author_save_data = $author_data;
				if ( ! free_library_is_editor_or_admin() ) {
					// Ordinary contributors may create/link a by-name
					// bibliographic profile, but cannot smuggle shared
					// profile mutations through the item relationship.
					// Preserve a validated structured identity as a plain
					// display name so it cannot fail after the item write.
					$author_save_data = array( 'name' => $this->author_payload_identity( $author_data ) );
				}
				try {
					$author_result = $authors_service->save_author_details( $author_save_data );
				} catch ( Throwable $error ) {
					return $this->relationship_failure( 'save' );
				}
				if ( is_wp_error( $author_result ) ) {
					return $author_result;
				}
				$author_id = $this->saved_author_id( $author_result );
				if ( null === $author_id ) {
					return $this->relationship_failure( 'save' );
				}
			}

			$role               = isset( $author_data['role'] ) ? strtolower( trim( (string) $author_data['role'] ) ) : 'author';
			$display_name       = isset( $author_data['display_name'] ) ? sanitize_text_field( $author_data['display_name'] ) : null;
			if ( '' !== $printed && null === $display_name ) {
				$display_name = $printed;
			}
			$resolved_authors[] = array(
				'author_id'    => $author_id,
				'role'         => $role,
				'display_name' => $display_name,
			);
		}

		$author_ids = array_values(
			array_unique(
				array_map(
					static function ( $author ) {
						return (int) $author['author_id'];
					},
					$resolved_authors
				)
			)
		);
		sort( $author_ids, SORT_NUMERIC );

		return $this->run_relationship_transaction(
			$item_id,
			array( $db_manager->get_table_name( 'items' ), $authors_table, $item_author_rel_table ),
			function () use ( $wpdb, $item_id, $authors_table, $item_author_rel_table, $resolved_authors, $author_ids, $authors_input, $append, $delete_authors, $db_manager ) {
				foreach ( $author_ids as $author_id ) {
					$locked_author_id = null;
					if ( ! $this->checked_database_call(
						static function () use ( $wpdb, $authors_table, $author_id ) {
							return $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE id = %d FOR UPDATE', $authors_table, $author_id ) ); },
						$locked_author_id
					) || (int) $locked_author_id !== $author_id ) {
						return $this->relationship_failure( 'save' );
					}
				}

				if ( null !== $authors_input && ! $append ) {
					$deleted = null;
					if ( ! $this->checked_database_call(
						static function () use ( $wpdb, $item_author_rel_table, $item_id ) {
							return $wpdb->delete( $item_author_rel_table, array( 'item_id' => $item_id ) ); },
						$deleted
					) ) {
						return $this->relationship_failure( 'save' );
					}
				} elseif ( ! empty( $delete_authors ) ) {
					foreach ( (array) $delete_authors as $author_id ) {
						$deleted = null;
						if ( ! $this->checked_database_call(
							static function () use ( $wpdb, $item_author_rel_table, $item_id, $author_id ) {
								return $wpdb->delete(
									$item_author_rel_table,
									array(
										'item_id'   => $item_id,
										'author_id' => $author_id,
									),
									array( '%d', '%d' )
								); },
							$deleted
						) ) {
							return $this->relationship_failure( 'save' );
						}
					}
				}

				$max_sort_order = null;
				if ( ! $this->checked_database_call(
					static function () use ( $wpdb, $item_author_rel_table, $item_id ) {
						return $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(sort_order) FROM %i WHERE item_id = %d', $item_author_rel_table, $item_id ) );
					},
					$max_sort_order
				) ) {
					return $this->relationship_failure( 'save' );
				}
				// New credits follow the existing positions, as the command
				// service does, so an append never jumps ahead of a sorted list.
				$next_sort_order = null === $max_sort_order ? 0 : (int) $max_sort_order + 1;

				foreach ( $resolved_authors as $author ) {
					$existing_relation_id = null;
					if ( ! $this->checked_database_call(
						static function () use ( $wpdb, $item_author_rel_table, $item_id, $author ) {
							return $wpdb->get_var(
								$wpdb->prepare(
									'SELECT id FROM %i WHERE item_id = %d AND author_id = %d AND author_role = %s',
									$item_author_rel_table,
									$item_id,
									$author['author_id'],
									$author['role']
								)
							);
						},
						$existing_relation_id
					) ) {
						return $this->relationship_failure( 'save' );
					}

					if ( null !== $existing_relation_id ) {
						$updated    = null;
						$updated_ok = $this->checked_database_call(
							static function () use ( $wpdb, $item_author_rel_table, $author, $existing_relation_id ) {
								return $wpdb->update(
									$item_author_rel_table,
									array(
										'author_role'  => $author['role'],
										'display_name' => $author['display_name'],
									),
									array( 'id' => $existing_relation_id )
								);
							},
							$updated
						);
						if ( ! $updated_ok ) {
							return $this->relationship_failure( 'save' );
						}
					} else {
						$inserted    = null;
						$inserted_ok = $this->checked_database_call(
							static function () use ( $wpdb, $item_author_rel_table, $item_id, $author, &$next_sort_order ) {
								return $wpdb->insert(
									$item_author_rel_table,
									array(
										'item_id'      => $item_id,
										'author_id'    => $author['author_id'],
										'author_role'  => $author['role'],
										'display_name' => $author['display_name'],
										'sort_order'   => $next_sort_order++,
									)
								);
							},
							$inserted
						);
						if ( ! $inserted_ok ) {
							return $this->relationship_failure( 'save' );
						}
					}
				}

				$author_rows = null;
				if ( ! $this->checked_database_call(
					static function () use ( $wpdb, $authors_table, $item_author_rel_table, $item_id ) {
						return $wpdb->get_results(
							$wpdb->prepare(
								'SELECT a.name, r.display_name FROM %i a JOIN %i r ON a.id = r.author_id WHERE r.item_id = %d ORDER BY r.sort_order ASC, r.id ASC',
								$authors_table,
								$item_author_rel_table,
								$item_id
							)
						);
					},
					$author_rows
				) || ! is_array( $author_rows ) || ! array_is_list( $author_rows ) ) {
					return $this->relationship_failure( 'save' );
				}
				$author_names = array();
				foreach ( $author_rows as $row ) {
					if ( ! is_object( $row ) || ! property_exists( $row, 'name' ) || ! property_exists( $row, 'display_name' )
						|| ( null !== $row->name && ! is_string( $row->name ) ) || ( null !== $row->display_name && ! is_string( $row->display_name ) ) ) {
						return $this->relationship_failure( 'save' );
					}
					$display_name = trim( (string) $row->display_name );
					$name         = sanitize_text_field( '' !== $display_name ? $display_name : (string) $row->name );
					if ( '' !== $name ) {
						$author_names[] = $name;
					}
				}

				$item_author       = implode( ', ', $author_names );
				$items_table       = $db_manager->get_table_name( 'items' );
				$projection_update = null;
				if ( ! $this->checked_database_call(
					static function () use ( $wpdb, $items_table, $item_author, $item_id ) {
						return $wpdb->update( $items_table, array( 'item_author' => $item_author ), array( 'id' => $item_id ) ); },
					$projection_update
				) ) {
					return $this->relationship_failure( 'save' );
				}
				return true;
			}
		);
	}

	/**
	 * Join the translation group and persist the directed translation_of edge.
	 * Only the owned item row (plus its own relation edges) is ever written;
	 * the source record is read, never modified. Returns true or WP_Error.
	 *
	 * @param mixed $item_id Raw owning item identity.
	 * @param mixed $translation_of_id Raw translation source identity.
	 * @return true|WP_Error Completed relationship write or finite failure.
	 */
	private function handle_translation_group( $item_id, $translation_of_id ) {
		global $wpdb;
		$item_id           = (int) $item_id;
		$translation_of_id = (int) $translation_of_id;
		if ( $item_id < 1 ) {
			return $this->relationship_failure( 'save' );
		}
		if ( $translation_of_id < 1 ) {
			return new WP_Error( 'rest_translation_not_found', __( 'The selected translation source does not exist.', 'free-library' ), array( 'status' => 400 ) );
		}
		if ( $translation_of_id === $item_id ) {
			return new WP_Error( 'rest_translation_self', __( 'An item cannot be a translation of itself.', 'free-library' ), array( 'status' => 409 ) );
		}
		if ( ! class_exists( 'Free_Library_Bibliography_Service' ) ) {
			return $this->relationship_failure( 'storage' );
		}

		return $this->run_relationship_transaction(
			$item_id,
			array(
				Free_Library_Database::instance()->get_table_name( 'items' ),
				Free_Library_Database::instance()->get_table_name( 'item_relations' ),
			),
			function () use ( $wpdb, $item_id, $translation_of_id ) {
				$items_table = Free_Library_Database::instance()->get_table_name( 'items' );
				$source      = null;
				if ( ! $this->checked_database_call(
					static function () use ( $wpdb, $items_table, $translation_of_id ) {
						return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d FOR UPDATE', $items_table, $translation_of_id ) );
					},
					$source
				) ) {
					return $this->relationship_failure( 'save' );
				}
				if ( null === $source ) {
					return new WP_Error( 'rest_translation_not_found', __( 'The selected translation source does not exist.', 'free-library' ), array( 'status' => 400 ) );
				}
				if ( ! $this->translation_source_row_is_valid( $source, $translation_of_id ) ) {
					return $this->relationship_failure( 'save' );
				}

				$metadata_readable = null;
				$policy_probe      = null;
				if ( ! $this->checked_database_call(
					function () use ( $source, &$metadata_readable ) {
						$metadata_readable = $this->translation_source_metadata_readable( $source );
						return true;
					},
					$policy_probe
				) ) {
					return $this->relationship_failure( 'save' );
				}
				if ( true !== $metadata_readable ) {
					return new WP_Error( 'rest_translation_forbidden', __( 'The selected translation source is not available to you.', 'free-library' ), array( 'status' => 403 ) );
				}

				$owned = null;
				if ( ! $this->checked_database_call(
					static function () use ( $wpdb, $items_table, $item_id ) {
						return $wpdb->get_row( $wpdb->prepare( 'SELECT translation_group_id FROM %i WHERE id = %d FOR UPDATE', $items_table, $item_id ) );
					},
					$owned
				) || ! is_object( $owned ) || ! property_exists( $owned, 'translation_group_id' )
					|| ( null !== $owned->translation_group_id && ! is_string( $owned->translation_group_id ) )
				) {
					return $this->relationship_failure( 'save' );
				}

				$owned_group_id  = $owned->translation_group_id;
				$source_group_id = $source->translation_group_id;
				if ( is_string( $source_group_id ) && '' !== $source_group_id ) {
					$group_id = $source_group_id;
				} elseif ( is_string( $owned_group_id ) && '' !== $owned_group_id ) {
					$group_id = $owned_group_id;
				} else {
					try {
						$group_id = wp_generate_uuid4();
					} catch ( Throwable $error ) {
						return $this->relationship_failure( 'save' );
					}
					if ( 1 !== preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD', $group_id ) ) {
						return $this->relationship_failure( 'save' );
					}
				}

				$updated = null;
				if ( ! $this->checked_database_call(
					static function () use ( $wpdb, $items_table, $item_id, $group_id ) {
						return $wpdb->update( $items_table, array( 'translation_group_id' => $group_id ), array( 'id' => $item_id ) );
					},
					$updated
				) || ! is_int( $updated ) || ! in_array( $updated, array( 0, 1 ), true ) || ( 0 === $updated && $owned_group_id !== $group_id ) ) {
					return $this->relationship_failure( 'save' );
				}

				$group_readback = null;
				if ( ! $this->checked_database_call(
					static function () use ( $wpdb, $items_table, $item_id ) {
						return $wpdb->get_row( $wpdb->prepare( 'SELECT translation_group_id FROM %i WHERE id = %d FOR UPDATE', $items_table, $item_id ) );
					},
					$group_readback
				) || ! is_object( $group_readback ) || ! property_exists( $group_readback, 'translation_group_id' )
					|| ! is_string( $group_readback->translation_group_id ) || $group_id !== $group_readback->translation_group_id
				) {
					return $this->relationship_failure( 'save' );
				}

				return Free_Library_Bibliography_Service::ensure_translation_source( $item_id, $translation_of_id );
			}
		);
	}

	/**
	 * Admit a canonical stored nonnegative integer without lossy coercion.
	 *
	 * @param mixed $value Stored scalar.
	 * @return int|false
	 */
	private function collection_stored_integer( mixed $value ): int|false {
		if ( is_int( $value ) ) {
			return $value >= 0 ? $value : false;
		}
		if ( ! is_string( $value ) || ! preg_match( '/^(0|[1-9][0-9]*)$/D', $value ) || (string) (int) $value !== $value ) {
			return false;
		}
		return (int) $value;
	}

	/**
	 * Read a bounded, unique canonical relation census, optionally locking it.
	 *
	 * @param string $table Canonical relation table.
	 * @param int    $item_id Locked item identifier.
	 * @param bool   $for_update Whether to lock current rows.
	 * @return list<int>|false
	 */
	private function collection_relationship_ids( string $table, int $item_id, bool $for_update ): array|false {
		global $wpdb;
		$suffix = $for_update ? ' FOR UPDATE' : '';
		$values = null;
		if ( ! $this->checked_database_call(
			static function () use ( $wpdb, $table, $item_id, $suffix ) {
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The suffix is a closed choice; the canonical table and item ID are prepared.
				return $wpdb->get_col( $wpdb->prepare( "SELECT collection_id FROM %i WHERE item_id = %d ORDER BY collection_id ASC LIMIT 201{$suffix}", $table, $item_id ) );
			},
			$values
		) || ! is_array( $values ) || ! array_is_list( $values ) || count( $values ) > 200 ) {
			return false;
		}
		$ids = array();
		foreach ( $values as $value ) {
			$id = $this->collection_stored_integer( $value );
			if ( false === $id || $id < 1 || isset( $ids[ $id ] ) ) {
				return false;
			}
			$ids[ $id ] = $id;
		}
		$ids = array_values( $ids );
		sort( $ids, SORT_NUMERIC );
		return $ids;
	}

	/**
	 * Persist the submitted collection relations for one item.
	 *
	 * @param mixed $item_id Raw owning item identity.
	 * @param mixed $collection_ids Raw selected collection identities.
	 * @param mixed $data Raw collection control fields.
	 * @return true|WP_Error Completed relationship write or finite failure.
	 */
	private function handle_collections( $item_id, $collection_ids, $data ) {
		global $wpdb;
		$db_manager = Free_Library_Database::instance();
		$rel_table  = $db_manager->get_table_name( 'collection_relationships' );
		$cols_table = $db_manager->get_table_name( 'collections' );
		try {
			$current_user_id = get_current_user_id();
			$is_admin        = free_library_is_editor_or_admin();
		} catch ( Throwable $error ) {
			return $this->relationship_failure( 'save' );
		}

		$item_id        = (int) $item_id;
		$append         = ! empty( $data['append_collections'] );
		$delete_ids     = isset( $data['delete_collections'] ) ? array_values(
			array_unique(
				array_filter(
					array_map( 'intval', (array) $data['delete_collections'] ),
					function ( $cid ) {
						return $cid > 0;
					}
				)
			)
		) : array();
		$collection_ids = array_values(
			array_unique(
				array_filter(
					array_map( 'intval', (array) $collection_ids ),
					function ( $cid ) {
						return $cid > 0;
					}
				)
			)
		);

		return $this->run_relationship_transaction(
			$item_id,
			array( $db_manager->get_table_name( 'items' ), $cols_table, $rel_table ),
			function () use ( $wpdb, $item_id, $collection_ids, $delete_ids, $append, $rel_table, $cols_table, $current_user_id, $is_admin ) {
				$existing_ids = $this->collection_relationship_ids( $rel_table, $item_id, false );
				if ( false === $existing_ids ) {
					return $this->relationship_failure( 'save' );
				}
				$lock_ids = array_values( array_unique( array_merge( $existing_ids, $collection_ids, $delete_ids ) ) );
				sort( $lock_ids, SORT_NUMERIC );
				if ( count( $lock_ids ) > 200 ) {
					return $this->relationship_failure( 'save' );
				}
				$collections = array();
				// Shelves that somebody else keeps private stay as they are, whoever saves the work (ADR-0226).
				$private   = Free_Library_Own_Works::are_kept() ? ', visibility' : '';
				$untouched = array();
				if ( ! empty( $lock_ids ) ) {
					$placeholders = implode( ', ', array_fill( 0, count( $lock_ids ), '%d' ) );
					$rows         = null;
					if ( ! $this->checked_database_call(
						static function () use ( $wpdb, $cols_table, $lock_ids, $placeholders, $private ) {
                            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Only generated integer placeholders are interpolated; the canonical table and sorted IDs are prepared.
							return $wpdb->get_results( $wpdb->prepare( "SELECT id, author_id, bp_group_id{$private} FROM %i WHERE id IN ({$placeholders}) ORDER BY id ASC FOR UPDATE", array_merge( array( $cols_table ), $lock_ids ) ) );
						},
						$rows
					) || ! is_array( $rows ) || ! array_is_list( $rows ) || count( $rows ) > count( $lock_ids ) ) {
						return $this->relationship_failure( 'save' );
					}
					foreach ( $rows as $collection ) {
						if ( ! is_object( $collection ) || ! isset( $collection->id, $collection->author_id, $collection->bp_group_id ) ) {
							return $this->relationship_failure( 'save' );
						}
						$id        = $this->collection_stored_integer( $collection->id );
						$author_id = $this->collection_stored_integer( $collection->author_id );
						$group_id  = $this->collection_stored_integer( $collection->bp_group_id );
						if ( false === $id || $id < 1 || false === $author_id || false === $group_id || ! in_array( $id, $lock_ids, true ) || isset( $collections[ $id ] ) ) {
							return $this->relationship_failure( 'save' );
						}
						$collections[ $id ] = array(
							'author_id'   => $author_id,
							'bp_group_id' => $group_id,
						);
						if ( '' !== $private && Free_Library_Own_Works::is_anothers( $collection, (int) $current_user_id ) ) {
							$untouched[ $id ] = true;
						}
					}
				}
				// A borrowed repeatable-read snapshot must agree with the current locking read.
				$locked_ids = $this->collection_relationship_ids( $rel_table, $item_id, true );
				if ( false === $locked_ids || $locked_ids !== $existing_ids ) {
					return $this->relationship_failure( 'save' );
				}
				$existing_lookup = array_flip( $existing_ids );

				$can_manage_membership = static function ( $collection_id ) use ( $collections, $current_user_id, $is_admin, $untouched ) {
					if ( ! isset( $collections[ $collection_id ] ) || isset( $untouched[ $collection_id ] ) ) {
						return false;
					}
					$collection = $collections[ $collection_id ];
					if ( $is_admin || $collection['author_id'] === (int) $current_user_id ) {
						return true;
					}
					return Free_Library_Group_Adapter::user_can_mutate_item_collection_relationship( $current_user_id, $collection['bp_group_id'] );
				};

				if ( ! $append ) {
					if ( $is_admin && array() === $untouched ) {
						$deleted = null;
						if ( ! $this->checked_database_call(
							static function () use ( $wpdb, $rel_table, $item_id ) {
								return $wpdb->delete( $rel_table, array( 'item_id' => $item_id ), array( '%d' ) ); },
							$deleted
						) ) {
							return $this->relationship_failure( 'save' );
						}
						$existing_lookup = array();
					} else {
						foreach ( $existing_ids as $existing_collection_id ) {
							if ( in_array( $existing_collection_id, $collection_ids, true ) ) {
								continue;
							}
							$may_delete = $can_manage_membership( $existing_collection_id );
							if ( $may_delete ) {
								$deleted = null;
								if ( ! $this->checked_database_call(
									static function () use ( $wpdb, $rel_table, $item_id, $existing_collection_id ) {
										return $wpdb->delete(
											$rel_table,
											array(
												'item_id' => $item_id,
												'collection_id' => $existing_collection_id,
											),
											array( '%d', '%d' )
										); },
									$deleted
								) ) {
									return $this->relationship_failure( 'save' );
								}
							}
						}
					}
				} elseif ( ! empty( $delete_ids ) ) {
					foreach ( $delete_ids as $collection_id ) {
						$may_delete = ( $is_admin && ! isset( $untouched[ $collection_id ] ) ) || $can_manage_membership( $collection_id );
						if ( $may_delete ) {
							$deleted = null;
							if ( ! $this->checked_database_call(
								static function () use ( $wpdb, $rel_table, $item_id, $collection_id ) {
									return $wpdb->delete(
										$rel_table,
										array(
											'item_id' => $item_id,
											'collection_id' => (int) $collection_id,
										),
										array( '%d', '%d' )
									); },
								$deleted
							) ) {
								return $this->relationship_failure( 'save' );
							}
						}
					}
				}

				foreach ( $collection_ids as $collection_id ) {
					if ( isset( $existing_lookup[ $collection_id ] ) ) {
						continue;
					}

					if ( ! $can_manage_membership( $collection_id ) ) {
						continue;
					}

					$inserted = null;
					if ( ! $this->checked_database_call(
						static function () use ( $wpdb, $rel_table, $item_id, $collection_id ) {
							return $wpdb->insert(
								$rel_table,
								array(
									'item_id'       => $item_id,
									'collection_id' => (int) $collection_id,
								),
								array( '%d', '%d' )
							);
						},
						$inserted
					) ) {
						return $this->relationship_failure( 'save' );
					}
				}
				return true;
			}
		);
	}

	/**
	 * Publish the existing optional BuddyPress activity projection.
	 *
	 * @param mixed $item_id Raw owning item identity.
	 * @return mixed Adapter result or false when the item row is absent.
	 */
	private function _add_buddypress_activity( $item_id ) {
		global $wpdb;
		$db_manager  = Free_Library_Database::instance();
		$items_table = $db_manager->get_table_name( 'items' );
		$terms_table = $db_manager->get_table_name( 'terms' );
		$rel_table   = $db_manager->get_table_name( 'term_relationships' );

		// Added 'is_recommendation' to the SELECT query.
		$item = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT author_id, id, is_recommendation FROM %i WHERE id = %d',
				$items_table,
				$item_id
			)
		);

		if ( ! $item ) {
			return false;
		}

		$user_id   = $item->author_id;
		$item_url  = free_library_get_item_permalink( $item->id );
		$user_link = Free_Library_Item_Activity_Adapter::get_item_activity_actor_link( $user_id );

		// Fetch the human-readable Type name (e.g., "Book", "Video").
		$type_name = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT t.name FROM %i t JOIN %i r ON t.term_id = r.term_id WHERE r.item_id = %d AND t.taxonomy = 'type' LIMIT 1",
				$terms_table,
				$rel_table,
				$item_id
			)
		);

		// Lowercase it, or fallback to 'resource' if no type is found.
		$type_display = $type_name ? strtolower( $type_name ) : __( 'resource', 'free-library' );

		// Create the dynamic action string.
		if ( ! empty( $item->is_recommendation ) ) {
			/* translators: %1$s: Actor link; %2$s: Library item type. */
			$action_text = sprintf( __( '%1$s published a new %2$s recommendation', 'free-library' ), $user_link, $type_display );
		} else {
			/* translators: %1$s: Actor link; %2$s: Library item type. */
			$action_text = sprintf( __( '%1$s published a new %2$s', 'free-library' ), $user_link, $type_display );
		}

		$content = '[free-library-activity-card item_id="' . intval( $item_id ) . '"]';

		return Free_Library_Item_Activity_Adapter::publish_item_activity(
			array(
				'user_id'      => $user_id,
				'component'    => FREE_LIBRARY_PREFIX,
				'type'         => 'new_library_item',
				'action'       => $action_text,
				'content'      => $content,
				'primary_link' => $item_url,
				'item_id'      => $item_id,
			)
		);
	}

	/**
	 * Release the admitted storage locks in their existing reverse order.
	 *
	 * @param int[] $acquired_item_ids Acquired identities, drained after each attempt.
	 * @return void All retained release attempts have been made.
	 */
	private function release_item_deletion_storage_locks( array &$acquired_item_ids ): void {
		while ( $acquired_item_ids ) {
			$locked_item_id = array_pop( $acquired_item_ids );
			try {
				Free_Library_Media_Storage_Migration::release_item_storage_lock( $locked_item_id );
			} catch ( Throwable $error ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Existing finite lock-release diagnostic.
				error_log( 'Free Library item deletion storage lock release failed.' );
			}
		}
	}

	/**
	 * Attempt the existing owned rollback once on the captured operation connection.
	 *
	 * @param wpdb $database Connection captured before deletion acquires locks.
	 * @param bool $transaction_open Whether this operation still owns an open unit.
	 * @return void The existing rollback attempt and finite diagnostic are retained.
	 */
	private function rollback_item_deletion_transaction( $database, bool &$transaction_open ): void {
		if ( ! $transaction_open ) {
			return;
		}
		$transaction_open = false;
		$rolled_back      = null;
		if ( ! $this->checked_database_call(
			static function () use ( $database ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Existing owned transaction control requires the captured operation connection.
				return $database->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
			},
			$rolled_back
		) ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Existing finite rollback diagnostic.
			error_log( 'Free Library item deletion rollback failed.' );
		}
	}

	/**
	 * Delete an admitted item tree and attempt independent postcommit follow-ups.
	 *
	 * @param int  $item_id Existing root item identity.
	 * @param bool $is_child Existing internal child-call flag.
	 * @return bool|WP_Error Existing deletion result or finite required follow-up failure.
	 * @throws Throwable Precommit failures retain their established exception behavior.
	 */
	public function delete_item( $item_id, $is_child = false ) {
		global $wpdb;

		if ( false !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
			return new WP_Error( 'rest_item_delete_transaction_failed', __( 'The item deletion transaction could not be started.', 'free-library' ), array( 'status' => 500 ) );
		}

		if ( ! $is_child ) {
			$schema_error = $this->require_1_7_schema();
			if ( is_wp_error( $schema_error ) ) {
				return $schema_error;
			}
		}

		// Resolve the complete hierarchy and all LMS references before any
		// thumbnail, caption, Drive, local, or database deletion begins.
		$preflight = $this->assert_item_tree_deletable( (int) $item_id );
		if ( is_wp_error( $preflight ) || false === $preflight ) {
			return $preflight;
		}

		$admitted_item_ids = array_fill_keys( $preflight, true );
		$acquired_item_ids = array();
		$transaction_open  = false;
		$rollback_database = $wpdb;

		$cleanup_ids                = array();
		$visited                    = array();
		$deleted_item_ids           = array();
		$periodical_parent_ids      = array();
		$generated_cover_references = array();
		try {
			// Admit the complete tree without waiting while accumulating locks.
			// No row lock or transaction starts until every advisory is held.
			foreach ( $preflight as $preflight_item_id ) {
				$storage_lock = Free_Library_Media_Storage_Migration::acquire_item_storage_lock( $preflight_item_id, 0 );
				if ( true !== $storage_lock ) {
					return $storage_lock;
				}
				$acquired_item_ids[] = $preflight_item_id;
			}
			$started = null;
			if ( ! $this->checked_database_call(
				static function () use ( $wpdb ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Existing owned transaction control requires the current connection.
					return $wpdb->query( 'START TRANSACTION' ); },
				$started
			) ) {
				return new WP_Error( 'rest_item_delete_transaction_failed', __( 'The item deletion transaction could not be started.', 'free-library' ), array( 'status' => 500 ) );
			}
			$transaction_open = true;
			$deleted          = $this->delete_item_rows( (int) $item_id, $admitted_item_ids, $visited, $cleanup_ids, $deleted_item_ids, $periodical_parent_ids, $generated_cover_references );
			if ( is_wp_error( $deleted ) || false === $deleted ) {
				$this->rollback_item_deletion_transaction( $rollback_database, $transaction_open );
				return $deleted;
			}

			$current_deleted_ids = array_values( array_unique( array_map( 'intval', $deleted_item_ids ) ) );
			sort( $current_deleted_ids, SORT_NUMERIC );
			if ( $preflight !== $current_deleted_ids ) {
				$this->rollback_item_deletion_transaction( $rollback_database, $transaction_open );
				return new WP_Error( 'library_item_tree_changed', __( 'The item hierarchy changed during deletion. Please retry.', 'free-library' ), array( 'status' => 409 ) );
			}

			$committed = null;
			if ( ! $this->checked_database_call(
				static function () use ( $wpdb ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Existing owned transaction control requires the current connection.
					return $wpdb->query( 'COMMIT AND NO CHAIN NO RELEASE' ); },
				$committed
			) ) {
				$this->rollback_item_deletion_transaction( $rollback_database, $transaction_open );
				return new WP_Error( 'rest_item_delete_commit_failed', __( 'The item deletion transaction could not be committed.', 'free-library' ), array( 'status' => 500 ) );
			}
			$transaction_open = false;
			$this->release_item_deletion_storage_locks( $acquired_item_ids );
			$cache_invalidation_failed = false;
			try {
				free_library_bump_public_cache_version();
			} catch ( Throwable $error ) {
				$cache_invalidation_failed = true;
			}
			$failed_activity_item_ids = array();
			if ( class_exists( 'Free_Library_Share_Links', false ) ) {
				Free_Library_Share_Links::delete_of_objects( 'item', $deleted_item_ids );
			}
			foreach ( $deleted_item_ids as $deleted_item_id ) {
				try {
					$activity_removed = Free_Library_Item_Activity_Adapter::remove_deleted_item_activity(
						array(
							'component' => FREE_LIBRARY_PREFIX,
							'item_id'   => (int) $deleted_item_id,
						)
					);
				} catch ( Throwable $error ) {
					$activity_removed = false;
				}
				if ( true !== $activity_removed ) {
					$failed_activity_item_ids[] = (int) $deleted_item_id;
				}
			}
			if ( class_exists( 'Free_Library_Periodical_Cover_Collage' ) ) {
				$surviving_parent_ids = array_diff( array_map( 'intval', array_keys( $periodical_parent_ids ) ), array_map( 'intval', $deleted_item_ids ) );
				foreach ( $surviving_parent_ids as $periodical_parent_id ) {
					try {
						$queued = Free_Library_Periodical_Cover_Collage::queue_parent( $periodical_parent_id, 'issue_deleted' );
						if ( is_wp_error( $queued ) ) {
                            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Optional parent dispatch failure has a finite diagnostic.
							error_log( 'Free Library periodical cover deletion follow-up deferred.' );
						}
					} catch ( Throwable $error ) {
                        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Optional parent dispatch failure has a finite diagnostic.
						error_log( 'Free Library periodical cover deletion follow-up deferred.' );
					}
				}
				if ( $generated_cover_references ) {
					try {
						Free_Library_Periodical_Cover_Collage::cleanup_deleted_item_references( $generated_cover_references );
					} catch ( Throwable $error ) {
                        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Optional generated-reference cleanup has a finite diagnostic.
						error_log( 'Free Library generated cover cleanup deferred.' );
					}
				}
			}
			if ( $cleanup_ids ) {
				try {
					$cleanup = $this->media_service->finalize_pending_deletions( $cleanup_ids );
					if ( is_wp_error( $cleanup ) ) {
                        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Optional media cleanup has a finite diagnostic.
						error_log( 'Free Library item media cleanup deferred.' );
					}
				} catch ( Throwable $error ) {
                    // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Optional media cleanup has a finite diagnostic.
					error_log( 'Free Library item media cleanup deferred.' );
				}
			}
			if ( $failed_activity_item_ids ) {
				$failure = new WP_Error(
					'item_activity_cleanup_failed',
					__( 'Items were deleted, but public activity removal could not be verified.', 'free-library' ),
					array(
						'status'            => 500,
						'item_id'           => (int) $item_id,
						'catalogue_deleted' => true,
						'activity_item_ids' => $failed_activity_item_ids,
					)
				);
				if ( $cache_invalidation_failed ) {
					$failure->add_data( array_merge( $failure->get_error_data(), array( 'cache_invalidation' => 'unverified' ) ) );
				}
				return $failure;
			}
			if ( $cache_invalidation_failed ) {
				return new WP_Error(
					'item_cache_invalidation_failed',
					__( 'Public cache invalidation could not be completed.', 'free-library' ),
					array(
						'status'             => 500,
						'item_id'            => (int) $item_id,
						'catalogue_deleted'  => true,
						'cache_invalidation' => 'unverified',
					)
				);
			}
			return true;
		} catch ( Throwable $e ) {
			$this->rollback_item_deletion_transaction( $rollback_database, $transaction_open );
			throw $e;
		} finally {
			$this->release_item_deletion_storage_locks( $acquired_item_ids );
		}
	}

	/**
	 * Preflight the exact current item tree and its attached versions for deletion.
	 *
	 * @param int $item_id Root item identity.
	 * @return list<int>|false|WP_Error Admitted tree identities, clean absence, or refusal.
	 */
	private function assert_item_tree_deletable( $item_id ) {
		global $wpdb;
		$db_manager     = Free_Library_Database::instance();
		$items_table    = $db_manager->get_table_name( 'items' );
		$versions_table = $db_manager->get_table_name( 'item_versions' );
		$queue          = array( (int) $item_id );
		$items          = array();

		while ( ! empty( $queue ) ) {
			$candidate = (int) array_shift( $queue );
			if ( $candidate <= 0 || isset( $items[ $candidate ] ) ) {
				continue;
			}
			$row      = null;
			$row_read = $this->checked_database_call(
				static function () use ( $wpdb, $items_table, $candidate ) {
					return $wpdb->get_row(
						$wpdb->prepare(
							'SELECT id, lms_mode, extra_data FROM %i WHERE id = %d',
							$items_table,
							$candidate
						)
					);
				},
				$row
			);
			if ( ! $row_read || ( null !== $row && ! is_object( $row ) ) ) {
				return new WP_Error( 'library_item_delete_lookup_failed', __( 'The item hierarchy could not be checked before deletion.', 'free-library' ), array( 'status' => 503 ) );
			}
			if ( null === $row ) {
				if ( $candidate === (int) $item_id ) {
					return false;
				}
				return new WP_Error( 'library_item_tree_changed', __( 'The item hierarchy changed during deletion preflight.', 'free-library' ), array( 'status' => 409 ) );
			}
			$items[ $candidate ] = $row;
			$children            = null;
			$children_read       = $this->checked_database_call(
				static function () use ( $wpdb, $items_table, $candidate ) {
					return $wpdb->get_col(
						$wpdb->prepare(
							'SELECT id FROM %i WHERE parent_id = %d ORDER BY id ASC',
							$items_table,
							$candidate
						)
					);
				},
				$children
			);
			if ( ! $children_read || ! is_array( $children ) ) {
				return new WP_Error( 'library_item_delete_lookup_failed', __( 'The item hierarchy could not be checked before deletion.', 'free-library' ), array( 'status' => 503 ) );
			}
			foreach ( $children as $child_id ) {
				if ( ! ( is_int( $child_id ) || ( is_string( $child_id ) && ctype_digit( $child_id ) ) ) || (int) $child_id <= 0 ) {
					return new WP_Error( 'library_item_delete_lookup_failed', __( 'The item hierarchy could not be checked before deletion.', 'free-library' ), array( 'status' => 503 ) );
				}
				if ( ! isset( $items[ (int) $child_id ] ) ) {
					$queue[] = (int) $child_id;
				}
			}
		}

		if ( ! $items ) {
			return false;
		}
		foreach ( $items as $item ) {
			$writable = free_library_assert_item_library_writable( $item );
			if ( true !== $writable ) {
				return $writable;
			}
		}

		$item_ids = array_map( 'intval', array_keys( $items ) );
		sort( $item_ids, SORT_NUMERIC );
		$version_ids   = null;
		$versions_read = $this->checked_database_call(
			static function () use ( $wpdb, $versions_table, $item_ids ) {
				return $wpdb->get_col(
					$wpdb->prepare(
						'SELECT id FROM %i WHERE item_id IN (' . implode( ',', array_fill( 0, count( $item_ids ), '%d' ) ) . ')',
						...array_merge( array( $versions_table ), $item_ids )
					)
				);
			},
			$version_ids
		);
		if ( ! $versions_read || ! is_array( $version_ids ) ) {
			return new WP_Error( 'library_item_delete_preflight_failed', __( 'The item media could not be checked before deletion.', 'free-library' ), array( 'status' => 503 ) );
		}
		foreach ( $version_ids as $version_id ) {
			if ( ! ( is_int( $version_id ) || ( is_string( $version_id ) && ctype_digit( $version_id ) ) ) || (int) $version_id <= 0 ) {
				return new WP_Error( 'library_item_delete_preflight_failed', __( 'The item media could not be checked before deletion.', 'free-library' ), array( 'status' => 503 ) );
			}
		}

		/**
		 * The public media service result is overridable; retain caller error and boolean checks.
		 *
		 * @var mixed $deletable Media service result.
		 */
		$deletable = $this->media_service->assert_versions_deletable( $version_ids, $item_ids );
		if ( true !== $deletable ) {
			return is_wp_error( $deletable ) ? $deletable : false;
		}
		return $item_ids;
	}

	/**
	 * Normalize IDs returned by an overridable media cleanup service.
	 *
	 * @param mixed $result Raw cleanup result.
	 * @param bool  $allow_completed Whether an exact true completion result is admitted.
	 * @return list<int>|WP_Error Admitted cleanup IDs or a finite refusal.
	 */
	private function normalize_item_cleanup_ids( $result, bool $allow_completed = false ): array|WP_Error {
		if ( $allow_completed && true === $result ) {
			return array();
		}
		if ( ! is_array( $result ) ) {
			return new WP_Error( 'library_item_delete_cleanup_invalid', __( 'The item media cleanup result could not be checked.', 'free-library' ), array( 'status' => 500 ) );
		}

		$cleanup_ids = array();
		foreach ( $result as $cleanup_id ) {
			if ( ! is_int( $cleanup_id ) || $cleanup_id <= 0 ) {
				return new WP_Error( 'library_item_delete_cleanup_invalid', __( 'The item media cleanup result could not be checked.', 'free-library' ), array( 'status' => 500 ) );
			}
			$cleanup_ids[] = $cleanup_id;
		}

		return $cleanup_ids;
	}

	/**
	 * Delete one recursively admitted item and collect its follow-up references.
	 *
	 * @param int             $item_id Current item identity.
	 * @param array<int,true> $admitted_item_ids Preflighted item identities.
	 * @param array<int,true> &$visited Current recursion-cycle guard.
	 * @param list<int>       &$cleanup_ids Media cleanup identities.
	 * @param list<int>       &$deleted_item_ids Deleted item identities.
	 * @param array<int,true> &$periodical_parent_ids Parent identities needing collage refresh.
	 * @param list<string>    &$generated_cover_references Generated cover paths requiring cleanup review.
	 * @return bool|WP_Error Completed deletion step or finite refusal.
	 */
	private function delete_item_rows( $item_id, array $admitted_item_ids, &$visited = array(), &$cleanup_ids = array(), &$deleted_item_ids = array(), &$periodical_parent_ids = array(), &$generated_cover_references = array() ) {
		global $wpdb;
		$item_id = (int) $item_id;
		if ( ! isset( $admitted_item_ids[ $item_id ] ) ) {
			return new WP_Error( 'library_item_tree_changed', __( 'The item hierarchy changed during deletion. Please retry.', 'free-library' ), array( 'status' => 409 ) );
		}
		if ( isset( $visited[ $item_id ] ) ) {
			return new WP_Error( 'library_item_cycle_detected', __( 'A circular item hierarchy prevented safe deletion.', 'free-library' ), array( 'status' => 409 ) );
		}
		$visited[ $item_id ]   = true;
		$db_manager            = Free_Library_Database::instance();
		$items_table           = $db_manager->get_table_name( 'items' );
		$item                  = null;
		$item_lookup_succeeded = $this->checked_database_call(
			static function () use ( $wpdb, $items_table, $item_id ) {
				return $wpdb->get_row(
					$wpdb->prepare(
						'SELECT * FROM %i WHERE id = %d FOR UPDATE',
						$items_table,
						$item_id
					)
				);
			},
			$item
		);
		if ( ! $item_lookup_succeeded || ( null !== $item && ! is_object( $item ) ) ) {
			return new WP_Error( 'library_item_delete_lookup_failed', __( 'The item hierarchy could not be checked before deletion.', 'free-library' ), array( 'status' => 503 ) );
		}
		if ( null === $item ) {
			return false;
		}
		if ( ! isset( $admitted_item_ids[ (int) ( $item->id ?? 0 ) ] ) ) {
			return new WP_Error( 'library_item_tree_changed', __( 'The item hierarchy changed during deletion. Please retry.', 'free-library' ), array( 'status' => 409 ) );
		}
		$writable = free_library_assert_item_library_writable( $item );
		if ( is_wp_error( $writable ) ) {
			return $writable;
		}
		if ( (int) ( $item->parent_id ?? 0 ) > 0 ) {
			$periodical_parent_ids[ (int) $item->parent_id ] = true;
		}
		if ( class_exists( 'Free_Library_Periodical_Cover_Collage' ) ) {
			$generated_cover_references = array_merge(
				$generated_cover_references,
				Free_Library_Periodical_Cover_Collage::deleted_item_references( $item )
			);
		}

		$children                  = null;
		$children_lookup_succeeded = $this->checked_database_call(
			static function () use ( $wpdb, $items_table, $item_id ) {
				return $wpdb->get_col(
					$wpdb->prepare(
						'SELECT id FROM %i WHERE parent_id = %d ORDER BY id ASC FOR UPDATE',
						$items_table,
						$item_id
					)
				);
			},
			$children
		);
		if ( ! $children_lookup_succeeded || ! is_array( $children ) ) {
			return new WP_Error( 'library_item_delete_lookup_failed', __( 'The item hierarchy could not be checked before deletion.', 'free-library' ), array( 'status' => 503 ) );
		}
		foreach ( $children as $child_id ) {
			$deleted = $this->delete_item_rows( (int) $child_id, $admitted_item_ids, $visited, $cleanup_ids, $deleted_item_ids, $periodical_parent_ids, $generated_cover_references );
			if ( is_wp_error( $deleted ) || false === $deleted ) {
				return $deleted;
			}
		}

		$media_deleted = $this->media_service->delete_all_media_for_item( $item_id, true );
		if ( is_wp_error( $media_deleted ) || false === $media_deleted ) {
			return $media_deleted;
		}
		$admitted_media_cleanup = $this->normalize_item_cleanup_ids( $media_deleted, true );
		if ( is_wp_error( $admitted_media_cleanup ) ) {
			return $admitted_media_cleanup;
		}
		$cleanup_ids = array_merge( $cleanup_ids, $admitted_media_cleanup );

		// Legacy Drive cover/source IDs are detached only. Only WordPress
		// attachments explicitly owned by this item receive durable deletion
		// tombstones and are finalized only after the item transaction commits.
		$cover_cleanup = $this->media_service->stage_managed_attachment_deletions(
			array_values( array_unique( array_filter( array( (int) ( $item->thumbnail_id ?? 0 ), (int) ( $item->og_thumbnail_id ?? 0 ) ) ) ) ),
			$item_id
		);
		if ( is_wp_error( $cover_cleanup ) ) {
			return $cover_cleanup;
		}
		$admitted_cover_cleanup = $this->normalize_item_cleanup_ids( $cover_cleanup );
		if ( is_wp_error( $admitted_cover_cleanup ) ) {
			return $admitted_cover_cleanup;
		}
		$cleanup_ids = array_merge( $cleanup_ids, $admitted_cover_cleanup );

		$item_deleted = $wpdb->delete( $items_table, array( 'id' => $item_id ) );
		if ( false === $item_deleted ) {
			return new WP_Error( 'rest_item_deletion_failed', __( 'The item row could not be deleted.', 'free-library' ), array( 'status' => 500 ) );
		}
		$deleted_item_ids[] = $item_id;

		// The sharing outbox is keyed by grant incarnation, so its rows go
		// before the item's grants. The read stays inside the deletion
		// transaction and a failed read refuses the whole deletion rather
		// than leaving another item's notification behind.
		$shared_access_table = $db_manager->get_table_name( 'shared_access' );
		$grant_ids           = null;
		$grants_read         = $this->checked_database_call(
			static function () use ( $wpdb, $shared_access_table, $item_id ) {
				return $wpdb->get_col(
					$wpdb->prepare(
						'SELECT id FROM %i WHERE entity_type = %s AND entity_id = %d',
						$shared_access_table,
						'item',
						$item_id
					)
				);
			},
			$grant_ids
		);
		if ( ! $grants_read || ! is_array( $grant_ids ) ) {
			return new WP_Error(
				'rest_item_dependency_deletion_failed',
				__( 'A dependent Library row could not be deleted.', 'free-library' ),
				array(
					'status' => 500,
					'table'  => $shared_access_table,
				)
			);
		}
		$grant_ids = array_values( array_unique( array_map( 'intval', $grant_ids ) ) );
		if ( $grant_ids ) {
			$share_notifications_table = $db_manager->get_table_name( 'share_notifications' );
			$notifications_deleted     = null;
			if ( ! $this->checked_database_call(
				static function () use ( $wpdb, $share_notifications_table, $grant_ids ) {
					$placeholders = implode( ',', array_fill( 0, count( $grant_ids ), '%d' ) );
					$sql          = $wpdb->prepare(
						// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Placeholder count is derived only from the admitted positive grant ID list.
						'DELETE FROM %i WHERE id IN (' . $placeholders . ')',
						array_merge( array( $share_notifications_table ), $grant_ids )
					);
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Exact prepared fixed-target delete inside the owned item deletion transaction.
					return is_string( $sql ) ? $wpdb->query( $sql ) : false;
				},
				$notifications_deleted
			) ) {
				return new WP_Error(
					'rest_item_dependency_deletion_failed',
					__( 'A dependent Library row could not be deleted.', 'free-library' ),
					array(
						'status' => 500,
						'table'  => $share_notifications_table,
					)
				);
			}
		}

		$dependent_deletes  = array(
			array( $db_manager->get_table_name( 'term_relationships' ), array( 'item_id' => $item_id ) ),
			array( $db_manager->get_table_name( 'item_author_relationships' ), array( 'item_id' => $item_id ) ),
			array( $db_manager->get_table_name( 'collection_relationships' ), array( 'item_id' => $item_id ) ),
			array( $db_manager->get_table_name( 'item_relations' ), array( 'parent_item_id' => $item_id ) ),
			array( $db_manager->get_table_name( 'item_relations' ), array( 'child_item_id' => $item_id ) ),
			array( $db_manager->get_table_name( 'reading_progress' ), array( 'item_id' => $item_id ) ),
			array( $db_manager->get_table_name( 'reading_annotations' ), array( 'item_id' => $item_id ) ),
			// Translation drafts, their histories and reader suggestions belong
			// to the deleted item; comments stay as ADR-0093 records. The
			// localization rows go first: the localization writers lock that
			// row FOR UPDATE before they touch its versions, so taking the
			// same order makes a concurrent writer wait here and then find
			// its row gone, instead of deadlocking against this transaction.
			array( $db_manager->get_table_name( 'item_localizations' ), array( 'item_id' => $item_id ) ),
			array( $db_manager->get_table_name( 'item_localization_versions' ), array( 'item_id' => $item_id ) ),
			array( $db_manager->get_table_name( 'item_localization_suggestions' ), array( 'item_id' => $item_id ) ),
			// Per-user grants on a vanished item would otherwise outlive it.
			array(
				$db_manager->get_table_name( 'shared_access' ),
				array(
					'entity_type' => 'item',
					'entity_id'   => $item_id,
				),
			),
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- The key names one work, and its index is used.
			array( $wpdb->usermeta, array( 'meta_key' => Free_Library_Ratings::key( $item_id ) ) ),
		);
		foreach ( $dependent_deletes as [ $table, $where ] ) {
			if ( false === $wpdb->delete( $table, $where ) ) {
				return new WP_Error(
					'rest_item_dependency_deletion_failed',
					__( 'A dependent Library row could not be deleted.', 'free-library' ),
					array(
						'status' => 500,
						'table'  => $table,
					)
				);
			}
		}
		unset( $visited[ $item_id ] );
		return true;
	}

	/**
	 * Replace supplied item taxonomy families through their transaction owner.
	 *
	 * @param int   $item_id Owning item identity.
	 * @param mixed $taxonomies Raw taxonomy payload keyed by taxonomy family.
	 * @param bool  $clear_all Whether an explicit empty map clears every relation.
	 * @return true|WP_Error Completed relationship write or finite failure.
	 */
	private function save_taxonomies( $item_id, $taxonomies, bool $clear_all = false ) {
		global $wpdb;
		$db_manager  = Free_Library_Database::instance();
		$rel_table   = $db_manager->get_table_name( 'term_relationships' );
		$terms_table = $db_manager->get_table_name( 'terms' );

		$families = array();
		$term_ids = array();
		if ( ! $clear_all ) {
			foreach ( (array) $taxonomies as $taxonomy_key => $term_values ) {
				$taxonomy = (string) $taxonomy_key;
				$prefix   = FREE_LIBRARY_PREFIX . '_';
				if ( str_starts_with( $taxonomy, $prefix ) ) {
					$taxonomy = substr( $taxonomy, strlen( $prefix ) );
				}
				$families[ $taxonomy ] = true;
				foreach ( is_array( $term_values ) ? $term_values : array( $term_values ) as $term_id ) {
					$term_id = (int) $term_id;
					if ( $term_id > 0 && ! isset( $term_ids[ $term_id ] ) ) {
						$term_ids[ $term_id ] = $term_id;
					}
				}
			}
			$untold   = Free_Library_Policy_Service::untold_categories( array_values( $term_ids ), (int) $item_id );
			if ( null === $untold ) {
				return $this->relationship_failure( 'save' );
			}
			$term_ids = array_diff_key( $term_ids, array_flip( $untold ) );
		}

		return $this->run_relationship_transaction(
			$item_id,
			array( $db_manager->get_table_name( 'items' ), $terms_table, $rel_table ),
			function () use ( $wpdb, $rel_table, $terms_table, $item_id, $term_ids, $families, $clear_all ) {
				if ( $clear_all ) {
					$deleted = null;
					if ( ! $this->checked_database_call(
						static function () use ( $wpdb, $rel_table, $item_id ) {
							return $wpdb->delete( $rel_table, array( 'item_id' => $item_id ) ); },
						$deleted
					) ) {
						return $this->relationship_failure( 'save' );
					}
				} else {
					foreach ( array_keys( $families ) as $taxonomy ) {
						$prepared = $wpdb->prepare(
							'DELETE FROM %i WHERE item_id = %d AND term_id IN (SELECT term_id FROM %i WHERE taxonomy = %s)',
							$rel_table,
							$item_id,
							$terms_table,
							$taxonomy
						);
						$deleted  = null;
						if ( ! is_string( $prepared ) || '' === $prepared || ! $this->checked_database_call(
							static function () use ( $wpdb, $prepared ) {
								// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Family replacement deletes only the checked prepared fixed-target relationship statement.
								return $wpdb->query( $prepared ); },
							$deleted
						) ) {
							return $this->relationship_failure( 'save' );
						}
					}
				}

				foreach ( $term_ids as $term_id ) {
					$inserted = null;
					if ( ! $this->checked_database_call(
						static function () use ( $wpdb, $rel_table, $item_id, $term_id ) {
							return $wpdb->insert(
								$rel_table,
								array(
									'item_id' => $item_id,
									'term_id' => $term_id,
								)
							); },
						$inserted
					) ) {
						return $this->relationship_failure( 'save' );
					}
				}
				return true;
			}
		);
	}
}
