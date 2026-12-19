<?php
/**
 * The comment activity card reuses a parent item row its caller read.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['activity_card_item_reads'] = 0;

/**
 * Stop the run with a failure message.
 *
 * @param bool   $condition Expectation.
 * @param string $message   Failure message.
 * @return void
 */
function activity_card_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "Activity card reads failed: {$message}\n" );
		exit( 1 );
	}
}

/**
 * Translate a finite message.
 *
 * @param string $text   Text.
 * @param string $domain Domain.
 * @return string
 */
function __( $text, $domain = null ): string {
	unset( $domain );
	return (string) $text;
}

/**
 * Escape HTML text.
 *
 * @param mixed $value Value.
 * @return string
 */
function esc_html( $value ): string {
	return htmlspecialchars( (string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
}

/**
 * Escape an HTML attribute.
 *
 * @param mixed $value Value.
 * @return string
 */
function esc_attr( $value ): string {
	return esc_html( $value );
}

/**
 * Escape a URL.
 *
 * @param mixed $value Value.
 * @return string
 */
function esc_url( $value ): string {
	return (string) $value;
}

/**
 * Normalise a key.
 *
 * @param mixed $value Value.
 * @return string
 */
function sanitize_key( $value ): string {
	return (string) preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $value ) );
}

/**
 * Resolve the item permalink.
 *
 * @param mixed $item_id Item ID.
 * @return string
 */
function free_library_get_item_permalink( $item_id ): string {
	return 'https://library.test/item/' . (int) $item_id . '/';
}

/**
 * Trim words.
 *
 * @param string $text      Text.
 * @param int    $num_words Words.
 * @param mixed  $more      Suffix.
 * @return string
 */
function wp_trim_words( $text, $num_words = 55, $more = null ): string {
	unset( $num_words, $more );
	return (string) $text;
}

/** Table-name owner double. */
final class Free_Library_Database {
	/** Shared instance. */
	public static function instance(): self {
		return new self();
	}

	/**
	 * Prefixed table name.
	 *
	 * @param string $name Logical name.
	 * @return string
	 */
	public function get_table_name( $name ): string {
		return 'wp_free_library_' . (string) $name;
	}
}

/** Driver double counting parent item reads. */
final class Activity_Card_WPDB {
	/**
	 * Current diagnostic.
	 *
	 * @var string
	 */
	public $last_error = '';

	/**
	 * Prepare a statement.
	 *
	 * @param string $query Query.
	 * @param mixed  ...$args Arguments.
	 * @return string
	 */
	public function prepare( $query, ...$args ): string {
		unset( $args );
		return (string) $query;
	}

	/**
	 * Read one row, counting item reads.
	 *
	 * @param string $query Query.
	 * @return object
	 */
	public function get_row( $query ) {
		unset( $query );
		++$GLOBALS['activity_card_item_reads'];
		return (object) array(
			'id'            => 7,
			'title'         => 'A book',
			'item_author'   => 'Ada',
			'date_display'  => '2024-01-01 00:00:00',
			'thumbnail_path' => '',
		);
	}
}

$GLOBALS['wpdb'] = new Activity_Card_WPDB();

require_once dirname( __DIR__ ) . '/free-library/includes/free-library-activity-presentation.php';

$comment = (object) array(
	'id'      => 3,
	'item_id' => 7,
	'type'    => 'comment',
	'rating'  => 0,
	'content' => 'A comment',
);

// Without a caller-supplied row the card keeps its own bounded read.
free_library_get_comment_activity_card_html( $comment );
activity_card_assert( 1 === $GLOBALS['activity_card_item_reads'], 'the standalone card reads its parent item once' );

// With the row the integration already read, the card performs no further read.
$item_obj = (object) array(
	'id'            => 7,
	'title'         => 'A book',
	'item_author'   => 'Ada',
	'date_display'  => '2024-01-01 00:00:00',
	'thumbnail_path' => '',
);
$html     = free_library_get_comment_activity_card_html( $comment, $item_obj );
activity_card_assert( 1 === $GLOBALS['activity_card_item_reads'], 'the caller-supplied row is not read again' );
activity_card_assert( false !== strpos( $html, 'A book' ) && false !== strpos( $html, 'fl-bp-card' ), 'the supplied row still renders the card' );

$review      = (object) array(
	'id'      => 4,
	'item_id' => 7,
	'type'    => 'review',
	'rating'  => 4,
	'content' => 'A review',
);
$review_html = free_library_get_comment_activity_card_html( $review, $item_obj );
activity_card_assert( false !== strpos( $review_html, 'role="img"' ) && false !== strpos( $review_html, 'aria-label="4 out of 5 stars"' ), 'the star rating carries an accessible text alternative' );
activity_card_assert( 5 === substr_count( $review_html, '★' ), 'the rating still shows five star glyphs' );

fwrite( STDOUT, "Activity card comment reads passed.\n" );
