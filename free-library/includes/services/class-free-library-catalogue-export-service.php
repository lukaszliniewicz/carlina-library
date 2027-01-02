<?php
/**
 * Read-only portable catalogue export.
 *
 * Streams every catalogue section as bounded keyset pages of hashable record
 * lines. The service owns no REST or WP-CLI surface and performs no write.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/core/class-free-library-derived-editions.php';

if ( ! class_exists( 'Free_Library_Database' ) ) {
	require_once dirname( __DIR__ ) . '/class-free-library-database.php';
}
if ( ! class_exists( 'Free_Library_Db_Result' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-db-result.php';
}
if ( ! class_exists( 'Free_Library_Policy_Service' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-policy-service.php';
}

/**
 * One deterministic, administrator-only projection of the whole catalogue.
 *
 * Records are delivered per section in a fixed order through opaque keyset
 * cursors. Every record is a plain JSON object with a portable identifier and
 * an `origin` envelope; no WordPress user identifier, credential, provider
 * locator or absolute path is ever placed in one.
 */
final class Free_Library_Catalogue_Export_Service {

	/** Public format identifier of the contract. */
	public const FORMAT = 'carlina-library-catalogue';

	/** Contract schema version. */
	public const SCHEMA_VERSION = 1;

	/** Default REST page size. */
	public const DEFAULT_PER_PAGE = 100;

	/** Largest admitted REST page size. */
	public const MAX_PER_PAGE = 500;

	/** Records per internal page while streaming. */
	private const STREAM_PAGE_SIZE = 500;

	/** Largest single fetch batch for sections enriched after the row read. */
	private const MAX_ENRICHED_BATCH = 100;

	/** Largest admitted canonical record line, in bytes. */
	public const MAX_RECORD_BYTES = 2097152;

	/** Largest admitted page envelope, in bytes. */
	public const MAX_PAGE_BYTES = 4194304;

	/** Largest admitted cursor, in bytes. */
	public const MAX_CURSOR_BYTES = 512;

	/** Fixed section delivery order. */
	public const SECTIONS = array(
		'languages',
		'terms',
		'authors',
		'collections',
		'collection_items',
		'items',
		'item_versions',
		'item_relations',
		'tocs',
		'localizations',
		'media',
	);

	/**
	 * Object keys dropped from free-form JSON values.
	 *
	 * Credentials, principals, provider locators, filesystem paths and LMS
	 * state are never useful catalogue content and may not leave the server
	 * even inside an opaque blob.
	 */
	private const FORBIDDEN_JSON_KEYS = array(
		'access_token',
		'api_key',
		'author_id',
		'author_ids',
		'claimed_by',
		'client_secret',
		'curated_by',
		'draft_updated_by',
		'drive_file_id',
		'encryption_key',
		'external_source_id',
		'file_path',
		'google_drive_folder_id',
		'handed_in',
		'lease_token',
		'network_user_id',
		'owner_user_id',
		'password',
		'path',
		'published_by',
		'refresh_token',
		'returned',
		'reviewer_id',
		'secret',
		'session_token',
		'share_token',
		'sharing_token',
		'source_metadata',
		'source_value',
		'token',
		'translator_id',
		'user_id',
		'user_ids',
	);

	/** What the public scope adds where versions are read: a waiting edition is not public. */
	private const NOT_WAITING = "v.readiness_status <> 'waiting'";

	/** Either scope lists a recording once, and not each of its files. */
	private const NOT_A_PART = "v.readiness_status <> 'part'";

	/**
	 * Selected scope.
	 *
	 * @var 'all'|'public'
	 */
	private string $scope;

	/**
	 * Compiled anonymous item predicates, retained per instance.
	 *
	 * @var string|null
	 */
	private ?string $public_item_where = null;

	/**
	 * Request-local anonymous index specification.
	 *
	 * @var object|null
	 */
	private $anonymous_spec = null;

	/**
	 * Installation media-reference key, derived once.
	 *
	 * @var string|null
	 */
	private ?string $media_key = null;

	/**
	 * Create one export view.
	 *
	 * @param mixed $scope `all` (default) or `public`.
	 * @throws InvalidArgumentException When the scope is not contracted.
	 */
	public function __construct( $scope = 'all' ) {
		if ( ! is_string( $scope ) || ! in_array( $scope, array( 'all', 'public' ), true ) ) {
			throw new InvalidArgumentException( 'Unknown catalogue export scope.' );
		}
		$this->scope = $scope;
	}

	/**
	 * Return the fixed section names in delivery order.
	 *
	 * @return array<int,string>
	 */
	public static function sections(): array {
		return self::SECTIONS;
	}

	/**
	 * Build the manifest with a per-section exact count and watermark.
	 *
	 * The manifest never scans records: each section contributes one bounded
	 * aggregate query over exactly the rows it may deliver.
	 *
	 * @param mixed $only_section Optional single section.
	 * @return array<string,mixed>|WP_Error Manifest or finite refusal.
	 */
	public function manifest( $only_section = null ) {
		if ( null !== $only_section && ( ! is_string( $only_section ) || ! in_array( $only_section, self::SECTIONS, true ) ) ) {
			return $this->error( 'catalogue_export_invalid_section' );
		}
		$settings = $this->settings();
		if ( is_wp_error( $settings ) ) {
			return $settings;
		}
		$sections = array();
		foreach ( self::SECTIONS as $section ) {
			if ( null !== $only_section && $section !== $only_section ) {
				continue;
			}
			$aggregate = $this->aggregate( $section );
			if ( is_wp_error( $aggregate ) ) {
				return $aggregate;
			}
			$sections[] = array(
				'name'         => $section,
				'record_count' => $aggregate['count'],
				'watermark'    => $this->watermark( $section, $aggregate ),
			);
		}
		return array(
			'format'         => self::FORMAT,
			'schema_version' => self::SCHEMA_VERSION,
			'scope'          => $this->scope,
			'generated_at'   => gmdate( 'Y-m-d\TH:i:s\Z' ),
			'settings'       => $settings,
			'sections'       => $sections,
			'limits'         => array(
				'per_page_default' => self::DEFAULT_PER_PAGE,
				'per_page_max'     => self::MAX_PER_PAGE,
				'record_bytes'     => self::MAX_RECORD_BYTES,
				'page_bytes'       => self::MAX_PAGE_BYTES,
			),
		);
	}

	/**
	 * Read one bounded page of one section.
	 *
	 * @param mixed $section  Section name.
	 * @param mixed $cursor   Opaque cursor from a previous page, or null.
	 * @param mixed $per_page Requested page size.
	 * @return array<string,mixed>|WP_Error Page envelope or finite refusal.
	 */
	public function read_page( $section, $cursor = null, $per_page = self::DEFAULT_PER_PAGE ) {
		if ( ! is_string( $section ) || ! in_array( $section, self::SECTIONS, true ) ) {
			return $this->error( 'catalogue_export_invalid_section' );
		}
		if ( ! is_int( $per_page ) || $per_page < 1 || $per_page > self::MAX_PER_PAGE ) {
			return $this->error( 'catalogue_export_invalid_per_page' );
		}
		$aggregate = $this->aggregate( $section );
		if ( is_wp_error( $aggregate ) ) {
			return $aggregate;
		}
		$watermark = $this->watermark( $section, $aggregate );
		$after     = array();
		if ( null !== $cursor && '' !== $cursor ) {
			$decoded = $this->decode_cursor( $cursor, $section );
			if ( is_wp_error( $decoded ) ) {
				return $decoded;
			}
			if ( ! hash_equals( $watermark, $decoded['watermark'] ) ) {
				return $this->error( 'catalogue_export_changed' );
			}
			$after = $decoded['after'];
		}

		$records    = array();
		$digests    = array();
		$page_bytes = 0;
		$refusal    = null;
		$result     = $this->fetch(
			$section,
			$after,
			$per_page,
			function ( array $record ) use ( &$records, &$digests, &$page_bytes, &$refusal ): bool {
				$line = $this->canonical_json( $record );
				if ( ! is_string( $line ) ) {
					$refusal = $this->error( 'catalogue_export_encoding_failed' );
					return false;
				}
				if ( strlen( $line ) > self::MAX_RECORD_BYTES ) {
					$refusal = $this->error( 'catalogue_export_record_too_large' );
					return false;
				}
				if ( array() !== $records && $page_bytes + strlen( $line ) > self::MAX_PAGE_BYTES ) {
					$refusal = $this->error( 'catalogue_export_page_too_large' );
					return false;
				}
				$records[]   = $record;
				$digests[]   = hash( 'sha256', $line );
				$page_bytes += strlen( $line );
				return true;
			}
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( is_wp_error( $refusal ) ) {
			return $refusal;
		}

		$page = array(
			'format'         => self::FORMAT,
			'schema_version' => self::SCHEMA_VERSION,
			'scope'          => $this->scope,
			'section'        => $section,
			'watermark'      => $watermark,
			'cursor'         => null === $cursor || '' === $cursor ? null : $cursor,
			'next_cursor'    => $result['complete'] || null === $result['last'] ? null : $this->encode_cursor( $section, $result['last'], $watermark ),
			'record_count'   => count( $records ),
			'records'        => $records,
			'page_sha256'    => hash( 'sha256', implode( '', array_map( static function ( string $digest ): string { return $digest . "\n"; }, $digests ) ) ),
		);
		// Measure the REST wire encoding (WordPress escapes Unicode and slashes
		// by default), not the canonical record form, so the cap bounds what a
		// client actually receives.
		$wire = wp_json_encode( $page );
		if ( ! is_string( $wire ) ) {
			return $this->error( 'catalogue_export_encoding_failed' );
		}
		if ( strlen( $wire ) > self::MAX_PAGE_BYTES ) {
			return $this->error( 'catalogue_export_page_too_large' );
		}
		return $page;
	}

	/**
	 * Stream every selected section as NDJSON through one bounded callback.
	 *
	 * The callback receives one complete line at a time, including its final
	 * newline. At most one fetch batch is held at a time (500 rows, or 100 for
	 * the enriched item and TOC sections), and each line is emitted before the
	 * next record is read.
	 *
	 * @param callable $emit Receives each line; a false answer stops delivery.
	 * @param mixed    $only_section Optional single section.
	 * @return true|WP_Error Completion or finite refusal.
	 */
	public function stream( callable $emit, $only_section = null ) {
		if ( null !== $only_section && ( ! is_string( $only_section ) || ! in_array( $only_section, self::SECTIONS, true ) ) ) {
			return $this->error( 'catalogue_export_invalid_section' );
		}
		$manifest = $this->manifest( $only_section );
		if ( is_wp_error( $manifest ) ) {
			return $manifest;
		}
		if ( ! $this->emit_line( $emit, array( 'type' => 'manifest', 'manifest' => $manifest ) ) ) {
			return $this->error( 'catalogue_export_output_failed' );
		}

		$document_context = hash_init( 'sha256' );
		$total_records    = 0;
		foreach ( $manifest['sections'] as $entry ) {
			$section      = $entry['name'];
			$watermark    = $entry['watermark'];
			$section_hash = hash_init( 'sha256' );
			$section_rows = 0;
			if ( ! $this->emit_line(
				$emit,
				array(
					'type'         => 'section_start',
					'section'      => $section,
					'record_count' => $entry['record_count'],
					'watermark'    => $watermark,
				)
			) ) {
				return $this->error( 'catalogue_export_output_failed' );
			}
			$after        = array();
			$stopped      = false;
			$stream_error = null;
			do {
				$result = $this->fetch(
					$section,
					$after,
					self::STREAM_PAGE_SIZE,
					function ( array $record ) use ( $emit, $section, $section_hash, &$section_rows, &$stopped, &$stream_error ): bool {
						$line = $this->canonical_json( $record );
						if ( ! is_string( $line ) ) {
							$stopped      = true;
							$stream_error = 'catalogue_export_encoding_failed';
							return false;
						}
						if ( strlen( $line ) > self::MAX_RECORD_BYTES ) {
							$stopped      = true;
							$stream_error = 'catalogue_export_record_too_large';
							return false;
						}
						$digest = hash( 'sha256', $line );
						hash_update( $section_hash, $digest . "\n" );
						++$section_rows;
						if ( ! $this->emit_line( $emit, array( 'type' => 'record', 'section' => $section, 'record' => $record, 'record_sha256' => $digest ) ) ) {
							$stopped      = true;
							$stream_error = 'catalogue_export_output_failed';
							return false;
						}
						return true;
					}
				);
				if ( is_wp_error( $result ) ) {
					return $result;
				}
				if ( $stopped ) {
					return $this->error( is_string( $stream_error ) ? $stream_error : 'catalogue_export_output_failed' );
				}
				$after = null === $result['last'] ? $after : $result['last'];
			} while ( ! $result['complete'] );

			$recheck = $this->aggregate( $section );
			if ( is_wp_error( $recheck ) ) {
				return $recheck;
			}
			if ( ! hash_equals( $watermark, $this->watermark( $section, $recheck ) ) || $section_rows !== $entry['record_count'] ) {
				return $this->error( 'catalogue_export_changed' );
			}
			$section_digest = hash_final( $section_hash );
			hash_update( $document_context, $section . ':' . $section_digest . "\n" );
			$total_records += $section_rows;
			if ( ! $this->emit_line(
				$emit,
				array(
					'type'           => 'section_end',
					'section'        => $section,
					'record_count'   => $section_rows,
					'section_sha256' => $section_digest,
				)
			) ) {
				return $this->error( 'catalogue_export_output_failed' );
			}
		}
		if ( ! $this->emit_line(
			$emit,
			array(
				'type'            => 'end',
				'sections'        => count( $manifest['sections'] ),
				'record_count'    => $total_records,
				'document_sha256' => hash_final( $document_context ),
			)
		) ) {
			return $this->error( 'catalogue_export_output_failed' );
		}
		return true;
	}

	/**
	 * Serialize and forward one stream line.
	 *
	 * @param callable            $emit Line consumer.
	 * @param array<string,mixed> $line Line object.
	 * @return bool Whether the consumer accepted the line.
	 */
	private function emit_line( callable $emit, array $line ): bool {
		$json = $this->canonical_json( $line );
		if ( ! is_string( $json ) ) {
			return false;
		}
		return false !== $emit( $json . "\n" );
	}

	/**
	 * Encode one opaque cursor bound to its section, scope and watermark.
	 *
	 * @param string         $section Section name.
	 * @param array<int,int> $after Last delivered native key.
	 * @param string         $watermark Section watermark.
	 * @return string
	 */
	private function encode_cursor( string $section, array $after, string $watermark ): string {
		$payload = wp_json_encode(
			array(
				'v'         => 1,
				'section'   => $section,
				'scope'     => $this->scope,
				'watermark' => $watermark,
				'after'     => array_values( $after ),
			)
		);
		return rtrim( strtr( base64_encode( (string) $payload ), '+/', '-_' ), '=' );
	}

	/**
	 * Decode and validate one cursor for an exact section and scope.
	 *
	 * @param mixed  $cursor Candidate cursor.
	 * @param string $section Expected section.
	 * @return array{watermark:string,after:array<int,int>}|WP_Error
	 */
	private function decode_cursor( $cursor, string $section ) {
		$invalid = $this->error( 'catalogue_export_invalid_cursor' );
		if ( ! is_string( $cursor ) || '' === $cursor || strlen( $cursor ) > self::MAX_CURSOR_BYTES || 1 !== preg_match( '/\A[A-Za-z0-9_-]+\z/', $cursor ) ) {
			return $invalid;
		}
		$padded  = strtr( $cursor, '-_', '+/' );
		$padded .= str_repeat( '=', ( 4 - strlen( $padded ) % 4 ) % 4 );
		$raw     = base64_decode( $padded, true );
		if ( ! is_string( $raw ) || '' === $raw ) {
			return $invalid;
		}
		try {
			$payload = json_decode( $raw, true, 4, JSON_THROW_ON_ERROR );
		} catch ( JsonException $error ) {
			return $invalid;
		}
		if ( ! is_array( $payload ) || array( 'v', 'section', 'scope', 'watermark', 'after' ) !== array_keys( $payload ) ) {
			return $invalid;
		}
		if ( 1 !== $payload['v'] || $section !== $payload['section'] || $this->scope !== $payload['scope'] || ! is_string( $payload['watermark'] ) || 1 !== preg_match( '/\A[0-9a-f]{64}\z/', $payload['watermark'] ) || ! is_array( $payload['after'] ) || ! array_is_list( $payload['after'] ) ) {
			return $invalid;
		}
		$after = array();
		foreach ( $payload['after'] as $part ) {
			if ( ! is_int( $part ) || $part < 0 ) {
				return $invalid;
			}
			$after[] = $part;
		}
		if ( count( $after ) !== $this->cursor_arity( $section ) ) {
			return $invalid;
		}
		return array(
			'watermark' => $payload['watermark'],
			'after'     => $after,
		);
	}

	/**
	 * Native key arity of one section's cursor.
	 *
	 * @param string $section Section name.
	 * @return int
	 */
	private function cursor_arity( string $section ): int {
		return in_array( $section, array( 'collection_items', 'item_versions', 'localizations', 'media' ), true ) ? 2 : 1;
	}

	/**
	 * Compute one section watermark.
	 *
	 * @param string                       $section Section name.
	 * @param array{count:int,token:string} $aggregate Current aggregate.
	 * @return string SHA-256 of the canonical watermark object.
	 */
	private function watermark( string $section, array $aggregate ): string {
		return hash(
			'sha256',
			(string) $this->canonical_json(
				array(
					'section' => $section,
					'scope'   => $this->scope,
					'count'   => $aggregate['count'],
					'token'   => $aggregate['token'],
				)
			)
		);
	}

	/**
	 * Read one section aggregate: exact delivery count and a change token.
	 *
	 * @param string $section Section name.
	 * @return array{count:int,token:string}|WP_Error
	 */
	private function aggregate( string $section ) {
		$query = $this->aggregate_query( $section );
		if ( is_wp_error( $query ) ) {
			return $query;
		}
		$sql = $this->prepare( $query['sql'], $query['params'] );
		$row = null === $sql ? null : $this->row( $sql );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		if ( ! is_array( $row ) || ! array_key_exists( 'n', $row ) || ! array_key_exists( 'k', $row ) ) {
			return $this->error( 'catalogue_export_query_failed' );
		}
		return array(
			'count' => max( 0, (int) $row['n'] ),
			'token' => (string) $row['k'],
		);
	}

	/**
	 * Build the one aggregate query of a section.
	 *
	 * @param string $section Section name.
	 * @return array{sql:string,params:array<int,mixed>}|WP_Error
	 */
	private function aggregate_query( string $section ) {
		$public = 'public' === $this->scope;
		switch ( $section ) {
			case 'languages':
				return $this->simple_aggregate( 'content_languages', "CONCAT(LPAD(id, 20, '0'), ':', COALESCE(date_modified, ''))", $public ? array( 'enabled = 1' ) : array() );
			case 'terms':
				return $this->simple_aggregate( 'terms', "LPAD(term_id, 20, '0')" );
			case 'authors':
				$authors = $this->table( 'authors' );
				if ( null === $authors ) {
					return $this->error( 'catalogue_export_unavailable' );
				}
				$where = array();
				if ( $public ) {
					$reachable = $this->public_author_exists( 'a' );
					if ( is_wp_error( $reachable ) ) {
						return $reachable;
					}
					$where[] = $reachable;
				}
				return array(
					'sql'    => "SELECT COUNT(*) AS n, COALESCE(MAX(CONCAT(LPAD(a.id, 20, '0'), ':', COALESCE(a.date_modified, ''))), '') AS k FROM %i a" . ( array() === $where ? '' : ' WHERE ' . implode( ' AND ', $where ) ),
					'params' => array( $authors ),
				);
			case 'collections':
				return $this->simple_aggregate( 'collections', "CONCAT(LPAD(id, 20, '0'), ':', COALESCE(date_modified, ''))", $public ? array( "visibility = 'public'" ) : array() );
			case 'collection_items':
				$relationships = $this->table( 'collection_relationships' );
				$collections   = $this->table( 'collections' );
				$items         = $this->table( 'items' );
				if ( null === $relationships || null === $collections || null === $items ) {
					return $this->error( 'catalogue_export_unavailable' );
				}
				$where = array( '1 = 1' );
				if ( $public ) {
					$where[] = "c.visibility = 'public'";
					$item    = $this->public_item_where();
					if ( is_wp_error( $item ) ) {
						return $item;
					}
					$where[] = $item;
				}
				return array(
					'sql'    => "SELECT COUNT(*) AS n, COALESCE(MAX(CONCAT(LPAD(cr.collection_id, 20, '0'), ':', LPAD(cr.item_id, 20, '0'))), '') AS k FROM %i cr INNER JOIN %i c ON c.id = cr.collection_id INNER JOIN %i i ON i.id = cr.item_id WHERE " . implode( ' AND ', $where ),
					'params' => array( $relationships, $collections, $items ),
				);
			case 'items':
				return $this->items_aggregate( $public );
			case 'item_versions':
				$versions = $this->table( 'item_versions' );
				$items    = $this->table( 'items' );
				if ( null === $versions || null === $items ) {
					return $this->error( 'catalogue_export_unavailable' );
				}
				$where = array( self::NOT_A_PART );
				if ( $public ) {
					$item = $this->public_item_where();
					if ( is_wp_error( $item ) ) {
						return $item;
					}
					$where[] = $item;
					$where[] = self::NOT_WAITING;
				}
				return array(
					'sql'    => "SELECT COUNT(*) AS n, COALESCE(MAX(CONCAT(LPAD(v.item_id, 20, '0'), ':', LPAD(v.id, 20, '0'))), '') AS k FROM %i v INNER JOIN %i i ON i.id = v.item_id WHERE " . implode( ' AND ', $where ),
					'params' => array( $versions, $items ),
				);
			case 'item_relations':
				$relations = $this->table( 'item_relations' );
				$items     = $this->table( 'items' );
				if ( null === $relations || null === $items ) {
					return $this->error( 'catalogue_export_unavailable' );
				}
				$where = array();
				if ( $public ) {
					$parent = $this->public_item_where_for( 'p' );
					if ( is_wp_error( $parent ) ) {
						return $parent;
					}
					$child = $this->public_item_where_for( 'c' );
					if ( is_wp_error( $child ) ) {
						return $child;
					}
					$where[] = $parent;
					$where[] = $child;
				}
				return array(
					'sql'    => "SELECT COUNT(*) AS n, COALESCE(MAX(LPAD(r.id, 20, '0')), '') AS k FROM %i r INNER JOIN %i p ON p.id = r.parent_item_id INNER JOIN %i c ON c.id = r.child_item_id" . ( array() === $where ? '' : ' WHERE ' . implode( ' AND ', $where ) ),
					'params' => array( $relations, $items, $items ),
				);
			case 'tocs':
				$tocs     = $this->table( 'version_tocs' );
				$versions = $this->table( 'item_versions' );
				$items    = $this->table( 'items' );
				if ( null === $tocs || null === $versions || null === $items ) {
					return $this->error( 'catalogue_export_unavailable' );
				}
				$where = array();
				if ( $public ) {
					$item = $this->public_item_where();
					if ( is_wp_error( $item ) ) {
						return $item;
					}
					$where[] = $item;
					$where[] = self::NOT_WAITING;
				}
				return array(
					'sql'    => "SELECT COUNT(*) AS n, COALESCE(MAX(LPAD(t.version_id, 20, '0')), '') AS k FROM %i t INNER JOIN %i v ON v.id = t.version_id INNER JOIN %i i ON i.id = v.item_id" . ( array() === $where ? '' : ' WHERE ' . implode( ' AND ', $where ) ),
					'params' => array( $tocs, $versions, $items ),
				);
			case 'localizations':
				$localizations = $this->table( 'item_localizations' );
				$items         = $this->table( 'items' );
				if ( null === $localizations || null === $items ) {
					return $this->error( 'catalogue_export_unavailable' );
				}
				$where = array();
				if ( $public ) {
					$item = $this->public_item_where();
					if ( is_wp_error( $item ) ) {
						return $item;
					}
					$where[] = $item;
					$where[] = 'l.published_revision > 0';
				}
				return array(
					'sql'    => "SELECT COUNT(*) AS n, COALESCE(MAX(CONCAT(LPAD(l.item_id, 20, '0'), ':', LPAD(l.id, 20, '0'))), '') AS k FROM %i l INNER JOIN %i i ON i.id = l.item_id" . ( array() === $where ? '' : ' WHERE ' . implode( ' AND ', $where ) ),
					'params' => array( $localizations, $items ),
				);
			case 'media':
				return $this->media_aggregate();
			default:
				return $this->error( 'catalogue_export_invalid_section' );
		}
	}

	/**
	 * Build a single-table aggregate.
	 *
	 * @param string           $table_key Table map key.
	 * @param string           $token_sql Deterministic token expression.
	 * @param array<int,string> $where Extra predicates.
	 * @param array<int,mixed> $params Their placeholders.
	 * @return array{sql:string,params:array<int,mixed>}|WP_Error
	 */
	private function simple_aggregate( string $table_key, string $token_sql, array $where = array(), array $params = array() ) {
		$table = $this->table( $table_key );
		if ( null === $table ) {
			return $this->error( 'catalogue_export_unavailable' );
		}
		$where_sql = array() === $where ? '' : ' WHERE ' . implode( ' AND ', $where );
		return array(
			'sql'    => 'SELECT COUNT(*) AS n, COALESCE(MAX(' . $token_sql . "), '') AS k FROM %i" . $where_sql,
			'params' => array_merge( array( $table ), $params ),
		);
	}

	/**
	 * Aggregate over exactly the items the scope may deliver.
	 *
	 * @param bool $public Whether the public predicates apply.
	 * @return array{sql:string,params:array<int,mixed>}|WP_Error
	 */
	private function items_aggregate( bool $public ) {
		$items = $this->table( 'items' );
		if ( null === $items ) {
			return $this->error( 'catalogue_export_unavailable' );
		}
		$where = array();
		if ( $public ) {
			$item = $this->public_item_where();
			if ( is_wp_error( $item ) ) {
				return $item;
			}
			$where[] = $item;
		}
		return array(
			'sql'    => "SELECT COUNT(*) AS n, COALESCE(MAX(CONCAT(LPAD(i.id, 20, '0'), ':', COALESCE(i.date_modified, ''))), '') AS k FROM %i i" . ( array() === $where ? '' : ' WHERE ' . implode( ' AND ', $where ) ),
			'params' => array( $items ),
		);
	}

	/**
	 * Compile the anonymous public item predicates once.
	 *
	 * The policy service owns the predicates; this method only removes the
	 * fixed ORDER BY/LIMIT tail of its sitemap query so the same predicate set
	 * can bound a keyset page, a count and a watermark. A changed shape fails
	 * closed instead of running a guessed query.
	 *
	 * @return string|WP_Error Parenthesised SQL predicates on alias `i`.
	 */
	private function public_item_where() {
		if ( null !== $this->public_item_where ) {
			return $this->public_item_where;
		}
		$spec = $this->anonymous_spec();
		if ( is_wp_error( $spec ) ) {
			return $spec;
		}
		try {
			/** @var mixed $query Another implementation may answer a different shape. */
			$query = $spec->item_sitemap_query( 1, 0 );
		} catch ( Throwable $error ) {
			return $this->error( 'catalogue_export_unavailable' );
		}
		if ( ! is_array( $query ) || ! isset( $query['sql'], $query['params'] ) || ! is_string( $query['sql'] ) || array( 1, 0 ) !== $query['params'] ) {
			return $this->error( 'catalogue_export_unavailable' );
		}
		if ( 1 !== preg_match( '/\A.*?\sWHERE\s(.*)\sORDER BY\s.*\sLIMIT %d OFFSET %d\z/s', $query['sql'], $matches ) ) {
			return $this->error( 'catalogue_export_unavailable' );
		}
		$this->public_item_where = '(' . $matches[1] . ')';
		return $this->public_item_where;
	}

	/**
	 * Return the request-local anonymous index specification.
	 *
	 * @return object|WP_Error
	 */
	private function anonymous_spec() {
		if ( null !== $this->anonymous_spec ) {
			return $this->anonymous_spec;
		}
		try {
			$this->anonymous_spec = Free_Library_Policy_Service::begin_anonymous_index_query( array( 'top_level' => false ) );
		} catch ( Throwable $error ) {
			return $this->error( 'catalogue_export_unavailable' );
		}
		return $this->anonymous_spec;
	}

	/**
	 * Compile the policy-owned predicate for authors an anonymous visitor can reach.
	 *
	 * This is the same rule as the public author directory: an anonymously
	 * discoverable item credits the author, or names them in its contents.
	 *
	 * @param string $alias Author table alias.
	 * @return string|WP_Error
	 */
	private function public_author_exists( string $alias ) {
		if ( ! in_array( $alias, array( 'a' ), true ) ) {
			return $this->error( 'catalogue_export_unavailable' );
		}
		$spec = $this->anonymous_spec();
		if ( is_wp_error( $spec ) ) {
			return $spec;
		}
		try {
			$predicate = $spec->author_exists_predicate( $alias );
		} catch ( Throwable $error ) {
			return $this->error( 'catalogue_export_unavailable' );
		}
		return is_string( $predicate ) && '' !== $predicate ? $predicate : $this->error( 'catalogue_export_unavailable' );
	}

	/**
	 * Rebind the public item predicates to another joined table alias.
	 *
	 * Only the three fixed aliases used by this service are admitted. The
	 * rewrite matches `i.` as a whole alias token, never a suffix of a longer
	 * identifier and never inside a quoted literal of the compiled predicates.
	 *
	 * @param string $alias `p` or `c`.
	 * @return string|WP_Error
	 */
	private function public_item_where_for( string $alias ) {
		if ( ! in_array( $alias, array( 'p', 'c' ), true ) ) {
			return $this->error( 'catalogue_export_unavailable' );
		}
		$where = $this->public_item_where();
		if ( is_wp_error( $where ) ) {
			return $where;
		}
		$rewritten = preg_replace( '/(?<![A-Za-z0-9_])i\./', $alias . '.', $where );
		return is_string( $rewritten ) ? $rewritten : $this->error( 'catalogue_export_unavailable' );
	}

	/**
	 * Fetch one keyset page of a section and hand records to a consumer.
	 *
	 * @param string         $section Section name.
	 * @param array<int,int> $after Last read native key.
	 * @param int            $limit Maximum rows to read.
	 * @param callable       $accept Receives one record; false stops.
	 * @return array{last:array<int,int>|null,complete:bool}|WP_Error
	 */
	private function fetch( string $section, array $after, int $limit, callable $accept ) {
		switch ( $section ) {
			case 'languages':
				return $this->fetch_languages( $after, $limit, $accept );
			case 'terms':
				return $this->fetch_terms( $after, $limit, $accept );
			case 'authors':
				return $this->fetch_authors( $after, $limit, $accept );
			case 'collections':
				return $this->fetch_collections( $after, $limit, $accept );
			case 'collection_items':
				return $this->fetch_collection_items( $after, $limit, $accept );
			case 'items':
				return $this->fetch_items( $after, $limit, $accept );
			case 'item_versions':
				return $this->fetch_item_versions( $after, $limit, $accept );
			case 'item_relations':
				return $this->fetch_item_relations( $after, $limit, $accept );
			case 'tocs':
				return $this->fetch_tocs( $after, $limit, $accept );
			case 'localizations':
				return $this->fetch_localizations( $after, $limit, $accept );
			case 'media':
				return $this->fetch_media( $after, $limit, $accept );
			default:
				return $this->error( 'catalogue_export_invalid_section' );
		}
	}

	/**
	 * Deliver one simple keyset page and map every row to a record.
	 *
	 * @param string           $sql Query template ending with the key and limit placeholders.
	 * @param array<int,mixed> $params Leading query parameters.
	 * @param string           $key_column Row column holding the native key.
	 * @param callable         $build Row to record.
	 * @param callable         $accept Record consumer.
	 * @param array<int,int>   $after Last read key.
	 * @param int              $limit Maximum rows.
	 * @return array{last:array<int,int>|null,complete:bool}|WP_Error
	 */
	private function fetch_simple( string $sql, array $params, string $key_column, callable $build, callable $accept, array $after, int $limit ) {
		$prepared = $this->prepare( $sql, array_merge( $params, array( $after[0] ?? 0, $limit ) ) );
		if ( null === $prepared ) {
			return $this->error( 'catalogue_export_query_failed' );
		}
		$rows = $this->rows( $prepared );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$last = null;
		foreach ( $rows as $row ) {
			$key = array( (int) ( $row[ $key_column ] ?? 0 ) );
			if ( $key[0] < 1 ) {
				return $this->error( 'catalogue_export_query_failed' );
			}
			$record = $build( $row );
			if ( is_wp_error( $record ) ) {
				return $record;
			}
			if ( ! $accept( $record ) ) {
				return array(
					'last'     => $last,
					'complete' => false,
				);
			}
			$last = $key;
		}
		return array(
			'last'     => $last,
			'complete' => count( $rows ) < $limit,
		);
	}

	/**
	 * Fetch the language registry.
	 *
	 * @param array<int,int> $after Last read key.
	 * @param int            $limit Maximum rows.
	 * @param callable       $accept Record consumer.
	 * @return array{last:array<int,int>|null,complete:bool}|WP_Error
	 */
	private function fetch_languages( array $after, int $limit, callable $accept ) {
		$table = $this->table( 'content_languages' );
		if ( null === $table ) {
			return $this->error( 'catalogue_export_unavailable' );
		}
		$where = 'public' === $this->scope ? ' AND enabled = 1' : '';
		return $this->fetch_simple(
			'SELECT * FROM %i WHERE id > %d' . $where . ' ORDER BY id ASC LIMIT %d',
			array( $table ),
			'id',
			array( $this, 'language_record' ),
			$accept,
			$after,
			$limit
		);
	}

	/**
	 * Fetch the term registry.
	 *
	 * @param array<int,int> $after Last read key.
	 * @param int            $limit Maximum rows.
	 * @param callable       $accept Record consumer.
	 * @return array{last:array<int,int>|null,complete:bool}|WP_Error
	 */
	private function fetch_terms( array $after, int $limit, callable $accept ) {
		$table = $this->table( 'terms' );
		if ( null === $table ) {
			return $this->error( 'catalogue_export_unavailable' );
		}
		$prepared = $this->prepare( 'SELECT * FROM %i WHERE term_id > %d ORDER BY term_id ASC LIMIT %d', array( $table, $after[0] ?? 0, $limit ) );
		if ( null === $prepared ) {
			return $this->error( 'catalogue_export_query_failed' );
		}
		$rows = $this->rows( $prepared );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$parent_ids = array();
		foreach ( $rows as $row ) {
			$parent_id = (int) ( $row['parent'] ?? 0 );
			if ( $parent_id > 0 ) {
				$parent_ids[ $parent_id ] = true;
			}
		}
		$parent_terms = $this->term_identities( array_keys( $parent_ids ) );
		if ( is_wp_error( $parent_terms ) ) {
			return $parent_terms;
		}
		$last = null;
		foreach ( $rows as $row ) {
			$key    = array( (int) ( $row['term_id'] ?? 0 ) );
			$record = $this->term_record( $row, $parent_terms );
			if ( is_wp_error( $record ) ) {
				return $record;
			}
			if ( ! $accept( $record ) ) {
				return array(
					'last'     => $last,
					'complete' => false,
				);
			}
			$last = $key;
		}
		return array(
			'last'     => $last,
			'complete' => count( $rows ) < $limit,
		);
	}

	/**
	 * Fetch authors with their aliases.
	 *
	 * @param array<int,int> $after Last read key.
	 * @param int            $limit Maximum rows.
	 * @param callable       $accept Record consumer.
	 * @return array{last:array<int,int>|null,complete:bool}|WP_Error
	 */
	private function fetch_authors( array $after, int $limit, callable $accept ) {
		$table = $this->table( 'authors' );
		if ( null === $table ) {
			return $this->error( 'catalogue_export_unavailable' );
		}
		$where  = array( 'a.id > %d' );
		$params = array( $table, $after[0] ?? 0 );
		if ( 'public' === $this->scope ) {
			$reachable = $this->public_author_exists( 'a' );
			if ( is_wp_error( $reachable ) ) {
				return $reachable;
			}
			$where[] = $reachable;
		}
		$params[] = $limit;
		$prepared = $this->prepare( 'SELECT a.* FROM %i a WHERE ' . implode( ' AND ', $where ) . ' ORDER BY a.id ASC LIMIT %d', $params );
		if ( null === $prepared ) {
			return $this->error( 'catalogue_export_query_failed' );
		}
		$rows = $this->rows( $prepared );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$aliases = $this->author_aliases( $this->column_values( $rows, 'id' ) );
		if ( is_wp_error( $aliases ) ) {
			return $aliases;
		}
		$identifiers = $this->author_identifiers( $this->column_values( $rows, 'id' ) );
		if ( is_wp_error( $identifiers ) ) {
			return $identifiers;
		}
		$former = 'public' === $this->scope ? array() : $this->author_former_slugs( $this->column_values( $rows, 'id' ) );
		if ( is_wp_error( $former ) ) {
			return $former;
		}
		$last = null;
		foreach ( $rows as $row ) {
			$key    = array( (int) ( $row['id'] ?? 0 ) );
			$record = $this->author_record( $row, $aliases, $identifiers, $former );
			if ( is_wp_error( $record ) ) {
				return $record;
			}
			if ( ! $accept( $record ) ) {
				return array(
					'last'     => $last,
					'complete' => false,
				);
			}
			$last = $key;
		}
		return array(
			'last'     => $last,
			'complete' => count( $rows ) < $limit,
		);
	}

	/**
	 * Fetch collections with portable parent and term references.
	 *
	 * @param array<int,int> $after Last read key.
	 * @param int            $limit Maximum rows.
	 * @param callable       $accept Record consumer.
	 * @return array{last:array<int,int>|null,complete:bool}|WP_Error
	 */
	private function fetch_collections( array $after, int $limit, callable $accept ) {
		$collections = $this->table( 'collections' );
		$terms       = $this->table( 'terms' );
		if ( null === $collections || null === $terms ) {
			return $this->error( 'catalogue_export_unavailable' );
		}
		$where = 'public' === $this->scope ? " AND c.visibility = 'public'" : '';
		$sql   = 'SELECT c.*, p.slug AS parent_slug, t.taxonomy AS term_taxonomy, t.slug AS term_slug FROM %i c LEFT JOIN %i p ON p.id = c.parent_id LEFT JOIN %i t ON t.term_id = c.term_id WHERE c.id > %d' . $where . ' ORDER BY c.id ASC LIMIT %d';
		$prepared = $this->prepare( $sql, array( $collections, $collections, $terms, $after[0] ?? 0, $limit ) );
		if ( null === $prepared ) {
			return $this->error( 'catalogue_export_query_failed' );
		}
		$rows = $this->rows( $prepared );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$shared = $this->shared_access_counts( 'collection', $this->column_values( $rows, 'id' ) );
		if ( is_wp_error( $shared ) ) {
			return $shared;
		}
		$public_parents = array();
		if ( 'public' === $this->scope ) {
			$public_parents = $this->public_collection_ids( $this->column_values( $rows, 'parent_id' ) );
			if ( is_wp_error( $public_parents ) ) {
				return $public_parents;
			}
		}
		$last = null;
		foreach ( $rows as $row ) {
			$key    = array( (int) ( $row['id'] ?? 0 ) );
			$record = $this->collection_record( $row, $shared, $public_parents );
			if ( is_wp_error( $record ) ) {
				return $record;
			}
			if ( ! $accept( $record ) ) {
				return array(
					'last'     => $last,
					'complete' => false,
				);
			}
			$last = $key;
		}
		return array(
			'last'     => $last,
			'complete' => count( $rows ) < $limit,
		);
	}

	/**
	 * Fetch collection membership pairs.
	 *
	 * @param array<int,int> $after Last read pair.
	 * @param int            $limit Maximum rows.
	 * @param callable       $accept Record consumer.
	 * @return array{last:array<int,int>|null,complete:bool}|WP_Error
	 */
	private function fetch_collection_items( array $after, int $limit, callable $accept ) {
		$relationships = $this->table( 'collection_relationships' );
		$collections   = $this->table( 'collections' );
		$items         = $this->table( 'items' );
		if ( null === $relationships || null === $collections || null === $items ) {
			return $this->error( 'catalogue_export_unavailable' );
		}
		$where  = array( '(cr.collection_id > %d OR (cr.collection_id = %d AND cr.item_id > %d))' );
		$params = array( $relationships, $collections, $items, $after[0] ?? 0, $after[0] ?? 0, $after[1] ?? 0 );
		if ( 'public' === $this->scope ) {
			$where[] = "c.visibility = 'public'";
			$item    = $this->public_item_where();
			if ( is_wp_error( $item ) ) {
				return $item;
			}
			$where[] = $item;
		}
		$params[] = $limit;
		$prepared = $this->prepare( 'SELECT cr.collection_id, cr.item_id, c.slug AS collection_slug, i.slug AS item_slug FROM %i cr INNER JOIN %i c ON c.id = cr.collection_id INNER JOIN %i i ON i.id = cr.item_id WHERE ' . implode( ' AND ', $where ) . ' ORDER BY cr.collection_id ASC, cr.item_id ASC LIMIT %d', $params );
		if ( null === $prepared ) {
			return $this->error( 'catalogue_export_query_failed' );
		}
		$rows = $this->rows( $prepared );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$last = null;
		foreach ( $rows as $row ) {
			$collection_id = (int) ( $row['collection_id'] ?? 0 );
			$item_id       = (int) ( $row['item_id'] ?? 0 );
			if ( $collection_id < 1 || $item_id < 1 ) {
				return $this->error( 'catalogue_export_query_failed' );
			}
			$key    = array( $collection_id, $item_id );
			$record = array(
				'id'         => 'collection_item:' . (string) $row['collection_slug'] . ':' . (string) $row['item_slug'],
				'collection' => 'collection:' . (string) $row['collection_slug'],
				'item'       => 'item:' . (string) $row['item_slug'],
				'origin'     => $this->origin( $row, $collection_id . ':' . $item_id ),
			);
			if ( ! $accept( $record ) ) {
				return array(
					'last'     => $last,
					'complete' => false,
				);
			}
			$last = $key;
		}
		return array(
			'last'     => $last,
			'complete' => count( $rows ) < $limit,
		);
	}

	/**
	 * Fetch items with their page-local references.
	 *
	 * @param array<int,int> $after Last read key.
	 * @param int            $limit Maximum rows.
	 * @param callable       $accept Record consumer.
	 * @return array{last:array<int,int>|null,complete:bool}|WP_Error
	 */
	private function fetch_items( array $after, int $limit, callable $accept ) {
		$limit = min( $limit, self::MAX_ENRICHED_BATCH );
		$items = $this->table( 'items' );
		if ( null === $items ) {
			return $this->error( 'catalogue_export_unavailable' );
		}
		$where  = array( 'i.id > %d' );
		$params = array( $items, $items, $after[0] ?? 0 );
		if ( 'public' === $this->scope ) {
			$item = $this->public_item_where();
			if ( is_wp_error( $item ) ) {
				return $item;
			}
			$where[] = $item;
		}
		$params[] = $limit;
		$prepared = $this->prepare( 'SELECT i.*, p.slug AS parent_slug FROM %i i LEFT JOIN %i p ON p.id = i.parent_id WHERE ' . implode( ' AND ', $where ) . ' ORDER BY i.id ASC LIMIT %d', $params );
		if ( null === $prepared ) {
			return $this->error( 'catalogue_export_query_failed' );
		}
		$rows = $this->rows( $prepared );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$ids          = $this->column_values( $rows, 'id' );
		$contributors = $this->item_contributors( $ids );
		if ( is_wp_error( $contributors ) ) {
			return $contributors;
		}
		$terms = $this->item_terms( $ids );
		if ( is_wp_error( $terms ) ) {
			return $terms;
		}
		$shared = $this->shared_access_counts( 'item', $ids );
		if ( is_wp_error( $shared ) ) {
			return $shared;
		}
		$public_parents = array();
		if ( 'public' === $this->scope ) {
			$public_parents = $this->public_item_ids( $this->column_values( $rows, 'parent_id' ) );
			if ( is_wp_error( $public_parents ) ) {
				return $public_parents;
			}
		}
		$last = null;
		foreach ( $rows as $row ) {
			$key    = array( (int) ( $row['id'] ?? 0 ) );
			$record = $this->item_record( $row, $contributors, $terms, $shared, $public_parents );
			if ( is_wp_error( $record ) ) {
				return $record;
			}
			if ( ! $accept( $record ) ) {
				return array(
					'last'     => $last,
					'complete' => false,
				);
			}
			$last = $key;
		}
		return array(
			'last'     => $last,
			'complete' => count( $rows ) < $limit,
		);
	}

	/**
	 * Fetch media versions.
	 *
	 * @param array<int,int> $after Last read pair.
	 * @param int            $limit Maximum rows.
	 * @param callable       $accept Record consumer.
	 * @return array{last:array<int,int>|null,complete:bool}|WP_Error
	 */
	private function fetch_item_versions( array $after, int $limit, callable $accept ) {
		$versions = $this->table( 'item_versions' );
		$items    = $this->table( 'items' );
		if ( null === $versions || null === $items ) {
			return $this->error( 'catalogue_export_unavailable' );
		}
		$where  = array( '(v.item_id > %d OR (v.item_id = %d AND v.id > %d))', self::NOT_A_PART );
		$params = array( $versions, $items, $after[0] ?? 0, $after[0] ?? 0, $after[1] ?? 0 );
		if ( 'public' === $this->scope ) {
			$item = $this->public_item_where();
			if ( is_wp_error( $item ) ) {
				return $item;
			}
			$where[] = $item;
			$where[] = self::NOT_WAITING;
		}
		$params[] = $limit;
		$prepared = $this->prepare( 'SELECT v.*, i.slug AS item_slug FROM %i v INNER JOIN %i i ON i.id = v.item_id WHERE ' . implode( ' AND ', $where ) . ' ORDER BY v.item_id ASC, v.id ASC LIMIT %d', $params );
		if ( null === $prepared ) {
			return $this->error( 'catalogue_export_query_failed' );
		}
		$rows = $this->rows( $prepared );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$source_versions = $this->version_identities( $this->column_values( $rows, 'source_version_id' ) );
		if ( is_wp_error( $source_versions ) ) {
			return $source_versions;
		}
		$editions = Free_Library_Derived_Editions::of_files( $rows );
		if ( null === $editions ) {
			return $this->error( 'catalogue_export_query_failed' );
		}
		$made_from = $this->version_identities( $this->column_values( array_values( $editions ), 'source_version_id' ) );
		if ( is_wp_error( $made_from ) ) {
			return $made_from;
		}
		$last = null;
		$seen = array();
		foreach ( $rows as $row ) {
			$key    = array( (int) ( $row['item_id'] ?? 0 ), (int) ( $row['id'] ?? 0 ) );
			$record = $this->version_record( $row, $source_versions );
			if ( is_wp_error( $record ) ) {
				return $record;
			}
			$edition = $editions[ (int) $row['id'] ] ?? null;
			if ( null !== $edition ) {
				$record['edition'] = $this->edition_record( $edition, $made_from );
			}
			$base   = $record['id'];
			$suffix = 1;
			while ( isset( $seen[ $record['id'] ] ) ) {
				++$suffix;
				$record['id'] = $base . '-' . $suffix;
			}
			$seen[ $record['id'] ] = true;
			if ( ! $accept( $record ) ) {
				return array(
					'last'     => $last,
					'complete' => false,
				);
			}
			$last = $key;
		}
		return array(
			'last'     => $last,
			'complete' => count( $rows ) < $limit,
		);
	}

	/**
	 * Fetch item relations with both endpoint slugs.
	 *
	 * @param array<int,int> $after Last read key.
	 * @param int            $limit Maximum rows.
	 * @param callable       $accept Record consumer.
	 * @return array{last:array<int,int>|null,complete:bool}|WP_Error
	 */
	private function fetch_item_relations( array $after, int $limit, callable $accept ) {
		$relations = $this->table( 'item_relations' );
		$items     = $this->table( 'items' );
		if ( null === $relations || null === $items ) {
			return $this->error( 'catalogue_export_unavailable' );
		}
		$where  = array( 'r.id > %d' );
		$params = array( $relations, $items, $items, $after[0] ?? 0 );
		if ( 'public' === $this->scope ) {
			$parent = $this->public_item_where_for( 'p' );
			if ( is_wp_error( $parent ) ) {
				return $parent;
			}
			$child = $this->public_item_where_for( 'c' );
			if ( is_wp_error( $child ) ) {
				return $child;
			}
			$where[] = $parent;
			$where[] = $child;
		}
		$params[] = $limit;
		$prepared = $this->prepare( 'SELECT r.*, p.slug AS parent_slug, c.slug AS child_slug FROM %i r INNER JOIN %i p ON p.id = r.parent_item_id INNER JOIN %i c ON c.id = r.child_item_id WHERE ' . implode( ' AND ', $where ) . ' ORDER BY r.id ASC LIMIT %d', $params );
		if ( null === $prepared ) {
			return $this->error( 'catalogue_export_query_failed' );
		}
		$rows = $this->rows( $prepared );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$last = null;
		foreach ( $rows as $row ) {
			$key    = array( (int) ( $row['id'] ?? 0 ) );
			$record = array(
				'id'            => $this->relation_id( (string) $row['parent_slug'], (string) $row['child_slug'], (string) $row['relation_type'], (int) $row['id'] ),
				'parent'        => 'item:' . (string) $row['parent_slug'],
				'child'         => 'item:' . (string) $row['child_slug'],
				'relation_type' => (string) $row['relation_type'],
				'menu_order'    => (int) ( $row['menu_order'] ?? 0 ),
				'origin'        => $this->origin( $row, (int) $row['id'] ),
			);
			if ( ! $accept( $record ) ) {
				return array(
					'last'     => $last,
					'complete' => false,
				);
			}
			$last = $key;
		}
		return array(
			'last'     => $last,
			'complete' => count( $rows ) < $limit,
		);
	}

	/**
	 * Fetch version tables of contents.
	 *
	 * @param array<int,int> $after Last read key.
	 * @param int            $limit Maximum rows.
	 * @param callable       $accept Record consumer.
	 * @return array{last:array<int,int>|null,complete:bool}|WP_Error
	 */
	private function fetch_tocs( array $after, int $limit, callable $accept ) {
		$limit    = min( $limit, self::MAX_ENRICHED_BATCH );
		$tocs     = $this->table( 'version_tocs' );
		$versions = $this->table( 'item_versions' );
		$items    = $this->table( 'items' );
		if ( null === $tocs || null === $versions || null === $items ) {
			return $this->error( 'catalogue_export_unavailable' );
		}
		$where  = array( 't.version_id > %d' );
		$params = array( $tocs, $versions, $items, $after[0] ?? 0 );
		if ( 'public' === $this->scope ) {
			$item = $this->public_item_where();
			if ( is_wp_error( $item ) ) {
				return $item;
			}
			$where[] = $item;
			$where[] = self::NOT_WAITING;
		}
		$params[] = $limit;
		$prepared = $this->prepare( 'SELECT t.*, v.item_id, i.slug AS item_slug FROM %i t INNER JOIN %i v ON v.id = t.version_id INNER JOIN %i i ON i.id = v.item_id WHERE ' . implode( ' AND ', $where ) . ' ORDER BY t.version_id ASC LIMIT %d', $params );
		if ( null === $prepared ) {
			return $this->error( 'catalogue_export_query_failed' );
		}
		$rows = $this->rows( $prepared );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		// Decode the page once and resolve every referenced author in one query.
		$requested  = 'public' === $this->scope ? array( 'published' ) : array( 'draft', 'published' );
		$decoded    = array();
		$author_ids = array();
		foreach ( $rows as $index => $row ) {
			$decoded[ $index ] = array(
				'draft'     => null,
				'published' => null,
			);
			foreach ( $requested as $snapshot ) {
				$value = $this->toc_decoded( $row[ $snapshot . '_json' ] ?? null );
				if ( is_array( $value ) ) {
					$decoded[ $index ][ $snapshot ] = $value;
					$this->collect_toc_author_ids( $value, $author_ids, 0 );
				}
			}
		}
		$authors = $this->author_identities( array_keys( $author_ids ) );
		if ( is_wp_error( $authors ) ) {
			return $authors;
		}
		$contributions = $this->toc_contributions( $rows, $decoded );
		if ( is_wp_error( $contributions ) ) {
			return $contributions;
		}
		$last = null;
		foreach ( $rows as $index => $row ) {
			$version_id = (int) ( $row['version_id'] ?? 0 );
			$item_slug  = (string) ( $row['item_slug'] ?? '' );
			if ( $version_id < 1 || '' === $item_slug ) {
				return $this->error( 'catalogue_export_query_failed' );
			}
			$portable  = $this->version_id( $item_slug, $version_id );
			$draft     = in_array( 'draft', $requested, true ) ? $this->toc_snapshot( $row, 'draft', 'draft_updated_at', $decoded[ $index ]['draft'], $authors ) : null;
			$published = $this->toc_snapshot( $row, 'published', 'published_at', $decoded[ $index ]['published'], $authors );
			$record = array(
				'id'               => 'toc:' . $portable,
				'version'          => $portable,
				'content_revision' => (int) ( $row['content_revision'] ?? 0 ),
				'draft'            => $draft,
				'published'        => $published,
				'origin'           => $this->origin( $row, $version_id ),
			);
			if ( isset( $contributions[ $version_id ] ) ) {
				$record['contributions'] = $contributions[ $version_id ];
			}
			if ( ! $accept( $record ) ) {
				return array(
					'last'     => $last,
					'complete' => false,
				);
			}
			$last = array( $version_id );
		}
		return array(
			'last'     => $last,
			'complete' => count( $rows ) < $limit,
		);
	}

	/**
	 * What editors have said about the exported entries of a page of lists. A
	 * work is named only where at least two exported entries share it, by an
	 * identifier made from the first of them.
	 *
	 * @param array<int,array<string,mixed>>                                      $rows    TOC rows of the page.
	 * @param array<int,array{draft:array<mixed>|null,published:array<mixed>|null}> $decoded Their exported snapshots.
	 * @return array<int,list<array<string,string>>>|WP_Error By version ID.
	 */
	private function toc_contributions( array $rows, array $decoded ) {
		$table    = $this->table( 'version_toc_contributions' );
		$tocs     = $this->table( 'version_tocs' );
		$versions = $this->table( 'item_versions' );
		$items    = $this->table( 'items' );
		if ( null === $table || null === $tocs || null === $versions || null === $items ) {
			return $this->error( 'catalogue_export_unavailable' );
		}
		$exported = array();
		foreach ( $rows as $index => $row ) {
			$exported[ (int) ( $row['version_id'] ?? 0 ) ] = $this->toc_entry_ids( $decoded[ $index ]['draft'] ) + $this->toc_entry_ids( $decoded[ $index ]['published'] );
		}
		$facts = $this->chunked_rows(
			array_keys( $exported ),
			function ( array $chunk ) use ( $table ) {
				$sql = $this->prepare( 'SELECT version_id, toc_entry_id, genre, work_id FROM %i WHERE version_id IN (' . $this->placeholders( $chunk ) . ') ORDER BY version_id ASC, toc_entry_id ASC', array_merge( array( $table ), $chunk ) );
				return null === $sql ? $this->error( 'catalogue_export_query_failed' ) : $this->rows( $sql );
			}
		);
		if ( is_wp_error( $facts ) ) {
			return $facts;
		}
		$works = array();
		foreach ( $facts as $index => $fact ) {
			if ( ! isset( $exported[ (int) $fact['version_id'] ][ (string) $fact['toc_entry_id'] ] ) ) {
				unset( $facts[ $index ] );
			} elseif ( (int) ( $fact['work_id'] ?? 0 ) > 0 ) {
				$works[] = (int) $fact['work_id'];
			}
		}

		// Every member of these works that the export holds, wherever its page is.
		$public = '';
		if ( 'public' === $this->scope ) {
			$item = $this->public_item_where();
			if ( is_wp_error( $item ) ) {
				return $item;
			}
			$public = ' AND ' . $item . ' AND ' . self::NOT_WAITING;
		}
		$members = $this->chunked_rows(
			$works,
			function ( array $chunk ) use ( $table, $tocs, $versions, $items, $public ) {
				$sql = $this->prepare( 'SELECT c.version_id, c.toc_entry_id, c.work_id, i.slug AS item_slug FROM %i c INNER JOIN %i t ON t.version_id = c.version_id INNER JOIN %i v ON v.id = c.version_id INNER JOIN %i i ON i.id = v.item_id WHERE c.work_id IN (' . $this->placeholders( $chunk ) . ')' . $public . ' ORDER BY c.work_id ASC, c.version_id ASC, c.toc_entry_id ASC', array_merge( array( $table, $tocs, $versions, $items ), $chunk ) );
				return null === $sql ? $this->error( 'catalogue_export_query_failed' ) : $this->rows( $sql );
			}
		);
		if ( is_wp_error( $members ) ) {
			return $members;
		}
		$elsewhere = array();
		foreach ( $members as $member ) {
			$version_id = (int) $member['version_id'];
			if ( ! isset( $exported[ $version_id ] ) ) {
				$elsewhere[ $version_id ] = $version_id;
			}
		}
		$states = 'public' === $this->scope ? array( 'published' ) : array( 'draft', 'published' );
		// A few lists at a time: each may be large, and only their IDs are kept.
		foreach ( array_chunk( array_values( $elsewhere ), 20 ) as $chunk ) {
			$sql   = $this->prepare( 'SELECT version_id, draft_json, published_json FROM %i WHERE version_id IN (' . $this->placeholders( $chunk ) . ')', array_merge( array( $tocs ), $chunk ) );
			$lists = null === $sql ? $this->error( 'catalogue_export_query_failed' ) : $this->rows( $sql );
			if ( is_wp_error( $lists ) ) {
				return $lists;
			}
			foreach ( $lists as $list ) {
				$ids = array();
				foreach ( $states as $state ) {
					$ids += $this->toc_entry_ids( $this->toc_decoded( $list[ $state . '_json' ] ?? null ) );
				}
				$exported[ (int) $list['version_id'] ] = $ids;
			}
		}
		$shared = array();
		foreach ( $members as $member ) {
			if ( isset( $exported[ (int) $member['version_id'] ][ (string) $member['toc_entry_id'] ] ) ) {
				$shared[ (int) $member['work_id'] ][] = $member;
			}
		}

		$contributions = array();
		foreach ( $facts as $fact ) {
			$record = array( 'entry_id' => (string) $fact['toc_entry_id'] );
			if ( '' !== (string) $fact['genre'] ) {
				$record['genre'] = (string) $fact['genre'];
			}
			$work = $shared[ (int) ( $fact['work_id'] ?? 0 ) ] ?? array();
			if ( count( $work ) > 1 ) {
				$first          = $this->version_id( (string) $work[0]['item_slug'], (int) $work[0]['version_id'] );
				$record['work'] = 'work:' . substr( hash( 'sha256', "free-library/work/v1\n" . $first . "\n" . $work[0]['toc_entry_id'] ), 0, 16 );
			}
			if ( count( $record ) > 1 ) {
				$contributions[ (int) $fact['version_id'] ][] = $record;
			}
		}
		return $contributions;
	}

	/**
	 * The IDs of every entry of a decoded list, as keys.
	 *
	 * @param mixed $entries Decoded entries.
	 * @param int   $depth   Current depth.
	 * @return array<string,true>
	 */
	private function toc_entry_ids( $entries, int $depth = 0 ): array {
		$ids = array();
		if ( ! is_array( $entries ) || $depth > 32 ) {
			return $ids;
		}
		foreach ( $entries as $entry ) {
			if ( is_array( $entry ) && is_string( $entry['id'] ?? null ) ) {
				$ids[ $entry['id'] ] = true;
				$ids                += $this->toc_entry_ids( $entry['children'] ?? null, $depth + 1 );
			}
		}
		return $ids;
	}

	/**
	 * Fetch item localisation records.
	 *
	 * @param array<int,int> $after Last read pair.
	 * @param int            $limit Maximum rows.
	 * @param callable       $accept Record consumer.
	 * @return array{last:array<int,int>|null,complete:bool}|WP_Error
	 */
	private function fetch_localizations( array $after, int $limit, callable $accept ) {
		$localizations = $this->table( 'item_localizations' );
		$items         = $this->table( 'items' );
		if ( null === $localizations || null === $items ) {
			return $this->error( 'catalogue_export_unavailable' );
		}
		$where  = array( '(l.item_id > %d OR (l.item_id = %d AND l.id > %d))' );
		$params = array( $localizations, $items, $after[0] ?? 0, $after[0] ?? 0, $after[1] ?? 0 );
		if ( 'public' === $this->scope ) {
			$item = $this->public_item_where();
			if ( is_wp_error( $item ) ) {
				return $item;
			}
			$where[] = $item;
			$where[] = 'l.published_revision > 0';
		}
		$params[] = $limit;
		$prepared = $this->prepare( 'SELECT l.*, i.slug AS item_slug FROM %i l INNER JOIN %i i ON i.id = l.item_id WHERE ' . implode( ' AND ', $where ) . ' ORDER BY l.item_id ASC, l.id ASC LIMIT %d', $params );
		if ( null === $prepared ) {
			return $this->error( 'catalogue_export_query_failed' );
		}
		$rows = $this->rows( $prepared );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$last = null;
		foreach ( $rows as $row ) {
			$item_id       = (int) ( $row['item_id'] ?? 0 );
			$localization  = (int) ( $row['id'] ?? 0 );
			$item_slug     = (string) ( $row['item_slug'] ?? '' );
			$language_code = (string) ( $row['language_code'] ?? '' );
			if ( $item_id < 1 || $localization < 1 || '' === $item_slug || '' === $language_code ) {
				return $this->error( 'catalogue_export_query_failed' );
			}
			$public = 'public' === $this->scope;
			$record = array(
				'id'                      => 'localization:' . $item_slug . ':' . $language_code,
				'item'                    => 'item:' . $item_slug,
				'language_code'           => $language_code,
				'title'                   => $public ? null : (string) ( $row['title'] ?? '' ),
				'description'             => $public ? null : $this->text_or_null( $row, 'description' ),
				'workflow_status'         => $public ? null : (string) ( $row['workflow_status'] ?? '' ),
				'source_hash'             => $public ? null : (string) ( $row['source_hash'] ?? '' ),
				'is_stale'                => $public ? null : $this->flag( $row, 'is_stale' ),
				'provenance'              => $public ? null : (string) ( $row['provenance'] ?? '' ),
				'managed_by'              => $public ? null : (string) ( $row['managed_by'] ?? '' ),
				'content_revision'        => $public ? null : (int) ( $row['content_revision'] ?? 0 ),
				'published_title'         => $this->text_or_null( $row, 'published_title' ),
				'published_description'   => $this->text_or_null( $row, 'published_description' ),
				'published_source_hash'   => $this->text_or_null( $row, 'published_source_hash' ),
				'published_revision'      => (int) ( $row['published_revision'] ?? 0 ),
				'published_at'            => $this->iso_time( $row['published_at'] ?? null ),
				'working'                 => $public ? null : array(
					'written_as'  => $this->text_or_null( $row, 'working_written_as' ),
					'unit_hashes' => $this->filter_json( $this->decode_json( $row['working_unit_hashes'] ?? null ) ),
				),
				'published_mode'          => $this->text_or_null( $row, 'published_mode' ),
				'published_unit_hashes'   => $this->filter_json( $this->decode_json( $row['published_unit_hashes'] ?? null ) ),
				'origin'                  => $this->origin( $row, $localization ),
			);
			if ( ! $accept( $record ) ) {
				return array(
					'last'     => $last,
					'complete' => false,
				);
			}
			$last = array( $item_id, $localization );
		}
		return array(
			'last'     => $last,
			'complete' => count( $rows ) < $limit,
		);
	}

	/**
	 * Fetch media references across the five fixed source families.
	 *
	 * @param array<int,int> $after Last read family and source key.
	 * @param int            $limit Maximum rows.
	 * @param callable       $accept Record consumer.
	 * @return array{last:array<int,int>|null,complete:bool}|WP_Error
	 */
	private function fetch_media( array $after, int $limit, callable $accept ) {
		$family    = max( 0, $after[0] ?? 0 );
		$last_id   = max( 0, $after[1] ?? 0 );
		$remaining = $limit;
		$last      = null;
		while ( $family < 5 && $remaining > 0 ) {
			$descriptor = $this->media_family( $family );
			if ( is_wp_error( $descriptor ) ) {
				return $descriptor;
			}
			$where  = $descriptor['where'];
			$query_limit = $remaining;
			$params = array_merge( $descriptor['tables'], array( $last_id, $remaining ) );
			if ( $descriptor['public_where'] ) {
				$where[] = $descriptor['public_where'];
			}
			$select = $descriptor['id'] . ' AS source_id, ' . $descriptor['value'] . ' AS value, ' . $descriptor['extra'] . ' AS extra, ' . $descriptor['slug'] . ' AS source_slug, ' . $descriptor['created'] . ' AS created_at, ' . $descriptor['modified'] . ' AS modified_at';
			$prepared = $this->prepare( 'SELECT ' . $select . ' ' . $descriptor['from'] . ' WHERE ' . $descriptor['id'] . ' > %d AND ' . implode( ' AND ', $where ) . ' ORDER BY ' . $descriptor['id'] . ' ASC LIMIT %d', $params );
			if ( null === $prepared ) {
				return $this->error( 'catalogue_export_query_failed' );
			}
			$rows = $this->rows( $prepared );
			if ( is_wp_error( $rows ) ) {
				return $rows;
			}
			foreach ( $rows as $row ) {
				$source_id = (int) ( $row['source_id'] ?? 0 );
				$source    = $this->media_source( $descriptor['source_prefix'], (string) ( $row['source_slug'] ?? '' ), $source_id );
				if ( is_wp_error( $source ) ) {
					return $source;
				}
				$record = $this->media_record(
					$descriptor['kind'],
					$source,
					$source_id,
					$this->media_provider( $descriptor['provider'], (string) ( $row['extra'] ?? '' ), (string) ( $row['value'] ?? '' ) ),
					(string) ( $row['value'] ?? '' ),
					$row
				);
				if ( is_wp_error( $record ) ) {
					return $record;
				}
				if ( ! $accept( $record ) ) {
					return array(
						'last'     => $last,
						'complete' => false,
					);
				}
				$last    = array( $family, $source_id );
				$last_id = $source_id;
				--$remaining;
			}
			if ( count( $rows ) < $query_limit ) {
				++$family;
				$last_id = 0;
			}
		}
		return array(
			'last'     => $last,
			'complete' => $family >= 5,
		);
	}

	/**
	 * Describe one fixed media source family.
	 *
	 * @param int $family Family index, 0 to 4.
	 * @return array<string,mixed>|WP_Error
	 */
	private function media_family( int $family ) {
		$public = 'public' === $this->scope;
		$items  = $this->table( 'items' );
		$authors = $this->table( 'authors' );
		$versions = $this->table( 'item_versions' );
		if ( null === $items || null === $authors || null === $versions ) {
			return $this->error( 'catalogue_export_unavailable' );
		}
		$public_item = null;
		$public_author = null;
		if ( $public ) {
			$public_item = $this->public_item_where();
			if ( is_wp_error( $public_item ) ) {
				return $public_item;
			}
			$public_author = $this->public_author_exists( 'a' );
			if ( is_wp_error( $public_author ) ) {
				return $public_author;
			}
		}
		switch ( $family ) {
			case 0:
				return array(
					'kind'          => 'item_thumbnail',
					'from'          => 'FROM %i i',
					'tables'        => array( $items ),
					'id'            => 'i.id',
					'value'         => 'i.thumbnail_path',
					'extra'         => "''",
					'slug'          => 'i.slug',
					'created'       => 'i.date_created',
					'modified'      => 'i.date_modified',
					'provider'      => 'local',
					'source_prefix' => 'item',
					'where'         => array( 'i.thumbnail_path IS NOT NULL', "i.thumbnail_path <> ''" ),
					'public_where'  => $public_item,
				);
			case 1:
				return array(
					'kind'          => 'item_og_image',
					'from'          => 'FROM %i i',
					'tables'        => array( $items ),
					'id'            => 'i.id',
					'value'         => 'i.og_image_path',
					'extra'         => "''",
					'slug'          => 'i.slug',
					'created'       => 'i.date_created',
					'modified'      => 'i.date_modified',
					'provider'      => 'local',
					'source_prefix' => 'item',
					'where'         => array( 'i.og_image_path IS NOT NULL', "i.og_image_path <> ''" ),
					'public_where'  => $public_item,
				);
			case 2:
				return array(
					'kind'          => 'author_photo',
					'from'          => 'FROM %i a',
					'tables'        => array( $authors ),
					'id'            => 'a.id',
					'value'         => 'a.photo_path',
					'extra'         => "''",
					'slug'          => 'a.slug',
					'created'       => 'a.date_created',
					'modified'      => 'a.date_modified',
					'provider'      => 'local',
					'source_prefix' => 'author',
					'where'         => array( 'a.photo_path IS NOT NULL', "a.photo_path <> ''" ),
					'public_where'  => $public_author,
				);
			case 3:
				return array(
					'kind'          => 'author_og_photo',
					'from'          => 'FROM %i a',
					'tables'        => array( $authors ),
					'id'            => 'a.id',
					'value'         => 'a.og_photo_path',
					'extra'         => "''",
					'slug'          => 'a.slug',
					'created'       => 'a.date_created',
					'modified'      => 'a.date_modified',
					'provider'      => 'local',
					'source_prefix' => 'author',
					'where'         => array( 'a.og_photo_path IS NOT NULL', "a.og_photo_path <> ''" ),
					'public_where'  => $public_author,
				);
			case 4:
				return array(
					'kind'          => 'version_source',
					'from'          => 'FROM %i v INNER JOIN %i i ON i.id = v.item_id',
					'tables'        => array( $versions, $items ),
					'id'            => 'v.id',
					'value'         => 'v.source_value',
					'extra'         => 'v.source_type',
					'slug'          => 'i.slug',
					'created'       => 'v.date_created',
					'modified'      => 'NULL',
					'provider'      => 'source_type',
					'source_prefix' => 'version',
					// A linked version's value is the UUID of its source link, which stays on this site.
					'where'         => array( 'v.source_value IS NOT NULL', "v.source_value <> ''", "( v.source_type IS NULL OR v.source_type <> 'source_object' )", self::NOT_A_PART ),
					'public_where'  => $public ? $public_item . ' AND ' . self::NOT_WAITING : null,
				);
			default:
				return $this->error( 'catalogue_export_invalid_cursor' );
		}
	}

	/**
	 * Aggregate the five media families in one bounded query.
	 *
	 * @return array{sql:string,params:array<int,mixed>}|WP_Error
	 */
	private function media_aggregate() {
		$parts  = array();
		$params = array();
		for ( $family = 0; $family < 5; $family++ ) {
			$descriptor = $this->media_family( $family );
			if ( is_wp_error( $descriptor ) ) {
				return $descriptor;
			}
			$where   = $descriptor['where'];
			$where[] = $descriptor['id'] . ' IS NOT NULL';
			if ( $descriptor['public_where'] ) {
				$where[] = $descriptor['public_where'];
			}
			$parts[] = 'SELECT CONCAT(' . $family . ", ':', LPAD(" . $descriptor['id'] . ", 20, '0')) AS token " . $descriptor['from'] . ' WHERE ' . implode( ' AND ', $where );
			$params  = array_merge( $params, $descriptor['tables'] );
		}
		return array(
			'sql'    => "SELECT COUNT(*) AS n, COALESCE(MAX(token), '') AS k FROM (" . implode( ' UNION ALL ', $parts ) . ') media_references',
			'params' => $params,
		);
	}

	/**
	 * Project one language registry row.
	 *
	 * @param array<string,mixed> $row Registry row.
	 * @return array<string,mixed>|WP_Error
	 */
	private function language_record( array $row ) {
		$id   = (int) ( $row['id'] ?? 0 );
		$code = (string) ( $row['language_code'] ?? '' );
		if ( $id < 1 || '' === $code ) {
			return $this->error( 'catalogue_export_query_failed' );
		}
		return array(
			'id'             => 'language:' . $code,
			'code'           => $code,
			'english_name'   => (string) ( $row['english_name'] ?? '' ),
			'native_name'    => (string) ( $row['native_name'] ?? '' ),
			'text_direction' => 'rtl' === (string) ( $row['text_direction'] ?? '' ) ? 'rtl' : 'ltr',
			'enabled'        => $this->flag( $row, 'enabled' ),
			'is_default'     => $this->flag( $row, 'is_default' ),
			'sort_order'     => (int) ( $row['sort_order'] ?? 0 ),
			'youtube_code'   => (string) ( $row['youtube_code'] ?? '' ),
			'origin'         => $this->origin( $row, $id ),
		);
	}

	/**
	 * Project one term row.
	 *
	 * @param array<string,mixed> $row Term row.
	 * @param array<int,array{taxonomy:string,slug:string}> $parent_terms Known parent identities.
	 * @return array<string,mixed>|WP_Error
	 */
	private function term_record( array $row, array $parent_terms ) {
		$id       = (int) ( $row['term_id'] ?? 0 );
		$taxonomy = (string) ( $row['taxonomy'] ?? '' );
		$slug     = (string) ( $row['slug'] ?? '' );
		if ( $id < 1 || '' === $taxonomy || '' === $slug ) {
			return $this->error( 'catalogue_export_query_failed' );
		}
		$parent_id = (int) ( $row['parent'] ?? 0 );
		$parent    = null;
		if ( $parent_id > 0 && isset( $parent_terms[ $parent_id ] ) ) {
			$parent = 'term:' . $parent_terms[ $parent_id ]['taxonomy'] . ':' . $parent_terms[ $parent_id ]['slug'];
		}
		return array(
			'id'                 => 'term:' . $taxonomy . ':' . $slug,
			'taxonomy'           => $taxonomy,
			'name'               => (string) ( $row['name'] ?? '' ),
			'slug'               => $slug,
			'description'        => $this->text_or_null( $row, 'description' ),
			'parent'             => $parent,
			'media_type'         => (string) ( $row['media_type'] ?? '' ),
			'allowed_formats'    => $this->filter_json( $this->decode_json( $row['allowed_formats'] ?? null ) ),
			'allowed_roles'      => $this->filter_json( $this->decode_json( $row['allowed_roles'] ?? null ) ),
			'is_subsidiary'      => $this->flag( $row, 'is_subsidiary' ),
			'show_in_catalogue'  => $this->flag( $row, 'show_in_catalogue' ),
			'logical_archetype'  => $this->text_or_null( $row, 'logical_archetype' ),
			'origin'             => $this->origin( $row, $id, '', '' ),
		);
	}

	/**
	 * Project one author row with its aliases.
	 *
	 * @param array<string,mixed> $row Author row.
	 * @param array<int,array<int,array{name:string,type:string}>> $aliases Aliases by author ID.
	 * @param array<int,array<string,string>>                     $identifiers Identifiers by author ID.
	 * @param array<int,list<string>>                             $former Former slugs by author ID.
	 * @return array<string,mixed>|WP_Error
	 */
	private function author_record( array $row, array $aliases, array $identifiers, array $former ) {
		$id   = (int) ( $row['id'] ?? 0 );
		$slug = (string) ( $row['slug'] ?? '' );
		if ( $id < 1 || '' === $slug ) {
			return $this->error( 'catalogue_export_query_failed' );
		}
		$record = array(
			'id'            => 'author:' . $slug,
			'name'          => (string) ( $row['name'] ?? '' ),
			'slug'          => $slug,
			'author_type'   => (string) ( $row['author_type'] ?? '' ),
			'entity_type'   => (string) ( $row['entity_type'] ?? '' ),
			'is_structured' => $this->flag( $row, 'is_structured' ),
			'name_parts'    => array(
				'honorific_prefix' => $this->text_or_null( $row, 'honorific_prefix' ),
				'first_name'       => $this->text_or_null( $row, 'first_name' ),
				'middle_name'      => $this->text_or_null( $row, 'middle_name' ),
				'last_name_prefix' => $this->text_or_null( $row, 'last_name_prefix' ),
				'last_name'        => $this->text_or_null( $row, 'last_name' ),
				'honorific_suffix' => $this->text_or_null( $row, 'honorific_suffix' ),
			),
			'date_of_birth' => $this->text_or_null( $row, 'date_of_birth' ),
			'date_of_death' => $this->text_or_null( $row, 'date_of_death' ),
			'bio'           => $this->text_or_null( $row, 'bio' ),
			'overrides'     => array(
				'bio'   => $this->flag( $row, 'override_bio' ),
				'photo' => $this->flag( $row, 'override_photo' ),
			),
			'photo'         => $this->stored_media_id( 'author_photo', 'author:' . $slug, $row['photo_path'] ?? null ),
			'og_photo'      => $this->stored_media_id( 'author_og_photo', 'author:' . $slug, $row['og_photo_path'] ?? null ),
			'aliases'       => $aliases[ $id ] ?? array(),
			'origin'        => $this->origin( $row, $id ),
		);

		// A public export says what readers may be told and no more.
		$certainty = (string) ( $row['certainty'] ?? 'printed' );
		$held      = $identifiers[ $id ] ?? array();
		if ( 'public' !== $this->scope ) {
			$record['certainty'] = $certainty;
			if ( '' !== (string) ( $row['certainty_note'] ?? '' ) ) {
				$record['certainty_note'] = (string) $row['certainty_note'];
			}
		} elseif ( 'confirmed' !== $certainty ) {
			$held = array();
		}
		if ( array() !== $held ) {
			$record['identifiers'] = $held;
		}
		if ( isset( $former[ $id ] ) ) {
			$record['former_slugs'] = $former[ $id ];
		}
		return $record;
	}

	/**
	 * Project one collection row.
	 *
	 * @param array<string,mixed> $row Collection row with joined parent and term slugs.
	 * @param array<int,int>      $shared Shared-access counts by collection ID.
	 * @param array<int,bool>     $public_parents Admitted public parent IDs in public scope.
	 * @return array<string,mixed>|WP_Error
	 */
	private function collection_record( array $row, array $shared, array $public_parents ) {
		$id   = (int) ( $row['id'] ?? 0 );
		$slug = (string) ( $row['slug'] ?? '' );
		if ( $id < 1 || '' === $slug ) {
			return $this->error( 'catalogue_export_query_failed' );
		}
		$parent_id   = (int) ( $row['parent_id'] ?? 0 );
		$parent_slug = $row['parent_slug'] ?? null;
		$parent      = null;
		if ( $parent_id > 0 && is_string( $parent_slug ) && '' !== $parent_slug && ( 'public' !== $this->scope || isset( $public_parents[ $parent_id ] ) ) ) {
			$parent = 'collection:' . $parent_slug;
		}
		$term = null;
		if ( is_string( $row['term_taxonomy'] ?? null ) && is_string( $row['term_slug'] ?? null ) && '' !== $row['term_taxonomy'] && '' !== $row['term_slug'] ) {
			$term = 'term:' . $row['term_taxonomy'] . ':' . $row['term_slug'];
		}
		$group_id = (int) ( $row['bp_group_id'] ?? 0 );
		return array(
			'id'                 => 'collection:' . $slug,
			'title'              => (string) ( $row['title'] ?? '' ),
			'slug'               => $slug,
			'description'        => $this->text_or_null( $row, 'description' ),
			'display_mode'       => (string) ( $row['display_mode'] ?? '' ),
			'visibility'         => (string) ( $row['visibility'] ?? '' ),
			'parent'             => $parent,
			'term'               => $term,
			'group'              => array(
				'bound'     => $group_id > 0,
				'origin_id' => $group_id > 0 ? $group_id : null,
			),
			'shared_access_count' => $shared[ $id ] ?? 0,
			'origin'             => $this->origin( $row, $id ),
		);
	}

	/**
	 * Project one item row with its page-local references.
	 *
	 * @param array<string,mixed> $row Item row with joined parent slug.
	 * @param array<int,array<int,array<string,mixed>>> $contributors Contributor lists by item ID.
	 * @param array<int,array<int,string>> $terms Term references by item ID.
	 * @param array<int,int>      $shared Shared-access counts by item ID.
	 * @param array<int,bool>     $public_parents Admitted public parent IDs in public scope.
	 * @return array<string,mixed>|WP_Error
	 */
	private function item_record( array $row, array $contributors, array $terms, array $shared, array $public_parents ) {
		$id   = (int) ( $row['id'] ?? 0 );
		$slug = (string) ( $row['slug'] ?? '' );
		if ( $id < 1 || '' === $slug ) {
			return $this->error( 'catalogue_export_query_failed' );
		}
		$item      = 'item:' . $slug;
		$parent_id = (int) ( $row['parent_id'] ?? 0 );
		$parent    = null;
		if ( $parent_id > 0 ) {
			$parent_slug = $row['parent_slug'] ?? null;
			if ( is_string( $parent_slug ) && '' !== $parent_slug && ( 'public' !== $this->scope || isset( $public_parents[ $parent_id ] ) ) ) {
				$parent = 'item:' . $parent_slug;
			}
		}
		$rights = Free_Library_Bibliography_Service::rights_from_extra( $row['extra_data'] ?? null );
		if ( 'public' === $this->scope ) {
			unset( $rights['recorded'] );
		} else {
			// No export names a user.
			unset( $rights['recorded']['by'] );
		}
		return array(
			'id'                   => $item,
			'title'                => (string) ( $row['title'] ?? '' ),
			'slug'                 => $slug,
			'description'          => $this->text_or_null( $row, 'description' ),
			'language_code'        => $this->text_or_null( $row, 'language_code' ),
			'content_revision'     => (int) ( $row['content_revision'] ?? 0 ),
			'parent'               => $parent,
			'translation_group_id' => $this->text_or_null( $row, 'translation_group_id' ),
			'date_display'         => $this->text_or_null( $row, 'date_display' ),
			'date_start'           => $this->text_or_null( $row, 'date_start' ),
			'date_end'             => $this->text_or_null( $row, 'date_end' ),
			'status'               => (string) ( $row['status'] ?? '' ),
			'visibility'           => (string) ( $row['visibility'] ?? '' ),
			'access_level'         => (string) ( $row['access_level'] ?? '' ),
			'is_unlisted'          => $this->flag( $row, 'is_unlisted' ),
			'is_recommendation'    => $this->flag( $row, 'is_recommendation' ),
			'post_to_activity'     => $this->flag( $row, 'post_to_activity' ),
			'menu_order'           => (int) ( $row['menu_order'] ?? 0 ),
			'youtube_privacy'      => (string) ( $row['youtube_privacy'] ?? '' ),
			'tags'                 => $this->text_or_null( $row, 'tags' ),
			'author_text'          => $this->text_or_null( $row, 'item_author' ),
			'publisher'            => $this->text_or_null( $row, 'publisher' ),
			'container_title'      => $this->text_or_null( $row, 'container_title' ),
			'identifier_1'         => $this->text_or_null( $row, 'identifier_1' ),
			'identifier_2'         => $this->text_or_null( $row, 'identifier_2' ),
			'part_detail_1'        => $this->text_or_null( $row, 'part_detail_1' ),
			'part_detail_2'        => $this->text_or_null( $row, 'part_detail_2' ),
			'extent'               => $this->text_or_null( $row, 'extent' ),
			'thumbnail'            => $this->stored_media_id( 'item_thumbnail', $item, $row['thumbnail_path'] ?? null ),
			'og_image'             => $this->stored_media_id( 'item_og_image', $item, $row['og_image_path'] ?? null ),
			'contributors'         => $contributors[ $id ] ?? array(),
			'terms'                => $terms[ $id ] ?? array(),
			'shared_access_count'  => $shared[ $id ] ?? 0,
			'origin'               => $this->origin( $row, $id ),
			'rights'               => $rights,
		);
	}

	/**
	 * Project one media version row.
	 *
	 * @param array<string,mixed> $row Version row with its item slug.
	 * @param array<int,string>   $source_versions Item slugs by source version ID.
	 * @return array<string,mixed>|WP_Error
	 */
	private function version_record( array $row, array $source_versions ) {
		$native_id = (int) ( $row['id'] ?? 0 );
		$item_slug = (string) ( $row['item_slug'] ?? '' );
		if ( $native_id < 1 || '' === $item_slug ) {
			return $this->error( 'catalogue_export_query_failed' );
		}
		$portable       = $this->version_id( $item_slug, $native_id );
		$source_version = null;
		$source_id      = (int) ( $row['source_version_id'] ?? 0 );
		if ( $source_id > 0 && isset( $source_versions[ $source_id ] ) ) {
			$source_version = $this->version_id( $source_versions[ $source_id ], $source_id );
		}
		$source_type  = $this->text_or_null( $row, 'source_type' );
		$source_value = $this->text_or_null( $row, 'source_value' );
		$source_media = null;
		if ( null !== $source_value && '' !== $source_value && 'source_object' !== $source_type ) {
			$source_media = $this->media_id( 'version_source', $portable, $this->media_provider( 'source_type', (string) $source_type, $source_value ), $source_value );
		}
		return array(
			'id'                   => $portable,
			'item'                 => 'item:' . $item_slug,
			'file_type'            => (string) ( $row['file_type'] ?? '' ),
			'source_type'          => $source_type,
			'source_media'         => $source_media,
			'is_encrypted'         => $this->flag( $row, 'is_encrypted' ),
			'original_filename'    => $this->text_or_null( $row, 'original_filename' ),
			'language_code'        => $this->text_or_null( $row, 'language_code' ),
			'variant_label'        => $this->text_or_null( $row, 'variant_label' ),
			'version_role'         => $this->text_or_null( $row, 'version_role' ),
			'is_primary'           => $this->flag( $row, 'is_primary' ),
			'timeline_group'       => (string) ( $row['timeline_group'] ?? '' ),
			'source_version'       => $source_version,
			'readiness_status'     => (string) ( $row['readiness_status'] ?? '' ),
			'playback_compatible'  => $this->flag( $row, 'playback_compatible' ),
			'provider_managed'     => $this->flag( $row, 'provider_managed' ),
			'origin'               => $this->origin( $row, $native_id, 'date_created', '' ),
		);
	}

	/**
	 * What a program made a file from, and how (ADR-0209). The public scope says
	 * what readers are told; who handed it in and who published it are accounts
	 * and are left out of both.
	 *
	 * @param array<string,mixed> $edition Record.
	 * @param array<int,string>   $made_from Item slugs by source version ID.
	 * @return array<string,mixed>
	 */
	private function edition_record( array $edition, array $made_from ): array {
		$source_id = (int) $edition['source_version_id'];
		$record    = array(
			'kind'           => (string) $edition['kind'],
			'source_format'  => (string) $edition['source_format'],
			'source_version' => isset( $made_from[ $source_id ] ) ? $this->version_id( $made_from[ $source_id ], $source_id ) : null,
		);
		if ( 'public' === $this->scope ) {
			return $record;
		}
		$settings = json_decode( (string) $edition['settings'], true );
		// The record's times are stored as UTC, unlike the Library's local ones.
		$utc = static fn( $value ): ?string => null === $value ? null : str_replace( ' ', 'T', (string) $value ) . 'Z';
		return $record + array(
			'source_hash'       => (string) $edition['source_hash'],
			'content_hash'      => (string) $edition['content_hash'],
			'size'              => (int) $edition['size_bytes'],
			'tool'              => (string) $edition['tool'],
			'tool_version'      => (string) $edition['tool_version'],
			'model'             => (string) $edition['model'],
			'voice'             => (string) $edition['voice'],
			// The settings are the program's own words, cleaned like every free-form value. One that
			// names a file or an address says where the program ran, not how the edition was made.
			'settings'          => (object) $this->sort_json_keys(
				array_filter(
					(array) $this->filter_json( is_array( $settings ) ? $settings : array(), 0 ),
					static fn( $value ): bool => ! is_string( $value ) || 1 !== preg_match( '#^\s*(?:[/~\\\\]|\.{1,2}[/\\\\]|[A-Za-z]:[/\\\\])|://#', $value )
				)
			),
			'made_at'           => $utc( $edition['made_at'] ),
			'brought_at'        => $utc( $edition['brought_at'] ),
			'brought_through'   => (string) $edition['brought_through'],
			'published_at'      => $utc( $edition['published_at'] ),
			'published_through' => null === $edition['published_at'] ? null : (string) $edition['published_through'],
		);
	}

	/**
	 * Build one media reference record.
	 *
	 * @param string              $kind Fixed media kind.
	 * @param string              $source Portable identifier of the referencing record.
	 * @param int                 $source_id Native identifier of the referencing row.
	 * @param string              $provider Finite provider classification.
	 * @param string              $raw Raw stored identity, never published when private.
	 * @param array<string,mixed> $row Source row carrying aliased timestamps.
	 * @return array<string,mixed>|WP_Error
	 */
	private function media_record( string $kind, string $source, int $source_id, string $provider, string $raw, array $row ) {
		if ( '' === $raw ) {
			return $this->error( 'catalogue_export_query_failed' );
		}
		$projection = $this->media_public_projection( $provider, $raw );
		return array(
			'id'              => $this->media_id( $kind, $source, $provider, $raw ),
			'kind'            => $kind,
			'provider'        => $provider,
			'identity_sha256' => $this->media_hmac( "free-library/media-identity/v1\n" . $provider . "\n" . $raw ),
			'public'          => $projection[0],
			'public_path'     => $projection[1],
			'public_url'      => $projection[2],
			'content_sha256'  => null,
			'source'          => $source,
			'origin'          => $this->origin( $row, $source_id, 'created_at', 'modified_at' ),
		);
	}

	/**
	 * Mint one media reference identifier.
	 *
	 * @param string $kind Fixed media kind.
	 * @param string $source Portable identifier of the referencing record.
	 * @param string $provider Finite provider classification.
	 * @param string $raw Raw stored identity.
	 * @return string
	 */
	private function media_id( string $kind, string $source, string $provider, string $raw ): string {
		unset( $provider );
		return 'media:' . $kind . ':' . substr( $this->media_hmac( "free-library/media/v1\n" . $kind . "\n" . $source . "\n" . $raw ), 0, 16 );
	}

	/**
	 * Key one media digest to this installation.
	 *
	 * WordPress provides the authentication salt. The key is derived from it
	 * with a fixed export label, so a reference stays stable within one
	 * installation while remaining unguessable from a short identifier or a
	 * predictable path alone.
	 *
	 * @param string $value Domain-separated digest input.
	 * @return string Lowercase HMAC-SHA256.
	 */
	private function media_hmac( string $value ): string {
		if ( null === $this->media_key ) {
			$salt            = function_exists( 'wp_salt' ) ? (string) wp_salt( 'auth' ) : '';
			$this->media_key = hash_hmac( 'sha256', 'free-library/catalogue-export/media/v1', $salt );
		}
		return hash_hmac( 'sha256', $value, $this->media_key );
	}

	/**
	 * Return a media identifier for a stored plain path, or null when absent.
	 *
	 * @param string $kind Fixed media kind.
	 * @param string $source Portable identifier of the referencing record.
	 * @param mixed  $value Stored path.
	 * @return string|null
	 */
	private function stored_media_id( string $kind, string $source, $value ): ?string {
		if ( ! is_string( $value ) || '' === $value ) {
			return null;
		}
		return $this->media_id( $kind, $source, 'local', $value );
	}

	/**
	 * Resolve the portable identifier of one media-holding record.
	 *
	 * @param string $prefix `item`, `author` or `version`.
	 * @param string $slug Owning record slug.
	 * @param int    $id Native record identifier.
	 * @return string|WP_Error
	 */
	private function media_source( string $prefix, string $slug, int $id ) {
		if ( '' === $slug || $id < 1 ) {
			return $this->error( 'catalogue_export_query_failed' );
		}
		return 'version' === $prefix ? $this->version_id( $slug, $id ) : $prefix . ':' . $slug;
	}

	/**
	 * Classify one stored provider value.
	 *
	 * @param string $provider Descriptor selector or fixed provider.
	 * @param string $source_type Stored version source type.
	 * @param string $value Stored value.
	 * @return string
	 */
	private function media_provider( string $provider, string $source_type, string $value ): string {
		unset( $value );
		if ( 'source_type' !== $provider ) {
			return in_array( $provider, array( 'local', 'google_drive', 'youtube', 'url', 'unknown' ), true ) ? $provider : 'unknown';
		}
		$type = strtolower( trim( $source_type ) );
		if ( 'google_drive' === $type ) {
			return 'google_drive';
		}
		if ( 'youtube' === $type ) {
			return 'youtube';
		}
		if ( 'url' === $type ) {
			return 'url';
		}
		if ( 'local_file' === $type ) {
			return 'local';
		}
		return 'unknown';
	}

	/**
	 * Decide which stored media identity may be published and how.
	 *
	 * @param string $provider Finite provider classification.
	 * @param string $raw Raw stored identity.
	 * @return array{0:bool,1:string|null,2:string|null} Public flag, relative path, absolute URL.
	 */
	private function media_public_projection( string $provider, string $raw ): array {
		if ( 'local' === $provider && $this->is_public_relative_path( $raw ) ) {
			return array( true, $raw, null );
		}
		if ( 'url' === $provider && $this->is_public_url( $raw ) ) {
			return array( true, null, $raw );
		}
		return array( false, null, null );
	}

	/**
	 * Whether a stored path is an already-public relative path.
	 *
	 * @param string $value Stored value.
	 * @return bool
	 */
	private function is_public_relative_path( string $value ): bool {
		if ( '' === $value || str_contains( $value, "\0" ) || str_contains( $value, '://' ) ) {
			return false;
		}
		if ( str_starts_with( $value, '/' ) || str_starts_with( $value, '\\' ) || 1 === preg_match( '#\A[A-Za-z]:[\\\\/]#', $value ) ) {
			return false;
		}
		foreach ( explode( '/', str_replace( '\\', '/', $value ) ) as $segment ) {
			if ( '.' === $segment || '..' === $segment ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Whether a stored URL points into this installation's public uploads.
	 *
	 * @param string $value Stored URL.
	 * @return bool
	 */
	private function is_public_url( string $value ): bool {
		if ( ! function_exists( 'home_url' ) || ! function_exists( 'wp_upload_dir' ) ) {
			return false;
		}
		$home = home_url( '/' );
		/** @var mixed $uploads The uploads filter may return any value. */
		$uploads = wp_upload_dir( null, false );
		if ( ! is_array( $uploads ) || ! isset( $uploads['baseurl'] ) || ! is_string( $uploads['baseurl'] ) || '' === $uploads['baseurl'] ) {
			return false;
		}
		$origin      = parse_url( $home );
		$url         = parse_url( $value );
		$uploads_url = parse_url( $uploads['baseurl'] );
		if ( ! is_array( $origin ) || ! is_array( $url ) || ! is_array( $uploads_url ) ) {
			return false;
		}
		if ( ! in_array( $url['scheme'] ?? '', array( 'http', 'https' ), true ) ) {
			return false;
		}
		if ( strtolower( (string) ( $url['host'] ?? '' ) ) !== strtolower( (string) ( $origin['host'] ?? '' ) ) || ( $url['port'] ?? null ) !== ( $origin['port'] ?? null ) ) {
			return false;
		}
		$uploads_path = rtrim( (string) ( $uploads_url['path'] ?? '' ), '/' );
		if ( '' === $uploads_path ) {
			return false;
		}
		return str_starts_with( (string) ( $url['path'] ?? '' ), $uploads_path . '/' );
	}

	/**
	 * Project one stored TOC snapshot.
	 *
	 * @param array<string,mixed> $row TOC row.
	 * @param string              $prefix `draft` or `published`.
	 * @param string              $stamp_key Timestamp column.
	 * @param array<mixed>|null   $decoded Already decoded stored entries.
	 * @param array<int,string>   $authors Resolved author slugs for this page.
	 * @return array<string,mixed>|null
	 */
	private function toc_snapshot( array $row, string $prefix, string $stamp_key, ?array $decoded, array $authors ): ?array {
		$raw = $row[ $prefix . '_json' ] ?? null;
		if ( null === $raw || '' === $raw ) {
			return null;
		}
		$entries = null;
		if ( is_array( $decoded ) ) {
			$count   = 0;
			$entries = $this->project_toc_entries( $decoded, $authors, 0, $count );
		}
		return array(
			'entries'            => $entries,
			'source_kind'        => $this->text_or_null( $row, $prefix . '_source_kind' ),
			'source_fingerprint' => $this->text_or_null( $row, $prefix . '_source_fingerprint' ),
			'content_hash'       => $this->text_or_null( $row, $prefix . '_content_hash' ),
			'stamp'              => $this->iso_time( $row[ $stamp_key ] ?? null ),
		);
	}

	/**
	 * Decode one stored TOC snapshot without repairing invalid content.
	 *
	 * @param mixed $raw Stored JSON.
	 * @return array<mixed>|null
	 */
	private function toc_decoded( $raw ): ?array {
		if ( null === $raw || '' === $raw ) {
			return null;
		}
		$decoded = json_decode( (string) $raw, true );
		return is_array( $decoded ) ? $decoded : null;
	}

	/**
	 * Collect author IDs referenced by a stored TOC tree.
	 *
	 * @param mixed           $value Decoded TOC fragment.
	 * @param array<int,bool> $ids Collected IDs by reference.
	 * @param int             $depth Current depth.
	 * @return void
	 */
	private function collect_toc_author_ids( $value, array &$ids, int $depth ): void {
		if ( ! is_array( $value ) || $depth > 32 || count( $ids ) >= 4096 ) {
			return;
		}
		foreach ( $value as $key => $child ) {
			if ( 'author_id' === $key && ( is_int( $child ) || ( is_string( $child ) && ctype_digit( $child ) ) ) && (int) $child > 0 ) {
				$ids[ (int) $child ] = true;
				continue;
			}
			if ( is_array( $child ) ) {
				$this->collect_toc_author_ids( $child, $ids, $depth + 1 );
			}
		}
	}

	/**
	 * Project a stored TOC tree onto the contracted keys.
	 *
	 * @param array<mixed>        $entries Stored entries.
	 * @param array<int,string>   $authors Author slugs by ID.
	 * @param int                 $depth Current depth.
	 * @param int                 $count Entries seen by reference.
	 * @return array<int,array<string,mixed>>
	 */
	private function project_toc_entries( array $entries, array $authors, int $depth, int &$count ): array {
		$projected = array();
		if ( $depth > 32 ) {
			return $projected;
		}
		foreach ( $entries as $entry ) {
			if ( ! is_array( $entry ) || ++$count > 4096 ) {
				break;
			}
			$contributors = array();
			foreach ( is_array( $entry['contributors'] ?? null ) ? $entry['contributors'] : array() as $contributor ) {
				if ( ! is_array( $contributor ) ) {
					continue;
				}
				$projected_contributor = array(
					'name' => (string) ( $contributor['name'] ?? '' ),
					'role' => (string) ( $contributor['role'] ?? '' ),
				);
				if ( isset( $contributor['display_name'] ) && is_string( $contributor['display_name'] ) && '' !== $contributor['display_name'] ) {
					$projected_contributor['display_name'] = $contributor['display_name'];
				}
				$author_id = (int) ( $contributor['author_id'] ?? 0 );
				if ( $author_id > 0 && isset( $authors[ $author_id ] ) ) {
					$projected_contributor['author'] = 'author:' . $authors[ $author_id ];
				}
				$contributors[] = $projected_contributor;
			}
			$projected_entry = array(
				'id'           => (string) ( $entry['id'] ?? '' ),
				'label'        => (string) ( $entry['label'] ?? '' ),
				'contributors' => $contributors,
				'target'       => $this->project_toc_target( $entry['target'] ?? null ),
				'children'     => $this->project_toc_entries( is_array( $entry['children'] ?? null ) ? $entry['children'] : array(), $authors, $depth + 1, $count ),
			);
			if ( isset( $entry['kind'] ) && is_string( $entry['kind'] ) && '' !== $entry['kind'] ) {
				$projected_entry['kind'] = $entry['kind'];
			}
			$projected[] = $projected_entry;
		}
		return $projected;
	}

	/**
	 * Project one TOC target onto its contracted keys.
	 *
	 * @param mixed $target Stored target.
	 * @return array<string,mixed>|null
	 */
	private function project_toc_target( $target ): ?array {
		if ( ! is_array( $target ) ) {
			return null;
		}
		$type = strtolower( (string) ( $target['type'] ?? '' ) );
		if ( 'pdf' === $type ) {
			$projected = array(
				'type' => 'pdf',
				'page' => max( 1, (int) ( $target['page'] ?? 1 ) ),
			);
			if ( isset( $target['page_label'] ) && is_string( $target['page_label'] ) && '' !== $target['page_label'] ) {
				$projected['page_label'] = $target['page_label'];
			}
			return $projected;
		}
		if ( 'epub' === $type && isset( $target['href'] ) && is_string( $target['href'] ) ) {
			return array(
				'type' => 'epub',
				'href' => $target['href'],
			);
		}
		return null;
	}

	/**
	 * Read contributor lists for one page of items.
	 *
	 * @param array<int,int> $item_ids Item IDs.
	 * @return array<int,array<int,array<string,mixed>>>|WP_Error
	 */
	private function item_contributors( array $item_ids ) {
		$relationships = $this->table( 'item_author_relationships' );
		$authors       = $this->table( 'authors' );
		if ( null === $relationships || null === $authors ) {
			return $this->error( 'catalogue_export_unavailable' );
		}
		$rows = $this->chunked_rows(
			$item_ids,
			function ( array $chunk ) use ( $relationships, $authors ) {
				$placeholders = $this->placeholders( $chunk );
				// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Each normalized item ID receives one generated integer placeholder.
				$sql = $this->prepare( 'SELECT iar.item_id, iar.author_id, iar.author_role, iar.display_name, iar.sort_order, a.slug AS author_slug FROM %i iar LEFT JOIN %i a ON a.id = iar.author_id WHERE iar.item_id IN (' . $placeholders . ') ORDER BY iar.item_id ASC, iar.sort_order ASC, iar.id ASC', array_merge( array( $relationships, $authors ), $chunk ) );
				// phpcs:enable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
				return null === $sql ? $this->error( 'catalogue_export_query_failed' ) : $this->rows( $sql );
			}
		);
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$map = array();
		foreach ( $rows as $row ) {
			$item_id = (int) ( $row['item_id'] ?? 0 );
			$slug    = $row['author_slug'] ?? null;
			$entry   = array(
				'author'       => is_string( $slug ) && '' !== $slug ? 'author:' . $slug : null,
				'role'         => (string) ( $row['author_role'] ?? '' ),
				'display_name' => $this->text_or_null( $row, 'display_name' ),
				'sort_order'   => (int) ( $row['sort_order'] ?? 0 ),
			);
			if ( null === $entry['author'] ) {
				$entry['author_origin_id'] = (int) ( $row['author_id'] ?? 0 );
			}
			$map[ $item_id ][] = $entry;
		}
		return $map;
	}

	/**
	 * Read term references for one page of items.
	 *
	 * @param array<int,int> $item_ids Item IDs.
	 * @return array<int,array<int,string>>|WP_Error
	 */
	private function item_terms( array $item_ids ) {
		$relationships = $this->table( 'term_relationships' );
		$terms         = $this->table( 'terms' );
		if ( null === $relationships || null === $terms ) {
			return $this->error( 'catalogue_export_unavailable' );
		}
		$rows = $this->chunked_rows(
			$item_ids,
			function ( array $chunk ) use ( $relationships, $terms ) {
				$placeholders = $this->placeholders( $chunk );
				// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Each normalized item ID receives one generated integer placeholder.
				$sql = $this->prepare( 'SELECT tr.item_id, t.taxonomy, t.slug FROM %i tr INNER JOIN %i t ON t.term_id = tr.term_id WHERE tr.item_id IN (' . $placeholders . ') ORDER BY tr.item_id ASC, t.taxonomy ASC, t.slug ASC', array_merge( array( $relationships, $terms ), $chunk ) );
				// phpcs:enable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
				return null === $sql ? $this->error( 'catalogue_export_query_failed' ) : $this->rows( $sql );
			}
		);
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$map = array();
		foreach ( $rows as $row ) {
			$item_id = (int) ( $row['item_id'] ?? 0 );
			$map[ $item_id ][] = 'term:' . (string) ( $row['taxonomy'] ?? '' ) . ':' . (string) ( $row['slug'] ?? '' );
		}
		return $map;
	}

	/**
	 * Read author aliases for one page of authors.
	 *
	 * @param array<int,int> $author_ids Author IDs.
	 * @return array<int,array<int,array{name:string,type:string}>>|WP_Error
	 */
	private function author_aliases( array $author_ids ) {
		$aliases = $this->table( 'author_aliases' );
		if ( null === $aliases ) {
			return $this->error( 'catalogue_export_unavailable' );
		}
		$rows = $this->chunked_rows(
			$author_ids,
			function ( array $chunk ) use ( $aliases ) {
				$placeholders = $this->placeholders( $chunk );
				// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Each normalized author ID receives one generated integer placeholder.
				$sql = $this->prepare( 'SELECT author_id, alias_name, type FROM %i WHERE author_id IN (' . $placeholders . ') ORDER BY author_id ASC, id ASC', array_merge( array( $aliases ), $chunk ) );
				// phpcs:enable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
				return null === $sql ? $this->error( 'catalogue_export_query_failed' ) : $this->rows( $sql );
			}
		);
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$map = array();
		foreach ( $rows as $row ) {
			$map[ (int) ( $row['author_id'] ?? 0 ) ][] = array(
				'name' => (string) ( $row['alias_name'] ?? '' ),
				'type' => (string) ( $row['type'] ?? '' ),
			);
		}
		return $map;
	}

	/**
	 * Read the identifiers of one page of authors.
	 *
	 * @param array<int,int> $author_ids Author IDs.
	 * @return array<int,array<string,string>>|WP_Error
	 */
	private function author_identifiers( array $author_ids ) {
		$authors = $this->table( 'authors' );
		if ( null === $authors ) {
			return $this->error( 'catalogue_export_unavailable' );
		}
		// The person's row was read a moment earlier, so a public export asks again
		// here: only what stands beside a confirmed person may leave.
		$rows = 'public' === $this->scope
			? $this->author_rows( 'author_identifiers', 'SELECT author_id, scheme, value FROM %i WHERE author_id IN (', ") AND author_id IN (SELECT id FROM %i WHERE certainty = 'confirmed') ORDER BY author_id ASC, scheme ASC", $author_ids, array( $authors ) )
			: $this->author_rows( 'author_identifiers', 'SELECT author_id, scheme, value FROM %i WHERE author_id IN (', ') ORDER BY author_id ASC, scheme ASC', $author_ids );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$map = array();
		foreach ( $rows as $row ) {
			$map[ (int) ( $row['author_id'] ?? 0 ) ][ (string) ( $row['scheme'] ?? '' ) ] = (string) ( $row['value'] ?? '' );
		}
		return $map;
	}

	/**
	 * Read the former slugs of one page of authors.
	 *
	 * @param array<int,int> $author_ids Author IDs.
	 * @return array<int,list<string>>|WP_Error
	 */
	private function author_former_slugs( array $author_ids ) {
		$rows = $this->author_rows( 'author_addresses', 'SELECT author_id, slug FROM %i WHERE author_id IN (', ') ORDER BY author_id ASC, slug ASC', $author_ids );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$map = array();
		foreach ( $rows as $row ) {
			$map[ (int) ( $row['author_id'] ?? 0 ) ][] = (string) ( $row['slug'] ?? '' );
		}
		return $map;
	}

	/**
	 * Read one table's rows for one page of authors.
	 *
	 * @param string         $name Table key.
	 * @param literal-string $before Fixed SQL before the ID placeholders.
	 * @param literal-string $after Fixed SQL after them.
	 * @param array<int,int> $author_ids Author IDs.
	 * @param list<string>   $more Values for the placeholders in what comes after.
	 * @return array<int,array<string,mixed>>|WP_Error
	 */
	private function author_rows( string $name, string $before, string $after, array $author_ids, array $more = array() ) {
		$table = $this->table( $name );
		if ( null === $table ) {
			return $this->error( 'catalogue_export_unavailable' );
		}
		return $this->chunked_rows(
			$author_ids,
			function ( array $chunk ) use ( $table, $before, $after, $more ) {
				$sql = $this->prepare( $before . $this->placeholders( $chunk ) . $after, array_merge( array( $table ), $chunk, $more ) );
				return null === $sql ? $this->error( 'catalogue_export_query_failed' ) : $this->rows( $sql );
			}
		);
	}

	/**
	 * Resolve term identities by ID.
	 *
	 * @param array<int,int> $term_ids Term IDs.
	 * @return array<int,array{taxonomy:string,slug:string}>|WP_Error
	 */
	private function term_identities( array $term_ids ) {
		$terms = $this->table( 'terms' );
		if ( null === $terms ) {
			return $this->error( 'catalogue_export_unavailable' );
		}
		$rows = $this->chunked_rows(
			$term_ids,
			function ( array $chunk ) use ( $terms ) {
				$placeholders = $this->placeholders( $chunk );
				// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Each normalized term ID receives one generated integer placeholder.
				$sql = $this->prepare( 'SELECT term_id, taxonomy, slug FROM %i WHERE term_id IN (' . $placeholders . ')', array_merge( array( $terms ), $chunk ) );
				// phpcs:enable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
				return null === $sql ? $this->error( 'catalogue_export_query_failed' ) : $this->rows( $sql );
			}
		);
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$map = array();
		foreach ( $rows as $row ) {
			$map[ (int) ( $row['term_id'] ?? 0 ) ] = array(
				'taxonomy' => (string) ( $row['taxonomy'] ?? '' ),
				'slug'     => (string) ( $row['slug'] ?? '' ),
			);
		}
		return $map;
	}

	/**
	 * Resolve author slugs by ID.
	 *
	 * @param array<int,int> $author_ids Author IDs.
	 * @return array<int,string>|WP_Error
	 */
	private function author_identities( array $author_ids ) {
		$authors = $this->table( 'authors' );
		if ( null === $authors ) {
			return $this->error( 'catalogue_export_unavailable' );
		}
		$rows = $this->chunked_rows(
			$author_ids,
			function ( array $chunk ) use ( $authors ) {
				$placeholders = $this->placeholders( $chunk );
				// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Each normalized author ID receives one generated integer placeholder.
				$sql = $this->prepare( 'SELECT id, slug FROM %i WHERE id IN (' . $placeholders . ')', array_merge( array( $authors ), $chunk ) );
				// phpcs:enable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
				return null === $sql ? $this->error( 'catalogue_export_query_failed' ) : $this->rows( $sql );
			}
		);
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$map = array();
		foreach ( $rows as $row ) {
			$map[ (int) ( $row['id'] ?? 0 ) ] = (string) ( $row['slug'] ?? '' );
		}
		return $map;
	}

	/**
	 * Resolve the owning item slug of source versions.
	 *
	 * @param array<int,int> $version_ids Version IDs.
	 * @return array<int,string>|WP_Error
	 */
	private function version_identities( array $version_ids ) {
		$versions = $this->table( 'item_versions' );
		$items    = $this->table( 'items' );
		if ( null === $versions || null === $items ) {
			return $this->error( 'catalogue_export_unavailable' );
		}
		$rows = $this->chunked_rows(
			$version_ids,
			function ( array $chunk ) use ( $versions, $items ) {
				$placeholders = $this->placeholders( $chunk );
				// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Each normalized version ID receives one generated integer placeholder.
				$sql = $this->prepare( 'SELECT v.id, i.slug FROM %i v INNER JOIN %i i ON i.id = v.item_id WHERE v.id IN (' . $placeholders . ')', array_merge( array( $versions, $items ), $chunk ) );
				// phpcs:enable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
				return null === $sql ? $this->error( 'catalogue_export_query_failed' ) : $this->rows( $sql );
			}
		);
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$map = array();
		foreach ( $rows as $row ) {
			$map[ (int) ( $row['id'] ?? 0 ) ] = (string) ( $row['slug'] ?? '' );
		}
		return $map;
	}

	/**
	 * Return which of the supplied item IDs are publicly discoverable.
	 *
	 * @param array<int,int> $item_ids Candidate item IDs.
	 * @return array<int,bool>|WP_Error
	 */
	private function public_item_ids( array $item_ids ) {
		$items = $this->table( 'items' );
		if ( null === $items ) {
			return $this->error( 'catalogue_export_unavailable' );
		}
		$where = $this->public_item_where();
		if ( is_wp_error( $where ) ) {
			return $where;
		}
		$rows = $this->chunked_rows(
			$item_ids,
			function ( array $chunk ) use ( $items, $where ) {
				$placeholders = $this->placeholders( $chunk );
				// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Each normalized item ID receives one generated integer placeholder.
				$sql = $this->prepare( 'SELECT i.id FROM %i i WHERE i.id IN (' . $placeholders . ') AND ' . $where, array_merge( array( $items ), $chunk ) );
				// phpcs:enable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
				return null === $sql ? $this->error( 'catalogue_export_query_failed' ) : $this->rows( $sql );
			}
		);
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$set = array();
		foreach ( $rows as $row ) {
			$set[ (int) ( $row['id'] ?? 0 ) ] = true;
		}
		return $set;
	}

	/**
	 * Return which of the supplied collection IDs are public.
	 *
	 * @param array<int,int> $collection_ids Candidate collection IDs.
	 * @return array<int,bool>|WP_Error
	 */
	private function public_collection_ids( array $collection_ids ) {
		$collections = $this->table( 'collections' );
		if ( null === $collections ) {
			return $this->error( 'catalogue_export_unavailable' );
		}
		$rows = $this->chunked_rows(
			$collection_ids,
			function ( array $chunk ) use ( $collections ) {
				$placeholders = $this->placeholders( $chunk );
				// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Each normalized collection ID receives one generated integer placeholder.
				$sql = $this->prepare( "SELECT id FROM %i WHERE id IN (" . $placeholders . ") AND visibility = 'public'", array_merge( array( $collections ), $chunk ) );
				// phpcs:enable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
				return null === $sql ? $this->error( 'catalogue_export_query_failed' ) : $this->rows( $sql );
			}
		);
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$set = array();
		foreach ( $rows as $row ) {
			$set[ (int) ( $row['id'] ?? 0 ) ] = true;
		}
		return $set;
	}

	/**
	 * Count shared-access grants per entity without reading a principal.
	 *
	 * @param string         $entity_type `item` or `collection`.
	 * @param array<int,int> $entity_ids Entity IDs.
	 * @return array<int,int>|WP_Error
	 */
	private function shared_access_counts( string $entity_type, array $entity_ids ) {
		if ( ! in_array( $entity_type, array( 'item', 'collection' ), true ) ) {
			return $this->error( 'catalogue_export_unavailable' );
		}
		$shared = $this->table( 'shared_access' );
		if ( null === $shared ) {
			return $this->error( 'catalogue_export_unavailable' );
		}
		$rows = $this->chunked_rows(
			$entity_ids,
			function ( array $chunk ) use ( $shared, $entity_type ) {
				$placeholders = $this->placeholders( $chunk );
				// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Each normalized entity ID receives one generated integer placeholder.
				$sql = $this->prepare( 'SELECT entity_id, COUNT(*) AS n FROM %i WHERE entity_type = %s AND entity_id IN (' . $placeholders . ') GROUP BY entity_id', array_merge( array( $shared, $entity_type ), $chunk ) );
				// phpcs:enable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
				return null === $sql ? $this->error( 'catalogue_export_query_failed' ) : $this->rows( $sql );
			}
		);
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$map = array();
		foreach ( $rows as $row ) {
			$map[ (int) ( $row['entity_id'] ?? 0 ) ] = (int) ( $row['n'] ?? 0 );
		}
		return $map;
	}

	/**
	 * Resolve item slugs by ID.
	 *
	 * @param array<int,int> $item_ids Item IDs.
	 * @return array<int,string>|WP_Error
	 */
	private function item_slugs( array $item_ids ) {
		$items = $this->table( 'items' );
		if ( null === $items ) {
			return $this->error( 'catalogue_export_unavailable' );
		}
		$rows = $this->chunked_rows(
			$item_ids,
			function ( array $chunk ) use ( $items ) {
				$placeholders = $this->placeholders( $chunk );
				// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Each normalized item ID receives one generated integer placeholder.
				$sql = $this->prepare( 'SELECT id, slug FROM %i WHERE id IN (' . $placeholders . ')', array_merge( array( $items ), $chunk ) );
				// phpcs:enable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
				return null === $sql ? $this->error( 'catalogue_export_query_failed' ) : $this->rows( $sql );
			}
		);
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$map = array();
		foreach ( $rows as $row ) {
			$map[ (int) ( $row['id'] ?? 0 ) ] = (string) ( $row['slug'] ?? '' );
		}
		return $map;
	}

	/**
	 * Exportable presentation and catalogue settings.
	 *
	 * Secrets, provider client identifiers, the Library page ID and every
	 * filesystem status path are deliberately absent.
	 *
	 * @return array<string,mixed>|WP_Error
	 */
	private function settings() {
		$public_languages = array();
		$languages_table  = $this->table( 'content_languages' );
		if ( null === $languages_table ) {
			return $this->error( 'catalogue_export_unavailable' );
		}
		$sql = $this->prepare( 'SELECT language_code FROM %i WHERE enabled = 1 ORDER BY sort_order ASC, language_code ASC LIMIT %d', array( $languages_table, 1000 ) );
		if ( null === $sql ) {
			return $this->error( 'catalogue_export_query_failed' );
		}
		$rows = $this->rows( $sql );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		foreach ( $rows as $row ) {
			$code = $row['language_code'] ?? null;
			if ( is_string( $code ) && '' !== $code ) {
				$public_languages[] = $code;
			}
		}
		$highlights = $this->highlight_settings();
		if ( is_wp_error( $highlights ) ) {
			return $highlights;
		}
		return array(
			'catalogue_visibility'    => $this->option( 'free_library_catalogue_visibility', 'public' ),
			'access_visibility'       => $this->option( 'free_library_access_visibility', 'public' ),
			'localization_enabled'    => $this->flag_option( 'free_library_localization_enabled' ),
			'variant_player_enabled'  => $this->flag_option( 'free_library_variant_player_enabled' ),
			'public_presentation'     => $this->filtered_option( 'free_library_public_presentation' ),
			'quick_filters'           => array(
				'enabled' => $this->flag_option( 'free_library_quick_filters_enabled', true ),
				'filters' => $this->filtered_option( 'free_library_quick_filters', array() ),
			),
			'recommendations'         => $this->filtered_option( 'free_library_recommendation_settings' ),
			'highlights'              => $highlights,
			'public_languages'        => $public_languages,
		);
	}

	/**
	 * Project the homepage highlight registry as item references.
	 *
	 * @return array{enabled:bool,mode:string|null,limit:int|null,items:array<int,string>,unresolved_count:int}|WP_Error
	 */
	private function highlight_settings() {
		$state   = $this->option( 'free_library_highlights', array() );
		$enabled = false;
		$mode    = null;
		$limit   = null;
		$raw     = array();
		if ( is_array( $state ) ) {
			$enabled = true === ( $state['enabled'] ?? null );
			$mode    = is_string( $state['mode'] ?? null ) ? $state['mode'] : null;
			$limit   = is_int( $state['limit'] ?? null ) ? $state['limit'] : null;
			$raw     = is_array( $state['ids'] ?? null ) ? $state['ids'] : array();
		}
		$selected = array();
		$excess   = 0;
		foreach ( $raw as $candidate ) {
			if ( ! is_int( $candidate ) || $candidate < 1 || in_array( $candidate, $selected, true ) ) {
				continue;
			}
			if ( count( $selected ) >= 100 ) {
				++$excess;
				continue;
			}
			$selected[] = $candidate;
		}
		if ( 'public' === $this->scope ) {
			// The public highlights read admits only anonymously visible items;
			// a hidden selection is omitted rather than counted.
			$admitted = $this->public_item_ids( $selected );
			if ( is_wp_error( $admitted ) ) {
				return $admitted;
			}
			$selected = array_values( array_filter( $selected, static function ( int $item_id ) use ( $admitted ): bool { return isset( $admitted[ $item_id ] ); } ) );
			$excess   = 0;
		}
		$slugs = $this->item_slugs( $selected );
		if ( is_wp_error( $slugs ) ) {
			return $slugs;
		}
		$items      = array();
		$unresolved = $excess;
		foreach ( $selected as $item_id ) {
			if ( isset( $slugs[ $item_id ] ) && '' !== $slugs[ $item_id ] ) {
				$items[] = 'item:' . $slugs[ $item_id ];
			} else {
				++$unresolved;
			}
		}
		return array(
			'enabled'          => $enabled,
			'mode'             => $mode,
			'limit'            => $limit,
			'items'            => $items,
			'unresolved_count' => $unresolved,
		);
	}

	/**
	 * Read one option without treating a missing WordPress function as an error.
	 *
	 * @param string $name Option name.
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	private function option( string $name, $default = null ) {
		return function_exists( 'get_option' ) ? get_option( $name, $default ) : $default;
	}

	/**
	 * Read one boolean option.
	 *
	 * @param string $name Option name.
	 * @param bool   $default Default value.
	 * @return bool
	 */
	private function flag_option( string $name, bool $default = false ): bool {
		$value = $this->option( $name, $default );
		return true === $value || 1 === $value || '1' === $value || 'true' === $value;
	}

	/**
	 * Read, decode and filter one JSON-capable option.
	 *
	 * @param string $name Option name.
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	private function filtered_option( string $name, $default = null ) {
		return $this->filter_json( $this->decode_json( $this->option( $name, $default ) ) );
	}

	/**
	 * Canonical JSON bytes: sorted object keys, no insignificant whitespace.
	 *
	 * @param mixed $value Value to encode.
	 * @return string|null Null when the value cannot be encoded.
	 */
	private function canonical_json( $value ): ?string {
		$sorted = $this->sort_json_keys( $value );
		$json   = function_exists( 'wp_json_encode' )
			? wp_json_encode( $sorted, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE )
			: json_encode( $sorted, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		return is_string( $json ) ? $json : null;
	}

	/**
	 * Recursively sort associative keys while preserving list order.
	 *
	 * @param mixed $value Value to sort.
	 * @return mixed
	 */
	private function sort_json_keys( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		if ( array_is_list( $value ) ) {
			$list = array();
			foreach ( $value as $child ) {
				$list[] = $this->sort_json_keys( $child );
			}
			return $list;
		}
		$keys = array_keys( $value );
		sort( $keys, SORT_STRING );
		$sorted = array();
		foreach ( $keys as $key ) {
			$sorted[ $key ] = $this->sort_json_keys( $value[ $key ] );
		}
		return $sorted;
	}

	/**
	 * Recursively drop forbidden keys from a free-form JSON value.
	 *
	 * @param mixed $value Decoded value.
	 * @param int   $depth Current depth.
	 * @return mixed
	 */
	private function filter_json( $value, int $depth = 0 ) {
		if ( $depth > 32 ) {
			return null;
		}
		if ( ! is_array( $value ) ) {
			return $value;
		}
		$is_list  = array_is_list( $value );
		$filtered = array();
		foreach ( $value as $key => $child ) {
			if ( is_string( $key ) && $this->forbidden_json_key( $key ) ) {
				continue;
			}
			if ( $is_list ) {
				$filtered[] = $this->filter_json( $child, $depth + 1 );
			} else {
				$filtered[ $key ] = $this->filter_json( $child, $depth + 1 );
			}
		}
		return $filtered;
	}

	/**
	 * Whether an extension key names non-exportable state.
	 *
	 * @param string $key Object key.
	 * @return bool
	 */
	private function forbidden_json_key( string $key ): bool {
		$lower = strtolower( $key );
		return in_array( $lower, self::FORBIDDEN_JSON_KEYS, true )
			|| str_starts_with( $lower, 'lms_' )
			|| str_ends_with( $lower, '_token' )
			|| str_ends_with( $lower, '_secret' )
			|| str_ends_with( $lower, '_password' )
			|| str_ends_with( $lower, '_user_id' )
			|| str_ends_with( $lower, '_by' );
	}

	/**
	 * Decode a stored JSON string without repairing invalid content.
	 *
	 * @param mixed $value Stored value.
	 * @return mixed Decoded value, the unchanged scalar, or null for invalid JSON.
	 */
	private function decode_json( $value ) {
		if ( ! is_string( $value ) ) {
			return $value;
		}
		$trimmed = trim( $value );
		if ( '' === $trimmed ) {
			return null;
		}
		if ( ! in_array( $trimmed[0], array( '{', '[' ), true ) ) {
			return $value;
		}
		$decoded = json_decode( $trimmed, true );
		return JSON_ERROR_NONE === json_last_error() ? $decoded : null;
	}

	/**
	 * Build one origin envelope with UTC timestamps.
	 *
	 * @param array<string,mixed> $row Source row.
	 * @param int|string          $id Native source identity.
	 * @param string              $created Created column, or empty.
	 * @param string              $modified Modified column, or empty.
	 * @return array{id:int|string,created_at:string|null,modified_at:string|null}
	 */
	private function origin( array $row, $id, string $created = 'date_created', string $modified = 'date_modified' ): array {
		return array(
			'id'          => $id,
			'created_at'  => '' === $created ? null : $this->iso_time( $row[ $created ] ?? null ),
			'modified_at' => '' === $modified ? null : $this->iso_time( $row[ $modified ] ?? null ),
		);
	}

	/**
	 * Convert one stored local datetime to UTC ISO 8601.
	 *
	 * @param mixed $value Stored value.
	 * @return string|null Null for absence, zero dates or an unprovable conversion.
	 */
	private function iso_time( $value ): ?string {
		if ( ! is_string( $value ) || '' === $value || str_starts_with( $value, '0000-00-00' ) ) {
			return null;
		}
		if ( ! function_exists( 'get_gmt_from_date' ) ) {
			return null;
		}
		$converted = (string) get_gmt_from_date( $value, 'Y-m-d\TH:i:s\Z' );
		return '' !== $converted ? $converted : null;
	}

	/**
	 * Return a nullable text column without coercing null to an empty string.
	 *
	 * @param array<string,mixed> $row Source row.
	 * @param string              $key Column name.
	 * @return string|null
	 */
	private function text_or_null( array $row, string $key ): ?string {
		if ( ! array_key_exists( $key, $row ) || null === $row[ $key ] ) {
			return null;
		}
		return is_scalar( $row[ $key ] ) ? (string) $row[ $key ] : null;
	}

	/**
	 * Read one stored SQL flag as a boolean.
	 *
	 * @param array<string,mixed> $row Source row.
	 * @param string              $key Column name.
	 * @return bool
	 */
	private function flag( array $row, string $key ): bool {
		$value = $row[ $key ] ?? 0;
		return 1 === (int) $value || true === $value;
	}

	/**
	 * Extract positive unique integer values from rows.
	 *
	 * @param array<mixed> $rows Source rows.
	 * @param string       $key Column name.
	 * @return array<int,int>
	 */
	private function column_values( array $rows, string $key ): array {
		$values = array();
		foreach ( $rows as $row ) {
			$value = (int) ( is_array( $row ) ? ( $row[ $key ] ?? 0 ) : 0 );
			if ( $value > 0 && ! in_array( $value, $values, true ) ) {
				$values[] = $value;
			}
		}
		return $values;
	}

	/**
	 * Run one ID-bounded query per chunk of at most 200 identifiers.
	 *
	 * @param array<int,int> $ids Identifier list.
	 * @param callable       $query Receives one chunk and returns rows or a refusal.
	 * @return array<int,array<string,mixed>>|WP_Error
	 */
	private function chunked_rows( array $ids, callable $query ) {
		$normalized = array();
		foreach ( $ids as $id ) {
			$value = (int) $id;
			if ( $value > 0 && ! in_array( $value, $normalized, true ) ) {
				$normalized[] = $value;
			}
		}
		$rows = array();
		foreach ( array_chunk( $normalized, 200 ) as $chunk ) {
			$result = $query( $chunk );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			if ( ! is_array( $result ) ) {
				return $this->error( 'catalogue_export_query_failed' );
			}
			foreach ( $result as $row ) {
				$rows[] = $row;
			}
		}
		return $rows;
	}

	/**
	 * Build a comma-separated integer placeholder list.
	 *
	 * @param array<int,mixed> $values Values bound in the same order.
	 * @return string
	 */
	private function placeholders( array $values ): string {
		return implode( ',', array_fill( 0, count( $values ), '%d' ) );
	}

	/**
	 * Mint one version identifier.
	 *
	 * @param string $item_slug Owning item slug.
	 * @param int    $version_id Native version ID.
	 * @return string
	 */
	private function version_id( string $item_slug, int $version_id ): string {
		return 'version:' . $item_slug . ':' . substr( hash( 'sha256', "free-library/version/v1\n" . $item_slug . "\n" . $version_id ), 0, 16 );
	}

	/**
	 * Mint one item-relation identifier.
	 *
	 * @param string $parent Parent slug.
	 * @param string $child Child slug.
	 * @param string $type Relation type.
	 * @param int    $id Native relation ID.
	 * @return string
	 */
	private function relation_id( string $parent, string $child, string $type, int $id ): string {
		return 'item_relation:' . substr( hash( 'sha256', "free-library/item-relation/v1\n" . $parent . "\n" . $child . "\n" . $type . "\n" . $id ), 0, 16 );
	}

	/**
	 * Resolve one table name through the canonical database service.
	 *
	 * @param string $name Table map key.
	 * @return string|null
	 */
	private function table( string $name ): ?string {
		if ( ! class_exists( 'Free_Library_Database' ) ) {
			return null;
		}
		try {
			$table = Free_Library_Database::instance()->get_table_name( $name );
		} catch ( Throwable $error ) {
			return null;
		}
		return is_string( $table ) && '' !== $table ? $table : null;
	}

	/**
	 * Return the current database port when it can prepare a query.
	 *
	 * @return object|null
	 */
	private function database(): ?object {
		global $wpdb;
		return is_object( $wpdb ) && method_exists( $wpdb, 'prepare' ) ? $wpdb : null;
	}

	/**
	 * Prepare one SQL template without leaking a driver message.
	 *
	 * @param string           $sql SQL template.
	 * @param array<int,mixed> $args Bound values.
	 * @return string|null
	 */
	private function prepare( string $sql, array $args ): ?string {
		$database = $this->database();
		if ( null === $database ) {
			return null;
		}
		try {
			$prepared = $database->prepare( $sql, $args );
		} catch ( Throwable $error ) {
			return null;
		}
		return is_string( $prepared ) && '' !== $prepared ? $prepared : null;
	}

	/**
	 * Read a bounded row list through the three-state database envelope.
	 *
	 * @param string $prepared_sql Prepared query.
	 * @return array<int,array<string,mixed>>|WP_Error
	 */
	private function rows( string $prepared_sql ) {
		if ( ! class_exists( 'Free_Library_Db_Result' ) ) {
			return $this->error( 'catalogue_export_unavailable' );
		}
		$result = Free_Library_Db_Result::rows( $prepared_sql );
		if ( $result->is_error() ) {
			return $this->error( 'catalogue_export_query_failed' );
		}
		if ( $result->is_empty() ) {
			return array();
		}
		$payload = $result->payload();
		return is_array( $payload ) ? array_values( $payload ) : $this->error( 'catalogue_export_query_failed' );
	}

	/**
	 * Read at most one row through the three-state database envelope.
	 *
	 * @param string $prepared_sql Prepared query.
	 * @return array<string,mixed>|WP_Error|null
	 */
	private function row( string $prepared_sql ) {
		if ( ! class_exists( 'Free_Library_Db_Result' ) ) {
			return $this->error( 'catalogue_export_unavailable' );
		}
		$result = Free_Library_Db_Result::row( $prepared_sql );
		if ( $result->is_error() ) {
			return $this->error( 'catalogue_export_query_failed' );
		}
		if ( $result->is_empty() ) {
			return null;
		}
		$payload = $result->payload();
		return is_array( $payload ) ? $payload : $this->error( 'catalogue_export_query_failed' );
	}

	/**
	 * Build one finite export refusal.
	 *
	 * @param string $code Contract error code.
	 * @return WP_Error
	 */
	private function error( string $code ): WP_Error {
		$statuses = array(
			'catalogue_export_invalid_section'   => 400,
			'catalogue_export_invalid_scope'     => 400,
			'catalogue_export_invalid_cursor'    => 400,
			'catalogue_export_invalid_per_page'  => 400,
			'catalogue_export_changed'           => 409,
			'catalogue_export_record_too_large'  => 413,
			'catalogue_export_page_too_large'    => 413,
		);
		$messages = array(
			'catalogue_export_unavailable'      => __( 'The catalogue export is unavailable on this installation.', 'free-library' ),
			'catalogue_export_query_failed'     => __( 'The catalogue could not be read safely for export.', 'free-library' ),
			'catalogue_export_encoding_failed'  => __( 'A catalogue record could not be encoded for export.', 'free-library' ),
			'catalogue_export_invalid_scope'    => __( 'The export scope must be all or public.', 'free-library' ),
			'catalogue_export_invalid_section'  => __( 'The export section is not known.', 'free-library' ),
			'catalogue_export_invalid_cursor'   => __( 'The export cursor is not valid for this section.', 'free-library' ),
			'catalogue_export_invalid_per_page' => __( 'The page size must be between 1 and 500.', 'free-library' ),
			'catalogue_export_changed'          => __( 'The catalogue changed during the export. Start a new export.', 'free-library' ),
			'catalogue_export_record_too_large' => __( 'A catalogue record exceeds the export size limit.', 'free-library' ),
			'catalogue_export_page_too_large'   => __( 'The requested page exceeds the export size limit.', 'free-library' ),
			'catalogue_export_output_failed'    => __( 'The export output could not be written completely.', 'free-library' ),
		);
		return new WP_Error(
			$code,
			$messages[ $code ] ?? __( 'The catalogue export could not be completed.', 'free-library' ),
			array( 'status' => $statuses[ $code ] ?? 500 )
		);
	}
}
