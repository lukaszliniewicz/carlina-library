<?php
/**
 * Canonical catalogue and item read projections.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/core/class-free-library-own-works.php';
require_once dirname( __DIR__ ) . '/core/class-free-library-derived-editions.php';
require_once dirname( __DIR__ ) . '/core/class-free-library-recording-parts.php';
if ( ! class_exists( 'Free_Library_Item_Edit_Read_Context' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-item-edit-read-context.php';
}
if ( ! class_exists( 'Free_Library_Policy_Service' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-policy-service.php';
}
if ( ! class_exists( 'Free_Library_Creator_Presentation_Adapter' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-creator-presentation-adapter.php';
}
if ( ! class_exists( 'Free_Library_Directory_Adapter' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-directory-adapter.php';
}
if ( ! class_exists( 'Free_Library_Version_Withdrawal' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-version-withdrawal.php';
}
if ( ! class_exists( 'Free_Library_Highlight_Service' ) ) {
	require_once __DIR__ . '/class-free-library-highlight-service.php';
}

require_once dirname( __DIR__ ) . '/core/class-free-library-issue-number.php';
require_once dirname( __DIR__ ) . '/core/class-free-library-issue-order.php';
require_once dirname( __DIR__ ) . '/core/class-free-library-recommendations.php';
require_once __DIR__ . '/class-free-library-ratings.php';
require_once dirname( __DIR__ ) . '/core/class-free-library-item-row-projection.php';
require_once dirname( __DIR__ ) . '/core/class-free-library-item-outline-cursor.php';
require_once dirname( __DIR__ ) . '/core/class-free-library-author-response-projection.php';

require_once dirname( __DIR__ ) . '/core/class-free-library-share-link-token.php';

/**
 * Build policy-checked public reads and caller-authorized edit projections.
 */
class Free_Library_Item_Read_Service {

	/**
	 * Maximum materialized child levels.
	 *
	 * @var int
	 */
	private const MAX_HIERARCHY_LEVELS = 4;

	/**
	 * Maximum raw child rows consumed by one traversal.
	 *
	 * @var int
	 */
	private const MAX_HIERARCHY_ROWS = 1000;

	/**
	 * Maximum compact serialized projection bytes.
	 *
	 * @var int
	 */
	private const MAX_RESPONSE_BYTES = 4194304;

	/**
	 * Maximum authors kept in the ordinary author facet.
	 *
	 * @var int
	 */
	private const AUTHOR_FACET_LIMIT = 12;

	/**
	 * Maximum authors kept in an author-name search facet.
	 *
	 * @var int
	 */
	private const AUTHOR_SEARCH_LIMIT = 50;

	/**
	 * Per-request memo of content-read decisions keyed by item and bearer.
	 *
	 * @var array<string,array<array-key,mixed>>
	 */
	private $content_reads = array();

	/**
	 * Per-request memo of resolved thumbnail data.
	 *
	 * @var array<string,array<array-key,mixed>>
	 */
	private $thumbnail_images = array();

	/**
	 * Root fields consumed by reader metadata and media-variant endpoints.
	 *
	 * @var array<string,true>
	 */
	private const MEDIA_CONTEXT_KEYS = array(
		'id'               => true,
		'title'            => true,
		'slug'             => true,
		'visibility'       => true,
		'can_share'        => true,
		'can_edit'         => true,
		'permalink'        => true,
		'authors_full'     => true,
		'date_display'     => true,
		'publisher'        => true,
		'identifier_1'     => true,
		'identifier_2'     => true,
		'versions'         => true,
		'assets'           => true,
		'translations'     => true,
		'language_code'    => true,
		'content_revision' => true,
		'thumbnail_image'  => true,
		'thumbnail_url'    => true,
	);

	/**
	 * Physical version fields admitted before caller-specific response enrichment.
	 *
	 * Preserve present values and key order; caller-specific redaction follows.
	 * New database columns require an explicit response-contract decision.
	 *
	 * @var array<string,true>
	 */
	private const VERSION_ROW_KEYS = array(
		'id'                  => true,
		'item_id'             => true,
		'author_id'           => true,
		'file_type'           => true,
		'source_type'         => true,
		'source_value'        => true,
		'is_encrypted'        => true,
		'original_filename'   => true,
		'language_code'       => true,
		'variant_label'       => true,
		'version_role'        => true,
		'is_primary'          => true,
		'timeline_group'      => true,
		'source_version_id'   => true,
		'source_metadata'     => true,
		'readiness_status'    => true,
		'playback_compatible' => true,
		'provider_managed'    => true,
		'source_hash'         => true,
		'date_created'        => true,
	);

	/**
	 * Return the guarded JSON expressions used by catalogue language reads.
	 *
	 * Invalid legacy metadata behaves as an absent bibliography key and can use the legacy item language. A present key with an invalid value remains distinguishable and does not fall back.
	 *
	 * @param string $item_alias Internal SQL alias for the item row.
	 * @return array{safe_json:string,has_codes:string,codes_json:string,valid_codes_array:string} Guarded JSON expressions.
	 */
	private function resource_language_json_sql( $item_alias = 'i' ) {
		$safe_json  = "IF(JSON_VALID({$item_alias}.extra_data), {$item_alias}.extra_data, '{}')";
		$codes_json = "JSON_EXTRACT({$safe_json}, '$.bibliography_language_codes')";
		$has_codes  = "JSON_CONTAINS_PATH({$safe_json}, 'one', '$.bibliography_language_codes')";

		return array(
			'safe_json'         => $safe_json,
			'has_codes'         => $has_codes,
			'codes_json'        => $codes_json,
			'valid_codes_array' => "(JSON_TYPE({$codes_json}) = 'ARRAY' AND JSON_LENGTH({$codes_json}) <= 20)",
		);
	}

	/**
	 * Build the actual-resource language predicate for one item row.
	 *
	 * The predicate has two prepared language placeholders and distinguishes a missing bibliography key from an invalid present value.
	 *
	 * @param string $item_alias Internal SQL alias for the item row.
	 * @return string SQL predicate with two language-value placeholders.
	 */
	private function resource_language_match_predicate_sql( $item_alias = 'i' ) {
		$language_json = $this->resource_language_json_sql( $item_alias );

		// Check only the finite array's immediate string members. JSON_CONTAINS
		// also matches nested arrays and compares string case differently from
		// the canonical DTO/facet projection.
		$language_indexes = 'SELECT 0 AS language_index';
		for ( $language_index = 1; $language_index < 20; $language_index++ ) {
			$language_indexes .= ' UNION ALL SELECT ' . $language_index;
		}
		$member_json = 'JSON_EXTRACT(' . $language_json['codes_json'] . ", CONCAT('$[', language_indexes.language_index, ']'))";

		return '((' . $language_json['has_codes'] . ' = 1 AND '
			. $language_json['valid_codes_array'] . ' AND EXISTS (SELECT 1 FROM ('
			. $language_indexes . ") language_indexes WHERE JSON_TYPE({$member_json}) = 'STRING'"
			. " AND BINARY LOWER(JSON_UNQUOTE({$member_json})) = BINARY %s)) OR ("
			. $language_json['has_codes'] . ' = 0 AND ' . $item_alias . '.language_code = %s))';
	}

	/**
	 * Build the item language-availability predicate, including eligible version languages when enabled.
	 *
	 * @param string $versions_table Internal item-versions table name, or an empty string to omit that source.
	 * @param bool   $variant_enabled Current operation's admitted variant state.
	 * @return string SQL predicate for declared item and conditionally enabled version languages.
	 */
	private function resource_language_availability_predicate_sql( $versions_table, bool $variant_enabled ) {
		$language_clauses = array( $this->resource_language_match_predicate_sql( 'i' ) );
		if ( $variant_enabled && '' !== $versions_table ) {
			$language_clauses[] = "EXISTS (
                SELECT 1 FROM {$versions_table} iv
                WHERE iv.item_id = i.id
                  AND iv.language_code = %s
                  AND " . $this->ready_language_version_predicate_sql( 'iv' ) . '
            )';
		}
		return '(' . implode( ' OR ', $language_clauses ) . ')';
	}

	/**
	 * Build the source-readiness predicate used for resource-language discovery.
	 *
	 * The SQL requires a ready, usable source, no positive PDF/EPUB replacement successor marker and no reader-withdrawal marker.
	 *
	 * @param string $version_alias Internal SQL alias for the version row.
	 * @return string SQL predicate for an eligible language-bearing version.
	 */
	private function ready_language_version_predicate_sql( $version_alias ) {
		$safe_metadata       = "IF(JSON_VALID({$version_alias}.source_metadata), {$version_alias}.source_metadata, '{}')";
		$pdf_replacement_id  = "CAST(JSON_UNQUOTE(JSON_EXTRACT({$safe_metadata}, '$.pdf_replacement.replaced_by')) AS SIGNED)";
		$epub_replacement_id = "CAST(JSON_UNQUOTE(JSON_EXTRACT({$safe_metadata}, '$.epub_replacement.replaced_by')) AS SIGNED)";

		return "{$version_alias}.readiness_status = 'ready'
            AND {$version_alias}.source_value IS NOT NULL
            AND LOWER(TRIM({$version_alias}.source_value)) NOT IN ('','0','null','undefined')
            AND COALESCE(GREATEST(0, {$pdf_replacement_id}), 0) = 0
            AND COALESCE(GREATEST(0, {$epub_replacement_id}), 0) = 0
            AND " . Free_Library_Version_Withdrawal::sql_offered_predicate( $version_alias );
	}

	/**
	 * Build the bounded SQL source branches used by the resource-language facet.
	 *
	 * The branches include immediate JSON-string bibliography members, the legacy item-language fallback when the key is absent, and gated eligible version languages.
	 *
	 * @param string $base_ids_sql Internal policy-filtered candidate-ID subquery.
	 * @param string $versions_table Internal item-versions table name, or an empty string to omit that source.
	 * @return list<string> SQL source branches.
	 */
	private function resource_language_facet_sources_sql( $base_ids_sql, $versions_table = '' ) {
		$candidate_codes_json  = "JSON_EXTRACT(candidates.safe_extra_data, '$.bibliography_language_codes')";
		$candidate_has_codes   = "JSON_CONTAINS_PATH(candidates.safe_extra_data, 'one', '$.bibliography_language_codes')";
		$candidate_codes_valid = "(JSON_TYPE({$candidate_codes_json}) = 'ARRAY' AND JSON_LENGTH({$candidate_codes_json}) <= 20)";
		$language_indexes      = 'SELECT 0 AS language_index';
		for ( $language_index = 1; $language_index < 20; $language_index++ ) {
			$language_indexes .= ' UNION ALL SELECT ' . $language_index;
		}

		$language_sources = array(
			"SELECT candidates.item_id, JSON_UNQUOTE(JSON_EXTRACT(candidates.safe_extra_data, CONCAT('$.bibliography_language_codes[', language_indexes.language_index, ']'))) AS language_code
                FROM ({$base_ids_sql}) candidates
                INNER JOIN ({$language_indexes}) language_indexes ON 1 = 1
                WHERE {$candidate_has_codes} = 1
                  AND {$candidate_codes_valid}
                  AND JSON_TYPE(JSON_EXTRACT(candidates.safe_extra_data, CONCAT('$.bibliography_language_codes[', language_indexes.language_index, ']'))) = 'STRING'",
			"SELECT candidates.item_id, candidates.legacy_source_language AS language_code
                FROM ({$base_ids_sql}) candidates
                WHERE {$candidate_has_codes} = 0",
		);
		if ( free_library_variant_player_feature_enabled() && '' !== $versions_table ) {
			$language_sources[] = "SELECT candidates.item_id, versions.language_code AS language_code
                FROM ({$base_ids_sql}) candidates
                INNER JOIN {$versions_table} versions ON versions.item_id = candidates.item_id
                WHERE " . $this->ready_language_version_predicate_sql( 'versions' );
		}

		return $language_sources;
	}

	/**
	 * Normalize a string only when it matches the canonical language output case-insensitively.
	 *
	 * Non-string, blank, undetermined, invalid, or non-canonical values produce null.
	 *
	 * @param mixed $value Raw item or resource language value.
	 * @return string|null Canonical language tag, or null when inadmissible.
	 */
	private function canonical_resource_language_code( $value ) {
		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			return null;
		}

		$canonical = free_library_normalize_language_code( $value, 'und' );
		if ( '' === $canonical || 'und' === strtolower( $canonical ) ) {
			return null;
		}
		if ( 0 !== strcasecmp( $value, $canonical ) ) {
			return null;
		}

		return $canonical;
	}

	/**
	 * Project unique canonical languages declared by an item and its eligible ready resources.
	 *
	 * A present bibliography-language key is authoritative even when invalid. Legacy item language is used only when metadata is invalid or the key is absent. Ready version languages remain independently eligible while the variant-player feature is enabled.
	 *
	 * @param mixed     $item Raw item row or value cast to an array by this method.
	 * @param mixed     $versions Raw version rows cast and iterated by this method.
	 * @param bool|null $variant_enabled Batch-local feature state, or null for a fresh direct observation.
	 * @return list<string> Unique canonical language tags in encounter order.
	 */
	private function project_resource_languages( $item, $versions, ?bool $variant_enabled = null ) {
		$item       = is_array( $item ) ? $item : (array) $item;
		$extra_data = $item['extra_data'] ?? null;
		$metadata   = null;

		if ( is_array( $extra_data ) ) {
			$metadata = $extra_data;
		} elseif ( is_string( $extra_data ) ) {
			$decoded = json_decode( $extra_data );
			if ( JSON_ERROR_NONE === json_last_error() && is_object( $decoded ) ) {
				$metadata = (array) $decoded;
			}
		}

		$languages                  = array();
		$has_bibliography_languages = is_array( $metadata )
			&& array_key_exists( 'bibliography_language_codes', $metadata );
		if ( $has_bibliography_languages ) {
			$declared = $metadata['bibliography_language_codes'];
			if ( is_array( $declared ) && count( $declared ) <= 20 ) {
				foreach ( $declared as $code ) {
					$canonical = $this->canonical_resource_language_code( $code );
					if ( null !== $canonical ) {
						$languages[ $canonical ] = $canonical;
					}
				}
			}
		} else {
			$canonical = $this->canonical_resource_language_code( $item['language_code'] ?? null );
			if ( null !== $canonical ) {
				$languages[ $canonical ] = $canonical;
			}
		}

		if ( $variant_enabled ?? free_library_variant_player_feature_enabled() ) {
			foreach ( (array) $versions as $version ) {
				$version = is_array( $version ) ? $version : (array) $version;
				if ( 'ready' !== ( $version['readiness_status'] ?? '' ) ) {
					continue;
				}

				$source_value = $version['source_value'] ?? null;
				if ( ! is_scalar( $source_value ) ) {
					continue;
				}
				$normalized_source_value = strtolower( trim( (string) $source_value, ' ' ) );
				if ( in_array( $normalized_source_value, array( '', '0', 'null', 'undefined' ), true ) ) {
					continue;
				}
				if ( 0 !== $this->replacement_superseded_by( $version ) || Free_Library_Version_Withdrawal::is_withdrawn( $version ) ) {
					continue;
				}

				$canonical = $this->canonical_resource_language_code( $version['language_code'] ?? null );
				if ( null !== $canonical ) {
					$languages[ $canonical ] = $canonical;
				}
			}
		}

		return array_values( $languages );
	}

	/**
	 * Build catalogue SQL fragments and the request-local discovery scope.
	 *
	 * @param array<array-key,mixed> $params Normalized catalogue parameters for the discovery policy and SQL builder.
	 * @param bool                   $strict_external_authority Whether an LMS candidate-read failure invalidates the scope.
	 * @return array{sql:string,where:array<int,string>,query_params:array<int,mixed>,catalogue_scope:Free_Library_Catalogue_Discovery_Scope,variant_enabled:bool|null} Query fragments, request-local scope and optional observed variant state.
	 */
	private function build_catalogue_query( $params, $strict_external_authority = false, bool $with_document_file = false, bool $with_parts = false ) {
		global $wpdb;
		$db_manager            = Free_Library_Database::instance();
		$items_table           = $db_manager->get_table_name( 'items' );
		$terms_table           = $db_manager->get_table_name( 'terms' );
		$rel_table             = $db_manager->get_table_name( 'term_relationships' );
		$item_author_rel_table = $db_manager->get_table_name( 'item_author_relationships' );
		$authors_table         = $db_manager->get_table_name( 'authors' );
		$aliases_table         = $db_manager->get_table_name( 'author_aliases' );

		$variant_enabled = null;
		$params          = (array) $params;
		// Parts of larger works are listed when files are asked for, as the file
		// belongs to the part. Always overwritten, so no request can set it.
		$params['include_parts'] = $with_document_file || $with_parts;
		// The author list wants the works an author's page would show, without
		// naming an author. Overwritten likewise.
		$params['attributed_works'] = $with_parts || ( $with_document_file && ! empty( $params['attributed_works'] ) );
		// Other lists of the feed look at the whole of a part too. Overwritten likewise.
		$params['with_whole']   = $with_document_file && empty( $params['include'] );
		$params['downloadable'] = $with_document_file;
		$catalogue_scope        = Free_Library_Policy_Service::begin_catalogue_discovery( $params );
		if ( ! $catalogue_scope->is_valid() ) {
			return array(
				'sql'             => "SELECT DISTINCT i.* FROM {$items_table} i",
				'where'           => array(),
				'query_params'    => array(),
				'catalogue_scope' => $catalogue_scope,
				'variant_enabled' => $variant_enabled,
			);
		}

		$sql = "SELECT DISTINCT i.* FROM {$items_table} i";

		$initial_predicates = $catalogue_scope->initial_predicates();
		$where              = $initial_predicates['where'];
		$query_params       = $initial_predicates['query_params'];
		$whole_alias        = Free_Library_Catalogue_Discovery_Scope::WHOLE_ALIAS;
		$whole              = $catalogue_scope->visible_whole();
		if ( null !== $whole ) {
			$sql .= " LEFT JOIN {$items_table} {$whole_alias} ON {$whole['sql']}";
			array_unshift( $query_params, ...$whole['query_params'] );
		}

		// Search. Structured terms use AND semantics across phrases/keywords,
		// while each term may match title, description, attribution, tags,
		// canonical authors, or taxonomy terms.
		$positive_search_terms = array();
		if ( ! empty( $params['search_exact'] ) ) {
			$positive_search_terms = array_merge(
				$positive_search_terms,
				is_array( $params['search_exact'] ) ? $params['search_exact'] : array( $params['search_exact'] )
			);
		}
		if ( ! empty( $params['search_terms'] ) ) {
			$positive_search_terms = array_merge(
				$positive_search_terms,
				is_array( $params['search_terms'] ) ? $params['search_terms'] : array( $params['search_terms'] )
			);
		}
		$positive_search_terms = array_slice(
			array_values(
				array_unique(
					array_filter(
						array_map(
							static function ( $term ) {
								return mb_substr( trim( sanitize_text_field( (string) $term ) ), 0, 64 );
							},
							$positive_search_terms
						),
						static fn( $term ) => '' !== $term
					)
				)
			),
			0,
			10
		);
		$excluded_search_terms = ! empty( $params['search_exclude'] )
			? ( is_array( $params['search_exclude'] ) ? $params['search_exclude'] : array( $params['search_exclude'] ) )
			: array();
		$excluded_search_terms = array_slice(
			array_values(
				array_unique(
					array_filter(
						array_map(
							static function ( $term ) {
								return mb_substr( trim( sanitize_text_field( (string) $term ) ), 0, 64 );
							},
							$excluded_search_terms
						),
						static fn( $term ) => '' !== $term
					)
				)
			),
			0,
			5
		);

		$search_expression = static function (
			$operator,
			$search_in
		) use (
			$item_author_rel_table,
			$authors_table,
			$aliases_table,
			$rel_table,
			$terms_table,
			$whole,
			$whole_alias
		) {
			$selected_fields = array();
			if ( 'all' === $search_in || 'title' === $search_in ) {
				$selected_fields[] = array(
					'sql'          => "i.title {$operator} %s",
					'placeholders' => 1,
				);
			}
			if ( 'all' === $search_in || 'description' === $search_in ) {
				$selected_fields[] = array(
					'sql'          => "COALESCE(i.description, '') {$operator} %s",
					'placeholders' => 1,
				);
			}
			// The feed names a part "Whole: part".
			if ( null !== $whole && in_array( $search_in, array( 'all', 'title' ), true ) ) {
				$selected_fields[] = array(
					'sql'          => "COALESCE({$whole_alias}.title, '') {$operator} %s",
					'placeholders' => 1,
				);
			}
			if ( 'all' === $search_in || 'author' === $search_in ) {
				$selected_fields[] = array(
					'sql'          => "COALESCE(i.item_author, '') {$operator} %s",
					'placeholders' => 1,
				);
				// The printed name, the person's own name where the item prints
				// another, and the names they are also known by.
				$canonical_author  = "EXISTS (SELECT 1 FROM {$item_author_rel_table} iar_search INNER JOIN {$authors_table} a_search ON a_search.id = iar_search.author_id WHERE iar_search.item_id = i.id AND (COALESCE(NULLIF(iar_search.display_name, ''), a_search.name, '') LIKE %s OR COALESCE(a_search.name, '') LIKE %s OR EXISTS (SELECT 1 FROM {$aliases_table} alias_search WHERE alias_search.author_id = a_search.id AND alias_search.alias_name LIKE %s)))";
				$selected_fields[] = array(
					'sql'          => ( 'NOT LIKE' === $operator ? 'NOT ' : '' ) . $canonical_author,
					'placeholders' => 3,
				);
			}
			if ( 'all' === $search_in ) {
				$selected_fields[] = array(
					'sql'          => "COALESCE(i.tags, '') {$operator} %s",
					'placeholders' => 1,
				);
				foreach ( array( 'identifier_1', 'identifier_2', 'publisher', 'container_title', 'part_detail_1', 'part_detail_2', 'extent' ) as $bibliographic_field ) {
					$selected_fields[] = array(
						'sql'          => "COALESCE(i.{$bibliographic_field}, '') {$operator} %s",
						'placeholders' => 1,
					);
				}
				$taxonomy          = 'NOT LIKE' === $operator
					? "NOT EXISTS (SELECT 1 FROM {$rel_table} tr_search INNER JOIN {$terms_table} t_search ON t_search.term_id = tr_search.term_id WHERE tr_search.item_id = i.id AND (COALESCE(t_search.name, '') LIKE %s OR COALESCE(t_search.slug, '') LIKE %s))"
					: "EXISTS (SELECT 1 FROM {$rel_table} tr_search INNER JOIN {$terms_table} t_search ON t_search.term_id = tr_search.term_id WHERE tr_search.item_id = i.id AND (COALESCE(t_search.name, '') LIKE %s OR COALESCE(t_search.slug, '') LIKE %s))";
				$selected_fields[] = array(
					'sql'          => $taxonomy,
					'placeholders' => 2,
				);
			}

			$joiner = 'NOT LIKE' === $operator ? ' AND ' : ' OR ';
			return array(
				'sql'          => '(' . implode( $joiner, array_column( $selected_fields, 'sql' ) ) . ')',
				'placeholders' => array_sum( array_column( $selected_fields, 'placeholders' ) ),
			);
		};

		$search_in = isset( $params['search_in'] ) ? sanitize_key( $params['search_in'] ) : 'all';
		if ( ! in_array( $search_in, array( 'all', 'title', 'description', 'author' ), true ) ) {
			$search_in = 'all';
		}
		foreach ( $positive_search_terms as $term ) {
			$expression = $search_expression( 'LIKE', $search_in );
			$where[]    = $expression['sql'];
			$like       = '%' . $wpdb->esc_like( $term ) . '%';
			for ( $index = 0; $index < $expression['placeholders']; ++$index ) {
				$query_params[] = $like;
			}
		}
		foreach ( $excluded_search_terms as $term ) {
			$expression = $search_expression( 'NOT LIKE', $search_in );
			$where[]    = $expression['sql'];
			$like       = '%' . $wpdb->esc_like( $term ) . '%';
			for ( $index = 0; $index < $expression['placeholders']; ++$index ) {
				$query_params[] = $like;
			}
		}

		// Backwards-compatible single-term search for existing Library clients.
		if ( empty( $positive_search_terms ) && isset( $params['search'] ) && is_scalar( $params['search'] ) && '' !== (string) $params['search'] ) {
			$search_in   = isset( $params['search_in'] ) ? $params['search_in'] : 'all';
			$search_term = '%' . $wpdb->esc_like( $params['search'] ) . '%';

			$search_clauses = array();
			if ( 'all' === $search_in || 'title' === $search_in ) {
				$search_clauses[] = 'i.title LIKE %s';
			}
			if ( 'all' === $search_in || 'description' === $search_in ) {
				$search_clauses[] = 'i.description LIKE %s';
			}
			if ( 'all' === $search_in || 'author' === $search_in ) {
				$search_clauses[] = 'i.item_author LIKE %s';
			}
			if ( 'all' === $search_in ) {
				foreach ( array( 'identifier_1', 'identifier_2', 'publisher', 'container_title', 'part_detail_1', 'part_detail_2', 'extent' ) as $bibliographic_field ) {
					$search_clauses[] = "i.{$bibliographic_field} LIKE %s";
				}
			}

			if ( ! empty( $search_clauses ) ) {
				$where[] = '(' . implode( ' OR ', $search_clauses ) . ')';
				foreach ( $search_clauses as $_ ) {
					$query_params[] = $search_term;
				}
			}
		}

		// Submitter filter.
		if ( ! empty( $params['submitter'] ) ) {
			$where[]        = 'i.author_id = %d';
			$query_params[] = (int) $params['submitter'];
		}

		// Author filter.
		if ( ! empty( $params['author'] ) ) {
			$author_name = $params['author'];

			$sql .= " INNER JOIN {$item_author_rel_table} AS iar ON i.id = iar.item_id
                      INNER JOIN {$authors_table} AS a ON iar.author_id = a.id";

			$where[]        = 'a.name = %s';
			$query_params[] = $author_name;
		}

		// Restrict by relational bibliographic authors before enrichment and
		// policy-shaped response construction. Keep this as an EXISTS
		// predicate so the main and count queries retain identical item
		// cardinality without introducing a duplicate-producing join.
		if ( array_key_exists( 'bibliographic_author_ids', $params ) ) {
			$bibliographic_author_ids = $this->normalize_positive_id_list( $params['bibliographic_author_ids'], 100 );
			if ( empty( $bibliographic_author_ids ) ) {
				$where[] = '1 = 0';
			} else {
				$author_ids_placeholder = implode( ',', array_fill( 0, count( $bibliographic_author_ids ), '%d' ) );
				$where[]                = "EXISTS (
                    SELECT 1
                    FROM {$item_author_rel_table} AS iar_filter
                    WHERE iar_filter.item_id = i.id
                      AND iar_filter.author_id IN ({$author_ids_placeholder})
                )";
				array_push( $query_params, ...$bibliographic_author_ids );
			}
		}

		// Collection filter.
		if ( ! empty( $params['collections'] ) ) {
			$collection_ids_raw = is_array( $params['collections'] ) ? $params['collections'] : explode( ',', $params['collections'] );
			$collection_ids     = array_values(
				array_unique(
					array_filter(
						array_map( 'intval', $collection_ids_raw ),
						static function ( $collection_id ) {
							return $collection_id > 0;
						}
					)
				)
			);

			// A shelf that somebody is not told of finds what a shelf that is not there finds.
			$collection_ids = Free_Library_Account_Reach::told( $collection_ids );
			if ( null === $collection_ids ) {
				$catalogue_scope->invalidate();
			}
			if ( ! empty( $collection_ids ) ) {
				$collection_rel_table = $db_manager->get_table_name( 'collection_relationships' );
				$sql                 .= " INNER JOIN {$collection_rel_table} AS icr ON i.id = icr.item_id";
				$ids_placeholder      = implode( ',', array_fill( 0, count( $collection_ids ), '%d' ) );
				$where[]              = "icr.collection_id IN ($ids_placeholder)";
				array_push( $query_params, ...$collection_ids );
			}
		}

		// Canonical BuddyPress collection relationship used by in-group search.
		if ( ! empty( $params['bp_group_id'] ) ) {
			$collections_table    = $db_manager->get_table_name( 'collections' );
			$collection_rel_table = $db_manager->get_table_name( 'collection_relationships' );
			$where[]              = "EXISTS (
                SELECT 1
                FROM {$collection_rel_table} cr_group
                INNER JOIN {$collections_table} c_group ON c_group.id = cr_group.collection_id
                WHERE cr_group.item_id = i.id AND c_group.bp_group_id = %d
            )";
			$query_params[]       = (int) $params['bp_group_id'];
		}

		// LMS projections are indexed by the course provider and must not be
		// duplicated as mutable Library records in ecosystem search.
		if ( ! empty( $params['exclude_lms_mode'] ) ) {
			$where[] = 'COALESCE(i.lms_mode, 0) = 0';
		}

		// Taxonomy filters.
		$taxonomies      = array( 'type', 'content_category' );
		$i               = 0;
		$has_type_filter = false;
		foreach ( $taxonomies as $tax_slug ) {
			if ( ! empty( $params[ $tax_slug ] ) ) {
				$alias   = 'tr' . $i;
				$alias_t = 't' . $i;

				// Bound as values below. Text clean-up would strip a slug that is not in Latin letters, such as %d0%bc%d0%b8%d1%80.
				$term_slugs = is_scalar( $params[ $tax_slug ] ) ? array_map( 'trim', explode( ',', (string) $params[ $tax_slug ] ) ) : array();
				$term_slugs = array_filter( $term_slugs );
				if ( empty( $term_slugs ) ) {
					continue;
				}

				$sql .= " INNER JOIN {$rel_table} AS {$alias} ON i.id = {$alias}.item_id
                          INNER JOIN {$terms_table} AS {$alias_t} ON {$alias}.term_id = {$alias_t}.term_id";

				$slug_placeholders = implode( ',', array_fill( 0, count( $term_slugs ), '%s' ) );
				$where[]           = "({$alias_t}.taxonomy = %s AND {$alias_t}.slug IN ($slug_placeholders))";
				$query_params[]    = $tax_slug;
				array_push( $query_params, ...$term_slugs );

				if ( 'type' === $tax_slug ) {
					$has_type_filter = true;
				}
				++$i;
			}
		}

		// Of the parts whose type the catalogue hides, the feed lists those that
		// stand in for a whole without a file of its own: a periodical's issues.
		$stand_in        = null === $whole ? null : $this->document_file_predicate( $whole_alias );
		$type_visibility = $catalogue_scope->append_type_visibility(
			$sql,
			$where,
			$has_type_filter,
			null === $stand_in ? null : array(
				'sql'          => "({$whole_alias}.id IS NOT NULL AND NOT {$stand_in['sql']})",
				'query_params' => $stand_in['query_params'],
			)
		);
		$sql             = $type_visibility['sql'];
		$where           = $type_visibility['where'];
		array_push( $query_params, ...$type_visibility['query_params'] );

		// Tag filter.
		if ( ! empty( $params['tags'] ) ) {
			$tags        = array_map( 'trim', explode( ',', sanitize_text_field( $params['tags'] ) ) );
			$tag_clauses = array();
			foreach ( $tags as $tag ) {
				if ( ! empty( $tag ) ) {
					$tag_clauses[]  = 'FIND_IN_SET(%s, i.tags)';
					$query_params[] = $tag;
				}
			}
			if ( ! empty( $tag_clauses ) ) {
				$where[] = '(' . implode( ' OR ', $tag_clauses ) . ')';
			}
		}

		// Recommendation filter.
		if ( isset( $params['is_recommendation'] ) && Free_Library_Recommendations::are_used() ) {
			$is_recommendation = rest_sanitize_boolean( $params['is_recommendation'] );
			$where[]           = 'i.is_recommendation = ' . ( $is_recommendation ? '1' : '0' );
		}

		// Discovery language describes actual source languages. A published
		// catalogue localization is a translated presentation overlay and
		// does not make the underlying resource available in that language.
		$available_in = $params['available_in'] ?? ( $params['language'] ?? '' );
		if ( ! empty( $available_in ) ) {
			$declared_available_in       = is_scalar( $available_in ) ? strtolower( trim( (string) $available_in ) ) : '';
			$available_in                = free_library_normalize_language_code( $available_in, 'und' );
			$variant_enabled             = free_library_variant_player_feature_enabled();
			$versions_table_for_language = $db_manager->get_table_name( 'item_versions' );
			if ( 'und' === $available_in && ! in_array( $declared_available_in, array( 'und', 'unknown' ), true ) ) {
				// A malformed code must not match the stored unknown-language rows.
				$where[] = '1 = 0';
			} else {
				$where[]        = $this->resource_language_availability_predicate_sql( $versions_table_for_language, $variant_enabled );
				$query_params[] = $available_in;
				$query_params[] = $available_in;
				if ( $variant_enabled ) {
					$query_params[] = $available_in;
				}
			}
		}

		// Include specific IDs.
		if ( ! empty( $params['include'] ) ) {
			$include_ids_raw = is_array( $params['include'] ) ? $params['include'] : explode( ',', $params['include'] );
			$include_ids     = array_filter( array_map( 'intval', $include_ids_raw ) );

			if ( ! empty( $include_ids ) ) {
				$ids_placeholder = implode( ',', array_fill( 0, count( $include_ids ), '%d' ) );
				$where[]         = "i.id IN ({$ids_placeholder})";
				array_push( $query_params, ...$include_ids );
			} else {
				$where[] = 'i.id IN (0)';
			}
		}

		if ( $with_document_file ) {
			$has_file = $this->document_file_predicate( 'i' );
			$where[]  = $has_file['sql'];
			array_push( $query_params, ...$has_file['query_params'] );

			// A topic of the feed, by ID: a slug that sanitising changes would
			// drop the category filter altogether. A part has the topics of its whole too.
			if ( ! empty( $params['topic_id'] ) ) {
				$of_whole = null === $whole ? '' : " OR EXISTS (SELECT 1 FROM {$rel_table} tr_whole_topic WHERE tr_whole_topic.item_id = {$whole_alias}.id AND tr_whole_topic.term_id = %d)";
				$where[]  = "(EXISTS (SELECT 1 FROM {$rel_table} tr_topic WHERE tr_topic.item_id = i.id AND tr_topic.term_id = %d){$of_whole})";
				array_push( $query_params, ...array_fill( 0, '' === $of_whole ? 1 : 2, (int) $params['topic_id'] ) );
			}
			if ( null !== $stand_in && ! empty( $params['parts_of'] ) ) {
				$where[] = "{$whole_alias}.id IN (" . implode( ',', array_fill( 0, count( $params['parts_of'] ), '%d' ) ) . ") AND NOT {$stand_in['sql']}";
				array_push( $query_params, ...$params['parts_of'], ...$stand_in['query_params'] );
			}
		}

		$authority_predicates = $catalogue_scope->apply_external_authority( $sql, $where, $query_params, $strict_external_authority );
		$where                = $authority_predicates['where'];
		$query_params         = $authority_predicates['query_params'];

		return array(
			'sql'             => $sql,
			'where'           => $where,
			'query_params'    => $query_params,
			'catalogue_scope' => $catalogue_scope,
			'variant_enabled' => $variant_enabled,
		);
	}

	/**
	 * The condition that an item has a document file of its own.
	 *
	 * @param string $item_alias Item-table alias.
	 * @return array{sql:string,query_params:array<int,mixed>}
	 */
	private function document_file_predicate( string $item_alias ): array {
		$versions = Free_Library_Database::instance()->get_table_name( 'item_versions' );
		$format   = Free_Library_Document_Files::sql_format_predicate( 'fv' );
		return array(
			'sql'          => "EXISTS (
                SELECT 1 FROM {$versions} fv
                WHERE fv.item_id = {$item_alias}.id
                  AND fv.version_role IN ('" . implode( "','", Free_Library_Document_Files::ROLES ) . "')
                  AND fv.source_type IN ('" . implode( "','", Free_Library_Document_Files::SOURCE_TYPES ) . "')
                  AND " . $format['sql'] . '
                  AND ' . $this->ready_language_version_predicate_sql( 'fv' ) . '
            )',
			'query_params' => $format['query_params'],
		);
	}

	/**
	 * Read catalogue items and their total count for the supplied query parameters.
	 *
	 * @param mixed $params Raw catalogue filters, pagination, and request-local access tokens.
	 * @return array<string,mixed>|WP_Error Catalogue response or a validation/availability error.
	 */
	public function get_items( $params ) {
		return $this->catalogue_items( $params, false );
	}

	/**
	 * Read the catalogue's works that have a document file, parts of larger works included.
	 *
	 * For the reading-app feed. No request parameter selects this filter.
	 *
	 * @param array<string,mixed> $params Catalogue filters, order and pagination.
	 * @return array<string,mixed>|WP_Error As get_items(), with `rows`: the stored item rows keyed by ID.
	 */
	public function get_document_file_items( array $params ) {
		return $this->catalogue_items( $params, false, true );
	}

	/**
	 * IDs of every work get_document_file_items() would list for these filters,
	 * newest first. For the feed's groups and hand-ordered lists.
	 *
	 * @param array<string,mixed> $params Catalogue filters.
	 * @param int                 $limit  Stop after this many; 0 for all.
	 * @return list<int>|WP_Error
	 */
	public function get_document_file_ids( array $params, int $limit = 0 ): array|WP_Error {
		$rows = $this->document_file_rows(
			$params,
			'SELECT DISTINCT i.id, i.date_created',
			'',
			' ORDER BY i.date_created DESC, i.id DESC' . ( $limit > 0 ? ' LIMIT %d' : '' ),
			$limit > 0 ? array( $limit ) : array()
		);
		return is_wp_error( $rows ) ? $rows : array_map( static fn( $row ) => (int) $row->id, $rows );
	}

	/**
	 * What to list for works chosen one by one: a work itself, or its parts in
	 * their order where it has no file and they do.
	 *
	 * @param list<int> $chosen Item IDs, in the order to keep.
	 * @return array<int,list<int>>|WP_Error By chosen ID; one with nothing to list is left out.
	 */
	public function get_document_file_choice( array $chosen ): array|WP_Error {
		$chosen = array_values( array_unique( $chosen ) );
		$listed = $chosen ? $this->get_document_file_ids( array( 'include' => $chosen ) ) : array();
		if ( is_wp_error( $listed ) ) {
			return $listed;
		}
		$choice = array();
		foreach ( $listed as $id ) {
			$choice[ $id ] = array( $id );
		}
		$others = array_values( array_diff( $chosen, $listed ) );
		$db     = Free_Library_Database::instance();
		$type   = '(SELECT t.slug FROM ' . $db->get_table_name( 'term_relationships' ) . ' r INNER JOIN ' . $db->get_table_name( 'terms' ) . " t ON t.term_id = r.term_id WHERE r.item_id = i.id AND t.taxonomy = 'type' LIMIT 1) AS type_slug";
		$rows   = $others
			? $this->document_file_rows( array( 'parts_of' => $others ), 'SELECT DISTINCT i.id, i.parent_id, i.menu_order, i.title, i.part_detail_1, i.part_detail_2, i.date_display, ' . $type, '', ' ORDER BY i.menu_order ASC, i.id ASC' )
			: array();
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$parts = array();
		foreach ( $rows as $row ) {
			$parts[ (int) $row->parent_id ][] = $row;
		}
		foreach ( $parts as $parent_id => $of_one ) {
			foreach ( Free_Library_Issue_Order::arrange( $of_one ) as $row ) {
				$choice[ $parent_id ][] = (int) $row->id;
			}
		}
		return array_intersect_key( array_replace( array_fill_keys( $chosen, array() ), $choice ), $choice );
	}

	/**
	 * One page of the authors who have such a work, by name.
	 *
	 * @param int $page     Page number.
	 * @param int $per_page Authors on a page.
	 * @return array{rows:list<object>,pages:int}|WP_Error Rows with `id` and `name`.
	 */
	public function get_document_file_authors( int $page, int $per_page ): array|WP_Error {
		$db      = Free_Library_Database::instance();
		$join    = ' INNER JOIN ' . $db->get_table_name( 'item_author_relationships' ) . ' iar_list ON iar_list.item_id = i.id
			INNER JOIN ' . $db->get_table_name( 'authors' ) . ' a_list ON a_list.id = iar_list.author_id';
		$params  = array( 'attributed_works' => true );
		$authors = $this->document_file_rows( $params, 'SELECT DISTINCT a_list.id, a_list.name', $join, ' ORDER BY a_list.name ASC, a_list.id ASC LIMIT %d OFFSET %d', array( $per_page, ( max( 1, $page ) - 1 ) * $per_page ) );
		if ( is_wp_error( $authors ) ) {
			return $authors;
		}
		$total = $this->document_file_rows( $params, 'SELECT COUNT(DISTINCT a_list.id) AS total', $join );
		if ( is_wp_error( $total ) ) {
			return $total;
		}
		return array(
			'rows'  => $authors,
			'pages' => (int) ceil( (int) ( $total[0]->total ?? 0 ) / $per_page ),
		);
	}

	/**
	 * IDs of the terms that have such a work, or the whole of one.
	 *
	 * @return list<int>|WP_Error
	 */
	public function get_document_file_term_ids(): array|WP_Error {
		$rel = Free_Library_Database::instance()->get_table_name( 'term_relationships' );
		$ids = array();
		foreach ( array( 'i', Free_Library_Catalogue_Discovery_Scope::WHOLE_ALIAS ) as $item ) {
			$rows = $this->document_file_rows( array(), 'SELECT DISTINCT tr_list.term_id', " INNER JOIN {$rel} tr_list ON tr_list.item_id = {$item}.id" );
			if ( is_wp_error( $rows ) ) {
				return $rows;
			}
			foreach ( $rows as $row ) {
				$ids[ (int) $row->term_id ] = (int) $row->term_id;
			}
		}
		return array_values( $ids );
	}

	/**
	 * Select something else over the document-file catalogue query, so that the
	 * same rules decide what belongs to a list of the feed.
	 *
	 * @param array<string,mixed> $params      Catalogue filters.
	 * @param string              $select      SELECT clause, fixed in the code.
	 * @param string              $join        Further joins, fixed in the code.
	 * @param string              $tail        Order and limit, fixed in the code.
	 * @param list<int>           $tail_params Values for the tail.
	 * @return list<object>|WP_Error
	 */
	private function document_file_rows( array $params, string $select, string $join = '', string $tail = '', array $tail_params = array() ): array|WP_Error {
		global $wpdb;
		$query = $this->build_catalogue_query( $params, true, true );
		if ( ! $query['catalogue_scope']->is_valid() ) {
			return $this->catalogue_unavailable();
		}
		$sql    = $select . substr( $query['sql'], strlen( 'SELECT DISTINCT i.*' ) ) . $join . ' WHERE ' . implode( ' AND ', $query['where'] ) . $tail;
		$values = array_merge( $query['query_params'], $tail_params );
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The statement is assembled from fixed fragments; all caller values are passed through the prepare argument list.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $values ) );
		if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
			return $this->catalogue_unavailable();
		}
		return $rows;
	}

	/**
	 * The items of a catalogue question that have a contents entry fulfilling a
	 * condition. Parts of larger works count as they do on an author's page: an
	 * issue of a periodical is found where its periodical is. Works that belong
	 * to a course are left out, as the same entry stands in the original.
	 *
	 * @param array<string,mixed> $filters   Catalogue filters, without search words.
	 * @param string              $condition SQL about the item `i`, fixed in the code.
	 * @param list<mixed>         $values    Values for the condition.
	 * @param int                 $limit     Most items to return.
	 * @return array{rows:list<object>,complete:bool}|WP_Error
	 */
	public function get_items_with_entries( array $filters, string $condition, array $values, int $limit ): array|WP_Error {
		global $wpdb;
		$query     = $this->build_catalogue_query( $filters, true, false, true );
		$ownership = new Free_Library_Anonymous_Index_Query_Spec( array( 'top_level' => false ) );
		$owned     = $ownership->library_owned_predicate( 'i' );
		if ( ! $query['catalogue_scope']->is_valid() || '' === $owned ) {
			return $this->catalogue_unavailable();
		}
		$sql = 'SELECT DISTINCT i.id, i.title, i.slug, i.date_display, i.date_start, i.language_code, i.parent_id'
			. substr( $query['sql'], strlen( 'SELECT DISTINCT i.*' ) )
			. ' WHERE ' . implode( ' AND ', $query['where'] ) . " AND {$owned} AND {$condition} ORDER BY i.id DESC LIMIT %d";
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The statement is assembled from fixed fragments; all caller values are passed through the prepare argument list.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $query['query_params'], $values, array( $limit + 1 ) ) ) );
		if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
			return $this->catalogue_unavailable();
		}
		return array(
			'rows'     => array_slice( $rows, 0, $limit ),
			'complete' => count( $rows ) <= $limit,
		);
	}

	/**
	 * Which works the catalogue shows the current person, with drafts for editors.
	 *
	 * @param list<int>|null $among Works to choose from, or null for all.
	 * @return list<int>|WP_Error
	 */
	public function get_catalogue_work_ids( ?array $among = null ): array|WP_Error {
		global $wpdb;
		if ( array() === $among ) {
			return array();
		}
		$query = $this->build_catalogue_query( array( 'status' => 'with_drafts' ), true );
		if ( ! $query['catalogue_scope']->is_valid() ) {
			return $this->catalogue_unavailable();
		}
		$sql    = 'SELECT DISTINCT i.id' . substr( $query['sql'], strlen( 'SELECT DISTINCT i.*' ) ) . ' WHERE ' . implode( ' AND ', $query['where'] );
		$sql   .= null === $among ? '' : ' AND i.id IN (' . implode( ',', array_map( 'intval', $among ) ) . ')';
		$values = array_values( $query['query_params'] );
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The statement is assembled from fixed fragments and integers; all caller values are passed through the prepare argument list.
		$ids = $wpdb->get_col( $values ? $wpdb->prepare( $sql, $values ) : $sql );
		return empty( $wpdb->last_error ) ? array_map( 'intval', $ids ) : $this->catalogue_unavailable();
	}

	/**
	 * Read host-search candidates through catalogue discovery and metadata projection.
	 *
	 * @param mixed $params Raw search and catalogue parameters; this method casts them to an array.
	 * @return array<string,mixed>|WP_Error Catalogue response or a validation/availability error.
	 */
	public function get_search_items( $params ) {
		$params                = (array) $params;
		$params['count_total'] = false;
		return $this->catalogue_items( $params, true );
	}

	/**
	 * Normalize opt-in and structured search filters while preserving untouched query parameters.
	 *
	 * The return remains an open parameter array because other catalogue filters are passed through unchanged.
	 *
	 * @param array<array-key,mixed> $params Raw catalogue query parameters.
	 * @return array<array-key,mixed>|WP_Error Parameters with admitted search fields, or a search-validation error.
	 */
	private function normalize_catalogue_search_params( array $params ) {
		if ( array_key_exists( 'search_mode', $params ) ) {
			if ( ! is_string( $params['search_mode'] ) || 'terms' !== sanitize_key( $params['search_mode'] ) ) {
				return new WP_Error(
					'search_invalid_mode',
					__( 'The selected search mode is invalid.', 'free-library' ),
					array( 'status' => 400 )
				);
			}
			$parsed = Free_Library_Search_Query::parse( $params['search'] ?? '' );
			if ( is_wp_error( $parsed ) ) {
				return $parsed;
			}
			if ( array_key_exists( 'search_in', $params ) && ! is_string( $params['search_in'] ) ) {
				return new WP_Error(
					'search_invalid_field',
					__( 'The selected search fields are invalid.', 'free-library' ),
					array( 'status' => 400 )
				);
			}
			$search_in = isset( $params['search_in'] ) ? sanitize_key( $params['search_in'] ) : 'all';
			if ( ! in_array( $search_in, array( 'all', 'title', 'description', 'author' ), true ) ) {
				return new WP_Error(
					'search_invalid_field',
					__( 'The selected search fields are invalid.', 'free-library' ),
					array( 'status' => 400 )
				);
			}
			$params              = array_merge( $params, $parsed );
			$params['search_in'] = $search_in;
			return $params;
		}

		$has_structured_search = self::search_terms_present( $params['search_terms'] ?? null )
			|| self::search_terms_present( $params['search_exact'] ?? null )
			|| self::search_terms_present( $params['search_exclude'] ?? null );
		if ( $has_structured_search ) {
			if ( array_key_exists( 'search_in', $params ) && ! is_string( $params['search_in'] ) ) {
				return new WP_Error(
					'search_invalid_field',
					__( 'The selected search fields are invalid.', 'free-library' ),
					array( 'status' => 400 )
				);
			}
			$search_in = isset( $params['search_in'] ) ? sanitize_key( $params['search_in'] ) : 'all';
			if ( ! in_array( $search_in, array( 'all', 'title', 'description', 'author' ), true ) ) {
				return new WP_Error(
					'search_invalid_field',
					__( 'The selected search fields are invalid.', 'free-library' ),
					array( 'status' => 400 )
				);
			}
			$params['search_in'] = $search_in;
		}

		return $params;
	}

	/**
	 * Create the standard catalogue-unavailable error.
	 *
	 * @return WP_Error Catalogue availability error.
	 */
	private function catalogue_unavailable() {
		return new WP_Error(
			'catalogue_unavailable',
			__( 'The catalogue is temporarily unavailable.', 'free-library' ),
			array( 'status' => 503 )
		);
	}

	/**
	 * Return the finite refusal for an incomplete hierarchy.
	 *
	 * @return WP_Error Hierarchy cost refusal.
	 */
	private function catalogue_hierarchy_limit() {
		return new WP_Error(
			'catalogue_hierarchy_limit',
			__( 'The contents exceed the limits for a complete response.', 'free-library' ),
			array( 'status' => 413 )
		);
	}

	/**
	 * Check only the emitted projection's compact serialized size.
	 *
	 * @param array<array-key,mixed> $data Final emitted data, without private observations.
	 * @return WP_Error|null Unavailable/size refusal, or null within the bound.
	 */
	private function item_response_budget_error( array $data ): ?WP_Error {
		try {
			$encoded = wp_json_encode( $data );
		} catch ( Throwable $error ) {
			return $this->catalogue_unavailable();
		}
		if ( false === $encoded ) {
			return $this->catalogue_unavailable();
		}
		if ( strlen( $encoded ) > self::MAX_RESPONSE_BYTES ) {
			return new WP_Error(
				'catalogue_output_limit',
				__( 'The response exceeds the catalogue size limit.', 'free-library' ),
				array( 'status' => 413 )
			);
		}
		return null;
	}

	/**
	 * Admit native positive canonical hierarchy identities without coercion.
	 *
	 * @param mixed $value Native identifier.
	 * @return int|null Canonical identifier, or null for malformed state.
	 */
	private function canonical_hierarchy_id( $value ): ?int {
		if ( is_int( $value ) ) {
			return $value > 0 ? $value : null;
		}
		if ( ! is_string( $value ) || ! preg_match( '/^[1-9][0-9]*$/D', $value ) ) {
			return null;
		}
		$id = filter_var( $value, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
		return false === $id ? null : $id;
	}

	/**
	 * Resolve thumbnail data once per item, size and sizes list in a request.
	 *
	 * @param mixed  $item Item row or response array.
	 * @param string $size Requested image size.
	 * @param string $sizes Responsive sizes attribute.
	 * @return array<array-key,mixed>|null Thumbnail image data, or null when the item has no resolvable cover.
	 */
	private function thumbnail_image_data( $item, $size = 'medium', $sizes = '' ): ?array {
		$id  = is_object( $item ) ? (int) ( $item->id ?? 0 ) : (int) ( is_array( $item ) ? ( $item['id'] ?? 0 ) : 0 );
		$key = $id . '|' . (string) $size . '|' . (string) $sizes;
		if ( ! array_key_exists( $key, $this->thumbnail_images ) ) {
			$this->thumbnail_images[ $key ] = free_library_get_thumbnail_image_data( $item, $size, $sizes );
		}
		return $this->thumbnail_images[ $key ];
	}

	/**
	 * Whether a cover has to be asked for with the reader's token: always for a
	 * private work, otherwise when it is not to be had without.
	 *
	 * @param object                       $item        Item row.
	 * @param array<array-key,mixed>|null $image       Thumbnail data read without a token.
	 * @param mixed                        $share_token Token of the reader.
	 */
	private function cover_needs_token( object $item, ?array $image, $share_token ): bool {
		return ! empty( $item->thumbnail_path )
			&& ( 'private' === ( $item->visibility ?? '' ) || ( '' !== (string) $share_token && empty( $image['src'] ) ) );
	}

	/**
	 * Whether a raw search selector carries at least one non-empty term.
	 *
	 * @param mixed $value Scalar or list of raw terms.
	 * @return bool
	 */
	private static function search_terms_present( $value ): bool {
		foreach ( is_array( $value ) ? $value : array( $value ) as $term ) {
			if ( is_scalar( $term ) && '' !== trim( (string) $term ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Reserve raw child rows and reject malformed or repeated identities before enrichment.
	 *
	 * @param array<array-key,mixed>                    $rows Native child result rows.
	 * @param array{remaining:int,seen:array<int,true>} $traversal Operation-local raw-row budget and visited identities.
	 * @param array<int>                                $parent_ids Queried parent identities.
	 * @return WP_Error|null Availability/cost refusal, or null after accounting.
	 */
	private function consume_hierarchy_rows( array $rows, array &$traversal, array $parent_ids ): ?WP_Error {
		if ( ! array_is_list( $rows ) ) {
			return $this->catalogue_unavailable();
		}
		if ( count( $rows ) > $traversal['remaining'] ) {
			return $this->catalogue_hierarchy_limit();
		}
		$traversal['remaining'] -= count( $rows );
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				return $this->catalogue_unavailable();
			}
			$id        = $this->canonical_hierarchy_id( $row['id'] ?? null );
			$parent_id = $this->canonical_hierarchy_id( $row['parent_id'] ?? null );
			if ( null === $id || null === $parent_id || ! in_array( $parent_id, $parent_ids, true ) || $id === $parent_id || isset( $traversal['seen'][ $id ] ) ) {
				return $this->catalogue_unavailable();
			}
			$traversal['seen'][ $id ] = true;
		}
		return null;
	}

	/**
	 * Run catalogue discovery, projection, and optional total-count queries.
	 *
	 * @param mixed $params Raw catalogue parameters, cast to an open parameter array here.
	 * @param bool  $search_projection Whether to return the bounded search metadata projection.
	 * @param bool  $with_document_file Whether to keep only works with a document file, and return their stored rows.
	 * @return array{data:list<array<string,mixed>>,total:int,pages:int,_lms_authority:mixed}|WP_Error Catalogue projections and counts, or a validation/availability error.
	 */
	private function catalogue_items( $params, $search_projection, bool $with_document_file = false ) {
		global $wpdb;
		$db_manager  = Free_Library_Database::instance();
		$items_table = $db_manager->get_table_name( 'items' );
		$params      = $this->normalize_catalogue_search_params( (array) $params );
		if ( is_wp_error( $params ) ) {
			return $params;
		}
		if ( array_key_exists( 'hierarchy', $params ) && ! in_array( $params['hierarchy'], array( 'include', 'omit' ), true ) ) {
			return new WP_Error( 'rest_invalid_param', __( 'The selected hierarchy projection is invalid.', 'free-library' ), array( 'status' => 400 ) );
		}
		$include_hierarchy = 'omit' !== ( $params['hierarchy'] ?? 'include' );

		$per_page        = isset( $params['per_page'] ) ? intval( $params['per_page'] ) : 10;
		$per_page        = max( 1, min( 100, $per_page ) );
		$page            = isset( $params['page'] ) ? intval( $params['page'] ) : 1;
		$page            = max( 1, $page );
		$offset          = ( $page - 1 ) * $per_page;
		$query           = $this->build_catalogue_query( $params, $search_projection || $with_document_file, $with_document_file );
		$catalogue_scope = $query['catalogue_scope'];
		if ( ! $catalogue_scope->is_valid() ) {
			return $this->catalogue_unavailable();
		}
		$sql          = $query['sql'] . ' WHERE ' . implode( ' AND ', $query['where'] );
		$where        = $query['where'];
		$query_params = $query['query_params'];

		// Sorting.
		$selected        = '';
		$orderby         = isset( $params['orderby'] ) ? sanitize_key( $params['orderby'] ) : 'date_created';
		$order           = isset( $params['order'] ) ? strtoupper( sanitize_key( $params['order'] ) ) : 'DESC';
		$order_direction = 'ASC' === $order ? 'ASC' : 'DESC';

		if ( 'search_relevance' === $orderby && ! empty( $params['search_rank_term'] ) ) {
			$rank_term = mb_substr( trim( sanitize_text_field( (string) $params['search_rank_term'] ) ), 0, 200 );
			$contains  = '%' . $wpdb->esc_like( $rank_term ) . '%';
			$prefix    = $wpdb->esc_like( $rank_term ) . '%';
			$sql      .= $wpdb->prepare(
				" ORDER BY
                    CASE
                        WHEN LOWER(i.title) = LOWER(%s) THEN 0
                        WHEN i.title LIKE %s THEN 1
                        WHEN i.title LIKE %s THEN 2
                        WHEN COALESCE(i.item_author, '') LIKE %s THEN 3
                        WHEN COALESCE(i.tags, '') LIKE %s THEN 4
                        ELSE 5
                    END ASC,
                    i.date_created DESC,
                    i.id DESC",
				$rank_term,
				$prefix,
				$contains,
				$contains,
				$contains
			);
		} elseif ( 'menu_order' === $orderby ) {
			$sql .= " ORDER BY i.menu_order {$order_direction}, i.id {$order_direction}";
		} elseif ( 'date_created' === $orderby && empty( $params['author'] ) ) {
			$sql .= " ORDER BY i.date_created {$order_direction}, i.id {$order_direction}";
		} elseif ( 'my_rating' === $orderby && get_current_user_id() > 0 && Free_Library_Ratings::are_used() ) {
			$selected = Free_Library_Ratings::select_sql( get_current_user_id() );
			$sql     .= " ORDER BY my_rating {$order_direction}, i.date_created DESC, i.id DESC";
		} elseif ( 'title' === $orderby && $with_document_file ) {
			// The feed names a part "Whole: part", so it has to stand there too.
			// The expression is selected because DISTINCT orders by nothing else.
			$selected = ', COALESCE((SELECT CASE WHEN p_shown.title = \'\' OR LOCATE(p_shown.title, i.title) = 1 THEN i.title'
				. " ELSE CONCAT(p_shown.title, ': ', i.title) END FROM {$items_table} p_shown WHERE p_shown.id = i.parent_id), i.title) AS shown_title";
			$sql        .= " ORDER BY shown_title {$order_direction}, i.id {$order_direction}";
		} else {
			$order_col = 'i.date_created';
			if ( 'title' === $orderby ) {
				$order_col = 'i.title';
			}
			if ( 'author' === $orderby ) {
				$order_col = 'i.item_author';
			}
			$sql .= " ORDER BY {$order_col} {$order_direction}, i.id {$order_direction}";
		}

		// Pagination.
		$sql           .= ' LIMIT %d OFFSET %d';
		$query_params[] = $per_page;
		$query_params[] = $offset;

		// Only the page selects what it is sorted by: the count below reads its joins from $sql.
		$page_sql = substr_replace( $sql, $selected, strlen( 'SELECT DISTINCT i.*' ), 0 );
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The statement is assembled from fixed fragments; all caller values are passed through the prepare argument list.
		$items = $wpdb->get_results( $wpdb->prepare( $page_sql, $query_params ) );
		if ( ! is_array( $items ) || ! empty( $wpdb->last_error ) ) {
			return $this->catalogue_unavailable();
		}

		$catalogue_scope->record_result_items( $items );

		$data = array();
		if ( $search_projection ) {
			$data = $this->project_search_items( $items );
			if ( is_wp_error( $data ) ) {
				return $data;
			}
		} elseif ( ! empty( $items ) ) {
			$item_ids           = wp_list_pluck( $items, 'id' );
			$requested_language = $params['lang'] ?? ( $params['content_language'] ?? '' );
			// Preserve request-local sharing authority when preparing file,
			// reader and cover links. Listing the right IDs alone is not
			// sufficient: enrichment must use the same credential as access.
			$item_token        = (string) free_library_without_link_token( sanitize_text_field( $params['share_token'] ?? '' ) );
			$collection_token  = (string) free_library_without_link_token( sanitize_text_field( $params['collection_share_token'] ?? '' ) );
			$share_token       = '' !== $item_token ? $item_token : $collection_token;
			$item_share_tokens = array();
			if ( '' !== $item_token && '' !== $collection_token && $item_token !== $collection_token ) {
				foreach ( $items as $candidate ) {
					$primary_access   = Free_Library_Policy_Service::decide_item_content_read( $candidate, $item_token );
					$alternate_access = Free_Library_Policy_Service::decide_item_metadata_view( $candidate, $collection_token );
					if ( 'legacy_item_metadata_unavailable' === ( $alternate_access['reason']['code'] ?? '' ) ) {
						return $this->catalogue_unavailable();
					}
					if ( empty( $primary_access['allowed'] ) && ! empty( $alternate_access['allowed'] ) ) {
						$item_share_tokens[ (int) $candidate->id ] = $collection_token;
					}
				}
			}
			$data = $this->enrich_items( $items, $item_ids, $share_token, $requested_language, $item_share_tokens, false, $query['variant_enabled'], $include_hierarchy );
			if ( is_wp_error( $data ) ) {
				return $data;
			}
		}

		if ( ! $include_hierarchy ) {
			foreach ( $data as &$item_data ) {
				$item_data = $this->omit_item_hierarchy( $item_data );
			}
			unset( $item_data );
		}

		$budget_error = $this->item_response_budget_error( $data );
		if ( null !== $budget_error ) {
			return $budget_error;
		}

		$count_total = ! array_key_exists( 'count_total', $params ) || rest_sanitize_boolean( $params['count_total'] );
		if ( $count_total ) {
			// Tables and joins are those of the SELECT; ORDER/LIMIT
			// never enter this statement and therefore cannot skew totals.
			$count_sql          = 'SELECT COUNT(DISTINCT i.id)' . substr( $query['sql'], strlen( 'SELECT DISTINCT i.*' ) );
			$count_sql         .= ' WHERE ' . implode( ' AND ', $where );
			$count_query_params = array_slice( $query_params, 0, -2 );
			if ( empty( $count_query_params ) ) {
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- No caller values enter this branch; the statement contains only fixed fragments and table identifiers.
				$total_items = $wpdb->get_var( $count_sql );
			} else {
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The statement is assembled from fixed fragments; all caller values are passed through the prepare argument list.
				$total_items = $wpdb->get_var( $wpdb->prepare( $count_sql, $count_query_params ) );
			}
			if ( null === $total_items || ! empty( $wpdb->last_error ) ) {
				return $this->catalogue_unavailable();
			}
		} else {
			$total_items = count( $data );
		}

		$result = array(
			'data'           => $data,
			'total'          => (int) $total_items,
			'pages'          => (int) ceil( $total_items / $per_page ),
			'_lms_authority' => $catalogue_scope->authority_metadata(),
		);
		if ( $with_document_file ) {
			$result['rows'] = array_column( $items, null, 'id' );
		}
		return $result;
	}

	/**
	 * Project canonical item rows and their related terms and authors for host search.
	 *
	 * @param array<array-key,mixed> $items Raw rows returned by the catalogue query; invalid row values produce an unavailable error.
	 * @return list<array<string,mixed>>|WP_Error Search metadata projections or an unavailable error.
	 */
	private function project_search_items( array $items ) {
		if ( empty( $items ) ) {
			return array();
		}

		global $wpdb;
		$db_manager       = Free_Library_Database::instance();
		$terms_table      = $db_manager->get_table_name( 'terms' );
		$term_rel_table   = $db_manager->get_table_name( 'term_relationships' );
		$author_rel_table = $db_manager->get_table_name( 'item_author_relationships' );
		$authors_table    = $db_manager->get_table_name( 'authors' );
		$item_ids         = array_values(
			array_filter(
				array_map(
					static function ( $item ) {
						return (int) ( is_object( $item ) ? ( $item->id ?? 0 ) : 0 );
					},
					$items
				),
				static function ( $item_id ) {
					return $item_id > 0;
				}
			)
		);
		if ( empty( $item_ids ) ) {
			return $this->catalogue_unavailable();
		}
		$item_ids_placeholders = implode( ',', array_fill( 0, count( $item_ids ), '%d' ) );

		$terms_rows = $wpdb->get_results(
			$wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Fixed table identifiers and a bounded generated %d list; every item ID is prepared.
				"SELECT r.item_id, t.name, t.slug, t.taxonomy FROM {$terms_table} t INNER JOIN {$term_rel_table} r ON r.term_id = t.term_id WHERE r.item_id IN ({$item_ids_placeholders})",
				$item_ids
			),
			ARRAY_A
		);
		if ( ! is_array( $terms_rows ) || ! empty( $wpdb->last_error ) ) {
			return $this->catalogue_unavailable();
		}
		$terms_by_item = array();
		foreach ( $terms_rows as $term ) {
			$item_id  = (int) ( $term['item_id'] ?? 0 );
			$taxonomy = sanitize_key( $term['taxonomy'] ?? '' );
			if ( $item_id < 1 || '' === $taxonomy ) {
				continue;
			}
			$terms_by_item[ $item_id ][ $taxonomy ][] = array(
				'name' => stripslashes( (string) ( $term['name'] ?? '' ) ),
				'slug' => (string) ( $term['slug'] ?? '' ),
			);
		}

		$has_author_sort_order = free_library_schema_column_exists( $author_rel_table, 'sort_order' );
		if ( ! empty( $wpdb->last_error ) ) {
			return $this->catalogue_unavailable();
		}
		$author_order = $has_author_sort_order
			? ' ORDER BY r.item_id ASC, r.sort_order ASC, r.id ASC'
			: ' ORDER BY r.item_id ASC, r.id ASC';
		$author_rows  = $wpdb->get_results(
			$wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Fixed table/order fragments and a bounded generated %d list; every item ID is prepared.
				"SELECT r.item_id, r.author_role, r.display_name, a.name FROM {$author_rel_table} r INNER JOIN {$authors_table} a ON a.id = r.author_id WHERE r.item_id IN ({$item_ids_placeholders}){$author_order}",
				$item_ids
			),
			ARRAY_A
		);
		if ( ! is_array( $author_rows ) || ! empty( $wpdb->last_error ) ) {
			return $this->catalogue_unavailable();
		}
		$authors_by_item = array();
		foreach ( $author_rows as $author ) {
			$item_id = (int) ( $author['item_id'] ?? 0 );
			if ( $item_id < 1 ) {
				continue;
			}
			$authors_by_item[ $item_id ][] = array(
				'display_name' => stripslashes( (string) ( $author['display_name'] ?? '' ) ),
				'name'         => stripslashes( (string) ( $author['name'] ?? '' ) ),
				'role'         => sanitize_key( $author['author_role'] ?? 'author' ),
			);
		}

		$projected = array();
		foreach ( $items as $item ) {
			if ( ! is_object( $item ) ) {
				return $this->catalogue_unavailable();
			}
			$item_id = (int) ( $item->id ?? 0 );
			if ( $item_id < 1 ) {
				return $this->catalogue_unavailable();
			}
			$slug            = (string) ( $item->slug ?? '' );
			$thumbnail_image = function_exists( 'free_library_get_thumbnail_image_data' )
				? $this->thumbnail_image_data( $item )
				: null;
			if ( ! is_array( $thumbnail_image ) ) {
				$thumbnail_image = null;
			}
			$projected[] = array(
				'id'              => $item_id,
				'title'           => stripslashes( (string) ( $item->title ?? '' ) ),
				'description'     => stripslashes( (string) ( $item->description ?? '' ) ),
				'slug'            => $slug,
				'status'          => sanitize_key( $item->status ?? 'publish' ),
				'author_id'       => (int) ( $item->author_id ?? 0 ),
				'visibility'      => sanitize_key( $item->visibility ?? 'public' ),
				'access_level'    => sanitize_key( $item->access_level ?? 'default' ),
				'item_author'     => stripslashes( (string) ( $item->item_author ?? '' ) ),
				'tags'            => stripslashes( (string) ( $item->tags ?? '' ) ),
				'date_created'    => (string) ( $item->date_created ?? '' ),
				'date_modified'   => (string) ( $item->date_modified ?? '' ),
				'permalink'       => function_exists( 'free_library_get_item_permalink' )
					? free_library_get_item_permalink( '' !== $slug ? $slug : $item_id )
					: '',
				'thumbnail_url'   => $thumbnail_image['src'] ?? null,
				'thumbnail_image' => $thumbnail_image,
				'terms'           => $terms_by_item[ $item_id ] ?? array(),
				'authors_full'    => $authors_by_item[ $item_id ] ?? array(),
			);
		}
		return $projected;
	}

	/**
	 * Return current-scope availability for the four catalogue facets.
	 *
	 * @param mixed $params Raw catalogue filters; converted to an open parameter array before normalization.
	 * @return array{type:list<array{value:string,count:int}>,content_category:list<array{value:string,count:int}>,language:list<array{value:string,count:int}>,author:list<array{value:string,name:string,count:int}>}|WP_Error Facet entries or a validation/availability error.
	 */
	public function get_facets( $params ) {
		$read = $this->get_facets_with_authority( $params );
		return is_wp_error( $read ) ? $read : $read['facets'];
	}

	/**
	 * Read the facets and say whether their LMS authority allows a shared cache.
	 *
	 * The answer is false when any facet's scope could not classify LMS-owned
	 * candidates (a failed projection query), so a degraded result is never kept.
	 *
	 * @param mixed $params Raw catalogue discovery parameters.
	 * @return array{facets:array{type:list<array{value:string,count:int}>,content_category:list<array{value:string,count:int}>,language:list<array{value:string,count:int}>,author:list<array{value:string,name:string,count:int}>},cacheable:bool}|WP_Error
	 */
	public function get_facets_with_authority( $params ) {
		$params = $this->normalize_catalogue_search_params( (array) $params );
		if ( is_wp_error( $params ) ) {
			return $params;
		}
		$params = $this->normalize_author_search_params( $params );
		if ( is_wp_error( $params ) ) {
			return $params;
		}
		$params        = $this->facet_query_params( $params );
		$facets        = array(
			'type'             => array(),
			'content_category' => array(),
			'language'         => array(),
			'author'           => array(),
		);
		$cacheable     = true;
		$author_search = isset( $params['author_search'] ) ? (string) $params['author_search'] : '';
		$families      = '' !== $author_search
			? array( 'author' )
			: array( 'type', 'content_category', 'language', 'author' );
		foreach ( $families as $facet ) {
			$facet_params = $params;
			if ( 'type' === $facet ) {
				unset( $facet_params['type'] );
			} elseif ( 'content_category' === $facet ) {
				unset( $facet_params['content_category'] );
			} elseif ( 'language' === $facet ) {
				unset( $facet_params['available_in'], $facet_params['language'] );
			} else {
				unset( $facet_params['bibliographic_author_ids'] );
			}

			// The filter by author finds parts of works too, so they count.
			$query = $this->build_catalogue_query( $facet_params, true, false, 'author' === $facet );
			if ( ! $query['catalogue_scope']->is_valid() ) {
				return $this->facets_unavailable();
			}
			$authority = $query['catalogue_scope']->authority_metadata();
			$cacheable = $cacheable && ! empty( $authority['cacheable'] );

			if ( 'author' === $facet ) {
				$aggregate = $this->run_author_facet( $query, $author_search, $params['bibliographic_author_ids'] ?? null );
			} else {
				$aggregate = $this->run_facet_aggregate( $facet, $query );
			}
			if ( is_wp_error( $aggregate ) ) {
				return $aggregate;
			}
			$facets[ $facet ] = $aggregate;
		}

		return array(
			'facets'    => $facets,
			'cacheable' => $cacheable,
		);
	}

	/**
	 * Validate and trim the optional author-name facet search.
	 *
	 * @param array<array-key,mixed> $params Normalized catalogue parameters.
	 * @return array<array-key,mixed>|WP_Error Parameters with an empty search removed, or a 400 validation error.
	 */
	private function normalize_author_search_params( array $params ) {
		if ( ! array_key_exists( 'author_search', $params ) ) {
			return $params;
		}
		if ( ! is_string( $params['author_search'] ) ) {
			return new WP_Error(
				'rest_invalid_param',
				__( 'author_search must be a string.', 'free-library' ),
				array( 'status' => 400 )
			);
		}
		$author_search = trim( $params['author_search'] );
		$length        = function_exists( 'mb_strlen' ) ? mb_strlen( $author_search ) : strlen( $author_search );
		if ( $length > 100 ) {
			return new WP_Error(
				'rest_invalid_param',
				__( 'author_search must be at most 100 characters.', 'free-library' ),
				array( 'status' => 400 )
			);
		}
		if ( '' === $author_search ) {
			unset( $params['author_search'] );
		} else {
			$params['author_search'] = $author_search;
		}
		return $params;
	}

	/**
	 * Remove list pagination, sorting, total-count, and ranking inputs while preserving discovery predicates.
	 *
	 * All other keys and values remain unchanged for the disjunctive facet query.
	 *
	 * @param array<array-key,mixed> $params Catalogue parameters after existing normalization.
	 * @return array<array-key,mixed> Parameters with only result-list concerns removed.
	 */
	private function facet_query_params( array $params ) {
		unset(
			$params['page'],
			$params['per_page'],
			$params['order'],
			$params['orderby'],
			$params['count_total'],
			$params['search_rank_term']
		);
		return $params;
	}

	/**
	 * Execute one grouped count over the policy-filtered candidate IDs.
	 *
	 * @param 'type'|'content_category'|'language'                                                                                           $facet Facet being aggregated.
	 * @param array{sql:string,where:array<int,string>,query_params:array<int,mixed>,catalogue_scope:Free_Library_Catalogue_Discovery_Scope} $query Prepared catalogue query parts and discovery scope.
	 * @return list<array{value:string,count:int}>|WP_Error Sorted facet entries or an availability error.
	 */
	private function run_facet_aggregate( $facet, array $query ) {
		global $wpdb;
		$db_manager  = Free_Library_Database::instance();
		$terms_table = $db_manager->get_table_name( 'terms' );
		$rel_table   = $db_manager->get_table_name( 'term_relationships' );
		$base_sql    = $query['sql'] . ' WHERE ' . implode( ' AND ', $query['where'] );
		$base_params = $query['query_params'];

		if ( 'language' === $facet ) {
			$item_language_json = $this->resource_language_json_sql( 'i' );
			$base_ids_sql       = 'SELECT DISTINCT i.id AS item_id, i.language_code AS legacy_source_language, '
				. $item_language_json['safe_json'] . ' AS safe_extra_data';
			$from_position      = strpos( $base_sql, ' FROM ' );
			$where_position     = strpos( $base_sql, ' WHERE ' );
			if ( false === $from_position || false === $where_position ) {
				return $this->facets_unavailable();
			}
			$base_ids_sql .= ' FROM ' . substr( $base_sql, $from_position + 6, $where_position - ( $from_position + 6 ) );
			$base_ids_sql .= ' WHERE ' . substr( $base_sql, $where_position + 7 );

			$versions_table   = free_library_variant_player_feature_enabled() ? $db_manager->get_table_name( 'item_versions' ) : '';
			$language_sources = $this->resource_language_facet_sources_sql( $base_ids_sql, $versions_table );
			$language_params  = array_merge( $base_params, $base_params );
			if ( free_library_variant_player_feature_enabled() ) {
				$language_params = array_merge( $language_params, $base_params );
			}
			$aggregate_sql = 'SELECT LOWER(language_code) AS value, COUNT(DISTINCT item_id) AS facet_count FROM ('
				. implode( ' UNION ', $language_sources )
				. ") languages WHERE language_code <> '' GROUP BY LOWER(language_code) HAVING COUNT(DISTINCT item_id) > 0 ORDER BY value ASC";
			$rows          = $this->prepared_facet_results( $aggregate_sql, $language_params );
			if ( is_wp_error( $rows ) ) {
				return $rows;
			}
			$counts = array();
			foreach ( $rows as $row ) {
				$value           = (string) $this->facet_row_value( $row, 'value' );
				$count           = $this->facet_row_count( $row );
				$canonical_value = $this->canonical_resource_language_code( $value );
				if ( null === $canonical_value || $count < 1 ) {
					continue;
				}
				$counts[ $canonical_value ] = ( $counts[ $canonical_value ] ?? 0 ) + $count;
			}
			return $this->format_facet_counts( $counts );
		}

		$taxonomy          = 'type' === $facet ? 'type' : 'content_category';
		$show_in_catalogue = 'type' === $facet ? ' AND terms.show_in_catalogue = 1' : '';
		$aggregate_sql     = 'SELECT terms.slug AS value, COUNT(DISTINCT candidates.item_id) AS facet_count
            FROM (SELECT DISTINCT i.id AS item_id';
		$from_position     = strpos( $base_sql, ' FROM ' );
		$where_position    = strpos( $base_sql, ' WHERE ' );
		if ( false === $from_position || false === $where_position ) {
			return $this->facets_unavailable();
		}
		$aggregate_sql .= ' FROM ' . substr( $base_sql, $from_position + 6, $where_position - ( $from_position + 6 ) );
		$aggregate_sql .= ' WHERE ' . substr( $base_sql, $where_position + 7 ) . ") candidates
            INNER JOIN {$rel_table} relationships ON relationships.item_id = candidates.item_id
            INNER JOIN {$terms_table} terms ON terms.term_id = relationships.term_id
            WHERE terms.taxonomy = %s{$show_in_catalogue} AND COALESCE(terms.slug, '') <> ''
            GROUP BY terms.slug
            HAVING COUNT(DISTINCT candidates.item_id) > 0
            ORDER BY terms.slug ASC";
		$rows           = $this->prepared_facet_results( $aggregate_sql, array_merge( $base_params, array( $taxonomy ) ) );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$counts = array();
		foreach ( $rows as $row ) {
			$value = trim( (string) $this->facet_row_value( $row, 'value' ) );
			$count = $this->facet_row_count( $row );
			if ( '' !== $value && $count > 0 ) {
				$counts[ $value ] = $count;
			}
		}
		return $this->format_facet_counts( $counts );
	}

	/**
	 * Aggregate the author facet, or the author-name search, through the candidates query.
	 *
	 * Counts are one per distinct work credit through item_author_relationships.
	 * Chosen bibliographic authors not among the leading twelve are appended when
	 * the reader can find a work by them, with zero when no present result names them.
	 *
	 * @param array{sql:string,where:array<int,string>,query_params:array<int,mixed>,catalogue_scope:Free_Library_Catalogue_Discovery_Scope} $query Prepared catalogue query parts.
	 * @param string                                                                                                                                  $author_search Normalized author name or alias text, or an empty string.
	 * @param mixed                                                                                                                                   $chosen_author_ids Raw bibliographic_author_ids parameter, if present.
	 * @return list<array{value:string,name:string,count:int}>|WP_Error Author facet entries or an availability error.
	 */
	private function run_author_facet( array $query, string $author_search, $chosen_author_ids ) {
		$db_manager  = Free_Library_Database::instance();
		$authors     = $db_manager->get_table_name( 'authors' );
		$author_rel  = $db_manager->get_table_name( 'item_author_relationships' );
		$aliases     = $db_manager->get_table_name( 'author_aliases' );
		$base_sql    = $query['sql'] . ' WHERE ' . implode( ' AND ', $query['where'] );
		$base_params = $query['query_params'];

		$from_position  = strpos( $base_sql, ' FROM ' );
		$where_position = strpos( $base_sql, ' WHERE ' );
		if ( false === $from_position || false === $where_position ) {
			return $this->facets_unavailable();
		}
		$candidate_sql = 'SELECT DISTINCT i.id AS item_id FROM '
			. substr( $base_sql, $from_position + 6, $where_position - ( $from_position + 6 ) )
			. ' WHERE ' . substr( $base_sql, $where_position + 7 );

		if ( '' !== $author_search ) {
			$escaped = array(
				'!' => '!!',
				'%' => '!%',
				'_' => '!_',
			);
			$like    = '%' . strtr( $author_search, $escaped ) . '%';
			$sql     = "SELECT a.id AS author_id, a.name AS author_name, COUNT(DISTINCT candidates.item_id) AS facet_count
                FROM ({$candidate_sql}) candidates
                INNER JOIN {$author_rel} iar ON iar.item_id = candidates.item_id
                INNER JOIN {$authors} a ON a.id = iar.author_id
                WHERE (a.name LIKE %s ESCAPE '!' OR EXISTS (SELECT 1 FROM {$aliases} aa WHERE aa.author_id = a.id AND aa.alias_name LIKE %s ESCAPE '!'))
                GROUP BY a.id, a.name
                ORDER BY facet_count DESC, a.name ASC, a.id ASC
                LIMIT %d";
			$rows = $this->prepared_facet_results( $sql, array_merge( $base_params, array( $like, $like, self::AUTHOR_SEARCH_LIMIT ) ) );
			if ( is_wp_error( $rows ) ) {
				return $rows;
			}
			return $this->format_author_facet_rows( $rows );
		}

		$sql  = "SELECT a.id AS author_id, a.name AS author_name, COUNT(DISTINCT candidates.item_id) AS facet_count
            FROM ({$candidate_sql}) candidates
            INNER JOIN {$author_rel} iar ON iar.item_id = candidates.item_id
            INNER JOIN {$authors} a ON a.id = iar.author_id
            GROUP BY a.id, a.name
            ORDER BY facet_count DESC, a.name ASC, a.id ASC
            LIMIT %d";
		$rows = $this->prepared_facet_results( $sql, array_merge( $base_params, array( self::AUTHOR_FACET_LIMIT ) ) );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$entries = $this->format_author_facet_rows( $rows );
		$seen    = array();
		foreach ( $entries as $entry ) {
			$seen[ (int) $entry['value'] ] = true;
		}

		$chosen_ids = $this->normalize_positive_id_list( $chosen_author_ids, 100 );
		if ( array() === $chosen_ids ) {
			return $entries;
		}
		$visibility = Free_Library_Policy_Service::authors_sql( 'a' );
		if ( null === $visibility ) {
			return $this->facets_unavailable();
		}
		$chosen_places = implode( ',', array_fill( 0, count( $chosen_ids ), '%d' ) );
		$chosen_sql    = "SELECT a.id AS author_id, a.name AS author_name, COUNT(DISTINCT candidates.item_id) AS facet_count
            FROM {$authors} a
            LEFT JOIN {$author_rel} iar ON iar.author_id = a.id
            LEFT JOIN ({$candidate_sql}) candidates ON candidates.item_id = iar.item_id
            WHERE a.id IN ({$chosen_places}) AND (candidates.item_id IS NOT NULL OR ({$visibility['sql']}))
            GROUP BY a.id, a.name
            ORDER BY facet_count DESC, a.name ASC, a.id ASC";
		$chosen_rows   = $this->prepared_facet_results( $chosen_sql, array_merge( $base_params, $chosen_ids, $visibility['query_params'] ) );
		if ( is_wp_error( $chosen_rows ) ) {
			return $chosen_rows;
		}
		foreach ( $this->format_author_facet_rows( $chosen_rows ) as $entry ) {
			$author_id = (int) $entry['value'];
			if ( ! isset( $seen[ $author_id ] ) ) {
				$entries[]          = $entry;
				$seen[ $author_id ] = true;
			}
		}
		return $entries;
	}

	/**
	 * Format author aggregate rows as value/name/count entries.
	 *
	 * @param list<object|array<string,mixed>> $rows Raw grouped author rows.
	 * @return list<array{value:string,name:string,count:int}> Formatted author entries.
	 */
	private function format_author_facet_rows( array $rows ) {
		$result = array();
		foreach ( $rows as $row ) {
			$author_id = (int) $this->facet_row_value( $row, 'author_id' );
			$count     = (int) $this->facet_row_value( $row, 'facet_count' );
			if ( $author_id < 1 || $count < 0 ) {
				continue;
			}
			$result[] = array(
				'value' => (string) $author_id,
				'name'  => (string) $this->facet_row_value( $row, 'author_name' ),
				'count' => $count,
			);
		}
		return $result;
	}

	/**
	 * Execute a prepared grouped-facet query and report database failures.
	 *
	 * @param string           $sql SQL assembled from fixed fragments and placeholders.
	 * @param array<int,mixed> $params Values for the SQL placeholders.
	 * @return list<object>|WP_Error Raw aggregate rows or a facet-availability error.
	 */
	private function prepared_facet_results( $sql, array $params ) {
		global $wpdb;
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table names and SQL fragments are fixed; all request values are in the prepared argument list.
		$prepared = empty( $params ) ? $sql : $wpdb->prepare( $sql, $params );
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The SQL was assembled from fixed table and aggregate fragments and prepared immediately above.
		$rows = $wpdb->get_results( $prepared );
		if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
			return $this->facets_unavailable();
		}
		return $rows;
	}

	/**
	 * Read one value from a raw grouped-query row, using an empty string when the field is absent.
	 *
	 * @param object|array<array-key,mixed> $row Raw database result row.
	 * @param string                        $key Field name to read.
	 * @return mixed Row value or the missing-field fallback.
	 */
	private function facet_row_value( $row, $key ) {
		return is_array( $row ) ? ( $row[ $key ] ?? '' ) : ( $row->{$key} ?? '' );
	}

	/**
	 * Read and cast the grouped facet count from a raw query row.
	 *
	 * @param object|array<array-key,mixed> $row Raw database result row.
	 * @return int Count cast from the row value or its empty-string fallback.
	 */
	private function facet_row_count( $row ) {
		return (int) $this->facet_row_value( $row, 'facet_count' );
	}

	/**
	 * Format positive facet counts as sequential value/count entries sorted by value.
	 *
	 * @param array<array-key,int> $counts Count map keyed by facet value.
	 * @return list<array{value:string,count:int}> Positive counts in lexical value order.
	 */
	private function format_facet_counts( array $counts ) {
		$result = array();
		foreach ( $counts as $value => $count ) {
			if ( $count > 0 ) {
				$result[] = array(
					'value' => (string) $value,
					'count' => (int) $count,
				);
			}
		}
		usort(
			$result,
			static function ( $left, $right ) {
				return strcmp( $left['value'], $right['value'] );
			}
		);
		return $result;
	}

	/**
	 * Create the standard facet-unavailable error.
	 *
	 * @return WP_Error Facet availability error.
	 */
	private function facets_unavailable() {
		return new WP_Error(
			'facets_unavailable',
			__( 'Catalogue facets are temporarily unavailable.', 'free-library' ),
			array( 'status' => 503 )
		);
	}

	/**
	 * Admit a bounded list only when every member is a unique native positive integer.
	 *
	 * A non-array input, invalid or duplicate member, or count above the limit produces an empty list.
	 *
	 * @param mixed $values Candidate IDs.
	 * @param int   $limit Maximum number of IDs admitted.
	 * @return list<positive-int> Unique positive integer IDs in input order, or an empty list.
	 */
	private function normalize_positive_id_list( $values, $limit ) {
		if ( ! is_array( $values ) ) {
			return array();
		}

		$normalized = array();
		foreach ( $values as $value ) {
			if ( ! is_int( $value ) || $value < 1 ) {
				return array();
			}
			if ( in_array( $value, $normalized, true ) ) {
				return array();
			}
			$normalized[] = $value;
			if ( count( $normalized ) > $limit ) {
				return array();
			}
		}
		return $normalized;
	}

	/**
	 * Read the items a share link was found to open, in the order asked for, as
	 * the catalogue list would, each with the link's own file and cover addresses.
	 *
	 * The caller has decided that the link opens every one of them.
	 *
	 * @param list<int> $ids                Items the link opens.
	 * @param string    $share_token        The link's token.
	 * @param string    $requested_language Presentation selector passed to localization.
	 * @return list<array<string,mixed>>|WP_Error
	 */
	public function get_shared_items( array $ids, string $share_token, string $requested_language = '' ) {
		global $wpdb;
		if ( ! $ids ) {
			return array();
		}
		$items_table = Free_Library_Database::instance()->get_table_name( 'items' );
		$rows        = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE status = 'publish' AND id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')',
				array_merge( array( $items_table ), $ids )
			)
		);
		if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
			return $this->catalogue_unavailable();
		}
		$by_id = array();
		foreach ( $rows as $row ) {
			$by_id[ (int) $row->id ] = $row;
		}
		$items = array();
		foreach ( $ids as $id ) {
			if ( isset( $by_id[ $id ] ) ) {
				$items[] = $by_id[ $id ];
			}
		}
		return $items ? $this->enrich_items( $items, array_map( static fn( object $item ): int => (int) $item->id, $items ), $share_token, $requested_language, array(), false, null, false ) : array();
	}

	/**
	 * Read one item after the existing item, metadata, and content checks.
	 *
	 * @param mixed $id Raw item selector passed to WordPress's integer placeholder.
	 * @param mixed $share_token Request-local bearer admitted by the existing policy checks.
	 * @param mixed $requested_language Presentation selector passed to localization.
	 * @return array<string,mixed>|WP_Error Item projection or a validation, authorization, or availability error.
	 */
	public function get_item( $id, $share_token = '', $requested_language = '' ) {
		$item = $this->read_item_projection( $id, $share_token, $requested_language, true );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		$budget_error = $this->item_response_budget_error( $item );
		if ( null !== $budget_error ) {
			return $budget_error;
		}
		return $item;
	}

	/**
	 * Read all root fields while explicitly omitting the child hierarchy.
	 *
	 * @param mixed $id Raw item selector passed to WordPress's integer placeholder.
	 * @param mixed $share_token Request-local bearer admitted by the existing policy checks.
	 * @param mixed $requested_language Presentation selector passed to localization.
	 * @return array<string,mixed>|WP_Error Root projection or the existing read/budget error.
	 */
	public function get_item_root( $id, $share_token = '', $requested_language = '' ) {
		$item = $this->read_item_projection( $id, $share_token, $requested_language, false );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		$item         = $this->omit_item_hierarchy( $item );
		$budget_error = $this->item_response_budget_error( $item );
		if ( null !== $budget_error ) {
			return $budget_error;
		}
		return $item;
	}

	/**
	 * Mark an explicitly hierarchy-free projection without masking root fields.
	 *
	 * @param array<string,mixed> $item Existing root projection.
	 * @return array<string,mixed> Root fields with an explicit omission marker.
	 */
	private function omit_item_hierarchy( array $item ): array {
		unset( $item['structure'], $item['auxiliary'] );
		$item['hierarchy_included'] = false;
		return $item;
	}

	/**
	 * Read one bounded current-state page of authorized direct-child metadata.
	 *
	 * @param mixed $id Canonical positive parent identity.
	 * @param mixed $cursor Opaque continuation, or an empty string.
	 * @param mixed $per_page Requested admitted entries, from one to 100.
	 * @param mixed $share_token Request-local bearer for current policy.
	 * @param mixed $requested_language Exact requested presentation language.
	 * @return array{schema:string,parent_id:int,items:list<array<string,mixed>>,next_cursor:?string}|WP_Error Outline page or finite refusal.
	 */
	public function get_item_outline( $id, $cursor = '', $per_page = 25, $share_token = '', $requested_language = '' ) {
		$parent_id = $this->canonical_hierarchy_id( $id );
		$page_size = $this->canonical_hierarchy_id( $per_page );
		if ( null === $parent_id || null === $page_size || $page_size > 100 || ! is_string( $cursor ) || strlen( $cursor ) > 1024
			|| ! is_string( $share_token ) || strlen( $share_token ) > 4096 || ! is_string( $requested_language ) || strlen( $requested_language ) > 64 ) {
			return Free_Library_Item_Outline_Cursor::invalid_request();
		}
		$context  = array(
			'parent_id'    => $parent_id,
			'principal_id' => (int) get_current_user_id(),
			'share_token'  => $share_token,
			'language'     => $requested_language,
		);
		$codec    = new Free_Library_Item_Outline_Cursor();
		$position = '' === $cursor ? null : $codec->decode( $cursor, $context );
		if ( is_wp_error( $position ) ) {
			return $position;
		}
		$parent = $this->admitted_root_item( $parent_id, $share_token );
		if ( is_wp_error( $parent ) ) {
			return $parent;
		}
		if ( $parent_id !== $this->canonical_hierarchy_id( $parent->id ?? null ) ) {
			return $this->catalogue_unavailable();
		}
		global $wpdb;
		$database    = Free_Library_Database::instance();
		$items_table = $database->get_table_name( 'items' );
		try {
			if ( null === $position ) {
				// Read the bounded current child census anew for every request.
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE parent_id = %d AND status = 'publish' ORDER BY menu_order ASC, id ASC LIMIT %d", $items_table, $parent_id, 101 ), ARRAY_A );
			} else {
				// Recheck current rows beyond this position; the cursor never caches a grant.
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE parent_id = %d AND status = 'publish' AND (menu_order > %d OR (menu_order = %d AND id > %d)) ORDER BY menu_order ASC, id ASC LIMIT %d", $items_table, $parent_id, $position['menu_order'], $position['menu_order'], $position['id'], 101 ), ARRAY_A );
			}
		} catch ( Throwable $error ) {
			return $this->catalogue_unavailable();
		}

		if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) || ! array_is_list( $rows ) || count( $rows ) > 101 ) {
			return $this->catalogue_unavailable();
		}
		$previous = $position;
		$seen     = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				return $this->catalogue_unavailable();
			}
			$child_id    = $this->canonical_hierarchy_id( $row['id'] ?? null );
			$child_order = $this->outline_menu_order( $row['menu_order'] ?? null );
			if ( null === $child_id || null === $child_order || $parent_id !== $this->canonical_hierarchy_id( $row['parent_id'] ?? null ) || $child_id === $parent_id || isset( $seen[ $child_id ] )
				|| ( null !== $previous && ( $child_order < $previous['menu_order'] || ( $child_order === $previous['menu_order'] && $child_id <= $previous['id'] ) ) ) ) {
				return $this->catalogue_unavailable();
			}
			$seen[ $child_id ] = true;
			$previous          = array(
				'menu_order' => $child_order,
				'id'         => $child_id,
			);
		}
		$candidates = array_slice( $rows, 0, 100 );
		$types      = $this->outline_types( array_map( 'intval', wp_list_pluck( $candidates, 'id' ) ) );
		if ( is_wp_error( $types ) ) {
			return $types;
		}
		$content   = empty( $candidates ) ? array( 'allowed' => false ) : Free_Library_Policy_Service::decide_item_content_read( $parent, $share_token );
		$items     = array();
		$languages = array();
		$used      = 0;
		$last      = $position;
		foreach ( $candidates as $row ) {
			++$used;
			$child_id = (int) $row['id'];
			$last     = array(
				'menu_order' => (int) $row['menu_order'],
				'id'         => $child_id,
			);
			$metadata = Free_Library_Policy_Service::decide_item_metadata_view( (object) $row, $share_token );
			if ( 'legacy_item_metadata_unavailable' === ( $metadata['reason']['code'] ?? '' ) ) {
				return $this->catalogue_unavailable();
			}
			if ( empty( $metadata['allowed'] ) ) {
				continue;
			}
			$type      = $types[ $child_id ] ?? array();
			$archetype = $type['logical_archetype'] ?? 'singular';
			$kind      = 'unit' === $archetype || Free_Library_Type_Registry::is_container( $archetype ) ? 'structure' : 'auxiliary';
			if ( 'auxiliary' === $kind && empty( $content['allowed'] ) ) {
				continue;
			}
			if ( ! is_string( $row['title'] ?? null ) || ! is_string( $row['slug'] ?? null ) ) {
				return $this->catalogue_unavailable();
			}
			$languages[ $child_id ] = free_library_normalize_language_code( $row['language_code'] ?? null, 'und' );

			$items[] = array(
				'id'                 => $child_id,
				'title'              => $row['title'],
				'slug'               => $row['slug'],
				'type_name'          => $type['name'] ?? '',
				'type_slug'          => $type['slug'] ?? '',
				'kind'               => $kind,
				'hierarchy_included' => false,
			);
			if ( count( $items ) === $page_size ) {
				break;
			}
		}
		if ( ! empty( $items ) ) {
			$batch = $this->prepare_localization_batch( wp_list_pluck( $items, 'id' ), $requested_language );
			if ( is_wp_error( $batch ) ) {
				return $batch;
			}
			foreach ( $items as &$item ) {
				$decorated = $this->apply_localization_batch( array_merge( $item, array( 'language_code' => $languages[ $item['id'] ] ) ), $batch );
				if ( is_wp_error( $decorated ) ) {
					return $decorated;
				}
				if ( ( $decorated['id'] ?? null ) !== $item['id'] || ( $decorated['slug'] ?? null ) !== $item['slug'] ) {
					return $this->catalogue_unavailable();
				}
				if ( ! is_string( $decorated['title'] ?? null ) ) {
					return $this->catalogue_unavailable();
				}
				$item['title'] = wp_strip_all_tags( html_entity_decode( stripslashes( $decorated['title'] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
			}
			unset( $item );
		}
		$next_cursor = null;
		if ( $used < count( $rows ) && null !== $last ) {
			$next_cursor = $codec->encode( $last['menu_order'], $last['id'], $context );
			if ( is_wp_error( $next_cursor ) ) {
				return $next_cursor;
			}
		}
		$data         = array(
			'schema'      => 'free-library.item-outline.v1',
			'parent_id'   => $parent_id,
			'items'       => $items,
			'next_cursor' => $next_cursor,
		);
		$budget_error = $this->item_response_budget_error( $data );
		if ( null !== $budget_error ) {
			return $budget_error;
		}
		return $data;
	}

	/**
	 * Admit the signed int32 native ordering cell without coercion.
	 *
	 * @param mixed $value Raw native menu order.
	 * @return int|null Canonical int32 order or null.
	 */
	private function outline_menu_order( $value ): ?int {
		if ( ! is_int( $value ) && ( ! is_string( $value ) || ! preg_match( '/^(?:0|-?[1-9][0-9]*)$/D', $value ) ) ) {
			return null;
		}
		$order = filter_var( $value, FILTER_VALIDATE_INT );
		return false === $order || $order < -2147483648 || $order > 2147483647 ? null : $order;
	}

	/**
	 * Read one deterministic type mapping for the finite raw candidate set.
	 *
	 * @param array<int> $ids At most 100 admitted native candidate identities.
	 * @return array<int,array<string,mixed>>|WP_Error Type map or unavailable.
	 */
	private function outline_types( array $ids ) {
		if ( empty( $ids ) ) {
			return array();
		}
		global $wpdb;
		$database = Free_Library_Database::instance();
		try {
			// Fresh type membership determines structural versus auxiliary disclosure.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT r.item_id, t.term_id, t.name, t.slug, t.logical_archetype FROM %i t JOIN %i r ON t.term_id = r.term_id WHERE r.item_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ") AND t.taxonomy = 'type' ORDER BY t.term_id ASC",
					array_merge( array( $database->get_table_name( 'terms' ), $database->get_table_name( 'term_relationships' ) ), $ids )
				),
				ARRAY_A
			);
		} catch ( Throwable $error ) {
			return $this->catalogue_unavailable();
		}

		if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
			return $this->catalogue_unavailable();
		}
		$types = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || null === $this->canonical_hierarchy_id( $row['term_id'] ?? null ) || ! in_array( $this->canonical_hierarchy_id( $row['item_id'] ?? null ), $ids, true )
				|| ! is_string( $row['name'] ?? null ) || ! is_string( $row['slug'] ?? null ) || ! array_key_exists( 'logical_archetype', $row )
				|| ( null !== $row['logical_archetype'] && ! is_string( $row['logical_archetype'] ) ) ) {
				return $this->catalogue_unavailable();
			}
			$types[ (int) $row['item_id'] ] = $row;
		}
		return $types;
	}

	/**
	 * Read root media context after the existing item, metadata, and content checks.
	 *
	 * @param mixed $id Raw item selector passed to WordPress's integer placeholder.
	 * @param mixed $share_token Request-local bearer admitted by the existing policy checks.
	 * @param mixed $requested_language Presentation selector passed to localization.
	 * @return array<string,mixed>|WP_Error Root media fields or the original read error.
	 */
	public function get_item_media_context( $id, $share_token = '', $requested_language = '' ) {
		$item = $this->read_item_projection( $id, $share_token, $requested_language, false );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		$item         = $this->project_media_context( $item );
		$budget_error = $this->item_response_budget_error( $item );
		if ( null !== $budget_error ) {
			return $budget_error;
		}
		return $item;
	}

	/**
	 * Whether a refusal must look like a missing item: to a stranger for
	 * externally marked items, always to an account that is limited, because
	 * an address is made of the title, and to everybody for what somebody else
	 * keeps private.
	 *
	 * @param object $item Canonical root row, before any response enrichment.
	 * @return bool Whether a denial must use the missing-item response.
	 */
	private function refusal_requires_concealment( $item ): bool {
		if ( Free_Library_Account_Reach::is_limited() || Free_Library_Own_Works::is_anothers( $item ) ) {
			return true;
		}
		$projection = Free_Library_LMS_Projection_Classifier::classify( $item );
		return in_array( $projection['kind'], array( 'owned', 'ambiguous' ), true ) && (int) get_current_user_id() < 1;
	}

	/**
	 * Build the existing public projection with optional child hierarchy reads.
	 *
	 * @param mixed $id Raw item selector passed to WordPress's integer placeholder.
	 * @param mixed $share_token Request-local bearer admitted by the existing policy checks.
	 * @param mixed $requested_language Presentation selector passed to localization.
	 * @param bool  $include_hierarchy Whether to read and enrich child hierarchy rows.
	 * @return array<string,mixed>|WP_Error Item projection or the original read error.
	 */
	private function read_item_projection( $id, $share_token, $requested_language, bool $include_hierarchy ) {
		$item = $this->admitted_root_item( $id, $share_token );
		if ( is_wp_error( $item ) ) {
			return $item;
		}

		$enriched = $this->enrich_items( array( $item ), array( $item->id ), $share_token, $requested_language, array(), true, null, $include_hierarchy );
		if ( is_wp_error( $enriched ) ) {
			return $enriched;
		}
		if ( isset( $enriched[0] ) ) {
			$visible_collections = $this->get_visible_collections_for_item( $item, $share_token );
			if ( is_wp_error( $visible_collections ) ) {
				return $visible_collections;
			}
			$enriched[0]['visible_collections'] = $visible_collections;
		}
		return $enriched[0];
	}

	/**
	 * Admit one current root through the existing status and metadata boundary.
	 *
	 * @param mixed $id Raw item selector passed to WordPress's integer placeholder.
	 * @param mixed $share_token Request-local bearer admitted by current policy.
	 * @return object|WP_Error Admitted canonical row or the existing root refusal.
	 */
	private function admitted_root_item( $id, $share_token ) {
		global $wpdb;
		$db_manager  = Free_Library_Database::instance();
		$items_table = $db_manager->get_table_name( 'items' );

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier is fixed by Free_Library_Database; item ID remains a prepared value.
		$item = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$items_table} WHERE id = %d", $id ) );

		if ( ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'db_error', __( 'The item could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
		}

		if ( empty( $item ) ) {
			return new WP_Error( 'rest_item_not_found', __( 'Invalid item ID.', 'free-library' ), array( 'status' => 404 ) );
		}

		if ( 'publish' !== $item->status && ! free_library_is_editor_or_admin() ) {
			$principal_id = (int) get_current_user_id();
			if ( $principal_id < 1 || $principal_id !== (int) $item->author_id ) {
				if ( $this->refusal_requires_concealment( $item ) ) {
					return new WP_Error( 'rest_item_not_found', __( 'Invalid item ID.', 'free-library' ), array( 'status' => 404 ) );
				}
				return new WP_Error( 'rest_forbidden', __( 'You do not have permission to view this item.', 'free-library' ), array( 'status' => 403 ) );
			}
		}

		$metadata_view_decision = Free_Library_Policy_Service::decide_item_metadata_view( $item, $share_token );
		if ( 'legacy_item_metadata_unavailable' === ( $metadata_view_decision['reason']['code'] ?? '' ) ) {
			if ( $this->refusal_requires_concealment( $item ) ) {
				return new WP_Error( 'rest_item_not_found', __( 'Invalid item ID.', 'free-library' ), array( 'status' => 404 ) );
			}
			return $this->catalogue_unavailable();
		}

		if ( ! $metadata_view_decision['allowed'] ) {
			if ( $this->refusal_requires_concealment( $item ) ) {
				return new WP_Error( 'rest_item_not_found', __( 'Invalid item ID.', 'free-library' ), array( 'status' => 404 ) );
			}
			return new WP_Error( 'rest_forbidden', __( 'You do not have permission to view this item.', 'free-library' ), array( 'status' => 403 ) );
		}

		return $item;
	}

	/**
	 * Project directly joined collections that pass the existing metadata policy.
	 *
	 * @param object $item Opaque item row that has already passed the caller's item-read checks.
	 * @param mixed  $share_token Raw request bearer used by the existing collection checks.
	 * @return list<array{id:int,title:string,slug:string,visibility:string,requires_share_token:bool}>|WP_Error Visible collection projections or a database/policy-query error.
	 */
	private function get_visible_collections_for_item( $item, $share_token = '' ) {
		global $wpdb;
		$db_manager          = Free_Library_Database::instance();
		$collections_table   = $db_manager->get_table_name( 'collections' );
		$relationships_table = $db_manager->get_table_name( 'collection_relationships' );

		$collections = $wpdb->get_results(
			$wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table identifiers are fixed by Free_Library_Database and the item ID is prepared.
				"SELECT DISTINCT c.id, c.title, c.slug, c.visibility, c.author_id, c.sharing_token, c.bp_group_id FROM {$collections_table} c JOIN {$relationships_table} r ON r.collection_id = c.id WHERE r.item_id = %d ORDER BY c.title ASC, c.id ASC",
				(int) $item->id
			)
		);
		if ( ! empty( $wpdb->last_error ) ) {
			return new WP_Error(
				'db_error',
				__( 'The item collections could not be loaded.', 'free-library' ),
				array( 'status' => 500 )
			);
		}

		$principal_id    = (int) get_current_user_id();
		$policy_context  = array(
			'principal_id'            => $principal_id,
			'skip_direct_grant_query' => $principal_id < 1,
		);
		$presented_token = ( is_string( $share_token ) || is_numeric( $share_token ) )
			? (string) $share_token
			: '';
		$visible         = array();

		foreach ( (array) $collections as $collection_row ) {
			$collection        = (object) $collection_row;
			$metadata_decision = Free_Library_Policy_Service::decide_collection_metadata_view(
				$collection,
				'',
				$policy_context
			);
			if ( 'collection_metadata_query_failed' === ( $metadata_decision['reason']['code'] ?? '' ) ) {
				return new WP_Error(
					'db_error',
					__( 'The item collections could not be loaded.', 'free-library' ),
					array( 'status' => 500 )
				);
			}

			$requires_share_token = false;
			if ( empty( $metadata_decision['allowed'] ) ) {
				$stored_token      = $collection->sharing_token ?? '';
				$exact_token_match = '' !== $presented_token
					&& ( is_string( $stored_token ) || is_numeric( $stored_token ) )
					&& '' !== (string) $stored_token
					&& hash_equals( (string) $stored_token, $presented_token );
				if ( ! $exact_token_match ) {
					continue;
				}

				$token_decision = Free_Library_Policy_Service::decide_collection_metadata_view(
					$collection,
					$presented_token,
					$policy_context
				);
				if ( 'collection_metadata_query_failed' === ( $token_decision['reason']['code'] ?? '' ) ) {
					return new WP_Error(
						'db_error',
						__( 'The item collections could not be loaded.', 'free-library' ),
						array( 'status' => 500 )
					);
				}
				if ( empty( $token_decision['allowed'] ) ) {
					continue;
				}
				$requires_share_token = true;
			}

			$visible[] = array(
				'id'                   => (int) ( $collection->id ?? 0 ),
				'title'                => stripslashes( (string) ( $collection->title ?? '' ) ),
				'slug'                 => (string) ( $collection->slug ?? '' ),
				'visibility'           => (string) ( $collection->visibility ?? '' ),
				'requires_share_token' => $requires_share_token,
			);
		}

		return $visible;
	}

	/**
	 * Keep batch-list related rows to catalogue metadata before nesting them.
	 *
	 * This path does not run the detail reader's per-child content projection,
	 * so it must not copy source, delivery, storage, credential, or internal
	 * item columns into an auxiliary DTO.
	 *
	 * @param array<string,mixed> $child Raw item row admitted by metadata.view.
	 * @return array<string,mixed>
	 */
	private function project_batch_related_material_metadata( array $child ) {
		$metadata_fields = array(
			'id',
			'parent_id',
			'title',
			'slug',
			'description',
			'status',
			'visibility',
			'access_level',
			'language_code',
			'item_author',
			'date_display',
			'date_start',
			'date_end',
			'date_created',
			'date_modified',
			'publisher',
			'container_title',
			'identifier_1',
			'identifier_2',
			'part_detail_1',
			'part_detail_2',
			'extent',
			'tags',
			'is_recommendation',
			'is_unlisted',
		);

		$metadata                  = array_intersect_key( $child, array_fill_keys( $metadata_fields, true ) );
		$metadata['language_code'] = free_library_normalize_language_code( $child['language_code'] ?? null, 'und' );

		return $metadata;
	}

	/**
	 * Attach required related data and build item projections, failing the batch when required reads fail.
	 *
	 * @param list<object>           $items Opaque item rows returned by the canonical catalogue query.
	 * @param array<array-key,mixed> $item_ids Item selectors cast to integers for related queries.
	 * @param mixed                  $share_token Request-local bearer used by the existing policy checks.
	 * @param mixed                  $requested_language Requested presentation language.
	 * @param array<array-key,mixed> $item_share_tokens Per-item request bearers keyed by item identity.
	 * @param bool                   $include_detail Whether the caller requested one item's recursive detail projection.
	 * @param bool|null              $variant_enabled Observed catalogue variant state, or null for a fresh observation.
	 * @param bool                   $include_hierarchy Whether to read and enrich child hierarchy rows.
	 * @return list<array<string,mixed>>|WP_Error Enriched item projections or an availability/projection error.
	 */
	private function enrich_items( $items, $item_ids, $share_token = '', $requested_language = '', $item_share_tokens = array(), bool $include_detail = false, ?bool $variant_enabled = null, bool $include_hierarchy = true ) {
		global $wpdb;
		$db_manager            = Free_Library_Database::instance();
		$terms_table           = $db_manager->get_table_name( 'terms' );
		$rel_table             = $db_manager->get_table_name( 'term_relationships' );
		$items_table           = $db_manager->get_table_name( 'items' );
		$item_author_rel_table = $db_manager->get_table_name( 'item_author_relationships' );
		$authors_table         = $db_manager->get_table_name( 'authors' );
		$versions_table        = $db_manager->get_table_name( 'item_versions' );

		// Fetch parent titles and slugs.
		$parent_ids = array();
		foreach ( $items as $item ) {
			if ( ! empty( $item->parent_id ) ) {
				$parent_ids[] = (int) $item->parent_id;
			}
		}
		$parent_ids    = array_unique( $parent_ids );
		$parents_by_id = array();
		if ( ! empty( $parent_ids ) ) {
			$parents_raw = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE id IN (' . implode( ',', array_fill( 0, count( $parent_ids ), '%d' ) ) . ')',
					array_merge( array( $items_table ), array_map( 'intval', $parent_ids ) )
				),
				ARRAY_A
			);
			if ( ! is_array( $parents_raw ) || ! empty( $wpdb->last_error ) ) {
				return $this->catalogue_unavailable();
			}
			foreach ( $parents_raw as $p ) {
				if ( 'publish' !== (string) $p['status'] ) {
					continue;
				}
				$parent_metadata_view = Free_Library_Policy_Service::decide_item_metadata_view( (object) $p, $share_token );
				if ( 'legacy_item_metadata_unavailable' === ( $parent_metadata_view['reason']['code'] ?? '' ) ) {
					return $this->catalogue_unavailable();
				}
				if ( empty( $parent_metadata_view['allowed'] ) ) {
					continue;
				}
				$parents_by_id[ (int) $p['id'] ] = array(
					'id'    => (int) $p['id'],
					'title' => stripslashes( $p['title'] ),
					'slug'  => $p['slug'],
				);
			}
		}

		// 1. Terms
		$all_terms = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT r.item_id, t.name, t.slug, t.taxonomy, t.media_type, t.allowed_formats, t.logical_archetype, t.type_config, t.show_in_catalogue, t.is_subsidiary FROM %i t JOIN %i r ON t.term_id = r.term_id WHERE r.item_id IN (' . implode( ',', array_fill( 0, count( $item_ids ), '%d' ) ) . ')',
				array_merge( array( $terms_table, $rel_table ), array_map( 'intval', $item_ids ) )
			),
			ARRAY_A
		);
		if ( ! is_array( $all_terms ) || ! empty( $wpdb->last_error ) ) {
			return $this->catalogue_unavailable();
		}
		$terms_by_item = array();
		foreach ( $all_terms as $term ) {
			$terms_by_item[ $term['item_id'] ][] = $term;
		}

		// 2. Versions (Unified Table)
		$has_readiness = free_library_schema_column_exists( $versions_table, 'readiness_status' );
		if ( ! empty( $wpdb->last_error ) ) {
			return $this->catalogue_unavailable();
		}
		$readiness_sql = $has_readiness ? " AND readiness_status = 'ready'" : '';
		$all_versions  = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE item_id IN (' . implode( ',', array_fill( 0, count( $item_ids ), '%d' ) ) . "){$readiness_sql} AND source_value IS NOT NULL AND LOWER(TRIM(source_value)) NOT IN ('','0','null','undefined') ORDER BY is_primary DESC, id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier and item IDs are bound; readiness is one of two fixed predicate fragments.
				array_merge( array( $versions_table ), array_map( 'intval', $item_ids ) )
			),
			ARRAY_A
		);
		if ( ! is_array( $all_versions ) || ! empty( $wpdb->last_error ) ) {
			return $this->catalogue_unavailable();
		}
		// What each file was made of, asked once for the whole page. A list does
		// without it when that cannot be read; the read of one item does not.
		$editions = $this->with_editions( $all_versions, 'for_readers' );
		if ( null === $editions && $include_detail ) {
			return $this->catalogue_unavailable();
		}
		if ( null === $editions ) {
			$wpdb->last_error = '';
		}
		$all_versions     = $editions ?? $all_versions;
		$versions_by_item = array();
		foreach ( $all_versions as $version ) {
			$versions_by_item[ $version['item_id'] ][] = $version;
		}

		// 4. Authors
		$author_order_sql = free_library_schema_column_exists( $item_author_rel_table, 'sort_order' )
			? ' ORDER BY r.item_id ASC, r.sort_order ASC, r.id ASC'
			: ' ORDER BY r.item_id ASC, r.id ASC';
		if ( ! empty( $wpdb->last_error ) ) {
			return $this->catalogue_unavailable();
		}
		$all_author_rels = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT r.item_id, r.author_role, r.display_name, a.* FROM %i r JOIN %i a ON r.author_id = a.id WHERE r.item_id IN (' . implode( ',', array_fill( 0, count( $item_ids ), '%d' ) ) . "){$author_order_sql}", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Both table identifiers and item IDs are bound; the ORDER BY is one of two fixed fragments.
				array_merge( array( $item_author_rel_table, $authors_table ), array_map( 'intval', $item_ids ) )
			)
		);
		if ( ! is_array( $all_author_rels ) || ! empty( $wpdb->last_error ) ) {
			return $this->catalogue_unavailable();
		}
		$authors_by_item = array();
		foreach ( $all_author_rels as $rel ) {
			$authors_by_item[ $rel->item_id ][] = $rel;
		}

		// 5. Related Materials & References
		// Detail calls traverse the hierarchy; lists retain one metadata level at every result count.

		$related_materials_by_parent = array();
		$references_by_item          = $this->get_batch_references( $item_ids, $share_token );
		if ( is_wp_error( $references_by_item ) ) {
			return $references_by_item;
		}

		if ( $include_hierarchy && $include_detail ) {
			$related_materials = $this->get_related_materials_recursive( $items[0]->id, 0, $share_token, $requested_language );
			if ( is_wp_error( $related_materials ) ) {
				return $related_materials;
			}
			$related_materials_by_parent[ $items[0]->id ] = $related_materials;
		} elseif ( $include_hierarchy ) {
			// For batch lists, fetch direct children.
			$children_raw = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE parent_id IN (' . implode( ',', array_fill( 0, count( $item_ids ), '%d' ) ) . ") AND status = 'publish' ORDER BY menu_order ASC, id ASC LIMIT %d",
					array_merge( array( $items_table ), array_map( 'intval', $item_ids ), array( self::MAX_HIERARCHY_ROWS + 1 ) )
				),
				ARRAY_A
			);
			if ( ! is_array( $children_raw ) || ! empty( $wpdb->last_error ) ) {
				return $this->catalogue_unavailable();
			}
			$traversal   = array(
				'remaining' => self::MAX_HIERARCHY_ROWS,
				'seen'      => array(),
			);
			$visit_error = $this->consume_hierarchy_rows( $children_raw, $traversal, array_values( array_map( 'intval', $item_ids ) ) );
			if ( null !== $visit_error ) {
				return $visit_error;
			}
			$admitted_children = array();
			foreach ( $children_raw as $child ) {
				$metadata_view = Free_Library_Policy_Service::decide_item_metadata_view( (object) $child, $share_token );
				if ( 'legacy_item_metadata_unavailable' === ( $metadata_view['reason']['code'] ?? '' ) ) {
					return $this->catalogue_unavailable();
				}
				if ( ! empty( $metadata_view['allowed'] ) ) {
					$admitted_children[] = $child;
				}
			}
			$children_raw = $admitted_children;

			// Prefetch types for children.
			$child_ids   = wp_list_pluck( $children_raw, 'id' );
			$child_types = array();
			if ( ! empty( $child_ids ) ) {
				$results = $wpdb->get_results(
					$wpdb->prepare(
						'SELECT r.item_id, t.term_id, t.slug, t.name, t.logical_archetype, t.type_config FROM %i t JOIN %i r ON t.term_id = r.term_id WHERE r.item_id IN (' . implode( ',', array_fill( 0, count( $child_ids ), '%d' ) ) . ") AND t.taxonomy = 'type'",
						array_merge( array( $terms_table, $rel_table ), array_map( 'intval', $child_ids ) )
					)
				);
				if ( ! is_array( $results ) || ! empty( $wpdb->last_error ) ) {
					return $this->catalogue_unavailable();
				}
				foreach ( $results as $row ) {
					$child_types[ $row->item_id ] = $row;
				}
			}

			foreach ( $children_raw as $child ) {
				// Filter out periodical issues for list view consistency with legacy.
				$is_issue = isset( $child_types[ $child['id'] ] ) && 'periodical-issue' === $child_types[ $child['id'] ]->slug;
				if ( ! $is_issue ) {
					$child_obj = (object) $this->project_batch_related_material_metadata( $child );
					// Mock recursive structure for flat list.
					$child_obj->structure                                 = array();
					$child_obj->resources                                 = array();
					$related_materials_by_parent[ $child['parent_id'] ][] = $child_obj;
				}
			}
		}

		$localization_batch = $this->prepare_localization_batch( $item_ids, $requested_language, $variant_enabled );
		if ( is_wp_error( $localization_batch ) ) {
			return $localization_batch;
		}
		$kept = Free_Library_Own_Works::kept( $items, (int) get_current_user_id() );
		if ( null === $kept ) {
			return $this->catalogue_unavailable();
		}
		$results = array();
		// Share the first label lookup only within this projection batch.
		$language_labels = null;
		foreach ( $items as $item ) {
			$item_share_token = $item_share_tokens[ (int) $item->id ] ?? $share_token;
			$item_terms       = $terms_by_item[ $item->id ] ?? array();
			// Catalogue visibility and binary/media access are distinct. In
			// particular, an LMS enrollment-only course may remain discoverable
			// without exposing a YouTube ID or protected file source.
			$content_read       = Free_Library_Policy_Service::decide_item_content_read( $item, $item_share_token );
			$can_access_content = ! empty( $content_read['allowed'] );
			$raw_item_versions  = $versions_by_item[ $item->id ] ?? array();
			$content_summary    = $this->build_content_summary( $this->canonical_projection_versions( $raw_item_versions ) );
			$item_versions      = $can_access_content
				? $raw_item_versions
				: array();
			$item_authors       = $authors_by_item[ $item->id ] ?? array();
			$item_related       = $related_materials_by_parent[ $item->id ] ?? array();
			$item_references    = $references_by_item[ $item->id ] ?? array();
			$item_parent        = isset( $parents_by_id[ (int) $item->parent_id ] ) ? $parents_by_id[ (int) $item->parent_id ] : null;

			$item_data = $this->format_item_response( $item, $item_terms, $item_versions, $item_authors, $item_related, $item_references, $item_parent, $item_share_token, $requested_language, $content_summary, $language_labels, $localization_batch, $include_detail, $raw_item_versions );
			if ( is_wp_error( $item_data ) ) {
				return $item_data;
			}
			$item_data['capabilities']['read_content'] = $can_access_content && ! empty( $item_data['capabilities']['read_content'] );
			$projection                                = Free_Library_LMS_Projection_Classifier::classify( $item );
			if ( ! $can_access_content && in_array( $projection['kind'], array( 'owned', 'ambiguous' ), true ) ) {
				$item_data = $this->redact_lms_unavailable_delivery_material( $item_data );
			}
			if ( isset( $kept[ (int) $item->id ] ) ) {
				$item_data['kept'] = $kept[ (int) $item->id ];
			}
			$results[] = $item_data;
		}
		return $results;
	}

	/**
	 * Read authorized references for a batch without treating query failure as absence.
	 *
	 * @param array<array-key,mixed> $parent_ids Raw selected parent IDs for the batch query.
	 * @param mixed                  $share_token Request-local bearer used by the existing policy checks.
	 * @return array<array-key,list<object>>|WP_Error References grouped by parent ID, or an availability error.
	 */
	private function get_batch_references( $parent_ids, $share_token = '' ) {
		global $wpdb;
		$db_manager      = Free_Library_Database::instance();
		$relations_table = $wpdb->prefix . 'free_library_item_relations';
		$items_table     = $db_manager->get_table_name( 'items' );

		if ( empty( $parent_ids ) ) {
			return array();
		}

		$refs = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT r.parent_item_id, i.id, i.title, i.slug, i.thumbnail_path, ' .
				'i.visibility, i.sharing_token, i.access_level, i.author_id, i.lms_mode, i.extra_data, ' .
				'i.status, i.content_revision, i.date_modified, ' .
				'r.relation_type, r.menu_order ' .
				'FROM %i r ' .
				'JOIN %i i ON r.child_item_id = i.id ' .
				'WHERE r.parent_item_id IN (' .
				implode( ',', array_fill( 0, count( $parent_ids ), '%d' ) ) .
				') AND i.status = \'publish\' ' .
				'AND r.relation_type IN (\'reference\', \'lms_linked\') ' .
				'ORDER BY r.menu_order ASC, i.id ASC',
				array_merge( array( $relations_table, $items_table ), array_map( 'intval', $parent_ids ) )
			),
			ARRAY_A
		);
		if ( ! is_array( $refs ) || ! empty( $wpdb->last_error ) ) {
			return $this->catalogue_unavailable();
		}

		$grouped = array();
		foreach ( $refs as $ref ) {
			$metadata_view = Free_Library_Policy_Service::decide_item_metadata_view( (object) $ref, $share_token );
			if ( 'legacy_item_metadata_unavailable' === ( $metadata_view['reason']['code'] ?? '' ) ) {
				return $this->catalogue_unavailable();
			}
			if ( empty( $metadata_view['allowed'] ) ) {
				continue;
			}
			$ref_obj                  = (object) $ref;
			$ref_obj->permalink       = free_library_get_item_permalink( $ref['slug'] );
			$ref_obj->thumbnail_image = $this->thumbnail_image_data( $ref_obj );
			if ( $this->cover_needs_token( $ref_obj, $ref_obj->thumbnail_image, $share_token ) ) {
				// The parent read carried this token; resolve the cover with it.
				$ref_obj->thumbnail_image['src'] = free_library_get_item_cover_url( $ref_obj, 'thumbnail', $share_token );
			}
			$ref_obj->thumbnail_url = $ref_obj->thumbnail_image['src'] ?? $this->get_thumbnail_url( $ref_obj );
			$ref_obj->title         = stripslashes( $ref['title'] );
			// The cover's address is bound to these; the answer never had them.
			unset( $ref_obj->sharing_token, $ref_obj->status, $ref_obj->content_revision, $ref_obj->date_modified );
			$grouped[ $ref['parent_item_id'] ][] = $ref_obj;
		}
		return $grouped;
	}

	/**
	 * Build the edit projection; the caller must authorize edit access first.
	 *
	 * @param mixed $id Raw item selector passed to WordPress's integer placeholder.
	 * @return array<string,mixed>|WP_Error Edit projection or a database/availability error.
	 * @throws Throwable When the projection throws while the original context remains current.
	 */
	public function get_item_for_edit( $id ) {
		$context = Free_Library_Item_Edit_Read_Context::capture();
		if ( is_wp_error( $context ) ) {
			return $context;
		}
		try {
			$item = $this->read_item_for_edit_projection( $id, true, $context );
		} catch ( Throwable $error ) {
			$context_error = $context->guard();
			if ( null !== $context_error ) {
				return $context_error;
			}
			throw $error;
		}
		$context_error = $context->guard();
		if ( null !== $context_error ) {
			return $context_error;
		}

		if ( is_wp_error( $item ) ) {
			return $item;
		}
		$budget_error  = $this->item_response_budget_error( $item );
		$context_error = $context->guard();
		if ( null !== $context_error ) {
			return $context_error;
		}
		if ( null !== $budget_error ) {
			return $budget_error;
		}
		return $item;
	}

	/**
	 * Read editable root media context; the caller must authorize edit access first.
	 *
	 * @param mixed $id Raw item selector passed to WordPress's integer placeholder.
	 * @return array<string,mixed>|WP_Error Root media fields or the original edit-read error.
	 * @throws Throwable When the projection throws while the original context remains current.
	 */
	public function get_item_media_context_for_edit( $id ) {
		$context = Free_Library_Item_Edit_Read_Context::capture();
		if ( is_wp_error( $context ) ) {
			return $context;
		}
		try {
			$item = $this->read_item_for_edit_projection( $id, false, $context );
		} catch ( Throwable $error ) {
			$context_error = $context->guard();
			if ( null !== $context_error ) {
				return $context_error;
			}
			throw $error;
		}
		$context_error = $context->guard();
		if ( null !== $context_error ) {
			return $context_error;
		}

		if ( is_wp_error( $item ) ) {
			return $item;
		}
		$item          = $this->project_media_context( $item );
		$budget_error  = $this->item_response_budget_error( $item );
		$context_error = $context->guard();
		if ( null !== $context_error ) {
			return $context_error;
		}
		if ( null !== $budget_error ) {
			return $budget_error;
		}
		return $item;
	}

	/**
	 * Retain only present root media fields without changing their values or order.
	 *
	 * @param array<string,mixed> $item Existing public or caller-authorized edit projection.
	 * @return array<string,mixed> Finite root media context.
	 */
	private function project_media_context( array $item ): array {
		return array_intersect_key( $item, self::MEDIA_CONTEXT_KEYS );
	}

	/**
	 * Add `edition` to version rows: what a program made the file from and how
	 * (ADR-0209), or null. Add `recording` too: how many files a recording has
	 * and how long it is (ADR-0238), or null. One query each for all rows.
	 *
	 * @param array<array-key,mixed>    $versions Version rows.
	 * @param 'for_readers'|'for_editors' $audience How much is said.
	 * @return array<array-key,mixed>|null The rows, or null when the records cannot be read.
	 */
	private function with_editions( array $versions, string $audience ): ?array {
		$records    = Free_Library_Derived_Editions::of_files( $versions );
		$recordings = array_filter( $versions, static fn( $version ): bool => '' !== free_library_audio_format_for_version( $version ) );
		$measures   = $recordings ? Free_Library_Recording_Parts::summaries( array_column( $recordings, 'id' ) ) : array();
		if ( null === $records || null === $measures ) {
			return null;
		}
		foreach ( $versions as &$version ) {
			$id                   = is_array( $version ) ? (int) ( $version['id'] ?? 0 ) : 0;
			$record               = $records[ $id ] ?? null;
			$version['edition']   = null === $record ? null : Free_Library_Derived_Editions::$audience( $record );
			$version['recording'] = $measures[ $id ] ?? null;
		}
		unset( $version );
		return $versions;
	}

	/**
	 * What the links say of the linked versions among some, in one query.
	 *
	 * @param wpdb                   $wpdb     Database.
	 * @param array<array-key,mixed> $versions Version rows.
	 * @return array<int,string>|null `there`, `gone` or `changed` by version id; a version without a link is
	 *         left out. Null when the links cannot be read.
	 */
	private function linked_file_states( $wpdb, array $versions ): ?array {
		$ids = array();
		foreach ( $versions as $version ) {
			if ( is_array( $version ) && 'source_object' === ( $version['source_type'] ?? null ) ) {
				$ids[] = (int) $version['id'];
			}
		}
		if ( array() === $ids ) {
			return array();
		}
		$links = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT item_version_id, link_state FROM %i WHERE item_version_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Only generated integer placeholders.
				array_merge( array( $wpdb->prefix . 'free_library_source_links' ), $ids )
			),
			ARRAY_A
		);
		if ( ! is_array( $links ) || ! empty( $wpdb->last_error ) ) {
			return null;
		}
		$states = array();
		foreach ( $links as $link ) {
			$states[ (int) $link['item_version_id'] ] = array(
				'current' => 'there',
				'held'    => 'changed',
			)[ $link['link_state'] ] ?? 'gone';
		}
		return $states;
	}

	/**
	 * Build the existing edit projection; the caller must authorize edit access first.
	 *
	 * @param mixed                               $id Raw item selector passed to WordPress's integer placeholder.
	 * @param bool                                $include_hierarchy Whether to read and group child hierarchy rows.
	 * @param Free_Library_Item_Edit_Read_Context $context Captured database and current actor for this operation.
	 * @return array<string,mixed>|WP_Error Edit projection or the original edit-read error.
	 * @throws Throwable Propagates native read and callback exceptions without local remapping.
	 */
	private function read_item_for_edit_projection( $id, bool $include_hierarchy, Free_Library_Item_Edit_Read_Context $context ) {
		$context_error = $context->guard();
		if ( null !== $context_error ) {
			return $context_error;
		}
		$wpdb = $context->database();
		if ( ! method_exists( $wpdb, 'prepare' ) || ! method_exists( $wpdb, 'get_row' ) || ! method_exists( $wpdb, 'get_results' ) || ! method_exists( $wpdb, 'get_col' ) || ! method_exists( $wpdb, 'get_var' ) || ! property_exists( $wpdb, 'last_error' ) ) {
			return $this->catalogue_unavailable();
		}
		$db_manager  = Free_Library_Database::instance();
		$items_table = $db_manager->get_table_name( 'items' );

		$context_error = $context->guard();
		if ( null !== $context_error ) {
			return $context_error;
		}
		$item          = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $items_table, $id ) );
		$context_error = $context->guard();
		if ( null !== $context_error ) {
			return $context_error;
		}
		if ( ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'db_error', __( 'The item could not be loaded for editing.', 'free-library' ), array( 'status' => 500 ) );
		}
		if ( $item && ! is_object( $item ) ) {
			return $this->catalogue_unavailable();
		}
		if ( ! $item ) {
			return new WP_Error( 'rest_item_not_found', __( 'Invalid item ID.', 'free-library' ), array( 'status' => 404 ) );
		}
		if ( $include_hierarchy ) {
			$admission = $context->authorize( $item );
			if ( is_wp_error( $admission ) ) {
				return $admission;
			}
		}

		$context_error = $context->guard();
		if ( null !== $context_error ) {
			return $context_error;
		}
		$image_url = '';
		if ( ! empty( $item->thumbnail_path ) ) {
			$image_url     = free_library_get_item_cover_url( $item, 'thumbnail' );
			$context_error = $context->guard();
			if ( null !== $context_error ) {
				return $context_error;
			}
		}

		$cover_url = '';
		if ( ! empty( $item->og_image_path ) ) {
			$cover_url     = free_library_get_item_cover_url( $item, 'og' );
			$context_error = $context->guard();
			if ( null !== $context_error ) {
				return $context_error;
			}
		} else {
			$cover_url = $image_url;
		}

		$item_data = array(
			'id'                    => (int) $item->id,
			'status'                => (string) ( $item->status ?? 'draft' ),
			'content_revision'      => (int) ( $item->content_revision ?? 1 ),
			'parent_id'             => (int) $item->parent_id,
			'translation_group_id'  => $item->translation_group_id,
			'language_code'         => free_library_normalize_language_code( $item->language_code ?? null, 'und' ),
			'title'                 => stripslashes( (string) ( $item->title ?? '' ) ),
			// The rich-text editor parses this value as HTML. The stored value is
			// already kses-filtered on write, so only the allow-list pass is
			// repeated here: decoding entities first would turn literal entity
			// text into markup that kses then drops, and the next save would
			// persist the loss. wpautop is likewise omitted because the editor
			// emits HTML back on save.
			'description'           => wp_kses_post( stripslashes( (string) ( $item->description ?? '' ) ) ),
			'is_recommendation'     => (int) $item->is_recommendation,
			'is_unlisted'           => (int) $item->is_unlisted,
			'lms_mode'              => (int) $item->lms_mode,
			'access_level'          => $item->access_level,
			'visibility'            => $item->visibility,
			'sharing_token'         => $item->sharing_token,
			'thumbnail_path'        => $item->thumbnail_path,
			'submission_reason'     => ! empty( $item->submission_reason ) ? stripslashes( $item->submission_reason ) : '',
			'image_url'             => $image_url,
			'thumbnail_url'         => $image_url,
			'cover_url'             => $cover_url,
			'source_type'           => null,
			'source_value'          => null,
			'source_media_filename' => '',
			'tags'                  => stripslashes( (string) ( $item->tags ?? '' ) ),
			'subtitle_source_type'  => null,
			'subtitle_source_value' => null,
			'subtitle_language'     => null,
			'subtitle_filename'     => '',
			'youtube_id'            => null,
			'youtube_privacy'       => $item->youtube_privacy,

			// Expose Generic Columns directly for DynamicFieldRenderer.
			'identifier_1'          => stripslashes( (string) ( $item->identifier_1 ?? '' ) ),
			'identifier_2'          => stripslashes( (string) ( $item->identifier_2 ?? '' ) ),
			'publisher'             => stripslashes( (string) ( $item->publisher ?? '' ) ),
			'container_title'       => stripslashes( (string) ( $item->container_title ?? '' ) ),
			'part_detail_1'         => stripslashes( (string) ( $item->part_detail_1 ?? '' ) ),
			'part_detail_2'         => stripslashes( (string) ( $item->part_detail_2 ?? '' ) ),
			'extent'                => stripslashes( (string) ( $item->extent ?? '' ) ),
			'date_display'          => stripslashes( (string) ( $item->date_display ?? '' ) ),
			'date_end'              => $item->date_end ?? null,

			'extra_data'            => $this->item_extra_data_for_response( $item->extra_data ?? '' ),
			'rights'                => $this->item_rights_for_response( $item->extra_data ?? '', true ),

			'taxonomies'            => array(),
			'authors'               => array(),
			'collections'           => array(),
			'related_materials'     => array(),
			'versions'              => array(),
		);

		$item_data     = Free_Library_Recommendations::project( $item_data, $item, true );
		$context_error = $context->guard();
		if ( null !== $context_error ) {
			return $context_error;
		}

		// Get authors.
		$item_author_rel_table = $db_manager->get_table_name( 'item_author_relationships' );
		$authors_table         = $db_manager->get_table_name( 'authors' );
		$context_error         = $context->guard();
		if ( null !== $context_error ) {
			return $context_error;
		}
		$author_order_sql = free_library_schema_column_exists( $item_author_rel_table, 'sort_order' )
			? 'r.sort_order ASC, r.id ASC'
			: 'r.id ASC';
		$context_error    = $context->guard();
		if ( null !== $context_error ) {
			return $context_error;
		}
		if ( ! empty( $wpdb->last_error ) ) {
			return $this->catalogue_unavailable();
		}
		$context_error = $context->guard();
		if ( null !== $context_error ) {
			return $context_error;
		}
		$authors_with_roles = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Both table identifiers and item ID are bound; the ORDER BY is one of two fixed fragments.
				"SELECT a.*, r.author_role, r.display_name FROM %i a JOIN %i r ON a.id = r.author_id WHERE r.item_id = %d ORDER BY {$author_order_sql}",
				$authors_table,
				$item_author_rel_table,
				$item->id
			)
		);
		$context_error = $context->guard();
		if ( null !== $context_error ) {
			return $context_error;
		}
		if ( ! is_array( $authors_with_roles ) || ! empty( $wpdb->last_error ) ) {
			return $this->catalogue_unavailable();
		}

		if ( ! empty( $authors_with_roles ) ) {
			foreach ( $authors_with_roles as $author_obj ) {
				$author_data_raw = (array) $author_obj;
				$author_details  = Free_Library_Author_Response_Projection::record( $author_data_raw );

				if ( ! array_key_exists( 'display_name', $author_data_raw ) || ( null !== $author_data_raw['display_name'] && ! is_string( $author_data_raw['display_name'] ) ) ) {
					return $this->catalogue_unavailable();
				}
				$author_details['author_role']  = $author_data_raw['author_role'];
				$author_details['display_name'] = $author_data_raw['display_name'];

				$author_details['override_bio']        = ! empty( $author_data_raw['override_bio'] );
				$author_details['override_photo']      = ! empty( $author_data_raw['override_photo'] );
				$author_details['role']                = $author_data_raw['author_role'];
				$author_details['is_editor']           = ( 'editor' === $author_data_raw['author_role'] );
				$author_details['bio']                 = ! empty( $author_data_raw['bio'] ) ? stripslashes( $author_data_raw['bio'] ) : '';
				$author_details['network_user_name']   = '';
				$author_details['network_user_avatar'] = '';

				$context_error = $context->guard();
				if ( null !== $context_error ) {
					return $context_error;
				}
				if ( 'network' === $author_details['author_type'] && ! empty( $author_details['network_user_id'] ) && function_exists( 'bp_is_active' ) ) {
					$user          = get_userdata( $author_details['network_user_id'] );
					$context_error = $context->guard();
					if ( null !== $context_error ) {
						return $context_error;
					}
					if ( $user ) {
						$author_details['network_user_name']   = $user->display_name;
						$author_details['network_user_avatar'] = Free_Library_Author_Response_Projection::avatar_value( Free_Library_Creator_Presentation_Adapter::thumbnail_avatar_url( $user->ID ) );
						$context_error                         = $context->guard();
						if ( null !== $context_error ) {
							return $context_error;
						}
					}
				}

				if ( 'custom' === $author_details['author_type'] || $author_details['override_photo'] ) {
					if ( ! empty( $author_details['photo_path'] ) ) {
						$author_details['photo_url'] = free_library_get_local_file_url( $author_details['photo_path'] );
					}
				}

				// If it's a host author (type `network`) and no custom override is set, use the host avatar as the photo_url.
				if ( 'network' === $author_details['author_type'] && ! $author_details['override_photo'] && ! empty( $author_details['network_user_avatar'] ) ) {
					$author_details['photo_url'] = $author_details['network_user_avatar'];
				}

				$item_data['authors'][] = $author_details;
				$context_error          = $context->guard();
				if ( null !== $context_error ) {
					return $context_error;
				}
			}
		}

		if ( $include_hierarchy ) {
			// Get related materials (recursive) and split into buckets.
			$traversal     = null;
			$all_children  = $this->get_related_materials_for_edit_recursive( $item->id, 0, $traversal, $context );
			$context_error = $context->guard();
			if ( null !== $context_error ) {
				return $context_error;
			}
			if ( is_wp_error( $all_children ) ) {
				return $all_children;
			}
			$item_data['structure'] = array();
			$item_data['auxiliary'] = array();

			foreach ( $all_children as $child ) {
				$arch = isset( $child['archetype'] ) ? $child['archetype'] : 'singular';
				if ( 'unit' === $arch || 'container' === $arch ) {
					$item_data['structure'][] = $child;
				} else {
					$item_data['auxiliary'][] = $child;
				}
			}
		}

		// Get versions.
		$versions_table = $db_manager->get_table_name( 'item_versions' );
		$context_error  = $context->guard();
		if ( null !== $context_error ) {
			return $context_error;
		}
		$versions_raw  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE item_id = %d ORDER BY id ASC', $versions_table, $item->id ), ARRAY_A );
		$context_error = $context->guard();
		if ( null !== $context_error ) {
			return $context_error;
		}
		if ( ! is_array( $versions_raw ) || ! empty( $wpdb->last_error ) ) {
			return $this->catalogue_unavailable();
		}
		if ( ! empty( $versions_raw ) ) {
			$context_error = $context->guard();
			if ( null !== $context_error ) {
				return $context_error;
			}
			$file_states   = $this->linked_file_states( $wpdb, $versions_raw );
			$context_error = $context->guard();
			if ( null !== $context_error ) {
				return $context_error;
			}
			if ( null === $file_states ) {
				return $this->catalogue_unavailable();
			}
			$editions      = $this->with_editions( $versions_raw, 'for_editors' );
			$context_error = $context->guard();
			if ( null !== $context_error ) {
				return $context_error;
			}
			if ( null === $editions ) {
				return $this->catalogue_unavailable();
			}
			foreach ( $editions as $ver ) {
				// Trashed files are managed through the explicit trash/restore commands.
				// The other files of a recording are heard with it and not listed.
				if ( in_array( $ver['readiness_status'] ?? '', array( 'trashed', Free_Library_Recording_Parts::PART ), true ) ) {
					continue;
				}
				$ver = array_intersect_key( $ver, self::VERSION_ROW_KEYS ) + array(
					'edition'   => $ver['edition'],
					'recording' => $ver['recording'],
				);
				if ( 'media_library_id' === $ver['source_type'] && $ver['source_value'] ) {
					$ver['source_media_filename'] = basename( get_attached_file( intval( $ver['source_value'] ) ) );
					$context_error                = $context->guard();
					if ( null !== $context_error ) {
						return $context_error;
					}
				} elseif ( 'google_drive' === $ver['source_type'] && ! empty( $ver['is_encrypted'] ) ) {
					$ver['source_media_filename'] = $ver['original_filename'];
				} elseif ( 'source_object' === $ver['source_type'] ) {
					$ver['file_state'] = $file_states[ (int) $ver['id'] ] ?? 'gone';
				}
				$item_data['versions'][] = $ver;
			}
			$context_error = $context->guard();
			if ( null !== $context_error ) {
				return $context_error;
			}

			$item_media_type = $wpdb->get_var(
				$wpdb->prepare(
					'SELECT t.media_type FROM %i t INNER JOIN %i r ON r.term_id=t.term_id WHERE r.item_id=%d AND t.taxonomy=\'type\' LIMIT 1',
					$db_manager->get_table_name( 'terms' ),
					$db_manager->get_table_name( 'term_relationships' ),
					$item->id
				)
			);
			$context_error   = $context->guard();
			if ( null !== $context_error ) {
				return $context_error;
			}
			if ( ! empty( $wpdb->last_error ) ) {
				return $this->catalogue_unavailable();
			}
			$context_error = $context->guard();
			if ( null !== $context_error ) {
				return $context_error;
			}
			$item_data     = $this->project_editable_media( $item_data, $item_data['versions'], (string) $item_media_type );
			$context_error = $context->guard();
			if ( null !== $context_error ) {
				return $context_error;
			}
		}

		// Get collection relationships.
		$collections_rel_table = $db_manager->get_table_name( 'collection_relationships' );
		$context_error         = $context->guard();
		if ( null !== $context_error ) {
			return $context_error;
		}
		// A shelf that somebody else keeps private is not named, not even by its number (ADR-0226).
		$collection_ids = Free_Library_Own_Works::are_kept()
			? $wpdb->get_col( $wpdb->prepare( "SELECT r.collection_id FROM %i r LEFT JOIN %i c ON c.id = r.collection_id WHERE r.item_id = %d AND NOT ( COALESCE( c.visibility, '' ) = 'private' AND COALESCE( c.bp_group_id, 0 ) < 1 AND COALESCE( c.author_id, 0 ) NOT IN ( 0, %d ) )", $collections_rel_table, $db_manager->get_table_name( 'collections' ), $item->id, (int) get_current_user_id() ) )
			: $wpdb->get_col( $wpdb->prepare( 'SELECT collection_id FROM %i WHERE item_id = %d', $collections_rel_table, $item->id ) );
		$context_error  = $context->guard();
		if ( null !== $context_error ) {
			return $context_error;
		}
		if ( ! is_array( $collection_ids ) || ! empty( $wpdb->last_error ) ) {
			return $this->catalogue_unavailable();
		}
		$item_data['collections'] = ! empty( $collection_ids ) ? array_map( 'intval', $collection_ids ) : array();

		// Get term relationships.
		$terms_table   = $db_manager->get_table_name( 'terms' );
		$rel_table     = $db_manager->get_table_name( 'term_relationships' );
		$context_error = $context->guard();
		if ( null !== $context_error ) {
			return $context_error;
		}
		$term_results  = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT t.term_id, t.name, t.slug, t.taxonomy, t.media_type, t.allowed_formats, t.show_in_catalogue, t.is_subsidiary FROM %i t JOIN %i r ON t.term_id = r.term_id WHERE r.item_id = %d',
				$terms_table,
				$rel_table,
				$item->id
			),
			ARRAY_A
		);
		$context_error = $context->guard();
		if ( null !== $context_error ) {
			return $context_error;
		}
		if ( ! is_array( $term_results ) || ! empty( $wpdb->last_error ) ) {
			return $this->catalogue_unavailable();
		}

		$taxonomies                   = array();
		$item_data['media_type']      = 'document';
		$item_data['allowed_formats'] = array( 'pdf' );
		$item_data['terms']           = array();

		foreach ( $term_results as $term ) {
			if ( 'type' === $term['taxonomy'] ) {
				$item_data['media_type']      = $term['media_type'];
				$item_data['allowed_formats'] = ! empty( $term['allowed_formats'] ) ? explode( ',', $term['allowed_formats'] ) : array();
			}
			$tax_slug_full = FREE_LIBRARY_PREFIX . '_' . $term['taxonomy'];
			if ( ! isset( $taxonomies[ $tax_slug_full ] ) ) {
				$taxonomies[ $tax_slug_full ] = array();
			}
			$taxonomies[ $tax_slug_full ][] = $term['term_id'];

			if ( ! isset( $item_data['terms'][ $term['taxonomy'] ] ) ) {
				$item_data['terms'][ $term['taxonomy'] ] = array();
			}
			$item_data['terms'][ $term['taxonomy'] ][] = array(
				'term_id' => $term['term_id'],
				'name'    => $term['name'],
				'slug'    => $term['slug'],
			);
		}

		foreach ( $taxonomies as $tax_slug => $term_ids ) {
			if ( FREE_LIBRARY_PREFIX . '_content_category' !== $tax_slug && 1 === count( $term_ids ) ) {
				$item_data['taxonomies'][ $tax_slug ] = $term_ids[0];
			} else {
				$item_data['taxonomies'][ $tax_slug ] = $term_ids;
			}
		}

		$context_error = $context->guard();
		if ( null !== $context_error ) {
			return $context_error;
		}
		$item_data['can_edit'] = free_library_user_can_edit_item( $item, array(), $context->actor_id() );
		$permission_diagnostic = $wpdb->last_error ?? null;
		$context_error         = $context->guard();
		if ( null !== $context_error ) {
			return $context_error;
		}
		if ( ! is_string( $permission_diagnostic ) || '' !== $permission_diagnostic ) {
			return $this->catalogue_unavailable();
		}
		$item_data['can_delete'] = free_library_user_can_delete_item( $item, array(), $context->actor_id() );
		// Permission helpers can mutate the global port's diagnostic; observe it afresh.
		$delete_database       = $context->database();
		$permission_diagnostic = $delete_database->last_error ?? null;
		$context_error         = $context->guard();
		if ( null !== $context_error ) {
			return $context_error;
		}
		if ( ! is_string( $permission_diagnostic ) || '' !== $permission_diagnostic ) {
			return $this->catalogue_unavailable();
		}
		$item_data['can_share'] = free_library_user_can_share_item( $item, $context->actor_id() );
		$share_database         = $context->database();
		$permission_diagnostic  = $share_database->last_error ?? null;
		$context_error          = $context->guard();
		if ( null !== $context_error ) {
			return $context_error;
		}
		if ( ! is_string( $permission_diagnostic ) || '' !== $permission_diagnostic ) {
			return $this->catalogue_unavailable();
		}
		if ( $include_hierarchy && ! $item_data['can_edit'] ) {
			return new WP_Error( 'rest_forbidden', __( 'You do not have permission to edit this item.', 'free-library' ), array( 'status' => 403 ) );
		}
		$item_data['capabilities'] = array(
			'edit'   => $item_data['can_edit'],
			'delete' => $item_data['can_delete'],
			'share'  => $item_data['can_share'],
		);
		$context_error             = $context->guard();
		if ( null !== $context_error ) {
			return $context_error;
		}
		if ( class_exists( 'Free_Library_Highlight_Service' ) ) {
			$item_data = Free_Library_Highlight_Service::decorate_item_response( $item_data, $item, $term_results );
		}
		$context_error = $context->guard();
		if ( null !== $context_error ) {
			return $context_error;
		}

		$localization_service = new Free_Library_Localization_Service();
		$context_error        = $context->guard();
		if ( null !== $context_error ) {
			return $context_error;
		}
		$localization_enabled = free_library_localization_feature_enabled();
		$context_error        = $context->guard();
		if ( null !== $context_error ) {
			return $context_error;
		}
		if ( $localization_enabled ) {
			$item_data['source_language'] = free_library_normalize_language_code( $item->language_code, 'und' );
			$context_error                = $context->guard();
			if ( null !== $context_error ) {
				return $context_error;
			}
			$item_data['source_hash'] = $localization_service->get_source_hash( (array) $item );
			$context_error            = $context->guard();
			if ( null !== $context_error ) {
				return $context_error;
			}
			$item_data['localizations'] = $localization_service->list_localizations( $item->id, true );
			$context_error              = $context->guard();
			if ( null !== $context_error ) {
				return $context_error;
			}
			if ( is_wp_error( $item_data['localizations'] ) ) {
				return $item_data['localizations'];
			}
		}
		$context_error = $context->guard();
		if ( null !== $context_error ) {
			return $context_error;
		}
		$variant_enabled = free_library_variant_player_feature_enabled();
		$context_error   = $context->guard();
		if ( null !== $context_error ) {
			return $context_error;
		}
		if ( $variant_enabled ) {
			$context_error = $context->guard();
			if ( null !== $context_error ) {
				return $context_error;
			}
			$item_data['media_tracks'] = $localization_service->build_media_tracks( $item_data['versions'], true );
			$context_error             = $context->guard();
			if ( null !== $context_error ) {
				return $context_error;
			}
		}

		$context_error = $context->guard();
		if ( null !== $context_error ) {
			return $context_error;
		}
		if ( $include_hierarchy && ! $item_data['can_edit'] ) {
			return new WP_Error( 'rest_forbidden', __( 'You do not have permission to edit this item.', 'free-library' ), array( 'status' => 403 ) );
		}
		return $item_data;
	}

	/**
	 * Add canonical primary and subtitle aliases to an editable item projection.
	 *
	 * @param array<string,mixed>       $item Existing editable item fields.
	 * @param list<array<string,mixed>> $versions Raw version rows selected for the item.
	 * @param string                    $media_type Item media type used by primary selection.
	 * @return array<string,mixed> Item fields with editable media aliases.
	 */
	private function project_editable_media( array $item, array $versions, string $media_type ): array {
		$media   = array(
			'source_type'           => null,
			'source_value'          => null,
			'is_encrypted'          => 0,
			'original_filename'     => '',
			'source_media_filename' => '',
			'subtitle_source_type'  => null,
			'subtitle_source_value' => null,
			'subtitle_language'     => null,
			'subtitle_filename'     => '',
			'youtube_id'            => null,
		);
		$primary = $this->editable_primary_version( $versions, $media_type );
		if ( null !== $primary ) {
			$media['source_type']           = $primary['source_type'];
			$media['source_value']          = $primary['source_value'];
			$media['is_encrypted']          = (int) ! empty( $primary['is_encrypted'] );
			$media['original_filename']     = $primary['original_filename'] ?? '';
			$media['source_media_filename'] = $primary['source_media_filename'] ?? $media['original_filename'];
			if ( 'youtube' === $primary['source_type'] ) {
				$media['youtube_id'] = $primary['source_value'];
			}
		}
		foreach ( $versions as $subtitle ) {
			if ( 'subtitle' !== ( $subtitle['version_role'] ?? '' )
				|| 'ready' !== ( $subtitle['readiness_status'] ?? 'ready' )
				|| ! $this->valid_media_source_value( $subtitle['source_value'] ?? '' ) ) {
				continue;
			}
			$media['subtitle_source_type']  = $subtitle['source_type'];
			$media['subtitle_source_value'] = $subtitle['source_value'];
			$media['subtitle_language']     = free_library_normalize_language_code( $subtitle['language_code'] ?? '', 'und' );
			$media['subtitle_filename']     = $subtitle['source_media_filename'] ?? ( $subtitle['original_filename'] ?? '' );
			break;
		}
		return array_merge( array_diff_key( $item, $media ), $media );
	}

	/**
	 * Select the current ready primary from the supplied editable version rows.
	 *
	 * @param list<array<string,mixed>> $versions Raw version rows selected for the item.
	 * @param string                    $media_type Item media type used by primary selection.
	 * @return array<string,mixed>|null Selected raw version row, or null when none qualifies.
	 */
	private function editable_primary_version( array $versions, string $media_type ): ?array {
		$localization_service = new Free_Library_Localization_Service();
		$assets               = array_values(
			array_filter(
				$versions,
				function ( $version ) use ( $media_type, $localization_service ) {
					return in_array( $version['version_role'] ?? 'main', array( 'main', 'dub' ), true )
						&& 'ready' === ( $version['readiness_status'] ?? 'ready' )
						&& 0 === $this->replacement_superseded_by( $version )
						&& $this->valid_media_source_value( $version['source_value'] ?? '' )
						&& ( 'video' !== $media_type || $localization_service->is_playable_version( $version ) );
				}
			)
		);
		usort(
			$assets,
			static function ( $left, $right ) {
				$priority = (int) ! empty( $right['is_primary'] ) <=> (int) ! empty( $left['is_primary'] );
				return 0 !== $priority ? $priority : ( (int) $left['id'] <=> (int) $right['id'] );
			}
		);
		return $assets[0] ?? null;
	}
	/**
	 * Read and project the bounded related-material tree for an edit response.
	 *
	 * Types, versions, authors and localization work are batched per level so
	 * each child does not run its own probe and reads. Each child is still
	 * authorized individually before its versions, authors and descendants are
	 * prepared.
	 *
	 * @param mixed                                          $parent_id Raw parent selector passed to WordPress's integer placeholder.
	 * @param int                                            $depth Current child-query depth; the boundary probe refuses admitted deeper rows.
	 * @param array{remaining:int,seen:array<int,true>}|null $traversal Shared operation-local raw-row budget and visited identities.
	 * @param Free_Library_Item_Edit_Read_Context|null       $context Shared original database and actor, captured when absent.
	 * @param string|null                                    $author_order_sql Optional hoisted child-author ordering fragment.
	 * @return list<array<string,mixed>>|WP_Error Projected child rows or an availability/localization error.
	 * @throws Throwable Propagates native read and callback exceptions without local remapping.
	 */
	protected function get_related_materials_for_edit_recursive( $parent_id, $depth = 0, ?array &$traversal = null, ?Free_Library_Item_Edit_Read_Context $context = null, ?string $author_order_sql = null ) {
		if ( null === $context ) {
			$context = Free_Library_Item_Edit_Read_Context::capture();
			if ( is_wp_error( $context ) ) {
				return $context;
			}
		}
		$context_error = $context->guard();
		if ( null !== $context_error ) {
			return $context_error;
		}
		if ( $depth > self::MAX_HIERARCHY_LEVELS ) {
			return $this->catalogue_hierarchy_limit();
		}
		$canonical_parent_id = $this->canonical_hierarchy_id( $parent_id );
		if ( null === $canonical_parent_id ) {
			return $this->catalogue_unavailable();
		}
		if ( null === $traversal ) {
			$traversal = array(
				'remaining' => self::MAX_HIERARCHY_ROWS,
				'seen'      => array( $canonical_parent_id => true ),
			);
		}

		$wpdb = $context->database();
		if ( ! method_exists( $wpdb, 'prepare' ) || ! method_exists( $wpdb, 'get_row' ) || ! method_exists( $wpdb, 'get_results' ) || ! method_exists( $wpdb, 'get_var' ) || ! property_exists( $wpdb, 'last_error' ) ) {
			return $this->catalogue_unavailable();
		}
		$db_manager            = Free_Library_Database::instance();
		$items_table           = $db_manager->get_table_name( 'items' );
		$rel_table             = $db_manager->get_table_name( 'term_relationships' );
		$terms_table           = $db_manager->get_table_name( 'terms' );
		$versions_table        = $db_manager->get_table_name( 'item_versions' );
		$item_author_rel_table = $db_manager->get_table_name( 'item_author_relationships' );
		$authors_table         = $db_manager->get_table_name( 'authors' );

		$context_error = $context->guard();
		if ( null !== $context_error ) {
			return $context_error;
		}
		$children      = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE parent_id = %d ORDER BY menu_order ASC, id ASC LIMIT %d', $items_table, $parent_id, $traversal['remaining'] + 1 ), ARRAY_A );
		$context_error = $context->guard();
		if ( null !== $context_error ) {
			return $context_error;
		}
		if ( ! is_array( $children ) || ! empty( $wpdb->last_error ) ) {
			return $this->catalogue_unavailable();
		}
		$visit_error = $this->consume_hierarchy_rows( $children, $traversal, array( $canonical_parent_id ) );
		if ( null !== $visit_error ) {
			return $visit_error;
		}
		if ( empty( $children ) ) {
			return array();
		}

		if ( self::MAX_HIERARCHY_LEVELS === $depth ) {
			return $this->catalogue_hierarchy_limit();
		}

		$child_ids          = array_map( 'intval', wp_list_pluck( $children, 'id' ) );
		$child_placeholders = implode( ',', array_fill( 0, count( $child_ids ), '%d' ) );
		$context_error      = $context->guard();
		if ( null !== $context_error ) {
			return $context_error;
		}
		$type_params = $child_ids;
		$type_rows   = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Table identifiers and the generated typed placeholder list are bound; the taxonomy predicate is fixed.
				"SELECT r.item_id, t.term_id, t.slug, t.name, t.logical_archetype, t.type_config, t.media_type FROM {$terms_table} t JOIN {$rel_table} r ON t.term_id = r.term_id WHERE r.item_id IN ({$child_placeholders}) AND t.taxonomy = 'type'",
				$type_params
			)
		);
		$context_error  = $context->guard();
		if ( null !== $context_error ) {
			return $context_error;
		}
		if ( ! is_array( $type_rows ) || ! empty( $wpdb->last_error ) ) {
			return $this->catalogue_unavailable();
		}
		$types_by_item = array();
		foreach ( $type_rows as $type_row ) {
			if ( ! is_object( $type_row ) && ! is_array( $type_row ) ) {
				return $this->catalogue_unavailable();
			}
			$type_row = (object) $type_row;
			if ( ! isset( $type_row->item_id ) || ! is_numeric( $type_row->item_id ) || (int) $type_row->item_id < 1 ) {
				return $this->catalogue_unavailable();
			}
			$types_by_item[ (int) $type_row->item_id ] = $type_row;
		}

		$admitted = array();
		foreach ( $children as $child ) {
			$raw_child              = $child;
			$child                  = Free_Library_Item_Row_Projection::project( $child );
			$child['language_code'] = free_library_normalize_language_code( $child['language_code'] ?? null, 'und' );
			$context_error          = $context->guard();
			if ( null !== $context_error ) {
				return $context_error;
			}
			$child_id  = (int) $child['id'];
			$type_info = $types_by_item[ $child_id ] ?? null;
			if ( ! $type_info ) {
				continue;
			}
			if ( 'periodical-issue' === (string) ( $type_info->slug ?? '' ) ) {
				continue;
			}
			$admission = $context->authorize( $raw_child );
			if ( is_wp_error( $admission ) ) {
				return $admission;
			}
			$context_error = $context->guard();
			if ( null !== $context_error ) {
				return $context_error;
			}
			$child['type_term_id'] = (int) ( $type_info->term_id ?? 0 );
			$child['type_slug']    = (string) ( $type_info->slug ?? '' );
			$child['archetype']    = (string) ( $type_info->logical_archetype ?? '' );
			$child['extra_data']   = $this->item_extra_data_for_response( $child['extra_data'] ?? '' );
			$admitted[]            = array(
				'raw_child' => $raw_child,
				'child'     => $child,
				'type'      => $type_info,
			);
		}
		if ( empty( $admitted ) ) {
			return array();
		}

		$admitted_ids          = array_map( static fn( array $entry ): int => (int) $entry['child']['id'], $admitted );
		$admitted_placeholders = implode( ',', array_fill( 0, count( $admitted_ids ), '%d' ) );
		$context_error         = $context->guard();
		if ( null !== $context_error ) {
			return $context_error;
		}
		$version_params = $admitted_ids;
		$all_versions   = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Table identifier and generated typed placeholders are prepared; the order is fixed.
				"SELECT * FROM {$versions_table} WHERE item_id IN ({$admitted_placeholders}) ORDER BY id ASC",
				$version_params
			),
			ARRAY_A
		);
		$context_error = $context->guard();
		if ( null !== $context_error ) {
			return $context_error;
		}
		if ( ! is_array( $all_versions ) || ! empty( $wpdb->last_error ) ) {
			return $this->catalogue_unavailable();
		}
		$file_states   = $this->linked_file_states( $wpdb, $all_versions );
		$context_error = $context->guard();
		if ( null !== $context_error ) {
			return $context_error;
		}
		if ( null === $file_states ) {
			return $this->catalogue_unavailable();
		}
		$all_versions  = $this->with_editions( $all_versions, 'for_editors' );
		$context_error = $context->guard();
		if ( null !== $context_error ) {
			return $context_error;
		}
		if ( null === $all_versions ) {
			return $this->catalogue_unavailable();
		}
		$versions_by_item = array();
		foreach ( $all_versions as $version_row ) {
			if ( ! is_array( $version_row ) || ! isset( $version_row['item_id'] ) || ! is_numeric( $version_row['item_id'] ) || (int) $version_row['item_id'] < 1 ) {
				return $this->catalogue_unavailable();
			}
			$versions_by_item[ (int) $version_row['item_id'] ][] = $version_row;
		}

		if ( null === $author_order_sql ) {
			$context_error = $context->guard();
			if ( null !== $context_error ) {
				return $context_error;
			}
			$has_sort_order = free_library_schema_column_exists( $item_author_rel_table, 'sort_order' );
			$context_error  = $context->guard();
			if ( null !== $context_error ) {
				return $context_error;
			}
			if ( ! empty( $wpdb->last_error ) ) {
				return $this->catalogue_unavailable();
			}
			$author_order_sql = $has_sort_order ? 'r.sort_order ASC, r.id ASC' : 'r.id ASC';
		}
		$context_error = $context->guard();
		if ( null !== $context_error ) {
			return $context_error;
		}
		$author_params = $admitted_ids;
		$all_authors   = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Both table identifiers are bound; the ORDER BY is one of two fixed fragments.
				"SELECT r.item_id, r.author_role, r.display_name, a.* FROM {$item_author_rel_table} r JOIN {$authors_table} a ON r.author_id = a.id WHERE r.item_id IN ({$admitted_placeholders}) ORDER BY r.item_id ASC, {$author_order_sql}",
				$author_params
			),
			ARRAY_A
		);
		$context_error = $context->guard();
		if ( null !== $context_error ) {
			return $context_error;
		}
		if ( ! is_array( $all_authors ) || ! empty( $wpdb->last_error ) ) {
			return $this->catalogue_unavailable();
		}
		$authors_by_item = array();
		foreach ( $all_authors as $author_row ) {
			if ( ! is_array( $author_row ) || ! isset( $author_row['item_id'] ) || ! is_numeric( $author_row['item_id'] ) || (int) $author_row['item_id'] < 1 ) {
				return $this->catalogue_unavailable();
			}
			$authors_by_item[ (int) $author_row['item_id'] ][] = $author_row;
		}

		$localization_enabled = free_library_localization_feature_enabled();
		$context_error        = $context->guard();
		if ( null !== $context_error ) {
			return $context_error;
		}
		$variant_enabled = free_library_variant_player_feature_enabled();
		$context_error   = $context->guard();
		if ( null !== $context_error ) {
			return $context_error;
		}
		$localization_batch = null;
		if ( $localization_enabled ) {
			$localization_batch = $this->prepare_localization_batch( $admitted_ids, '', $variant_enabled, true );
			if ( is_wp_error( $localization_batch ) ) {
				return $localization_batch;
			}
		}

		$results = array();
		foreach ( $admitted as $entry ) {
			$raw_child = $entry['raw_child'];
			$child     = $entry['child'];
			$type_info = $entry['type'];
			$child_id  = (int) $child['id'];

			$versions = $versions_by_item[ $child_id ] ?? array();
			$versions = array_values(
				array_filter(
					(array) $versions,
					static function ( $version ) {
						return ! in_array( $version['readiness_status'] ?? '', array( 'trashed', Free_Library_Recording_Parts::PART ), true );
					}
				)
			);
			$context_error = $context->guard();
			if ( null !== $context_error ) {
				return $context_error;
			}
			foreach ( $versions as &$ver ) {
				$ver = array_intersect_key( $ver, self::VERSION_ROW_KEYS ) + array(
					'edition'   => $ver['edition'],
					'recording' => $ver['recording'],
				);
				if ( 'media_library_id' === $ver['source_type'] && $ver['source_value'] ) {
					$ver['source_media_filename'] = basename( get_attached_file( intval( $ver['source_value'] ) ) );
					$context_error                = $context->guard();
					if ( null !== $context_error ) {
						return $context_error;
					}
				} elseif ( 'google_drive' === $ver['source_type'] && ! empty( $ver['is_encrypted'] ) ) {
					$ver['source_media_filename'] = $ver['original_filename'];
				} elseif ( 'source_object' === $ver['source_type'] ) {
					$ver['file_state'] = $file_states[ (int) $ver['id'] ] ?? 'gone';
				}
			}
			unset( $ver );
			$context_error = $context->guard();
			if ( null !== $context_error ) {
				return $context_error;
			}
			$child['versions'] = $versions;
			$context_error     = $context->guard();
			if ( null !== $context_error ) {
				return $context_error;
			}
			$child         = $this->project_editable_media( $child, $versions, (string) ( $type_info->media_type ?? '' ) );
			$context_error = $context->guard();
			if ( null !== $context_error ) {
				return $context_error;
			}

			// Child identities are part of the editable structure contract.
			// Without this, an LMS import cannot preserve per-session people.
			$child_authors = $authors_by_item[ $child_id ] ?? array();
			$child['authors'] = array();
			foreach ( $child_authors as $author ) {
				if ( ! array_key_exists( 'author_role', $author ) || ! is_string( $author['author_role'] )
					|| ! array_key_exists( 'display_name', $author ) || ( null !== $author['display_name'] && ! is_string( $author['display_name'] ) ) ) {
					return $this->catalogue_unavailable();
				}
				$author_details                 = Free_Library_Author_Response_Projection::record( $author );
				$author_details['role']         = $author['author_role'];
				$author_details['display_name'] = $author['display_name'];
				$child['authors'][]             = $author_details;
			}

			$child['description']  = ! empty( $child['description'] ) ? stripslashes( $child['description'] ) : '';
			$child['title']        = stripslashes( $child['title'] );
			$child['date_display'] = stripslashes( (string) ( $child['date_display'] ?? '' ) );
			$child['publisher']    = stripslashes( (string) ( $child['publisher'] ?? '' ) );

			// Recurse and split into buckets.
			$grandchildren = $this->get_related_materials_for_edit_recursive( $child_id, $depth + 1, $traversal, $context, $author_order_sql );
			$context_error = $context->guard();
			if ( null !== $context_error ) {
				return $context_error;
			}
			if ( is_wp_error( $grandchildren ) ) {
				return $grandchildren;
			}

			$child['structure'] = array();
			$child['auxiliary'] = array();

			foreach ( $grandchildren as $gc ) {
				$gc_arch = isset( $gc['archetype'] ) ? $gc['archetype'] : 'singular';
				if ( 'unit' === $gc_arch || Free_Library_Type_Registry::is_container( $gc_arch ) ) {
					$child['structure'][] = $gc;
				} else {
					$child['auxiliary'][] = $gc;
				}
			}

			$context_error = $context->guard();
			if ( null !== $context_error ) {
				return $context_error;
			}
			$child['content_revision'] = (int) ( $child['content_revision'] ?? 1 );
			$context_error             = $context->guard();
			if ( null !== $context_error ) {
				return $context_error;
			}
			if ( $localization_enabled ) {
				$child['source_language'] = free_library_normalize_language_code( $child['language_code'] ?? '', 'und' );
				$context_error            = $context->guard();
				if ( null !== $context_error ) {
					return $context_error;
				}
				$decorated = $localization_batch['decorate']( $child );
				$context_error = $context->guard();
				if ( null !== $context_error ) {
					return $context_error;
				}
				if ( is_wp_error( $decorated ) ) {
					return $decorated;
				}
				if ( ! is_array( $decorated ) || ! array_key_exists( 'source_hash', $decorated ) || ! array_key_exists( 'localizations', $decorated ) ) {
					return $this->catalogue_unavailable();
				}
				$child['source_hash']   = $decorated['source_hash'];
				$child['localizations'] = $decorated['localizations'];
				if ( $variant_enabled ) {
					if ( ! array_key_exists( 'media_tracks', $decorated ) ) {
						return $this->catalogue_unavailable();
					}
					$child['media_tracks'] = $decorated['media_tracks'];
				}
			} elseif ( $variant_enabled ) {
				$context_error = $context->guard();
				if ( null !== $context_error ) {
					return $context_error;
				}
				$localization_service  = new Free_Library_Localization_Service();
				$child['media_tracks'] = $localization_service->build_media_tracks( $child['versions'], true );
				$context_error         = $context->guard();
				if ( null !== $context_error ) {
					return $context_error;
				}
			}

			$context_error = $context->guard();
			if ( null !== $context_error ) {
				return $context_error;
			}
			$results[] = $child;
		}
		$context_error = $context->guard();
		if ( null !== $context_error ) {
			return $context_error;
		}
		return $results;
	}

	/**
	 * Prepare read-only localization inputs without retaining policy decisions.
	 *
	 * @param array<array-key,mixed> $item_ids Selected item identifiers.
	 * @param mixed                  $requested_language Requested presentation language.
	 * @param bool|null              $variant_enabled Observed catalogue variant state, or null for a fresh observation.
	 * @param bool                   $include_drafts Whether working localization rows are included.
	 * @return array{decorate:Closure,variant_enabled:bool}|WP_Error Prepared data or the existing unavailable result.
	 */
	private function prepare_localization_batch( array $item_ids, $requested_language, ?bool $variant_enabled = null, bool $include_drafts = false ) {
		try {
			$batch = ( new Free_Library_Localization_Service() )->prepare_decoration_batch( $item_ids, $requested_language, $include_drafts, $variant_enabled );
		} catch ( Throwable $error ) {
			return $this->catalogue_unavailable();
		}
		if ( is_wp_error( $batch ) ) {
			return $batch;
		}
		return $batch;
	}

	/**
	 * Apply prepared read data before the caller's normal sanitization and redaction.
	 *
	 * @param array<string,mixed>                          $data Already policy-shaped item data.
	 * @param array{decorate:Closure,variant_enabled:bool} $batch Prepared localization data.
	 * @return array<string,mixed>|WP_Error Decorated data or the existing unavailable result.
	 */
	private function apply_localization_batch( array $data, array $batch ) {
		try {
			$decorated = ( $batch['decorate'] )( $data );
		} catch ( Throwable $error ) {
			return $this->catalogue_unavailable();
		}
		if ( is_wp_error( $decorated ) ) {
			return $decorated;
		}
		return is_array( $decorated ) ? $decorated : $this->catalogue_unavailable();
	}

	/**
	 * Build one item projection from its canonical row and already-read related data.
	 *
	 * @param object                                            $item Opaque canonical item row.
	 * @param list<array<array-key,mixed>>                      $terms Raw selected taxonomy rows.
	 * @param list<array<array-key,mixed>>                      $versions Raw selected version rows.
	 * @param list<object>                                      $authors Raw joined author relationship rows.
	 * @param list<object>                                      $related_materials Authorized related item rows.
	 * @param list<object>                                      $references Authorized reference rows.
	 * @param array<array-key,mixed>|null                       $parent_info Selected parent presentation fields, when available.
	 * @param mixed                                             $share_token Request-local bearer used by the existing authority checks.
	 * @param mixed                                             $requested_language Presentation selector passed to localization.
	 * @param mixed                                             $content_summary Optional precomputed summary; non-array values trigger the existing fallback projection.
	 * @param array<array-key,mixed>|null                       $language_labels Batch-local current registry, populated only at its first label lookup.
	 * @param array{decorate:Closure,variant_enabled:bool}|null $localization_batch Prepared read data; null prepares a fresh single-item batch.
	 * @param bool                                              $include_relatives Whether this is one item's detail read, which lists every translation relative.
	 * @param list<array<array-key,mixed>>|null                 $language_versions Raw versions for the resource-language projection only, when content access filtered the version list.
	 * @return array<string,mixed>|WP_Error Item projection or a localization/availability error.
	 */
	private function format_item_response( $item, $terms, $versions, $authors, $related_materials, $references = array(), $parent_info = null, $share_token = '', $requested_language = '', $content_summary = null, ?array &$language_labels = null, ?array $localization_batch = null, bool $include_relatives = false, ?array $language_versions = null ) {
		$data = Free_Library_Item_Row_Projection::project( (array) $item );

		// 1. Cast IDs
		$data['id']            = (int) $data['id'];
		$data['parent_id']     = (int) $data['parent_id'];
		$data['parent_title']  = $parent_info ? $parent_info['title'] : null;
		$data['parent_slug']   = $parent_info ? $parent_info['slug'] : null;
		$data['visibility']    = $item->visibility;
		// A secret link is read where it is managed, never with the item.
		// The field stays for its readers; a secret link is read by the sharing route only.
		$data['sharing_token'] = '';

		// Cast Booleans to ensure JSON response has true/false instead of "1"/"0".
		$data['is_recommendation'] = ! empty( $data['is_recommendation'] ) && Free_Library_Recommendations::are_used();
		$data['is_unlisted']       = ! empty( $data['is_unlisted'] );
		$data['post_to_activity']  = ! empty( $data['post_to_activity'] );
		$data['lms_mode']          = ! empty( $data['lms_mode'] );

		// 2. Map Generic Columns (The New Standard)
		// We explicitly strip legacy keys to ensure frontend uses these
		$data['publisher']          = stripslashes( $item->publisher ?? '' );
		$data['container_title']    = stripslashes( $item->container_title ?? '' );
		$data['identifier_1']       = stripslashes( $item->identifier_1 ?? '' );
		$data['identifier_2']       = stripslashes( $item->identifier_2 ?? '' );
		$data['part_detail_1']      = stripslashes( $item->part_detail_1 ?? '' );
		$data['part_detail_2']      = stripslashes( $item->part_detail_2 ?? '' );
		$data['extent']             = stripslashes( $item->extent ?? '' );
		$data['date_display']       = stripslashes( $item->date_display ?? '' );
		$data['extra_data']         = $this->item_extra_data_for_response( $item->extra_data ?? '' );
		$data['rights']             = $this->item_rights_for_response( $item->extra_data ?? '', false );
		$projection                 = Free_Library_LMS_Projection_Classifier::classify( $data );
		$data['lms_authority_kind'] = $projection['kind'];
		$data['lms_managed']        = in_array( $projection['kind'], array( 'owned', 'ambiguous' ), true );
		$data['content_summary']    = is_array( $content_summary )
			? $content_summary
			: $this->build_content_summary( $this->canonical_projection_versions( (array) $versions ) );

		// 4. Terms
		$data['terms']      = array();
		$data['media_type'] = 'document'; // Default.
		foreach ( $terms as $term ) {
			$data['terms'][ $term['taxonomy'] ][] = array(
				'name' => $term['name'],
				'slug' => $term['slug'],
			);
			if ( 'type' === $term['taxonomy'] ) {
				$data['media_type'] = $term['media_type'];
				// Pass config if available.
				$data['type_config'] = isset( $term['type_config'] ) ? json_decode( $term['type_config'] ) : null;
			}
		}

		// 5. Versions & Files
		$data['versions']     = array();
		$data['assets']       = array();
		$data['translations'] = array();
		$data['subtitles']    = array();
		$data['transcripts']  = array();

		$can_edit = free_library_user_can_edit_item( $item );

		// Defense in depth: callers normally pre-filter public rows in SQL, but
		// this formatter is the final disclosure boundary. Never serialize an
		// unready or role-invalid source even if a query/regression passes one.
		foreach ( $versions as $ver ) {
			$role = sanitize_key( $ver['version_role'] ?? 'main' );
			if ( ! in_array( $role, array( 'main', 'dub', 'subtitle', 'transcript', 'translated_document' ), true ) ) {
				continue;
			}
			if ( 'ready' !== ( $ver['readiness_status'] ?? 'ready' ) ) {
				continue;
			}
			// A version withdrawn from readers stays ready for course history
			// and exact links, but no reader-facing payload offers it.
			if ( Free_Library_Version_Withdrawal::is_withdrawn( $ver ) ) {
				continue;
			}
			if ( ! $this->valid_media_source_value( $ver['source_value'] ?? '' ) ) {
				continue;
			}
			$ver['version_role'] = $role;
			if ( 'subtitle' === $role && ! $this->is_valid_public_subtitle_version( $ver ) ) {
				continue;
			}
			// Format for API.
			$v_out = array(
				'id'                  => (int) $ver['id'],
				'file_type'           => $ver['file_type'],
				'source_type'         => $ver['source_type'],
				'source_value'        => $this->reader_row_keeps_source_value( $ver['source_type'], (string) $item->visibility, $can_edit ) ? $ver['source_value'] : '',
				'url'                 => $this->get_source_url(
					$ver['source_type'],
					$ver['source_value'],
					(int) $ver['is_encrypted'],
					(int) $ver['id'],
					'version',
					$share_token,
					$item->visibility,
					'subtitle' === $role || ( in_array( $role, array( 'main', 'dub' ), true ) && ! empty( $ver['playback_compatible'] ) ) || self::kept_private( $ver ),
					$item
				),
				'is_encrypted'        => (bool) $ver['is_encrypted'],
				'original_filename'   => $ver['original_filename'],
				'language_code'       => $ver['language_code'],
				'variant_label'       => $ver['variant_label'],
				'version_role'        => $role,
				'is_primary'          => (bool) $ver['is_primary'],
				'timeline_group'      => ! empty( $ver['timeline_group'] ) ? $ver['timeline_group'] : 'original',
				'source_version_id'   => ! empty( $ver['source_version_id'] ) ? (int) $ver['source_version_id'] : null,
				'source_metadata'     => ! empty( $ver['source_metadata'] ) ? json_decode( $ver['source_metadata'], true ) : null,
				'readiness_status'    => ! empty( $ver['readiness_status'] ) ? $ver['readiness_status'] : 'ready',
				'playback_compatible' => ! empty( $ver['playback_compatible'] ),
				'provider_managed'    => ! empty( $ver['provider_managed'] ),
				'source_hash'         => $ver['source_hash'] ?? null,
				'edition'             => $ver['edition'] ?? null,
				'recording'           => $ver['recording'] ?? null,
			);
			// Replacement-superseded rows stay in the master versions list so
			// edit history, old direct-reader links, annotations, and TOC
			// bindings keep working. Only the canonical role buckets (which
			// drive default downloads, the reader chooser, and derived
			// primary fields) follow the successor.
			$superseded_by = $this->replacement_superseded_by( $ver );
			if ( $superseded_by > 0 ) {
				$v_out['superseded_by'] = $superseded_by;
			}

			// Add to Master List.
			$data['versions'][] = $v_out;

			if ( $superseded_by > 0 ) {
				continue;
			}

			// Bucket by Role.
			if ( 'subtitle' === $v_out['version_role'] ) {
				$data['subtitles'][] = $v_out;
			} elseif ( 'transcript' === $v_out['version_role'] ) {
				$data['transcripts'][] = $v_out;
			} elseif ( 'translated_document' === $v_out['version_role'] ) {
				$data['translations'][] = $v_out;
			} else {
				$data['assets'][] = $v_out;
			}
		}

		// 6. Authors
		$data['authors_full'] = array();
		foreach ( $authors as $auth ) {
			$formatted_author = $this->format_author( $auth );
			if ( is_wp_error( $formatted_author ) ) {
				return $formatted_author;
			}
			$data['authors_full'][] = $formatted_author;
		}

		// Recommendation attribution belongs in the public presentation
		// contract. Resolve it before the owner ID and other operational item
		// columns are removed from anonymous/non-editor responses below.
		$data['submitter'] = ! empty( $data['is_recommendation'] ) && 'community' === Free_Library_Recommendations::kind( $item )
			? $this->format_public_submitter( (int) ( $data['author_id'] ?? 0 ) )
			: null;
		$data              = Free_Library_Recommendations::project( $data, $item );
		// Somebody who came by a share link and is not logged in reads no member's name.
		if ( ! empty( $data['submitter'] ) && Free_Library_Share_Link_Token::is_link( $share_token ) && ! is_user_logged_in() ) {
			$data['submitter'] = null;
		}

		// 7. Structure (Strict Separation)
		$data['structure']  = array();
		$data['auxiliary']  = array();
		$content_read       = Free_Library_Policy_Service::decide_item_content_read( $item, $share_token );
		$can_access_content = ! empty( $content_read['allowed'] );

		foreach ( $related_materials as $rel ) {
			$archetype = isset( $rel->archetype ) ? $rel->archetype : 'singular';
			if ( Free_Library_Type_Registry::is_container( $archetype ) || 'unit' === $archetype ) {
				$data['structure'][] = $rel;
			} elseif ( $can_access_content ) {
				$data['auxiliary'][] = $rel;
			}
		}

		// IMPORTANT: We do NOT send 'related_materials' mixed array anymore.
		// Frontend must merge structure+auxiliary if it needs a flat list.
		$data['references'] = $references;

		// 8. Computed Fields
		$data['library_permalink'] = free_library_get_item_permalink( $item->slug );
		$data['permalink']         = function_exists( 'free_library_get_item_public_url' )
			? free_library_get_item_public_url( $data )
			: $data['library_permalink'];
		$data['thumbnail_image']   = $this->thumbnail_image_data( $item, 'medium', '(max-width: 640px) 100vw, (max-width: 1024px) 50vw, 192px' );
		if ( $this->cover_needs_token( $item, $data['thumbnail_image'], $share_token ) ) {
			$data['thumbnail_image']['src'] = free_library_get_item_cover_url( $item, 'thumbnail', $share_token );
		}
		$data['thumbnail_url'] = $data['thumbnail_image']['src'] ?? $this->get_thumbnail_url( $item );
		if ( 'private' === $item->visibility && ( ! empty( $item->og_image_path ) || ! empty( $item->thumbnail_path ) ) ) {
			$data['cover_url'] = free_library_get_item_cover_url( $item, ! empty( $item->og_image_path ) ? 'og' : 'thumbnail', $share_token );
		} else {
			$data['cover_url'] = $this->get_cover_url( $item );
			if ( ! $data['cover_url'] && '' !== (string) $share_token ) {
				$data['cover_url'] = free_library_get_item_cover_url( $item, ! empty( $item->og_image_path ) ? 'og' : 'thumbnail', $share_token );
			}
		}

		// One-release compatibility fields are derived only from a valid ready
		// main/dub source. Timed text and translated documents can never become
		// the item's video/download source, and a video item requires an actual
		// playable source rather than merely a file-shaped record.
		$localization_service = new Free_Library_Localization_Service();
		$download_assets      = array_values(
			array_filter(
				$data['assets'],
				function ( $asset ) use ( $item, $can_edit ) {
					// A withheld locator was checked before it was withheld.
					$source_reference_is_valid = $this->valid_media_source_value( $asset['source_value'] ?? '' )
					|| ! $this->reader_row_keeps_source_value( $asset['source_type'] ?? '', (string) $item->visibility, $can_edit );
					if ( ! in_array( $asset['version_role'] ?? '', array( 'main', 'dub' ), true )
					|| 'ready' !== ( $asset['readiness_status'] ?? '' )
					|| ! $source_reference_is_valid
					|| ! $this->valid_media_source_value( $asset['url'] ?? '' ) ) {
						return false;
					}
					if ( 'youtube' === ( $asset['source_type'] ?? '' ) && ! preg_match( '/^[A-Za-z0-9_-]{11}$/', (string) $asset['source_value'] ) ) {
						return false;
					}
					return true;
				}
			)
		);
		usort(
			$download_assets,
			static function ( $a, $b ) {
				$priority = (int) ! empty( $b['is_primary'] ) <=> (int) ! empty( $a['is_primary'] );
				return 0 !== $priority ? $priority : ( (int) $a['id'] <=> (int) $b['id'] );
			}
		);
		$playback_assets           = 'video' === ( $data['media_type'] ?? '' )
			? array_values( array_filter( $download_assets, array( $localization_service, 'is_playable_version' ) ) )
			: $download_assets;
		$primary_download          = $download_assets[0] ?? null;
		$primary_asset             = $playback_assets[0] ?? null;
		$data['source_url']        = $primary_asset['url'] ?? null;
		$data['download_url']      = $primary_download['url'] ?? null;
		$data['source_type']       = $primary_asset['source_type'] ?? null;
		$data['source_value']      = $primary_asset['source_value'] ?? null;
		$data['is_encrypted']      = $primary_asset ? (bool) $primary_asset['is_encrypted'] : false;
		$data['original_filename'] = $primary_asset['original_filename'] ?? null;
		$data['youtube_id']        = $primary_asset && 'youtube' === $primary_asset['source_type']
			? $primary_asset['source_value']
			: null;

		$compatibility_subtitle        = $data['subtitles'][0] ?? null;
		$data['subtitle_source_type']  = $compatibility_subtitle['source_type'] ?? null;
		$data['subtitle_source_value'] = $compatibility_subtitle['source_value'] ?? null;
		$data['subtitle_language']     = $compatibility_subtitle['language_code'] ?? null;
		$data['subtitle_filename']     = $compatibility_subtitle['original_filename'] ?? null;

		$data['can_edit']     = $can_edit;
		// Deletion reuses the edit authority, which is its exact delegate.
		$data['can_delete']   = $can_edit;
		$data['can_share']    = free_library_user_can_share_item( $item );
		$data['capabilities'] = array(
			'edit'         => $data['can_edit'],
			'delete'       => $data['can_delete'],
			'share'        => $data['can_share'],
			'read_content' => (bool) $can_access_content,
		);
		if ( class_exists( 'Free_Library_Highlight_Service' ) ) {
			$data = Free_Library_Highlight_Service::decorate_item_response( $data, $item, $terms );
		}

		// LMS ownership is operational metadata, not public attribution. Public
		// contributor identities are represented exclusively by `authors`.
		$projection = Free_Library_LMS_Projection_Classifier::classify( $data );
		if ( in_array( $projection['kind'], array( 'owned', 'ambiguous' ), true ) ) {
			unset( $data['author_id'] );
		}

		// Sibling Translations. Only one item's detail read lists them; list
		// cards never show them, so a list read skips the per-item census. One
		// item's detail read adds the items linked by translation_of edges, but
		// only for a reader who may see the item without the share token: the
		// bibliography's own rule, so a token holder of a private translation
		// does not learn what it translates. Without a token the reader was
		// admitted on canonical access already, so no second check runs.
		$data['sibling_translations'] = array();
		if ( $include_relatives ) {
			$with_relations = true;
			if ( is_string( $share_token ) && '' !== $share_token ) {
				$canonical_view = Free_Library_Policy_Service::decide_item_metadata_view( $item );
				if ( 'legacy_item_metadata_unavailable' === ( $canonical_view['reason']['code'] ?? '' ) ) {
					return $this->catalogue_unavailable();
				}
				$with_relations = ! empty( $canonical_view['allowed'] );
			}
			$relative_ids = Free_Library_Bibliography_Service::translation_relative_ids(
				(int) $item->id,
				is_string( $item->translation_group_id ?? null ) ? $item->translation_group_id : '',
				$with_relations
			);
			if ( is_wp_error( $relative_ids ) ) {
				return $this->catalogue_unavailable();
			}
			if ( array() !== $relative_ids ) {
				global $wpdb;
				$items_table = Free_Library_Database::instance()->get_table_name( 'items' );
				$siblings    = $wpdb->get_results(
					$wpdb->prepare(
						'SELECT * FROM %i WHERE id IN (' . implode( ',', array_fill( 0, count( $relative_ids ), '%d' ) ) . ") AND status = 'publish' ORDER BY id ASC",
						array_merge( array( $items_table ), $relative_ids )
					)
				);
				if ( ! is_array( $siblings ) || ! empty( $wpdb->last_error ) ) {
					return $this->catalogue_unavailable();
				}
				// Keep the census order: group members first, then edge relatives.
				$position = array_flip( $relative_ids );
				usort(
					$siblings,
					static fn( $a, $b ): int => ( $position[ (int) $a->id ] ?? PHP_INT_MAX ) <=> ( $position[ (int) $b->id ] ?? PHP_INT_MAX )
				);
				foreach ( $siblings as $sibling ) {
					$metadata_view = Free_Library_Policy_Service::decide_item_metadata_view( $sibling, $share_token );
					if ( 'legacy_item_metadata_unavailable' === ( $metadata_view['reason']['code'] ?? '' ) ) {
						return $this->catalogue_unavailable();
					}
					if ( empty( $metadata_view['allowed'] ) ) {
						continue;
					}

					$code = free_library_normalize_language_code( $sibling->language_code ?? null, 'und' );
					if ( null === $language_labels ) {
						$language_labels = free_library_get_languages();
					}
					$data['sibling_translations'][] = array(
						'id'             => (int) $sibling->id,
						'slug'           => $sibling->slug,
						'title'          => stripslashes( $sibling->title ),
						'language_code'  => $code,
						'language_label' => free_library_get_language_label( $code, $language_labels ),
						'permalink'      => free_library_get_item_permalink( $sibling->slug ),
					);
				}
			}
		}

		// Normalize Main Item Language.
		$data['language_code'] = free_library_normalize_language_code( $item->language_code ?? null, 'und' );
		if ( null === $language_labels ) {
			$language_labels = free_library_get_languages();
		}
		$data['language_label'] = free_library_get_language_label( $data['language_code'], $language_labels );

		// Normalize File Version Languages.
		foreach ( $data['versions'] as &$ver ) {
			if ( ! empty( $ver['language_code'] ) ) {
				$ver['language_label'] = free_library_get_language_label( $ver['language_code'], $language_labels );
			}
		}

		if ( null === $localization_batch ) {
			$localization_batch = $this->prepare_localization_batch( array( $data['id'] ), $requested_language );
			if ( is_wp_error( $localization_batch ) ) {
				return $localization_batch;
			}
		}
		$data = $this->apply_localization_batch( $data, $localization_batch );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$data['resource_languages'] = $this->project_resource_languages( $item, $language_versions ?? $versions, $localization_batch['variant_enabled'] );

		// Decode legacy entities before the final allow-list pass. Decoding
		// after wp_kses_post would turn encoded markup back into executable HTML
		// immediately before the React dangerouslySetInnerHTML callsites.
		$data['title']       = wp_strip_all_tags( html_entity_decode( stripslashes( (string) ( $data['title'] ?? '' ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		$decoded_description = html_entity_decode( stripslashes( (string) ( $data['description'] ?? '' ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$data['description'] = wpautop( wp_kses_post( $decoded_description ) );
		$data['item_author'] = wp_strip_all_tags( html_entity_decode( stripslashes( (string) ( $data['item_author'] ?? '' ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );

		unset( $data['thumbnail_id'], $data['thumbnail_gdrive_id'], $data['og_thumbnail_id'] );

		return $this->prepare_public_item_response( $data );
	}

	/**
	 * Whether an item's stored files go through the download route because only members may read them.
	 *
	 * The route checks the reader on each request, while a direct Drive or uploads address works for
	 * anyone who has it. Course-owned items keep their delivery: the route re-checks their course
	 * access as the requesting tab, which sends no REST nonce, so a routed link would always fail.
	 *
	 * @param object|array<string,mixed>|null $item Item row the file belongs to.
	 * @return bool
	 */
	private function routes_members_only_file( $item ): bool {
		if ( null === $item || 'public' === Free_Library_Policy_Service::resource_content_access( $item ) ) {
			return false;
		}
		$projection = Free_Library_LMS_Projection_Classifier::classify( $item );
		return ! in_array( $projection['kind'], array( 'owned', 'ambiguous' ), true );
	}

	/**
	 * Resolve the existing source-specific URL or delivery result for an item/version reference.
	 *
	 * Source values and helper/provider results remain unrefined; the URL source branch returns its input value directly.
	 *
	 * @param mixed            $type Raw source-type selector.
	 * @param mixed            $value Raw source value supplied by the selected row.
	 * @param mixed            $is_encrypted Encryption marker used by the existing delivery decision.
	 * @param mixed            $id Item or version selector used for a delivery URL.
	 * @param 'item'|'version' $entity_type Delivery entity kind supplied by internal callers.
	 * @param mixed            $share_token Request-local bearer used by the existing content check.
	 * @param mixed            $visibility Raw item visibility value.
	 * @param bool             $force_delivery Whether the existing caller requires a delivery URL.
	 * @param object|null      $item Opaque item row used for the existing content check, when supplied.
	 * @return mixed Existing source URL, helper/provider result, or null.
	 */
	private function get_source_url( $type, $value, $is_encrypted = 0, $id = 0, $entity_type = 'item', $share_token = '', $visibility = 'public', $force_delivery = false, $item = null ) {
		$delegated         = class_exists( 'Free_Library_OAuth_Context' ) && null !== Free_Library_OAuth_Context::current();
		$requires_delivery = $delegated || $force_delivery || free_library_uploads_are_closed() || 'private' === $visibility || $is_encrypted || ( 'local_file' === $type && Free_Library_Local_Storage::is_protected_reference( $value ) )
			// A linked file has no address of its own.
			|| 'source_object' === $type
			|| $this->routes_members_only_file( $item );
		$delivery_url      = '';
		if ( $id > 0 ) {
			$query = array( 'inline' => 1 );
			// A capability is only issued for the branches that can return the
			// delivery URL; url and YouTube sources discard it.
			$uses_delivery = $requires_delivery && in_array( $type, array( 'media_library_id', 'local_file', 'google_drive', 'source_object' ), true );
			if ( $uses_delivery && $item && class_exists( 'Free_Library_Media_Capability' ) ) {
				$memo_key = (int) ( $item->id ?? 0 ) . ':' . ( is_string( $share_token ) ? $share_token : '' );
				if ( ! array_key_exists( $memo_key, $this->content_reads ) ) {
					$this->content_reads[ $memo_key ] = Free_Library_Policy_Service::decide_item_content_read( $item, $share_token );
				}
				$content_read = $this->content_reads[ $memo_key ];
				if ( ! empty( $content_read['allowed'] ) ) {
					$capability = Free_Library_Media_Capability::issue( $item, 'download', $entity_type, $id, 0, null, $share_token );
					if ( $capability ) {
						$query['media_cap'] = $capability;
					}
				}
			}
			$delivery_url = add_query_arg( $query, rest_url( "free-library/v1/downloads/{$entity_type}/{$id}" ) );
			if ( $delegated && ! isset( $query['media_cap'] ) && in_array( $type, array( 'media_library_id', 'local_file', 'google_drive', 'source_object' ), true ) ) {
				return null;
			}
		}

		if ( 'media_library_id' === $type ) {
			return $requires_delivery && $delivery_url ? $delivery_url : wp_get_attachment_url( (int) $value );
		} elseif ( 'local_file' === $type ) {
			return $requires_delivery ? $delivery_url : free_library_get_local_file_url( $value );
		} elseif ( 'source_object' === $type ) {
			return $delivery_url ? $delivery_url : null;
		} elseif ( 'google_drive' === $type ) {
			if ( $requires_delivery && $delivery_url ) {
				return $delivery_url;
			}
			return 'https://drive.google.com/uc?export=download&id=' . $value;
		} elseif ( 'url' === $type ) {
			return $value;
		} elseif ( 'youtube' === $type ) {
			return $this->valid_media_source_value( $value ) ? 'https://www.youtube.com/watch?v=' . rawurlencode( $value ) : null;
		}
		return null;
	}

	/**
	 * Whether a file in Google Drive has no address anybody can open: a copy
	 * from a source is private there, so only the Library hands it out.
	 *
	 * @param array<string,mixed> $version Version row.
	 */
	private static function kept_private( array $version ): bool {
		$metadata = json_decode( (string) ( $version['source_metadata'] ?? '' ), true );
		return is_array( $metadata ) && true === ( $metadata['library_private'] ?? false );
	}

	/**
	 * Whether a reader-facing file row keeps its stored source value.
	 *
	 * Readers reach a file through the row's `url`. A YouTube id is provider
	 * metadata the player needs, and an outside link is already the row's
	 * address, so both stay (a private item keeps only the YouTube id).
	 * Storage locators (Google Drive ids, file paths, media attachment ids)
	 * stay only for someone who can edit the item, who also reads them in the
	 * edit context.
	 *
	 * @param mixed  $source_type Row source type.
	 * @param string $visibility  Item visibility.
	 * @param bool   $can_edit    Whether the current user may edit the item.
	 * @return bool
	 */
	private function reader_row_keeps_source_value( $source_type, string $visibility, bool $can_edit ): bool {
		if ( 'youtube' === $source_type ) {
			return true;
		}
		if ( 'private' === $visibility ) {
			return false;
		}
		return 'url' === $source_type || $can_edit;
	}

	/**
	 * Check a raw source value for blank and sentinel values.
	 *
	 * Scalars are string-cast and trimmed. Empty values and case-insensitive
	 * `0`, `null`, and `undefined` are rejected; this does not validate a URL
	 * or provider-specific identifier.
	 *
	 * @param mixed $value Raw media source value.
	 * @return bool Whether the value is nonblank and not a sentinel.
	 */
	private function valid_media_source_value( $value ) {
		if ( ! is_scalar( $value ) ) {
			return false;
		}
		$value = trim( (string) $value );
		return '' !== $value && ! in_array( strtolower( $value ), array( '0', 'null', 'undefined' ), true );
	}

	/**
	 * Derive path-free media hints from candidate version rows.
	 *
	 * The input is cast to an array, and only array members contribute.
	 * Missing role and readiness fields use the existing `main` and `ready`
	 * defaults. A usable source sets `downloadable`; existing ID, format,
	 * YouTube, and video checks independently set the other hints.
	 *
	 * @param mixed $versions Raw version collection cast to an array.
	 * @return array{readable:bool,watchable:bool,downloadable:bool} Media capability hints.
	 */
	private function build_content_summary( $versions ) {
		$summary = array(
			'readable'     => false,
			'watchable'    => false,
			'downloadable' => false,
		);

		foreach ( (array) $versions as $version ) {
			if ( ! is_array( $version ) ) {
				continue;
			}

			$role = sanitize_key( $version['version_role'] ?? 'main' );
			if ( ! in_array( $role, array( 'main', 'dub' ), true ) ) {
				continue;
			}
			if ( 'ready' !== ( $version['readiness_status'] ?? 'ready' ) ) {
				continue;
			}
			if ( ! $this->valid_media_source_value( $version['source_value'] ?? '' ) ) {
				continue;
			}

			$summary['downloadable'] = true;
			$source_type             = (string) ( $version['source_type'] ?? '' );
			$format_text             = strtolower(
				(string) ( $version['file_type'] ?? '' )
				. (string) ( $version['original_filename'] ?? '' )
			);

			if (
				(int) ( $version['id'] ?? 0 ) > 0
				&& ! in_array( $source_type, array( 'url', 'youtube' ), true )
				&& ( false !== strpos( $format_text, 'pdf' ) || false !== strpos( $format_text, 'epub' ) || '' !== free_library_reader_format_for_version( $version ) )
			) {
				$summary['readable'] = true;
			}

			if (
				( 'youtube' === $source_type && 1 === preg_match( '/^[A-Za-z0-9_-]{11}$/', (string) $version['source_value'] ) )
				|| false !== strpos( $format_text, 'mp4' )
				|| false !== strpos( $format_text, 'video' )
			) {
				$summary['watchable'] = true;
			}
		}

		return $summary;
	}

	/**
	 * Check the current public subtitle row admission rules.
	 *
	 * Readiness defaults to `ready`. The source type must be `local_file`,
	 * `media_library_id`, or `google_drive`, and the source value must pass
	 * the shared sentinel check. The lowercased file type must be `vtt` or
	 * `text/vtt`, or the filename must end in `.vtt` case-insensitively.
	 *
	 * @param array<array-key,mixed> $version Raw subtitle-version fields.
	 * @return bool Whether the row meets the public subtitle checks.
	 */
	private function is_valid_public_subtitle_version( array $version ) {
		if ( 'ready' !== ( $version['readiness_status'] ?? 'ready' ) ) {
			return false;
		}
		if ( ! in_array( $version['source_type'] ?? '', array( 'local_file', 'media_library_id', 'google_drive' ), true ) ) {
			return false;
		}
		if ( ! $this->valid_media_source_value( $version['source_value'] ?? '' ) ) {
			return false;
		}
		$file_type = strtolower( (string) ( $version['file_type'] ?? '' ) );
		$filename  = (string) ( $version['original_filename'] ?? '' );
		return in_array( $file_type, array( 'vtt', 'text/vtt' ), true ) || (bool) preg_match( '/\.vtt$/i', $filename );
	}

	/**
	 * Read a positive PDF or EPUB replacement successor for canonical projections.
	 *
	 * Direct readers, annotations, TOC bindings and complete edit history retain
	 * their existing version identities and separate admission checks.
	 *
	 * @param mixed $version Raw version value; absent metadata has no successor.
	 * @return int Positive successor ID, or zero when neither marker supplies one.
	 */
	private function replacement_superseded_by( $version ) {
		$meta = is_array( $version ) ? ( $version['source_metadata'] ?? null ) : ( $version->source_metadata ?? null );
		if ( is_string( $meta ) && '' !== trim( $meta ) ) {
			$decoded = json_decode( $meta, true );
			$meta    = is_array( $decoded ) ? $decoded : null;
		}
		if ( ! is_array( $meta ) ) {
			return 0;
		}
		foreach ( array( 'pdf_replacement', 'epub_replacement' ) as $key ) {
			if ( ! isset( $meta[ $key ] ) || ! is_array( $meta[ $key ] ) ) {
				continue;
			}
			$successor = max( 0, (int) ( $meta[ $key ]['replaced_by'] ?? 0 ) );
			if ( $successor > 0 ) {
				return $successor;
			}
		}
		return 0;
	}

	/**
	 * Exclude rows whose PDF or EPUB replacement marker casts to a positive successor,
	 * and rows withdrawn from readers.
	 *
	 * Row fields and values stay untouched; the outer result is reindexed in
	 * encounter order. This filter does not validate a complete row schema.
	 *
	 * @template TVersion
	 * @param array<array-key,TVersion> $versions Raw version rows.
	 * @return list<TVersion> Retained original rows.
	 */
	private function canonical_projection_versions( $versions ) {
		$kept = array();
		foreach ( (array) $versions as $version ) {
			if ( 0 !== $this->replacement_superseded_by( $version ) || Free_Library_Version_Withdrawal::is_withdrawn( $version ) ) {
				continue;
			}
			$kept[] = $version;
		}
		return $kept;
	}

	/**
	 * Resolve the current thumbnail source through the existing thumbnail helper.
	 *
	 * @param object $item Opaque item row passed to the thumbnail helper.
	 * @return mixed Thumbnail source value returned by the helper, or null when no source is available.
	 */
	private function get_thumbnail_url( $item ) {
		$thumbnail_image = $this->thumbnail_image_data( $item );
		if ( ! empty( $thumbnail_image['src'] ) ) {
			return $thumbnail_image['src'];
		}
		return null;
	}

	/**
	 * Resolve the current cover source through the existing cover helper.
	 *
	 * @param object $item Opaque item row passed to the cover helper.
	 * @return mixed Cover source value returned by the helper, or null when neither cover field is present.
	 */
	private function get_cover_url( $item ) {
		if ( ! empty( $item->og_image_path ) ) {
			return free_library_get_item_cover_url( $item, 'og' );
		}
		if ( ! empty( $item->thumbnail_path ) ) {
			return free_library_get_item_cover_url( $item, 'thumbnail' );
		}
		return null;
	}

	/**
	 * Apply the existing author-field removal, provider enrichment, and role-dependent projection.
	 *
	 * @param mixed $auth_rel Raw author relationship row; the current implementation casts it to an array.
	 * @return array<array-key,mixed>|WP_Error Author fields retained by the current editor/public projection or finite unavailability.
	 */
	private function format_author( $auth_rel ) {
		$a = (array) $auth_rel;
		// Preserve the relationship role before applying the public allowlist.
		$a['role']      = sanitize_key( $a['author_role'] ?? $a['role'] ?? 'author' );
		$a['is_editor'] = 'editor' === $a['role'];

		// 1. Basic Name & Link
		$a['display_name'] = ! empty( $a['display_name'] ) ? stripslashes( $a['display_name'] ) : ( ! empty( $a['name'] ) ? stripslashes( $a['name'] ) : '' );
		$a['permalink']    = ! empty( $a['slug'] ) ? free_library_get_author_permalink( $a['slug'] ) : '';

		// 2. Default Bio from DB (sanitize)
		$a['bio'] = ! empty( $a['bio'] ) ? wpautop( wp_kses_post( stripslashes( $a['bio'] ) ) ) : '';

		// 3. Initialize Photo URL
		$a['photo_url'] = '';

		// 4. Resolve Context Flags
		$override_photo  = ! empty( $a['override_photo'] );
		$override_bio    = ! empty( $a['override_bio'] );
		$is_network      = isset( $a['author_type'] ) && 'network' === $a['author_type'];
		$network_user_id = ! empty( $a['network_user_id'] ) ? (int) $a['network_user_id'] : 0;

		// 5. The host User Resolution (BuddyPress Integration)
		if ( $is_network && $network_user_id > 0 ) {
			// Resolve Bio from BP/WP if not overridden.
			if ( ! $override_bio ) {
				$bp_bio        = '';
				$bp_bio_hidden = false;
				// Try the optional BuddyPress xProfile provider. Preserve the
				// legacy host-check-before-option order; the adapter owns
				// host presence while the caller owns configuration and the
				// WP fallback.
				if ( Free_Library_Creator_Presentation_Adapter::profile_field_provider_available() ) {
					$bio_field_name = get_option( 'free_library_bp_bio_field_name', 'Bio' );
					if ( ! empty( $bio_field_name ) ) {
						if ( ! Free_Library_Creator_Presentation_Adapter::profile_field_is_visible( $network_user_id, $bio_field_name ) ) {
							$bp_bio_hidden = true;
						} else {
							$bp_bio = Free_Library_Creator_Presentation_Adapter::profile_field_value(
								$network_user_id,
								$bio_field_name
							);
						}
					}
				}
				// Fallback to WP User description.
				if ( ! $bp_bio_hidden && empty( $bp_bio ) ) {
					$bp_bio_hidden = ! Free_Library_Creator_Presentation_Adapter::wordpress_biography_is_visible( $network_user_id );
					$bp_bio        = $bp_bio_hidden ? '' : get_the_author_meta( 'description', $network_user_id );
				}

				if ( $bp_bio_hidden ) {
					$a['bio'] = '';
				} elseif ( ! empty( $bp_bio ) ) {
					if ( ! Free_Library_Author_Response_Projection::biography_value_is_supported( $bp_bio ) ) {
						return $this->catalogue_unavailable();
					}
					$a['bio'] = wpautop( wp_kses_post( $bp_bio ) );
				}
			}

			// Resolve Avatar from BP if not overridden.
			if ( ! $override_photo ) {
				$a['photo_url'] = Free_Library_Author_Response_Projection::avatar_value( Free_Library_Creator_Presentation_Adapter::full_avatar_url( $network_user_id ) );
			}
		}

		// 6. Custom/Override Photo Resolution (Takes precedence if set)
		// Applies if type is 'custom' OR if 'override_photo' is checked for a host user
		if ( ( 'custom' === $a['author_type'] ) || $override_photo ) {
			if ( ! empty( $a['photo_path'] ) ) {
				$a['photo_url'] = free_library_get_local_file_url( $a['photo_path'] );
			}
		}

		if ( free_library_is_editor_or_admin() ) {
			return Free_Library_Author_Response_Projection::item_contributor( $a );
		}

		// A public work needs enough contributor data to render attribution,
		// a profile link, an image, and structured data. Database/media IDs,
		// host account IDs, storage paths, editor overrides, life dates,
		// and timestamps remain part of the edit-context author contract.
		$public_fields = array(
			'id',
			'slug',
			'name',
			'display_name',
			'entity_type',
			'bio',
			'photo_url',
			'permalink',
			'role',
			'is_editor',
		);

		return array_intersect_key( $a, array_fill_keys( $public_fields, true ) );
	}

	/**
	 * Resolve the current public submitter fields for a recommendation.
	 *
	 * Provider-produced avatar and profile values remain unrefined.
	 *
	 * @param int $user_id WordPress user ID supplied by the item projection.
	 * @return array<string,mixed>|null Submitter fields, or null when no user is available.
	 */
	private function format_public_submitter( $user_id ) {
		if ( $user_id <= 0 ) {
			return null;
		}

		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return null;
		}

		$avatar = get_avatar_url( $user_id );
		$avatar = Free_Library_Directory_Adapter::preferred_avatar_url( $user_id, $avatar );

		$profile_url = Free_Library_Directory_Adapter::preferred_profile_url( $user_id );

		return array(
			'id'          => $user_id,
			'name'        => $user->display_name,
			'avatar_url'  => $avatar,
			'profile_url' => $profile_url,
		);
	}

	/**
	 * Apply the current field-removal rules after caller-owned access decisions.
	 *
	 * Editors receive the input unchanged, unless somebody lent them the item. Other viewers lose the listed
	 * edit/storage fields, internal metadata and selected nested credentials.
	 * Unlisted fields remain; this is not a general public-field allowlist.
	 *
	 * @param array<array-key,mixed> $data Candidate item response fields.
	 * @return array<array-key,mixed> Unchanged editor data or filtered public data.
	 */
	private function prepare_public_item_response( array $data ) {
		if ( free_library_is_editor_or_admin() && ! Free_Library_Own_Works::is_anothers( $data ) ) {
			return $data;
		}

		foreach ( array(
			'author_id',
			'sharing_token',
			'thumbnail_id',
			'thumbnail_gdrive_id',
			'thumbnail_path',
			'og_thumbnail_id',
			'og_image_path',
			'translation_group_id',
			'content_revision',
			'source_hash',
			'localization_source_hash',
			'edit_status',
			'localizations',
			'post_to_activity',
			'youtube_privacy',
			'lms_authority_kind',
			'lms_managed',
		) as $field ) {
			unset( $data[ $field ] );
		}

		if ( isset( $data['extra_data'] ) && is_array( $data['extra_data'] ) ) {
			foreach ( array_keys( $data['extra_data'] ) as $key ) {
				$normalized = sanitize_key( (string) $key );
				if (
					0 === strpos( $normalized, 'lms_' )
					|| in_array( $normalized, array( 'source_edit_url', 'managed_by', 'projection_revision', 'file_operation_receipts_v1', 'issue_request' ), true )
				) {
					unset( $data['extra_data'][ $key ] );
				}
			}
		}

		foreach ( array( 'versions', 'assets', 'translations', 'subtitles', 'transcripts', 'media_tracks' ) as $bucket ) {
			if ( ! isset( $data[ $bucket ] ) || ! is_array( $data[ $bucket ] ) ) {
				continue;
			}
			$data[ $bucket ] = $this->scrub_nested_public_payload( $data[ $bucket ] );
		}
		foreach ( array( 'structure', 'auxiliary', 'references' ) as $bucket ) {
			if ( ! isset( $data[ $bucket ] ) ) {
				continue;
			}
			$data[ $bucket ] = $this->scrub_nested_public_payload( $data[ $bucket ] );
		}

		return $data;
	}

	/**
	 * Normalize raw item metadata into an array for response assembly.
	 *
	 * Array input is retained as the starting map; other nonempty input is
	 * string-cast and JSON-decoded associatively. Non-array results become
	 * empty arrays. The internal `periodical_cover_collage_v1`,
	 * `file_operation_receipts_v1`, and
	 * `Free_Library_Recommendations::META_KEY` are then removed.
	 *
	 * @param mixed $raw Raw item `extra_data` value.
	 * @return array<array-key,mixed> Metadata array after internal-key removal.
	 */
	private function item_extra_data_for_response( $raw ) {
		$extra_data = is_array( $raw ) ? $raw : ( ! empty( $raw ) ? json_decode( (string) $raw, true ) : array() );
		if ( ! is_array( $extra_data ) ) {
			$extra_data = array();
		}
		// Generated-cover ownership includes storage references and source
		// hashes. It belongs in neither root nor recursively nested DTOs.
		// Command journals (bounded file-operation idempotency receipts) are
		// likewise internal and never part of any item DTO.
		unset( $extra_data['periodical_cover_collage_v1'] );
		unset( $extra_data['file_operation_receipts_v1'] );
		unset( $extra_data['issue_request'] );
		unset( $extra_data[ Free_Library_Recommendations::META_KEY ] );
		// Shown as `rights`, so that who recorded it stays with the editors.
		unset( $extra_data['rights'] );
		return $extra_data;
	}

	/**
	 * The item's statement of rights, or null.
	 *
	 * @param mixed $raw      Raw item `extra_data` value.
	 * @param bool  $recorded Whether to say who recorded it, for those who edit.
	 * @return array<string,mixed>|null
	 */
	private function item_rights_for_response( $raw, bool $recorded ): ?array {
		$rights = class_exists( 'Free_Library_Bibliography_Service' ) ? Free_Library_Bibliography_Service::rights_from_extra( $raw ) : null;
		if ( null !== $rights && ! $recorded ) {
			unset( $rights['recorded'] );
		}
		return $rights;
	}

	/**
	 * Withhold the listed delivery fields after LMS content access is unavailable.
	 *
	 * Media buckets become empty; metadata and LMS diagnostics remain.
	 * Nested or unlisted fields are not validated by this helper.
	 *
	 * @param array<array-key,mixed> $data Item response fields.
	 * @return array<array-key,mixed> Response after the finite delivery-field removal.
	 */
	private function redact_lms_unavailable_delivery_material( array $data ) {
		$data['capabilities']['read_content'] = false;

		foreach ( array( 'versions', 'assets', 'translations', 'subtitles', 'transcripts', 'media_tracks' ) as $bucket ) {
			$data[ $bucket ] = array();
		}

		foreach ( array(
			'source_url',
			'download_url',
			'source_type',
			'source_value',
			'source_metadata',
			'is_encrypted',
			'original_filename',
			'youtube_id',
			'subtitle_source_type',
			'subtitle_source_value',
			'subtitle_language',
			'subtitle_filename',
			'thumbnail_image',
			'thumbnail_url',
			'cover_url',
			'thumbnail_id',
			'thumbnail_gdrive_id',
			'thumbnail_path',
			'og_thumbnail_id',
			'og_image_path',
			'sharing_token',
		) as $field ) {
			unset( $data[ $field ] );
		}

		return $data;
	}

	/**
	 * Remove the listed credential, storage and ownership keys recursively.
	 *
	 * Objects become arrays; other non-array values pass through. Unlisted
	 * keys remain, so callers still own authorization and response projection.
	 *
	 * @param mixed $value Raw nested payload value.
	 * @return mixed Filtered array, converted object array, or unchanged value.
	 */
	private function scrub_nested_public_payload( $value ) {
		if ( is_object( $value ) ) {
			$value = (array) $value;
		}
		if ( ! is_array( $value ) ) {
			return $value;
		}

		$is_item_row       = array_key_exists( 'type_config', $value ) || array_key_exists( 'archetype', $value ) || array_key_exists( 'type_slug', $value );
		$public_extra_data = $is_item_row
			? $this->project_nested_public_extra_data( $value['type_config'] ?? null, $value['extra_data'] ?? null )
			: null;

		$value = $this->scrub_nested_values( $value );
		if ( $is_item_row ) {
			// Projected values are scrubbed too: a public field may itself be
			// an array carrying a credential or storage key. They are not item
			// rows, so no second public projection runs on them.
			$value['extra_data'] = is_array( $public_extra_data ) ? $this->scrub_nested_values( $public_extra_data, false ) : array();
		}
		return $value;
	}

	/**
	 * Remove the listed keys from an arbitrary nested value.
	 *
	 * @param mixed $value Raw nested value.
	 * @param bool  $reenter_item_rows Whether nested item rows keep their public projection.
	 * @return mixed Filtered array, converted object array, or unchanged value.
	 */
	private function scrub_nested_values( $value, bool $reenter_item_rows = true ) {
		if ( is_object( $value ) ) {
			$value = (array) $value;
		}
		if ( ! is_array( $value ) ) {
			return $value;
		}
		foreach ( array(
			'sharing_token',
			'author_id',
			'thumbnail_id',
			'thumbnail_gdrive_id',
			'thumbnail_path',
			'og_thumbnail_id',
			'og_image_path',
			'translation_group_id',
			'content_revision',
			'source_hash',
			'localization_source_hash',
			'source_metadata',
			'provider_managed',
			'extra_data',
		) as $field ) {
			unset( $value[ $field ] );
		}
		foreach ( $value as $key => $child ) {
			if ( is_array( $child ) || is_object( $child ) ) {
				$value[ $key ] = $reenter_item_rows
					? $this->scrub_nested_public_payload( $child )
					: $this->scrub_nested_values( $child, false );
			}
		}
		return $value;
	}

	/**
	 * Select only public show-in-parent custom fields from a nested item row.
	 *
	 * @param mixed $type_config Nested item type configuration.
	 * @param mixed $extra_data Nested item metadata before public scrubbing.
	 * @return array<string,mixed> Associative public custom-field projection.
	 */
	private function project_nested_public_extra_data( $type_config, $extra_data ): array {
		if ( is_string( $type_config ) && '' !== $type_config ) {
			$type_config = json_decode( $type_config, true );
		} elseif ( is_object( $type_config ) ) {
			$type_config = json_decode( (string) wp_json_encode( $type_config ), true );
		}
		if ( ! is_array( $type_config ) || ! isset( $type_config['custom_fields'] ) || ! is_array( $type_config['custom_fields'] ) ) {
			return array();
		}
		if ( is_string( $extra_data ) && '' !== $extra_data ) {
			$extra_data = json_decode( $extra_data, true );
		} elseif ( is_object( $extra_data ) ) {
			$extra_data = json_decode( (string) wp_json_encode( $extra_data ), true );
		}
		if ( ! is_array( $extra_data ) ) {
			return array();
		}

		$projected = array();
		foreach ( $type_config['custom_fields'] as $field ) {
			if ( is_object( $field ) ) {
				$field = (array) $field;
			}
			if ( ! is_array( $field ) || ! is_string( $field['key'] ?? null ) || '' === $field['key'] ) {
				continue;
			}
			if ( array_key_exists( 'is_public', $field ) && false === $field['is_public'] ) {
				continue;
			}
			if ( ! in_array( $field['show_in_parent'] ?? null, array( 'primary', 'secondary' ), true ) ) {
				continue;
			}
			$key       = $field['key'];
			$normalized = sanitize_key( (string) $key );
			if (
				0 === strpos( $normalized, 'lms_' )
				|| in_array( $normalized, array( 'source_edit_url', 'managed_by', 'projection_revision', 'file_operation_receipts_v1', 'periodical_cover_collage_v1', 'issue_request', 'rights' ), true )
				|| Free_Library_Recommendations::META_KEY === $key
			) {
				continue;
			}
			if ( array_key_exists( $key, $extra_data ) ) {
				$projected[ $key ] = $extra_data[ $key ];
			}
		}
		return $projected;
	}

	/**
	 * Admit the native existence result without coercing raw row state.
	 *
	 * @param mixed $row Native child row before metadata authorization.
	 * @return bool|null Exact published-child presence, or malformed state.
	 */
	private function admit_published_child_presence( $row ): ?bool {
		if ( ! is_array( $row ) ) {
			return null;
		}
		return match ( $row['_fl_has_published_children'] ?? null ) {
			0, '0' => false,
			1, '1' => true,
			default => null,
		};
	}

	/**
	 * Read the authorized child outline and return an error when required reads fail.
	 *
	 * @param mixed                                          $parent_id Raw parent selector passed to WordPress's integer placeholder.
	 * @param int                                            $depth Current child-query depth; the boundary probe refuses admitted deeper rows.
	 * @param mixed                                          $share_token Request-local bearer used by the existing item checks.
	 * @param mixed                                          $requested_language Presentation selector passed to localization.
	 * @param array{remaining:int,seen:array<int,true>}|null $traversal Shared operation-local raw-row budget and visited identities.
	 * @return list<object>|WP_Error Related item rows with their existing nested projections, or an availability/localization error.
	 */
	protected function get_related_materials_recursive( $parent_id, $depth = 0, $share_token = '', $requested_language = '', ?array &$traversal = null ) {
		if ( $depth > self::MAX_HIERARCHY_LEVELS ) {
			return $this->catalogue_hierarchy_limit();
		}
		$canonical_parent_id = $this->canonical_hierarchy_id( $parent_id );
		if ( null === $canonical_parent_id ) {
			return $this->catalogue_unavailable();
		}
		if ( null === $traversal ) {
			$traversal = array(
				'remaining' => self::MAX_HIERARCHY_ROWS,
				'seen'      => array( $canonical_parent_id => true ),
			);
		}

		global $wpdb;
		$db_manager     = Free_Library_Database::instance();
		$items_table    = $db_manager->get_table_name( 'items' );
		$terms_table    = $db_manager->get_table_name( 'terms' );
		$rel_table      = $db_manager->get_table_name( 'term_relationships' );
		$versions_table = $db_manager->get_table_name( 'item_versions' );

		if ( $depth < self::MAX_HIERARCHY_LEVELS ) {
			$query = $wpdb->prepare( "SELECT child.*, EXISTS(SELECT 1 FROM %i descendant WHERE descendant.parent_id = child.id AND descendant.status = 'publish') AS _fl_has_published_children FROM %i child WHERE child.parent_id = %d AND child.status = 'publish' ORDER BY child.menu_order ASC, child.id ASC LIMIT %d", $items_table, $items_table, $parent_id, $traversal['remaining'] + 1 );
		} else {
			$query = $wpdb->prepare( "SELECT * FROM %i WHERE parent_id = %d AND status = 'publish' ORDER BY menu_order ASC, id ASC LIMIT %d", $items_table, $parent_id, $traversal['remaining'] + 1 );
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Both fixed branches above prepare all table identifiers and the parent ID before this common read.
		$children = $wpdb->get_results( $query, ARRAY_A );
		if ( ! is_array( $children ) || ! empty( $wpdb->last_error ) ) {
			return $this->catalogue_unavailable();
		}

		$visit_error = $this->consume_hierarchy_rows( $children, $traversal, array( $canonical_parent_id ) );
		if ( null !== $visit_error ) {
			return $visit_error;
		}

		if ( empty( $children ) ) {
			return array();
		}

		$filtered_children        = array();
		$published_child_presence = array();
		foreach ( $children as $child ) {
			$has_published_children = $depth < self::MAX_HIERARCHY_LEVELS ? $this->admit_published_child_presence( $child ) : false;
			if ( null === $has_published_children ) {
				return $this->catalogue_unavailable();
			}
			unset( $child['_fl_has_published_children'] );
			$metadata_view = Free_Library_Policy_Service::decide_item_metadata_view( (object) $child, $share_token );
			if ( 'legacy_item_metadata_unavailable' === ( $metadata_view['reason']['code'] ?? '' ) ) {
				return $this->catalogue_unavailable();
			}
			if ( ! empty( $metadata_view['allowed'] ) ) {
				$filtered_children[]                            = $child;
				$published_child_presence[ (int) $child['id'] ] = $has_published_children;
			}
		}
		$children = $filtered_children;
		if ( empty( $children ) ) {
			return array();
		}

		if ( self::MAX_HIERARCHY_LEVELS === $depth ) {
			return $this->catalogue_hierarchy_limit();
		}

		$child_ids = wp_list_pluck( $children, 'id' );

		// Prefetch Versions for children.
		$versions_by_item = array();
		if ( ! empty( $child_ids ) ) {
			$has_readiness = free_library_schema_column_exists( $versions_table, 'readiness_status' );
			if ( ! empty( $wpdb->last_error ) ) {
				return $this->catalogue_unavailable();
			}
			$readiness_sql = $has_readiness ? " AND readiness_status = 'ready'" : '';
			$all_versions  = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE item_id IN (' . implode( ',', array_fill( 0, count( $child_ids ), '%d' ) ) . "){$readiness_sql} AND source_value IS NOT NULL AND LOWER(TRIM(source_value)) NOT IN ('','0','null','undefined') ORDER BY id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier and child IDs are bound; readiness is one of two fixed predicate fragments.
					array_merge( array( $versions_table ), array_map( 'intval', $child_ids ) )
				),
				ARRAY_A
			);
			if ( ! is_array( $all_versions ) || ! empty( $wpdb->last_error ) ) {
				return $this->catalogue_unavailable();
			}
			$all_versions = $this->with_editions( $all_versions, 'for_readers' );
			if ( null === $all_versions ) {
				return $this->catalogue_unavailable();
			}
			foreach ( $all_versions as $ver ) {
				// Ensure ID is integer for lookup.
				$versions_by_item[ (int) $ver['item_id'] ][] = $ver;
			}
		}

		$child_types = array();
		if ( ! empty( $child_ids ) ) {
			// Fetch one type per item to avoid duplication issues (LIMIT logic handled by grouping/keying).
			$results = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT r.item_id, t.term_id, t.slug, t.name, t.logical_archetype, t.type_config, t.media_type FROM %i t JOIN %i r ON t.term_id = r.term_id WHERE r.item_id IN (' . implode( ',', array_fill( 0, count( $child_ids ), '%d' ) ) . ") AND t.taxonomy = 'type'",
					array_merge( array( $terms_table, $rel_table ), array_map( 'intval', $child_ids ) )
				)
			);
			if ( ! is_array( $results ) || ! empty( $wpdb->last_error ) ) {
				return $this->catalogue_unavailable();
			}
			foreach ( $results as $row ) {
				// Key by item_id, overwrite if multiple (taking last one found).
				$child_types[ (int) $row->item_id ] = $row;
			}
		}

		// Fetch references for these children.
		$references_by_child = $this->get_batch_references( $child_ids, $share_token );
		if ( is_wp_error( $references_by_child ) ) {
			return $references_by_child;
		}

		$localization_batch = $this->prepare_localization_batch( $child_ids, $requested_language );
		if ( is_wp_error( $localization_batch ) ) {
			return $localization_batch;
		}
		// In the order of issues before anything is withheld or decoded. The type
		// is given for the order only; the loop below sets it for the answer.
		$placed = array();
		foreach ( $children as $child ) {
			$placed[] = array( 'type_slug' => $child_types[ (int) $child['id'] ]->slug ?? '' ) + $child;
		}
		$results = array();
		foreach ( Free_Library_Issue_Order::arrange( $placed ) as $child ) {
			unset( $child['type_slug'] );
			$child_obj = (object) $child;
			unset(
				$child_obj->book_language,
				$child_obj->item_book_language,
				$child_obj->publisher_name,
				$child_obj->book_publication_date,
				$child_obj->book_publisher,
				$child_obj->article_journal,
				$child_obj->periodical_issn,
				$child_obj->book_isbn,
				$child_obj->periodical_volume,
				$child_obj->periodical_issue,
				$child_obj->periodical_pages,
				$child_obj->book_page_count
			);
			$child_obj->language_code = free_library_normalize_language_code( $child_obj->language_code ?? null, 'und' );

			$child_id_int       = (int) $child['id'];
			$content_read       = Free_Library_Policy_Service::decide_item_content_read( $child_obj, $share_token );
			$can_access_content = ! empty( $content_read['allowed'] );
			$child_obj          = (object) Free_Library_Item_Row_Projection::project( (array) $child_obj );

			$child_obj->versions = $can_access_content ? ( $versions_by_item[ $child_id_int ] ?? array() ) : array();
			if ( $can_access_content ) {
				$public_versions = array();
				foreach ( (array) $child_obj->versions as $version ) {
					$role = sanitize_key( $version['version_role'] ?? 'main' );
					if ( ! in_array( $role, array( 'main', 'dub', 'subtitle', 'transcript', 'translated_document' ), true ) ) {
						continue;
					}
					if ( 'ready' !== ( $version['readiness_status'] ?? 'ready' ) || ! $this->valid_media_source_value( $version['source_value'] ?? '' ) ) {
						continue;
					}
					if ( 0 !== $this->replacement_superseded_by( $version ) || Free_Library_Version_Withdrawal::is_withdrawn( $version ) ) {
						continue;
					}
					$version['version_role'] = $role;
					if ( 'subtitle' === $role && ! $this->is_valid_public_subtitle_version( $version ) ) {
						continue;
					}
					$public_versions[] = array_intersect_key( $version, self::VERSION_ROW_KEYS ) + array(
						'edition'   => $version['edition'] ?? null,
						'recording' => $version['recording'] ?? null,
					);
				}
				$child_obj->versions = $public_versions;
			}

			$child_obj->download_url = null;
			$child_obj->url          = null;
			$child_obj->source_type  = null;
			$child_obj->source_value = null;
			$child_obj->youtube_id   = null;

			if ( ! empty( $child_obj->versions ) ) {
				// Here only site editors keep storage locators: asking per child would cost
				// a permission read for every part. An owner or group manager reads them on
				// the item itself or in the edit context.
				$child_can_edit = free_library_is_editor_or_admin() && ! Free_Library_Own_Works::is_anothers( $child_obj );
				foreach ( $child_obj->versions as &$ver ) {
					$ver['is_encrypted'] = (int) $ver['is_encrypted'];
					$ver['url']          = $this->get_source_url(
						$ver['source_type'],
						$ver['source_value'],
						$ver['is_encrypted'],
						$ver['id'],
						'version',
						$share_token,
						$child_obj->visibility ?? 'public',
						( 'subtitle' === ( $ver['version_role'] ?? '' ) || ( in_array( $ver['version_role'] ?? 'main', array( 'main', 'dub' ), true ) && ! empty( $ver['playback_compatible'] ) ) || self::kept_private( $ver ) ),
						$child_obj
					);
					if ( ! $this->reader_row_keeps_source_value( $ver['source_type'], (string) ( $child_obj->visibility ?? 'public' ), $child_can_edit ) ) {
						$ver['source_value'] = '';
					}
				}
				unset( $ver );

				$expected_media_type  = isset( $child_types[ $child_id_int ] ) ? $child_types[ $child_id_int ]->media_type : '';
				$localization_service = new Free_Library_Localization_Service();
				$downloadable_assets  = array_values(
					array_filter(
						$child_obj->versions,
						function ( $version ) use ( $child_obj, $child_can_edit ) {
							return in_array( $version['version_role'] ?? 'main', array( 'main', 'dub' ), true )
							&& 'ready' === ( $version['readiness_status'] ?? 'ready' )
							&& ( $this->valid_media_source_value( $version['source_value'] ?? '' )
								|| ! $this->reader_row_keeps_source_value( $version['source_type'] ?? '', (string) ( $child_obj->visibility ?? 'public' ), $child_can_edit ) )
							&& $this->valid_media_source_value( $version['url'] ?? '' )
							&& ( 'youtube' !== ( $version['source_type'] ?? '' ) || preg_match( '/^[A-Za-z0-9_-]{11}$/', (string) $version['source_value'] ) );
						}
					)
				);
				usort(
					$downloadable_assets,
					function ( $a, $b ) {
						return ( ! empty( $b['is_primary'] ) ? 1 : 0 ) <=> ( ! empty( $a['is_primary'] ) ? 1 : 0 );
					}
				);
				$primary_download = $downloadable_assets[0] ?? null;
				if ( $primary_download ) {
					$child_obj->download_url = $primary_download['url'];
				}
				$playable_assets = array_values(
					array_filter(
						$downloadable_assets,
						function ( $version ) use ( $expected_media_type, $localization_service ) {
							return 'video' !== $expected_media_type || $localization_service->is_playable_version( $version );
						}
					)
				);
				$primary         = ! empty( $playable_assets ) ? $playable_assets[0] : null;

				if ( $primary ) {
					$child_obj->download_url = $primary['url'];
					$child_obj->url          = $primary['url'];
					$child_obj->source_type  = $primary['source_type'];
					$child_obj->source_value = $primary['source_value'];
					$child_obj->is_encrypted = (int) $primary['is_encrypted'];
					$child_obj->youtube_id   = 'youtube' === $primary['source_type'] ? $primary['source_value'] : null;
					if ( ! empty( $primary['original_filename'] ) ) {
						$child_obj->original_filename = $primary['original_filename'];
					}
				} else {
					$child_obj->source_type  = null;
					$child_obj->source_value = null;
					$child_obj->youtube_id   = null;
				}
			}

			// Segregate the finalized versions into their role buckets.
			$child_obj->assets       = array();
			$child_obj->translations = array();
			$child_obj->subtitles    = array();
			foreach ( $child_obj->versions as $version ) {
				$role = $version['version_role'] ?? 'main';
				if ( 'subtitle' === $role ) {
					$child_obj->subtitles[] = $version;
				} elseif ( in_array( $role, array( 'translated_document', 'transcript' ), true ) ) {
					$child_obj->translations[] = $version;
				} else {
					$child_obj->assets[] = $version;
				}
			}

			$grandchildren = true === $published_child_presence[ $child_id_int ]
				? $this->get_related_materials_recursive( $child['id'], $depth + 1, $share_token, $requested_language, $traversal )
				: array();
			if ( is_wp_error( $grandchildren ) ) {
				return $grandchildren;
			}

			$child_obj->structure  = array();
			$child_obj->resources  = array();
			$child_obj->references = $can_access_content && isset( $references_by_child[ $child_id_int ] ) ? $references_by_child[ $child_id_int ] : array();

			$archetype = 'singular';
			if ( isset( $child_types[ $child_id_int ] ) ) {
				$type_info               = $child_types[ $child_id_int ];
				$child_obj->type_term_id = $type_info->term_id;
				$child_obj->type_name    = $type_info->name;
				$child_obj->type_slug    = $type_info->slug;
				$archetype               = $type_info->logical_archetype;
				if ( ! empty( $type_info->type_config ) ) {
					$child_obj->type_config = json_decode( $type_info->type_config, true );
				}
			} else {
				$child_obj->type_slug = '';
			}
			$child_obj->archetype = $archetype;

			foreach ( $grandchildren as $gc ) {
				$gc_archetype = isset( $gc->archetype ) ? $gc->archetype : 'singular';

				if ( empty( $gc->download_url ) && ! empty( $gc->source_type ) && ! empty( $gc->source_value ) ) {
					$gc_is_enc        = isset( $gc->is_encrypted ) ? (int) $gc->is_encrypted : 0;
					$gc->download_url = $this->get_source_url( $gc->source_type, $gc->source_value, $gc_is_enc, $gc->id, 'item', $share_token, $gc->visibility ?? 'public', false, $gc );
				}

				if ( 'unit' === $gc_archetype || Free_Library_Type_Registry::is_container( $gc_archetype ) ) {
					$child_obj->structure[] = $gc;
				} elseif ( $can_access_content ) {
					$child_obj->resources[] = $gc;
				}
			}

			$child_obj->permalink       = free_library_get_item_permalink( $child['slug'] );
			$child_obj->thumbnail_image = $this->thumbnail_image_data( $child_obj );
			if ( $this->cover_needs_token( $child_obj, $child_obj->thumbnail_image, $share_token ) ) {
				// The share token admitted this row; resolve its cover with it.
				$child_obj->thumbnail_image['src'] = free_library_get_item_cover_url( $child_obj, 'thumbnail', $share_token );
			}
			$child_obj->thumbnail_url = $child_obj->thumbnail_image['src'] ?? $this->get_thumbnail_url( $child_obj );
			$child_obj->title           = stripslashes( $child['title'] );

			$decorated_child = $this->apply_localization_batch( (array) $child_obj, $localization_batch );
			if ( is_wp_error( $decorated_child ) ) {
				return $decorated_child;
			}
			$child_obj                     = (object) $decorated_child;
			$child_obj->resource_languages = $this->project_resource_languages( $child, $versions_by_item[ $child_id_int ] ?? array(), $localization_batch['variant_enabled'] );
			if ( ! $can_access_content ) {
				// LMS/library overview access may expose the ordered outline,
				// but never teaching descriptions, materials, or provider
				// locators that require course-content access.
				// Do not retain unenumerated legacy delivery columns from SELECT *.
				// Keep only catalogue metadata and the already policy-shaped outline.
				$outline_fields          = array(
					'archetype',
					'type_term_id',
					'type_name',
					'type_slug',
					'type_config',
					'permalink',
					'thumbnail_image',
					'thumbnail_url',
					'structure',
					'source_language',
					'requested_language',
					'resolved_language',
					'fallback_used',
					'available_languages',
					'resource_languages',
				);
				// ADR-0006: a diagnostic LMS response omits cover locators when
				// content authority denies, as the root projection already does.
				$child_projection = Free_Library_LMS_Projection_Classifier::classify( $child );
				if ( in_array( $child_projection['kind'], array( 'owned', 'ambiguous' ), true ) ) {
					$outline_fields = array_values( array_diff( $outline_fields, array( 'thumbnail_image', 'thumbnail_url' ) ) );
				}
				$child_obj               = (object) array_merge(
					$this->project_batch_related_material_metadata( (array) $child_obj ),
					array_intersect_key( (array) $child_obj, array_fill_keys( $outline_fields, true ) )
				);
				$child_obj->media_tracks = array();
				$child_obj->description  = '';
				$child_obj->versions     = array();
				$child_obj->assets       = array();
				$child_obj->translations = array();
				$child_obj->subtitles    = array();
				$child_obj->resources    = array();
				$child_obj->references   = array();
				$child_obj->download_url = null;
				$child_obj->url          = null;
				$child_obj->source_type  = null;
				$child_obj->source_value = null;
				$child_obj->youtube_id   = null;
			}
			$child_obj->capabilities = array( 'read_content' => (bool) $can_access_content );
			if ( isset( $child_obj->extra_data ) ) {
				// What the item keeps for the library itself is in no answer, for editors either.
				$child_extra = $this->item_extra_data_for_response( $child_obj->extra_data );
				if ( is_array( $child_obj->extra_data ) ) {
					$child_obj->extra_data = $child_extra;
				} elseif ( json_decode( (string) $child_obj->extra_data, true ) !== $child_extra ) {
					$child_obj->extra_data = $child_extra ? wp_json_encode( $child_extra ) : null;
				}
			}

			unset( $child_obj->sharing_token );
			$results[] = $child_obj;
		}

		return $results;
	}
}
