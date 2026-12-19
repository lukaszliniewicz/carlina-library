<?php
/**
 * Database-only bounded legacy YouTube conversion and exact replay.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! class_exists( 'Free_Library_YouTube_Conversion_Plan' ) ) {
	require_once __DIR__ . '/class-free-library-youtube-conversion-plan.php';
}
if ( ! class_exists( 'Free_Library_Transaction_State' ) ) {
	require_once __DIR__ . '/../core/class-free-library-transaction-state.php';
}
if ( ! class_exists( 'Free_Library_Media_Storage_Migration' ) ) {
	require_once __DIR__ . '/class-free-library-media-storage-migration.php';
}

/** An unregistered database core; callers must complete the declared follow-up. */
final class Free_Library_YouTube_Conversion_Apply {
	private const MAX_BYTES = 1048576;

	/**
	 * Apply a complete reviewed manifest, or replay its exact committed receipt.
	 *
	 * @param array<mixed> $manifest Reviewed manifest.
	 * @param int          $actor Explicit administrator.
	 * @return array<string,mixed>|WP_Error
	 * @throws RuntimeException Internally caught and returned as a finite error.
	 */
	public static function apply( array $manifest, int $actor ): array|WP_Error {
		return self::execute( $manifest, $actor, false );
	}

	/**
	 * Restore the complete original reviewed batch, or replay its exact inverse.
	 *
	 * @param array<mixed> $manifest Original reviewed ready manifest.
	 * @param int          $actor Original explicit administrator.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function restore( array $manifest, int $actor ): array|WP_Error {
		return self::execute( $manifest, $actor, true );
	}

	/**
	 * Execute only this conversion family's owned apply or inverse protocol.
	 *
	 * @param array<mixed> $manifest Original reviewed manifest.
	 * @param int          $actor Explicit administrator.
	 * @param bool         $restoring Whether to execute the finite inverse.
	 * @return array<string,mixed>|WP_Error
	 * @throws RuntimeException Internally caught and returned as a finite error.
	 */
	private static function execute( array $manifest, int $actor, bool $restoring ): array|WP_Error {
		global $wpdb;
		$stage               = 'input';
		$owned               = false;
		$committing          = false;
		$commit_acknowledged = false;
		$drift               = false;
		$locks               = array();
		$previous            = null;
		try {
			$ids     = self::manifest( $manifest, $actor );
			$request = self::json( $manifest );
			$digest  = hash( 'sha256', $request );
			$key     = 'free_library_youtube_conversion_receipt_v1_' . $digest;
			$stage   = 'actor';
			$user    = get_userdata( $actor );
			if ( $actor < 1 || ! $user instanceof WP_User || self::integer( $user->ID, 1 ) !== $actor || true !== user_can( $actor, 'manage_options' ) ) {
				throw new RuntimeException();
			}
			$previous = $wpdb->suppress_errors( true );
			$stage    = 'transaction';
			if ( false !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
				throw new RuntimeException();
			}
			$db       = Free_Library_Database::instance();
			$items    = $db->get_table_name( 'items' );
			$versions = $db->get_table_name( 'item_versions' );
			$options  = $wpdb->options;
			$stage    = 'engine';
			foreach ( array( $items, $versions, $options ) as $table ) {
				if ( ! is_string( $table ) || '' === $table ) {
					throw new RuntimeException();
				}
				$rows = self::rows( $wpdb->prepare( 'SELECT TABLE_NAME AS table_name, ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND CAST(TABLE_NAME AS BINARY)=CAST(%s AS BINARY) LIMIT 2', $table ) );
				if ( 1 !== count( $rows ) || array(
					'table_name' => $table,
					'engine'     => 'InnoDB',
				) !== $rows[0] ) {
					throw new RuntimeException();
				}
			}
			$stage = 'storage_lock';
			foreach ( $ids as $id ) {
				if ( true !== Free_Library_Media_Storage_Migration::acquire_item_storage_lock( $id, 0 ) ) {
					throw new RuntimeException();
				}
				$locks[] = $id;
			}
			$stage = 'start';
			$owned = true;
			self::write( 'START TRANSACTION', array( 0 ) );
			if ( true !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
				throw new RuntimeException();
			}
			$stage = 'item_lock';
			foreach ( $ids as $id ) {
				$rows = self::rows( $wpdb->prepare( 'SELECT id FROM %i WHERE id=%d LIMIT 2 FOR UPDATE', $items, $id ) );
				if ( 1 !== count( $rows ) || array( 'id' ) !== array_keys( $rows[0] ) || self::integer( $rows[0]['id'], 1 ) !== $id ) {
					throw new RuntimeException();
				}
			}
			$stage = 'version_lock';
			foreach ( $ids as $id ) {
				$rows = self::rows( $wpdb->prepare( 'SELECT id FROM %i WHERE item_id=%d ORDER BY id ASC LIMIT 101 FOR UPDATE', $versions, $id ) );
				if ( count( $rows ) > Free_Library_YouTube_Conversion_Plan::MAX_VERSIONS ) {
					throw new RuntimeException();
				}
				$last = 0;
				foreach ( $rows as $row ) {
					if ( array( 'id' ) !== array_keys( $row ) || self::integer( $row['id'], 1 ) <= $last ) {
						throw new RuntimeException();
					}
					$last = self::integer( $row['id'], 1 );
				}
			}
			$stage   = 'receipt';
			$receipt = self::receipt( $options, $key );
			if ( ! $restoring && 1 === $manifest['schema_version'] && null === $receipt ) {
				$stage = 'historical_manifest_requires_replan';
				throw new RuntimeException();
			}
			$stage   = 'reproof';
			$current = Free_Library_YouTube_Conversion_Plan::create( $ids, $actor, $manifest['schema_version'] );
			if ( ! is_array( $current ) ) {
				throw new RuntimeException();
			}
			if ( ! $restoring && null !== $receipt ) {
				$inverse = self::receipt( $options, 'free_library_youtube_conversion_restore_v1_' . $digest );
				if ( null !== $inverse ) {
					$stage = 'replay';
					self::restore_authority( $current, $manifest, $actor, true );
					$applied = self::replay( $receipt, $manifest, $actor, $digest );
					self::inverse_receipt( $inverse, $manifest, $actor, $digest, $receipt, $applied );
					$drift = true;
					throw new RuntimeException();
				}
			}
			if ( ! $restoring ) {
				self::manifest( $current, $actor );
			}
			if ( $current['installation_binding'] !== $manifest['installation_binding'] ) {
				throw new RuntimeException();
			}
			if ( $restoring ) {
				$result = self::restore_locked( $manifest, $actor, $digest, $receipt, $current, $items, $versions, $options, $stage, $drift );
			} elseif ( null !== $receipt ) {
				$stage  = 'replay';
				$stored = self::replay( $receipt, $manifest, $actor, $digest );
				$result = $stored['result'];
				if ( self::structural( $current ) !== self::structural( $stored['postimage'] ) ) {
					$drift = true;
					throw new RuntimeException();
				}
				$result['replay'] = true;
			} else {
				if ( self::structural( $current ) !== self::structural( $manifest ) ) {
					throw new RuntimeException();
				}
				$created = array();
				$dates   = array();
				foreach ( $manifest['items'] as $record ) {
					$id             = $record['item_id'];
					$created[ $id ] = null;
					$dates[ $id ]   = $record['preimage']['date_modified'];
					if ( 'retain' === $record['action'] ) {
						continue;
					}
					$stage  = 'item_read';
					$before = self::item( $items, $id );
					if ( $before['youtube_id'] !== $record['preimage']['youtube_id'] || self::integer( $before['content_revision'], 1 ) !== $record['preimage']['content_revision'] || $before['date_modified'] !== $record['preimage']['date_modified'] ) {
						throw new RuntimeException();
					}
					if ( $record['proposal']['create_attachment'] ) {
						$stage          = 'version_insert';
						$created[ $id ] = self::insert_version( $versions, $id, $before );
					}
					$stage        = 'item_update';
					$dates[ $id ] = self::date( current_time( 'mysql' ) );
					$value        = $record['proposal']['youtube_id'];
					if ( null === $value ) {
						$sql = $wpdb->prepare( 'UPDATE %i SET youtube_id=NULL,content_revision=%d,date_modified=%s WHERE id=%d AND content_revision=%d', $items, $record['proposal']['content_revision'], $dates[ $id ], $id, $record['preimage']['content_revision'] );
					} else {
						$sql = $wpdb->prepare( 'UPDATE %i SET youtube_id=%s,content_revision=%d,date_modified=%s WHERE id=%d AND content_revision=%d', $items, $value, $record['proposal']['content_revision'], $dates[ $id ], $id, $record['preimage']['content_revision'] );
					}
					self::write( $sql, array( 0, 1 ) );
					$stage                      = 'item_readback';
					$after                      = self::item( $items, $id );
					$after['id']                = self::integer( $after['id'], 1 );
					$before['id']               = self::integer( $before['id'], 1 );
					$after['content_revision']  = self::integer( $after['content_revision'], 1 );
					$before['content_revision'] = $record['proposal']['content_revision'];
					$before['youtube_id']       = $value;
					$before['date_modified']    = $dates[ $id ];
					if ( self::json( $after ) !== self::json( $before ) ) {
						throw new RuntimeException();
					}
				}
				$stage = 'postimage';
				$post  = Free_Library_YouTube_Conversion_Plan::create( $ids, $actor, $manifest['schema_version'] );
				if ( ! is_array( $post ) ) {
					throw new RuntimeException();
				}
				self::manifest( $post, $actor );
				self::postimage( $manifest, $post, $created, $dates );
				$result = self::result( $manifest, $digest, $created );
				$bytes  = self::json(
					array(
						'schema_version'       => 1,
						'manifest_digest'      => $digest,
						'actor_id'             => $actor,
						'installation_binding' => $manifest['installation_binding'],
						'preimage'             => $manifest,
						'postimage'            => $post,
						'result'               => $result,
					)
				);
				$stage  = 'receipt_insert';
				self::write( $wpdb->prepare( "INSERT INTO %i (option_name,option_value,autoload) VALUES (%s,%s,'no')", $options, $key, $bytes ), array( 1 ) );
				if ( self::receipt( $options, $key ) !== $bytes ) {
					throw new RuntimeException();
				}
			}
			$stage      = 'commit';
			$committing = true;
			self::write( 'COMMIT AND NO CHAIN NO RELEASE', array( 0 ) );
			$commit_acknowledged = true;
			if ( false !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
				throw new RuntimeException();
			}
			$owned = false;
			return $result;
		} catch ( Throwable $error ) {
			$outcome = $drift ? 'committed_drift' : ( $committing ? 'unknown' : 'not_committed' );
			if ( $owned ) {
				$active = Free_Library_Transaction_State::is_active( $wpdb );
				if ( true === $active ) {
					try {
						self::write( 'ROLLBACK AND NO CHAIN NO RELEASE', array( 0 ) );
						if ( false !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
							throw new RuntimeException();
						}
						$outcome = $commit_acknowledged ? 'unknown' : ( $drift ? 'committed_drift' : 'not_committed' );
					} catch ( Throwable $rollback_error ) {
						$outcome = 'unknown';
					}
				} elseif ( null === $active || ! $committing ) {
					$outcome = 'unknown';
				}
			}
			return new WP_Error(
				$restoring ? 'youtube_conversion_restore_failed' : 'youtube_conversion_apply_failed',
				$restoring ? __( 'The YouTube conversion restoration could not be verified.', 'free-library' ) : __( 'The YouTube conversion could not be verified.', 'free-library' ),
				array(
					'stage'   => $stage,
					'outcome' => $outcome,
				)
			);
		} finally {
			foreach ( array_reverse( $locks ) as $id ) {
				try {
					Free_Library_Media_Storage_Migration::release_item_storage_lock( $id );
				} catch ( Throwable $release_error ) {
					// The database outcome is already established; never repeat writes.
					continue;
				}
			}
			if ( null !== $previous ) {
				$wpdb->suppress_errors( $previous );
			}
		}
	}

	/**
	 * Restore under the family's retained locks and owned transaction only.
	 *
	 * @param array<mixed> $manifest Original reviewed request.
	 * @param int          $actor Original explicit administrator.
	 * @param string       $digest Original request digest.
	 * @param string|null  $bytes Immutable apply receipt bytes.
	 * @param array<mixed> $current Fresh authority/bounded Plan snapshot.
	 * @param string       $items Item table.
	 * @param string       $versions Version table.
	 * @param string       $options Options table.
	 * @param string       $stage Finite failure stage.
	 * @param bool         $drift Whether an inverse replay observed later drift.
	 * @return array<string,mixed>
	 * @throws RuntimeException When any inverse proof fails.
	 */
	private static function restore_locked( array $manifest, int $actor, string $digest, ?string $bytes, array $current, string $items, string $versions, string $options, string &$stage, bool &$drift ): array {
		global $wpdb;
		$stage = 'restore_receipt';
		if ( null === $bytes ) {
			throw new RuntimeException();
		}
		$applied = self::replay( $bytes, $manifest, $actor, $digest );
		$key     = 'free_library_youtube_conversion_restore_v1_' . $digest;
		$inverse = self::receipt( $options, $key );
		$stage   = 'restore_reproof';
		self::restore_authority( $current, $manifest, $actor, null !== $inverse );
		if ( null !== $inverse ) {
			$stage  = 'restore_replay';
			$stored = self::inverse_receipt( $inverse, $manifest, $actor, $digest, $bytes, $applied );
			$post   = self::inverse_snapshot( $manifest, $items, $versions );
			if ( self::json( $post ) !== self::json( $stored['postimage'] ) ) {
				$drift = true;
				throw new RuntimeException();
			}
			$result           = $stored['result'];
			$result['replay'] = true;
			return $result;
		}
		self::manifest( $current, $actor );
		if ( self::structural( $current ) !== self::structural( $applied['postimage'] ) ) {
			throw new RuntimeException();
		}
		// Admit every changed row and reference before the first mutation.
		$captured    = array();
		$deleted_ids = array();
		$stage       = 'restore_preflight';
		foreach ( $manifest['items'] as $index => $record ) {
			$id       = $record['item_id'];
			$before   = self::item( $items, $id );
			$rows     = self::version_rows( $versions, $id );
			$new      = $applied['result']['items'][ $index ]['created_version_id'];
			$revision = self::integer( $before['content_revision'], 1 );
			$date     = $before['date_modified'];
			if ( 'retain' !== $record['action'] ) {
				if ( PHP_INT_MAX === $revision ) {
					throw new RuntimeException();
				}
				++$revision;
				$date = self::date( current_time( 'mysql' ) );
			}
			if ( null !== $new ) {
				if ( ! isset( $rows[ $new ] ) ) {
					throw new RuntimeException();
				}
				$deleted_ids[] = $new;
			}
			$captured[ $id ] = array(
				'item'     => $before,
				'versions' => $rows,
				'deleted'  => $new,
				'revision' => $revision,
				'date'     => $date,
			);
		}
		if ( array() !== $deleted_ids ) {
			sort( $deleted_ids, SORT_NUMERIC );
			$stage = 'restore_references';
			self::restore_reference_free( $deleted_ids );
		}
		foreach ( $manifest['items'] as $record ) {
			$id    = $record['item_id'];
			$entry = $captured[ $id ];
			if ( 'retain' !== $record['action'] ) {
				$stage = 'restore_item_update';
				self::active();
				$value = $record['preimage']['youtube_id'];
				$sql   = null === $value ? $wpdb->prepare( 'UPDATE %i SET youtube_id=NULL,content_revision=%d,date_modified=%s WHERE id=%d AND content_revision=%d', $items, $entry['revision'], $entry['date'], $id, self::integer( $entry['item']['content_revision'], 1 ) ) : $wpdb->prepare( 'UPDATE %i SET youtube_id=%s,content_revision=%d,date_modified=%s WHERE id=%d AND content_revision=%d', $items, $value, $entry['revision'], $entry['date'], $id, self::integer( $entry['item']['content_revision'], 1 ) );
				self::write( $sql, array( 0, 1 ) );
				$entry['item']['youtube_id']       = $value;
				$entry['item']['content_revision'] = $entry['revision'];
				$entry['item']['date_modified']    = $entry['date'];
			}
			if ( null !== $entry['deleted'] ) {
				$stage = 'restore_version_delete';
				self::active();
				self::write( $wpdb->prepare( 'DELETE FROM %i WHERE id=%d AND item_id=%d', $versions, $entry['deleted'], $id ), array( 1 ) );
				unset( $entry['versions'][ $entry['deleted'] ] );
			}
			$stage = 'restore_readback';
			if ( self::json( self::normalized_item( self::item( $items, $id ) ) ) !== self::json( self::normalized_item( $entry['item'] ) ) || self::json( array_values( self::version_rows( $versions, $id ) ) ) !== self::json( array_values( $entry['versions'] ) ) ) {
				throw new RuntimeException();
			}
			self::active();
		}
		$stage   = 'restore_postimage';
		$post    = self::inverse_snapshot( $manifest, $items, $versions );
		$result  = self::inverse_result( $manifest, $digest, $applied );
		$stored  = array(
			'schema_version'       => 1,
			'manifest_digest'      => $digest,
			'actor_id'             => $actor,
			'installation_binding' => $manifest['installation_binding'],
			'apply_receipt_sha256' => hash( 'sha256', $bytes ),
			'postimage'            => $post,
			'result'               => $result,
		);
		$inverse = self::json( $stored );
		self::inverse_receipt( $inverse, $manifest, $actor, $digest, $bytes, $applied );
		$stage = 'restore_receipt_insert';
		self::active();
		self::write( $wpdb->prepare( "INSERT INTO %i (option_name,option_value,autoload) VALUES (%s,%s,'no')", $options, $key, $inverse ), array( 1 ) );
		if ( self::receipt( $options, $key ) !== $inverse ) {
			throw new RuntimeException();
		}
		self::active();
		return $result;
	}

	/**
	 * Accept only fresh bounded authority, including terminal revision replay.
	 *
	 * @param array<mixed> $current Fresh Plan output.
	 * @param array<mixed> $manifest Original request.
	 * @param int          $actor Explicit principal.
	 * @param bool         $replaying Whether an inverse already exists.
	 * @throws RuntimeException When fresh authority is unproved.
	 */
	private static function restore_authority( array $current, array $manifest, int $actor, bool $replaying ): void {
		self::keys( $current, array( 'schema_version', 'family', 'installation_binding', 'actor_id', 'created_at', 'items' ) );
		if ( $manifest['schema_version'] !== $current['schema_version'] || 'legacy_youtube' !== $current['family'] || $actor !== $current['actor_id'] || $manifest['installation_binding'] !== $current['installation_binding'] || ! is_array( $current['items'] ) || ! array_is_list( $current['items'] ) || count( $current['items'] ) !== count( $manifest['items'] ) ) {
			throw new RuntimeException();
		}
		self::date( $current['created_at'] );
		foreach ( $current['items'] as $index => $row ) {
			if ( ! is_array( $row ) || $row['item_id'] !== $manifest['items'][ $index ]['item_id'] ) {
				throw new RuntimeException();
			}
			self::keys( $row, array( 'item_id', 'state', 'action', 'reason', 'preimage', 'proposal' ) );
			if ( 'ready' === $row['state'] ) {
				$single          = $current;
				$single['items'] = array( $row );
				self::manifest( $single, $actor );
			} elseif ( ! $replaying || 'review' !== $row['state'] || 'revision_limit' !== $row['reason'] || null !== $row['action'] || null !== $row['preimage'] || null !== $row['proposal'] ) {
				throw new RuntimeException();
			}
		}
		self::active();
	}

	/**
	 * Read exact ordered full raw version rows after fresh Plan byte admission.
	 *
	 * @param string $table Version table.
	 * @param int    $id Item identity.
	 * @return array<int,array<string,mixed>>
	 * @throws RuntimeException When raw native rows are not admitted.
	 */
	private static function version_rows( string $table, int $id ): array {
		global $wpdb;
		$rows = self::rows( $wpdb->prepare( 'SELECT * FROM %i WHERE item_id=%d ORDER BY id ASC LIMIT 101 FOR UPDATE', $table, $id ) );
		if ( count( $rows ) > Free_Library_YouTube_Conversion_Plan::MAX_VERSIONS ) {
			throw new RuntimeException();
		}
		$out  = array();
		$last = 0;
		foreach ( $rows as $row ) {
			$version_id = self::integer( $row['id'] ?? null, 1 );
			if ( $version_id <= $last || self::integer( $row['item_id'] ?? null, 1 ) !== $id ) {
				throw new RuntimeException();
			}
			foreach ( $row as $value ) {
				if ( null !== $value && ! is_scalar( $value ) ) {
					throw new RuntimeException();
				}
			}
			self::json( $row );
			$out[ $version_id ] = $row;
			$last               = $version_id;
		}
		self::active();
		return $out;
	}

	/**
	 * Normalize only the three selected native integer facts for digest/readback.
	 *
	 * @param array<string,mixed> $row Selected item facts.
	 * @return array<string,mixed>
	 */
	private static function normalized_item( array $row ): array {
		foreach ( array( 'id', 'content_revision', 'author_id' ) as $field ) {
			$row[ $field ] = self::integer( $row[ $field ], 'author_id' === $field ? 0 : 1 );
		}
		return $row;
	}

	/**
	 * Capture private current inverse digests, never raw sources in the inverse postimage.
	 *
	 * @param array<mixed> $manifest Original reviewed request.
	 * @param string       $items Item table.
	 * @param string       $versions Version table.
	 * @return array<string,mixed>
	 */
	private static function inverse_snapshot( array $manifest, string $items, string $versions ): array {
		$out = array();
		foreach ( $manifest['items'] as $record ) {
			$id     = $record['item_id'];
			$item   = self::normalized_item( self::item( $items, $id ) );
			$proofs = array();
			foreach ( self::version_rows( $versions, $id ) as $version_id => $row ) {
				$proofs[] = array(
					'id'    => $version_id,
					'proof' => hash( 'sha256', self::json( $row ) ),
				);
			}
			$out[] = array(
				'item_id'          => $id,
				'content_revision' => $item['content_revision'],
				'item_digest'      => hash( 'sha256', self::json( $item ) ),
				'versions'         => $proofs,
			);
		}
		return array( 'items' => $out );
	}

	/**
	 * Reconstruct the sole inverse result, with monotonic revisions.
	 *
	 * @param array<mixed> $manifest Original reviewed request.
	 * @param string       $digest Original request digest.
	 * @param array<mixed> $applied Validated immutable apply receipt.
	 * @return array<string,mixed>
	 * @throws RuntimeException When restoration would overflow.
	 */
	private static function inverse_result( array $manifest, string $digest, array $applied ): array {
		$items = array();
		foreach ( $manifest['items'] as $index => $record ) {
			$revision = $record['proposal']['content_revision'];
			if ( 'retain' !== $record['action'] ) {
				if ( PHP_INT_MAX === $revision ) {
					throw new RuntimeException();
				}
				++$revision;
			}
			$items[] = array(
				'item_id'            => $record['item_id'],
				'action'             => $record['action'],
				'content_revision'   => $revision,
				'deleted_version_id' => $applied['result']['items'][ $index ]['created_version_id'],
			);
		}
		return array(
			'schema_version'    => $manifest['schema_version'],
			'family'            => 'legacy_youtube',
			'manifest_digest'   => $digest,
			'operation'         => 'restore',
			'replay'            => false,
			'committed'         => true,
			'followup_required' => true,
			'items'             => $items,
		);
	}

	/**
	 * Validate complete canonical inverse bytes and reconstruct exact result.
	 *
	 * @param string       $bytes Inverse receipt bytes.
	 * @param array<mixed> $manifest Original reviewed request.
	 * @param int          $actor Original principal.
	 * @param string       $digest Original request digest.
	 * @param string       $apply_bytes Immutable original apply bytes.
	 * @param array<mixed> $applied Validated apply receipt.
	 * @return array<string,mixed>
	 * @throws RuntimeException When inverse receipt cannot be proved.
	 */
	private static function inverse_receipt( string $bytes, array $manifest, int $actor, string $digest, string $apply_bytes, array $applied ): array {
		$receipt = json_decode( $bytes, true, 512, JSON_THROW_ON_ERROR );
		if ( ! is_array( $receipt ) || self::json( $receipt ) !== $bytes ) {
			throw new RuntimeException();
		}
		self::keys( $receipt, array( 'schema_version', 'manifest_digest', 'actor_id', 'installation_binding', 'apply_receipt_sha256', 'postimage', 'result' ) );
		$result = self::inverse_result( $manifest, $digest, $applied );
		if ( 1 !== $receipt['schema_version'] || $digest !== $receipt['manifest_digest'] || $actor !== $receipt['actor_id'] || $manifest['installation_binding'] !== $receipt['installation_binding'] || hash( 'sha256', $apply_bytes ) !== $receipt['apply_receipt_sha256'] || ! is_array( $receipt['postimage'] ) || ! is_array( $receipt['result'] ) || self::json( $result ) !== self::json( $receipt['result'] ) ) {
			throw new RuntimeException();
		}
		$post = $receipt['postimage'];
		self::keys( $post, array( 'items' ) );
		if ( ! is_array( $post['items'] ) || ! array_is_list( $post['items'] ) || count( $post['items'] ) !== count( $manifest['items'] ) ) {
			throw new RuntimeException();
		}
		foreach ( $post['items'] as $index => $row ) {
			if ( ! is_array( $row ) ) {
				throw new RuntimeException();
			}
			self::keys( $row, array( 'item_id', 'content_revision', 'item_digest', 'versions' ) );
			if ( $row['item_id'] !== $manifest['items'][ $index ]['item_id'] || $row['content_revision'] !== $result['items'][ $index ]['content_revision'] || ! self::hash( $row['item_digest'] ) || ! is_array( $row['versions'] ) || ! array_is_list( $row['versions'] ) || count( $row['versions'] ) > 100 ) {
				throw new RuntimeException();
			}
			$ids  = array();
			$last = 0;
			foreach ( $row['versions'] as $version ) {
				if ( ! is_array( $version ) ) {
					throw new RuntimeException();
				}
				self::keys( $version, array( 'id', 'proof' ) );
				if ( ! is_int( $version['id'] ) || $version['id'] <= $last || ! self::hash( $version['proof'] ) ) {
					throw new RuntimeException();
				}
				$ids[] = $version['id'];
				$last  = $version['id'];
			}
			if ( array_column( $manifest['items'][ $index ]['preimage']['versions'], 'id' ) !== $ids ) {
				throw new RuntimeException();
			}
		}
		$receipt['result'] = $result;
		return $receipt;
	}

	/**
	 * Require the retained owned SQL scope around passive proof and writes.
	 *
	 * @throws RuntimeException When retained owned SQL is unproved.
	 */
	private static function active(): void {
		global $wpdb;
		if ( true !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
			throw new RuntimeException();
		}
	}

	/**
	 * Refuse every known inbound reference; never stage, transfer or rewire.
	 *
	 * @param int[] $ids Exact unchanged apply-created versions.
	 * @throws RuntimeException When metadata, local or adapter proof fails.
	 */
	private static function restore_reference_free( array $ids ): void {
		global $wpdb;
		$db  = Free_Library_Database::instance();
		$map = array(
			'item_versions'            => array( 'source_version_id' ),
			'reading_progress'         => array( 'version_id' ),
			'reading_annotations'      => array( 'version_id' ),
			'version_tocs'             => array( 'version_id' ),
			'version_toc_authors'      => array( 'version_id' ),
			'youtube_caption_bindings' => array( 'youtube_video_version_id', 'subtitle_version_id' ),
			'youtube_caption_sagas'    => array( 'youtube_video_version_id', 'subtitle_version_id', 'predecessor_subtitle_version_id' ),
			'lms_subtitle_revisions'   => array( 'predecessor_version_id', 'successor_version_id' ),
			'lms_projection_revisions' => array(),
		);
		foreach ( $map as $logical => $columns ) {
			$table = $db->get_table_name( $logical );
			self::reference_engine( $table, false );
			if ( 'lms_projection_revisions' === $logical ) {
				$query  = $wpdb->prepare( "SELECT id FROM %i WHERE CASE WHEN JSON_VALID(payload) THEN CASE WHEN COALESCE(JSON_TYPE(payload),'')='OBJECT' AND COALESCE(JSON_TYPE(JSON_EXTRACT(payload,'$.media_tracks')),'')='ARRAY' THEN (", $table );
				$checks = array();
				foreach ( $ids as $id ) {
					$checks[] = $wpdb->prepare( "JSON_CONTAINS(JSON_EXTRACT(payload,'$.media_tracks[*].sources[*].library_version_id'),%s)=1 OR JSON_CONTAINS(JSON_EXTRACT(payload,'$.media_tracks[*].sources[*].library_version_id'),%s)=1", (string) $id, self::json( (string) $id ) );
				}
				$rows = self::rows( $query . implode( ' OR ', $checks ) . ') ELSE 1 END ELSE 1 END LIMIT 1 FOR UPDATE' );
				self::no_reference( $rows );
			} else {
				foreach ( $columns as $column ) {
					$query = 'version_tocs' === $logical ? $wpdb->prepare( 'SELECT version_id AS id FROM %i WHERE %i', $table, $column ) : $wpdb->prepare( 'SELECT id FROM %i WHERE %i', $table, $column );
					self::no_reference( self::rows( $query . self::reference_ids( $ids ) ) );
				}
			}
		}
		if ( ! class_exists( 'Free_Library_Source_Boundary_Storage' ) ) {
			require_once __DIR__ . '/../core/class-free-library-source-boundary-storage.php';
		}
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		if ( ! is_array( $tables ) ) {
			throw new RuntimeException();
		}
		foreach ( array(
			'catalogue_asset_bindings'   => 'item_version_id',
			'source_import_applications' => 'target_item_version_id',
		) as $logical => $column ) {
			$table = $tables[ $logical ] ?? null;
			if ( ! is_string( $table ) || '' === $table ) {
				throw new RuntimeException();
			}
			if ( self::reference_engine( $table, true ) ) {
				self::no_reference( self::rows( $wpdb->prepare( 'SELECT id FROM %i WHERE %i', $table, $column ) . self::reference_ids( $ids ) ) );
			}
		}
		self::active();
		if ( ! class_exists( 'Free_Library_LMS_Authoring_Adapter' ) ) {
			require_once __DIR__ . '/../core/class-free-library-lms-authoring-adapter.php';
		}
		$decision = Free_Library_LMS_Authoring_Adapter::inspect_library_reference_deletion( $ids, array() );
		self::keys( $decision, array( 'decision', 'reason', 'library_version_ids', 'library_item_ids', 'working_media_source_ids', 'working_media_track_ids', 'published_revision_ids', 'published_course_ids', 'contract_version', 'source' ) );
		if ( 1 !== $decision['contract_version'] || 'allow' !== $decision['decision'] || 'no_references' !== $decision['reason'] || ! in_array( $decision['source'], array( 'gateway', 'none' ), true ) ) {
			throw new RuntimeException();
		}
		foreach ( array( 'library_version_ids', 'library_item_ids', 'working_media_source_ids', 'working_media_track_ids', 'published_revision_ids', 'published_course_ids' ) as $field ) {
			if ( array() !== $decision[ $field ] ) {
				throw new RuntimeException();
			}
		}
		self::active();
	}

	/**
	 * Prepare each exact scalar placeholder for one bounded current IN census.
	 *
	 * @param int[] $ids Current apply-created IDs, at most twenty-five.
	 * @return string Prepared finite predicate and locking suffix.
	 */
	private static function reference_ids( array $ids ): string {
		global $wpdb;
		$values = array();
		foreach ( $ids as $id ) {
			$values[] = $wpdb->prepare( '%d', $id );
		}
		return ' IN (' . implode( ',', $values ) . ') LIMIT 1 FOR UPDATE';
	}

	/**
	 * Admit an exact required or cleanly absent optional reference relation.
	 *
	 * @param string $table Canonical table name.
	 * @param bool   $optional Whether exact metadata absence is admitted.
	 * @return bool Whether an exact InnoDB relation exists.
	 * @throws RuntimeException When metadata is absent or malformed.
	 */
	private static function reference_engine( string $table, bool $optional ): bool {
		global $wpdb;
		$rows = self::rows( $wpdb->prepare( 'SELECT TABLE_NAME AS table_name, ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND CAST(TABLE_NAME AS BINARY)=CAST(%s AS BINARY) LIMIT 2', $table ) );
		if ( $optional && array() === $rows ) {
			return false;
		}
		if ( 1 !== count( $rows ) || array(
			'table_name' => $table,
			'engine'     => 'InnoDB',
		) !== $rows[0] ) {
			throw new RuntimeException();
		}
		self::active();
		return true;
	}

	/**
	 * A single current row proves a reference exists; only native empty admits.
	 *
	 * @param list<array<string,mixed>> $rows Current native reference rows.
	 * @throws RuntimeException When any row exists.
	 */
	private static function no_reference( array $rows ): void {
		if ( array() !== $rows ) {
			throw new RuntimeException();
		}
		self::active();
	}

	/**
	 * Validate the exact ready-plan shapes, quotas and native request types.
	 *
	 * @param array<mixed> $plan Plan envelope.
	 * @param int          $actor Explicit principal.
	 * @return list<int>
	 * @throws RuntimeException When admission fails.
	 */
	private static function manifest( array $plan, int $actor ): array {
		self::keys( $plan, array( 'schema_version', 'family', 'installation_binding', 'actor_id', 'created_at', 'items' ) );
		if ( ! in_array( $plan['schema_version'], array( 1, 2 ), true ) || 'legacy_youtube' !== $plan['family'] || $actor < 1 || $actor !== $plan['actor_id'] || ! self::hash( $plan['installation_binding'] ) || ! is_array( $plan['items'] ) || ! array_is_list( $plan['items'] ) || count( $plan['items'] ) < 1 || count( $plan['items'] ) > 25 ) {
			throw new RuntimeException();
		}
		self::date( $plan['created_at'] );
		$ids  = array();
		$last = 0;
		foreach ( $plan['items'] as $row ) {
			if ( ! is_array( $row ) ) {
				throw new RuntimeException();
			}
			self::keys( $row, array( 'item_id', 'state', 'action', 'reason', 'preimage', 'proposal' ) );
			if ( ! is_int( $row['item_id'] ) || $row['item_id'] <= $last || 'ready' !== $row['state'] || 'none' !== $row['reason'] || ! in_array( $row['action'], 1 === $plan['schema_version'] ? array( 'retain', 'project', 'backfill_and_project' ) : array( 'retain', 'retire', 'backfill_and_retire' ), true ) || ! is_array( $row['preimage'] ) || ! is_array( $row['proposal'] ) ) {
				throw new RuntimeException();
			}
			$last  = $row['item_id'];
			$ids[] = $last;
			$pre   = $row['preimage'];
			$next  = $row['proposal'];
			self::keys( $pre, array( 'youtube_id', 'content_revision', 'date_modified', 'item_proof', 'versions' ) );
			self::keys( $next, array( 'youtube_id', 'legacy_attachment_id', 'projection_attachment_id', 'create_attachment', 'content_revision' ) );
			foreach ( array( $pre, $next ) as $projection ) {
				if ( ( null !== $projection['youtube_id'] && ! is_string( $projection['youtube_id'] ) ) || ! is_int( $projection['content_revision'] ) || $projection['content_revision'] < 1 ) {
					throw new RuntimeException();
				}
			}
			if ( ! is_string( $pre['date_modified'] ) || ! self::hash( $pre['item_proof'] ) || ! is_array( $pre['versions'] ) || ! array_is_list( $pre['versions'] ) || count( $pre['versions'] ) > 100 || ! is_bool( $next['create_attachment'] ) ) {
				throw new RuntimeException();
			}
			foreach ( array( 'legacy_attachment_id', 'projection_attachment_id' ) as $field ) {
				if ( null !== $next[ $field ] && ( ! is_int( $next[ $field ] ) || $next[ $field ] < 1 ) ) {
					throw new RuntimeException();
				}
			}
			if ( 2 === $plan['schema_version'] && null !== $next['youtube_id'] ) {
				throw new RuntimeException();
			}
			$version_last = 0;
			foreach ( $pre['versions'] as $version ) {
				if ( ! is_array( $version ) ) {
					throw new RuntimeException();
				}
				self::keys( $version, array( 'id', 'proof' ) );
				if ( ! is_int( $version['id'] ) || $version['id'] <= $version_last || ! self::hash( $version['proof'] ) ) {
					throw new RuntimeException();
				}
				$version_last = $version['id'];
			}
		}
		self::json( $plan );
		return $ids;
	}

	/**
	 * Compare complete plans except their historical generation timestamp.
	 *
	 * @param array<mixed> $plan Plan envelope.
	 */
	private static function structural( array $plan ): string {
		unset( $plan['created_at'] );
		return self::json( $plan );
	}

	/**
	 * Read a private, bounded, exclusively locked receipt as exact JSON bytes.
	 *
	 * @param string $table Options table.
	 * @param string $key Exact receipt key.
	 * @return string|null
	 * @throws RuntimeException When the native receipt is malformed.
	 */
	private static function receipt( string $table, string $key ): ?string {
		global $wpdb;
		$rows = self::rows( $wpdb->prepare( 'SELECT option_name,OCTET_LENGTH(option_value) AS text_bytes FROM %i WHERE option_name=%s LIMIT 2 FOR UPDATE', $table, $key ) );
		if ( array() === $rows ) {
			return null;
		}
		if ( 1 !== count( $rows ) || array( 'option_name', 'text_bytes' ) !== array_keys( $rows[0] ) || $key !== $rows[0]['option_name'] || self::integer( $rows[0]['text_bytes'] ) > self::MAX_BYTES ) {
			throw new RuntimeException();
		}
		$length = self::integer( $rows[0]['text_bytes'] );
		$rows   = self::rows( $wpdb->prepare( 'SELECT option_name,option_value,autoload FROM %i WHERE option_name=%s LIMIT 2 FOR UPDATE', $table, $key ) );
		if ( 1 !== count( $rows ) || array( 'option_name', 'option_value', 'autoload' ) !== array_keys( $rows[0] ) || $rows[0]['option_name'] !== $key || 'no' !== $rows[0]['autoload'] || ! is_string( $rows[0]['option_value'] ) || strlen( $rows[0]['option_value'] ) !== $length ) {
			throw new RuntimeException();
		}
		return $rows[0]['option_value'];
	}

	/**
	 * Validate a matching receipt and reconstruct its finite result.
	 *
	 * @param string       $bytes Stored bytes.
	 * @param array<mixed> $manifest Reviewed request.
	 * @param int          $actor Explicit principal.
	 * @param string       $digest Canonical request digest.
	 * @return array<string,mixed>
	 * @throws RuntimeException When the receipt cannot be proved.
	 */
	private static function replay( string $bytes, array $manifest, int $actor, string $digest ): array {
		$receipt = json_decode( $bytes, true, 512, JSON_THROW_ON_ERROR );
		if ( ! is_array( $receipt ) || self::json( $receipt ) !== $bytes ) {
			throw new RuntimeException();
		}
		self::keys( $receipt, array( 'schema_version', 'manifest_digest', 'actor_id', 'installation_binding', 'preimage', 'postimage', 'result' ) );
		if ( 1 !== $receipt['schema_version'] || $digest !== $receipt['manifest_digest'] || $actor !== $receipt['actor_id'] || $manifest['installation_binding'] !== $receipt['installation_binding'] || ! is_array( $receipt['preimage'] ) || ! is_array( $receipt['postimage'] ) || ! is_array( $receipt['result'] ) || self::json( $manifest ) !== self::json( $receipt['preimage'] ) ) {
			throw new RuntimeException();
		}
		self::manifest( $receipt['preimage'], $actor );
		self::manifest( $receipt['postimage'], $actor );
		$created = array();
		$dates   = array();
		if ( ! is_array( $receipt['result']['items'] ?? null ) || ! array_is_list( $receipt['result']['items'] ) || count( $receipt['result']['items'] ) !== count( $manifest['items'] ) ) {
			throw new RuntimeException();
		}
		foreach ( $receipt['result']['items'] as $index => $item ) {
			if ( ! is_array( $item ) ) {
				throw new RuntimeException();
			}
			self::keys( $item, array( 'item_id', 'action', 'content_revision', 'created_version_id' ) );
			$id             = $manifest['items'][ $index ]['item_id'];
			$created[ $id ] = $item['created_version_id'];
			$dates[ $id ]   = $receipt['postimage']['items'][ $index ]['preimage']['date_modified'] ?? null;
		}
		self::postimage( $manifest, $receipt['postimage'], $created, $dates );
		$result = self::result( $manifest, $digest, $created );
		if ( self::json( $result ) !== self::json( $receipt['result'] ) ) {
			throw new RuntimeException();
		}
		$receipt['result'] = $result;
		return $receipt;
	}

	/**
	 * Prove exact identities, original version proofs and final retain projections.
	 *
	 * @param array<mixed>     $before Reviewed preimage.
	 * @param array<mixed>     $after Regenerated postimage.
	 * @param array<int,mixed> $created Actual inserted identifiers.
	 * @param array<int,mixed> $dates Expected item dates.
	 * @throws RuntimeException When any intended postcondition fails.
	 */
	private static function postimage( array $before, array $after, array $created, array $dates ): void {
		if ( $before['schema_version'] !== $after['schema_version'] || $before['installation_binding'] !== $after['installation_binding'] || count( $before['items'] ) !== count( $after['items'] ) ) {
			throw new RuntimeException();
		}
		foreach ( $before['items'] as $index => $row ) {
			$post = $after['items'][ $index ];
			$id   = $row['item_id'];
			$new  = $created[ $id ] ?? null;
			if ( $id !== $post['item_id'] || 'retain' !== $post['action'] || false !== $post['proposal']['create_attachment'] || $post['preimage']['youtube_id'] !== $row['proposal']['youtube_id'] || $post['preimage']['content_revision'] !== $row['proposal']['content_revision'] || ( $dates[ $id ] ?? null ) !== $post['preimage']['date_modified'] ) {
				throw new RuntimeException();
			}
			$original = array_column( $row['preimage']['versions'], 'proof', 'id' );
			$final    = array_column( $post['preimage']['versions'], 'proof', 'id' );
			if ( $row['proposal']['create_attachment'] ) {
				if ( ! is_int( $new ) || $new < 1 || isset( $original[ $new ] ) || ! isset( $final[ $new ] ) ) {
					throw new RuntimeException();
				}
				unset( $final[ $new ] );
			} elseif ( null !== $new ) {
				throw new RuntimeException();
			}
			if ( $original !== $final || ( 'retain' === $row['action'] && self::json( $row ) !== self::json( $post ) ) ) {
				throw new RuntimeException();
			}
		}
	}

	/**
	 * Construct the sole external success shape.
	 *
	 * @param array<mixed>     $manifest Reviewed request.
	 * @param string           $digest Canonical request digest.
	 * @param array<int,mixed> $created Actual inserted identifiers.
	 * @return array<string,mixed>
	 */
	private static function result( array $manifest, string $digest, array $created ): array {
		$items = array();
		foreach ( $manifest['items'] as $row ) {
			$items[] = array(
				'item_id'            => $row['item_id'],
				'action'             => $row['action'],
				'content_revision'   => $row['proposal']['content_revision'],
				'created_version_id' => $created[ $row['item_id'] ],
			);
		}
		return array(
			'schema_version'    => $manifest['schema_version'],
			'family'            => 'legacy_youtube',
			'manifest_digest'   => $digest,
			'replay'            => false,
			'committed'         => true,
			'followup_required' => true,
			'items'             => $items,
		);
	}

	/**
	 * Read the bounded selected item facts under the existing row lock.
	 *
	 * @param string $table Item table.
	 * @param int    $id Item identifier.
	 * @return array<string,mixed>
	 * @throws RuntimeException When the native row is malformed.
	 */
	private static function item( string $table, int $id ): array {
		global $wpdb;
		$fields = array( 'id', 'content_revision', 'youtube_id', 'language_code', 'author_id', 'status', 'visibility', 'lms_mode', 'extra_data', 'date_modified' );
		$rows   = self::rows( $wpdb->prepare( 'SELECT id,content_revision,youtube_id,language_code,author_id,status,visibility,lms_mode,extra_data,date_modified FROM %i WHERE id=%d LIMIT 2 FOR UPDATE', $table, $id ) );
		if ( 1 !== count( $rows ) ) {
			throw new RuntimeException();
		}
		$row = $rows[0];
		self::keys( $row, $fields );
		if ( self::integer( $row['id'], 1 ) !== $id || ! is_string( $row['status'] ) || ! is_string( $row['date_modified'] ) ) {
			throw new RuntimeException();
		}
		self::integer( $row['content_revision'], 1 );
		self::integer( $row['author_id'] );
		foreach ( array( 'youtube_id', 'language_code', 'visibility', 'lms_mode', 'extra_data' ) as $field ) {
			if ( null !== $row[ $field ] && ! is_string( $row[ $field ] ) ) {
				throw new RuntimeException();
			}
		}
		if ( strlen( $row['extra_data'] ?? '' ) > Free_Library_YouTube_Conversion_Plan::MAX_ITEM_TEXT_BYTES ) {
			throw new RuntimeException();
		}
		return $row;
	}

	/**
	 * Insert one exact absent identity using the established converter defaults.
	 *
	 * @param string              $table Version table.
	 * @param int                 $id Item identifier.
	 * @param array<string,mixed> $item Locked selected facts.
	 * @return int
	 * @throws RuntimeException When insertion or full uncached readback fails.
	 */
	private static function insert_version( string $table, int $id, array $item ): int {
		global $wpdb;
		if ( ! is_string( $item['youtube_id'] ) ) {
			throw new RuntimeException();
		}
		$data            = array(
			'item_id'             => $id,
			'author_id'           => 0,
			'file_type'           => 'video',
			'source_type'         => 'youtube',
			'source_value'        => $item['youtube_id'],
			'language_code'       => free_library_normalize_language_code( $item['language_code'], 'und' ),
			'version_role'        => 'main',
			'timeline_group'      => 'original',
			'is_primary'          => 1,
			'readiness_status'    => 'ready',
			'playback_compatible' => 1,
			'provider_managed'    => 0,
			'source_version_id'   => null,
			'source_hash'         => hash( 'sha256', 'youtube:' . $item['youtube_id'] ),
			'date_created'        => self::date( current_time( 'mysql' ) ),
		);
		$wpdb->insert_id = 0;
		self::write( $wpdb->prepare( 'INSERT INTO %i (item_id,author_id,file_type,source_type,source_value,language_code,version_role,timeline_group,is_primary,readiness_status,playback_compatible,provider_managed,source_version_id,source_hash,date_created) VALUES (%d,%d,%s,%s,%s,%s,%s,%s,%d,%s,%d,%d,NULL,%s,%s)', $table, $id, 0, 'video', 'youtube', $data['source_value'], $data['language_code'], 'main', 'original', 1, 'ready', 1, 0, $data['source_hash'], $data['date_created'] ), array( 1 ) );
		$new  = self::integer( $wpdb->insert_id, 1 );
		$rows = self::rows( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d LIMIT 2 FOR UPDATE', $table, $new ) );
		if ( 1 !== count( $rows ) ) {
			throw new RuntimeException();
		}
		foreach ( array_merge( $data, array( 'id' => $new ) ) as $field => $value ) {
			if ( ! array_key_exists( $field, $rows[0] ) || ( is_int( $value ) ? self::integer( $rows[0][ $field ] ) !== $value : $rows[0][ $field ] !== $value ) ) {
				throw new RuntimeException();
			}
		}
		return $new;
	}

	/**
	 * Require a native plain-row collection and capture diagnostics immediately.
	 *
	 * @param string $sql Prepared SQL.
	 * @return list<array<string,mixed>>
	 * @throws RuntimeException When the native result cannot be proved.
	 */
	private static function rows( string $sql ): array {
		global $wpdb;
		list( $count, $error, $native ) = self::operation( $sql );
		if ( ! is_int( $count ) || $count < 0 || '' !== $error || ! is_array( $native ) || ! array_is_list( $native ) || count( $native ) !== $count ) {
			throw new RuntimeException();
		}
		$rows = array();
		foreach ( $native as $row ) {
			if ( ! is_object( $row ) || stdClass::class !== get_class( $row ) ) {
				throw new RuntimeException();
			}
			$rows[] = get_object_vars( $row );
		}
		return $rows;
	}

	/**
	 * Require an exact native write/end acknowledgement with no diagnostics.
	 *
	 * @param string $sql Prepared SQL or fixed transaction command.
	 * @param int[]  $accepted Exact permitted row counts.
	 * @throws RuntimeException When acknowledgement is not exact.
	 */
	private static function write( string $sql, array $accepted ): void {
		global $wpdb;
		list( $count, $error ) = self::operation( $sql );
		if ( ! in_array( $count, $accepted, true ) || '' !== $error ) {
			throw new RuntimeException();
		}
	}

	/**
	 * Capture one native operation before a transaction probe clears diagnostics.
	 *
	 * @param string $sql Fixed or prepared SQL from the narrow callers.
	 * @return array{mixed,mixed,mixed}
	 */
	private static function operation( string $sql ): array {
		global $wpdb;
		$wpdb->last_error  = '';
		$wpdb->last_result = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Callers supply fixed or prepared SQL; uncached native envelopes are the persistence proof.
		$count = $wpdb->query( $sql );
		return array( $count, $wpdb->last_error, $wpdb->last_result );
	}

	/**
	 * Require precisely the admitted associative key set.
	 *
	 * @param array<mixed> $value Structure.
	 * @param string[]     $keys Admitted keys.
	 * @throws RuntimeException When the structure has extra or missing keys.
	 */
	private static function keys( array $value, array $keys ): void {
		$actual = array_keys( $value );
		sort( $actual );
		sort( $keys );
		if ( $actual !== $keys ) {
			throw new RuntimeException();
		}
	}

	/**
	 * Validate a canonical native database integer without lossy casts.
	 *
	 * @param mixed $value Native value.
	 * @param int   $minimum Inclusive minimum.
	 * @throws RuntimeException When the value is not exact.
	 */
	private static function integer( mixed $value, int $minimum = 0 ): int {
		if ( is_int( $value ) && $value >= $minimum ) {
			return $value;
		}
		if ( is_string( $value ) && preg_match( '/^(0|[1-9][0-9]*)$/D', $value ) && ( strlen( $value ) < strlen( (string) PHP_INT_MAX ) || ( strlen( $value ) === strlen( (string) PHP_INT_MAX ) && strcmp( $value, (string) PHP_INT_MAX ) <= 0 ) ) && (int) $value >= $minimum ) {
			return (int) $value;
		}
		throw new RuntimeException();
	}

	/**
	 * Require canonical nineteen-character UTC/MySQL calendar syntax.
	 *
	 * @param mixed $value Timestamp value.
	 * @throws RuntimeException When the timestamp is malformed.
	 */
	private static function date( mixed $value ): string {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $value ) ) {
			throw new RuntimeException();
		}
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, new DateTimeZone( 'UTC' ) );
		if ( false === $date || $date->format( 'Y-m-d H:i:s' ) !== $value ) {
			throw new RuntimeException();
		}
		return $value;
	}

	/**
	 * Recognize an opaque SHA256/HMAC encoding.
	 *
	 * @param mixed $value Candidate hash.
	 */
	private static function hash( mixed $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $value );
	}

	/**
	 * Canonically encode bounded JSON without coercing unsupported values.
	 *
	 * @param mixed $value JSON-compatible structure.
	 * @throws RuntimeException When encoding is unsupported or exceeds the quota.
	 */
	private static function json( mixed $value ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Strict JSON exceptions and scalar preservation are required; WordPress sanitization fallback would change receipt bytes.
		$json = json_encode( self::canonical( $value ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION );
		if ( strlen( $json ) > self::MAX_BYTES ) {
			throw new RuntimeException();
		}
		return $json;
	}

	/**
	 * Recursively sort associative keys while preserving lists and scalar types.
	 *
	 * @param mixed $value JSON-compatible structure.
	 * @param int   $depth Current JSON nesting depth.
	 * @return mixed
	 * @throws RuntimeException When JSON values are unsupported.
	 */
	private static function canonical( mixed $value, int $depth = 0 ) {
		if ( $depth > 512 ) {
			throw new RuntimeException();
		}
		if ( is_array( $value ) ) {
			if ( ! array_is_list( $value ) ) {
				foreach ( array_keys( $value ) as $key ) {
					if ( ! is_string( $key ) ) {
						throw new RuntimeException();
					}
				}
				ksort( $value, SORT_STRING );
			}
			foreach ( $value as &$child ) {
				$child = self::canonical( $child, $depth + 1 );
			}
			unset( $child );
			return $value;
		}
		if ( null === $value || is_bool( $value ) || is_int( $value ) || is_string( $value ) || ( is_float( $value ) && is_finite( $value ) ) ) {
			return $value;
		}
		throw new RuntimeException();
	}
}
