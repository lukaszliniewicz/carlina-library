<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Standalone lock double requires the production class name.
/**
 * Disposable atomic database protocol for bounded YouTube apply and replay.
 *
 * @package FreeLibrary
 */

// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed, Generic.Files.OneObjectStructurePerFile.MultipleFound -- One standalone atomic protocol shares production-signature doubles and assertion helpers.
require __DIR__ . '/youtube-conversion-plan-regression.php';

/**
 * Fixed time for exact readbacks.
 *
 * @param string $format WordPress time format.
 */
function current_time( string $format ): string {
	plan_assert( 'mysql' === $format, 'only MySQL date requested' );
	return $GLOBALS['apply_time'] ?? '2026-10-06 13:00:00';
}

/**
 * Fixture language normalization without provider access.
 *
 * @param mixed  $language Current item language.
 * @param string $fallback Undetermined language.
 */
function free_library_normalize_language_code( $language, string $fallback ): string {
	return is_string( $language ) && '' !== $language ? strtolower( str_replace( '_', '-', $language ) ) : $fallback;
}

/** Existing storage-lock contract, without opening a provider or filesystem. */
class Free_Library_Media_Storage_Migration {
	/**
	 * Acquire only explicitly selected IDs with a zero timeout.
	 *
	 * @param int $id Item identifier.
	 * @param int $timeout Lock timeout.
	 * @return bool
	 */
	public static function acquire_item_storage_lock( int $id, int $timeout ): bool {
		plan_assert( 0 === $timeout, 'nonblocking storage lock' );
		$GLOBALS['wpdb']->events[] = 'acquire:' . $id;
		return $id !== $GLOBALS['apply_lock_failure'];
	}

	/**
	 * Record reverse release without claiming ownership of other locks.
	 *
	 * @param int $id Item identifier.
	 */
	public static function release_item_storage_lock( int $id ): void {
		$GLOBALS['wpdb']->events[] = 'release:' . $id;
	}
}

/** Existing finite mutable authority contract without host/provider access. */
class Free_Library_LMS_Authoring_Adapter {
	/**
	 * Return the configured finite deletion decision for exact version IDs.
	 *
	 * @param int[] $versions Selected created IDs.
	 * @param int[] $items No item deletion is requested.
	 * @return mixed
	 * @throws RuntimeException For a deliberately unavailable adapter.
	 */
	public static function inspect_library_reference_deletion( array $versions, array $items ) {
		plan_assert( 1 <= count( $versions ) && 25 >= count( $versions ) && array() === $items, 'inverse inspects only one created version' );
		if ( 'throw' === $GLOBALS['restore_adapter'] ) {
			throw new RuntimeException( 'private adapter diagnostic' );
		}
		$GLOBALS['restore_adapter_calls'][] = $versions;
		return $GLOBALS['restore_adapter'];
	}
}

/** One mutable extension of the existing Plan protocol, with atomic copies. */
class Apply_YouTube_DB extends Plan_YouTube_DB {
	/**
	 * Per-site prefix used by the production passive P3 table-name declaration.
	 *
	 * @var string
	 */
	public string $prefix = 'wp_';
	/**
	 * Exact options table.
	 *
	 * @var string
	 */
	public string $options = 'wp_options';
	/**
	 * Native insert acknowledgement.
	 *
	 * @var int|string
	 */
	public $insert_id = 0;
	/**
	 * Current native transaction.
	 *
	 * @var bool
	 */
	public bool $active = false;
	/**
	 * Unavailable native transaction probe.
	 *
	 * @var bool
	 */
	public bool $unknown = false;
	/**
	 * Private options rows.
	 *
	 * @var array<string,array<string,mixed>>
	 */
	public array $receipts = array();
	/**
	 * Focused native faults.
	 *
	 * @var array<string,list<mixed>>
	 */
	public array $apply_faults = array();
	/**
	 * Known inbound reference rows by physical table.
	 *
	 * @var array<string,list<array<string,mixed>>>
	 */
	public array $references = array();
	/**
	 * Explicit metadata absence or engine drift by physical table.
	 *
	 * @var array<string,string|null>
	 */
	public array $engines = array();
	/**
	 * Native metadata invocation counts by exact table.
	 *
	 * @var array<string,int>
	 */
	public array $engine_reads = array();
	/**
	 * Atomic preimage.
	 *
	 * @var array<mixed>
	 */
	private array $saved = array();

	/**
	 * Return only the native missing-savepoint diagnostic required by the guard.
	 *
	 * @param string $sql Native diagnostic read.
	 * @param string $format Native array result shape.
	 * @return array<string,int>
	 */
	public function get_row( string $sql, string $format ): array {
		plan_assert( 'SHOW ERRORS LIMIT 1' === $sql && ARRAY_A === $format, 'only transaction diagnostic read' );
		return array( 'Code' => 1305 );
	}

	/**
	 * Execute the finite atomic protocol, reusing all unchanged Plan reads.
	 *
	 * @param string $sql Prepared native SQL.
	 * @return mixed
	 * @throws RuntimeException For a deliberately uncertain response.
	 */
	public function query( string $sql ) {
		if ( str_starts_with( $sql, 'SAVEPOINT ' ) ) {
			return $this->unknown ? false : 0;
		}
		if ( str_starts_with( $sql, 'RELEASE SAVEPOINT ' ) ) {
			$this->last_error = $this->active ? '' : 'missing';
			return $this->active ? 0 : false;
		}
		$plain = str_replace( '`', '', $sql );
		plan_assert( ! $this->root_source_columns_absent || ! str_contains( $plain, 'FROM wp_free_library_items ' ) || ! preg_match( '/\b(?:source_type|source_value)\b/', $plain ), 'locked item reads do not require retired root columns' );
		$label = null;
		if ( str_starts_with( $sql, 'START ' ) ) {
			$label = 'start';
		} elseif ( str_starts_with( $sql, 'COMMIT ' ) ) {
			$label = 'commit';
		} elseif ( str_starts_with( $sql, 'ROLLBACK ' ) ) {
			$label = 'rollback';
		} elseif ( str_contains( $sql, 'information_schema.TABLES' ) ) {
			$label = 'engine';
		} elseif ( str_starts_with( $plain, 'SELECT id FROM wp_free_library_items ' ) ) {
			$label = 'item_lock';
		} elseif ( str_starts_with( $plain, 'SELECT id FROM wp_free_library_item_versions WHERE item_id=' ) ) {
			$label = 'version_lock';
		} elseif ( preg_match( '/^SELECT (?:id|version_id AS id) FROM /', $plain ) ) {
			preg_match( '/FROM (\w+) WHERE (?:(\w+) IN|CASE)/', $plain, $reference );
			$label = 'reference:' . $reference[1] . ':' . ( $reference[2] ?? 'payload' );
		} elseif ( str_starts_with( $plain, 'DELETE FROM ' ) ) {
			$label = 'version_delete';
		} elseif ( str_contains( $plain, 'FROM wp_options ' ) ) {
			$label = str_contains( $sql, 'OCTET_LENGTH' ) ? 'receipt_length' : 'receipt_read';
		} elseif ( str_starts_with( $plain, 'INSERT INTO wp_options ' ) ) {
			$label = 'receipt_insert';
		} elseif ( str_starts_with( $plain, 'INSERT INTO wp_free_library_item_versions ' ) ) {
			$label = 'version_insert';
		} elseif ( str_starts_with( $plain, 'UPDATE ' ) ) {
			$label = 'item_update';
		} elseif ( str_starts_with( $plain, 'SELECT * ' ) ) {
			$label = 'version_readback';
		} elseif ( str_contains( $sql, 'FOR UPDATE' ) ) {
			$label = 'item_readback';
		}
		if ( null === $label ) {
			return parent::query( $sql );
		}
		plan_assert( $this->suppressed && '' === $this->last_error, 'apply diagnostics suppressed and cleared' );
		$this->events[] = $label;
		$normal         = function () use ( $label, $plain, $sql ): int {
			$rows = array();
			if ( 'start' === $label ) {
				$this->saved  = array( $this->items, $this->versions, $this->receipts );
				$this->active = true;
				return 0;
			}
			if ( 'rollback' === $label ) {
				list( $this->items, $this->versions, $this->receipts ) = $this->saved;
				$this->active = false;
				return 0;
			}
			if ( 'commit' === $label ) {
				$this->active = false;
				return 0;
			}
			if ( 'engine' === $label ) {
				preg_match( "/CAST\('([^']+)' AS BINARY\)/", $sql, $match );
				$this->engine_reads[ $match[1] ] = ( $this->engine_reads[ $match[1] ] ?? 0 ) + 1;
				$engine                          = array_key_exists( $match[1], $this->engines ) ? $this->engines[ $match[1] ] : 'InnoDB';
				if ( null !== $engine ) {
					$rows[] = array(
						'table_name' => $match[1],
						'engine'     => $engine,
					);
				}
			} elseif ( str_starts_with( $label, 'reference:' ) ) {
				list( , $table, $column ) = explode( ':', $label );
				if ( 'wp_free_library_version_tocs' === $table && str_starts_with( $plain, 'SELECT id FROM ' ) ) {
					$this->last_error = 'private absent id column';
					return 0;
				}
				if ( 'payload' === $column ) {
					preg_match_all( "/,'([0-9]+)'\)=1/", $plain, $targets );
					$selected = $targets[1];
				} else {
					preg_match( '/ IN \(([0-9,]+)\)/', $plain, $targets );
					$selected = explode( ',', $targets[1] );
				}

				foreach ( $this->references[ $table ] ?? array() as $reference ) {
					$hit = 'payload' === $column ? ( ! is_object( json_decode( $reference['payload'] ) ) || ! is_array( json_decode( $reference['payload'] )->media_tracks ?? null ) || array_intersect( $selected, array_map( 'strval', array_column( json_decode( $reference['payload'], true )['media_tracks'][0]['sources'] ?? array(), 'library_version_id' ) ) ) ) : in_array( (string) ( $reference[ $column ] ?? '' ), $selected, true );
					if ( $hit ) {
						$rows[] = array( 'id' => $reference['id'] );
						break;
					}
				}
				if ( 'source_version_id' === $column ) {
					foreach ( $this->versions as $version ) {
						if ( in_array( (string) ( $version['source_version_id'] ?? '' ), $selected, true ) ) {
							$rows = array( array( 'id' => $version['id'] ) );
							break;
						}
					}
				}
			} elseif ( 'version_delete' === $label ) {
				preg_match( '/WHERE id=(\d+) AND item_id=(\d+)/', $plain, $deleted );
				if ( ! isset( $this->versions[ (int) $deleted[1] ] ) || (string) $this->versions[ (int) $deleted[1] ]['item_id'] !== $deleted[2] ) {
					return 0;
				}
				unset( $this->versions[ (int) $deleted[1] ] );
				return 1;
			} elseif ( str_starts_with( $label, 'receipt_' ) ) {
				if ( 'receipt_insert' === $label ) {
					$values = $this->values( $sql );
					plan_assert( ! isset( $this->receipts[ $values[0] ] ), 'receipt never overwritten' );
					$this->receipts[ $values[0] ] = array(
						'option_name'  => $values[0],
						'option_value' => $values[1],
						'autoload'     => $values[2],
					);
					return 1;
				}
				preg_match( "/option_name='([^']+)'/", $sql, $match );
				if ( isset( $this->receipts[ $match[1] ] ) ) {
					$row    = $this->receipts[ $match[1] ];
					$rows[] = 'receipt_length' === $label ? array(
						'option_name' => $row['option_name'],
						'text_bytes'  => (string) strlen( $row['option_value'] ),
					) : $row;
				}
			} elseif ( 'version_insert' === $label ) {
				preg_match( '/\(([^)]+)\) VALUES/', $plain, $match );
				$columns                  = explode( ',', $match[1] );
				$values                   = $this->values( $sql );
				$id                       = empty( $this->versions ) ? 200 : max( array_keys( $this->versions ) ) + 1;
				$row                      = array_combine( $columns, $values );
				$row['id']                = (string) $id;
				$row['source_metadata']   = null;
				$row['original_filename'] = null;
				$this->versions[ $id ]    = $row;
				$this->insert_id          = $id;
				return 1;
			} elseif ( 'item_update' === $label ) {
				preg_match( '/WHERE id=(\d+) AND content_revision=(\d+)/', $sql, $match );
				$id = (int) $match[1];
				if ( (string) $this->items[ $id ]['content_revision'] !== $match[2] ) {
					return 0;
				}
				preg_match( "/youtube_id=(NULL|'((?:[^'\\\\]|\\\\.)*)'),content_revision=(\d+),date_modified='([^']+)'/", $sql, $update );
				$this->items[ $id ]['youtube_id']       = 'NULL' === $update[1] ? null : stripslashes( $update[2] );
				$this->items[ $id ]['content_revision'] = $update[3];
				$this->items[ $id ]['date_modified']    = $update[4];
				return 1;
			} else {
				preg_match( '/WHERE (?:id|item_id)=(\d+)/', $sql, $match );
				$id = (int) $match[1];
				if ( 'version_lock' === $label ) {
					foreach ( $this->versions as $row ) {
						if ( (string) $row['item_id'] === (string) $id ) {
							$rows[] = array( 'id' => $row['id'] );
						}
					}
					usort( $rows, static fn( array $a, array $b ): int => (int) $a['id'] <=> (int) $b['id'] );
					$rows = array_slice( $rows, 0, 101 );
				} elseif ( 'version_readback' === $label ) {
					if ( str_contains( $plain, 'WHERE item_id=' ) ) {
						$rows = array_values( array_filter( $this->versions, static fn( array $row ): bool => (string) $row['item_id'] === (string) $id ) );
						usort( $rows, static fn( array $a, array $b ): int => (int) $a['id'] <=> (int) $b['id'] );
						$rows = array_slice( $rows, 0, 101 );
					} else {
						$rows = isset( $this->versions[ $id ] ) ? array( $this->versions[ $id ] ) : array();
					}
				} elseif ( isset( $this->items[ $id ] ) ) {
					$rows[] = 'item_lock' === $label ? array( 'id' => $this->items[ $id ]['id'] ) : $this->project_item( $plain, $this->items[ $id ] );
				}
			}
			$this->last_result = array_map( static fn( array $row ): stdClass => (object) $row, $rows );
			return count( $rows );
		};
		if ( empty( $this->apply_faults[ $label ] ) ) {
			return $normal();
		}
		$fault = array_shift( $this->apply_faults[ $label ] );
		if ( is_callable( $fault ) ) {
			return $fault( $this, $normal );
		}
		if ( 'throw' === $fault ) {
			throw new RuntimeException( 'private provider/path/password' );
		}
		if ( 'error' === $fault ) {
			$result           = $normal();
			$this->last_error = 'private provider/path/password';
			return $result;
		}
		return $fault;
	}

	/**
	 * Decode only fixed prepared INSERT scalar literal syntax.
	 *
	 * @param string $sql Prepared INSERT.
	 * @return list<mixed>
	 */
	private function values( string $sql ): array {
		preg_match( '/VALUES \((.*)\)$/s', $sql, $match );
		$text     = $match[1];
		$values   = array();
		$length   = strlen( $text );
		$position = 0;
		while ( $position < $length ) {
			if ( ',' === $text[ $position ] || ' ' === $text[ $position ] ) {
				++$position;
				continue;
			}
			if ( "'" === $text[ $position ] ) {
				$value = '';
				for ( ++$position; $position < $length && "'" !== $text[ $position ]; ++$position ) {
					if ( '\\' === $text[ $position ] ) {
						$value .= $text[ $position++ ];
					}
					$value .= $text[ $position ];
				}
				$values[] = stripslashes( $value );
			} else {
				$start = $position;
				while ( $position < $length && ',' !== $text[ $position ] ) {
					++$position;
				}
				$value    = trim( substr( $text, $start, $position - $start ) );
				$values[] = 'NULL' === $value ? null : $value;
			}
			++$position;
		}
		return $values;
	}
}

if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}
require __DIR__ . '/../free-library/includes/services/class-free-library-youtube-conversion-apply.php';

/** Reset the one atomic fixture. */
function apply_reset(): Apply_YouTube_DB {
	plan_reset();
	$GLOBALS['apply_lock_failure']    = 0;
	$GLOBALS['restore_adapter_calls'] = array();
	$GLOBALS['apply_time']            = '2026-10-06 13:00:00';
	$GLOBALS['restore_adapter']       = array(
		'decision'                 => 'allow',
		'reason'                   => 'no_references',
		'library_version_ids'      => array(),
		'library_item_ids'         => array(),
		'working_media_source_ids' => array(),
		'working_media_track_ids'  => array(),
		'published_revision_ids'   => array(),
		'published_course_ids'     => array(),
		'contract_version'         => 1,
		'source'                   => 'none',
	);
	$db                               = new Apply_YouTube_DB();
	$db->items[1114]                  = plan_item();
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Standalone synthetic connection; no WordPress runtime is bootstrapped.
	$GLOBALS['wpdb'] = $db;
	return $db;
}

/**
 * Create an exact current reviewed manifest.
 *
 * @param int[] $ids Selected identifiers.
 * @return array<string,mixed>
 */
function apply_plan( array $ids = array( 1114 ) ): array {
	$plan = Free_Library_YouTube_Conversion_Plan::create( $ids, 7 );
	plan_assert( is_array( $plan ), 'apply fixture has ready manifest' );
	return $plan;
}

/**
 * Verify finite errors, private diagnostics and restored suppression.
 *
 * @param mixed  $result Failure envelope.
 * @param string $outcome Expected persistence classification.
 * @param bool   $restoring Whether the inverse is being checked.
 */
function apply_failure( $result, string $outcome = 'not_committed', bool $restoring = false ): void {
	plan_assert( $result instanceof WP_Error && ( $restoring ? 'youtube_conversion_restore_failed' : 'youtube_conversion_apply_failed' ) === $result->get_error_code(), 'finite apply failure' );
	$data = $result->get_error_data();
	plan_assert( array( 'stage', 'outcome' ) === array_keys( $data ) && $outcome === $data['outcome'], 'honest persistence outcome' );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Standalone finite diagnostic assertion without WordPress.
	plan_assert( ! str_contains( json_encode( array( $data, $result->get_error_message() ) ), 'private' ), 'no provider paths or diagnostics escape' );
	plan_assert( false === $GLOBALS['wpdb']->suppressed, 'apply suppression restored' );
}

/**
 * Seed a synthetic persisted v1 receipt, rather than enabling new v1 writes.
 *
 * This proves reconstruction and immutable bytes, not production provenance.
 *
 * @param Apply_YouTube_DB $db Owned synthetic connection.
 * @return array<string,mixed> Original historical manifest.
 */
function apply_seed_historical_receipt( Apply_YouTube_DB $db ): array {
	$manifest = Free_Library_YouTube_Conversion_Plan::create( array( 1114 ), 7, 1 );
	plan_assert( is_array( $manifest ), 'historical fixture plan is available' );
	$record = $manifest['items'][0];
	$new    = null;
	if ( $record['proposal']['create_attachment'] ) {
		$new                  = empty( $db->versions ) ? 200 : max( array_keys( $db->versions ) ) + 1;
		$db->versions[ $new ] = array(
			'item_id'             => '1114',
			'author_id'           => '0',
			'file_type'           => 'video',
			'source_type'         => 'youtube',
			'source_value'        => $record['preimage']['youtube_id'],
			'language_code'       => free_library_normalize_language_code( $db->items[1114]['language_code'], 'und' ),
			'version_role'        => 'main',
			'timeline_group'      => 'original',
			'is_primary'          => '1',
			'readiness_status'    => 'ready',
			'playback_compatible' => '1',
			'provider_managed'    => '0',
			'source_version_id'   => null,
			'source_hash'         => hash( 'sha256', 'youtube:' . $record['preimage']['youtube_id'] ),
			'date_created'        => $GLOBALS['apply_time'],
			'id'                  => (string) $new,
			'source_metadata'     => null,
			'original_filename'   => null,
		);
	}
	if ( 'retain' !== $record['action'] ) {
		$db->items[1114]['youtube_id']       = $record['proposal']['youtube_id'];
		$db->items[1114]['content_revision'] = (string) $record['proposal']['content_revision'];
		$db->items[1114]['date_modified']    = $GLOBALS['apply_time'];
	}
	$encode               = new ReflectionMethod( Free_Library_YouTube_Conversion_Apply::class, 'json' );
	$digest               = hash( 'sha256', $encode->invoke( null, $manifest ) );
	$key                  = 'free_library_youtube_conversion_receipt_v1_' . $digest;
	$bytes                = $encode->invoke(
		null,
		array(
			'schema_version'       => 1,
			'manifest_digest'      => $digest,
			'actor_id'             => 7,
			'installation_binding' => $manifest['installation_binding'],
			'preimage'             => $manifest,
			'postimage'            => Free_Library_YouTube_Conversion_Plan::create( array( 1114 ), 7, 1 ),
			'result'               => array(
				'schema_version'    => 1,
				'family'            => 'legacy_youtube',
				'manifest_digest'   => $digest,
				'replay'            => false,
				'committed'         => true,
				'followup_required' => true,
				'items'             => array(
					array(
						'item_id'            => 1114,
						'action'             => $record['action'],
						'content_revision'   => $record['proposal']['content_revision'],
						'created_version_id' => $new,
					),
				),
			),
		)
	);
	$db->receipts[ $key ] = array(
		'option_name'  => $key,
		'option_value' => $bytes,
		'autoload'     => 'no',
	);
	return $manifest;
}

foreach ( array( 'bare', 'matching', 'sentinel', 'terminal' ) as $history ) {
	$db = apply_reset();
	if ( 'matching' === $history ) {
		$db->versions[14] = plan_version();
	} elseif ( 'sentinel' === $history ) {
		$db->items[1114]['youtube_id'] = ' NuLl ';
		$db->versions[14]              = plan_version( 14, 'HistoricalWinner' );
	} else {
		$db->items[1114]['youtube_id'] = " Opaque'\\ID ";
	}
	if ( 'terminal' === $history ) {
		$db->items[1114]['content_revision'] = (string) ( PHP_INT_MAX - 2 );
	}
	$original   = array( $db->items, $db->versions );
	$manifest   = apply_seed_historical_receipt( $db );
	$applied    = array( $db->items, $db->versions, $db->receipts );
	$db->events = array();
	$replay     = Free_Library_YouTube_Conversion_Apply::apply( $manifest, 7 );
	plan_assert( is_array( $replay ) && 1 === $replay['schema_version'] && $replay['replay'] && array( $db->items, $db->versions, $db->receipts ) === $applied, 'historical v1 apply replay preserves complete persisted bytes' );
	plan_assert( ! array_intersect( array( 'item_update', 'version_insert', 'version_delete', 'receipt_insert' ), $db->events ), 'historical apply replay has zero catalogue and receipt writes' );
	$inverse = Free_Library_YouTube_Conversion_Apply::restore( $manifest, 7 );
	plan_assert( is_array( $inverse ) && 1 === $inverse['schema_version'] && $original[0][1114]['youtube_id'] === $db->items[1114]['youtube_id'] && $original[1] === $db->versions, 'historical inverse restores literal aliases and all original versions' );
	plan_assert( array_intersect_key( $db->receipts, $applied[2] ) === $applied[2], 'historical apply receipt remains byte-identical after inverse' );
	$restored   = array( $db->items, $db->versions, $db->receipts );
	$db->events = array();
	$retry      = Free_Library_YouTube_Conversion_Apply::restore( $manifest, 7 );
	plan_assert( is_array( $retry ) && $retry['replay'] && $retry['items'] === $inverse['items'] && array( $db->items, $db->versions, $db->receipts ) === $restored, 'historical inverse replay retains complete immutable receipts and restored bytes' );
	plan_assert( ! array_intersect( array( 'item_update', 'version_insert', 'version_delete', 'receipt_insert' ), $db->events ), 'historical inverse replay writes nothing' );
}

$db         = apply_reset();
$manifest   = Free_Library_YouTube_Conversion_Plan::create( array( 1114 ), 7, 1 );
$before     = array( $db->items, $db->versions, $db->receipts );
$db->events = array();
$result     = Free_Library_YouTube_Conversion_Apply::apply( $manifest, 7 );
apply_failure( $result );
plan_assert( 'historical_manifest_requires_replan' === $result->get_error_data()['stage'] && array( $db->items, $db->versions, $db->receipts ) === $before, 'unapplied v1 manifest requires a newly reviewed retirement plan' );
plan_assert( ! array_intersect( array( 'item_update', 'version_insert', 'version_delete', 'receipt_insert' ), $db->events ), 'unapplied v1 refusal precedes all catalogue and receipt writes' );

foreach ( array( 'manifest_string', 'manifest_action', 'result_schema', 'post_schema' ) as $damage ) {
	$db       = apply_reset();
	$manifest = apply_plan();
	if ( str_starts_with( $damage, 'manifest_' ) ) {
		if ( 'manifest_string' === $damage ) {
			$manifest['schema_version'] = '2';
		} else {
			$manifest['items'][0]['action'] = 'backfill_and_project';
		}
	} else {
		plan_assert( is_array( Free_Library_YouTube_Conversion_Apply::apply( $manifest, 7 ) ), 'mixed-schema receipt setup' );
		$key     = array_key_first( $db->receipts );
		$receipt = json_decode( $db->receipts[ $key ]['option_value'], true );
		$receipt[ 'result_schema' === $damage ? 'result' : 'postimage' ]['schema_version'] = 1;
		$encode                               = new ReflectionMethod( Free_Library_YouTube_Conversion_Apply::class, 'json' );
		$db->receipts[ $key ]['option_value'] = $encode->invoke( null, $receipt );
	}
	$before = array( $db->items, $db->versions, $db->receipts );
	apply_failure( Free_Library_YouTube_Conversion_Apply::apply( $manifest, 7 ) );
	plan_assert( array( $db->items, $db->versions, $db->receipts ) === $before, 'mixed schema cannot replay or mutate' );
}

$db                               = apply_reset();
$db->items[1114]['youtube_id']    = " Opaque'\\ID ";
$db->items[1114]['language_code'] = 'EN_us';
$plan                             = apply_plan();
$before                           = $db->items;
$result                           = Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 );
plan_assert( is_array( $result ) && $result['committed'] && $result['followup_required'] && ! $result['replay'], 'confirmed database-only backfill and retirement' );
plan_assert( 10 === $result['items'][0]['content_revision'] && 200 === $result['items'][0]['created_version_id'], 'actual created ID and revision' );
plan_assert( " Opaque'\\ID " === $db->versions[200]['source_value'] && 'en-us' === $db->versions[200]['language_code'], 'opaque identity and language preserved' );
plan_assert( 2 === $result['schema_version'] && null === $db->items[1114]['youtube_id'], 'v2 clears bare alias after preserving canonical identity' );
plan_assert( $before[1114]['extra_data'] === $db->items[1114]['extra_data'], 'signed extra data unchanged' );
$receipt = reset( $db->receipts );
plan_assert( 'no' === $receipt['autoload'] && str_contains( $receipt['option_value'], 'postimage' ), 'private noautoload recovery receipt' );
$once   = array( $db->items, $db->versions, $db->receipts );
$events = count( $db->events );
$retry  = Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 );
plan_assert( is_array( $retry ) && $retry['replay'] && $retry['items'] === $result['items'], 'identical request replays receipt' );
plan_assert( array( $db->items, $db->versions, $db->receipts ) === $once, 'replay has no persistent mutation' );
plan_assert( ! in_array( 'version_insert', array_slice( $db->events, $events ), true ) && ! in_array( 'receipt_insert', array_slice( $db->events, $events ), true ), 'replay does not insert' );

$db                            = apply_reset();
$db->versions[14]              = plan_version( 14, 'Older-Winner' );
$db->versions[15]              = plan_version( 15, 'Newer-Winner' );
$db->items[1114]['youtube_id'] = null;
$original                      = $db->versions;
$result                        = Free_Library_YouTube_Conversion_Apply::apply( apply_plan(), 7 );
plan_assert( is_array( $result ) && 'retain' === $result['items'][0]['action'] && null === $db->items[1114]['youtube_id'], 'older primary wins deterministically' );
plan_assert( $original === $db->versions && null === $result['items'][0]['created_version_id'], 'all original metadata and ownership untouched' );

$db               = apply_reset();
$db->versions[14] = plan_version();
$original         = array( $db->items, $db->versions );
$result           = Free_Library_YouTube_Conversion_Apply::apply( apply_plan(), 7 );
plan_assert( is_array( $result ) && 'retire' === $result['items'][0]['action'] && 10 === $result['items'][0]['content_revision'], 'retain keeps exact revision' );
plan_assert( null === $db->items[1114]['youtube_id'] && $db->versions === $original[1] && null === $result['items'][0]['created_version_id'], 'matching alias retires without changing existing versions' );

$db           = apply_reset();
$db->items[5] = array_merge( plan_item( 'Second-ID' ), array( 'id' => '5' ) );
$plan         = apply_plan( array( 5, 1114 ) );
$db->events   = array();
$result       = Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 );
plan_assert( is_array( $result ) && array( 5, 1114 ) === array_column( $result['items'], 'item_id' ), 'two-item atomic success' );
$first_version = array_search( 'version_lock', $db->events, true );
$last_item     = array_keys( $db->events, 'item_lock', true );
plan_assert( max( $last_item ) < $first_version, 'all item locks before any version lock' );
plan_assert( array( 'release:1114', 'release:5' ) === array_slice( $db->events, -2 ), 'storage locks released in reverse order' );

foreach ( array( 'proposal', 'source', 'revision', 'binding', 'shape', 'date', 'state' ) as $tamper ) {
	$db   = apply_reset();
	$plan = apply_plan();
	if ( 'proposal' === $tamper ) {
		$plan['items'][0]['proposal']['youtube_id'] = 'Tampered';
	} elseif ( 'source' === $tamper ) {
		$db->items[1114]['extra_data'] = '{"changed":true}';
	} elseif ( 'revision' === $tamper ) {
		$db->items[1114]['content_revision'] = '10';
	} elseif ( 'binding' === $tamper ) {
		$plan['installation_binding'] = str_repeat( '0', 64 );
	} elseif ( 'shape' === $tamper ) {
		$plan['extra'] = true;
	} elseif ( 'date' === $tamper ) {
		$plan['created_at'] = '2026-02-30 00:00:00';
	} else {
		$plan['items'][0]['state'] = 'denied';
	}
	$before = array( $db->items, $db->versions, $db->receipts );
	apply_failure( Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 ) );
	plan_assert( array( $db->items, $db->versions, $db->receipts ) === $before, 'tampered batch unchanged' );
}
foreach ( array( 'actor', 'admin', 'lms' ) as $deny ) {
	$db   = apply_reset();
	$plan = apply_plan();
	if ( 'actor' === $deny ) {
		$GLOBALS['plan_user'] = false;
	} elseif ( 'admin' === $deny ) {
		$GLOBALS['plan_admin'] = false;
	} else {
		$db->items[1114]['lms_mode'] = 'owned';
	}
	apply_failure( Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 ) );
	plan_assert( array() === $db->versions && array() === $db->receipts, 'denied principal or LMS authority makes no writes' );
}
foreach ( array( false, true ) as $restoring ) {
	foreach ( array( 'active', 'unknown' ) as $state ) {
		$db   = apply_reset();
		$plan = apply_plan();
		if ( $restoring ) {
			plan_assert( is_array( Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 ) ), 'inverse borrowed setup' );
		}
		$db->$state = true;
		$db->events = array();
		$before     = array( $db->items, $db->versions, $db->receipts );
		$result     = $restoring ? Free_Library_YouTube_Conversion_Apply::restore( $plan, 7 ) : Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 );
		apply_failure( $result, 'not_committed', $restoring );
		plan_assert( array() === $db->events && $db->$state && array( $db->items, $db->versions, $db->receipts ) === $before, 'borrowed or unknown transaction untouched for either operation' );
	}
}

$db                            = apply_reset();
$plan                          = apply_plan();
$GLOBALS['apply_lock_failure'] = 1114;
apply_failure( Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 ) );
plan_assert( ! in_array( 'start', $db->events, true ) && ! in_array( 'release:1114', $db->events, true ), 'failed acquisition neither starts nor releases unowned lock' );

foreach ( array( false, true ) as $restoring ) {
	$labels = array( 'item_update', 'version_readback', 'item_readback', 'receipt_insert', 'receipt_read', 'item_lock', 'version_lock', 'engine', $restoring ? 'version_delete' : 'version_insert' );
	foreach ( $labels as $label ) {
		foreach ( array( false, '1', 'error', 'throw' ) as $fault ) {
			$db   = apply_reset();
			$plan = apply_plan();
			if ( $restoring ) {
				plan_assert( is_array( Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 ) ), 'shared inverse fault setup committed' );
			}
			$before                     = array( $db->items, $db->versions, $db->receipts );
			$db->apply_faults[ $label ] = array( $fault );
			$result                     = $restoring ? Free_Library_YouTube_Conversion_Apply::restore( $plan, 7 ) : Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 );
			apply_failure( $result, 'not_committed', $restoring );
			plan_assert( array( $db->items, $db->versions, $db->receipts ) === $before && ! $db->active, 'native failure rolls back whole family batch' );
		}
	}
}

$db                              = apply_reset();
$db->items[5]                    = array_merge( plan_item( 'Second-ID' ), array( 'id' => '5' ) );
$plan                            = apply_plan( array( 5, 1114 ) );
$before                          = $db->items;
$db->apply_faults['item_update'] = array( static fn( Apply_YouTube_DB $db, callable $normal ): int => $normal(), false );
apply_failure( Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 ) );
plan_assert( $before === $db->items && array() === $db->versions && array() === $db->receipts, 'second item failure rolls back first item and inserted versions' );

$db                         = apply_reset();
$plan                       = apply_plan();
$db->apply_faults['commit'] = array( false );
apply_failure( Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 ) );
plan_assert( array() === $db->versions && array() === $db->receipts && in_array( 'rollback', $db->events, true ), 'failed active commit compensated' );
$db                         = apply_reset();
$plan                       = apply_plan();
$db->apply_faults['commit'] = array(
	static function ( Apply_YouTube_DB $db, callable $normal ) {
		$normal();
		return false;
	},
);
apply_failure( Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 ), 'unknown' );
plan_assert( 1 === count( $db->versions ) && 1 === count( $db->receipts ) && ! in_array( 'rollback', $db->events, true ), 'persisted uncertain response never claimed uncommitted or rolled back' );
$retry = Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 );
plan_assert( is_array( $retry ) && $retry['replay'] && 1 === count( $db->versions ), 'exact retry recovers committed response uncertainty' );

foreach ( array( 'malformed', 'oversized', 'drift', 'binding', 'authority' ) as $damage ) {
	$db   = apply_reset();
	$plan = apply_plan();
	plan_assert( is_array( Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 ) ), 'receipt setup committed' );
	$key = array_key_first( $db->receipts );
	if ( 'malformed' === $damage ) {
		$db->receipts[ $key ]['option_value'] = '{}';
	} elseif ( 'oversized' === $damage ) {
		$db->receipts[ $key ]['option_value'] = str_repeat( 'x', 1048577 );
	} elseif ( 'drift' === $damage ) {
		$db->versions[200]['source_metadata'] = 'drift';
	} elseif ( 'binding' === $damage ) {
		$GLOBALS['plan_secret_values']['auth_key'] = 'changed';
	} else {
		$GLOBALS['plan_authority'] = false;
	}
	$before = array( $db->items, $db->versions, $db->receipts );
	apply_failure( Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 ), 'drift' === $damage ? 'committed_drift' : 'not_committed' );
	plan_assert( array( $db->items, $db->versions, $db->receipts ) === $before, 'damaged replay cannot repeat writes' );
}

// A canonical zero acknowledgement is admitted only after exact persistence.
$db                              = apply_reset();
$plan                            = apply_plan();
$db->apply_faults['item_update'] = array(
	static function ( Apply_YouTube_DB $db, callable $normal ): int {
		$normal();
		return 0;
	},
);
plan_assert( is_array( Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 ) ), 'zero write acknowledged only with exact readback' );
$db                              = apply_reset();
$plan                            = apply_plan();
$db->apply_faults['item_update'] = array( 0 );
apply_failure( Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 ) );
plan_assert( array() === $db->versions && array() === $db->receipts, 'unpersisted zero write rolls back insert' );

foreach ( array( 'insert_id', 'row_shape', 'collateral', 'version_quota', 'receipt_autoload', 'receipt_bytes', 'receipt_duplicate' ) as $damage ) {
	$db   = apply_reset();
	$plan = apply_plan();
	if ( 'insert_id' === $damage ) {
		$db->apply_faults['version_insert'] = array(
			static function ( Apply_YouTube_DB $db, callable $normal ): int {
				$result        = $normal();
				$db->insert_id = '0200';
				return $result;
			},
		);
	} elseif ( 'row_shape' === $damage ) {
		$db->apply_faults['version_readback'] = array(
			static function ( Apply_YouTube_DB $db, callable $normal ): int {
				$result          = $normal();
				$db->last_result = array( (array) $db->last_result[0] );
				return $result;
			},
		);
	} elseif ( 'collateral' === $damage ) {
		$db->apply_faults['item_update'] = array(
			static function ( Apply_YouTube_DB $db, callable $normal ): int {
				$result                           = $normal();
				$db->items[1114]['extra_data'] = 'collateral';
				return $result;
			},
		);
	} elseif ( 'version_quota' === $damage ) {
		for ( $version_id = 1; $version_id <= 101; ++$version_id ) {
			$db->versions[ $version_id ] = plan_version( $version_id );
		}
	} elseif ( 'receipt_autoload' === $damage ) {
		$db->apply_faults['receipt_insert'] = array(
			static function ( Apply_YouTube_DB $db, callable $normal ): int {
				$result = $normal();
				$db->receipts[ array_key_first( $db->receipts ) ]['autoload'] = 'yes';
				return $result;
			},
		);
	} elseif ( 'receipt_bytes' === $damage ) {
		$db->apply_faults['receipt_insert'] = array(
			static function ( Apply_YouTube_DB $db, callable $normal ): int {
				$result = $normal();
				$db->receipts[ array_key_first( $db->receipts ) ]['option_value'] .= ' ';
				return $result;
			},
		);
	} else {
		$db->apply_faults['receipt_length'] = array(
			static function ( Apply_YouTube_DB $db ): int {
				$db->last_result = array(
					(object) array(
						'option_name' => 'duplicate',
						'text_bytes'  => '1',
					),
					(object) array(
						'option_name' => 'duplicate',
						'text_bytes'  => '1',
					),
				);
				return 2;
			},
		);
	}
	$before = array( $db->items, $db->versions, $db->receipts );
	apply_failure( Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 ) );
	plan_assert( array( $db->items, $db->versions, $db->receipts ) === $before, 'malformed native proof or collateral mutation rolls back' );
}
$db                              = apply_reset();
$plan                            = apply_plan();
$db->apply_faults['item_update'] = array( false );
$db->apply_faults['rollback']    = array( false );
apply_failure( Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 ), 'unknown' );
plan_assert( $db->active && 1 === count( $db->versions ), 'unacknowledged rollback remains explicitly unknown' );


$db                         = apply_reset();
$plan                       = apply_plan();
$db->apply_faults['commit'] = array(
	static function ( Apply_YouTube_DB $db, callable $normal ): int {
		$result = $normal();
		// Model a failed idle proof after persistence, with a new active transaction.
		$db->query( 'START TRANSACTION' );
		return $result;
	},
);
apply_failure( Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 ), 'unknown' );
plan_assert( ! $db->active && 1 === count( $db->receipts ), 'acknowledged COMMIT is never relabeled uncommitted by later rollback' );
plan_assert( is_array( Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 ) ), 'exact retry recovers acknowledged COMMIT with failed idle proof' );

// Original retain, retire and backfill records restore atomically as one batch.
$db                = apply_reset();
$db->items[5]      = array_merge( plan_item( null ), array( 'id' => '5' ) );
$db->items[6]      = array_merge( plan_item( 'Retained-ID' ), array( 'id' => '6' ) );
$db->versions[14]  = array_merge( plan_version( 14, 'Projected-ID' ), array( 'item_id' => '5' ) );
$db->versions[15]  = array_merge( plan_version( 15, 'Retained-ID' ), array( 'item_id' => '6' ) );
$plan              = apply_plan( array( 5, 6, 1114 ) );
$original_items    = $db->items;
$original_versions = $db->versions;
$applied           = Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 );
plan_assert( is_array( $applied ), 'mixed inverse setup commits' );
$apply_receipts        = $db->receipts;
$GLOBALS['apply_time'] = '2026-10-06 14:00:00';
$result                = Free_Library_YouTube_Conversion_Apply::restore( $plan, 7 );
plan_assert( is_array( $result ) && 'restore' === $result['operation'] && ! $result['replay'] && $result['committed'] && $result['followup_required'], 'inverse has exact finite success' );
plan_assert( array( 9, 11, 11 ) === array_column( $result['items'], 'content_revision' ) && array_column( $applied['items'], 'created_version_id' ) === array_column( $result['items'], 'deleted_version_id' ), 'inverse advances changed revisions and deletes only actual created ID' );
foreach ( $original_items as $selected_id => $item ) {
	if ( 5 !== $selected_id ) {
		$item['content_revision'] = '11';
		$item['date_modified']    = '2026-10-06 14:00:00';
	}
	plan_assert( $item === $db->items[ $selected_id ], 'inverse preserves every unrelated selected and fixture item fact' );
}
plan_assert( $original_versions === $db->versions && 2 === count( $db->receipts ) && array_intersect_key( $db->receipts, $apply_receipts ) === $apply_receipts, 'full original versions and immutable apply receipt unchanged' );
$once       = array( $db->items, $db->versions, $db->receipts );
$db->events = array();
$retry      = Free_Library_YouTube_Conversion_Apply::restore( $plan, 7 );
plan_assert( is_array( $retry ) && $retry['replay'] && $retry['items'] === $result['items'] && array( $db->items, $db->versions, $db->receipts ) === $once, 'exact inverse replay changes no persistent bytes' );
plan_assert( ! array_intersect( array( 'item_update', 'version_delete', 'receipt_insert' ), $db->events ), 'inverse replay writes no item/version/receipt' );
apply_failure( Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 ), 'committed_drift' );
foreach ( array( null, '', '0', 'null', 'undefined', " Opaque'\\ID " ) as $legacy ) {
	$db                            = apply_reset();
	$db->items[1114]['youtube_id'] = $legacy;
	if ( " Opaque'\\ID " !== $legacy ) {
		$db->versions[14] = plan_version( 14, 'Projected-ID' );
	}
	$plan            = apply_plan();
	$versions_before = $db->versions;
	plan_assert( is_array( Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 ) ), 'raw legacy inverse setup' );
	plan_assert( is_array( Free_Library_YouTube_Conversion_Apply::restore( $plan, 7 ) ) && $legacy === $db->items[1114]['youtube_id'] && $versions_before === $db->versions, 'inverse restores raw NULL, sentinel and opaque identity bytes' );
}

// Each finite family/column shares positive, native-zero and read-fault proof.
$reference_map = array(
	'item_versions'             => array( 'source_version_id' ),
	'reading_progress'          => array( 'version_id' ),
	'reading_annotations'       => array( 'version_id' ),
	'version_tocs'              => array( 'version_id' ),
	'version_toc_authors'       => array( 'version_id' ),
	'youtube_caption_bindings'  => array( 'youtube_video_version_id', 'subtitle_version_id' ),
	'youtube_caption_sagas'     => array( 'youtube_video_version_id', 'subtitle_version_id', 'predecessor_subtitle_version_id' ),
	'lms_subtitle_revisions'    => array( 'predecessor_version_id', 'successor_version_id' ),
	'lms_projection_revisions'  => array( 'payload' ),
	'catalogue_asset_bindings'  => array( 'item_version_id' ),
	'source_import_application' => array( 'target_item_version_id' ),
);
foreach ( $reference_map as $logical => $columns ) {
	$table = 'wp_free_library_' . $logical;
	foreach ( $columns as $column ) {
		foreach ( array( 'positive', 'zero', false, '1', 'error', 'throw' ) as $case ) {
			$db   = apply_reset();
			$plan = apply_plan();
			plan_assert( is_array( Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 ) ), 'finite reference setup commits' );
			$before = array( $db->items, $db->versions, $db->receipts );
			if ( 'positive' === $case ) {
				$db->references[ $table ] = array(
					array(
						'id'    => '77',
						$column => 'payload' === $column ? '{"media_tracks":[{"sources":[{"library_version_id":200}]}]}' : '200',
					),
				);
			} elseif ( 'zero' !== $case ) {
				$db->apply_faults[ 'reference:' . $table . ':' . $column ] = array( $case );
			}
			$db->events = array();
			$result     = Free_Library_YouTube_Conversion_Apply::restore( $plan, 7 );
			if ( 'zero' === $case ) {
				plan_assert( is_array( $result ) && array() === $db->versions, 'clean current zero admits exact deletion' );
			} else {
				apply_failure( $result, 'not_committed', true );
				plan_assert( array( $db->items, $db->versions, $db->receipts ) === $before && ! array_intersect( array( 'item_update', 'version_delete', 'receipt_insert' ), $db->events ), 'reference positive/fault refuses before any batch mutation' );
			}
		}
	}
}
foreach ( array( '{"media_tracks":[{"sources":[{"library_version_id":"200"}]}]}', '{malformed', 'null', '200', '{}', '{"media_tracks":null}', '{"media_tracks":{}}' ) as $payload ) {
	$db   = apply_reset();
	$plan = apply_plan();
	plan_assert( is_array( Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 ) ), 'projection string/malformed setup' );
	$db->references['wp_free_library_lms_projection_revisions'] = array(
		array(
			'id'      => '88',
			'payload' => $payload,
		),
	);
	$before = array( $db->items, $db->versions, $db->receipts );
	apply_failure( Free_Library_YouTube_Conversion_Apply::restore( $plan, 7 ), 'not_committed', true );
	plan_assert( array( $db->items, $db->versions, $db->receipts ) === $before, 'projection string-ID and malformed JSON block inverse' );
}
// Same-asset aliases count as inbound references without rewiring or transfer.
$db   = apply_reset();
$plan = apply_plan();
plan_assert( is_array( Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 ) ), 'alias inverse setup' );
$db->versions[201] = array_merge(
	$db->versions[200],
	array(
		'id'                => '201',
		'item_id'           => '5',
		'source_version_id' => '200',
	)
);
$before            = array( $db->items, $db->versions, $db->receipts );
apply_failure( Free_Library_YouTube_Conversion_Apply::restore( $plan, 7 ), 'not_committed', true );
plan_assert( array( $db->items, $db->versions, $db->receipts ) === $before, 'same-asset alias blocks unchanged source deletion' );

foreach ( array( 'absent', 'MyISAM' ) as $optional_case ) {
	foreach ( array( 'catalogue_asset_bindings', 'source_import_application' ) as $logical ) {
		$db   = apply_reset();
		$plan = apply_plan();
		plan_assert( is_array( Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 ) ), 'optional relation setup' );
		$db->engines[ 'wp_free_library_' . $logical ] = 'absent' === $optional_case ? null : $optional_case;
		$before                                       = array( $db->items, $db->versions, $db->receipts );
		$result                                       = Free_Library_YouTube_Conversion_Apply::restore( $plan, 7 );
		if ( 'absent' === $optional_case ) {
			plan_assert( is_array( $result ), 'only exact optional metadata zero admits absence' );
		} else {
			apply_failure( $result, 'not_committed', true );
			plan_assert( array( $db->items, $db->versions, $db->receipts ) === $before, 'present invalid optional engine refuses' );
		}
	}
}
foreach ( array( 'missing', 'blocked', 'unavailable', 'extra', 'arrays', 'contract', 'reason', 'source', 'throw' ) as $adapter_case ) {
	$db   = apply_reset();
	$plan = apply_plan();
	plan_assert( is_array( Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 ) ), 'adapter refusal setup' );
	if ( 'missing' === $adapter_case ) {
		$GLOBALS['restore_adapter'] = null;
	} elseif ( in_array( $adapter_case, array( 'blocked', 'unavailable' ), true ) ) {
		$GLOBALS['restore_adapter']['decision'] = $adapter_case;
	} elseif ( 'throw' === $adapter_case ) {
		$GLOBALS['restore_adapter'] = 'throw';
	} elseif ( 'extra' === $adapter_case ) {
		$GLOBALS['restore_adapter']['extra'] = true;
	} elseif ( 'arrays' === $adapter_case ) {
		$GLOBALS['restore_adapter']['published_course_ids'] = array( 9 );
	} elseif ( 'contract' === $adapter_case ) {
		$GLOBALS['restore_adapter']['contract_version'] = '1';
	} else {
		$GLOBALS['restore_adapter'][ $adapter_case ] = 'changed';
	}
	$before = array( $db->items, $db->versions, $db->receipts );
	apply_failure( Free_Library_YouTube_Conversion_Apply::restore( $plan, 7 ), 'not_committed', true );
	plan_assert( array( $db->items, $db->versions, $db->receipts ) === $before, 'adapter uncertainty preserves complete batch' );
}

foreach ( array( 'missing', 'malformed', 'oversized', 'mutated', 'autoload', 'item', 'version', 'admin', 'authority', 'binding' ) as $damage ) {
	$db   = apply_reset();
	$plan = apply_plan();
	plan_assert( is_array( Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 ) ), 'inverse damaged preflight setup' );
	$key = array_key_first( $db->receipts );
	if ( 'missing' === $damage ) {
		$db->receipts = array();
	} elseif ( 'malformed' === $damage || 'oversized' === $damage ) {
		$db->receipts[ $key ]['option_value'] = 'malformed' === $damage ? '{}' : str_repeat( 'x', 1048577 );
	} elseif ( 'mutated' === $damage ) {
		$db->receipts[ $key ]['option_value'] .= ' ';
	} elseif ( 'autoload' === $damage ) {
		$db->receipts[ $key ]['autoload'] = 'yes';
	} elseif ( 'item' === $damage ) {
		$db->items[1114]['extra_data'] = '{"changed":true}';
	} elseif ( 'version' === $damage ) {
		$db->versions[200]['source_metadata'] = 'changed';
	} elseif ( 'admin' === $damage ) {
		$GLOBALS['plan_admin'] = false;
	} elseif ( 'authority' === $damage ) {
		$GLOBALS['plan_authority'] = false;
	} else {
		$GLOBALS['plan_secret_values']['auth_key'] = 'changed';
	}
	$before = array( $db->items, $db->versions, $db->receipts );
	apply_failure( Free_Library_YouTube_Conversion_Apply::restore( $plan, 7 ), 'not_committed', true );
	plan_assert( array( $db->items, $db->versions, $db->receipts ) === $before, 'inverse input/receipt/current authority drift cannot mutate' );
}
foreach ( array( 'item', 'version', 'result', 'result_schema', 'proof', 'ids', 'shape', 'apply_bytes' ) as $damage ) {
	$db                            = apply_reset();
	$db->versions[14]              = plan_version( 14, 'Unrelated-Old' );
	$db->items[1114]['youtube_id'] = null;
	$plan                          = apply_plan();
	plan_assert( is_array( Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 ) ) && is_array( Free_Library_YouTube_Conversion_Apply::restore( $plan, 7 ) ), 'inverse replay damage setup commits' );
	$key     = array_key_last( $db->receipts );
	$receipt = json_decode( $db->receipts[ $key ]['option_value'], true );
	if ( 'item' === $damage ) {
		$db->items[1114]['youtube_id'] = 'drift';
	} elseif ( 'version' === $damage ) {
		$db->versions[14]['source_metadata'] = 'drift';
	} elseif ( 'apply_bytes' === $damage ) {
		$db->receipts[ array_key_first( $db->receipts ) ]['option_value'] .= ' ';
	} else {
		if ( 'result' === $damage ) {
			$receipt['result']['items'][0]['content_revision'] = 99;
		} elseif ( 'result_schema' === $damage ) {
			$receipt['result']['schema_version'] = 1;
		} elseif ( 'proof' === $damage ) {
			$receipt['postimage']['items'][0]['item_digest'] = 'bad';
		} elseif ( 'ids' === $damage ) {
			$receipt['postimage']['items'][0]['versions'] = array();
		} else {
			$receipt['extra'] = true;
		}
		$encode                               = new ReflectionMethod( Free_Library_YouTube_Conversion_Apply::class, 'json' );
		$db->receipts[ $key ]['option_value'] = $encode->invoke( null, $receipt );
	}
	$before = array( $db->items, $db->versions, $db->receipts );
	apply_failure( Free_Library_YouTube_Conversion_Apply::restore( $plan, 7 ), in_array( $damage, array( 'item', 'version' ), true ) ? 'committed_drift' : 'not_committed', true );
	plan_assert( array( $db->items, $db->versions, $db->receipts ) === $before, 'strict inverse receipt and current proof refuse unchanged' );
}
foreach ( array( PHP_INT_MAX - 2, PHP_INT_MAX - 1 ) as $start_revision ) {
	$db                                  = apply_reset();
	$db->items[1114]['content_revision'] = (string) $start_revision;
	$plan                                = apply_plan();
	plan_assert( is_array( Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 ) ), 'terminal inverse setup applies' );
	$before = array( $db->items, $db->versions, $db->receipts );
	$result = Free_Library_YouTube_Conversion_Apply::restore( $plan, 7 );
	if ( PHP_INT_MAX - 2 === $start_revision ) {
		plan_assert( is_array( $result ) && PHP_INT_MAX === $result['items'][0]['content_revision'], 'inverse can advance exactly to MAX' );
		$retry = Free_Library_YouTube_Conversion_Apply::restore( $plan, 7 );
		plan_assert( is_array( $retry ) && $retry['replay'] && PHP_INT_MAX === $retry['items'][0]['content_revision'], 'MAX inverse replay reuses bounded review/revision_limit authority' );
		apply_failure( Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 ), 'committed_drift' );
	} else {
		apply_failure( $result, 'not_committed', true );
		plan_assert( array( $db->items, $db->versions, $db->receipts ) === $before, 'overflow refuses before any item or version write' );
	}
}
foreach ( array( false, 'error', 'throw', 1, '0', true ) as $fault ) {
	$db   = apply_reset();
	$plan = apply_plan();
	plan_assert( is_array( Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 ) ), 'inverse native control setup' );
	$before                    = array( $db->items, $db->versions, $db->receipts );
	$db->apply_faults['start'] = array( $fault );
	apply_failure( Free_Library_YouTube_Conversion_Apply::restore( $plan, 7 ), 'error' === $fault ? 'not_committed' : 'unknown', true );
	plan_assert( array( $db->items, $db->versions, $db->receipts ) === $before, 'failed native start has no mutation' );
}
foreach ( array( 'false', 'throw', 'ack_idle' ) as $completion_case ) {
	$db   = apply_reset();
	$plan = apply_plan();
	plan_assert( is_array( Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 ) ), 'inverse ambiguous commit setup' );
	$db->apply_faults['commit'] = array(
		static function ( Apply_YouTube_DB $db, callable $normal ) use ( $completion_case ) {
			$normal();
			if ( 'ack_idle' === $completion_case ) {
				$db->unknown = true;
				return 0;
			}
			if ( 'throw' === $completion_case ) {
				throw new RuntimeException( 'private lost commit' );
			}
			return false;
		},
	);
	apply_failure( Free_Library_YouTube_Conversion_Apply::restore( $plan, 7 ), 'unknown', true );
	plan_assert( array() === $db->versions && 2 === count( $db->receipts ), 'real simulated inverse commit survives lost response' );
	$db->unknown = false;
	$retry       = Free_Library_YouTube_Conversion_Apply::restore( $plan, 7 );
	plan_assert( is_array( $retry ) && $retry['replay'] && 2 === count( $db->receipts ), 'retry recovers durable exact inverse receipt' );
}
$db           = apply_reset();
$db->items[5] = array_merge( plan_item( 'Second-ID' ), array( 'id' => '5' ) );
$plan         = apply_plan( array( 5, 1114 ) );
plan_assert( is_array( Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 ) ), 'multi inverse rollback setup' );
$before                             = array( $db->items, $db->versions, $db->receipts );
$db->apply_faults['version_delete'] = array( static fn( Apply_YouTube_DB $db, callable $normal ): int => $normal(), false );
apply_failure( Free_Library_YouTube_Conversion_Apply::restore( $plan, 7 ), 'not_committed', true );
plan_assert( array( $db->items, $db->versions, $db->receipts ) === $before, 'second inverse failure rolls back first inverse completely' );

foreach ( array( 'admin', 'authority', 'binding', 'actor', 'missing_item', 'other_review' ) as $damage ) {
	$db   = apply_reset();
	$plan = apply_plan();
	plan_assert( is_array( Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 ) ) && is_array( Free_Library_YouTube_Conversion_Apply::restore( $plan, 7 ) ), 'inverse replay authority setup' );
	if ( 'admin' === $damage ) {
		$GLOBALS['plan_admin'] = false;
	} elseif ( 'authority' === $damage ) {
		$GLOBALS['plan_authority'] = false;
	} elseif ( 'binding' === $damage ) {
		$GLOBALS['plan_secret_values']['auth_key'] = 'changed';
	} elseif ( 'actor' === $damage ) {
		$GLOBALS['plan_user'] = false;
	} elseif ( 'missing_item' === $damage ) {
		$db->items = array();
	} else {
		$db->versions[14] = array_merge( plan_version( 14, 'Opaque-ID' ), array( 'source_type' => 'YouTube' ) );
	}
	$before = array( $db->items, $db->versions, $db->receipts );
	apply_failure( Free_Library_YouTube_Conversion_Apply::restore( $plan, 7 ), 'not_committed', true );
	plan_assert( array( $db->items, $db->versions, $db->receipts ) === $before, 'every replay reproves authority, binding and admitted bounded review reason' );
}
foreach ( array( 'unpersisted', 'collateral', 'malformed_row', 'invalid_date', 'zero_delete' ) as $fault_case ) {
	$db               = apply_reset();
	$db->versions[14] = array_merge(
		plan_version( 14, 'Unrelated-Old' ),
		array(
			'source_type' => 'local_file',
			'file_type'   => 'pdf',
		)
	);
	$plan             = apply_plan();
	plan_assert( is_array( Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 ) ), 'inverse persistence proof setup' );
	$before = array( $db->items, $db->versions, $db->receipts );
	if ( 'unpersisted' === $fault_case || 'zero_delete' === $fault_case ) {
		$db->apply_faults['version_delete'] = array( 'unpersisted' === $fault_case ? 1 : 0 );
	} elseif ( 'collateral' === $fault_case ) {
		$db->apply_faults['version_delete'] = array(
			static function ( Apply_YouTube_DB $db, callable $normal ): int {
						$result = $normal();
						$db->versions[14]['source_metadata'] = 'changed';
						return $result;
			},
		);
	} elseif ( 'malformed_row' === $fault_case ) {
		$db->apply_faults['version_readback'] = array(
			static function ( Apply_YouTube_DB $db, callable $normal ): int {
						$result = $normal();
						$db->last_result = array( (array) $db->last_result[0] );
						return $result;
			},
		);
	} else {
		$GLOBALS['apply_time'] = '2026-02-30 00:00:00';
	}
	apply_failure( Free_Library_YouTube_Conversion_Apply::restore( $plan, 7 ), 'not_committed', true );
	plan_assert( array( $db->items, $db->versions, $db->receipts ) === $before, 'inverse exact row, date and native-delete persistence failures restore every byte' );
}
foreach ( array( 'catalogue_asset_bindings', 'source_import_application' ) as $logical ) {
	foreach ( array( false, '1', 'error', 'throw' ) as $fault ) {
		$db   = apply_reset();
		$plan = apply_plan();
		plan_assert( is_array( Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 ) ), 'optional native metadata fault setup' );
		$before                       = array( $db->items, $db->versions, $db->receipts );
		$db->apply_faults['engine']   = array_fill( 0, 'catalogue_asset_bindings' === $logical ? 12 : 13, static fn( Apply_YouTube_DB $db, callable $normal ): int => $normal() );
		$db->apply_faults['engine'][] = $fault;
		apply_failure( Free_Library_YouTube_Conversion_Apply::restore( $plan, 7 ), 'not_committed', true );
		plan_assert( array( $db->items, $db->versions, $db->receipts ) === $before, 'optional absence never substitutes for failed native metadata' );
	}
}
$db   = apply_reset();
$plan = apply_plan();
plan_assert( is_array( Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 ) ), 'required metadata absence setup' );
$db->engines['wp_free_library_version_tocs'] = null;
$before                                      = array( $db->items, $db->versions, $db->receipts );
apply_failure( Free_Library_YouTube_Conversion_Apply::restore( $plan, 7 ), 'not_committed', true );
plan_assert( array( $db->items, $db->versions, $db->receipts ) === $before, 'required Library relation cannot be clean absent' );
$db           = apply_reset();
$db->items[5] = array_merge( plan_item( 'Second-ID' ), array( 'id' => '5' ) );
$plan         = apply_plan( array( 5, 1114 ) );
$applied      = Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 );
plan_assert( is_array( $applied ), 'later batch reference setup' );
$db->references['wp_free_library_reading_annotations'] = array(
	array(
		'id'         => '99',
		'version_id' => (string) $applied['items'][1]['created_version_id'],
	),
);
$before     = array( $db->items, $db->versions, $db->receipts );
$db->events = array();
apply_failure( Free_Library_YouTube_Conversion_Apply::restore( $plan, 7 ), 'not_committed', true );
plan_assert( array( $db->items, $db->versions, $db->receipts ) === $before && ! array_intersect( array( 'item_update', 'version_delete', 'receipt_insert' ), $db->events ), 'later referenced item refuses the whole batch before any mutation' );

foreach ( array( 'commit', 'rollback' ) as $control ) {
	foreach ( array( false, 'error', 'throw', 1, '0', true ) as $fault ) {
		$db   = apply_reset();
		$plan = apply_plan();
		plan_assert( is_array( Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 ) ), 'inverse finite end-control fault setup' );
		if ( 'rollback' === $control ) {
			$db->apply_faults['version_delete'] = array( false );
		}
		$db->apply_faults[ $control ] = array( $fault );
		$result                       = Free_Library_YouTube_Conversion_Apply::restore( $plan, 7 );
		apply_failure( $result, 'rollback' === $control || 'error' === $fault ? 'unknown' : 'not_committed', true );
	}
}
foreach ( array( 'autoload', 'bytes' ) as $readback_case ) {
	$db   = apply_reset();
	$plan = apply_plan();
	plan_assert( is_array( Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 ) ), 'inverse exact receipt readback setup' );
	$before                             = array( $db->items, $db->versions, $db->receipts );
	$db->apply_faults['receipt_insert'] = array(
		static function ( Apply_YouTube_DB $db, callable $normal ) use ( $readback_case ): int {
			$result = $normal();
			$key = array_key_last( $db->receipts );
			if ( 'autoload' === $readback_case ) {
				$db->receipts[ $key ]['autoload'] = 'yes';
			} else {
				$db->receipts[ $key ]['option_value'] .= ' ';
			}
			return $result;
		},
	);
	apply_failure( Free_Library_YouTube_Conversion_Apply::restore( $plan, 7 ), 'not_committed', true );
	plan_assert( array( $db->items, $db->versions, $db->receipts ) === $before, 'inverse insert readback preserves exact complete bytes/autoload atomically' );
}

// The complete maximum batch performs one census, not twenty-five scans.
$db        = apply_reset();
$db->items = array();
foreach ( range( 1, 25 ) as $selected_id ) {
	$db->items[ $selected_id ] = array_merge( plan_item( 'Opaque-' . $selected_id ), array( 'id' => (string) $selected_id ) );
}
$plan = apply_plan( range( 1, 25 ) );
plan_assert( is_array( Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 ) ), 'maximum batch apply commits' );
$db->events                       = array();
$db->engine_reads                 = array();
$GLOBALS['restore_adapter_calls'] = array();
plan_assert( is_array( Free_Library_YouTube_Conversion_Apply::restore( $plan, 7 ) ) && array() === $db->versions, 'maximum inverse batch commits exact deletion' );
foreach ( $reference_map as $logical => $columns ) {
	$table = 'wp_free_library_' . $logical;
	plan_assert( ( 'item_versions' === $logical ? 2 : 1 ) === $db->engine_reads[ $table ], 'one per-family reference engine admission plus the unchanged envelope admission' );
}
plan_assert( 1 === count( array_keys( $db->events, 'reference:wp_free_library_lms_projection_revisions:payload', true ) ) && 1 === count( $GLOBALS['restore_adapter_calls'] ) && 25 === count( $GLOBALS['restore_adapter_calls'][0] ), 'maximum batch uses one history scan and one complete adapter inspection' );

$db = apply_reset();
unset( $db->items[1114]['source_type'], $db->items[1114]['source_value'] );
$db->root_source_columns_absent = true;
$before                         = array( $db->items, $db->versions );
$plan                           = apply_plan();
plan_assert( is_array( Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 ) ), 'conversion succeeds with retired root columns absent' );
$replay = Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 );
plan_assert( is_array( $replay ) && true === $replay['replay'], 'exact replay succeeds without root columns' );
plan_assert( is_array( Free_Library_YouTube_Conversion_Apply::restore( $plan, 7 ) ), 'finite inverse succeeds without root columns' );
$before[0][1114]['content_revision'] = '11';
$before[0][1114]['date_modified']    = $GLOBALS['apply_time'];
plan_assert( array( $db->items, $db->versions ) === $before, 'inverse preserves unrelated fields and versions while advancing the revision' );

echo esc_html( 'YouTube conversion apply regression passed: ' . $GLOBALS['plan_assertions'] . ' assertions including the shared Plan protocol.' ) . "\n";
