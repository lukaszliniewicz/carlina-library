<?php
/**
 * Selection and unit-planning seams for passive Library translation runs.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plans selected run items and their field units without owning journal SQL.
 */
final class Free_Library_Translation_Run_Planner {

	/** @var Free_Library_Translation_Run_Domain_Interface */
	private $domain;

	/** @var callable */
	private $snapshot_item;

	/** @var callable */
	private $authorize_run_cb;

	/** @var callable */
	private $read_run_cb;

	/** @var callable */
	private $read_run_units_cb;

	/** @var callable */
	private $infrastructure_error_cb;

	/** @var callable */
	private $refusal_reason_cb;

	/**
	 * @param Free_Library_Translation_Run_Domain_Interface $domain Domain bridge.
	 * @param callable $snapshot_item Item snapshot reader.
	 * @param callable $authorize_run Run ownership check.
	 * @param callable $read_run Run reader.
	 * @param callable $read_run_units Unit rows reader.
	 * @param callable $infrastructure_error Infrastructure error classifier.
	 * @param callable $refusal_reason Refusal reason mapper.
	 */
	public function __construct( $domain, callable $snapshot_item, callable $authorize_run, callable $read_run, callable $read_run_units, callable $infrastructure_error, callable $refusal_reason ) {
		$this->domain = $domain;
		$this->snapshot_item = $snapshot_item;
		$this->authorize_run_cb = $authorize_run;
		$this->read_run_cb = $read_run;
		$this->read_run_units_cb = $read_run_units;
		$this->infrastructure_error_cb = $infrastructure_error;
		$this->refusal_reason_cb = $refusal_reason;
	}

	/**
	 * Fingerprint one field's English as the localization record does.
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
	 * Stable SHA-256 text fingerprint.
	 *
	 * @param string $text Text.
	 * @return string Digest.
	 */
	private static function text_fingerprint( string $text ): string {
		return hash( 'sha256', $text );
	}

	/**
	 * Plan one item's units under the person rules and its current English.
	 *
	 * @param array<string,mixed> $snapshot Item snapshot.
	 * @param string              $ending   Run ending.
	 * @param bool                $replace  Whether a person's text is replaced.
	 * @return array{units:list<array<string,mixed>>,skip:string|null,taken:bool} Plan.
	 */
	public function plan_item_units( array $snapshot, string $ending, bool $replace ): array {
		$person         = is_array( $snapshot['person'] ?? null ) ? $snapshot['person'] : array();
		$working        = ! empty( $person['working'] );
		$live_passages  = is_array( $person['live_passages'] ?? null ) ? $person['live_passages'] : array();
		$fields         = array();
		$units          = array();
		$taken          = false;
		foreach ( array( 'title', 'description' ) as $field ) {
			if ( ! $replace && in_array( $field, $live_passages, true ) ) {
				continue;
			}
			if ( '' === trim( (string) ( $snapshot[ $field ] ?? '' ) ) ) {
				continue;
			}
			$fields[]  = $field;
			$field_node = $this->field_draft( $snapshot, $field );
			$unit       = array(
				'unit_id' => Free_Library_Translation_Run_Service::unit_id( (int) $snapshot['item_id'], $field ),
				'item_id' => (int) $snapshot['item_id'],
				'field'   => $field,
				'status'  => $field_node['status'],
				'reason'  => $field_node['reason'],
			);
			if ( isset( $field_node['current'] ) ) {
				$unit['current'] = $field_node['current'];
			}
			if ( 'pending' === $unit['status'] ) {
				$taken = true;
			}
			$units[] = $unit;
		}
		if ( ! $replace && $working && 'publish' !== $ending ) {
			return array( 'units' => array(), 'skip' => 'person_version', 'taken' => false );
		}
		if ( array() === $units ) {
			return array(
				'units' => array(),
				'skip'  => ( $working || array() !== $live_passages ) ? 'person_version' : 'unsupported',
				'taken' => false,
			);
		}
		if ( ! $taken ) {
			return array( 'units' => $units, 'skip' => null, 'taken' => false );
		}
		return array( 'units' => $units, 'skip' => null, 'taken' => true );
	}
	/**
	 * Build one unit's start-time draft from its item snapshot.
	 *
	 * @param array<string,mixed> $snapshot Item snapshot.
	 * @param string              $field    title or description.
	 * @return array<string,mixed> Unit draft.
	 */
	private function field_draft( array $snapshot, string $field ): array {
		$english = (string) ( $snapshot[ $field ] ?? '' );
		if ( '' === trim( $english ) ) {
			return array( 'status' => 'skipped', 'reason' => 'unsupported' );
		}
		$translation = is_array( $snapshot['translation'] ?? null ) ? $snapshot['translation'] : null;
		$existing    = null === $translation ? '' : (string) ( $translation[ $field ] ?? '' );
		$current     = $this->field_fingerprint( $field, $english );
		if ( '' === trim( $existing ) ) {
			return array( 'status' => 'pending', 'reason' => null );
		}
		$stored = is_array( $translation['field_hashes'] ?? null ) ? ( $translation['field_hashes'][ $field ] ?? null ) : null;
		if ( ! is_string( $stored ) || hash_equals( $stored, $current ) ) {
			// A missing fingerprint counts as unchanged, so it fails closed.
			return array( 'status' => 'skipped', 'reason' => 'unchanged' );
		}
		return array( 'status' => 'pending', 'reason' => null, 'current' => $existing );
	}
	/**
	 * Plan one item's check units from its text under check.
	 *
	 * A check unit carries only a field that is not a person's passage, whose
	 * English is unchanged since the text under check was made and whose text
	 * under check the contract accepts. An item left with no field names why.
	 *
	 * @param array<string,mixed> $check The item's check input.
	 * @return array{units:list<array<string,mixed>>,skip:string|null,taken:bool} Plan.
	 */
	private function plan_check_units( array $check ): array {
		if ( '' === (string) ( $check['text'] ?? '' ) ) {
			return array( 'units' => array(), 'skip' => 'unchanged', 'taken' => false );
		}
		$item_id     = (int) ( $check['item_id'] ?? 0 );
		$person      = is_array( $check['person'] ?? null ) ? $check['person'] : array();
		$current     = is_array( $check['current'] ?? null ) ? $check['current'] : array();
		$english     = is_array( $check['english'] ?? null ) ? $check['english'] : array();
		$hashes      = is_array( $check['hashes'] ?? null ) ? $check['hashes'] : array();
		$version_id  = (int) ( $check['version_id'] ?? 0 );
		$units       = array();
		$blocked     = false;
		$unsupported = false;
		// A field whose English moved since the text under check was made makes
		// the whole item a translate run's business: the write stamps every
		// field's fingerprint, so a stale field would look current afterwards.
		// A person's passage is no exception, and a missing fingerprint counts
		// as changed, so it fails closed.
		foreach ( array( 'title', 'description' ) as $field ) {
			$english_text = (string) ( $english[ $field ] ?? '' );
			if ( '' === trim( $english_text ) ) {
				continue;
			}
			$stored = isset( $hashes[ $field ] ) && is_string( $hashes[ $field ] ) ? (string) $hashes[ $field ] : null;
			if ( null === $stored || ! hash_equals( $stored, $this->field_fingerprint( $field, $english_text ) ) ) {
				return array( 'units' => array(), 'skip' => 'source_changed', 'taken' => false );
			}
		}
		foreach ( array( 'title', 'description' ) as $field ) {
			if ( in_array( $field, $person, true ) ) {
				$blocked = true;
				continue;
			}
			$english_text = (string) ( $english[ $field ] ?? '' );
			if ( '' === trim( $english_text ) ) {
				$unsupported = true;
				continue;
			}
			$current_text = (string) ( $current[ $field ] ?? '' );
			$format       = 'description' === $field ? 'html' : 'plain';
			if ( '' === trim( $current_text ) || null !== IARF_Translation_Contract_V1::unit_problem( $format, $current_text ) ) {
				$unsupported = true;
				continue;
			}
			$units[] = array(
				'unit_id'             => Free_Library_Translation_Run_Service::unit_id( $item_id, $field ),
				'item_id'             => $item_id,
				'field'               => $field,
				'status'              => 'pending',
				'reason'              => null,
				'checked_text'        => (string) $check['text'],
				'checked_version_id'  => $version_id,
				'current_fingerprint' => self::text_fingerprint( $current_text ),
				'source_fingerprint'  => $this->field_fingerprint( $field, $english_text ),
			);
		}
		if ( array() === $units ) {
			return array(
				'units' => array(),
				'skip'  => $blocked ? 'person_version' : 'unsupported',
				'taken' => false,
			);
		}
		return array( 'units' => $units, 'skip' => null, 'taken' => true );
	}
	/**
	 * Choose one bounded page of selector items and plan their units.
	 *
	 * @param array<string,mixed> $selector Normalized selector.
	 * @param int                 $after    Last examined item, or zero.
	 * @param string              $ending   Run ending.
	 * @param bool                $replace  Whether a person's text is replaced.
	 * @param string|null         $declared Declared source language, or null.
	 * @param int                 $actor    Explicit acting WordPress user.
	 * @return array<string,mixed>|WP_Error Selection or a bounded error.
	 */
	public function selector_start( array $selector, int $after, string $ending, bool $replace, ?string $declared, int $actor ) {
		$wanted_missing = in_array( 'missing', $selector['states'], true );
		$wanted_changed = in_array( 'source_changed', $selector['states'], true );
		$limit          = (int) $selector['limit'];
		$target         = (string) $selector['language'];
		$source         = (string) ( $declared ?? 'en' );
		$rows           = $this->domain->selector_items( $selector, $after, 1000, $source, $actor );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$selected        = 0;
		$drafts          = array();
		$plans           = array();
		$item_ids        = array();
		$skipped         = array();
		$last            = $after;
		$examined        = 0;
		$source_language = $declared;
		foreach ( $rows as $row ) {
			if ( $selected >= $limit ) {
				break;
			}
			++$examined;
			$item_id = (int) ( $row['item_id'] ?? 0 );
			if ( $item_id < 1 ) {
				continue;
			}
			$last = $item_id;
			if ( ! $this->domain->can_edit_item( $item_id, $actor ) ) {
				continue;
			}
			$state = is_array( $row['state'] ?? null ) ? $row['state'] : array();
			$match = ( $wanted_missing && ! empty( $state['missing'] ) ) || ( $wanted_changed && ! empty( $state['source_changed'] ) );
			if ( ! $match ) {
				$skipped[] = array( 'source' => $item_id, 'reason' => 'unchanged' );
				continue;
			}
			$snapshot = ($this->snapshot_item)( $item_id, $target, $actor );
			if ( is_wp_error( $snapshot ) ) {
				if ( ($this->infrastructure_error_cb)( $snapshot ) ) {
					return $snapshot;
				}
				$data      = $snapshot->get_error_data();
				$skipped[] = array( 'source' => $item_id, 'reason' => ($this->refusal_reason_cb)( is_array( $data ) && is_string( $data['reason'] ?? null ) ? $data['reason'] : 'forbidden' ) );
				continue;
			}
			try {
				$item_source = IARF_Translation_Contract_V1::normalize_language( (string) $snapshot['source_language'] );
			} catch ( InvalidArgumentException $error ) {
				$skipped[] = array( 'source' => $item_id, 'reason' => 'unsupported' );
				continue;
			}
			if ( null === $source_language ) {
				$source_language = $item_source;
			}
			if ( $item_source !== $source_language ) {
				$skipped[] = array( 'source' => $item_id, 'reason' => 'other_source_language' );
				continue;
			}
			$plan = $this->plan_item_units( $snapshot, $ending, $replace );
			if ( null !== $plan['skip'] ) {
				$skipped[] = array( 'source' => $item_id, 'reason' => $plan['skip'] );
				continue;
			}
			if ( ! $plan['taken'] ) {
				$skipped[] = array( 'source' => $item_id, 'reason' => 'unchanged' );
				continue;
			}
			++$selected;
			$item_ids[]      = $item_id;
			$drafts[ $item_id ] = $snapshot;
			$plans[ $item_id ]  = $plan['units'];
		}
		$more = false;
		if ( $examined > 0 ) {
			$next = $this->domain->selector_items( $selector, $last, 1, $source, $actor );
			if ( is_wp_error( $next ) ) {
				return $next;
			}
			$more = array() !== $next;
		}
		$cursor = null;
		if ( $more ) {
			$cursor = IARF_Translation_Contract_V1::cursor_encode( $selector, $last );
		}
		return array(
			'selected'        => $selected,
			'drafts'          => $drafts,
			'plans'           => $plans,
			'item_ids'        => $item_ids,
			'skipped'         => $skipped,
			'more'            => $more,
			'cursor'          => $cursor,
			'source_language' => $source_language,
		);
	}
	/**
	 * Plan one explicit list of items for a check run.
	 *
	 * @param list<int> $items  Item identifiers.
	 * @param string    $target Normalized target language.
	 * @param string    $ending Run ending.
	 * @param bool      $replace Whether a person's text is replaced.
	 * @param int       $actor  Explicit current user.
	 * @return array<string,mixed> Selection.
	 */
	public function check_item_ids_start( array $items, string $target, string $ending, bool $replace, int $actor ): array {
		unset( $ending, $replace );
		$drafts          = array();
		$plans           = array();
		$item_order      = array();
		$source_language = null;
		$selected        = 0;
		foreach ( $items as $item_id ) {
			$item_order[] = $item_id;
			$snapshot     = ($this->snapshot_item)( $item_id, $target, $actor );
			if ( is_wp_error( $snapshot ) ) {
				$data               = $snapshot->get_error_data();
				$reason             = is_array( $data ) && is_string( $data['reason'] ?? null ) ? $data['reason'] : 'forbidden';
				$drafts[ $item_id ] = array( 'refusal' => ($this->refusal_reason_cb)( $reason ) );
				continue;
			}
			$drafts[ $item_id ] = array( 'snapshot' => $snapshot );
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
			$plan = $this->plan_check_units( is_array( $snapshot['check'] ?? null ) ? $snapshot['check'] : array() );
			if ( null !== $plan['skip'] ) {
				$drafts[ $item_id ] = array( 'refusal' => $plan['skip'] );
				continue;
			}
			++$selected;
			$plans[ $item_id ] = $plan['units'];
		}
		return array(
			'drafts'          => $drafts,
			'plans'           => $plans,
			'item_ids'        => $item_order,
			'skipped'         => array(),
			'selected'        => $selected,
			'more'            => false,
			'cursor'          => null,
			'source_language' => $source_language,
		);
	}
	/**
	 * Choose one bounded page of check selector items and plan their units.
	 *
	 * @param array<string,mixed> $selector Normalized check selector.
	 * @param int                 $after    Last examined item, or zero.
	 * @param string              $ending   Run ending.
	 * @param bool                $replace  Whether a person's text is replaced.
	 * @param string|null         $declared Declared source language, or null.
	 * @param int                 $actor    Explicit acting WordPress user.
	 * @return array<string,mixed>|WP_Error Selection or a bounded error.
	 */
	public function check_selector_start( array $selector, int $after, string $ending, bool $replace, ?string $declared, int $actor ) {
		if ( isset( $selector['made_by_run'] ) ) {
			return $this->check_made_by_start( $selector, $after, $ending, $replace, $declared, $actor );
		}
		$target     = (string) $selector['language'];
		$source     = (string) ( $declared ?? 'en' );
		$limit      = (int) $selector['limit'];
		$rows       = $this->domain->check_selector_items( $selector, $after, 1000, $source, $actor );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$selected = 0;
		$drafts   = array();
		$plans    = array();
		$item_ids = array();
		$skipped  = array();
		$last     = $after;
		$examined = 0;
		foreach ( $rows as $row ) {
			if ( $selected >= $limit ) {
				break;
			}
			++$examined;
			$item_id = (int) ( $row['item_id'] ?? 0 );
			if ( $item_id < 1 ) {
				continue;
			}
			$last = $item_id;
			if ( ! $this->domain->can_edit_item( $item_id, $actor ) ) {
				continue;
			}
			$plan = $this->plan_check_units( is_array( $row['check'] ?? null ) ? $row['check'] : array() );
			if ( null !== $plan['skip'] ) {
				$skipped[] = array( 'source' => $item_id, 'reason' => $plan['skip'] );
				continue;
			}
			++$selected;
			$item_ids[]         = $item_id;
			$drafts[ $item_id ] = $row;
			$plans[ $item_id ]  = $plan['units'];
		}
		$more = false;
		if ( $examined > 0 ) {
			$next = $this->domain->check_selector_items( $selector, $last, 1, $source, $actor );
			if ( is_wp_error( $next ) ) {
				return $next;
			}
			$more = array() !== $next;
		}
		$cursor = null;
		if ( $more ) {
			$cursor = IARF_Translation_Contract_V1::cursor_encode( $selector, $last );
		}
		return array(
			'selected'        => $selected,
			'drafts'          => $drafts,
			'plans'           => $plans,
			'item_ids'        => $item_ids,
			'skipped'         => $skipped,
			'more'            => $more,
			'cursor'          => $cursor,
			'source_language' => $source,
		);
	}
	/**
	 * Choose the items of a named run whose written text is still current.
	 *
	 * @param array<string,mixed> $selector Normalized check selector.
	 * @param int                 $after    Last examined item, or zero.
	 * @param string              $ending   Run ending.
	 * @param bool                $replace  Whether a person's text is replaced.
	 * @param string|null         $declared Declared source language, or null.
	 * @param int                 $actor    Explicit acting WordPress user.
	 * @return array<string,mixed>|WP_Error Selection or a bounded error.
	 */
	private function check_made_by_start( array $selector, int $after, string $ending, bool $replace, ?string $declared, int $actor ) {
		unset( $ending, $replace );
		$prior = ($this->read_run_cb)( (string) $selector['made_by_run'] );
		if ( is_wp_error( $prior ) ) {
			return $prior;
		}
		$authority = ($this->authorize_run_cb)( $prior, $actor );
		if ( is_wp_error( $authority ) ) {
			return $authority;
		}
		$rows = ($this->read_run_units_cb)( (int) $prior['id'] );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$written = array();
		foreach ( $rows as $row ) {
			$fingerprint = is_string( $row['written_fingerprint'] ?? null ) ? (string) $row['written_fingerprint'] : '';
			// Only an item the run wrote: a translate pass's saved, handed-in or
			// published units.
			if ( '' === $fingerprint || ! in_array( (string) $row['status'], array( 'saved', 'in_review', 'published' ), true ) ) {
				continue;
			}
			$written[ (int) $row['item_id'] ][ (string) $row['field_key'] ] = $fingerprint;
		}
		if ( array() === $written ) {
			// Every run started before this release has no written fingerprint.
			return new WP_Error( 'translation_run_outdated', __( 'Check its items with states: unchecked.', 'free-library' ), array( 'status' => 409 ) );
		}
		ksort( $written, SORT_NUMERIC );
		$all_ids = array_map( 'intval', array_keys( $written ) );
		$last_written = (int) end( $all_ids );
		$target   = (string) $selector['language'];
		$source   = (string) ( $declared ?? 'en' );
		$limit    = (int) $selector['limit'];
		$selected = 0;
		$drafts   = array();
		$plans    = array();
		$item_ids = array();
		$skipped  = array();
		$last     = $after;
		$examined = 0;
		foreach ( $all_ids as $item_id ) {
			if ( $item_id <= $after ) {
				continue;
			}
			if ( $selected >= $limit ) {
				break;
			}
			++$examined;
			$last = $item_id;
			$snapshot = ($this->snapshot_item)( (int) $item_id, $target, $actor );
			if ( is_wp_error( $snapshot ) ) {
				if ( ($this->infrastructure_error_cb)( $snapshot ) ) {
					return $snapshot;
				}
				$data      = $snapshot->get_error_data();
				$skipped[] = array( 'source' => (int) $item_id, 'reason' => ($this->refusal_reason_cb)( is_array( $data ) && is_string( $data['reason'] ?? null ) ? $data['reason'] : 'forbidden' ) );
				continue;
			}
			try {
				$item_source = IARF_Translation_Contract_V1::normalize_language( (string) $snapshot['source_language'] );
			} catch ( InvalidArgumentException $error ) {
				$skipped[] = array( 'source' => (int) $item_id, 'reason' => 'unsupported' );
				continue;
			}
			if ( $item_source !== $source ) {
				$skipped[] = array( 'source' => (int) $item_id, 'reason' => 'other_source_language' );
				continue;
			}
			$check = is_array( $snapshot['check'] ?? null ) ? $snapshot['check'] : array();
			$plan  = $this->plan_check_units( $check );
			$kept  = array();
			foreach ( $plan['units'] as $unit ) {
				$field       = (string) $unit['field'];
				$fingerprint = (string) ( $written[ (int) $item_id ][ $field ] ?? '' );
				if ( '' === $fingerprint ) {
					continue;
				}
				$current_text = (string) ( $check['current'][ $field ] ?? '' );
				if ( ! hash_equals( $fingerprint, self::text_fingerprint( $current_text ) ) ) {
					continue;
				}
				$kept[] = $unit;
			}
			if ( array() === $kept ) {
				$skipped[] = array( 'source' => (int) $item_id, 'reason' => 'current_changed' );
				continue;
			}
			++$selected;
			$item_ids[]         = (int) $item_id;
			$drafts[ $item_id ] = $snapshot;
			$plans[ $item_id ]  = $kept;
		}
		$more = $examined > 0 && $last < $last_written;
		$cursor = null;
		if ( $more ) {
			$cursor = IARF_Translation_Contract_V1::cursor_encode( $selector, $last );
		}
		return array(
			'selected'        => $selected,
			'drafts'          => $drafts,
			'plans'           => $plans,
			'item_ids'        => $item_ids,
			'skipped'         => $skipped,
			'more'            => $more,
			'cursor'          => $cursor,
			'source_language' => $source,
		);
	}
	/**
	 * Count what a made_by_run check start would take.
	 *
	 * @param array<string,mixed> $selector Normalized check selector.
	 * @param string              $source   Normalized source language.
	 * @param int                 $actor    Explicit acting WordPress user.
	 * @return array{counts:array<string,int>,total:int,cap:int,capped:bool}|WP_Error Counts or a bounded error.
	 */
	public function check_made_by_overview( array $selector, string $source, int $actor ) {
		$cap                 = 200;
		$counting            = $selector;
		$counting['limit']   = $cap;
		$selection           = $this->check_made_by_start( $counting, 0, 'draft', false, $source, $actor );
		if ( is_wp_error( $selection ) ) {
			return $selection;
		}
		$count = (int) $selection['selected'];
		return array(
			'counts' => array( 'made_by_run' => $count ),
			'total'  => $count,
			'cap'    => $cap,
			'capped' => (bool) $selection['more'],
		);
	}
}
