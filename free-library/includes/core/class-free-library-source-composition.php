<?php
/**
 * Lazy production composition for source discovery, analysis and matching.
 *
 * Every constructor runs only inside an explicit CLI command or durable-job
 * handler factory; normal bootstrap requires this declaration without calling
 * it. The composition owns no global state and builds one dependency graph per
 * worker invocation.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Compose the protected source services used by server-folder discovery, analysis and matching.
 */
final class Free_Library_Source_Composition {
	/** Name of the transient that keeps a source's last answer, before its UUID. */
	const ANSWER_KEY = 'free_library_source_answer_';

	/**
	 * Compose the deployment roots reader from the wp-config constant.
	 *
	 * @return Free_Library_Source_Roots_Reader
	 */
	public static function roots_reader(): Free_Library_Source_Roots_Reader {
		if ( ! class_exists( 'Free_Library_Source_Roots_Reader', false ) ) {
			require_once __DIR__ . '/class-free-library-source-roots-reader.php';
		}
		return Free_Library_Source_Roots_Reader::production();
	}

	/**
	 * Compose the allowlist from accepted deployment roots.
	 *
	 * @param Free_Library_Source_Roots_Reader $reader Roots reader.
	 * @return Free_Library_Local_Mount_Allowlist
	 */
	public static function allowlist( Free_Library_Source_Roots_Reader $reader ): Free_Library_Local_Mount_Allowlist {
		if ( ! class_exists( 'Free_Library_Local_Mount_Allowlist', false ) ) {
			require_once __DIR__ . '/class-free-library-local-mount-allowlist.php';
		}
		return new Free_Library_Local_Mount_Allowlist( $reader->accepted_roots() );
	}

	/**
	 * Compose the immutable source configuration store.
	 *
	 * @return Free_Library_Source_Configuration_Store
	 */
	public static function configuration_store(): Free_Library_Source_Configuration_Store {
		if ( ! class_exists( 'Free_Library_Source_Canonical_JSON', false ) ) {
			require_once __DIR__ . '/class-free-library-source-canonical-json.php';
		}
		if ( ! interface_exists( 'Free_Library_Source_Configuration_Handler', false ) ) {
			require_once __DIR__ . '/interface-free-library-source-configuration-handler.php';
		}
		if ( ! class_exists( 'Free_Library_Local_Mount_Allowlist', false ) ) {
			require_once __DIR__ . '/class-free-library-local-mount-allowlist.php';
		}
		if ( ! class_exists( 'Free_Library_Local_Mount_Configuration_Handler', false ) ) {
			require_once __DIR__ . '/class-free-library-local-mount-configuration-handler.php';
		}
		if ( ! class_exists( 'Free_Library_Catalogue_Configuration_Handler', false ) ) {
			require_once __DIR__ . '/class-free-library-catalogue-configuration-handler.php';
		}
		if ( ! class_exists( 'Free_Library_Source_Configuration_Handler_Registry', false ) ) {
			require_once __DIR__ . '/class-free-library-source-configuration-handler-registry.php';
		}
		if ( ! class_exists( 'Free_Library_Source_Boundary_Storage', false ) ) {
			require_once __DIR__ . '/class-free-library-source-boundary-storage.php';
		}
		if ( ! class_exists( 'Free_Library_Source_Boundary_Migration', false ) ) {
			require_once __DIR__ . '/class-free-library-source-boundary-migration.php';
		}
		if ( ! class_exists( 'Free_Library_Source_Configuration_Store', false ) ) {
			require_once __DIR__ . '/class-free-library-source-configuration-store.php';
		}
		if ( ! class_exists( 'Free_Library_WebDAV_Configuration_Handler', false ) ) {
			require_once __DIR__ . '/class-free-library-webdav-configuration-handler.php';
		}
		if ( ! class_exists( 'Free_Library_S3_Configuration_Handler', false ) ) {
			require_once __DIR__ . '/class-free-library-s3-configuration-handler.php';
		}
		if ( ! class_exists( 'Free_Library_Drive_Configuration_Handler', false ) ) {
			require_once __DIR__ . '/class-free-library-drive-configuration-handler.php';
		}
		$handlers = new Free_Library_Source_Configuration_Handler_Registry( array( new Free_Library_Local_Mount_Configuration_Handler(), new Free_Library_WebDAV_Configuration_Handler(), new Free_Library_S3_Configuration_Handler(), new Free_Library_Drive_Configuration_Handler(), new Free_Library_Catalogue_Configuration_Handler() ) );
		return new Free_Library_Source_Configuration_Store( $handlers );
	}

	/**
	 * Compose the protected source registry.
	 *
	 * @param callable|null $schema_verifier Verifier to use instead of the worker's.
	 * @return Free_Library_Source_Registry
	 */
	public static function source_registry( ?callable $schema_verifier = null ): Free_Library_Source_Registry {
		if ( ! class_exists( 'Free_Library_Source_Secret_Store', false ) ) {
			require_once __DIR__ . '/class-free-library-source-secret-store.php';
		}
		if ( ! class_exists( 'Free_Library_Source_Registry', false ) ) {
			require_once __DIR__ . '/class-free-library-source-registry.php';
		}
		$configuration = self::configuration_store();
		$verifier      = $schema_verifier ?? static function (): array {
			return Free_Library_Source_Boundary_Migration::verify_for_worker();
		};
		$secrets       = new Free_Library_Source_Secret_Store( self::secret_crypto(), null, null, $verifier );
		return new Free_Library_Source_Registry( $configuration, $secrets, null, null, $verifier );
	}

	/**
	 * Compose the encryption of source secrets with the configured key.
	 *
	 * @return Free_Library_Source_Secret_Crypto
	 */
	public static function secret_crypto(): Free_Library_Source_Secret_Crypto {
		if ( ! interface_exists( 'Free_Library_Source_Secret_Key_Provider', false ) ) {
			require_once __DIR__ . '/interface-free-library-source-secret-key-provider.php';
		}
		if ( ! class_exists( 'Free_Library_Source_Secret_Key', false ) ) {
			require_once __DIR__ . '/class-free-library-source-secret-key.php';
		}
		if ( ! class_exists( 'Free_Library_Source_Secret_Crypto', false ) ) {
			require_once __DIR__ . '/class-free-library-source-secret-crypto.php';
		}
		if ( ! class_exists( 'Free_Library_Source_Canonical_JSON', false ) ) {
			require_once __DIR__ . '/class-free-library-source-canonical-json.php';
		}
		return new Free_Library_Source_Secret_Crypto( new Free_Library_Source_Secret_Key() );
	}

	/**
	 * Compose the transport for requests to a source's server.
	 *
	 * @return Free_Library_Source_HTTP_Port
	 */
	public static function http(): Free_Library_Source_HTTP_Port {
		if ( ! class_exists( 'Free_Library_Source_HTTP', false ) ) {
			require_once __DIR__ . '/class-free-library-source-http.php';
		}
		if ( ! class_exists( 'Free_Library_Source_Egress', false ) ) {
			require_once __DIR__ . '/class-free-library-source-egress.php';
		}
		return new Free_Library_Source_HTTP( new Free_Library_Source_Egress() );
	}

	/**
	 * Keep how a source on another server answered a job, so that a screen can say so without asking the server.
	 *
	 * @param string $source_uuid Source UUID.
	 * @param string $answer      Answer of Free_Library_Source_Files::answers(), or `locked` when its password cannot be read.
	 */
	public static function note_answer( string $source_uuid, string $answer ): void {
		set_transient( self::ANSWER_KEY . $source_uuid, $answer, MONTH_IN_SECONDS );
	}

	/**
	 * How a source on another server last answered a job.
	 *
	 * @param string $source_uuid Source UUID.
	 * @return string|null `ready`, `missing`, `refused`, `locked` or `unreachable`, or null when nothing asked it lately.
	 */
	public static function last_answer( string $source_uuid ): ?string {
		$answer = get_transient( self::ANSWER_KEY . $source_uuid );
		return in_array( $answer, array( 'ready', 'missing', 'refused', 'locked', 'unreachable' ), true ) ? $answer : null;
	}

	/**
	 * Compose the opener of a source's files. Nothing is read until a source is opened.
	 *
	 * @param Free_Library_Source_Registry|null $registry Registry that holds the credentials; null composes one when first needed.
	 * @return Free_Library_Source_Opener
	 */
	public static function source_opener( ?Free_Library_Source_Registry $registry = null ): Free_Library_Source_Opener {
		if ( ! class_exists( 'Free_Library_Source_Opener', false ) ) {
			require_once __DIR__ . '/class-free-library-source-opener.php';
		}
		return new Free_Library_Source_Opener(
			static function (): Free_Library_Source_Roots_Reader {
				return self::roots_reader();
			},
			static function ( string $source_uuid, array $configuration, string $type ) use ( &$registry ): array {
				$registry = $registry ?? self::source_registry();
				return self::remote_client( $type, $source_uuid, $configuration, $registry );
			},
			array( self::class, 'note_answer' )
		);
	}

	/**
	 * Compose the client of a source on another server or in a bucket.
	 *
	 * @param string                       $type          `webdav`, `s3` or `gdrive`.
	 * @param string                       $source_uuid   Source UUID.
	 * @param array<string,mixed>          $configuration Its decoded configuration.
	 * @param Free_Library_Source_Registry $registry      Registry that holds its credential.
	 * @return array{client:Free_Library_Remote_Source_Client}|array{refusal:string}|array{retry:string} The client, a lasting
	 *         reason why there is none (`invalid_configuration`, `credential_missing`, `key_unavailable`), or a passing one.
	 */
	public static function remote_client( string $type, string $source_uuid, array $configuration, Free_Library_Source_Registry $registry ): array {
		foreach ( array(
			'Free_Library_WebDAV_Configuration_Handler' => 'class-free-library-webdav-configuration-handler.php',
			'Free_Library_WebDAV_Client'                => 'class-free-library-webdav-client.php',
			'Free_Library_S3_Configuration_Handler'     => 'class-free-library-s3-configuration-handler.php',
			'Free_Library_S3_Client'                    => 'class-free-library-s3-client.php',
			'Free_Library_Drive_Configuration_Handler'  => 'class-free-library-drive-configuration-handler.php',
		) as $name => $file ) {
			if ( ! class_exists( $name, false ) ) {
				require_once __DIR__ . '/' . $file;
			}
		}
		if ( 'gdrive' === $type ) {
			if ( ! Free_Library_Drive_Configuration_Handler::valid( $configuration ) ) {
				return array( 'refusal' => 'invalid_configuration' );
			}
			// Without the connection every question is refused, as by a server that no longer takes the password.
			return array( 'client' => self::drive_client( (string) $configuration['root'] ) );
		}
		$bucket = 's3' === $type;
		if ( ! ( $bucket ? Free_Library_S3_Configuration_Handler::valid( $configuration ) : Free_Library_WebDAV_Configuration_Handler::valid( $configuration ) ) ) {
			return array( 'refusal' => 'invalid_configuration' );
		}
		$credential = $registry->read_credential( $source_uuid, $bucket ? Free_Library_S3_Configuration_Handler::SECRET_KIND : Free_Library_WebDAV_Configuration_Handler::SECRET_KIND );
		if ( 'ok' !== $credential['state'] ) {
			return array( 'unavailable' === $credential['state'] ? 'retry' : 'refusal' => $credential['reason_code'] );
		}
		if ( ! $bucket ) {
			return array( 'client' => new Free_Library_WebDAV_Client( $configuration['root'], $configuration['login'], $credential['plaintext'], self::http() ) );
		}
		$client = self::bucket_client( $configuration, $credential['plaintext'] );
		return null === $client ? array( 'refusal' => 'credential_missing' ) : array( 'client' => $client );
	}

	/**
	 * The client for a Drive, through the connection that uploads use.
	 *
	 * @param string                             $root Number of the folder at the top, or `root` while it is not known.
	 * @param Free_Library_Source_HTTP_Port|null $http Transport to use instead of the library's.
	 */
	public static function drive_client( string $root, ?Free_Library_Source_HTTP_Port $http = null ): Free_Library_Drive_Client {
		if ( ! class_exists( 'Free_Library_Drive_Client', false ) ) {
			require_once __DIR__ . '/class-free-library-drive-client.php';
		}
		return new Free_Library_Drive_Client(
			$root,
			static function (): ?string {
				$token = Free_Library_Google_Drive_API::instance()->get_access_token();
				return is_string( $token ) ? $token : null;
			},
			$http ?? self::http(),
			Free_Library_Google_Drive_API::own_folders()
		);
	}

	/**
	 * The client of a bucket from its configuration and its credential, `<access key>:<secret>`.
	 *
	 * @param array<string,mixed> $configuration Valid configuration of a bucket.
	 * @param string              $credential    Credential.
	 * @return Free_Library_S3_Client|null Null when the credential is not such a pair.
	 */
	public static function bucket_client( array $configuration, #[\SensitiveParameter] string $credential ): ?Free_Library_S3_Client {
		if ( ! class_exists( 'Free_Library_S3_Client', false ) ) {
			require_once __DIR__ . '/class-free-library-s3-client.php';
		}
		list( $access_key, $secret ) = explode( ':', $credential, 2 ) + array( 1 => '' );
		try {
			return new Free_Library_S3_Client( $configuration['endpoint'], $configuration['region'], $configuration['bucket'], $configuration['addressing'], $access_key, $secret, self::http() );
		} catch ( InvalidArgumentException $exception ) {
			return null;
		}
	}

	/**
	 * Compose the protected scan store when the database port is present.
	 *
	 * @return Free_Library_Source_Scan_Store|null
	 */
	public static function scan_store(): ?Free_Library_Source_Scan_Store {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! isset( $wpdb->prefix ) || ! is_string( $wpdb->prefix ) || '' === $wpdb->prefix ) {
			return null;
		}
		if ( ! class_exists( 'Free_Library_Source_Scan_Store', false ) ) {
			require_once __DIR__ . '/class-free-library-source-scan-store.php';
		}
		if ( ! class_exists( 'Free_Library_Source_Boundary_Migration', false ) ) {
			require_once __DIR__ . '/class-free-library-source-boundary-migration.php';
		}
		return new Free_Library_Source_Scan_Store(
			$wpdb,
			$wpdb->prefix,
			static function (): array {
				return Free_Library_Source_Boundary_Migration::verify_for_worker();
			}
		);
	}

	/**
	 * Compose the discovery job handler with the supplied enqueue port.
	 *
	 * @param callable $enqueue             Callable enqueueing the next durable job command.
	 * @param int|null $memory_budget_bytes Slice memory budget in bytes.
	 * @return Free_Library_Durable_Job_Handler
	 * @throws RuntimeException When the database composition is unavailable.
	 */
	public static function discovery_handler( callable $enqueue, ?int $memory_budget_bytes = null ): Free_Library_Durable_Job_Handler {
		if ( ! class_exists( 'Free_Library_Source_Discovery_Job_Handler', false ) ) {
			require_once __DIR__ . '/class-free-library-source-discovery-job-handler.php';
		}
		$registry   = self::source_registry();
		$scan_store = self::scan_store();
		if ( null === $scan_store ) {
			throw new RuntimeException( 'Source discovery composition requires the database port.' );
		}
		return new Free_Library_Source_Discovery_Job_Handler(
			self::source_opener( $registry ),
			$registry,
			$scan_store,
			$enqueue,
			null,
			null,
			$memory_budget_bytes
		);
	}

	/**
	 * Compose the protected object analysis store when the database port is present.
	 *
	 * @return Free_Library_Source_Object_Analysis_Store|null
	 */
	public static function analysis_store(): ?Free_Library_Source_Object_Analysis_Store {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! isset( $wpdb->prefix ) || ! is_string( $wpdb->prefix ) || '' === $wpdb->prefix ) {
			return null;
		}
		if ( ! class_exists( 'Free_Library_Source_Object_Analysis_Store', false ) ) {
			require_once __DIR__ . '/class-free-library-source-object-analysis-store.php';
		}
		if ( ! class_exists( 'Free_Library_Source_Boundary_Migration', false ) ) {
			require_once __DIR__ . '/class-free-library-source-boundary-migration.php';
		}
		return new Free_Library_Source_Object_Analysis_Store(
			$wpdb,
			$wpdb->prefix,
			static function (): array {
				return Free_Library_Source_Boundary_Migration::verify_for_worker();
			}
		);
	}

	/**
	 * Compose the protected proposal store when the database port is present.
	 *
	 * @return Free_Library_Source_Proposal_Store|null
	 */
	public static function proposal_store(): ?Free_Library_Source_Proposal_Store {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! isset( $wpdb->prefix ) || ! is_string( $wpdb->prefix ) || '' === $wpdb->prefix ) {
			return null;
		}
		if ( ! class_exists( 'Free_Library_Source_Proposal_Store', false ) ) {
			require_once __DIR__ . '/class-free-library-source-proposal-store.php';
		}
		if ( ! class_exists( 'Free_Library_Source_Boundary_Migration', false ) ) {
			require_once __DIR__ . '/class-free-library-source-boundary-migration.php';
		}
		return new Free_Library_Source_Proposal_Store(
			$wpdb,
			$wpdb->prefix,
			static function (): array {
				return Free_Library_Source_Boundary_Migration::verify_for_worker();
			}
		);
	}

	/**
	 * Compose the store of the review list when the database port is present.
	 *
	 * @return Free_Library_Source_Review_Store|null
	 */
	public static function review_store(): ?Free_Library_Source_Review_Store {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! isset( $wpdb->prefix ) || ! is_string( $wpdb->prefix ) || '' === $wpdb->prefix ) {
			return null;
		}
		if ( ! class_exists( 'Free_Library_Source_Review_Store', false ) ) {
			require_once __DIR__ . '/class-free-library-source-review-store.php';
		}
		if ( ! class_exists( 'Free_Library_Source_Boundary_Migration', false ) ) {
			require_once __DIR__ . '/class-free-library-source-boundary-migration.php';
		}
		return new Free_Library_Source_Review_Store(
			$wpdb,
			$wpdb->prefix,
			static function (): array {
				return Free_Library_Source_Boundary_Migration::verify_for_worker();
			},
			null,
			null,
			null,
			null,
			null,
			// Composed when the first draft is published.
			static function ( int $actor, int $item_id ): bool {
				static $drafts = null;
				$drafts      ??= self::draft_service( self::apply_store() );
				return $drafts->publish( $actor, $item_id );
			}
		);
	}

	/**
	 * Compose check runs when the database port is present.
	 *
	 * @return Free_Library_Source_Checks|null
	 */
	public static function checks(): ?Free_Library_Source_Checks {
		global $wpdb;
		$review = self::review_store();
		if ( null === $review ) {
			return null;
		}
		if ( ! class_exists( 'Free_Library_Source_Checks', false ) ) {
			require_once dirname( __DIR__ ) . '/services/class-free-library-source-checks.php';
		}
		return new Free_Library_Source_Checks(
			$wpdb,
			$wpdb->prefix,
			static function (): array {
				return Free_Library_Source_Boundary_Migration::verify_for_worker();
			},
			$review,
			static function ( array $source_ids ): array {
				return ( new Free_Library_Source_Service() )->places( $source_ids );
			},
			static function ( int $user_id ): string {
				$user = get_userdata( $user_id );
				return $user ? (string) $user->display_name : '';
			}
		);
	}

	/**
	 * Compose the reader of proposed covers when the database port is present.
	 *
	 * @return Free_Library_Source_Cover_Service|null
	 */
	public static function cover_service(): ?Free_Library_Source_Cover_Service {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! isset( $wpdb->prefix ) || ! is_string( $wpdb->prefix ) || '' === $wpdb->prefix ) {
			return null;
		}
		if ( ! class_exists( 'Free_Library_Source_Cover_Service', false ) ) {
			require_once dirname( __DIR__ ) . '/services/class-free-library-source-cover-service.php';
		}
		$registry = self::source_registry();
		return new Free_Library_Source_Cover_Service( $wpdb, $wpdb->prefix, $registry, self::source_opener( $registry ) );
	}

	/**
	 * Compose the analysis job handler with the supplied enqueue port.
	 *
	 * @param callable $enqueue             Callable enqueueing the next durable job command.
	 * @param int|null $memory_budget_bytes Slice memory budget in bytes.
	 * @return Free_Library_Durable_Job_Handler
	 * @throws RuntimeException When the database composition is unavailable.
	 */
	public static function analysis_handler( callable $enqueue, ?int $memory_budget_bytes = null ): Free_Library_Durable_Job_Handler {
		global $wpdb;
		if ( ! class_exists( 'Free_Library_Source_Analysis_Job_Handler', false ) ) {
			require_once __DIR__ . '/class-free-library-source-analysis-job-handler.php';
		}
		$registry       = self::source_registry();
		$analysis_store = self::analysis_store();
		if ( null === $analysis_store ) {
			throw new RuntimeException( 'Source analysis composition requires the database port.' );
		}
		return new Free_Library_Source_Analysis_Job_Handler(
			self::source_opener( $registry ),
			$registry,
			$analysis_store,
			$enqueue,
			null,
			null,
			$memory_budget_bytes,
			new Free_Library_Source_Cover_Store( $wpdb->prefix )
		);
	}

	/**
	 * Compose the matching job handler with the supplied enqueue port.
	 *
	 * @param callable $enqueue             Callable enqueueing the next durable job command.
	 * @param int|null $memory_budget_bytes Slice memory budget in bytes.
	 * @return Free_Library_Durable_Job_Handler
	 * @throws RuntimeException When the database composition is unavailable.
	 */
	public static function matching_handler( callable $enqueue, ?int $memory_budget_bytes = null ): Free_Library_Durable_Job_Handler {
		global $wpdb;
		if ( ! class_exists( 'Free_Library_Source_Matching_Job_Handler', false ) ) {
			require_once __DIR__ . '/class-free-library-source-matching-job-handler.php';
		}
		$registry       = self::source_registry();
		$proposal_store = self::proposal_store();
		if ( null === $proposal_store ) {
			throw new RuntimeException( 'Source matching composition requires the database port.' );
		}
		return new Free_Library_Source_Matching_Job_Handler(
			$registry,
			$proposal_store,
			new Free_Library_Catalogue_Work_Matcher( $wpdb, $wpdb->prefix ),
			$enqueue,
			null,
			null,
			$memory_budget_bytes,
			self::lookup_store()
		);
	}

	/**
	 * Compose the store of the lookups when the database port is present.
	 *
	 * @return Free_Library_Source_Lookup_Store|null
	 */
	public static function lookup_store(): ?Free_Library_Source_Lookup_Store {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! isset( $wpdb->prefix ) || ! is_string( $wpdb->prefix ) || '' === $wpdb->prefix ) {
			return null;
		}
		if ( ! class_exists( 'Free_Library_Source_Lookup_Store', false ) ) {
			require_once __DIR__ . '/class-free-library-source-lookup-store.php';
		}
		return new Free_Library_Source_Lookup_Store( $wpdb, $wpdb->prefix );
	}

	/**
	 * Compose the client that asks the services, paced to a request a second each.
	 *
	 * @return Free_Library_Source_Lookup_Client
	 */
	public static function lookup_client(): Free_Library_Source_Lookup_Client {
		if ( ! class_exists( 'Free_Library_Source_Lookup_Client', false ) ) {
			require_once __DIR__ . '/class-free-library-source-lookup-client.php';
		}
		if ( ! class_exists( 'Free_Library_Book_Metadata_Service', false ) ) {
			require_once dirname( __DIR__ ) . '/services/class-free-library-book-metadata-service.php';
		}
		return new Free_Library_Source_Lookup_Client(
			self::http(),
			new Free_Library_Book_Metadata_Service(),
			Free_Library_Source_Lookup_Client::pacer(
				static function (): float {
					return microtime( true );
				},
				static function ( float $seconds ): void {
					usleep( (int) ceil( $seconds * 1000000 ) );
				}
			)
		);
	}

	/**
	 * Compose the enrichment job handler with the supplied enqueue port.
	 *
	 * @param callable $enqueue             Callable enqueueing the next durable job command.
	 * @param int|null $memory_budget_bytes Slice memory budget in bytes.
	 * @return Free_Library_Durable_Job_Handler
	 * @throws RuntimeException When the database composition is unavailable.
	 */
	public static function enrichment_handler( callable $enqueue, ?int $memory_budget_bytes = null ): Free_Library_Durable_Job_Handler {
		if ( ! class_exists( 'Free_Library_Source_Enrichment_Job_Handler', false ) ) {
			require_once __DIR__ . '/class-free-library-source-enrichment-job-handler.php';
		}
		$store = self::lookup_store();
		if ( null === $store ) {
			throw new RuntimeException( 'Source enrichment composition requires the database port.' );
		}
		return new Free_Library_Source_Enrichment_Job_Handler(
			self::source_registry(),
			$store,
			self::lookup_client(),
			$enqueue,
			null,
			null,
			$memory_budget_bytes
		);
	}

	/**
	 * Compose the people lookup job handler with the supplied enqueue port.
	 *
	 * @param callable $enqueue             Callable enqueueing the next durable job command.
	 * @param int|null $memory_budget_bytes Slice memory budget in bytes.
	 * @return Free_Library_Durable_Job_Handler
	 * @throws RuntimeException When the source registry is unavailable.
	 */
	public static function people_lookup_handler( callable $enqueue, ?int $memory_budget_bytes = null ): Free_Library_Durable_Job_Handler {
		if ( ! class_exists( 'Free_Library_People_Lookup_Job_Handler', false ) ) {
			require_once __DIR__ . '/class-free-library-people-lookup-job-handler.php';
		}
		return new Free_Library_People_Lookup_Job_Handler(
			self::source_registry(),
			$enqueue,
			null,
			null,
			$memory_budget_bytes
		);
	}

	/**
	 * Compose the store of reconciliation when the database port is present.
	 *
	 * @return Free_Library_Source_Reconciliation_Store|null
	 */
	public static function reconciliation_store(): ?Free_Library_Source_Reconciliation_Store {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! isset( $wpdb->prefix ) || ! is_string( $wpdb->prefix ) || '' === $wpdb->prefix ) {
			return null;
		}
		if ( ! class_exists( 'Free_Library_Source_Reconciliation_Store', false ) ) {
			require_once __DIR__ . '/class-free-library-source-reconciliation-store.php';
		}
		if ( ! class_exists( 'Free_Library_Source_Boundary_Migration', false ) ) {
			require_once __DIR__ . '/class-free-library-source-boundary-migration.php';
		}
		return new Free_Library_Source_Reconciliation_Store(
			$wpdb,
			$wpdb->prefix,
			static function (): array {
				return Free_Library_Source_Boundary_Migration::verify_for_worker();
			}
		);
	}

	/**
	 * Compose the link store when the database port is present.
	 *
	 * @return Free_Library_Source_Link_Store|null
	 */
	public static function link_store(): ?Free_Library_Source_Link_Store {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! isset( $wpdb->prefix ) || ! is_string( $wpdb->prefix ) || '' === $wpdb->prefix ) {
			return null;
		}
		if ( ! class_exists( 'Free_Library_Source_Link_Store', false ) ) {
			require_once __DIR__ . '/class-free-library-source-link-store.php';
		}
		if ( ! class_exists( 'Free_Library_Source_Boundary_Migration', false ) ) {
			require_once __DIR__ . '/class-free-library-source-boundary-migration.php';
		}
		return new Free_Library_Source_Link_Store(
			$wpdb,
			$wpdb->prefix,
			static function (): array {
				return Free_Library_Source_Boundary_Migration::verify_for_worker();
			}
		);
	}

	/**
	 * Compose the reconciliation job handler with the supplied enqueue port.
	 *
	 * @param callable $enqueue             Callable enqueueing the next durable job command.
	 * @param int|null $memory_budget_bytes Slice memory budget in bytes.
	 * @return Free_Library_Durable_Job_Handler
	 * @throws RuntimeException When the database composition is unavailable.
	 */
	public static function reconciliation_handler( callable $enqueue, ?int $memory_budget_bytes = null ): Free_Library_Durable_Job_Handler {
		if ( ! class_exists( 'Free_Library_Source_Reconciliation_Job_Handler', false ) ) {
			require_once __DIR__ . '/class-free-library-source-reconciliation-job-handler.php';
		}
		$store      = self::reconciliation_store();
		$scan_store = self::scan_store();
		$link_store = self::link_store();
		if ( null === $store || null === $scan_store || null === $link_store ) {
			throw new RuntimeException( 'Source reconciliation composition requires the database port.' );
		}
		$registry = self::source_registry();
		return new Free_Library_Source_Reconciliation_Job_Handler(
			self::source_opener( $registry ),
			$registry,
			$store,
			$scan_store,
			$link_store,
			$enqueue,
			null,
			null,
			$memory_budget_bytes
		);
	}

	/**
	 * Compose the apply job handler with the supplied enqueue port.
	 *
	 * @param callable $enqueue             Callable enqueueing the next durable job command.
	 * @param int|null $memory_budget_bytes Slice memory budget in bytes.
	 * @return Free_Library_Durable_Job_Handler
	 * @throws RuntimeException When the database composition is unavailable.
	 */
	public static function apply_handler( callable $enqueue, ?int $memory_budget_bytes = null ): Free_Library_Durable_Job_Handler {
		if ( ! class_exists( 'Free_Library_Source_Apply_Job_Handler', false ) ) {
			require_once __DIR__ . '/class-free-library-source-apply-job-handler.php';
		}
		$store = self::apply_store();
		if ( null === $store ) {
			throw new RuntimeException( 'Source apply composition requires the database port.' );
		}
		return new Free_Library_Source_Apply_Job_Handler(
			self::source_registry(),
			$store,
			static function () use ( $store ): Free_Library_Source_Draft_Service {
				return self::draft_service( $store );
			},
			$enqueue,
			null,
			null,
			$memory_budget_bytes,
			static function ( string $source_uuid ): void {
				require_once dirname( __DIR__ ) . '/services/class-free-library-source-service.php';
				// The runner that is at work goes on with the job of copying.
				( new Free_Library_Source_Service( array( 'wake' => static function (): void {} ) ) )->keep_uploaded( $source_uuid );
			}
		);
	}

	/**
	 * Compose the import job handler with the supplied enqueue port.
	 *
	 * @param callable $enqueue             Callable enqueueing the next durable job command.
	 * @param int|null $memory_budget_bytes Slice memory budget in bytes.
	 * @return Free_Library_Durable_Job_Handler
	 * @throws RuntimeException When the database composition is unavailable.
	 */
	public static function import_handler( callable $enqueue, ?int $memory_budget_bytes = null ): Free_Library_Durable_Job_Handler {
		global $wpdb;
		if ( ! class_exists( 'Free_Library_Catalogue_Import_Job_Handler', false ) ) {
			require_once __DIR__ . '/class-free-library-catalogue-import-job-handler.php';
		}
		if ( ! class_exists( 'Free_Library_Catalogue_Uploads', false ) ) {
			require_once dirname( __DIR__ ) . '/services/class-free-library-catalogue-uploads.php';
		}
		if ( ! class_exists( 'Free_Library_Catalogue_Work_Matcher', false ) ) {
			require_once __DIR__ . '/class-free-library-catalogue-work-matcher.php';
		}
		$store = self::import_store();
		if ( null === $store ) {
			throw new RuntimeException( 'Catalogue import composition requires the database port.' );
		}
		return new Free_Library_Catalogue_Import_Job_Handler(
			self::source_registry(),
			$store,
			new Free_Library_Catalogue_Uploads(),
			new Free_Library_Catalogue_Work_Matcher( $wpdb, $wpdb->prefix ),
			$enqueue,
			null,
			null,
			$memory_budget_bytes
		);
	}

	/**
	 * Compose the removal job handler with the supplied enqueue port.
	 *
	 * @param callable $enqueue             Callable enqueueing the next durable job command.
	 * @param int|null $memory_budget_bytes Slice memory budget in bytes.
	 * @return Free_Library_Durable_Job_Handler
	 * @throws RuntimeException When the database composition is unavailable.
	 */
	public static function removal_handler( callable $enqueue, ?int $memory_budget_bytes = null ): Free_Library_Durable_Job_Handler {
		global $wpdb;
		if ( ! class_exists( 'Free_Library_Source_Removal_Job_Handler', false ) ) {
			require_once __DIR__ . '/class-free-library-source-removal-job-handler.php';
		}
		if ( ! class_exists( 'Free_Library_Source_Cover_Store', false ) ) {
			require_once dirname( __DIR__ ) . '/services/class-free-library-source-cover-store.php';
		}
		if ( ! class_exists( 'Free_Library_Uploaded_Folders', false ) ) {
			require_once dirname( __DIR__ ) . '/services/class-free-library-uploaded-folders.php';
		}
		$store = self::removal_store();
		$apply = self::apply_store();
		if ( null === $store || null === $apply ) {
			throw new RuntimeException( 'Source removal composition requires the database port.' );
		}
		return new Free_Library_Source_Removal_Job_Handler(
			self::source_registry(),
			$store,
			static function () use ( $apply ): Free_Library_Source_Draft_Service {
				return self::draft_service( $apply );
			},
			new Free_Library_Source_Cover_Store( $wpdb->prefix ),
			static function ( string $source_uuid ): void {
				delete_transient( self::ANSWER_KEY . $source_uuid );
				free_library_bump_public_cache_version();
			},
			$enqueue,
			null,
			null,
			$memory_budget_bytes,
			new Free_Library_Uploaded_Folders()
		);
	}

	/**
	 * Compose the store of removals when the database port is present.
	 *
	 * @return Free_Library_Source_Removal_Store|null
	 */
	public static function removal_store(): ?Free_Library_Source_Removal_Store {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! isset( $wpdb->prefix ) || ! is_string( $wpdb->prefix ) || '' === $wpdb->prefix ) {
			return null;
		}
		if ( ! class_exists( 'Free_Library_Source_Removal_Store', false ) ) {
			require_once __DIR__ . '/class-free-library-source-removal-store.php';
		}
		if ( ! class_exists( 'Free_Library_Source_Boundary_Migration', false ) ) {
			require_once __DIR__ . '/class-free-library-source-boundary-migration.php';
		}
		return new Free_Library_Source_Removal_Store(
			$wpdb,
			$wpdb->prefix,
			static function (): array {
				return Free_Library_Source_Boundary_Migration::verify_for_worker();
			}
		);
	}

	/**
	 * Compose the store of copying when the database port is present.
	 *
	 * @return Free_Library_Source_Copy_Store|null
	 */
	public static function copy_store(): ?Free_Library_Source_Copy_Store {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! isset( $wpdb->prefix ) || ! is_string( $wpdb->prefix ) || '' === $wpdb->prefix ) {
			return null;
		}
		if ( ! class_exists( 'Free_Library_Source_Copy_Store', false ) ) {
			require_once __DIR__ . '/class-free-library-source-copy-store.php';
		}
		if ( ! class_exists( 'Free_Library_Source_Boundary_Migration', false ) ) {
			require_once __DIR__ . '/class-free-library-source-boundary-migration.php';
		}
		return new Free_Library_Source_Copy_Store(
			$wpdb,
			$wpdb->prefix,
			static function (): array {
				return Free_Library_Source_Boundary_Migration::verify_for_worker();
			}
		);
	}

	/**
	 * Whether a source's folder answers, so that one file that is not given is that file's own trouble.
	 *
	 * @param string $source_uuid Source uuid.
	 */
	public static function source_answers( string $source_uuid ): bool {
		$read = self::source_registry()->read_configuration(
			array(
				'schema_version' => 1,
				'source_id'      => $source_uuid,
			)
		);
		if ( 'ok' !== ( $read['state'] ?? null ) ) {
			return false;
		}
		$opened = self::source_opener()->open( $read['source'], $read['configuration'] );
		if ( ! isset( $opened['files'] ) ) {
			return false;
		}
		try {
			return 'ready' === $opened['files']->answers();
		} finally {
			$opened['files']->release();
		}
	}

	/**
	 * Compose the job that copies files of sources into the Library.
	 *
	 * @param callable $enqueue             Callable enqueueing the next durable job command.
	 * @param int|null $memory_budget_bytes Slice memory budget in bytes.
	 * @return Free_Library_Durable_Job_Handler
	 * @throws RuntimeException When the database composition is unavailable.
	 */
	public static function copy_handler( callable $enqueue, ?int $memory_budget_bytes = null ): Free_Library_Durable_Job_Handler {
		foreach ( array(
			'Free_Library_Source_Copy_Job_Handler' => 'core/class-free-library-source-copy-job-handler.php',
			'Free_Library_Source_Copy_Runs'        => 'core/class-free-library-source-copy-runs.php',
			'Free_Library_Copy_Into_Library'       => 'services/class-free-library-copy-into-library.php',
			'Free_Library_Source_Service'          => 'services/class-free-library-source-service.php',
		) as $name => $file ) {
			if ( ! class_exists( $name, false ) ) {
				require_once dirname( __DIR__ ) . '/' . $file;
			}
		}
		$store = self::copy_store();
		if ( null === $store ) {
			throw new RuntimeException( 'Source copy composition requires the database port.' );
		}
		return new Free_Library_Source_Copy_Job_Handler(
			self::source_registry(),
			array(
				'store'   => $store,
				'runs'    => new Free_Library_Source_Copy_Runs(),
				'copier'  => new Free_Library_Copy_Into_Library( array( 'store' => $store ) ),
				'links'   => self::link_store(),
				'answers' => array( self::class, 'source_answers' ),
				'lock'    => array( Free_Library_Source_Service::class, 'database_lock' ),
			),
			$enqueue,
			null,
			null,
			$memory_budget_bytes
		);
	}

	/**
	 * Compose the store of imported proposals when the database port is present.
	 *
	 * @return Free_Library_Catalogue_Import_Store|null
	 */
	public static function import_store(): ?Free_Library_Catalogue_Import_Store {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! isset( $wpdb->prefix ) || ! is_string( $wpdb->prefix ) || '' === $wpdb->prefix ) {
			return null;
		}
		if ( ! class_exists( 'Free_Library_Catalogue_Import_Store', false ) ) {
			require_once __DIR__ . '/class-free-library-catalogue-import-store.php';
		}
		if ( ! class_exists( 'Free_Library_Source_Boundary_Migration', false ) ) {
			require_once __DIR__ . '/class-free-library-source-boundary-migration.php';
		}
		return new Free_Library_Catalogue_Import_Store(
			$wpdb,
			$wpdb->prefix,
			static function (): array {
				return Free_Library_Source_Boundary_Migration::verify_for_worker();
			}
		);
	}

	/**
	 * Compose the protected apply store when the database port is present.
	 *
	 * @return Free_Library_Source_Apply_Store|null
	 */
	public static function apply_store(): ?Free_Library_Source_Apply_Store {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! isset( $wpdb->prefix ) || ! is_string( $wpdb->prefix ) || '' === $wpdb->prefix ) {
			return null;
		}
		if ( ! class_exists( 'Free_Library_Source_Apply_Store', false ) ) {
			require_once __DIR__ . '/class-free-library-source-apply-store.php';
		}
		if ( ! class_exists( 'Free_Library_Source_Boundary_Migration', false ) ) {
			require_once __DIR__ . '/class-free-library-source-boundary-migration.php';
		}
		return new Free_Library_Source_Apply_Store(
			$wpdb,
			$wpdb->prefix,
			static function (): array {
				return Free_Library_Source_Boundary_Migration::verify_for_worker();
			}
		);
	}

	/**
	 * Compose the service that makes and takes back one draft.
	 *
	 * @param Free_Library_Source_Apply_Store $store Apply store.
	 * @return Free_Library_Source_Draft_Service
	 */
	private static function draft_service( Free_Library_Source_Apply_Store $store ): Free_Library_Source_Draft_Service {
		global $wpdb;
		foreach ( array(
			'Free_Library_Source_Draft_Service'    => 'services/class-free-library-source-draft-service.php',
			'Free_Library_Source_Review_Store'     => 'core/class-free-library-source-review-store.php',
			'Free_Library_Item_Write_Service'      => 'services/class-free-library-item-write-service.php',
			'Free_Library_Item_PDF_Cover_Service'  => 'services/class-free-library-item-pdf-cover-service.php',
			'Free_Library_EPUB_Extractor'          => 'services/class-free-library-epub-extractor.php',
			'Free_Library_Local_Storage'           => 'services/class-free-library-local-storage.php',
			'Free_Library_Media_Storage_Migration' => 'services/class-free-library-media-storage-migration.php',
			'Free_Library_Source_Link_Store'       => 'core/class-free-library-source-link-store.php',
			'Free_Library_Catalogue_Work_Matcher'  => 'core/class-free-library-catalogue-work-matcher.php',
			'Free_Library_Source_Owners'           => 'services/class-free-library-source-owners.php',
		) as $name => $file ) {
			if ( ! class_exists( $name, false ) ) {
				require_once dirname( __DIR__ ) . '/' . $file;
			}
		}
		return new Free_Library_Source_Draft_Service(
			array(
				'store'     => $store,
				'writer'    => new Free_Library_Item_Write_Service(),
				'media'     => new Free_Library_Media_Service(),
				'links'     => new Free_Library_Source_Link_Store(
					$wpdb,
					$wpdb->prefix,
					static function (): array {
						return Free_Library_Source_Boundary_Migration::verify_for_worker();
					}
				),
				'matcher'   => new Free_Library_Catalogue_Work_Matcher( $wpdb, $wpdb->prefix ),
				'covers'    => self::cover_service(),
				'checks'    => self::checks(),
				'marks'     => static fn( int $item_id ): array => ( new Free_Library_Item_Details() )->marks_of( $item_id ),
				'may'       => static function ( int $actor ): bool {
					return free_library_user_can_manage_sources( $actor ) && Free_Library_Source_Review_Store::may_create_items( $actor );
				},
				'owner'     => array( Free_Library_Source_Owners::class, 'of' ),
				'may_own'   => array( Free_Library_Source_Owners::class, 'may_own' ),
				'may_edit'  => array( Free_Library_Source_Review_Store::class, 'may_edit_item' ),
				'preview'   => array( Free_Library_EPUB_Extractor::class, 'store_preview' ),
				'discard'   => static function ( array $paths ): void {
					$storage = new Free_Library_Local_Storage();
					foreach ( $paths as $path ) {
						$file = $storage->get_path( $path );
						if ( '' !== $file && true === $storage->delete_file( $path ) ) {
							// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- A folder that still holds something stays, which is what is wanted.
							@rmdir( dirname( $file ) );
						}
					}
				},
				'lock_item' => static function ( int $item_id, int $wait = 5 ): ?callable {
					if ( true !== Free_Library_Media_Storage_Migration::acquire_item_storage_lock( $item_id, $wait ) ) {
						return null;
					}
					return static function () use ( $item_id ): void {
						Free_Library_Media_Storage_Migration::release_item_storage_lock( $item_id );
					};
				},
				// As the editor sets it on a new item.
				'announce'  => function_exists( 'bp_activity_add' ) && function_exists( 'bp_core_get_userlink' ),
			)
		);
	}
}
