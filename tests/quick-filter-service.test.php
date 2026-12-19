<?php // phpcs:ignore WordPress.Files.FileName.NotHyphenatedLowercase,WordPress.Files.FileName.InvalidClassFileName,Squiz.Commenting.FileComment.WrongStyle -- The mandated CLI fixture declares WordPress stubs; its complete file docblock follows.
/**
 * Fixed quick-filter command faults using the shared native lock protocol host.
 *
 * @package FreeLibrary\Tests
 */

declare( strict_types=1 );

// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed,Generic.Files.OneObjectStructurePerFile.MultipleFound -- This closed CLI host composes fixed native stubs and behavioral assertions in one registered fixture.
require_once __DIR__ . '/settings-lock-regression.php';

/** Finite WordPress error value used by the isolated command. */
class WP_Error {
	/**
	 * Store the finite public refusal.
	 *
	 * @param string              $code Error code.
	 * @param string              $message Public message.
	 * @param array<string,mixed> $data Finite response data.
	 */
	public function __construct( private string $code, private string $message, private array $data = array() ) {}
	/**
	 * Return the public code.
	 *
	 * @return string Code.
	 */
	public function get_error_code(): string {
		return $this->code;
	}
	/**
	 * Return the public data.
	 *
	 * @return array<string,mixed> Response data.
	 */
	public function get_error_data(): array {
		return $this->data;
	}
}

/** Stored object callbacks must never execute during public option decoding. */
class Quick_Filter_Stored_Object {

	/**
	 * Expose an unsafe legacy wakeup through a finite witness.
	 *
	 * @return void
	 */
	public function __wakeup(): void {
		++$GLOBALS['quick_filter_object_wakeups'];
	}
	/**
	 * Expose a native unserialization callback through the same witness.
	 *
	 * @param array<string,mixed> $data Ignored stored fields.
	 * @return void
	 */
	public function __unserialize( array $data ): void {
		unset( $data );
		++$GLOBALS['quick_filter_object_wakeups'];
	}
}

/** The fixed physical pair extends, rather than copies, the native lock host. */
class Quick_Filter_DB extends wpdb {

	/**
	 * Exact physical option bytes; unrelated data is a retained decoy.
	 *
	 * @var array<string,string>
	 */
	public array $physical = array( 'unrelated_option' => 'retained' );
	/**
	 * Selected physical observation fault.
	 *
	 * @var string
	 */
	public string $pair_fault = '';
	/**
	 * Number of physical pair observations.
	 *
	 * @var int
	 */
	public int $pair_reads = 0;
	/**
	 * Controlled after-read interleaving.
	 *
	 * @var Closure|null
	 */
	public ?Closure $pair_hook = null;

	/**
	 * Bind only the fixed option pair or delegate native session metadata.
	 *
	 * @param string $template Fixed prepared SQL.
	 * @param mixed  ...$args Native values.
	 * @return mixed Prepared token.
	 */
	public function prepare( $template, ...$args ) {
		if ( ! str_starts_with( $template, 'SELECT option_name, option_value ' ) ) {
			return parent::prepare( $template, ...$args );
		}
		quick_filter_assert( array( $this->options, 'free_library_quick_filters', 'free_library_quick_filters_enabled' ) === $args, 'The reader is restricted to the two fixed keys.' );
		$token                    = 'pair-' . count( $this->prepared );
		$this->prepared[ $token ] = array(
			'operation' => 'pair',
			'template'  => $template,
			'args'      => $args,
		);
		return $token;
	}

	/**
	 * Return fresh physical metadata or the selected finite observation fault.
	 *
	 * @param string $sql Prepared pair token or native transaction observation.
	 * @return mixed Native count or finite malformed observation.
	 * @throws RuntimeException For the selected synthetic read throw.
	 */
	public function query( $sql ) {
		if ( ! str_starts_with( $sql, 'pair-' ) ) {
			return parent::query( $sql );
		}
		$this->queries[] = $sql;
		++$this->pair_reads;
		$rows = array();
		foreach ( array( 'free_library_quick_filters', 'free_library_quick_filters_enabled' ) as $name ) {
			if ( array_key_exists( $name, $this->physical ) ) {
				$rows[] = (object) array(
					'option_name'  => $name,
					'option_value' => $this->physical[ $name ],
				);
			}
		}
		$this->last_result = $rows;
		$this->num_rows    = count( $rows );
		if ( $this->pair_hook ) {
			( $this->pair_hook )( $this );
		}
		if ( 'throw' === $this->pair_fault ) {
			throw new RuntimeException( 'Synthetic physical read failure.' );
		}
		if ( 'error' === $this->pair_fault ) {
			$this->last_error = 'private synthetic diagnostic';
		}
		if ( 'nonlist' === $this->pair_fault ) {
			$this->last_result = array( 3 => (object) array() );
		}
		if ( 'row' === $this->pair_fault ) {
			$this->last_result = array( array() );
			$this->num_rows    = 1;
		}
		if ( 'unknown' === $this->pair_fault ) {
			$this->last_result = array(
				(object) array(
					'option_name'  => 'unrelated_option',
					'option_value' => 'retained',
				),
			);
			$this->num_rows    = 1;
		}
		if ( 'duplicate' === $this->pair_fault ) {
			$this->last_result = array(
				(object) array(
					'option_name'  => 'free_library_quick_filters',
					'option_value' => 'a:0:{}',
				),
				(object) array(
					'option_name'  => 'free_library_quick_filters',
					'option_value' => 'a:0:{}',
				),
			);
			$this->num_rows    = 2;
		}
		return match ( $this->pair_fault ) {
			'false' => false,
			'null' => null,
			'count_string' => (string) $this->num_rows,
			'count_bool' => true,
			'count_float' => 0.0,
			'negative' => -1,
			'overflow' => 3,
			default => $this->num_rows,
		};
	}
}

/** Controlled result of the existing, independently tested cache-completion API. */
class Free_Library_Public_Cache_Completion {

	/**
	 * Attempt the fixed effect once with the configured interleaving.
	 *
	 * @return bool Synthetic acknowledgment.
	 */
	public static function complete(): bool {
		++$GLOBALS['quick_filter_cache_calls'];
		if ( $GLOBALS['quick_filter_cache_hook'] ) {
			( $GLOBALS['quick_filter_cache_hook'] )();
		}
		return $GLOBALS['quick_filter_cache_result'];
	}
}

/**
 * Require a fixture invariant without printing physical data.
 *
 * @param bool   $condition Condition.
 * @param string $message Finite description.
 * @return void
 */
function quick_filter_assert( bool $condition, string $message ): void {
	$GLOBALS['quick_filter_assertions'] = ( $GLOBALS['quick_filter_assertions'] ?? 0 ) + 1;
	settings_lock_assert( $condition, $message );
}
/**
 * Return the native synthetic actor.
 *
 * @return int Current actor.
 */
function get_current_user_id(): int {
	return $GLOBALS['quick_filter_actor'];
}
/**
 * Preserve the approved editor/admin distinction.
 *
 * @return bool Current catalogue authority.
 * @throws RuntimeException For a selected optional membership failure.
 */
function free_library_is_editor_or_admin(): bool {
	if ( ! empty( $GLOBALS['quick_filter_authority_throw'] ) ) {
		throw new RuntimeException( 'Synthetic membership failure.' );
	}
	return $GLOBALS['quick_filter_approved'] && in_array( $GLOBALS['quick_filter_role'], array( 'editor', 'admin' ), true );
}
/**
 * Return the public tenant URL.
 *
 * @return string Public home URL.
 */
function home_url(): string {
	return $GLOBALS['quick_filter_home'];
}
/**
 * Return the fixture's fixed translated copy.
 *
 * @param string $message Message.
 * @param string $domain Domain.
 * @return string Message.
 */
function __( string $message, string $domain ): string {
	unset( $domain );
	return $message;
}
/**
 * Retain existing string sanitation for admitted strings.
 *
 * @param string $value Admitted string.
 * @return string Sanitized string.
 */
function sanitize_text_field( string $value ): string {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Implement only this isolated host sanitation primitive; production calls WordPress.
	return trim( strip_tags( $value ) );
}
/**
 * Match WordPress array serialization for admitted option values.
 *
 * @param mixed $value Native value.
 * @return mixed Serialized arrays or original scalar.
 */
function maybe_serialize( mixed $value ): mixed {
	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Model WordPress serialized physical option bytes, including the deliberately rejected stored-object witness.
	return is_array( $value ) || is_object( $value ) ? serialize( $value ) : $value;
}
/**
 * Recognize the finite stored serialization forms used in these cases.
 *
 * @param string $value Physical bytes.
 * @return bool Whether decoding is required.
 */
function is_serialized( string $value ): bool {
	return 'N;' === $value || 1 === preg_match( '/\A[aObidsC]:/', $value );
}
/**
 * Encode the public wire projection.
 *
 * @param mixed $value Native state.
 * @param int   $flags Encoding flags.
 * @return string|false JSON.
 */
function wp_json_encode( mixed $value, int $flags = 0 ): string|false {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Implement the isolated host WordPress JSON stub, including object-map encoding.
	return json_encode( $value, $flags );
}
/**
 * Observe fixed option-cache invalidation and its selected interleaving.
 *
 * @param string $key Cache key.
 * @param string $group Cache group.
 * @return bool A cache miss is deliberately a false acknowledgment.
 */
function wp_cache_delete( string $key, string $group ): bool {
	$GLOBALS['quick_filter_cache_deletes'][] = array( $key, $group );
	if ( $GLOBALS['quick_filter_cache_delete_hook'] ) {
		( $GLOBALS['quick_filter_cache_delete_hook'] )();
	}
	return false;
}
/**
 * Apply a controlled WP option effect, retaining earlier effects on failure.
 *
 * @param string $name Fixed key.
 * @param mixed  $value Admitted value.
 * @param bool   $add Whether this is the absent-row operation.
 * @param mixed  $autoload Explicit add autoload value.
 * @return bool Synthetic native acknowledgment.
 * @throws RuntimeException For a selected option effect failure.
 */
function quick_filter_write( string $name, mixed $value, bool $add, mixed $autoload = null ): bool {
	$db                               = $GLOBALS['wpdb'];
	$GLOBALS['quick_filter_writes'][] = array( $name, $add, $autoload );
	$fault                            = $GLOBALS['quick_filter_write_faults'][ $name ] ?? '';
	if ( 'throw' === $fault ) {
		throw new RuntimeException( 'Synthetic option effect throw.' );
	}
	$raw  = (string) maybe_serialize( $value );
	$same = array_key_exists( $name, $db->physical ) && $db->physical[ $name ] === $raw;
	if ( 'no_write' !== $fault && ( ! $add || ! array_key_exists( $name, $db->physical ) ) ) {
		$db->physical[ $name ] = $raw;
	}
	if ( $GLOBALS['quick_filter_write_hook'] ) {
		( $GLOBALS['quick_filter_write_hook'] )( $db, $name );
	}
	return ! $same && ! in_array( $fault, array( 'no_write', 'apply_false' ), true );
}
/**
 * Observe the existing-row option API.
 *
 * @param string $name Fixed option.
 * @param mixed  $value Desired value.
 * @return bool Native acknowledgment.
 */
function update_option( string $name, mixed $value ): bool {
	return quick_filter_write( $name, $value, false );
}
/**
 * Observe the explicit non-autoloading absent-row option API.
 *
 * @param string $name Fixed option.
 * @param mixed  $value Desired value.
 * @param string $deprecated WordPress compatibility argument.
 * @param bool   $autoload Explicit autoload choice.
 * @return bool Native acknowledgment.
 */
function add_option( string $name, mixed $value, string $deprecated = '', bool $autoload = true ): bool {
	unset( $deprecated );
	return quick_filter_write( $name, $value, true, $autoload );
}

require_once __DIR__ . '/../free-library/includes/services/class-free-library-quick-filter-service.php';

/**
 * Reset one independent native owner and finite fault controls.
 *
 * @return Quick_Filter_DB Owned host.
 */
function quick_filter_context(): Quick_Filter_DB {
	$db = new Quick_Filter_DB();
	wpdb::bind( $db );
	$GLOBALS['settings_lock_blog']             = 7;
	$GLOBALS['settings_lock_blog_callback']    = null;
	$GLOBALS['quick_filter_actor']             = 19;
	$GLOBALS['quick_filter_role']              = 'editor';
	$GLOBALS['quick_filter_approved']          = true;
	$GLOBALS['quick_filter_authority_throw']   = false;
	$GLOBALS['quick_filter_home']              = 'https://example.test/library';
	$GLOBALS['quick_filter_writes']            = array();
	$GLOBALS['quick_filter_cache_deletes']     = array();
	$GLOBALS['quick_filter_write_faults']      = array();
	$GLOBALS['quick_filter_write_hook']        = null;
	$GLOBALS['quick_filter_cache_delete_hook'] = null;
	$GLOBALS['quick_filter_cache_hook']        = null;
	$GLOBALS['quick_filter_cache_result']      = true;
	$GLOBALS['quick_filter_cache_calls']       = 0;
	return $db;
}
/**
 * Build a complete revisioned command from an admitted physical read.
 *
 * @param array<string,mixed> $changes Selected test fields.
 * @return array<string,mixed> Complete command.
 */
function quick_filter_payload( array $changes = array() ): array {
	$state = Free_Library_Quick_Filter_Service::read();
	quick_filter_assert( is_array( $state ), 'Command setup requires an admitted state.' );
	return array_merge(
		array(
			'expected_revision' => $state['revision'],
			'filters'           => array(),
			'enabled'           => false,
			'expected_user_id'  => 19,
		),
		$changes
	);
}
/**
 * Require only the finite ordinary error envelope.
 *
 * @param mixed  $value Service result.
 * @param string $code Expected code.
 * @param int    $status Expected status.
 * @return void
 */
function quick_filter_error( mixed $value, string $code, int $status ): void {
	quick_filter_assert( $value instanceof WP_Error && $code === $value->get_error_code() && array( 'status' => $status ) === $value->get_error_data(), 'Expected finite quick-filter refusal: ' . $code );
}

$db     = quick_filter_context();
$absent = Free_Library_Quick_Filter_Service::read();
quick_filter_assert( is_array( $absent ) && 1 === $absent['schema_version'] && true === $absent['enabled'] && array() === $absent['filters'] && 1 === preg_match( '/\A[a-f0-9]{64}\z/', $absent['revision'] ), 'Absent public configuration has truthful defaults and revision.' );
quick_filter_assert( array() === $GLOBALS['quick_filter_writes'] && array() === $GLOBALS['quick_filter_cache_deletes'] && 0 === $db->native_acquires && ! $db->suppressed, 'Public reads do not write, invalidate, acquire locks or retain suppression.' );
$db->active = true;
quick_filter_assert( is_array( Free_Library_Quick_Filter_Service::read() ) && $db->active, 'A public read may observe borrowed SQL without completing it.' );
$db->active = false;
foreach ( array( '', '0', '1', 'false', 'true', 'b:0;', 'b:1;', 'i:0;', 'i:1;' ) as $raw_enabled ) {
	$db->physical['free_library_quick_filters_enabled'] = $raw_enabled;
	$state = Free_Library_Quick_Filter_Service::read();
	quick_filter_assert( is_array( $state ) && is_bool( $state['enabled'] ), 'Finite historical enabled forms normalize without persistent conversion.' );
	quick_filter_assert( $raw_enabled === $db->physical['free_library_quick_filters_enabled'] && array() === $GLOBALS['quick_filter_writes'], 'Historical physical enabled bytes are retained.' );
}
$db->physical['free_library_quick_filters_enabled'] = '';
$present = Free_Library_Quick_Filter_Service::read();
quick_filter_assert( false === $present['enabled'] && $present['revision'] !== $absent['revision'], 'Presence and canonical false affect the exact revision.' );
$db->physical['free_library_quick_filters'] = maybe_serialize(
	array(
		array(
			'label'  => 'Historical',
			'icon'   => '',
			'params' => array(),
		),
	)
);
$empty                                      = Free_Library_Quick_Filter_Service::read();
quick_filter_assert( is_object( $empty['filters'][0]['params'] ) && str_contains( wp_json_encode( $empty ), '"params":{}' ), 'Historical empty parameter arrays project as JSON objects.' );
$db = quick_filter_context();
$db->physical['free_library_quick_filters_enabled'] = 'false';
$word_false = Free_Library_Quick_Filter_Service::read();
$db->physical['free_library_quick_filters_enabled'] = '';
$empty_false                                        = Free_Library_Quick_Filter_Service::read();
quick_filter_assert( false === $word_false['enabled'] && false === $empty_false['enabled'] && $word_false['revision'] !== $empty_false['revision'], 'Different exact physical false forms have different revisions despite an identical public boolean.' );
quick_filter_error(
	Free_Library_Quick_Filter_Service::update(
		array(
			'expected_revision' => $word_false['revision'],
			'filters'           => array(),
			'enabled'           => false,
		)
	),
	'quick_filters_conflict',
	409
);
quick_filter_assert( array() === $GLOBALS['quick_filter_writes'] && array() === $GLOBALS['quick_filter_cache_deletes'], 'A logically equivalent raw-byte change is still a conflict without option/cache effects.' );
foreach ( array( 'false', 'null', 'count_string', 'count_bool', 'count_float', 'negative', 'overflow', 'error', 'nonlist', 'row', 'unknown', 'duplicate', 'throw' ) as $fault ) {
	$db             = quick_filter_context();
	$db->pair_fault = $fault;
	quick_filter_error( Free_Library_Quick_Filter_Service::read(), 'quick_filters_unavailable', 503 );
	quick_filter_assert( array() === $GLOBALS['quick_filter_writes'] && ! $db->suppressed, 'Unknown physical observations retain data and suppression.' );
}
foreach ( array(
	'garbage',
	'a:1:{}',
	'O:8:"stdClass":0:{}',
	maybe_serialize( array( 'sparse' => array() ) ),
	maybe_serialize(
		array(
			array(
				'label'  => 'x',
				'icon'   => '',
				'params' => array( 'nested' => array() ),
			),
		)
	),
	maybe_serialize(
		array(
			array(
				'label'  => '   ',
				'icon'   => '',
				'params' => array(),
			),
		)
	),
) as $bad_filters ) {
	$db = quick_filter_context();
	$db->physical['free_library_quick_filters'] = $bad_filters;
	quick_filter_error( Free_Library_Quick_Filter_Service::read(), 'quick_filters_unavailable', 503 );
	quick_filter_assert( $bad_filters === $db->physical['free_library_quick_filters'] && array() === $GLOBALS['quick_filter_writes'], 'Malformed stored filters are retained without writeback.' );
}
$db                                     = quick_filter_context();
$GLOBALS['quick_filter_object_wakeups'] = 0;
$db->physical['free_library_quick_filters'] = maybe_serialize( new Quick_Filter_Stored_Object() );
quick_filter_error( Free_Library_Quick_Filter_Service::read(), 'quick_filters_unavailable', 503 );
quick_filter_assert( 0 === $GLOBALS['quick_filter_object_wakeups'] && array() === $GLOBALS['quick_filter_writes'], 'Serialized object callbacks cannot execute or repair malformed public state.' );
$db                                      = quick_filter_context();
$payload                                 = quick_filter_payload();
$GLOBALS['quick_filter_authority_throw'] = true;
quick_filter_error( Free_Library_Quick_Filter_Service::update( $payload ), 'quick_filters_unavailable', 503 );
quick_filter_assert( 0 === $db->native_acquires && array() === $GLOBALS['quick_filter_writes'] && array() === $GLOBALS['quick_filter_cache_deletes'], 'A throwing optional membership authority refuses before target work.' );

foreach ( array( '2', 'yes', 'b:2;', 'a:0:{}', 'N;' ) as $bad_enabled ) {
	$db = quick_filter_context();
	$db->physical['free_library_quick_filters_enabled'] = $bad_enabled;
	quick_filter_error( Free_Library_Quick_Filter_Service::read(), 'quick_filters_unavailable', 503 );
}
$db      = quick_filter_context();
$payload = quick_filter_payload();
foreach ( array( null, '19', 19.0, true, 0, -1, 20, array() ) as $bad_actor ) {
	quick_filter_error(
		Free_Library_Quick_Filter_Service::update(
			array_merge(
				$payload,
				array(
					'expected_user_id' => $bad_actor,
					'filters'          => null,
				)
			)
		),
		'quick_filters_principal_changed',
		403
	);
}
quick_filter_assert( array() === $GLOBALS['quick_filter_writes'] && array() === $GLOBALS['quick_filter_cache_deletes'] && 0 === $db->native_acquires, 'Principal input refusal precedes business, lock and effects.' );
foreach ( array( 'subscriber', 'unapproved', 'anonymous' ) as $quick_role ) {
	$db                               = quick_filter_context();
	$payload                          = quick_filter_payload();
	$GLOBALS['quick_filter_role']     = 'subscriber' === $quick_role ? 'subscriber' : 'editor';
	$GLOBALS['quick_filter_approved'] = 'unapproved' !== $quick_role;
	$GLOBALS['quick_filter_actor']    = 'anonymous' === $quick_role ? 0 : 19;
	quick_filter_error( Free_Library_Quick_Filter_Service::update( $payload ), 'quick_filters_forbidden', 403 );
	quick_filter_assert( 0 === $db->native_acquires && array() === $GLOBALS['quick_filter_writes'], 'Catalogue authority is required before target work.' );
}
foreach ( array( null, true, '', 'BAD', str_repeat( 'A', 64 ) ) as $revision ) {
	$db = quick_filter_context();
	quick_filter_error( Free_Library_Quick_Filter_Service::update( array( 'expected_revision' => $revision ) ), 'quick_filters_revision_required', 400 );
}
foreach ( array(
	null,
	'list',
	array( 1 => array() ),
	array( array() ),
	array(
		array(
			'label'  => 1,
			'icon'   => '',
			'params' => array(),
		),
	),
	array(
		array(
			'label'  => '',
			'icon'   => '',
			'params' => array(),
			'extra'  => '',
		),
	),
	array(
		array(
			'label'  => '',
			'icon'   => '',
			'params' => array( 'x' => 1 ),
		),
	),
) as $filters ) {
	$db = quick_filter_context();
	quick_filter_error( Free_Library_Quick_Filter_Service::update( quick_filter_payload( array( 'filters' => $filters ) ) ), 'quick_filters_invalid', 400 );
	quick_filter_assert( array() === $GLOBALS['quick_filter_writes'] && 0 === $db->native_acquires, 'Malformed DTO rows have no effects.' );
}
foreach ( array( '', ' ', " \t\n" ) as $empty_label ) {
	$db = quick_filter_context();
	quick_filter_error(
		Free_Library_Quick_Filter_Service::update(
			quick_filter_payload(
				array(
					'filters' => array(
						array(
							'label'  => $empty_label,
							'icon'   => '',
							'params' => array(),
						),
					),
				)
			)
		),
		'quick_filters_invalid',
		400
	);
	quick_filter_assert( array() === $GLOBALS['quick_filter_writes'] && 0 === $db->native_acquires, 'An empty filter label has no effects.' );
}
$db      = quick_filter_context();
$payload = quick_filter_payload( array( 'expected_revision' => str_repeat( 'a', 64 ) ) );
quick_filter_error( Free_Library_Quick_Filter_Service::update( $payload ), 'quick_filters_conflict', 409 );
quick_filter_assert( array() === $GLOBALS['quick_filter_cache_deletes'] && array() === $GLOBALS['quick_filter_writes'] && 1 === $db->native_releases, 'Revision conflict has no option/cache effects and releases its own lock.' );
foreach ( array( 'active', 'unknown', 'busy' ) as $work ) {
	$db      = quick_filter_context();
	$payload = quick_filter_payload();
	if ( 'busy' === $work ) {
		$db->set_lock_owner( 'fl_quick_filters_' . substr( hash( 'sha256', DB_NAME . '|wp_|7' ), 0, 40 ), '202' );
	} else {
		$db->$work = true;
	}
	quick_filter_error( Free_Library_Quick_Filter_Service::update( $payload ), 'busy' === $work ? 'quick_filters_busy' : 'quick_filters_unavailable', 'busy' === $work ? 409 : 503 );
	quick_filter_assert( array() === $GLOBALS['quick_filter_writes'] && 0 === $db->native_releases, 'Borrowed work and foreign scopes receive no writes or cleanup.' );
}
$db    = quick_filter_context();
$saved = Free_Library_Quick_Filter_Service::update(
	quick_filter_payload(
		array(
			'unrelated_option' => 'attacker',
			'filters'          => array(
				array(
					'label'  => '<b> Recent </b>',
					'icon'   => '',
					'params' => array(
						'unknown' => '<b>x</b>',
						0         => 'zero',
						'01'      => 'leading',
						9         => 'nine',
					),
				),
			),
		)
	)
);
quick_filter_assert( is_array( $saved ) && 'Quick filters updated.' === $saved['message'] && false === $saved['enabled'] && 'Recent' === $saved['filters'][0]['label'], 'Approved editors save complete sanitized state, including explicit false.' );
quick_filter_assert( 'retained' === $db->physical['unrelated_option'] && '' === $db->physical['free_library_quick_filters_enabled'] && array( 'free_library_quick_filters_enabled', true, false ) === $GLOBALS['quick_filter_writes'][1], 'Absent false uses non-autoloading add and cannot touch unrelated options.' );
quick_filter_assert(
	is_object( $saved['filters'][0]['params'] ) && array(
		'unknown' => 'x',
		0         => 'zero',
		'01'      => 'leading',
		9         => 'nine',
	) === (array) $saved['filters'][0]['params'],
	'Unknown and numeric parameter keys retain decoded spelling/order and encode as objects.'
);
$payload = quick_filter_payload(
	array(
		'filters' => array(
			array(
				'label'  => 'Numeric',
				'icon'   => '',
				'params' => array( 'zero', 'one' ),
			),
		),
	)
);
unset( $payload['expected_user_id'] );
$numeric_map_saved = Free_Library_Quick_Filter_Service::update( $payload );
quick_filter_assert( is_array( $numeric_map_saved ) && is_object( $numeric_map_saved['filters'][0]['params'] ) && str_contains( wp_json_encode( $numeric_map_saved ), '"params":{"0":"zero","1":"one"}' ), 'Optional actor omission and decoded numeric-only maps are admitted and project as JSON objects.' );
$payload = quick_filter_payload();
quick_filter_assert( is_array( Free_Library_Quick_Filter_Service::update( $payload ) ), 'A logical false/no-op update succeeds only after physical proof.' );
quick_filter_assert( is_array( Free_Library_Quick_Filter_Service::update( quick_filter_payload() ) ), 'A complete no-op including canonical false still requires and passes physical proof.' );
foreach ( array( 'apply_false', 'no_write', 'throw' ) as $fault ) {
	$db      = quick_filter_context();
	$payload = quick_filter_payload();
	$GLOBALS['quick_filter_write_faults']['free_library_quick_filters_enabled'] = $fault;
	$result = Free_Library_Quick_Filter_Service::update( $payload );
	if ( 'apply_false' === $fault ) {
		quick_filter_assert( is_array( $result ), 'False API acknowledgment may still have a physically proved effect.' );
	} else {
		quick_filter_error( $result, 'quick_filters_unconfirmed', 500 );
	}
	quick_filter_assert( 'a:0:{}' === $db->physical['free_library_quick_filters'] && 1 === $db->native_releases, 'A later failed option effect retains the earlier proved write and releases only its scope.' );
}
$db                                 = quick_filter_context();
$payload                            = quick_filter_payload();
$GLOBALS['quick_filter_write_hook'] = static function ( Quick_Filter_DB $owner, string $name ): void {
	unset( $name );
	$owner->pair_fault = 'false';
};
quick_filter_error( Free_Library_Quick_Filter_Service::update( $payload ), 'quick_filters_unconfirmed', 500 );
quick_filter_assert( isset( $db->physical['free_library_quick_filters'] ) && ! isset( $db->physical['free_library_quick_filters_enabled'] ), 'Uncertain first-row readback stops before the second effect and retains the first row.' );
$db                                   = quick_filter_context();
$payload                              = quick_filter_payload();
$GLOBALS['quick_filter_cache_result'] = false;
$cache_failed                         = Free_Library_Quick_Filter_Service::update( $payload );
quick_filter_assert( $cache_failed instanceof WP_Error && 'quick_filters_committed_cache_failed' === $cache_failed->get_error_code() && array( 'status', 'configuration_written', 'state' ) === array_keys( $cache_failed->get_error_data() ) && true === $cache_failed->get_error_data()['configuration_written'] && 1 === $cache_failed->get_error_data()['state']['schema_version'] && false === $cache_failed->get_error_data()['state']['enabled'], 'Known-written cache failure carries only the complete admitted state marker.' );
$db                                 = quick_filter_context();
$payload                            = quick_filter_payload();
$GLOBALS['quick_filter_cache_hook'] = static function (): void {
	throw new RuntimeException( 'Synthetic fixed cache completion failure.' );
};
$cache_threw                        = Free_Library_Quick_Filter_Service::update( $payload );
quick_filter_assert( $cache_threw instanceof WP_Error && 'quick_filters_committed_cache_failed' === $cache_threw->get_error_code() && true === $cache_threw->get_error_data()['configuration_written'], 'A cache throw is known-written only after independent complete-pair reproof.' );
$db            = quick_filter_context();
$payload       = quick_filter_payload();
$db->pair_hook = static function (): void {
	$GLOBALS['quick_filter_authority_throw'] = true;
};
quick_filter_error( Free_Library_Quick_Filter_Service::update( $payload ), 'quick_filters_unavailable', 503 );
quick_filter_assert( array() === $GLOBALS['quick_filter_writes'] && array() === $GLOBALS['quick_filter_cache_deletes'] && 1 === $db->native_releases, 'Under-lock membership failure before effects is unavailable and releases only the captured scope.' );
$db                                 = quick_filter_context();
$payload                            = quick_filter_payload();
$GLOBALS['quick_filter_write_hook'] = static function (): void {
	$GLOBALS['quick_filter_authority_throw'] = true;
};
quick_filter_error( Free_Library_Quick_Filter_Service::update( $payload ), 'quick_filters_unconfirmed', 500 );
quick_filter_assert( isset( $db->physical['free_library_quick_filters'] ) && ! isset( $db->physical['free_library_quick_filters_enabled'] ), 'A throwing authority after the first effect retains it and stops the command.' );
$db            = quick_filter_context();
$db->pair_hook = static function (): void {
	wpdb::bind( new Quick_Filter_DB() );
};
quick_filter_error( Free_Library_Quick_Filter_Service::read(), 'quick_filters_unavailable', 503 );
quick_filter_assert( ! $db->suppressed && array() === $GLOBALS['wpdb']->queries && array() === $GLOBALS['wpdb']->prepared, 'Public read restores only the original suppression state after driver replacement.' );

foreach ( array( 'actor', 'driver', 'tenant', 'lease' ) as $drift ) {
	foreach ( array( 'write', 'cache' ) as $point ) {
		$db      = quick_filter_context();
		$payload = quick_filter_payload();
		$change  = static function () use ( $db, $drift ): void {
			if ( 'actor' === $drift ) {
				$GLOBALS['quick_filter_actor'] = 20;
			}
			if ( 'driver' === $drift ) {
				wpdb::bind( new Quick_Filter_DB() );
			}
			if ( 'tenant' === $drift ) {
				$GLOBALS['quick_filter_home'] = 'https://other.example.test';
			}
			if ( 'lease' === $drift ) {
				$db->reconnect( '202' );
				$db->set_lock_owner( 'fl_quick_filters_' . substr( hash( 'sha256', DB_NAME . '|wp_|7' ), 0, 40 ), '202' );
			}
		};
		if ( 'write' === $point ) {
			$GLOBALS['quick_filter_write_hook'] = $change;
		} else {
			$GLOBALS['quick_filter_cache_hook'] = $change;
		}
		quick_filter_error( Free_Library_Quick_Filter_Service::update( $payload ), 'quick_filters_unconfirmed', 500 );
		quick_filter_assert( isset( $db->physical['free_library_quick_filters'] ), 'Owner drift never rolls back an earlier physical effect.' );
		if ( 'driver' === $drift ) {
			quick_filter_assert( array() === $GLOBALS['wpdb']->queries && array() === $GLOBALS['wpdb']->prepared, 'Replacement drivers receive no read or cleanup.' );
		}
		if ( 'lease' === $drift ) {
			quick_filter_assert( 0 === $db->native_releases && in_array( '202', $db->images->owners, true ), 'Successor native ownership is never released.' );
		}
	}
}
$db                                 = quick_filter_context();
$payload                            = quick_filter_payload();
$GLOBALS['quick_filter_cache_hook'] = static function () use ( $db ): void {
	$db->physical['free_library_quick_filters_enabled'] = '1';
};
quick_filter_error( Free_Library_Quick_Filter_Service::update( $payload ), 'quick_filters_unconfirmed', 500 );
quick_filter_assert( '1' === $db->physical['free_library_quick_filters_enabled'], 'Cache-boundary target drift is retained without a known-written marker or rollback.' );

// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Emit only the CLI fixture result to stdout; no browser or filesystem destination.
fwrite( STDOUT, 'Quick-filter service tests passed (' . $GLOBALS['quick_filter_assertions'] . " assertions).\n" );
