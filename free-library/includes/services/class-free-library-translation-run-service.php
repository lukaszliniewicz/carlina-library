<?php
/**
 * Durable, caller-driven passive metadata translation runs.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-free-library-translation-runs-schema.php';
require_once __DIR__ . '/class-free-library-translation-run-domain.php';
require_once __DIR__ . '/class-free-library-translation-run-repository.php';
require_once __DIR__ . '/class-free-library-translation-run-planner.php';
require_once __DIR__ . '/class-free-library-translation-run-check-settler.php';
if ( ! class_exists( 'Free_Library_Transaction_State' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-transaction-state.php';
}

/**
 * Coordinates lease-backed translation units without a worker or provider.
 *
 * One unit is one field of one item. The journal stores identity, frozen
 * guards, lease proofs and outcomes, and the bounded packet text a claim hands
 * out (unit_json) or a worker hands back (handed_json); both are cleared as
 * units end. Canonical source and translated text stay in the Library rows.
 */
final class Free_Library_Translation_Run_Service {
	/**
	 * Lease duration in seconds.
	 */
	const LEASE_SECONDS = 900;

	/**
	 * Extra grace before an interrupted submission is finalised lazily.
	 */
	const SUBMITTING_GRACE_SECONDS = 300;

	/**
	 * Reserved bytes for packet punctuation beyond the measured units.
	 */
	const PACKET_HEADROOM = 1024;

	/**
	 * Terminal batch statuses.
	 *
	 * @var list<string>
	 */
	const TERMINAL_BATCH_STATUSES = array( 'submitted', 'returned', 'cancelled' );

	/**
	 * Open unit states.
	 *
	 * @var list<string>
	 */
	const OPEN_STATES = array( 'pending', 'leased', 'problem' );

	/**
	 * Unit endings a translate pass may count.
	 *
	 * @var list<string>
	 */
	const TRANSLATE_ENDINGS = array( 'saved', 'in_review', 'published', 'skipped', 'refused', 'failed', 'cancelled' );

	/**
	 * Unit endings a check pass may count.
	 *
	 * @var list<string>
	 */
	const CHECK_ENDINGS = array( 'confirmed', 'corrected', 'doubted', 'skipped', 'refused', 'failed', 'cancelled' );

	/**
	 * Every finite run operation.
	 *
	 * @var list<string>
	 */
	const ACTIONS = array( 'start', 'overview', 'status', 'list', 'claim', 'get_batch', 'renew', 'release', 'submit', 'cancel', 'delete' );

	/**
	 * Run operations that a run started before the units table cannot serve.
	 *
	 * @var list<string>
	 */
	const UNITS_TABLE_ACTIONS = array( 'claim', 'get_batch', 'renew', 'release', 'submit' );

	/**
	 * The worker label pattern from the shared protocol.
	 */
	const WORKER_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9 ._:\/()+-]{0,79}$/D';

	/**
	 * wpdb-like journal database.
	 *
	 * @var object
	 */
	private $database;

	/**
	 * Native Library authority and metadata bridge.
	 *
	 * @var Free_Library_Translation_Run_Domain_Interface
	 */
	private $domain;

	/**
	 * Run journal SQL repository.
	 *
	 * @var Free_Library_Translation_Run_Repository
	 */
	private $repository;

	/**
	 * Request-local run-table readiness memo.
	 *
	 * @var bool|null
	 */
	private $run_tables_ready = null;

	/**
	 * Request-local per-run editable-item memo.
	 *
	 * @var array<string,bool>
	 */
	private $run_editable_cache = array();

	/**
	 * Request-local per-item snapshot memo for one operation.
	 *
	 * @var array<int,array<string,mixed>|WP_Error>
	 */
	private $snapshot_cache = array();

	/**
	 * Build the service over the canonical run journal.
	 *
	 * @param object|null                                        $database Optional wpdb-like database.
	 * @param Free_Library_Translation_Run_Domain_Interface|null $domain   Optional authority bridge.
	 */
	public function __construct( $database = null, $domain = null ) {
		global $wpdb;
		$this->database   = $database ?? $wpdb;
		$this->repository = new Free_Library_Translation_Run_Repository( $this->database );
		$this->domain     = $domain instanceof Free_Library_Translation_Run_Domain_Interface ? $domain : new Free_Library_Translation_Run_Domain();
	}

	/**
	 * Execute one finite translation-run operation.
	 *
	 * @param string              $action Operation name.
	 * @param array<string,mixed> $args   Operation arguments.
	 * @param int                 $actor  Explicit current WordPress user.
	 * @return array<string,mixed>|WP_Error Operation reply or a bounded error.
	 */
	public function execute( string $action, array $args, int $actor ) {
		if ( ! in_array( $action, self::ACTIONS, true ) ) {
			return $this->error( 'translation_action_invalid', 400 );
		}
		$gate = $this->gate( $actor );
		if ( is_wp_error( $gate ) ) {
			return $gate;
		}
		$this->snapshot_cache = array();

		try {
			if ( 'start' === $action ) {
				return $this->start( $args, $actor );
			}
			if ( 'overview' === $action ) {
				return $this->overview( $args, $actor );
			}
			if ( 'list' === $action ) {
				return $this->list_runs( $args, $actor );
			}
			$run_key = $args['run'] ?? null;
			if ( ! is_string( $run_key ) || 1 !== preg_match( '/^[A-Za-z0-9-]{1,64}$/D', $run_key ) ) {
				return $this->error( 'translation_run_invalid', 400 );
			}
			$run = $this->read_run( $run_key );
			if ( is_wp_error( $run ) ) {
				return $run;
			}
			$authority = $this->authorize_run( $run, $actor, in_array( $action, array( 'status', 'cancel', 'delete' ), true ) );
			if ( is_wp_error( $authority ) ) {
				return $authority;
			}
			if ( in_array( $action, self::UNITS_TABLE_ACTIONS, true ) && ! $run['units_table'] ) {
				return new WP_Error( 'translation_run_outdated', __( 'Start a new run.', 'free-library' ), array( 'status' => 409 ) );
			}
			if ( 'status' === $action ) {
				$detail = $args['detail'] ?? false;
				if ( ! is_bool( $detail ) ) {
					return $this->error( 'translation_request_invalid', 400 );
				}
				// Settlement writes need current edit authority. An owner who
				// may only read the run gets a read-only status.
				$settle = ( function_exists( 'user_can' ) && user_can( $actor, 'manage_options' ) ) || $this->run_has_editable_item( $run, $actor );
				return $this->status_payload( $run, $detail, $settle );
			}
			if ( 'cancel' === $action ) {
				return $this->cancel( $run );
			}
			if ( 'delete' === $action ) {
				return $this->delete_run( $run );
			}
			if ( 'claim' === $action ) {
				if ( 'cancelled' === $run['status'] ) {
					return $this->error( 'translation_run_cancelled', 409 );
				}
				return $this->claim( $run, $args, $actor );
			}
			$batch_id = $args['batch'] ?? null;
			if ( ! is_int( $batch_id ) || $batch_id < 1 ) {
				return $this->error( 'translation_batch_invalid', 400 );
			}
			$token = $args['lease_token'] ?? null;
			if ( ! is_string( $token ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $token ) ) {
				return $this->error( 'translation_lease_lost', 409 );
			}
			$batch = $this->read_batch( $batch_id, $run['id'] );
			if ( is_wp_error( $batch ) ) {
				return $batch;
			}
			if ( 'submit' === $action ) {
				if ( 'cancelled' === $run['status'] && 'submitted' !== $batch['status'] ) {
					return $this->error( 'translation_run_cancelled', 409 );
				}
				return $this->submit( $run, $batch, $args, $actor, $token );
			}
			if ( 'cancelled' === $run['status'] ) {
				return $this->error( 'translation_run_cancelled', 409 );
			}
			$lease = $this->assert_lease( $batch, $token );
			if ( is_wp_error( $lease ) ) {
				return $lease;
			}
			if ( 'get_batch' === $action ) {
				$known = $this->known_manifest_hash( $args );
				if ( is_wp_error( $known ) ) {
					return $known;
				}
				return $this->get_batch( $run, $batch, $known, $token );
			}
			if ( 'renew' === $action ) {
				return $this->renew( $run, $batch, $token );
			}
			return $this->release( $run, $batch, $token );
		} catch ( InvalidArgumentException|TypeError $error ) {
			return $this->error( 'translation_request_invalid', 400 );
		} catch ( Throwable $error ) {
			return $this->error( 'translation_run_storage_failed', 503 );
		}
	}

	/**
	 * Re-check the REST/MCP capability before dispatching the operation.
	 *
	 * @param string              $action Operation name.
	 * @param array<string,mixed> $args   Operation arguments.
	 * @param int                 $actor  Explicit current user.
	 * @return true|WP_Error Preflight decision.
	 */
	public function preflight( string $action, array $args, int $actor ) {
		if ( ! in_array( $action, self::ACTIONS, true ) ) {
			return $this->error( 'translation_action_invalid', 400 );
		}
		$gate = $this->gate( $actor );
		if ( is_wp_error( $gate ) ) {
			return $gate;
		}
		if ( in_array( $action, array( 'start', 'overview', 'list' ), true ) ) {
			return true;
		}
		$run_key = $args['run'] ?? null;
		if ( ! is_string( $run_key ) || 1 !== preg_match( '/^[A-Za-z0-9-]{1,64}$/D', $run_key ) ) {
			return $this->error( 'translation_run_invalid', 400 );
		}
		$run = $this->read_run( $run_key );
		if ( is_wp_error( $run ) ) {
			return $run;
		}
		return $this->authorize_run( $run, $actor, in_array( $action, array( 'status', 'cancel', 'delete' ), true ) );
	}

	/**
	 * Apply the feature option and all readiness gates.
	 *
	 * @param int $actor Explicit current user.
	 * @return true|WP_Error Gate decision.
	 */
	private function gate( int $actor ) {
		if ( $actor < 1 || $actor !== (int) get_current_user_id() ) {
			return $this->error( 'translation_run_forbidden', 403 );
		}
		if ( ! function_exists( 'free_library_translation_runs_feature_enabled' ) || ! free_library_translation_runs_feature_enabled() ) {
			return new WP_Error( 'translation_runs_disabled', __( 'Passive translation runs are not enabled.', 'free-library' ), array( 'status' => 403 ) );
		}
		if ( ! function_exists( 'free_library_localization_feature_enabled' ) || ! free_library_localization_feature_enabled() ) {
			return new WP_Error( 'free_library_feature_disabled', __( 'Library localization is not enabled.', 'free-library' ), array( 'status' => 503 ) );
		}
		if ( ! function_exists( 'free_library_localization_migration_ready' ) || ! free_library_localization_migration_ready() ) {
			return Free_Library_Translation_Runs_Schema::not_ready_error();
		}
		if ( ! $this->domain->schema_ready() ) {
			return Free_Library_Translation_Runs_Schema::not_ready_error();
		}
		if ( ! Free_Library_Translation_Runs_Schema::contract_ready() ) {
			return Free_Library_Translation_Runs_Schema::not_ready_error( __( 'The passive translation contract revision is unavailable.', 'free-library' ) );
		}
		if ( null === $this->run_tables_ready ) {
			$this->run_tables_ready = Free_Library_Translation_Runs_Schema::ready( $this->database );
		}
		if ( ! $this->run_tables_ready ) {
			return Free_Library_Translation_Runs_Schema::not_ready_error();
		}
		return true;
	}

	/**
	 * Start or replay one run.
	 *
	 * Every selected item becomes one unit per translatable field. A field whose
	 * translation was made against its current English is already up to date
	 * and ends `skipped` with `unchanged`; a field whose translation was made
	 * against other English carries that text as `current`.
	 *
	 * @param array<string,mixed> $args  Start arguments.
	 * @param int                 $actor Explicit current user.
	 * @return array<string,mixed>|WP_Error Run summary or a bounded error.
	 */
	private function start( array $args, int $actor ) {
		// Optional retention, off by default; never blocks the new run.
		$this->purge_expired_runs();
		$target = free_library_normalize_language_code( $args['target_language'] ?? '', 'und' );
		if ( 'und' === $target ) {
			return new WP_Error( 'translation_target_language_unregistered', __( 'Choose a target language from the content-language registry.', 'free-library' ), array( 'status' => 400 ) );
		}
		$target_status = $this->domain->target_language_status( $target );
		if ( is_wp_error( $target_status ) ) {
			return $target_status;
		}
		if ( 'missing' === $target_status ) {
			return new WP_Error( 'translation_target_language_unregistered', __( 'Choose a target language from the content-language registry.', 'free-library' ), array( 'status' => 400 ) );
		}
		if ( 'disabled' === $target_status ) {
			return new WP_Error( 'translation_target_language_disabled', __( 'That target language is disabled in the content-language registry.', 'free-library' ), array( 'status' => 400 ) );
		}

		$submit_for_review = $args['submit_for_review'] ?? false;
		if ( ! is_bool( $submit_for_review ) ) {
			return $this->error( 'translation_request_invalid', 400 );
		}
		$ending = $args['ending'] ?? null;
		if ( null !== $ending ) {
			if ( ! is_string( $ending ) || ! in_array( $ending, array( 'draft', 'review', 'publish' ), true ) ) {
				return $this->error( 'translation_request_invalid', 400 );
			}
			if ( $submit_for_review && 'review' !== $ending ) {
				return $this->error( 'translation_request_invalid', 400 );
			}
		} else {
			$ending = $submit_for_review ? 'review' : 'draft';
		}
		$submit_for_review = 'review' === $ending;
		if ( 'publish' === $ending && ( ! function_exists( 'free_library_is_editor_or_admin' ) || ! free_library_is_editor_or_admin( $actor ) ) ) {
			return new WP_Error( 'translation_publication_forbidden', __( 'Only an editor or administrator may start a publishing run.', 'free-library' ), array( 'status' => 403 ) );
		}

		$max_units = $args['max_units'] ?? Free_Library_Translation_Runs_Schema::LEAN_MAX_UNITS;
		if ( ! is_int( $max_units ) || $max_units < 1 || $max_units > Free_Library_Translation_Runs_Schema::LEAN_MAX_UNITS ) {
			return $this->error( 'translation_request_invalid', 400 );
		}
		$requested_source = $args['source_language'] ?? null;
		$source_language  = null;
		if ( null !== $requested_source ) {
			if ( ! is_string( $requested_source ) ) {
				return $this->error( 'translation_request_invalid', 400 );
			}
			try {
				$source_language = IARF_Translation_Contract_V1::normalize_language( $requested_source );
			} catch ( InvalidArgumentException $error ) {
				return new WP_Error( 'translation_source_language_invalid', __( 'Supply a BCP 47 source language tag.', 'free-library' ), array( 'status' => 400 ) );
			}
			if ( 'und' === $source_language ) {
				// An undefined source language selects items every snapshot refuses.
				return new WP_Error( 'translation_source_language_invalid', __( 'Supply a BCP 47 source language tag.', 'free-library' ), array( 'status' => 400 ) );
			}
		}
		$claim = $args['claim'] ?? true;
		if ( ! is_bool( $claim ) ) {
			return $this->error( 'translation_request_invalid', 400 );
		}
		$key = $args['idempotency_key'] ?? null;
		if ( ! is_string( $key ) || strlen( $key ) < 8 || strlen( $key ) > 64 || 1 !== preg_match( '/^[A-Za-z0-9_-]+$/D', $key ) ) {
			return new WP_Error( 'translation_invalid_idempotency_key', __( 'Supply an 8-64 character idempotency key.', 'free-library' ), array( 'status' => 400 ) );
		}

		$replace = $args['replace_person_version'] ?? false;
		if ( ! is_bool( $replace ) ) {
			return $this->error( 'translation_request_invalid', 400 );
		}
		if ( $replace && ! free_library_is_editor_or_admin( $actor ) ) {
			return new WP_Error( 'translation_person_version_forbidden', __( 'Only an editor or administrator may replace a person\'s translation.', 'free-library' ), array( 'status' => 403 ) );
		}

		$raw_selector = $args['selector'] ?? null;
		$cursor       = $args['cursor'] ?? null;
		$items        = $args['item_ids'] ?? null;
		if ( null !== $raw_selector && null !== $items ) {
			return $this->error( 'translation_request_invalid', 400 );
		}
		if ( null === $raw_selector && null !== $cursor ) {
			return $this->error( 'translation_request_invalid', 400 );
		}
		$pass_arg = $args['pass'] ?? null;
		if ( null !== $pass_arg ) {
			if ( ! is_string( $pass_arg ) || ! in_array( $pass_arg, array( 'translate', 'check' ), true ) ) {
				return $this->error( 'translation_request_invalid', 400 );
			}
			if ( 'check' === $pass_arg && ! Free_Library_Translation_Runs_Schema::check_ready() ) {
				return new WP_Error( 'translation_pass_unavailable', __( 'The check pass is not available yet.', 'free-library' ), array( 'status' => 409 ) );
			}
			if ( is_array( $raw_selector ) && ! isset( $raw_selector['pass'] ) ) {
				$raw_selector['pass'] = $pass_arg;
			}
		}
		$normalised = null;
		$after      = 0;
		if ( null !== $raw_selector ) {
			if ( ! is_array( $raw_selector ) ) {
				return $this->error( 'translation_request_invalid', 400 );
			}
			$pass = $raw_selector['pass'] ?? 'translate';
			if ( 'check' === $pass && ! Free_Library_Translation_Runs_Schema::check_ready() ) {
				return new WP_Error( 'translation_pass_unavailable', __( 'The check pass is not available yet.', 'free-library' ), array( 'status' => 409 ) );
			}
			try {
				$normalised = IARF_Translation_Contract_V1::selector( $raw_selector, $this->domain->selector_owner(), $target );
			} catch ( InvalidArgumentException $error ) {
				return new WP_Error( 'translation_selector_invalid', __( 'The run selector is invalid.', 'free-library' ), array( 'status' => 400 ) );
			}
			if ( 'check' === $normalised['pass'] && ! Free_Library_Translation_Runs_Schema::check_ready() ) {
				return new WP_Error( 'translation_pass_unavailable', __( 'The check pass is not available yet.', 'free-library' ), array( 'status' => 409 ) );
			}
			if ( null !== $cursor ) {
				if ( ! is_string( $cursor ) ) {
					return $this->error( 'translation_request_invalid', 400 );
				}
				try {
					$after = (int) IARF_Translation_Contract_V1::cursor_decode( $cursor, $normalised );
				} catch ( InvalidArgumentException $error ) {
					return new WP_Error( 'translation_cursor_invalid', __( 'The run cursor is invalid.', 'free-library' ), array( 'status' => 400 ) );
				}
			}
		} else {
			if ( ! is_array( $items ) || ! array_is_list( $items ) || count( $items ) < 1 || count( $items ) > 200 ) {
				return $this->error( 'translation_invalid_items', 400 );
			}
			foreach ( $items as $item_id ) {
				if ( ! is_int( $item_id ) || $item_id < 1 ) {
					return $this->error( 'translation_invalid_items', 400 );
				}
			}
			$items = array_values( array_unique( $items ) );
			if ( count( $items ) !== count( $args['item_ids'] ) ) {
				return $this->error( 'translation_invalid_items', 400 );
			}
			sort( $items, SORT_NUMERIC );
		}

		$pass = null === $normalised
			? ( 'check' === $pass_arg ? 'check' : 'translate' )
			: (string) $normalised['pass'];
		if ( null !== $normalised && null === $source_language ) {
			$source_language = 'en';
		}
		$request = null === $normalised
			? array(
				'item_ids'        => $items,
				'target_language' => $target,
				'source_language' => (string) $source_language,
				'max_units'       => $max_units,
				'ending'          => $ending,
				'replace_person_version' => $replace,
			)
			: array(
				'selector'        => $normalised,
				'cursor'          => $cursor,
				'target_language' => $target,
				'source_language' => (string) $source_language,
				'max_units'       => $max_units,
				'ending'          => $ending,
				'replace_person_version' => $replace,
			);
		if ( 'check' === $pass ) {
			// Only a check run names its pass, so a translate start keeps the exact
			// request fingerprint a revision 4 owner stored and still replays.
			$request['pass'] = $pass;
		}
		$fingerprint = IARF_Translation_Contract_V1::fingerprint( $request );
		$key_hash    = hash( 'sha256', $key );
		$tables      = Free_Library_Translation_Runs_Schema::tables( $this->database );
		$existing    = $this->row(
			$this->prepare(
				'SELECT * FROM %i WHERE owner_user_id = %d AND idempotency_key = %s',
				$tables['translation_runs'],
				$actor,
				$key_hash
			)
		);
		if ( is_wp_error( $existing ) ) {
			return $existing;
		}
		if ( is_array( $existing ) ) {
			if ( ! hash_equals( (string) $existing['request_fingerprint'], $fingerprint ) ) {
				return new WP_Error( 'translation_run_idempotency_conflict', __( 'That idempotency key belongs to a different request.', 'free-library' ), array( 'status' => 409 ) );
			}
			return $this->replay_start( $existing );
		}

		$drafts      = array();
		$plans       = array();
		$item_order  = array();
		$skipped     = array();
		$selected    = 0;
		$more        = false;
		$cursor_out  = null;
		if ( null !== $normalised ) {
			$selection = 'check' === $pass
				? $this->planner()->check_selector_start( $normalised, $after, $ending, $replace, $source_language, $actor )
				: $this->planner()->selector_start( $normalised, $after, $ending, $replace, $source_language, $actor );
			if ( is_wp_error( $selection ) ) {
				return $selection;
			}
			$drafts         = $selection['drafts'];
			$plans          = $selection['plans'];
			$item_order     = $selection['item_ids'];
			$skipped        = $selection['skipped'];
			$selected       = (int) $selection['selected'];
			$more           = (bool) $selection['more'];
			$cursor_out     = $selection['cursor'];
			$source_language = $selection['source_language'];
		} elseif ( 'check' === $pass ) {
			$selection       = $this->planner()->check_item_ids_start( $items, $target, $ending, $replace, $actor );
			$drafts          = $selection['drafts'];
			$plans           = $selection['plans'];
			$item_order      = $selection['item_ids'];
			$skipped         = $selection['skipped'];
			$selected        = (int) $selection['selected'];
			$source_language = $selection['source_language'];
		} else {
			foreach ( $items as $item_id ) {
				$snapshot = $this->snapshot( $item_id, $target, $actor );
				if ( is_wp_error( $snapshot ) ) {
					$data   = $snapshot->get_error_data();
					$reason = is_array( $data ) && is_string( $data['reason'] ?? null ) ? $data['reason'] : 'forbidden';
					$drafts[ $item_id ] = array( 'refusal' => $this->refusal_reason( $reason ) );
					continue;
				}
				$drafts[ $item_id ] = array( 'snapshot' => $snapshot );
				$item_order[]       = $item_id;
			}
			foreach ( $item_order as $item_id ) {
				$snapshot = $drafts[ $item_id ]['snapshot'];
				try {
					$item_source = IARF_Translation_Contract_V1::normalize_language( (string) $snapshot['source_language'] );
				} catch ( InvalidArgumentException $error ) {
					$drafts[ $item_id ] = array( 'refusal' => 'unsupported' );
					continue;
				}
				if ( null === $source_language ) {
					$source_language = $item_source;
				}
				if ( $item_source !== $source_language ) {
					$drafts[ $item_id ] = array( 'refusal' => 'unsupported' );
					continue;
				}
				$limits      = IARF_Translation_Contract_V1::limits();
				$source_size = (int) ( $limits['max_source_bytes'] ?? 32768 );
				if ( strlen( (string) $snapshot['title'] ) + strlen( (string) $snapshot['description'] ) > $source_size ) {
					$drafts[ $item_id ] = array( 'refusal' => 'too_large' );
					continue;
				}
				$plan = $this->planner()->plan_item_units( $snapshot, $ending, $replace );
				if ( null !== $plan['skip'] ) {
					$drafts[ $item_id ] = array( 'refusal' => $plan['skip'] );
					continue;
				}
				if ( $plan['taken'] ) {
					++$selected;
				}
				$plans[ $item_id ] = $plan['units'];
			}
		}

		$glossary_source = (string) ( $source_language ?? 'en' );
		$entries         = function_exists( 'apply_filters' )
			? (array) apply_filters( 'free_library_translation_glossary', array(), $target, $glossary_source )
			: array();
		// The legacy name is kept for one release so an existing glossary filter still binds.
		if ( function_exists( 'apply_filters' ) ) {
			$entries = (array) apply_filters( 'iarf_translation_glossary', $entries, $target, $glossary_source );
		}
		try {
			$glossary = IARF_Translation_Contract_V1::glossary( $entries );
		} catch ( InvalidArgumentException $error ) {
			return new WP_Error( 'translation_glossary_invalid', __( 'The translation glossary is invalid.', 'free-library' ), array( 'status' => 422 ) );
		}

		$frozen = array(
			'profile'         => 'lean',
			'pass'            => $pass,
			'max_units'       => $max_units,
			'source_language' => $glossary_source,
			'target_language' => $target,
			'glossary'        => $glossary,
		);
		try {
			$manifest = Free_Library_Translation_Runs_Schema::manifest_for_run( $frozen );
		} catch ( InvalidArgumentException $error ) {
			return new WP_Error( 'translation_glossary_invalid', __( 'The translation glossary is invalid.', 'free-library' ), array( 'status' => 422 ) );
		}

		$units  = array();
		$census = array();
		$build  = null === $normalised ? $items : $item_order;
		foreach ( $build as $item_id ) {
			$draft = $drafts[ $item_id ] ?? array( 'refusal' => 'unsupported' );
			if ( isset( $draft['refusal'] ) || ( null === $normalised && ! isset( $plans[ $item_id ] ) ) ) {
				foreach ( array( 'title', 'description' ) as $field ) {
					$unit = array(
						'unit_id' => self::unit_id( $item_id, $field ),
						'item_id' => $item_id,
						'field'   => $field,
						'status'  => 'skipped',
						'reason'  => (string) ( $draft['refusal'] ?? 'unsupported' ),
					);
					$census[] = array(
						'unit_id' => $unit['unit_id'],
						'item_id' => $unit['item_id'],
						'field'   => $unit['field'],
						'status'  => $unit['status'],
						'reason'  => $unit['reason'],
					);
					$units[] = $unit;
				}
				continue;
			}
			foreach ( $plans[ $item_id ] as $unit ) {
				$census[] = array(
					'unit_id' => $unit['unit_id'],
					'item_id' => $unit['item_id'],
					'field'   => $unit['field'],
					'status'  => $unit['status'],
					'reason'  => $unit['reason'],
				);
				$units[] = $unit;
			}
		}

		if ( null === $normalised ) {
			$skipped = array();
			foreach ( $census as $unit ) {
				if ( in_array( (string) ( $unit['status'] ?? '' ), array( 'skipped', 'refused', 'failed' ), true ) ) {
					$skipped[] = array(
						'source' => (int) ( $unit['item_id'] ?? 0 ),
						'reason' => (string) ( $unit['reason'] ?? 'unsupported' ),
					);
				}
			}
		}
		$run = array(
			'id'            => 0,
			'run_key'       => self::uuid(),
			'owner_user_id' => $actor,
			'kind'          => Free_Library_Translation_Runs_Schema::KIND,
			'target_language' => $target,
			'lean'          => $frozen,
			'ending'        => $ending,
			'pass'          => $pass,
			'replace_person_version' => $replace,
			'selector'      => $normalised,
			'cursor'        => $cursor_out,
			'status'        => 'open',
			'counts'        => array(),
			'units'         => $census,
			'checks_voided' => null,
			'checks_recorded' => false,
			'protocol_hash' => (string) $manifest['protocol_hash'],
			'created_at'    => gmdate( 'Y-m-d H:i:s' ),
			'updated_at'    => gmdate( 'Y-m-d H:i:s' ),
			'units_table'   => true,
			'selected'        => $selected,
			'skipped_options' => $skipped,
			'skipped_count'   => count( $skipped ),
			'more'            => $more,
		);
		$run['counts'] = $this->counts_for_census( $run['units'], $pass );
		$now           = gmdate( 'Y-m-d H:i:s' );
		$stored_skipped = array_slice( $skipped, 0, 100 );
		if ( ! $this->begin_run_write() ) {
			return $this->error( 'translation_run_storage_failed', 503 );
		}
		$run_write_open = true;
		try {
			$inserted = $this->insert(
				$tables['translation_runs'],
				array(
					'run_key'             => $run['run_key'],
					'owner_user_id'       => $actor,
					'kind'                => $run['kind'],
					'target_language'     => $target,
					'options_json'        => self::json(
						array(
							'ending'                 => $ending,
							'pass'                   => $pass,
							'units_table'            => 1,
							'selector'               => $normalised,
							'cursor'                 => $cursor_out,
							'replace_person_version' => $replace,
							'selected'               => $selected,
							'skipped'                => $stored_skipped,
							'skipped_count'          => count( $skipped ),
							'more'                   => $more,
							'lean'                   => $frozen,
						)
					),
					'idempotency_key'     => $key_hash,
					'request_fingerprint' => $fingerprint,
					'status'              => 'open',
					'counts_json'         => self::json( $run['counts'] ),
					'units_json'          => self::json( $census ),
					'protocol_hash'       => $run['protocol_hash'],
					'checks_voided'       => null,
					'checks_recorded'     => 0,
					'created_at'          => $now,
					'updated_at'          => $now,
				)
			);
			if ( is_wp_error( $inserted ) ) {
				// A concurrent exact start may have won the unique receipt.
				$this->rollback_run_write();
				$run_write_open = false;
				$existing       = $this->row( $this->prepare( 'SELECT * FROM %i WHERE owner_user_id = %d AND idempotency_key = %s', $tables['translation_runs'], $actor, $key_hash ) );
				if ( is_array( $existing ) && hash_equals( (string) $existing['request_fingerprint'], $fingerprint ) ) {
					return $this->replay_start( $existing );
				}
				return $inserted;
			}
			$run['id'] = (int) $this->database->insert_id;

			foreach ( $units as $unit ) {
				$saved = $this->insert(
					$tables['translation_run_units'],
					array(
						'run_id'             => $run['id'],
						'unit_id'            => $unit['unit_id'],
						'item_id'            => $unit['item_id'],
						'field_key'          => $unit['field'],
						'status'             => $unit['status'],
						'reason'             => $unit['reason'],
						'problems'           => 0,
						'offered'            => 'pending' === $unit['status'] ? 1 : 0,
						'batch_id'           => null,
						'source_fingerprint' => is_string( $unit['source_fingerprint'] ?? null ) ? $unit['source_fingerprint'] : null,
						'source_hash'        => null,
						'expected_revision'  => 0,
						'handed_json'        => null,
						'handed_at'          => null,
						'unit_json'          => null,
						'worker'             => null,
						'probe'              => 0,
						'probe_of_json'      => null,
						'checked_text'       => is_string( $unit['checked_text'] ?? null ) ? $unit['checked_text'] : null,
						'checked_version_id' => (int) ( $unit['checked_version_id'] ?? 0 ) > 0 ? (int) $unit['checked_version_id'] : null,
						'current_fingerprint' => is_string( $unit['current_fingerprint'] ?? null ) ? $unit['current_fingerprint'] : null,
						'written_fingerprint' => null,
						'created_at'         => $now,
						'updated_at'         => $now,
					)
				);
				if ( is_wp_error( $saved ) ) {
					return $saved;
				}
			}

			if ( 'check' === $pass ) {
				$planted = $this->checkSettler()->plant_probes( $run, $manifest, $units );
				if ( is_wp_error( $planted ) ) {
					return $planted;
				}
			}
			if ( ! $this->commit_run_write() ) {
				$run_write_open = false;
				return $this->error( 'translation_run_storage_failed', 503 );
			}
			$run_write_open = false;
		} finally {
			if ( $run_write_open ) {
				$this->rollback_run_write();
			}
		}

		$reply = $this->start_reply( $run );
		if ( $claim && $reply['left'] > 0 ) {
			$claimed = $this->claim( $run, array(), $actor );
			if ( is_array( $claimed ) ) {
				$reply['next'] = self::next_packet( $claimed );
			} elseif ( 'translation_no_batch_available' !== $claimed->get_error_code() ) {
				return $claimed;
			} else {
				$reply['next_action'] = 'claim';
			}
		}
		return $reply;
	}

















	/**
	 * The text a localization write actually stores: WordPress sanitises a
	 * title with sanitize_text_field() and a description with wp_kses_post().
	 *
	 * @param string $field title or description.
	 * @param string $text  Text about to be written.
	 * @return string Text as stored.
	 */
	public static function stored_text( string $field, string $text ): string {
		if ( 'title' === $field ) {
			return function_exists( 'sanitize_text_field' ) ? sanitize_text_field( $text ) : $text;
		}
		return function_exists( 'wp_kses_post' ) ? wp_kses_post( $text ) : $text;
	}

	/**
	 * How many code points a UTF-8 string holds.
	 *
	 * @param string $text Text.
	 * @return int Character count.
	 */
	private static function codepoints( string $text ): int {
		if ( function_exists( 'mb_strlen' ) ) {
			return (int) mb_strlen( $text, 'UTF-8' );
		}
		$count = preg_match_all( '/./us', $text );
		return false === $count ? strlen( $text ) : (int) $count;
	}

	/**
	 * The stable hash of one text, used to bind the text under check.
	 *
	 * @param string $text Text.
	 * @return string SHA-256 hex digest.
	 */
	private static function text_fingerprint( string $text ): string {
		return hash( 'sha256', $text );
	}

	/**
	 * Lease the next packet of pending units.
	 *
	 * Units are taken in item order and measured with unit_bytes(), so the
	 * packet built with fit_packet() never passes its budget. Several workers
	 * may each hold a lease on the same run.
	 *
	 * @param array<string,mixed> $run   Decoded run.
	 * @param array<string,mixed> $args  Claim arguments.
	 * @param int                 $actor Explicit current user.
	 * @return array<string,mixed>|WP_Error Lease plus packet or a bounded error.
	 */
	private function claim( array $run, array $args, int $actor ) {
		$known = $this->known_manifest_hash( $args );
		if ( is_wp_error( $known ) ) {
			return $known;
		}
		$worker   = $this->worker( $args );
		$manifest = $this->protocol_guard( $run );
		if ( is_wp_error( $manifest ) ) {
			return $manifest;
		}
		$recovery = $this->recover_expired_leases( $run );
		if ( is_wp_error( $recovery ) ) {
			return $recovery;
		}
		$swept = $this->complete_ready_items( $run );
		if ( is_wp_error( $swept ) ) {
			return $swept;
		}
		$finished = $this->checkSettler()->maybe_finish_checks( $run );
		if ( is_wp_error( $finished ) ) {
			return $finished;
		}

		$tables = Free_Library_Translation_Runs_Schema::tables( $this->database );
		$rows   = $this->rows(
			$this->prepare(
				'SELECT * FROM %i WHERE run_id = %d AND status IN (%s, %s) ORDER BY item_id ASC, id ASC',
				$tables['translation_run_units'],
				$run['id'],
				'pending',
				'problem'
			)
		);
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}

		$limits   = is_array( $manifest['limits'] ?? null ) ? $manifest['limits'] : array();
		$budget   = (int) ( $limits['max_packet_bytes'] ?? 0 );
		$ceiling  = min( Free_Library_Translation_Runs_Schema::LEAN_MAX_UNITS, (int) ( $run['lean']['max_units'] ?? Free_Library_Translation_Runs_Schema::LEAN_MAX_UNITS ) );
		$is_check = 'check' === (string) $run['pass'];
		$probe_rows = array();
		if ( $is_check ) {
			$probe_rows = array_values( array_filter( $rows, static fn( array $row ): bool => ! empty( $row['probe'] ) ) );
			$rows       = array_values( array_filter( $rows, static fn( array $row ): bool => empty( $row['probe'] ) ) );
		}
		$prepared = array();
		$exhausted = true;
		foreach ( $rows as $row ) {
			if ( count( $prepared ) >= $ceiling ) {
				$exhausted = false;
				break;
			}
			$built = $this->unit_payload( $manifest, $row, $run, $actor );
			if ( is_wp_error( $built ) ) {
				if ( $this->infrastructure_error( $built ) ) {
					return $built;
				}
				$reason = $this->refusal_reason( (string) ( $built->get_error_data()['reason'] ?? 'unsupported' ) );
				if ( 'check' === (string) $run['pass'] && in_array( $reason, array( 'current_changed', 'source_changed', 'unsupported' ), true ) ) {
					$ended = $this->end_unit( $row, 'skipped', $reason, $actor );
					if ( is_wp_error( $ended ) ) {
						return $ended;
					}
					continue;
				}
				$ended = $this->end_unit( $row, 'failed', 'unsupported', $actor );
				if ( is_wp_error( $ended ) ) {
					return $ended;
				}
				continue;
			}
			$size = IARF_Translation_Contract_V1::unit_bytes( $built['unit'] );
			if ( $size + self::PACKET_HEADROOM > $budget ) {
				$ended = $this->end_unit( $row, 'failed', 'too_large', $actor );
				if ( is_wp_error( $ended ) ) {
					return $ended;
				}
				continue;
			}
			$prepared[] = array(
				'row'   => $row,
				'built' => $built,
				'size'  => $size,
			);
		}

		$join = array();
		if ( $is_check && array() !== $probe_rows ) {
			$plans  = array();
			$order  = array();
			foreach ( is_array( $run['units'] ) ? $run['units'] : array() as $index => $census ) {
				$order[ (string) ( $census['unit_id'] ?? '' ) ] = (int) $index;
			}
			$lastpos = array() === $prepared ? -1 : (int) ( $order[ (string) $prepared[ count( $prepared ) - 1 ]['row']['unit_id'] ] ?? -1 );
			foreach ( $probe_rows as $probe ) {
				$built = $this->probe_payload( $probe );
				if ( is_wp_error( $built ) ) {
					continue;
				}
				$of = is_string( $probe['probe_of_json'] ?? null ) ? json_decode( (string) $probe['probe_of_json'], true ) : null;
				if ( ! is_array( $of ) || ! isset( $of['target'], $of['donor'] ) ) {
					continue;
				}
				$plans[] = array(
					'row'    => $probe,
					'built'  => $built,
					'size'   => IARF_Translation_Contract_V1::unit_bytes( $built['unit'] ),
					'place'  => Free_Library_Translation_Run_Check_Settler::probe_place( $run, (string) $of['target'] ),
					'retry'  => ! empty( $probe['offered'] ),
					'target' => (string) $of['target'],
					'donor'  => (string) $of['donor'],
				);
			}
			$joined_bytes = 0;
			foreach ( $plans as $plan ) {
				// A probe joins the first packet that reaches its place, and any
				// packet that takes the run's last pending real units carries
				// every probe still open, so it is never stranded. Probes are
				// capped by the packet budget too; one that cannot fit is left
				// open and dropped as unanswered when the run settles.
				if ( ! ( $exhausted || array() === $prepared || $plan['retry'] || ( $lastpos >= 0 && $plan['place'] <= $lastpos ) ) ) {
					continue;
				}
				if ( $joined_bytes + (int) $plan['size'] + self::PACKET_HEADROOM > $budget ) {
					continue;
				}
				$join[]        = $plan;
				$joined_bytes += (int) $plan['size'];
			}
		}
		$probe_bytes = 0;
		$blocked     = array();
		foreach ( $join as $plan ) {
			$probe_bytes           += (int) $plan['size'];
			$blocked[ $plan['target'] ] = true;
			$blocked[ $plan['donor'] ]  = true;
		}
		$cap         = max( 0, $ceiling - count( $join ) );
		$budget_left = max( 0, $budget - $probe_bytes );
		$chosen      = array();
		$bytes       = 0;
		foreach ( $prepared as $entry ) {
			if ( count( $chosen ) >= $cap ) {
				break;
			}
			if ( isset( $blocked[ (string) $entry['row']['unit_id'] ] ) ) {
				// The probe's target and donor go in a later packet.
				continue;
			}
			if ( array() !== $chosen && $bytes + (int) $entry['size'] + self::PACKET_HEADROOM > $budget_left ) {
				break;
			}
			if ( (int) $entry['size'] + self::PACKET_HEADROOM > $budget_left ) {
				continue;
			}
			$chosen[] = $entry;
			$bytes   += (int) $entry['size'];
		}
		foreach ( $join as $plan ) {
			$chosen[] = $plan;
		}
		if ( array() === $chosen ) {
			return $this->no_batch_available( $run );
		}
		if ( $is_check ) {
			// Within a packet the units are ordered by unit id, so a probe sits
			// among its neighbours by its number.
			usort( $chosen, static fn( array $a, array $b ): int => strcmp( (string) $a['row']['unit_id'], (string) $b['row']['unit_id'] ) );
		}
		$payloads = array_map( static fn( array $entry ): array => $entry['built']['unit'], $chosen );

		// A concurrent claim may take the same sequence between the read and the
		// insert; the run_sequence unique key refuses it, so retry a bounded few times.
		$batch_id    = 0;
		$saved_error = null;
		for ( $attempt = 0; $attempt < 3 && $batch_id < 1; $attempt++ ) {
			$sequence = $this->next_sequence( $run['id'] );
			if ( is_wp_error( $sequence ) ) {
				return $sequence;
			}
			$token   = bin2hex( random_bytes( 32 ) );
			$expires = time() + self::LEASE_SECONDS;
			$now     = gmdate( 'Y-m-d H:i:s' );
			$saved   = $this->insert(
				$tables['translation_batches'],
				array(
					'run_id'                 => $run['id'],
					'sequence'               => $sequence,
					'status'                 => 'leased',
					'units_json'             => self::json( array_map( static fn( array $entry ): string => (string) $entry['row']['unit_id'], $chosen ) ),
					'lease_token_hash'       => $this->lease_hash( $token ),
					'lease_expires_at'       => gmdate( 'Y-m-d H:i:s', $expires ),
					'attempt_count'          => 1,
					'submission_fingerprint' => null,
					'submitting_since'       => null,
					'next_batch_id'          => null,
					'next_lease_token_hash'  => null,
					'reply_json'             => null,
					'created_at'             => $now,
					'updated_at'             => $now,
				)
			);
			if ( is_wp_error( $saved ) ) {
				$saved_error = $saved;
				continue;
			}
			$batch_id = (int) $this->database->insert_id;
		}
		if ( $batch_id < 1 ) {
			return null !== $saved_error ? $saved_error : $this->error( 'translation_run_storage_failed', 503 );
		}

		foreach ( $chosen as $entry ) {
			$row     = $entry['row'];
			$updated = $this->update(
				$tables['translation_run_units'],
				array(
					'status'             => 'leased',
					'reason'             => null,
					'batch_id'           => $batch_id,
					'source_fingerprint' => (string) $entry['built']['source_fingerprint'],
					'source_hash'        => (string) $entry['built']['source_hash'],
					'expected_revision'  => 0,
					'handed_json'        => null,
					'handed_at'          => null,
					'unit_json'          => self::json( $entry['built']['unit'] ),
					'offered'            => 1,
					'worker'             => '' === $worker ? null : $worker,
					'updated_at'         => gmdate( 'Y-m-d H:i:s' ),
				),
				array( 'id' => (int) $row['id'], 'status' => (string) $row['status'] )
			);
			if ( is_wp_error( $updated ) ) {
				return $updated;
			}
			if ( 1 !== $updated ) {
				// A concurrent claim won this unit; withdraw this lease.
				$this->return_lease( $batch_id );
				return $this->no_batch_available( $run );
			}
		}

		try {
			$packet = IARF_Translation_Contract_V1::fit_packet( $manifest, $payloads, array(), ! ( is_string( $known ) && hash_equals( (string) $run['protocol_hash'], $known ) ) );
		} catch ( InvalidArgumentException $error ) {
			$this->return_lease( $batch_id );
			return $this->error( 'translation_packet_too_large', 409 );
		}
		return array_merge(
			array(
				'run_key'          => $run['run_key'],
				'batch_id'         => $batch_id,
				'status'           => 'leased',
				'lease_token'      => $token,
				'lease_expires_at' => gmdate( 'Y-m-d H:i:s', $expires ),
			),
			$packet
		);
	}

	/**
	 * Build one pending unit's contract payload.
	 *
	 * @param array<string,mixed> $manifest Lean manifest.
	 * @param array<string,mixed> $row      Unit row.
	 * @param array<string,mixed> $run      Decoded run.
	 * @param int                 $actor    Explicit current user.
	 * @return array{unit:array<string,mixed>,source_fingerprint:string,source_hash:string}|WP_Error Payload or a refusal.
	 */
	private function unit_payload( array $manifest, array $row, array $run, int $actor ) {
		if ( ! empty( $row['probe'] ) ) {
			return $this->probe_payload( $row );
		}
		if ( 'check' === (string) ( $run['pass'] ?? 'translate' ) ) {
			return $this->check_unit_payload( $manifest, $row, $run, $actor );
		}
		$item_id  = (int) $row['item_id'];
		$field    = (string) $row['field_key'];
		$snapshot = $this->snapshot( $item_id, (string) $run['target_language'], $actor );
		if ( is_wp_error( $snapshot ) ) {
			return $snapshot;
		}
		$english = (string) ( $snapshot[ $field ] ?? '' );
		if ( '' === trim( $english ) ) {
			return new WP_Error( 'translation_unit_unsupported', __( 'This field has nothing to translate.', 'free-library' ), array( 'status' => 409, 'reason' => 'unsupported' ) );
		}
		$options = array();
		if ( 'description' === $field ) {
			$options['format'] = 'html';
		}
		$about = $this->about( $snapshot, $field );
		if ( array() !== $about ) {
			$options['about'] = $about;
		}
		$translation = is_array( $snapshot['translation'] ?? null ) ? $snapshot['translation'] : null;
		if ( null !== $translation ) {
			$existing = (string) ( $translation[ $field ] ?? '' );
			$stored   = is_array( $translation['field_hashes'] ?? null ) ? ( $translation['field_hashes'][ $field ] ?? null ) : null;
			$current  = $this->field_fingerprint( $field, $english );
			if ( '' !== trim( $existing ) && ( ! is_string( $stored ) || ! hash_equals( $stored, $current ) ) ) {
				$options['current'] = array( 'text' => $existing );
			}
		}
		try {
			$unit = IARF_Translation_Contract_V1::lean_unit( $manifest, (string) $row['unit_id'], array( 'text' => $english ), $options );
		} catch ( InvalidArgumentException $error ) {
			return new WP_Error( 'translation_unit_too_large', __( 'This unit does not fit the packet budget.', 'free-library' ), array( 'status' => 409, 'reason' => 'too_large' ) );
		}
		return array(
			'unit'               => $unit,
			'source_fingerprint' => $this->field_fingerprint( $field, $english ),
			'source_hash'        => (string) ( $snapshot['source_hash'] ?? '' ),
		);
	}

	/**
	 * Build one check unit's contract payload from the text under check.
	 *
	 * @param array<string,mixed> $manifest Check manifest.
	 * @param array<string,mixed> $row      Unit row.
	 * @param array<string,mixed> $run      Decoded run.
	 * @param int                 $actor    Explicit current user.
	 * @return array{unit:array<string,mixed>,source_fingerprint:string,source_hash:string}|WP_Error Payload or a refusal.
	 */
	private function check_unit_payload( array $manifest, array $row, array $run, int $actor ) {
		$snapshot = $this->snapshot( (int) $row['item_id'], (string) $run['target_language'], $actor );
		if ( is_wp_error( $snapshot ) ) {
			return $snapshot;
		}
		$field   = (string) $row['field_key'];
		$english = (string) ( $snapshot[ $field ] ?? '' );
		if ( '' === trim( $english ) ) {
			return new WP_Error( 'translation_unit_unsupported', __( 'This field has nothing to check.', 'free-library' ), array( 'status' => 409, 'reason' => 'unsupported' ) );
		}
		$english_fingerprint = $this->field_fingerprint( $field, $english );
		if ( is_string( $row['source_fingerprint'] ) && '' !== $row['source_fingerprint'] && ! hash_equals( (string) $row['source_fingerprint'], $english_fingerprint ) ) {
			return new WP_Error( 'translation_unit_source_changed', __( 'The source item changed.', 'free-library' ), array( 'status' => 409, 'reason' => 'source_changed' ) );
		}
		$check        = is_array( $snapshot['check'] ?? null ) ? $snapshot['check'] : array();
		$current_text = (string) ( $check['current'][ $field ] ?? '' );
		if ( ! is_string( $row['current_fingerprint'] ) || ! hash_equals( (string) $row['current_fingerprint'], self::text_fingerprint( $current_text ) ) ) {
			return new WP_Error( 'translation_unit_current_changed', __( 'The text under check changed.', 'free-library' ), array( 'status' => 409, 'reason' => 'current_changed' ) );
		}
		$options = array( 'format' => 'description' === $field ? 'html' : 'plain' );
		$about   = $this->about( $snapshot, $field );
		if ( array() !== $about ) {
			$options['about'] = $about;
		}
		try {
			$unit = IARF_Translation_Contract_V1::check_unit( $manifest, (string) $row['unit_id'], array( 'text' => $english ), array( 'text' => $current_text ), $options );
		} catch ( InvalidArgumentException $error ) {
			return new WP_Error( 'translation_unit_unsupported', __( 'This text cannot be checked.', 'free-library' ), array( 'status' => 409, 'reason' => 'unsupported' ) );
		}
		return array(
			'unit'               => $unit,
			'source_fingerprint' => $this->field_fingerprint( $field, $english ),
			'source_hash'        => (string) ( $snapshot['source_hash'] ?? '' ),
		);
	}

	/**
	 * Build the `about` evidence for one unit.
	 *
	 * @param array<string,mixed> $snapshot Item snapshot.
	 * @param string              $field    title or description.
	 * @return array<string,mixed> About evidence.
	 */
	private function about( array $snapshot, string $field ): array {
		$about   = array(
			'item'  => (string) ( $snapshot['title'] ?? '' ),
			'kind'  => 'Library item',
			'field' => 'title' === $field ? 'Title' : 'Description',
		);
		$details = array();
		$authors = is_array( $snapshot['authors'] ?? null ) ? array_values( array_filter( array_map( 'strval', $snapshot['authors'] ) ) ) : array();
		if ( array() !== $authors ) {
			$details[] = 'By ' . implode( ', ', $authors );
		}
		$type = (string) ( $snapshot['item_type'] ?? '' );
		if ( '' !== trim( $type ) ) {
			$details[] = $type;
		}
		$collections = is_array( $snapshot['collections'] ?? null ) ? array_values( array_filter( array_map( 'strval', $snapshot['collections'] ) ) ) : array();
		if ( array() !== $collections ) {
			$details[] = 'In: ' . implode( ', ', $collections );
		}
		$about['details'] = array_slice( $details, 0, 4 );
		return $about;
	}

	/**
	 * Re-hydrate a leased batch's packet under current authority.
	 *
	 * @param array<string,mixed> $run   Decoded run.
	 * @param array<string,mixed> $batch Decoded batch.
	 * @param string|null         $known Exact manifest hash held by the caller.
	 * @param string              $token Raw lease token.
	 * @return array<string,mixed>|WP_Error Packet or a bounded error.
	 */
	private function get_batch( array $run, array $batch, ?string $known, string $token ) {
		$manifest = $this->protocol_guard( $run );
		if ( is_wp_error( $manifest ) ) {
			return $manifest;
		}
		$packet_units = array();
		$rows         = $this->batch_unit_rows( $batch );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		foreach ( $rows as $row ) {
			if ( 'leased' !== $row['status'] || null !== $row['handed_json'] || (int) ( $row['batch_id'] ?? 0 ) !== (int) $batch['id'] ) {
				continue;
			}
			$drift = ! empty( $row['probe'] ) ? true : $this->survives_lease( $row, $run );
			if ( is_wp_error( $drift ) ) {
				if ( $this->infrastructure_error( $drift ) ) {
					return $drift;
				}
				$ended = $this->end_unit( $row, 'skipped', $this->refusal_reason( (string) ( $drift->get_error_data()['reason'] ?? 'source_changed' ) ), 0 );
				if ( is_wp_error( $ended ) ) {
					return $ended;
				}
				continue;
			}
			if ( is_string( $row['unit_json'] ) && '' !== $row['unit_json'] ) {
				$unit = json_decode( (string) $row['unit_json'], true, 64, JSON_THROW_ON_ERROR );
				if ( is_array( $unit ) ) {
					$packet_units[] = $unit;
				}
			}
		}
		$with_manifest = ! ( is_string( $known ) && hash_equals( (string) $run['protocol_hash'], $known ) );
		$packet        = array(
			'protocol_hash' => (string) $manifest['protocol_hash'],
			'profile'       => 'lean',
			'units'         => array(),
		);
		if ( array() !== $packet_units ) {
			try {
				$packet = IARF_Translation_Contract_V1::fit_packet( $manifest, $packet_units, array(), $with_manifest );
			} catch ( InvalidArgumentException $error ) {
				return $this->error( 'translation_packet_too_large', 409 );
			}
		} elseif ( $with_manifest ) {
			$packet['manifest'] = $manifest;
		}
		$reply           = array_merge(
			array(
				'run_key'  => $run['run_key'],
				'batch_id' => (int) $batch['id'],
				'status'   => (string) $batch['status'],
			),
			$packet
		);
		unset( $token );
		return $reply;
	}

	/**
	 * Extend one active lease.
	 *
	 * @param array<string,mixed> $run   Decoded run.
	 * @param array<string,mixed> $batch Decoded batch.
	 * @param string              $token Raw lease token.
	 * @return array<string,mixed>|WP_Error Renewal reply.
	 */
	private function renew( array $run, array $batch, string $token ) {
		$tables  = Free_Library_Translation_Runs_Schema::tables( $this->database );
		$now     = gmdate( 'Y-m-d H:i:s' );
		$expires = max( $batch['expires_at'], time() + self::LEASE_SECONDS );
		$updated = $this->conditional_update(
			'UPDATE %i SET lease_expires_at = %s, updated_at = %s WHERE id = %d AND status = %s AND lease_token_hash = %s AND lease_expires_at >= %s',
			array( $tables['translation_batches'], gmdate( 'Y-m-d H:i:s', $expires ), $now, $batch['id'], 'leased', $this->lease_hash( $token ), $now )
		);
		if ( is_wp_error( $updated ) ) {
			return $updated;
		}
		if ( 1 !== $updated ) {
			return $this->error( 'translation_lease_lost', 409 );
		}
		return array(
			'run_key'          => $run['run_key'],
			'batch_id'         => (int) $batch['id'],
			'status'           => 'leased',
			'lease_expires_at' => gmdate( 'Y-m-d H:i:s', $expires ),
			'expires_at'       => $expires,
		);
	}

	/**
	 * Return one leased batch and its unhanded units to pending.
	 *
	 * @param array<string,mixed> $run   Decoded run.
	 * @param array<string,mixed> $batch Decoded batch.
	 * @param string              $token Raw lease token.
	 * @return array<string,mixed>|WP_Error Release reply.
	 */
	private function release( array $run, array $batch, string $token ) {
		$tables  = Free_Library_Translation_Runs_Schema::tables( $this->database );
		$updated = $this->conditional_update(
			'UPDATE %i SET status = %s, lease_token_hash = NULL, lease_expires_at = NULL, updated_at = %s WHERE id = %d AND status = %s AND lease_token_hash = %s',
			array( $tables['translation_batches'], 'returned', gmdate( 'Y-m-d H:i:s' ), $batch['id'], 'leased', $this->lease_hash( $token ) )
		);
		if ( is_wp_error( $updated ) ) {
			return $updated;
		}
		if ( 1 !== $updated ) {
			return $this->error( 'translation_lease_lost', 409 );
		}
		$rows = $this->batch_unit_rows( $batch );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		foreach ( $rows as $row ) {
			if ( 'leased' === $row['status'] && null === $row['handed_json'] && (int) ( $row['batch_id'] ?? 0 ) === (int) $batch['id'] ) {
				$returned = $this->update(
					$tables['translation_run_units'],
					array(
						'status'    => 'pending',
						'batch_id'  => null,
						'unit_json' => empty( $row['probe'] ) ? null : $row['unit_json'],
					),
					array(
						'id'          => (int) $row['id'],
						'batch_id'    => (int) $batch['id'],
						'status'      => 'leased',
						'handed_json' => null,
					)
				);
				if ( is_wp_error( $returned ) ) {
					return $returned;
				}
			}
		}
		return array(
			'run_key'  => $run['run_key'],
			'batch_id' => (int) $batch['id'],
			'status'   => 'released',
		);
	}

	/**
	 * Validate, hand in and write one submitted batch.
	 *
	 * @param array<string,mixed> $run   Decoded run.
	 * @param array<string,mixed> $batch Decoded batch.
	 * @param array<string,mixed> $args  Submit arguments.
	 * @param int                 $actor Explicit current user.
	 * @param string              $token Raw lease token.
	 * @return array<string,mixed>|WP_Error Submission reply or a bounded error.
	 */
	private function submit( array $run, array $batch, array $args, int $actor, string $token ) {
		$result     = $args['result'] ?? null;
		$claim_next = $args['claim_next'] ?? true;
		if ( ! is_bool( $claim_next ) ) {
			return $this->error( 'translation_request_invalid', 400 );
		}
		$worker = $this->worker( $args );
		if ( is_array( $result ) && array( 'result' ) === array_keys( $result ) ) {
			$result = $result['result'];
		}
		if ( ! is_array( $result ) ) {
			return $this->invalid_result( array( 'The result must be an object.' ) );
		}
		$fingerprint = IARF_Translation_Contract_V1::fingerprint( $result );
		if ( 'submitted' === $batch['status'] && null !== $batch['submission_fingerprint'] ) {
			if ( ! hash_equals( (string) $batch['submission_fingerprint'], $fingerprint ) ) {
				return new WP_Error( 'translation_batch_already_submitted', __( 'This batch already accepted a different submission.', 'free-library' ), array( 'status' => 409 ) );
			}
			return $this->stored_submit_reply( $run, $batch, $actor, $claim_next, $token );
		}
		if ( 'leased' !== $batch['status'] || null === $batch['lease_token_hash'] || $batch['expires_at'] <= time() || ! hash_equals( $batch['lease_token_hash'], $this->lease_hash( $token ) ) ) {
			return new WP_Error( 'translation_lease_invalid', __( 'A current lease is required to submit this batch.', 'free-library' ), array( 'status' => 409 ) );
		}
		$manifest = $this->protocol_guard( $run );
		if ( is_wp_error( $manifest ) ) {
			return $manifest;
		}
		if ( strlen( IARF_Translation_Contract_V1::canonical_json( $result ) ) > (int) $manifest['limits']['max_output_bytes'] ) {
			return new WP_Error( 'translation_result_too_large', __( 'The translation result exceeds the output budget.', 'free-library' ), array( 'status' => 400 ) );
		}
		$items = $this->validate_result( $batch, $result, $manifest );
		if ( is_wp_error( $items ) ) {
			return $items;
		}

		$tables = Free_Library_Translation_Runs_Schema::tables( $this->database );
		$now    = gmdate( 'Y-m-d H:i:s' );
		$moved  = $this->conditional_update(
			'UPDATE %i SET status = %s, submission_fingerprint = %s, submitting_since = %s, reply_json = NULL, updated_at = %s WHERE id = %d AND status = %s AND lease_token_hash = %s AND lease_expires_at >= %s',
			array( $tables['translation_batches'], 'submitting', $fingerprint, $now, $now, $batch['id'], 'leased', $this->lease_hash( $token ), $now )
		);
		if ( is_wp_error( $moved ) ) {
			return $moved;
		}
		if ( 1 !== $moved ) {
			$latest = $this->read_batch( (int) $batch['id'], (int) $run['id'] );
			if ( ! is_wp_error( $latest ) && 'submitted' === $latest['status'] && null !== $latest['submission_fingerprint'] && hash_equals( (string) $latest['submission_fingerprint'], $fingerprint ) ) {
				return $this->stored_submit_reply( $run, $latest, $actor, $claim_next, $token );
			}
			return $this->error( 'translation_lease_lost', 409 );
		}

		$outcomes  = array();
		$touched   = array();
		$unit_rows = $this->batch_unit_rows( $batch );
		if ( is_wp_error( $unit_rows ) ) {
			return $unit_rows;
		}
		foreach ( $unit_rows as $row ) {
			if ( 'leased' !== $row['status'] || (int) ( $row['batch_id'] ?? 0 ) !== (int) $batch['id'] ) {
				continue;
			}
			$unit_id = (string) $row['unit_id'];
			if ( ! empty( $row['probe'] ) ) {
				$outcome = $this->checkSettler()->probe_result( $run, $row, $items[ $unit_id ] ?? null, $manifest, $actor );
				if ( is_wp_error( $outcome ) ) {
					return $outcome;
				}
				$outcomes[ $unit_id ] = $outcome;
				continue;
			}
			$touched[ (int) $row['item_id'] ] = true;
			if ( null !== $row['handed_json'] ) {
				$outcomes[ $unit_id ] = array( 'unit_id' => $unit_id, 'status' => 'leased' );
				continue;
			}
			if ( ! isset( $items[ $unit_id ] ) ) {
				$outcome = $this->problem( $row, 'missing_field', $actor );
				if ( is_wp_error( $outcome ) ) {
					return $outcome;
				}
				$outcomes[ $unit_id ] = $outcome;
				continue;
			}
			$drift = $this->survives_lease( $row, $run );
			if ( is_wp_error( $drift ) ) {
				if ( $this->infrastructure_error( $drift ) ) {
					$outcome = $this->problem( $row, 'server_error', $actor );
					if ( is_wp_error( $outcome ) ) {
						return $outcome;
					}
					$outcomes[ $unit_id ] = $outcome;
					continue;
				}
				$reason = $this->refusal_reason( (string) ( $drift->get_error_data()['reason'] ?? 'source_changed' ) );
				$ended  = $this->end_unit( $row, 'skipped', $reason, $actor );
				if ( is_wp_error( $ended ) ) {
					return $ended;
				}
				$outcomes[ $unit_id ] = array( 'unit_id' => $unit_id, 'status' => 'skipped', 'reason' => $reason );
				continue;
			}
			$problem = $this->library_problem( $manifest, $items[ $unit_id ], $row );
			if ( null !== $problem ) {
				$outcome = $this->problem( $row, $problem, $actor );
				if ( is_wp_error( $outcome ) ) {
					return $outcome;
				}
				$outcomes[ $unit_id ] = $outcome;
				continue;
			}
			$answer = 'check' === (string) $run['pass']
				? $this->check_answer( $row, $items[ $unit_id ] )
				: array( 'text' => (string) $items[ $unit_id ]['text'] );
			$held = $this->update_unit(
				$row,
				array(
					'handed_json' => self::json( $answer ),
					'handed_at'   => gmdate( 'Y-m-d H:i:s' ),
					'worker'      => '' === $worker ? $row['worker'] : $worker,
					'reason'      => null,
				)
			);
			if ( is_wp_error( $held ) ) {
				return $held;
			}
			$outcomes[ $unit_id ] = array( 'unit_id' => $unit_id, 'status' => 'leased' );
		}

		foreach ( array_keys( $touched ) as $item_id ) {
			$written = 'check' === (string) $run['pass']
				? $this->checkSettler()->finish_check_item( $run, (int) $item_id, $actor )
				: $this->finish_item( $run, (int) $item_id, $actor );
			if ( is_wp_error( $written ) ) {
				return $written;
			}
		}
		// A unit whose item was written in this hand-in ends with the item's
		// ending; report that ending rather than the held state it had.
		$fresh_rows = $this->batch_unit_rows( $batch );
		if ( ! is_wp_error( $fresh_rows ) ) {
			foreach ( $fresh_rows as $row ) {
				$unit_id = (string) $row['unit_id'];
				$endings = 'check' === (string) $run['pass'] ? self::CHECK_ENDINGS : self::TRANSLATE_ENDINGS;
				if ( isset( $outcomes[ $unit_id ] ) && in_array( (string) $row['status'], $endings, true ) ) {
					$outcomes[ $unit_id ] = array(
						'unit_id' => $unit_id,
						'status'  => (string) $row['status'],
					);
					if ( '' !== (string) ( $row['reason'] ?? '' ) ) {
						$outcomes[ $unit_id ]['reason'] = (string) $row['reason'];
					}
				}
			}
		}

		$reply = $this->submit_reply( $run, (int) $batch['id'], $outcomes, $actor, $claim_next, $token );
		if ( is_wp_error( $reply ) ) {
			return $reply;
		}
		$final  = $this->read_run( (string) $run['run_key'] );
		$status = $this->status_payload( is_wp_error( $final ) ? $run : $final );
		if ( is_array( $status ) ) {
			$reply['counts']     = $status['counts'];
			$reply['left']       = $status['left'];
			$reply['run_status'] = $status['status'];
		}
		$stored = $this->store_reply( (int) $batch['id'], $reply );
		if ( is_wp_error( $stored ) ) {
			return $stored;
		}
		return $reply;
	}

	/**
	 * Keep one check verdict, counting a correction equal to the current text as right.
	 *
	 * @param array<string,mixed> $row  Leased unit row.
	 * @param array<string,mixed> $item Returned check item.
	 * @return array<string,string> Handed answer.
	 */
	private function check_answer( array $row, array $item ): array {
		$verdict = (string) ( $item['verdict'] ?? 'doubtful' );
		$answer  = array( 'verdict' => $verdict );
		if ( 'corrected' === $verdict ) {
			$text    = (string) ( $item['text'] ?? '' );
			$unit    = is_string( $row['unit_json'] ) ? json_decode( (string) $row['unit_json'], true ) : null;
			$current = is_array( $unit ) && isset( $unit['current']['text'] ) ? (string) $unit['current']['text'] : '';
			if ( $current === $text ) {
				$answer = array( 'verdict' => 'right' );
			} else {
				$answer = array(
					'verdict' => 'corrected',
					'text'    => $text,
				);
			}
		}
		if ( isset( $item['note'] ) && is_string( $item['note'] ) && '' !== trim( $item['note'] ) ) {
			$answer['note'] = (string) $item['note'];
		}
		return $answer;
	}

	/**
	 * Record one failing hand-in and return its outcome.
	 *
	 * @param array<string,mixed> $row    Unit row.
	 * @param string              $reason Stable reason.
	 * @param int                 $actor  Explicit current user.
	 * @return array<string,string>|WP_Error Outcome or a storage error.
	 */
	private function problem( array $row, string $reason, int $actor ) {
		$problems = (int) $row['problems'] + 1;
		if ( $problems >= 3 ) {
			$ended = $this->end_unit( $row, 'failed', $reason, $actor, $problems );
			if ( is_wp_error( $ended ) ) {
				return $ended;
			}
			return array(
				'unit_id' => (string) $row['unit_id'],
				'status'  => 'failed',
				'reason'  => $reason,
			);
		}
		$updated = $this->update_unit(
			$row,
			array(
				'status'      => 'problem',
				'reason'      => $reason,
				'problems'    => $problems,
				'batch_id'    => null,
				'handed_json' => null,
				'handed_at'   => null,
				'unit_json'   => empty( $row['probe'] ) ? null : $row['unit_json'],
			)
		);
		if ( is_wp_error( $updated ) ) {
			return $updated;
		}
		return array(
			'unit_id' => (string) $row['unit_id'],
			'status'  => 'problem',
			'reason'  => $reason,
		);
	}

	/**
	 * Check one returned item against the contract and the Library's own rules.
	 *
	 * @param array<string,mixed> $manifest Lean manifest.
	 * @param array<string,mixed> $item     Returned item.
	 * @param array<string,mixed> $row      Leased unit row.
	 * @return string|null Reason, or null when the item is valid.
	 */
	private function library_problem( array $manifest, array $item, array $row ): ?string {
		$unit_json = is_string( $row['unit_json'] ) ? $row['unit_json'] : '';
		$unit      = '' === $unit_json ? null : json_decode( $unit_json, true, 64, JSON_THROW_ON_ERROR );
		if ( ! is_array( $unit ) ) {
			return 'unit_mismatch';
		}
		$problem = IARF_Translation_Contract_V1::result_problem( $manifest, $item, $unit );
		if ( null !== $problem ) {
			return $problem;
		}
		if ( 'check' === (string) ( $manifest['pass'] ?? 'translate' ) ) {
			// A right or doubtful answer carries no text: only a correction can
			// break the Library's own rules, and an empty fixture must not.
			if ( 'corrected' !== (string) ( $item['verdict'] ?? '' ) ) {
				return null;
			}
			$correction = (string) ( $item['text'] ?? '' );
			if ( 'title' === (string) $row['field_key'] && self::codepoints( $correction ) > 500 ) {
				return 'too_long';
			}
			if ( 'description' === (string) $row['field_key'] && ! self::description_skeleton_matches( (string) ( $unit['text'] ?? '' ), $correction ) ) {
				return 'skeleton';
			}
			return null;
		}
		$english = (string) ( $unit['text'] ?? '' );
		$text    = (string) ( $item['text'] ?? '' );
		if ( 'title' === (string) $row['field_key'] && self::codepoints( $text ) > 500 ) {
			return 'too_long';
		}
		if ( 'description' === (string) $row['field_key'] && ! self::description_skeleton_matches( $english, $text ) ) {
			return 'skeleton';
		}
		return null;
	}

	/**
	 * Validate the submitted result's gross shape and index its items.
	 *
	 * @param array<string,mixed> $batch    Decoded batch.
	 * @param mixed               $result   Candidate result.
	 * @param array<string,mixed> $manifest Lean manifest.
	 * @return array<string,array<string,mixed>>|WP_Error Items by unit id.
	 */
	private function validate_result( array $batch, $result, array $manifest ) {
		unset( $batch );
		$result_keys = is_array( $result ) ? array_keys( $result ) : array();
		sort( $result_keys, SORT_STRING );
		if ( array( 'items', 'kind' ) !== $result_keys ) {
			return $this->invalid_result( array( 'The result object requires exactly kind and items.' ) );
		}
		if ( Free_Library_Translation_Runs_Schema::KIND !== ( $result['kind'] ?? null ) ) {
			return $this->invalid_result( array( 'kind must be ' . Free_Library_Translation_Runs_Schema::KIND . '.' ) );
		}
		$items = $result['items'] ?? null;
		if ( ! is_array( $items ) || ! array_is_list( $items ) || count( $items ) < 1 || count( $items ) > (int) $manifest['limits']['max_units'] ) {
			return $this->invalid_result( array( 'items must be a non-empty list within the unit ceiling.' ) );
		}
		$indexed = array();
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) || ! is_string( $item['unit_id'] ?? null ) || isset( $indexed[ $item['unit_id'] ] ) ) {
				continue;
			}
			$indexed[ $item['unit_id'] ] = $item;
		}
		return $indexed;
	}

	/**
	 * Build the submitted reply for one batch.
	 *
	 * @param array<string,mixed>                $run        Decoded run.
	 * @param int                                $batch_id   Batch identifier.
	 * @param array<string,array<string,string>> $outcomes   Unit outcomes.
	 * @param int                                $actor      Explicit current user.
	 * @param bool                               $claim_next Whether to lease the next packet.
	 * @param string                             $token      Raw lease token.
	 * @return array<string,mixed>|WP_Error Reply or a bounded error.
	 */
	private function submit_reply( array $run, int $batch_id, array $outcomes, int $actor, bool $claim_next, string $token ) {
		$status = $this->status_payload( $run );
		if ( is_wp_error( $status ) ) {
			return $status;
		}
		$reply = array(
			'run_key'    => $run['run_key'],
			'batch_id'   => $batch_id,
			'status'     => 'submitted',
			'counts'     => $status['counts'],
			'left'       => $status['left'],
			'run_status' => $status['status'],
			'units'      => array_values( $outcomes ),
		);
		$problems = array();
		foreach ( $outcomes as $outcome ) {
			if ( in_array( (string) $outcome['status'], array( 'problem', 'failed', 'skipped', 'refused' ), true ) ) {
				$problems[] = $outcome;
			}
		}
		if ( array() !== $problems ) {
			$reply['problems'] = $problems;
		}
		if ( $claim_next && 'cancelled' !== $status['status'] ) {
			$claimed = $this->claim( $run, array( 'known_manifest_hash' => (string) $run['protocol_hash'] ), $actor );
			if ( is_array( $claimed ) ) {
				unset( $claimed['run_key'], $claimed['status'] );
				$reply['next'] = $claimed;
			} elseif ( 'translation_no_batch_available' === $claimed->get_error_code() ) {
				$reply['next_action'] = 'none';
			} else {
				$reply['next_action'] = 'claim';
				$reply['next_error']  = $claimed->get_error_code();
			}
		}
		unset( $token );
		return $reply;
	}

	/**
	 * Replay a stored submission reply, or rebuild one for a batch stored before.
	 *
	 * @param array<string,mixed> $run        Decoded run.
	 * @param array<string,mixed> $batch      Decoded batch.
	 * @param int                 $actor      Explicit current user.
	 * @param bool                $claim_next Whether to lease the next packet.
	 * @param string              $token      Raw lease token.
	 * @return array<string,mixed>|WP_Error Reply or a bounded error.
	 */
	private function stored_submit_reply( array $run, array $batch, int $actor, bool $claim_next, string $token ) {
		if ( is_string( $batch['reply_json'] ) && '' !== $batch['reply_json'] ) {
			$stored = json_decode( (string) $batch['reply_json'], true, 64, JSON_THROW_ON_ERROR );
			if ( is_array( $stored ) ) {
				return $stored;
			}
		}
		$outcomes = array();
		foreach ( $this->batch_unit_rows( $batch ) as $row ) {
			$outcomes[ (string) $row['unit_id'] ] = array(
				'unit_id' => (string) $row['unit_id'],
				'status'  => (string) $row['status'],
				'reason'  => (string) ( $row['reason'] ?? '' ),
			);
		}
		return $this->submit_reply( $run, (int) $batch['id'], $outcomes, $actor, $claim_next, $token );
	}

	/**
	 * Write one item once every unit of it has ended or been handed in.
	 *
	 * @param array<string,mixed> $run     Decoded run.
	 * @param int                 $item_id Item identifier.
	 * @param int                 $actor   Explicit current user.
	 * @return true|WP_Error Whether the item is now settled.
	 */
	private function finish_item( array $run, int $item_id, int $actor ) {
		$rows = $this->item_unit_rows( (int) $run['id'], $item_id );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$handed  = array();
		$blocked = false;
		foreach ( $rows as $row ) {
			if ( 'leased' === $row['status'] && null === $row['handed_json'] ) {
				return true;
			}
			if ( 'leased' === $row['status'] ) {
				$handed[] = $row;
				continue;
			}
			if ( in_array( (string) $row['status'], self::OPEN_STATES, true ) ) {
				return true;
			}
			if ( ! empty( $row['offered'] ) && self::unit_blocks_ending( $row ) ) {
				$blocked = true;
			}
		}
		if ( array() === $handed ) {
			return true;
		}
		$snapshot = $this->snapshot( $item_id, (string) $run['target_language'], $actor );
		if ( is_wp_error( $snapshot ) ) {
			if ( $this->infrastructure_error( $snapshot ) ) {
				return $this->reopen_units( $rows, 'server_error', $actor );
			}
			return $this->end_units( $rows, 'skipped', $this->refusal_reason( (string) ( $snapshot->get_error_data()['reason'] ?? 'unsupported' ) ), $actor );
		}
		$translation = is_array( $snapshot['translation'] ?? null ) ? $snapshot['translation'] : null;
		$revision    = (int) ( $translation['content_revision'] ?? ( $snapshot['expected_revision'] ?? 0 ) );
		if ( $blocked ) {
			return $this->settle_blocked_item( $run, $rows, $handed, $snapshot, $revision, $actor );
		}
		$live        = 'publish' === $run['ending'];
		$replace     = ! empty( $run['replace_person_version'] );
		$person      = is_array( $snapshot['person'] ?? null ) ? $snapshot['person'] : array();
		// The rules are applied again to the item as it is now. A person's
		// working text is never written into; a person's live passage is never
		// overwritten without the replacement flag.
		if ( ! $replace ) {
			$live_passages = is_array( $person['live_passages'] ?? null ) ? $person['live_passages'] : array();
			if ( 'publish' !== $run['ending'] && ! empty( $person['working'] ) ) {
				return $this->end_units( $rows, 'skipped', 'person_version', $actor );
			}
			foreach ( $handed as $row ) {
				if ( in_array( (string) $row['field_key'], $live_passages, true ) ) {
					return $this->end_units( $rows, 'skipped', 'person_version', $actor );
				}
			}
		}
		$base = array(
			'title'       => $live ? '' : (string) ( $snapshot['title'] ?? '' ),
			'description' => $live ? '' : (string) ( $snapshot['description'] ?? '' ),
		);
		$has_live    = null !== $translation && (int) ( $translation['published_revision'] ?? 0 ) > 0;
		$current     = is_array( $snapshot['field_hashes'] ?? null ) ? $snapshot['field_hashes'] : array();
		$stored      = null !== $translation && is_array( $translation['field_hashes'] ?? null ) ? $translation['field_hashes'] : array();
		$handed_map  = array();
		foreach ( $handed as $row ) {
			$handed_map[ (string) $row['field_key'] ] = true;
		}
		foreach ( array( 'title', 'description' ) as $field ) {
			if ( isset( $handed_map[ $field ] ) ) {
				continue;
			}
			if ( ! $live ) {
				if ( null !== $translation ) {
					$base[ $field ] = (string) ( $translation[ $field ] ?? $base[ $field ] );
				}
				continue;
			}
			if ( $has_live ) {
				$base[ $field ] = (string) ( $translation[ 'published_' . $field ] ?? '' );
				continue;
			}
			$working     = null !== $translation ? (string) ( $translation[ $field ] ?? '' ) : '';
			$fingerprint = $stored[ $field ] ?? null;
			$up_to_date  = ! is_string( $fingerprint )
				|| ( isset( $current[ $field ] ) && is_string( $current[ $field ] ) && hash_equals( $fingerprint, $current[ $field ] ) );
			if ( '' !== trim( $working ) && $up_to_date ) {
				$base[ $field ] = $working;
				continue;
			}
			if ( '' !== trim( (string) ( $snapshot[ $field ] ?? '' ) ) ) {
				return $this->end_units( $rows, 'refused', 'publication_refused', $actor );
			}
		}
		foreach ( $handed as $row ) {
			$text   = json_decode( (string) $row['handed_json'], true, 64, JSON_THROW_ON_ERROR );
			$field  = (string) $row['field_key'];
			if ( is_array( $text ) && isset( $text['text'] ) ) {
				$base[ $field ] = (string) $text['text'];
			}
		}
		// Fingerprint and write the text as the localization service stores it,
		// so a later made_by_run check reads the same value as current.
		foreach ( array( 'title', 'description' ) as $field ) {
			$base[ $field ] = self::stored_text( $field, (string) $base[ $field ] );
		}
		usort(
			$handed,
			static function ( array $a, array $b ): int {
				return array( (string) ( $a['handed_at'] ?? '' ), (int) $a['id'] ) <=> array( (string) ( $b['handed_at'] ?? '' ), (int) $b['id'] );
			}
		);
		$labels = self::worker_label( array_values( array_filter( array_map( static fn( array $row ): string => (string) ( $row['worker'] ?? '' ), $handed ) ) ) );
		$fields = array();
		foreach ( $handed as $row ) {
			$fields[] = (string) $row['field_key'];
		}
		$source_hash = (string) ( $snapshot['source_hash'] ?? '' );

		if ( 'publish' === $run['ending'] ) {
			$written = $this->domain->publish( $item_id, (string) $run['target_language'], $base['title'], $base['description'], $source_hash, (int) $run['owner_user_id'], $labels, $replace, $revision );
			if ( is_wp_error( $written ) ) {
				return $this->finish_write_failure( $run, $rows, $handed, $base, $source_hash, $revision, $actor, $written );
			}
			$marked = $this->mark_written( $rows, $base );
			if ( is_wp_error( $marked ) ) {
				return $marked;
			}
			return $this->end_units( $handed, 'published', '', $actor );
		}

		$saved = $this->domain->save( $item_id, (string) $run['target_language'], $base['title'], $base['description'], $source_hash, $revision, $replace );
		if ( is_wp_error( $saved ) ) {
			return $this->finish_write_failure( $run, $rows, $handed, $base, $source_hash, $revision, $actor, $saved );
		}
		if ( 'review' === $run['ending'] ) {
			$review = $this->domain->transition_in_review( $item_id, (string) $run['target_language'], (int) ( $saved['content_revision'] ?? $revision + 1 ), $labels );
			if ( is_wp_error( $review ) ) {
				return $this->finish_write_failure( $run, $rows, $handed, $base, $source_hash, $revision + 1, $actor, $review );
			}
			$marked = $this->mark_written( $rows, $base );
			if ( is_wp_error( $marked ) ) {
				return $marked;
			}
			return $this->end_units( $handed, 'in_review', '', $actor );
		}
		$marked = $this->mark_written( $rows, $base );
		if ( is_wp_error( $marked ) ) {
			return $marked;
		}
		return $this->end_units( $handed, 'saved', '', $actor );
	}









	/**
	 * Record the text this run wrote, field by field, on every unit of an item.
	 *
	 * @param list<array<string,mixed>> $rows The item's unit rows.
	 * @param array<string,string>      $map  Field => text as written.
	 * @return true|WP_Error Whether every fingerprint was stored.
	 */
	private function mark_written( array $rows, array $map ) {
		foreach ( $rows as $row ) {
			$field = (string) $row['field_key'];
			if ( ! array_key_exists( $field, $map ) ) {
				continue;
			}
			$updated = $this->update_unit( $row, array( 'written_fingerprint' => self::text_fingerprint( (string) $map[ $field ] ) ) );
			if ( is_wp_error( $updated ) ) {
				return $updated;
			}
		}
		return true;
	}

	/**
	 * Join the labels of the units' workers in first hand-in order.
	 *
	 * @param list<array<string,mixed>> $handed Handed-in unit rows.
	 * @return string Joined label.
	 */
	private function handed_workers( array $handed ): string {
		usort(
			$handed,
			static function ( array $a, array $b ): int {
				return array( (string) ( $a['handed_at'] ?? '' ), (int) $a['id'] ) <=> array( (string) ( $b['handed_at'] ?? '' ), (int) $b['id'] );
			}
		);
		return self::worker_label( array_values( array_filter( array_map( static fn( array $row ): string => (string) ( $row['worker'] ?? '' ), $handed ) ) ) );
	}



	/**
	 * Whether one offered unit ended in a way that blocks the item's ending.
	 *
	 * Units created at start already ended are not offered and never block.
	 *
	 * @param array<string,mixed> $row Unit row.
	 * @return bool Whether the unit blocks the ending.
	 */
	private static function unit_blocks_ending( array $row ): bool {
		$status = (string) ( $row['status'] ?? '' );
		if ( in_array( $status, array( 'failed', 'refused', 'cancelled' ), true ) ) {
			return true;
		}
		return 'skipped' === $status && in_array( (string) ( $row['reason'] ?? '' ), array( 'source_changed', 'current_changed', 'person_version' ), true );
	}

	/**
	 * Save one blocked item's succeeded units as a model's working text.
	 *
	 * The item is not published and not handed in for review. Rule 1 still
	 * protects a person's text; a save the service refuses ends the units as
	 * that refusal requires.
	 *
	 * @param array<string,mixed>       $run      Decoded run.
	 * @param list<array<string,mixed>> $rows     The item's unit rows.
	 * @param list<array<string,mixed>> $handed   Handed-in rows.
	 * @param array<string,mixed>       $snapshot Current item snapshot.
	 * @param int                       $revision Working content revision.
	 * @param int                       $actor    Explicit current user.
	 * @return true|WP_Error Whether the item is settled.
	 */
	private function settle_blocked_item( array $run, array $rows, array $handed, array $snapshot, int $revision, int $actor ) {
		if ( array() === $handed ) {
			return true;
		}
		$translation = is_array( $snapshot['translation'] ?? null ) ? $snapshot['translation'] : null;
		$base        = array(
			'title'       => (string) ( $snapshot['title'] ?? '' ),
			'description' => (string) ( $snapshot['description'] ?? '' ),
		);
		if ( null !== $translation ) {
			$base['title']       = (string) ( $translation['title'] ?? $base['title'] );
			$base['description'] = (string) ( $translation['description'] ?? $base['description'] );
		}
		foreach ( $handed as $row ) {
			$text  = json_decode( (string) $row['handed_json'], true, 64, JSON_THROW_ON_ERROR );
			$field = (string) $row['field_key'];
			if ( is_array( $text ) && isset( $text['text'] ) ) {
				$base[ $field ] = (string) $text['text'];
			}
		}
		$saved = $this->domain->save(
			(int) $rows[0]['item_id'],
			(string) $run['target_language'],
			$base['title'],
			$base['description'],
			(string) ( $snapshot['source_hash'] ?? '' ),
			$revision,
			! empty( $run['replace_person_version'] )
		);
		if ( is_wp_error( $saved ) ) {
			$code = $saved->get_error_code();
			if ( in_array( $code, array( 'review_person_version_present', 'localization_person_version_present', 'person_version' ), true ) ) {
				return $this->end_units( $rows, 'skipped', 'person_version', $actor );
			}
			if ( in_array( $code, array( 'localization_source_changed', 'localization_revision_conflict' ), true ) ) {
				return $this->end_units( $rows, 'skipped', 'source_changed', $actor );
			}
			return $this->reopen_units( $handed, 'server_error', $actor );
		}
		$marked = $this->mark_written( $rows, $base );
		if ( is_wp_error( $marked ) ) {
			return $marked;
		}
		return $this->end_units( $handed, 'saved', '', $actor );
	}

	/**
	 * Apply one item write failure to its handed units.
	 *
	 * @param array<string,mixed>                $run         Decoded run.
	 * @param list<array<string,mixed>>          $rows        The item's unit rows.
	 * @param list<array<string,mixed>>          $handed      The handed-in rows.
	 * @param array<string,string>               $base        Composed text.
	 * @param string                             $source_hash Current item source hash.
	 * @param int                                $revision    Working content revision.
	 * @param int                                $actor       Explicit current user.
	 * @param WP_Error                           $error       Write failure.
	 * @return true|WP_Error Whether the failure was applied.
	 */
	private function finish_write_failure( array $run, array $rows, array $handed, array $base, string $source_hash, int $revision, int $actor, WP_Error $error ) {
		$data   = $error->get_error_data();
		$status = is_array( $data ) ? (int) ( $data['status'] ?? 500 ) : 500;
		$code   = $error->get_error_code();
		if ( in_array( $code, array( 'review_person_version_present', 'localization_person_version_present', 'person_version' ), true ) ) {
			return $this->end_units( $rows, 'skipped', 'person_version', $actor );
		}
		if ( in_array( $code, array( 'localization_source_changed', 'localization_revision_conflict' ), true ) ) {
			return $this->end_units( $rows, 'skipped', 'source_changed', $actor );
		}
		if ( 'publish' === $run['ending'] && $status < 500 ) {
			// Keep the refused publication's text as a model's working text where
			// rule 1 allows it, then end the item as refused.
			$kept = $this->domain->save( (int) $rows[0]['item_id'], (string) $run['target_language'], $base['title'], $base['description'], $source_hash, $revision );
			if ( ! is_wp_error( $kept ) ) {
				$marked = $this->mark_written( $rows, $base );
				if ( is_wp_error( $marked ) ) {
					return $marked;
				}
			}
			return $this->end_units( $rows, 'refused', 'publication_refused', $actor );
		}
		return $this->reopen_units( $handed, 'server_error', $actor );
	}

	/**
	 * Complete every item whose handed-in units already cover it.
	 *
	 * @param array<string,mixed> $run Decoded run.
	 * @return true|WP_Error Whether the sweep ran.
	 */
	private function complete_ready_items( array $run ) {
		$tables = Free_Library_Translation_Runs_Schema::tables( $this->database );
		$rows   = $this->rows(
			$this->prepare(
				'SELECT DISTINCT item_id FROM %i WHERE run_id = %d AND handed_json IS NOT NULL AND probe = 0',
				$tables['translation_run_units'],
				(int) $run['id']
			)
		);
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		foreach ( $rows as $row ) {
			$settled = 'check' === (string) $run['pass']
				? $this->checkSettler()->finish_check_item( $run, (int) ( $row['item_id'] ?? 0 ), (int) $run['owner_user_id'] )
				: $this->finish_item( $run, (int) ( $row['item_id'] ?? 0 ), (int) $run['owner_user_id'] );
			if ( is_wp_error( $settled ) ) {
				return $settled;
			}
		}
		return true;
	}

















	/**
	 * The stored payload of one planted probe.
	 *
	 * @param array<string,mixed> $row Unit row.
	 * @return array{unit:array<string,mixed>,source_fingerprint:string,source_hash:string}|WP_Error Payload.
	 */
	private function probe_payload( array $row ) {
		$unit = null === $row['unit_json'] ? null : json_decode( (string) $row['unit_json'], true );
		if ( ! is_array( $unit ) || ! is_string( $row['source_fingerprint'] ) ) {
			return new WP_Error( 'translation_unit_unsupported', __( 'This unit cannot be offered.', 'free-library' ), array( 'status' => 409, 'reason' => 'unsupported' ) );
		}
		return array(
			'unit'               => $unit,
			'source_fingerprint' => (string) $row['source_fingerprint'],
			'source_hash'        => is_string( $row['source_hash'] ?? null ) ? (string) $row['source_hash'] : '',
		);
	}





	/**
	 * Delegate to the journal repository.
	 *
	 * @param array<string,mixed> $run
	 * @return true|WP_Error Whether recovery ran.
	 */
	private function recover_expired_leases( array $run ) {
		return $this->repository->recover_expired_leases( $run );
	}

	/**
	 * Cancel every unfinished unit and batch, then the run.
	 *
	 * @param array<string,mixed> $run Decoded run.
	 * @return array<string,mixed>|WP_Error Run status.
	 */
	private function cancel( array $run ) {
		$tables = Free_Library_Translation_Runs_Schema::tables( $this->database );
		$recovery = $this->recover_stale_submitting( $run );
		if ( is_wp_error( $recovery ) ) {
			return $recovery;
		}
		if ( in_array( $run['status'], array( 'cancelled', 'completed' ), true ) ) {
			return $this->status_payload( $run );
		}
		if ( $run['units_table'] ) {
			$rows = $this->read_run_units( (int) $run['id'] );
			if ( is_wp_error( $rows ) ) {
				return $rows;
			}
			foreach ( $rows as $row ) {
				if ( in_array( (string) $row['status'], self::OPEN_STATES, true ) ) {
					$ended = $this->end_unit( $row, 'cancelled', 'cancelled', 0 );
					if ( is_wp_error( $ended ) ) {
						return $ended;
					}
				}
			}
			$this->checkSettler()->drop_open_probes( $run );
		}
		$batches_cancelled = $this->conditional_update(
			'UPDATE %i SET status = %s, lease_token_hash = NULL, lease_expires_at = NULL, updated_at = %s WHERE run_id = %d AND status IN (%s, %s)',
			array( $tables['translation_batches'], 'cancelled', gmdate( 'Y-m-d H:i:s' ), $run['id'], 'pending', 'leased' )
		);
		if ( is_wp_error( $batches_cancelled ) ) {
			return $batches_cancelled;
		}
		$updated = $this->update( $tables['translation_runs'], array( 'status' => 'cancelled', 'updated_at' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => (int) $run['id'] ) );
		if ( is_wp_error( $updated ) ) {
			return $updated;
		}
		$run['status'] = 'cancelled';
		$finished      = $this->checkSettler()->maybe_finish_checks( $run );
		if ( is_wp_error( $finished ) ) {
			return $finished;
		}
		return $this->status_payload( $run );
	}

	/**
	 * Delete one finished run's journal rows.
	 *
	 * The items and the translated texts a run produced are Library content
	 * and are never touched: only the run, its batches and its unit rows go.
	 * The caller has already proved owner or administrator authority.
	 *
	 * @param array<string,mixed> $run Decoded run.
	 * @return array<string,mixed>|WP_Error Deletion reply or a bounded error.
	 */
	private function delete_run( array $run ) {
		$open = $this->run_has_open_units( $run );
		if ( $open ) {
			return new WP_Error( 'translation_run_open', __( 'Cancel the run before deleting it.', 'free-library' ), array( 'status' => 409 ) );
		}
		if ( ! $this->begin_run_write() ) {
			return $this->error( 'translation_run_storage_failed', 503 );
		}
		$run_write_open = true;
		try {
			$deleted = $this->repository->delete_run_rows( (int) $run['id'] );
			if ( is_wp_error( $deleted ) ) {
				return $deleted;
			}
			if ( ! $this->commit_run_write() ) {
				$run_write_open = false;
				return $this->error( 'translation_run_storage_failed', 503 );
			}
			$run_write_open = false;
		} finally {
			if ( $run_write_open ) {
				$this->rollback_run_write();
			}
		}
		return array(
			'deleted' => true,
			'run_key' => (string) $run['run_key'],
		);
	}

	/**
	 * The configured run-journal retention in days, or null to keep every run.
	 *
	 * @return int|null Positive bounded day count, or null.
	 */
	private function retention_days(): ?int {
		$days = function_exists( 'apply_filters' ) ? apply_filters( 'free_library_translation_run_retention_days', null ) : null;
		return is_int( $days ) && $days > 0 && $days <= 3650 ? $days : null;
	}

	/**
	 * Delete finished runs older than the optional retention period.
	 *
	 * Off by default: with no filter value nothing is deleted. It runs at the
	 * start of a new run so the filter takes effect without a new scheduled
	 * hook, skips open runs, and best-effort failures never block the start.
	 *
	 * @return int Number of runs deleted.
	 */
	private function purge_expired_runs(): int {
		$days = $this->retention_days();
		if ( null === $days ) {
			return 0;
		}
		$tables  = Free_Library_Translation_Runs_Schema::tables( $this->database );
		$cutoff  = gmdate( 'Y-m-d H:i:s', time() - $days * 86400 );
		$after   = 0;
		$deleted = 0;
		do {
			// The query selects only runs with no open unit row, so runs stuck
			// open cannot starve the oldest page; the PHP check below repeats it
			// for rows the SQL cannot see (a run without unit rows).
			$rows = $this->rows(
				$this->prepare(
					'SELECT r.* FROM %i r WHERE r.updated_at < %s AND r.id > %d AND NOT EXISTS (SELECT 1 FROM %i u WHERE u.run_id = r.id AND u.status IN (%s, %s, %s)) ORDER BY r.id ASC LIMIT %d',
					$tables['translation_runs'],
					$cutoff,
					$after,
					$tables['translation_run_units'],
					'pending',
					'leased',
					'problem',
					100
				)
			);
			if ( is_wp_error( $rows ) ) {
				break;
			}
			foreach ( $rows as $row ) {
				$after = max( $after, (int) $row['id'] );
				$run   = $this->decode_run( $row );
				if ( is_wp_error( $run ) || $this->run_has_open_units( $run ) ) {
					continue;
				}
				if ( ! $this->begin_run_write() ) {
					continue;
				}
				$removed = $this->repository->delete_run_rows( (int) $run['id'] );
				if ( is_wp_error( $removed ) || ! $this->commit_run_write() ) {
					$this->rollback_run_write();
					continue;
				}
				++$deleted;
			}
		} while ( count( $rows ) === 100 );
		return $deleted;
	}

	/**
	 * Whether one run still has open units or an open batch.
	 *
	 * An uncertain read is treated as open, so retention and deletion keep
	 * the run rather than removing one that may still be in use.
	 *
	 * @param array<string,mixed> $run Decoded run.
	 * @return bool Whether the run is still open.
	 */
	private function run_has_open_units( array $run ): bool {
		if ( ! empty( $run['units_table'] ) ) {
			$rows = $this->read_run_units( (int) $run['id'] );
			if ( is_wp_error( $rows ) ) {
				return true;
			}
			foreach ( $rows as $row ) {
				if ( in_array( (string) ( $row['status'] ?? '' ), self::OPEN_STATES, true ) ) {
					return true;
				}
			}
			return false;
		}
		$batches = $this->read_run_batches( (int) $run['id'] );
		if ( is_wp_error( $batches ) ) {
			return true;
		}
		foreach ( $batches as $batch ) {
			if ( in_array( (string) ( $batch['status'] ?? '' ), array( 'pending', 'leased', 'submitting' ), true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Count eligible items and their localization states for one target.
	 *
	 * Only the actors the tool is listed for may read the population ahead of
	 * a run: editors and administrators hold ordinary item-edit authority.
	 *
	 * @param array<string,mixed> $args  Overview arguments.
	 * @param int                 $actor Explicit current user.
	 * @return array<string,mixed>|WP_Error Counts or a bounded error.
	 */
	private function overview( array $args, int $actor ) {
		if ( ! function_exists( 'free_library_is_editor_or_admin' ) || ! free_library_is_editor_or_admin( $actor ) ) {
			return new WP_Error( 'translation_runs_forbidden', __( 'Only an editor or administrator may read the translation overview.', 'free-library' ), array( 'status' => 403 ) );
		}
		$target = free_library_normalize_language_code( $args['target_language'] ?? '', 'und' );
		if ( 'und' === $target ) {
			return new WP_Error( 'translation_target_language_unregistered', __( 'Choose a target language from the content-language registry.', 'free-library' ), array( 'status' => 400 ) );
		}
		$target_status = $this->domain->target_language_status( $target );
		if ( is_wp_error( $target_status ) ) {
			return $target_status;
		}
		if ( 'missing' === $target_status ) {
			return new WP_Error( 'translation_target_language_unregistered', __( 'Choose a target language from the content-language registry.', 'free-library' ), array( 'status' => 400 ) );
		}
		if ( 'disabled' === $target_status ) {
			return new WP_Error( 'translation_target_language_disabled', __( 'That target language is disabled in the content-language registry.', 'free-library' ), array( 'status' => 400 ) );
		}
		$raw_selector = $args['selector'] ?? null;
		if ( null !== $raw_selector ) {
			if ( ! is_array( $raw_selector ) ) {
				return $this->error( 'translation_request_invalid', 400 );
			}
			$pass_arg = $args['pass'] ?? null;
			if ( null !== $pass_arg ) {
				if ( ! is_string( $pass_arg ) || ! in_array( $pass_arg, array( 'translate', 'check' ), true ) ) {
					return $this->error( 'translation_request_invalid', 400 );
				}
				if ( 'check' === $pass_arg && ! Free_Library_Translation_Runs_Schema::check_ready() ) {
					return new WP_Error( 'translation_pass_unavailable', __( 'The check pass is not available yet.', 'free-library' ), array( 'status' => 409 ) );
				}
				if ( ! isset( $raw_selector['pass'] ) ) {
					$raw_selector['pass'] = $pass_arg;
				}
			}
			unset( $raw_selector['limit'] );
			if ( 'check' === ( $raw_selector['pass'] ?? 'translate' ) && ! Free_Library_Translation_Runs_Schema::check_ready() ) {
				return new WP_Error( 'translation_pass_unavailable', __( 'The check pass is not available yet.', 'free-library' ), array( 'status' => 409 ) );
			}
			try {
				$normalised = IARF_Translation_Contract_V1::selector( $raw_selector, $this->domain->selector_owner(), $target );
			} catch ( InvalidArgumentException $error ) {
				return new WP_Error( 'translation_selector_invalid', __( 'The run selector is invalid.', 'free-library' ), array( 'status' => 400 ) );
			}
			if ( 'check' === $normalised['pass'] && ! Free_Library_Translation_Runs_Schema::check_ready() ) {
				return new WP_Error( 'translation_pass_unavailable', __( 'The check pass is not available yet.', 'free-library' ), array( 'status' => 409 ) );
			}
			$replace = $args['replace_person_version'] ?? false;
			if ( ! is_bool( $replace ) ) {
				return $this->error( 'translation_request_invalid', 400 );
			}
			$source = $args['source_language'] ?? 'en';
			if ( ! is_string( $source ) ) {
				return $this->error( 'translation_request_invalid', 400 );
			}
			try {
				$source = IARF_Translation_Contract_V1::normalize_language( $source );
			} catch ( InvalidArgumentException $error ) {
				return new WP_Error( 'translation_source_language_invalid', __( 'Supply a BCP 47 source language tag.', 'free-library' ), array( 'status' => 400 ) );
			}
			if ( 'check' === $normalised['pass'] ) {
				if ( isset( $normalised['made_by_run'] ) ) {
					$counted = $this->planner()->check_made_by_overview( $normalised, $source, $actor );
				} else {
					$counted = $this->domain->check_selector_overview( $normalised, $source, $actor );
				}
				return $counted;
			}
			$result = $this->domain->selector_overview( $normalised, $replace, $source, $actor );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			return $result;
		}
		$counts = $this->domain->overview( $target, $actor );
		if ( is_wp_error( $counts ) ) {
			return $counts;
		}
		return array(
			'target_language' => $target,
			'eligible'        => (int) ( $counts['eligible'] ?? 0 ),
			'missing'         => (int) ( $counts['missing'] ?? 0 ),
			'draft'           => (int) ( $counts['draft'] ?? 0 ),
			'in_review'       => (int) ( $counts['in_review'] ?? 0 ),
			'published'       => (int) ( $counts['published'] ?? 0 ),
			'stale'           => (int) ( $counts['stale'] ?? 0 ),
		);
	}

	/**
	 * List the caller's runs, newest first, in the shared shape.
	 *
	 * @param array<string,mixed> $args  List arguments.
	 * @param int                 $actor Explicit current user.
	 * @return array<string,mixed>|WP_Error List reply or a bounded error.
	 */
	private function list_runs( array $args, int $actor ) {
		$page     = $args['page'] ?? 1;
		$per_page = $args['per_page'] ?? 20;
		$all      = $args['all'] ?? false;
		if ( ! is_int( $page ) || $page < 1 || ! is_int( $per_page ) || $per_page < 1 || $per_page > 50 || ! is_bool( $all ) ) {
			return $this->error( 'translation_request_invalid', 400 );
		}
		$admin = $all && function_exists( 'user_can' ) && user_can( $actor, 'manage_options' );
		$tables = Free_Library_Translation_Runs_Schema::tables( $this->database );
		$offset = ( $page - 1 ) * $per_page;
		if ( $all && ! $admin ) {
			return new WP_Error( 'translation_runs_forbidden', __( 'Only an administrator may list every run.', 'free-library' ), array( 'status' => 403 ) );
		}
		if ( $admin ) {
			$rows  = $this->rows( $this->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d OFFSET %d', $tables['translation_runs'], $per_page, $offset ) );
			$total = $this->database->get_var( $this->prepare( 'SELECT COUNT(*) FROM %i', $tables['translation_runs'] ) );
		} else {
			$rows  = $this->rows( $this->prepare( 'SELECT * FROM %i WHERE owner_user_id = %d ORDER BY id DESC LIMIT %d OFFSET %d', $tables['translation_runs'], $actor, $per_page, $offset ) );
			$total = $this->database->get_var( $this->prepare( 'SELECT COUNT(*) FROM %i WHERE owner_user_id = %d', $tables['translation_runs'], $actor ) );
		}
		if ( is_wp_error( $rows ) || '' !== (string) $this->database->last_error || ! is_numeric( $total ) ) {
			return $this->error( 'translation_run_storage_failed', 503 );
		}
		$runs = array();
		foreach ( $rows as $row ) {
			$run     = $this->decode_run( $row );
			$summary = is_wp_error( $run ) ? null : $this->run_summary( $run );
			if ( is_array( $summary ) ) {
				$runs[] = $summary;
			}
		}
		return array(
			'runs'     => $runs,
			'page'     => $page,
			'per_page' => $per_page,
			'total'    => (int) $total,
		);
	}

	/**
	 * Build the compact status reply from fresh unit rows.
	 *
	 * @param array<string,mixed> $run    Decoded run.
	 * @param bool                $detail Whether to include the per-unit list.
	 * @param bool                $settle Whether the actor may run settlement writes.
	 * @return array<string,mixed>|WP_Error Status reply.
	 */
	private function status_payload( array $run, bool $detail = false, bool $settle = true ) {
		if ( $settle ) {
			$recovery = $this->recover_stale_submitting( $run );
			if ( is_wp_error( $recovery ) ) {
				return $recovery;
			}
		}
		$fresh = $this->read_run( $run['run_key'] );
		if ( is_array( $fresh ) ) {
			$run = $fresh;
		}
		if ( $settle ) {
			$finished = $this->checkSettler()->maybe_finish_checks( $run );
			if ( is_wp_error( $finished ) ) {
				return $finished;
			}
		}
		$summary = $this->run_summary( $run );
		if ( is_wp_error( $summary ) ) {
			return $summary;
		}
		$reply = array(
			'run_key'       => $run['run_key'],
			'status'        => $summary['status'],
			'counts'        => $summary['counts'],
			'left'          => $summary['left'],
			'protocol_hash' => $run['protocol_hash'],
			'pass'          => (string) $run['pass'],
			'checks_voided' => $run['checks_voided'],
			'ending'        => $run['ending'],
			'submit_for_review' => 'review' === $run['ending'],
		);
		$batches = $this->read_run_batches( (int) $run['id'] );
		if ( ! is_wp_error( $batches ) ) {
			$batch_counts = array();
			foreach ( array( 'pending', 'leased', 'submitting', 'submitted', 'returned', 'invalidated', 'cancelled' ) as $state ) {
				$batch_counts[ $state ] = 0;
			}
			foreach ( $batches as $batch ) {
				if ( isset( $batch_counts[ $batch['status'] ] ) ) {
					++$batch_counts[ $batch['status'] ];
				}
			}
			$reply['batches'] = $batch_counts;
		}
		if ( $detail ) {
			$rows = $this->run_unit_rows( $run );
			if ( is_wp_error( $rows ) ) {
				return $rows;
			}
			$units = array();
			foreach ( $rows as $row ) {
				$entry = array(
					'unit_id' => (string) ( $row['unit_id'] ?? '' ),
					'status'  => (string) ( $row['status'] ?? 'pending' ),
				);
				if ( isset( $row['reason'] ) && '' !== (string) $row['reason'] ) {
					$entry['reason'] = (string) $row['reason'];
				}
				$units[] = $entry;
			}
			$reply['units'] = $units;
		}
		return $reply;
	}

	/**
	 * Build the shared run shape for one run.
	 *
	 * @param array<string,mixed> $run Decoded run.
	 * @return array<string,mixed>|WP_Error Summary.
	 */
	private function run_summary( array $run ) {
		$rows = $this->run_unit_rows( $run );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$counts = $this->counts_for_rows( $rows, (string) $run['pass'] );
		$left   = 0;
		foreach ( self::OPEN_STATES as $state ) {
			$left += (int) ( $counts[ $state ] ?? 0 );
		}
		$status = $this->run_status( (string) $run['status'], $counts );
		return array(
			'run_id'          => $run['run_key'],
			'pass'            => (string) $run['pass'],
			'checks_voided'   => $run['checks_voided'],
			'ending'          => (string) $run['ending'],
			'target_language' => (string) $run['target_language'],
			'status'          => $status,
			'created_at'      => self::rfc3339( (string) $run['created_at'] ),
			'counts'          => $counts,
			'left'            => $left,
			'selector'        => is_array( $run['selector'] ?? null ) ? $run['selector'] : null,
			'cursor'          => is_string( $run['cursor'] ?? null ) ? $run['cursor'] : null,
		);
	}

	/**
	 * Build the start reply and its selection keys.
	 *
	 * @param array<string,mixed> $run Decoded or new run.
	 * @return array<string,mixed> Reply.
	 */
	private function start_reply( array $run ) {
		$summary = $this->run_summary( $run );
		if ( is_wp_error( $summary ) ) {
			$summary = array(
				'run_id'          => $run['run_key'],
				'pass'            => (string) $run['pass'],
				'checks_voided'   => $run['checks_voided'],
				'ending'          => $run['ending'],
				'target_language' => $run['target_language'],
				'status'          => 'open',
				'created_at'      => self::rfc3339( (string) $run['created_at'] ),
				'counts'          => $this->counts_for_census( $run['units'], (string) $run['pass'] ),
				'left'            => 0,
				'selector'        => null,
				'cursor'          => null,
			);
		}
		$selected = null;
		$skipped  = array();
		$skipped_count = null;
		$more     = false;
		$cursor   = null;
		if ( is_int( $run['selected'] ?? null ) ) {
			$selected      = (int) $run['selected'];
			$skipped       = is_array( $run['skipped_options'] ?? null ) ? $run['skipped_options'] : array();
			$skipped_count = is_int( $run['skipped_count'] ?? null ) ? (int) $run['skipped_count'] : count( $skipped );
			$more          = ! empty( $run['more'] );
			$cursor        = is_string( $run['cursor'] ?? null ) ? $run['cursor'] : null;
		} else {
			$selected = 0;
			foreach ( $run['units'] as $unit ) {
				if ( 'pending' === ( $unit['status'] ?? '' ) ) {
					++$selected;
					continue;
				}
				if ( in_array( (string) ( $unit['status'] ?? '' ), array( 'skipped', 'refused', 'failed' ), true ) ) {
					$skipped[] = array(
						'source' => (int) ( $unit['item_id'] ?? 0 ),
						'reason' => (string) ( $unit['reason'] ?? 'unsupported' ),
					);
				}
			}
			$skipped_count = count( $skipped );
		}
		return array(
			'run_key'       => $run['run_key'],
			'status'        => $summary['status'],
			'counts'        => $summary['counts'],
			'left'          => $summary['left'],
			'protocol_hash' => $run['protocol_hash'],
			'pass'          => (string) $run['pass'],
			'ending'        => $run['ending'],
			'selected'      => $selected,
			'skipped'       => array_slice( $skipped, 0, 100 ),
			'skipped_count' => $skipped_count,
			'more'          => $more,
			'cursor'        => $cursor,
			'run'           => $summary,
		);
	}

	/**
	 * Replay one exact start request without delivering a packet.
	 *
	 * @param array<string,mixed> $existing Stored run row.
	 * @return array<string,mixed>|WP_Error Summary or a refusal.
	 */
	private function replay_start( array $existing ) {
		$run = $this->decode_run( $existing );
		if ( is_wp_error( $run ) ) {
			return $run;
		}
		$reply                 = $this->start_reply( $run );
		$reply['next_action'] = 'none';
		$summary               = $reply['run'];
		if ( is_array( $summary ) && 'open' === ( $summary['status'] ?? '' ) ) {
			$reply['next_action'] = 'claim';
		}
		return $reply;
	}

	/**
	 * Read the current unit census for one run.
	 *
	 * @param array<string,mixed> $run Decoded run.
	 * @return list<array<string,mixed>>|WP_Error Rows or a storage error.
	 */
	private function run_unit_rows( array $run ) {
		if ( $run['units_table'] ) {
			return $this->read_run_units( (int) $run['id'] );
		}
		return $this->legacy_unit_rows( $run );
	}

	/**
	 * Project a run started before the units table into unit rows.
	 *
	 * @param array<string,mixed> $run Decoded run.
	 * @return list<array<string,mixed>> Projected rows.
	 */
	private function legacy_unit_rows( array $run ): array {
		$batches = $this->read_run_batches( (int) $run['id'] );
		if ( is_wp_error( $batches ) ) {
			return array();
		}
		$derived = array();
		foreach ( $run['units'] as $unit ) {
			if ( is_array( $unit ) && isset( $unit['unit_id'] ) ) {
				$derived[ (string) $unit['unit_id'] ] = array(
					'unit_id' => (string) $unit['unit_id'],
					'item_id' => (int) ( $unit['item_id'] ?? 0 ),
					'field_key' => 'metadata',
					'status'  => (string) ( $unit['status'] ?? 'pending' ),
					'reason'  => $unit['reason'] ?? null,
				);
			}
		}
		foreach ( $batches as $batch ) {
			foreach ( $batch['units'] as $unit_id => $unit ) {
				if ( ! isset( $derived[ $unit_id ] ) || ! is_array( $unit ) ) {
					continue;
				}
				if ( is_array( $unit['outcome'] ?? null ) ) {
					$status = (string) ( $unit['outcome']['status'] ?? $unit['status'] );
					$derived[ $unit_id ]['status'] = self::legacy_status( $status, (string) ( $unit['outcome']['reason'] ?? '' ) );
					$derived[ $unit_id ]['reason'] = (string) ( $unit['outcome']['reason'] ?? '' );
				} elseif ( 'actionable' !== ( $unit['status'] ?? '' ) ) {
					$derived[ $unit_id ]['status'] = self::legacy_status( (string) $unit['status'], (string) ( $unit['reason'] ?? '' ) );
					$derived[ $unit_id ]['reason'] = (string) ( $unit['reason'] ?? '' );
				}
			}
		}
		return array_values( $derived );
	}

	/**
	 * Map one pre-units-table state onto a shared ending.
	 *
	 * @param string $status Old state.
	 * @param string $reason Old reason.
	 * @return string Shared state.
	 */
	private static function legacy_status( string $status, string $reason ): string {
		unset( $reason );
		return match ( $status ) {
			'saved' => 'saved',
			'saved_in_review' => 'in_review',
			'conflict' => 'skipped',
			'invalidated', 'refused' => 'skipped',
			'failed' => 'failed',
			'cancelled' => 'cancelled',
			default => 'pending',
		};
	}

	/**
	 * Count unit endings for one run.
	 *
	 * @param list<array<string,mixed>> $rows Unit rows.
	 * @return array<string,int> Counts.
	 */
	private function counts_for_rows( array $rows, string $pass = 'translate' ): array {
		$counts = array();
		foreach ( 'check' === $pass ? self::CHECK_ENDINGS : self::TRANSLATE_ENDINGS as $state ) {
			$counts[ $state ] = 0;
		}
		foreach ( self::OPEN_STATES as $state ) {
			$counts[ $state ] = 0;
		}
		foreach ( $rows as $row ) {
			$state = (string) ( $row['status'] ?? 'pending' );
			if ( ! isset( $counts[ $state ] ) ) {
				$state = 'skipped';
			}
			++$counts[ $state ];
		}
		return $counts;
	}

	/**
	 * Count a frozen census's states.
	 *
	 * @param list<array<string,mixed>> $units Census units.
	 * @return array<string,int> Counts.
	 */
	private function counts_for_census( array $units, string $pass = 'translate' ): array {
		return $this->counts_for_rows( $units, $pass );
	}

	/**
	 * Derive a run's shared status from its counts.
	 *
	 * @param string             $stored Stored run status.
	 * @param array<string,int>  $counts Counts.
	 * @return string Run status.
	 */
	private function run_status( string $stored, array $counts ): string {
		if ( 'cancelled' === $stored ) {
			return 'cancelled';
		}
		$open = (int) $counts['pending'] + (int) $counts['leased'] + (int) $counts['problem'];
		if ( $open > 0 ) {
			return 'open';
		}
		$failed = (int) $counts['failed'] + (int) $counts['refused'];
		if ( $failed > 0 ) {
			return 'partial';
		}
		return 'completed';
	}

	/**
	 * Delegate to the journal repository.
	 *
	 * @param string $run_key
	 * @return array<string,mixed>|WP_Error Decoded run or bounded error.
	 */
	private function read_run( string $run_key ) {
		return $this->repository->read_run( $run_key );
	}

	/**
	 * Check run ownership while retaining administrator override.
	 *
	 * @param array<string,mixed> $run   Decoded run.
	 * @param int                 $actor Explicit current user.
	 * @param bool                $owner_enough Whether ownership alone suffices (status, cancel).
	 * @return true|WP_Error Ownership decision.
	 */
	private function authorize_run( array $run, int $actor, bool $owner_enough = false ) {
		$owner_or_admin = (int) $run['owner_user_id'] === $actor;
		if ( ! $owner_or_admin && function_exists( 'user_can' ) ) {
			$owner_or_admin = user_can( $actor, 'manage_options' );
		}
		if ( ! $owner_or_admin ) {
			return new WP_Error( 'translation_run_forbidden', __( 'Only the run owner or an administrator may act on this run.', 'free-library' ), array( 'status' => 403 ) );
		}
		if ( $owner_enough || ( function_exists( 'user_can' ) && user_can( $actor, 'manage_options' ) ) ) {
			return true;
		}
		if ( $this->run_has_editable_item( $run, $actor ) ) {
			return true;
		}
		return new WP_Error( 'translation_run_forbidden', __( 'Current localization write authority is required.', 'free-library' ), array( 'status' => 403 ) );
	}

	/**
	 * Check whether the actor retains ordinary edit authority for any run item.
	 *
	 * @param array<string,mixed> $run   Decoded run.
	 * @param int                 $actor Explicit current user.
	 * @return bool Whether at least one eligible item remains writable.
	 */
	private function run_has_editable_item( array $run, int $actor ): bool {
		$key = (string) $run['run_key'] . ':' . $actor;
		if ( array_key_exists( $key, $this->run_editable_cache ) ) {
			return $this->run_editable_cache[ $key ];
		}
		$editable = false;
		foreach ( $run['units'] as $unit ) {
			$item_id = (int) ( $unit['item_id'] ?? 0 );
			if ( $item_id > 0 && $this->domain->can_edit_item( $item_id, $actor ) ) {
				$editable = true;
				break;
			}
		}
		$this->run_editable_cache[ $key ] = $editable;
		return $editable;
	}

	/**
	 * Delegate to the journal repository.
	 *
	 * @param array<string,mixed> $row
	 * @return array<string,mixed>|WP_Error Decoded run.
	 */
	private function decode_run( array $row ) {
		return $this->repository->decode_run( $row );
	}

	/**
	 * Delegate to the journal repository.
	 *
	 * @param int $batch_id
	 * @param int $run_id
	 * @return array<string,mixed>|WP_Error Decoded batch or bounded error.
	 */
	private function read_batch( int $batch_id, int $run_id ) {
		return $this->repository->read_batch( $batch_id, $run_id );
	}

	/**
	 * Delegate to the journal repository.
	 *
	 * @param int $run_id
	 * @return list<array<string,mixed>>|WP_Error Batches or storage error.
	 */
	private function read_run_batches( int $run_id ) {
		return $this->repository->read_run_batches( $run_id );
	}

	/**
	 * Delegate to the journal repository.
	 *
	 * @param int $run_id
	 * @return list<array<string,mixed>>|WP_Error Rows or storage error.
	 */
	private function read_run_units( int $run_id ) {
		return $this->repository->read_run_units( $run_id );
	}

	/**
	 * Delegate to the journal repository.
	 *
	 * @param int $run_id
	 * @param int $item_id
	 * @return list<array<string,mixed>>|WP_Error Rows or storage error.
	 */
	private function item_unit_rows( int $run_id, int $item_id ) {
		return $this->repository->item_unit_rows( $run_id, $item_id );
	}

	/**
	 * Delegate to the journal repository.
	 *
	 * @param array<string,mixed> $batch
	 * @return list<array<string,mixed>>|WP_Error Rows or storage error.
	 */
	private function batch_unit_rows( array $batch ) {
		return $this->repository->batch_unit_rows( $batch );
	}

	/**
	 * Delegate to the journal repository.
	 *
	 * @param int $run_id
	 * @return int|WP_Error Sequence or storage error.
	 */
	private function next_sequence( int $run_id ) {
		return $this->repository->next_sequence( $run_id );
	}

	/**
	 * Build the probe/check settler over this service's current authority calls.
	 *
	 * @return Free_Library_Translation_Run_Check_Settler Probe/check settler.
	 */
	private function checkSettler(): Free_Library_Translation_Run_Check_Settler {
		return new Free_Library_Translation_Run_Check_Settler(
			$this->domain,
			$this->repository,
			fn( int $item_id, string $target, int $actor ) => $this->snapshot( $item_id, $target, $actor ),
			function ( int $item_id, string $target, int $actor ): void {
				unset( $target );
				unset( $this->snapshot_cache[ $item_id . ':' . $actor ] );
			},
			fn( string $run_key ) => $this->read_run( $run_key ),
			fn( int $run_id ) => $this->read_run_units( $run_id ),
			fn( WP_Error $error ): bool => $this->infrastructure_error( $error ),
			fn( string $reason ): string => $this->refusal_reason( $reason ),
			function ( array $rows, array $map ) {
				return $this->mark_written( $rows, $map );
			},
			fn( array $handed ): string => $this->handed_workers( $handed ),
			fn( array $snapshot, string $field ): array => $this->about( $snapshot, $field ),
			fn( array $row, string $reason, int $actor ) => $this->problem( $row, $reason, $actor )
		);
	}

	/**
	 * Build the selection planner over this service's current authority calls.
	 *
	 * @return Free_Library_Translation_Run_Planner Selection planner.
	 */
	private function planner(): Free_Library_Translation_Run_Planner {
		return new Free_Library_Translation_Run_Planner(
			$this->domain,
			fn( int $item_id, string $target, int $actor ) => $this->snapshot( $item_id, $target, $actor ),
			fn( array $run, int $actor ) => $this->authorize_run( $run, $actor ),
			fn( string $run_key ) => $this->read_run( $run_key ),
			fn( int $run_id ) => $this->read_run_units( $run_id ),
			fn( WP_Error $error ): bool => $this->infrastructure_error( $error ),
			fn( string $reason ): string => $this->refusal_reason( $reason )
		);
	}

	/**
	 * Re-read one unit's current item snapshot.
	 *
	 * @param int    $item_id Item identifier.
	 * @param string $target  Target language.
	 * @param int    $actor   Explicit current user.
	 * @return array<string,mixed>|WP_Error Snapshot or refusal.
	 */
	private function snapshot( int $item_id, string $target, int $actor ) {
		$key = $item_id . ':' . $actor;
		if ( ! array_key_exists( $key, $this->snapshot_cache ) ) {
			$this->snapshot_cache[ $key ] = $this->domain->snapshot( $item_id, $target, $actor );
		}
		return $this->snapshot_cache[ $key ];
	}

	/**
	 * Check that a leased unit's English still matches its bound fingerprint.
	 *
	 * @param array<string,mixed> $row Unit row.
	 * @param array<string,mixed> $run Decoded run.
	 * @return true|WP_Error Whether the unit survives, or a drift error.
	 */
	private function survives_lease( array $row, array $run ) {
		$snapshot = $this->snapshot( (int) $row['item_id'], (string) $run['target_language'], (int) $run['owner_user_id'] );
		if ( is_wp_error( $snapshot ) ) {
			return $snapshot;
		}
		$english = (string) ( $snapshot[ (string) $row['field_key'] ] ?? '' );
		$current = $this->field_fingerprint( (string) $row['field_key'], $english );
		if ( ! is_string( $row['source_fingerprint'] ) || ! hash_equals( (string) $row['source_fingerprint'], $current ) ) {
			return new WP_Error( 'translation_unit_source_changed', __( 'The source item changed.', 'free-library' ), array( 'status' => 409, 'reason' => 'source_changed' ) );
		}
		if ( 'check' === (string) ( $run['pass'] ?? 'translate' ) ) {
			$check        = is_array( $snapshot['check'] ?? null ) ? $snapshot['check'] : array();
			$current_text = (string) ( $check['current'][ (string) $row['field_key'] ] ?? '' );
			if ( ! is_string( $row['current_fingerprint'] ) || ! hash_equals( (string) $row['current_fingerprint'], self::text_fingerprint( $current_text ) ) ) {
				return new WP_Error( 'translation_unit_current_changed', __( 'The text under check changed.', 'free-library' ), array( 'status' => 409, 'reason' => 'current_changed' ) );
			}
		}
		return true;
	}

	/**
	 * Delegate to the journal repository.
	 *
	 * @param array<string,mixed> $row
	 * @param string $status
	 * @param string $reason
	 * @param int $actor
	 * @param int|null $problems
	 * @return int|WP_Error Affected rows or storage error.
	 */
	private function end_unit( array $row, string $status, string $reason, int $actor, ?int $problems = null ) {
		unset( $actor );
		return $this->repository->end_unit( $row, $status, $reason, $problems );
	}

	/**
	 * Delegate to the journal repository.
	 *
	 * @param list<array<string,mixed>> $rows
	 * @param string $status
	 * @param string $reason
	 * @param int $actor
	 * @return true|WP_Error Whether every unit ended.
	 */
	private function end_units( array $rows, string $status, string $reason, int $actor ) {
		unset( $actor );
		return $this->repository->end_units( $rows, $status, $reason );
	}

	/**
	 * Delegate to the journal repository.
	 *
	 * @param list<array<string,mixed>> $rows
	 * @param string $reason
	 * @param int $actor
	 * @return true|WP_Error Whether every handed unit was reopened.
	 */
	private function reopen_units( array $rows, string $reason, int $actor ) {
		unset( $actor );
		return $this->repository->reopen_units( $rows, $reason );
	}

	/**
	 * Delegate to the journal repository.
	 *
	 * @param array<string,mixed> $row
	 * @param array<string,mixed> $data
	 * @return int|WP_Error Affected rows or storage error.
	 */
	private function update_unit( array $row, array $data ) {
		return $this->repository->update_unit( $row, $data );
	}

	/**
	 * Delegate to the journal repository.
	 *
	 * @param int $batch_id
	 * @return void
	 */
	private function return_lease( int $batch_id ): void {
		$this->repository->return_lease( $batch_id );
	}

	/**
	 * Delegate to the journal repository.
	 *
	 * @param array<string,mixed> $run
	 * @return true|WP_Error Recovery result.
	 */
	private function recover_stale_submitting( array $run ) {
		return $this->repository->recover_stale_submitting( $run );
	}

	/**
	 * Store one submission reply on its batch for exact replay.
	 *
	 * @param int                 $batch_id Batch identifier.
	 * @param array<string,mixed> $reply    Reply.
	 * @return true|WP_Error Whether the reply was stored.
	 */
	private function store_reply( int $batch_id, array $reply ) {
		$tables = Free_Library_Translation_Runs_Schema::tables( $this->database );
		$stored = $this->conditional_update(
			'UPDATE %i SET status = %s, reply_json = %s, lease_expires_at = NULL, updated_at = %s WHERE id = %d AND status = %s',
			array( $tables['translation_batches'], 'submitted', self::json( $reply ), gmdate( 'Y-m-d H:i:s' ), $batch_id, 'submitting' )
		);
		if ( is_wp_error( $stored ) ) {
			return $stored;
		}
		if ( 1 !== $stored ) {
			return $this->error( 'translation_lease_lost', 409 );
		}
		return true;
	}

	/**
	 * Compare the stored run protocol hash with the current manifest.
	 *
	 * @param array<string,mixed> $run Decoded run.
	 * @return array<string,mixed>|WP_Error Current manifest or a protocol refusal.
	 */
	private function protocol_guard( array $run ) {
		$frozen = $run['lean'] ?? null;
		if ( ! is_array( $frozen ) || 'lean' !== ( $frozen['profile'] ?? null ) ) {
			return new WP_Error( 'translation_protocol_changed', __( 'The translation protocol changed. Start a new run.', 'free-library' ), array( 'status' => 409 ) );
		}
		try {
			$manifest = Free_Library_Translation_Runs_Schema::manifest_for_run( $frozen );
		} catch ( InvalidArgumentException $error ) {
			return new WP_Error( 'translation_protocol_changed', __( 'The translation protocol changed. Start a new run.', 'free-library' ), array( 'status' => 409 ) );
		}
		if ( ! hash_equals( (string) $run['protocol_hash'], (string) $manifest['protocol_hash'] ) ) {
			return new WP_Error( 'translation_protocol_changed', __( 'The translation protocol changed. Start a new run.', 'free-library' ), array( 'status' => 409 ) );
		}
		return $manifest;
	}

	/**
	 * Validate one known manifest hash argument.
	 *
	 * @param array<string,mixed> $args Operation arguments.
	 * @return string|null|WP_Error Hash, absent null, or a bounded error.
	 */
	private function known_manifest_hash( array $args ) {
		$known = $args['known_manifest_hash'] ?? null;
		if ( null === $known ) {
			return null;
		}
		if ( ! is_string( $known ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $known ) ) {
			return $this->error( 'translation_request_invalid', 400 );
		}
		return $known;
	}

	/**
	 * Validate an optional worker label.
	 *
	 * @param array<string,mixed> $args Operation arguments.
	 * @return string A valid label, or an empty string.
	 */
	private function worker( array $args ): string {
		$worker = $args['worker'] ?? null;
		if ( null === $worker ) {
			return '';
		}
		if ( is_string( $worker ) && 1 === preg_match( self::WORKER_PATTERN, $worker ) ) {
			return $worker;
		}
		throw new InvalidArgumentException( 'Invalid worker label.' );
	}

	/**
	 * Join worker labels in first hand-in order, cut to 80 characters at a label.
	 *
	 * @param list<string> $labels Labels in order.
	 * @return string Joined label.
	 */
	private static function worker_label( array $labels ): string {
		$unique = array();
		foreach ( $labels as $label ) {
			$label = trim( $label );
			if ( '' !== $label && ! in_array( $label, $unique, true ) ) {
				$unique[] = $label;
			}
		}
		$joined = '';
		foreach ( $unique as $label ) {
			$candidate = '' === $joined ? $label : $joined . ' + ' . $label;
			if ( strlen( $candidate ) > 80 ) {
				break;
			}
			$joined = $candidate;
		}
		return $joined;
	}

	/**
	 * Map one domain refusal onto a unit reason.
	 *
	 * @param string $reason Domain reason.
	 * @return string Unit reason.
	 */
	private function refusal_reason( string $reason ): string {
		return match ( $reason ) {
			'lms_owned', 'ambiguous' => $reason,
			'source_undefined' => 'source_undefined',
			'target_matches_source' => 'target_matches_source',
			'source_changed', 'revision_changed' => 'source_changed',
			'current_changed' => 'current_changed',
			'too_large' => 'too_large',
			default => 'unsupported',
		};
	}

	/**
	 * Build one metadata unit identifier.
	 *
	 * @param int    $item_id Item identifier.
	 * @param string $field   title or description.
	 * @return string Unit identifier.
	 */
	public static function unit_id( int $item_id, string $field ): string {
		return 'library-item:' . $item_id . ':' . $field;
	}

	/**
	 * Fingerprint one field's English exactly as the localization record does.
	 *
	 * @param string $field title or description.
	 * @param string $text  English text.
	 * @return string SHA-256 hex digest.
	 */
	private function field_fingerprint( string $field, string $text ): string {
		return hash(
			'sha256',
			IARF_Translation_Contract_V1::canonical_json(
				array(
					'format' => 'title' === $field ? 'plain' : 'html',
					'text'   => $text,
				)
			)
		);
	}

	/**
	 * Compare the ordered tag and complete attribute skeleton of two fragments.
	 *
	 * @param string $source Source HTML.
	 * @param string $target Candidate translated HTML.
	 * @return bool Whether the skeletons match.
	 */
	public static function description_skeleton_matches( string $source, string $target ): bool {
		$source_skeleton = self::html_skeleton( $source );
		$target_skeleton = self::html_skeleton( $target );
		return null !== $source_skeleton && null !== $target_skeleton && $source_skeleton === $target_skeleton;
	}

	/**
	 * Extract the ordered tag and complete attribute skeleton of one fragment.
	 *
	 * @param string $html HTML fragment.
	 * @return list<array{tag:string,closer:bool,attributes:array<string,mixed>}>|null Skeleton or null.
	 */
	private static function html_skeleton( string $html ) {
		if ( ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
			return null;
		}
		$processor = new WP_HTML_Tag_Processor( $html );
		$sequence  = array();
		while ( $processor->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
			$closer     = (bool) $processor->is_tag_closer();
			$attributes = array();
			if ( ! $closer ) {
				$names = $processor->get_attribute_names_with_prefix( '' );
				if ( ! is_array( $names ) ) {
					return null;
				}
				foreach ( $names as $name ) {
					$key                = strtolower( (string) $name );
					$attributes[ $key ] = $processor->get_attribute( (string) $name );
				}
				ksort( $attributes, SORT_STRING );
			}
			$sequence[] = array(
				'tag'        => strtolower( (string) $processor->get_tag() ),
				'closer'     => $closer,
				'attributes' => $attributes,
			);
		}
		return $sequence;
	}

	/**
	 * Whether an error represents unavailable infrastructure rather than a unit mismatch.
	 *
	 * @param WP_Error $error Operation error.
	 * @return bool Whether the error must abort instead of failing a unit.
	 */
	private function infrastructure_error( WP_Error $error ): bool {
		$data   = $error->get_error_data();
		$status = is_array( $data ) ? (int) ( $data['status'] ?? 500 ) : 500;
		return $status >= 500;
	}

	/**
	 * Present one claim reply as the next packet of a summary reply.
	 *
	 * @param array<string,mixed> $claim Claim reply.
	 * @return array<string,mixed> Lease and packet keys.
	 */
	private static function next_packet( array $claim ): array {
		unset( $claim['run_key'], $claim['status'] );
		return $claim;
	}

	/**
	 * Build a no-batch refusal carrying the run counts.
	 *
	 * @param array<string,mixed> $run Decoded run.
	 * @return WP_Error Refusal.
	 */
	private function no_batch_available( array $run ) {
		$summary = $this->run_summary( $run );
		$data    = array(
			'status' => 409,
			'counts' => is_wp_error( $summary ) ? array() : $summary['counts'],
			'left'   => is_wp_error( $summary ) ? 0 : $summary['left'],
		);
		// A caller may wait for the next lease to expire instead of polling.
		$batches = $this->read_run_batches( (int) $run['id'] );
		if ( ! is_wp_error( $batches ) ) {
			$retry_at = null;
			foreach ( $batches as $batch ) {
				$expires = $batch['lease_expires_at'] ?? null;
				if ( 'leased' !== (string) $batch['status'] || ! is_string( $expires ) || '' === $expires ) {
					continue;
				}
				if ( null === $retry_at || $expires < $retry_at ) {
					$retry_at = $expires;
				}
			}
			if ( null !== $retry_at ) {
				$data['retry_at'] = $retry_at;
			}
		}
		return new WP_Error( 'translation_no_batch_available', __( 'No translation batch is available.', 'free-library' ), $data );
	}

	/**
	 * Build one bounded invalid-result error.
	 *
	 * @param list<string> $reasons Validation reasons.
	 * @return WP_Error Invalid-result error.
	 */
	private function invalid_result( array $reasons ) {
		return new WP_Error(
			'translation_result_invalid',
			__( 'The translation result does not match the protocol.', 'free-library' ),
			array(
				'status'  => 400,
				'reasons' => array_slice( array_values( array_unique( $reasons ) ), 0, 20 ),
			)
		);
	}

	/**
	 * Format one stored UTC timestamp as RFC 3339 with an offset.
	 *
	 * @param string $stored Stored timestamp.
	 * @return string RFC 3339 timestamp.
	 */
	private static function rfc3339( string $stored ): string {
		$time = strtotime( $stored . ' UTC' );
		return gmdate( 'Y-m-d\TH:i:sP', false === $time ? time() : $time );
	}

	/**
	 * Delegate to the journal repository.
	 *
	 * @param string $format Statement format.
	 * @param mixed ...$args Statement arguments.
	 * @return string Prepared statement.
	 */
	private function prepare( string $format, ...$args ): string {
		return $this->repository->prepare( $format, ...$args );
	}

	/**
	 * Delegate to the journal repository.
	 *
	 * @param string $format
	 * @param array<int,mixed> $args
	 * @return int|WP_Error Affected rows or storage error.
	 */
	private function conditional_update( string $format, array $args ) {
		return $this->repository->conditional_update( $format, $args );
	}

	/**
	 * Delegate to the journal repository.
	 *
	 * @param string $sql
	 * @return array<string,mixed>|WP_Error|null Row, absence or storage error.
	 */
	private function row( string $sql ) {
		return $this->repository->row( $sql );
	}

	/**
	 * Delegate to the journal repository.
	 *
	 * @param string $sql
	 * @return list<array<string,mixed>>|WP_Error Rows or storage error.
	 */
	private function rows( string $sql ) {
		return $this->repository->rows( $sql );
	}

	/**
	 * Delegate to the journal repository.
	 *
	 * @param string $table
	 * @param array<string,mixed> $data
	 * @return true|WP_Error Insert result.
	 */
	private function insert( string $table, array $data ) {
		return $this->repository->insert( $table, $data );
	}

	/**
	 * Begin an owned write transaction for one run's journal rows.
	 *
	 * Refuses when the connection is not provably idle, so a caller's
	 * transaction is never committed or rolled back by this service.
	 *
	 * @return bool Whether the transaction started.
	 */
	private function begin_run_write(): bool {
		try {
			$state = Free_Library_Transaction_State::is_active( $this->database );
		} catch ( Throwable $error ) {
			$state = null;
		}
		if ( false !== $state ) {
			return false;
		}
		$this->database->last_error = '';
		try {
			$started = $this->database->query( 'START TRANSACTION' );
		} catch ( Throwable $error ) {
			$started = false;
		}
		return false !== $started && '' === (string) $this->database->last_error;
	}

	/**
	 * Commit the owned run-write transaction, rolling back on failure.
	 *
	 * @return bool Whether the commit was acknowledged.
	 */
	private function commit_run_write(): bool {
		$this->database->last_error = '';
		try {
			$committed = $this->database->query( 'COMMIT AND NO CHAIN NO RELEASE' );
		} catch ( Throwable $error ) {
			$committed = false;
		}
		if ( false === $committed || '' !== (string) $this->database->last_error ) {
			$this->rollback_run_write();
			return false;
		}
		return true;
	}

	/**
	 * Roll back the owned run-write transaction.
	 *
	 * @return void
	 */
	private function rollback_run_write(): void {
		try {
			$this->database->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
		} catch ( Throwable $error ) {
			unset( $error );
		}
	}

	/**
	 * Delegate to the journal repository.
	 *
	 * @param string $table
	 * @param array<string,mixed> $data
	 * @param array<string,mixed> $where
	 * @return int|WP_Error Affected rows or storage error.
	 */
	private function update( string $table, array $data, array $where ) {
		return $this->repository->update( $table, $data, $where );
	}

	/**
	 * Derive the storage hash of one lease token.
	 *
	 * @param string $token Raw lease token.
	 * @return string HMAC digest.
	 */
	private function lease_hash( string $token ): string {
		$salt = wp_salt( 'auth' );
		if ( strlen( $salt ) < 32 ) {
			throw new RuntimeException( 'Lease key unavailable.' );
		}
		$key = hash_hmac( 'sha256', 'free-library-translation-runs/v1', $salt );
		return hash_hmac( 'sha256', $token, $key );
	}

	/**
	 * Verify an active lease token and expiry.
	 *
	 * @param array<string,mixed> $batch Decoded batch.
	 * @param string              $token Raw lease token.
	 * @return true|WP_Error Lease decision.
	 */
	private function assert_lease( array $batch, string $token ) {
		if ( 'leased' !== $batch['status'] || null === $batch['lease_token_hash'] || $batch['expires_at'] <= time() ) {
			return $this->error( 'translation_lease_lost', 409 );
		}
		if ( ! hash_equals( $batch['lease_token_hash'], $this->lease_hash( $token ) ) ) {
			return $this->error( 'translation_lease_lost', 409 );
		}
		return true;
	}

	/**
	 * Encode journal JSON deterministically.
	 *
	 * @param mixed $value JSON-compatible value.
	 * @return string Encoded JSON.
	 */
	private static function json( $value ): string {
		return (string) json_encode( $value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR );
	}

	/**
	 * Build one random public run key.
	 *
	 * @return string UUID v4-shaped key.
	 */
	private static function uuid(): string {
		$bytes    = random_bytes( 16 );
		$bytes[6] = chr( ( ord( $bytes[6] ) & 15 ) | 64 );
		$bytes[8] = chr( ( ord( $bytes[8] ) & 63 ) | 128 );
		$hex      = bin2hex( $bytes );
		return substr( $hex, 0, 8 ) . '-' . substr( $hex, 8, 4 ) . '-' . substr( $hex, 12, 4 ) . '-' . substr( $hex, 16, 4 ) . '-' . substr( $hex, 20 );
	}

	/**
	 * Build one safe operation error.
	 *
	 * @param string $code   Stable error code.
	 * @param int    $status HTTP-style status.
	 * @return WP_Error Operation error.
	 */
	private function error( string $code, int $status ) {
		return new WP_Error( $code, __( 'The translation run operation could not be completed.', 'free-library' ), array( 'status' => $status ) );
	}
}
