<?php

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );

$GLOBALS['localization_rest_assertions'] = 0;
$GLOBALS['localization_rest_routes'] = array();
$GLOBALS['localization_rest_migration_ready'] = true;
$GLOBALS['localization_rest_localization_enabled'] = true;
$GLOBALS['localization_rest_variant_enabled'] = true;
$GLOBALS['localization_rest_manage_options'] = false;
$GLOBALS['localization_rest_can_edit'] = false;
$GLOBALS['localization_rest_writable'] = true;
$GLOBALS['localization_rest_editor'] = false;
$GLOBALS['localization_rest_lms_manager'] = false;
$GLOBALS['localization_rest_cache_bumps'] = 0;
$GLOBALS['localization_rest_cache_completion_success']     = true;
$GLOBALS['localization_rest_cache_completion_attempts']    = 0;
$GLOBALS['localization_rest_migration_ready_after_commit'] = false;
$GLOBALS['localization_rest_service_calls'] = array();
$GLOBALS['localization_rest_deleted_references'] = array();
$GLOBALS['localization_rest_current_user'] = 7;
$GLOBALS['localization_rest_item'] = array(
    'id'            => 51,
    'status'        => 'publish',
    'visibility'    => 'public',
    'access_level'  => 'default',
    'sharing_token' => 'opaque-share-token',
    'lms_mode'      => 0,
    'extra_data'    => array(),
);
$GLOBALS['localization_rest_item_lookup_calls'] = 0;
$GLOBALS['localization_rest_item_missing'] = false;

$GLOBALS['localization_rest_item_lookup_error'] = null;

$GLOBALS['localization_rest_public_localization_result'] = array(
	'item_id'            => 51,
	'language_code'      => 'pl',
	'title'              => 'Published title',
	'published_revision' => 2,
);

$GLOBALS['localization_rest_working_localization_result'] = array(
	'item_id'            => 51,
	'language_code'      => 'pl',
	'title'              => 'Working title',
	'published_revision' => 2,
);

$GLOBALS['localization_rest_localizations_result'] = array();
$GLOBALS['localization_rest_item_read_calls'] = 0;
$GLOBALS['localization_rest_item_edit_reads'] = 0;
$GLOBALS['localization_rest_policy_allowed'] = true;
$GLOBALS['localization_rest_policy_calls'] = array();
$GLOBALS['localization_rest_lms_state'] = 'allow';
$GLOBALS['localization_rest_lms_actions'] = array();
$GLOBALS['localization_rest_lms_helper_calls'] = 0;
$GLOBALS['localization_rest_share_token_calls'] = 0;

function free_library_get_item_for_permissions( $item ) {
	return $item;
}

class WP_REST_Controller {}

final class WP_Error {
    private $code;
    private $data;

    public function __construct( $code, $message = '', $data = array() ) {
        $this->code = $code;
        $this->data = $data;
    }

    public function get_error_code() {
        return $this->code;
    }

    public function get_error_data() {
        return $this->data;
    }
}

final class WP_REST_Response {
    public $data;
    public $status;

    public function __construct( $data, $status = 200 ) {
        $this->data = $data;
        $this->status = (int) $status;
    }
}

final class WP_REST_Server {
    const READABLE = 'READABLE';
    const CREATABLE = 'CREATABLE';
    const EDITABLE = 'EDITABLE';
}

final class Localization_REST_Request implements ArrayAccess {
    private $params;

    public function __construct( array $params = array() ) {
        $this->params = $params;
    }

    public function get_params() {
        return $this->params;
    }

    public function get_param( $name ) {
        return $this->params[ $name ] ?? null;
    }

    public function offsetExists( $offset ): bool {
        return array_key_exists( $offset, $this->params );
    }

    public function offsetGet( $offset ): mixed {
        return $this->params[ $offset ] ?? null;
    }

    public function offsetSet( $offset, $value ): void {
        $this->params[ $offset ] = $value;
    }

    public function offsetUnset( $offset ): void {
        unset( $this->params[ $offset ] );
    }
}

final class Free_Library_REST_API {
    public static function instance() {
        return new self();
    }

    public function get_namespace() {
        return 'free-library/v1';
    }
}

final class Free_Library_Database {
    public static function instance() {
        return new self();
    }

	/**
	 * Match the production table mapping for the selected REST families.
	 *
	 * @param string $name Logical Library table name.
	 * @return string Physical fixture table name.
	 */
	public function get_table_name( $name ) {
		return 'content_languages' === $name ? 'wp_iarf_content_languages' : 'wp_free_library_' . $name;
	}
}

final class Free_Library_Localization_Service {
    public function get_item_row( $item_id ) {
        $GLOBALS['localization_rest_item_lookup_calls']++;
		if ( $GLOBALS['localization_rest_item_lookup_error'] instanceof WP_Error ) {
			return $GLOBALS['localization_rest_item_lookup_error'];
		}
        if ( $GLOBALS['localization_rest_item_missing'] || (int) $item_id !== (int) $GLOBALS['localization_rest_item']['id'] ) {
            return null;
        }
        return $GLOBALS['localization_rest_item'];
    }

	/**
	 * Return the fixture-controlled working localization result.
	 *
	 * @param int    $item_id Item identifier.
	 * @param string $language Language code.
	 * @return mixed Configured fixture result.
	 */
	public function get_localization( $item_id, $language ) {
		$GLOBALS['localization_rest_service_calls'][] = array( 'get_localization', $item_id, $language );
		return $GLOBALS['localization_rest_working_localization_result'];
	}

	/**
	 * Return the fixture-controlled public localization result.
	 *
	 * @param int    $item_id Item identifier.
	 * @param string $language Language code.
	 * @return mixed Configured fixture result.
	 */
	public function get_public_localization( $item_id, $language ) {
		$GLOBALS['localization_rest_service_calls'][] = array( 'get_public_localization', $item_id, $language );
		return $GLOBALS['localization_rest_public_localization_result'];
	}

	/**
	 * Return the fixture-controlled localization list result.
	 *
	 * @param int  $item_id Item identifier.
	 * @param bool $include_drafts Whether draft rows are included.
	 * @return mixed Configured fixture result.
	 */
	public function list_localizations( $item_id, $include_drafts = false ) {
		$GLOBALS['localization_rest_service_calls'][] = array( 'list_localizations', $item_id, $include_drafts );
		return $GLOBALS['localization_rest_localizations_result'];
	}

    public function migration_required_error() {
        return new WP_Error( 'free_library_migration_required', '', array( 'status' => 503 ) );
    }

    public function save_localization( $item_id, $language, $data ) {
        $GLOBALS['localization_rest_service_calls'][] = array( 'save', $item_id, $language, $data );
        return array( 'item_id' => $item_id, 'language_code' => $language, 'content_revision' => 3 );
    }

    public function transition( $item_id, $language, $status, $revision, $replace_person_version = false ) {
        $GLOBALS['localization_rest_service_calls'][] = array( 'transition', $item_id, $language, $status, $revision, true === $replace_person_version );
        return array( 'item_id' => $item_id, 'workflow_status' => $status, 'content_revision' => (int) $revision + 1 );
    }

    public function unpublish( $item_id, $language, $revision ) {
        $GLOBALS['localization_rest_service_calls'][] = array( 'unpublish', $item_id, $language, $revision );
        return array( 'item_id' => $item_id, 'published_revision' => 0, 'content_revision' => (int) $revision + 1 );
    }

    public function schema_ready() {
        $GLOBALS['localization_rest_service_calls'][] = array( 'schema_ready' );
        return true;
    }

    public function build_media_tracks( $versions, $include_unready ) {
        return array();
    }
}

final class Free_Library_LMS_Authoring_Adapter {
    public static function authorize_library_operation( $action, $user_id = null ) {
        $GLOBALS['localization_rest_lms_actions'][] = array( $action, $user_id );
        if ( 'throw' === $GLOBALS['localization_rest_lms_state'] ) {
            throw new RuntimeException( 'test adapter failure' );
        }
        if ( 'malformed' === $GLOBALS['localization_rest_lms_state'] ) {
            return array( 'decision' => 'allow' );
        }
        if ( 'unavailable' === $GLOBALS['localization_rest_lms_state'] ) {
            return array(
                'decision' => 'unavailable',
                'reason' => 'authorization_failed',
                'action' => (string) $action,
                'contract_version' => 1,
                'source' => 'none',
            );
        }
		$allow  = in_array( $GLOBALS['localization_rest_lms_state'], array( 'allow', 'legacy-allow' ), true );
		$source = 'legacy-allow' === $GLOBALS['localization_rest_lms_state'] ? 'legacy' : 'gateway';
        return array(
            'decision' => $allow ? 'allow' : 'deny',
            'reason' => $allow ? 'legacy_global_lms_authoring' : 'policy_denied',
            'action' => (string) $action,
            'contract_version' => 1,
			'source'           => $allow ? $source : 'none',
        );
    }
}

final class Free_Library_Item_Read_Service {
    public function get_item_media_context_for_edit( $item_id ) {
        $GLOBALS['localization_rest_item_edit_reads']++;
        return array(
            'content_revision' => 5,
            'versions' => array(),
        );
    }

    public function get_item_media_context( $item_id, $share_token = '' ) {
        $GLOBALS['localization_rest_item_read_calls']++;
        $item = $GLOBALS['localization_rest_item'];
        $decision = Free_Library_Policy_Service::decide_item_metadata_view( $item, $share_token );
        if ( empty( $decision['allowed'] ) ) {
            return new WP_Error( 'rest_forbidden', 'You do not have permission to view this item.', array( 'status' => 403 ) );
        }
        return array(
            'content_revision' => 5,
            'versions' => array(),
        );
    }
}

final class Free_Library_Media_Service {
    public function canonicalize_subtitle_version( $version, $item_id, $language, $timeline_group ) {
        return array( 'source_value' => 'canonical-reference' );
    }

    public function enforce_canonical_subtitle( $item_id, $language, $timeline_group, $version_id ) {
        return true;
    }
}

final class Free_Library_Local_Storage {
    public function delete_file( $reference ) {
        $GLOBALS['localization_rest_deleted_references'][] = $reference;
        return true;
    }
}

// phpcs:disable Generic.Classes.DuplicateClassName.Found, Generic.Files.OneObjectStructurePerFile.MultipleFound -- This isolated fixture declares a compatible class double already used by its sibling test.
/**
 * Expose active transaction state on the REST fixture database.
 */
class Free_Library_Transaction_State {
	/**
	 * Return the database double's active transaction marker.
	 *
	 * @param Localization_REST_WPDB $db Database fixture.
	 * @return bool|null Active-state marker.
	 */
	public static function is_active( $db ) {
		++$db->transaction_state_check_count;
		return $db->active;
	}
}
// phpcs:enable Generic.Classes.DuplicateClassName.Found, Generic.Files.OneObjectStructurePerFile.MultipleFound

final class Localization_REST_WPDB {
	/**
	 * Whether this fixture owns an active transaction.
	 *
	 * @var bool|null
	 */
	public $active = false;
	/**
	 * Number of transaction-state admission checks made by this fixture.
	 *
	 * @var int
	 */
	public $transaction_state_check_count = 0;
	/**
	 * WordPress table prefix used by the strict language-registry reader.
	 *
	 * @var string
	 */
	public $prefix = 'wp_';

	/**
	 * Whether database error reporting is suppressed.
	 *
	 * @var bool
	 */
	public $suppress_errors = false;

	/**
	 * Set error suppression and return the previous state.
	 *
	 * @param bool $value New suppression state.
	 * @return bool Previous suppression state.
	 */
	public function suppress_errors( $value = true ) {
		$previous              = $this->suppress_errors;
		$this->suppress_errors = $value;
		return $previous;
	}
	/**
	 * Escape LIKE wildcards exactly as WordPress does.
	 *
	 * @param string $text Literal text.
	 * @return string Escaped text.
	 */
	public function esc_like( $text ) {
		return addcslashes( (string) $text, '_%\\' );
	}

    public $queries = array();
    public $inserts = array();
    public $updates = array();
    public $existing = null;
    public $item = null;
    public $version = null;
    public $language_in_use = false;
    public $table_exists = true;
    public $default_id = 1;
    public $fallback_id = 1;
	/**
	 * Stable IDs for the fixture's existing language rows.
	 *
	 * @var array<string,int>
	 */
	public $language_registry_ids = array(
		'en' => 1,
		'pl' => 2,
	);
	/**
	 * Number of language-table readiness probes performed.
	 *
	 * @var int
	 */
	public $language_table_lookup_count = 0;
	/**
	 * Physical rows exposed by the strict language-registry read.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	public $language_registry_rows = array(
		array(
			'language_code'  => 'en',
			'english_name'   => 'English',
			'native_name'    => 'English',
			'text_direction' => 'ltr',
			'enabled'        => 1,
			'sort_order'     => 0,
			'is_default'     => 1,
			'youtube_code'   => 'en',
		),
		array(
			'language_code'  => 'pl',
			'english_name'   => 'Polish',
			'native_name'    => 'Polski',
			'text_direction' => 'ltr',
			'enabled'        => 0,
			'sort_order'     => 1,
			'is_default'     => 0,
			'youtube_code'   => 'pl',
		),
	);
	/**
	 * Selected strict registry-read behavior for this fixture instance.
	 *
	 * @var string
	 */
	public $language_registry_read_mode = 'rows';
	/**
	 * Language code omitted by the configured strict-read fault.
	 *
	 * @var string
	 */
	public $language_registry_omit_code = 'pl';
	/**
	 * Number of strict registry reads attempted.
	 *
	 * @var int
	 */
	public $strict_language_read_count = 0;
	/**
	 * Number of post-commit registry table lookups attempted.
	 *
	 * @var int
	 */
	public $post_commit_language_table_lookup_count = 0;
	/**
	 * Number of SQL queries attempted after acknowledged commit.
	 *
	 * @var int
	 */
	public $post_commit_query_count = 0;
	/**
	 * Whether this fixture acknowledged the transaction commit.
	 *
	 * @var bool
	 */
	public $commit_acknowledged = false;
    public $fail_insert = false;
    public $fail_start = false;
    public $fail_commit = false;
    public $fail_table_lookup = false;
	/**
	 * Fail only the registry table lookup after acknowledged commit.
	 *
	 * @var bool
	 */
	public $fail_post_commit_language_table_lookup = false;
    public $fail_existing_lookup = false;
    public $fail_language_usage = false;
    public $fail_default_lookup = false;
    public $fail_fallback_lookup = false;
    public $fail_item_lookup = false;
    public $fail_version_lookup = false;
	/**
	 * Engine the registry-table storage probe reports.
	 *
	 * @var string
	 */
	public $language_table_engine = 'InnoDB';
	/**
	 * Whether a successful START TRANSACTION leaves the connection inactive.
	 *
	 * @var bool
	 */
	public $start_leaves_inactive = false;
    public $last_error = '';

	/**
	 * Reset this database double for one isolated language-save case.
	 *
	 * @return void
	 */
	public function reset_language_save_case() {
		$this->active                                  = false;
		$this->transaction_state_check_count           = 0;
		$this->prefix                                  = 'wp_';
		$this->suppress_errors                         = false;
		$this->queries                                 = array();
		$this->inserts                                 = array();
		$this->updates                                 = array();
		$this->existing                                = null;
		$this->item                                    = null;
		$this->version                                 = null;
		$this->language_in_use                         = false;
		$this->table_exists                            = true;
		$this->default_id                              = 1;
		$this->fallback_id                             = 1;
		$this->language_registry_ids                   = array(
			'en' => 1,
			'pl' => 2,
		);
		$this->language_table_lookup_count             = 0;
		$this->language_registry_rows                  = array(
			array(
				'language_code'  => 'en',
				'english_name'   => 'English',
				'native_name'    => 'English',
				'text_direction' => 'ltr',
				'enabled'        => 1,
				'sort_order'     => 0,
				'is_default'     => 1,
				'youtube_code'   => 'en',
			),
			array(
				'language_code'  => 'pl',
				'english_name'   => 'Polish',
				'native_name'    => 'Polski',
				'text_direction' => 'ltr',
				'enabled'        => 0,
				'sort_order'     => 1,
				'is_default'     => 0,
				'youtube_code'   => 'pl',
			),
		);
		$this->language_registry_read_mode             = 'rows';
		$this->language_registry_omit_code             = 'pl';
		$this->strict_language_read_count              = 0;
		$this->post_commit_language_table_lookup_count = 0;
		$this->post_commit_query_count                 = 0;
		$this->commit_acknowledged                     = false;
		$this->fail_insert                             = false;
		$this->fail_start                              = false;
		$this->fail_commit                             = false;
		$this->fail_table_lookup                       = false;
		$this->fail_post_commit_language_table_lookup  = false;
		$this->fail_existing_lookup                    = false;
		$this->fail_language_usage                     = false;
		$this->fail_default_lookup                     = false;
		$this->fail_fallback_lookup                    = false;
		$this->fail_item_lookup                        = false;
		$this->fail_version_lookup                     = false;
		$this->language_table_engine                   = 'InnoDB';
		$this->start_leaves_inactive                   = false;
		$this->last_error                              = '';
	}
    public function prepare( $query, ...$args ) {
        return (string) $query;
    }

    public function get_var( $query ) {
        $query = (string) $query;
        $this->last_error = '';
		if ( false !== strpos( $query, 'SELECT ENGINE FROM information_schema' ) ) {
			return $this->language_table_engine;
		}
        if ( false !== strpos( $query, 'SHOW TABLES LIKE' ) ) {
			++$this->language_table_lookup_count;
			if ( $this->commit_acknowledged ) {
				++$this->post_commit_language_table_lookup_count;
			}
            if ( $this->fail_table_lookup ) {
                $this->last_error = 'table lookup failed';
                return null;
			}
			if ( $this->commit_acknowledged && $this->fail_post_commit_language_table_lookup ) {
				$this->last_error = 'post-commit table lookup failed';
				return null;
            }
			return $this->table_exists ? 'wp_iarf_content_languages' : null;
        }
        if ( false !== strpos( $query, 'UNION SELECT 1' ) ) {
            if ( $this->fail_language_usage ) {
                $this->last_error = 'language usage lookup failed';
                return null;
            }
            return $this->language_in_use ? 1 : null;
        }
        if ( false !== strpos( $query, 'enabled = 1 AND is_default = 1' ) ) {
            if ( $this->fail_default_lookup ) {
                $this->last_error = 'default lookup failed';
                return null;
            }
            return $this->default_id;
        }
        if ( false !== strpos( $query, 'ORDER BY sort_order ASC' ) ) {
            if ( $this->fail_fallback_lookup ) {
                $this->last_error = 'fallback lookup failed';
                return null;
            }
            return $this->fallback_id;
        }
        return null;
    }

    public function get_results( $query, $output = null ) {
        $this->queries[] = (string) $query;
		$query           = (string) $query;
		$registry_select = 'SELECT language_code, english_name, native_name, text_direction, enabled, sort_order, is_default, youtube_code FROM ';
		$registry_order  = ' ORDER BY sort_order ASC, language_code ASC';
		$display_read    = 0 === strpos( $query, 'SELECT language_code, english_name, native_name FROM ' );
		if ( $display_read ) {
			$registry_select = 'SELECT language_code, english_name, native_name FROM ';
			$registry_order  = ' WHERE enabled = 1 ORDER BY sort_order ASC, language_code ASC';
		}
		if ( 0 !== strpos( $query, $registry_select ) || substr( $query, -strlen( $registry_order ) ) !== $registry_order ) {
			return array();
		}
		$table = substr( $query, strlen( $registry_select ), -strlen( $registry_order ) );
		if ( ! in_array( $table, array( '%i', 'wp_iarf_content_languages', '`wp_iarf_content_languages`' ), true ) ) {
			return array();
		}
		if ( ! $display_read ) {
			++$this->strict_language_read_count;
		}
		$this->last_error = '';
		$rows             = $this->language_registry_rows;
		if ( $display_read ) {
			$rows = array_values( array_filter( $rows, static fn ( $row ) => ! empty( $row['enabled'] ) ) );
		}
		usort(
			$rows,
			static function ( $left, $right ) {
				$order = (int) ( $left['sort_order'] ?? 0 ) <=> (int) ( $right['sort_order'] ?? 0 );
				return 0 !== $order ? $order : strcmp( (string) ( $left['language_code'] ?? '' ), (string) ( $right['language_code'] ?? '' ) );
			}
		);
		if ( $display_read ) {
			$rows = array_map( static fn ( $row ) => array_intersect_key( $row, array_flip( array( 'language_code', 'english_name', 'native_name' ) ) ), $rows );
		}
		switch ( $this->language_registry_read_mode ) {
			case 'error_with_stale_rows':
				$this->last_error = 'language registry read failed';
				return $rows;
			case 'null':
				return null;
			case 'empty':
				return array();
			case 'omit_requested':
				return array_values(
					array_filter(
						$rows,
						function ( $row ) {
							return (string) ( $row['language_code'] ?? '' ) !== $this->language_registry_omit_code;
						}
					)
				);
			case 'malformed_row':
				return array( array( 'language_code' => 'pl' ) );
			case 'scalar_row':
				return array( 'pl' );
			case 'non_list':
				return array( 'unexpected-key' => $rows[0] );
			case 'throw':
				throw new RuntimeException( 'Synthetic language registry read failure.' );
		}
		return $rows;
    }

    public function get_row( $query, $output = null ) {
        $query = (string) $query;
        $this->last_error = '';
        if ( false !== strpos( $query, 'SELECT content_revision' ) ) {
            if ( $this->fail_item_lookup ) {
                $this->last_error = 'item lookup failed';
                return null;
            }
            return $this->item;
        }
		if ( false !== strpos( $query, 'FROM wp_free_library_item_versions' ) || false !== strpos( $query, 'SELECT * FROM %i' ) ) {
            if ( $this->fail_version_lookup ) {
                $this->last_error = 'version lookup failed';
                return null;
            }
            return $this->version;
        }
        if ( $this->fail_existing_lookup ) {
            $this->last_error = 'existing language lookup failed';
            return null;
        }
        return $this->existing;
    }

    public function query( $query ) {
        $query = (string) $query;
        $this->queries[] = $query;
        $this->last_error = '';
		if ( $this->commit_acknowledged ) {
			++$this->post_commit_query_count;
		}
        if ( 'START TRANSACTION' === $query && $this->fail_start ) {
            $this->last_error = 'transaction start failed';
            return false;
        }
		if ( 'COMMIT AND NO CHAIN NO RELEASE' === $query && $this->fail_commit ) {
            $this->last_error = 'transaction commit failed';
            return false;
        }
		if ( 'COMMIT AND NO CHAIN NO RELEASE' === $query ) {
			$this->commit_acknowledged = true;
		}
		if ( false !== strpos( $query, 'SET is_default = 0' ) && false !== strpos( $query, 'WHERE is_default = 1' ) ) {
			foreach ( $this->language_registry_rows as $index => $row ) {
				if ( 1 === (int) ( $row['is_default'] ?? 0 ) ) {
					$this->language_registry_rows[ $index ]['is_default'] = 0;
				}
			}
			$this->default_id = null;
			return 1;
		}
		if ( 'START TRANSACTION' === $query ) {
			if ( ! $this->start_leaves_inactive ) {
				$this->active = true;
			}
		}
		if ( in_array( $query, array( 'COMMIT AND NO CHAIN NO RELEASE', 'ROLLBACK AND NO CHAIN NO RELEASE' ), true ) ) {
			$this->active = false;
		}
		if ( false !== strpos( $query, 'UPDATE wp_free_library_items SET content_revision' ) || false !== strpos( $query, 'UPDATE %i SET content_revision' ) ) {
            return 1;
        }
        return 0;
    }

    public function insert( $table, $data ) {
        $this->last_error = '';
        $this->inserts[] = array( $table, $data );
		if ( $this->fail_insert ) {
			return false;
		}
		if ( 'wp_iarf_content_languages' === $table && is_array( $data ) ) {
			$this->persist_language_registry_row( $data );
		}
		return 1;
    }

    public function update( $table, $data, $where ) {
        $this->last_error = '';
        $this->updates[] = array( $table, $data, $where );
		if ( 'wp_free_library_item_versions' === $table && is_array( $this->version ) ) {
			$this->version = array_merge( $this->version, $data );
		}
		if ( 'wp_iarf_content_languages' === $table && is_array( $data ) ) {
			if ( array_key_exists( 'language_code', $data ) ) {
				$this->persist_language_registry_row( $data );
			} elseif ( isset( $where['id'] ) ) {
				$language_code = array_search( (int) $where['id'], $this->language_registry_ids, true );
				if ( is_string( $language_code ) ) {
					$this->persist_language_registry_row( $data, $language_code );
				}
			} elseif ( isset( $where['is_default'] ) && 1 === (int) $where['is_default'] && 0 === (int) ( $data['is_default'] ?? 1 ) ) {
				foreach ( $this->language_registry_rows as $index => $row ) {
					if ( 1 === (int) ( $row['is_default'] ?? 0 ) ) {
						$this->language_registry_rows[ $index ]['is_default'] = 0;
					}
				}
				$this->default_id = null;
			}
		}
        return 1;
    }

	/**
	 * Apply a registry write to the fixture's persisted language rows.
	 *
	 * @param array  $data Language values written by the controller.
	 * @param string $code Language code selected from the stored row ID.
	 * @return void
	 */
	private function persist_language_registry_row( $data, $code = '' ) {
		$code = (string) ( $data['language_code'] ?? $code );
		if ( '' === $code ) {
			return;
		}
		if ( ! isset( $this->language_registry_ids[ $code ] ) ) {
			$this->language_registry_ids[ $code ] = count( $this->language_registry_ids ) + 1;
		}
		if ( 1 === (int) ( $data['is_default'] ?? 0 ) ) {
			foreach ( $this->language_registry_rows as $index => $row ) {
				$this->language_registry_rows[ $index ]['is_default'] = 0;
			}
		}
		$defaults = array(
			'language_code'  => $code,
			'english_name'   => '',
			'native_name'    => '',
			'text_direction' => 'ltr',
			'enabled'        => 0,
			'sort_order'     => 0,
			'is_default'     => 0,
			'youtube_code'   => $code,
		);
		$updated  = false;
		foreach ( $this->language_registry_rows as $index => $row ) {
			if ( (string) ( $row['language_code'] ?? '' ) === $code ) {
				$this->language_registry_rows[ $index ] = array_merge( $defaults, $row, $data );
				$updated                                = true;
				break;
			}
		}
		if ( ! $updated ) {
			$this->language_registry_rows[] = array_merge( $defaults, $data );
		}
		if ( 1 === (int) ( $data['is_default'] ?? 0 ) ) {
			$this->default_id = $this->language_registry_ids[ $code ];
		} elseif ( isset( $this->language_registry_ids[ $code ] ) && (int) $this->default_id === $this->language_registry_ids[ $code ] ) {
			$this->default_id = null;
		}
	}
}

function register_rest_route( $namespace, $route, $handlers ) {
    foreach ( $handlers as $handler ) {
        $GLOBALS['localization_rest_routes'][] = array(
            'namespace' => $namespace,
            'route' => $route,
            'method' => $handler['methods'],
            'callback' => $handler['callback'][1],
            'permission' => $handler['permission_callback'][1],
            'args' => isset( $handler['args'] ) && is_array( $handler['args'] ) ? array_keys( $handler['args'] ) : array(),
        );
    }
}

function __( $value, $domain = null ) { return $value; }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function current_user_can( $capability ) { return 'manage_options' === $capability && ! empty( $GLOBALS['localization_rest_manage_options'] ); }
/**
 * Check the fixture's migration-readiness gate.
 *
 * @return bool Whether migration has completed.
 */
function free_library_localization_migration_ready() {
	$db = $GLOBALS['wpdb'] ?? null;
	if ( ! empty( $GLOBALS['localization_rest_migration_ready_after_commit'] ) && $db instanceof Localization_REST_WPDB && $db->commit_acknowledged ) {
		return false;
	}
	return ! empty( $GLOBALS['localization_rest_migration_ready'] );
}
function free_library_localization_feature_enabled() { return ! empty( $GLOBALS['localization_rest_localization_enabled'] ); }
function free_library_variant_player_feature_enabled() { return ! empty( $GLOBALS['localization_rest_variant_enabled'] ); }
function free_library_assert_item_library_writable( $item_id ) { return $GLOBALS['localization_rest_writable']; }
function free_library_user_can_edit_item( $item_id ) { return ! empty( $GLOBALS['localization_rest_can_edit'] ); }
function free_library_is_editor_or_admin() { return ! empty( $GLOBALS['localization_rest_editor'] ); }
function is_user_logged_in() { return (int) $GLOBALS['localization_rest_current_user'] > 0; }
function free_library_current_user_has_member_access() {
    $GLOBALS['localization_rest_policy_calls'][] = array( 'operation' => 'canonical' );
    return ! empty( $GLOBALS['localization_rest_policy_allowed'] );
}
function get_option( $name, $default = false ) {
    if ( 'free_library_catalogue_visibility' === $name || 'free_library_access_visibility' === $name ) {
        return 'members_only';
    }
    return $default;
}
function iarf_user_can_manage_lms_courses() { $GLOBALS['localization_rest_lms_helper_calls']++; return ! empty( $GLOBALS['localization_rest_lms_manager'] ); }
function get_current_user_id() { return (int) $GLOBALS['localization_rest_current_user']; }
function free_library_get_request_share_token( $request ) {
    $GLOBALS['localization_rest_share_token_calls']++;
    return (string) ( $request->get_param( 'share_token' ) ?? '' );
}
/**
 * Mirror WordPress 7.1.3 REST boolean-sanitizer coercion.
 *
 * @param mixed $value Raw request value.
 * @return bool Sanitized boolean.
 */
function rest_sanitize_boolean( $value ) {
	if ( is_string( $value ) ) {
		$value = strtolower( $value );
		if ( in_array( $value, array( 'false', '0' ), true ) ) {
			$value = false;
		}
	}

	return (bool) $value;
}
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $value ) ); }
function current_time( $type ) { return '2026-08-13 12:00:00'; }
function free_library_bump_public_cache_version() { $GLOBALS['localization_rest_cache_bumps']++; }

// phpcs:disable Generic.Classes.DuplicateClassName.Found, Generic.Files.OneObjectStructurePerFile.MultipleFound -- Isolated fixture double for the production cache-completion boundary.
/**
 * Isolated completion double used by the localization REST fixture.
 */
final class Free_Library_Public_Cache_Completion {
	/**
	 * Complete the fixture's public-cache invalidation proof.
	 *
	 * @return bool Whether cache invalidation completed.
	 */
	public static function complete(): bool {
		++$GLOBALS['localization_rest_cache_completion_attempts'];
		if ( empty( $GLOBALS['localization_rest_cache_completion_success'] ) ) {
			return false;
		}
		free_library_bump_public_cache_version();
		return true;
	}
}
// phpcs:enable Generic.Classes.DuplicateClassName.Found, Generic.Files.OneObjectStructurePerFile.MultipleFound

/**
 * Reset cache-completion and post-commit readiness controls for an isolated case.
 *
 * @return void
 */
function localization_rest_reset_language_completion_fixture() {
	$GLOBALS['localization_rest_cache_completion_success']     = true;
	$GLOBALS['localization_rest_cache_completion_attempts']    = 0;
	$GLOBALS['localization_rest_migration_ready_after_commit'] = false;
}

function localization_rest_assert( $condition, $label ) {
    if ( ! $condition ) {
        fwrite( STDERR, 'FAIL: ' . $label . "\n" );
        exit( 1 );
    }
    $GLOBALS['localization_rest_assertions']++;
}

function localization_rest_error_is( $value, $code, $status ) {
    return $value instanceof WP_Error
        && $code === $value->get_error_code()
        && $status === (int) ( $value->get_error_data()['status'] ?? 0 );
}

function localization_rest_reset_policy_fixture() {
    $GLOBALS['localization_rest_migration_ready'] = true;
    $GLOBALS['localization_rest_localization_enabled'] = true;
    $GLOBALS['localization_rest_variant_enabled'] = true;
    $GLOBALS['localization_rest_item'] = array(
        'id'            => 51,
        'status'        => 'publish',
        'visibility'    => 'public',
        'access_level'  => 'default',
        'sharing_token' => 'opaque-share-token',
        'lms_mode'      => 0,
        'extra_data'    => array(),
    );
    $GLOBALS['localization_rest_item_lookup_calls'] = 0;
    $GLOBALS['localization_rest_item_missing'] = false;

	$GLOBALS['localization_rest_item_lookup_error'] = null;

	$GLOBALS['localization_rest_public_localization_result'] = array(
		'item_id'            => 51,
		'language_code'      => 'pl',
		'title'              => 'Published title',
		'published_revision' => 2,
	);

	$GLOBALS['localization_rest_working_localization_result'] = array(
		'item_id'            => 51,
		'language_code'      => 'pl',
		'title'              => 'Working title',
		'published_revision' => 2,
	);

	$GLOBALS['localization_rest_localizations_result'] = array();
	$GLOBALS['localization_rest_item_read_calls']      = 0;
	$GLOBALS['localization_rest_item_edit_reads']      = 0;
    $GLOBALS['localization_rest_can_edit'] = false;
	$GLOBALS['localization_rest_policy_allowed']       = true;
	$GLOBALS['localization_rest_policy_calls']         = array();
	$GLOBALS['localization_rest_service_calls']        = array();

	$GLOBALS['localization_rest_lms_state']         = 'allow';
	$GLOBALS['localization_rest_lms_actions']       = array();
	$GLOBALS['localization_rest_lms_helper_calls']  = 0;
    $GLOBALS['localization_rest_share_token_calls'] = 0;
}

$GLOBALS['wpdb'] = new Localization_REST_WPDB();

require_once dirname( __DIR__ ) . '/free-library/includes/free-library-language-registry.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-lms-projection-classifier.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-policy-service.php';
require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-localizations-controller.php';

$controller = new Free_Library_REST_Localizations_Controller();
$controller->register_routes();
$expected_routes = array(
    array( '/languages', WP_REST_Server::READABLE, 'get_languages', 'read_languages_permissions_check' ),
    array( '/languages', WP_REST_Server::CREATABLE, 'save_language', 'manage_languages_permissions_check' ),
    array( '/languages/(?P<language>[A-Za-z0-9_-]{2,35})', WP_REST_Server::EDITABLE, 'save_language', 'manage_languages_permissions_check' ),
    array( '/items/(?P<id>[\d]+)/localizations', WP_REST_Server::READABLE, 'get_localizations', 'read_localizations_permissions_check' ),
    array( '/items/(?P<id>[\d]+)/localizations', WP_REST_Server::CREATABLE, 'save_localization', 'write_localization_permissions_check' ),
    array( '/items/(?P<id>[\d]+)/localizations/(?P<language>[A-Za-z0-9_-]{2,35})', WP_REST_Server::READABLE, 'get_localization', 'read_localizations_permissions_check' ),
    array( '/items/(?P<id>[\d]+)/localizations/(?P<language>[A-Za-z0-9_-]{2,35})', WP_REST_Server::EDITABLE, 'save_localization', 'write_localization_permissions_check' ),
    array( '/items/(?P<id>[\d]+)/localizations/(?P<language>[A-Za-z0-9_-]{2,35})/transition', WP_REST_Server::CREATABLE, 'transition_localization', 'write_localization_permissions_check' ),
    array( '/items/(?P<id>[\d]+)/localizations/(?P<language>[A-Za-z0-9_-]{2,35})/unpublish', WP_REST_Server::CREATABLE, 'unpublish_localization', 'publish_localization_permissions_check' ),
    array( '/items/(?P<id>[\d]+)/media-variants', WP_REST_Server::READABLE, 'get_media_variants', 'read_media_variants_permissions_check' ),
    array( '/items/(?P<id>[\d]+)/media-variants/(?P<version_id>[\d]+)', WP_REST_Server::EDITABLE, 'update_media_variant', 'write_media_variant_permissions_check' ),
);
$actual_routes = array_map( static function( $route ) {
    return array( $route['route'], $route['method'], $route['callback'], $route['permission'] );
}, $GLOBALS['localization_rest_routes'] );
localization_rest_assert( $expected_routes === $actual_routes, 'localization-rest-registers-the-exact-eleven-route-handlers' );

$transition_route_args = array();
foreach ( $GLOBALS['localization_rest_routes'] as $localization_route ) {
    if ( '/items/(?P<id>[\d]+)/localizations/(?P<language>[A-Za-z0-9_-]{2,35})/transition' === $localization_route['route'] ) {
        $transition_route_args = $localization_route['args'];
    }
}
sort( $transition_route_args );
localization_rest_assert( array( 'provenance', 'replace_person_version' ) === $transition_route_args, 'localization-rest-transition-schema-accepts-the-replacement-flag' );

$public_item_request = new Localization_REST_Request( array( 'id' => 51 ) );
$edit_item_request = new Localization_REST_Request( array( 'id' => 51, 'context' => 'edit' ) );

localization_rest_reset_policy_fixture();
$public_localization_error = new WP_Error( 'catalogue_unavailable', 'The catalogue is temporarily unavailable.', array( 'status' => 503 ) );

$GLOBALS['localization_rest_public_localization_result'] = $public_localization_error;

$single_localization_request = new Localization_REST_Request(
	array(
		'id'       => 51,
		'language' => 'pl',
	)
);

$response = $controller->get_localization( $single_localization_request );
localization_rest_assert( $public_localization_error === $response && localization_rest_error_is( $response, 'catalogue_unavailable', 503 ), 'localization-rest-public-single-localization-get-propagates-the-same-unavailable-error' );
localization_rest_assert( array( array( 'get_public_localization', 51, 'pl' ) ) === $GLOBALS['localization_rest_service_calls'], 'localization-rest-public-single-localization-get-uses-the-public-service-read' );

localization_rest_reset_policy_fixture();
$working_localization_error = new WP_Error( 'catalogue_unavailable', 'The catalogue is temporarily unavailable.', array( 'status' => 503 ) );

$GLOBALS['localization_rest_working_localization_result'] = $working_localization_error;

$GLOBALS['localization_rest_can_edit'] = true;

$working_localization_request = new Localization_REST_Request(
	array(
		'id'       => 51,
		'language' => 'pl',
		'context'  => 'edit',
	)
);

$response = $controller->get_localization( $working_localization_request );
localization_rest_assert( $working_localization_error === $response && localization_rest_error_is( $response, 'catalogue_unavailable', 503 ), 'localization-rest-working-single-localization-get-propagates-the-same-unavailable-error' );
localization_rest_assert( array( array( 'get_localization', 51, 'pl' ) ) === $GLOBALS['localization_rest_service_calls'], 'localization-rest-working-single-localization-get-uses-the-working-service-read' );

localization_rest_reset_policy_fixture();
$GLOBALS['localization_rest_public_localization_result'] = null;

$response = $controller->get_localization( $single_localization_request );
localization_rest_assert( localization_rest_error_is( $response, 'localization_not_found', 404 ), 'localization-rest-clean-single-localization-absence-retains-404' );

localization_rest_reset_policy_fixture();
$healthy_localization = array(
	'item_id'            => 51,
	'language_code'      => 'pl',
	'title'              => 'Published title',
	'published_revision' => 2,
);

$GLOBALS['localization_rest_public_localization_result'] = $healthy_localization;

$response = $controller->get_localization( $single_localization_request );
localization_rest_assert( $response instanceof WP_REST_Response && 200 === $response->status && $healthy_localization === $response->data, 'localization-rest-healthy-single-localization-get-retains-200-row-response' );

localization_rest_reset_policy_fixture();
$list_localization_error = new WP_Error( 'catalogue_unavailable', 'The catalogue is temporarily unavailable.', array( 'status' => 503 ) );

$GLOBALS['localization_rest_localizations_result'] = $list_localization_error;

$response = $controller->get_localizations( $public_item_request );
localization_rest_assert( $list_localization_error === $response && localization_rest_error_is( $response, 'catalogue_unavailable', 503 ) && ! ( $response instanceof WP_REST_Response ), 'localization-rest-list-get-propagates-unavailable-without-a-success-body' );

localization_rest_reset_policy_fixture();
$item_read_error = new WP_Error( 'catalogue_unavailable', 'The catalogue is temporarily unavailable.', array( 'status' => 503 ) );

$GLOBALS['localization_rest_item_lookup_error'] = $item_read_error;

$permission = $controller->read_localizations_permissions_check( $public_item_request );
localization_rest_assert( $item_read_error === $permission && localization_rest_error_is( $permission, 'catalogue_unavailable', 503 ), 'localization-rest-public-read-permission-propagates-item-read-unavailable' );
localization_rest_assert( array() === $GLOBALS['localization_rest_policy_calls'] && 0 === $GLOBALS['localization_rest_share_token_calls'] && 1 === $GLOBALS['localization_rest_item_lookup_calls'], 'localization-rest-item-read-failure-stops-before-policy-or-item-field-access' );

localization_rest_reset_policy_fixture();
$GLOBALS['localization_rest_migration_ready'] = false;
$permission = $controller->read_localizations_permissions_check( $public_item_request );
localization_rest_assert( localization_rest_error_is( $permission, 'free_library_migration_required', 503 ), 'localization-rest-migration-gate-precedes-public-item-policy' );
localization_rest_assert( array() === $GLOBALS['localization_rest_policy_calls'] && 0 === $GLOBALS['localization_rest_item_lookup_calls'], 'localization-rest-migration-gate-performs-no-item-policy-read' );

localization_rest_reset_policy_fixture();
$GLOBALS['localization_rest_localization_enabled'] = false;
$permission = $controller->read_localizations_permissions_check( $public_item_request );
localization_rest_assert( localization_rest_error_is( $permission, 'free_library_feature_disabled', 503 ), 'localization-rest-localization-feature-gate-precedes-public-item-policy' );
localization_rest_assert( array() === $GLOBALS['localization_rest_policy_calls'] && 0 === $GLOBALS['localization_rest_item_lookup_calls'], 'localization-rest-disabled-localization-performs-no-item-policy-read' );

localization_rest_reset_policy_fixture();
$GLOBALS['localization_rest_can_edit'] = true;
$permission = $controller->read_localizations_permissions_check( $edit_item_request );
localization_rest_assert( true === $permission, 'localization-rest-edit-context-retains-legacy-editor-boolean' );
localization_rest_assert( array() === $GLOBALS['localization_rest_policy_calls'] && 0 === $GLOBALS['localization_rest_item_lookup_calls'], 'localization-rest-edit-context-bypasses-public-item-policy' );

localization_rest_reset_policy_fixture();
$GLOBALS['localization_rest_item_missing'] = true;
$permission = $controller->read_localizations_permissions_check( $public_item_request );
localization_rest_assert( localization_rest_error_is( $permission, 'rest_item_not_found', 404 ), 'localization-rest-missing-item-retains-404' );
localization_rest_assert( array() === $GLOBALS['localization_rest_policy_calls'], 'localization-rest-missing-item-precedes-policy' );

localization_rest_reset_policy_fixture();
$GLOBALS['localization_rest_item']['status'] = 'draft';
$permission = $controller->read_localizations_permissions_check( $public_item_request );
localization_rest_assert( localization_rest_error_is( $permission, 'rest_forbidden', 403 ), 'localization-rest-unpublished-item-retains-403' );
localization_rest_assert( array() === $GLOBALS['localization_rest_policy_calls'], 'localization-rest-unpublished-item-precedes-policy' );

localization_rest_reset_policy_fixture();
$cache_before_public_policy = $GLOBALS['localization_rest_cache_bumps'];
$permission = $controller->read_localizations_permissions_check( $public_item_request );
localization_rest_assert( true === $permission && is_bool( $permission ), 'localization-rest-standalone-public-policy-returns-a-boolean' );
localization_rest_assert( 1 === count( $GLOBALS['localization_rest_policy_calls'] ), 'localization-rest-standalone-public-policy-delegates-once' );
localization_rest_assert( $cache_before_public_policy === $GLOBALS['localization_rest_cache_bumps'], 'localization-rest-public-policy-does-not-bump-cache' );

localization_rest_reset_policy_fixture();
$GLOBALS['localization_rest_policy_allowed'] = false;
$permission = $controller->read_localizations_permissions_check( $public_item_request );
localization_rest_assert( false === $permission && is_bool( $permission ), 'localization-rest-standalone-denial-remains-a-boolean-false' );
localization_rest_assert( 1 === count( $GLOBALS['localization_rest_policy_calls'] ), 'localization-rest-standalone-denial-delegates-once' );
localization_rest_assert( false === is_wp_error( $permission ), 'localization-rest-public-denial-does-not-leak-a-wp-error-shape' );

localization_rest_reset_policy_fixture();
$token_request = new Localization_REST_Request( array( 'id' => 51, 'share_token' => 'opaque-share-token' ) );
$GLOBALS['localization_rest_item']['visibility'] = 'private';
$GLOBALS['localization_rest_item']['author_id'] = 99;
$permission = $controller->read_localizations_permissions_check( $token_request );
localization_rest_assert( true === $permission, 'localization-rest-share-token-authorizes-private-policy' );
localization_rest_assert( 1 === $GLOBALS['localization_rest_share_token_calls'] && 1 === count( $GLOBALS['localization_rest_policy_calls'] ), 'localization-rest-share-token-is-extracted-and-delegated-exactly-once' );

foreach ( array( 'owned', 'missing_mode' ) as $projection_kind ) {
    foreach ( array( 'deny', 'unready' ) as $lms_state ) {
        localization_rest_reset_policy_fixture();
        $GLOBALS['localization_rest_item']['lms_mode'] = 1;
        $GLOBALS['localization_rest_item']['extra_data'] = array( 'lms_course_id' => 99 );
        if ( 'owned' === $projection_kind ) {
            $GLOBALS['localization_rest_item']['extra_data']['lms_sync_mode'] = 'owned';
        }
        $GLOBALS['localization_rest_lms_state'] = $lms_state;
        $permission = $controller->read_localizations_permissions_check( $public_item_request );
        localization_rest_assert( false === $permission, 'localization-rest-' . $projection_kind . '-' . $lms_state . '-fails-closed' );
        localization_rest_assert( array() === $GLOBALS['localization_rest_policy_calls'], 'localization-rest-' . $projection_kind . '-' . $lms_state . '-defers-before-standalone-membership' );
        localization_rest_assert( array() === $GLOBALS['localization_rest_lms_actions'], 'localization-rest-' . $projection_kind . '-' . $lms_state . '-uses-the-unavailable-test-host-fail-closed-path' );
    }
}

localization_rest_reset_policy_fixture();
$GLOBALS['localization_rest_item']['lms_mode'] = 1;
$GLOBALS['localization_rest_item']['extra_data'] = array( 'lms_course_id' => 99, 'lms_sync_mode' => 'linked' );
$permission = $controller->read_localizations_permissions_check( $public_item_request );
localization_rest_assert( true === $permission, 'localization-rest-linked-projection-retains-library-policy' );
localization_rest_assert( array() === $GLOBALS['localization_rest_lms_actions'], 'localization-rest-linked-projection-does-not-use-LMS-authority' );

localization_rest_reset_policy_fixture();
$GLOBALS['localization_rest_item']['lms_mode'] = 1;
$GLOBALS['localization_rest_item']['extra_data'] = array( 'lms_course_id' => 99, 'lms_sync_mode' => 'unknown' );
$permission = $controller->read_localizations_permissions_check( $public_item_request );
localization_rest_assert( false === $permission, 'localization-rest-ambiguous-projection-fails-closed' );
localization_rest_assert( array() === $GLOBALS['localization_rest_lms_actions'], 'localization-rest-ambiguous-projection-does-not-use-LMS-authority' );

localization_rest_reset_policy_fixture();
$variant_request = new Localization_REST_Request( array( 'id' => 51, 'share_token' => 'opaque-share-token' ) );
$permission = $controller->read_media_variants_permissions_check( $variant_request );
localization_rest_assert( true === $permission, 'localization-rest-public-media-variant-permission-remains-authorized' );
localization_rest_assert( 1 === count( $GLOBALS['localization_rest_policy_calls'] ), 'localization-rest-public-media-variant-permission-evaluates-policy-once' );
$response = $controller->get_media_variants( $variant_request );
localization_rest_assert( $response instanceof WP_REST_Response && 200 === $response->status, 'localization-rest-public-media-variant-callback-retains-response' );
localization_rest_assert( 2 === count( $GLOBALS['localization_rest_policy_calls'] ), 'localization-rest-public-media-variant-callback-retains-second-policy-evaluation' );
localization_rest_assert( 1 === $GLOBALS['localization_rest_item_read_calls'], 'localization-rest-public-media-variant-callback-uses-item-read-service' );
localization_rest_assert( ! array_key_exists( 'allowed', $response->data ), 'localization-rest-media-variant-response-does-not-leak-policy-envelope' );

localization_rest_reset_policy_fixture();
$GLOBALS['localization_rest_can_edit'] = true;
$edit_variant_request = new Localization_REST_Request( array( 'id' => 51, 'context' => 'edit' ) );
$permission = $controller->read_media_variants_permissions_check( $edit_variant_request );
$response = $controller->get_media_variants( $edit_variant_request );
localization_rest_assert( true === $permission && $response instanceof WP_REST_Response, 'localization-rest-edit-media-variants-retains-editor-response' );
localization_rest_assert( array() === $GLOBALS['localization_rest_policy_calls'] && 1 === $GLOBALS['localization_rest_item_edit_reads'], 'localization-rest-edit-media-variants-use-edit-read-without-public-policy' );
$GLOBALS['localization_rest_can_edit'] = false;

$language_request = new Localization_REST_Request( array(
    'language_code' => 'pl',
    'english_name' => 'Polish',
    'native_name' => 'Polski',
    'enabled' => true,
) );
$response = $controller->save_language( $language_request );
localization_rest_assert( localization_rest_error_is( $response, 'rest_forbidden', 403 ), 'localization-rest-language-callback-rechecks-manage-options' );
localization_rest_assert( array() === $GLOBALS['wpdb']->queries && array() === $GLOBALS['wpdb']->inserts, 'localization-rest-language-denial-precedes-transaction-and-write' );

$GLOBALS['localization_rest_manage_options'] = true;

localization_rest_reset_language_completion_fixture();
$GLOBALS['wpdb']->reset_language_save_case();
$GLOBALS['localization_rest_manage_options'] = false;
$cache_before_permission_malformed           = $GLOBALS['localization_rest_cache_bumps'];
$permission_malformed_request                = new Localization_REST_Request(
	array(
		'language_code' => 'pl',
		'enabled'       => array( 'raw-flag' ),
		'is_default'    => false,
	)
);
$response                                    = $controller->save_language( $permission_malformed_request );
localization_rest_assert( localization_rest_error_is( $response, 'rest_forbidden', 403 ), 'localization-rest-malformed-language-flag-still-fails-permission-first' );
localization_rest_assert(
	0 === $GLOBALS['wpdb']->language_table_lookup_count
	&& 0 === $GLOBALS['wpdb']->transaction_state_check_count
	&& array() === $GLOBALS['wpdb']->queries
	&& array() === $GLOBALS['wpdb']->inserts
	&& array() === $GLOBALS['wpdb']->updates
	&& $cache_before_permission_malformed === $GLOBALS['localization_rest_cache_bumps'],
	'localization-rest-permission-denial-precedes-malformed-flag-readiness-and-effects'
);
$GLOBALS['localization_rest_manage_options'] = true;

foreach ( array( true, null ) as $blocked_language_state ) {
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Inject the selected foreign or unknown connection state into the isolated controller fixture.
	$GLOBALS['wpdb']               = new Localization_REST_WPDB();
	$GLOBALS['wpdb']->active       = $blocked_language_state;
	$cache_before_language_refusal = $GLOBALS['localization_rest_cache_bumps'];
	$response                      = $controller->save_language( $language_request );
	localization_rest_assert( localization_rest_error_is( $response, 'language_save_failed', 500 ), 'localization-rest-language-save-refuses-active-or-unknown-state' );
	localization_rest_assert( array() === $GLOBALS['wpdb']->queries && array() === $GLOBALS['wpdb']->inserts && array() === $GLOBALS['wpdb']->updates, 'localization-rest-language-refusal-has-no-transaction-controls-or-writes' );
	localization_rest_assert( $blocked_language_state === $GLOBALS['wpdb']->active && $cache_before_language_refusal === $GLOBALS['localization_rest_cache_bumps'], 'localization-rest-language-refusal-preserves-caller-state-and-cache' );
}
foreach (
	array(
		'non-innodb registry storage' => static function ( $database ): void {
			$database->language_table_engine = 'MyISAM';
		},
		'unestablished transaction'    => static function ( $database ): void {
			$database->start_leaves_inactive = true;
		},
	) as $language_storage_case => $language_storage_setup
) {
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Inject the selected storage or transaction state into the isolated controller fixture.
	$GLOBALS['wpdb'] = new Localization_REST_WPDB();
	$language_storage_setup( $GLOBALS['wpdb'] );
	$cache_before_storage_refusal = $GLOBALS['localization_rest_cache_bumps'];
	$response                    = $controller->save_language( $language_request );
	localization_rest_assert( localization_rest_error_is( $response, 'language_save_failed', 500 ), 'localization-rest-language-save-refuses-' . str_replace( ' ', '-', $language_storage_case ) );
	localization_rest_assert( array() === $GLOBALS['wpdb']->inserts && array() === $GLOBALS['wpdb']->updates && $cache_before_storage_refusal === $GLOBALS['localization_rest_cache_bumps'], 'localization-rest-language-storage-refusal-has-no-write-or-cache-side-effect' );
}
localization_rest_assert( in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $GLOBALS['wpdb']->queries, true ), 'localization-rest-language-save-rolls-back-an-unestablished-transaction' );
// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore a fresh idle connection for the existing successful-save matrix.
$GLOBALS['wpdb'] = new Localization_REST_WPDB();
localization_rest_reset_language_completion_fixture();
localization_rest_assert( array( 'en' => 'English' ) === free_library_get_languages(), 'localization-rest-language-save-prime-memo-before-write' );

$response = $controller->save_language( $language_request );
localization_rest_assert( $response instanceof WP_REST_Response && 200 === $response->status, 'localization-rest-authorized-language-save-retains-response-contract' );
localization_rest_assert( isset( $response->data['languages'] ) && is_array( $response->data['languages'] ), 'localization-rest-language-save-returns-observed-registry-in-languages-shape' );
$saved_polish = null;
foreach ( $response->data['languages'] ?? array() as $saved_language ) {
	if ( is_array( $saved_language ) && 'pl' === ( $saved_language['language_code'] ?? null ) ) {
		$saved_polish = $saved_language;
		break;
	}
}
localization_rest_assert(
	is_array( $saved_polish )
	&& 'Polish' === ( $saved_polish['english_name'] ?? null )
	&& 'Polski' === ( $saved_polish['native_name'] ?? null )
	&& 1 === (int) ( $saved_polish['enabled'] ?? 0 )
	&& 'pl' === ( $saved_polish['youtube_code'] ?? null ),
	'localization-rest-language-save-response-includes-persisted-requested-metadata'
);
localization_rest_assert( 1 === count( $GLOBALS['wpdb']->inserts ), 'localization-rest-authorized-language-save-inserts-one-registry-row' );
localization_rest_assert( in_array( 'START TRANSACTION', $GLOBALS['wpdb']->queries, true ) && in_array( 'COMMIT AND NO CHAIN NO RELEASE', $GLOBALS['wpdb']->queries, true ), 'localization-rest-language-save-is-transaction-bounded' );
localization_rest_assert( in_array( 'SELECT id FROM wp_iarf_content_languages ORDER BY id ASC FOR UPDATE', $GLOBALS['wpdb']->queries, true ), 'localization-rest-language-save-serializes-default-selection' );
localization_rest_assert( 1 === $GLOBALS['localization_rest_cache_bumps'], 'localization-rest-language-save-invalidates-public-cache-after-commit' );
$languages_after_save = free_library_get_languages();
localization_rest_assert( isset( $languages_after_save['pl'] ) && 'Polski' === $languages_after_save['pl'], 'localization-rest-language-save-resets-the-language-registry-memo-after-commit' );
localization_rest_assert( 1 === $GLOBALS['localization_rest_cache_completion_attempts'] && 1 === $GLOBALS['wpdb']->strict_language_read_count, 'localization-rest-language-save-completes-cache-proof-before-strict-readback' );

$language_boolean_cases = array(
	array( true, 1, 'true' ),
	array( false, 0, 'false' ),
	array( 0, 0, 'integer zero' ),
	array( 1, 1, 'integer one' ),
	array( 'false', 0, 'lowercase false' ),
	array( 'FALSE', 0, 'uppercase false' ),
	array( '0', 0, 'string zero' ),
	array( '', 0, 'empty string' ),
	array( 'no', 1, 'no string' ),
	array( null, 0, 'null' ),
	array( 0.0, 0, 'zero float' ),
	array( 0.5, 1, 'nonzero float' ),
);
foreach ( $language_boolean_cases as $language_boolean_case ) {
	localization_rest_reset_language_completion_fixture();
	$GLOBALS['wpdb']->reset_language_save_case();
	$request           = new Localization_REST_Request(
		array(
			'language_code' => 'pl',
			'english_name'  => 'Polish',
			'native_name'   => 'Polski',
			'enabled'       => $language_boolean_case[0],
			'is_default'    => false,
		)
	);
	$response          = $controller->save_language( $request );
	$language_rows     = $response instanceof WP_REST_Response ? ( $response->data['languages'] ?? array() ) : array();
	$languages_by_code = array_column( $language_rows, null, 'language_code' );
	$polish            = $languages_by_code['pl'] ?? null;
	localization_rest_assert(
		$response instanceof WP_REST_Response
		&& 200 === $response->status
		&& is_array( $polish )
		&& (int) ( $polish['enabled'] ?? -1 ) === $language_boolean_case[1],
		'localization-rest-enabled-native-boolean-coercion-' . $language_boolean_case[2]
	);
}

localization_rest_reset_language_completion_fixture();
$GLOBALS['wpdb']->reset_language_save_case();
$default_language_request = new Localization_REST_Request(
	array(
		'language_code' => 'pl',
		'english_name'  => 'Polish',
		'native_name'   => 'Polski',
		'enabled'       => false,
		'is_default'    => true,
	)
);
$response                 = $controller->save_language( $default_language_request );
$language_rows            = $response instanceof WP_REST_Response ? ( $response->data['languages'] ?? array() ) : array();
$languages_by_code        = array_column( $language_rows, null, 'language_code' );
$polish                   = $languages_by_code['pl'] ?? null;
$english                  = $languages_by_code['en'] ?? null;
localization_rest_assert(
	$response instanceof WP_REST_Response
	&& is_array( $polish )
	&& 1 === (int) ( $polish['enabled'] ?? 0 )
	&& 1 === (int) ( $polish['is_default'] ?? 0 )
	&& is_array( $english )
	&& 0 === (int) ( $english['is_default'] ?? 1 )
	&& 2 === $GLOBALS['wpdb']->default_id,
	'localization-rest-is-default-true-forces-enabled-and-selects-saved-language'
);

localization_rest_reset_language_completion_fixture();
$GLOBALS['wpdb']->reset_language_save_case();
$GLOBALS['wpdb']->language_registry_rows[0]['is_default'] = 0;
$GLOBALS['wpdb']->language_registry_rows[1]['is_default'] = 1;
$GLOBALS['wpdb']->language_registry_rows[1]['enabled']    = 1;
$GLOBALS['wpdb']->default_id                              = 2;
$GLOBALS['wpdb']->existing                                = array(
	'id'            => 2,
	'language_code' => 'pl',
	'enabled'       => 1,
	'is_default'    => 1,
);
$null_default_request                                     = new Localization_REST_Request(
	array(
		'language_code' => 'pl',
		'english_name'  => 'Polish',
		'native_name'   => 'Polski',
		'is_default'    => null,
	)
);
$response          = $controller->save_language( $null_default_request );
$language_rows     = $response instanceof WP_REST_Response ? ( $response->data['languages'] ?? array() ) : array();
$languages_by_code = array_column( $language_rows, null, 'language_code' );
$polish            = $languages_by_code['pl'] ?? null;
localization_rest_assert(
	$response instanceof WP_REST_Response
	&& is_array( $polish )
	&& 1 === (int) ( $polish['enabled'] ?? 0 )
	&& 0 === (int) ( $polish['is_default'] ?? 1 )
	&& 1 === $GLOBALS['wpdb']->default_id,
	'localization-rest-explicit-null-clears-default-flag-and-selects-enabled-fallback'
);

localization_rest_reset_language_completion_fixture();
$GLOBALS['wpdb']->reset_language_save_case();
$GLOBALS['wpdb']->language_registry_rows[1]['enabled'] = 1;
$GLOBALS['wpdb']->existing                             = array(
	'id'            => 2,
	'language_code' => 'pl',
	'enabled'       => 1,
	'is_default'    => 0,
);
$omitted_flags_request                                 = new Localization_REST_Request(
	array(
		'language_code' => 'pl',
		'english_name'  => 'Polish',
		'native_name'   => 'Polski',
	)
);
$response          = $controller->save_language( $omitted_flags_request );
$language_rows     = $response instanceof WP_REST_Response ? ( $response->data['languages'] ?? array() ) : array();
$languages_by_code = array_column( $language_rows, null, 'language_code' );
$polish            = $languages_by_code['pl'] ?? null;
localization_rest_assert(
	$response instanceof WP_REST_Response
	&& is_array( $polish )
	&& 1 === (int) ( $polish['enabled'] ?? 0 )
	&& 0 === (int) ( $polish['is_default'] ?? 1 )
	&& 1 === $GLOBALS['wpdb']->default_id,
	'localization-rest-omitted-language-flags-preserve-existing-values'
);

localization_rest_reset_language_completion_fixture();
$GLOBALS['wpdb']->reset_language_save_case();
$response          = $controller->save_language( new Localization_REST_Request( array( 'language_code' => 'de' ) ) );
$language_rows     = $response instanceof WP_REST_Response ? ( $response->data['languages'] ?? array() ) : array();
$languages_by_code = array_column( $language_rows, null, 'language_code' );
$german            = $languages_by_code['de'] ?? null;
localization_rest_assert(
	$response instanceof WP_REST_Response
	&& is_array( $german )
	&& 1 === (int) ( $german['enabled'] ?? 0 )
	&& 0 === (int) ( $german['is_default'] ?? 1 ),
	'localization-rest-omitted-new-language-flags-use-enabled-nondefault-values'
);

$invalid_language_flag_cases = array(
	array( 'enabled', array(), 'empty array' ),
	array( 'enabled', array( 'raw-flag' ), 'nonempty array' ),
	array( 'is_default', new stdClass(), 'object' ),
);
foreach ( $invalid_language_flag_cases as $invalid_flag_case ) {
	localization_rest_reset_language_completion_fixture();
	$GLOBALS['wpdb']->reset_language_save_case();
	$cache_before_invalid_flag                     = $GLOBALS['localization_rest_cache_bumps'];
	$invalid_flag_request                          = new Localization_REST_Request(
		array(
			'language_code' => 'pl',
			'english_name'  => 'Polish',
			'native_name'   => 'Polski',
			'is_default'    => false,
		)
	);
	$invalid_flag_request[ $invalid_flag_case[0] ] = $invalid_flag_case[1];
	$response                                      = $controller->save_language( $invalid_flag_request );
	localization_rest_assert(
		localization_rest_error_is( $response, 'invalid_boolean_value', 400 )
		&& ( $response->get_error_data()['parameter'] ?? null ) === $invalid_flag_case[0],
		'localization-rest-invalid-' . $invalid_flag_case[0] . '-' . $invalid_flag_case[2] . '-returns-field-specific-400'
	);
	localization_rest_assert(
		1 === $GLOBALS['wpdb']->language_table_lookup_count
		&& 0 === $GLOBALS['wpdb']->transaction_state_check_count
		&& 0 === $GLOBALS['wpdb']->strict_language_read_count
		&& array() === $GLOBALS['wpdb']->queries
		&& array() === $GLOBALS['wpdb']->inserts
		&& array() === $GLOBALS['wpdb']->updates
		&& 0 === $GLOBALS['localization_rest_cache_completion_attempts']
		&& $cache_before_invalid_flag === $GLOBALS['localization_rest_cache_bumps'],
		'localization-rest-invalid-' . $invalid_flag_case[0] . '-' . $invalid_flag_case[2] . '-stops-before-transaction-write-and-cache'
	);
}

$GLOBALS['wpdb'] = new Localization_REST_WPDB();
$GLOBALS['wpdb']->fail_table_lookup = true;
$cache_before_table_failure = $GLOBALS['localization_rest_cache_bumps'];
$response = $controller->save_language( $language_request );
localization_rest_assert( localization_rest_error_is( $response, 'language_save_failed', 500 ), 'localization-rest-table-read-error-is-not-migration-absence' );
localization_rest_assert( array() === $GLOBALS['wpdb']->queries && array() === $GLOBALS['wpdb']->inserts && $cache_before_table_failure === $GLOBALS['localization_rest_cache_bumps'], 'localization-rest-table-read-error-precedes-transaction-and-cache' );

$GLOBALS['wpdb'] = new Localization_REST_WPDB();
$GLOBALS['wpdb']->fail_existing_lookup = true;
$cache_before_existing_failure = $GLOBALS['localization_rest_cache_bumps'];
$response = $controller->save_language( $language_request );
localization_rest_assert( localization_rest_error_is( $response, 'language_save_failed', 500 ), 'localization-rest-existing-language-read-error-is-reported' );
localization_rest_assert( in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $GLOBALS['wpdb']->queries, true ) && array() === $GLOBALS['wpdb']->inserts && $cache_before_existing_failure === $GLOBALS['localization_rest_cache_bumps'], 'localization-rest-existing-language-read-error-rolls-back-before-write' );

$GLOBALS['wpdb'] = new Localization_REST_WPDB();
$GLOBALS['wpdb']->language_in_use = true;
$disable_request = new Localization_REST_Request( array( 'language_code' => 'pl', 'enabled' => false, 'is_default' => false ) );
$cache_before_in_use = $GLOBALS['localization_rest_cache_bumps'];
$response = $controller->save_language( $disable_request );
localization_rest_assert( localization_rest_error_is( $response, 'language_in_use', 409 ) && in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $GLOBALS['wpdb']->queries, true ), 'localization-rest-in-use-language-needs-confirmation-and-rolls-back' );
localization_rest_assert( array() === $GLOBALS['wpdb']->inserts && $cache_before_in_use === $GLOBALS['localization_rest_cache_bumps'], 'localization-rest-unconfirmed-disable-has-no-write-or-cache-side-effect' );

$GLOBALS['wpdb'] = new Localization_REST_WPDB();
$GLOBALS['wpdb']->fail_language_usage = true;
$confirmed_disable_request = new Localization_REST_Request( array( 'language_code' => 'pl', 'enabled' => false, 'confirm_disable' => true ) );
$cache_before_usage_failure = $GLOBALS['localization_rest_cache_bumps'];
$response = $controller->save_language( $confirmed_disable_request );
localization_rest_assert( localization_rest_error_is( $response, 'language_save_failed', 500 ), 'localization-rest-confirmed-disable-does-not-bypass-usage-read-error' );
localization_rest_assert( in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $GLOBALS['wpdb']->queries, true ) && array() === $GLOBALS['wpdb']->inserts && $cache_before_usage_failure === $GLOBALS['localization_rest_cache_bumps'], 'localization-rest-usage-read-error-rolls-back-before-confirmed-disable-write' );

$GLOBALS['wpdb'] = new Localization_REST_WPDB();
$GLOBALS['wpdb']->fail_start = true;
$cache_before_start_failure = $GLOBALS['localization_rest_cache_bumps'];
$response = $controller->save_language( $language_request );
localization_rest_assert( localization_rest_error_is( $response, 'language_save_failed', 500 ), 'localization-rest-language-transaction-start-failure-is-reported' );
localization_rest_assert( array( 'START TRANSACTION' ) === $GLOBALS['wpdb']->queries && array() === $GLOBALS['wpdb']->inserts && $cache_before_start_failure === $GLOBALS['localization_rest_cache_bumps'], 'localization-rest-language-transaction-start-failure-has-no-write-or-cache-side-effect' );

$GLOBALS['wpdb'] = new Localization_REST_WPDB();
$GLOBALS['wpdb']->fail_default_lookup = true;
$cache_before_default_failure = $GLOBALS['localization_rest_cache_bumps'];
$response = $controller->save_language( $language_request );
localization_rest_assert( localization_rest_error_is( $response, 'language_save_failed', 500 ), 'localization-rest-default-read-error-is-reported' );
localization_rest_assert( 1 === count( $GLOBALS['wpdb']->inserts ) && in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $GLOBALS['wpdb']->queries, true ) && $cache_before_default_failure === $GLOBALS['localization_rest_cache_bumps'], 'localization-rest-default-read-error-rolls-back-without-follow-up-write-or-cache' );

$GLOBALS['wpdb'] = new Localization_REST_WPDB();
$GLOBALS['wpdb']->default_id = null;
$GLOBALS['wpdb']->fail_fallback_lookup = true;
$cache_before_fallback_failure = $GLOBALS['localization_rest_cache_bumps'];
$response = $controller->save_language( $language_request );
localization_rest_assert( localization_rest_error_is( $response, 'language_save_failed', 500 ), 'localization-rest-fallback-read-error-is-reported' );
localization_rest_assert( 1 === count( $GLOBALS['wpdb']->inserts ) && in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $GLOBALS['wpdb']->queries, true ) && $cache_before_fallback_failure === $GLOBALS['localization_rest_cache_bumps'], 'localization-rest-fallback-read-error-rolls-back-without-follow-up-write-or-cache' );

$GLOBALS['wpdb'] = new Localization_REST_WPDB();
$GLOBALS['wpdb']->fail_commit = true;
$cache_before_commit_failure = $GLOBALS['localization_rest_cache_bumps'];
$response = $controller->save_language( $language_request );
localization_rest_assert( localization_rest_error_is( $response, 'language_save_failed', 500 ), 'localization-rest-language-commit-failure-is-reported' );
localization_rest_assert( in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $GLOBALS['wpdb']->queries, true ) && $cache_before_commit_failure === $GLOBALS['localization_rest_cache_bumps'], 'localization-rest-language-commit-failure-rolls-back-without-cache-bump' );

$GLOBALS['wpdb'] = new Localization_REST_WPDB();
$GLOBALS['wpdb']->fail_insert = true;
$cache_before_failure = $GLOBALS['localization_rest_cache_bumps'];
$response = $controller->save_language( $language_request );
localization_rest_assert( localization_rest_error_is( $response, 'language_save_failed', 500 ), 'localization-rest-language-storage-failure-is-reported' );
localization_rest_assert( in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $GLOBALS['wpdb']->queries, true ) && $cache_before_failure === $GLOBALS['localization_rest_cache_bumps'], 'localization-rest-language-storage-failure-rolls-back-without-cache-bump' );

localization_rest_reset_language_completion_fixture();
// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Give the cache-completion fault an isolated post-commit database state.
$GLOBALS['wpdb']                                       = new Localization_REST_WPDB();
$GLOBALS['localization_rest_cache_completion_success'] = false;
$cache_before_completion_failure                       = $GLOBALS['localization_rest_cache_bumps'];
$response = $controller->save_language( $language_request );
localization_rest_assert( $response instanceof WP_REST_Response && 200 === $response->status, 'localization-rest-false-cache-completion-still-answers-the-committed-save' );
localization_rest_assert(
	in_array( 'COMMIT AND NO CHAIN NO RELEASE', $GLOBALS['wpdb']->queries, true )
	&& ! in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $GLOBALS['wpdb']->queries, true )
	&& 1 === $GLOBALS['wpdb']->strict_language_read_count
	&& 1 === $GLOBALS['wpdb']->post_commit_language_table_lookup_count,
	'localization-rest-false-cache-completion-follows-commit-with-registry-readback'
);
localization_rest_assert(
	1 === count( $GLOBALS['wpdb']->inserts )
	&& array() === $GLOBALS['wpdb']->updates
	&& 1 === $GLOBALS['localization_rest_cache_completion_attempts']
	&& 1 === $GLOBALS['localization_rest_cache_bumps'] - $cache_before_completion_failure,
	'localization-rest-false-cache-completion-retries-the-generation-bump'
);

localization_rest_reset_language_completion_fixture();
// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Give the migration-readiness fault an isolated post-commit database state.
$GLOBALS['wpdb'] = new Localization_REST_WPDB();
$GLOBALS['localization_rest_migration_ready_after_commit'] = true;
$cache_before_postcommit_migration_failure                 = $GLOBALS['localization_rest_cache_bumps'];
$response = $controller->save_language( $language_request );
localization_rest_assert( localization_rest_error_is( $response, 'free_library_migration_required', 503 ), 'localization-rest-postcommit-migration-refusal-retains-existing-error-envelope' );
localization_rest_assert(
	in_array( 'COMMIT AND NO CHAIN NO RELEASE', $GLOBALS['wpdb']->queries, true )
	&& ! in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $GLOBALS['wpdb']->queries, true )
	&& 0 === $GLOBALS['wpdb']->strict_language_read_count
	&& 0 === $GLOBALS['wpdb']->post_commit_query_count,
	'localization-rest-postcommit-migration-refusal-keeps-committed-write-without-readback'
);
localization_rest_assert(
	1 === $GLOBALS['localization_rest_cache_completion_attempts']
	&& 1 === $GLOBALS['localization_rest_cache_bumps'] - $cache_before_postcommit_migration_failure,
	'localization-rest-postcommit-migration-refusal-follows-successful-cache-proof'
);

localization_rest_reset_language_completion_fixture();
// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Give the post-commit table-read fault an isolated database state.
$GLOBALS['wpdb'] = new Localization_REST_WPDB();
$GLOBALS['wpdb']->fail_post_commit_language_table_lookup = true;
$cache_before_postcommit_table_failure                   = $GLOBALS['localization_rest_cache_bumps'];
$response = $controller->save_language( $language_request );
localization_rest_assert( localization_rest_error_is( $response, 'language_save_failed', 500 ), 'localization-rest-postcommit-table-read-failure-is-reported' );
localization_rest_assert(
	in_array( 'COMMIT AND NO CHAIN NO RELEASE', $GLOBALS['wpdb']->queries, true )
	&& ! in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $GLOBALS['wpdb']->queries, true )
	&& 1 === $GLOBALS['wpdb']->post_commit_language_table_lookup_count
	&& 0 === $GLOBALS['wpdb']->strict_language_read_count
	&& 0 === $GLOBALS['wpdb']->post_commit_query_count,
	'localization-rest-postcommit-table-read-failure-does-not-poison-prewrite-lookup-or-read-query'
);
localization_rest_assert(
	1 === count( $GLOBALS['wpdb']->inserts )
	&& array() === $GLOBALS['wpdb']->updates
	&& 1 === $GLOBALS['localization_rest_cache_completion_attempts']
	&& 1 === $GLOBALS['localization_rest_cache_bumps'] - $cache_before_postcommit_table_failure,
	'localization-rest-postcommit-table-read-failure-preserves-committed-write-and-cache-proof'
);

$strict_language_read_failures = array(
	array( 'error_with_stale_rows', 'query error with stale rows' ),
	array( 'null', 'null result' ),
	array( 'empty', 'empty result' ),
	array( 'omit_requested', 'requested code omitted' ),
	array( 'malformed_row', 'malformed array row' ),
	array( 'scalar_row', 'scalar row' ),
	array( 'non_list', 'non-list result' ),
	array( 'throw', 'query exception' ),
);
foreach ( $strict_language_read_failures as $failure_case ) {
	localization_rest_reset_language_completion_fixture();
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Give each strict-read fault an isolated post-commit database state.
	$GLOBALS['wpdb']                              = new Localization_REST_WPDB();
	$GLOBALS['wpdb']->language_registry_read_mode = $failure_case[0];
	$cache_before_strict_read_failure             = $GLOBALS['localization_rest_cache_bumps'];
	$response                                     = $controller->save_language( $language_request );
	localization_rest_assert( localization_rest_error_is( $response, 'language_save_failed', 500 ), 'localization-rest-postcommit-strict-read-' . $failure_case[1] . '-returns-language-save-error' );
	localization_rest_assert(
		in_array( 'COMMIT AND NO CHAIN NO RELEASE', $GLOBALS['wpdb']->queries, true )
		&& ! in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $GLOBALS['wpdb']->queries, true )
		&& 1 === $GLOBALS['wpdb']->strict_language_read_count
		&& 1 === $GLOBALS['wpdb']->post_commit_language_table_lookup_count
		&& 0 === $GLOBALS['wpdb']->post_commit_query_count,
		'localization-rest-postcommit-strict-read-' . $failure_case[1] . '-retains-commit-without-rollback'
	);
	localization_rest_assert(
		1 === count( $GLOBALS['wpdb']->inserts )
		&& array() === $GLOBALS['wpdb']->updates
		&& 1 === $GLOBALS['localization_rest_cache_completion_attempts']
		&& 1 === $GLOBALS['localization_rest_cache_bumps'] - $cache_before_strict_read_failure,
		'localization-rest-postcommit-strict-read-' . $failure_case[1] . '-preserves-write-and-cache-proof'
	);
}

foreach ( array( 'error_with_stale_rows', 'empty', 'absent_table' ) as $fallback_read_case ) {
	localization_rest_reset_language_completion_fixture();
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Exercise the actual compatibility wrapper against one isolated read condition.
	$GLOBALS['wpdb'] = new Localization_REST_WPDB();
	if ( 'absent_table' === $fallback_read_case ) {
		$GLOBALS['wpdb']->table_exists = false;
	} else {
		$GLOBALS['wpdb']->language_registry_read_mode = $fallback_read_case;
	}
	$display_fallback_codes = array_keys( free_library_get_languages() );
	$fallback_records       = free_library_get_content_language_records();
	localization_rest_assert(
		is_array( $fallback_records )
		&& array_column( $fallback_records, 'language_code' ) === $display_fallback_codes,
		'localization-rest-ordinary-language-wrapper-falls-back-after-' . $fallback_read_case
	);
	$GLOBALS['localization_rest_manage_options'] = true;
	$languages_response                          = $controller->get_languages( new Localization_REST_Request() );
	$language_rows                               = $languages_response instanceof WP_REST_Response ? ( $languages_response->data['languages'] ?? array() ) : array();
	localization_rest_assert(
		$languages_response instanceof WP_REST_Response
		&& array_column( $language_rows, 'language_code' ) === $display_fallback_codes,
		'localization-rest-ordinary-language-endpoint-falls-back-after-' . $fallback_read_case
	);
	$GLOBALS['localization_rest_manage_options'] = false;
}

localization_rest_reset_language_completion_fixture();
// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Use a fresh healthy registry for ordinary enabled-language filtering.
$GLOBALS['wpdb']                             = new Localization_REST_WPDB();
$GLOBALS['localization_rest_manage_options'] = false;
$languages_response                          = $controller->get_languages( new Localization_REST_Request() );
$language_rows                               = $languages_response instanceof WP_REST_Response ? ( $languages_response->data['languages'] ?? array() ) : array();
localization_rest_assert(
	$languages_response instanceof WP_REST_Response
	&& array( 'en' ) === array_column( $language_rows, 'language_code' ),
	'localization-rest-ordinary-language-list-filters-disabled-rows-for-nonadmin'
);
$GLOBALS['localization_rest_manage_options'] = true;
$languages_response                          = $controller->get_languages( new Localization_REST_Request() );
$language_rows                               = $languages_response instanceof WP_REST_Response ? ( $languages_response->data['languages'] ?? array() ) : array();
localization_rest_assert(
	$languages_response instanceof WP_REST_Response
	&& array( 'en', 'pl' ) === array_column( $language_rows, 'language_code' ),
	'localization-rest-ordinary-language-list-includes-disabled-rows-for-admin'
);

localization_rest_reset_language_completion_fixture();

$GLOBALS['localization_rest_manage_options'] = false;
$GLOBALS['localization_rest_service_calls'] = array();
$localization_request = new Localization_REST_Request( array(
    'id' => 51,
    'language' => 'pl',
    'language_code' => 'pl',
    'title' => 'Tytuł',
    'source_hash' => 'hash',
    'expected_revision' => 2,
) );
$response = $controller->save_localization( $localization_request );
localization_rest_assert( localization_rest_error_is( $response, 'rest_forbidden', 403 ) && array() === $GLOBALS['localization_rest_service_calls'], 'localization-rest-save-callback-rechecks-item-edit-authority' );

$GLOBALS['localization_rest_writable'] = new WP_Error( 'localization_managed_by_lms', '', array( 'status' => 409 ) );
$GLOBALS['localization_rest_can_edit'] = true;
$response = $controller->save_localization( $localization_request );
localization_rest_assert( localization_rest_error_is( $response, 'localization_managed_by_lms', 409 ) && array() === $GLOBALS['localization_rest_service_calls'], 'localization-rest-LMS-writability-denial-precedes-localization-service' );

$GLOBALS['localization_rest_writable'] = true;
$response = $controller->save_localization( $localization_request );
localization_rest_assert( $response instanceof WP_REST_Response && 'save' === $GLOBALS['localization_rest_service_calls'][0][0], 'localization-rest-authorized-save-reaches-localization-service-once' );

$GLOBALS['localization_rest_can_edit'] = false;
$calls_before_transition = count( $GLOBALS['localization_rest_service_calls'] );
$transition_request = new Localization_REST_Request( array( 'id' => 51, 'language' => 'pl', 'status' => 'in_review', 'expected_revision' => 3 ) );
$response = $controller->transition_localization( $transition_request );
localization_rest_assert( localization_rest_error_is( $response, 'rest_forbidden', 403 ) && $calls_before_transition === count( $GLOBALS['localization_rest_service_calls'] ), 'localization-rest-transition-callback-rechecks-item-edit-authority' );

$GLOBALS['localization_rest_can_edit'] = true;
$response = $controller->transition_localization( $transition_request );
localization_rest_assert( $response instanceof WP_REST_Response && 'transition' === $GLOBALS['localization_rest_service_calls'][1][0], 'localization-rest-authorized-transition-retains-service-contract' );

$GLOBALS['localization_rest_editor'] = false;
$GLOBALS['localization_rest_lms_manager'] = false;
$GLOBALS['localization_rest_lms_state'] = 'deny';
$calls_before_unpublish = count( $GLOBALS['localization_rest_service_calls'] );
$unpublish_request = new Localization_REST_Request( array( 'id' => 51, 'language' => 'pl', 'expected_revision' => 4 ) );
$response = $controller->unpublish_localization( $unpublish_request );
localization_rest_assert( localization_rest_error_is( $response, 'rest_forbidden', 403 ) && $calls_before_unpublish === count( $GLOBALS['localization_rest_service_calls'] ), 'localization-rest-unpublish-callback-rechecks-manager-authority' );
localization_rest_assert( array( array( 'lms_localization_publish', 7 ) ) === $GLOBALS['localization_rest_lms_actions'] && 0 === $GLOBALS['localization_rest_lms_helper_calls'], 'localization-rest-unpublish-uses-explicit-adapter-principal-without-global-helper' );

$GLOBALS['localization_rest_editor'] = true;
$actions_before_editor_unpublish = count( $GLOBALS['localization_rest_lms_actions'] );
$response = $controller->unpublish_localization( $unpublish_request );
localization_rest_assert( $response instanceof WP_REST_Response && 'unpublish' === $GLOBALS['localization_rest_service_calls'][2][0] && $actions_before_editor_unpublish === count( $GLOBALS['localization_rest_lms_actions'] ), 'localization-rest-editor-unpublish-retains-service-contract-without-LMS-readiness' );

$GLOBALS['localization_rest_editor'] = false;
$GLOBALS['localization_rest_lms_manager'] = true;
$GLOBALS['localization_rest_lms_state'] = 'allow';
$response = $controller->unpublish_localization( $unpublish_request );
localization_rest_assert( $response instanceof WP_REST_Response && 'unpublish' === $GLOBALS['localization_rest_service_calls'][3][0], 'localization-rest-linked-course-manager-compatibility-is-retained' );
localization_rest_assert( array( array( 'lms_localization_publish', 7 ), array( 'lms_localization_publish', 7 ) ) === $GLOBALS['localization_rest_lms_actions'], 'localization-rest-linked-course-manager-uses-the-versioned-adapter' );

$flag_request = new Localization_REST_Request(
    array(
        'id' => 51,
        'language' => 'pl',
        'status' => 'published',
        'expected_revision' => 3,
        'replace_person_version' => true,
    )
);
$response = $controller->transition_localization( $flag_request );
$transition_calls = array_values(
    array_filter(
        $GLOBALS['localization_rest_service_calls'],
        static function ( array $call ): bool {
            return 'transition' === $call[0];
        }
    )
);
$last_transition_call = $transition_calls[ count( $transition_calls ) - 1 ] ?? array();
localization_rest_assert( $response instanceof WP_REST_Response && true === ( $last_transition_call[5] ?? null ), 'localization-rest-transition-forwards-the-replacement-flag' );
localization_rest_assert( false === ( $transition_calls[0][5] ?? null ), 'localization-rest-transition-forwards-an-absent-replacement-flag-as-false' );

foreach ( array( 'unavailable', 'malformed', 'throw', 'legacy-allow' ) as $lms_state ) {
    $GLOBALS['localization_rest_lms_state'] = $lms_state;
    $before_calls = count( $GLOBALS['localization_rest_service_calls'] );
    $response = $controller->unpublish_localization( $unpublish_request );
    localization_rest_assert( localization_rest_error_is( $response, 'rest_forbidden', 403 ) && $before_calls === count( $GLOBALS['localization_rest_service_calls'] ), 'localization-rest-' . $lms_state . '-adapter-result-remains-callback-forbidden' );
}
$GLOBALS['localization_rest_lms_state'] = 'throw';
$GLOBALS['localization_rest_editor'] = true;
$actions_before_editor_failure = count( $GLOBALS['localization_rest_lms_actions'] );
localization_rest_assert( true === $controller->publish_localization_permissions_check( $unpublish_request ) && $actions_before_editor_failure === count( $GLOBALS['localization_rest_lms_actions'] ), 'localization-rest-editor-path-does-not-depend-on-optional-LMS-adapter' );

$GLOBALS['localization_rest_can_edit'] = false;
$calls_before_variant = count( $GLOBALS['localization_rest_service_calls'] );
$variant_request = new Localization_REST_Request( array( 'id' => 51, 'version_id' => 8, 'expected_revision' => 4, 'variant_label' => 'Polish' ) );
$response = $controller->update_media_variant( $variant_request );
localization_rest_assert( localization_rest_error_is( $response, 'rest_forbidden', 403 ) && $calls_before_variant === count( $GLOBALS['localization_rest_service_calls'] ), 'localization-rest-media-variant-callback-denies-before-schema-or-storage' );

$GLOBALS['localization_rest_can_edit'] = true;
$GLOBALS['localization_rest_variant_enabled'] = false;
$response = $controller->update_media_variant( $variant_request );
localization_rest_assert( localization_rest_error_is( $response, 'free_library_feature_disabled', 503 ) && $calls_before_variant === count( $GLOBALS['localization_rest_service_calls'] ), 'localization-rest-disabled-variant-feature-denies-before-schema-or-storage' );

$GLOBALS['localization_rest_variant_enabled'] = true;
$GLOBALS['wpdb'] = new Localization_REST_WPDB();
$GLOBALS['wpdb']->item = array( 'content_revision' => 4 );
$GLOBALS['wpdb']->version = array( 'id' => 8, 'item_id' => 51, 'version_role' => 'subtitle', 'source_type' => 'remote', 'language_code' => 'pl', 'timeline_group' => 'original' );
$GLOBALS['wpdb']->fail_start = true;
$GLOBALS['localization_rest_deleted_references'] = array();
$cache_before_variant_start_failure = $GLOBALS['localization_rest_cache_bumps'];
$response = $controller->update_media_variant( $variant_request );
localization_rest_assert( localization_rest_error_is( $response, 'media_variant_save_failed', 500 ), 'localization-rest-media-variant-transaction-start-failure-is-reported' );
localization_rest_assert( array( 'START TRANSACTION', 'ROLLBACK AND NO CHAIN NO RELEASE' ) === $GLOBALS['wpdb']->queries && array() === $GLOBALS['wpdb']->updates && $cache_before_variant_start_failure === $GLOBALS['localization_rest_cache_bumps'], 'localization-rest-media-variant-start-failure-has-no-write-or-cache-side-effect' );
localization_rest_assert( array() === $GLOBALS['localization_rest_deleted_references'], 'localization-rest-media-variant-start-failure-retains-uncertain-new-canonical-reference' );

$GLOBALS['wpdb'] = new Localization_REST_WPDB();
$GLOBALS['wpdb']->item = array( 'content_revision' => 4 );
$GLOBALS['wpdb']->version = array( 'id' => 8, 'item_id' => 51, 'version_role' => 'subtitle', 'source_type' => 'remote', 'language_code' => 'pl', 'timeline_group' => 'original' );
$GLOBALS['wpdb']->fail_commit = true;
$GLOBALS['localization_rest_deleted_references'] = array();
$cache_before_variant_commit_failure = $GLOBALS['localization_rest_cache_bumps'];
$response = $controller->update_media_variant( $variant_request );
localization_rest_assert( localization_rest_error_is( $response, 'media_variant_save_failed', 500 ), 'localization-rest-media-variant-commit-failure-is-reported' );
localization_rest_assert( in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $GLOBALS['wpdb']->queries, true ) && 1 === count( $GLOBALS['wpdb']->updates ) && $cache_before_variant_commit_failure === $GLOBALS['localization_rest_cache_bumps'], 'localization-rest-media-variant-commit-failure-rolls-back-without-cache-bump' );
localization_rest_assert( array() === $GLOBALS['localization_rest_deleted_references'], 'localization-rest-media-variant-commit-failure-preserves-ambiguous-new-canonical-reference' );

$GLOBALS['wpdb'] = new Localization_REST_WPDB();
$GLOBALS['wpdb']->item = array( 'content_revision' => 4 );
$GLOBALS['wpdb']->version = array( 'id' => 8, 'item_id' => 51, 'version_role' => 'main', 'source_type' => 'remote', 'language_code' => 'pl', 'timeline_group' => 'original' );
$cache_before_variant_success = $GLOBALS['localization_rest_cache_bumps'];
$response = $controller->update_media_variant( $variant_request );
localization_rest_assert( $response instanceof WP_REST_Response && 200 === $response->status, 'localization-rest-media-variant-transaction-success-retains-response-contract' );
localization_rest_assert( in_array( 'START TRANSACTION', $GLOBALS['wpdb']->queries, true ) && in_array( 'COMMIT AND NO CHAIN NO RELEASE', $GLOBALS['wpdb']->queries, true ) && 1 === count( $GLOBALS['wpdb']->updates ), 'localization-rest-media-variant-success-updates-within-transaction' );
localization_rest_assert( 1 === $GLOBALS['localization_rest_cache_bumps'] - $cache_before_variant_success, 'localization-rest-media-variant-success-invalidates-public-cache-after-commit' );

$GLOBALS['wpdb'] = new Localization_REST_WPDB();
$GLOBALS['wpdb']->item = array( 'content_revision' => 4 );
$GLOBALS['wpdb']->version = array( 'id' => 8, 'item_id' => 51, 'version_role' => 'main', 'source_type' => 'remote', 'language_code' => 'pl', 'timeline_group' => 'original' );
$malformed_variant_request = new Localization_REST_Request( array( 'id' => 51, 'version_id' => 8, 'expected_revision' => '4abc', 'variant_label' => 'Polish' ) );
$response = $controller->update_media_variant( $malformed_variant_request );
localization_rest_assert( localization_rest_error_is( $response, 'item_revision_conflict', 409 ), 'localization-rest-media-variant-rejects-a-non-integer-expected-revision' );
localization_rest_assert( ! in_array( 'START TRANSACTION', $GLOBALS['wpdb']->queries, true ) && array() === $GLOBALS['wpdb']->updates, 'localization-rest-media-variant-malformed-revision-precedes-transaction-and-write' );

$GLOBALS['wpdb'] = new Localization_REST_WPDB();
$GLOBALS['wpdb']->item = array( 'content_revision' => 1 );
$GLOBALS['wpdb']->version = array( 'id' => 8, 'item_id' => 51, 'version_role' => 'main', 'source_type' => 'remote', 'language_code' => 'pl', 'timeline_group' => 'original' );
$array_revision_request = new Localization_REST_Request( array( 'id' => 51, 'version_id' => 8, 'expected_revision' => array( 'any' ), 'variant_label' => 'Polish' ) );
$response = $controller->update_media_variant( $array_revision_request );
localization_rest_assert( localization_rest_error_is( $response, 'item_revision_conflict', 409 ), 'localization-rest-media-variant-rejects-an-array-expected-revision' );

$GLOBALS['wpdb'] = new Localization_REST_WPDB();
$GLOBALS['wpdb']->item = array( 'content_revision' => 4 );
$GLOBALS['wpdb']->version = array( 'id' => 8, 'item_id' => 51, 'version_role' => 'main', 'source_type' => 'remote', 'language_code' => 'pl', 'timeline_group' => 'original' );
$GLOBALS['wpdb']->fail_item_lookup = true;
$cache_before_item_lookup_failure = $GLOBALS['localization_rest_cache_bumps'];
$response = $controller->update_media_variant( $variant_request );
localization_rest_assert( localization_rest_error_is( $response, 'media_variant_save_failed', 500 ), 'localization-rest-media-variant-item-read-error-is-reported' );
localization_rest_assert( array() === $GLOBALS['wpdb']->queries && array() === $GLOBALS['wpdb']->updates && $cache_before_item_lookup_failure === $GLOBALS['localization_rest_cache_bumps'], 'localization-rest-media-variant-item-read-error-precedes-transaction-and-cache' );

$GLOBALS['wpdb'] = new Localization_REST_WPDB();
$GLOBALS['wpdb']->item = array( 'content_revision' => 4 );
$GLOBALS['wpdb']->version = array( 'id' => 8, 'item_id' => 51, 'version_role' => 'main', 'source_type' => 'remote', 'language_code' => 'pl', 'timeline_group' => 'original' );
$GLOBALS['wpdb']->fail_version_lookup = true;
$cache_before_version_lookup_failure = $GLOBALS['localization_rest_cache_bumps'];
$response = $controller->update_media_variant( $variant_request );
localization_rest_assert( localization_rest_error_is( $response, 'media_variant_save_failed', 500 ), 'localization-rest-media-variant-version-read-error-is-reported' );
localization_rest_assert( array() === $GLOBALS['wpdb']->queries && array() === $GLOBALS['wpdb']->updates && $cache_before_version_lookup_failure === $GLOBALS['localization_rest_cache_bumps'], 'localization-rest-media-variant-version-read-error-precedes-transaction-and-cache' );

// An edition that waits to be published (ADR-0209) is neither made the main file nor a subtitle.
foreach ( array( array( 'is_primary' => true ), array( 'version_role' => 'subtitle' ) ) as $asked ) {
    $GLOBALS['wpdb'] = new Localization_REST_WPDB();
    $GLOBALS['wpdb']->item = array( 'content_revision' => 4 );
    $GLOBALS['wpdb']->version = array( 'id' => 8, 'item_id' => 51, 'version_role' => 'main', 'source_type' => 'remote', 'language_code' => 'pl', 'timeline_group' => 'original', 'readiness_status' => 'waiting' );
    $response = $controller->update_media_variant( new Localization_REST_Request( array( 'id' => 51, 'version_id' => 8, 'expected_revision' => 4 ) + $asked ) );
    localization_rest_assert( localization_rest_error_is( $response, 'media_version_waiting', 409 ) && array() === $GLOBALS['wpdb']->updates, 'localization-rest-media-variant-never-publishes-a-waiting-edition' );
}

$GLOBALS['localization_rest_migration_ready'] = false;
$response = $controller->save_localization( $localization_request );
localization_rest_assert( localization_rest_error_is( $response, 'free_library_migration_required', 503 ), 'localization-rest-migration-gate-precedes-localization-mutation' );

echo 'Localization REST boundary regression tests passed (' . (int) $GLOBALS['localization_rest_assertions'] . " assertions).\n";
