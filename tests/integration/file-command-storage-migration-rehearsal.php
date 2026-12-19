<?php
/**
 * Real-database proof for local migration after image-marker contraction.
 *
 * @package FreeLibrary\Tests\Integration
 */

// phpcs:disable WordPress.Files.FileName -- This one-off wpdb proxy belongs beside its rehearsal caller.
// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed -- This required single-file rehearsal owns both its wpdb proxy and caller contract.
declare( strict_types=1 );

/**
 * One-shot observer for the exact version-row post-write lock read.
 *
 * Every operation other than the selected update and its exact post-read is
 * delegated to the real disposable wpdb connection.
 */
final class Filecmd_Storage_Migration_Wpdb_Proxy {
	/** Public diagnostics inspected by the production wpdb boundary.
	 *
	 * @var string
	 */
	public $last_error = '';

	/** The actual runner-owned database connection.
	 *
	 * @var wpdb
	 */
	private $actual;

	/** The fixed canonical versions table.
	 *
	 * @var string
	 */
	private $versions_table;

	/** The only version row eligible for update interception.
	 *
	 * @var int
	 */
	private $version_id;

	/** The fixed native update outcome for this case.
	 *
	 * @var string
	 */
	private $mode;

	/** Whether the exact post-read fault is armed.
	 *
	 * @var bool
	 */
	private $read_fault_armed = false;

	/** Number of exact post-read faults delivered.
	 *
	 * @var int
	 */
	private $fault_hit = 0;

	/** Number of native target writes that returned one.
	 *
	 * @var int
	 */
	private $actual_write_count = 0;

	/** Number of selected target update attempts.
	 *
	 * @var int
	 */
	private $target_update_attempts = 0;

	/** The actual candidate reference supplied to the target update.
	 *
	 * @var string|null
	 */
	private $attempted_source_value = null;

	/** Whether the exact item-marker schema query ran.
	 *
	 * @var bool
	 */
	private $items_schema_read = false;

	/** Whether the exact author-marker schema query ran.
	 *
	 * @var bool
	 */
	private $authors_schema_read = false;

	/** Whether the migration call has begun.
	 *
	 * @var bool
	 */
	private $migration_started = false;

	/** Schema-before-storage evidence captured by the real storage constructor.
	 *
	 * @var bool|null
	 */
	private $preflight_before_storage = null;

	/**
	 * Initialize the exact native database observer.
	 *
	 * @param wpdb   $actual        Original disposable connection.
	 * @param string $versions_table Fixed canonical versions table.
	 * @param int    $version_id     The one seeded version row.
	 * @param string $mode           One fixed native update outcome.
	 */
	public function __construct( wpdb $actual, string $versions_table, int $version_id, string $mode ) {
		$this->actual         = $actual;
		$this->versions_table = $versions_table;
		$this->version_id     = $version_id;
		$this->mode           = $mode;
		$this->last_error     = (string) $actual->last_error;
	}

	/** Start recording the migration's schema-before-storage order. */
	public function start_migration(): void {
		$this->migration_started        = true;
		$this->preflight_before_storage = null;
	}

	/** Record the private-root callback reached by the real storage constructor. */
	public function note_storage_initialization(): void {
		if ( $this->migration_started && null === $this->preflight_before_storage ) {
			$this->preflight_before_storage = $this->items_schema_read && $this->authors_schema_read;
		}
	}

	/** Return the bounded native-write and preflight evidence.
	 *
	 * @return array{actual_write_count:int,attempted_source_value:string|null,fault_hit:int,preflight_before_storage:bool|null,target_update_attempts:int}
	 */
	public function evidence(): array {
		return array(
			'actual_write_count'       => $this->actual_write_count,
			'attempted_source_value'   => $this->attempted_source_value,
			'fault_hit'                => $this->fault_hit,
			'preflight_before_storage' => $this->preflight_before_storage,
			'target_update_attempts'   => $this->target_update_attempts,
		);
	}

	/**
	 * Delegate properties used by wpdb consumers.
	 *
	 * @param string $name Property name.
	 * @return mixed Property value.
	 */
	public function __get( string $name ) {
		return $this->actual->{$name};
	}

	/**
	 * Delegate optional property writes while keeping the explicit diagnostic local.
	 *
	 * @param string $name  Property name.
	 * @param mixed  $value Property value.
	 */
	public function __set( string $name, $value ): void {
		if ( 'last_error' === $name ) {
			$this->last_error = is_string( $value ) ? $value : '';
			return;
		}
		$this->actual->{$name} = $value;
	}

	/** Return whether a delegated wpdb property is set.
	 *
	 * @param string $name Property name.
	 * @return bool Whether the delegated property is set.
	 */
	public function __isset( string $name ): bool {
		return isset( $this->actual->{$name} );
	}

	/**
	 * Delegate wpdb calls except for the fixed target update/read pair.
	 *
	 * @param string $name      Method name.
	 * @param array  $arguments Method arguments.
	 * @return mixed Native wpdb result or the one declared fault result.
	 */
	public function __call( string $name, array $arguments ) {
		if ( 'get_col' === $name && isset( $arguments[0] ) && is_string( $arguments[0] ) ) {
			$this->record_schema_read( $arguments[0] );
		}

		if ( 'get_row' === $name
			&& $this->read_fault_armed
			&& isset( $arguments[0] )
			&& is_string( $arguments[0] )
			&& $this->is_target_lock_read( $arguments[0] )
		) {
			$this->read_fault_armed = false;
			++$this->fault_hit;
			$this->last_error = 'filecmd_storage_migration_postread_unknown';
			return null;
		}

		if ( 'update' === $name && $this->is_target_update( $arguments ) ) {
			return $this->target_update( $arguments );
		}

		$result           = $this->actual->{$name}( ...$arguments );
		$this->last_error = (string) $this->actual->last_error;
		return $result;
	}

	/** Record an exact fixed-table schema query.
	 *
	 * @param string $query Prepared schema query.
	 */
	private function record_schema_read( string $query ): void {
		$items_query               = $this->actual->prepare( 'SHOW COLUMNS FROM %i', filecmd_table( 'items' ) );
		$authors_query             = $this->actual->prepare( 'SHOW COLUMNS FROM %i', filecmd_table( 'authors' ) );
		$this->items_schema_read   = $this->items_schema_read || ( is_string( $items_query ) && $query === $items_query );
		$this->authors_schema_read = $this->authors_schema_read || ( is_string( $authors_query ) && $query === $authors_query );
	}

	/** Match the exact prepared row-lock query for this fixture version.
	 *
	 * @param string $query Prepared row lock query.
	 * @return bool Exact query for the seeded versions row.
	 */
	private function is_target_lock_read( string $query ): bool {
		$expected = $this->actual->prepare(
			'SELECT * FROM %i WHERE %i = %d FOR UPDATE',
			$this->versions_table,
			'id',
			$this->version_id
		);
		if ( ! is_string( $expected ) ) {
			return false;
		}

		$unquoted_id = str_replace( '`id`', 'id', $expected );
		return $query === $expected || $query === $unquoted_id;
	}

	/** Match only the target version update for this fixture case.
	 *
	 * @param array $arguments Native wpdb update arguments.
	 * @return bool Whether this is the one seeded version update.
	 */
	private function is_target_update( array $arguments ): bool {
		return isset( $arguments[0], $arguments[1], $arguments[2] )
			&& $arguments[0] === $this->versions_table
			&& is_array( $arguments[1] )
			&& is_array( $arguments[2] )
			&& isset( $arguments[2]['id'] )
			&& (int) $arguments[2]['id'] === $this->version_id;
	}

	/** Apply the fixed native write outcome and arm only its exact post-read fault.
	 *
	 * @param array $arguments Native wpdb update arguments.
	 * @return mixed The fixed native or injected return value.
	 */
	private function target_update( array $arguments ) {
		++$this->target_update_attempts;
		$data = $arguments[1];
		if ( isset( $data['source_value'] ) && is_string( $data['source_value'] ) ) {
			$this->attempted_source_value = $data['source_value'];
		}

		if ( 'false_unapplied_control' === $this->mode ) {
			$this->last_error = (string) $this->actual->last_error;
			return false;
		}

		$result           = $this->actual->update( ...$arguments );
		$this->last_error = (string) $this->actual->last_error;
		if ( 1 === $result ) {
			++$this->actual_write_count;
			if ( in_array( $this->mode, array( 'false_applied_read_unknown', 'one_applied_read_unknown' ), true ) ) {
				$this->read_fault_armed = true;
			}
		}

		if ( 'false_applied_read_unknown' === $this->mode && 1 === $result ) {
			return false;
		}
		return $result;
	}
}

/**
 * Prove all four fixed migration outcomes against the runner-owned real database.
 *
 * The caller contracts the real item and author image-marker columns first.
 * This function never alters schema and emits only bounded case evidence.
 *
 * @param array<string,int> $users Bootstrapped fixture principals.
 * @return array<string,bool|int|array> Fixed compact evidence.
 */
function filecmd_storage_migration_cases( array $users ): array {
	global $wpdb;
	$actual_wpdb         = $wpdb;
	$previous_user_id    = get_current_user_id();
	$root                = '/tmp/fl-storage-migration-' . bin2hex( random_bytes( 8 ) );
	$observer            = null;
	$proxy               = null;
	$filter_state        = array(
		'migration_started' => false,
	);
	$upload_dir_filter   = null;
	$private_root_filter = null;
	$result              = array();

	try {
		filecmd_assert(
			defined( 'DB_NAME' )
			&& 1 === preg_match( '/\Afl_filecmd_[a-f0-9]{8}\z/', (string) DB_NAME ),
			'Storage migration requires the uniquely named disposable database.'
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Confirm the exact active disposable database before any fixture work.
		$selected_database = $actual_wpdb->get_var( 'SELECT DATABASE()' );
		filecmd_assert(
			(string) DB_NAME === (string) $selected_database
			&& '' === (string) $actual_wpdb->last_error
			&& false === Free_Library_Transaction_State::is_active( $actual_wpdb ),
			'Storage migration requires its exact selected database and an idle transaction state.'
		);
		filecmd_assert( isset( $users['admin'] ) && (int) $users['admin'] > 0, 'Storage migration fixture admin is missing.' );
		wp_set_current_user( (int) $users['admin'] );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Create only this unique mode-0700 temporary fixture root.
		filecmd_assert( mkdir( $root, 0700 ), 'Storage migration fixture root could not be created.' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Enforce exact private mode on this newly owned fixture root.
		filecmd_assert( chmod( $root, 0700 ), 'Storage migration fixture root mode could not be set.' );
		filecmd_assert( 0700 === ( fileperms( $root ) & 0777 ), 'Storage migration fixture root is not private.' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- These two directories are inside the unique fixture root.
		filecmd_assert( mkdir( $root . '/public', 0700 ) && mkdir( $root . '/private', 0700 ), 'Storage migration storage roots could not be created.' );

		$upload_dir_filter = static function ( array $uploads ) use ( $root ): array {
			$uploads['basedir'] = $root . '/public';
			$uploads['baseurl'] = 'https://file-command-rehearsal.invalid/uploads';
			$uploads['path']    = $root . '/public';
			$uploads['url']     = $uploads['baseurl'];
			$uploads['subdir']  = '';
			$uploads['error']   = false;
			return $uploads;
		};
		// phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- The private-root filter must always return this fixture's owned root.
		$private_root_filter = static function ( $configured ) use ( $root, &$proxy, &$filter_state ) {
			if ( ! empty( $filter_state['migration_started'] ) && $proxy instanceof Filecmd_Storage_Migration_Wpdb_Proxy ) {
				$proxy->note_storage_initialization();
			}
			return $root . '/private';
		};
		add_filter( 'upload_dir', $upload_dir_filter, 10, 1 );
		add_filter( 'free_library_private_media_root', $private_root_filter, 10, 1 );

		filecmd_assert( defined( 'FREE_LIBRARY_PLUGIN_DIR' ), 'Storage migration plugin root is unavailable.' );
		if ( ! class_exists( 'Free_Library_Migration_Storage', false ) ) {
			require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-migration-storage.php';
		}
		filecmd_assert( class_exists( 'Free_Library_Migration_Storage', false ), 'Production storage migration class is unavailable.' );

		$items_markers   = Free_Library_Image_Marker_Schema::present_columns( 'items' );
		$authors_markers = Free_Library_Image_Marker_Schema::present_columns( 'authors' );
		filecmd_assert(
			is_array( $items_markers ) && array() === $items_markers
			&& is_array( $authors_markers ) && array() === $authors_markers,
			'Storage migration requires both contracted image-marker schemas.'
		);

		$observer = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Independently identify the observer connection used for committed-row readback.
		$observer_database = $observer->get_var( 'SELECT DATABASE()' );
		filecmd_assert(
			(string) DB_NAME === (string) $observer_database
			&& '' === (string) $observer->last_error,
			'Storage migration observer did not select the disposable database.'
		);

		$versions_table = filecmd_table( 'item_versions' );
		$case_modes     = array(
			'normal_success'             => 'normal_success',
			'false_applied_read_unknown' => 'false_applied_read_unknown',
			'one_applied_read_unknown'   => 'one_applied_read_unknown',
			'false_unapplied_control'    => 'false_unapplied_control',
		);
		$case_results   = array();

		foreach ( $case_modes as $case_name => $mode ) {
			$version_id        = 0;
			$attachment_id     = 0;
			$source_file       = '';
			$source_hash       = '';
			$expected_metadata = '';
			$case_evidence     = array();

			try {
				$case_root = $root . '/sources/' . $case_name;
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Create only this unique case directory under the owned fixture root.
				filecmd_assert( mkdir( $case_root, 0700, true ), 'Storage migration source directory could not be created.' );
				$source_file = $case_root . '/source.pdf';
				$bytes       = filecmd_pdf_bytes( 'storage-migration-' . $case_name );
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Write only the deterministic synthetic PDF under the private fixture root.
				filecmd_assert( strlen( $bytes ) === file_put_contents( $source_file, $bytes, LOCK_EX ), 'Storage migration source PDF could not be written.' );
				$source_hash = hash( 'sha256', $bytes );
				filecmd_assert( is_string( $source_hash ) && 64 === strlen( $source_hash ), 'Storage migration source digest is invalid.' );

				$item_id    = filecmd_item(
					'storage-migration-' . bin2hex( random_bytes( 4 ) ),
					(int) $users['admin'],
					'published',
					'public'
				);
				$attachment = wp_insert_attachment(
					array(
						'post_mime_type' => 'application/pdf',
						'post_title'     => 'Storage migration fixture',
						'post_status'    => 'inherit',
					),
					$source_file,
					0,
					true
				);
				filecmd_assert( ! is_wp_error( $attachment ) && is_int( $attachment ) && $attachment > 0, 'Storage migration attachment could not be created.' );
				$attachment_id = $attachment;
				update_post_meta( $attachment_id, '_wp_attached_file', $source_file );
				$attached_file = get_attached_file( $attachment_id );
				filecmd_assert(
					is_string( $attached_file )
					&& hash_equals( $source_file, $attached_file )
					&& is_file( $source_file ),
					'Storage migration attachment does not resolve to its owned source PDF.'
				);

				$expected_metadata = (string) wp_json_encode(
					array(
						'migration_storage_rehearsal' => $case_name,
					)
				);
				$version_id        = filecmd_version(
					$item_id,
					(int) $users['admin'],
					'source.pdf',
					(string) $attachment_id,
					null,
					array(
						'source_type'      => 'media_library_id',
						'source_value'     => (string) $attachment_id,
						'source_metadata'  => $expected_metadata,
						'is_primary'       => 1,
						'readiness_status' => 'ready',
					)
				);
				$item_before       = filecmd_row( filecmd_table( 'items' ), $item_id );
				$version_before    = filecmd_row( $versions_table, $version_id );
				filecmd_assert(
					'published' === (string) $item_before['status']
					&& 'public' === (string) $item_before['visibility']
					&& (int) $users['admin'] === (int) $item_before['author_id']
					&& 1 === (int) $item_before['content_revision']
					&& $item_id === (int) $version_before['item_id']
					&& 1 === (int) $version_before['is_primary']
					&& 'ready' === (string) $version_before['readiness_status']
					&& $expected_metadata === (string) $version_before['source_metadata'],
					'Storage migration fixture did not start from its exact published primary version.'
				);
				$preserved_source_hash = (string) $version_before['source_hash'];

				$proxy = new Filecmd_Storage_Migration_Wpdb_Proxy( $actual_wpdb, $versions_table, $version_id, $mode );
				$proxy->start_migration();
				$filter_state['migration_started'] = true;
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Route only this migration call through its one-shot observer over the real database.
				$wpdb = $proxy;
				try {
					$report = Free_Library_Migration_Storage::migrate_all_media_to_custom_storage( false, false );
				} finally {
					$filter_state['migration_started'] = false;
					// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the runner-owned connection immediately after the migration call.
					$wpdb = $actual_wpdb;
				}
				$case_evidence = $proxy->evidence();

				filecmd_assert( is_array( $report ), 'Storage migration returned no bounded report.' );
				filecmd_assert(
					true === $case_evidence['preflight_before_storage']
					&& 1 === $case_evidence['target_update_attempts'],
					'Storage migration did not prove both image schemas before storage initialization and one target update.'
				);
				filecmd_assert(
					false === Free_Library_Transaction_State::is_active( $actual_wpdb ),
					'Storage migration left an implicit transaction active.'
				);

				$items_markers   = Free_Library_Image_Marker_Schema::present_columns( 'items' );
				$authors_markers = Free_Library_Image_Marker_Schema::present_columns( 'authors' );
				filecmd_assert(
					is_array( $items_markers ) && array() === $items_markers
					&& is_array( $authors_markers ) && array() === $authors_markers,
					'Storage migration recreated an absent image-marker column.'
				);

				$item_after = filecmd_row( filecmd_table( 'items' ), $item_id );
				filecmd_assert(
					(int) $users['admin'] === (int) $item_after['author_id']
					&& (int) $item_before['content_revision'] === (int) $item_after['content_revision'],
					'Storage migration changed the item owner or content revision.'
				);
				$version_after = filecmd_storage_migration_observe_version( $observer, $versions_table, $version_id );
				filecmd_assert(
					'ready' === (string) $version_after['readiness_status']
					&& $expected_metadata === (string) $version_after['source_metadata']
					&& $preserved_source_hash === (string) $version_after['source_hash'],
					'Storage migration changed version readiness or source provenance.'
				);

				$storage             = new Free_Library_Local_Storage( false );
				$attached_file_after = get_attached_file( $attachment_id );
				$original_retained   = is_file( $source_file )
					&& is_string( hash_file( 'sha256', $source_file ) )
					&& hash_equals( $source_hash, (string) hash_file( 'sha256', $source_file ) )
					&& get_post( $attachment_id ) instanceof WP_Post
					&& is_string( $attached_file_after )
					&& hash_equals( $source_file, $attached_file_after );
				filecmd_assert( $original_retained, 'Storage migration removed or changed the original attachment.' );
				filecmd_assert( 0 === (int) ( $report['cleanup_completed'] ?? -1 ), 'Storage migration completed forbidden original cleanup.' );

				$report_errors     = is_array( $report['errors'] ?? null ) ? $report['errors'] : array();
				$destination_error = false;
				foreach ( $report_errors as $error ) {
					if ( is_array( $error )
						&& 'destination_reference_uncertain' === ( $error['code'] ?? null )
						&& hash_equals( (string) $version_id, (string) ( $error['record_id'] ?? 0 ) )
					) {
						$destination_error = true;
					}
				}

				$canonical_readback  = false;
				$copy_verified       = false;
				$unused_copy_cleaned = false;
				$uncertain_reference = false;
				if ( in_array( $mode, array( 'normal_success', 'false_applied_read_unknown', 'one_applied_read_unknown' ), true ) ) {
					$canonical_readback = 'local_file' === (string) $version_after['source_type']
						&& is_string( $version_after['source_value'] )
						&& '' !== (string) $version_after['source_value']
						&& $version_after['source_value'] === $case_evidence['attempted_source_value'];
					filecmd_assert( $canonical_readback, 'Independent storage migration readback did not observe the returned canonical source.' );
					$copy_path     = $storage->get_path( (string) $version_after['source_value'] );
					$copy_hash     = is_string( $copy_path ) && '' !== $copy_path && is_file( $copy_path ) ? hash_file( 'sha256', $copy_path ) : false;
					$copy_verified = is_string( $copy_hash ) && hash_equals( $source_hash, $copy_hash );
					filecmd_assert( $copy_verified, 'Canonical storage copy does not match the original PDF bytes.' );
					if ( 'normal_success' === $mode ) {
						filecmd_assert(
							1 === (int) ( $report['migrated'] ?? -1 )
							&& 0 === (int) ( $report['failed'] ?? -1 )
							&& 1 === $case_evidence['actual_write_count']
							&& 0 === $case_evidence['fault_hit'],
							'Normal storage migration did not complete as one verified write.'
						);
					} else {
						$uncertain_rows      = $report['local_reference_uncertain'] ?? null;
						$uncertain_reference = array(
							array(
								'record_id' => $version_id,
								'reference' => (string) $version_after['source_value'],
							),
						) === $uncertain_rows;
						filecmd_assert(
							0 === (int) ( $report['migrated'] ?? -1 )
							&& 1 === (int) ( $report['failed'] ?? -1 )
							&& (int) ( $report['cleanup_pending'] ?? 0 ) >= 1
							&& 1 === $case_evidence['actual_write_count']
							&& 1 === $case_evidence['fault_hit']
							&& $uncertain_reference
							&& $destination_error,
							'Unknown storage post-read did not retain and report the exact uncertain reference.'
						);
						filecmd_assert( 'media_library_id' !== (string) $version_after['source_type'], 'Unknown storage post-read lost the applied canonical reference.' );
						filecmd_assert( $original_retained && $copy_verified, 'Unknown storage post-read did not retain both file copies.' );
					}
				} else {
					$canonical_readback = 'media_library_id' === (string) $version_after['source_type']
					&& (string) $attachment_id === (string) $version_after['source_value'];
					filecmd_assert(
						$canonical_readback
						&& 0 === (int) ( $report['migrated'] ?? -1 )
						&& 1 === (int) ( $report['failed'] ?? -1 )
						&& 0 === $case_evidence['actual_write_count']
						&& 0 === $case_evidence['fault_hit'],
						'False-unapplied control did not retain the original version reference.'
					);
					$attempted_reference = $case_evidence['attempted_source_value'];
					filecmd_assert( is_string( $attempted_reference ) && '' !== $attempted_reference, 'False-unapplied control did not capture its attempted destination.' );
					$unused_copy_cleaned = '' === $storage->get_path( $attempted_reference );
					filecmd_assert( $unused_copy_cleaned, 'False-unapplied control left an unreferenced destination copy.' );
				}

				$case_results[ $case_name ] = array(
					'actual_write_count'              => $case_evidence['actual_write_count'],
					'canonical_readback'              => $canonical_readback,
					'copy_verified'                   => $copy_verified,
					'destination_reference_uncertain' => $destination_error,
					'fault_hit'                       => $case_evidence['fault_hit'],
					'failed'                          => (int) ( $report['failed'] ?? -1 ),
					'local_reference_uncertain'       => $uncertain_reference,
					'migrated'                        => (int) ( $report['migrated'] ?? -1 ),
					'original_retained'               => $original_retained,
					'preflight_before_copy'           => $case_evidence['preflight_before_storage'],
					'unused_copy_cleaned'             => $unused_copy_cleaned,
					'version_metadata_preserved'      => true,
				);
			} finally {
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Keep cleanup on the runner-owned real connection.
				$wpdb                              = $actual_wpdb;
				$filter_state['migration_started'] = false;
				if ( $version_id > 0 ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Remove only this fixture-owned version before the next fixed migration case.
					$deleted = $actual_wpdb->delete( $versions_table, array( 'id' => $version_id ), array( '%d' ) );
					filecmd_assert( 1 === $deleted, 'Storage migration fixture version cleanup failed.' );
				}
			}
		}

		filecmd_assert(
			false === Free_Library_Transaction_State::is_active( $actual_wpdb ),
			'Storage migration rehearsal ended with an active transaction.'
		);
		$result = array(
			'case_count' => count( $case_results ),
			'cases'      => $case_results,
		);
	} finally {
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the runner-owned connection on every exit.
		$wpdb                              = $actual_wpdb;
		$filter_state['migration_started'] = false;
		if ( $observer instanceof wpdb ) {
			$observer->close();
		}
		if ( $upload_dir_filter instanceof Closure ) {
			remove_filter( 'upload_dir', $upload_dir_filter, 10 );
		}
		if ( $private_root_filter instanceof Closure ) {
			remove_filter( 'free_library_private_media_root', $private_root_filter, 10 );
		}
		wp_set_current_user( $previous_user_id );
		filecmd_storage_migration_remove_owned_root( $root );
	}

	filecmd_assert( $wpdb === $actual_wpdb && get_current_user_id() === $previous_user_id, 'Storage migration rehearsal did not restore WordPress globals.' );
	filecmd_assert(
		false === has_filter( 'upload_dir', $upload_dir_filter )
		&& false === has_filter( 'free_library_private_media_root', $private_root_filter ),
		'Storage migration rehearsal left an owned filter installed.'
	);
	return $result;
}

/**
 * Read one committed version row through the independent observer connection.
 *
 * @param wpdb   $observer      Independent database connection.
 * @param string $versions_table Fixed canonical versions table.
 * @param int    $version_id    Seeded version identifier.
 * @return array<string,mixed> Committed row.
 */
function filecmd_storage_migration_observe_version( wpdb $observer, string $versions_table, int $version_id ): array {
	$query = $observer->prepare( 'SELECT * FROM %i WHERE id = %d', $versions_table, $version_id );
	filecmd_assert( is_string( $query ) && '' !== $query, 'Storage migration observer query could not be prepared.' );
	// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Independently read only the one fixture-owned committed version.
	$row = $observer->get_row( $query, ARRAY_A );
	filecmd_assert( is_array( $row ) && '' === (string) $observer->last_error, 'Storage migration committed version readback failed.' );
	return $row;
}

/**
 * Remove only the unique filesystem root created by this rehearsal.
 *
 * @param string $root Unique mode-0700 fixture root under /tmp.
 */
function filecmd_storage_migration_remove_owned_root( string $root ): void {
	if ( ! is_dir( $root ) || is_link( $root ) || 1 !== preg_match( '#\A/tmp/fl-storage-migration-[a-f0-9]{16}(?:/[^/]+)*\z#', $root ) ) {
		return;
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_scandir -- Walk only the new, unique fixture root owned by this rehearsal.
	$entries = scandir( $root );
	if ( ! is_array( $entries ) ) {
		return;
	}
	foreach ( $entries as $entry ) {
		if ( '.' === $entry || '..' === $entry ) {
			continue;
		}
		$path = $root . '/' . $entry;
		if ( is_dir( $path ) && ! is_link( $path ) ) {
			filecmd_storage_migration_remove_owned_root( $path );
		} elseif ( is_file( $path ) || is_link( $path ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink,WordPress.PHP.NoSilencedErrors.Discouraged -- Remove only an owned file or symlink; cleanup must not replace a fixture failure.
			@unlink( $path );
		}
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir,WordPress.PHP.NoSilencedErrors.Discouraged -- Remove only the empty owned fixture directory; cleanup must not replace a fixture failure.
	@rmdir( $root );
}
