<?php
/**
 * Numeric at-digit slugs resolve as slugs at public permalink boundaries.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['permalink_assertions'] = 0;
$GLOBALS['permalink_query_count'] = 0;
$GLOBALS['permalink_items'] = array(
	7    => (object) array(
		'id'   => '7',
		'slug' => '1984',
	),
	1984 => (object) array(
		'id'   => '1984',
		'slug' => 'other-item',
	),
);

final class Free_Library_Database {
	/**
	 * Resolve the isolated table map.
	 *
	 * @return self
	 */
	public static function instance(): self {
		return new self();
	}

	/**
	 * Return the canonical fixture table name.
	 *
	 * @param string $name Table key.
	 * @return string
	 */
	public function get_table_name( string $name ): string {
		permalink_assert( 'items' === $name, 'Only the canonical items table is resolved.' );
		return 'wp_free_library_items';
	}
}

final class Permalink_WPDB {
	/**
	 * Native diagnostic.
	 *
	 * @var string
	 */
	public string $last_error = '';

	/**
	 * Record and format a finite fixture template.
	 *
	 * @param string $template Query template.
	 * @param mixed  ...$args Bindings.
	 * @return string
	 */
	public function prepare( string $template, mixed ...$args ): string {
		$values = 1 === count( $args ) && is_array( $args[0] ) ? $args[0] : $args;
		foreach ( $values as $value ) {
			$template = preg_replace_callback(
				'/%[ids]/',
				static fn( array $match ): string => '%i' === $match[0] ? (string) $value : ( '%d' === $match[0] ? (string) (int) $value : "'" . (string) $value . "'" ),
				$template,
				1
			);
		}
		return (string) $template;
	}

	/**
	 * Answer the two supported slug and ID lookups from the fixture table.
	 *
	 * @param string $query Prepared query.
	 * @return string|null
	 */
	public function get_var( string $query ): ?string {
		++$GLOBALS['permalink_query_count'];
		if ( preg_match( "/\ASELECT slug FROM wp_free_library_items WHERE slug = '([^']*)' LIMIT 1\z/", $query, $match ) ) {
			foreach ( $GLOBALS['permalink_items'] as $item ) {
				if ( $item->slug === $match[1] ) {
					return $item->slug;
				}
			}
			return null;
		}
		if ( preg_match( '/\ASELECT slug FROM wp_free_library_items WHERE id = (\d+)\z/', $query, $match ) ) {
			$item = $GLOBALS['permalink_items'][ (int) $match[1] ] ?? null;
			return $item instanceof stdClass ? $item->slug : null;
		}
		permalink_assert( false, 'Unexpected fixture query: ' . $query );
		return null;
	}
}

/**
 * Assert one fixture invariant.
 *
 * @param bool   $condition Condition.
 * @param string $message Failure description.
 * @return void
 */
function permalink_assert( bool $condition, string $message ): void {
	++$GLOBALS['permalink_assertions'];
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

function get_option( string $name, mixed $default = false ): mixed {
	return 'free_library_page_id' === $name ? 23 : $default;
}

function get_permalink( int $page_id ): string {
	permalink_assert( 23 === $page_id, 'The configured catalogue page is used.' );
	return 'https://library.example/catalogue/';
}

function trailingslashit( string $value ): string {
	return rtrim( $value, '/\\' ) . '/';
}

function user_trailingslashit( string $value ): string {
	return rtrim( $value, '/' ) . '/';
}

$GLOBALS['wpdb'] = new Permalink_WPDB();
require_once __DIR__ . '/../free-library/includes/free-library-public-discovery.php';

permalink_assert( 'https://library.example/catalogue/item/1984/' === free_library_get_item_permalink_from_slug( '1984' ), 'The slug helper retains a numeric slug without a database lookup.' );
permalink_assert( 'https://library.example/catalogue/item/1984/' === free_library_get_item_permalink( 7 ), 'An integer item ID resolves the item slug.' );
permalink_assert( 'https://library.example/catalogue/item/1984/' === free_library_get_item_permalink( '7' ), 'A numeric row ID from the database resolves the item slug.' );
permalink_assert( 'https://library.example/catalogue/item/other-item/' === free_library_get_item_permalink( 1984 ), 'Another integer item ID resolves its own slug.' );
permalink_assert( 'https://library.example/catalogue/item/1984/' === free_library_get_item_permalink( '1984' ), 'A numeric-looking slug resolves as the existing slug, not as item ID 1984.' );
permalink_assert( 'https://library.example/catalogue/item/plain-slug/' === free_library_get_item_permalink( 'plain-slug' ), 'A non-numeric slug retains its direct URL.' );
permalink_assert( '' === free_library_get_item_permalink( 7.5 ), 'A non-integer numeric value is not treated as an item ID or slug.' );
permalink_assert( '' === free_library_get_item_permalink( array( 'slug' ) ), 'An array is not a slug or item ID.' );
permalink_assert( 'https://library.example/catalogue/item/missing-slug/' === free_library_get_item_permalink( 'missing-slug' ), 'An absent non-numeric slug remains a direct slug URL.' );

echo 'Item permalink numeric slug regression passed (' . $GLOBALS['permalink_assertions'] . " assertions).\n";
