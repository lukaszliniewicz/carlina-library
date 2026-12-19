<?php

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/');
define('ARRAY_A', 'ARRAY_A');

$GLOBALS['fl_lms_state'] = 'allow';
$GLOBALS['fl_lms_actions'] = array();
$GLOBALS['fl_lms_editor'] = false;
$GLOBALS['fl_lms_cache_bumps'] = 0;

final class WP_Error {
    private $code;
    private $data;

    public function __construct($code, $message = '', $data = array()) {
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

final class Free_Library_Database {
    public static function instance() {
        return new self();
    }

    public function get_table_name($name) {
        return 'wp_free_library_' . $name;
    }
}

final class FL_Localization_WPDB {
    public $updates = array();
    public $last_error = '';
    public $queries = array();
    public $inserts = array();
    public $insert_id = 0;

	/**
	 * One acknowledged update available to the next modeled row read.
	 *
	 * @var array|null
	 */
	public ?array $pending_localization_readback = null;

	/**
	 * Latest published review version returned to the person rule.
	 *
	 * @var array|null
	 */
	public ?array $review_version = null;

	/**
	 * Record the prepare call and return its template.
	 *
	 * @param string $query SQL template.
	 * @param mixed  ...$args Arguments.
	 * @return string Prepared template.
	 */
	public function prepare( $query, ...$args ) {
		unset( $args );
		return (string) $query;
	}

	/**
	 * Row answered for the item lock.
	 *
	 * @var array|null
	 */
	public ?array $locked_item = null;

	/**
	 * Row answered for the localization lock.
	 *
	 * @var array|null
	 */
	public ?array $locked_localization = null;

	/**
	 * Return the test review version for the person rule.
	 *
	 * @param string $query SQL.
	 * @param mixed  $output Output mode.
	 * @return array|null
	 */
	public function get_row( $query, $output = null ) {
		unset( $output );
		$query = (string) $query;
		if ( str_contains( $query, 'wp_free_library_items WHERE id =' ) && str_contains( $query, 'FOR UPDATE' ) ) {
			return $this->locked_item;
		}
		if ( str_contains( $query, 'wp_free_library_item_localizations WHERE item_id' ) && str_contains( $query, 'FOR UPDATE' ) ) {
			return $this->locked_localization;
		}
		return $this->review_version;
	}

	/**
	 * Record one transaction control statement.
	 *
	 * @param string $query SQL.
	 * @return int
	 */
	public function query( $query ) {
		$this->queries[] = $query;
		return 1;
	}

	/**
	 * Record one version insert.
	 *
	 * @param string $table Target table.
	 * @param array  $data  Inserted values.
	 * @return int
	 */
	public function insert( $table, $data ) {
		$this->inserts[] = array( $table, $data );
		$this->insert_id = 51;
		return 1;
	}

	/**
	 * Record the exact write and expose its values to the following readback.
	 *
	 * @param string $table Target table.
	 * @param array  $data  Updated values.
	 * @param array  $where Revision predicate.
	 * @return int Acknowledged native update count.
	 */
	public function update( $table, $data, $where ) {
		$this->updates[]                     = array( $table, $data, $where );
		$this->pending_localization_readback = $data;
		return 1;
	}
}

function __($value, $domain = null) {
    return $value;
}

function is_wp_error($value) {
    return $value instanceof WP_Error;
}

function free_library_localization_migration_ready() {
    return true;
}

function free_library_normalize_language_code($value, $fallback = 'und') {
    $value = strtolower(trim((string) $value));
    return preg_match('/^[a-z]{2,3}(?:-[a-z0-9]{2,8})*$/', $value) ? $value : $fallback;
}

function free_library_is_editor_or_admin() {
    return !empty($GLOBALS['fl_lms_editor']);
}

function get_current_user_id() {
    return 77;
}

function current_time($type) {
    return '2026-08-22 12:00:00';
}

function free_library_bump_public_cache_version() {
    $GLOBALS['fl_lms_cache_bumps']++;
}

function sanitize_key($value) {
    return preg_replace('/[^a-z0-9_-]/', '', strtolower((string) $value));
}

function wp_json_encode($value, $flags = 0) {
    return json_encode($value, $flags);
}

function fl_lms_assert($condition, $label) {
    if (!$condition) {
        fwrite(STDERR, 'FAIL: ' . $label . "\n");
        exit(1);
    }
}

function fl_lms_error_is($value, $code, $status) {
    return $value instanceof WP_Error
        && $code === $value->get_error_code()
        && $status === (int) ($value->get_error_data()['status'] ?? 0);
}

require_once __DIR__ . '/fixtures/localization-command/class-free-library-transaction-state.php';
require_once __DIR__ . '/fixtures/localization-command/class-free-library-public-cache-completion.php';
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-lms-projection-classifier.php';
require_once dirname(__DIR__) . '/free-library/includes/services/class-free-library-localization-service.php';

final class FL_Test_Localization_Service extends Free_Library_Localization_Service {
    public $item;
    public $localization;

    public function schema_ready() {
        return true;
    }

    public function get_item_row($item_id) {
        return $this->item;
    }

	/**
	 * Read the test row with one acknowledged update, preserving the case base.
	 *
	 * @param mixed $item_id       Item identifier.
	 * @param mixed $language_code Requested language.
	 * @return array Modeled localization row.
	 */
	public function get_localization( $item_id, $language_code ) {
		global $wpdb;
		$row = $this->localization;
		if ( null !== $wpdb->pending_localization_readback ) {
			$row                                 = array_merge( $row, $wpdb->pending_localization_readback );
			$wpdb->pending_localization_readback = null;
		}
		return $row;
	}
}

$service = new FL_Test_Localization_Service();
$service->item = array(
    'id' => 51,
    'language_code' => 'en',
    'title' => 'Source title',
    'description' => 'Source description',
    'content_revision' => 5,
    'lms_mode' => 0,
    'extra_data' => array(),
);
$service->localization = array(
    'id' => 8,
    'item_id' => 51,
    'language_code' => 'pl',
    'title' => 'Tytul',
    'description' => 'Opis',
    'workflow_status' => 'in_review',
    'content_revision' => 3,
    'published_revision' => 0,
    'source_hash' => $service->get_source_hash($service->item),
    'is_stale' => 0,
    'managed_by' => 'library',
);
$GLOBALS['wpdb'] = new FL_Localization_WPDB();
$GLOBALS['wpdb']->locked_item         = $service->item;
$GLOBALS['wpdb']->locked_localization = $service->localization;

// A missing adapter is a non-privileged result and must preserve the old
// outward denial without invoking the legacy global helper.
$GLOBALS['fl_lms_editor'] = false;
$missing_adapter = $service->transition(51, 'pl', 'approved', 3);
fl_lms_assert(fl_lms_error_is($missing_adapter, 'rest_forbidden', 403), 'missing adapter denies localization publication');
fl_lms_assert(array() === $GLOBALS['fl_lms_actions'], 'missing adapter has no authority call');

if ( ! class_exists( 'Free_Library_LMS_Authoring_Adapter', false ) ) {
	// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- This named fixture dependency intentionally shares the isolated WordPress fixture file.
	/**
	 * Declare authority only after the missing-adapter refusal has been exercised.
	 */
	final class Free_Library_LMS_Authoring_Adapter {
		/**
		 * Return the selected operation decision for one explicit principal.
		 *
		 * @param string   $action Requested operation.
		 * @param int|null $user_id Explicit principal identifier.
		 * @return array Operation decision or deliberately malformed envelope.
		 * @throws RuntimeException When the throwing-provider case is selected.
		 */
		public static function authorize_library_operation( $action, $user_id = null ) {
			$GLOBALS['fl_lms_actions'][] = array( $action, $user_id );
			if ( 'throw' === $GLOBALS['fl_lms_state'] ) {
				throw new RuntimeException( 'test adapter failure' );
			}
			if ( 'malformed' === $GLOBALS['fl_lms_state'] ) {
				return array( 'decision' => 'allow' );
			}
			if ( 'unavailable' === $GLOBALS['fl_lms_state'] ) {
				return array(
					'decision'         => 'unavailable',
					'reason'           => 'authorization_failed',
					'action'           => $action,
					'contract_version' => 1,
					'source'           => 'none',
				);
			}
			$allow  = in_array( $GLOBALS['fl_lms_state'], array( 'allow', 'legacy-allow' ), true );
			$source = 'legacy-allow' === $GLOBALS['fl_lms_state'] ? 'legacy' : 'gateway';
			return array(
				'decision'         => $allow ? 'allow' : 'deny',
				'reason'           => $allow ? 'legacy_global_lms_authoring' : 'policy_denied',
				'action'           => $action,
				'contract_version' => 1,
				'source'           => $allow ? $source : 'none',
			);
		}
	}
	// phpcs:enable Generic.Files.OneObjectStructurePerFile.MultipleFound
}

// Approval/publication must finish all row, revision, source, and transition
// validation before it asks for mutable LMS authority.
$GLOBALS['fl_lms_state'] = 'deny';
$GLOBALS['fl_lms_actions'] = array();
$invalid_revision = $service->transition(51, 'pl', 'approved', 2);
fl_lms_assert(fl_lms_error_is($invalid_revision, 'localization_revision_conflict', 409), 'revision validation precedes adapter authority');
fl_lms_assert(array() === $GLOBALS['fl_lms_actions'], 'revision failure does not call adapter');

$service->localization['source_hash'] = 'stale-source';
$stale_source = $service->transition(51, 'pl', 'approved', 3);
fl_lms_assert(fl_lms_error_is($stale_source, 'localization_source_changed', 409), 'source validation precedes adapter authority');
fl_lms_assert(array() === $GLOBALS['fl_lms_actions'], 'source failure does not call adapter');
$service->localization['source_hash'] = $service->get_source_hash($service->item);

$source_item_before_missing = $service->item;
$service->item              = null;
$missing_source_item        = $service->transition( 51, 'pl', 'approved', 3 );
fl_lms_assert( fl_lms_error_is( $missing_source_item, 'rest_item_not_found', 404 ), 'missing source item retains the early finite refusal' );
fl_lms_assert( array() === $GLOBALS['fl_lms_actions'] && array() === $GLOBALS['wpdb']->updates, 'missing source item precedes authority and mutation' );
$service->item = $source_item_before_missing;

$illegal_transition = $service->transition(51, 'pl', 'published', 3);
fl_lms_assert(fl_lms_error_is($illegal_transition, 'invalid_localization_transition', 409), 'legal transition validation precedes adapter authority');
fl_lms_assert(array() === $GLOBALS['fl_lms_actions'], 'illegal transition does not call adapter');

foreach ( array( 'deny', 'unavailable', 'malformed', 'throw', 'legacy-allow' ) as $state ) {
    $GLOBALS['fl_lms_state'] = $state;
    $GLOBALS['fl_lms_actions'] = array();
    $GLOBALS['wpdb']->updates = array();
    $denied = $service->transition(51, 'pl', 'approved', 3);
    fl_lms_assert(fl_lms_error_is($denied, 'rest_forbidden', 403), $state . ' adapter result preserves transition denial');
    fl_lms_assert(array(array('lms_localization_publish', 77)) === $GLOBALS['fl_lms_actions'], $state . ' adapter receives exact action and principal');
    fl_lms_assert(array() === $GLOBALS['wpdb']->updates, $state . ' adapter result has no mutation');
}

$GLOBALS['fl_lms_state'] = 'allow';
$GLOBALS['fl_lms_actions'] = array();
$GLOBALS['fl_lms_cache_bumps'] = 0;
$GLOBALS['wpdb']->updates = array();
$approved = $service->transition(51, 'pl', 'approved', 3);
fl_lms_assert(!is_wp_error($approved), 'exact adapter allow preserves approval mutation');
fl_lms_assert( 51 === $approved['item_id'] && 'pl' === $approved['language_code'] && 4 === $approved['content_revision'], 'approval returns the observed target and new revision' );
fl_lms_assert(array(array('lms_localization_publish', 77)) === $GLOBALS['fl_lms_actions'], 'allow receives explicit approval principal');
fl_lms_assert(1 === count($GLOBALS['wpdb']->updates) && 1 === $GLOBALS['fl_lms_cache_bumps'], 'approval mutation and cache behavior remain unchanged');

$service->localization['workflow_status'] = 'approved';
$GLOBALS['fl_lms_actions']                = array();
$GLOBALS['fl_lms_cache_bumps']            = 0;
$GLOBALS['wpdb']->updates                 = array();
$published                                = $service->transition( 51, 'pl', 'published', 3 );
fl_lms_assert( ! is_wp_error( $published ), 'exact adapter allow preserves publication mutation' );
fl_lms_assert( 4 === $published['content_revision'] && 4 === $published['published_revision'], 'publication returns its newly observed public snapshot revision' );
fl_lms_assert( array( array( 'lms_localization_publish', 77 ) ) === $GLOBALS['fl_lms_actions'], 'publication receives the explicit principal' );
fl_lms_assert( 1 === count( $GLOBALS['wpdb']->updates ) && 1 === $GLOBALS['fl_lms_cache_bumps'], 'publication performs one mutation and cache completion' );
$publication_write     = $GLOBALS['wpdb']->updates[0];
$publication_predicate = array(
	'id'               => 8,
	'content_revision' => 3,
);
fl_lms_assert( 'wp_free_library_item_localizations' === $publication_write[0] && $publication_predicate === $publication_write[2], 'publication retains its exact row and revision predicate' );
$publication_values = $publication_write[1];
fl_lms_assert(
	'published' === $publication_values['workflow_status']
	&& 4 === $publication_values['content_revision']
	&& 77 === $publication_values['reviewer_id']
	&& $service->localization['title'] === $publication_values['published_title']
	&& $service->localization['description'] === $publication_values['published_description']
	&& $service->localization['source_hash'] === $publication_values['published_source_hash']
	&& 4 === $publication_values['published_revision']
	&& '2026-08-22 12:00:00' === $publication_values['published_at'],
	'publication preserves the immutable source/title/description snapshot'
);
fl_lms_assert( 'model' === $publication_values['published_mode'] && 51 === $publication_values['published_version_id'], 'publication records the live version and its mode.' );
fl_lms_assert( 1 === count( $GLOBALS['wpdb']->inserts ) && 'wp_free_library_item_localization_versions' === $GLOBALS['wpdb']->inserts[0][0], 'publication appends one version beside the row update.' );
$publication_version = $GLOBALS['wpdb']->inserts[0][1];
fl_lms_assert( 'model' === $publication_version['mode'] && 77 === $publication_version['published_by'] && null === $publication_version['written_by'] && null === $publication_version['accepted_by'], 'a model publication records no person and the publishing account.' );
fl_lms_assert( array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $GLOBALS['wpdb']->queries, 'publication writes its version and row in one transaction.' );
$service->localization['workflow_status'] = 'in_review';

// Editors remain independent of optional LMS readiness and do not call the
// adapter even when it would throw.
$GLOBALS['fl_lms_editor'] = true;
$GLOBALS['fl_lms_state'] = 'throw';
$GLOBALS['fl_lms_actions'] = array();
$GLOBALS['wpdb']->updates = array();
$editor_approval = $service->transition(51, 'pl', 'approved', 3);
fl_lms_assert(!is_wp_error($editor_approval), 'editor approval remains authorized without LMS adapter');
fl_lms_assert(array() === $GLOBALS['fl_lms_actions'], 'editor approval skips optional LMS authority');
fl_lms_assert(1 === count($GLOBALS['wpdb']->updates), 'editor approval mutation remains unchanged');

// Unpublish deliberately retains its existing manager/editor-first order.
$GLOBALS['fl_lms_editor'] = false;
$GLOBALS['fl_lms_state'] = 'deny';
$GLOBALS['fl_lms_actions'] = array();
$service->localization['published_revision'] = 0;
$not_manager = $service->unpublish(51, 'pl', 3);
fl_lms_assert(fl_lms_error_is($not_manager, 'rest_forbidden', 403), 'unpublish manager denial precedes published-state validation');
fl_lms_assert(array(array('lms_localization_publish', 77)) === $GLOBALS['fl_lms_actions'], 'unpublish uses the explicit adapter principal first');

$GLOBALS['fl_lms_state'] = 'allow';
$GLOBALS['fl_lms_actions'] = array();
$not_published = $service->unpublish(51, 'pl', 3);
fl_lms_assert(fl_lms_error_is($not_published, 'localization_not_published', 409), 'authorized unpublish retains published-state error shape');
fl_lms_assert(array(array('lms_localization_publish', 77)) === $GLOBALS['fl_lms_actions'], 'authorized unpublish calls adapter once');

$GLOBALS['fl_lms_editor'] = true;
$GLOBALS['fl_lms_state'] = 'throw';
$GLOBALS['fl_lms_actions'] = array();
$editor_not_published = $service->unpublish(51, 'pl', 3);
fl_lms_assert(fl_lms_error_is($editor_not_published, 'localization_not_published', 409), 'editor unpublish retains published-state order');
fl_lms_assert(array() === $GLOBALS['fl_lms_actions'], 'editor unpublish skips optional LMS authority');

$GLOBALS['fl_lms_editor'] = false;
$GLOBALS['fl_lms_state'] = 'allow';
$GLOBALS['fl_lms_actions'] = array();
$service->localization['published_revision'] = 2;
$service->localization['workflow_status'] = 'published';
$GLOBALS['wpdb']->updates = array();
$GLOBALS['fl_lms_cache_bumps'] = 0;
$unpublished = $service->unpublish(51, 'pl', 3);
fl_lms_assert(!is_wp_error($unpublished), 'exact adapter allow preserves unpublish mutation');
fl_lms_assert( 4 === $unpublished['content_revision'] && 0 === $unpublished['published_revision'], 'unpublish returns its observed revision with the public snapshot removed' );
fl_lms_assert(array(array('lms_localization_publish', 77)) === $GLOBALS['fl_lms_actions'], 'unpublish allow uses explicit principal');
fl_lms_assert(1 === count($GLOBALS['wpdb']->updates) && 1 === $GLOBALS['fl_lms_cache_bumps'], 'unpublish mutation and cache behavior remain unchanged');

$unpublication_write = $GLOBALS['wpdb']->updates[0];
fl_lms_assert( 'wp_free_library_item_localizations' === $unpublication_write[0] && $publication_predicate === $unpublication_write[2], 'unpublish retains its exact row and revision predicate' );
fl_lms_assert(
	array(
		'workflow_status'       => 'draft',
		'published_title'       => null,
		'published_description' => null,
		'published_source_hash' => null,
		'published_revision'    => 0,
		'published_at'          => null,
		'published_mode'        => null,
		'published_unit_hashes' => null,
		'published_version_id'  => null,
		'handed_in'             => null,
		'content_revision'      => 4,
		'date_modified'         => '2026-08-22 12:00:00',
	) === $unpublication_write[1],
	'explicit unpublish clears every public snapshot field'
);

$GLOBALS['wpdb']->updates      = array();
$GLOBALS['fl_lms_cache_bumps'] = 0;
$returned_to_draft             = $service->transition( 51, 'pl', 'draft', 3 );
fl_lms_assert( ! is_wp_error( $returned_to_draft ), 'returning a published working row to draft remains valid' );
fl_lms_assert( 4 === $returned_to_draft['content_revision'] && 2 === $returned_to_draft['published_revision'], 'returning to draft observes the new working revision and retained public revision' );
fl_lms_assert( 1 === count( $GLOBALS['wpdb']->updates ) && 1 === $GLOBALS['fl_lms_cache_bumps'], 'returning to draft performs one write and cache completion' );
fl_lms_assert(
	array(
		'workflow_status'  => 'draft',
		'content_revision' => 4,
		'date_modified'    => '2026-08-22 12:00:00',
	) === $GLOBALS['wpdb']->updates[0][1],
	'returning to draft preserves the immutable public snapshot'
);

$source = file_get_contents(dirname(__DIR__) . '/free-library/includes/services/class-free-library-localization-service.php');
fl_lms_assert(false === strpos($source, 'iarf_user_can_manage_lms_courses'), 'localization service has no direct legacy global authority call');
$controller_source = file_get_contents(dirname(__DIR__) . '/free-library/includes/rest-api/class-free-library-rest-localizations-controller.php');
fl_lms_assert(false === strpos($controller_source, 'iarf_user_can_manage_lms_courses'), 'localization REST controller has no direct legacy global authority call');

fwrite(STDOUT, "LMS localization publication authority tests passed.\n");
