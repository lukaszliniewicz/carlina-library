<?php
/**
 * Free Library translation review: reader suggestion routes and presentation.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Reader suggestion routes and presentation */
final class Free_Library_Translation_Review_Suggestions {
	/** The readers' suggestions table name. */
	public static function suggestions_table(): string {
		$table = Free_Library_Database::instance()->get_table_name( 'item_localization_suggestions' );
		if ( is_string( $table ) && '' !== $table ) {
			return $table;
		}
		$db = Free_Library_Translation_Review_Provider::db();
		return (string) ( $db->prefix ?? '' ) . 'free_library_item_localization_suggestions';
	}

	/**
	 * Whether a language is launched for public pages: the language-prefixed
	 * equivalents' launch set, by full tag or primary subtag.
	 * @param string $tag Canonical language tag.
	 */
	private static function language_launched( string $tag ): bool {
		if ( ! class_exists( 'Free_Library_Public_Equivalents', false ) ) {
			return false;
		}
		$launch = (array) Free_Library_Public_Equivalents::launch_set();
		return in_array( $tag, $launch, true ) || in_array( (string) strtok( $tag, '-' ), $launch, true );
	}

	/**
	 * The language a suggestion read or creation names: required, served by
	 * the Library, and never the English, which is `review_forbidden` here
	 * (section 7.6, rule 2) rather than the `review_language_unknown` a queue
	 * read gives it. A served language the Library has not launched for
	 * public pages answers as an unknown one to a caller with no role in it,
	 * so a pre-launch language cannot be probed.
	 *
	 * @param mixed $value Value of the `language` parameter.
	 * @return string|WP_Error
	 */
	private static function suggestion_target_language( $value ) {
		if ( ! is_string( $value ) || '' === $value ) {
			return Free_Library_Translation_Review_Provider::invalid( array( 'language' ) );
		}
		Free_Library_Translation_Review_Provider::load_helper();
		$tag = class_exists( 'IARF_Translation_Review_V1', false ) ? IARF_Translation_Review_V1::normalize_language( $value ) : null;
		if ( null === $tag || ! in_array( $tag, Free_Library_Translation_Review_Access::served_languages(), true ) ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_language_unknown', __( 'The Library does not serve that language.', 'free-library' ) );
		}
		if ( 'en' === strtok( $tag, '-' ) ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_forbidden', __( 'Suggestions are not made on the English.', 'free-library' ) );
		}
		if ( ! self::language_launched( $tag ) && null === Free_Library_Translation_Review_Access::access( (int) get_current_user_id(), $tag ) ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_language_unknown', __( 'The Library does not serve that language.', 'free-library' ) );
		}
		return $tag;
	}

	/**
	 * The language a suggestions list names. Unlike creation and the
	 * passages read, a list may name the English (it holds none, by the
	 * creation rule) and follows the same unlaunched rule as creation.
	 *
	 * @param mixed $value Value of the `language` parameter.
	 * @return string|WP_Error
	 */
	private static function suggestion_list_language( $value ) {
		if ( ! is_string( $value ) || '' === $value ) {
			return Free_Library_Translation_Review_Provider::invalid( array( 'language' ) );
		}
		Free_Library_Translation_Review_Provider::load_helper();
		$tag = class_exists( 'IARF_Translation_Review_V1', false ) ? IARF_Translation_Review_V1::normalize_language( $value ) : null;
		if ( null === $tag || ! in_array( $tag, Free_Library_Translation_Review_Access::served_languages(), true ) ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_language_unknown', __( 'The Library does not serve that language.', 'free-library' ) );
		}
		if ( ! self::language_launched( $tag ) && null === Free_Library_Translation_Review_Access::access( (int) get_current_user_id(), $tag ) ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_language_unknown', __( 'The Library does not serve that language.', 'free-library' ) );
		}
		return $tag;
	}

	/**
	 * Resolve a ref under the suggestion rule (section 7.6, rule 1).
	 *
	 * "May read the public item" here is the public rule every staff-side
	 * read uses: `item_visible()`, the anonymous-public decision, on a
	 * published item of the `item` kind with the target language served
	 * and different from the item's own. A private or members-only item
	 * therefore answers like an unknown ref even to a caller who can read
	 * it as a member, so a suggestion can never land where no editor can
	 * list or decide it. Anything not public, an unknown ref included, is
	 * `review_not_found`, so nothing reveals whether it exists. A
	 * `course_item` ref is a `link` kind and is `review_forbidden` for
	 * creation and the passages read; listing may still name one, as a
	 * caller may list their own (of which there can be none). The item's
	 * own language is `review_forbidden` for creation and the passages
	 * read, and not found for listing.
	 *
	 * @param string $ref         Ref.
	 * @param string $language    Canonical language.
	 * @param bool   $for_creation Whether this is creation or the passages
	 *                             read (true), or listing (false).
	 * @return array{kind:string,id:int,item:array<string,mixed>,loc:array<string,mixed>|null}|WP_Error
	 */
	private static function suggestion_item( string $ref, string $language, bool $for_creation = true ) {
		$missing = Free_Library_Translation_Review_Provider::fail( 'review_not_found', __( 'There is no such item.', 'free-library' ) );
		$parsed = Free_Library_Translation_Review_Provider::parse_ref( $ref );
		if ( null === $parsed ) {
			return $missing;
		}
		if ( $for_creation && 'course_item' === $parsed['kind'] ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_forbidden', __( 'Course items are reviewed in the course workspace.', 'free-library' ) );
		}
		$service = Free_Library_Translation_Review_Provider::service();
		$item = $service->get_item_row( $parsed['id'] );
		if ( is_wp_error( $item ) ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_unavailable', __( 'Reviewing translations is not available here yet.', 'free-library' ) );
		}
		if ( ! is_array( $item ) ) {
			return $missing;
		}
		$kind = Free_Library_Translation_Review_Provider::kind_of_item( $item );
		if ( null === $kind || $kind !== $parsed['kind'] ) {
			return $missing;
		}
		if ( 'publish' !== (string) ( $item['status'] ?? '' ) ) {
			return $missing;
		}
		if ( ! Free_Library_Translation_Review_Queue::item_visible( $item ) ) {
			return $missing;
		}
		$db_tag = Free_Library_Translation_Review_Provider::db_tag( $language );
		if ( free_library_normalize_language_code( $item['language_code'] ?? '', 'und' ) === $db_tag ) {
			return $for_creation
				? Free_Library_Translation_Review_Provider::fail( 'review_forbidden', __( 'Suggestions are not made on the item\'s own language.', 'free-library' ) )
				: $missing;
		}
		$loc = $service->get_localization( $parsed['id'], $db_tag );
		if ( is_wp_error( $loc ) ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_unavailable', __( 'Reviewing translations is not available here yet.', 'free-library' ) );
		}
		return array(
			'kind' => $parsed['kind'],
			'id'   => $parsed['id'],
			'item' => $item,
			'loc'  => is_array( $loc ) ? $loc : null,
		);
	}

	/**
	 * Whether a localization row is live, and its live text of one passage.
	 * @param array<string,mixed>|null $loc Localization row.
	 */
	private static function localization_live( ?array $loc ): bool {
		return null !== $loc && (int) ( $loc['published_revision'] ?? 0 ) > 0;
	}

	/**
	 * The live text of one passage, or null where there is none.
	 * @param array<string,mixed>|null $loc Localization row.
	 */
	private static function live_text( ?array $loc, string $key ): ?string {
		if ( ! self::localization_live( $loc ) || null === $loc ) {
			return null;
		}
		$text = (string) ( $loc[ 'published_' . $key ] ?? '' );
		return '' === $text ? null : $text;
	}

	/**
	 * The live text's fingerprint for one passage: this owner's unit
	 * fingerprint (format and text), applied to the live text, or null
	 * where the passage has no live text.
	 */
	private static function live_fingerprint_for( string $format, ?string $live ): ?string {
		if ( null === $live ) {
			return null;
		}
		$json = function_exists( 'wp_json_encode' )
			? wp_json_encode( array( 'format' => $format, 'text' => $live ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES )
			: json_encode( array( 'format' => $format, 'text' => $live ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( ! is_string( $json ) ) {
			return null;
		}
		return hash( 'sha256', $json );
	}

	/**
	 * One passage in the shape the passages read gives (and a changed
	 * passage refusal returns): the English, the live text only, and both
	 * fingerprints.
	 *
	 * @param string                     $key     Passage key.
	 * @param array<string,mixed>        $english An `english_passages()` entry.
	 * @param array<string,mixed>|null   $loc     Localization row.
	 * @return array<string,mixed>
	 */
	private static function suggestion_passage_shape( string $key, array $english, ?array $loc ): array {
		$live = self::live_text( $loc, $key );
		return array(
			'key'              => $key,
			'label'            => (string) $english['label'],
			'context'          => null,
			'format'           => (string) $english['format'],
			'line_breaks'      => null,
			'english'          => (string) $english['source'],
			'text'             => $live,
			'fingerprint'      => (string) $english['fingerprint'],
			'live_fingerprint' => self::live_fingerprint_for( (string) $english['format'], $live ),
		);
	}

	/**
	 * A suggestion row in the contract's shape (review-v1.md section 7.6).
	 *
	 * @param array<string,mixed> $row           Row of the suggestions table.
	 * @param array<int,string>   $users         Display names.
	 * @param bool                $scrub_decided Whether the caller may not see
	 *                                           the decision (a reader who cannot
	 *                                           view the item in the workbench):
	 *                                           the state stays, the decided
	 *                                           fields read as null (section 7.6).
	 * @return array<string,mixed>
	 */
	private static function suggestion_shape( array $row, array $users, bool $scrub_decided = false ): array {
		$by_id = (int) ( $row['suggested_by'] ?? 0 );
		$by = Free_Library_Translation_Review_Provider::person( $by_id, $users ) ?? array(
			'id'   => max( 1, $by_id ),
			'name' => '',
		);
		$decided_id = (int) ( $row['decided_by'] ?? 0 );
		$open = 'open' === (string) ( $row['state'] ?? 'open' );
		$decided_by = null;
		if ( ! $scrub_decided && ! $open && $decided_id > 0 ) {
			$decided_by = Free_Library_Translation_Review_Provider::person( $decided_id, $users ) ?? array(
				'id'   => $decided_id,
				'name' => '',
			);
		}
		$kind = (string) ( $row['kind'] ?? 'item' );
		if ( ! isset( Free_Library_Translation_Review_Provider::KINDS[ $kind ] ) ) {
			$kind = 'item';
		}
		return array(
			'id'           => (int) $row['id'],
			'language'     => (string) $row['language_code'],
			'ref'          => Free_Library_Translation_Review_Provider::ref_of( $kind, (int) $row['item_id'] ),
			'kind'         => $kind,
			'key'          => (string) $row['passage_key'],
			'fingerprint'  => (string) $row['fingerprint'],
			'text'         => (string) ( $row['text'] ?? '' ),
			'note'         => (string) ( $row['note'] ?? '' ),
			'state'        => $open ? 'open' : ( 'applied' === (string) $row['state'] ? 'applied' : 'declined' ),
			'by'           => $by,
			'by_via'       => 'agent' === (string) ( $row['by_via'] ?? '' ) ? 'agent' : 'person',
			'at'           => Free_Library_Translation_Review_Provider::required_time( $row['created_at'] ?? null ),
			'decided_by'   => $decided_by,
			'decided_via'  => null !== $decided_by ? ( 'agent' === (string) ( $row['decided_via'] ?? '' ) ? 'agent' : 'person' ) : null,
			'decided_at'   => $open || null === $decided_by ? null : Free_Library_Translation_Review_Provider::required_time( $row['decided_at'] ?? null, $row['created_at'] ?? null ),
			'decided_note' => $open || $scrub_decided ? null : (string) ( $row['decided_note'] ?? '' ),
			'base_text'    => isset( $row['base_text'] ) && is_string( $row['base_text'] ) ? $row['base_text'] : null,
		);
	}

	/**
	 * Suggestion rows shaped against a display-name map already read.
	 *
	 * @param list<array<string,mixed>> $rows  Rows of the suggestions table.
	 * @param array<int,string>         $users Display names.
	 * @param bool                      $scrub_decided Whether decisions are hidden from the caller.
	 * @return list<array<string,mixed>>
	 */
	public static function suggestion_shapes( array $rows, array $users, bool $scrub_decided = false ): array {
		$out = array();
		foreach ( $rows as $row ) {
			$out[] = self::suggestion_shape( (array) $row, $users, $scrub_decided );
		}
		return $out;
	}

	/**
	 * Suggestion rows shaped, with their people read in one query.
	 *
	 * @param list<array<string,mixed>> $rows          Rows of the suggestions table.
	 * @param bool                      $scrub_decided Whether decisions are hidden from the caller.
	 * @return list<array<string,mixed>>
	 */
	private static function suggestion_shapes_for_rows( array $rows, bool $scrub_decided = false ): array {
		$ids = array();
		foreach ( $rows as $row ) {
			$ids[] = $row['suggested_by'] ?? null;
			if ( ! $scrub_decided ) {
				$ids[] = $row['decided_by'] ?? null;
			}
		}
		return self::suggestion_shapes( $rows, Free_Library_Translation_Review_Provider::user_names( $ids ), $scrub_decided );
	}

	/**
	 * The open suggestions of one item in one language, oldest first, at
	 * most 100 of them: the item read embeds a page of them, while
	 * `open_suggestion_count()` and the queue counts stay true.
	 *
	 * @param int    $id     Item identifier.
	 * @param string $db_tag Language tag as stored.
	 * @return list<array<string,mixed>>|WP_Error Rows or an unavailable read.
	 */
	public static function open_suggestions( int $id, string $db_tag ) {
		$db = Free_Library_Translation_Review_Provider::db();
		if ( ! method_exists( $db, 'get_results' ) || ! method_exists( $db, 'prepare' ) ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Plugin-owned table name as an identifier placeholder; every value remains typed.
		$rows = $db->get_results( $db->prepare( "SELECT * FROM %i WHERE item_id = %d AND language_code = %s AND state = 'open' ORDER BY created_at ASC, id ASC LIMIT 100", self::suggestions_table(), $id, $db_tag ), ARRAY_A );
		if ( ! is_array( $rows ) || '' !== (string) ( $db->last_error ?? '' ) ) {
			return new WP_Error( 'review_unavailable', __( 'The suggestions could not be read.', 'free-library' ), array( 'status' => 503 ) );
		}
		return $rows;
	}

	/**
	 * How many open suggestions an item has in one language, uncapped.
	 * @param int    $id     Item identifier.
	 * @param string $db_tag Language tag as stored.
	 * @return int|WP_Error
	 */
	public static function open_suggestion_count( int $id, string $db_tag ) {
		$db = Free_Library_Translation_Review_Provider::db();
		if ( ! method_exists( $db, 'get_var' ) || ! method_exists( $db, 'prepare' ) ) {
			return 0;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Plugin-owned table name as an identifier placeholder; every value remains typed.
		$count = $db->get_var( $db->prepare( "SELECT COUNT(*) FROM %i WHERE item_id = %d AND language_code = %s AND state = 'open'", self::suggestions_table(), $id, $db_tag ) );
		if ( ! is_numeric( $count ) || '' !== (string) ( $db->last_error ?? '' ) ) {
			return new WP_Error( 'review_unavailable', __( 'The suggestions could not be read.', 'free-library' ), array( 'status' => 503 ) );
		}
		return max( 0, (int) $count );
	}

	/**
	 * Open-suggestion counts for a bounded set of items in one language,
	 * in one grouped query.
	 *
	 * @param list<int> $ids    Item identifiers.
	 * @param string    $db_tag Language tag as stored.
	 * @return array<int,int>|WP_Error
	 */
	public static function suggestion_counts( array $ids, string $db_tag ) {
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ), static fn( $id ) => $id > 0 ) ) );
		if ( array() === $ids ) {
			return array();
		}
		$db = Free_Library_Translation_Review_Provider::db();
		if ( ! method_exists( $db, 'get_results' ) || ! method_exists( $db, 'prepare' ) ) {
			return array();
		}
		$placeholders = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The placeholder list is a fixed count of %d tokens; every value is prepared.
		$rows = $db->get_results( $db->prepare( "SELECT item_id, COUNT(*) AS suggestion_count FROM %i WHERE item_id IN ({$placeholders}) AND language_code = %s AND state = 'open' GROUP BY item_id", array_merge( array( self::suggestions_table() ), $ids, array( $db_tag ) ) ), ARRAY_A );
		if ( ! is_array( $rows ) || '' !== (string) ( $db->last_error ?? '' ) ) {
			return new WP_Error( 'review_unavailable', __( 'The suggestions could not be read.', 'free-library' ), array( 'status' => 503 ) );
		}
		$out = array();
		foreach ( $rows as $row ) {
			if ( is_array( $row ) ) {
				$out[ (int) ( $row['item_id'] ?? 0 ) ] = max( 0, (int) ( $row['suggestion_count'] ?? 0 ) );
			}
		}
		return $out;
	}

	/**
	 * One stored suggestion by id, or null.
	 * @param int $id Suggestion identifier.
	 * @return array<string,mixed>|WP_Error|null
	 */
	private static function suggestion_row( int $id ) {
		$db = Free_Library_Translation_Review_Provider::db();
		if ( ! method_exists( $db, 'get_row' ) || ! method_exists( $db, 'prepare' ) ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Plugin-owned table name as an identifier placeholder; every value remains typed.
		$row = $db->get_row( $db->prepare( 'SELECT * FROM %i WHERE id = %d', self::suggestions_table(), $id ), ARRAY_A );
		if ( '' !== (string) ( $db->last_error ?? '' ) ) {
			return new WP_Error( 'review_unavailable', __( 'The suggestions could not be read.', 'free-library' ), array( 'status' => 503 ) );
		}
		return is_array( $row ) ? $row : null;
	}

	/**
	 * The text of one passage as a saved passage holds it: trimmed, with
	 * runs of white space collapsed in a plain passage and the post markup
	 * rules applied to an html passage, as `save_localization()` applies
	 * them.
	 * @param string $format Passage format.
	 * @param string $text   Text.
	 */
	private static function normalized_suggestion_text( string $format, string $text ): string {
		$value = trim( str_replace( array( "\r\n", "\r" ), "\n", $text ) );
		if ( 'plain' === $format ) {
			$value = trim( (string) preg_replace( '/\s+/', ' ', $value ) );
		} elseif ( 'html' === $format && function_exists( 'wp_kses_post' ) ) {
			$value = wp_kses_post( $value );
		}
		return $value;
	}

	/**
	 * `GET translation-review/suggestions/passages` (review-v1.md section 7.6):
	 * every passage of an item a reader may read publicly, with the live
	 * text only.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function route_suggestion_passages( $request ) {
		$language = self::suggestion_target_language( Free_Library_Translation_Review_Provider::param( $request, 'language' ) );
		if ( is_wp_error( $language ) ) {
			return $language;
		}
		$ref = Free_Library_Translation_Review_Provider::param( $request, 'ref' );
		if ( ! is_string( $ref ) || '' === $ref ) {
			return Free_Library_Translation_Review_Provider::invalid( array( 'ref' ) );
		}
		$found = self::suggestion_item( $ref, $language );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		if ( ! self::localization_live( $found['loc'] ) ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_forbidden', __( 'There is no live translation in this language to suggest on.', 'free-library' ) );
		}
		$passages = array();
		foreach ( Free_Library_Translation_Review_Item_View::english_passages( $found['item'] ) as $key => $english ) {
			$passages[] = self::suggestion_passage_shape( (string) $key, $english, $found['loc'] );
		}
		return rest_ensure_response(
			array(
				'contract' => Free_Library_Translation_Review_Provider::VERSION,
				'ref'      => Free_Library_Translation_Review_Provider::ref_of( $found['kind'], $found['id'] ),
				'kind'     => $found['kind'],
				'title'    => self::live_text( $found['loc'], 'title' ),
				'language' => $language,
				'dir'      => Free_Library_Translation_Review_Provider::is_rtl( $language ) ? 'rtl' : 'ltr',
				'passages' => $passages,
			)
		);
	}

	/**
	 * `POST translation-review/suggestions` (review-v1.md section 7.6): a
	 * reader's suggestion, checked in the contract's order (signed in; the
	 * public rule; the key; both fingerprints; the text and the note; a
	 * duplicate; the limits; then create). A malformed body is the
	 * precondition no step can run without, as on the intent route.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function route_create_suggestion( $request ) {
		$body = $request->get_json_params();
		// WordPress core returns null for a missing or non-JSON body, whatever the stub says.
		// @phpstan-ignore-next-line function.alreadyNarrowedType
		if ( ! is_array( $body ) || ( array() !== $body && array_is_list( $body ) ) ) {
			return Free_Library_Translation_Review_Provider::invalid( array( 'body' ) );
		}
		$bad = array_values( array_map( 'strval', array_diff( array_keys( $body ), array( 'language', 'ref', 'key', 'fingerprint', 'live_fingerprint', 'text', 'note' ) ) ) );
		foreach ( array( 'language', 'ref', 'key', 'fingerprint', 'live_fingerprint', 'text' ) as $required ) {
			if ( ! array_key_exists( $required, $body ) ) {
				$bad[] = $required;
			}
		}
		foreach ( array( 'language', 'ref', 'key', 'fingerprint', 'text' ) as $name ) {
			if ( array_key_exists( $name, $body ) && ! is_string( $body[ $name ] ) ) {
				$bad[] = $name;
			}
		}
		if ( array_key_exists( 'live_fingerprint', $body ) && null !== $body['live_fingerprint'] && ! is_string( $body['live_fingerprint'] ) ) {
			$bad[] = 'live_fingerprint';
		}
		if ( array_key_exists( 'note', $body ) && ! is_string( $body['note'] ) ) {
			$bad[] = 'note';
		}
		if ( is_string( $body['key'] ?? null ) && 1 !== preg_match( '/^[A-Za-z0-9_.:-]{1,191}$/D', $body['key'] ) ) {
			$bad[] = 'key';
		}
		if ( is_string( $body['fingerprint'] ?? null ) && 1 !== preg_match( '/^[a-f0-9]{16,64}$/D', $body['fingerprint'] ) ) {
			$bad[] = 'fingerprint';
		}
		if ( is_string( $body['live_fingerprint'] ?? null ) && 1 !== preg_match( '/^[a-f0-9]{16,64}$/D', $body['live_fingerprint'] ) ) {
			$bad[] = 'live_fingerprint';
		}
		if ( array() !== $bad ) {
			return Free_Library_Translation_Review_Provider::invalid( array_values( array_unique( $bad ) ) );
		}

		// 1. Signed in is the permission callback's work. 2. The public rule.
		$language = self::suggestion_target_language( $body['language'] );
		if ( is_wp_error( $language ) ) {
			return $language;
		}
		$found = self::suggestion_item( (string) $body['ref'], $language );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		if ( ! self::localization_live( $found['loc'] ) ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_forbidden', __( 'There is no live translation in this language to suggest on.', 'free-library' ) );
		}
		// A person's act (section 3.6): staff through an agent may create
		// one, recorded as such; anyone else through an agent is refused.
		// It comes after the public rule, so an agent learns nothing an
		// unseen item hides.
		$user = (int) get_current_user_id();
		$person = Free_Library_Translation_Review_Provider::is_person();
		if ( ! $person && ! Free_Library_Translation_Review_Provider::is_staff( $user ) ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_requires_person', __( 'Do this from your signed-in browser, not through another credential.', 'free-library' ) );
		}

		// 3. The key.
		$english = Free_Library_Translation_Review_Item_View::english_passages( $found['item'] );
		$key = (string) $body['key'];
		if ( ! isset( $english[ $key ] ) ) {
			return Free_Library_Translation_Review_Provider::fail(
				'review_passages_invalid',
				__( 'Some passages cannot be accepted.', 'free-library' ),
				array(
					'passages' => array(
						array(
							'key'    => $key,
							'reason' => 'unknown_passage',
							'text'   => (string) $body['text'],
							'placed' => null,
						),
					),
				)
			);
		}
		$passage = $english[ $key ];
		$live = self::live_text( $found['loc'], $key );

		// 4. Both fingerprints, recomputed here and never trusted from the
		// client. The publish-versus-send race: if an editor publishes
		// after the reader read the passages, the live fingerprint no
		// longer matches and this refuses with the new passage, so "Use
		// this" cannot undo that publication. If they publish after
		// creation instead, `base_text` still holds the live text the
		// suggestion was made against.
		$current_live = self::live_fingerprint_for( (string) $passage['format'], $live );
		$live_matches = ( null === $current_live && null === $body['live_fingerprint'] )
			|| ( is_string( $current_live ) && is_string( $body['live_fingerprint'] ) && hash_equals( $current_live, $body['live_fingerprint'] ) );
		if ( ! hash_equals( (string) $passage['fingerprint'], (string) $body['fingerprint'] ) || ! $live_matches ) {
			return Free_Library_Translation_Review_Provider::fail(
				'review_passage_changed',
				__( 'This passage changed since you read it.', 'free-library' ),
				array( 'passage' => self::suggestion_passage_shape( $key, $passage, $found['loc'] ) )
			);
		}

		// 5. The text, exactly as a saved passage is judged, and the note.
		// On a suggestion refusal the passage is placed nowhere: the key
		// names it, and the text is kept beside the passage it was typed for.
		$refused = static function ( string $reason ) use ( $body, $key ): WP_Error {
			return Free_Library_Translation_Review_Provider::fail(
				'review_passages_invalid',
				__( 'Some passages cannot be accepted.', 'free-library' ),
				array(
					'passages' => array(
						array(
							'key'    => $key,
							'reason' => $reason,
							'text'   => (string) $body['text'],
							'placed' => null,
						),
					),
				)
			);
		};
		$note = isset( $body['note'] ) && is_string( $body['note'] ) ? $body['note'] : '';
		// Over about 40 KB is refused before the passage validation runs,
		// so a huge body costs nothing beyond measuring it.
		if ( strlen( (string) $body['text'] ) > 40960 ) {
			return $refused( 'too_long' );
		}
		if ( strlen( $note ) > 40960 ) {
			return Free_Library_Translation_Review_Provider::invalid( array( 'note' ) );
		}
		$reason = Free_Library_Translation_Review_Intents::text_reason( (string) $passage['format'], (string) $passage['source'], (string) $body['text'], $key );
		if ( null !== $reason ) {
			return $refused( $reason );
		}
		$normalized = self::normalized_suggestion_text( (string) $passage['format'], (string) $body['text'] );
		if ( Free_Library_Translation_Review_Provider::codepoints( (string) $body['text'] ) > 10000 || Free_Library_Translation_Review_Provider::codepoints( $normalized ) > 10000 ) {
			return $refused( 'too_long' );
		}
		if ( null !== $live && self::normalized_suggestion_text( (string) $passage['format'], $live ) === $normalized ) {
			return $refused( 'same_as_live' );
		}
		if ( 1 !== preg_match( '//u', $note ) || Free_Library_Translation_Review_Provider::codepoints( $note ) > 2000 ) {
			return Free_Library_Translation_Review_Provider::invalid( array( 'note' ) );
		}

		// 6 to 8 under a per-person lock: without it, two sends from the
		// same person could both pass the duplicate check and the limits
		// before either inserts. A lock that cannot be had in five seconds
		// is answered as the rate limit is.
		$db = Free_Library_Translation_Review_Provider::db();
		// Named locks are server-wide, so the name carries this site's table
		// prefix: two sites on one MySQL server must not serialise each other.
		$lock_name = (string) ( $db->prefix ?? '' ) . 'free_library_suggest_' . $user;
		$locked = method_exists( $db, 'get_var' ) && method_exists( $db, 'prepare' )
			? (int) $db->get_var( $db->prepare( 'SELECT GET_LOCK(%s, 5)', $lock_name ) )
			: 0;
		if ( 1 !== $locked ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_rate_limited', __( 'You have made too many suggestions this hour.', 'free-library' ) );
		}
		try {
			return self::store_suggestion( $user, $person, $found, $language, $key, $normalized, $note, $live, (string) $passage['fingerprint'] );
		} finally {
			$db->get_var( $db->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- A lock release by name.
		}
	}

	/**
	 * Steps 6 to 8 of creation (duplicate, limits, insert), run under the
	 * per-person lock the caller holds, so the checks and the insert
	 * cannot race another request from the same person.
	 *
	 * @param int                             $user        The person.
	 * @param bool                            $person      Whether the request is a person's.
	 * @param array<string,mixed>             $found       The resolved item.
	 * @param string                          $language    Language.
	 * @param string                          $key         Passage key.
	 * @param string                          $normalized  The normalised text.
	 * @param string                          $note        The note, or ''.
	 * @param string|null                     $live        The live text, or null.
	 * @param string                          $fingerprint The English fingerprint, current.
	 * @return WP_REST_Response|WP_Error
	 */
	private static function store_suggestion( int $user, bool $person, array $found, string $language, string $key, string $normalized, string $note, ?string $live, string $fingerprint ) {
		$db = Free_Library_Translation_Review_Provider::db();
		$db_tag = Free_Library_Translation_Review_Provider::db_tag( $language );
		$table = self::suggestions_table();

		// 6. A duplicate: the same person, the same passage, the same
		// normalised text while an earlier suggestion of theirs is open.
		// One indexed lookup on the hash of the normalised text.
		$text_hash = hash( 'sha256', $normalized );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Plugin-owned table name as an identifier placeholder; every value remains typed.
		$existing = $db->get_row( $db->prepare( "SELECT * FROM %i WHERE suggested_by = %d AND item_id = %d AND language_code = %s AND passage_key = %s AND state = 'open' AND text_hash = %s ORDER BY created_at ASC, id ASC LIMIT 1", $table, $user, $found['id'], $db_tag, $key, $text_hash ), ARRAY_A );
		if ( is_array( $existing ) ) {
			$response = rest_ensure_response(
				array(
					'contract'   => 1,
					'suggestion' => self::suggestion_shape( $existing, Free_Library_Translation_Review_Provider::user_names( array( $existing['suggested_by'] ?? null ) ) ),
				)
			);
			$response->set_status( 200 );
			return $response;
		}

		// 7. The limits: at most five open suggestions of one person on one
		// passage, and 20 creations per person per owner in a rolling hour,
		// counted from this owner's own suggestions table.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Plugin-owned table name as an identifier placeholder; every value remains typed.
		$open_on_passage = (int) $db->get_var( $db->prepare( "SELECT COUNT(*) FROM %i WHERE suggested_by = %d AND item_id = %d AND language_code = %s AND passage_key = %s AND state = 'open'", $table, $user, $found['id'], $db_tag, $key ) );
		if ( $open_on_passage >= 5 ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_rate_limited', __( 'You already have five open suggestions on this passage.', 'free-library' ) );
		}
		$since = gmdate( 'Y-m-d H:i:s', time() - 3600 );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Plugin-owned table name as an identifier placeholder; every value remains typed.
		$made = (int) $db->get_var( $db->prepare( "SELECT COUNT(*) FROM %i WHERE suggested_by = %d AND created_at > %s", $table, $user, $since ) );
		if ( $made >= 20 ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_rate_limited', __( 'You have made too many suggestions this hour.', 'free-library' ) );
		}

		// 8. Create it, keeping the live text it was made against.
		$now = gmdate( 'Y-m-d H:i:s' );
		$inserted = $db->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Plugin-owned table; the row is prepared by wpdb.
			$table,
			array(
				'item_id'       => (int) $found['id'],
				'kind'          => (string) $found['kind'],
				'language_code' => $db_tag,
				'passage_key'   => $key,
				'fingerprint'   => $fingerprint,
				'text'          => $normalized,
				'text_hash'     => $text_hash,
				'note'          => $note,
				'state'         => 'open',
				'base_text'     => $live,
				'suggested_by'  => $user,
				'by_via'        => $person ? 'person' : 'agent',
				'created_at'    => $now,
			)
		);
		if ( false === $inserted ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_unavailable', __( 'This suggestion could not be stored.', 'free-library' ) );
		}
		$stored = self::suggestion_row( (int) ( $db->insert_id ?? 0 ) );
		if ( is_wp_error( $stored ) ) {
			return $stored;
		}
		if ( null === $stored ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_unavailable', __( 'This suggestion could not be stored.', 'free-library' ) );
		}
		$response = rest_ensure_response(
			array(
				'contract'   => 1,
				'suggestion' => self::suggestion_shape( $stored, Free_Library_Translation_Review_Provider::user_names( array( $user ) ) ),
			)
		);
		$response->set_status( 201 );
		return $response;
	}

	/**
	 * `GET translation-review/suggestions` (review-v1.md section 7.6): one state
	 * at a time, oldest first. With a ref, a caller who may view the item
	 * sees all its suggestions in that state and anyone else only their
	 * own; without one, the caller's scope in the language, so a reader
	 * with no role sees only their own.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function route_suggestions( $request ) {
		$language = self::suggestion_list_language( Free_Library_Translation_Review_Provider::param( $request, 'language' ) );
		if ( is_wp_error( $language ) ) {
			return $language;
		}
		$state = 'open';
		$page = 1;
		$per_page = 20;
		$invalid = array();
		$given = Free_Library_Translation_Review_Provider::param( $request, 'state' );
		if ( null !== $given ) {
			if ( is_string( $given ) && in_array( $given, array( 'open', 'applied', 'declined' ), true ) ) {
				$state = $given;
			} else {
				$invalid[] = 'state';
			}
		}
		foreach ( array( 'page' => array( 1, PHP_INT_MAX ), 'per_page' => array( 1, 50 ) ) as $name => $range ) {
			$value = Free_Library_Translation_Review_Provider::param( $request, $name );
			if ( null === $value ) {
				continue;
			}
			if ( ( is_int( $value ) || ( is_string( $value ) && 1 === preg_match( '/^[0-9]{1,9}$/D', $value ) ) ) && (int) $value >= $range[0] && (int) $value <= $range[1] ) {
				if ( 'page' === $name ) {
					$page = (int) $value;
				} else {
					$per_page = (int) $value;
				}
			} else {
				$invalid[] = $name;
			}
		}
		$ref = Free_Library_Translation_Review_Provider::param( $request, 'ref' );
		if ( null !== $ref && '' !== $ref && ! is_string( $ref ) ) {
			$invalid[] = 'ref';
		}
		if ( array() !== $invalid ) {
			return Free_Library_Translation_Review_Provider::invalid( $invalid );
		}

		$user = (int) get_current_user_id();
		$db = Free_Library_Translation_Review_Provider::db();
		$db_tag = Free_Library_Translation_Review_Provider::db_tag( $language );
		$table = self::suggestions_table();
		$where = array(
			'sg.language_code = %s',
			'sg.state = %s',
		);
		$args_list = array( $table, $db_tag, $state );
		$join = '';
		// A caller who may not view the item in the workbench gets no reply
		// to their suggestions: the state stays, the decision fields are scrubbed.
		$scrub_decided = false;
		if ( is_string( $ref ) && '' !== $ref ) {
			$access = Free_Library_Translation_Review_Access::access( $user, $language );
			$parsed = Free_Library_Translation_Review_Provider::parse_ref( $ref );
			$view = null;
			if ( null !== $access && null !== $parsed ) {
				$resolved = Free_Library_Translation_Review_Item_View::resolve_item( $parsed, $language );
				if ( is_array( $resolved ) && Free_Library_Translation_Review_Provider::covered( $access, $parsed['kind'], $parsed['id'], Free_Library_Translation_Review_Queue::within_refs_of( $resolved['within'] ) ) ) {
					$view = $parsed;
				}
			}
			if ( null !== $view ) {
				$where[] = 'sg.item_id = %d AND sg.kind = %s';
				$args_list[] = $view['id'];
				$args_list[] = $view['kind'];
			} else {
				$public = self::suggestion_item( $ref, $language, false );
				if ( is_wp_error( $public ) ) {
					return Free_Library_Translation_Review_Provider::fail( 'review_not_found', __( 'There is no such item.', 'free-library' ) );
				}
				$scrub_decided = true;
				$where[] = 'sg.item_id = %d AND sg.kind = %s AND sg.suggested_by = %d';
				$args_list[] = $public['id'];
				$args_list[] = $public['kind'];
				$args_list[] = $user;
			}
		} else {
			$access = Free_Library_Translation_Review_Access::access( $user, $language );
			if ( null === $access ) {
				$scrub_decided = true;
				$where[] = 'sg.suggested_by = %d';
				$args_list[] = $user;
			} else {
				$database = Free_Library_Database::instance();
				$items_table = $database->get_table_name( 'items' );
				// The scope placeholders follow the language and state in
				// the statement; the join's table comes before them.
				array_splice( $args_list, 1, 0, array( $items_table ) );
				$join = " JOIN %i i ON i.id = sg.item_id";
				$catalogue = function_exists( 'get_option' ) ? (string) get_option( 'free_library_catalogue_visibility', 'public' ) : 'public';
				$where[] = "i.status = 'publish'";
				$where[] = "COALESCE(i.visibility, 'public') <> 'private'";
				$where[] = 'members_only' === $catalogue
					? "COALESCE(i.access_level, 'default') IN ('public', 'public_view_private_access')"
					: "COALESCE(i.access_level, 'default') <> 'members_only'";
				$access_sql = Free_Library_Translation_Review_Queue::access_predicate( $access );
				if ( is_wp_error( $access_sql ) ) {
					return $access_sql;
				}
				$where[] = $access_sql;
				if ( str_contains( $access_sql, '%i' ) ) {
					$args_list[] = $database->get_table_name( 'collection_relationships' );
				}
			}
		}
		$where_sql = implode( ' AND ', $where );
		$from_sql = "FROM %i sg{$join} WHERE {$where_sql}";
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Built from prepared parts over plugin-owned tables.
		$total = (int) $db->get_var( $db->prepare( "SELECT COUNT(*) {$from_sql}", $args_list ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Built from prepared parts over plugin-owned tables.
		$rows = $db->get_results( $db->prepare( "SELECT sg.* {$from_sql} ORDER BY sg.created_at ASC, sg.id ASC LIMIT %d OFFSET %d", array_merge( $args_list, array( $per_page, ( $page - 1 ) * $per_page ) ) ), ARRAY_A );
		return rest_ensure_response(
			array(
				'contract'    => 1,
				'page'        => $page,
				'per_page'    => $per_page,
				'total'       => $total,
				'suggestions' => self::suggestion_shapes_for_rows( is_array( $rows ) ? $rows : array(), $scrub_decided ),
			)
		);
	}

	/**
	 * `POST translation-review/suggestions/{id}` (review-v1.md section 7.6):
	 * decide one open suggestion, by whoever may publish or accept its
	 * item. The decision is one conditional update, so two deciders
	 * cannot both succeed.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function route_decide_suggestion( $request ) {
		$body = $request->get_json_params();
		// WordPress core returns null for a missing or non-JSON body, whatever the stub says.
		// @phpstan-ignore-next-line function.alreadyNarrowedType
		if ( ! is_array( $body ) || ( array() !== $body && array_is_list( $body ) ) ) {
			return Free_Library_Translation_Review_Provider::invalid( array( 'body' ) );
		}
		$bad = array_values( array_map( 'strval', array_diff( array_keys( $body ), array( 'state', 'note' ) ) ) );
		if ( ! isset( $body['state'] ) || ! is_string( $body['state'] ) ) {
			$bad[] = 'state';
		}
		if ( isset( $body['note'] ) && ! is_string( $body['note'] ) ) {
			$bad[] = 'note';
		}
		if ( array() !== $bad ) {
			return Free_Library_Translation_Review_Provider::invalid( array_values( array_unique( $bad ) ) );
		}

		$row = self::suggestion_row( (int) Free_Library_Translation_Review_Provider::param( $request, 'id' ) );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		if ( null === $row ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_not_found', __( 'There is no such suggestion.', 'free-library' ) );
		}
		$language = (string) $row['language_code'];
		// A stored tag is already canonical in the table; normalise for the
		// route layer, which answers in canonical tags.
		Free_Library_Translation_Review_Provider::load_helper();
		$canonical = class_exists( 'IARF_Translation_Review_V1', false ) ? IARF_Translation_Review_V1::normalize_language( $language ) : null;
		if ( null !== $canonical ) {
			$language = $canonical;
		}
		$kind = (string) $row['kind'];
		$id = (int) $row['item_id'];
		$ref = Free_Library_Translation_Review_Provider::ref_of( $kind, $id );
		$user = (int) get_current_user_id();
		$parsed = Free_Library_Translation_Review_Provider::parse_ref( $ref );
		$access = Free_Library_Translation_Review_Access::access( $user, $language );
		$resolved = null;
		if ( null !== $access && null !== $parsed ) {
			$candidate = Free_Library_Translation_Review_Item_View::resolve_item( $parsed, $language );
			if ( is_array( $candidate ) && Free_Library_Translation_Review_Provider::covered( $access, $parsed['kind'], $parsed['id'], Free_Library_Translation_Review_Queue::within_refs_of( $candidate['within'] ) ) ) {
				$resolved = $candidate;
			}
		}
		if ( null === $resolved || null === $parsed ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_not_found', __( 'There is no such suggestion.', 'free-library' ) );
		}

		$person = Free_Library_Translation_Review_Provider::is_person();
		$staff = Free_Library_Translation_Review_Provider::is_staff( $user );
		$item = Free_Library_Translation_Review_Intents::descriptor( $parsed, $language, $resolved['within'] );
		Free_Library_Translation_Review_Provider::load_helper();
		$allowed = static function ( string $action ) use ( $user, $item, $staff ): bool {
			return $staff || ( class_exists( 'IARF_Translation_Review_V1', false ) && true === IARF_Translation_Review_V1::can( $user, $action, $item ) );
		};
		$decidable = 'course_item' !== $kind && ( $allowed( 'publish' ) || $allowed( 'accept' ) );
		if ( ! $person && ! $staff ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_requires_person', __( 'Do this from your signed-in browser, not through another credential.', 'free-library' ) );
		}
		if ( ! $decidable ) {
			return Free_Library_Translation_Review_Intents::refuse_with(
				'review_forbidden',
				__( 'You may not decide suggestions on this item.', 'free-library' ),
				array(
					'ref'      => $ref,
					'language' => $language,
				)
			);
		}
		if ( ! in_array( $body['state'], array( 'applied', 'declined' ), true ) ) {
			return Free_Library_Translation_Review_Provider::invalid( array( 'state' ) );
		}
		$note = isset( $body['note'] ) && is_string( $body['note'] ) ? $body['note'] : '';
		if ( 1 !== preg_match( '//u', $note ) || Free_Library_Translation_Review_Provider::codepoints( $note ) > 2000 ) {
			return Free_Library_Translation_Review_Provider::invalid( array( 'note' ) );
		}

		$db = Free_Library_Translation_Review_Provider::db();
		$updated = $db->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Plugin-owned table; the state in the condition makes the decision conditional.
			self::suggestions_table(),
			array(
				'state'        => $body['state'],
				'decided_by'   => $user,
				'decided_via'  => $person ? 'person' : 'agent',
				'decided_at'   => gmdate( 'Y-m-d H:i:s' ),
				'decided_note' => $note,
			),
			array(
				'id'    => (int) $row['id'],
				'state' => 'open',
			)
		);
		if ( false === $updated ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_unavailable', __( 'This decision could not be stored.', 'free-library' ) );
		}
		$stored = self::suggestion_row( (int) $row['id'] );
		if ( is_wp_error( $stored ) ) {
			return $stored;
		}
		if ( null === $stored ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_not_found', __( 'There is no such suggestion.', 'free-library' ) );
		}
		if ( 0 === $updated ) {
			return Free_Library_Translation_Review_Provider::fail(
				'review_suggestion_decided',
				__( 'This suggestion has already been decided.', 'free-library' ),
				array( 'suggestion' => self::suggestion_shape( $stored, Free_Library_Translation_Review_Provider::user_names( array( $stored['suggested_by'] ?? null, $stored['decided_by'] ?? null ) ) ) )
			);
		}
		return rest_ensure_response(
			array(
				'contract'   => 1,
				'suggestion' => self::suggestion_shape( $stored, Free_Library_Translation_Review_Provider::user_names( array( $stored['suggested_by'] ?? null, $stored['decided_by'] ?? null ) ) ),
			)
		);
	}
}
