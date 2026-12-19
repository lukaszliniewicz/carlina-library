<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName, WordPress.Files.FileName.NotHyphenatedLowercase -- Executable fixture owns several provider and native doubles.
/**
 * Focused provider attestation with synthetic credentials and mocked HTTP only.
 *
 * @package FreeLibrary
 */
// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed, Generic.Files.OneObjectStructurePerFile.MultipleFound -- One disposable fixture supplies the native functions and provider/database doubles required by the real endpoints.
require __DIR__ . '/youtube-link-staging-regression.php';
require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-youtube-api.php';

/**
 * Keep provider cooldown storage empty in this isolated fixture.
 *
 * @param mixed $name Synthetic fixture input.
 * @param mixed $default Synthetic fixture input.
 * @return mixed Synthetic native result.
 */
function get_option( $name, $default = false ) {
	return $default; }
/**
 * Preserve synthetic request declarations without a WordPress bootstrap.
 *
 * @param mixed $value Synthetic fixture input.
 * @return mixed Synthetic native result.
 */
function wp_unslash( $value ) {
	return $value; }
/**
 * Supply the fixed synthetic upload origin.
 *
 * @return mixed Synthetic native result.
 */
function home_url() {
	return 'https://library.invalid'; }
/**
 * Model entity decoding for synthetic descriptions.
 *
 * @param mixed $value Synthetic fixture input.
 * @param mixed $flags Synthetic fixture input.
 * @return mixed Synthetic native result.
 */
function wp_specialchars_decode( $value, $flags = 0 ) {
	return html_entity_decode( $value, $flags ); }
/**
 * Read the synthetic provider status.
 *
 * @param mixed $response Synthetic fixture input.
 * @return mixed Synthetic native result.
 */
function wp_remote_retrieve_response_code( $response ) {
	return $response['status']; }
/**
 * Serialize only the queued synthetic provider body.
 *
 * @param mixed $response Synthetic fixture input.
 * @return mixed Synthetic native result.
 */
function wp_remote_retrieve_body( $response ) {
	return json_encode( $response['body'] ); }
/**
 * Omit retry headers from these synthetic responses.
 *
 * @param mixed $response Synthetic fixture input.
 * @param mixed $name Synthetic fixture input.
 * @return mixed Synthetic native result.
 */
function wp_remote_retrieve_header( $response, $name ) {
	return ''; }
/**
 * Record the bounded request and consume one queued provider response.
 *
 * @param mixed $url Synthetic fixture input.
 * @param mixed $args Synthetic fixture input.
 * @return mixed Synthetic native result.
 */
function wp_remote_get( $url, $args ) {
	$GLOBALS['attestation_http'][] = array( $url, $args );
	return array_shift( $GLOBALS['attestation_responses'] );
}
/** Substitute only the selected provider observations, retaining the real controller. */
class Attestation_API extends Free_Library_YouTube_API {
	/**
	 * Synthetic protocol state controlled by the assertions.
	 *
	 * @var mixed
	 */
	public $channel = 'UCabcdefghijklmnopqrstuv';
	/**
	 * Synthetic protocol state controlled by the assertions.
	 *
	 * @var mixed
	 */
	public $descriptor;
	/**
	 * Synthetic protocol state controlled by the assertions.
	 *
	 * @var mixed
	 */
	public $after_read;
	/**
	 * Synthetic protocol state controlled by the assertions.
	 *
	 * @var mixed
	 */
	public $starts = 0;
	/**
	 * Return a synthetic token without loading or refreshing the SDK.
	 *
	 * @return mixed Synthetic native result.
	 */
	public function get_access_token() {
		return 'synthetic-unit-token'; }
	/**
	 * Return the configured synthetic authenticated channel.
	 *
	 * @return mixed Synthetic native result.
	 */
	public function get_authenticated_channel_id() {
		return $this->channel; }
	/**
	 * Return owner metadata and optionally inject concurrent drift.
	 *
	 * @param string $id Synthetic fixture input.
	 * @return mixed Synthetic native result.
	 */
	public function get_uploaded_video_descriptor( string $id ) {
		if ( is_callable( $this->after_read ) ) {
			( $this->after_read )(); }
		return $this->descriptor;
	}
	/**
	 * Count allocations and return a synthetic upload URL.
	 *
	 * @param mixed $title Synthetic fixture input.
	 * @param mixed $description Synthetic fixture input.
	 * @param mixed $privacy Synthetic fixture input.
	 * @param mixed $origin Synthetic fixture input.
	 * @param mixed $language Synthetic fixture input.
	 * @return mixed Synthetic native result.
	 */
	public function get_resumable_upload_url( $title, $description, $privacy, $origin, $language = null ) {
		++$this->starts;
		return 'https://upload.invalid/synthetic';
	}
}
/** Retain the real bounded HTTP metadata reader with a synthetic token. */
class Attestation_HTTP_API extends Free_Library_YouTube_API {
	/**
	 * Return a synthetic token without loading or refreshing the SDK.
	 *
	 * @return mixed Synthetic native result.
	 */
	public function get_access_token() {
		return 'synthetic-unit-token'; }
}
/** Supply the native parameter access used by start and claim endpoints. */
class Attestation_Request {
	/**
	 * Retain the synthetic request parameter array.
	 *
	 * @param array $params Synthetic fixture input.
	 */
	public function __construct( private array $params ) {}
	/**
	 * Read one synthetic native request parameter.
	 *
	 * @param mixed $key Synthetic fixture input.
	 * @return mixed Synthetic native result.
	 */
	public function get_param( $key ) {
		return $this->params[ $key ] ?? null; }
	/**
	 * Read the synthetic native request parameters.
	 *
	 * @return mixed Synthetic native result.
	 */
	public function get_params() {
		return $this->params; }
}
/** Model staged rows, byte-exact write admission and persisted readback faults. */
class Attestation_DB {
	/**
	 * Synthetic protocol state controlled by the assertions.
	 *
	 * @var mixed
	 */
	public $last_error = '';
	/**
	 * Synthetic protocol state controlled by the assertions.
	 *
	 * @var mixed
	 */
	public $insert_id = 0;
	/**
	 * Fresh synthetic identity.
	 *
	 * @var int
	 */
	public $next_id = 502;
	/**
	 * Synthetic suppression state.
	 *
	 * @var bool
	 */
	public $suppress_errors = false;
	/**
	 * Synthetic protocol state controlled by the assertions.
	 *
	 * @var mixed
	 */
	public $row;
	/**
	 * Synthetic protocol state controlled by the assertions.
	 *
	 * @var mixed
	 */
	public $updates = 0;
	/**
	 * Synthetic protocol state controlled by the assertions.
	 *
	 * @var mixed
	 */
	public $inserted;
	/**
	 * Synthetic protocol state controlled by the assertions.
	 *
	 * @var mixed
	 */
	public $fault = '';
	/**
	 * Synthetic protocol state controlled by the assertions.
	 *
	 * @var mixed
	 */
	public $prepared_args = array();
	/**
	 * Retain prepared arguments for exact guarded-write inspection.
	 *
	 * @param mixed $sql Synthetic fixture input.
	 * @param mixed ...$args Synthetic fixture input.
	 * @return mixed Synthetic native result.
	 */
	public function prepare( $sql, ...$args ) {
		$this->prepared_args = $args;
		return $sql; }
	/**
	 * Return an empty staging count.
	 *
	 * @param mixed $sql Synthetic fixture input.
	 * @return mixed Synthetic native result.
	 */
	public function get_var( $sql ) {
		return str_contains( $sql, '@@SESSION.autocommit' ) ? '1' : 0; }
	/**
	 * Preserve the caller suppression state.
	 *
	 * @param bool $value Requested suppression.
	 * @return bool Prior suppression.
	 */
	public function suppress_errors( $value = true ) {
		$previous              = $this->suppress_errors;
		$this->suppress_errors = $value;
		return $previous;
	}
	/**
	 * Return the current staged row in the requested native representation.
	 *
	 * @param mixed $sql Synthetic fixture input.
	 * @param mixed $output Synthetic fixture input.
	 * @return mixed Synthetic native result.
	 */
	public function get_row( $sql, $output = null ) {
		if ( 'SHOW ERRORS LIMIT 1' === $sql ) {
			$this->last_error = '';
			return array( 'Code' => 1305 );
		}
		if ( 'readback' === $this->fault && $this->updates ) {
			return null; }
		$row = $this->row;
		if ( $row && preg_match( '/^SELECT (.+?) FROM /s', $sql, $projection ) && '*' !== trim( $projection[1] ) ) {
			$columns = array_map(
				static function ( $column ) {
					return trim( $column, " `\t\r\n" );
				},
				explode( ',', $projection[1] )
			);
			$row     = array_intersect_key( $row, array_flip( $columns ) );
		}
		return $row ? ( ARRAY_A === $output ? $row : (object) $row ) : null;
	}
	/**
	 * Record the new frozen upload intent.
	 *
	 * @param mixed $table Synthetic fixture input.
	 * @param mixed $data Synthetic fixture input.
	 * @return mixed Synthetic native result.
	 */
	public function insert( $table, $data ) {
		$this->inserted  = $data;
		$this->insert_id = $this->next_id++;
		$this->row       = array_merge(
			array(
				'id'            => $this->insert_id,
				'variant_label' => null,
				'is_primary'    => 0,
			),
			$data
		);
		return 1; }
	/**
	 * Apply a synthetic byte-guarded claim or inject lost-write admission.
	 *
	 * @param mixed $sql Synthetic fixture input.
	 * @return mixed Synthetic native result.
	 */
	public function query( $sql ) {
		if ( str_starts_with( $sql, 'SAVEPOINT ' ) ) {
			return 0;
		}
		if ( str_starts_with( $sql, 'RELEASE SAVEPOINT ' ) ) {
			$this->last_error = 'Synthetic idle session discarded the savepoint.';
			return false;
		}
		++$this->updates;
		youtube_link_staging_assert( str_contains( $sql, 'BINARY %i = BINARY %s' ), 'claim preimage uses byte-exact guarded predicates' );
		$args    = $this->prepared_args[0];
		$changes = array();
		for ( $i = 1; $i < 13; $i += 2 ) {
			$changes[ $args[ $i ] ] = $args[ $i + 1 ]; }
		$guarded_columns = array();
		$argument_count = count( $args );
		for ( $i = 13; $i < $argument_count; ++$i ) {
			$column            = $args[ $i ];
			$guarded_columns[] = $column;
			if ( null !== $this->row[ $column ] ) {
				++$i;
				youtube_link_staging_assert( (string) $this->row[ $column ] === $args[ $i ], 'every preimage predicate carries the exact staged value' );
			}
		}
		youtube_link_staging_assert( array_keys( $this->row ) === $guarded_columns, 'every staged preimage cell participates in the guarded update' );
		if ( 'cas' === $this->fault ) {
			return 0; }
		$this->row = array_merge( $this->row, $changes );
		return 1;
	}
}
$api      = ( new ReflectionClass( Attestation_API::class ) )->newInstanceWithoutConstructor();
$instance = new ReflectionProperty( Free_Library_YouTube_API::class, '_instance' );
$instance->setValue( null, $api );
$controller = new Free_Library_REST_Uploads_Controller();
$intent     = array(
	'channel_id'     => 'UCabcdefghijklmnopqrstuv',
	'privacy_status' => 'unlisted',
);
$descriptor = array(
	'video_id'                   => 'AbCdef123_-',
	'channel_id'                 => $intent['channel_id'],
	'privacy_status'             => 'unlisted',
	'upload_status'              => 'processed',
	'embeddable'                 => true,
	'processing_details_present' => true,
	'processing_status'          => 'succeeded',
	'duration_ms'                => 3000,
);
$reset      = static function () use ( $api, $descriptor, $intent ) {
	youtube_link_staging_reset();
	$api->channel    = $intent['channel_id'];
	$api->descriptor = $descriptor;
	$api->after_read = null;
	$api->starts     = 0;
	$db              = new Attestation_DB();
	$db->row         = array(
		'is_encrypted'        => 0,
		'original_filename'   => 'original.mp4',
		'playback_compatible' => 0,
		'source_hash'         => null,
		'date_created'        => '2026-10-31 00:00:00',
		'source_version_id'   => null,
		'variant_label'       => null,
		'is_primary'          => 0,
		'id'                  => 501,
		'item_id'             => 0,
		'author_id'           => 19,
		'file_type'           => 'video',
		'source_type'         => 'youtube',
		'source_value'        => '',
		'version_role'        => 'main',
		'language_code'       => 'zh-Hant-TW',
		'timeline_group'      => 'original',
		'readiness_status'    => 'pending',
		'provider_managed'    => 0,
		'source_metadata'     => json_encode(
			array(
				'youtube_upload_intent' => $intent,
				'lms_upload_claim'      => array(
					'course_id'          => 41,
					'entity_type'        => 'attachment',
					'entity_id'          => 31,
					'role'               => 'main',
					'language_code'      => 'zh-Hant-TW',
					'timeline_group'     => 'original',
					'expected_revision'  => 9,
					'claimed_by_user_id' => 19,
				),
			)
		),
	);
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The disposable fixture installs or replaces its own native database double.
	$GLOBALS['wpdb'] = $db;
	return $db;
};
$call       = static function ( $id = 'AbCdef123_-' ) use ( $controller ) {
	return $controller->claim_provider_upload(
		new YouTube_Link_Staging_Request(
			youtube_link_staging_request_params(
				array(
					'provider'           => 'youtube',
					'library_version_id' => 501,
					'provider_ref'       => $id,
				)
			)
		)
	);
};
foreach ( array(
	'channel_id'        => 'UCzzzzzzzzzzzzzzzzzzzzzz',
	'privacy_status'    => 'public',
	'embeddable'        => false,
	'upload_status'     => '',
	'processing_status' => 'failed',
	'duration_ms'       => 0,
	'video_id'          => 'ZyXwvu98765',
) as $field => $value ) {
	$db                        = $reset();
	$api->descriptor[ $field ] = $value;
	$result                    = $call();
	youtube_link_staging_assert( is_wp_error( $result ) && 0 === $db->updates && 'pending' === $db->row['readiness_status'], 'mismatched/missing evidence must retain pending stage: ' . $field );
}
foreach ( array( 'video_id', 'channel_id', 'privacy_status', 'embeddable', 'upload_status', 'duration_ms' ) as $missing ) {
	$db = $reset();
	unset( $api->descriptor[ $missing ] );
	youtube_link_staging_assert( is_wp_error( $call() ) && 0 === $db->updates, 'missing provider evidence must refuse: ' . $missing );
}
foreach ( array(
	'upload_status'     => 'uploaded',
	'processing_status' => 'processing',
) as $field => $value ) {
	$db                        = $reset();
	$api->descriptor[ $field ] = $value;
	$result                    = $call();
	youtube_link_staging_assert( is_wp_error( $result ) && 'youtube_upload_processing' === $result->get_error_code() && true === $result->get_error_data()['retryable'] && 0 === $db->updates, 'processing remains retryable and unselected' );
}
$db           = $reset();
$api->channel = 'UCzzzzzzzzzzzzzzzzzzzzzz';
youtube_link_staging_assert( is_wp_error( $call() ) && 0 === $db->updates, 'current authorization must match frozen channel' );
foreach ( array( 'channel', 'descriptor' ) as $provider_read ) {
	$db                  = $reset();
	$preimage            = $db->row;
	$refusal             = new WP_Error( 'synthetic_provider_unavailable', 'Synthetic owner metadata refusal.', array( 'status' => 503 ) );
	$api->$provider_read = $refusal;
	youtube_link_staging_assert( $refusal === $call() && 0 === $db->updates && $preimage === $db->row, 'provider errors retain exact identity and staged preimage: ' . $provider_read );
}
$db       = $reset();
$metadata = json_decode( $db->row['source_metadata'], true );
unset( $metadata['youtube_upload_intent'] );
$db->row['source_metadata'] = json_encode( $metadata );
youtube_link_staging_assert( 'youtube_upload_intent_unavailable' === $call()->get_error_code() && 0 === $db->updates, 'legacy pending intent cannot be guessed' );
$db     = $reset();
$result = $call();
$proof  = json_decode( $db->row['source_metadata'], true );
youtube_link_staging_assert( $result instanceof WP_REST_Response && '0' === $db->row['provider_managed'] && 'caller_reported' === $proof['youtube_upload_attestation']['upload_binding'] && 3000 === $proof['youtube_upload_attestation']['duration_ms'] && $intent === $proof['youtube_upload_intent'], 'successful owner attestation stays non-managed and preserves frozen intent' );
$expected_payload = array(
	'library_version_id' => 501,
	'library_version'    => array(
		'id'                  => 501,
		'item_id'             => 0,
		'file_type'           => 'video',
		'original_filename'   => 'original.mp4',
		'version_role'        => 'main',
		'language_code'       => 'zh-Hant-TW',
		'timeline_group'      => 'original',
		'source_version_id'   => 0,
		'readiness_status'    => 'ready',
		'provider'            => 'youtube',
		'provider_ref'        => 'AbCdef123_-',
		'playback_compatible' => true,
		'provider_managed'    => false,
		'source_hash'         => hash( 'sha256', 'youtube:AbCdef123_-' ),
	),
);
youtube_link_staging_assert( 200 === $result->get_status() && $expected_payload === $result->get_data(), 'a committed claim retains its exact canonical HTTP payload without internal attestation fields' );
$replay = $call();
youtube_link_staging_assert( $replay instanceof WP_REST_Response && 200 === $replay->get_status() && $expected_payload === $replay->get_data() && 1 === $db->updates, 'same-id replay returns the same canonical payload and performs no new write' );
youtube_link_staging_assert( 'youtube_upload_rebind_forbidden' === $call( 'ZyXwvu98765' )->get_error_code() && 1 === $db->updates, 'ready stage refuses rebinding' );
$db = $reset();
$api->descriptor['processing_details_present'] = false;
$api->descriptor['processing_status']          = '';
youtube_link_staging_assert( $call() instanceof WP_REST_Response, 'absent optional owner processingDetails does not invent a failure' );
foreach ( array( 'row', 'actor', 'authority', 'driver' ) as $drift ) {
	$db              = $reset();
	$api->after_read = static function () use ( $drift, $db ) {
		if ( 'row' === $drift ) {
			$db->row['source_value'] = 'ZyXwvu98765'; }
		if ( 'actor' === $drift ) {
			$GLOBALS['youtube_link_actor_id'] = 20; }
		if ( 'authority' === $drift ) {
			Free_Library_LMS_Authoring_Adapter::$result = array(
				'decision' => 'deny',
				'reason'   => 'policy_denied',
			); }
		if ( 'driver' === $drift ) {
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The disposable fixture installs or replaces its own native database double.
			$GLOBALS['wpdb'] = new Attestation_DB(); }
	};
	youtube_link_staging_assert( is_wp_error( $call() ) && 0 === $db->updates, 'provider I/O drift cannot claim: ' . $drift );
}
foreach ( array( 'cas', 'readback' ) as $fault ) {
	$db        = $reset();
	$db->fault = $fault;
	youtube_link_staging_assert( is_wp_error( $call() ), 'unacknowledged write/readback must refuse: ' . $fault );
}
$db           = $reset();
$api->channel = new WP_Error( 'youtube_channel_intent_unavailable', 'synthetic refusal' );
$result       = $controller->get_youtube_upload_url( new Attestation_Request( youtube_link_staging_request_params() ) );
youtube_link_staging_assert( is_wp_error( $result ) && 0 === $api->starts && null === $db->inserted, 'channel intent must be proved before upload allocation' );

// Start freezes the canonical media declaration ABI without claiming a provider hash.
$db          = $reset();
$declaration = array(
	'file_name'       => '/private/path/original.mp4',
	'file_type'       => 'video/mp4',
	'file_size'       => 1234,
	'expected_sha256' => str_repeat( 'a', 64 ),
	'privacy_status'  => 'private',
);
$result      = $controller->get_youtube_upload_url( new Attestation_Request( youtube_link_staging_request_params( $declaration ) ) );
$frozen      = json_decode( $db->inserted['source_metadata'], true );
youtube_link_staging_assert( $result instanceof WP_REST_Response && 1 === $api->starts && 'private' === $frozen['youtube_upload_intent']['privacy_status'] && $intent['channel_id'] === $frozen['youtube_upload_intent']['channel_id'], 'start freezes privacy and authenticated channel' );
$declared = $frozen['youtube_upload_intent']['original_declaration'];
youtube_link_staging_assert(
	array(
		'evidence'   => 'declared',
		'filename'   => 'original.mp4',
		'mime_type'  => 'video/mp4',
		'size_bytes' => 1234,
		'sha256'     => str_repeat( 'a', 64 ),
	) === $declared && ! isset( $db->inserted['source_hash'] ),
	'filename/MIME/size/SHA are declared, with no local path or provider-hash claim'
);
foreach ( array( array( 'expected_sha256' => 'invalid' ), array( 'file_size' => -1 ), array( 'file_size' => 1.5 ), array( 'file_name' => array() ) ) as $invalid ) {
	$db     = $reset();
	$result = $controller->get_youtube_upload_url( new Attestation_Request( youtube_link_staging_request_params( $invalid ) ) );
	youtube_link_staging_assert( is_wp_error( $result ) && 0 === $api->starts && null === $db->inserted, 'invalid declarations fail before allocation' );
}

// Ordinary editor uploads retain their URL-only response without a canonical insert.
$db       = $reset();
$preimage = $db->row;
$result   = $controller->get_youtube_upload_url( new Attestation_Request( array() ) );
youtube_link_staging_assert( $result instanceof WP_REST_Response && array( 'upload_url' => 'https://upload.invalid/synthetic' ) === $result->get_data() && null === $db->inserted && 0 === $db->updates && $preimage === $db->row, 'non-LMS YouTube initiation retains its URL-only contract without canonical DML' );

// Test the real fixed-host HTTP adapter separately, with only the token substituted.
$http_api = ( new ReflectionClass( Attestation_HTTP_API::class ) )->newInstanceWithoutConstructor();
foreach ( array( array(), array( array( 'id' => $intent['channel_id'] ), array( 'id' => 'UCzzzzzzzzzzzzzzzzzzzzzz' ) ), array( array( 'id' => $intent['channel_id'] ) ) ) as $index => $items ) {
	$GLOBALS['attestation_responses'] = array(
		array(
			'status' => 200,
			'body'   => array( 'items' => $items ),
		),
	);
	$result                           = $http_api->get_authenticated_channel_id();
	youtube_link_staging_assert( 2 === $index ? $intent['channel_id'] === $result : is_wp_error( $result ), 'authenticated channel list requires exactly one channel' );
}
$GLOBALS['attestation_responses'] = array(
	array(
		'status' => 200,
		'body'   => array(
			'items' => array(
				array(
					'id'                => 'AbCdef123_-',
					'snippet'           => array( 'channelId' => $intent['channel_id'] ),
					'status'            => array(
						'privacyStatus' => 'unlisted',
						'uploadStatus'  => 'processed',
						'embeddable'    => true,
					),
					'processingDetails' => array( 'processingStatus' => 'succeeded' ),
					'contentDetails'    => array( 'duration' => 'PT1M2.125S' ),
					'private_extra'     => 'must-not-escape',
				),
			),
		),
	),
);
$read                             = $http_api->get_uploaded_video_descriptor( 'AbCdef123_-' );
youtube_link_staging_assert( 62125 === $read['duration_ms'] && ! isset( $read['private_extra'] ), 'video descriptor converts duration and drops unallowlisted provider data' );
foreach ( $GLOBALS['attestation_http'] as [ $url, $args ] ) {
	youtube_link_staging_assert( str_starts_with( $url, 'https://www.googleapis.com/youtube/v3/' ) && 0 === $args['redirection'] && 32768 === $args['limit_response_size'], 'metadata transport is fixed-host and bounded' );
}
foreach ( array( null, '', 'PT0S', 'PT-3S', 'P1Y', 'garbage' ) as $duration ) {
	youtube_link_staging_assert( null === Free_Library_YouTube_API::upload_duration_ms( $duration ), 'missing/non-positive durations are not evidence' );
}
echo "YouTube upload attestation tests passed.\n";
