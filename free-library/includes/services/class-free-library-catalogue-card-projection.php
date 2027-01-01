<?php
/**
 * The fields of a list item that the catalogue's cards read.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Trim a list item to what a catalogue card shows and does.
 *
 * The anonymous catalogue page prints its first ten items and the public
 * highlights into the HTML so the first view needs no round trip. The REST
 * list payload is the item page's whole record (every version, editorial
 * provenance, the type's field map), several times what a card reads, and
 * it made up most of the page. The browser renders the seed with the same
 * card as a fetched page (`ItemCard`, its actions and the highlight strip),
 * so the seed keeps exactly what those read: the card's text, links and
 * cover, its access verdicts, and the files its Read, Download and Watch
 * actions offer. A source locator is kept only where the player needs it
 * (a YouTube id); the protected paths and Drive ids of other files are never
 * printed. `src/components/__tests__/catalogueCardProjection.test.tsx`
 * renders cards from full and trimmed items and requires the same result.
 *
 * This is presentation only. It never widens what the read returned.
 */
final class Free_Library_Catalogue_Card_Projection {

	/**
	 * Top-level item fields a card reads.
	 *
	 * @var array<int,string>
	 */
	private const FIELDS = array(
		'id',
		'title',
		'slug',
		'description',
		'permalink',
		'library_permalink',
		'item_author',
		'date_display',
		'language_code',
		'media_type',
		'visibility',
		'is_unlisted',
		'kept',
		'is_recommendation',
		'recommendation_kind',
		'recommendation',
		'is_highlighted',
		'highlight_unavailable',
		'is_bookmarked',
		'resolved_language',
		'requested_language',
		'source_language',
		'resource_languages',
		'equivalents',
		'type_slug',
		'thumbnail_url',
		'thumbnail_image',
		'capabilities',
		'content_summary',
		'terms',
		'authors_full',
		'assets',
		'subtitles',
		'translations',
	);

	/**
	 * Fields of a file row (`assets`, `subtitles`, `translations`) the Read, Listen, Download and Watch actions read.
	 *
	 * @var array<int,string>
	 */
	private const FILE_FIELDS = array(
		'id',
		'file_type',
		'source_type',
		'url',
		'is_encrypted',
		'original_filename',
		'language_code',
		'language_label',
		'variant_label',
		'version_role',
		'is_primary',
		'timeline_group',
		'readiness_status',
		'playback_compatible',
		'recording',
	);

	/**
	 * Fields of a credit the card's byline and jacket read.
	 *
	 * @var array<int,string>
	 */
	private const CREDIT_FIELDS = array( 'id', 'name', 'display_name', 'role' );

	/**
	 * Prevent construction.
	 */
	private function __construct() {}

	/**
	 * Trim a list of items; anything that is not an item row is left as it is.
	 *
	 * @param array<int|string,mixed> $items Item rows from a list or highlights read.
	 * @return array<int|string,mixed>
	 */
	public static function items( array $items ): array {
		return array_map( array( self::class, 'item' ), $items );
	}

	/**
	 * Trim one item row to the card's fields.
	 *
	 * @param mixed $item One item row.
	 * @return mixed The trimmed row, or the value unchanged when it is not a row.
	 */
	public static function item( $item ) {
		if ( ! is_array( $item ) ) {
			return $item;
		}
		$card = array_intersect_key( $item, array_flip( self::FIELDS ) );
		foreach ( array( 'assets', 'subtitles', 'translations' ) as $bucket ) {
			if ( isset( $card[ $bucket ] ) && is_array( $card[ $bucket ] ) ) {
				$card[ $bucket ] = array_map( array( self::class, 'file' ), $card[ $bucket ] );
			}
		}
		if ( isset( $card['authors_full'] ) && is_array( $card['authors_full'] ) ) {
			$card['authors_full'] = array_map(
				static function ( $credit ) {
					return is_array( $credit ) ? array_intersect_key( $credit, array_flip( self::CREDIT_FIELDS ) ) : $credit;
				},
				$card['authors_full']
			);
		}
		if ( isset( $card['terms'] ) && is_array( $card['terms'] ) && array() !== $card['terms'] ) {
			$card['terms'] = self::terms( $card['terms'] );
		}
		return $card;
	}

	/**
	 * Keep a file row's presentation fields, and its source locator only for a YouTube recording.
	 *
	 * @param mixed $row One file row.
	 * @return mixed
	 */
	private static function file( $row ) {
		if ( ! is_array( $row ) ) {
			return $row;
		}
		$file = array_intersect_key( $row, array_flip( self::FILE_FIELDS ) );
		if ( 'youtube' === ( $row['source_type'] ?? null ) && array_key_exists( 'source_value', $row ) ) {
			$file['source_value'] = $row['source_value'];
		}
		return $file;
	}

	/**
	 * Keep the resource type only, with the name and slug the card's label reads.
	 *
	 * @param array<int|string,mixed> $terms Taxonomy terms by taxonomy.
	 * @return array<string,mixed>
	 */
	private static function terms( array $terms ): array {
		if ( ! array_key_exists( 'type', $terms ) ) {
			return array();
		}
		if ( ! is_array( $terms['type'] ) ) {
			return array( 'type' => $terms['type'] );
		}
		return array(
			'type' => array_map(
				static function ( $term ) {
					return is_array( $term ) ? array_intersect_key( $term, array_flip( array( 'name', 'slug' ) ) ) : $term;
				},
				$terms['type']
			),
		);
	}
}
