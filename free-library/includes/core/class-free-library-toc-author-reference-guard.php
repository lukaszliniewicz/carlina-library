<?php
/**
 * Read-only guard for author references in retained TOC snapshots.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Transaction_State' ) ) {
	require_once __DIR__ . '/class-free-library-transaction-state.php';
}
if ( ! class_exists( 'Free_Library_Version_TOC_Service' ) ) {
	require_once dirname( __DIR__ ) . '/services/class-free-library-version-toc-service.php';
}

/**
 * Read-only, fail-closed check for retained version TOC author references.
 *
 * Callers must lock every supplied author row in their active transaction
 * before invoking this guard. This class never starts or ends a transaction.
 * Reads deliberately bypass object caches: destructive-change proof must use
 * this transaction's database state, including retained canonical snapshots.
 */
final class Free_Library_TOC_Author_Reference_Guard {
	const PAGE_SIZE              = 8;
	private const MAX_AUTHOR_IDS = 100;

	/**
	 * Check the normalized index first, then verify retained TOC snapshots when
	 * the index contains no matching reference.
	 *
	 * @param array<int,int> $author_ids Positive, unique canonical author IDs.
	 * @param bool           $all_index_states Whether the index count includes all states.
	 * @param array<int,int> $rewritten Versions whose lists are about to lose these
	 *                                  references, so that a trial can ask what
	 *                                  would be left.
	 * @return bool|WP_Error
	 */
	public function has_references( array $author_ids, bool $all_index_states = false, array $rewritten = array() ): bool|WP_Error {
		if ( ! $this->valid_author_ids( $author_ids ) ) {
			return $this->unavailable();
		}

		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
			return $this->unavailable();
		}

		try {
			if ( true !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
				return $this->unavailable();
			}

			$toc_service    = new Free_Library_Version_TOC_Service();
			$toc_schema     = $toc_service->schema_status();
			$authors_schema = $toc_service->toc_authors_schema_status();
			if ( ! $this->schema_is_ready( $toc_schema ) || ! $this->schema_is_ready( $authors_schema ) ) {
				return $this->unavailable();
			}

			if ( ! class_exists( 'Free_Library_Database' ) ) {
				return $this->unavailable();
			}
			$authors_table      = Free_Library_Database::instance()->get_table_name( 'authors' );
			$version_tocs_table = $toc_service->table_name();
			$toc_authors_table  = $toc_service->toc_authors_table_name();
			if ( '' === $authors_table || '' === $version_tocs_table || '' === $toc_authors_table ) {
				return $this->unavailable();
			}
			$tables = array( $authors_table, $version_tocs_table, $toc_authors_table );
			foreach ( $tables as $table ) {
				$engine = null;
				if ( ! $this->checked_database_read(
					static function () use ( $wpdb, $table ) {
						return $wpdb->get_var(
							$wpdb->prepare(
								'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s',
								$table
							)
						);
					},
					$engine
				) || ! is_string( $engine ) || 0 !== strcasecmp( 'InnoDB', $engine ) ) {
					return $this->unavailable();
				}
			}

			$index_count = null;
			$skipped     = $rewritten ? ' AND version_id NOT IN (' . implode( ', ', array_fill( 0, count( $rewritten ), '%d' ) ) . ')' : '';
			$count_read  = $all_index_states
				? $this->checked_database_read(
					static function () use ( $wpdb, $toc_authors_table, $author_ids, $rewritten, $skipped ) {
						return $wpdb->get_var(
							$wpdb->prepare(
								'SELECT COUNT(*) FROM %i WHERE author_id IN (' . implode( ', ', array_fill( 0, count( $author_ids ), '%d' ) ) . ')' . $skipped, // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed words and placeholders only.
								array_merge( array( $toc_authors_table ), $author_ids, $rewritten )
							)
						);
					},
					$index_count
				)
				: $this->checked_database_read(
					static function () use ( $wpdb, $toc_authors_table, $author_ids, $rewritten, $skipped ) {
						return $wpdb->get_var(
							$wpdb->prepare(
								'SELECT COUNT(*) FROM %i WHERE author_id IN (' . implode( ', ', array_fill( 0, count( $author_ids ), '%d' ) ) . ") AND entry_state IN ('draft', 'published')" . $skipped, // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed words and placeholders only.
								array_merge( array( $toc_authors_table ), $author_ids, $rewritten )
							)
						);
					},
					$index_count
				);
			if ( ! $count_read ) {
				return $this->unavailable();
			}
			$parsed_index_count = $this->parse_decimal( $index_count, 0, PHP_INT_MAX );
			if ( null === $parsed_index_count ) {
				return $this->unavailable();
			}
			if ( $parsed_index_count > 0 ) {
				return true;
			}

			$high_water_value = null;
			if ( ! $this->checked_database_read(
				static function () use ( $wpdb, $version_tocs_table ) {
					return $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(version_id) FROM %i', $version_tocs_table ) );
				},
				$high_water_value
			) ) {
				return $this->unavailable();
			}
			if ( null === $high_water_value ) {
				return false;
			}
			$high_water = $this->parse_decimal( $high_water_value, 1, PHP_INT_MAX );
			if ( null === $high_water ) {
				return $this->unavailable();
			}

			$minimum_value = null;
			if ( ! $this->checked_database_read(
				static function () use ( $wpdb, $version_tocs_table ) {
					return $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(version_id) FROM %i', $version_tocs_table ) );
				},
				$minimum_value
			) ) {
				return $this->unavailable();
			}
			$minimum = $this->parse_decimal( $minimum_value, 1, PHP_INT_MAX );
			if ( null === $minimum || $minimum > $high_water ) {
				return $this->unavailable();
			}

			$requested_ids = array_fill_keys( $author_ids, true );
			$going         = array_fill_keys( $rewritten, true );
			$cursor        = 0;
			while ( true ) {
				$rows = null;
				if ( ! $this->checked_database_read(
					static function () use ( $wpdb, $version_tocs_table, $cursor, $high_water ) {
						return $wpdb->get_results(
							$wpdb->prepare(
								'SELECT version_id, draft_content_hash, OCTET_LENGTH(draft_json) AS draft_bytes, CASE WHEN OCTET_LENGTH(draft_json) <= %d THEN draft_json ELSE NULL END AS draft_json, published_content_hash, OCTET_LENGTH(published_json) AS published_bytes, CASE WHEN OCTET_LENGTH(published_json) <= %d THEN published_json ELSE NULL END AS published_json FROM %i WHERE version_id > %d AND version_id <= %d ORDER BY version_id ASC LIMIT %d',
								Free_Library_Version_TOC_Service::MAX_JSON_BYTES,
								Free_Library_Version_TOC_Service::MAX_JSON_BYTES,
								$version_tocs_table,
								$cursor,
								$high_water,
								self::PAGE_SIZE
							)
						);
					},
					$rows
				) || ! is_array( $rows ) || count( $rows ) > self::PAGE_SIZE ) {
					return $this->unavailable();
				}
				if ( empty( $rows ) ) {
					return false;
				}

				$page_cursor = $cursor;
				foreach ( $rows as $row ) {
					$version_id_value = null;
					if ( ! $this->row_value( $row, 'version_id', $version_id_value ) ) {
						return $this->unavailable();
					}
					$version_id = $this->parse_decimal( $version_id_value, 1, PHP_INT_MAX );
					if ( null === $version_id || $version_id <= $page_cursor || $version_id > $high_water ) {
						return $this->unavailable();
					}
					$page_cursor = $version_id;
					// The caller verified these lists and is taking the references out.
					if ( isset( $going[ $version_id ] ) ) {
						continue;
					}

					foreach ( array( 'draft', 'published' ) as $state ) {
						$reference_result = $this->snapshot_has_reference( $toc_service, $row, $state, $requested_ids );
						if ( is_wp_error( $reference_result ) ) {
							return $this->unavailable();
						}
						if ( $reference_result ) {
							return true;
						}
					}
				}
				$cursor = $page_cursor;
				if ( $cursor === $high_water ) {
					return false;
				}
			}
		} catch ( Throwable $error ) {
			return $this->unavailable();
		}
	}

	/**
	 * Validate the ordered list of canonical author IDs.
	 *
	 * @param array<mixed> $author_ids Candidate author identifiers.
	 * @return bool Whether the list satisfies the guard contract.
	 */
	private function valid_author_ids( array $author_ids ): bool {
		$count = count( $author_ids );
		if ( $count < 1 || $count > self::MAX_AUTHOR_IDS ) {
			return false;
		}
		$expected_key = 0;
		$seen         = array();
		foreach ( $author_ids as $key => $author_id ) {
			if ( $key !== $expected_key || ! is_int( $author_id ) || $author_id < 1 || isset( $seen[ $author_id ] ) ) {
				return false;
			}
			$seen[ $author_id ] = true;
			++$expected_key;
		}
		return true;
	}

	/**
	 * Check whether a schema probe returned a ready result.
	 *
	 * @param mixed $status Schema probe result.
	 * @return bool Whether both readiness flags are exact.
	 */
	private function schema_is_ready( $status ): bool {
		return is_array( $status ) && true === ( $status['ready'] ?? null ) && false === ( $status['probe_failed'] ?? null );
	}

	/**
	 * Run one checked database read. Null is a valid empty read; false or a
	 * populated wpdb error is always a failure.
	 *
	 * @param callable():mixed $read  Database read callback.
	 * @param mixed            $value Result returned by the callback.
	 */
	private function checked_database_read( callable $read, &$value ): bool {
		global $wpdb;
		$value = null;
		try {
			$wpdb->last_error = '';
			$value            = $read();
		} catch ( Throwable $error ) {
			return false;
		}
		return false !== $value && empty( $wpdb->last_error );
	}

	/**
	 * Parse a database integer without coercing malformed or overflowing values.
	 *
	 * @param mixed $value   Database value to parse.
	 * @param int   $minimum Inclusive lower bound.
	 * @param int   $maximum Inclusive upper bound.
	 * @return int|null
	 */
	private function parse_decimal( $value, int $minimum, int $maximum ): ?int {
		if ( is_int( $value ) ) {
			if ( $value < $minimum || $value > $maximum ) {
				return null;
			}
			return $value;
		}
		if ( ! is_string( $value ) || ! preg_match( '/^\d+$/D', $value ) ) {
			return null;
		}
		$digits = ltrim( $value, '0' );
		if ( '' === $digits ) {
			$digits = '0';
		}
		$maximum_string = (string) $maximum;
		if ( strlen( $digits ) > strlen( $maximum_string ) || ( strlen( $digits ) === strlen( $maximum_string ) && strcmp( $digits, $maximum_string ) > 0 ) ) {
			return null;
		}
		$integer = (int) $digits;
		if ( $integer < $minimum ) {
			return null;
		}
		return $integer;
	}

	/**
	 * Return one aliased database row value without conflating absent columns and NULL.
	 *
	 * @param array<string,mixed>|object $row   Database row.
	 * @param string                     $field Row property to read.
	 * @param mixed                      $value Output value from the row.
	 */
	private function row_value( $row, string $field, &$value ): bool {
		if ( is_array( $row ) && array_key_exists( $field, $row ) ) {
			$value = $row[ $field ];
			return true;
		}
		if ( is_object( $row ) && property_exists( $row, $field ) ) {
			$value = $row->{$field};
			return true;
		}
		return false;
	}

	/**
	 * Validate one absent-or-present snapshot, then check its canonical links.
	 *
	 * @param Free_Library_Version_TOC_Service $toc_service TOC service that validates canonical snapshots.
	 * @param array<string,mixed>|object       $row         TOC snapshot row.
	 * @param 'draft'|'published'              $state       Snapshot state to inspect.
	 * @param array<int,true>                  $requested_ids Author IDs whose references are checked.
	 * @return bool|WP_Error
	 */
	private function snapshot_has_reference( $toc_service, $row, string $state, array $requested_ids ): bool|WP_Error {
		$json  = null;
		$hash  = null;
		$bytes = null;
		if ( ! $this->row_value( $row, $state . '_json', $json ) || ! $this->row_value( $row, $state . '_content_hash', $hash ) || ! $this->row_value( $row, $state . '_bytes', $bytes ) ) {
			return $this->unavailable();
		}
		if ( ( null !== $json && ! is_string( $json ) ) || ( null !== $hash && ! is_string( $hash ) ) ) {
			return $this->unavailable();
		}

		if ( null === $bytes ) {
			if ( null === $json && ( null === $hash || '' === $hash ) ) {
				return false;
			}
			return $this->unavailable();
		}
		$byte_count = $this->parse_decimal( $bytes, 0, PHP_INT_MAX );
		if ( null === $byte_count ) {
			return $this->unavailable();
		}
		if ( 0 === $byte_count ) {
			if ( '' === $json && ( null === $hash || '' === $hash ) ) {
				return false;
			}
			return $this->unavailable();
		}
		if ( $byte_count > Free_Library_Version_TOC_Service::MAX_JSON_BYTES || ! is_string( $json ) || strlen( $json ) !== $byte_count || ! is_string( $hash ) || ! preg_match( '/^[a-f0-9]{64}$/D', $hash ) ) {
			return $this->unavailable();
		}

		$entries = $toc_service->verify_stored_entries( $json, $hash );
		if ( ! is_array( $entries ) ) {
			return $this->unavailable();
		}
		$links = $toc_service->collect_canonical_author_links( $entries );
		foreach ( $links as $link ) {
			if ( $link['author_id'] < 1 ) {
				return $this->unavailable();
			}
			if ( isset( $requested_ids[ $link['author_id'] ] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Return the generic fail-closed error for an unavailable reference check.
	 *
	 * @return WP_Error Redacted service-unavailable error.
	 */
	private function unavailable(): WP_Error {
		return new WP_Error(
			'toc_author_reference_unavailable',
			__( 'The author references could not be checked safely.', 'free-library' ),
			array( 'status' => 503 )
		);
	}
}
