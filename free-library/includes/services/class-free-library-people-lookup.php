<?php
/**
 * Look people up at Wikimedia and Open Library, and take only what somebody chose (ADR-0228).
 *
 * The server keeps what it found for an hour under the account and the author.
 * The browser names fields and sends marks of what it saw, never values or
 * addresses from third parties.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

foreach ( array(
	dirname( __DIR__ ) . '/core/class-free-library-people-lookup-client.php'  => 'Free_Library_People_Lookup_Client',
	dirname( __DIR__ ) . '/core/class-free-library-people-lookup-store.php'   => 'Free_Library_People_Lookup_Store',
	dirname( __DIR__ ) . '/core/class-free-library-author-identifiers.php'    => 'Free_Library_Author_Identifiers',
	dirname( __DIR__ ) . '/core/class-free-library-person-name.php'           => 'Free_Library_Person_Name',
	dirname( __DIR__ ) . '/core/class-free-library-stored-text.php'           => 'Free_Library_Stored_Text',
	dirname( __DIR__ ) . '/core/class-free-library-transaction-state.php'     => 'Free_Library_Transaction_State',
	dirname( __DIR__ ) . '/core/class-free-library-own-works.php'             => 'Free_Library_Own_Works',
	dirname( __DIR__ ) . '/core/class-free-library-source-http.php'           => 'Free_Library_Source_HTTP',
	dirname( __DIR__ ) . '/core/class-free-library-source-egress.php'         => 'Free_Library_Source_Egress',
	__DIR__ . '/class-free-library-people-photo-fetcher.php'                  => 'Free_Library_People_Photo_Fetcher',
	__DIR__ . '/class-free-library-local-storage.php'                        => 'Free_Library_Local_Storage',
) as $dependency => $class ) {
	if ( ! class_exists( $class, false ) ) {
		require_once $dependency;
	}
}

/**
 * One person's suggestion list, a chosen take-over, or a dismissal.
 */
final class Free_Library_People_Lookup {
	const KEPT         = 3600; // One hour.
	const STANDS       = 2592000; // Thirty days: so long a suggestion is shown without asking again.
	const FIELDS       = array( 'photo', 'bio', 'dates', 'number' );
	const MAX_CANDIDATES = 7;
	const MAX_ISBNS    = 3;
	const TRANSIENT_PREFIX = 'free_library_people_look_';

	/**
	 * Replacements for tests.
	 *
	 * @var array<string,mixed>
	 */
	private array $ports;

	/**
	 * Take the ports.
	 *
	 * @param array<string,mixed> $ports Replacements for the client, photos, store and storage.
	 */
	public function __construct( array $ports = array() ) {
		$this->ports = $ports;
	}

	/** Whether the administrator switched people lookups on. */
	public static function enabled(): bool {
		return 'on' === (string) get_option( 'free_library_people_lookup', '' );
	}

	/** The finite error when the switch is off. */
	public static function off_error(): WP_Error {
		return new WP_Error( 'people_lookup_off', __( 'Looking people up is switched off.', 'free-library' ), array( 'status' => 409 ) );
	}

	/**
	 * Look one author up and keep the answer for an hour.
	 *
	 * @param int  $author_id Author ID.
	 * @param bool $suggested Whether what the search for everybody found is enough, if it is not old.
	 * @return array<string,mixed>|WP_Error Up to seven candidates and the mark of the present state.
	 */
	public function look( int $author_id, bool $suggested = false ): array|WP_Error {
		if ( ! self::enabled() ) {
			return self::off_error();
		}
		$row = $this->row( $author_id );
		if ( null === $row ) {
			return self::missing();
		}
		$name = (string) $row['name'];
		$lang = self::library_language();
		$ids  = Free_Library_Author_Identifiers::of( array( $author_id ) );
		if ( is_wp_error( $ids ) ) {
			return self::unavailable();
		}
		$number = $ids[ $author_id ]['wikidata'] ?? '';
		$found  = $suggested && '' === $number ? $this->suggested( $author_id ) : null;
		if ( null !== $found ) {
			return $this->keep( $author_id, $row, $number, $found['candidates'], $found['files'], $found['titles'] );
		}
		$client = $this->client();
		$ways   = array();
		$labels = array();

		if ( 1 === preg_match( '/^Q[1-9][0-9]{0,62}$/D', $number ) ) {
			$ways[ $number ] = array( 'number' );
			$labels[ $number ] = $name;
		} else {
			$isbn_answer = $this->by_isbns( $author_id, $name, $client );
			if ( is_wp_error( $isbn_answer ) ) {
				return $isbn_answer;
			}
			foreach ( $isbn_answer['authors'] as $found ) {
				$qid = $found['wikidata'];
				if ( ! self::names_fit( $name, $found['name'] ) ) {
					continue;
				}
				$ways[ $qid ]   = array_unique( array_merge( $ways[ $qid ] ?? array(), array( 'isbn' ) ) );
				$labels[ $qid ] ??= $found['name'];
			}
			$search = $client->by_name( $name, $lang );
			if ( 'busy' === ( $search['state'] ?? null ) ) {
				return self::busy( (int) ( $search['wait'] ?? 60 ) );
			}
			if ( 'failed' === ( $search['state'] ?? null ) ) {
				return self::unavailable();
			}
			foreach ( is_array( $search['results'] ?? null ) ? $search['results'] : array() as $hit ) {
				$qid = $hit['wikidata'] ?? '';
				if ( ! is_string( $qid ) || '' === $qid ) {
					continue;
				}
				$ways[ $qid ]   = array_unique( array_merge( $ways[ $qid ] ?? array(), array( 'name' ) ) );
				$labels[ $qid ] ??= (string) ( $hit['label'] ?? '' );
			}
		}
		$qids = array_slice( array_keys( $ways ), 0, self::MAX_CANDIDATES );
		if ( array() === $qids ) {
			$this->suggest( $author_id, array() );
			return $this->keep( $author_id, $row, $number, array(), array(), array() );
		}

		$entity_answer = $client->entities( $qids, $lang );
		if ( 'busy' === ( $entity_answer['state'] ?? null ) ) {
			return self::busy( (int) ( $entity_answer['wait'] ?? 60 ) );
		}
		if ( 'failed' === ( $entity_answer['state'] ?? null ) ) {
			return self::unavailable();
		}
		$entities = array();
		foreach ( is_array( $entity_answer['entities'] ?? null ) ? $entity_answer['entities'] : array() as $entity ) {
			$entities[ (string) $entity['wikidata'] ] = $entity;
		}
		$files     = array();
		$summaries = array();
		foreach ( $qids as $qid ) {
			$entity = $entities[ $qid ] ?? null;
			if ( null === $entity ) {
				continue;
			}
			if ( '' !== (string) ( $entity['picture'] ?? '' ) ) {
				$files[ $qid ] = (string) $entity['picture'];
			}
			$title     = (string) ( $entity['title'] ?? '' );
			$page_lang = (string) ( $entity['page_lang'] ?? '' );
			if ( '' !== $title && '' !== $page_lang ) {
				$summary = $client->first_lines( $page_lang, $title );
				if ( 'busy' === ( $summary['state'] ?? null ) ) {
					return self::busy( (int) ( $summary['wait'] ?? 60 ) );
				}
				if ( 'failed' === ( $summary['state'] ?? null ) ) {
					return self::unavailable();
				}
				if ( 'found' === ( $summary['state'] ?? null ) && is_array( $summary['bio'] ?? null ) ) {
					$summaries[ $qid ] = $summary['bio'];
				}
			}
		}
		$pictures = array();
		if ( array() !== $files ) {
			$picture_answer = $client->pictures( array_values( $files ), 250 );
			if ( 'busy' === ( $picture_answer['state'] ?? null ) ) {
				return self::busy( (int) ( $picture_answer['wait'] ?? 60 ) );
			}
			if ( 'failed' === ( $picture_answer['state'] ?? null ) ) {
				return self::unavailable();
			}
			$pictures = is_array( $picture_answer['pictures'] ?? null ) ? $picture_answer['pictures'] : array();
		}

		$candidates  = array();
		$kept_files  = array();
		$kept_titles = array();
		foreach ( $qids as $qid ) {
			$entity = $entities[ $qid ] ?? null;
			if ( null === $entity ) {
				continue;
			}
			$file    = $files[ $qid ] ?? '';
			$picture = '' !== $file && isset( $pictures[ $file ] ) ? $pictures[ $file ] : null;
			$bio     = $summaries[ $qid ] ?? null;
			$candidates[] = array(
				'wikidata'    => $qid,
				'label'       => '' !== (string) ( $entity['label'] ?? '' ) ? (string) $entity['label'] : (string) ( $labels[ $qid ] ?? '' ),
				'description' => (string) ( $entity['description'] ?? '' ),
				'born'        => (string) ( $entity['born'] ?? '' ),
				'died'        => (string) ( $entity['died'] ?? '' ),
				'occupations' => is_array( $entity['occupations'] ?? null ) ? array_values( $entity['occupations'] ) : array(),
				'picture'     => null === $picture ? null : array(
					'thumb'       => $picture['thumb'],
					'by'          => $picture['by'],
					'licence'     => $picture['licence'],
					'licence_url' => $picture['licence_url'],
					'page'        => $picture['page'],
				),
				'bio'         => null === $bio ? null : array(
					'text'     => $bio['text'],
					'lang'     => $bio['lang'],
					'page'     => $bio['page'],
					'revision' => (int) ( $bio['revision'] ?? 0 ),
				),
				'ways'        => array_values( $ways[ $qid ] ),
			);
			if ( null !== $picture ) {
				$kept_files[ $qid ] = $file;
			}
			$kept_titles[ $qid ] = (string) ( $entity['title'] ?? '' );
		}
		$this->suggest( $author_id, $candidates, $kept_files, $kept_titles );
		return $this->keep( $author_id, $row, $number, $candidates, $kept_files, $kept_titles );
	}

	/**
	 * Keep an answer for an hour, for this account, and say it with what the library says about the person now.
	 *
	 * @param int                       $author_id  Author ID.
	 * @param array<string,mixed>       $row        Author row.
	 * @param string                    $number     Their number at Wikidata, or nothing.
	 * @param list<array<string,mixed>> $candidates Who was found.
	 * @param array<string,string>      $files      Names of their photographs, by number.
	 * @param array<string,string>      $titles     Titles of their articles, by number.
	 * @return array<string,mixed>
	 */
	private function keep( int $author_id, array $row, string $number, array $candidates, array $files, array $titles ): array {
		$seen = self::mark_of_row( $row, $number );
		set_transient(
			$this->transient_key( $author_id ),
			array(
				'at'         => gmdate( 'Y-m-d\TH:i:s\Z' ),
				'author_id'  => $author_id,
				'seen'       => $seen,
				'candidates' => $candidates,
				'files'      => $files,
				'titles'     => $titles,
			),
			self::KEPT
		);
		return self::has( $row, $number ) + array(
			'candidates' => $candidates,
			'seen'       => $seen,
		);
	}

	/**
	 * What the library says about a person now, for the page on which somebody compares.
	 *
	 * @param array<string,mixed> $row    Author row.
	 * @param string              $number Their number at Wikidata, or nothing.
	 * @return array{name:string,has:array{photo:string,bio:string,born:string,died:string,number:string}}
	 */
	private static function has( array $row, string $number ): array {
		$photo = trim( (string) ( $row['photo_path'] ?? '' ) );
		return array(
			'name' => (string) $row['name'],
			'has'  => array(
				'photo'  => '' === $photo ? '' : (string) free_library_get_local_file_url( $photo ),
				'bio'    => trim( html_entity_decode( wp_strip_all_tags( (string) ( $row['bio'] ?? '' ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ),
				'born'   => (string) ( $row['date_of_birth'] ?? '' ),
				'died'   => (string) ( $row['date_of_death'] ?? '' ),
				'number' => $number,
			),
		);
	}

	/**
	 * Keep who was found as a suggestion. What somebody has taken over or put away stays so, though they look again.
	 *
	 * @param int                       $author_id  Author ID.
	 * @param list<array<string,mixed>> $candidates Who was found.
	 * @param array<string,string>      $files      Names of their photographs, by number.
	 * @param array<string,string>      $titles     Titles of their articles, by number.
	 */
	private function suggest( int $author_id, array $candidates, array $files = array(), array $titles = array() ): void {
		$this->store()->set( $author_id, array() === $candidates ? 'none' : 'waiting', array() === $candidates ? null : compact( 'candidates', 'files', 'titles' ), null, true );
	}

	/**
	 * What the search for everybody found about somebody who still waits, unless it is too old.
	 *
	 * @param int $author_id Author ID.
	 * @return array{candidates:list<array<string,mixed>>,files:array<string,string>,titles:array<string,string>}|null
	 */
	private function suggested( int $author_id ): ?array {
		$row   = $this->store()->row( $author_id );
		$found = null === $row || 'waiting' !== $row['state'] ? null : json_decode( (string) $row['found'], true );
		if ( ! is_array( $found ) || ! is_array( $found['candidates'] ?? null ) || ! is_array( $found['files'] ?? null ) || ! is_array( $found['titles'] ?? null )
			|| (int) strtotime( (string) $row['looked_at'] . ' UTC' ) < time() - self::STANDS ) {
			return null;
		}
		return array(
			'candidates' => array_values( $found['candidates'] ),
			'files'      => $found['files'],
			'titles'     => $found['titles'],
		);
	}

	/**
	 * Take chosen fields from what was kept for this account and author.
	 *
	 * @param int           $author_id Author ID.
	 * @param string        $wikidata  Chosen Wikidata QID.
	 * @param list<string>  $what      Fields out of FIELDS.
	 * @param string        $seen      Mark of the present state the person saw.
	 * @return array<string,mixed>|WP_Error Updated credit state or a finite error.
	 */
	public function take( int $author_id, string $wikidata, array $what, string $seen ): array|WP_Error {
		if ( ! self::enabled() ) {
			return self::off_error();
		}
		$kept = get_transient( $this->transient_key( $author_id ) );
		if ( ! is_array( $kept ) || ( $kept['author_id'] ?? null ) !== $author_id || ! is_array( $kept['candidates'] ?? null ) ) {
			return new WP_Error( 'people_lookup_expired', __( 'What was found is no longer kept. Look the person up again.', 'free-library' ), array( 'status' => 410 ) );
		}
		$what = array_values( array_unique( array_filter( array_map( 'strval', $what ) ) ) );
		if ( array() === $what || array_diff( $what, self::FIELDS ) ) {
			return new WP_Error( 'people_invalid_choice', __( 'Choose at least one of the fields that were found.', 'free-library' ), array( 'status' => 400 ) );
		}
		if ( 1 !== preg_match( '/^Q[1-9][0-9]{0,62}$/D', $wikidata ) ) {
			return new WP_Error( 'people_invalid_number', __( 'Choose one of the people who were found.', 'free-library' ), array( 'status' => 400 ) );
		}
		$candidate = null;
		foreach ( $kept['candidates'] as $entry ) {
			if ( is_array( $entry ) && ( $entry['wikidata'] ?? '' ) === $wikidata ) {
				$candidate = $entry;
				break;
			}
		}
		if ( null === $candidate ) {
			return new WP_Error( 'people_invalid_number', __( 'Choose one of the people who were found.', 'free-library' ), array( 'status' => 400 ) );
		}
		$row = $this->row( $author_id );
		if ( null === $row ) {
			return self::missing();
		}
		$changed = $this->changed_since( $author_id, $row, $seen );
		if ( null !== $changed ) {
			return $changed;
		}
		$result = $this->commit( $author_id, $seen, $wikidata, $what, $candidate, (string) ( $kept['files'][ $wikidata ] ?? '' ), (string) ( $kept['titles'][ $wikidata ] ?? '' ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		delete_transient( $this->transient_key( $author_id ) );
		return $result;
	}

	/**
	 * Put one unambiguous person into empty places, for the durable job.
	 *
	 * Only somebody found by both an ISBN and a name, whose name fits ours, or
	 * by the number that is written down here, who is not linked to an account,
	 * and only where a field is empty.
	 *
	 * @param int $author_id Author ID.
	 * @return array<string,mixed>|WP_Error What was taken, or a finite error.
	 */
	public function take_alone( int $author_id ): array|WP_Error {
		if ( ! self::enabled() ) {
			return self::off_error();
		}
		$row = $this->row( $author_id );
		if ( null === $row ) {
			return self::missing();
		}
		$kept = get_transient( $this->transient_key( $author_id ) );
		if ( ! is_array( $kept ) || ( $kept['author_id'] ?? null ) !== $author_id ) {
			$looked = $this->look( $author_id );
			if ( is_wp_error( $looked ) ) {
				return $looked;
			}
			$kept = get_transient( $this->transient_key( $author_id ) );
			$row  = $this->row( $author_id );
			if ( null === $row ) {
				return self::missing();
			}
		}
		// Asking takes a while. Who was found belongs to the author as they were then.
		$changed = $this->changed_since( $author_id, $row, (string) ( $kept['seen'] ?? '' ) );
		if ( null !== $changed ) {
			return $changed;
		}
		$candidates = is_array( $kept['candidates'] ?? null ) ? $kept['candidates'] : array();
		$matches    = array();
		foreach ( $candidates as $candidate ) {
			if ( ! is_array( $candidate ) ) {
				continue;
			}
			$ways = is_array( $candidate['ways'] ?? null ) ? $candidate['ways'] : array();
			if ( in_array( 'number', $ways, true ) || ( in_array( 'isbn', $ways, true ) && in_array( 'name', $ways, true )
				&& self::names_fit( (string) $row['name'], (string) ( $candidate['label'] ?? '' ) ) ) ) {
				$matches[] = $candidate;
			}
		}
		$has_photo = '' !== trim( (string) ( $row['photo_path'] ?? '' ) );
		$has_bio   = '' !== trim( (string) ( $row['bio'] ?? '' ) );
		$linked    = (int) ( $row['network_user_id'] ?? 0 ) > 0;
		if ( 1 !== count( $matches ) || $linked || ( $has_photo && $has_bio ) ) {
			$this->suggest( $author_id, $candidates, (array) ( $kept['files'] ?? array() ), (array) ( $kept['titles'] ?? array() ) );
			return array(
				'taken' => array(),
				'state' => array() === $candidates ? 'none' : 'waiting',
			);
		}
		$chosen = $matches[0];
		$what   = array();
		if ( ! $has_photo && is_array( $chosen['picture'] ?? null ) ) {
			$what[] = 'photo';
		}
		if ( ! $has_bio && is_array( $chosen['bio'] ?? null ) ) {
			$what[] = 'bio';
		}
		// One date with another that somebody wrote may not go together, so both or none.
		if ( '' === trim( (string) ( $row['date_of_birth'] ?? '' ) . (string) ( $row['date_of_death'] ?? '' ) ) && ( ! empty( $chosen['born'] ) || ! empty( $chosen['died'] ) ) ) {
			$what[] = 'dates';
		}
		$ids = Free_Library_Author_Identifiers::of( array( $author_id ) );
		if ( is_wp_error( $ids ) ) {
			return self::unavailable();
		}
		$number = (string) ( $ids[ $author_id ]['wikidata'] ?? '' );
		if ( '' === $number ) {
			$what[] = 'number';
		}
		if ( array() === $what ) {
			$this->suggest( $author_id, array() );
			return array(
				'taken' => array(),
				'state' => 'none',
			);
		}
		$result = $this->commit( $author_id, (string) ( $kept['seen'] ?? '' ), (string) $chosen['wikidata'], $what, $chosen, (string) ( $kept['files'][ $chosen['wikidata'] ] ?? '' ), (string) ( $kept['titles'][ $chosen['wikidata'] ] ?? '' ), true );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		delete_transient( $this->transient_key( $author_id ) );
		return $result;
	}

	/**
	 * Put a suggestion away.
	 *
	 * @param int $author_id Author ID.
	 * @return true|WP_Error
	 */
	public function dismiss( int $author_id ): true|WP_Error {
		if ( ! self::enabled() ) {
			return self::off_error();
		}
		if ( null === $this->row( $author_id ) ) {
			return self::missing();
		}
		delete_transient( $this->transient_key( $author_id ) );
		// Under the lock, so that the search for everybody sees it before it writes.
		$done = $this->with_author_locked( $author_id, fn(): array|WP_Error => $this->store()->set( $author_id, 'dismissed' ) ? array() : self::unavailable() );
		return is_wp_error( $done ) ? $done : true;
	}

	/**
	 * Credits to show beside a person's photograph and biography.
	 *
	 * @param int $author_id Author ID.
	 * @return array{photo_credit:array<string,string>|null,bio_credit:array<string,mixed>|null}
	 */
	public function credits( int $author_id ): array {
		$borrowed = $this->store()->borrowed( $author_id );
		$row      = $this->row( $author_id );
		return null === $row ? self::credits_from( array(), array() ) : self::credits_from( $row, $borrowed ?? array() );
	}

	/**
	 * Credits from one already read author row and its borrowed record.
	 *
	 * @param array<string,mixed> $row      Author row.
	 * @param array<string,mixed> $borrowed Borrowed record.
	 * @return array{photo_credit:array<string,string>|null,bio_credit:array<string,mixed>|null}
	 */
	public static function credits_from( array $row, array $borrowed ): array {
		if ( array() === $row ) {
			return array(
				'photo_credit' => null,
				'bio_credit'   => null,
			);
		}
		$type         = (string) ( $row['author_type'] ?? 'network' );
		$photo_shown  = 'custom' === $type || ! empty( $row['override_photo'] );
		$bio_shown    = 'custom' === $type || ! empty( $row['override_bio'] );
		$photo        = is_array( $borrowed['photo'] ?? null ) ? $borrowed['photo'] : array();
		$bio          = is_array( $borrowed['bio'] ?? null ) ? $borrowed['bio'] : array();
		$photo_credit = null;
		if ( $photo_shown && '' !== (string) ( $row['photo_path'] ?? '' )
			&& ( $photo['path'] ?? '' ) === (string) $row['photo_path']
			&& '' !== (string) ( $photo['licence'] ?? '' ) ) {
			$photo_credit = array(
				'by'          => (string) ( $photo['by'] ?? '' ),
				'licence'     => (string) $photo['licence'],
				'licence_url' => (string) ( $photo['licence_url'] ?? '' ),
				'page'        => (string) ( $photo['page'] ?? '' ),
			);
		}
		$bio_credit = null;
		if ( $bio_shown && '' !== trim( (string) ( $row['bio'] ?? '' ) )
			&& '' !== (string) ( $bio['page'] ?? '' ) && '' !== (string) ( $bio['licence'] ?? '' ) ) {
			$bio_credit = array(
				'title'       => (string) ( $bio['title'] ?? '' ),
				'page'        => (string) $bio['page'],
				'licence'     => (string) $bio['licence'],
				'licence_url' => (string) ( $bio['licence_url'] ?? '' ),
				'changed'     => self::mark( (string) $row['bio'] ) !== (string) ( $bio['mark'] ?? '' ),
			);
		}
		return array(
			'photo_credit' => $photo_credit,
			'bio_credit'   => $bio_credit,
		);
	}

	/**
	 * Plain credit line for search metadata and the no-script page.
	 *
	 * @param array<string,mixed>|null $credit Biography credit.
	 */
	public static function credit_line( ?array $credit ): string {
		if ( ! is_array( $credit ) || '' === (string) ( $credit['page'] ?? '' ) ) {
			return '';
		}
		$title   = '' !== (string) ( $credit['title'] ?? '' ) ? (string) $credit['title'] : (string) $credit['page'];
		$licence = (string) ( $credit['licence'] ?? '' );
		$page    = (string) $credit['page'];
		return empty( $credit['changed'] )
			/* translators: 1: title of an article in Wikipedia, 2: its address, 3: name of a licence. */
			? sprintf( __( 'Biography from %1$s (%2$s), %3$s.', 'free-library' ), $title, $page, $licence )
			/* translators: 1: title of an article in Wikipedia, 2: its address, 3: name of a licence. */
			: sprintf( __( 'Biography based on %1$s (%2$s), %3$s.', 'free-library' ), $title, $page, $licence );
	}

	/**
	 * The credit where there is little room, such as the description for search engines. The page has the whole line.
	 *
	 * @param array<string,mixed>|null $credit Biography credit.
	 */
	public static function short_credit( ?array $credit ): string {
		return '' === self::credit_line( $credit ) ? '' : trim( 'Wikipedia, ' . (string) ( $credit['licence'] ?? '' ), ', ' );
	}

	/**
	 * Forget where the biography came from: somebody has written their own, or emptied the field.
	 *
	 * @param int  $author_id Author ID.
	 * @param bool $emptied   Whether nothing is there any more, so that nothing is said of whose text it is.
	 * @return true|WP_Error
	 */
	public function own_bio( int $author_id, bool $emptied = false ): true|WP_Error {
		if ( null === $this->row( $author_id ) ) {
			return self::missing();
		}
		// Under the lock, so that a photograph taken at the same moment keeps its credit.
		$done = $this->with_author_locked(
			$author_id,
			function ( array $row ) use ( $author_id, $emptied ): array|WP_Error {
				if ( $emptied && '' !== trim( (string) ( $row['bio'] ?? '' ) ) ) {
					// Somebody has filled it again meanwhile, and that text keeps its credit.
					return array();
				}
				$borrowed = $this->store()->borrowed( $author_id );
				if ( null === $borrowed ) {
					return self::unavailable();
				}
				if ( $emptied && ! isset( $borrowed['bio'] ) ) {
					return array();
				}
				unset( $borrowed['bio'] );
				return $this->store()->save_author( $author_id, $borrowed, $emptied ? array() : array( 'override_bio' => 1 ) ) ? array() : self::unavailable();
			}
		);
		return is_wp_error( $done ) ? $done : true;
	}

	/**
	 * Whether two person names agree as far as both are written.
	 *
	 * Case and diacritics are folded, Latin and other scripts are compared after
	 * transliteration, initials fit full names, and one-word names fit a full
	 * name with the same family name.
	 *
	 * @param string $ours   Name in the Library.
	 * @param string $theirs Name from the lookup.
	 */
	public static function names_fit( string $ours, string $theirs ): bool {
		$a = self::name_variants( $ours );
		$b = self::name_variants( $theirs );
		if ( array() === $a || array() === $b ) {
			return false;
		}
		foreach ( $a as $one ) {
			foreach ( $b as $two ) {
				if ( self::fits( $one, $two ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Folded forms of one name, including a Latin transliteration for other scripts.
	 *
	 * @param string $name Name.
	 * @return list<string>
	 */
	private static function name_variants( string $name ): array {
		$name = trim( $name );
		if ( '' === $name ) {
			return array();
		}
		if ( str_contains( $name, ',' ) && class_exists( 'Free_Library_Person_Name', false ) ) {
			$name = Free_Library_Person_Name::natural( $name );
		}
		$plain = self::fold( $name );
		$forms = array( $plain );
		if ( class_exists( 'Transliterator', false ) && 1 === preg_match( '/[^\x00-\x7f]/', $plain ) ) {
			$transliterator = Transliterator::create( 'Any-Latin; Latin-ASCII' );
			if ( $transliterator instanceof Transliterator ) {
				$latin = $transliterator->transliterate( $plain );
				if ( is_string( $latin ) ) {
					$forms[] = self::fold( $latin );
				}
			}
		}
		$variants = array();
		foreach ( $forms as $form ) {
			$variants[] = $form;
			$variants[] = self::skeleton( $form );
		}
		return array_values( array_unique( array_filter( $variants ) ) );
	}

	/**
	 * Fold common Latin spelling differences of transliterated names.
	 *
	 * @param string $folded Folded name.
	 */
	private static function skeleton( string $folded ): string {
		$map = array(
			'sch' => 's',
			'sh'  => 's',
			'ch'  => 'c',
			'cz'  => 'c',
			'zh'  => 'z',
			'kh'  => 'h',
			'ts'  => 'c',
			'tz'  => 'c',
			'ph'  => 'f',
			'th'  => 't',
			'ij'  => 'j',
			'y'   => 'j',
			'w'   => 'v',
		);
		$text = strtr( $folded, $map );
		return (string) preg_replace( '/(.)\1+/', '$1', $text );
	}

	/**
	 * Fold case, diacritics, punctuation and spaces.
	 *
	 * @param string $name Name.
	 */
	private static function fold( string $name ): string {
		// Diacritic folding is for Latin script; it would strip other scripts' letters.
		if ( 1 === preg_match( '/\p{Latin}/u', $name ) ) {
			if ( class_exists( 'Normalizer', false ) ) {
				$name = Normalizer::normalize( $name, Normalizer::FORM_KD ) ?: $name;
			}
			$name = preg_replace( '/\p{M}/u', '', $name ) ?? $name;
		}
		$name = mb_strtolower( $name, 'UTF-8' );
		$name = preg_replace( '/[^\p{L}\p{N}]+/u', ' ', $name ) ?? $name;
		return trim( (string) preg_replace( '/\s+/u', ' ', $name ) );
	}

	/**
	 * Compare two folded names by family name and given initials.
	 *
	 * @param string $a First folded name.
	 * @param string $b Second folded name.
	 */
	private static function fits( string $a, string $b ): bool {
		$tokens_a = self::name_tokens( $a );
		$tokens_b = self::name_tokens( $b );
		if ( array() === $tokens_a || array() === $tokens_b ) {
			return false;
		}
		$family_a = array_pop( $tokens_a );
		$family_b = array_pop( $tokens_b );
		if ( ! self::initial_fits( $family_a, $family_b ) ) {
			return false;
		}
		$compare = min( count( $tokens_a ), count( $tokens_b ) );
		for ( $index = 0; $index < $compare; $index++ ) {
			if ( ! self::initial_fits( $tokens_a[ $index ], $tokens_b[ $index ] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Drop name particles and suffixes, then split into tokens.
	 *
	 * @param string $folded Folded name.
	 * @return list<string>
	 */
	private static function name_tokens( string $folded ): array {
		$particles = array( 'van', 'von', 'der', 'den', 'de', 'del', 'della', 'di', 'da', 'dos', 'das', 'du', 'la', 'le', 'el', 'al', 'bin', 'ibn', 'ten', 'ter', 'st', 'y', 'zu' );
		$suffixes  = array( 'jr', 'sr', 'ii', 'iii', 'iv', 'phd', 'md', 'ma', 'dd', 'sj', 'osb', 'saint', 'sir', 'dr', 'prof', 'rev' );
		$words     = explode( ' ', $folded );
		$tokens    = array();
		foreach ( $words as $word ) {
			if ( '' === $word || in_array( $word, $particles, true ) || in_array( $word, $suffixes, true ) ) {
				continue;
			}
			$tokens[] = $word;
		}
		return $tokens;
	}

	/**
	 * Whether two name parts agree, allowing initials.
	 *
	 * @param string $one First part.
	 * @param string $two Second part.
	 */
	private static function initial_fits( string $one, string $two ): bool {
		if ( $one === $two ) {
			return true;
		}
		$first = mb_substr( $one, 0, 1, 'UTF-8' );
		$other = mb_substr( $two, 0, 1, 'UTF-8' );
		if ( 1 === mb_strlen( $one, 'UTF-8' ) && $first === $other ) {
			return true;
		}
		if ( 1 === mb_strlen( $two, 'UTF-8' ) && $first === $other ) {
			return true;
		}
		return false;
	}

	/**
	 * Say that an author was changed since somebody looked, or nothing when not.
	 *
	 * @param int                 $author_id Author ID.
	 * @param array<string,mixed> $row       Author row as it is now.
	 * @param string              $seen      Mark of the state that was looked at.
	 */
	private function changed_since( int $author_id, array $row, string $seen ): ?WP_Error {
		$now = $this->mark_now( $author_id, $row );
		if ( null === $now ) {
			return self::unavailable();
		}
		return hash_equals( $now, $seen ) ? null : new WP_Error(
			'people_changed',
			__( 'Somebody has changed this author meanwhile. Look at the author again.', 'free-library' ),
			array(
				'status' => 409,
				'seen'   => $now,
			)
		);
	}

	/**
	 * Mark of the present state, or null when the numbers of the author could not be read.
	 *
	 * @param int                 $author_id Author ID.
	 * @param array<string,mixed> $row       Author row.
	 */
	private function mark_now( int $author_id, array $row ): ?string {
		$ids = Free_Library_Author_Identifiers::of( array( $author_id ) );
		return is_wp_error( $ids ) ? null : self::mark_of_row( $row, (string) ( $ids[ $author_id ]['wikidata'] ?? '' ) );
	}

	/**
	 * Write to an author while nobody else can. An error takes everything back.
	 *
	 * @param int                                                      $author_id Author ID.
	 * @param callable(array<string,mixed>):(array<string,mixed>|WP_Error) $write     What to do with the locked row.
	 * @return array<string,mixed>|WP_Error What was written, or a finite error.
	 */
	private function with_author_locked( int $author_id, callable $write ): array|WP_Error {
		global $wpdb;
		$owns = false;
		try {
			$active = Free_Library_Transaction_State::is_active( $wpdb );
			if ( null === $active ) {
				return self::unavailable();
			}
			if ( ! $active ) {
				if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
					return self::unavailable();
				}
				$owns = true;
			}
			$sql = $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d FOR UPDATE', $this->store()->authors_table_name(), $author_id );
			if ( ! is_string( $sql ) ) {
				return self::unavailable();
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared and admitted immediately above.
			$locked = $wpdb->get_row( $sql, ARRAY_A );
			if ( ! is_array( $locked ) || '' !== (string) $wpdb->last_error ) {
				return self::unavailable();
			}
			$done = $write( $locked );
			if ( is_wp_error( $done ) ) {
				return $done;
			}
			if ( $owns && false === $wpdb->query( 'COMMIT' ) ) {
				return self::unavailable();
			}
			$owns = false;
			return $done;
		} catch ( Throwable $error ) {
			return self::unavailable();
		} finally {
			if ( $owns ) {
				$wpdb->query( 'ROLLBACK' );
			}
		}
	}

	/**
	 * Copy the photograph, then write the chosen fields, if nobody changed the author meanwhile.
	 *
	 * @param int                 $author_id Author ID.
	 * @param string              $seen      Mark of the state that the choice was made for.
	 * @param string              $wikidata  Chosen QID.
	 * @param list<string>        $what      Chosen fields.
	 * @param array<string,mixed> $candidate Candidate record.
	 * @param string              $file      Commons file name for the 500 px picture.
	 * @param string              $title     Wikipedia article title of the text.
	 * @param bool                $alone     Whether nobody chose, so that a suggestion put away meanwhile stays away.
	 * @return array<string,mixed>|WP_Error
	 */
	private function commit( int $author_id, string $seen, string $wikidata, array $what, array $candidate, string $file, string $title = '', bool $alone = false ): array|WP_Error {
		$staged = null;
		if ( in_array( 'photo', $what, true ) ) {
			$staged = $this->stage_photo( $file, (string) ( $candidate['picture']['page'] ?? '' ) );
			if ( is_wp_error( $staged ) ) {
				return $staged;
			}
		}
		$stored = '';
		$result = $this->with_author_locked(
			$author_id,
			function ( array $locked ) use ( $author_id, $seen, $wikidata, $what, $candidate, $title, $staged, $alone, &$stored ): array|WP_Error {
				if ( $alone && 'dismissed' === $this->store()->state( $author_id ) ) {
					return array(
						'taken' => array(),
						'state' => 'dismissed',
					);
				}
				// Loading the photograph takes a while, in which somebody may have made the works private.
				if ( ! $alone && ! Free_Library_Policy_Service::tells_of_author( $author_id ) ) {
					return self::missing();
				}
				$changed = $this->changed_since( $author_id, $locked, $seen );
				if ( null !== $changed ) {
					return $changed;
				}
				if ( null !== $staged ) {
					$saved = $this->store_photo( $author_id, (string) $locked['slug'], $staged );
					if ( is_wp_error( $saved ) ) {
						return $saved;
					}
					$stored = $saved;
				}
				return $this->write_choice( $author_id, $wikidata, $what, $candidate, $title, $stored );
			}
		);
		if ( null !== $staged ) {
			$this->discard( (string) $staged['tmp'] );
		}
		// It has a name of its own, so no earlier photograph goes with it.
		if ( is_wp_error( $result ) && '' !== $stored ) {
			$this->storage()->delete_file( $stored );
		}
		return $result;
	}

	/**
	 * Write the chosen fields and where they come from.
	 *
	 * @param int                 $author_id Author ID, whose row is locked.
	 * @param string              $wikidata  Chosen QID.
	 * @param list<string>        $what      Chosen fields.
	 * @param array<string,mixed> $candidate Candidate record.
	 * @param string              $title     Wikipedia article title of the text.
	 * @param string              $saved     Where the photograph was stored, or nothing.
	 * @return array<string,mixed>|WP_Error
	 */
	private function write_choice( int $author_id, string $wikidata, array $what, array $candidate, string $title, string $saved ): array|WP_Error {
		$borrowed = $this->store()->borrowed( $author_id );
		if ( null === $borrowed ) {
			return self::unavailable();
		}
		$columns = array();
		foreach ( $what as $field ) {
			if ( 'photo' === $field ) {
				$columns['photo_path']    = $saved;
				$columns['og_photo_path'] = $saved;
				$columns['override_photo'] = 1;
				$borrowed['photo'] = array(
					'page'        => (string) ( $candidate['picture']['page'] ?? '' ),
					'by'          => (string) ( $candidate['picture']['by'] ?? '' ),
					'licence'     => (string) ( $candidate['picture']['licence'] ?? '' ),
					'licence_url' => (string) ( $candidate['picture']['licence_url'] ?? '' ),
					'path'        => $saved,
				);
			} elseif ( 'bio' === $field ) {
				$text = (string) ( $candidate['bio']['text'] ?? '' );
				if ( '' === trim( $text ) ) {
					return new WP_Error( 'people_nothing_found', __( 'There is no text to take for this person.', 'free-library' ), array( 'status' => 400 ) );
				}
				// As a text that somebody types here is kept, so that saving it unchanged leaves it as it is.
				$columns['bio']          = wp_kses_post( $text );
				$columns['override_bio'] = 1;
				$borrowed['bio']         = array(
					'page'        => (string) ( $candidate['bio']['page'] ?? '' ),
					'title'       => $title,
					'lang'        => (string) ( $candidate['bio']['lang'] ?? '' ),
					'revision'    => (int) ( $candidate['bio']['revision'] ?? 0 ),
					'licence'     => Free_Library_People_Lookup_Client::LICENCE,
					'licence_url' => Free_Library_People_Lookup_Client::LICENCE_URL,
					'mark'        => self::mark( $columns['bio'] ),
				);
			} elseif ( 'dates' === $field ) {
				// What Wikidata does not know takes nothing away.
				$columns += array_filter(
					array(
						'date_of_birth' => (string) ( $candidate['born'] ?? '' ),
						'date_of_death' => (string) ( $candidate['died'] ?? '' ),
					)
				);
			} elseif ( 'number' === $field ) {
				$ids  = Free_Library_Author_Identifiers::of( array( $author_id ) );
				// Written without what is there already, the other numbers would be gone.
				if ( is_wp_error( $ids ) ) {
					return self::unavailable();
				}
				$held             = $ids[ $author_id ] ?? array();
				$held['wikidata'] = $wikidata;
				$saved_ids = Free_Library_Author_Identifiers::write( $author_id, $held );
				if ( is_wp_error( $saved_ids ) ) {
					return self::unavailable();
				}
			}
		}
		$borrowed['wikidata'] = $wikidata;
		if ( ! $this->store()->save_author( $author_id, $borrowed, $columns ) ) {
			return self::unavailable();
		}
		if ( ! $this->store()->set( $author_id, 'taken', array( 'candidates' => array( $candidate ) ) ) ) {
			return self::unavailable();
		}
		$now = $this->row( $author_id );
		return array(
			'taken'   => $what,
			'state'   => 'taken',
			'credits' => $this->credits( $author_id ),
			'seen'    => null === $now ? '' : (string) $this->mark_now( $author_id, $now ),
		);
	}

	/**
	 * Ask Commons for the 500 px file and check its bytes before any author write.
	 *
	 * @param string $file Commons file name.
	 * @param string $page Commons file page, for the log-free check.
	 * @return array{tmp:string,mime:string}|WP_Error
	 */
	private function stage_photo( string $file, string $page ): array|WP_Error {
		unset( $page );
		if ( '' === $file ) {
			return new WP_Error( 'people_no_photo', __( 'There is no photograph to take for this person.', 'free-library' ), array( 'status' => 400 ) );
		}
		$answer = $this->client()->picture( $file );
		if ( 'busy' === ( $answer['state'] ?? null ) ) {
			return self::busy( (int) ( $answer['wait'] ?? 60 ) );
		}
		$picture = $answer['picture'] ?? null;
		if ( ! is_array( $picture ) || '' === (string) ( $picture['thumb'] ?? '' ) ) {
			return new WP_Error( 'people_no_photo', __( 'There is no photograph to take for this person.', 'free-library' ), array( 'status' => 400 ) );
		}
		$fetched = $this->photos()->fetch( $picture['thumb'] );
		if ( is_wp_error( $fetched ) ) {
			return new WP_Error( 'people_photo_failed', __( 'The photograph could not be copied.', 'free-library' ), array( 'status' => 502 ) );
		}
		$ext = array_search( $fetched['content_type'], array( 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif' ), true );
		if ( ! is_string( $ext ) ) {
			return new WP_Error( 'people_photo_failed', __( 'The photograph could not be copied.', 'free-library' ), array( 'status' => 502 ) );
		}
		$tmp = tempnam( sys_get_temp_dir(), 'fl_people_' );
		if ( false === $tmp || strlen( $fetched['body'] ) !== file_put_contents( $tmp, $fetched['body'] ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Bounded temporary staging for the checked author photo.
			if ( is_string( $tmp ) ) {
				$this->discard( $tmp );
			}
			return new WP_Error( 'people_photo_failed', __( 'The photograph could not be copied.', 'free-library' ), array( 'status' => 502 ) );
		}
		return array(
			'tmp'  => $tmp,
			'mime' => $fetched['content_type'],
			'ext'  => $ext,
			'body' => $fetched['body'],
		);
	}

	/**
	 * Copy the staged portrait into the author's own Library folder.
	 *
	 * @param int                 $author_id Author ID.
	 * @param string               $slug      Author slug.
	 * @param array<string,mixed>  $staged    Staged bytes and file.
	 * @return string|WP_Error Stored relative path.
	 */
	private function store_photo( int $author_id, string $slug, array $staged ): string|WP_Error {
		try {
			$storage = $this->storage();
			$folder  = $storage->get_author_folder_path( $author_id, $slug );
			$saved   = $storage->upload_file(
				array(
					'name'     => 'photo.' . $staged['ext'],
					'tmp_name' => $staged['tmp'],
					'type'     => $staged['mime'],
				),
				$folder,
				'photo.' . $staged['ext']
			);
			if ( ! is_string( $saved ) || '' === trim( $saved ) || 0 !== strpos( $saved, 'free-library/' ) || false !== strpos( $saved, "\0" ) || 1 === preg_match( '#(?:^|/)(?:\.\.?|)(?:/|$)#', $saved ) ) {
				return new WP_Error( 'people_photo_save_failed', __( 'The photograph could not be saved.', 'free-library' ), array( 'status' => 500 ) );
			}
			return $saved;
		} catch ( Throwable $error ) {
			return new WP_Error( 'people_photo_save_failed', __( 'The photograph could not be saved.', 'free-library' ), array( 'status' => 500 ) );
		}
	}

	/**
	 * Up to three ISBNs of printed works in the role of author.
	 *
	 * @param int                                     $author_id Author ID.
	 * @param string                                  $name      Author name.
	 * @param Free_Library_People_Lookup_Client       $client    Lookup client.
	 * @return array<string,mixed>|WP_Error
	 */
	private function by_isbns( int $author_id, string $name, $client ): array|WP_Error {
		global $wpdb;
		$items = (string) Free_Library_Database::instance()->get_table_name( 'items' );
		$rels  = (string) Free_Library_Database::instance()->get_table_name( 'item_author_relationships' );
		$terms = (string) Free_Library_Database::instance()->get_table_name( 'terms' );
		$tr    = (string) Free_Library_Database::instance()->get_table_name( 'term_relationships' );
		$extra = '';
		$tail  = array();
		if ( Free_Library_Own_Works::are_kept() ) {
			$known = Free_Library_Own_Works::known_sql( 'i', 0 );
			if ( is_array( $known ) ) {
				$extra = ' AND ' . $known['sql'];
				$tail  = $known['query_params'];
			}
		}
		$template = 'SELECT DISTINCT i.identifier_1 AS isbn FROM %i i
            INNER JOIN %i r ON r.item_id = i.id
            INNER JOIN %i tr ON tr.item_id = i.id
            INNER JOIN %i t ON t.term_id = tr.term_id
            WHERE r.author_id = %d AND r.author_role = %s
              AND t.taxonomy = %s AND t.logical_archetype = %s AND t.slug = %s
              AND i.status = %s AND i.visibility <> %s
              AND NULLIF(TRIM(i.identifier_1), %s) IS NOT NULL'
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed own-works SQL fragment with typed placeholders.
			. $extra .
			' ORDER BY i.id ASC LIMIT %d';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed SQL fragments and typed placeholders only.
		$sql = $wpdb->prepare(
			$template, // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed SQL fragments and typed placeholders only.
			$items,
			$rels,
			$tr,
			$terms,
			$author_id,
			'author',
			'type',
			'singular',
			'book',
			'publish',
			'private',
			'',
			...array_merge( $tail, array( self::MAX_ISBNS ) )
		);
		if ( ! is_string( $sql ) ) {
			return self::unavailable();
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared and admitted immediately above.
		$isbns = $wpdb->get_col( $sql );
		if ( ! is_array( $isbns ) || '' !== (string) $wpdb->last_error ) {
			return self::unavailable();
		}
		$found = array();
		foreach ( array_slice( $isbns, 0, self::MAX_ISBNS ) as $isbn ) {
			$answer = $client->by_isbn( (string) $isbn );
			if ( 'busy' === $answer['state'] ) {
				return self::busy( $answer['wait'] );
			}
			if ( 'failed' === $answer['state'] ) {
				return self::unavailable();
			}
			foreach ( $answer['authors'] as $author ) {
				$found[] = $author;
			}
		}
		return array( 'authors' => $found );
	}

	/**
	 * Mark of the fields a person may replace, and of those that say who the author is.
	 *
	 * @param array<string,mixed> $row      Author row.
	 * @param string              $wikidata Stored Wikidata number, when any.
	 */
	public static function mark_of_row( array $row, string $wikidata = '' ): string {
		return self::mark(
			(string) wp_json_encode(
				array(
					(string) ( $row['photo_path'] ?? '' ),
					(string) ( $row['bio'] ?? '' ),
					(string) ( $row['date_of_birth'] ?? '' ),
					(string) ( $row['date_of_death'] ?? '' ),
					$wikidata,
					(string) ( $row['name'] ?? '' ),
					(int) ( $row['network_user_id'] ?? 0 ),
				)
			)
		);
	}

	/**
	 * First sixteen characters of a SHA-256 mark.
	 *
	 * @param string $value Value as stored.
	 */
	public static function mark( string $value ): string {
		return substr( hash( 'sha256', $value ), 0, 16 );
	}

	/** Language of the library, or English. */
	private static function library_language(): string {
		// That of the site: whoever looks may read the screens in another one, and the text is for everybody.
		$lang = strtolower( (string) strtok( (string) get_locale(), '_-' ) );
		return 1 === preg_match( '/^[a-z]{2,3}$/D', $lang ) ? $lang : 'en';
	}

	/**
	 * One author row as an array, or null when there is none or the read failed.
	 *
	 * @return array<string,mixed>|null
	 */
	private function row( int $author_id ): ?array {
		global $wpdb;
		if ( $author_id < 1 ) {
			return null;
		}
		$sql = $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $this->store()->authors_table_name(), $author_id );
		if ( ! is_string( $sql ) ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared and admitted immediately above.
		$row = $wpdb->get_row( $sql, ARRAY_A );
		return is_array( $row ) && '' === (string) $wpdb->last_error ? $row : null;
	}

	/** Kept answer key for one account and one author. */
	private function transient_key( int $author_id ): string {
		$user = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		return self::TRANSIENT_PREFIX . $user . '_' . $author_id;
	}

	/** Lookup client, on the guarded HTTP port. */
	private function client(): object {
		if ( ! isset( $this->ports['client'] ) ) {
			$this->ports['client'] = new Free_Library_People_Lookup_Client( new Free_Library_Source_HTTP( new Free_Library_Source_Egress() ) );
		}
		return is_callable( $this->ports['client'] ) ? call_user_func( $this->ports['client'] ) : $this->ports['client'];
	}

	/** Portrait fetcher. */
	private function photos(): object {
		if ( ! isset( $this->ports['photos'] ) ) {
			$this->ports['photos'] = new Free_Library_People_Photo_Fetcher( new Free_Library_Source_HTTP( new Free_Library_Source_Egress() ) );
		}
		return is_callable( $this->ports['photos'] ) ? call_user_func( $this->ports['photos'] ) : $this->ports['photos'];
	}

	/** Lookup store. */
	private function store(): Free_Library_People_Lookup_Store {
		if ( ! isset( $this->ports['store'] ) ) {
			$this->ports['store'] = new Free_Library_People_Lookup_Store();
		}
		return $this->ports['store'];
	}

	/** Local author-photo storage. */
	private function storage(): object {
		if ( ! isset( $this->ports['storage'] ) ) {
			$this->ports['storage'] = new Free_Library_Local_Storage();
		}
		return is_callable( $this->ports['storage'] ) ? call_user_func( $this->ports['storage'] ) : $this->ports['storage'];
	}

	/** Remove a staged temporary file. */
	private function discard( string $path ): void {
		if ( '' !== $path && is_file( $path ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Removes only this call's own temporary file.
			@unlink( $path );
		}
	}

	/** A service that asked to be left alone. */
	private static function busy( int $wait ): WP_Error {
		return new WP_Error(
			'people_lookup_busy',
			__( 'The lookup service is busy. Try again shortly.', 'free-library' ),
			array(
				'status' => 503,
				'wait'   => max( 1, $wait ),
			)
		);
	}

	/** No such author. */
	public static function missing(): WP_Error {
		return new WP_Error( 'rest_author_not_found', __( 'Author not found.', 'free-library' ), array( 'status' => 404 ) );
	}

	/** The store could not be read or written. */
	private static function unavailable(): WP_Error {
		return new WP_Error( 'people_lookup_unavailable', __( 'The lookup could not be completed.', 'free-library' ), array( 'status' => 503 ) );
	}
}
