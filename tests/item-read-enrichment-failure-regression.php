<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Standalone composition fixture co-locates its strict database double.
/**
 * Required enrichment reads fail through the real item and localization services.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

require_once __DIR__ . '/fixtures/test-sql-identifiers.php';

// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed -- One isolated SQL protocol and its behavioral assertions share this fixture.
$GLOBALS['item_read_policy_fixture_only']   = true;
$GLOBALS['item_read_policy_real_localizer'] = true;
require_once __DIR__ . '/item-read-policy-boundary-regression.php';
unset( $GLOBALS['item_read_policy_fixture_only'] );

/** Strict, finite read-only wpdb protocol for real-service composition. */
final class Item_Read_Enrichment_DB {
	/**
	 * Fixed synthetic table prefix.
	 *
	 * @var string
	 */
	public $prefix = 'wp_';
	/**
	 * Current native diagnostic.
	 *
	 * @var string
	 */
	public $last_error = '';
	/**
	 * Ordered read identities.
	 *
	 * @var list<string>
	 */
	public $reads = array();
	/**
	 * Selected catalogue rows for list/detail cardinality cases.
	 *
	 * @var list<int>
	 */
	public $selected_ids = array( 1, 4 );
	/**
	 * Ordered SQL observations.
	 *
	 * @var list<string>
	 */
	public $queries = array();
	/**
	 * Selected failing read.
	 *
	 * @var string
	 */
	public $fault = '';
	/**
	 * Selected native result failure.
	 *
	 * @var string
	 */
	public $mode = 'error';
	/**
	 * Failure position for immediate-stop proof.
	 *
	 * @var int|null
	 */
	public $failed_at = null;
	/**
	 * Selected occurrence of a repeated read.
	 *
	 * @var int
	 */
	public $fault_occurrence = 1;
	/**
	 * Observed occurrences of the selected read.
	 *
	 * @var int
	 */
	private $fault_seen = 0;
	/**
	 * Rejected write attempts.
	 *
	 * @var int
	 */
	public $writes = 0;
	/**
	 * Synthetic physical rows.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	public $items = array();
	/**
	 * Ordered child identities.
	 *
	 * @var array<int,list<int>>
	 */
	public $children = array(
		1 => array( 2, 3 ),
		3 => array( 5 ),
	);
	/**
	 * Exact raw child result overrides for identity-validation cases.
	 *
	 * @var array<int,list<mixed>>
	 */
	public $raw_child_rows_by_parent = array();
	/**
	 * Explicit native presence overrides for focused raw-state cases.
	 *
	 * @var array<int,mixed>
	 */
	public $child_presence_overrides = array();
	/**
	 * Whether optional compatibility columns exist.
	 *
	 * @var bool
	 */
	public $columns = true;
	/**
	 * Whether the localization table exists.
	 *
	 * @var bool
	 */
	public $localization_table = true;
	/**
	 * Whether source rereads return a healthy missing row.
	 *
	 * @var bool
	 */
	public $missing_source = false;
	/**
	 * Whether optional enrichment rows are empty.
	 *
	 * @var bool
	 */
	public $empty = false;
	/**
	 * Top-level successful shape.
	 *
	 * @var string
	 */
	public $shape;
	/**
	 * Requested presentation language.
	 *
	 * @var string
	 */
	public $language = '';
	/**
	 * Synthetic current versions.
	 *
	 * @var array<int,list<array<string,mixed>>>
	 */
	public $versions = array();
	/**
	 * Synthetic localizations.
	 *
	 * @var array<int,list<array<string,mixed>>>
	 */
	public $localizations = array();
	/**
	 * Child identities with a healthy absent editor type.
	 *
	 * @var list<int>
	 */
	public $missing_types = array();
	/**
	 * Optional root editor media type.
	 *
	 * @var string|null
	 */
	public $media_type = 'document';
	/**
	 * Admit only the new fixed English availability composition, with this explicit variant state.
	 *
	 * @var bool|null
	 */
	public $availability_variant = null;

	/**
	 * Seed synthetic identities only.
	 *
	 * @param string $shape Top-level item or batch shape.
	 */
	public function __construct( string $shape ) {
		$this->shape = $shape;
		foreach ( array( 1, 2, 3, 4, 5, 6, 7, 8, 9 ) as $id ) {
			$this->items[ $id ] = (array) item_read_policy_item(
				array(
					'id'                   => $id,
					'title'                => 'Synthetic ' . $id,
					'slug'                 => 'synthetic-' . $id,
					'parent_id'            => 1 === $id ? 9 : 0,
					'translation_group_id' => 1 === $id ? 'synthetic-group' : '',
					'content_revision'     => 1,
					'tags'                 => '',
				)
			);
		}
		$this->items[2]['parent_id'] = 1;
		$this->items[3]['parent_id'] = 1;
		$this->items[5]['parent_id'] = 3;
	}

	/**
	 * Substitute only the fixed protocol's typed placeholders.
	 *
	 * @param string $query SQL template.
	 * @param mixed  ...$args Prepared values.
	 * @return string
	 * @throws RuntimeException When placeholders are unsupported.
	 */
	public function prepare( $query, ...$args ): string {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$index = 0;
		$sql   = preg_replace_callback(
			'/%([dis])/',
			static function ( $placeholder ) use ( $args, &$index ) {
				if ( ! array_key_exists( $index, $args ) ) {
					throw new RuntimeException( 'Missing synthetic placeholder.' );
				}
				$value = $args[ $index++ ];
				if ( 'd' === $placeholder[1] ) {
					return (string) (int) $value;
				}
				if ( 'i' === $placeholder[1] ) {
					return '`' . str_replace( '`', '``', (string) $value ) . '`';
				}
				return "'" . addslashes( (string) $value ) . "'";
			},
			$query
		);
		if ( ! is_string( $sql ) || count( $args ) !== $index ) {
			throw new RuntimeException( 'Unexpected synthetic placeholders.' );
		}
		return $sql;
	}

	/**
	 * Admit only a recognized read and inject its native result.
	 *
	 * @param string $sql Recognized SQL.
	 * @param string $label Finite read identity.
	 * @param mixed  $normal Healthy result.
	 * @return mixed
	 */
	private function read( string $sql, string $label, $normal ) {
		$this->last_error = '';
		$this->reads[]    = $label;
		$this->queries[]  = $sql;
		if ( $label === $this->fault ) {
			++$this->fault_seen;
			if ( $this->fault_occurrence !== $this->fault_seen ) {
				return $normal;
			}
			$this->failed_at  = count( $this->reads );
			$this->last_error = 'error' === $this->mode ? 'synthetic SQL/token diagnostic' : '';
			if ( 'null' === $this->mode ) {
				return null;
			}
			if ( 'scalar' === $this->mode ) {
				return 'synthetic malformed row';
			}
			return 'error' === $this->mode ? ( is_array( $normal ) ? array() : null ) : false;
		}
		return $normal;
	}

	/**
	 * Read one of the fixed selected row sets.
	 *
	 * @param string $query Prepared SQL.
	 * @param mixed  $format wpdb output shape.
	 * @return mixed Native failure deliberately may be nonarray.
	 * @throws RuntimeException For an unrecognized read.
	 */
	public function get_results( $query, $format = null ) {
		$sql           = $this->normalize( $query );
		$rows          = array();
		$catalogue_sql = $sql;
		if ( null !== $this->availability_variant && str_starts_with( $sql, 'SELECT DISTINCT i.' ) ) {
			// Composition-only matching adapter: SQL/native fixtures own availability semantics; record the original SQL below.
			$predicate = item_read_policy_invoke( new Free_Library_Item_Read_Service(), 'resource_language_availability_predicate_sql', array( 'wp_free_library_item_versions', $this->availability_variant ) );
			$clause    = ' AND ' . $this->normalize( $this->prepare( $predicate, $this->availability_variant ? array( 'en', 'en', 'en' ) : array( 'en', 'en' ) ) );
			if ( 1 !== substr_count( $sql, $clause ) ) {
				throw new RuntimeException( 'Unexpected fixed availability clause.' );
			}
			$catalogue_sql = str_replace( $clause, '', $sql );
		}
		if ( "SELECT DISTINCT i.id, i.lms_mode, i.extra_data FROM wp_free_library_items i INNER JOIN wp_free_library_term_relationships AS tr_catalogue_type ON i.id = tr_catalogue_type.item_id INNER JOIN wp_free_library_terms AS t_catalogue_type ON tr_catalogue_type.term_id = t_catalogue_type.term_id WHERE i.status = 'publish' AND i.parent_id = 0 AND i.is_unlisted = 0 AND (i.visibility = 'public' ) AND (COALESCE(i.access_level, '') IN ('default', '', 'public', 'public_view_private_access')) AND t_catalogue_type.taxonomy = 'type' AND t_catalogue_type.show_in_catalogue = 1 AND (COALESCE(i.lms_mode, 0) NOT IN (0, 1) OR COALESCE(i.extra_data, '') LIKE '%lms_course_id%' OR COALESCE(i.extra_data, '') LIKE '%lms_sync_mode%' OR COALESCE(i.extra_data, '') LIKE '%lms_entity_type%')" === $catalogue_sql ) {
			$label = 'catalogue_scope';
		} elseif ( "SELECT DISTINCT i.* FROM wp_free_library_items i INNER JOIN wp_free_library_term_relationships AS tr_catalogue_type ON i.id = tr_catalogue_type.item_id INNER JOIN wp_free_library_terms AS t_catalogue_type ON tr_catalogue_type.term_id = t_catalogue_type.term_id WHERE i.status = 'publish' AND i.parent_id = 0 AND i.is_unlisted = 0 AND (i.visibility = 'public' ) AND (COALESCE(i.access_level, '') IN ('default', '', 'public', 'public_view_private_access')) AND t_catalogue_type.taxonomy = 'type' AND t_catalogue_type.show_in_catalogue = 1 ORDER BY i.date_created DESC, i.id DESC LIMIT 10 OFFSET 0" === $catalogue_sql ) {
			$label = 'catalogue';
			$rows  = array_map( fn( $id ) => $this->items[ $id ], $this->selected_ids );
		} elseif ( preg_match( '/^SELECT \* FROM wp_free_library_items WHERE id IN \(([1-9][0-9]*(?:, ?[1-9][0-9]*)*)\)$/', $sql, $m ) ) {
			$label = 'parents';
			if ( ! $this->empty ) {
				foreach ( array_map( 'intval', explode( ',', $m[1] ) ) as $parent_id ) {
					if ( isset( $this->items[ $parent_id ] ) ) {
						$rows[] = $this->items[ $parent_id ];
					}
				}
			}
		} elseif ( preg_match( "/^SELECT child\.\*, EXISTS\(SELECT 1 FROM wp_free_library_items descendant WHERE descendant\.parent_id = child\.id AND descendant\.status = 'publish'\) AS _fl_has_published_children FROM wp_free_library_items child WHERE child\.parent_id = ([1-9][0-9]*) AND child\.status = 'publish' ORDER BY child\.menu_order ASC, child\.id ASC LIMIT ([1-9][0-9]*)$/", $sql, $m ) ) {
			$id    = (int) $m[1];
			$label = 'children:' . $id;
			$rows  = $this->child_rows_for_parents( array( $id ), true, true, (int) $m[2] );
		} elseif ( preg_match( "/^SELECT \\* FROM wp_free_library_items WHERE parent_id = ([1-9][0-9]*)( AND status = 'publish')? ORDER BY menu_order ASC, id ASC LIMIT ([1-9][0-9]*)$/", $sql, $m ) ) {
			$id    = (int) $m[1];
			$label = 'children:' . $id;
			$rows  = $this->child_rows_for_parents( array( $id ), ! empty( $m[2] ), false, (int) $m[3] );
		} elseif ( preg_match( "/^SELECT \\* FROM wp_free_library_items WHERE parent_id IN \\(([1-9][0-9]*(?:, ?[1-9][0-9]*)*)\\) AND status = 'publish' ORDER BY menu_order ASC, id ASC LIMIT ([1-9][0-9]*)$/", $sql, $m ) ) {
			$ids   = array_map( 'intval', explode( ',', $m[1] ) );
			$label = 'children:' . implode( ',', $ids );
			$rows  = $this->child_rows_for_parents( $ids, true, false, (int) $m[2] );
		} elseif ( false !== strpos( $sql, 'FROM wp_free_library_items' ) && false !== strpos( $sql, 'WHERE parent_id' ) ) {
			throw new RuntimeException( 'Unbounded or unexpected child query.' );
		} elseif ( preg_match( '/^SELECT \* FROM wp_free_library_item_versions WHERE item_id IN \(([1-9][0-9]*(?:,[1-9][0-9]*)*)\)(?: AND readiness_status = \'ready\')? AND source_value IS NOT NULL AND LOWER\(TRIM\(source_value\)\) NOT IN \(\'\',\'0\',\'null\',\'undefined\'\) ORDER BY (?:is_primary DESC, )?id ASC$/', $sql, $m ) ) {
			$label = 'versions:' . $m[1];
			foreach ( explode( ',', $m[1] ) as $id ) {
				$rows = array_merge( $rows, $this->versions[ (int) $id ] ?? array() );
			}
		} elseif ( preg_match( '/^SELECT \* FROM `?wp_free_library_derived_editions`? WHERE version_id IN \(([1-9][0-9]*(?:, ?[1-9][0-9]*)*)\)$/', $sql, $m ) ) {
			$label = 'editions:' . $m[1];
		} elseif ( preg_match( '/^SELECT r\.item_id, t\.name, t\.slug, t\.taxonomy, t\.media_type, t\.allowed_formats, t\.logical_archetype, t\.type_config, t\.show_in_catalogue, t\.is_subsidiary FROM wp_free_library_terms t JOIN wp_free_library_term_relationships r ON t\.term_id = r\.term_id WHERE r\.item_id IN \(([1-9][0-9]*(?:,[1-9][0-9]*)*)\)$/', $sql, $m ) ) {
			$label = 'terms:' . $m[1];
		} elseif ( preg_match( '/^SELECT r\.item_id, r\.author_role, r\.display_name, a\.\* FROM wp_free_library_item_author_relationships r JOIN wp_free_library_authors a ON r\.author_id = a\.id WHERE r\.item_id IN \(([1-9][0-9]*(?:,[1-9][0-9]*)*)\) ORDER BY r\.item_id ASC, r\.(?:sort_order ASC, r\.)?id ASC$/', $sql, $m ) ) {
			$label = ( 'edit' === $this->shape ? 'edit_authors:' : 'authors:' ) . $m[1];
		} elseif ( preg_match( '/^SELECT r\.item_id, t\.term_id, t\.name, t\.slug, t\.logical_archetype FROM wp_free_library_terms t JOIN wp_free_library_term_relationships r ON t\.term_id = r\.term_id WHERE r\.item_id IN \(([1-9](?:,[1-9])*)\) AND t\.taxonomy = \'type\' ORDER BY t\.term_id ASC$/', $sql, $m ) ) {
			$label = 'outline_types:' . $m[1];
			foreach ( explode( ',', $m[1] ) as $outline_id ) {
				$rows[] = array(
					'item_id'           => (int) $outline_id,
					'term_id'           => 10,
					'name'              => 'Document',
					'slug'              => 'document',
					'logical_archetype' => 'singular',
				);
			}
		} elseif ( preg_match( '/^SELECT r\.item_id, t\.term_id, t\.slug, t\.name, t\.logical_archetype, t\.type_config(?:, t\.media_type)? FROM wp_free_library_terms t JOIN wp_free_library_term_relationships r ON t\.term_id = r\.term_id WHERE r\.item_id IN \(([1-9][0-9]*(?:,[1-9][0-9]*)*)\) AND t\.taxonomy = \'type\'$/', $sql, $m ) ) {
			$label = ( 'edit' === $this->shape ? 'edit_types:' : 'types:' ) . $m[1];
			foreach ( explode( ',', $m[1] ) as $typed_id ) {
				if ( ! in_array( (int) $typed_id, $this->missing_types, true ) ) {
					$rows[] = array(
						'item_id'           => (int) $typed_id,
						'term_id'           => 10,
						'slug'              => 'document',
						'name'              => 'Document',
						'logical_archetype' => 'singular',
						'type_config'       => '',
						'media_type'        => 'document',
					);
				}
			}
		} elseif ( preg_match( '/^SELECT r\.parent_item_id, i\.id, i\.title, i\.slug, i\.thumbnail_path, i\.visibility, i\.sharing_token, i\.access_level, i\.author_id, i\.lms_mode, i\.extra_data, i\.status, i\.content_revision, i\.date_modified, r\.relation_type, r\.menu_order FROM wp_free_library_item_relations r JOIN wp_free_library_items i ON r\.child_item_id = i\.id WHERE r\.parent_item_id IN \(([1-9][0-9]*(?:,[1-9][0-9]*)*)\) AND i\.status = \'publish\' AND r\.relation_type IN \(\'reference\', \'lms_linked\'\) ORDER BY r\.menu_order ASC, i\.id ASC$/', $sql, $m ) ) {
			$label = 'references:' . $m[1];
		} elseif ( preg_match( '/^SELECT \* FROM wp_free_library_items WHERE translation_group_id = \'synthetic-group\' AND id != ([14]) AND status = \'publish\'$/', $sql, $m ) ) {
			$label = 'siblings:' . $m[1];
		} elseif ( preg_match( '/^SELECT DISTINCT c\.id, c\.title, c\.slug, c\.visibility, c\.author_id, c\.sharing_token, c\.bp_group_id FROM wp_free_library_collections c JOIN wp_free_library_collection_relationships r ON r\.collection_id = c\.id WHERE r\.item_id = ([1-9]) ORDER BY c\.title ASC, c\.id ASC$/', $sql, $m ) ) {
			$label = 'collections:' . $m[1];
		} elseif ( preg_match( '/^SELECT \* FROM wp_free_library_item_localizations WHERE item_id IN \(([1-9](?:, ?[1-9])*)\)(?: AND published_revision > 0)? ORDER BY item_id ASC, language_code ASC$/', $sql, $m ) ) {
			$ids   = array_map( 'intval', explode( ',', $m[1] ) );
			$label = 'localizations:' . implode( ',', $ids );
			foreach ( $ids as $id ) {
				$rows = array_merge( $rows, $this->localizations[ $id ] ?? array() );
			}
		} elseif ( preg_match( '/^SELECT id, language_code, title, description FROM wp_free_library_items WHERE id IN \(([1-9](?:, ?[1-9])*)\) ORDER BY id ASC$/', $sql, $m ) ) {
			$ids   = array_map( 'intval', explode( ',', $m[1] ) );
			$label = 'source:' . implode( ',', $ids );
			$rows  = $this->missing_source ? array() : array_values( array_intersect_key( $this->items, array_fill_keys( $ids, true ) ) );
		} elseif ( preg_match( '/^SELECT \* FROM wp_free_library_item_versions WHERE item_id IN \(([1-9][0-9]*(?:,[1-9][0-9]*)*)\) ORDER BY id ASC$/', $sql, $m ) ) {
			$label = 'edit_versions:' . $m[1];
			foreach ( explode( ',', $m[1] ) as $versioned_id ) {
				$rows = array_merge( $rows, $this->versions[ (int) $versioned_id ] ?? array() );
			}
		} elseif ( preg_match( '/^SELECT \* FROM wp_free_library_item_versions WHERE item_id = ([1-9]) ORDER BY id ASC$/', $sql, $m ) ) {
			$label = 'edit_versions:' . $m[1];
			$rows  = $this->versions[ (int) $m[1] ] ?? array();
		} elseif ( preg_match( '/^SELECT a\.\*, r\.author_role, r\.display_name FROM wp_free_library_authors a (?:INNER )?JOIN wp_free_library_item_author_relationships r ON (?:a\.id = r\.author_id|r\.author_id = a\.id) WHERE r\.item_id = ([1-9]) ORDER BY r\.(?:sort_order ASC, r\.)?id ASC$/', $sql, $m ) ) {
			$label = 'edit_authors:' . $m[1];
		} elseif ( preg_match( '/^SELECT t\.term_id, t\.name, t\.slug, t\.taxonomy, t\.media_type, t\.allowed_formats, t\.show_in_catalogue, t\.is_subsidiary FROM wp_free_library_terms t JOIN wp_free_library_term_relationships r ON t\.term_id = r\.term_id WHERE r\.item_id = ([1-9])$/', $sql, $m ) ) {
			$label = 'edit_terms:' . $m[1];
		} else {
			throw new RuntimeException( 'Unexpected selected read.' );
		}
		$normal = ARRAY_A === $format ? $rows : array_map( static fn( $row ) => (object) $row, $rows );
		return $this->read( $sql, $label, $normal );
	}

	/**
	 * Return only rows allowed by a strict child-query LIMIT.
	 *
	 * @param array $parent_ids Queried parent identities.
	 * @phpstan-param list<int> $parent_ids
	 * @param bool  $published_only Whether SQL filters to published rows.
	 * @param bool  $with_presence Whether the query includes the published-child EXISTS projection.
	 * @param int   $limit Bound SELECT row count.
	 * @return list<mixed> Selected child rows with the requested private presence field.
	 */
	private function child_rows_for_parents( array $parent_ids, bool $published_only, bool $with_presence, int $limit ): array {
		$rows = array();
		if ( $this->empty ) {
			return $rows;
		}
		foreach ( $parent_ids as $parent_id ) {
			$parent_rows = $this->raw_child_rows_by_parent[ $parent_id ] ?? null;
			if ( null === $parent_rows ) {
				$parent_rows = array();
				foreach ( $this->children[ $parent_id ] ?? array() as $child_id ) {
					$parent_rows[] = $this->items[ $child_id ] ?? array(
						'id'        => $child_id,
						'parent_id' => $parent_id,
						'status'    => 'publish',
					);
				}
			}
			foreach ( $parent_rows as $row ) {
				if ( $published_only && ( ! is_array( $row ) || 'publish' !== ( $row['status'] ?? '' ) ) ) {
					continue;
				}
				$rows[] = $row;
			}
		}
		$rows = array_slice( $rows, 0, $limit );
		if ( $with_presence ) {
			foreach ( $rows as &$row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$child_id                          = (int) ( $row['id'] ?? 0 );
				$row['_fl_has_published_children'] = 0;
				foreach ( $this->children[ $child_id ] ?? array() as $descendant_id ) {
					if ( 'publish' === ( $this->items[ $descendant_id ]['status'] ?? '' ) ) {
						$row['_fl_has_published_children'] = 1;
						break;
					}
				}
				if ( array_key_exists( $child_id, $this->child_presence_overrides ) ) {
					$row['_fl_has_published_children'] = $this->child_presence_overrides[ $child_id ];
					if ( 'missing' === $row['_fl_has_published_children'] ) {
						unset( $row['_fl_has_published_children'] );
					}
				}
			}
			unset( $row );
		}
		return $rows;
	}

	/**
	 * Read a root, source-hash input, or editor child type.
	 *
	 * @param string $query Prepared SQL.
	 * @param mixed  $format wpdb output shape.
	 * @return mixed
	 * @throws RuntimeException For an unrecognized row read.
	 */
	public function get_row( $query, $format = null ) {
		$sql = $this->normalize( $query );
		if ( preg_match( '/^SELECT \* FROM wp_free_library_items WHERE id = ([1-9])$/', $sql, $m ) ) {
			$id     = (int) $m[1];
			$source = ARRAY_A === $format;
			$row    = $source && $this->missing_source ? null : $this->items[ $id ];
			return $this->read( $sql, ( $source ? 'source:' : 'item:' ) . $id, null === $row || $source ? $row : (object) $row );
		}
		if ( preg_match( '/^SELECT t\.term_id, t\.slug, t\.logical_archetype, t\.media_type FROM wp_free_library_terms t JOIN wp_free_library_term_relationships r ON t\.term_id = r\.term_id WHERE r\.item_id = ([1-9]) AND t\.taxonomy = \'type\'$/', $sql, $m ) ) {
			$row = in_array( (int) $m[1], $this->missing_types, true ) ? null : (object) array(
				'term_id'           => 10,
				'slug'              => 'document',
				'logical_archetype' => 'singular',
				'media_type'        => 'document',
			);
			return $this->read( $sql, 'edit_type:' . $m[1], $row );
		}
		throw new RuntimeException( 'Unexpected row read.' );
	}

	/**
	 * Read only compatibility probes or localization-table presence.
	 *
	 * @param string $query Prepared SQL.
	 * @return mixed
	 * @throws RuntimeException For an unrecognized scalar read.
	 */
	public function get_var( $query ) {
		$sql = $this->normalize( $query );
		if ( str_starts_with( $sql, 'SELECT COUNT(DISTINCT i.id) FROM wp_free_library_items i' ) ) {
			return $this->read( $sql, 'catalogue_count', 2 );
		}
		if ( "SHOW COLUMNS FROM wp_free_library_item_versions LIKE 'readiness_status'" === $sql ) {
			return $this->read( $sql, 'readiness:' . count( array_filter( $this->reads, static fn( $read ) => str_starts_with( $read, 'readiness:' ) ) ), $this->columns ? 'readiness_status' : null );
		}
		if ( "SHOW COLUMNS FROM wp_free_library_item_author_relationships LIKE 'sort_order'" === $sql ) {
			return $this->read( $sql, 'author_probe', $this->columns ? 'sort_order' : null );
		}
		$localizations_table = 'wp_free_library_item_localizations';
		if ( "SHOW TABLES LIKE '" . addslashes( $this->esc_like( $localizations_table ) ) . "'" === $sql ) {
			return $this->read( $sql, 'localization_table', $this->localization_table ? $localizations_table : null );
		}
		if ( preg_match( '/^SELECT t\.media_type FROM wp_free_library_terms t INNER JOIN wp_free_library_term_relationships r ON r\.term_id=t\.term_id WHERE r\.item_id=([1-9]) AND t\.taxonomy=\'type\' LIMIT 1$/', $sql, $m ) ) {
			return $this->read( $sql, 'edit_media_type:' . $m[1], $this->media_type );
		}
		throw new RuntimeException( 'Unexpected scalar read.' );
	}

	/**
	 * Read only explicit editor collection identities.
	 *
	 * @param string $query Prepared SQL.
	 * @return mixed Native failures deliberately may be nonarray.
	 * @throws RuntimeException For an unrecognized column read.
	 */
	public function get_col( $query ) {
		$sql = $this->normalize( $query );
		if ( preg_match( '/^SELECT collection_id FROM wp_free_library_collection_relationships WHERE item_id = ([1-9])$/', $sql, $m ) ) {
			return $this->read( $sql, 'edit_collections:' . $m[1], array() );
		}
		throw new RuntimeException( 'Unexpected column read.' );
	}

	/**
	 * Normalize observations only; never change product SQL.
	 *
	 * @param string $query SQL observation.
	 * @return string
	 */
	private function normalize( string $query ): string {
		return trim( (string) preg_replace( '/\s+/', ' ', free_library_test_sql_unquote_identifiers( $query ) ) );
	}

	/**
	 * Escape LIKE values as wpdb does.
	 *
	 * @param string $value Literal value.
	 * @return string
	 */
	public function esc_like( $value ): string {
		return addcslashes( (string) $value, '_%\\' );
	}

	/**
	 * Reject every write and any unrecognized API.
	 *
	 * @param string $method Unpermitted method.
	 * @param array  $arguments Unpermitted arguments.
	 * @return never
	 * @throws RuntimeException Always; this protocol is read-only.
	 */
	public function __call( $method, $arguments ) {
		unset( $arguments );
		++$this->writes;
		throw new RuntimeException( 'Unpermitted database operation.' );
	}
}

/**
 * Require one behavior without printing SQL, credentials or response objects.
 *
 * @param bool   $condition Expected fact.
 * @param string $message Finite assertion context.
 * @return void
 * @throws RuntimeException When the behavior is not established.
 */
function enrichment_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Finite synthetic CLI assertion labels; no response data or SQL is printed.
	}
}

/**
 * Reset shared policy/feature state and install a new strict database.
 *
 * @param string $shape Top-level response shape.
 * @return Item_Read_Enrichment_DB
 */
function enrichment_reset( string $shape = 'single' ): Item_Read_Enrichment_DB {
	item_read_policy_reset();
	$db              = new Item_Read_Enrichment_DB( $shape );
	$GLOBALS['wpdb'] = $db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- This isolated process supplies its synthetic connection.
	return $db;
}

/**
 * Seed one canonical synthetic child row without changing other tree branches.
 *
 * @param Item_Read_Enrichment_DB $db Synthetic connection.
 * @param int                     $item_id Child identity.
 * @param int                     $parent_id Canonical parent identity.
 * @param array<string,mixed>     $overrides Selected row facts.
 */
function enrichment_seed_child( Item_Read_Enrichment_DB $db, int $item_id, int $parent_id, array $overrides = array() ): void {
	$db->items[ $item_id ] = (array) item_read_policy_item(
		array_merge(
			array(
				'id'           => $item_id,
				'parent_id'    => $parent_id,
				'title'        => 'Synthetic ' . $item_id,
				'slug'         => 'synthetic-' . $item_id,
				'status'       => 'publish',
				'visibility'   => 'public',
				'access_level' => 'public',
			),
			$overrides
		)
	);
}

/**
 * Seed a bounded set of canonical children for a single parent.
 *
 * @param Item_Read_Enrichment_DB $db Synthetic connection.
 * @param int                     $parent_id Canonical parent identity.
 * @param array                   $child_ids Ordered child identities.
 * @phpstan-param list<int> $child_ids
 */
function enrichment_seed_children( Item_Read_Enrichment_DB $db, int $parent_id, array $child_ids ): void {
	$db->children[ $parent_id ] = $child_ids;
	foreach ( $child_ids as $child_id ) {
		if ( ! isset( $db->items[ $child_id ] ) || (int) ( $db->items[ $child_id ]['parent_id'] ?? 0 ) !== $parent_id ) {
			enrichment_seed_child( $db, $child_id, $parent_id );
		}
	}
}

/**
 * Use the real public item service entry points.
 *
 * @param Item_Read_Enrichment_DB $db Synthetic connection.
 * @return array|WP_Error
 */
function enrichment_response( Item_Read_Enrichment_DB $db ) {
	$service = new Free_Library_Item_Read_Service();
	return 'batch' === $db->shape ? $service->get_items(
		array(
			'count_total' => false,
			'lang'        => $db->language,
		)
	) : ( 'edit' === $db->shape ? item_read_policy_read_for_edit( $service, 1 ) : $service->get_item( 1, '', $db->language ) );
}

/**
 * Read root media context through the matching public service entry point.
 *
 * @param Item_Read_Enrichment_DB $db Synthetic connection and response shape.
 * @return array|WP_Error Root media context or the original read error.
 */
function enrichment_media_context_response( Item_Read_Enrichment_DB $db ) {
	$service = new Free_Library_Item_Read_Service();
	return 'edit' === $db->shape
		? item_read_policy_with_edit_access( static fn() => $service->get_item_media_context_for_edit( 1 ) )
		: $service->get_item_media_context( 1, '', $db->language );
}

/**
 * Prove generic failure, immediate stop, no writes and no partial DTO.
 *
 * @param Item_Read_Enrichment_DB $db Selected failing protocol.
 * @param mixed                   $result Real service outcome.
 * @return void
 */
function enrichment_failed( Item_Read_Enrichment_DB $db, $result ): void {
	enrichment_assert( is_wp_error( $result ), $db->fault . ': failure is a whole-response error' );
	enrichment_assert( 'catalogue_unavailable' === $result->get_error_code() && array( 'status' => 503 ) === $result->get_error_data() && 'The catalogue is temporarily unavailable.' === $result->get_error_message(), $db->fault . ': finite generic 503 has no query/token details' );
	enrichment_assert( null !== $db->failed_at && count( $db->reads ) === $db->failed_at, $db->fault . ': no later reads erase required failure' );
	enrichment_assert( 0 === $db->writes, $db->fault . ': no writes' );
}

// One shared protocol covers batch/single/recursive shapes and the later localization composition.
$cases = array(
	array( 'edit', 'edit_authors:1', false ),
	array( 'edit', 'edit_versions:1', false ),
	array( 'edit', 'edit_collections:1', false ),
	array( 'edit', 'edit_terms:1', false ),
	array( 'edit', 'children:1', false ),
	array( 'edit', 'children:3', false ),
	array( 'edit', 'edit_types:2,3', false ),
	array( 'edit', 'edit_types:5', false ),
	array( 'edit', 'edit_versions:5', false ),
	array( 'edit', 'edit_authors:5', false ),
	array( 'batch', 'parents', false ),
	array( 'batch', 'terms:1,4', false ),
	array( 'batch', 'versions:1,4', false ),
	array( 'batch', 'authors:1,4', false ),
	array( 'batch', 'references:1,4', false ),
	array( 'batch', 'children:1,4', false ),
	array( 'batch', 'types:2,3', false ),
	array( 'single', 'parents', false ),
	array( 'single', 'terms:1', false ),
	array( 'single', 'versions:1', false ),
	array( 'single', 'authors:1', false ),
	array( 'single', 'references:1', false ),
	array( 'single', 'children:1', false ),
	array( 'single', 'versions:2,3', false ),
	array( 'single', 'types:2,3', false ),
	array( 'single', 'references:2,3', false ),
	array( 'single', 'children:3', false ),
	array( 'single', 'siblings:1', false ),
	array( 'single', 'localizations:1', true ),
	array( 'single', 'source:1', true ),
	array( 'single', 'localizations:2,3', true ),
	array( 'single', 'source:2,3', true ),
	array( 'batch', 'localizations:1,4', true ),
	array( 'batch', 'source:1,4', true ),
	array( 'edit', 'localizations:1', true ),
	array( 'edit', 'localizations:2,3', true ),
	array( 'edit', 'localizations:5', true ),
);
foreach ( $cases as list( $shape, $fault, $localize ) ) {
	$fault_modes = 'edit' === $shape && ! str_starts_with( $fault, 'localizations:' )
		? ( str_starts_with( $fault, 'edit_types:' ) ? array( 'error', 'scalar' ) : array( 'error', 'null' ) )
		: array( 'error', 'malformed' );
	foreach ( $fault_modes as $fault_mode ) {
		$db        = enrichment_reset( $shape );
		$db->fault = $fault;
		$db->mode  = $fault_mode;
		$GLOBALS['item_read_policy_state']['localization_enabled'] = $localize;
		if ( in_array( $fault, array( 'localizations:1', 'source:1' ), true ) ) {
			$db->children = array();
		}
		$result = enrichment_response( $db );
		enrichment_failed( $db, $result );
		if ( 'single' === $shape && 'children:3' === $fault ) {
			enrichment_assert( in_array( 'versions:2,3', $db->reads, true ) && in_array( 'references:2,3', $db->reads, true ) && ! in_array( 'children:2', $db->reads, true ), 'late descendant failure follows completed sibling preparation while the proven empty leaf lookup is skipped' );
		} elseif ( 'children:3' === $fault || ( 'edit' === $shape && str_ends_with( $fault, ':5' ) ) ) {
			enrichment_assert( in_array( 'children:2', $db->reads, true ), 'late descendant failure follows prior child processing but discards the whole response' );
		}
		if ( 'localizations:1,4' === $fault ) {
			enrichment_assert( ! in_array( 'source:1,4', $db->reads, true ), 'failed grouped localization read stops before canonical hashes or any root DTO can escape' );
		}
	}
}

// A list read never runs the per-item translation census (LIB-R-150): an armed
// sibling failure cannot reach it, and only one item's detail read lists siblings.
$db        = enrichment_reset( 'batch' );
$db->fault = 'siblings:1';
$result    = enrichment_response( $db );
enrichment_assert( ! is_wp_error( $result ) && null === $db->failed_at, 'batch: an armed sibling failure is never reached by a list read' );
enrichment_assert( array() === array_filter( $db->reads, static fn( $read ): bool => str_starts_with( $read, 'siblings:' ) ), 'batch: a list read issues no sibling census' );

// Context entry points skip both direct and later recursive child queries, so
// selected child failures cannot invalidate an otherwise complete root read.
foreach ( array( array( 'single', 'children:1' ), array( 'single', 'children:3' ), array( 'edit', 'children:1' ), array( 'edit', 'children:3' ) ) as list( $shape, $fault ) ) {
	$db        = enrichment_reset( $shape );
	$db->fault = $fault;
	$result    = enrichment_media_context_response( $db );
	enrichment_assert( is_array( $result ), $shape . '/' . $fault . ': media context remains available with an armed child-query failure' );
	enrichment_assert( null === $db->failed_at && array() === array_filter( $db->reads, static fn( $read ): bool => str_starts_with( $read, 'children:' ) ), $shape . '/' . $fault . ': media context never attempts direct or recursive child reads' );
	enrichment_assert( array() === array_intersect( array( 'description', 'parent_id', 'sharing_token', 'structure', 'auxiliary', 'resources' ), array_keys( $result ) ), $shape . '/' . $fault . ': media context has no hierarchy, credential or full-form fields' );
	if ( 'single' === $shape && 'children:1' === $fault ) {
		foreach ( array( 'parents', 'references:1', 'siblings:1', 'collections:1' ) as $retained_enrichment ) {
			enrichment_assert( in_array( $retained_enrichment, $db->reads, true ), 'view media context retains root ' . $retained_enrichment . ' enrichment' );
		}
	}
}

// Required root media enrichments remain fail-closed for both context APIs.
foreach ( array( array( 'single', 'versions:1' ), array( 'single', 'authors:1' ), array( 'edit', 'edit_versions:1' ), array( 'edit', 'edit_authors:1' ) ) as list( $shape, $fault ) ) {
	$db        = enrichment_reset( $shape );
	$db->fault = $fault;
	$result    = enrichment_media_context_response( $db );
	enrichment_failed( $db, $result );
}

foreach ( array( array( 'batch', 'readiness:0' ), array( 'batch', 'author_probe' ), array( 'single', 'readiness:1' ), array( 'single', 'localization_table' ), array( 'single', 'localization_table_root' ), array( 'edit', 'author_probe' ), array( 'edit', 'author_probe_late' ), array( 'edit', 'edit_media_type:1' ) ) as list( $shape, $fault ) ) {
	$db        = enrichment_reset( $shape );
	$db->fault = $fault;
	if ( 'localization_table_root' === $fault ) {
		$db->children = array();
		$db->fault    = 'localization_table';
	}
	if ( 'author_probe_late' === $fault ) {
		$db->fault            = 'author_probe';
		$db->fault_occurrence = 2;
	}
	if ( 'edit_media_type:1' === $fault ) {
		$db->children    = array();
		$db->versions[1] = array(
			array(
				'id'               => 101,
				'source_type'      => 'url',
				'source_value'     => 'https://synthetic.invalid/file.pdf',
				'version_role'     => 'main',
				'readiness_status' => 'ready',
			),
		);
	}
	$GLOBALS['item_read_policy_state']['localization_enabled'] = 'localization_table' === $db->fault;
	$result = enrichment_response( $db );
	enrichment_failed( $db, $result );
	if ( 'author_probe_late' === $fault ) {
		enrichment_assert( in_array( 'children:1', $db->reads, true ) && in_array( 'edit_types:2,3', $db->reads, true ) && in_array( 'edit_versions:2,3', $db->reads, true ), 'later editor author probe fails after prior child processing and descendant admission' );
	}
}

foreach ( array( false, true ) as $localization_enabled ) {
	$db                        = enrichment_reset( 'batch' );
	$db->selected_ids          = array( 1 );
	$db->items[2]['parent_id'] = 1;
	$db->items[3]['parent_id'] = 1;
	$db->items[5]['parent_id'] = 3;
	$GLOBALS['item_read_policy_state']['localization_enabled'] = $localization_enabled;
	$result = enrichment_response( $db );
	enrichment_assert( is_array( $result ) && array( 1 ) === array_column( $result['data'], 'id' ) && 1 === $result['total'] && 1 === $result['pages'], 'one-result catalogue list retains its pagination wrapper and selected identity' );
	enrichment_assert(
		! in_array( 'versions:2,3', $db->reads, true ) && ! in_array( 'references:2,3', $db->reads, true ) && ! in_array( 'children:3', $db->reads, true ) && ! in_array( 'source:2,3', $db->reads, true ),
		'one-result catalogue list must not enter recursive detail enrichment'
	);
	$list_children = array_merge( $result['data'][0]['structure'], $result['data'][0]['auxiliary'] );
	enrichment_assert( array( 2, 3 ) === array_column( $list_children, 'id' ) && 0 === $db->writes, 'one-result catalogue list retains direct child metadata in order without writes' );
	$db->reads = array();
	$detail    = ( new Free_Library_Item_Read_Service() )->get_item( 1 );
	enrichment_assert(
		is_array( $detail ) && in_array( 'versions:2,3', $db->reads, true ) && ! in_array( 'children:2', $db->reads, true ) && in_array( 'children:3', $db->reads, true ) && ! in_array( 'children:5', $db->reads, true ) && array( 5 ) === array_column( $detail['auxiliary'][1]['resources'] ?? array(), 'id' ),
		'the dedicated detail read retains recursive resources and the same nested identity'
	);
}

// Native zero/one flags bind independently to siblings; only the positive branch recurses.
foreach ( array( array( 0, 1 ), array( '0', '1' ) ) as list( $leaf_presence, $parent_presence ) ) {
	$db                           = enrichment_reset();
	$db->child_presence_overrides = array(
		2 => $leaf_presence,
		3 => $parent_presence,
		5 => $leaf_presence,
	);
	$GLOBALS['item_read_policy_state']['localization_enabled'] = true;
	$GLOBALS['item_read_policy_state']['editor']               = true;
	$result          = enrichment_response( $db );
	$presence_parent = (array) ( $result['auxiliary'][1] ?? array() );
	$presence_leaf   = (array) ( $result['auxiliary'][0] ?? array() );
	enrichment_assert( is_array( $result ) && array( 2, 3 ) === array_column( $result['auxiliary'], 'id' ) && array( 5 ) === array_column( $presence_parent['resources'], 'id' ), 'exact native presence flags preserve mixed sibling and descendant identities' );
	enrichment_assert( ! in_array( 'children:2', $db->reads, true ) && in_array( 'children:3', $db->reads, true ) && ! in_array( 'children:5', $db->reads, true ), 'proven leaves skip empty SQL at each level while a positive parent remains fresh' );
	enrichment_assert( false === strpos( wp_json_encode( $result ), '_fl_has_published_children' ), 'the private existence field is absent throughout root and nested editor-visible output' );
	enrichment_assert( ( new Free_Library_Localization_Service() )->get_source_hash( $db->items[2] ) === $presence_leaf['source_hash'], 'leaf canonical hash still comes from the unchanged physical source row' );
	enrichment_assert( ! array_key_exists( '_fl_has_published_children', Free_Library_Item_Row_Projection::project( array_merge( $db->items[2], array( '_fl_has_published_children' => 1 ) ) ) ), 'canonical physical row projection excludes the private query field' );
	enrichment_assert( 0 === $db->writes, 'presence preparation does not write' );
}

$db           = enrichment_reset();
$db->children = array( 1 => array( 2 ) );
$result       = enrichment_response( $db );
enrichment_assert( is_array( $result ) && array( 2 ) === array_column( $result['auxiliary'], 'id' ) && ! in_array( 'children:2', $db->reads, true ), 'a singleton leaf retains its output and skips the next empty child query' );

$throwing_presence = new class() {
	/**
	 * Fail if malformed raw state is ever coerced instead of rejected.
	 *
	 * @return string Never returned.
	 * @throws RuntimeException For an invalid scalar conversion.
	 */
	public function __toString(): string {
		return throw new RuntimeException( 'Synthetic raw presence must not be coerced.' );
	}
};
foreach ( array( 'missing', null, false, true, 2, '2', array(), $throwing_presence ) as $invalid_presence ) {
	$db                           = enrichment_reset();
	$db->child_presence_overrides = array( 3 => $invalid_presence );
	$result                       = enrichment_response( $db );
	enrichment_assert( is_wp_error( $result ) && 'catalogue_unavailable' === $result->get_error_code() && array( 'status' => 503 ) === $result->get_error_data() && 'The catalogue is temporarily unavailable.' === $result->get_error_message(), 'missing or malformed raw presence returns the existing generic whole-response 503' );
	enrichment_assert( 'children:1' === end( $db->reads ) && ! in_array( 'versions:2,3', $db->reads, true ) && ! in_array( 'children:3', $db->reads, true ) && 0 === $db->writes, 'invalid presence stops before later child preparation, recursion or writes' );
}

foreach ( array( 'single', 'batch', 'edit' ) as $shape ) {
	$db     = enrichment_reset( $shape );
	$result = enrichment_response( $db );
	enrichment_assert( is_array( $result ) && 0 === $db->writes, $shape . ': healthy public entry point has an array response without writes' );
	if ( 'batch' === $shape ) {
		enrichment_assert( array( 1, 4 ) === array_column( $result['data'], 'id' ) && 2 === $result['total'] && 1 === $result['pages'], 'healthy list retains pagination and item order' );
	} else {
		enrichment_assert( 1 === $result['id'] && 'Synthetic 1' === $result['title'], $shape . ': healthy single identity and title' );
	}
	enrichment_assert( array() === array_filter( $db->reads, static fn( $read ) => str_starts_with( $read, 'localization' ) || str_starts_with( $read, 'source:' ) ), 'both disabled features add no localization/source queries' );
}

$db          = enrichment_reset();
$db->empty   = true;
$db->columns = false;
$result      = enrichment_response( $db );
enrichment_assert( is_array( $result ) && array() === $result['versions'] && array() === $result['authors_full'] && array() === $result['terms'], 'healthy empty required reads and absent compatibility columns remain success' );
enrichment_assert( in_array( 'author_probe', $db->reads, true ) && in_array( 'readiness:0', $db->reads, true ), 'compatibility probes were actually read' );

$db                     = enrichment_reset();
$db->children           = array();
$db->language           = 'pl';
$db->localization_table = false;
$db->missing_source     = true;
$GLOBALS['item_read_policy_state']['localization_enabled'] = true;
$GLOBALS['item_read_policy_state']['editor']               = true;
$result = enrichment_response( $db );
enrichment_assert( is_array( $result ) && true === $result['fallback_used'] && 'en' === $result['resolved_language'] && 'pl' === $result['requested_language'] && array() === $result['localizations'], 'absent localization table and healthy null source reread retain language fallback' );
enrichment_assert( ( new Free_Library_Localization_Service() )->get_source_hash( $result ) === $result['source_hash'], 'healthy null source reread retains exact source-hash fallback' );

$db           = enrichment_reset();
$db->children = array();
$db->language = 'fr-ca';
$GLOBALS['item_read_policy_state']['localization_enabled'] = true;
$db->localizations[1]                                      = array(
	array(
		'id'                    => 10,
		'item_id'               => 1,
		'language_code'         => 'fr',
		'title'                 => 'Unpublished draft',
		'description'           => 'Unpublished text',
		'published_title'       => 'Texte publie',
		'published_description' => 'Texte public',
		'published_source_hash' => 'synthetic-hash',
		'published_revision'    => 2,
		'workflow_status'       => 'draft',
	),
);
$result = enrichment_response( $db );
enrichment_assert( is_array( $result ) && 'Texte publie' === $result['title'] && 'fr' === $result['resolved_language'] && true === $result['fallback_used'] && ! array_key_exists( 'localizations', $result ), 'regional fallback retains immutable public localization and omits working rows' );

$db = enrichment_reset();
$GLOBALS['item_read_policy_state']['variant_player_enabled'] = true;
$result = enrichment_response( $db );
enrichment_assert( is_array( $result ) && array() === $result['media_tracks'] && ! in_array( 'localization_table', $db->reads, true ), 'variant-only decoration preserves its table-query-free branch' );

$db              = enrichment_reset( 'batch' );
$db->children    = array();
$db->versions[1] = array(
	array(
		'id'                  => 101,
		'item_id'             => 1,
		'source_type'         => 'url',
		'source_value'        => 'https://synthetic.invalid/translated.pdf',
		'file_type'           => 'pdf',
		'is_encrypted'        => 0,
		'original_filename'   => 'synthetic.pdf',
		'language_code'       => 'de',
		'variant_label'       => '',
		'version_role'        => 'translated_document',
		'is_primary'          => 0,
		'readiness_status'    => 'ready',
		'playback_compatible' => 1,
	),
);
$service         = new Free_Library_Item_Read_Service();
$GLOBALS['item_read_policy_state']['localization_enabled'] = true;
foreach ( array( true, false ) as $variant_enabled ) {
	$db->availability_variant                                    = $variant_enabled;
	$GLOBALS['item_read_policy_state']['variant_player_enabled'] = $variant_enabled;
	$GLOBALS['item_read_policy_state']['variant_player_reads']   = 0;
	$result = $service->get_items(
		array(
			'available_in' => 'en',
			'count_total'  => false,
		)
	);
	enrichment_assert( is_array( $result ) && array( 1, 4 ) === array_column( $result['data'], 'id' ), 'filtered populated list retains its selected identities through actual localization' );
	enrichment_assert( 1 === $GLOBALS['item_read_policy_state']['variant_player_reads'], 'filtered populated list observes variant readiness only once through enrichment' );
	enrichment_assert( ( $variant_enabled ? array( 'en', 'de' ) : array( 'en' ) ) === $result['data'][0]['resource_languages'] && ( $variant_enabled ? array() !== $result['data'][0]['media_tracks'] : array() === $result['data'][0]['media_tracks'] ), 'the same service observes fresh opposite variant configuration for resource languages and media' );
	enrichment_assert( $GLOBALS['wpdb'] === $db && 0 === $db->writes && ! array_key_exists( 'source_hash', $result['data'][0] ) && ! array_key_exists( 'localizations', $result['data'][0] ), 'filtered composition preserves its driver, read-only and public hash/localization boundaries' );
}
enrichment_assert( in_array( 'localizations:1,4', $db->reads, true ), 'filtered composition uses the real localization data reader' );

$db                         = enrichment_reset();
$db->items[2]['visibility'] = 'private';
$db->items[2]['author_id']  = 88;
$db->children[2]            = array( 6 );
$result                     = enrichment_response( $db );
enrichment_assert( is_array( $result ) && ! in_array( 'children:2', $db->reads, true ), 'metadata-denied child is excluded before recursion' );

$db = enrichment_reset();
enrichment_seed_children( $db, 1, array( 2 ) );
enrichment_seed_children( $db, 2, array( 3 ) );
enrichment_seed_children( $db, 3, array( 5 ) );
enrichment_seed_children( $db, 5, array( 6 ) );
$result      = enrichment_response( $db );
$level_one   = $result['auxiliary'][0] ?? array();
$level_two   = $level_one['resources'][0] ?? array();
$level_three = $level_two['resources'][0] ?? array();
$level_four  = $level_three['resources'][0] ?? array();
enrichment_assert(
	is_array( $result ) && array( 2, 3, 5, 6 ) === array(
		(int) ( $level_one['id'] ?? 0 ),
		(int) ( $level_two['id'] ?? 0 ),
		(int) ( $level_three['id'] ?? 0 ),
		(int) ( $level_four['id'] ?? 0 ),
	),
	'a complete four-level public hierarchy remains available'
);
enrichment_assert(
	array() === array_filter( $db->queries, static fn( $query ): bool => false !== strpos( $query, 'WHERE parent_id = 6' ) ),
	'a fourth-level leaf does not add a fifth-level child query'
);

$depth_four_db           = enrichment_reset();
$depth_four_db->children = array();
$before_depth_queries    = count( $depth_four_db->queries );
$depth_four              = item_read_policy_invoke( new Free_Library_Item_Read_Service(), 'get_related_materials_recursive', array( 6, 4, '', '' ) );
$depth_four_query        = end( $depth_four_db->queries );
enrichment_assert(
	array() === $depth_four
		&& count( $depth_four_db->queries ) === $before_depth_queries + 1
		&& preg_match( "/^SELECT \\* FROM wp_free_library_items WHERE parent_id = 6 AND status = 'publish' ORDER BY menu_order ASC, id ASC LIMIT 1001$/", (string) $depth_four_query ),
	'depth four performs one bounded raw-child probe and returns empty when no fifth-level rows exist'
);
$before_overflow_queries = count( $depth_four_db->queries );
$depth_five              = item_read_policy_invoke( new Free_Library_Item_Read_Service(), 'get_related_materials_recursive', array( 6, 5, '', '' ) );
enrichment_assert(
	is_wp_error( $depth_five )
		&& 'catalogue_hierarchy_limit' === $depth_five->get_error_code()
		&& array( 'status' => 413 ) === $depth_five->get_error_data()
		&& count( $depth_four_db->queries ) === $before_overflow_queries,
	'depth greater than four returns the finite hierarchy-limit error before SQL'
);

$db = enrichment_reset();
enrichment_seed_children( $db, 1, array( 2 ) );
enrichment_seed_children( $db, 2, array( 3 ) );
enrichment_seed_children( $db, 3, array( 5 ) );
enrichment_seed_children( $db, 5, array( 6 ) );
enrichment_seed_children( $db, 6, array( 7 ) );
$context = enrichment_media_context_response( $db );
enrichment_assert(
	is_array( $context )
		&& array() === array_filter( $db->queries, static fn( $query ): bool => str_contains( $query, 'WHERE parent_id' ) || str_starts_with( $query, 'SELECT child.' ) ),
	'root media context preserves its finite response and skips an armed fifth-level hierarchy'
);
$db->reads         = array();
$db->queries       = array();
$result            = enrichment_response( $db );
$fifth_level_query = array_values( array_filter( $db->queries, static fn( $query ): bool => false !== strpos( $query, 'WHERE parent_id = 6' ) ) );
enrichment_assert(
	is_wp_error( $result )
		&& 'catalogue_hierarchy_limit' === $result->get_error_code()
		&& array( 'status' => 413 ) === $result->get_error_data()
		&& 1 === count( $fifth_level_query )
		&& ! str_contains( $fifth_level_query[0], 'EXISTS' )
		&& str_ends_with( $fifth_level_query[0], 'LIMIT 997' ),
	'an authorized fifth-level child refuses the whole public detail response after a bounded raw probe'
);
enrichment_assert(
	! in_array( 'versions:7', $db->reads, true )
		&& ! in_array( 'types:7', $db->reads, true )
		&& ! in_array( 'references:7', $db->reads, true ),
	'fifth-level overflow stops before child media, type or reference enrichment'
);

$db = enrichment_reset();
enrichment_seed_children( $db, 1, array( 2 ) );
enrichment_seed_children( $db, 2, array( 3 ) );
enrichment_seed_children( $db, 3, array( 5 ) );
enrichment_seed_children( $db, 5, array( 6 ) );
enrichment_seed_children( $db, 6, array( 7 ) );
enrichment_seed_child(
	$db,
	7,
	6,
	array(
		'visibility'    => 'private',
		'access_level'  => 'members',
		'author_id'     => 88,
		'sharing_token' => 'not-the-root-token',
	)
);
$result      = enrichment_response( $db );
$level_one   = $result['auxiliary'][0] ?? array();
$level_two   = $level_one['resources'][0] ?? array();
$level_three = $level_two['resources'][0] ?? array();
$level_four  = $level_three['resources'][0] ?? array();
enrichment_assert(
	is_array( $result )
		&& 6 === (int) ( $level_four['id'] ?? 0 )
		&& array() === ( $level_four['resources'] ?? null ),
	'a denied-only fifth-level row is omitted without refusing the complete four-level response'
);

// Raw child identities are validated before metadata filtering or enrichment.
$identity_cases = array(
	'duplicate'          => array(
		1 => array(
			array(
				'id'        => 2,
				'parent_id' => 1,
				'status'    => 'publish',
			),
			array(
				'id'        => 2,
				'parent_id' => 1,
				'status'    => 'publish',
			),
		),
	),
	'root reuse'         => array(
		1 => array(
			array(
				'id'        => 1,
				'parent_id' => 1,
				'status'    => 'publish',
			),
		),
	),
	'self parent'        => array(
		1 => array(
			array(
				'id'        => 200,
				'parent_id' => 200,
				'status'    => 'publish',
			),
		),
	),
	'bad parent'         => array(
		1 => array(
			array(
				'id'        => 2,
				'parent_id' => 9,
				'status'    => 'publish',
			),
		),
	),
	'malformed identity' => array(
		1 => array(
			array(
				'id'        => '02',
				'parent_id' => '1',
				'status'    => 'publish',
			),
		),
	),
	'cycle to root'      => array(
		1 => array(
			array(
				'id'        => 2,
				'parent_id' => 1,
				'status'    => 'publish',
			),
		),
		2 => array(
			array(
				'id'        => 1,
				'parent_id' => 2,
				'status'    => 'publish',
			),
		),
	),
);
foreach ( $identity_cases as $identity_case => $raw_rows_by_parent ) {
	$db                           = enrichment_reset();
	$db->raw_child_rows_by_parent = $raw_rows_by_parent;
	if ( isset( $raw_rows_by_parent[2] ) ) {
		$db->children[2] = array( 1 );
	}
	$result = enrichment_response( $db );
	enrichment_assert(
		is_wp_error( $result )
			&& 'catalogue_unavailable' === $result->get_error_code()
			&& array( 'status' => 503 ) === $result->get_error_data()
			&& 'The catalogue is temporarily unavailable.' === $result->get_error_message(),
		$identity_case . ': malformed or repeated hierarchy identity produces the finite whole-response 503'
	);
	enrichment_assert(
		'children:' . ( isset( $raw_rows_by_parent[2] ) ? 2 : 1 ) === end( $db->reads )
			&& ! in_array( 'versions:2,3', $db->reads, true )
			&& 0 === $db->writes,
		$identity_case . ': identity refusal stops before later child enrichment or writes'
	);
}

// A full four-level editor read probes depth four before touching a fifth row.
$db = enrichment_reset( 'edit' );
enrichment_seed_children( $db, 1, array( 2 ) );
enrichment_seed_children( $db, 2, array( 3 ) );
enrichment_seed_children( $db, 3, array( 5 ) );
enrichment_seed_children( $db, 5, array( 6 ) );
$result                = enrichment_response( $db );
$edit_terminal_queries = array_values( array_filter( $db->queries, static fn( $query ): bool => false !== strpos( $query, 'WHERE parent_id = 6' ) ) );
enrichment_assert(
	is_array( $result )
		&& array() === ( $result['auxiliary'][0]['auxiliary'][0]['auxiliary'][0]['auxiliary'][0]['auxiliary'] ?? null )
		&& 1 === count( $edit_terminal_queries )
		&& str_ends_with( $edit_terminal_queries[0], 'LIMIT 997' ),
	'edit depth four uses one bounded raw-child probe and returns a complete empty terminal level'
);
$db->children[6] = array( 7 );
enrichment_seed_child( $db, 7, 6 );
$db->reads             = array();
$db->queries           = array();
$result                = enrichment_response( $db );
$edit_terminal_queries = array_values( array_filter( $db->queries, static fn( $query ): bool => false !== strpos( $query, 'WHERE parent_id = 6' ) ) );
enrichment_assert(
	is_wp_error( $result )
		&& 'catalogue_hierarchy_limit' === $result->get_error_code()
		&& array( 'status' => 413 ) === $result->get_error_data()
		&& 1 === count( $edit_terminal_queries )
		&& str_ends_with( $edit_terminal_queries[0], 'LIMIT 997' )
		&& ! in_array( 'edit_types:7', $db->reads, true )
		&& ! in_array( 'edit_versions:7', $db->reads, true )
		&& ! in_array( 'edit_authors:7', $db->reads, true ),
	'an editable fifth-level row refuses the whole response before child type, version or author reads'
);
$before_edit_depth_five = count( $db->queries );
$edit_depth_five        = item_read_policy_invoke( new Free_Library_Item_Read_Service(), 'get_related_materials_for_edit_recursive', array( 6, 5 ) );
enrichment_assert(
	is_wp_error( $edit_depth_five )
		&& 'catalogue_hierarchy_limit' === $edit_depth_five->get_error_code()
		&& array( 'status' => 413 ) === $edit_depth_five->get_error_data()
		&& 0 === count( $db->queries ) - $before_edit_depth_five,
	'edit depth greater than four returns the finite hierarchy-limit error before SQL'
);

// The operation-local raw row budget includes hidden rows and spans branches.
$wide_ids = range( 100, 1099 );
$db       = enrichment_reset();
enrichment_seed_children( $db, 1, $wide_ids );
$result         = enrichment_response( $db );
$wide_query     = array_values( array_filter( $db->queries, static fn( $query ): bool => str_starts_with( $query, 'SELECT child.*' ) ) );
$wide_child_ids = is_array( $result ) ? array_column( $result['auxiliary'] ?? array(), 'id' ) : array();
enrichment_assert(
	is_array( $result )
		&& 1000 === count( $wide_child_ids )
		&& 100 === (int) ( $wide_child_ids[0] ?? 0 )
		&& 1099 === (int) ( $wide_child_ids[999] ?? 0 )
		&& 1 === count( $wide_query )
		&& str_ends_with( $wide_query[0], 'LIMIT 1001' ),
	'a single wide hierarchy admits exactly one thousand ordered raw child rows'
);

$overwide_ids = range( 2000, 3000 );
$db           = enrichment_reset();
enrichment_seed_children( $db, 1, $overwide_ids );
enrichment_seed_child(
	$db,
	3000,
	1,
	array(
		'visibility'    => 'private',
		'access_level'  => 'members',
		'author_id'     => 88,
		'sharing_token' => 'unavailable-overflow-token',
	)
);
$result         = enrichment_response( $db );
$overwide_query = array_values( array_filter( $db->queries, static fn( $query ): bool => str_starts_with( $query, 'SELECT child.*' ) ) );
enrichment_assert(
	is_wp_error( $result )
		&& 'catalogue_hierarchy_limit' === $result->get_error_code()
		&& array( 'status' => 413 ) === $result->get_error_data()
		&& 1 === count( $overwide_query )
		&& str_ends_with( $overwide_query[0], 'LIMIT 1001' )
		&& ! in_array( 'versions:' . implode( ',', $overwide_ids ), $db->reads, true )
		&& ! in_array( 'types:' . implode( ',', $overwide_ids ), $db->reads, true ),
	'a single wide hierarchy refuses one thousand and one raw rows, including a hidden row, before child enrichment'
);

$first_branch  = range( 4000, 4499 );
$second_branch = range( 10000, 10499 );
$db            = enrichment_reset();
enrichment_seed_children( $db, 1, $first_branch );
enrichment_seed_children( $db, 4000, $second_branch );
$result       = enrichment_response( $db );
$nested_query = array_values( array_filter( $db->queries, static fn( $query ): bool => false !== strpos( $query, 'WHERE child.parent_id = 4000' ) ) );
$first_node   = $result['auxiliary'][0] ?? array();
enrichment_assert(
	is_array( $result )
		&& 500 === count( $result['auxiliary'] ?? array() )
		&& 500 === count( $first_node['resources'] ?? array() )
		&& 1 === count( $nested_query )
		&& str_ends_with( $nested_query[0], 'LIMIT 501' ),
	'a nested hierarchy admits five hundred plus five hundred raw rows within the shared one-thousand-row budget'
);

$nested_overflow = range( 20000, 20500 );
$db              = enrichment_reset();
enrichment_seed_children( $db, 1, $first_branch );
enrichment_seed_children( $db, 4000, $nested_overflow );
enrichment_seed_child(
	$db,
	20500,
	4000,
	array(
		'visibility'    => 'private',
		'access_level'  => 'members',
		'author_id'     => 88,
		'sharing_token' => 'unavailable-nested-token',
	)
);
$result                  = enrichment_response( $db );
$nested_overflow_queries = array_values( array_filter( $db->queries, static fn( $query ): bool => false !== strpos( $query, 'WHERE child.parent_id = 4000' ) ) );
enrichment_assert(
	is_wp_error( $result )
		&& 'catalogue_hierarchy_limit' === $result->get_error_code()
		&& array( 'status' => 413 ) === $result->get_error_data()
		&& 1 === count( $nested_overflow_queries )
		&& str_ends_with( $nested_overflow_queries[0], 'LIMIT 501' )
		&& ! in_array( 'versions:' . implode( ',', $nested_overflow ), $db->reads, true )
		&& ! in_array( 'types:' . implode( ',', $nested_overflow ), $db->reads, true ),
	'a nested hierarchy refuses the one-thousand-and-first raw row before filtering or enriching its fetched sibling set'
);

$db = enrichment_reset( 'batch' );
enrichment_seed_children( $db, 1, range( 30000, 30499 ) );
enrichment_seed_children( $db, 4, range( 30500, 30999 ) );
$result              = enrichment_response( $db );
$batch_child_queries = array_values( array_filter( $db->queries, static fn( $query ): bool => str_starts_with( $query, 'SELECT * FROM wp_free_library_items WHERE parent_id IN' ) ) );
$listed_children     = is_array( $result ) ? array_merge( $result['data'][0]['structure'] ?? array(), $result['data'][0]['auxiliary'] ?? array(), $result['data'][1]['structure'] ?? array(), $result['data'][1]['auxiliary'] ?? array() ) : array();
enrichment_assert(
	is_array( $result )
		&& array( 1, 4 ) === array_column( $result['data'], 'id' )
		&& 1000 === count( $listed_children )
		&& 1 === count( $batch_child_queries )
		&& str_ends_with( $batch_child_queries[0], 'LIMIT 1001' ),
	'a catalogue list admits one thousand ordered direct child rows across its selected roots'
);

$db = enrichment_reset( 'batch' );
enrichment_seed_children( $db, 1, range( 40000, 40499 ) );
enrichment_seed_children( $db, 4, range( 40500, 41000 ) );
enrichment_seed_child(
	$db,
	41000,
	4,
	array(
		'visibility'    => 'private',
		'access_level'  => 'members',
		'author_id'     => 88,
		'sharing_token' => 'unavailable-list-token',
	)
);
$result                 = enrichment_response( $db );
$batch_overflow_queries = array_values( array_filter( $db->queries, static fn( $query ): bool => str_starts_with( $query, 'SELECT * FROM wp_free_library_items WHERE parent_id IN' ) ) );
enrichment_assert(
	is_wp_error( $result )
		&& 'catalogue_hierarchy_limit' === $result->get_error_code()
		&& array( 'status' => 413 ) === $result->get_error_data()
		&& 1 === count( $batch_overflow_queries )
		&& str_ends_with( $batch_overflow_queries[0], 'LIMIT 1001' )
		&& ! in_array( 'types:' . implode( ',', array_merge( range( 40000, 40499 ), range( 40500, 41000 ) ) ), $db->reads, true ),
	'a catalogue list returns a whole-response 413 for one thousand and one raw direct children before child type enrichment'
);

$db                        = enrichment_reset( 'batch' );
$db->items[4]['parent_id'] = 1;
enrichment_seed_children( $db, 1, array( 4 ) );
$result = enrichment_response( $db );
enrichment_assert(
	is_array( $result )
		&& array( 1, 4 ) === array_column( $result['data'], 'id' )
		&& array( 4 ) === array_column( array_merge( $result['data'][0]['structure'] ?? array(), $result['data'][0]['auxiliary'] ?? array() ), 'id' ),
	'a direct child may also appear as a separately selected list root because batch traversal begins with an empty seen set'
);

// Output limits use compact default JSON bytes and apply to complete public data.
item_read_policy_reset();
$guard_service = new Free_Library_Item_Read_Service();
$exact_payload = array( 'x' => str_repeat( 'a', 4194296 ) );
$exact_json    = wp_json_encode( $exact_payload );
$exact_guard   = item_read_policy_invoke( $guard_service, 'item_response_budget_error', array( $exact_payload ) );
enrichment_assert(
	is_string( $exact_json )
		&& 4194304 === strlen( $exact_json )
		&& null === $exact_guard,
	'the exact four-mebibyte compact JSON boundary is accepted'
);
unset( $exact_payload, $exact_json );
$over_payload = array( 'x' => str_repeat( 'a', 4194297 ) );
$over_json    = wp_json_encode( $over_payload );
$over_guard   = item_read_policy_invoke( $guard_service, 'item_response_budget_error', array( $over_payload ) );
enrichment_assert(
	is_string( $over_json )
		&& 4194305 === strlen( $over_json )
		&& is_wp_error( $over_guard )
		&& 'catalogue_output_limit' === $over_guard->get_error_code()
		&& array( 'status' => 413 ) === $over_guard->get_error_data(),
	'one compact JSON byte above four mebibytes receives the finite output-limit 413'
);
unset( $over_payload, $over_json );
foreach ( array( 'false', 'throw' ) as $encode_mode ) {
	$GLOBALS['item_read_policy_state']['json_encode_mode'] = $encode_mode;
	$encode_error = item_read_policy_invoke( $guard_service, 'item_response_budget_error', array( array( 'x' => 'synthetic' ) ) );
	enrichment_assert(
		is_wp_error( $encode_error )
			&& 'catalogue_unavailable' === $encode_error->get_error_code()
			&& array( 'status' => 503 ) === $encode_error->get_error_data(),
		$encode_mode . ' JSON encoding failure returns the generic whole-response availability error'
	);
}
$GLOBALS['item_read_policy_state']['json_encode_mode'] = 'normal';

foreach ( array( 'single', 'edit' ) as $shape ) {
	$db                          = enrichment_reset( $shape );
	$db->children                = array();
	$db->items[1]['description'] = str_repeat( 'x', 4200000 );
	$result                      = enrichment_response( $db );
	enrichment_assert(
		is_wp_error( $result )
			&& 'catalogue_output_limit' === $result->get_error_code()
			&& array( 'status' => 413 ) === $result->get_error_data()
			&& ! is_array( $result ),
		$shape . ' full item response refuses an oversized final projection without partial data'
	);
	unset( $result, $db );

	$db                          = enrichment_reset( $shape );
	$db->children                = array();
	$db->items[1]['description'] = str_repeat( 'x', 4200000 );
	$context                     = enrichment_media_context_response( $db );
	enrichment_assert(
		is_array( $context )
			&& ! array_key_exists( 'description', $context )
			&& strlen( (string) wp_json_encode( $context ) ) < 4194304,
		$shape . ' media context excludes its unused oversized description before applying the response byte guard'
	);
	unset( $context, $db );
}

$db                          = enrichment_reset( 'batch' );
$db->children                = array();
$db->items[1]['description'] = str_repeat( 'x', 4200000 );
$batch_service               = new Free_Library_Item_Read_Service();
$result                      = $batch_service->get_items( array( 'count_total' => true ) );
enrichment_assert(
	is_wp_error( $result )
		&& 'catalogue_output_limit' === $result->get_error_code()
		&& array( 'status' => 413 ) === $result->get_error_data()
		&& ! in_array( 'catalogue_count', $db->reads, true ),
	'catalogue list refuses oversized data before issuing its optional total-count query'
);

$db              = enrichment_reset();
$db->children    = array();
$db->versions[1] = array(
	array(
		'id'                  => 101,
		'item_id'             => 1,
		'source_type'         => 'youtube',
		'source_value'        => 'AbCdEf12345',
		'file_type'           => 'video',
		'is_encrypted'        => 0,
		'original_filename'   => 'synthetic.mp4',
		'language_code'       => 'en',
		'variant_label'       => '',
		'version_role'        => 'main',
		'is_primary'          => 1,
		'readiness_status'    => 'ready',
		'playback_compatible' => 1,
	),
);
$result          = enrichment_response( $db );
enrichment_assert( is_array( $result ) && 101 === $result['versions'][0]['id'] && 'AbCdEf12345' === $result['youtube_id'], 'healthy finalized media and derived provider hint survive required read guards' );
$db->items[1]['access_level'] = 'public_view_private_access';
$result                       = enrichment_response( $db );
enrichment_assert( is_array( $result ) && 'Synthetic 1' === $result['title'] && array() === $result['versions'] && null === $result['youtube_id'] && array() === $result['assets'], 'content denial preserves metadata while redacting finalized media and provider hints' );

$db                = enrichment_reset( 'edit' );
$db->columns       = false;
$db->missing_types = array( 2, 3 );
$result            = enrichment_response( $db );
enrichment_assert( is_array( $result ) && array() === $result['authors'] && array() === $result['versions'] && array() === $result['collections'] && array() === $result['terms'] && array() === $result['structure'] && array() === $result['auxiliary'], 'healthy empty editor reads and absent optional author order remain success' );
enrichment_assert( in_array( 'edit_types:2,3', $db->reads, true ) && ! in_array( 'edit_versions:2', $db->reads, true ) && ! in_array( 'edit_versions:2,3', $db->reads, true ) && ! in_array( 'children:3', $db->reads, true ), 'healthy absent child types still skip only those children before later reads' );

$db              = enrichment_reset( 'edit' );
$db->children    = array();
$db->media_type  = null;
$db->versions[1] = array(
	array(
		'id'               => 101,
		'source_type'      => 'url',
		'source_value'     => 'https://synthetic.invalid/file.pdf',
		'version_role'     => 'main',
		'readiness_status' => 'ready',
	),
);
$result          = enrichment_response( $db );
enrichment_assert( is_array( $result ) && 'url' === $result['source_type'] && 'https://synthetic.invalid/file.pdf' === $result['source_value'] && 1 === count( $result['versions'] ) && in_array( 'edit_media_type:1', $db->reads, true ), 'healthy null optional editor media type preserves canonical media fallback' );

$db        = enrichment_reset( 'edit' );
$db->fault = 'item:1';
$result    = enrichment_response( $db );
enrichment_assert( is_wp_error( $result ) && 'db_error' === $result->get_error_code() && array( 'status' => 500 ) === $result->get_error_data() && 1 === count( $db->reads ) && 0 === $db->writes, 'editor root lookup failure preserves its existing500 without later reads' );
$db        = enrichment_reset( 'edit' );
$db->fault = 'item:1';
$db->mode  = 'null';
$result    = enrichment_response( $db );
enrichment_assert( is_wp_error( $result ) && 'rest_item_not_found' === $result->get_error_code() && array( 'status' => 404 ) === $result->get_error_data() && 1 === count( $db->reads ) && 0 === $db->writes, 'healthy missing editor root preserves its existing404 without later reads' );

// Compose actual prepared localization with the finite direct-child outline.
$prepare_outline_localization = static function (): Item_Read_Enrichment_DB {
	$db = enrichment_reset();
	enrichment_seed_children( $db, 1, array( 2 ) );
	enrichment_seed_child(
		$db,
		2,
		1,
		array(
			'menu_order'    => 0,
			'language_code' => 'EN',
			'title'         => 'Canonical source title',
			'description'   => 'private-source-body',
		)
	);
	$GLOBALS['item_read_policy_state']['localization_enabled'] = true;
	$db->localizations[2]                                      = array(
		array(
			'id'                    => 20,
			'item_id'               => 2,
			'language_code'         => 'fr',
			'title'                 => 'Working title must stay private',
			'description'           => 'private-working-body',
			'published_title'       => 'Published base-locale title',
			'published_description' => 'private-published-body',
			'published_source_hash' => 'private-localization-hash',
			'published_revision'    => 2,
			'workflow_status'       => 'draft',
		),
	);
	return $db;
};
foreach ( array(
	'fr-ca' => 'Published base-locale title',
	''      => 'Canonical source title',
) as $requested_outline_language => $expected_outline_title ) {
	$db      = $prepare_outline_localization();
	$outline = ( new Free_Library_Item_Read_Service() )->get_item_outline( 1, '', 25, '', $requested_outline_language );
	enrichment_assert( is_array( $outline ) && array( 'schema', 'parent_id', 'items', 'next_cursor' ) === array_keys( $outline ) && null === $outline['next_cursor'], 'real localized outline retains its exact finite envelope' );
	enrichment_assert(
		array(
			array(
				'id'                 => 2,
				'title'              => $expected_outline_title,
				'slug'               => 'synthetic-2',
				'type_name'          => 'Document',
				'type_slug'          => 'document',
				'kind'               => 'auxiliary',
				'hierarchy_included' => false,
			),
		) === $outline['items'],
		'real outline decoration selects published base-locale or canonical source title and retains exactly seven wire fields'
	);
	enrichment_assert( in_array( 'localizations:2', $db->reads, true ) && in_array( 'source:2', $db->reads, true ) && 0 === $db->writes, 'real outline composition performs its existing required localization/hash reads without writes' );
}
$db        = $prepare_outline_localization();
$db->fault = 'localizations:2';
$result    = ( new Free_Library_Item_Read_Service() )->get_item_outline( 1, '', 25, '', 'fr-ca' );
enrichment_failed( $db, $result );

echo "Item-read enrichment failure regression passed.\n";
