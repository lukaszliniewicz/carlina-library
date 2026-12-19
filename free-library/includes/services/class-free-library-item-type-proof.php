<?php
/**
 * Private item type-resolution proof shared by item writers and structure validation.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reprove a private item type-resolution tree against its admitted payload.
 *
 * The proof never travels in the payload itself and is accepted only from an
 * internal PHP call path.
 */
final class Free_Library_Item_Type_Proof {

	/**
	 * Return the generic translated item-write taxonomy database error.
	 *
	 * @return WP_Error Redacted taxonomy lookup failure.
	 */
	public static function database_error() {
		return new WP_Error( 'db_error', __( 'The item type could not be read.', 'free-library' ), array( 'status' => 500 ) );
	}

	/**
	 * Validate the private structure proof against the item payload.
	 *
	 * @param array<array-key,mixed> $item_data Locally admitted item payload.
	 * @param mixed                  $resolution Candidate private resolution data.
	 * @param int                    $depth Current recursive validation depth.
	 * @param bool                   $raw_source Whether the payload has its raw source form.
	 * @return array<array-key,mixed>|WP_Error Validated resolution with extra keys retained, or refusal.
	 */
	public static function validate_context( $item_data, $resolution, $depth = 0, $raw_source = false ) {
		if ( ! is_array( $resolution ) || 1 !== (int) ( $resolution['version'] ?? 0 ) || ! self::valid_path( $resolution['path'] ?? null ) || ! is_array( $resolution['children'] ?? null ) ) {
			return self::database_error();
		}
		if ( $depth >= 256 || ! self::valid_node( $resolution ) ) {
			return self::database_error();
		}

		if ( $raw_source ) {
			if ( $resolution['input_signature'] !== self::input_signature_for_resolution( $item_data ) ) {
				return self::database_error();
			}
		} else {
			$payload = self::payload_descriptor( $item_data );
			if ( $payload['signature'] !== $resolution['output_signature'] || $payload['term_id'] !== (int) $resolution['term_id'] ) {
				return self::database_error();
			}
		}

		$nested_children = self::merge_nested_children( $item_data );
		if ( count( $nested_children ) !== count( $resolution['children'] ) ) {
			return self::database_error();
		}
		foreach ( $nested_children as $index => $nested_child ) {
			$node = $resolution['children'][ $index ];
			// phpcs:ignore WordPress.PHP.YodaConditions.NotYoda -- Preserve current node observation before computing the expected traversal path.
			if ( ! is_array( $node ) || $node['path'] !== array_merge( $resolution['path'], array( $index ) ) || (int) ( $node['index'] ?? -1 ) !== $index ) {
				return self::database_error();
			}
			if ( $node['input_signature'] !== self::input_signature_for_resolution( $nested_child ) ) {
				return self::database_error();
			}
			$nested = self::validate_context( $nested_child, $node, $depth + 1, true );
			if ( is_wp_error( $nested ) ) {
				return $nested;
			}
		}

		return $resolution;
	}

	/**
	 * Check the required fields of a private type-resolution node.
	 *
	 * @param array<array-key,mixed> $node Candidate resolution node.
	 * @return bool Whether the node fields and output signature are valid.
	 */
	private static function valid_node( $node ) {
		if ( 1 !== (int) ( $node['version'] ?? 0 ) || ! self::valid_path( $node['path'] ?? null ) || ! is_int( $node['index'] ?? null ) || $node['index'] < 0 || ! is_string( $node['input_signature'] ?? null ) || ! preg_match( '/^(?:terminal|none|slug:.+|term:[0-9]+)$/D', $node['input_signature'] ) || ! is_int( $node['term_id'] ?? null ) || $node['term_id'] < 0 || ! is_string( $node['output_signature'] ?? null ) || ! is_array( $node['children'] ?? null ) ) {
			return false;
		}
		// phpcs:ignore WordPress.PHP.YodaConditions.NotYoda -- Compare the supplied node signature with its computed expected value in the established order.
		return $node['output_signature'] === ( $node['term_id'] > 0 ? 'term:' . $node['term_id'] : 'none' );
	}

	/**
	 * Check that a private type-resolution path contains bounded integer segments.
	 *
	 * @param mixed $path Candidate path value.
	 * @return bool Whether every supplied segment is a nonnegative integer.
	 */
	public static function valid_path( $path ) {
		if ( ! is_array( $path ) || count( $path ) >= 256 ) {
			return false;
		}
		foreach ( $path as $segment ) {
			if ( ! is_int( $segment ) || $segment < 0 ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Describe the selected type input for the admitted item payload.
	 *
	 * @param array<array-key,mixed> $item_data Locally admitted item payload.
	 * @return array{signature:string,term_id:int} Canonical type-input descriptor.
	 */
	private static function payload_descriptor( $item_data ) {
		$taxonomy_key = FREE_LIBRARY_PREFIX . '_type';
		$value        = null;
		$taxonomies   = isset( $item_data['taxonomies'] )
			? $item_data['taxonomies']
			: ( isset( $item_data['item_taxonomies'] ) ? $item_data['item_taxonomies'] : array() );
		if ( is_array( $taxonomies ) && ! empty( $taxonomies[ $taxonomy_key ] ) ) {
			$value = is_array( $taxonomies[ $taxonomy_key ] ) ? ( $taxonomies[ $taxonomy_key ][0] ?? null ) : $taxonomies[ $taxonomy_key ];
		} elseif ( ! empty( $item_data['type_term_id'] ) ) {
			$value = (int) $item_data['type_term_id'];
		} elseif ( ! empty( $item_data['type_slug'] ) ) {
			return array(
				'signature' => 'slug:' . (string) $item_data['type_slug'],
				'term_id'   => 0,
			);
		}
		if ( null !== $value && '' !== (string) $value && is_numeric( $value ) ) {
			$term_id = (int) $value;
			return array(
				'signature' => $term_id > 0 ? 'term:' . $term_id : 'none',
				'term_id'   => $term_id,
			);
		}
		return array(
			'signature' => 'none',
			'term_id'   => 0,
		);
	}

	/**
	 * Build the input signature used to bind a private type resolution.
	 *
	 * Shared with the structure service, which builds the proof tree this
	 * class later reproves.
	 *
	 * @param array<array-key,mixed> $item_data Locally admitted item payload.
	 * @return string Stable signature for the supplied type input.
	 */
	public static function input_signature_for_resolution( $item_data ) {
		if ( Free_Library_Item_Input::is_terminal_child( (array) $item_data ) ) {
			return 'terminal';
		}
		if ( ! empty( $item_data['type_slug'] ) ) {
			return 'slug:' . (string) $item_data['type_slug'];
		}
		if ( ! empty( $item_data['type_term_id'] ) ) {
			return 'term:' . (int) $item_data['type_term_id'];
		}
		return 'none';
	}

	/**
	 * Collect the admitted array children used by a private type resolution.
	 *
	 * Shared with the structure service, which builds the proof tree this
	 * class later reproves.
	 *
	 * @param array<array-key,mixed> $item_data Locally admitted item payload.
	 * @return list<array<array-key,mixed>> Nested child payloads in traversal order.
	 */
	public static function merge_nested_children( $item_data ) {
		if ( Free_Library_Item_Input::is_terminal_child( (array) $item_data ) ) {
			return array();
		}
		$merged = array();
		foreach ( array( 'structure', 'auxiliary', 'related_materials', 'children' ) as $group ) {
			if ( ! isset( $item_data[ $group ] ) || ! is_array( $item_data[ $group ] ) ) {
				continue;
			}
			foreach ( $item_data[ $group ] as $child ) {
				if ( is_array( $child ) ) {
					$merged[] = $child;
				}
			}
		}
		return $merged;
	}
}
