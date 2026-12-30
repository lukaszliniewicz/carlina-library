<?php
/**
 * The person whose work a library presents (ADR-0224): photograph beside the
 * library's name, the first lines of the biography on the start page.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

foreach ( array(
	'Free_Library_Person_Name'    => dirname( __DIR__ ) . '/core/class-free-library-person-name.php',
	'Free_Library_Policy_Service' => dirname( __DIR__ ) . '/core/class-free-library-policy-service.php',
	'Free_Library_Stored_Text'    => dirname( __DIR__ ) . '/core/class-free-library-stored-text.php',
	'Free_Library_Author_Service' => __DIR__ . '/class-free-library-author-service.php',
	'Free_Library_People_Lookup'  => __DIR__ . '/class-free-library-people-lookup.php',
) as $needed => $file ) {
	if ( ! class_exists( $needed, false ) ) {
		require_once $file;
	}
}

/**
 * Which person of the catalogue it is, and what of them stands on every page.
 *
 * @phpstan-type PresentedPerson array{id:int,name:string,slug:string,photo:string,lines:string,page:bool,alone:bool,photo_credit:array<string,mixed>|null,bio_credit:array<string,mixed>|null}
 */
final class Free_Library_Presented_Person {
	/** So much of the biography stands on the start page; the rest is on the person's own page. */
	const WORDS = 60;

	/**
	 * What was found in this request, by option and account.
	 *
	 * @var array<string,PresentedPerson|null>
	 */
	private static array $found = array();

	/**
	 * The number of the person, or 0.
	 *
	 * @return int
	 */
	public static function id(): int {
		$stored = get_option( 'free_library_presented_person', 0 );
		return is_numeric( $stored ) ? max( 0, (int) $stored ) : 0;
	}

	/**
	 * What this reader is shown of the person, or null where there is nobody.
	 *
	 * `page` is false while no work of theirs can be found, because their page is
	 * not there either. `alone` says that the catalogue names nobody else.
	 *
	 * @return PresentedPerson|null
	 */
	public static function shown(): ?array {
		$id = self::id();
		if ( $id < 1 || ( ! free_library_current_user_has_member_access() && 'public' !== get_option( 'free_library_catalogue_visibility', 'public' ) ) ) {
			return null;
		}
		$key = $id . '|' . get_current_user_id();
		if ( ! array_key_exists( $key, self::$found ) ) {
			self::$found[ $key ] = self::read( $id );
		}
		return self::$found[ $key ];
	}

	/**
	 * Whom the settings show as chosen.
	 *
	 * @return array{id:int,name:string}
	 */
	public static function chosen(): array {
		$id  = self::id();
		$row = $id > 0 ? self::row( $id ) : null;
		return array(
			'id'   => null === $row ? 0 : $id,
			'name' => null === $row ? '' : Free_Library_Stored_Text::read( (string) $row->name ),
		);
	}

	/**
	 * What the settings may send: the number of somebody in the catalogue, the name of somebody new, or nobody.
	 *
	 * @param mixed $value As it was sent.
	 * @return array{id:int,name:string}|WP_Error
	 */
	public static function checked( $value ): array|WP_Error {
		$id   = is_array( $value ) ? ( $value['id'] ?? null ) : null;
		$name = is_array( $value ) ? ( $value['name'] ?? '' ) : null;
		if ( ! is_int( $id ) || $id < 0 || ! is_string( $name ) || array_diff( array_keys( $value ), array( 'id', 'name' ) ) ) {
			return new WP_Error( 'invalid_settings_field', __( 'The settings request contains an invalid value.', 'free-library' ), array( 'status' => 400 ) );
		}
		$name = trim( sanitize_text_field( $name ) );
		if ( $id < 1 ) {
			return '' !== $name && Free_Library_Person_Name::is_nobody( $name )
				? new WP_Error( 'invalid_settings_field', __( 'Write the name of a person.', 'free-library' ), array( 'status' => 400 ) )
				: array(
					'id'   => 0,
					'name' => $name,
				);
		}
		$row = self::row( $id );
		return null === $row
			? new WP_Error( 'invalid_settings_field', __( 'This person is not in the catalogue any more.', 'free-library' ), array( 'status' => 400 ) )
			: array(
				'id'   => $id,
				'name' => Free_Library_Stored_Text::read( (string) $row->name ),
			);
	}

	/**
	 * The number for what checked() admitted. Whoever has no entry of that name gets one.
	 *
	 * @param array{id:int,name:string} $person Somebody.
	 * @return int|WP_Error
	 */
	public static function number_of( array $person ): int|WP_Error {
		if ( $person['id'] > 0 || '' === $person['name'] ) {
			return $person['id'];
		}
		global $wpdb;
		$wpdb->last_error = '';
		$there            = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE name = %s ORDER BY id ASC LIMIT 1', Free_Library_Database::instance()->get_table_name( 'authors' ), $person['name'] ) );
		if ( $there > 0 ) {
			return $there;
		}
		// Perhaps under another name that they are known by. A failed read is told there too.
		$people = new Free_Library_Author_Service();
		$known  = $people->resolve_name( $person['name'], 0, true );
		if ( is_wp_error( $known ) ) {
			return $known;
		}
		if ( $known['id'] > 0 ) {
			return $known['id'];
		}
		$saved = $people->save_author_details( array( 'name' => wp_slash( $person['name'] ) ) );
		return is_wp_error( $saved ) ? $saved : (int) $saved['id'];
	}

	/** Add the hook. */
	public static function register_hooks(): void {
		add_action( 'free_library_authors_merged', array( self::class, 'follow' ), 10, 2 );
	}

	/**
	 * Follow somebody who was merged into another entry.
	 *
	 * @param mixed $kept Number of the entry that remains.
	 * @param mixed $gone Numbers that are no more.
	 */
	public static function follow( $kept, $gone ): void {
		if ( is_array( $gone ) && in_array( self::id(), array_map( 'intval', $gone ), true ) ) {
			self::$found = array();
			update_option( 'free_library_presented_person', (int) $kept );
		}
	}

	/**
	 * The stored row, without the text's slashes.
	 *
	 * @param int $id Number of an author.
	 * @return object|null
	 */
	private static function row( int $id ): ?object {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, name, slug, author_type, network_user_id, bio, override_bio, photo_path, override_photo FROM %i WHERE id = %d', Free_Library_Database::instance()->get_table_name( 'authors' ), $id ) );
		return is_object( $row ) ? $row : null;
	}

	/**
	 * Put together what stands on the pages.
	 *
	 * What an account says about itself stays on the person's page, where the rules
	 * for hidden fields of a profile are; here is only what the Library itself keeps.
	 *
	 * @param int $id Number of an author.
	 * @return PresentedPerson|null
	 */
	private static function read( int $id ): ?array {
		$row = self::row( $id );
		if ( null === $row ) {
			return null;
		}
		$own   = 'network' !== $row->author_type;
		$photo = '';
		if ( ( $own || (int) $row->override_photo > 0 ) && '' !== (string) $row->photo_path ) {
			$photo = (string) free_library_get_local_file_url( (string) $row->photo_path );
		}
		$lines = $own || (int) $row->override_bio > 0 ? self::first_lines( Free_Library_Stored_Text::read( (string) $row->bio ) ) : '';
		// The licences ask for the maker wherever the picture and the text are shown.
		$credits = ( new Free_Library_People_Lookup() )->credits( (int) $row->id );
		return array(
			'id'           => (int) $row->id,
			'name'         => Free_Library_Stored_Text::read( (string) $row->name ),
			'slug'         => (string) $row->slug,
			'photo'        => $photo,
			'lines'        => $lines,
			'page'         => self::has_page( (int) $row->id ),
			'alone'        => self::is_alone( (int) $row->id ),
			'photo_credit' => '' === $photo ? null : $credits['photo_credit'],
			'bio_credit'   => '' === $lines ? null : $credits['bio_credit'],
		);
	}

	/**
	 * The beginning of a biography in plain text.
	 *
	 * @param string $biography Stored text, possibly with markup.
	 * @return string
	 */
	private static function first_lines( string $biography ): string {
		// Paragraphs would otherwise run into each other without a space.
		$plain = html_entity_decode( wp_strip_all_tags( (string) preg_replace( '~</(p|div|li|h[1-6])>|<br\s*/?>~i', ' $0', $biography ) ), ENT_QUOTES, 'UTF-8' );
		$plain = trim( (string) preg_replace( '/\s+/u', ' ', $plain ) );
		return '' === $plain ? '' : wp_trim_words( $plain, self::WORDS, '…' );
	}

	/**
	 * Whether the current reader finds a work or a chapter of theirs, by the rule for the page itself.
	 *
	 * @param int $id Number of an author.
	 * @return bool False also when the read fails: a link that leads nowhere is worse than none.
	 */
	private static function has_page( int $id ): bool {
		global $wpdb;
		$works = Free_Library_Policy_Service::author_works_sql( array( $id ) );
		if ( null === $works ) {
			return false;
		}
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The policy owns the statement and hands over a value for each of its placeholders.
		$found = $wpdb->get_row( $wpdb->prepare( $works['sql'], $works['query_params'] ) );
		return is_object( $found ) && empty( $wpdb->last_error ) && (int) $found->works > 0;
	}

	/**
	 * Whether the catalogue names nobody but them.
	 *
	 * @param int $id Number of an author.
	 * @return bool
	 */
	private static function is_alone( int $id ): bool {
		// Whoever wrote only a chapter is in the list of authors as well.
		return ! self::names_others( $id, false ) && ! self::names_others( $id, true );
	}

	/**
	 * Whether a published work that is not private, and that the current reader may see, names anybody else.
	 *
	 * @param int  $id       Number of an author.
	 * @param bool $chapters Whether the names in tables of contents count too.
	 * @return bool Also true when the read fails: the menu then keeps its usual word.
	 */
	private static function names_others( int $id, bool $chapters ): bool {
		global $wpdb;
		$database = Free_Library_Database::instance();
		$credits  = $database->get_table_name( 'item_author_relationships' );
		if ( $chapters ) {
			$rule = Free_Library_Policy_Service::begin_anonymous_index_query( array( 'top_level' => false ) );
			if ( ! $rule->is_valid() ) {
				return true;
			}
			$credits = $rule->credit_source();
		}
		$open = '';
		if ( ! free_library_current_user_has_member_access() ) {
			// Works for members only are not there for a visitor.
			$open = " AND COALESCE( i.access_level, '' ) IN ( 'public', 'public_view_private_access'" . ( 'public' === get_option( 'free_library_catalogue_visibility', 'public' ) ? ", 'default', ''" : '' ) . ' )';
		}
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Fixed conditions of this class and the list of credits of the catalogue's own rule.
		$found = $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$credits} r INNER JOIN %i i ON i.id = r.item_id WHERE r.author_id <> %d AND i.status = 'publish' AND i.visibility <> 'private' AND COALESCE( i.is_unlisted, 0 ) = 0{$open} LIMIT 1", $database->get_table_name( 'items' ), $id ) );
		return null !== $found || ! empty( $wpdb->last_error );
	}
}
