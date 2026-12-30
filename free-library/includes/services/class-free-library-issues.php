<?php
/**
 * New issues of a periodical: what they take over, which are there already,
 * and one repeatable command to add one (ADR-0206).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/core/class-free-library-own-works.php';

/**
 * Issues of periodicals.
 *
 * @phpstan-type IssueDefaults array{publisher:string,identifier_1:string,container_title:string,language_code:string,language_codes:list<string>,tags:list<string>,categories:list<int>,visibility:string,access_level:string,is_unlisted:bool}
 * @phpstan-type IssueSummary array{id:int,title:string,status:string,url:string,edit_url:?string}
 * @phpstan-type SameNumber array{total:int,issues:list<IssueSummary>}
 * @phpstan-type IssueInput array{date:string,volume:string,number:string,title:string,description:string,publisher:string,issn:string,language_code:string,status:string,version_id:int,allow_same_number:bool,dry_run:bool}
 */
class Free_Library_Issues {
	/** Where an issue records the command that made it. Never part of an answer. */
	const MARKER_KEY = 'issue_request';

	/** How many issues with the same number are listed. */
	const SAME_NUMBER_LIMIT = 5;

	/** Bytes a TEXT column holds. */
	const TEXT_BYTES = 65535;

	/** Longest text of each column an issue writes. */
	const LIMITS = array(
		'date'          => 255,
		'volume'        => 50,
		'number'        => 50,
		'title'         => self::TEXT_BYTES,
		'description'   => 1048576,
		'publisher'     => self::TEXT_BYTES,
		'issn'          => 50,
		'language_code' => 35,
	);

	/**
	 * The item writer.
	 *
	 * @var Free_Library_Item_Write_Service|null
	 */
	private $writer;

	/**
	 * Take the writer to use.
	 *
	 * @param Free_Library_Item_Write_Service|null $writer Writer, else the Library's own.
	 */
	public function __construct( $writer = null ) {
		$this->writer = $writer;
	}

	/**
	 * The periodical, where this person may add issues to it.
	 *
	 * @param int $id Item.
	 * @return object|WP_Error
	 */
	public function periodical( int $id ): object {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table( 'items' ), $id ) );
		if ( self::query_failed() ) {
			return self::read_failed();
		}
		$not_found = self::error( 'issue_periodical_not_found', __( 'There is no such periodical.', 'free-library' ), 404 );
		if ( ! is_object( $row ) || 'trash' === (string) $row->status ) {
			return $not_found;
		}
		$wrong_parent = self::error( 'issue_parent_not_periodical', __( 'This item does not take issues.', 'free-library' ), 409 );
		$ownership    = Free_Library_LMS_Projection_Classifier::classify( $row );
		if ( in_array( $ownership['kind'], array( 'owned', 'ambiguous' ), true ) ) {
			// Nobody edits a course's copy here, so only editors are told why.
			return free_library_is_editor_or_admin() ? $wrong_parent : $not_found;
		}
		if ( ! free_library_user_can_edit_item( $row ) ) {
			return $not_found;
		}

		$type = $wpdb->get_row( $wpdb->prepare( "SELECT t.slug, t.type_config FROM %i r INNER JOIN %i t ON t.term_id = r.term_id WHERE r.item_id = %d AND t.taxonomy = 'type' LIMIT 1", self::table( 'term_relationships' ), self::table( 'terms' ), $id ) );
		if ( self::query_failed() ) {
			return self::read_failed();
		}
		$config = is_object( $type ) ? json_decode( (string) $type->type_config, true ) : null;
		$takes  = is_object( $type ) && (
			'periodical' === $type->slug
			|| ( is_array( $config ) && in_array( Free_Library_Issue_Order::ISSUE_TYPE, (array) ( $config['allowed_child_types'] ?? array() ), true ) )
		);
		return $takes ? $row : $wrong_parent;
	}

	/**
	 * What a new issue takes over from its periodical.
	 *
	 * @param object $periodical Row from periodical().
	 * @return IssueDefaults
	 * @throws RuntimeException When the categories cannot be read.
	 */
	public function defaults( object $periodical ): array {
		global $wpdb;
		$fields = get_object_vars( $periodical );
		$text   = static fn( string $key ): string => Free_Library_Stored_Text::read( $fields[ $key ] ?? '' );

		$categories = $wpdb->get_col( $wpdb->prepare( "SELECT r.term_id FROM %i r INNER JOIN %i t ON t.term_id = r.term_id WHERE r.item_id = %d AND t.taxonomy = 'content_category' ORDER BY r.term_id", self::table( 'term_relationships' ), self::table( 'terms' ), (int) ( $fields['id'] ?? 0 ) ) );
		self::assert_read();

		$container = $text( 'container_title' );
		$access    = $text( 'access_level' );
		return array(
			'publisher'       => $text( 'publisher' ),
			'identifier_1'    => $text( 'identifier_1' ),
			'container_title' => '' !== $container ? $container : $text( 'title' ),
			'language_code'   => free_library_normalize_language_code( $fields['language_code'] ?? '', 'und' ),
			'language_codes'  => Free_Library_Bibliography_Service::language_codes_from_extra( $fields['extra_data'] ?? null ) ?? array(),
			'tags'            => array_values( array_filter( array_map( 'trim', explode( ',', $text( 'tags' ) ) ), static fn( string $tag ): bool => '' !== $tag ) ),
			'categories'      => array_values( array_map( 'intval', (array) $categories ) ),
			'visibility'      => '' !== $text( 'visibility' ) ? $text( 'visibility' ) : 'public',
			'access_level'    => '' !== $access ? $access : 'default',
			'is_unlisted'     => ! empty( $fields['is_unlisted'] ),
		);
	}

	/**
	 * Issues of the periodical that carry this volume, number and year.
	 *
	 * Where either side states no year, volume and number decide.
	 *
	 * @param object $periodical Row from periodical().
	 * @param string $volume     Volume.
	 * @param string $number     Issue number.
	 * @param string $date       Date as printed.
	 * @param int    $except     An issue to leave out.
	 * @return SameNumber
	 * @throws RuntimeException When the issues cannot be read.
	 */
	public function same_number( object $periodical, string $volume, string $number, string $date, int $except = 0 ): array {
		global $wpdb;
		$none  = array(
			'total'  => 0,
			'issues' => array(),
		);
		$asked = Free_Library_Issue_Number::key( $volume, $number, $date );
		if ( '' === $asked ) {
			return $none;
		}
		// One that a call left without its type is an issue too.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT i.* FROM %i i WHERE i.parent_id = %d AND i.status <> 'trash' AND ( i.extra_data LIKE %s OR EXISTS ( SELECT 1 FROM %i r INNER JOIN %i t ON t.term_id = r.term_id WHERE r.item_id = i.id AND t.taxonomy = 'type' AND t.slug = %s ) )", self::table( 'items' ), (int) ( get_object_vars( $periodical )['id'] ?? 0 ), '%' . $wpdb->esc_like( '"' . self::MARKER_KEY . '"' ) . '%', self::table( 'term_relationships' ), self::table( 'terms' ), Free_Library_Issue_Order::ISSUE_TYPE ) );
		self::assert_read();

		list( $asked_volume, $asked_number, $asked_year ) = explode( "\n", $asked );

		$same = array();
		foreach ( (array) $rows as $row ) {
			if ( ! is_object( $row ) ) {
				continue;
			}
			$key = Free_Library_Issue_Number::key( Free_Library_Stored_Text::read( $row->part_detail_1 ), Free_Library_Stored_Text::read( $row->part_detail_2 ), Free_Library_Stored_Text::read( $row->date_display ) );
			if ( (int) $row->id === $except || '' === $key ) {
				continue;
			}
			list( $row_volume, $row_number, $year ) = explode( "\n", $key );
			if ( $row_volume === $asked_volume && $row_number === $asked_number && ( $year === $asked_year || '' === $year || '' === $asked_year ) ) {
				$same[] = $row;
			}
		}
		// A private issue of somebody else is counted and not named, or not even counted where people keep works to themselves.
		$named = array_filter( $same, static fn( object $row ): bool => 'private' !== (string) $row->visibility || (int) $row->author_id === get_current_user_id() );
		return array(
			'total'  => count( Free_Library_Own_Works::are_kept() ? $named : $same ),
			'issues' => array_map( array( $this, 'summary' ), array_slice( Free_Library_Issue_Order::sort( $named ), 0, self::SAME_NUMBER_LIMIT ) ),
		);
	}

	/**
	 * A title such as "The Open Door, Vol. 2, No. 3".
	 *
	 * @param object $periodical Row from periodical().
	 * @param string $volume     Volume.
	 * @param string $number     Issue number.
	 * @return string Empty without volume and number.
	 * @throws RuntimeException When the settings of the issue type cannot be read.
	 */
	public function suggested_title( object $periodical, string $volume, string $number ): string {
		global $wpdb;
		$volume = trim( $volume );
		$number = trim( $number );
		if ( '' === $volume && '' === $number ) {
			return '';
		}
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT type_config FROM %i WHERE slug = %s AND taxonomy = 'type'", self::table( 'terms' ), Free_Library_Issue_Order::ISSUE_TYPE ) );
		self::assert_read();
		$config = json_decode( (string) $raw, true );

		$parts = array( Free_Library_Stored_Text::read( get_object_vars( $periodical )['title'] ?? '' ) );
		foreach ( array(
			array( $volume, 'part_detail_1', 'Vol.' ),
			array( $number, 'part_detail_2', 'No.' ),
		) as list( $value, $field, $fallback ) ) {
			if ( '' === $value ) {
				continue;
			}
			$label   = is_array( $config ) && is_string( $config['fields'][ $field ]['parent_label'] ?? null ) ? trim( $config['fields'][ $field ]['parent_label'] ) : '';
			$parts[] = self::has_own_word( $value ) ? $value : ( '' !== $label ? $label : $fallback ) . ' ' . $value;
		}
		return implode( ', ', $parts );
	}

	/**
	 * Add an issue once. The same key gives the same issue, and finishes it
	 * where an earlier call stopped half way.
	 *
	 * @param object              $periodical Row from periodical().
	 * @param array<string,mixed> $data       The issue, as the route takes it, without the key.
	 * @param string              $key        Chosen by the caller, 16 to 128 characters.
	 * @return array<string,mixed>|WP_Error
	 */
	public function create( object $periodical, array $data, string $key ): array|WP_Error {
		// As in the item form: who is no editor puts nothing below another item.
		if ( ! free_library_is_editor_or_admin() ) {
			return self::error( 'issue_forbidden', __( 'Only editors add issues to a periodical.', 'free-library' ), 403 );
		}
		if ( 1 !== preg_match( '/^[A-Za-z0-9._:-]{16,128}$/D', $key ) ) {
			return self::error( 'issue_key_invalid', __( 'Give a key of 16 to 128 letters, digits, dots, underscores, colons or hyphens.', 'free-library' ), 400 );
		}
		$input = self::admit( $data );
		if ( is_wp_error( $input ) ) {
			return $input;
		}
		$periodical_id = (int) ( get_object_vars( $periodical )['id'] ?? 0 );
		// Keyed with the site's salt and the person: the key itself is stored nowhere.
		$reference = hash_hmac( 'sha256', "free-library-issue\0" . get_current_user_id() . "\0" . $key, wp_salt( 'auth' ) );
		$request   = hash( 'sha256', (string) wp_json_encode( array( $input['volume'], $input['number'], $input['date'], $input['title'], $input['version_id'] ) ) );

		global $wpdb;
		// One at a time for each periodical, so that two calls cannot both find a number free.
		$lock = 'fl_issue_' . substr( hash_hmac( 'sha256', "free-library-issues\0" . $periodical_id, wp_salt( 'auth' ) ), 0, 48 );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $lock, 5 ) ) ) {
			return self::error( 'issue_busy', __( 'An issue is being added to this periodical. Try again in a moment.', 'free-library' ), 503 );
		}
		try {
			return $this->create_locked( $periodical, $input, $reference, $request );
		} catch ( RuntimeException $error ) {
			return self::read_failed();
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	/**
	 * Keep the record of the command over a save of the whole item.
	 *
	 * The editor never receives it, so it cannot send it back.
	 *
	 * @param mixed $previous Stored extra_data.
	 * @param mixed $prepared extra_data about to be stored.
	 * @return string|null
	 */
	public static function preserve_request_marker( $previous, $prepared ): ?string {
		$prepared = is_string( $prepared ) ? $prepared : null;
		$stored   = is_string( $previous ) ? json_decode( $previous, true ) : null;
		$incoming = null !== $prepared ? json_decode( $prepared, true ) : null;
		$kept     = is_array( $stored ) ? ( $stored[ self::MARKER_KEY ] ?? null ) : null;
		if ( null === $kept && ( ! is_array( $incoming ) || ! isset( $incoming[ self::MARKER_KEY ] ) ) ) {
			return $prepared;
		}
		$incoming = is_array( $incoming ) ? $incoming : array();
		unset( $incoming[ self::MARKER_KEY ] );
		if ( null !== $kept ) {
			$incoming[ self::MARKER_KEY ] = $kept;
		}
		return (string) wp_json_encode( $incoming );
	}

	/**
	 * The command, with the periodical's lock held.
	 *
	 * @param object     $periodical Row.
	 * @param IssueInput $input      Admitted input.
	 * @param string     $reference  Keyed hash of key and person.
	 * @param string     $request    Hash of what makes it this issue.
	 * @return array<string,mixed>|WP_Error
	 * @throws RuntimeException When something cannot be read.
	 */
	private function create_locked( object $periodical, array $input, string $reference, string $request ): array|WP_Error {
		$periodical_id = (int) ( get_object_vars( $periodical )['id'] ?? 0 );
		$defaults      = $this->defaults( $periodical );
		$existing      = $this->made_by( $periodical_id, $reference );
		if ( $existing ) {
			if ( ! hash_equals( $existing['request'], $request ) ) {
				return self::error( 'issue_key_reused', __( 'This key has made another issue. Use a new key for a new issue.', 'free-library' ), 409, array( 'id' => (int) $existing['row']->id ) );
			}
			$finished = $this->finish( $existing['row'], $input, $defaults );
			if ( is_wp_error( $finished ) ) {
				return $finished;
			}
			return $this->answer( $periodical, $input, $defaults, $existing['row'], false );
		}

		$same = $this->same_number( $periodical, $input['volume'], $input['number'], $input['date'] );
		if ( $same['total'] > 0 && ! $input['allow_same_number'] ) {
			return self::error( 'issue_number_exists', __( 'This periodical has an issue with this number already.', 'free-library' ), 409, array( 'same_number' => $same ) );
		}

		$payload = $this->payload( $periodical, $input, $defaults, $reference, $request );
		$writer  = $this->writer();
		// The writer alone does not check the right to the parent.
		$valid = $writer->validate_item_payload( $payload );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}
		$allowed = Free_Library_Policy_Service::assert_item_publication_write( $payload );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		if ( $input['version_id'] > 0 ) {
			$version = $writer->check_new_item_version( $input['version_id'], 'private' === $payload['visibility'] );
			if ( is_wp_error( $version ) ) {
				return $version;
			}
			$payload['versions'] = array( $version + array( 'language_code' => $payload['language_code'] ) );
		}
		if ( $input['dry_run'] ) {
			return $this->answer( $periodical, $input, $defaults, null, true, (string) $payload['title'] );
		}

		$created = $writer->create_item( $payload );
		$made    = $this->made_by( $periodical_id, $reference );
		if ( is_wp_error( $created ) ) {
			// With the item row there, the next call finishes it. Without it, the refusal stands.
			return $made ? self::incomplete( (int) $made['row']->id ) : $created;
		}
		if ( ! $made || ( $input['version_id'] > 0 && ! $this->has_version( (int) $created, $input['version_id'] ) ) ) {
			return self::incomplete( (int) $created );
		}
		return $this->answer( $periodical, $input, $defaults, $made['row'], true );
	}

	/**
	 * The child of the periodical that this key and person made.
	 *
	 * @param int    $periodical_id Periodical.
	 * @param string $reference     Keyed hash.
	 * @return array{row:object,request:string}|null
	 * @throws RuntimeException When the children cannot be read.
	 */
	private function made_by( int $periodical_id, string $reference ): ?array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE parent_id = %d AND extra_data LIKE %s ORDER BY id', self::table( 'items' ), $periodical_id, '%' . $wpdb->esc_like( $reference ) . '%' ) );
		self::assert_read();
		foreach ( (array) $rows as $row ) {
			$extra  = json_decode( (string) $row->extra_data, true );
			$marker = is_array( $extra ) ? ( $extra[ self::MARKER_KEY ] ?? null ) : null;
			if ( is_array( $marker ) && hash_equals( $reference, (string) ( $marker['key'] ?? '' ) ) ) {
				return array(
					'row'     => $row,
					'request' => (string) ( $marker['request'] ?? '' ),
				);
			}
		}
		return null;
	}

	/**
	 * Add what a call that stopped half way left out: type and categories, then the file.
	 * A dry run makes the same checks and adds nothing.
	 *
	 * @param object        $issue    Stored issue.
	 * @param IssueInput    $input    Admitted input.
	 * @param IssueDefaults $defaults What is taken over.
	 * @return true|WP_Error
	 * @throws RuntimeException When something cannot be read.
	 */
	private function finish( object $issue, array $input, array $defaults ): true|WP_Error {
		global $wpdb;
		$fields = get_object_vars( $issue );
		$id     = (int) $fields['id'];
		if ( 'trash' === (string) $fields['status'] ) {
			return true;
		}
		$typed = $wpdb->get_var( $wpdb->prepare( "SELECT r.term_id FROM %i r INNER JOIN %i t ON t.term_id = r.term_id WHERE r.item_id = %d AND t.taxonomy = 'type' LIMIT 1", self::table( 'term_relationships' ), self::table( 'terms' ), $id ) );
		self::assert_read();
		$attach = $input['version_id'] > 0 && ! $this->has_version( $id, $input['version_id'] );
		if ( null !== $typed && ! $attach ) {
			return true;
		}
		if ( ! free_library_user_can_edit_item( $issue ) ) {
			return self::error( 'issue_incomplete_forbidden', __( 'This issue is not complete, and you may no longer edit it.', 'free-library' ), 403, array( 'id' => $id ) );
		}

		$writer  = $this->writer();
		$version = $attach ? $writer->check_new_item_version( $input['version_id'], 'private' === (string) $fields['visibility'] ) : null;
		if ( is_wp_error( $version ) ) {
			return $version;
		}
		if ( $input['dry_run'] ) {
			return true;
		}
		if ( null === $typed ) {
			// The writer stores the type last, so all that follows the item row may be missing.
			if ( is_wp_error( $writer->complete_new_item( $id ) ) ) {
				return self::incomplete( $id );
			}
			// Type and categories are stored together, so a missing type means both are missing.
			$update = array( 'type_slug' => Free_Library_Issue_Order::ISSUE_TYPE );
			if ( $defaults['categories'] ) {
				$update['taxonomies'] = array( FREE_LIBRARY_PREFIX . '_content_category' => $defaults['categories'] );
			}
			if ( is_wp_error( $writer->update_item( $id, $update ) ) ) {
				return self::incomplete( $id );
			}
		}
		if ( null !== $version ) {
			$version['language_code'] = (string) $fields['language_code'];
			if ( is_wp_error( $writer->update_item( $id, array( 'versions' => array( $version ) ) ) ) || ! $this->has_version( $id, $input['version_id'] ) ) {
				return self::incomplete( $id );
			}
		}
		return true;
	}

	/**
	 * What to give the item writer.
	 *
	 * @param object        $periodical Row.
	 * @param IssueInput    $input      Admitted input.
	 * @param IssueDefaults $defaults   What is taken over.
	 * @param string        $reference  Keyed hash.
	 * @param string        $request    Request hash.
	 * @return array<string,mixed>
	 * @throws RuntimeException When the title needs settings that cannot be read.
	 */
	private function payload( object $periodical, array $input, array $defaults, string $reference, string $request ): array {
		$extra = array(
			self::MARKER_KEY => array(
				'key'     => $reference,
				'request' => $request,
			),
		);
		$codes = $defaults['language_codes'];
		if ( $codes && '' !== $input['language_code'] && ! in_array( $input['language_code'], $codes, true ) ) {
			// A list without the language that was given would contradict it.
			$codes = array( $input['language_code'] );
		}
		if ( $codes ) {
			$extra[ Free_Library_Bibliography_Service::LANGUAGE_CODES_KEY ] = $codes;
		}
		$payload = array(
			'title'           => '' !== $input['title'] ? $input['title'] : $this->suggested_title( $periodical, $input['volume'], $input['number'] ),
			'description'     => $input['description'],
			'status'          => $input['status'],
			'parent_id'       => (int) ( get_object_vars( $periodical )['id'] ?? 0 ),
			'type_slug'       => Free_Library_Issue_Order::ISSUE_TYPE,
			'date_display'    => $input['date'],
			'part_detail_1'   => $input['volume'],
			'part_detail_2'   => $input['number'],
			'publisher'       => '' !== $input['publisher'] ? $input['publisher'] : $defaults['publisher'],
			'identifier_1'    => '' !== $input['issn'] ? $input['issn'] : $defaults['identifier_1'],
			'container_title' => $defaults['container_title'],
			'language_code'   => '' !== $input['language_code'] ? $input['language_code'] : $defaults['language_code'],
			'tags'            => $defaults['tags'],
			'visibility'      => $defaults['visibility'],
			'access_level'    => $defaults['access_level'],
			'is_unlisted'     => $defaults['is_unlisted'] ? 1 : 0,
			'extra_data'      => $extra,
		);
		if ( $defaults['categories'] ) {
			$payload['taxonomies'] = array( FREE_LIBRARY_PREFIX . '_content_category' => $defaults['categories'] );
		}
		return $payload;
	}

	/**
	 * The answer to a call that succeeded or would succeed.
	 *
	 * @param object        $periodical Row.
	 * @param IssueInput    $input      Admitted input.
	 * @param IssueDefaults $defaults   What is taken over.
	 * @param object|null   $issue      Stored issue, or null in a dry run.
	 * @param bool          $created    Whether this call makes it.
	 * @param string        $title      Title of an issue not yet stored.
	 * @return array<string,mixed>
	 * @throws RuntimeException When the other issues cannot be read.
	 */
	private function answer( object $periodical, array $input, array $defaults, ?object $issue, bool $created, string $title = '' ): array {
		foreach ( array(
			'publisher'     => 'publisher',
			'issn'          => 'identifier_1',
			'language_code' => 'language_code',
		) as $given => $taken ) {
			if ( '' !== $input[ $given ] ) {
				unset( $defaults[ $taken ] );
			}
		}
		if ( '' !== $input['language_code'] ) {
			unset( $defaults['language_codes'] );
		}
		$answer = array(
			'created'     => $created,
			'issue'       => $issue ? $this->summary( $issue ) : array(
				'id'       => null,
				'title'    => $title,
				'status'   => $input['status'],
				'url'      => '',
				'edit_url' => null,
			),
			'version_id'  => $input['version_id'] > 0 ? $input['version_id'] : null,
			// The periodical may have changed since an earlier call made the issue.
			'taken_over'  => $created ? $defaults : null,
			'same_number' => $this->same_number( $periodical, $input['volume'], $input['number'], $input['date'], $issue ? (int) ( get_object_vars( $issue )['id'] ?? 0 ) : 0 ),
		);
		if ( $input['dry_run'] ) {
			$answer['dry_run'] = true;
		}
		return $answer;
	}

	/**
	 * One issue as a list names it.
	 *
	 * @param object $row Item row.
	 * @return IssueSummary
	 */
	private function summary( object $row ): array {
		$fields  = get_object_vars( $row );
		$id      = (int) ( $fields['id'] ?? 0 );
		$page_id = (int) get_option( 'free_library_page_id', 0 );
		$base    = $page_id ? get_permalink( $page_id ) : false;
		return array(
			'id'       => $id,
			'title'    => Free_Library_Stored_Text::read( $fields['title'] ?? '' ),
			'status'   => (string) ( $fields['status'] ?? '' ),
			'url'      => (string) free_library_get_item_public_url( $row ),
			'edit_url' => $base ? user_trailingslashit( trailingslashit( $base ) . 'edit-item/' . $id ) . '?step=details' : null,
		);
	}

	/**
	 * Whether the uploaded file belongs to the issue.
	 *
	 * @param int $item_id    Issue.
	 * @param int $version_id File.
	 * @return bool
	 * @throws RuntimeException When the file cannot be read.
	 * @phpstan-impure
	 */
	private function has_version( int $item_id, int $version_id ): bool {
		global $wpdb;
		$owner = $wpdb->get_var( $wpdb->prepare( 'SELECT item_id FROM %i WHERE id = %d', self::table( 'item_versions' ), $version_id ) );
		self::assert_read();
		return (int) $owner === $item_id;
	}

	/**
	 * The item writer.
	 *
	 * @return Free_Library_Item_Write_Service
	 */
	private function writer() {
		$this->writer ??= new Free_Library_Item_Write_Service();
		return $this->writer;
	}

	/**
	 * Check the shape of a request and clean its texts as the writer stores them.
	 *
	 * @param array<string,mixed> $data Request without the key.
	 * @return IssueInput|WP_Error
	 */
	private static function admit( array $data ): array|WP_Error {
		$input   = array(
			'date'              => '',
			'volume'            => '',
			'number'            => '',
			'title'             => '',
			'description'       => '',
			'publisher'         => '',
			'issn'              => '',
			'language_code'     => '',
			'status'            => 'draft',
			'version_id'        => 0,
			'allow_same_number' => false,
			'dry_run'           => false,
		);
		$invalid = static fn( string $field ): WP_Error => self::error( 'issue_field_invalid', __( 'A value of the issue is not admitted.', 'free-library' ), 400, array( 'field' => $field ) );
		foreach ( $data as $field => $value ) {
			if ( ! array_key_exists( $field, $input ) ) {
				return self::error( 'issue_field_unknown', __( 'The request has a field that an issue does not take.', 'free-library' ), 400, array( 'field' => (string) $field ) );
			}
			if ( isset( self::LIMITS[ $field ] ) ) {
				$limit = self::LIMITS[ $field ];
				// A TEXT column holds bytes, the others characters.
				if ( ! is_string( $value ) || ( strlen( $value ) > $limit && ( self::TEXT_BYTES === $limit || mb_strlen( $value, 'UTF-8' ) > $limit ) ) ) {
					return $invalid( $field );
				}
				$input[ $field ] = 'description' === $field ? $value : sanitize_text_field( $value );
			} elseif ( 'status' === $field ) {
				if ( 'draft' !== $value && 'publish' !== $value ) {
					return $invalid( $field );
				}
				$input[ $field ] = $value;
			} elseif ( 'version_id' === $field ) {
				if ( null !== $value && ( ! is_int( $value ) || $value < 1 ) ) {
					return $invalid( $field );
				}
				$input[ $field ] = (int) $value;
			} else {
				if ( ! is_bool( $value ) ) {
					return $invalid( $field );
				}
				$input[ $field ] = $value;
			}
		}
		if ( '' === $input['date'] ) {
			return self::error( 'issue_date_missing', __( 'Give the date as it is printed on the issue.', 'free-library' ), 400 );
		}
		if ( '' === $input['volume'] && '' === $input['number'] ) {
			return self::error( 'issue_number_missing', __( 'Give a volume or an issue number.', 'free-library' ), 400 );
		}
		return $input;
	}

	/**
	 * Whether a volume or number already says what it is, as "Heft 3" does and "III" does not.
	 *
	 * @param string $value Volume or number.
	 * @return bool
	 */
	private static function has_own_word( string $value ): bool {
		if ( 1 === preg_match( '/^(?:#|n°)/iu', $value ) ) {
			return true;
		}
		preg_match_all( '/\p{L}{2,}/u', $value, $words );
		foreach ( $words[0] as $word ) {
			// A Roman numeral is a number.
			if ( null === Free_Library_Issue_Number::designation( $word )['sequence'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * A table of the Library.
	 *
	 * @param string $name Short name.
	 * @return string
	 */
	private static function table( string $name ): string {
		return (string) Free_Library_Database::instance()->get_table_name( $name );
	}

	/**
	 * Whether the last query failed.
	 *
	 * @return bool
	 * @phpstan-impure
	 */
	private static function query_failed(): bool {
		global $wpdb;
		return '' !== (string) $wpdb->last_error;
	}

	/**
	 * A failed read must never pass for "no such issue".
	 *
	 * @return void
	 * @throws RuntimeException After a failed query.
	 */
	private static function assert_read(): void {
		if ( self::query_failed() ) {
			throw new RuntimeException( 'The issues could not be read.' );
		}
	}

	/**
	 * One refusal.
	 *
	 * @param string              $code    Code.
	 * @param string              $message Message.
	 * @param int                 $status  HTTP status.
	 * @param array<string,mixed> $data    Further data.
	 * @return WP_Error
	 */
	private static function error( string $code, string $message, int $status, array $data = array() ): WP_Error {
		return new WP_Error( $code, $message, array( 'status' => $status ) + $data );
	}

	/**
	 * The answer to a failed read.
	 *
	 * @return WP_Error
	 */
	public static function read_failed(): WP_Error {
		return self::error( 'issue_read_failed', __( 'The Library could not be read. Try again.', 'free-library' ), 503 );
	}

	/**
	 * The item is there but not complete.
	 *
	 * @param int $id Item.
	 * @return WP_Error
	 */
	private static function incomplete( int $id ): WP_Error {
		return self::error( 'issue_incomplete', __( 'The issue was added but is not complete. Repeat the call with the same key to finish it.', 'free-library' ), 503, array( 'id' => $id ) );
	}
}
