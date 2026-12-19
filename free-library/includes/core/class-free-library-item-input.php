<?php
/**
 * Shared admission checks for ordinary item input.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validate ordinary item inputs without consulting or mutating runtime state.
 */
final class Free_Library_Item_Input {
	private const MAX_DEPTH = 256;

	private const ITEM_GROUPS = array( 'structure', 'auxiliary', 'related_materials', 'children' );

	private const LEGACY_FIELDS = array(
		'youtube_id',
		'item_youtube_id',
		'translations',
		'delete_translations',
		'file_version_id',
		'source_type',
		'source_value',
		'subtitle_version_id',
		'subtitle_language',
	);

	private const LEGACY_COVER_FIELDS = array( 'thumbnail_gdrive_id', 'item_image_gdrive_id', 'og_thumbnail_id', 'item_og_image_id' );

	private const LEGACY_JOURNAL_FIELDS = array( 'article_journal', 'item_article_journal' );

	private const LEGACY_PART_EXTENT_FIELDS = array(
		'periodical_volume',
		'item_periodical_volume',
		'periodical_issue',
		'item_periodical_issue',
		'periodical_pages',
		'item_periodical_pages',
		'book_page_count',
		'item_book_page_count',
		'volume',
		'issue',
		'pages',
	);

	private const LEGACY_ISSN_FIELDS = array( 'periodical_issn', 'item_periodical_issn' );

	private const LEGACY_ISBN_FIELDS = array( 'book_isbn', 'item_book_isbn' );

	private const LEGACY_LANGUAGE_FIELDS = array( 'book_language', 'item_book_language' );

	private const LEGACY_DATE_PUBLISHER_FIELDS = array(
		'date',
		'publication_date',
		'book_date',
		'book_publication_date',
		'item_book_publication_date',
		'publisher_name',
		'book_publisher',
		'item_book_publisher',
	);

	/**
	 * Reject retired inputs on active item nodes.
	 *
	 * @param mixed $data Item payload.
	 * @return true|WP_Error Valid input or a finite admission error.
	 */
	public static function validate( $data ): true|WP_Error {
		if ( ! is_array( $data ) ) {
			return true;
		}

		return self::validate_node( $data, array(), 0, false );
	}

	/**
	 * Admit a finite ordered set of root-only reference additions without state.
	 *
	 * @param mixed                  $value Supplied reference target list.
	 * @param array<int, int|string> $path Finite input path.
	 * @return list<int>|WP_Error Canonical unique identities or finite admission failure.
	 */
	public static function normalize_reference_additions( $value, array $path = array( 'reference_additions' ) ): array|WP_Error {
		$invalid = static function ( array $field_path ): WP_Error {
			return new WP_Error(
				'rest_invalid_item_reference_additions',
				__( 'The item reference additions are invalid.', 'free-library' ),
				array(
					'status'     => 400,
					'field_path' => implode( '.', $field_path ),
				)
			);
		};
		if ( ! is_array( $value ) || ! array_is_list( $value ) || count( $value ) > 500 ) {
			return $invalid( $path );
		}
		$admitted = array();
		foreach ( $value as $index => $id ) {
			if ( ! ( is_int( $id ) && $id > 0 ) && ! ( is_string( $id ) && 1 === preg_match( '/\A[1-9][0-9]*\z/', $id ) && (string) (int) $id === $id ) ) {
				return $invalid( array_merge( $path, array( $index ) ) );
			}
			$admitted[ (int) $id ] = (int) $id;
		}
		return array_values( $admitted );
	}

	/**
	 * Reject retired media-language and role aliases in supplied versions.
	 *
	 * @param mixed                  $versions Version payload.
	 * @param array<int, int|string> $path     Finite field path to the version list.
	 * @return true|WP_Error Valid input or a finite admission error.
	 */
	public static function validate_versions( $versions, array $path = array( 'versions' ) ): true|WP_Error {
		if ( ! is_array( $versions ) ) {
			return true;
		}

		foreach ( $versions as $index => $version ) {
			if ( ! is_array( $version ) ) {
				continue;
			}

			if ( array_key_exists( 'language', $version ) ) {
				$field_path   = $path;
				$field_path[] = $index;
				$field_path[] = 'language';

				return new WP_Error(
					'rest_legacy_version_language_input',
					__( 'Use language_code for the media version language.', 'free-library' ),
					array(
						'status'     => 400,
						'field_path' => implode( '.', $field_path ),
					)
				);
			}

			if (
				array_key_exists( 'version_role', $version )
				&& ( ! is_string( $version['version_role'] ) || ! in_array( $version['version_role'], array( 'main', 'dub', 'subtitle', 'transcript', 'translated_document' ), true ) )
			) {
				$field_path   = $path;
				$field_path[] = $index;
				$field_path[] = 'version_role';

				return new WP_Error(
					'rest_invalid_version_role',
					__( 'Use a canonical media version role.', 'free-library' ),
					array(
						'status'     => 400,
						'field_path' => implode( '.', $field_path ),
					)
				);
			}
		}

		return true;
	}

	/**
	 * Admit supplied media-version records without rewriting their contents.
	 *
	 * @param mixed                  $versions Version payload.
	 * @param array<int, int|string> $path     Finite field path to the version list.
	 * @return array<array-key, array<array-key, mixed>>|WP_Error Admitted records or a finite error.
	 */
	public static function normalize_versions( $versions, array $path = array( 'versions' ) ): array|WP_Error {
		if ( null === $versions ) {
			return array();
		}

		if ( ! is_array( $versions ) ) {
			return new WP_Error(
				'rest_invalid_versions',
				__( 'Provide media versions as an array of records.', 'free-library' ),
				array(
					'status'     => 400,
					'field_path' => implode( '.', $path ),
				)
			);
		}

		$admitted_versions = array();
		foreach ( $versions as $index => $version ) {
			if ( ! is_array( $version ) ) {
				$field_path   = $path;
				$field_path[] = $index;

				return new WP_Error(
					'rest_invalid_versions',
					__( 'Provide media versions as an array of records.', 'free-library' ),
					array(
						'status'     => 400,
						'field_path' => implode( '.', $field_path ),
					)
				);
			}
			$admitted_versions[ $index ] = $version;
		}

		$validation = self::validate_versions( $admitted_versions, $path );
		if ( is_wp_error( $validation ) ) {
			return $validation;
		}

		return $admitted_versions;
	}

	/**
	 * Normalize an explicit endpoint without accepting timezone or free-text input.
	 *
	 * @param mixed $value Date-only, date-time, empty-string, or null input.
	 * @return string|null|WP_Error Canonical DATETIME, clear/omission, or finite
	 *                            error.
	 */
	public static function normalize_date_end( $value ): string|null|WP_Error {
		if ( null === $value || '' === $value ) {
			return null;
		}

		if ( ! is_string( $value ) ) {
			return self::date_end_error( 'date_end' );
		}

		if ( 1 === preg_match( '/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/D', $value, $matches ) ) {
			$year   = (int) $matches[1];
			$month  = (int) $matches[2];
			$day    = (int) $matches[3];
			$hour   = 0;
			$minute = 0;
			$second = 0;
		} elseif (
			1 === preg_match(
				'/\A([0-9]{4})-([0-9]{2})-([0-9]{2})[ T]([0-9]{2}):([0-9]{2}):([0-9]{2})\z/D',
				$value,
				$matches
			)
		) {
			$year   = (int) $matches[1];
			$month  = (int) $matches[2];
			$day    = (int) $matches[3];
			$hour   = (int) $matches[4];
			$minute = (int) $matches[5];
			$second = (int) $matches[6];
		} else {
			return self::date_end_error( 'date_end' );
		}

		if (
			$year < 1000
			|| $year > 9999
			|| ! checkdate( $month, $day, $year )
			|| $hour > 23
			|| $minute > 59
			|| $second > 59
		) {
			return self::date_end_error( 'date_end' );
		}

		return sprintf( '%04d-%02d-%02d %02d:%02d:%02d', $year, $month, $day, $hour, $minute, $second );
	}

	/**
	 * Walk only the supported item groups and ignore terminal child payloads.
	 *
	 * @param mixed                  $node     Current item node.
	 * @param array<int, int|string> $path     Finite group/index path.
	 * @param int                    $depth    Current hierarchy depth.
	 * @param bool                   $is_child Whether this node came from a group.
	 * @return true|WP_Error Valid input or a finite admission/depth error.
	 */
	private static function validate_node( $node, array $path, int $depth, bool $is_child ): true|WP_Error {
		if ( ! is_array( $node ) ) {
			return true;
		}

		if ( $depth >= self::MAX_DEPTH ) {
			return self::depth_error();
		}

		if ( array_key_exists( 'reference_additions', $node ) ) {
			$addition_path = array_merge( $path, array( 'reference_additions' ) );
			if ( $is_child || array_key_exists( 'references', $node ) ) {
				return new WP_Error(
					'rest_invalid_item_reference_additions',
					__( 'The item reference additions are invalid.', 'free-library' ),
					array(
						'status'     => 400,
						'field_path' => implode( '.', $addition_path ),
					)
				);
			}
			$additions = self::normalize_reference_additions( $node['reference_additions'], $addition_path );
			if ( is_wp_error( $additions ) ) {
				return $additions;
			}
		}

		if ( $is_child && self::is_terminal_child( $node ) ) {
			return true;
		}

		if ( array_key_exists( 'sharing_token', $node ) ) {
			$field_path   = $path;
			$field_path[] = 'sharing_token';

			return new WP_Error(
				'item_sharing_token_input_retired',
				__( 'Raw item sharing tokens are retired. Use item sharing link creation, rotation or revocation.', 'free-library' ),
				array(
					'status'     => 410,
					'field_path' => implode( '.', $field_path ),
				)
			);
		}

		foreach ( self::LEGACY_COVER_FIELDS as $field ) {
			if ( array_key_exists( $field, $node ) && ! in_array( $node[ $field ], array( null, '', 0, '0', false ), true ) ) {
				$field_path   = $path;
				$field_path[] = $field;

				return self::legacy_cover_error( $field_path );
			}
		}

		foreach ( self::LEGACY_FIELDS as $field ) {
			if ( array_key_exists( $field, $node ) ) {
				$field_path   = $path;
				$field_path[] = $field;

				return new WP_Error(
					'rest_legacy_media_input',
					__( 'Use canonical media versions and explicit deletion IDs.', 'free-library' ),
					array(
						'status'     => 400,
						'field_path' => implode( '.', $field_path ),
					)
				);
			}
		}

		foreach ( self::LEGACY_LANGUAGE_FIELDS as $field ) {
			if ( array_key_exists( $field, $node ) ) {
				$field_path   = $path;
				$field_path[] = $field;

				return new WP_Error(
					'rest_legacy_language_input',
					__( 'Use language_code for the item language.', 'free-library' ),
					array(
						'status'     => 400,
						'field_path' => implode( '.', $field_path ),
					)
				);
			}
		}

		foreach ( self::LEGACY_JOURNAL_FIELDS as $field ) {
			if ( array_key_exists( $field, $node ) ) {
				$field_path   = $path;
				$field_path[] = $field;

				return new WP_Error(
					'rest_legacy_journal_input',
					__( 'Use container_title for the journal title.', 'free-library' ),
					array(
						'status'     => 400,
						'field_path' => implode( '.', $field_path ),
					)
				);
			}
		}

		foreach ( self::LEGACY_PART_EXTENT_FIELDS as $field ) {
			if ( array_key_exists( $field, $node ) ) {
				$field_path   = $path;
				$field_path[] = $field;

				return new WP_Error(
					'rest_legacy_part_extent_input',
					__( 'Use part_detail_1, part_detail_2 and extent for part and page metadata.', 'free-library' ),
					array(
						'status'     => 400,
						'field_path' => implode( '.', $field_path ),
					)
				);
			}
		}

		foreach ( self::LEGACY_ISSN_FIELDS as $field ) {
			if ( array_key_exists( $field, $node ) ) {
				$field_path   = $path;
				$field_path[] = $field;

				return new WP_Error(
					'rest_legacy_issn_input',
					__( 'Use identifier_1 for ISSN and identifier_2 for DOI.', 'free-library' ),
					array(
						'status'     => 400,
						'field_path' => implode( '.', $field_path ),
					)
				);
			}
		}

		foreach ( self::LEGACY_ISBN_FIELDS as $field ) {
			if ( array_key_exists( $field, $node ) ) {
				$field_path   = $path;
				$field_path[] = $field;

				return new WP_Error(
					'rest_legacy_isbn_input',
					__( 'Use identifier_1 for ISBN.', 'free-library' ),
					array(
						'status'     => 400,
						'field_path' => implode( '.', $field_path ),
					)
				);
			}
		}

		foreach ( self::LEGACY_DATE_PUBLISHER_FIELDS as $field ) {
			if ( array_key_exists( $field, $node ) ) {
				$field_path   = $path;
				$field_path[] = $field;

				return new WP_Error(
					'rest_legacy_date_publisher_input',
					__( 'Use date_display and publisher for catalogue metadata, and date_end for course end dates.', 'free-library' ),
					array(
						'status'     => 400,
						'field_path' => implode( '.', $field_path ),
					)
				);
			}
		}

		if ( array_key_exists( 'item_author', $node ) ) {
			$field_path   = $path;
			$field_path[] = 'item_author';

			return new WP_Error(
				'rest_legacy_author_input',
				__( 'Use authors to supply ordered author relationships.', 'free-library' ),
				array(
					'status'     => 400,
					'field_path' => implode( '.', $field_path ),
				)
			);
		}

		foreach ( array( 'publisher', 'container_title', 'identifier_1', 'identifier_2', 'part_detail_1', 'part_detail_2', 'extent', 'date_display' ) as $field ) {
			if ( ! array_key_exists( $field, $node ) || null === $node[ $field ] ) {
				continue;
			}
			$value = $node[ $field ];
			if ( ! is_scalar( $value ) || ( is_float( $value ) && ! is_finite( $value ) ) ) {
				$field_path   = $path;
				$field_path[] = $field;
				return new WP_Error(
					'rest_invalid_catalogue_metadata',
					__( 'Provide a valid catalogue metadata value.', 'free-library' ),
					array(
						'status'     => 400,
						'field_path' => implode( '.', $field_path ),
					)
				);
			}
		}

		if ( array_key_exists( 'date_end', $node ) && null !== $node['date_end'] ) {
			$date_end = self::normalize_date_end( $node['date_end'] );
			if ( is_wp_error( $date_end ) ) {
				$field_path   = $path;
				$field_path[] = 'date_end';

				return self::date_end_error( implode( '.', $field_path ) );
			}
		}

		if ( array_key_exists( 'versions', $node ) ) {
			$versions_path   = $path;
			$versions_path[] = 'versions';
			$result          = self::normalize_versions( $node['versions'], $versions_path );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}

		foreach ( self::ITEM_GROUPS as $group ) {
			if ( ! isset( $node[ $group ] ) || ! is_array( $node[ $group ] ) ) {
				continue;
			}

			foreach ( $node[ $group ] as $index => $child ) {
				if ( ! is_array( $child ) ) {
					continue;
				}

				$child_path   = $path;
				$child_path[] = $group;
				$child_path[] = (int) $index;
				$result       = self::validate_node( $child, $child_path, $depth + 1, true );
				if ( is_wp_error( $result ) ) {
					return $result;
				}
			}
		}

		return true;
	}

	/**
	 * Match the writer's positive-ID and loose detach/delete terminal semantics
	 * for admission and inheritance preflight.
	 *
	 * @internal Shared pure classifier; this grants no edit authority.
	 * @param array<array-key, mixed> $node Child item node.
	 * @return bool Whether stale child payload should be skipped.
	 */
	public static function is_terminal_child( array $node ): bool {
		$item_id = self::node_id( $node );

		return $item_id > 0
			&& ( ( isset( $node['detach'] ) && '1' == $node['detach'] ) || ( isset( $node['delete'] ) && '1' == $node['delete'] ) );
	}

	/**
	 * Resolve one hierarchy node identity, preferring the canonical id.
	 *
	 * The id wins over item_id; an explicit zero id means no identity, the
	 * same rule used by the structure service and terminal detection.
	 *
	 * @param array<array-key,mixed> $node Child payload.
	 * @return int Positive identity or zero.
	 */
	public static function node_id( array $node ): int {
		return isset( $node['id'] ) ? (int) $node['id'] : ( isset( $node['item_id'] ) ? (int) $node['item_id'] : 0 );
	}

	/**
	 * Return the finite retired cover-input refusal at its item path.
	 *
	 * @param array<int,int|string> $field_path Bounded item field path.
	 * @return WP_Error Retired cover input error.
	 */
	private static function legacy_cover_error( array $field_path ): WP_Error {
		return new WP_Error(
			'rest_legacy_cover_input',
			__( 'Use a Media Library image or a staged preview to change the cover.', 'free-library' ),
			array(
				'status'     => 400,
				'field_path' => implode( '.', $field_path ),
			)
		);
	}

	/** Return the existing bounded hierarchy depth failure. */
	private static function depth_error(): WP_Error {
		return new WP_Error( 'rest_structure_depth_exceeded', __( 'The selected item hierarchy is too deep.', 'free-library' ), array( 'status' => 409 ) );
	}

	/**
	 * Return the finite invalid endpoint error at its bounded item path.
	 *
	 * @param string $field_path Bounded item field path.
	 * @return WP_Error Invalid endpoint error.
	 */
	private static function date_end_error( string $field_path ): WP_Error {
		return new WP_Error(
			'rest_invalid_date_end',
			__( 'End date must be a valid ISO day or date-time without a time zone.', 'free-library' ),
			array(
				'status'     => 400,
				'field_path' => $field_path,
			)
		);
	}
}
