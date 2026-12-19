<?php
/**
 * Free Library translation review: review item views, passages and history.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Review item views, passages and history */
final class Free_Library_Translation_Review_Item_View {
	/**
	 * The course workspace address stored for one owned item, or null.
	 * @param array<string,mixed> $item
	 */
	public static function open_url( array $item ): ?string {
		$extra = $item['extra_data'] ?? null;
		if ( is_string( $extra ) && '' !== $extra ) {
			$decoded = json_decode( $extra, true );
			$extra = is_array( $decoded ) ? $decoded : array();
		}
		if ( ! is_array( $extra ) ) {
			return null;
		}
		foreach ( array( 'lms_edit_url', 'lms_course_edit_url', 'source_edit_url' ) as $key ) {
			$url = $extra[ $key ] ?? null;
			if ( is_string( $url ) && 1 === preg_match( '~^https?://[^\x00-\x20\x7f]+$~D', $url ) ) {
				return $url;
			}
		}
		return null;
	}

	/**
	 * The public addresses of one item in one language.
	 * @param array<string,mixed> $item
	 * @param array<string,string>|null $equivalents This item's public equivalents, already read.
	 * @return array{source:string|null,translation:string|null}
	 */
	public static function urls( array $item, string $language, ?array $equivalents = null ): array {
		$urls = array(
			'source'       => null,
			'translation'  => null,
		);
		if ( ! class_exists( 'Free_Library_Public_Equivalents', false ) ) {
			return $urls;
		}
		try {
			$source = (string) Free_Library_Public_Equivalents::bare_url( $item );
			if ( 1 === preg_match( '~^https?://[^\x00-\x20\x7f]+$~D', $source ) ) {
				$urls['source'] = $source;
			}
			$equivalents = null !== $equivalents ? $equivalents : (array) Free_Library_Public_Equivalents::for_item( $item );
			$primary = strtolower( (string) strtok( $language, '-' ) );
			foreach ( array( $language, $primary ) as $key ) {
				$translation = $equivalents[ $key ] ?? null;
				if ( is_string( $translation ) && 1 === preg_match( '~^https?://[^\x00-\x20\x7f]+$~D', $translation ) ) {
					$urls['translation'] = $translation;
					break;
				}
			}
		} catch ( Throwable $error ) {
			unset( $error );
		}
		return $urls;
	}

	/**
	 * Resolve one ref to its item, localization and live version, in the population.
	 *
	 * @param array{kind:string,id:int} $parsed Parsed ref.
	 * @param string                    $language Canonical language.
	 * @return array{item:array<string,mixed>,loc:array<string,mixed>|null,version:array<string,mixed>|null,kind:string,within:list<array{ref:string,label:string}>}|WP_Error
	 */
	public static function resolve_item( array $parsed, string $language ) {
		$service = Free_Library_Translation_Review_Provider::service();
		$item = $service->get_item_row( $parsed['id'] );
		if ( is_wp_error( $item ) ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_unavailable', __( 'Reviewing translations is not available here yet.', 'free-library' ) );
		}
		if ( ! is_array( $item ) ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_not_found', __( 'There is no such item.', 'free-library' ) );
		}
		$kind = Free_Library_Translation_Review_Provider::kind_of_item( $item );
		if ( null === $kind || $kind !== $parsed['kind'] ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_not_found', __( 'There is no such item.', 'free-library' ) );
		}
		if ( free_library_normalize_language_code( $item['language_code'] ?? '', 'und' ) === Free_Library_Translation_Review_Provider::db_tag( $language ) ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_not_found', __( 'There is no such item.', 'free-library' ) );
		}
		if ( ! Free_Library_Translation_Review_Queue::item_visible( $item ) ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_not_found', __( 'There is no such item.', 'free-library' ) );
		}
		$loc = $service->get_localization( $parsed['id'], Free_Library_Translation_Review_Provider::db_tag( $language ) );
		if ( is_wp_error( $loc ) ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_unavailable', __( 'Reviewing translations is not available here yet.', 'free-library' ) );
		}
		$version = null;
		if ( null !== $loc && (int) ( $loc['published_version_id'] ?? 0 ) > 0 ) {
			$version = $service->get_version( $parsed['id'], Free_Library_Translation_Review_Provider::db_tag( $language ), (int) $loc['published_version_id'] );
			if ( is_wp_error( $version ) ) {
				return Free_Library_Translation_Review_Provider::fail( 'review_unavailable', __( 'Reviewing translations is not available here yet.', 'free-library' ) );
			}
		}
		$within = 'course_item' === $kind ? array() : ( Free_Library_Translation_Review_Queue::within_for_items( array( $parsed['id'] ) )[ $parsed['id'] ] ?? array() );
		return array(
			'item'    => $item,
			'loc'     => $loc,
			'version' => $version,
			'kind'    => $kind,
			'within'  => $within,
		);
	}

	/**
	 * The English passages of one item: both fields the Library translates.
	 * @param array<string,mixed> $item
	 * @return array<string,array{label:string,format:string,source:string,fingerprint:string}>
	 */
	public static function english_passages( array $item ): array {
		$service = Free_Library_Translation_Review_Provider::service();
		$passages = array();
		foreach ( $service->unit_hashes( $item ) as $key => $fingerprint ) {
			$passages[ $key ] = array(
				'label'       => 'title' === $key ? __( 'Title', 'free-library' ) : __( 'Description', 'free-library' ),
				'format'      => 'title' === $key ? 'plain' : 'html',
				'source'      => (string) ( $item[ $key ] ?? '' ),
				'fingerprint' => (string) $fingerprint,
			);
		}
		return $passages;
	}

	/**
	 * Decode one stored fingerprint map.
	 * @param mixed $raw
	 * @return array<string,string>
	 */
	private static function decoded_hashes( $raw ): array {
		$decoded = is_string( $raw ) && '' !== $raw ? json_decode( $raw, true ) : $raw;
		if ( ! is_array( $decoded ) ) {
			return array();
		}
		$out = array();
		foreach ( $decoded as $field => $fingerprint ) {
			if ( is_string( $field ) && is_string( $fingerprint ) ) {
				$out[ $field ] = $fingerprint;
			}
		}
		return $out;
	}

	/**
	 * Choose and page the passages of one item.
	 *
	 * @param array<string,mixed>      $item    Item row.
	 * @param array<string,mixed>|null $loc     Localization row.
	 * @param array<string,mixed>|null $version Live version row.
	 * @param string                   $choice  all, changed or doubted.
	 * @return array{0:list<array<string,mixed>>,1:int}
	 */
	private static function choose_passages( array $item, ?array $loc, ?array $version, string $choice, int $from, int $limit ): array {
		$live = null !== $loc && (int) ( $loc['published_revision'] ?? 0 ) > 0;
		$recorded = $live
			? self::decoded_hashes( $loc['published_unit_hashes'] ?? null )
			: ( null !== $loc ? self::decoded_hashes( $loc['working_unit_hashes'] ?? null ) : array() );
		$doubts = array();
		if ( null !== $version ) {
			$check = is_string( $version['machine_check'] ?? null ) ? json_decode( (string) $version['machine_check'], true ) : null;
			if ( is_array( $check ) && is_array( $check['doubts'] ?? null ) ) {
				$doubts = array_values( array_filter( $check['doubts'], 'is_string' ) );
			}
		}
		$passages = array();
		foreach ( self::english_passages( $item ) as $key => $english ) {
			$working = null !== $loc ? (string) ( $loc[ $key ] ?? '' ) : null;
			$live_text = $live ? (string) ( $loc[ 'published_' . $key ] ?? '' ) : null;
			$changed = isset( $recorded[ $key ] ) && ! hash_equals( (string) $recorded[ $key ], $english['fingerprint'] );
			$passages[] = array(
				'key'            => $key,
				'label'          => $english['label'],
				'context'        => null,
				'format'         => $english['format'],
				'line_breaks'    => null,
				'source'         => $english['source'],
				'working'        => $working,
				'live'           => $live_text,
				'fingerprint'    => $english['fingerprint'],
				'source_changed' => $changed,
			);
		}
		$chosen = array();
		foreach ( $passages as $passage ) {
			if ( 'changed' === $choice ) {
				if ( ! ( $passage['source_changed'] || ( null === $passage['working'] && null === $passage['live'] ) ) ) {
					continue;
				}
			}
			if ( 'doubted' === $choice && ! in_array( $passage['key'], $doubts, true ) ) {
				continue;
			}
			$chosen[] = $passage;
		}
		return array( array_slice( $chosen, max( 0, $from ), max( 1, $limit ) ), count( $chosen ) );
	}

	/**
	 * What the caller may do to one item (review-v1.md section 7.3).
	 *
	 * @param array{kind:string,id:int} $parsed Parsed ref.
	 * @param array<string,mixed>       $facts  Facts.
	 * @param array<string,mixed>|null  $loc    Localization row.
	 * @param list<array{ref:string,label:string}> $within Within entries.
	 * @return array<string,bool>
	 */
	private static function can_matrix( array $parsed, string $language, int $user_id, array $facts, ?array $loc, array $within ): array {
		if ( 'course_item' === $parsed['kind'] ) {
			return array(
				'view' => true, 'take' => false, 'save' => false, 'confirm' => false,
				'submit' => false, 'publish' => false, 'publish_model' => false,
				'check' => false, 'accept' => false, 'return' => false,
				'restore' => false, 'withdraw' => false, 'discard' => false, 'suggest' => false,
			);
		}
		$item = array(
			'language' => $language,
			'owner'    => Free_Library_Translation_Review_Provider::OWNER,
			'kind'     => $parsed['kind'],
			'ref'      => Free_Library_Translation_Review_Provider::ref_of( $parsed['kind'], $parsed['id'] ),
			'within'   => Free_Library_Translation_Review_Queue::within_refs_of( $within ),
		);
		Free_Library_Translation_Review_Provider::load_helper();
		$staff = Free_Library_Translation_Review_Provider::is_staff( $user_id );
		$person = Free_Library_Translation_Review_Provider::is_person();
		$allowed = static function ( string $action ) use ( $user_id, $item, $staff ): bool {
			return $staff || ( class_exists( 'IARF_Translation_Review_V1', false ) && true === IARF_Translation_Review_V1::can( $user_id, $action, $item ) );
		};
		$acts = $person || $staff;
		$submitted = (bool) $facts['submitted'];
		$accept = $acts && $allowed( 'accept' );
		$written = null !== $loc ? ( in_array( $loc['working_written_as'] ?? null, array( 'person', 'model' ), true ) ? (string) $loc['working_written_as'] : null ) : null;
		$handed = null !== $loc && is_array( $loc['handed_in'] ?? null ) && 'in_review' === (string) ( $loc['workflow_status'] ?? '' ) ? $loc['handed_in'] : null;
		$handed_by = null !== $handed && is_numeric( $handed['by'] ?? null ) ? (int) $handed['by'] : 0;
		$publish = $acts && $allowed( 'publish' ) && ! ( $submitted && $handed_by > 0 && $handed_by !== $user_id );
		// Rule 1 of section 7.6: the helper answers signed in and not the
		// item's own language; this owner adds the live text. The caller
		// reached this item read through access() and resolve_item(), so an
		// unlaunched language is already answered by their role. Staff may
		// suggest through an agent, as with the other acts that record a person.
		$suggest = $facts['live']
			&& ( $person || $staff )
			&& class_exists( 'IARF_Translation_Review_V1', false )
			&& true === IARF_Translation_Review_V1::can( $user_id, 'suggest', $item );
		return array(
			'view'          => true,
			'take'          => $staff || $allowed( 'take' ),
			'save'          => ( $person ? $allowed( 'save' ) : $staff ) && ( ! $submitted || ! $acts || $accept ),
			'confirm'       => $acts && $allowed( 'confirm' ) && $facts['live'] && 'model' === $facts['mode'] && ! $facts['source_changed'] && ! $facts['has_draft'] && ! $submitted,
			'submit'        => $acts && $allowed( 'submit' ) && ! $submitted,
			'publish'       => $publish,
			'publish_model' => $staff,
			'check'         => $facts['live'] && $staff,
			'accept'        => $accept && $submitted,
			'return'        => $accept && $submitted,
			'restore'       => $publish,
			'withdraw'      => $facts['live'] && $staff,
			'discard'       => $facts['has_draft']
				&& null !== $loc
				&& ( $person
					? $allowed( 'save' ) && ( 'model' === $written || (int) ( $loc['translator_id'] ?? 0 ) === $user_id )
					: $staff && 'model' === $written )
				&& ( ! $submitted || $accept ),
			'suggest'       => $suggest,
		);
	}

	/**
	 * Decode one stored review record from a localization row.
	 * @param array<string,mixed>|null $loc
	 * @return array<string,mixed>|null
	 */
	public static function stored_record( ?array $loc, string $field ): ?array {
		if ( null === $loc ) {
			return null;
		}
		$raw = $loc[ $field ] ?? null;
		if ( is_array( $raw ) ) {
			return $raw;
		}
		if ( ! is_string( $raw ) || '' === $raw ) {
			return null;
		}
		$decoded = json_decode( $raw, true );
		return is_array( $decoded ) ? $decoded : null;
	}

	/**
	 * One item as `GET items/{ref}` answers it (review-v1.md section 7.3).
	 *
	 * @param array<string,mixed> $opts passages, from, limit, filter, kind, with_next.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function build_item( string $ref, string $language, array $opts = array() ) {
		$parsed = Free_Library_Translation_Review_Provider::parse_ref( $ref );
		$user_id = (int) get_current_user_id();
		$access = null !== $parsed ? Free_Library_Translation_Review_Access::access( $user_id, $language ) : null;
		if ( null === $parsed || null === $access ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_not_found', __( 'There is no such item.', 'free-library' ) );
		}
		$resolved = self::resolve_item( $parsed, $language );
		if ( is_wp_error( $resolved ) ) {
			return $resolved;
		}
		if ( ! Free_Library_Translation_Review_Provider::covered( $access, $parsed['kind'], $parsed['id'], Free_Library_Translation_Review_Queue::within_refs_of( $resolved['within'] ) ) ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_not_found', __( 'There is no such item.', 'free-library' ) );
		}
		$item = $resolved['item'];
		$loc = $resolved['loc'];
		$version = $resolved['version'];
		$facts = Free_Library_Translation_Review_Queue::facts( $item, $loc, $version );
		$suggestion_count = Free_Library_Translation_Review_Suggestions::open_suggestion_count( $parsed['id'], Free_Library_Translation_Review_Provider::db_tag( $language ) );
		if ( is_wp_error( $suggestion_count ) ) {
			return $suggestion_count;
		}
		$facts['suggestion_count'] = $suggestion_count;
		$suggestion_rows = Free_Library_Translation_Review_Suggestions::open_suggestions( $parsed['id'], Free_Library_Translation_Review_Provider::db_tag( $language ) );
		if ( is_wp_error( $suggestion_rows ) ) {
			return $suggestion_rows;
		}
		$handed = self::stored_record( $loc, 'handed_in' );
		if ( ! $facts['submitted'] ) {
			$handed = null;
		}
		$returned = self::stored_record( $loc, 'returned' );
		$check_row = is_string( $facts['check'] ) ? json_decode( (string) $facts['check'], true ) : null;
		$written_by_id = null !== $loc && 'person' === (string) ( $loc['working_written_as'] ?? '' ) && (int) ( $loc['translator_id'] ?? 0 ) > 0
			? (int) $loc['translator_id'] : null;
		$suggestion_people = array();
		foreach ( $suggestion_rows as $suggestion_row ) {
			$suggestion_people[] = $suggestion_row['suggested_by'] ?? null;
			$suggestion_people[] = $suggestion_row['decided_by'] ?? null;
		}
		$users = Free_Library_Translation_Review_Provider::user_names(
			array_merge(
				array(
					$facts['published_by'],
					$facts['reviewed_by_id'],
					$written_by_id,
					null !== $handed ? ( $handed['by'] ?? null ) : null,
					null !== $returned ? ( $returned['by'] ?? null ) : null,
					is_array( $check_row ) ? ( is_array( $check_row['by'] ?? null ) ? ( $check_row['by']['id'] ?? null ) : ( $check_row['by'] ?? null ) ) : null,
				),
				$suggestion_people
			)
		);
		$row = Free_Library_Translation_Review_Queue::describe( $item, $parsed['kind'], $language, $facts, $resolved['within'], $users );
		$choice = (string) ( $opts['passages'] ?? 'all' );
		if ( 'none' === $choice ) {
			$page = array();
			$total = 0;
		} else {
			list( $page, $total ) = self::choose_passages( $item, $loc, $version, $choice, (int) ( $opts['from'] ?? 0 ), (int) ( $opts['limit'] ?? 200 ) );
		}
		$service = Free_Library_Translation_Review_Provider::service();
		$source_language = 'en';
		if ( class_exists( 'IARF_Translation_Review_V1', false ) ) {
			$normalized = IARF_Translation_Review_V1::normalize_language( (string) ( $item['language_code'] ?? '' ) );
			$source_language = null !== $normalized ? $normalized : 'en';
		}
		$item_out = array_merge(
			$row,
			array(
				'language'        => $language,
				'dir'             => Free_Library_Translation_Review_Provider::is_rtl( $language ) ? 'rtl' : 'ltr',
				'source_language' => $source_language,
				'source_hash'     => $service->get_source_hash( $item ),
				'passages'        => $page,
				'passages_total'  => $total,
				'written_by'      => Free_Library_Translation_Review_Provider::person( $written_by_id, $users ),
				'written_as'      => null !== $loc && in_array( $loc['working_written_as'] ?? null, array( 'person', 'model' ), true ) ? (string) $loc['working_written_as'] : null,
				'handed_in'       => null === $handed ? null : array(
					'by'     => Free_Library_Translation_Review_Provider::person( $handed['by'] ?? null, $users ),
					'via'    => 'agent' === (string) ( $handed['via'] ?? '' ) ? 'agent' : 'person',
					'worker' => is_string( $handed['worker'] ?? null ) && 1 === preg_match( '~' . Free_Library_Translation_Review_Provider::WORKER_PATTERN . '~D', $handed['worker'] ) ? $handed['worker'] : null,
					'at'     => Free_Library_Translation_Review_Provider::required_time( Free_Library_Translation_Review_Provider::site_to_utc( $handed['at'] ?? null ), $facts['updated_at'] ),
					'note'   => (string) ( $handed['note'] ?? '' ),
				),
				'returned'        => null === $returned || null === Free_Library_Translation_Review_Provider::person( $returned['by'] ?? null, $users ) ? null : array(
					'by'   => Free_Library_Translation_Review_Provider::person( $returned['by'], $users ),
					'via'  => 'agent' === (string) ( $returned['via'] ?? '' ) ? 'agent' : 'person',
					'at'   => Free_Library_Translation_Review_Provider::required_time( Free_Library_Translation_Review_Provider::site_to_utc( $returned['at'] ?? null ), $facts['updated_at'] ),
					'note' => (string) ( $returned['note'] ?? '' ),
				),
				'suggestions'     => Free_Library_Translation_Review_Suggestions::suggestion_shapes( $suggestion_rows, $users ),
				'can'             => self::can_matrix( $parsed, $language, $user_id, $facts, $loc, $resolved['within'] ),
				'next'            => empty( $opts['with_next'] ) ? null : Free_Library_Translation_Review_Queue::next_item( $language, $access, (string) ( $opts['filter'] ?? 'all' ), (string) ( $opts['kind'] ?? $parsed['kind'] ), (string) ( $item['title'] ?? '' ), $parsed['id'] ),
			)
		);
		return $item_out;
	}

	/**
	 * `GET translation-review/items/{ref}` (review-v1.md section 7.3).
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function route_item( $request ) {
		$reader = Free_Library_Translation_Review_Provider::reader_of( Free_Library_Translation_Review_Provider::param( $request, 'language' ) );
		if ( is_wp_error( $reader ) ) {
			return $reader;
		}
		list( $language ) = $reader;
		$opts = array( 'with_next' => true );
		$invalid = array();
		$filter = Free_Library_Translation_Review_Provider::param( $request, 'filter' );
		if ( null !== $filter ) {
			Free_Library_Translation_Review_Provider::load_helper();
			$filters = class_exists( 'IARF_Translation_Review_V1', false ) ? (array) IARF_Translation_Review_V1::FILTERS : array();
			if ( is_string( $filter ) && in_array( $filter, $filters, true ) ) {
				$opts['filter'] = $filter;
			} else {
				$invalid[] = 'filter';
			}
		}
		$kind = Free_Library_Translation_Review_Provider::param( $request, 'kind' );
		if ( null !== $kind ) {
			if ( is_string( $kind ) && isset( Free_Library_Translation_Review_Provider::KINDS[ $kind ] ) ) {
				$opts['kind'] = $kind;
			} else {
				$invalid[] = 'kind';
			}
		}
		$choice = Free_Library_Translation_Review_Provider::param( $request, 'passages' );
		if ( null !== $choice ) {
			if ( is_string( $choice ) && in_array( $choice, array( 'all', 'changed', 'doubted' ), true ) ) {
				$opts['passages'] = $choice;
			} else {
				$invalid[] = 'passages';
			}
		}
		foreach ( array( 'from' => array( 0, PHP_INT_MAX ), 'limit' => array( 1, 200 ) ) as $name => $range ) {
			$value = Free_Library_Translation_Review_Provider::param( $request, $name );
			if ( null === $value ) {
				continue;
			}
			if ( ( is_int( $value ) || ( is_string( $value ) && 1 === preg_match( '/^[0-9]{1,9}$/D', $value ) ) ) && (int) $value >= $range[0] && (int) $value <= $range[1] ) {
				$opts[ $name ] = (int) $value;
			} else {
				$invalid[] = $name;
			}
		}
		if ( array() !== $invalid ) {
			return Free_Library_Translation_Review_Provider::invalid( $invalid );
		}
		$item = self::build_item( (string) Free_Library_Translation_Review_Provider::param( $request, 'ref' ), $language, $opts );
		return is_wp_error( $item ) ? $item : rest_ensure_response( $item );
	}

	/**
	 * The item a history request names, when the caller may read it.
	 * @param WP_REST_Request $request
	 * @param mixed $language_value
	 * @return array{0:string,1:array{kind:string,id:int},2:array<string,mixed>}|WP_Error
	 */
	public static function history_item( $request, $language_value ) {
		$reader = Free_Library_Translation_Review_Provider::reader_of( $language_value );
		if ( is_wp_error( $reader ) ) {
			return $reader;
		}
		list( $language, $access ) = $reader;
		$parsed = Free_Library_Translation_Review_Provider::parse_ref( (string) Free_Library_Translation_Review_Provider::param( $request, 'ref' ) );
		if ( null === $parsed ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_not_found', __( 'There is no such item.', 'free-library' ) );
		}
		$resolved = self::resolve_item( $parsed, $language );
		if ( is_wp_error( $resolved ) ) {
			return $resolved;
		}
		if ( ! Free_Library_Translation_Review_Provider::covered( $access, $parsed['kind'], $parsed['id'], Free_Library_Translation_Review_Queue::within_refs_of( $resolved['within'] ) ) ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_not_found', __( 'There is no such item.', 'free-library' ) );
		}
		return array( $language, $parsed, $resolved );
	}

	/**
	 * A version row in the contract's shape, without its passages.
	 * @param array<string,mixed> $row
	 * @param array<int,string> $users
	 * @return array<string,mixed>
	 */
	private static function version_shape( array $row, array $users, int $live_version_id, bool $projected = false ): array {
		$accepted_by = null !== ( $row['accepted_by'] ?? null ) && (int) $row['accepted_by'] > 0 ? (int) $row['accepted_by'] : null;
		$published_at = $projected ? ( $row['published_at'] ?? null ) : Free_Library_Translation_Review_Provider::site_to_utc( $row['published_at'] ?? null );
		return array(
			'id'              => (int) $row['id'],
			'published_at'    => Free_Library_Translation_Review_Provider::required_time( $published_at ),
			'mode'            => 'model' === (string) ( $row['mode'] ?? '' ) ? 'model' : 'review',
			'written_by'      => Free_Library_Translation_Review_Provider::person( $row['written_by'] ?? null, $users ),
			'accepted_by'     => Free_Library_Translation_Review_Provider::person( $accepted_by, $users ),
			'accepted_via'    => null !== $accepted_by ? ( 'agent' === (string) ( $row['accepted_via'] ?? '' ) ? 'agent' : 'person' ) : null,
			'published_by'    => Free_Library_Translation_Review_Provider::person( $row['published_by'] ?? null, $users ),
			'machine_checked' => Free_Library_Translation_Review_Provider::machine_check( $row['machine_check'] ?? null, $users ),
			'source_hash'     => (string) ( $row['source_hash'] ?? '' ),
			'current'         => (int) ( $row['id'] ?? 0 ) === $live_version_id && null === ( $row['replaced_at'] ?? null ),
		);
	}

	/**
	 * The people a set of version rows mention, read once.
	 * @param list<array<string,mixed>> $rows
	 * @return array<int,string>
	 */
	private static function version_users( array $rows ): array {
		$ids = array();
		foreach ( $rows as $row ) {
			$ids[] = $row['written_by'] ?? null;
			$ids[] = $row['accepted_by'] ?? null;
			$ids[] = $row['published_by'] ?? null;
			$check = is_string( $row['machine_check'] ?? null ) ? json_decode( (string) $row['machine_check'], true ) : null;
			if ( is_array( $check ) ) {
				$ids[] = is_array( $check['by'] ?? null ) ? ( $check['by']['id'] ?? null ) : ( $check['by'] ?? null );
			}
		}
		return Free_Library_Translation_Review_Provider::user_names( $ids );
	}

	/**
	 * `GET translation-review/items/{ref}/history` (review-v1.md section 7.5).
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function route_history( $request ) {
		$found = self::history_item( $request, Free_Library_Translation_Review_Provider::param( $request, 'language' ) );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		list( $language, $parsed, $resolved ) = $found;
		$service = Free_Library_Translation_Review_Provider::service();
		$rows = $service->list_versions( $parsed['id'], Free_Library_Translation_Review_Provider::db_tag( $language ), 50 );
		if ( is_wp_error( $rows ) ) {
			return Free_Library_Translation_Review_Intents::map_error( $rows, array( 'ref' => Free_Library_Translation_Review_Provider::ref_of( $parsed['kind'], $parsed['id'] ), 'language' => $language, 'sent' => array(), 'english' => array() ) );
		}
		$users = self::version_users( $rows );
		$live_id = null !== $resolved['loc'] ? (int) ( $resolved['loc']['published_version_id'] ?? 0 ) : 0;
		$projected = null !== $resolved['loc'] && 'lms' === (string) ( $resolved['loc']['managed_by'] ?? '' );
		$versions = array();
		foreach ( $rows as $row ) {
			$versions[] = self::version_shape( $row, $users, $live_id, $projected );
		}
		return rest_ensure_response(
			array(
				'contract' => Free_Library_Translation_Review_Provider::VERSION,
				'versions' => $versions,
			)
		);
	}

	/**
	 * `GET translation-review/items/{ref}/history/{id}` (review-v1.md section 7.5).
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function route_version( $request ) {
		$found = self::history_item( $request, Free_Library_Translation_Review_Provider::param( $request, 'language' ) );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		list( $language, $parsed, $resolved ) = $found;
		$service = Free_Library_Translation_Review_Provider::service();
		$row = $service->get_version( $parsed['id'], Free_Library_Translation_Review_Provider::db_tag( $language ), (int) Free_Library_Translation_Review_Provider::param( $request, 'version' ) );
		if ( is_wp_error( $row ) ) {
			return Free_Library_Translation_Review_Intents::map_error( $row, array( 'ref' => Free_Library_Translation_Review_Provider::ref_of( $parsed['kind'], $parsed['id'] ), 'language' => $language, 'sent' => array(), 'english' => array() ) );
		}
		if ( null === $row ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_not_found', __( 'There is no such version.', 'free-library' ) );
		}
		$users = self::version_users( array( $row ) );
		$live_id = null !== $resolved['loc'] ? (int) ( $resolved['loc']['published_version_id'] ?? 0 ) : 0;
		$projected = null !== $resolved['loc'] && 'lms' === (string) ( $resolved['loc']['managed_by'] ?? '' );
		$passages = array();
		foreach ( self::english_passages( $resolved['item'] ) as $key => $english ) {
			$passages[] = array(
				'key'    => $key,
				'label'  => $english['label'],
				'format' => $english['format'],
				'text'   => (string) ( $row[ $key ] ?? '' ),
			);
		}
		return rest_ensure_response(
			array(
				'contract' => Free_Library_Translation_Review_Provider::VERSION,
				'version'  => array_merge( self::version_shape( $row, $users, $live_id, $projected ), array( 'passages' => $passages ) ),
			)
		);
	}

	/**
	 * `POST translation-review/confirm` (review-v1.md section 7.7).
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function route_confirm( $request ) {
		$body = $request->get_json_params();
		// WordPress core returns null for a missing or non-JSON body, whatever the stub says.
		// @phpstan-ignore-next-line function.alreadyNarrowedType
		if ( ! is_array( $body ) || ( array() !== $body && array_is_list( $body ) ) || array() !== array_diff( array_keys( $body ), array( 'language', 'items' ) ) || ! isset( $body['items'] ) || ! is_array( $body['items'] ) || ! array_is_list( $body['items'] ) || count( $body['items'] ) < 1 || count( $body['items'] ) > 50 ) {
			return Free_Library_Translation_Review_Provider::invalid( array( 'items' ) );
		}
		$seen = array();
		foreach ( $body['items'] as $entry ) {
			if ( ! is_array( $entry ) || 2 !== count( $entry ) || ! is_string( $entry['ref'] ?? null ) || ! IARF_Translation_Review_V1::valid_ref( $entry['ref'] ) || ! is_int( $entry['revision'] ?? null ) || $entry['revision'] < 0 || isset( $seen[ $entry['ref'] ] ) ) {
				return Free_Library_Translation_Review_Provider::invalid( array( 'items' ) );
			}
			$seen[ $entry['ref'] ] = true;
		}
		$reader = Free_Library_Translation_Review_Provider::reader_of( $body['language'] ?? null );
		if ( is_wp_error( $reader ) ) {
			return $reader;
		}
		list( $language, $access ) = $reader;
		$person = Free_Library_Translation_Review_Provider::is_person();
		if ( ! $person && ! Free_Library_Translation_Review_Provider::is_staff() ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_requires_person', __( 'Do this from your signed-in browser, not through another credential.', 'free-library' ) );
		}
		$results = array();
		foreach ( $body['items'] as $entry ) {
			$outcome = self::confirm_one( (string) $entry['ref'], $language, $access, (int) $entry['revision'], $person );
			$results[] = is_wp_error( $outcome )
				? array(
					'ref'   => $entry['ref'],
					'error' => array(
						'code'    => (string) $outcome->get_error_code(),
						'message' => $outcome->get_error_message(),
					),
				)
				: array(
					'ref'    => $entry['ref'],
					'result' => 'confirmed',
				);
		}
		return rest_ensure_response(
			array(
				'contract'  => Free_Library_Translation_Review_Provider::VERSION,
				'language'  => $language,
				'results'   => $results,
			)
		);
	}

	/**
	 * One "Looks right": `mark_reviewed` on the item as it is now.
	 * @param array<string,mixed> $access
	 * @return bool|WP_Error
	 */
	private static function confirm_one( string $ref, string $language, array $access, int $revision, bool $person ) {
		$parsed = Free_Library_Translation_Review_Provider::parse_ref( $ref );
		if ( null === $parsed ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_not_found', __( 'There is no such item.', 'free-library' ) );
		}
		$resolved = self::resolve_item( $parsed, $language );
		if ( is_wp_error( $resolved ) ) {
			return $resolved;
		}
		if ( ! Free_Library_Translation_Review_Provider::covered( $access, $parsed['kind'], $parsed['id'], Free_Library_Translation_Review_Queue::within_refs_of( $resolved['within'] ) ) ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_not_found', __( 'There is no such item.', 'free-library' ) );
		}
		$context = array(
			'ref'      => $ref,
			'kind'     => $parsed['kind'],
			'language' => $language,
			'sent'     => array(),
		);
		if ( 'course_item' === $parsed['kind'] ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_forbidden', __( 'Course items are reviewed in the course workspace.', 'free-library' ) );
		}
		$denied = Free_Library_Translation_Review_Intents::gate( 'mark_reviewed', 'person', $parsed, $language, $person, $resolved['loc'], $resolved['within'] );
		if ( true !== $denied ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_forbidden' === $denied ? 'review_forbidden' : 'review_requires_person', __( 'You may not do this.', 'free-library' ) );
		}
		$facts = Free_Library_Translation_Review_Queue::facts( $resolved['item'], $resolved['loc'], $resolved['version'] );
		$current_revision = null !== $resolved['loc'] ? (int) $resolved['loc']['content_revision'] : 0;
		if ( $revision !== $current_revision ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_conflict', __( 'This was changed by someone else since you opened it.', 'free-library' ) );
		}
		if ( ! $facts['live'] || 'review' === $facts['mode'] || $facts['source_changed'] || $facts['has_draft'] || $facts['submitted'] ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_state_invalid', __( 'This text cannot be confirmed as it is.', 'free-library' ) );
		}
		$service = Free_Library_Translation_Review_Provider::service();
		$result = $service->mark_live_reviewed( $parsed['id'], Free_Library_Translation_Review_Provider::db_tag( $language ), $current_revision, (int) get_current_user_id(), $person ? 'person' : 'agent' );
		if ( is_wp_error( $result ) ) {
			$mapped = Free_Library_Translation_Review_Intents::map_error( $result, $context );
			return Free_Library_Translation_Review_Provider::fail( (string) $mapped->get_error_code(), $mapped->get_error_message() );
		}
		$built = self::build_item( $ref, $language, array( 'passages' => 'none' ) );
		if ( is_array( $built ) ) {
			Free_Library_Translation_Review_Intents::announce( $built, 'confirmed', '', 'person', $person ? 'person' : 'agent' );
		}
		return true;
	}
}
