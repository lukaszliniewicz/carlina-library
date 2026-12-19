<?php
/**
 * Focused source-retention contract for the legacy attachment migrator.
 * This test uses the real migration class and controlled local fakes only.
 */
// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed -- The standalone fixture keeps its helper functions beside its synthetic collaborators.
define( 'ABSPATH', __DIR__ . '/' );
if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
	define( 'MINUTE_IN_SECONDS', 60 );
}
$fixture_root = sys_get_temp_dir() . '/free-library-migration-' . uniqid( '', true );
@mkdir( $fixture_root . '/plugin/includes/services', 0777, true );
file_put_contents( $fixture_root . '/plugin/includes/services/class-free-library-local-storage.php', "<?php\n" );
define( 'FREE_LIBRARY_PLUGIN_DIR', $fixture_root . '/plugin/' );

class WP_Error {
	public $code;
	public function __construct( $code ) {
		$this->code = $code; }
}
function __( $text, $domain = '' ) {
	return $text; }
/**
 * Check whether a fixture value is an error.
 *
 * @param mixed $value Fixture value to inspect.
 * @return bool Whether the value is an error.
 */
function is_wp_error( $value ) {
	return $value instanceof WP_Error; }
/**
 * Encode fixture JSON using the WordPress test-runtime function contract.
 *
 * @param mixed $value Value to encode.
 * @return string|false Encoded JSON or an encoding failure.
 */
function wp_json_encode( $value ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Standalone fixture stub for WordPress's wp_json_encode().
	return json_encode( $value ); }
function sanitize_key( $value ) {
	return preg_replace( '/[^a-z0-9_\-]/i', '', strtolower( (string) $value ) ); }
function sanitize_file_name( $value ) {
	return preg_replace( '/[^a-z0-9._\-]/i', '_', basename( (string) $value ) ); }
function get_post_mime_type( $attachment_id ) {
	return 'image/jpeg'; }
function get_attached_file( $attachment_id ) {
	return isset( $GLOBALS['migration_attachment_paths'][ (int) $attachment_id ] ) ? $GLOBALS['migration_attachment_paths'][ (int) $attachment_id ] : ''; }
function wp_delete_attachment( $attachment_id, $force = false ) {
	$GLOBALS['migration_events'][] = array( 'delete', (int) $attachment_id );
	if ( isset( $GLOBALS['migration_delete_behavior'] ) ) {
		$behavior = $GLOBALS['migration_delete_behavior'];
		if ( 'throw' === $behavior ) {
			throw new RuntimeException( 'controlled deletion failure' );
		}
		if ( 'null' === $behavior ) {
			return null;
		}
		if ( 'false' === $behavior ) {
			return false;
		}
	}
	$GLOBALS['migration_attachment_paths'][ (int) $attachment_id ] = '';
	return true;
}

class Free_Library_Database {
	public static function instance() {
		static $instance;
		return $instance ?: ( $instance = new self() ); }
	/**
	 * Resolve the production translation-table alias in the fixture.
	 *
	 * @param string $alias Table alias.
	 * @return string
	 */
	public function get_table_name( $alias ) {
		if ( 'translations' === $alias ) {
			throw new RuntimeException( 'Retired translation table was queried.' );
		}
		return 'free_library_' . $alias;
	}
}

class Migration_Test_Storage {
	public $files       = array();
	public $uploads     = array();
	public $deletions   = array();
	public $copy_mode   = 'normal';
	public $delete_mode = 'normal';
	/**
	 * Whether this fixture initialized the storage root.
	 *
	 * @var bool
	 */
	public $initialized = false;
	private $root;

	/**
	 * Set up the disposable storage fixture.
	 *
	 * @param string $root Fixture directory.
	 * @param bool   $initialize Whether to count storage-root initialization.
	 * @return void
	 */
	public function __construct( $root, $initialize = true ) {
		$this->root        = $root;
		$this->initialized = (bool) $initialize;
		if ( $this->initialized ) {
			++$GLOBALS['migration_storage_initialization_count'];
		}
	}
	public function get_item_folder_path( $item_id, $title, $author = '', $prefix = '' ) {
		return 'items/' . (int) $item_id . '/'; }
	public function get_author_folder_path( $author_id, $slug ) {
		return 'authors/' . (int) $author_id . '/'; }
	public function upload_file( $file, $folder, $filename = null, $visibility = 'public' ) {
		$this->uploads[] = array( $folder, $filename );
		$attachment_id   = 0;
		if ( preg_match( '/source-(\d+)\./', basename( $file['tmp_name'] ), $match ) ) {
			$attachment_id = (int) $match[1];
		}
		$copy_mode = isset( $GLOBALS['migration_copy_behavior'][ $attachment_id ] ) ? $GLOBALS['migration_copy_behavior'][ $attachment_id ] : $this->copy_mode;
		++$GLOBALS['migration_upload_count'];
		if ( 'fail' === $copy_mode ) {
			return new WP_Error( 'copy_failed' );
		}
		$filename    = $filename ?: basename( $file['tmp_name'] );
		$prefix      = 'private' === $visibility ? 'protected-local://' : 'free-library/';
		$reference   = $prefix . trim( $folder, '/' ) . '/' . sanitize_file_name( $filename );
		$destination = $this->root . '/dest-' . count( $this->uploads ) . '-' . sanitize_file_name( $filename );
		$contents    = 'corrupt' === $copy_mode ? 'different bytes' : file_get_contents( $file['tmp_name'] );
		file_put_contents( $destination, $contents );
		$this->files[ $reference ] = $destination;
		return $reference;
	}
	public function get_path( $reference ) {
		return isset( $this->files[ $reference ] ) ? $this->files[ $reference ] : ''; }
	public function delete_file( $reference ) {
		$this->deletions[] = $reference;
		++$GLOBALS['migration_destination_delete_count'];
		if ( 'throw' === $this->delete_mode ) {
			throw new RuntimeException( 'controlled destination cleanup failure' );
		}
		if ( 'null' === $this->delete_mode ) {
			return null;
		}
		if ( 'false' === $this->delete_mode ) {
			return false;
		}
		if ( isset( $this->files[ $reference ] ) ) {
			@unlink( $this->files[ $reference ] );
		}
		unset( $this->files[ $reference ] );
		return true;
	}
}

class Migration_Test_WPDB {
	public $tables      = array();
	public $update_mode = 'normal';
	public $audit_fail  = false;
	public $updates     = array();
	/**
	 * Last database diagnostic exposed to the migration.
	 *
	 * @var string
	 */
	public $last_error = '';
	/**
	 * Whether the version-family scan returns a diagnostic.
	 *
	 * @var bool
	 */
	public $version_scan_fail = false;
	/**
	 * Whether the item lookup returns a diagnostic.
	 *
	 * @var bool
	 */
	public $item_lookup_fail = false;
	/**
	 * Physical columns available in each fixture table.
	 *
	 * @var array<string, list<string>>
	 */
	public $physical_columns = array();
	/**
	 * Table family whose schema proof should fail.
	 *
	 * @var string
	 */
	public $schema_fail_family = '';
	/**
	 * Behavior to simulate for the exact post-write row read.
	 *
	 * @var string
	 */
	public $post_read_mode = 'normal';
	/**
	 * Queries issued to the fixture database.
	 *
	 * @var list<string>
	 */
	public $queries = array();
	/**
	 * Queries issued for image-marker migration.
	 *
	 * @var list<string>
	 */
	public $image_marker_queries = array();
	/**
	 * Whether retired item-root source columns are unavailable.
	 *
	 * @var bool
	 */
	public $missing_item_root_source_schema = false;
	/**
	 * Whether a query attempted to use retired item-root source columns.
	 *
	 * @var bool
	 */
	public $missing_item_root_source_query_attempted = false;
	public function prepare( $query, ...$args ) {
		foreach ( $args as $arg ) {
			$query = preg_replace_callback(
				'/%[ids]/',
				static function ( $match ) use ( $arg ) {
					if ( '%i' === $match[0] ) {
						return '`' . $arg . '`';
					}
					if ( '%d' === $match[0] ) {
						return (string) (int) $arg;
					}
					return "'" . str_replace( "'", "''", (string) $arg ) . "'";
				},
				$query,
				1
			);
		}
		return $query;
	}
	/**
	 * Return fake SHOW COLUMNS values using the current physical column map.
	 *
	 * @param string $query Schema query.
	 * @param int    $column Result column index.
	 * @return list<string>|null Column names or an unavailable result.
	 */
	public function get_col( $query, $column = 0 ) {
		$this->last_error = '';
		$this->queries[]  = $query;
		if ( ! preg_match( '/SHOW\s+COLUMNS\s+FROM\s+`?([^`\s]+)`?/i', $query, $match ) ) {
			$this->last_error = 'unexpected schema query';
			return null;
		}
		$table  = trim( $match[1], '`' );
		$family = str_replace( 'free_library_', '', $table );
		if ( $family === $this->schema_fail_family ) {
			$this->last_error = 'controlled schema failure';
			return null;
		}
		return 0 === $column && isset( $this->physical_columns[ $table ] ) ? $this->physical_columns[ $table ] : null;
	}
	public function get_var( $query ) {
		$this->last_error = '';
		$this->queries[]  = $query;
		if ( false === stripos( $query, 'SELECT COUNT(*)' ) ) {
			return 'generic';
		}
		if ( $this->audit_fail ) {
			return null;
		}
		if ( ! preg_match( '/FROM\s+([^\s]+)/i', $query, $table_match ) ) {
			return null;
		}
		preg_match_all( "/=\s*'?(\d+)'?/", $query, $id_matches );
		$ids   = array_map( 'intval', $id_matches[1] );
		$table = trim( $table_match[1], '`' );
		if ( $this->missing_item_root_source_schema && 'free_library_items' === $table && preg_match( '/\b(?:source_type|source_value|subtitle_source_type|subtitle_source_value)\b/i', $query ) ) {
			$this->missing_item_root_source_query_attempted = true;
			throw new RuntimeException( 'Retired item-root source columns were queried.' );
		}
		$count = 0;
		foreach ( $this->tables[ $table ] ?? array() as $row ) {
			if ( false !== strpos( $table, 'item_versions' ) ) {
				$direct       = 'media_library_id' === (string) ( $row->source_type ?? '' ) && (int) ( $row->source_value ?? 0 ) === (int) ( $ids[0] ?? 0 );
				$raw_metadata = (string) ( $row->source_metadata ?? '' );
				$metadata     = '' === $raw_metadata ? null : json_decode( $raw_metadata );
				$unknown      = '' !== $raw_metadata && ! is_object( $metadata );
				$original     = is_object( $metadata ) && 'media_library_id' === ( $metadata->original_source_type ?? null ) && (string) ( $metadata->original_source_value ?? '' ) === (string) ( $ids[0] ?? 0 );
				$marker_data  = is_object( $metadata ) && is_object( $metadata->legacy_translation ?? null ) ? $metadata->legacy_translation : null;
				$marker       = is_object( $marker_data ) && 'media_library_id' === ( $marker_data->source_type ?? null ) && (string) ( $marker_data->source_value ?? '' ) === (string) ( $ids[0] ?? 0 );
				if ( $direct || $original || $marker || $unknown ) {
					++$count;
				}
			} elseif ( false !== strpos( $table, 'items' ) ) {
				if ( (int) ( $row->thumbnail_id ?? 0 ) === (int) ( $ids[0] ?? 0 ) || (int) ( $row->og_thumbnail_id ?? 0 ) === (int) ( $ids[1] ?? $ids[0] ?? 0 ) ) {
					++$count;
				}
			} elseif ( false !== strpos( $table, 'authors' ) ) {
				if ( (int) ( $row->photo_id ?? 0 ) === (int) ( $ids[0] ?? 0 ) || (int) ( $row->og_photo_id ?? 0 ) === (int) ( $ids[1] ?? $ids[0] ?? 0 ) ) {
					++$count;
				}
			}
		}
		return (string) $count;
	}
	public function get_results( $query ) {
		$this->last_error = '';
		$this->queries[]  = $query;
		if ( $this->version_scan_fail && false !== strpos( $query, 'item_versions' ) && false !== strpos( $query, 'media_library_id' ) ) {
			$this->last_error = 'controlled version scan failure';
			return array();
		}
		foreach ( $this->tables as $table => $rows ) {
			if ( false === strpos( $query, $table ) ) {
				continue;
			}
			if ( false !== strpos( $table, 'items' ) || false !== strpos( $table, 'authors' ) ) {
				$this->image_marker_queries[] = $query;
				$available                    = $this->physical_columns[ $table ] ?? array();
				foreach ( array( 'thumbnail_id', 'thumbnail_gdrive_id', 'og_thumbnail_id', 'photo_id', 'photo_gdrive_id', 'og_photo_id' ) as $marker ) {
					if ( preg_match( '/(?<![A-Za-z0-9_])' . preg_quote( $marker, '/' ) . '(?![A-Za-z0-9_])/i', $query ) && ! in_array( $marker, $available, true ) ) {
						$this->last_error = 'absent marker column referenced';
						throw new RuntimeException( 'Absent marker column referenced.' );
					}
				}
			}
			$result = array();
			foreach ( $rows as $row ) {
				if ( false !== strpos( $table, 'items' ) || false !== strpos( $table, 'authors' ) ) {
					$family_markers = false !== strpos( $table, 'items' ) ? array( 'thumbnail_id', 'og_thumbnail_id' ) : array( 'photo_id', 'og_photo_id' );
					$matched        = false;
					foreach ( $family_markers as $marker ) {
						if ( in_array( $marker, $this->physical_columns[ $table ] ?? array(), true ) && (int) ( $row->$marker ?? 0 ) > 0 ) {
							$matched = true;
						}
					}
					if ( ! $matched ) {
						continue;
					}
				}
				$result[] = clone $row;
			}
			return $result;
		}
		return array();
	}
	public function get_row( $query ) {
		$this->last_error = '';
		$this->queries[]  = $query;
		if ( $this->item_lookup_fail && preg_match( '/FROM\s+`?([^`\s]+)`?.*?WHERE\s+`?id`?\s*=/i', $query, $item_match ) && false !== strpos( $item_match[1], 'items' ) ) {
			$this->last_error = 'controlled item lookup failure';
			return null;
		}
		if ( false !== stripos( $query, 'FOR UPDATE' ) ) {
			if ( 'throw' === $this->post_read_mode ) {
				throw new RuntimeException( 'controlled post-read failure' );
			}
			if ( 'diagnostic' === $this->post_read_mode ) {
				$this->last_error = 'controlled post-read diagnostic';
				return null;
			}
			if ( 'missing' === $this->post_read_mode ) {
				return null;
			}
		}
		if ( ! preg_match( '/FROM\s+`?([^`\s]+)`?.*?WHERE\s+`?id`?\s*=\s*(\d+)/i', $query, $match ) ) {
			return null;
		}
		$table = $match[1];
		$id    = (int) $match[2];
		if ( ! isset( $this->tables[ $table ] ) ) {
			return null;
		}
		foreach ( $this->tables[ $table ] as $row ) {
			if ( (int) $row->id === $id ) {
				if ( false !== stripos( $query, 'FOR UPDATE' ) && 'missing_field' === $this->post_read_mode ) {
					return (object) array( 'id' => (int) $row->id );
				}
				return clone $row;
			}
		}
		return null;
	}
	public function update( $table, $data, $where ) {
		$this->last_error              = '';
		$id                            = (int) $where['id'];
		$this->updates[]               = array(
			'table' => $table,
			'id'    => $id,
			'data'  => $data,
		);
		$GLOBALS['migration_events'][] = array( 'update', $table, $id, $data );
		if ( in_array( $table, array( 'free_library_items', 'free_library_authors' ), true ) ) {
			$available = $this->physical_columns[ $table ] ?? array();
			foreach ( array_keys( $data ) as $column ) {
				if ( ! in_array( $column, $available, true ) ) {
					$this->last_error = 'absent marker or path column updated';
					return false;
				}
			}
		}

			$mode = is_array( $this->update_mode ) && isset( $this->update_mode[ $table ] ) ? $this->update_mode[ $table ] : $this->update_mode;
		if ( 'false' === $mode ) {
			return false;
		}
		if ( ! empty( $GLOBALS['migration_concurrent_row_edit'] ) ) {
			foreach ( $this->tables[ $table ] as $index => $row ) {
				if ( (int) $row->id === $id ) {
					foreach ( $GLOBALS['migration_concurrent_row_edit'] as $column => $value ) {
						$this->tables[ $table ][ $index ]->$column = $value;
					}
				}
			}
		}
		foreach ( $this->tables[ $table ] as $row ) {
			if ( (int) $row->id !== $id ) {
				continue;
			}
			foreach ( $where as $column => $value ) {
				if ( 'id' === $column ) {
					continue;
				}
				if ( (string) ( $row->$column ?? '' ) !== (string) $value ) {
					return 0;
				}
			}
		}
		foreach ( $this->tables[ $table ] as $index => $row ) {
			if ( (int) $row->id !== $id ) {
				continue;
			}
			if ( 'zero_unverified' !== $mode ) {
				foreach ( $data as $column => $value ) {
					$this->tables[ $table ][ $index ]->$column = $value;
				}
			}
			if ( 'false_applies' === $mode ) {
				return false;
			}
			return ( 'zero_verified' === $mode || 'zero_unverified' === $mode ) ? 0 : 1;
		}
		return false;
	}
}

class Free_Library_Local_Storage extends Migration_Test_Storage {
	/**
	 * Record whether this migration initialized its storage roots.
	 *
	 * @param bool $initialize_storage Whether to initialize roots.
	 * @return void
	 */
	public function __construct( $initialize_storage = true ) {
		parent::__construct( $GLOBALS['migration_fixture_root'], $initialize_storage );
		$GLOBALS['migration_storage_instance'] = $this;
	}
}

$GLOBALS['migration_fixture_root']                 = $fixture_root;
$GLOBALS['migration_events']                       = array();
$GLOBALS['migration_attachment_paths']             = array();
$GLOBALS['migration_delete_behavior']              = 'normal';
$GLOBALS['migration_copy_behavior']                = array();
$GLOBALS['migration_upload_count']                 = 0;
$GLOBALS['migration_destination_delete_count']     = 0;
$GLOBALS['migration_storage_initialization_count'] = 0;
$GLOBALS['migration_storage_instance']             = null;
$GLOBALS['wpdb']                                   = new Migration_Test_WPDB(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Reset only the standalone fixture's synthetic database.
$GLOBALS['wpdb']->physical_columns                 = array(
	'free_library_items'   => array( 'id', 'title', 'parent_id', 'visibility', 'thumbnail_path', 'og_image_path', 'thumbnail_id', 'thumbnail_gdrive_id', 'og_thumbnail_id' ),
	'free_library_authors' => array( 'id', 'name', 'slug', 'photo_path', 'og_photo_path', 'photo_id', 'photo_gdrive_id', 'og_photo_id' ),
);
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-external-media-cleanup.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-migration-storage.php';

register_shutdown_function(
	function () use ( $fixture_root ) {
		if ( ! is_dir( $fixture_root ) ) {
			return;
		}
		$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $fixture_root, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $iterator as $path ) {
			$path->isDir() ? @rmdir( $path->getPathname() ) : @unlink( $path->getPathname() );
		}
		@rmdir( $fixture_root );
	}
);

function migration_assert( $condition, $message ) {
	if ( $condition ) {
		return;
	}
	fwrite( STDERR, "FAIL: {$message}\n" );
	exit( 1 );
}
function migration_source( $id, $contents = null ) {
	$path = $GLOBALS['migration_fixture_root'] . '/source-' . (int) $id . '.jpg';
	file_put_contents( $path, null === $contents ? 'source-' . (int) $id : $contents );
	$GLOBALS['migration_attachment_paths'][ (int) $id ] = $path;
	return $path;
}
function migration_row( $values ) {
	return (object) $values; }
/**
 * Assert the fake database row has the exact expected fields and values.
 *
 * @param object               $row Stored fixture row.
 * @param array<string, mixed> $expected Expected row fields.
 * @param string               $message Failure detail.
 * @return void
 */
function migration_assert_stored_row( $row, $expected, $message ) {
	$actual = get_object_vars( $row );
	ksort( $actual );
	ksort( $expected );
	migration_assert( $actual === $expected, $message );
}
/**
 * Check for one machine-readable migration error.
 *
 * @param array{errors: list<array{code: string}>} $report Migration report.
 * @param string                                   $code Error code.
 * @return bool Whether the error is present.
 */
function migration_has_error_code( $report, $code ) {
	foreach ( $report['errors'] as $error ) {
		if ( $code === $error['code'] ) {
			return true;
		}
	}
	return false;
}

/**
 * Run the migration against controlled fixture tables.
 *
 * @param array                       $tables                          Fixture rows keyed by table alias.
 * @param string                      $update_mode                     Database update behavior.
 * @param string|array                $storage_mode                    Storage copy behavior.
 * @param string                      $delete_mode                     Legacy source-deletion behavior used to detect regressions.
 * @param bool                        $audit_fail                      Whether reference reads fail.
 * @param bool                        $offline_confirmed               Ignored legacy compatibility input.
 * @param bool                        $missing_item_root_source_schema Whether item-root source columns are unavailable.
 * @param array<string, list<string>> $physical_columns Optional fixed item/author column map.
 * @param string                      $schema_fail_family              Optional family with unavailable schema proof.
 * @param bool                        $dry_run                         Preserve read-only observation.
 * @param string                      $post_read_mode                  Controlled post-write read behavior.
 * @return array Migration report.
 */
function migration_run(
	$tables,
	$update_mode = 'normal',
	$storage_mode = 'normal',
	$delete_mode = 'normal',
	$audit_fail = false,
	$offline_confirmed = true,
	$missing_item_root_source_schema = false,
	$physical_columns = array(),
	$schema_fail_family = '',
	$dry_run = false,
	$post_read_mode = 'normal',
	$version_scan_fail = false,
	$item_lookup_fail = false
) {
	$GLOBALS['wpdb']         = new Migration_Test_WPDB();
	$GLOBALS['wpdb']->tables = array();
	foreach ( $tables as $alias => $rows ) {
		foreach ( $rows as $row ) {
			if ( 'items' === $alias ) {
				if ( ! property_exists( $row, 'thumbnail_path' ) ) {
					$row->thumbnail_path = '';
				}
				if ( ! property_exists( $row, 'og_image_path' ) ) {
					$row->og_image_path = '';
				}
			} elseif ( 'authors' === $alias ) {
				if ( ! property_exists( $row, 'photo_path' ) ) {
					$row->photo_path = '';
				}
				if ( ! property_exists( $row, 'og_photo_path' ) ) {
					$row->og_photo_path = '';
				}
			}
		}
		$GLOBALS['wpdb']->tables[ Free_Library_Database::instance()->get_table_name( $alias ) ] = $rows;
	}
	$GLOBALS['wpdb']->update_mode = $update_mode;
	$GLOBALS['wpdb']->audit_fail  = $audit_fail;
	$default_columns              = array(
		'items'   => array( 'id', 'title', 'parent_id', 'visibility', 'thumbnail_path', 'og_image_path', 'thumbnail_id', 'thumbnail_gdrive_id', 'og_thumbnail_id' ),
		'authors' => array( 'id', 'name', 'slug', 'photo_path', 'og_photo_path', 'photo_id', 'photo_gdrive_id', 'og_photo_id' ),
	);
	foreach ( $physical_columns as $family => $columns ) {
		if ( isset( $default_columns[ $family ] ) ) {
			$default_columns[ $family ] = $columns;
		}
	}
	foreach ( $default_columns as $family => $columns ) {
		$GLOBALS['wpdb']->physical_columns[ Free_Library_Database::instance()->get_table_name( $family ) ] = $columns;
	}
	$GLOBALS['wpdb']->schema_fail_family               = $schema_fail_family;
	$GLOBALS['wpdb']->post_read_mode                   = $post_read_mode;
	$GLOBALS['migration_events']                       = array();
	$GLOBALS['migration_destination_delete_count']     = 0;
	$GLOBALS['migration_delete_behavior']              = $delete_mode;
	$GLOBALS['migration_storage_mode']                 = $storage_mode;
	$GLOBALS['migration_copy_behavior']                = is_array( $storage_mode ) ? $storage_mode : array();
	$GLOBALS['migration_storage_initialization_count'] = 0;
	$GLOBALS['migration_storage_instance']             = null;

	$GLOBALS['wpdb']->missing_item_root_source_schema = $missing_item_root_source_schema;
	$GLOBALS['wpdb']->version_scan_fail               = $version_scan_fail;
	$GLOBALS['wpdb']->item_lookup_fail                = $item_lookup_fail;
	return Free_Library_Migration_Storage::migrate_all_media_to_custom_storage( $dry_run, true, $offline_confirmed );
}

// Shared cover: one copy, one aggregate update, and retained original source.
migration_source( 101 );
$report = migration_run(
	array(
		'items'         => array(
			migration_row(
				array(
					'id'              => 1,
					'title'           => 'Shared',
					'parent_id'       => 0,
					'visibility'      => 'public',
					'thumbnail_id'    => 101,
					'og_thumbnail_id' => 101,
				)
			),
		),
		'item_versions' => array(),
		'authors'       => array(),
	)
);
migration_assert( 1 === $report['migrated'], 'shared cover should migrate' );
migration_assert( 1 === count( $GLOBALS['wpdb']->updates ), 'shared cover should use one aggregate update' );
migration_assert(
	0 === count(
		array_filter(
			$GLOBALS['migration_events'],
			function ( $event ) {
				return 'delete' === $event[0];
			}
		)
	),
	'shared cover conversion must retain its attachment'
);
migration_assert( 'update' === $GLOBALS['migration_events'][0][0], 'shared cover should record its database update first' );

// Distinct cover and author roles commit their aggregate rows before cleanup.
foreach ( array( 102, 103, 104, 105 ) as $id ) {
	migration_source( $id );
}
$report = migration_run(
	array(
		'items'         => array(
			migration_row(
				array(
					'id'              => 2,
					'title'           => 'Distinct',
					'parent_id'       => 0,
					'visibility'      => 'public',
					'thumbnail_id'    => 102,
					'og_thumbnail_id' => 103,
				)
			),
		),
		'authors'       => array(
			migration_row(
				array(
					'id'          => 3,
					'name'        => 'Author',
					'slug'        => 'author',
					'photo_id'    => 104,
					'og_photo_id' => 105,
				)
			),
		),
		'item_versions' => array(),
	)
);
migration_assert( 2 === $report['migrated'], 'distinct item and author records should migrate' );
migration_assert(
	0 === count(
		array_filter(
			$GLOBALS['migration_events'],
			function ( $event ) {
				return 'delete' === $event[0];
			}
		)
	),
	'distinct converted roles must retain all original attachments'
);

// Database false and unverified zero leave the source and attempt destination cleanup.
foreach ( array( 106, 107 ) as $id ) {
	migration_source( $id );
}
$report = migration_run(
	array(
		'items'         => array(
			migration_row(
				array(
					'id'              => 4,
					'title'           => 'DB false',
					'parent_id'       => 0,
					'visibility'      => 'public',
					'thumbnail_id'    => 106,
					'og_thumbnail_id' => 0,
				)
			),
		),
		'item_versions' => array(),
		'authors'       => array(),
	),
	'false'
);
migration_assert(
	0 === count(
		array_filter(
			$GLOBALS['migration_events'],
			function ( $event ) {
				return 'delete' === $event[0];
			}
		)
	),
	'DB failure must preserve the original attachment'
);
migration_assert( 1 === $GLOBALS['migration_destination_delete_count'], 'DB false should attempt destination cleanup' );
migration_assert( 1 === $report['failed'], 'DB false should be reported' );
migration_source( 117 );
$report = migration_run(
	array(
		'items'         => array(
			migration_row(
				array(
					'id'              => 12,
					'title'           => 'DB false after apply',
					'parent_id'       => 0,
					'visibility'      => 'public',
					'thumbnail_id'    => 117,
					'og_thumbnail_id' => 0,
				)
			),
		),
		'item_versions' => array(),
		'authors'       => array(),
	),
	'false_applies'
);
migration_assert( 1 === $report['failed'] && 1 === $report['cleanup_pending'] && 0 === $GLOBALS['migration_destination_delete_count'], 'DB false with a durable post-read must retain the local reference' );

// Cross-family conversion deduplicates cleanup intent while retaining the original.
migration_source( 200 );
$report = migration_run(
	array(
		'items'         => array(
			migration_row(
				array(
					'id'              => 20,
					'title'           => 'Shared all',
					'parent_id'       => 0,
					'visibility'      => 'public',
					'thumbnail_id'    => 200,
					'og_thumbnail_id' => 0,
				)
			),
		),
		'item_versions' => array(
			migration_row(
				array(
					'id'           => 21,
					'item_id'      => 20,
					'source_type'  => 'media_library_id',
					'source_value' => 200,
				)
			),
			migration_row(
				array(
					'id'           => 22,
					'item_id'      => 20,
					'source_type'  => 'media_library_id',
					'source_value' => 200,
				)
			),
		),
		'authors'       => array(
			migration_row(
				array(
					'id'          => 23,
					'name'        => 'Shared',
					'slug'        => 'shared',
					'photo_id'    => 200,
					'og_photo_id' => 0,
				)
			),
		),
	)
);
migration_assert( 4 === $report['migrated'] && 0 === $report['cleanup_completed'] && 1 === $report['cleanup_pending'], 'cross-family conversion must retain its shared attachment for coordinated cleanup' );
migration_assert(
	0 === count(
		array_filter(
			$GLOBALS['migration_events'],
			function ( $event ) {
				return 'delete' === $event[0];
			}
		)
	),
	'cross-family conversion must never delete its shared attachment'
);
migration_assert( '' !== get_attached_file( 200 ), 'successful conversion must retain the original source' );
migration_assert( array( 200 ) === $report['cleanup_candidates'] && 1 === $report['cleanup_candidate_count'], 'normal report should retain the complete deduplicated candidate list' );

// Canonical main-source provenance retains the original attachment after cover migration.
migration_source( 205 );
$report = migration_run(
	array(
		'items'         => array(
			migration_row(
				array(
					'id'              => 35,
					'title'           => 'Converted main source',
					'parent_id'       => 0,
					'visibility'      => 'public',
					'thumbnail_id'    => 205,
					'og_thumbnail_id' => 0,
				)
			),
		),
		'item_versions' => array(
			migration_row(
				array(
					'id'              => 36,
					'item_id'         => 35,
					'file_type'       => 'video',
					'version_role'    => 'main',
					'source_type'     => 'local_file',
					'source_value'    => 'converted.vtt',
					'source_metadata' => '{"original_source_type":"media_library_id","original_source_value":"205"}',
				)
			),
		),
		'authors'       => array(),
	),
	'normal',
	'normal',
	'normal',
	false,
	true,
	true
);
migration_assert(
	1 === $report['migrated'] && 1 === $report['cleanup_pending'] && 0 === count(
		array_filter(
			$GLOBALS['migration_events'],
			function ( $event ) {
				return 'delete' === $event[0];
			}
		)
	),
	'canonical main original metadata must retain the attachment after relational retirement'
);
migration_assert( migration_has_error_code( $report, 'attachment_reference_remaining' ), 'canonical original metadata must be included in the shared full-reference audit' );
migration_assert( '' !== get_attached_file( 205 ), 'retained canonical original must remain available' );
migration_assert( ! $GLOBALS['wpdb']->missing_item_root_source_query_attempted, 'main-source conversion must not query retired item-root source columns' );

// Canonical subtitle-source provenance retains the original attachment after cover migration.
migration_source( 210 );
$report = migration_run(
	array(
		'items'         => array(
			migration_row(
				array(
					'id'              => 37,
					'title'           => 'Converted subtitle source',
					'parent_id'       => 0,
					'visibility'      => 'public',
					'thumbnail_id'    => 210,
					'og_thumbnail_id' => 0,
				)
			),
		),
		'item_versions' => array(
			migration_row(
				array(
					'id'              => 38,
					'item_id'         => 37,
					'file_type'       => 'subtitle',
					'version_role'    => 'subtitle',
					'source_type'     => 'local_file',
					'source_value'    => 'converted-subtitle.vtt',
					'source_metadata' => '{"original_source_type":"media_library_id","original_source_value":"210"}',
				)
			),
		),
		'authors'       => array(),
	),
	'normal',
	'normal',
	'normal',
	false,
	true,
	true
);
migration_assert(
	1 === $report['migrated'] && 1 === $report['cleanup_pending'] && '' !== get_attached_file( 210 ),
	'canonical subtitle original metadata must retain the attachment after relational retirement'
);
migration_assert( ! $GLOBALS['wpdb']->missing_item_root_source_query_attempted, 'subtitle-source conversion must not query retired item-root source columns' );

// A failed sibling reference blocks cleanup; retry remains refused until every reference is gone.
migration_source( 201 );
$report = migration_run(
	array(
		'items'         => array(
			migration_row(
				array(
					'id'              => 24,
					'title'           => 'Blocked',
					'parent_id'       => 0,
					'visibility'      => 'public',
					'thumbnail_id'    => 201,
					'og_thumbnail_id' => 0,
				)
			),
		),
		'item_versions' => array(
			migration_row(
				array(
					'id'           => 25,
					'item_id'      => 999,
					'source_type'  => 'media_library_id',
					'source_value' => 201,
				)
			),
		),
		'authors'       => array(),
	)
);
migration_assert( 1 === $report['cleanup_pending'] && '' !== get_attached_file( 201 ), 'a remaining cross-record reference must keep cleanup pending and retain the source' );
migration_assert( migration_has_error_code( $report, 'attachment_reference_remaining' ), 'physical image and canonical references must use the shared full-reference count' );
$retry = Free_Library_Migration_Storage::retry_attachment_cleanup( array( 201 ), true, true );
migration_assert( 0 === $retry['cleanup_completed'] && '' !== get_attached_file( 201 ), 'retry dry run must retain the source' );
$retry = Free_Library_Migration_Storage::retry_attachment_cleanup( array( 201 ), false, true, false );
migration_assert( 1 === $retry['cleanup_pending'] && '' !== get_attached_file( 201 ), 'retry must refuse while a structured reference remains' );
$GLOBALS['wpdb']->tables['free_library_item_versions'] = array();
$retry = Free_Library_Migration_Storage::retry_attachment_cleanup( array( 201 ), false, true, false );
migration_assert( 0 === $retry['cleanup_completed'] && 1 === $retry['cleanup_pending'] && '' !== get_attached_file( 201 ), 'zero references still require writer coordination before cleanup' );
$retry = Free_Library_Migration_Storage::retry_attachment_cleanup( array( 201 ), false, true, true );
migration_assert( 0 === $retry['cleanup_completed'] && 1 === $retry['cleanup_pending'] && '' !== get_attached_file( 201 ), 'offline confirmation cannot bypass shared reference coordination' );

// Retry preserves the legacy scalar, cast, positive-filter and deduplication inputs.
$retry = Free_Library_Migration_Storage::retry_attachment_cleanup( 201, false, true );
migration_assert( array( 201 ) === $retry['cleanup_candidates'] && 1 === $retry['scanned'] && 1 === $retry['cleanup_pending'], 'integer retry input should normalize to one retained candidate' );
$retry = Free_Library_Migration_Storage::retry_attachment_cleanup( '201', false, true );
migration_assert( array( 201 ) === $retry['cleanup_candidates'] && 1 === $retry['scanned'], 'numeric-string retry input should retain its int-cast behavior' );
$retry = Free_Library_Migration_Storage::retry_attachment_cleanup( array( 201, '201', -201, 0, 'invalid' ), false, true );
migration_assert( array( 201 ) === $retry['cleanup_candidates'] && 1 === $retry['scanned'], 'retry should filter non-positive values and deduplicate cast identifiers' );
$retry = Free_Library_Migration_Storage::retry_attachment_cleanup( -201, false, true );
migration_assert( array() === $retry['cleanup_candidates'] && 0 === $retry['scanned'], 'negative scalar retry input should normalize to an empty candidate list' );
$retry = Free_Library_Migration_Storage::retry_attachment_cleanup( 0, false, true );
migration_assert( array() === $retry['cleanup_candidates'] && 0 === $retry['scanned'], 'zero retry input should be filtered from the candidate list' );

// Public migration flags retain PHP bool-cast behavior; the offline input grants no authority.
$retry = Free_Library_Migration_Storage::retry_attachment_cleanup( '201', 'false', 'true', 'false' );
migration_assert( array( 201 ) === $retry['cleanup_candidates'] && 1 === $retry['scanned'] && 1 === $retry['skipped'] && 0 === $retry['cleanup_pending'], 'truthy string dry-run input should preserve bool-cast dry-run behavior' );
$retry = Free_Library_Migration_Storage::retry_attachment_cleanup( '201', '0', '1', '1' );
migration_assert( 1 === $retry['cleanup_pending'] && 0 === $retry['cleanup_completed'] && '' !== get_attached_file( 201 ), 'falsey string dry-run input should allow the audit but never authorize source deletion' );

// Partial role failure remains visible and does not affect the successful sibling cleanup.
migration_source( 203 );
migration_source( 204 );
$report = migration_run(
	array(
		'items'         => array(
			migration_row(
				array(
					'id'              => 26,
					'title'           => 'Partial',
					'parent_id'       => 0,
					'visibility'      => 'public',
					'thumbnail_id'    => 203,
					'og_thumbnail_id' => 204,
				)
			),
		),
		'item_versions' => array(),
		'authors'       => array(),
	),
	'normal',
	array( 204 => 'fail' )
);
migration_assert( 1 === $report['migrated'] && 1 === $report['failed'] && 0 === $report['cleanup_completed'] && 1 === $report['cleanup_pending'], 'partial role conversion must preserve success, failure and source retention' );
migration_assert( '' !== get_attached_file( 203 ) && '' !== get_attached_file( 204 ), 'partial role conversion must retain both original sources' );

// A fresh reference-audit failure is fail-closed.
migration_source( 206 );
$report = migration_run(
	array(
		'items'         => array(
			migration_row(
				array(
					'id'              => 27,
					'title'           => 'Audit failure',
					'parent_id'       => 0,
					'visibility'      => 'public',
					'thumbnail_id'    => 206,
					'og_thumbnail_id' => 0,
				)
			),
		),
		'item_versions' => array(),
		'authors'       => array(),
	),
	'normal',
	'normal',
	'normal',
	true
);
migration_assert( 1 === $report['cleanup_pending'] && '' !== get_attached_file( 206 ), 'reference-audit failure must retain the source' );

// Cleanup flags and offline confirmation never authorize physical source retirement.
migration_source( 209 );
$report = migration_run(
	array(
		'items'         => array(
			migration_row(
				array(
					'id'              => 30,
					'title'           => 'Offline gate',
					'parent_id'       => 0,
					'visibility'      => 'public',
					'thumbnail_id'    => 209,
					'og_thumbnail_id' => 0,
				)
			),
		),
		'item_versions' => array(),
		'authors'       => array(),
	),
	'normal',
	'normal',
	'normal',
	false,
	false
);
migration_assert( 1 === $report['cleanup_pending'] && 0 === $report['cleanup_completed'] && '' !== get_attached_file( 209 ), 'normal cleanup flags must retain the source until reference writers coordinate' );

// Oversized cleanup retry input is rejected before any audit; source attachments remain retained.
$oversized_ids = range( 300, 400 );
$retry         = Free_Library_Migration_Storage::retry_attachment_cleanup( $oversized_ids, false, true, true );
migration_assert( 1 === $retry['failed'] && 0 === $retry['cleanup_completed'] && 101 === $retry['cleanup_candidate_count'], 'oversized retry must reject all 101 IDs without attempting cleanup' );
$report = migration_run(
	array(
		'items'         => array(
			migration_row(
				array(
					'id'              => 5,
					'title'           => 'DB zero',
					'parent_id'       => 0,
					'visibility'      => 'public',
					'thumbnail_id'    => 107,
					'og_thumbnail_id' => 0,
				)
			),
		),
		'item_versions' => array(),
		'authors'       => array(),
	),
	'zero_unverified'
);
migration_assert(
	0 === count(
		array_filter(
			$GLOBALS['migration_events'],
			function ( $event ) {
				return 'delete' === $event[0];
			}
		)
	),
	'unverified zero must preserve the original attachment'
);
migration_assert( 1 === $GLOBALS['migration_destination_delete_count'], 'unverified zero should attempt destination cleanup' );
migration_assert( 1 === $report['failed'], 'unverified zero should be reported' );

// A zero update is accepted only when the post-read proves the fields match.
migration_source( 108 );
$report = migration_run(
	array(
		'items'         => array(
			migration_row(
				array(
					'id'              => 6,
					'title'           => 'Verified zero',
					'parent_id'       => 0,
					'visibility'      => 'public',
					'thumbnail_id'    => 108,
					'og_thumbnail_id' => 0,
				)
			),
		),
		'item_versions' => array(),
		'authors'       => array(),
	),
	'zero_verified'
);
migration_assert( 1 === $report['migrated'], 'verified zero should be accepted' );
migration_assert(
	0 === count(
		array_filter(
			$GLOBALS['migration_events'],
			function ( $event ) {
				return 'delete' === $event[0];
			}
		)
	),
	'verified zero may admit the row conversion but never physical source deletion'
);

// Missing, copy, and checksum failures never create a reference or delete source.
$GLOBALS['migration_attachment_paths'][109] = '';
migration_source( 110 );
$report = migration_run(
	array(
		'items'         => array(
			migration_row(
				array(
					'id'              => 7,
					'title'           => 'Missing',
					'parent_id'       => 0,
					'visibility'      => 'public',
					'thumbnail_id'    => 109,
					'og_thumbnail_id' => 0,
				)
			),
			migration_row(
				array(
					'id'              => 8,
					'title'           => 'Copy',
					'parent_id'       => 0,
					'visibility'      => 'public',
					'thumbnail_id'    => 110,
					'og_thumbnail_id' => 0,
				)
			),
		),
		'item_versions' => array(),
		'authors'       => array(),
	),
	'normal',
	array( 110 => 'fail' ),
	'normal'
);
migration_assert( 2 === $report['failed'], 'missing and copy failures should be reported' );
migration_source( 113 );
$report = migration_run(
	array(
		'items'         => array(
			migration_row(
				array(
					'id'              => 11,
					'title'           => 'Checksum',
					'parent_id'       => 0,
					'visibility'      => 'public',
					'thumbnail_id'    => 113,
					'og_thumbnail_id' => 0,
				)
			),
		),
		'item_versions' => array(),
		'authors'       => array(),
	),
	'normal',
	array( 113 => 'corrupt' ),
	'normal'
);
migration_assert( 1 === $report['failed'], 'checksum failure should be reported' );
migration_assert(
	0 === count(
		array_filter(
			$GLOBALS['migration_events'],
			function ( $event ) {
				return 'delete' === $event[0];
			}
		)
	),
	'copy/checksum failures must not delete source'
);

// Cleanup failures preserve committed local references and are surfaced separately.
migration_source( 111 );
$report = migration_run(
	array(
		'items'         => array(
			migration_row(
				array(
					'id'              => 9,
					'title'           => 'Cleanup',
					'parent_id'       => 0,
					'visibility'      => 'public',
					'thumbnail_id'    => 111,
					'og_thumbnail_id' => 0,
				)
			),
		),
		'item_versions' => array(),
		'authors'       => array(),
	),
	'normal',
	'normal',
	'false'
);
migration_assert( 1 === $report['migrated'] && 1 === $report['cleanup_pending'], 'zero-reference cleanup should remain pending for writer coordination' );

foreach ( array(
	'null'  => 114,
	'throw' => 115,
) as $delete_mode => $id ) {
	migration_source( $id );
	$report = migration_run(
		array(
			'items'         => array(
				migration_row(
					array(
						'id'              => $id,
						'title'           => 'Cleanup',
						'parent_id'       => 0,
						'visibility'      => 'public',
						'thumbnail_id'    => $id,
						'og_thumbnail_id' => 0,
					)
				),
			),
			'item_versions' => array(),
			'authors'       => array(),
		),
		'normal',
		'normal',
		$delete_mode
	);
	migration_assert( 1 === $report['migrated'] && 1 === $report['cleanup_pending'], 'source cleanup should remain pending regardless of the legacy deletion mode: ' . $delete_mode );
}

// Re-running a completed row is idempotent; generic columns use the same order.
migration_source( 112 );
$tables        = array(
	'items'         => array(
		migration_row(
			array(
				'id'              => 10,
				'title'           => 'Rerun',
				'parent_id'       => 0,
				'visibility'      => 'public',
				'thumbnail_id'    => 112,
				'og_thumbnail_id' => 0,
			)
		),
	),
	'item_versions' => array(
		migration_row(
			array(
				'id'           => 20,
				'item_id'      => 10,
				'source_type'  => 'media_library_id',
				'source_value' => 112,
			)
		),
	),
	'authors'       => array(),
);
$report        = migration_run( $tables );
$first_uploads = $GLOBALS['migration_upload_count'];
migration_assert( 2 === $report['migrated'], 'generic and cover rows should migrate' );
migration_assert( $GLOBALS['wpdb']->updates[0]['table'] === 'free_library_item_versions', 'generic update should run' );
migration_assert( 'update' === $GLOBALS['migration_events'][0][0], 'generic update should be the first recorded migration event' );
$report = Free_Library_Migration_Storage::migrate_all_media_to_custom_storage( false, true );
migration_assert( $first_uploads === $GLOBALS['migration_upload_count'], 'rerun should not duplicate copies' );

// A concurrent edit between the scan and the write is a conflict: the
// preimage no longer matches, so the copied destination is retained for
// review instead of being queued or deleted.
migration_source( 113 );
$GLOBALS['migration_concurrent_row_edit'] = array( 'source_value' => 999 );
$report = migration_run(
	array(
		'items'         => array(
			migration_row(
				array(
					'id'              => 10,
					'title'           => 'Conflict',
					'parent_id'       => 0,
					'visibility'      => 'public',
					'thumbnail_id'    => 0,
					'og_thumbnail_id' => 0,
				)
			),
		),
		'item_versions' => array(
			migration_row(
				array(
					'id'           => 21,
					'item_id'      => 10,
					'source_type'  => 'media_library_id',
					'source_value' => 113,
				)
			),
		),
		'authors'       => array(),
	)
);
unset( $GLOBALS['migration_concurrent_row_edit'] );
migration_assert( 1 === $report['failed'], 'a changed preimage must be a reported failure' );
migration_assert( 0 === $GLOBALS['migration_destination_delete_count'], 'a changed preimage must retain the copied destination' );
migration_assert( 1 === count( $report['local_reference_uncertain'] ), 'a changed preimage must report the retained reference as uncertain' );

// Retired image markers are absent as a whole while canonical version sources remain migratable.
$all_markers_absent = array(
	'items'   => array( 'id', 'title', 'parent_id', 'visibility', 'thumbnail_path', 'og_image_path' ),
	'authors' => array( 'id', 'name', 'slug', 'photo_path', 'og_photo_path' ),
);
migration_source( 520 );
$uploads_before    = $GLOBALS['migration_upload_count'];
$report            = migration_run(
	array(
		'items'         => array(
			migration_row(
				array(
					'id'         => 520,
					'title'      => 'No image markers',
					'parent_id'  => 0,
					'visibility' => 'public',
				)
			),
		),
		'item_versions' => array(
			migration_row(
				array(
					'id'           => 521,
					'item_id'      => 520,
					'source_type'  => 'media_library_id',
					'source_value' => 520,
				)
			),
		),
		'authors'       => array(
			migration_row(
				array(
					'id'   => 522,
					'name' => 'No author markers',
					'slug' => 'no-author-markers',
				)
			),
		),
	),
	'normal',
	'normal',
	'normal',
	false,
	true,
	false,
	$all_markers_absent
);
$converted_version = $GLOBALS['wpdb']->tables['free_library_item_versions'][0];
migration_assert( 1 === $report['migrated'] && 'local_file' === $converted_version->source_type && 1 === $GLOBALS['migration_upload_count'] - $uploads_before, 'canonical attachment versions must convert while both legacy image families have no physical markers' );
migration_assert( 1 === count( $GLOBALS['wpdb']->updates ) && array( 'source_type', 'source_value' ) === array_keys( $GLOBALS['wpdb']->updates[0]['data'] ), 'absent image markers must not appear in any update' );
migration_assert( empty( $GLOBALS['wpdb']->image_marker_queries ), 'empty image-marker subsets must skip both legacy image scans' );

// A failed version-family scan or item lookup is a reported failure, not a
// clean empty run.
migration_source( 526 );
$failed_scan_tables = array(
	'items'         => array(
		migration_row(
			array(
				'id'         => 526,
				'title'      => 'Scan failure',
				'parent_id'  => 0,
				'visibility' => 'public',
			)
		),
	),
	'item_versions' => array(
		migration_row(
			array(
				'id'           => 527,
				'item_id'      => 526,
				'source_type'  => 'media_library_id',
				'source_value' => 526,
			)
		),
	),
	'authors'       => array(),
);
$report = migration_run( $failed_scan_tables, 'normal', 'normal', 'normal', false, true, false, array(), '', false, 'normal', true );
migration_assert( 1 === $report['failed'] && migration_has_error_code( $report, 'table_query_failed' ), 'a failed version-family SELECT must be reported instead of a clean empty run' );
migration_assert( array() === $GLOBALS['wpdb']->updates, 'a failed version-family SELECT must not update rows' );
$report = migration_run( $failed_scan_tables, 'normal', 'normal', 'normal', false, true, false, array(), '', false, 'normal', false, true );
migration_assert( 1 === $report['failed'] && migration_has_error_code( $report, 'item_query_failed' ), 'a failed item lookup must be reported instead of skipped as missing' );
migration_assert( 0 === $report['skipped'], 'a failed item lookup must not be counted as a missing item' );

// Each absent physical attachment marker leaves the other role migratable.
$partial_marker_cases = array(
	array(
		'family'        => 'items',
		'absent'        => 'thumbnail_id',
		'present'       => 'og_thumbnail_id',
		'source_id'     => 523,
		'record_id'     => 523,
		'row'           => array(
			'id'              => 523,
			'title'           => 'OG only',
			'parent_id'       => 0,
			'visibility'      => 'public',
			'og_thumbnail_id' => 523,
		),
		'columns'       => array( 'id', 'title', 'parent_id', 'visibility', 'thumbnail_path', 'og_image_path', 'og_thumbnail_id' ),
		'path_column'   => 'og_image_path',
		'marker_column' => 'og_thumbnail_id',
		'filename'      => 'og_cover.jpg',
	),
	array(
		'family'        => 'items',
		'absent'        => 'og_thumbnail_id',
		'present'       => 'thumbnail_id',
		'source_id'     => 524,
		'record_id'     => 524,
		'row'           => array(
			'id'           => 524,
			'title'        => 'Thumbnail only',
			'parent_id'    => 0,
			'visibility'   => 'public',
			'thumbnail_id' => 524,
		),
		'columns'       => array( 'id', 'title', 'parent_id', 'visibility', 'thumbnail_path', 'og_image_path', 'thumbnail_id' ),
		'path_column'   => 'thumbnail_path',
		'marker_column' => 'thumbnail_id',
		'filename'      => 'cover.jpg',
	),
	array(
		'family'        => 'authors',
		'absent'        => 'photo_id',
		'present'       => 'og_photo_id',
		'source_id'     => 525,
		'record_id'     => 525,
		'row'           => array(
			'id'          => 525,
			'name'        => 'OG author',
			'slug'        => 'og-author',
			'og_photo_id' => 525,
		),
		'columns'       => array( 'id', 'name', 'slug', 'photo_path', 'og_photo_path', 'og_photo_id' ),
		'path_column'   => 'og_photo_path',
		'marker_column' => 'og_photo_id',
		'filename'      => 'og_photo.jpg',
	),
	array(
		'family'        => 'authors',
		'absent'        => 'og_photo_id',
		'present'       => 'photo_id',
		'source_id'     => 526,
		'record_id'     => 526,
		'row'           => array(
			'id'       => 526,
			'name'     => 'Main author',
			'slug'     => 'main-author',
			'photo_id' => 526,
		),
		'columns'       => array( 'id', 'name', 'slug', 'photo_path', 'og_photo_path', 'photo_id' ),
		'path_column'   => 'photo_path',
		'marker_column' => 'photo_id',
		'filename'      => 'photo.jpg',
	),
);
foreach ( $partial_marker_cases as $case ) {
	migration_source( $case['source_id'] );
	$family_rows                  = array( $case['family'] => array( migration_row( $case['row'] ) ) );
	$family_rows['items']         = $family_rows['items'] ?? array();
	$family_rows['authors']       = $family_rows['authors'] ?? array();
	$family_rows['item_versions'] = array();
	$report                       = migration_run(
		$family_rows,
		'normal',
		'normal',
		'normal',
		false,
		true,
		false,
		array( $case['family'] => $case['columns'] )
	);
	$family_table                 = 'free_library_' . $case['family'];
	$stored_row                   = $GLOBALS['wpdb']->tables[ $family_table ][0];
	$updates                      = $GLOBALS['wpdb']->updates;
	migration_assert( 1 === $report['migrated'] && 1 === count( $updates ), $case['absent'] . ' absence must not block the remaining attachment role' );
	migration_assert( 0 === (int) $stored_row->{$case['marker_column']} && '' !== $stored_row->{$case['path_column']}, $case['present'] . ' must clear only its own marker and retain the canonical path' );
	migration_assert( ! array_key_exists( $case['absent'], $updates[0]['data'] ), $case['absent'] . ' must not be named by the row update' );
	$image_query = $GLOBALS['wpdb']->image_marker_queries[0] ?? '';
	migration_assert( '' !== $image_query && 0 === preg_match( '/(?<![A-Za-z0-9_])' . preg_quote( $case['absent'], '/' ) . '(?![A-Za-z0-9_])/i', $image_query ), $case['absent'] . ' must not be named by the prepared scan' );
	migration_assert( false !== strpos( $stored_row->{$case['path_column']}, $case['filename'] ), $case['present'] . ' should create the fixed role-specific local copy' );
}

// Read-only runs and unavailable schemas do not initialize storage or touch references.
$report = migration_run(
	array(
		'items'         => array(),
		'item_versions' => array(),
		'authors'       => array(),
	),
	'normal',
	'normal',
	'normal',
	false,
	true,
	false,
	array(),
	'',
	true
);
migration_assert( 0 === $GLOBALS['migration_storage_initialization_count'] && $GLOBALS['migration_storage_instance'] instanceof Free_Library_Local_Storage && ! $GLOBALS['migration_storage_instance']->initialized, 'dry run must not initialize storage roots' );
$uploads_before = $GLOBALS['migration_upload_count'];
migration_source( 527 );
$report = migration_run(
	array(
		'items'         => array(
			migration_row(
				array(
					'id'           => 527,
					'title'        => 'Schema unavailable',
					'parent_id'    => 0,
					'visibility'   => 'public',
					'thumbnail_id' => 527,
				)
			),
		),
		'item_versions' => array(
			migration_row(
				array(
					'id'           => 528,
					'item_id'      => 527,
					'source_type'  => 'media_library_id',
					'source_value' => 527,
				)
			),
		),
		'authors'       => array(),
	),
	'normal',
	'normal',
	'normal',
	false,
	true,
	false,
	array(),
	'authors'
);
migration_assert( migration_has_error_code( $report, 'author_query_failed' ) && 0 === $GLOBALS['migration_storage_initialization_count'] && null === $GLOBALS['migration_storage_instance'], 'schema preflight failure must return before storage construction' );
migration_assert( 0 === count( $GLOBALS['wpdb']->updates ) && 0 === count( $GLOBALS['wpdb']->image_marker_queries ) && $uploads_before === $GLOBALS['migration_upload_count'] && '' !== get_attached_file( 527 ), 'schema preflight failure must precede every copy, image scan and database write' );
migration_assert( 2 === count( $GLOBALS['wpdb']->queries ), 'both fixed marker schemas must be checked before a schema failure is returned' );

// The shared complete reference audit counts a still-present physical image marker.
migration_source( 538 );
migration_run(
	array(
		'items'         => array(
			migration_row(
				array(
					'id'           => 538,
					'title'        => 'Physical ref',
					'parent_id'    => 0,
					'visibility'   => 'public',
					'thumbnail_id' => 538,
				)
			),
		),
		'item_versions' => array(),
		'authors'       => array(),
	),
	'normal',
	'normal',
	'normal',
	false,
	true,
	false,
	array(),
	'',
	true
);
$retry = Free_Library_Migration_Storage::retry_attachment_cleanup( array( 538 ), false, true, true );
migration_assert( 1 === $retry['cleanup_pending'] && migration_has_error_code( $retry, 'attachment_reference_remaining' ) && '' !== get_attached_file( 538 ), 'shared full-reference audit must retain a source with a live physical image marker' );

// A retired marker schema makes the shared complete reference audit fail closed.
migration_source( 529 );
migration_run(
	array(
		'items'         => array(),
		'item_versions' => array(),
		'authors'       => array(),
	),
	'normal',
	'normal',
	'normal',
	false,
	true,
	false,
	array(),
	'items'
);
$retry = Free_Library_Migration_Storage::retry_attachment_cleanup( array( 529 ), false, true, true );
migration_assert( 1 === $retry['cleanup_pending'] && migration_has_error_code( $retry, 'attachment_reference_audit_failed' ) && '' !== get_attached_file( 529 ), 'retired marker schema must make the full-reference audit unavailable and retain the original' );

// A false write followed by an unavailable read never authorizes copy cleanup.
foreach ( array(
	'diagnostic' => 530,
	'throw'      => 532,
) as $post_read_mode => $source_id ) {
	$record_id = $source_id + 1;
	migration_source( $source_id );
	$report       = migration_run(
		array(
			'items'         => array(
				migration_row(
					array(
						'id'         => $record_id,
						'title'      => 'Uncertain version',
						'parent_id'  => 0,
						'visibility' => 'public',
					)
				),
			),
			'item_versions' => array(
				migration_row(
					array(
						'id'           => $record_id,
						'item_id'      => $record_id,
						'source_type'  => 'media_library_id',
						'source_value' => $source_id,
					)
				),
			),
			'authors'       => array(),
		),
		'false_applies',
		'normal',
		'normal',
		false,
		true,
		false,
		array(),
		'',
		false,
		$post_read_mode
	);
	$uncertain    = $report['local_reference_uncertain'][0] ?? array();
	$reference    = $uncertain['reference'] ?? '';
	$stored       = $GLOBALS['wpdb']->tables['free_library_item_versions'][0];
	$copy_path    = $GLOBALS['migration_storage_instance']->get_path( $reference );
	$expected_row = array(
		'id'           => $record_id,
		'item_id'      => $record_id,
		'source_type'  => 'local_file',
		'source_value' => $reference,
	);
	migration_assert( 0 === $report['migrated'] && 1 === $report['cleanup_pending'] && 1 === count( $report['local_reference_uncertain'] ), 'unavailable version post-read must report one uncertain copied reference' );
	migration_assert( (int) ( $uncertain['record_id'] ?? 0 ) === $record_id && migration_has_error_code( $report, 'destination_reference_uncertain' ) && array() === $report['cleanup_candidates'], 'uncertain version failure must not claim source retirement' );
	migration_assert_stored_row( $stored, $expected_row, 'uncertain version failure must leave the exact post-write row intact' );
	migration_assert( is_file( $copy_path ) && hash_file( 'sha256', get_attached_file( $source_id ) ) === hash_file( 'sha256', $copy_path ) && '' !== get_attached_file( $source_id ), 'uncertain version failure must retain matching copied bytes and original attachment' );
}

// An acknowledged item write with a missing post-read retains both copies and reports no migration success.
migration_source( 534 );
$report    = migration_run(
	array(
		'items'         => array(
			migration_row(
				array(
					'id'              => 535,
					'title'           => 'Uncertain item',
					'parent_id'       => 0,
					'visibility'      => 'public',
					'thumbnail_id'    => 534,
					'og_thumbnail_id' => 0,
				)
			),
		),
		'item_versions' => array(),
		'authors'       => array(),
	),
	'normal',
	'normal',
	'normal',
	false,
	true,
	false,
	array(),
	'',
	false,
	'missing'
);
$uncertain = $report['local_reference_uncertain'][0] ?? array();
$reference = $uncertain['reference'] ?? '';
$copy_path = $GLOBALS['migration_storage_instance']->get_path( $reference );
migration_assert( 0 === $report['migrated'] && 1 === $report['cleanup_pending'] && 535 === (int) ( $uncertain['record_id'] ?? 0 ) && array() === $report['cleanup_candidates'], 'missing item post-read must report uncertainty without source cleanup intent' );
migration_assert_stored_row(
	$GLOBALS['wpdb']->tables['free_library_items'][0],
	array(
		'id'              => 535,
		'title'           => 'Uncertain item',
		'parent_id'       => 0,
		'visibility'      => 'public',
		'thumbnail_id'    => 0,
		'og_thumbnail_id' => 0,
		'thumbnail_path'  => $reference,
		'og_image_path'   => '',
	),
	'uncertain item failure must preserve the exact row written before the read became unavailable'
);
migration_assert( is_file( $copy_path ) && hash_file( 'sha256', get_attached_file( 534 ) ) === hash_file( 'sha256', $copy_path ) && '' !== get_attached_file( 534 ) && migration_has_error_code( $report, 'destination_reference_uncertain' ), 'missing item post-read must keep identical local and original bytes with a machine-readable uncertainty code' );

// A malformed author post-read missing an updated field is also uncertain.
migration_source( 536 );
$report    = migration_run(
	array(
		'items'         => array(),
		'item_versions' => array(),
		'authors'       => array(
			migration_row(
				array(
					'id'          => 537,
					'name'        => 'Uncertain author',
					'slug'        => 'uncertain-author',
					'photo_id'    => 536,
					'og_photo_id' => 0,
				)
			),
		),
	),
	'normal',
	'normal',
	'normal',
	false,
	true,
	false,
	array(),
	'',
	false,
	'missing_field'
);
$uncertain = $report['local_reference_uncertain'][0] ?? array();
$reference = $uncertain['reference'] ?? '';
$copy_path = $GLOBALS['migration_storage_instance']->get_path( $reference );
migration_assert( 0 === $report['migrated'] && 1 === $report['cleanup_pending'] && 537 === (int) ( $uncertain['record_id'] ?? 0 ) && array() === $report['cleanup_candidates'], 'malformed author post-read must retain the original and report no source retirement claim' );
migration_assert_stored_row(
	$GLOBALS['wpdb']->tables['free_library_authors'][0],
	array(
		'id'            => 537,
		'name'          => 'Uncertain author',
		'slug'          => 'uncertain-author',
		'photo_id'      => 0,
		'og_photo_id'   => 0,
		'photo_path'    => $reference,
		'og_photo_path' => '',
	),
	'malformed author read must not change the exact row written by the database'
);
migration_assert( is_file( $copy_path ) && hash_file( 'sha256', get_attached_file( 536 ) ) === hash_file( 'sha256', $copy_path ) && '' !== get_attached_file( 536 ) && migration_has_error_code( $report, 'destination_reference_uncertain' ), 'malformed author post-read must keep the verified copy and source with an uncertainty code' );

$cli_source = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/class-free-library-cli.php' );
migration_assert( 1 === preg_match( '/array_key_exists\(\s*\'retry-cleanup\',\s*\$assoc_args\s*\)/', $cli_source ), 'CLI should expose additive retry-cleanup gating' );
migration_assert( 1 === preg_match( '/retry_attachment_cleanup\(\s*\$attachment_ids,\s*!\s*\$write,\s*\$delete_source,\s*\$offline_confirmed\s*\)/', $cli_source ), 'CLI retry should invoke cleanup-only with all mutation gates' );
migration_assert( 1 === preg_match( '/\$offline_confirmed\s*=\s*isset\(\s*\$assoc_args\[\'offline-confirmed\'\]\s*\)/', $cli_source ), 'CLI should retain the ignored offline-confirmation compatibility input' );
migration_assert( false === strpos( $cli_source, '$cleanup_write' ), 'CLI retry reporting must not reference a removed mutation variable' );
migration_assert( 1 === preg_match( '/WP_CLI::line\(\s*wp_json_encode\(\s*\$report/', $cli_source ), 'CLI should print bounded migration reports' );

fwrite( STDOUT, "Migration storage reference safety regression tests passed.\n" );
