<?php
/**
 * Native Library authority and metadata bridge for passive translation runs.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/core/class-free-library-own-works.php';
require_once dirname( __DIR__ ) . '/core/class-free-library-recommendations.php';

/**
 * Native authority boundary consumed by the translation-run coordinator.
 */
interface Free_Library_Translation_Run_Domain_Interface {
	/**
	 * @return bool Whether canonical localization storage is ready.
	 */
	public function schema_ready(): bool;

	/**
	 * @param string $language Normalized language tag.
	 * @return string|WP_Error enabled, disabled, missing, or an unavailable registry.
	 */
	public function target_language_status( string $language );

	/**
	 * @param int $item_id Item identifier.
	 * @param int $actor   Explicit acting WordPress user.
	 * @return bool Whether the actor may edit the ordinary Library item.
	 */
	public function can_edit_item( int $item_id, int $actor ): bool;

	/**
	 * @param int    $item_id Item identifier.
	 * @param string $target  Normalized target language.
	 * @param int    $actor   Explicit acting WordPress user.
	 * @return array<string,mixed>|WP_Error Current item snapshot or a bounded refusal.
	 */
	public function snapshot( int $item_id, string $target, int $actor );

	/**
	 * Publish one composed translation as a model's, in one transaction.
	 *
	 * @param int    $item_id                Item identifier.
	 * @param string $target                 Normalized target language.
	 * @param string $title                  Composed plain-text title.
	 * @param string $description            Composed HTML description.
	 * @param string $source_hash            Current source hash.
	 * @param int    $owner                  Run owner recorded as the publisher.
	 * @param string $worker                 Worker label recorded with the version.
	 * @param bool   $replace_person_version Whether to replace a person's working text.
	 * @param int    $expected_revision    Snapshot revision to fence the publication, or zero.
	 * @return array<string,mixed>|WP_Error Published localization or a bounded failure.
	 */
	public function publish( int $item_id, string $target, string $title, string $description, string $source_hash, int $owner, string $worker, bool $replace_person_version = false, int $expected_revision = 0 );

	/**
	 * Record one machine check on the item's live version.
	 *
	 * @param int                 $item_id    Item identifier.
	 * @param string              $target     Normalized target language.
	 * @param int                 $version_id The version the check read.
	 * @param array<string,mixed> $check      at, by, doubts, note and worker.
	 * @return array<string,mixed>|WP_Error Recorded version or a bounded failure.
	 */
	public function record_check( int $item_id, string $target, int $version_id, array $check );

	/**
	 * Read the Library item ids within one bounded inclusive range.
	 *
	 * @param int $low  Lowest id.
	 * @param int $high Highest id.
	 * @return list<int> Existing item ids.
	 * @throws RuntimeException When the range cannot be read.
	 */
	public function item_ids_between( int $low, int $high ): array;

	/**
	 * Read the largest Library item id.
	 *
	 * @return int Largest id, or zero when the catalogue is empty.
	 * @throws RuntimeException When the maximum cannot be read.
	 */
	public function largest_item_id(): int;

	/**
	 * Return the owner declaration a run selector is normalised against.
	 *
	 * @return array{name:string,kinds:list<string>,max_limit:int} Selector owner.
	 */
	public function selector_owner(): array;

	/**
	 * Read one bounded page of selector candidates in ascending item order.
	 *
	 * @param array<string,mixed> $selector Normalized selector.
	 * @param int                 $after    Last examined item, or zero.
	 * @param int                 $examine  Maximum items to return.
	 * @param string              $source   Normalized source language.
	 * @param int                 $actor    Explicit acting WordPress user.
	 * @return list<array<string,mixed>>|WP_Error Candidate rows or an unavailable read.
	 */
	public function selector_items( array $selector, int $after, int $examine, string $source, int $actor );

	/**
	 * Count what a selector start would take, by SQL counts in bounded memory.
	 *
	 * @param array<string,mixed> $selector                Normalized selector without limit.
	 * @param bool                $replace_person_version  Whether a person's text is replaced.
	 * @param string              $source                  Normalized source language.
	 * @param int                 $actor                   Explicit acting WordPress user.
	 * @return array{counts:array<string,int>,total:int}|WP_Error Counts or an unavailable read.
	 */
	public function selector_overview( array $selector, bool $replace_person_version, string $source, int $actor );

	/**
	 * Read one bounded page of check candidates in ascending item order.
	 *
	 * @param array<string,mixed> $selector Normalized check selector.
	 * @param int                 $after    Last examined item, or zero.
	 * @param int                 $examine  Maximum items to return.
	 * @param string              $source   Normalized source language.
	 * @param int                 $actor    Explicit acting WordPress user.
	 * @return list<array<string,mixed>>|WP_Error Candidate rows or an unavailable read.
	 */
	public function check_selector_items( array $selector, int $after, int $examine, string $source, int $actor );

	/**
	 * Count what a check selector start would take, by one SQL aggregate.
	 *
	 * The answer is an upper bound of what a start takes, not the start's own
	 * count. `unchecked` is the item-level definition, and a start may still skip
	 * a counted item for a field whose English moved (`source_changed`, F1), a
	 * person's passage, or a text the contract refuses. The per-field comparison
	 * F1 applies needs each field's current fingerprint, which only PHP can
	 * compute, so no SQL matches it exactly; the aggregate therefore counts
	 * rather than approximates. `is_stale` is row-level and can stay set after an
	 * English change is reverted, so filtering on it would leave out items a
	 * start takes: the worse error.
	 *
	 * @param array<string,mixed> $selector Normalized check selector without limit.
	 * @param string              $source   Normalized source language.
	 * @param int                 $actor    Explicit acting WordPress user.
	 * @return array{counts:array<string,int>,total:int}|WP_Error Counts or an unavailable read.
	 */
	public function check_selector_overview( array $selector, string $source, int $actor );

	/**
	 * @param int    $item_id           Item identifier.
	 * @param string $target            Normalized target language.
	 * @param string $title             Validated plain-text title.
	 * @param string $description       Validated HTML description.
	 * @param string $source_hash            Frozen source hash.
	 * @param int    $expected_revision      Frozen expected content revision.
	 * @param bool   $replace_person_version Whether to replace a person's working text.
	 * @return array<string,mixed>|WP_Error Saved localization or a bounded failure.
	 */
	public function save( int $item_id, string $target, string $title, string $description, string $source_hash, int $expected_revision, bool $replace_person_version = false );

	/**
	 * @param int         $item_id  Item identifier.
	 * @param string      $target   Normalized target language.
	 * @param int         $revision Saved content revision.
	 * @param string|null $worker   Run worker label handing the text in, or null.
	 * @return array<string,mixed>|WP_Error Observed localization or a bounded failure.
	 */
	public function transition_in_review( int $item_id, string $target, int $revision, ?string $worker = null );

	/**
	 * Count the items an ordinary run could take and their localization states.
	 *
	 * @param string $target Normalized target language.
	 * @param int    $actor  Explicit acting WordPress user.
	 * @return array<string,int>|WP_Error Counts or an unavailable read.
	 */
	public function overview( string $target, int $actor );
}

/**
 * Re-reads current Library authority and delegates saves to the localization service.
 *
 * Every method reads current native state. A frozen run snapshot is never
 * treated as an authorization grant.
 */
final class Free_Library_Translation_Run_Domain implements Free_Library_Translation_Run_Domain_Interface {
	/**
	 * Rows read per keyset page when a scan must stay bounded.
	 */
	private const SCAN_PAGE_SIZE = 500;

	/**
	 * Localization service used for item reads and guarded writes.
	 *
	 * @var Free_Library_Localization_Service
	 */
	private $localizations;

	/**
	 * Request-local classifier-confirmed linked item identifiers.
	 *
	 * @var list<int>|null
	 */
	private $linked_item_ids = null;

	/**
	 * Build the bridge over the canonical localization service.
	 *
	 * @param Free_Library_Localization_Service|null $localizations Optional injected service.
	 */
	public function __construct( $localizations = null ) {
		$this->localizations = $localizations instanceof Free_Library_Localization_Service
			? $localizations
			: new Free_Library_Localization_Service();
	}

	/**
	 * Check whether the canonical localization schema is ready.
	 *
	 * @return bool Whether localization storage is usable.
	 */
	public function schema_ready(): bool {
		return $this->localizations->schema_ready();
	}

	/**
	 * Resolve a normalized target language against the live content registry.
	 *
	 * @param string $language Normalized language tag.
	 * @return string|WP_Error enabled, disabled, missing, or an unavailable registry.
	 */
	public function target_language_status( string $language ) {
		if ( '' === $language || 'und' === $language ) {
			return 'missing';
		}
		$records = free_library_read_content_language_records();
		if ( ! is_array( $records ) ) {
			return new WP_Error( 'translation_languages_unavailable', __( 'The content-language registry is unavailable.', 'free-library' ), array( 'status' => 503 ) );
		}
		foreach ( $records as $record ) {
			if ( ( $record['language_code'] ?? '' ) !== $language ) {
				continue;
			}
			return ! empty( $record['enabled'] ) ? 'enabled' : 'disabled';
		}
		return 'missing';
	}

	/**
	 * Check whether the actor may edit the item's ordinary Library record.
	 *
	 * LMS-owned and ambiguous markers intentionally retain their own refusal.
	 *
	 * @param int $item_id Item identifier.
	 * @param int $actor   Explicit acting WordPress user.
	 * @return bool Whether ordinary edit authority exists.
	 */
	public function can_edit_item( int $item_id, int $actor ): bool {
		$item = $this->localizations->get_item_row( $item_id );
		if ( ! is_array( $item ) ) {
			return false;
		}
		return $this->may_edit_ordinary( $item, $actor );
	}

	/**
	 * Re-read one item's current source, authority and evidence.
	 *
	 * @param int    $item_id Item identifier.
	 * @param string $target  Normalized target language.
	 * @param int    $actor   Explicit acting WordPress user.
	 * @return array<string,mixed>|WP_Error Item snapshot or a bounded refusal.
	 */
	public function snapshot( int $item_id, string $target, int $actor ) {
		$item = $this->localizations->get_item_row( $item_id );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		if ( ! is_array( $item ) ) {
			return $this->refusal( 'unavailable', 404 );
		}
		$refusal = $this->item_refusal( $item, $target, $actor );
		if ( null !== $refusal ) {
			return $this->refusal( $refusal['reason'], $refusal['status'] );
		}

		$source_language = free_library_normalize_language_code( $item['language_code'] ?? '', 'und' );
		$existing        = $this->localizations->get_localization( $item_id, $target );
		if ( is_wp_error( $existing ) ) {
			return $existing;
		}
		$hashes      = $this->localizations->unit_hashes( $item );
		$translation = null;
		if ( is_array( $existing ) ) {
			$stored = is_string( $existing['working_unit_hashes'] ?? null ) && '' !== $existing['working_unit_hashes']
				? json_decode( (string) $existing['working_unit_hashes'], true, 64 )
				: null;
			if ( ! is_array( $stored ) && is_string( $existing['published_unit_hashes'] ?? null ) && '' !== $existing['published_unit_hashes'] ) {
				$stored = json_decode( (string) $existing['published_unit_hashes'], true, 64 );
			}
			$translation = array(
				'title'                 => (string) ( $existing['title'] ?? '' ),
				'description'           => (string) ( $existing['description'] ?? '' ),
				'field_hashes'          => is_array( $stored ) ? $stored : array(),
				'content_revision'      => (int) ( $existing['content_revision'] ?? 0 ),
				'source_hash'           => (string) ( $existing['source_hash'] ?? '' ),
				'published_revision'    => (int) ( $existing['published_revision'] ?? 0 ),
				'published_title'       => (string) ( $existing['published_title'] ?? '' ),
				'published_description' => (string) ( $existing['published_description'] ?? '' ),
				'working_written_as'    => (string) ( $existing['working_written_as'] ?? '' ),
			);
		}

		$person = array(
			'working'          => false,
			'working_passages' => array(),
			'live_passages'    => array(),
		);
		if ( is_array( $existing ) ) {
			$working_passages = $this->localizations->person_passage_fields( $item, $existing );
			if ( is_wp_error( $working_passages ) ) {
				return $working_passages;
			}
			$live_passages = $this->localizations->person_passage_fields( $item, $existing, true );
			if ( is_wp_error( $live_passages ) ) {
				return $live_passages;
			}
			$person = array(
				'working'          => 'person' === ( $existing['working_written_as'] ?? null ),
				'working_passages' => $working_passages,
				'live_passages'    => $live_passages,
			);
		}

		$english = array(
			'title'       => (string) ( $item['title'] ?? '' ),
			'description' => (string) ( $item['description'] ?? '' ),
		);
		$live    = null;
		if ( is_array( $existing ) && (int) ( $existing['published_version_id'] ?? 0 ) > 0 ) {
			$live = $this->live_version( $item_id, $target, (int) $existing['published_version_id'] );
			if ( is_wp_error( $live ) ) {
				return $live;
			}
		}
		$person_fields = array_values(
			array_unique(
				array_merge(
					$person['working_passages'],
					$person['live_passages']
				)
			)
		);

		return array(
			'item_id'           => $item_id,
			'source_language'   => $source_language,
			'source_hash'       => (string) $this->localizations->get_source_hash( $item ),
			'expected_revision' => is_array( $existing ) ? (int) ( $existing['content_revision'] ?? 0 ) : (int) ( $item['content_revision'] ?? 0 ),
			'title'             => $english['title'],
			'description'       => $english['description'],
			'field_hashes'      => $hashes,
			'translation'       => $translation,
			'person'            => $person,
			'check'             => self::check_input( is_array( $existing ) ? $existing : array(), $live, $english, $person_fields ),
			'authors'           => $this->item_authors( $item_id ),
			'item_type'         => $this->item_type( $item_id ),
			'collections'       => $this->item_collections( $item_id ),
		);
	}

	/**
	 * Read the item's live version row, or null when it is absent.
	 *
	 * @param int    $item_id    Item identifier.
	 * @param string $target     Normalized target language.
	 * @param int    $version_id The version the localization row calls live.
	 * @return array{id:int,mode:string,machine_check:?string,unit_hashes:?string,replaced_at:?string}|null|WP_Error Version, absence or an unavailable read.
	 */
	private function live_version( int $item_id, string $target, int $version_id ) {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_row' ) || ! method_exists( $wpdb, 'prepare' ) ) {
			return null;
		}
		$table            = Free_Library_Database::instance()->get_table_name( 'item_localization_versions' );
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Request-local live-version read of the canonical row.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The versions table identifier is fixed by Free_Library_Database; the identifiers remain typed placeholders.
				"SELECT id, mode, machine_check, unit_hashes, replaced_at FROM {$table} WHERE id = %d AND item_id = %d AND language_code = %s",
				$version_id,
				$item_id,
				$target
			),
			ARRAY_A
		);
		if ( ! is_array( $row ) || ! $this->diagnostic_is_clear( $wpdb ) ) {
			return $this->diagnostic_is_clear( $wpdb ) ? null : $this->overview_unavailable();
		}
		return array(
			'id'            => (int) $row['id'],
			'mode'          => (string) ( $row['mode'] ?? '' ),
			'machine_check' => is_string( $row['machine_check'] ?? null ) ? (string) $row['machine_check'] : null,
			'unit_hashes'   => is_string( $row['unit_hashes'] ?? null ) ? (string) $row['unit_hashes'] : null,
			'replaced_at'   => is_string( $row['replaced_at'] ?? null ) ? (string) $row['replaced_at'] : null,
		);
	}

	/**
	 * Decide one item's text under check, exactly as a check run reads it.
	 *
	 * A model's real draft wins: its working text with the model's label,
	 * differing from the live text (a working text equal to the live text is
	 * the live text), or with nothing live and not empty. Otherwise a live
	 * text a model published without a machine check is the text under check.
	 * The comparison is byte for byte, so a case-only change is a draft.
	 *
	 * @param array<string,mixed>        $loc           Raw localization row, or an empty array.
	 * @param array<string,mixed>|null   $live          The live version row, if any.
	 * @param array<string,string>       $english       Field => English text.
	 * @param list<string>               $person_fields The item's person's passages.
	 * @return array{item_id:int,text:string,version_id:int,current:array<string,string>,english:array<string,string>,hashes:array<string,string>,person:list<string>} The check input.
	 */
	public static function check_input( array $loc, ?array $live, array $english, array $person_fields ): array {
		$live_revision = (int) ( $loc['published_revision'] ?? 0 );
		$written_as    = (string) ( $loc['working_written_as'] ?? '' );
		$working       = array(
			'title'       => (string) ( $loc['title'] ?? '' ),
			'description' => (string) ( $loc['description'] ?? '' ),
		);
		$live_text     = array(
			'title'       => (string) ( $loc['published_title'] ?? '' ),
			'description' => (string) ( $loc['published_description'] ?? '' ),
		);
		$draft         = 'model' === $written_as && (
			( $live_revision > 0 && ( $working['title'] !== $live_text['title'] || $working['description'] !== $live_text['description'] ) )
			|| ( $live_revision < 1 && ( '' !== trim( $working['title'] ) || '' !== trim( $working['description'] ) ) )
		);
		$text     = '';
		$version  = 0;
		$current  = array();
		$hashes   = array();
		if ( $draft ) {
			$text    = 'working';
			$current = $working;
			$hashes  = self::decoded_hashes( $loc['working_unit_hashes'] ?? null );
		} else {
			$machine_check = is_array( $live ) ? ( $live['machine_check'] ?? null ) : null;
			if (
				$live_revision > 0
				&& is_array( $live )
				&& 'model' === (string) ( $live['mode'] ?? '' )
				&& 'model' === (string) ( $loc['published_mode'] ?? '' )
				&& null === ( $live['replaced_at'] ?? null )
				&& ( null === $machine_check || '' === $machine_check )
			) {
				$text    = 'live';
				$version = (int) ( $live['id'] ?? 0 );
				$current = $live_text;
				$hashes  = self::decoded_hashes( $live['unit_hashes'] ?? null );
			}
		}
		return array(
			'item_id'    => (int) ( $loc['item_id'] ?? 0 ),
			'text'       => $text,
			'version_id' => $version,
			'current'    => $current,
			'english'    => array(
				'title'       => (string) ( $english['title'] ?? '' ),
				'description' => (string) ( $english['description'] ?? '' ),
			),
			'hashes'     => $hashes,
			'person'     => array_map( 'strval', $person_fields ),
		);
	}

	/**
	 * Read one item's author names in relation order.
	 *
	 * @param int $item_id Item identifier.
	 * @return list<string> Author names.
	 */
	private function item_authors( int $item_id ): array {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_col' ) || ! method_exists( $wpdb, 'prepare' ) ) {
			return array();
		}
		$relations = Free_Library_Database::instance()->get_table_name( 'item_author_relationships' );
		$authors   = Free_Library_Database::instance()->get_table_name( 'authors' );
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed table identifiers with typed placeholders.
		$sql   = "SELECT COALESCE(NULLIF(r.display_name, ''), a.name) FROM {$relations} r INNER JOIN {$authors} a ON a.id = r.author_id WHERE r.item_id = %d AND r.author_role = %s ORDER BY r.sort_order ASC, r.id ASC";
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- The prepared statement is the literal above with typed placeholders.
		$names = $wpdb->get_col( $wpdb->prepare( $sql, $item_id, 'author' ) );
		if ( ! is_array( $names ) || ! $this->diagnostic_is_clear( $wpdb ) ) {
			return array();
		}
		return array_values( array_filter( array_map( 'strval', $names ) ) );
	}

	/**
	 * Read one item's type term name.
	 *
	 * @param int $item_id Item identifier.
	 * @return string Type name.
	 */
	private function item_type( int $item_id ): string {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_var' ) || ! method_exists( $wpdb, 'prepare' ) ) {
			return '';
		}
		$terms      = Free_Library_Database::instance()->get_table_name( 'terms' );
		$relations  = Free_Library_Database::instance()->get_table_name( 'term_relationships' );
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed table identifiers with typed placeholders.
		$sql  = "SELECT t.name FROM {$terms} t INNER JOIN {$relations} r ON r.term_id = t.term_id WHERE r.item_id = %d AND t.taxonomy = %s ORDER BY t.name ASC LIMIT 1";
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- The prepared statement is the literal above with typed placeholders.
		$name = $wpdb->get_var( $wpdb->prepare( $sql, $item_id, 'type' ) );
		return is_string( $name ) && $this->diagnostic_is_clear( $wpdb ) ? $name : '';
	}

	/**
	 * Read one item's collection titles in name order.
	 *
	 * @param int $item_id Item identifier.
	 * @return list<string> Collection titles.
	 */
	private function item_collections( int $item_id ): array {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_col' ) || ! method_exists( $wpdb, 'prepare' ) ) {
			return array();
		}
		$collections = Free_Library_Database::instance()->get_table_name( 'collections' );
		$relations   = Free_Library_Database::instance()->get_table_name( 'collection_relationships' );
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed table identifiers with a typed placeholder.
		$sql   = "SELECT c.title FROM {$collections} c INNER JOIN {$relations} r ON r.collection_id = c.id WHERE r.item_id = %d ORDER BY c.title ASC";
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- The prepared statement is the literal above with a typed placeholder.
		$names = $wpdb->get_col( $wpdb->prepare( $sql, $item_id ) );
		if ( ! is_array( $names ) || ! $this->diagnostic_is_clear( $wpdb ) ) {
			return array();
		}
		return array_values( array_filter( array_map( 'strval', $names ) ) );
	}

	/**
	 * Publish one composed translation as a model's, in one transaction.
	 *
	 * The canonical publication writes over an existing row; an item with no
	 * row in the target language is created first as a model's working text, so
	 * a run publishing a `missing` item works where a bare publication cannot.
	 *
	 * @param int    $item_id     Item identifier.
	 * @param string $target      Normalized target language.
	 * @param string $title       Composed plain-text title.
	 * @param string $description Composed HTML description.
	 * @param string $source_hash Current source hash.
	 * @param int    $owner       Run owner recorded as the publisher.
	 * @param string $worker      Worker label recorded with the version.
	 * @param bool   $replace_person_version Whether to replace a person's working text.
	 * @return array<string,mixed>|WP_Error Published localization or a bounded failure.
	 */
	public function publish( int $item_id, string $target, string $title, string $description, string $source_hash, int $owner, string $worker, bool $replace_person_version = false, int $expected_revision = 0 ) {
		$existing = $this->localizations->get_localization( $item_id, $target );
		if ( is_wp_error( $existing ) ) {
			return $existing;
		}
		if ( null === $existing ) {
			$item = $this->localizations->get_item_row( $item_id );
			if ( is_wp_error( $item ) ) {
				return $item;
			}
			if ( ! is_array( $item ) ) {
				return new WP_Error( 'rest_item_not_found', __( 'Invalid item ID.', 'free-library' ), array( 'status' => 404 ) );
			}
			// The canonical save guards a new row on the item's own content
			// revision, not on 0, so it is read rather than assumed.
			$created = $this->save( $item_id, $target, $title, $description, $source_hash, (int) ( $item['content_revision'] ?? 0 ), false );
			if ( is_wp_error( $created ) ) {
				return $created;
			}
		}
		$published = $this->localizations->publish_localization(
			$item_id,
			$target,
			array(
				'title'       => $title,
				'description' => $description,
				'source_hash' => $source_hash,
			),
			'run',
			$owner,
			$worker,
			$replace_person_version,
			$expected_revision > 0 ? array( 'expected_revision' => $expected_revision ) : array()
		);
		if ( is_wp_error( $published ) && in_array( $published->get_error_code(), array( 'review_person_version_present', 'review_forbidden' ), true ) ) {
			return new WP_Error( 'person_version', __( 'A person wrote this translation.', 'free-library' ), array( 'status' => 409, 'reason' => 'person_version' ) );
		}
		return $published;
	}

	/**
	 * Decide one item row's eligibility for an ordinary passive run.
	 *
	 * snapshot() and overview() share this predicate, so a count and a leased
	 * unit can never disagree about LMS ownership, ordinary write authority or
	 * the language pair. It reads only the supplied row: the editor and
	 * administrator audience that overview() serves never needs a further item
	 * lookup, and snapshot() has already loaded the row.
	 *
	 * Ordinary authority is evaluated once per row. Repeating it on the raw row
	 * would add exactly one rule, the editorial-selection veto, which is
	 * checked here instead of running the whole permission evaluation twice.
	 *
	 * @param array<string,mixed> $item   Raw item row.
	 * @param string              $target Normalized target language.
	 * @param int                 $actor  Explicit acting WordPress user.
	 * @return array{reason:string,status:int}|null Refusal, or null when eligible.
	 */
	private function item_refusal( array $item, string $target, int $actor ): ?array {
		if ( ! $this->may_edit_ordinary( $item, $actor ) ) {
			// Missing and forbidden items stay indistinguishable.
			return array(
				'reason' => 'unavailable',
				'status' => 404,
			);
		}

		$projection = Free_Library_LMS_Projection_Classifier::classify( $item );
		if ( 'owned' === $projection['kind'] ) {
			return array(
				'reason' => 'lms_owned',
				'status' => 409,
			);
		}
		if ( 'ambiguous' === $projection['kind'] ) {
			return array(
				'reason' => 'ambiguous',
				'status' => 409,
			);
		}

		if ( is_wp_error( free_library_assert_item_library_writable( $item ) ) ) {
			return array(
				'reason' => 'unavailable',
				'status' => 404,
			);
		}

		if ( 'editorial' === Free_Library_Recommendations::kind( $item ) && ! Free_Library_Recommendations::can_curate( $actor ) ) {
			return array(
				'reason' => 'unavailable',
				'status' => 404,
			);
		}

		$source_language = free_library_normalize_language_code( $item['language_code'] ?? '', 'und' );
		if ( 'und' === $source_language ) {
			return array(
				'reason' => 'source_undefined',
				'status' => 409,
			);
		}
		if ( $source_language === $target ) {
			return array(
				'reason' => 'target_matches_source',
				'status' => 409,
			);
		}

		return null;
	}

	/**
	 * Save one validated draft with frozen guards and MCP provenance.
	 *
	 * @param int    $item_id           Item identifier.
	 * @param string $target            Normalized target language.
	 * @param string $title             Validated plain-text title.
	 * @param string $description       Validated HTML description.
	 * @param string $source_hash       Frozen source hash.
	 * @param int    $expected_revision Frozen expected content revision.
	 * @return array<string,mixed>|WP_Error Saved localization or a bounded failure.
	 */
	public function save( int $item_id, string $target, string $title, string $description, string $source_hash, int $expected_revision, bool $replace_person_version = false ) {
		$saved = $this->localizations->save_localization(
			$item_id,
			$target,
			array(
				'title'                  => $title,
				'description'            => $description,
				'source_hash'            => $source_hash,
				'expected_revision'      => $expected_revision,
				'replace_person_version' => $replace_person_version,
			),
			'run'
		);
		if ( is_wp_error( $saved ) && in_array( $saved->get_error_code(), array( 'review_person_version_present', 'review_forbidden' ), true ) ) {
			// A run never replaces a person's text: TR-24b owns the wider
			// person rule, and this packet records only the conflict ending.
			return new WP_Error( 'person_version', __( 'A person wrote this translation.', 'free-library' ), array( 'status' => 409, 'reason' => 'person_version' ) );
		}
		return $saved;
	}

	/**
	 * Move one freshly saved localization into review.
	 *
	 * A run's ending hands the text in as a model's: no person handed it in,
	 * and the workers that wrote it are named so people read "Handed in by a
	 * model" rather than a person's name.
	 *
	 * @param int         $item_id  Item identifier.
	 * @param string      $target   Normalized target language.
	 * @param int         $revision Saved content revision.
	 * @param string|null $worker   Run worker label handing the text in, or null.
	 * @return array<string,mixed>|WP_Error Observed localization or a bounded failure.
	 */
	public function transition_in_review( int $item_id, string $target, int $revision, ?string $worker = null ) {
		return $this->localizations->transition(
			$item_id,
			$target,
			'in_review',
			$revision,
			false,
			array(
				'by'     => null,
				'via'    => 'agent',
				'worker' => $worker,
			)
		);
	}

	/**
	 * Count the items an ordinary run could take for one target language.
	 *
	 * The population is the item predicate shared with snapshot(), applied in
	 * PHP to one row query instead of an SQL approximation of the LMS rules.
	 * Counts then come from one aggregate read per 500 eligible IDs, so no item
	 * is read or counted individually.
	 *
	 * @param string $target Normalized target language.
	 * @param int    $actor  Explicit acting WordPress user.
	 * @return array<string,int>|WP_Error Counts or an unavailable read.
	 */
	public function overview( string $target, int $actor ) {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_results' ) || ! method_exists( $wpdb, 'prepare' ) ) {
			return $this->overview_unavailable();
		}
		$items         = Free_Library_Database::instance()->get_table_name( 'items' );
		$localizations = Free_Library_Database::instance()->get_table_name( 'item_localizations' );

		$counts = array(
			'eligible'  => 0,
			'missing'   => 0,
			'draft'     => 0,
			'in_review' => 0,
			'published' => 0,
			'stale'     => 0,
		);
		$stored = 0;
		$after  = 0;
		do {
			// The columns are exactly the ones the predicate reads: identity and
			// language, the LMS marker and recommendation provenance that classify
			// the row, and the ownership fields behind ordinary edit authority.
			// One keyset page keeps memory bounded however large the catalogue is.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Request-local candidate read for a read-only count.
			$wpdb->last_error = '';
			$rows             = $wpdb->get_results(
				$wpdb->prepare( 'SELECT id, language_code, extra_data, lms_mode, author_id, status, visibility, is_recommendation FROM %i WHERE id > %d ORDER BY id ASC LIMIT %d', $items, $after, self::SCAN_PAGE_SIZE ),
				ARRAY_A
			);
			if ( ! is_array( $rows ) || ! $this->diagnostic_is_clear( $wpdb ) ) {
				return $this->overview_unavailable();
			}

			$eligible = array();
			$progress = false;
			foreach ( $rows as $row ) {
				if ( ! is_array( $row ) || (int) ( $row['id'] ?? 0 ) < 1 || (int) $row['id'] <= $after ) {
					continue;
				}
				$after    = (int) $row['id'];
				$progress = true;
				if ( null === $this->item_refusal( $row, $target, $actor ) ) {
					$eligible[] = (int) $row['id'];
				}
			}
			$counts['eligible'] += count( $eligible );
			if ( array() !== $eligible ) {
				$aggregate = $this->localization_totals( $localizations, $target, $eligible );
				if ( is_wp_error( $aggregate ) ) {
					return $aggregate;
				}
				$stored                 += $aggregate['stored'];
				$counts['draft']        += $aggregate['draft'];
				$counts['in_review']    += $aggregate['in_review'];
				$counts['published']    += $aggregate['published'];
				$counts['stale']        += $aggregate['stale'];
			}
		} while ( count( $rows ) === self::SCAN_PAGE_SIZE && $progress );
		$counts['missing'] = $counts['eligible'] - $stored;

		return $counts;
	}

	/**
	 * Record one machine check on the item's live version.
	 *
	 * @param int                 $item_id    Item identifier.
	 * @param string              $target     Normalized target language.
	 * @param int                 $version_id The version the check read.
	 * @param array<string,mixed> $check      at, by, doubts, note and worker.
	 * @return array<string,mixed>|WP_Error Recorded version or a bounded failure.
	 */
	public function record_check( int $item_id, string $target, int $version_id, array $check ) {
		return $this->localizations->record_check( $item_id, $target, $version_id, $check );
	}

	/**
	 * Read the Library item ids within one bounded inclusive range.
	 *
	 * @param int $low  Lowest id.
	 * @param int $high Highest id.
	 * @return list<int> Existing item ids.
	 * @throws RuntimeException When the range cannot be read.
	 */
	public function item_ids_between( int $low, int $high ): array {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_col' ) || ! method_exists( $wpdb, 'prepare' ) ) {
			return array();
		}
		$items            = Free_Library_Database::instance()->get_table_name( 'items' );
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Request-local bounded id read for a probe's identifier.
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE id BETWEEN %d AND %d ORDER BY id ASC', $items, $low, $high ) );
		if ( ! is_array( $ids ) || ! $this->diagnostic_is_clear( $wpdb ) ) {
			throw new RuntimeException( 'The item id range could not be read.' );
		}
		return array_values( array_map( 'intval', $ids ) );
	}

	/**
	 * Read the largest Library item id.
	 *
	 * @return int Largest id, or zero when the catalogue is empty.
	 * @throws RuntimeException When the maximum cannot be read.
	 */
	public function largest_item_id(): int {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_var' ) || ! method_exists( $wpdb, 'prepare' ) ) {
			return 0;
		}
		$items            = Free_Library_Database::instance()->get_table_name( 'items' );
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Request-local aggregate read for a probe's identifier.
		$largest = $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id) FROM %i', $items ) );
		if ( ! $this->diagnostic_is_clear( $wpdb ) ) {
			throw new RuntimeException( 'The largest item id could not be read.' );
		}
		return is_numeric( $largest ) ? (int) $largest : 0;
	}

	/**
	 * Return the owner declaration a run selector is normalised against.
	 *
	 * @return array{name:string,kinds:list<string>,max_limit:int} Selector owner.
	 */
	public function selector_owner(): array {
		global $wpdb;
		$kinds = array();
		if ( is_object( $wpdb ) && method_exists( $wpdb, 'get_col' ) && method_exists( $wpdb, 'prepare' ) ) {
			$terms = Free_Library_Database::instance()->get_table_name( 'terms' );
			$wpdb->last_error = '';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Request-local type census.
			$rows = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT slug FROM %i WHERE taxonomy = %s ORDER BY slug ASC', $terms, 'type' ) );
			if ( is_array( $rows ) && $this->diagnostic_is_clear( $wpdb ) ) {
				$kinds = array_values( array_filter( array_map( 'strval', $rows ) ) );
			}
		}
		return array(
			'name'      => 'library',
			'kinds'     => $kinds,
			'max_limit' => 200,
		);
	}

	/**
	 * Read one bounded page of selector candidates in ascending item order.
	 *
	 * The population is filtered in SQL: target and source language, kind,
	 * collection, since, LMS ownership and editorial curation. Each returned
	 * row carries its exact translate states and person's-passage evidence,
	 * computed from the row's current English and stored fingerprints.
	 *
	 * @param array<string,mixed> $selector Normalized selector.
	 * @param int                 $after    Last examined item, or zero.
	 * @param int                 $examine  Maximum items to return.
	 * @param int                 $actor    Explicit acting WordPress user.
	 * @return list<array<string,mixed>>|WP_Error Candidate rows or an unavailable read.
	 */
	public function selector_items( array $selector, int $after, int $examine, string $source, int $actor ) {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_results' ) || ! method_exists( $wpdb, 'prepare' ) ) {
			return $this->overview_unavailable();
		}
		$examine = max( 1, min( 1000, $examine ) );
		$query   = $this->selector_query( $selector, $after, $examine, $source, $actor, false );
		if ( is_wp_error( $query ) ) {
			return $query;
		}
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The statement is built from fixed fragments with typed placeholders.
		$rows             = $wpdb->get_results( $wpdb->prepare( $query['sql'], ...$query['args'] ), ARRAY_A );
		if ( ! is_array( $rows ) || ! $this->diagnostic_is_clear( $wpdb ) ) {
			return $this->overview_unavailable();
		}
		$candidates = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || (int) ( $row['id'] ?? 0 ) < 1 ) {
				continue;
			}
			$item    = array(
				'id'            => (int) $row['id'],
				'title'         => (string) ( $row['title'] ?? '' ),
				'description'   => (string) ( $row['description'] ?? '' ),
				'language_code' => (string) ( $row['language_code'] ?? '' ),
				'content_revision' => (int) ( $row['content_revision'] ?? 0 ),
			);
			$loc     = null;
			if ( null !== ( $row['loc_id'] ?? null ) ) {
				$loc = array(
					'id'                    => (int) $row['loc_id'],
					'item_id'               => (int) $row['id'],
					'language_code'         => (string) ( $row['loc_language'] ?? $selector['language'] ),
					'title'                 => (string) ( $row['loc_title'] ?? '' ),
					'description'           => (string) ( $row['loc_description'] ?? '' ),
					'workflow_status'       => (string) ( $row['loc_workflow'] ?? '' ),
					'content_revision'      => (int) ( $row['loc_revision'] ?? 0 ),
					'source_hash'           => (string) ( $row['loc_source_hash'] ?? '' ),
					'published_revision'    => (int) ( $row['published_revision'] ?? 0 ),
					'published_title'       => (string) ( $row['published_title'] ?? '' ),
					'published_description' => (string) ( $row['published_description'] ?? '' ),
					'published_source_hash' => (string) ( $row['published_source_hash'] ?? '' ),
					'published_unit_hashes' => $row['published_unit_hashes'] ?? null,
					'working_unit_hashes'   => $row['working_unit_hashes'] ?? null,
					'working_written_as'    => (string) ( $row['working_written_as'] ?? '' ),
					'is_stale'              => (int) ( $row['is_stale'] ?? 0 ),
				);
			}
			$review = null;
			if ( null !== ( $row['review_id'] ?? null ) ) {
				$review = array(
					'id'            => (int) $row['review_id'],
					'title'         => (string) ( $row['review_title'] ?? '' ),
					'description'   => (string) ( $row['review_description'] ?? '' ),
					'unit_hashes'   => $row['review_unit_hashes'] ?? null,
				);
			}
			$candidates[] = $this->candidate_state( $item, $loc, $review );
		}
		return $candidates;
	}

	/**
	 * Count what a selector start would take, by SQL counts in bounded memory.
	 *
	 * The same population is filtered in SQL, including LMS ownership and
	 * editorial curation. State is decided from the row's own persisted
	 * signals: a missing or empty fingerprint map and `is_stale` mark changed
	 * English, and a person's working text or a fully person's live text is
	 * skipped unless the caller replaces it.
	 *
	 * @param array<string,mixed> $selector               Normalized selector without limit.
	 * @param bool                $replace_person_version Whether a person's text is replaced.
	 * @param int                 $actor                  Explicit acting WordPress user.
	 * @return array{counts:array<string,int>,total:int}|WP_Error Counts or an unavailable read.
	 */
	public function selector_overview( array $selector, bool $replace_person_version, string $source, int $actor ) {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_row' ) || ! method_exists( $wpdb, 'prepare' ) ) {
			return $this->overview_unavailable();
		}
		$query = $this->selector_query( $selector, 0, 1000, $source, $actor, true, $replace_person_version );
		if ( is_wp_error( $query ) ) {
			return $query;
		}
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The statement is built from fixed fragments with typed placeholders.
		$row              = $wpdb->get_row( $wpdb->prepare( $query['sql'], ...$query['args'] ), ARRAY_A );
		if ( ! is_array( $row ) || ! $this->diagnostic_is_clear( $wpdb ) ) {
			return $this->overview_unavailable();
		}
		$states = array_values( array_filter( array_map( 'strval', (array) ( $selector['states'] ?? array() ) ) ) );
		$counts = array();
		foreach ( $states as $state ) {
			$counts[ $state ] = isset( $row[ $state ] ) ? (int) $row[ $state ] : 0;
		}
		return array(
			'counts' => $counts,
			'total'  => (int) ( $row['total'] ?? 0 ),
		);
	}

	/**
	 * Build the shared selector population's predicates.
	 *
	 * @param array<string,mixed> $selector Normalized selector.
	 * @param string              $source   Normalized source language.
	 * @param int                 $actor    Explicit acting WordPress user.
	 * @param int                 $after    Last examined item, or zero.
	 * @return array{sql:list<string>,args:list<mixed>}|WP_Error Predicates or a bounded error.
	 */
	private function selector_where( array $selector, string $source, int $actor, int $after ) {
		$tables = array(
			'localizations'  => Free_Library_Database::instance()->get_table_name( 'item_localizations' ),
			'terms'          => Free_Library_Database::instance()->get_table_name( 'terms' ),
			'term_relations' => Free_Library_Database::instance()->get_table_name( 'term_relationships' ),
			'collection_rel' => Free_Library_Database::instance()->get_table_name( 'collection_relationships' ),
		);
		$target    = (string) ( $selector['language'] ?? '' );
		$ownership = $this->ownership_predicate( 'i' );
		$where     = array( 'i.id > %d', 'i.language_code = %s', 'i.language_code <> %s', 'NOT EXISTS (SELECT 1 FROM %i lm WHERE lm.item_id = i.id AND lm.language_code = %s AND lm.managed_by = %s)', $ownership );
		$args      = array( $after, $source, $target, $tables['localizations'], $target, 'lms' );
		$others = Free_Library_Own_Works::not_anothers_sql( 'i', $actor );
		if ( null !== $others ) {
			$where[] = $others['sql'];
			array_push( $args, ...$others['query_params'] );
		}
		if ( isset( $selector['since'] ) && is_string( $selector['since'] ) && '' !== $selector['since'] ) {
			$where[] = 'i.date_modified >= %s';
			$args[]  = $selector['since'] . ' 00:00:00';
		}
		if ( isset( $selector['kinds'] ) && is_array( $selector['kinds'] ) && array() !== $selector['kinds'] ) {
			$slugs = array_values( array_filter( array_map( 'strval', $selector['kinds'] ) ) );
			if ( array() !== $slugs ) {
				$placeholders = implode( ', ', array_fill( 0, count( $slugs ), '%s' ) );
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The placeholder list is a fixed count of %s tokens.
				$where[] = "EXISTS (SELECT 1 FROM %i tr INNER JOIN %i t ON t.term_id = tr.term_id WHERE tr.item_id = i.id AND t.taxonomy = %s AND t.slug IN ({$placeholders}))";
				$args[]  = $tables['term_relations'];
				$args[]  = $tables['terms'];
				$args[]  = 'type';
				foreach ( $slugs as $slug ) {
					$args[] = $slug;
				}
			}
		}
		if ( isset( $selector['within'] ) && is_string( $selector['within'] ) && '' !== $selector['within'] ) {
			if ( 1 !== preg_match( '/^collection\.([1-9][0-9]*)$/D', $selector['within'], $scope ) ) {
				return new WP_Error( 'translation_selector_scope_invalid', __( 'The selector scope is not a collection.', 'free-library' ), array( 'status' => 400 ) );
			}
			$where[] = 'EXISTS (SELECT 1 FROM %i cr WHERE cr.item_id = i.id AND cr.collection_id = %d)';
			$args[]  = $tables['collection_rel'];
			$args[]  = (int) $scope[1];
		}
		if ( ! Free_Library_Recommendations::can_curate( $actor ) ) {
			$where[] = 'NOT (i.is_recommendation = 1 AND JSON_VALID(i.extra_data) AND LOWER(' . $this->json_text_sql( 'i.extra_data', '"recommendation_v1".kind' ) . ') = %s AND ' . $this->json_text_sql( 'i.extra_data', '"recommendation_v1".schema_version' ) . ' = %s)';
			$args[]  = 'editorial';
			$args[]  = '1';
		}
		return array( 'sql' => $where, 'args' => $args );
	}

	/**
	 * Read one bounded page of check candidates in ascending item order.
	 *
	 * @param array<string,mixed> $selector Normalized check selector.
	 * @param int                 $after    Last examined item, or zero.
	 * @param int                 $examine  Maximum items to return.
	 * @param string              $source   Normalized source language.
	 * @param int                 $actor    Explicit acting WordPress user.
	 * @return list<array<string,mixed>>|WP_Error Candidate rows or an unavailable read.
	 */
	public function check_selector_items( array $selector, int $after, int $examine, string $source, int $actor ) {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_results' ) || ! method_exists( $wpdb, 'prepare' ) ) {
			return $this->overview_unavailable();
		}
		$examine = max( 1, min( 1000, $examine ) );
		$query   = $this->check_selector_query( $selector, $after, $examine, $source, $actor, false );
		if ( is_wp_error( $query ) ) {
			return $query;
		}
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The statement is built from fixed fragments with typed placeholders.
		$rows             = $wpdb->get_results( $wpdb->prepare( $query['sql'], ...$query['args'] ), ARRAY_A );
		if ( ! is_array( $rows ) || ! $this->diagnostic_is_clear( $wpdb ) ) {
			return $this->overview_unavailable();
		}
		$candidates = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || (int) ( $row['id'] ?? 0 ) < 1 ) {
				continue;
			}
			$item = array(
				'id'            => (int) $row['id'],
				'title'         => (string) ( $row['title'] ?? '' ),
				'description'   => (string) ( $row['description'] ?? '' ),
				'language_code' => (string) ( $row['language_code'] ?? '' ),
				'content_revision' => (int) ( $row['content_revision'] ?? 0 ),
			);
			$loc  = null;
			if ( null !== ( $row['loc_id'] ?? null ) ) {
				$loc = array(
					'id'                    => (int) $row['loc_id'],
					'item_id'               => (int) $row['id'],
					'language_code'         => (string) ( $row['loc_language'] ?? $selector['language'] ),
					'title'                 => (string) ( $row['loc_title'] ?? '' ),
					'description'           => (string) ( $row['loc_description'] ?? '' ),
					'workflow_status'       => (string) ( $row['loc_workflow'] ?? '' ),
					'content_revision'      => (int) ( $row['loc_revision'] ?? 0 ),
					'published_revision'    => (int) ( $row['published_revision'] ?? 0 ),
					'published_title'       => (string) ( $row['published_title'] ?? '' ),
					'published_description' => (string) ( $row['published_description'] ?? '' ),
					'published_version_id'  => (int) ( $row['published_version_id'] ?? 0 ),
					'published_mode'        => (string) ( $row['published_mode'] ?? '' ),
					'published_unit_hashes' => $row['published_unit_hashes'] ?? null,
					'working_unit_hashes'   => $row['working_unit_hashes'] ?? null,
					'working_written_as'    => (string) ( $row['working_written_as'] ?? '' ),
					'is_stale'              => (int) ( $row['is_stale'] ?? 0 ),
				);
			}
			$review = null;
			if ( null !== ( $row['review_id'] ?? null ) ) {
				$review = array(
					'id'            => (int) $row['review_id'],
					'title'         => (string) ( $row['review_title'] ?? '' ),
					'description'   => (string) ( $row['review_description'] ?? '' ),
					'unit_hashes'   => $row['review_unit_hashes'] ?? null,
				);
			}
			$live = null;
			if ( null !== ( $row['live_id'] ?? null ) ) {
				$live = array(
					'id'            => (int) $row['live_id'],
					'mode'          => (string) ( $row['live_mode'] ?? '' ),
					'machine_check' => is_string( $row['live_check'] ?? null ) ? (string) $row['live_check'] : null,
					'unit_hashes'   => $row['live_hashes'] ?? null,
					'replaced_at'   => is_string( $row['live_replaced'] ?? null ) ? (string) $row['live_replaced'] : null,
				);
			}
			$person       = $this->person_passages( $item, $loc, $review );
			$candidates[] = array(
				'item_id' => (int) $row['id'],
				'person'  => $person,
				'check'   => self::check_input(
					is_array( $loc ) ? $loc : array(),
					$live,
					array(
						'title'       => (string) ( $row['title'] ?? '' ),
						'description' => (string) ( $row['description'] ?? '' ),
					),
					array_values(
						array_unique(
							array_merge(
								$person['working_passages'],
								$person['live_passages']
							)
						)
					)
				),
			);
		}
		return $candidates;
	}

	/**
	 * Count what a check selector start would take, by one SQL aggregate.
	 *
	 * The answer is an upper bound of what a start takes, not the start's own
	 * count. `unchecked` is the item-level definition, and a start may still skip
	 * a counted item for a field whose English moved (`source_changed`, F1), a
	 * person's passage, or a text the contract refuses. The per-field comparison
	 * F1 applies needs each field's current fingerprint, which only PHP can
	 * compute, so no SQL matches it exactly; the aggregate therefore counts
	 * rather than approximates. `is_stale` is row-level and can stay set after an
	 * English change is reverted, so filtering on it would leave out items a
	 * start takes: the worse error.
	 *
	 * @param array<string,mixed> $selector Normalized check selector without limit.
	 * @param string              $source   Normalized source language.
	 * @param int                 $actor    Explicit acting WordPress user.
	 * @return array{counts:array<string,int>,total:int}|WP_Error Counts or an unavailable read.
	 */
	public function check_selector_overview( array $selector, string $source, int $actor ) {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_row' ) || ! method_exists( $wpdb, 'prepare' ) ) {
			return $this->overview_unavailable();
		}
		$query = $this->check_selector_query( $selector, 0, 1, $source, $actor, true );
		if ( is_wp_error( $query ) ) {
			return $query;
		}
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The statement is built from fixed fragments with typed placeholders.
		$row              = $wpdb->get_row( $wpdb->prepare( $query['sql'], ...$query['args'] ), ARRAY_A );
		if ( ! is_array( $row ) || ! $this->diagnostic_is_clear( $wpdb ) ) {
			return $this->overview_unavailable();
		}
		$count = (int) ( $row['total'] ?? 0 );
		return array(
			'counts' => array( 'unchecked' => $count ),
			'total'  => $count,
		);
	}

	/**
	 * The SQL condition for an item whose latest model text is unchecked.
	 *
	 * It is the item-level definition only: it cannot see the per-field
	 * fingerprints a start compares, so the aggregate built on it counts a few
	 * extra rather than leaving out an item a start would take (F9).
	 *
	 * A model's working text is the text under check only while it differs
	 * from the live text; the comparison is byte for byte, so a case-only
	 * correction is a draft. With nothing live, any non-empty working text is.
	 * Otherwise a live text a model published without a machine check is.
	 *
	 * @return string Condition.
	 */
	private function unchecked_sql(): string {
		$draft = "( COALESCE(l.working_written_as, '') = 'model' AND ("
			. " ( l.published_revision > 0 AND ( BINARY l.title <> BINARY COALESCE(l.published_title, '') OR BINARY l.description <> BINARY COALESCE(l.published_description, '') ) )"
			. " OR ( COALESCE(l.published_revision, 0) = 0 AND ( l.title <> '' OR l.description <> '' ) )"
			. ' ) )';
		$live  = "( l.published_revision > 0 AND COALESCE(l.published_mode, '') = 'model' AND lv.id IS NOT NULL AND lv.mode = 'model' AND ( lv.machine_check IS NULL OR lv.machine_check = '' ) AND lv.replaced_at IS NULL )";
		return '(' . $draft . ' OR ' . $live . ')';
	}

	/**
	 * Build the shared check population and the requested projection.
	 *
	 * @param array<string,mixed> $selector Normalized check selector.
	 * @param int                 $after    Last examined item, or zero.
	 * @param int                 $examine  Maximum items to return.
	 * @param string              $source   Normalized source language.
	 * @param int                 $actor    Explicit acting WordPress user.
	 * @param bool                $overview Whether to build the aggregate count.
	 * @return array{sql:string,args:list<mixed>}|WP_Error Query or a bounded error.
	 */
	private function check_selector_query( array $selector, int $after, int $examine, string $source, int $actor, bool $overview ) {
		$tables = array(
			'items'          => Free_Library_Database::instance()->get_table_name( 'items' ),
			'localizations'  => Free_Library_Database::instance()->get_table_name( 'item_localizations' ),
			'versions'       => Free_Library_Database::instance()->get_table_name( 'item_localization_versions' ),
		);
		$target = (string) ( $selector['language'] ?? '' );
		if ( '' === $target ) {
			return $this->overview_unavailable();
		}
		$where = $this->selector_where( $selector, $source, $actor, $after );
		if ( is_wp_error( $where ) ) {
			return $where;
		}
		$where['sql'][] = $this->unchecked_sql();
		$from           = 'FROM %i i'
			. ' LEFT JOIN %i l ON l.item_id = i.id AND l.language_code = %s AND COALESCE(l.managed_by, \'\') <> %s'
			. ' LEFT JOIN %i lv ON lv.id = l.published_version_id'
			. ' LEFT JOIN (SELECT item_id, MAX(id) AS id FROM %i WHERE language_code = %s AND ( mode = \'review\' OR written_by IS NOT NULL OR accepted_by IS NOT NULL ) GROUP BY item_id) rv ON rv.item_id = i.id'
			. ' LEFT JOIN %i v ON v.id = rv.id'
			. ' WHERE ' . implode( ' AND ', $where['sql'] );
		$from_args      = array( $tables['items'], $tables['localizations'], $target, 'lms', $tables['versions'], $tables['versions'], $target, $tables['versions'] );
		if ( $overview ) {
			$sql = 'SELECT COUNT(*) AS total FROM (SELECT i.id ' . $from . ') x';
			return array( 'sql' => $sql, 'args' => array_merge( $from_args, $where['args'] ) );
		}
		$sql = 'SELECT i.id, i.title, i.description, i.language_code, i.content_revision,'
			. ' l.id AS loc_id, l.language_code AS loc_language, l.title AS loc_title, l.description AS loc_description,'
			. ' l.workflow_status AS loc_workflow, l.content_revision AS loc_revision,'
			. ' l.published_revision, l.published_title, l.published_description, l.published_version_id,'
			. ' l.published_mode, l.published_unit_hashes, l.working_unit_hashes, l.working_written_as, l.is_stale,'
			. ' lv.id AS live_id, lv.mode AS live_mode, lv.machine_check AS live_check, lv.unit_hashes AS live_hashes, lv.replaced_at AS live_replaced,'
			. ' v.id AS review_id, v.title AS review_title, v.description AS review_description, v.unit_hashes AS review_unit_hashes '
			. $from . ' ORDER BY i.id ASC LIMIT %d';
		return array( 'sql' => $sql, 'args' => array_merge( $from_args, $where['args'], array( $examine ) ) );
	}

	/**
	 * Build the shared selector population and the requested projection.
	 *
	 * @param array<string,mixed> $selector  Normalized selector.
	 * @param int                 $after     Last examined item, or zero.
	 * @param int                 $examine   Maximum items to return.
	 * @param int                 $actor     Explicit acting WordPress user.
	 * @param bool                $overview  Whether to build the aggregate count.
	 * @param bool                $replace   Whether the overview replaces a person's text.
	 * @return array{sql:string,args:list<mixed>}|WP_Error Query or a bounded error.
	 */
	private function selector_query( array $selector, int $after, int $examine, string $source, int $actor, bool $overview, bool $replace = false ) {
		$tables = array(
			'items'          => Free_Library_Database::instance()->get_table_name( 'items' ),
			'localizations'  => Free_Library_Database::instance()->get_table_name( 'item_localizations' ),
			'versions'       => Free_Library_Database::instance()->get_table_name( 'item_localization_versions' ),
			'terms'          => Free_Library_Database::instance()->get_table_name( 'terms' ),
			'term_relations' => Free_Library_Database::instance()->get_table_name( 'term_relationships' ),
			'collection_rel' => Free_Library_Database::instance()->get_table_name( 'collection_relationships' ),
		);
		$target = (string) ( $selector['language'] ?? '' );
		if ( '' === $target ) {
			return $this->overview_unavailable();
		}
		$where = $this->selector_where( $selector, $source, $actor, $after );
		if ( is_wp_error( $where ) ) {
			return $where;
		}
		$where_sql  = $where['sql'];
		$where_args = $where['args'];
		$from = 'FROM %i i LEFT JOIN %i l ON l.item_id = i.id AND l.language_code = %s AND COALESCE(l.managed_by, \'\') <> %s'
			. ' LEFT JOIN (SELECT item_id, MAX(id) AS id FROM %i WHERE language_code = %s AND ( mode = \'review\' OR written_by IS NOT NULL OR accepted_by IS NOT NULL ) GROUP BY item_id) lv ON lv.item_id = i.id'
			. ' LEFT JOIN %i v ON v.id = lv.id'
			. ' WHERE ' . implode( ' AND ', $where_sql );
		$from_args = array( $tables['items'], $tables['localizations'], $target, 'lms', $tables['versions'], $target, $tables['versions'] );
		if ( $overview ) {
			$states = array_values( array_filter( array_map( 'strval', (array) ( $selector['states'] ?? array() ) ) ) );
			$wanted = array();
			if ( in_array( 'missing', $states, true ) ) {
				$wanted[] = 'is_missing = 1';
			}
			if ( in_array( 'source_changed', $states, true ) ) {
				$wanted[] = 'is_changed = 1';
			}
			if ( array() === $wanted ) {
				return $this->overview_unavailable();
			}
			$skip = $replace ? '0' : $this->person_skip_sql();
			$sql  = 'SELECT COUNT(*) AS total,'
				. ' SUM(CASE WHEN is_missing = 1 THEN 1 ELSE 0 END) AS missing,'
				. ' SUM(CASE WHEN is_changed = 1 THEN 1 ELSE 0 END) AS source_changed'
				. ' FROM (SELECT i.id,'
				. ' CASE WHEN l.id IS NULL OR (l.published_revision = 0 AND COALESCE(l.working_written_as, \'\') <> %s) THEN 1 ELSE 0 END AS is_missing,'
				. ' CASE WHEN l.id IS NULL THEN 0'
				. ' WHEN ' . $this->hash_missing_sql() . ' THEN 1'
				. ' WHEN COALESCE(l.is_stale, 0) = 1 THEN 1 ELSE 0 END AS is_changed,'
				. ' CASE WHEN ' . $skip . ' THEN 1 ELSE 0 END AS skip_person '
				. $from
				. ') x WHERE skip_person = 0 AND (' . implode( ' OR ', $wanted ) . ')';
			return array( 'sql' => $sql, 'args' => array_merge( array( 'model' ), $from_args, $where_args ) );
		}
		$sql = 'SELECT i.id, i.title, i.description, i.language_code, i.content_revision,'
			. ' l.id AS loc_id, l.language_code AS loc_language, l.title AS loc_title, l.description AS loc_description,'
			. ' l.workflow_status AS loc_workflow, l.content_revision AS loc_revision, l.source_hash AS loc_source_hash,'
			. ' l.published_revision, l.published_title, l.published_description, l.published_source_hash,'
			. ' l.published_unit_hashes, l.working_unit_hashes, l.working_written_as, l.is_stale,'
			. ' v.id AS review_id, v.title AS review_title, v.description AS review_description, v.unit_hashes AS review_unit_hashes '
			. $from . ' ORDER BY i.id ASC LIMIT %d';
		return array( 'sql' => $sql, 'args' => array_merge( $from_args, $where_args, array( $examine ) ) );
	}

	/**
	 * Build a safe JSON text extraction for one stored fingerprint map.
	 *
	 * @param string $column Column expression.
	 * @param string $path   JSON path without the leading $., e.g. title.
	 * @return string SQL expression, NULL for absent or invalid JSON.
	 */
	private function json_text_sql( string $column, string $path ): string {
		return 'CASE WHEN ' . $column . ' IS NOT NULL AND JSON_VALID(' . $column . ") THEN JSON_UNQUOTE(JSON_EXTRACT(" . $column . ", '$." . $path . "')) ELSE NULL END";
	}

	/**
	 * Build the SQL condition for a missing fingerprint on any non-empty field.
	 *
	 * @return string Condition.
	 */
	private function hash_missing_sql(): string {
		$published = 'l.published_unit_hashes IS NULL OR NOT JSON_VALID(l.published_unit_hashes)'
			. " OR (i.title <> '' AND " . $this->json_text_sql( 'l.published_unit_hashes', 'title' ) . ' IS NULL)'
			. " OR (i.description <> '' AND " . $this->json_text_sql( 'l.published_unit_hashes', 'description' ) . ' IS NULL)';
		$working = 'l.working_unit_hashes IS NULL OR NOT JSON_VALID(l.working_unit_hashes)'
			. " OR (i.title <> '' AND " . $this->json_text_sql( 'l.working_unit_hashes', 'title' ) . ' IS NULL)'
			. " OR (i.description <> '' AND " . $this->json_text_sql( 'l.working_unit_hashes', 'description' ) . ' IS NULL)';
		return '(CASE WHEN l.published_revision > 0 THEN (' . $published . ') ELSE (' . $working . ') END)';
	}

	/**
	 * Build the SQL condition for a person's fully protected live text.
	 *
	 * @return string Condition, or 0 when no person's text can be proven.
	 */
	private function person_skip_sql(): string {
		$title = $this->person_passage_sql( 'title' );
		$desc  = $this->person_passage_sql( 'description' );
		return '(COALESCE(l.working_written_as, \'\') = \'person\' OR (l.id IS NOT NULL AND l.published_revision > 0 AND COALESCE(l.is_stale, 0) = 0 AND (l.published_title <> \'\' OR l.published_description <> \'\') AND (l.published_title = \'\' OR ' . $title . ') AND (l.published_description = \'\' OR ' . $desc . ')))';
	}

	/**
	 * Build the SQL condition for one field of the live text being a person's.
	 *
	 * @param string $field title or description.
	 * @return string Condition.
	 */
	private function person_passage_sql( string $field ): string {
		$version_hash = $this->json_text_sql( 'v.unit_hashes', $field );
		$working_hash = $this->json_text_sql( 'l.working_unit_hashes', $field );
		return '(v.id IS NOT NULL AND l.published_' . $field . ' = v.' . $field . ' AND (v.unit_hashes IS NULL OR NOT JSON_VALID(v.unit_hashes) OR ' . $version_hash . ' IS NULL OR l.working_unit_hashes IS NULL OR NOT JSON_VALID(l.working_unit_hashes) OR ' . $working_hash . ' IS NULL OR ' . $version_hash . ' = ' . $working_hash . '))';
	}

	/**
	 * Build the standalone-or-classifier-confirmed-linked ownership predicate.
	 *
	 * @param string $alias Item-table alias.
	 * @return string SQL predicate.
	 */
	private function ownership_predicate( string $alias ): string {
		$alias      = 1 === preg_match( '/^[a-z][a-z0-9_]*$/D', $alias ) ? $alias : 'i';
		$extra      = "COALESCE({$alias}.extra_data, '')";
		$markers    = array( 'lms_course_id', 'lms_sync_mode', 'lms_entity_type' );
		$no_keys    = array();
		$no_hints   = array();
		foreach ( $markers as $marker ) {
			// A marker counts only as a top-level key of a JSON object, as the
			// classifier reads it; a nested value that merely mentions the
			// name does not make an item LMS-owned.
			$no_keys[]  = "JSON_EXTRACT({$alias}.extra_data, '$.{$marker}') IS NULL";
			// Unreadable extra_data keeps the raw marker hint, compared
			// case-sensitively as the classifier compares it.
			$no_hints[] = "LOCATE('{$marker}', BINARY {$extra}) = 0";
		}
		$standalone = "(COALESCE({$alias}.lms_mode, 0) IN (0, 1)
            AND (
                {$extra} = ''
                OR CASE WHEN JSON_VALID({$alias}.extra_data) THEN
                    CASE WHEN JSON_TYPE({$alias}.extra_data) = 'OBJECT' THEN
                        (" . implode( ' AND ', $no_keys ) . ')
                    ELSE
                        (' . implode( ' AND ', $no_hints ) . ')
                    END
                ELSE
                    (' . implode( ' AND ', $no_hints ) . ")
                END
            ))";
		$linked = $this->linked_item_ids();
		if ( array() === $linked ) {
			return $standalone;
		}
		$chunks = array();
		foreach ( array_chunk( $linked, 500 ) as $chunk ) {
			$chunks[] = "{$alias}.id IN (" . implode( ',', array_map( 'absint', $chunk ) ) . ')';
		}
		return '(' . $standalone . ' OR ' . implode( ' OR ', $chunks ) . ')';
	}

	/**
	 * Read classifier-confirmed linked item identifiers, cached per request.
	 *
	 * @return list<int> Linked item identifiers.
	 */
	private function linked_item_ids(): array {
		if ( null !== $this->linked_item_ids ) {
			return $this->linked_item_ids;
		}
		$this->linked_item_ids = array();
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_results' ) || ! method_exists( $wpdb, 'prepare' ) || ! class_exists( 'Free_Library_LMS_Projection_Classifier', false ) ) {
			return $this->linked_item_ids;
		}
		$items   = Free_Library_Database::instance()->get_table_name( 'items' );
		$pattern = '%' . ( method_exists( $wpdb, 'esc_like' ) ? $wpdb->esc_like( 'lms_sync_mode' ) : addcslashes( 'lms_sync_mode', '_%\\' ) ) . '%';
		$linked  = array();
		$after   = 0;
		do {
			// One request-memoised marker read, keyset-paged so memory stays
			// bounded; the classifier decides ownership from each row.
			$wpdb->last_error = '';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Request-local marker scan for selector ownership.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT id, lms_mode, extra_data FROM %i WHERE id > %d AND COALESCE(extra_data, \'\') LIKE %s ORDER BY id ASC LIMIT %d',
					$items,
					$after,
					$pattern,
					self::SCAN_PAGE_SIZE
				),
				ARRAY_A
			);
			if ( ! is_array( $rows ) || ! $this->diagnostic_is_clear( $wpdb ) ) {
				return $this->linked_item_ids;
			}
			$progress = false;
			foreach ( $rows as $row ) {
				if ( ! is_array( $row ) || (int) ( $row['id'] ?? 0 ) <= $after ) {
					continue;
				}
				$after    = (int) $row['id'];
				$progress = true;
				$projection = Free_Library_LMS_Projection_Classifier::classify( $row );
				if ( 'linked' === $projection['kind'] ) {
					$linked[] = $after;
				}
			}
		} while ( count( $rows ) === self::SCAN_PAGE_SIZE && $progress );
		$this->linked_item_ids = array_values( array_filter( array_unique( $linked ) ) );
		return $this->linked_item_ids;
	}

	/**
	 * Compute one candidate's translate states and person's evidence.
	 *
	 * @param array<string,mixed>      $item   Item fields.
	 * @param array<string,mixed>|null $loc    Localization row fields.
	 * @param array<string,mixed>|null $review Latest review version fields.
	 * @return array<string,mixed> Candidate state.
	 */
	private function candidate_state( array $item, ?array $loc, ?array $review ): array {
		$current         = $this->localizations->unit_hashes( $item );
		$live            = null !== $loc && (int) ( $loc['published_revision'] ?? 0 ) > 0;
		$model_working   = null !== $loc && 'model' === (string) ( $loc['working_written_as'] ?? '' );
		$missing         = null === $loc || ( ! $live && ! $model_working );
		$source_changed  = false;
		if ( null !== $loc ) {
			$stored = $live ? $this->decoded_hashes( $loc['published_unit_hashes'] ?? null ) : $this->decoded_hashes( $loc['working_unit_hashes'] ?? null );
			foreach ( array( 'title', 'description' ) as $field ) {
				if ( '' === trim( (string) ( $item[ $field ] ?? '' ) ) ) {
					continue;
				}
				if ( ! isset( $stored[ $field ] ) || ! isset( $current[ $field ] ) || ! hash_equals( (string) $stored[ $field ], (string) $current[ $field ] ) ) {
					$source_changed = true;
					break;
				}
			}
		}
		return array(
			'item_id'          => (int) ( $item['id'] ?? 0 ),
			'state'            => array(
				'missing'        => $missing,
				'source_changed' => $source_changed,
			),
			'person'           => $this->person_passages( $item, $loc, $review ),
		);
	}

	/**
	 * Name one item's person's passages from its row and English.
	 *
	 * @param array<string,mixed>      $item   Item fields.
	 * @param array<string,mixed>|null $loc    Localization row fields.
	 * @param array<string,mixed>|null $review Latest review version fields.
	 * @return array{working:bool,working_passages:list<string>,live_passages:list<string>} Evidence.
	 */
	private function person_passages( array $item, ?array $loc, ?array $review ): array {
		$current          = $this->localizations->unit_hashes( $item );
		$working_passages = array();
		$live_passages    = array();
		$live             = null !== $loc && (int) ( $loc['published_revision'] ?? 0 ) > 0;
		if ( null !== $loc ) {
			if ( 'person' === (string) ( $loc['working_written_as'] ?? '' ) ) {
				$stored = $this->decoded_hashes( $loc['working_unit_hashes'] ?? null );
				foreach ( array( 'title', 'description' ) as $field ) {
					if ( '' === trim( (string) ( $loc[ $field ] ?? '' ) ) ) {
						continue;
					}
					if ( ! isset( $stored[ $field ] ) || ( isset( $current[ $field ] ) && hash_equals( (string) $stored[ $field ], (string) $current[ $field ] ) ) ) {
						$working_passages[] = $field;
					}
				}
			}
			if ( $live && null !== $review ) {
				$version_hashes = $this->decoded_hashes( $review['unit_hashes'] ?? null );
				foreach ( array( 'title', 'description' ) as $field ) {
					$text = (string) ( $loc[ 'published_' . $field ] ?? '' );
					if ( '' === trim( $text ) || $text !== (string) ( $review[ $field ] ?? '' ) ) {
						continue;
					}
					if ( isset( $version_hashes[ $field ] ) && ( ! isset( $current[ $field ] ) || ! hash_equals( (string) $version_hashes[ $field ], (string) $current[ $field ] ) ) ) {
						continue;
					}
					$live_passages[] = $field;
				}
			}
		}
		return array(
			'working'          => null !== $loc && 'person' === (string) ( $loc['working_written_as'] ?? '' ),
			'working_passages' => $working_passages,
			'live_passages'    => $live_passages,
		);
	}

	/**
	 * Decode one stored field fingerprint map.
	 *
	 * @param mixed $raw Stored JSON text.
	 * @return array<string,string> Field => fingerprint.
	 */
	private static function decoded_hashes( $raw ): array {
		if ( ! is_string( $raw ) || '' === $raw ) {
			return array();
		}
		$decoded = json_decode( $raw, true );
		if ( ! is_array( $decoded ) ) {
			return array();
		}
		$hashes = array();
		foreach ( $decoded as $field => $fingerprint ) {
			if ( is_string( $field ) && is_string( $fingerprint ) ) {
				$hashes[ $field ] = $fingerprint;
			}
		}
		return $hashes;
	}

	/**
	 * Read one target's localization totals for a bounded set of item IDs.
	 *
	 * @param string     $localizations Localization table name.
	 * @param string     $target        Normalized target language.
	 * @param list<int>  $chunk         Item identifiers, at most 500.
	 * @return array<string,int>|WP_Error Totals or an unavailable read.
	 */
	private function localization_totals( string $localizations, string $target, array $chunk ) {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_row' ) || ! method_exists( $wpdb, 'prepare' ) ) {
			return $this->overview_unavailable();
		}
		$placeholders = implode( ', ', array_fill( 0, count( $chunk ), '%d' ) );
		$query        = "SELECT COUNT(*) AS stored,
				SUM( CASE WHEN workflow_status = 'draft' THEN 1 ELSE 0 END ) AS draft,
				SUM( CASE WHEN workflow_status = 'in_review' THEN 1 ELSE 0 END ) AS in_review,
				SUM( CASE WHEN workflow_status = 'published' THEN 1 ELSE 0 END ) AS published,
				SUM( CASE WHEN is_stale = 1 THEN 1 ELSE 0 END ) AS stale
			FROM %i WHERE language_code = %s AND item_id IN ({$placeholders})";
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- The placeholder list is a fixed count of %d tokens; every value is prepared.
		$sql              = $wpdb->prepare( $query, array_merge( array( $localizations, $target ), $chunk ) );
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Request-local aggregate read of the prepared statement above.
		$row = $wpdb->get_row( $sql, ARRAY_A );
		if ( ! is_array( $row ) || ! $this->diagnostic_is_clear( $wpdb ) ) {
			return $this->overview_unavailable();
		}
		return array(
			'stored'    => (int) ( $row['stored'] ?? 0 ),
			'draft'     => (int) ( $row['draft'] ?? 0 ),
			'in_review' => (int) ( $row['in_review'] ?? 0 ),
			'published' => (int) ( $row['published'] ?? 0 ),
			'stale'     => (int) ( $row['stale'] ?? 0 ),
		);
	}

	/**
	 * Check an exact empty database diagnostic.
	 *
	 * @param object $database Database handle.
	 * @return bool Whether the diagnostic is exactly the empty string.
	 */
	private function diagnostic_is_clear( $database ): bool {
		return is_string( $database->last_error ?? null ) && '' === $database->last_error;
	}

	/**
	 * Build one bounded overview-read failure.
	 *
	 * @return WP_Error Unavailable overview error.
	 */
	private function overview_unavailable() {
		return new WP_Error( 'translation_overview_unavailable', __( 'The translation overview is unavailable.', 'free-library' ), array( 'status' => 503 ) );
	}

	/**
	 * Test ordinary Library edit authority without transferring LMS ownership.
	 *
	 * @param array<string,mixed> $item  Current item row.
	 * @param int                 $actor Explicit acting WordPress user.
	 * @return bool Whether ordinary edit authority exists.
	 */
	private function may_edit_ordinary( array $item, int $actor ): bool {
		$ordinary = $item;
		unset( $ordinary['extra_data'] );
		$ordinary['lms_mode'] = false;
		return free_library_user_can_edit_item( $ordinary, array(), $actor );
	}

	/**
	 * Build a stable metadata unit identifier.
	 *
	 * @param int $item_id Item identifier.
	 * @return string Unit identifier.
	 */
	public static function unit_id( int $item_id ): string {
		return 'library-item:' . $item_id . ':metadata';
	}

	/**
	 * Build one bounded per-unit refusal.
	 *
	 * @param string $reason Stable reason key.
	 * @param int    $status HTTP-style status.
	 * @return WP_Error Refusal with a reason in its data.
	 */
	private function refusal( string $reason, int $status ) {
		return new WP_Error(
			'translation_unit_' . $reason,
			__( 'The Library item is not available for passive translation.', 'free-library' ),
			array(
				'status' => $status,
				'reason' => $reason,
			)
		);
	}
}
