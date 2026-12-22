<?php
/**
 * WP-CLI commands for server-folder sources and their scans.
 *
 * `wp free-library sources add-folder|list|scan|status|cancel` composes protected
 * source services lazily and refuses every operation until schema 13 is
 * installed and verified.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Server-folder sources: register a folder, scan it and watch the scan and the
 * analysis of its files that follows.
 */
final class Free_Library_Sources_CLI {
	const DEFAULT_BATCH_LIMIT = 100;
	const STATUS_LIMIT        = 10;
	const OPEN_LIMIT          = 100;
	const CANCEL_ATTEMPTS     = 3;

	/**
	 * Optional precomposed roots reader.
	 *
	 * @var Free_Library_Source_Roots_Reader|null
	 */
	private $roots_reader;

	/**
	 * Optional precomposed source registry.
	 *
	 * @var object|null
	 */
	private $source_registry;

	/**
	 * Optional precomposed scan store.
	 *
	 * @var object|null
	 */
	private $scan_store;

	/**
	 * Optional precomposed durable job store.
	 *
	 * @var object|null
	 */
	private $job_store;

	/**
	 * Optional precomposed object analysis store.
	 *
	 * @var object|null
	 */
	private $analysis_store;

	/**
	 * Optional precomposed proposal store.
	 *
	 * @var object|null
	 */
	private $proposal_store;

	/**
	 * Optional clock returning Unix seconds.
	 *
	 * @var callable|null
	 */
	private $clock;

	/**
	 * Optional sleeper receiving seconds.
	 *
	 * @var callable|null
	 */
	private $sleeper;

	/**
	 * Optional wake callback.
	 *
	 * @var callable|null
	 */
	private $wake;

	/**
	 * Capture optional precomposed command ports.
	 *
	 * @param Free_Library_Source_Roots_Reader|null $roots_reader    Roots reader override.
	 * @param object|null                           $source_registry Source registry override.
	 * @param object|null                           $scan_store      Scan store override.
	 * @param object|null                           $job_store       Durable job store override.
	 * @param callable|null                         $clock           Unix-seconds clock override.
	 * @param callable|null                         $sleeper         Sleeper override.
	 * @param callable|null                         $wake            Wake callback override.
	 * @param object|null                           $analysis_store  Object analysis store override.
	 * @param object|null                           $proposal_store  Proposal store override.
	 */
	public function __construct( ?Free_Library_Source_Roots_Reader $roots_reader = null, ?object $source_registry = null, ?object $scan_store = null, ?object $job_store = null, ?callable $clock = null, ?callable $sleeper = null, ?callable $wake = null, ?object $analysis_store = null, ?object $proposal_store = null ) {
		$this->roots_reader    = $roots_reader;
		$this->source_registry = $source_registry;
		$this->scan_store      = $scan_store;
		$this->job_store       = $job_store;
		$this->clock           = $clock;
		$this->sleeper         = $sleeper;
		$this->wake            = $wake;
		$this->analysis_store  = $analysis_store;
		$this->proposal_store  = $proposal_store;
	}

	/**
	 * Add one server-folder source under a configured root alias.
	 *
	 * ## OPTIONS
	 *
	 * --alias=<alias>
	 * : Configured root alias.
	 *
	 * [--folder=<path>]
	 * : Optional folder locator beneath the root; omit for the whole root.
	 *
	 * --label=<label>
	 * : Display label for the source.
	 *
	 * ## EXAMPLES
	 *
	 *     wp --user=admin free-library sources add-folder --alias=books --folder=library --label="Library"
	 *
	 * @param array<int,string>   $args       Positional arguments, which must be empty.
	 * @param array<string,mixed> $assoc_args Named arguments.
	 * @return void
	 * @subcommand add-folder
	 */
	public function add_folder( $args, $assoc_args ): void {
		if ( array() !== $args || ! array_key_exists( 'alias', $assoc_args ) || ! array_key_exists( 'label', $assoc_args ) || array() !== array_diff( array_keys( $assoc_args ), array( 'alias', 'folder', 'label' ) ) || ! is_string( $assoc_args['alias'] ) || ! is_string( $assoc_args['label'] ) || ( array_key_exists( 'folder', $assoc_args ) && ! is_string( $assoc_args['folder'] ) ) ) {
			WP_CLI::error( 'Usage: wp free-library sources add-folder --alias=<alias> [--folder=<path>] --label=<label>.' );
			return;
		}
		$alias  = $assoc_args['alias'];
		$label  = $assoc_args['label'];
		$folder = array_key_exists( 'folder', $assoc_args ) ? $assoc_args['folder'] : null;
		if ( ! Free_Library_Source_Roots_Reader::valid_alias( $alias ) || '' === trim( $label ) || trim( $label ) !== $label || ( null !== $folder && ! Free_Library_Local_Mount_Allowlist::valid_locator( $folder ) ) ) {
			WP_CLI::error( 'The source alias, label or folder is invalid.' );
			return;
		}
		if ( ! $this->require_schema() ) {
			return;
		}
		$actor = $this->require_user( true );
		if ( null === $actor ) {
			return;
		}
		$reader   = $this->roots_reader();
		$accepted = $reader->accepted_roots();
		if ( ! isset( $accepted[ $alias ] ) ) {
			$refusal = null;
			foreach ( $reader->refused_roots() as $entry ) {
				if ( $alias === $entry['alias'] ) {
					$refusal = $entry['reason'];
					break;
				}
			}
			if ( null !== $refusal ) {
				WP_CLI::error( 'Root alias ' . $alias . ' is refused (' . $refusal . ').' );
				return;
			}
			if ( array() === $accepted ) {
				WP_CLI::error( 'No source roots are configured. Define CARLINA_LIBRARY_SOURCE_ROOTS in wp-config.php first.' );
				return;
			}
			WP_CLI::error( 'Root alias ' . $alias . ' is not configured in CARLINA_LIBRARY_SOURCE_ROOTS.' );
			return;
		}
		if ( ! class_exists( 'Free_Library_Source_Composition', false ) ) {
			require_once __DIR__ . '/core/class-free-library-source-composition.php';
		}
		$allowlist = Free_Library_Source_Composition::allowlist( $reader );
		$resolved  = $allowlist->resolve_directory( $alias, $folder );
		if ( 'ok' !== ( $resolved['state'] ?? null ) || 'accepted' !== ( $resolved['reason_code'] ?? null ) ) {
			$reason = is_string( $resolved['reason_code'] ?? null ) ? $resolved['reason_code'] : 'not_ready';
			WP_CLI::error( 'The folder could not be resolved (' . $reason . ').' );
			return;
		}
		if ( $allowlist->in_nextcloud_data_directory( $alias, $folder ) ) {
			WP_CLI::error( 'The folder is inside a Nextcloud data directory (nextcloud_data_directory). Its files can only be read through Nextcloud.' );
			return;
		}
		$registry      = $this->source_registry();
		$configuration = null === $folder ? array( 'mount_alias' => $alias ) : array(
			'mount_alias' => $alias,
			'folder'      => $folder,
		);
		$overlap       = $this->overlapping_source( $registry, $allowlist, $configuration );
		if ( null === $overlap ) {
			WP_CLI::error( 'The registered sources could not all be read, so an overlap cannot be ruled out.' );
			return;
		}
		if ( '' !== $overlap ) {
			WP_CLI::error( 'The folder overlaps the source ' . $overlap . '. A file can belong to one source only.' );
			return;
		}
		try {
			$result = $registry->create(
				array(
					'schema_version' => 1,
					'actor'          => $actor,
					'source_type'    => 'local_mount',
					'label'          => $label,
					'enabled'        => true,
					'configuration'  => $configuration,
					'credential'     => null,
				)
			);
		} catch ( Throwable $exception ) {
			$result = null;
		}
		if ( ! is_array( $result ) || 'ok' !== ( $result['state'] ?? null ) || ! isset( $result['source']['source_id'] ) || ! is_string( $result['source']['source_id'] ) ) {
			$reason = is_array( $result ) && is_string( $result['reason_code'] ?? null ) ? $result['reason_code'] : 'unavailable';
			WP_CLI::error( 'The source could not be created (' . $reason . ').' );
			return;
		}
		WP_CLI::line( $result['source']['source_id'] );
	}

	/**
	 * List configured roots and registered sources.
	 *
	 * ## EXAMPLES
	 *
	 *     wp free-library sources list
	 *
	 * @param array<int,string>   $args       Positional arguments, which must be empty.
	 * @param array<string,mixed> $assoc_args Named arguments, which must be empty.
	 * @return void
	 */
	public function list( $args, $assoc_args ): void {
		if ( array() !== $args || array() !== $assoc_args ) {
			WP_CLI::error( 'Usage: wp free-library sources list' );
			return;
		}
		if ( ! $this->require_schema() ) {
			return;
		}
		$reader   = $this->roots_reader();
		$registry = $this->source_registry();
		try {
			$result = $registry->list_sources( array( 'schema_version' => 1 ) );
		} catch ( Throwable $exception ) {
			$result = null;
		}
		if ( ! is_array( $result ) || 'ok' !== ( $result['state'] ?? null ) || ! is_array( $result['sources'] ?? null ) ) {
			$reason = is_array( $result ) && is_string( $result['reason_code'] ?? null ) ? $result['reason_code'] : 'unavailable';
			WP_CLI::error( 'The source list could not be read (' . $reason . ').' );
			return;
		}
		$roots = array();
		foreach ( array_keys( $reader->accepted_roots() ) as $alias ) {
			$roots[] = array(
				'alias'  => $alias,
				'status' => 'accepted',
				'reason' => 'accepted',
			);
		}
		foreach ( $reader->refused_roots() as $entry ) {
			$roots[] = array(
				'alias'  => $entry['alias'],
				'status' => 'refused',
				'reason' => $entry['reason'],
			);
		}
		if ( ! class_exists( 'Free_Library_Source_Composition', false ) ) {
			require_once __DIR__ . '/core/class-free-library-source-composition.php';
		}
		$allowlist = Free_Library_Source_Composition::allowlist( $reader );
		$sources   = array();
		foreach ( $result['sources'] as $source ) {
			if ( ! is_array( $source ) ) {
				continue;
			}
			$readiness = is_array( $source['readiness'] ?? null ) ? $source['readiness'] : array();
			if ( 'local_mount' === ( $source['source_type'] ?? null ) ) {
				$readiness = $this->live_readiness( $registry, $allowlist, $source );
			}
			$sources[] = array(
				'source_id'                => $source['source_id'] ?? null,
				'source_type'              => $source['source_type'] ?? null,
				'label'                    => $source['label'] ?? null,
				'enabled'                  => $source['enabled'] ?? null,
				'configuration_generation' => $source['configuration_generation'] ?? null,
				'readiness'                => array(
					'state'       => $readiness['state'] ?? null,
					'reason_code' => $readiness['reason_code'] ?? null,
				),
			);
		}
		WP_CLI::line(
			(string) wp_json_encode(
				array(
					'schema_version' => 1,
					'roots'          => $roots,
					'sources'        => $sources,
				),
				JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
			)
		);
	}

	/**
	 * Start a discovery scan for one source, or join the one in progress. An open
	 * scan whose background job is gone is ended first, and a new one starts.
	 * A completed scan is followed by the analysis of the files it found.
	 *
	 * ## OPTIONS
	 *
	 * <source-id>
	 * : Source UUID.
	 *
	 * ## EXAMPLES
	 *
	 *     wp --user=admin free-library sources scan 123e4567-e89b-42d3-a456-426614174000
	 *
	 * @param array<int,string>   $args       Positional arguments.
	 * @param array<string,mixed> $assoc_args Named arguments, which must be empty.
	 * @return void
	 */
	public function scan( $args, $assoc_args ): void {
		if ( 1 !== count( $args ) || array() !== $assoc_args ) {
			WP_CLI::error( 'Usage: wp free-library sources scan <source-id>.' );
			return;
		}
		$source_uuid = $args[0];
		if ( 1 !== preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $source_uuid ) ) {
			WP_CLI::error( 'The source id must be a lowercase source UUID.' );
			return;
		}
		if ( ! $this->require_schema() ) {
			return;
		}
		$actor = $this->require_user( false );
		if ( null === $actor ) {
			return;
		}
		$registry = $this->source_registry();
		try {
			$result = $registry->read_configuration(
				array(
					'schema_version' => 1,
					'source_id'      => $source_uuid,
				)
			);
		} catch ( Throwable $exception ) {
			$result = null;
		}
		if ( ! is_array( $result ) || 'ok' !== ( $result['state'] ?? null ) || ! is_array( $result['source'] ?? null ) || ! is_array( $result['configuration'] ?? null ) ) {
			$reason = is_array( $result ) && is_string( $result['reason_code'] ?? null ) ? $result['reason_code'] : 'unavailable';
			WP_CLI::error( 'The source could not be read (' . $reason . ').' );
			return;
		}
		$source = $result['source'];
		if ( 'local_mount' !== ( $source['source_type'] ?? null ) ) {
			WP_CLI::error( 'Only local_mount sources can be scanned by this command.' );
			return;
		}
		if ( true !== ( $source['enabled'] ?? null ) ) {
			WP_CLI::error( 'The source is disabled.' );
			return;
		}
		$generation    = $source['configuration_generation'] ?? null;
		$configuration = $result['configuration'];
		$config_keys   = array_keys( $configuration );
		sort( $config_keys, SORT_STRING );
		if ( ! is_int( $generation ) || $generation < 1 || ( array( 'mount_alias' ) !== $config_keys && array( 'folder', 'mount_alias' ) !== $config_keys ) || ! Free_Library_Source_Roots_Reader::valid_alias( $configuration['mount_alias'] ?? null ) ) {
			WP_CLI::error( 'The source configuration is invalid.' );
			return;
		}
		$folder = null;
		if ( array( 'folder', 'mount_alias' ) === $config_keys ) {
			if ( ! Free_Library_Local_Mount_Allowlist::valid_locator( $configuration['folder'] ?? null ) ) {
				WP_CLI::error( 'The source configuration is invalid.' );
				return;
			}
			$folder = $configuration['folder'];
		}
		$scan_store = $this->scan_store();
		if ( null === $scan_store ) {
			WP_CLI::error( 'The scan store could not be composed.' );
			return;
		}
		$open = $this->open_sessions( $scan_store, $source_uuid );
		if ( null === $open ) {
			return;
		}
		$job_store = $this->job_store();
		if ( null === $job_store ) {
			WP_CLI::error( 'The durable job store could not be composed.' );
			return;
		}
		if ( array() !== $open ) {
			$running = $this->has_discovery_job( $job_store, $source_uuid );
			if ( null === $running ) {
				WP_CLI::error( 'The background jobs could not be read.' );
				return;
			}
			if ( ! $running && null === $this->end_open_sessions( $scan_store, $source_uuid, $actor ) ) {
				return;
			}
			$joined = null;
			foreach ( $running ? $open : array() as $session ) {
				if ( 'active' === $session['lifecycle_state'] ) {
					$joined = $session['scan_ref'];
					break;
				}
				if ( $generation === $session['source_configuration_generation'] ) {
					$joined = $session['scan_ref'];
				}
			}
			if ( null !== $joined ) {
				$this->wake_runner();
				WP_CLI::line( $joined );
				return;
			}
		}
		try {
			$history = $scan_store->source_sessions(
				array(
					'schema_version' => 1,
					'source_uuid'    => $source_uuid,
					'limit'          => 1,
				)
			);
		} catch ( Throwable $exception ) {
			$history = null;
		}
		if ( ! is_array( $history ) || 'ok' !== ( $history['state'] ?? null ) ) {
			$reason = is_array( $history ) && is_string( $history['reason_code'] ?? null ) ? $history['reason_code'] : 'unavailable';
			WP_CLI::error( 'The scan history could not be read (' . $reason . ').' );
			return;
		}
		if ( is_string( $history['latest_completed_at'] ?? null ) ) {
			$ended = strtotime( $history['latest_completed_at'] . ' UTC' );
			$now   = (int) call_user_func( $this->clock_port() );
			if ( false !== $ended && $now <= $ended ) {
				$wait = min( 1, max( 0, $ended - $now + 1 ) );
				if ( $wait > 0 ) {
					call_user_func( $this->sleeper_port(), $wait );
				}
			}
		}
		if ( ! class_exists( 'Free_Library_Local_Mount_Scan_Enumerator', false ) ) {
			require_once __DIR__ . '/core/class-free-library-local-mount-scan-enumerator.php';
		}
		$scan_ref = 'scan_v1_' . rtrim( strtr( base64_encode( random_bytes( 12 ) ), '+/', '-_' ), '=' );
		try {
			$created = $scan_store->create_session(
				array(
					'schema_version'                  => 1,
					'scan_ref'                        => $scan_ref,
					'source_uuid'                     => $source_uuid,
					'source_configuration_generation' => $generation,
					'traversal_contract_version'      => 2,
					'traversal_policy_fingerprint'    => Free_Library_Local_Mount_Scan_Enumerator::traversal_policy_fingerprint( $folder ),
					'initial_cursor'                  => Free_Library_Local_Mount_Scan_Enumerator::initial_cursor( $folder ),
					'actor'                           => $actor,
				)
			);
		} catch ( Throwable $exception ) {
			$created = null;
		}
		if ( ! is_array( $created ) || 'ok' !== ( $created['state'] ?? null ) || ! isset( $created['session']['scan_ref'] ) || ! is_string( $created['session']['scan_ref'] ) ) {
			$reason = is_array( $created ) && is_string( $created['reason_code'] ?? null ) ? $created['reason_code'] : 'unavailable';
			WP_CLI::error( 'The scan session could not be created (' . $reason . ').' );
			return;
		}
		$this->start_scan( $job_store, $source_uuid, $generation, $created['session']['scan_ref'] );
	}

	/**
	 * Cancel every open scan of one source, so a new one can start.
	 *
	 * ## OPTIONS
	 *
	 * <source-id>
	 * : Source UUID.
	 *
	 * ## EXAMPLES
	 *
	 *     wp --user=admin free-library sources cancel 123e4567-e89b-42d3-a456-426614174000
	 *
	 * @param array<int,string>   $args       Positional arguments.
	 * @param array<string,mixed> $assoc_args Named arguments, which must be empty.
	 * @return void
	 */
	public function cancel( $args, $assoc_args ): void {
		if ( 1 !== count( $args ) || array() !== $assoc_args ) {
			WP_CLI::error( 'Usage: wp free-library sources cancel <source-id>.' );
			return;
		}
		$source_uuid = $args[0];
		if ( 1 !== preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $source_uuid ) ) {
			WP_CLI::error( 'The source id must be a lowercase source UUID.' );
			return;
		}
		if ( ! $this->require_schema() ) {
			return;
		}
		$actor = $this->require_user( false );
		if ( null === $actor ) {
			return;
		}
		$scan_store = $this->scan_store();
		if ( null === $scan_store ) {
			WP_CLI::error( 'The scan store could not be composed.' );
			return;
		}
		$ended = $this->end_open_sessions( $scan_store, $source_uuid, $actor );
		if ( null !== $ended ) {
			WP_CLI::line( array() === $ended ? 'No open scan.' : implode( "\n", $ended ) );
		}
	}

	/**
	 * Print the latest sessions of one source and how far its analysis is.
	 *
	 * ## OPTIONS
	 *
	 * <source-id>
	 * : Source UUID.
	 *
	 * ## EXAMPLES
	 *
	 *     wp free-library sources status 123e4567-e89b-42d3-a456-426614174000
	 *
	 * @param array<int,string>   $args       Positional arguments.
	 * @param array<string,mixed> $assoc_args Named arguments, which must be empty.
	 * @return void
	 */
	public function status( $args, $assoc_args ): void {
		if ( 1 !== count( $args ) || array() !== $assoc_args ) {
			WP_CLI::error( 'Usage: wp free-library sources status <source-id>.' );
			return;
		}
		$source_uuid = $args[0];
		if ( 1 !== preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $source_uuid ) ) {
			WP_CLI::error( 'The source id must be a lowercase source UUID.' );
			return;
		}
		if ( ! $this->require_schema() ) {
			return;
		}
		$scan_store = $this->scan_store();
		if ( null === $scan_store ) {
			WP_CLI::error( 'The scan store could not be composed.' );
			return;
		}
		try {
			$result = $scan_store->source_sessions(
				array(
					'schema_version' => 1,
					'source_uuid'    => $source_uuid,
					'limit'          => self::STATUS_LIMIT,
				)
			);
		} catch ( Throwable $exception ) {
			$result = null;
		}
		if ( ! is_array( $result ) || 'ok' !== ( $result['state'] ?? null ) || ! is_array( $result['sessions'] ?? null ) ) {
			$reason = is_array( $result ) && is_string( $result['reason_code'] ?? null ) ? $result['reason_code'] : 'unavailable';
			WP_CLI::error( 'The scan status could not be read (' . $reason . ').' );
			return;
		}
		$sessions = array();
		foreach ( $result['sessions'] as $session ) {
			if ( ! is_array( $session ) ) {
				continue;
			}
			$sessions[] = array(
				'scan_ref'                        => $session['scan_ref'] ?? null,
				'source_configuration_generation' => $session['source_configuration_generation'] ?? null,
				'lifecycle_state'                 => $session['lifecycle_state'] ?? null,
				'revision'                        => $session['revision'] ?? null,
				'counts'                          => $session['counts'] ?? null,
				'created_at'                      => $session['created_at'] ?? null,
				'updated_at'                      => $session['updated_at'] ?? null,
				'completed_at'                    => $session['completed_at'] ?? null,
			);
		}
		$analysis_store = $this->analysis_store();
		if ( null === $analysis_store ) {
			WP_CLI::error( 'The analysis store could not be composed.' );
			return;
		}
		try {
			$counted = $analysis_store->counts(
				array(
					'schema_version' => 1,
					'source_uuid'    => $source_uuid,
				)
			);
		} catch ( Throwable $exception ) {
			$counted = null;
		}
		if ( ! is_array( $counted ) || 'ok' !== ( $counted['state'] ?? null ) || ! is_array( $counted['counts'] ?? null ) ) {
			$reason = is_array( $counted ) && is_string( $counted['reason_code'] ?? null ) ? $counted['reason_code'] : 'unavailable';
			WP_CLI::error( 'The analysis counts could not be read (' . $reason . ').' );
			return;
		}
		$proposal_store = $this->proposal_store();
		if ( null === $proposal_store ) {
			WP_CLI::error( 'The proposal store could not be composed.' );
			return;
		}
		try {
			$proposed = $proposal_store->counts(
				array(
					'schema_version' => 1,
					'source_uuid'    => $source_uuid,
				)
			);
		} catch ( Throwable $exception ) {
			$proposed = null;
		}
		if ( ! is_array( $proposed ) || 'ok' !== ( $proposed['state'] ?? null ) || ! is_array( $proposed['counts'] ?? null ) ) {
			$reason = is_array( $proposed ) && is_string( $proposed['reason_code'] ?? null ) ? $proposed['reason_code'] : 'unavailable';
			WP_CLI::error( 'The proposal counts could not be read (' . $reason . ').' );
			return;
		}
		WP_CLI::line(
			(string) wp_json_encode(
				array(
					'schema_version' => 1,
					'source_id'      => $source_uuid,
					'sessions'       => $sessions,
					'analysis'       => $counted['counts'],
					'proposals'      => $proposed['counts'],
				),
				JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
			)
		);
	}

	/**
	 * End every open session of one source, or report the error.
	 *
	 * @param object $scan_store  Scan store port.
	 * @param string $source_uuid Source UUID.
	 * @param int    $actor       Acting user.
	 * @return array<int,string>|null Ended scan references, or null after an error.
	 */
	private function end_open_sessions( object $scan_store, string $source_uuid, int $actor ): ?array {
		$ended = array();
		// A slice may move its session between the read and the write: read again.
		for ( $attempt = 0; $attempt <= self::CANCEL_ATTEMPTS; ++$attempt ) {
			$open = $this->open_sessions( $scan_store, $source_uuid );
			if ( null === $open ) {
				return null;
			}
			if ( array() === $open ) {
				return $ended;
			}
			if ( self::CANCEL_ATTEMPTS === $attempt ) {
				break;
			}
			foreach ( $open as $session ) {
				try {
					$failed = $scan_store->fail_session(
						array(
							'schema_version'              => 1,
							'scan_ref'                    => $session['scan_ref'],
							'expected_revision'           => $session['revision'],
							'expected_cursor_fingerprint' => $session['cursor_fingerprint'],
							'actor'                       => $actor,
						)
					);
				} catch ( Throwable $exception ) {
					$failed = null;
				}
				if ( is_array( $failed ) && 'ok' === ( $failed['state'] ?? null ) ) {
					$ended[] = $session['scan_ref'];
				}
			}
		}
		WP_CLI::error( 'A scan is still open. Run the command again.' );
		return null;
	}

	/**
	 * Check whether a background job will continue the source's open scan.
	 *
	 * @param object $job_store   Durable job store port.
	 * @param string $source_uuid Source UUID.
	 * @return bool|null Null when the jobs cannot be read.
	 */
	private function has_discovery_job( object $job_store, string $source_uuid ): ?bool {
		try {
			$pending = $job_store->earliest_pending(
				array(
					'schema_version' => 1,
					'kinds'          => array( 'source_discovery' ),
					'source_id'      => $source_uuid,
				)
			);
		} catch ( Throwable $exception ) {
			return null;
		}
		return is_array( $pending ) && 'ok' === ( $pending['state'] ?? null ) ? null !== $pending['available_at'] : null;
	}

	/**
	 * Read the source's open sessions, oldest first, or report the error.
	 *
	 * @param object $scan_store  Scan store port.
	 * @param string $source_uuid Source UUID.
	 * @return array<int,array<string,mixed>>|null
	 */
	private function open_sessions( object $scan_store, string $source_uuid ): ?array {
		try {
			$result = $scan_store->open_sessions(
				array(
					'schema_version' => 1,
					'source_uuid'    => $source_uuid,
					'limit'          => self::OPEN_LIMIT,
				)
			);
		} catch ( Throwable $exception ) {
			$result = null;
		}
		if ( ! is_array( $result ) || 'ok' !== ( $result['state'] ?? null ) || ! is_array( $result['sessions'] ?? null ) ) {
			$reason = is_array( $result ) && is_string( $result['reason_code'] ?? null ) ? $result['reason_code'] : 'unavailable';
			WP_CLI::error( 'The open scans could not be read (' . $reason . ').' );
			return null;
		}
		return $result['sessions'];
	}

	/**
	 * Enqueue a new scan's first slice, wake the runner and print the scan.
	 *
	 * @param object $job_store   Durable job store port.
	 * @param string $source_uuid Source UUID.
	 * @param int    $generation  Current source generation.
	 * @param string $scan_ref    Prepared scan reference.
	 * @return void
	 */
	private function start_scan( object $job_store, string $source_uuid, int $generation, string $scan_ref ): void {
		if ( ! class_exists( 'Free_Library_Source_Discovery_Job_Handler', false ) ) {
			require_once __DIR__ . '/core/class-free-library-source-discovery-job-handler.php';
		}
		$command = Free_Library_Source_Discovery_Job_Handler::build_command( $source_uuid, $generation, $scan_ref, null, null, self::DEFAULT_BATCH_LIMIT );
		if ( null === $command ) {
			WP_CLI::error( 'The first scan slice command could not be built.' );
			return;
		}
		try {
			$enqueued = $job_store->enqueue( $command );
		} catch ( Throwable $exception ) {
			$enqueued = null;
		}
		if ( ! is_array( $enqueued ) || 'ok' !== ( $enqueued['state'] ?? null ) || 'accepted' !== ( $enqueued['reason_code'] ?? null ) ) {
			$reason = is_array( $enqueued ) && is_string( $enqueued['reason_code'] ?? null ) ? $enqueued['reason_code'] : 'unavailable';
			WP_CLI::error( 'The first scan slice could not be enqueued (' . $reason . ').' );
			return;
		}
		$this->wake_runner();
		WP_CLI::line( $scan_ref );
	}

	/**
	 * Wake the durable job runner. A queued slice stays available without it.
	 *
	 * @return void
	 */
	private function wake_runner(): void {
		try {
			if ( null !== $this->wake ) {
				call_user_func( $this->wake );
				return;
			}
			if ( ! class_exists( 'Free_Library_Durable_Job_Runner', false ) ) {
				require_once __DIR__ . '/core/class-free-library-durable-job-runner.php';
			}
			Free_Library_Durable_Job_Runner::wake();
		} catch ( Throwable $exception ) {
			// The queued slice remains available to the CLI worker.
			return;
		}
	}

	/**
	 * Find a registered server folder that overlaps a new one.
	 *
	 * @param object                             $registry      Source registry port.
	 * @param Free_Library_Local_Mount_Allowlist $allowlist     Allowlist of accepted roots.
	 * @param array<string,mixed>                $configuration New source configuration.
	 * @return string|null Source UUID, an empty string for none, or null when the sources cannot be read.
	 */
	private function overlapping_source( object $registry, Free_Library_Local_Mount_Allowlist $allowlist, array $configuration ): ?string {
		try {
			$listed = $registry->list_sources( array( 'schema_version' => 1 ) );
			if ( 'ok' !== $listed['state'] ) {
				return null;
			}
			foreach ( $listed['sources'] as $source ) {
				if ( 'local_mount' !== $source['source_type'] ) {
					continue;
				}
				$read = $registry->read_configuration(
					array(
						'schema_version' => 1,
						'source_id'      => $source['source_id'],
					)
				);
				if ( 'ok' !== $read['state'] ) {
					return null;
				}
				if ( $allowlist->folders_overlap( $configuration, $read['configuration'] ) ) {
					return $source['source_id'];
				}
			}
			// A full list may leave sources out, and those could overlap too.
			if ( ! class_exists( 'Free_Library_Source_Registry', false ) ) {
				require_once __DIR__ . '/core/class-free-library-source-registry.php';
			}
			if ( count( $listed['sources'] ) >= Free_Library_Source_Registry::MAX_LIST_SOURCES ) {
				return null;
			}
		} catch ( Throwable $exception ) {
			return null;
		}
		return '';
	}

	/**
	 * Check one server folder now: the stored readiness is never refreshed.
	 *
	 * @param object                             $registry  Source registry port.
	 * @param Free_Library_Local_Mount_Allowlist $allowlist Allowlist of accepted roots.
	 * @param array<string,mixed>                $source    Redacted source descriptor.
	 * @return array{state:string|null,reason_code:string|null}
	 */
	private function live_readiness( object $registry, Free_Library_Local_Mount_Allowlist $allowlist, array $source ): array {
		try {
			$result        = $registry->read_configuration(
				array(
					'schema_version' => 1,
					'source_id'      => $source['source_id'],
				)
			);
			$configuration = $result['configuration'];
			$mount         = new Free_Library_Local_Mount_Source( $source['source_id'], $source['label'], $source['enabled'], $source['configuration_generation'], $configuration['mount_alias'], $allowlist, null, array(), $configuration['folder'] ?? null );
			$readiness     = $mount->readiness();
		} catch ( Throwable $exception ) {
			return array(
				'state'       => 'unavailable',
				'reason_code' => 'not_ready',
			);
		}
		return array(
			'state'       => $readiness['state'],
			'reason_code' => $readiness['reason_code'],
		);
	}

	/**
	 * Check the source schema readiness gate.
	 *
	 * @return bool
	 */
	private function require_schema(): bool {
		if ( ! Free_Library_Durable_Job_Runner_Trigger::source_schema_ready() ) {
			WP_CLI::error( 'The source schema is not ready at version 13. Apply it with wp free-library source-schema apply --yes before using source commands.' );
			return false;
		}
		return true;
	}

	/**
	 * Require a current WP-CLI user, optionally with administrator authority.
	 *
	 * @param bool $manage_options Whether manage_options is required.
	 * @return int|null Acting user ID, or null after reporting an error.
	 */
	private function require_user( bool $manage_options ): ?int {
		$actor = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		if ( $actor < 1 ) {
			WP_CLI::error( 'Pass --user naming the acting account.' );
			return null;
		}
		if ( $manage_options && ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) ) {
			WP_CLI::error( 'Only an administrator with manage_options may add a server-folder source.' );
			return null;
		}
		return $actor;
	}

	/**
	 * Resolve the roots reader port.
	 *
	 * @return Free_Library_Source_Roots_Reader
	 */
	private function roots_reader(): Free_Library_Source_Roots_Reader {
		if ( null !== $this->roots_reader ) {
			return $this->roots_reader;
		}
		if ( ! class_exists( 'Free_Library_Source_Composition', false ) ) {
			require_once __DIR__ . '/core/class-free-library-source-composition.php';
		}
		return Free_Library_Source_Composition::roots_reader();
	}

	/**
	 * Resolve the source registry port.
	 *
	 * @return object
	 */
	private function source_registry(): object {
		if ( null !== $this->source_registry ) {
			return $this->source_registry;
		}
		if ( ! class_exists( 'Free_Library_Source_Composition', false ) ) {
			require_once __DIR__ . '/core/class-free-library-source-composition.php';
		}
		return Free_Library_Source_Composition::source_registry();
	}

	/**
	 * Resolve the scan store port.
	 *
	 * @return object|null
	 */
	private function scan_store(): ?object {
		if ( null !== $this->scan_store ) {
			return $this->scan_store;
		}
		if ( ! class_exists( 'Free_Library_Source_Composition', false ) ) {
			require_once __DIR__ . '/core/class-free-library-source-composition.php';
		}
		return Free_Library_Source_Composition::scan_store();
	}

	/**
	 * Resolve the object analysis store port.
	 *
	 * @return object|null
	 */
	private function analysis_store(): ?object {
		if ( null !== $this->analysis_store ) {
			return $this->analysis_store;
		}
		if ( ! class_exists( 'Free_Library_Source_Composition', false ) ) {
			require_once __DIR__ . '/core/class-free-library-source-composition.php';
		}
		return Free_Library_Source_Composition::analysis_store();
	}

	/**
	 * Resolve the proposal store port.
	 *
	 * @return object|null
	 */
	private function proposal_store(): ?object {
		if ( null !== $this->proposal_store ) {
			return $this->proposal_store;
		}
		if ( ! class_exists( 'Free_Library_Source_Composition', false ) ) {
			require_once __DIR__ . '/core/class-free-library-source-composition.php';
		}
		return Free_Library_Source_Composition::proposal_store();
	}

	/**
	 * Resolve the durable job store port.
	 *
	 * @return object|null
	 */
	private function job_store(): ?object {
		if ( null !== $this->job_store ) {
			return $this->job_store;
		}
		if ( ! class_exists( 'Free_Library_Durable_Job_Runner_Trigger', false ) ) {
			require_once __DIR__ . '/core/class-free-library-durable-job-runner-trigger.php';
		}
		return Free_Library_Durable_Job_Runner_Trigger::compose_store();
	}

	/**
	 * Return the injected Unix-seconds clock.
	 *
	 * @return callable
	 */
	private function clock_port(): callable {
		return null === $this->clock ? 'time' : $this->clock;
	}

	/**
	 * Return the injected sleeper.
	 *
	 * @return callable
	 */
	private function sleeper_port(): callable {
		return null === $this->sleeper ? 'sleep' : $this->sleeper;
	}
}
