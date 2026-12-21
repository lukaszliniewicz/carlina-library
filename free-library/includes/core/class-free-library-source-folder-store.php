<?php
/**
 * Protected source-folder persistence with staged change tags.
 *
 * ADR-0175 keeps this service detached from scanning, jobs, routes and
 * catalogue ownership. It owns only the folder rows of one source: the change
 * tag promoted from a completed scan, the tag staged by the running scan, the
 * mount evidence that fences pruning, and the state of a folder a full listing
 * no longer shows.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Transaction_State', false ) ) {
	require_once __DIR__ . '/class-free-library-transaction-state.php';
}

if ( ! class_exists( 'Free_Library_Local_Mount_Allowlist' ) ) {
	require_once __DIR__ . '/class-free-library-local-mount-allowlist.php';
}

/**
 * Persist source folders, their staged change tags and their mount fences.
 *
 * Lock order for every mutating operation is the source's catalogue_sources
 * row (FOR UPDATE), then session rows (FOR UPDATE), then folder rows
 * (FOR UPDATE). A session is read without a lock, before the transaction
 * starts, only to find its source, so no snapshot is taken before the source
 * lock is held.
 *
 * @phpstan-type RawRecord array<array-key,mixed>
 */
final class Free_Library_Source_Folder_Store {
	const SCHEMA_VERSION        = 1;
	const SOURCE_SCHEMA_VERSION = 12;
	const MAX_COUNT             = 9007199254740991;
	const MAX_FOLDERS           = 100;
	const MAX_SCAN_REF_BYTES    = 191;
	const CHANGE_TAG_DOMAIN     = 'free-library/source-folder-change-tag/v1';

	/**
	 * Generic database port with capability checks, not a native wpdb guarantee.
	 *
	 * @var object
	 */
	private $wpdb;
	/**
	 * Validated canonical table prefix.
	 *
	 * @var string
	 */
	private $table_prefix;
	/**
	 * Optional raw verifier dependency whose report is admitted on use.
	 *
	 * @var mixed
	 */
	private $schema_verifier;
	/**
	 * Callable whose raw output is validated before timestamp use.
	 *
	 * @var callable
	 */
	private $clock;
	/**
	 * Whether this store retains its owned transaction state.
	 *
	 * @var bool
	 */
	private $in_transaction = false;
	/**
	 * Whether a rollback attempt left its outcome unconfirmed.
	 *
	 * @var bool
	 */
	private $rollback_unconfirmed = false;

	/**
	 * Configure the generic database port and optional raw dependency overrides.
	 *
	 * @param object $wpdb Generic object port; method results and public cells remain raw.
	 * @param string $table_prefix Per-site WordPress prefix.
	 * @param mixed  $schema_verifier Raw optional read-only verifier dependency; its report is admitted later.
	 * @param mixed  $clock Raw optional clock factory; callback output is admitted later.
	 * @throws InvalidArgumentException When the database port, prefix or verifier is invalid.
	 */
	public function __construct( object $wpdb, string $table_prefix, $schema_verifier = null, $clock = null ) {
		if ( ! method_exists( $wpdb, 'prepare' ) || ! method_exists( $wpdb, 'query' ) || ! method_exists( $wpdb, 'get_row' ) || ! method_exists( $wpdb, 'get_results' ) || ! preg_match( '/^[A-Za-z0-9_]+$/D', $table_prefix ) || strlen( $table_prefix ) > 64 || ( null !== $schema_verifier && ! is_callable( $schema_verifier ) && ! method_exists( $schema_verifier, 'verify' ) ) ) {
			throw new InvalidArgumentException( 'Invalid source folder store dependency.' );
		}
		$this->wpdb            = $wpdb;
		$this->table_prefix    = substr( $table_prefix, -strlen( 'free_library_' ) ) === 'free_library_' ? $table_prefix : $table_prefix . 'free_library_';
		$this->schema_verifier = $schema_verifier;
		$this->clock           = is_callable( $clock ) ? $clock : static function (): string {
			return gmdate( 'Y-m-d H:i:s' );
		};
	}

	/**
	 * Stage one discovery page's folders for the running scan.
	 *
	 * The command has exactly scan_ref and folders. Each folder has exactly
	 * locator, parent_locator, change_tag and mount_kind; a tag, a mount kind
	 * or the parent may be null. A staged tag never becomes the promoted tag:
	 * only promote() copies it, at a completed scan.
	 *
	 * @param array<array-key,mixed> $command Raw command fields, validated by this operation.
	 * @return array<string,mixed>
	 */
	public function stage( array $command ): array {
		$validated = self::validate_stage( $command );
		if ( null === $validated ) {
			return self::failure( 'invalid_request' );
		}
		$timestamp = $this->now();
		if ( null === $timestamp ) {
			return self::failure( 'invalid_request' );
		}
		$failure = $this->schema_ready();
		$tables  = $this->tables();
		if ( null !== $failure || null === $tables ) {
			return $failure ?? self::failure( 'invalid_request' );
		}
		if ( $this->rollback_unconfirmed ) {
			return self::failure( 'rollback_unconfirmed', 'unavailable' );
		}
		// Read the session outside the transaction, only to find its source: a
		// consistent read inside the transaction would fix its snapshot before
		// the source lock is held, and later plain reads would miss work that
		// committed while this call waited for that lock.
		$session = $this->read_session( $tables, $validated['scan_ref'], false );
		if ( 'accepted' !== $session['state'] ) {
			return self::failure( 'not_found' === $session['state'] ? 'not_found' : 'transient_failure', 'not_found' === $session['state'] ? 'failed' : 'unavailable' );
		}
		$source_id = $session['row']['source_id'];
		if ( ! $this->begin_transaction() ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		try {
			if ( ! $this->lock_source( $tables, $source_id ) ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			$session = $this->read_session( $tables, $validated['scan_ref'], true );
			if ( 'accepted' !== $session['state'] ) {
				return $this->abort( 'conflict', 'conflict' );
			}
			if ( 'active' !== $session['row']['lifecycle_state'] || $session['row']['active_source_id'] !== $session['row']['source_id'] ) {
				return $this->abort( 'scan_not_active', 'conflict' );
			}
			if ( array() === $validated['folders'] ) {
				if ( ! $this->rollback() ) {
					return self::failure( 'rollback_unconfirmed', 'unavailable' );
				}
				return self::staged( 0 );
			}
			$expected = array();
			foreach ( $validated['folders'] as $folder ) {
				$written = $this->stage_one( $tables, $session['row'], $folder, $timestamp );
				if ( null === $written ) {
					return $this->abort( 'transient_failure', 'unavailable' );
				}
				$expected[] = array(
					'id'         => $written['id'],
					'revision'   => $written['revision'],
					'locator'    => $folder['locator'],
					'staged_tag' => null === $folder['change_tag'] ? null : self::change_tag_fingerprint( $folder['change_tag'] ),
					'parent_id'  => $written['parent_folder_id'],
				);
			}
			foreach ( $validated['folders'] as $index => $folder ) {
				$parent_id = null;
				if ( null !== $folder['parent_locator'] ) {
					$parent = $this->folder_by_locator( $tables, $session['row']['source_id'], $folder['parent_locator'], true );
					if ( false === $parent ) {
						return $this->abort( 'transient_failure', 'unavailable' );
					}
					if ( null === $parent ) {
						return $this->abort( 'parent_not_found', 'conflict' );
					}
					if ( $parent['id'] === $expected[ $index ]['id'] ) {
						return $this->abort( 'invalid_parent', 'conflict' );
					}
					$parent_id = $parent['id'];
				}
				if ( $parent_id !== $expected[ $index ]['parent_id'] ) {
					if ( ! $this->write( "UPDATE {$tables['folders']} SET parent_folder_id = NULLIF(%d, 0), revision = revision + 1, updated_at = %s WHERE id = %d AND revision = %d", array( null === $parent_id ? 0 : $parent_id, $timestamp, $expected[ $index ]['id'], $expected[ $index ]['revision'] ) ) ) {
						return $this->abort( 'transient_failure', 'unavailable' );
					}
					++$expected[ $index ]['revision'];
					$expected[ $index ]['parent_id'] = $parent_id;
				}
			}
			foreach ( $validated['folders'] as $index => $folder ) {
				if ( null === $folder['mount_kind'] ) {
					continue;
				}
				if ( ! $this->fence_ancestors( $tables, $expected[ $index ]['id'], $timestamp ) ) {
					return $this->abort( 'transient_failure', 'unavailable' );
				}
			}
			// Fencing may advance a staged folder's revision, so retain the exact
			// pre-commit revisions the post-commit readback will compare.
			foreach ( $expected as $index => $item ) {
				$revision = $this->row( "SELECT revision FROM {$tables['folders']} WHERE id = %d LIMIT 1", array( $item['id'] ) );
				if ( ! is_array( $revision ) || ! isset( $revision['revision'] ) || null === self::positive_int( $revision['revision'] ) ) {
					return $this->abort( 'transient_failure', 'unavailable' );
				}
				$expected[ $index ]['revision'] = self::positive_int( $revision['revision'] );
			}
			$this->commit();
			if ( $this->rollback_unconfirmed ) {
				return self::failure( 'rollback_unconfirmed', 'unavailable' );
			}
			return $this->stage_readback( $tables, $session['row'], $expected ) ? self::staged( count( $expected ) ) : self::failure( 'transient_failure', 'unavailable' );
		} catch ( Throwable $exception ) {
			return $this->abort( 'transient_failure', 'unavailable' );
		}
	}

	/**
	 * Promote a completed scan's staged tags and recompute mount fences.
	 *
	 * The command has exactly scan_ref. The session must exist and be
	 * completed: a failed, cancelled, active or prepared scan never promotes.
	 *
	 * @param array<array-key,mixed> $command Raw command fields, validated by this operation.
	 * @return array<string,mixed>
	 */
	public function promote( array $command ): array {
		if ( ! self::exact_keys( $command, array( 'scan_ref' ) ) || ! self::valid_scan_ref( $command['scan_ref'] ) ) {
			return self::failure( 'invalid_request' );
		}
		$timestamp = $this->now();
		if ( null === $timestamp ) {
			return self::failure( 'invalid_request' );
		}
		$failure = $this->schema_ready();
		$tables  = $this->tables();
		if ( null !== $failure || null === $tables ) {
			return $failure ?? self::failure( 'invalid_request' );
		}
		if ( $this->rollback_unconfirmed ) {
			return self::failure( 'rollback_unconfirmed', 'unavailable' );
		}
		// Read the session outside the transaction, only to find its source: a
		// consistent read inside the transaction would fix its snapshot before
		// the source lock is held, and later plain reads would miss work that
		// committed while this call waited for that lock.
		$session = $this->read_session( $tables, $command['scan_ref'], false );
		if ( 'accepted' !== $session['state'] ) {
			return self::failure( 'not_found' === $session['state'] ? 'not_found' : 'transient_failure', 'not_found' === $session['state'] ? 'failed' : 'unavailable' );
		}
		$source_id = $session['row']['source_id'];
		if ( ! $this->begin_transaction() ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		try {
			if ( ! $this->lock_source( $tables, $source_id ) ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			$session = $this->read_session( $tables, $command['scan_ref'], true );
			if ( 'accepted' !== $session['state'] ) {
				return $this->abort( 'conflict', 'conflict' );
			}
			if ( 'completed' !== $session['row']['lifecycle_state'] ) {
				return $this->abort( 'scan_not_completed', 'conflict' );
			}
			$promoted = 0;
			$after    = 0;
			while ( true ) {
				$rows = $this->rows( "SELECT id, revision, staged_change_tag_fingerprint FROM {$tables['folders']} WHERE staged_scan_id = %d AND source_configuration_generation = %d AND id > %d ORDER BY id ASC LIMIT %d", array( $session['row']['id'], $session['row']['source_configuration_generation'], $after, self::MAX_FOLDERS ) );
				if ( null === $rows ) {
					return $this->abort( 'transient_failure', 'unavailable' );
				}
				foreach ( $rows as $row ) {
					if ( array( 'id', 'revision', 'staged_change_tag_fingerprint' ) !== array_keys( $row ) || null === self::positive_int( $row['id'] ) || null === self::positive_int( $row['revision'] ) || ( null !== $row['staged_change_tag_fingerprint'] && ! self::valid_fingerprint( $row['staged_change_tag_fingerprint'] ) ) ) {
						return $this->abort( 'transient_failure', 'unavailable' );
					}
					if ( ! $this->write( "UPDATE {$tables['folders']} SET change_tag_fingerprint = staged_change_tag_fingerprint, staged_change_tag_fingerprint = NULL, staged_scan_id = NULL, revision = revision + 1, updated_at = %s WHERE id = %d AND revision = %d AND staged_scan_id = %d AND source_configuration_generation = %d", array( $timestamp, self::positive_int( $row['id'] ), self::positive_int( $row['revision'] ), $session['row']['id'], $session['row']['source_configuration_generation'] ) ) ) {
						return $this->abort( 'transient_failure', 'unavailable' );
					}
					++$promoted;
					$after = self::positive_int( $row['id'] );
				}
				if ( count( $rows ) < self::MAX_FOLDERS ) {
					break;
				}
			}
			if ( ! $this->recompute_unreliable_mounts( $tables, $session['row']['source_id'], $session['row']['source_configuration_generation'], $session['row']['id'], $timestamp ) ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			if ( ! $this->commit() ) {
				return $this->rollback_unconfirmed ? self::failure( 'rollback_unconfirmed', 'unavailable' ) : self::failure( 'transient_failure', 'unavailable' );
			}
			if ( $this->rollback_unconfirmed ) {
				return self::failure( 'rollback_unconfirmed', 'unavailable' );
			}
			$remaining = $this->row( "SELECT COUNT(*) AS remaining FROM {$tables['folders']} WHERE staged_scan_id = %d AND source_configuration_generation = %d", array( $session['row']['id'], $session['row']['source_configuration_generation'] ) );
			return is_array( $remaining ) && isset( $remaining['remaining'] ) && 0 === (int) $remaining['remaining'] ? self::promoted( $promoted ) : self::failure( 'transient_failure', 'unavailable' );
		} catch ( Throwable $exception ) {
			return $this->abort( 'transient_failure', 'unavailable' );
		}
	}

	/**
	 * Whether a folder may be pruned from a listing.
	 *
	 * Pruning is allowed only when every fence holds: the promoted tag exists
	 * and equals the observed tag; the folder is present with no mount of its
	 * own, no unreliable mount below it and no mount on any ancestor; the
	 * source reported reliable folder tags at connection; and this is not a
	 * full listing. Anything unknown or unreadable lists the folder.
	 *
	 * @param array<array-key,mixed> $command Exactly source_id, locator, observed_change_tag and context.
	 */
	public function should_list( array $command ): bool {
		if ( ! self::exact_keys( $command, array( 'source_id', 'locator', 'observed_change_tag', 'context' ) ) || ! self::valid_positive_input( $command['source_id'] ) || ! Free_Library_Local_Mount_Allowlist::valid_locator( $command['locator'] ) || ( null !== $command['observed_change_tag'] && ! self::valid_change_tag( $command['observed_change_tag'] ) ) || ! is_array( $command['context'] ) || ! self::exact_keys( $command['context'], array( 'folder_tags_reliable', 'full_listing' ) ) || ! is_bool( $command['context']['folder_tags_reliable'] ) || ! is_bool( $command['context']['full_listing'] ) ) {
			return true;
		}
		if ( true !== $command['context']['folder_tags_reliable'] || true === $command['context']['full_listing'] || null === $command['observed_change_tag'] || $this->rollback_unconfirmed ) {
			return true;
		}
		$failure = $this->schema_ready();
		$tables  = $this->tables();
		if ( null !== $failure || null === $tables ) {
			return true;
		}
		$folder = $this->folder_by_locator( $tables, (int) $command['source_id'], $command['locator'], false );
		if ( ! is_array( $folder ) ) {
			return true;
		}
		$source = $this->row( "SELECT configuration_generation FROM {$tables['sources']} WHERE id = %d LIMIT 1", array( (int) $command['source_id'] ) );
		if ( ! is_array( $source ) || array( 'configuration_generation' ) !== array_keys( $source ) || self::positive_int( $source['configuration_generation'] ) !== $folder['source_configuration_generation'] ) {
			return true;
		}
		if ( 'present' !== $folder['folder_state'] || null === $folder['change_tag_fingerprint'] || ! hash_equals( $folder['change_tag_fingerprint'], self::change_tag_fingerprint( $command['observed_change_tag'] ) ) || null !== $folder['mount_kind'] || 1 === $folder['contains_unreliable_mount'] ) {
			return true;
		}
		$parent = $folder['parent_folder_id'];
		$seen   = array();
		while ( null !== $parent && ! isset( $seen[ $parent ] ) ) {
			$seen[ $parent ] = true;
			$ancestor        = $this->row( "SELECT parent_folder_id, mount_kind FROM {$tables['folders']} WHERE id = %d LIMIT 1", array( $parent ) );
			if ( ! is_array( $ancestor ) || array( 'parent_folder_id', 'mount_kind' ) !== array_keys( $ancestor ) ) {
				return true;
			}
			if ( null !== $ancestor['mount_kind'] ) {
				return true;
			}
			$parent = null === $ancestor['parent_folder_id'] ? null : self::positive_int( $ancestor['parent_folder_id'] );
			if ( null === $parent && null !== $ancestor['parent_folder_id'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Mark a folder a completed full listing no longer shows as vanished.
	 *
	 * The command has exactly scan_ref and locator. The scan must be completed
	 * and of the source's current generation. The refusal is a `stale_absence`
	 * conflict when the folder row names a later scan in staged_scan_id or
	 * last_listed_scan_id, or its generation differs. What vanished and when is
	 * the reconciliation step's history; this only records the folder state.
	 *
	 * @param array<array-key,mixed> $command Raw command fields, validated by this operation.
	 * @return array<string,mixed>
	 */
	public function mark_vanished( array $command ): array {
		if ( ! self::exact_keys( $command, array( 'scan_ref', 'locator' ) ) || ! self::valid_scan_ref( $command['scan_ref'] ) || ! Free_Library_Local_Mount_Allowlist::valid_locator( $command['locator'] ) ) {
			return self::failure( 'invalid_request' );
		}
		$timestamp = $this->now();
		if ( null === $timestamp ) {
			return self::failure( 'invalid_request' );
		}
		$failure = $this->schema_ready();
		$tables  = $this->tables();
		if ( null !== $failure || null === $tables ) {
			return $failure ?? self::failure( 'invalid_request' );
		}
		if ( $this->rollback_unconfirmed ) {
			return self::failure( 'rollback_unconfirmed', 'unavailable' );
		}
		// Read the session outside the transaction, only to find its source: a
		// consistent read inside the transaction would fix its snapshot before
		// the source lock is held, and later plain reads would miss work that
		// committed while this call waited for that lock.
		$session = $this->read_session( $tables, $command['scan_ref'], false );
		if ( 'accepted' !== $session['state'] ) {
			return self::failure( 'not_found' === $session['state'] ? 'not_found' : 'transient_failure', 'not_found' === $session['state'] ? 'failed' : 'unavailable' );
		}
		$source_id = $session['row']['source_id'];
		if ( ! $this->begin_transaction() ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		try {
			if ( ! $this->lock_source( $tables, $source_id ) ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			$session = $this->read_session( $tables, $command['scan_ref'], true );
			if ( 'accepted' !== $session['state'] ) {
				return $this->abort( 'conflict', 'conflict' );
			}
			if ( 'completed' !== $session['row']['lifecycle_state'] ) {
				return $this->abort( 'scan_not_completed', 'conflict' );
			}
			$source = $this->row( "SELECT configuration_generation FROM {$tables['sources']} WHERE id = %d LIMIT 1", array( $session['row']['source_id'] ) );
			if ( ! is_array( $source ) || array( 'configuration_generation' ) !== array_keys( $source ) || self::positive_int( $source['configuration_generation'] ) !== $session['row']['source_configuration_generation'] ) {
				return $this->abort( 'stale_absence', 'conflict' );
			}
			$folder = $this->folder_by_locator( $tables, $session['row']['source_id'], $command['locator'], true );
			if ( false === $folder ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			if ( null === $folder ) {
				return $this->abort( 'not_found', 'failed' );
			}
			if ( $folder['source_configuration_generation'] !== $session['row']['source_configuration_generation'] || ( null !== $folder['staged_scan_id'] && $folder['staged_scan_id'] > $session['row']['id'] ) || ( null !== $folder['last_listed_scan_id'] && $folder['last_listed_scan_id'] > $session['row']['id'] ) ) {
				return $this->abort( 'stale_absence', 'conflict' );
			}
			if ( 'vanished' === $folder['folder_state'] ) {
				if ( ! $this->rollback() ) {
					return self::failure( 'rollback_unconfirmed', 'unavailable' );
				}
				return self::success( $folder );
			}
			if ( $folder['revision'] >= self::MAX_COUNT ) {
				return $this->abort( 'conflict', 'conflict' );
			}
			$next                    = $folder;
			$next['folder_state']    = 'vanished';
			++$next['revision'];
			$next['updated_at']      = $timestamp;
			if ( ! $this->write( "UPDATE {$tables['folders']} SET folder_state = 'vanished', revision = %d, updated_at = %s WHERE id = %d AND revision = %d AND folder_state = %s", array( $next['revision'], $timestamp, $folder['id'], $folder['revision'], $folder['folder_state'] ) ) ) {
				return $this->abort( 'conflict', 'conflict' );
			}
			$this->commit();
			if ( $this->rollback_unconfirmed ) {
				return self::failure( 'rollback_unconfirmed', 'unavailable' );
			}
			return $this->folder_readback( $tables, $next ) ? self::success( $next ) : self::failure( 'transient_failure', 'unavailable' );
		} catch ( Throwable $exception ) {
			return $this->abort( 'transient_failure', 'unavailable' );
		}
	}

	/**
	 * Validate one raw stage command and canonicalise its folders.
	 *
	 * @param array<array-key,mixed> $command Raw command fields.
	 * @return array{scan_ref:string,folders:array<int,array{locator:string,parent_locator:string|null,change_tag:string|null,mount_kind:string|null}>}|null
	 */
	private static function validate_stage( array $command ): ?array {
		if ( ! self::exact_keys( $command, array( 'scan_ref', 'folders' ) ) || ! self::valid_scan_ref( $command['scan_ref'] ) || ! is_array( $command['folders'] ) || self::MAX_FOLDERS < count( $command['folders'] ) ) {
			return null;
		}
		$folders = array();
		$seen    = array();
		foreach ( $command['folders'] as $folder ) {
			if ( ! is_array( $folder ) || ! self::exact_keys( $folder, array( 'locator', 'parent_locator', 'change_tag', 'mount_kind' ) ) || ! Free_Library_Local_Mount_Allowlist::valid_locator( $folder['locator'] ) || ( null !== $folder['parent_locator'] && ( ! is_string( $folder['parent_locator'] ) || ! Free_Library_Local_Mount_Allowlist::valid_locator( $folder['parent_locator'] ) || $folder['parent_locator'] === $folder['locator'] ) ) || ( null !== $folder['change_tag'] && ! self::valid_change_tag( $folder['change_tag'] ) ) || ( null !== $folder['mount_kind'] && ! self::valid_mount_kind( $folder['mount_kind'] ) ) ) {
				return null;
			}
			$fingerprint = hash( 'sha256', $folder['locator'] );
			if ( isset( $seen[ $fingerprint ] ) ) {
				return null;
			}
			$seen[ $fingerprint ] = true;
			$folders[]            = array(
				'locator'        => $folder['locator'],
				'parent_locator' => $folder['parent_locator'],
				'change_tag'     => $folder['change_tag'],
				'mount_kind'     => $folder['mount_kind'],
			);
		}
		return array(
			'scan_ref' => $command['scan_ref'],
			'folders'  => $folders,
		);
	}

	/**
	 * Upsert one staged folder without touching its promoted tag.
	 *
	 * @param array<string,string>   $tables Constructed canonical table mappings.
	 * @param array<array-key,mixed> $session Session record supplied by the owning operation.
	 * @param array<array-key,mixed> $folder Validated folder fields.
	 * @param string                 $timestamp Timestamp.
	 * @return array<string,mixed>|null
	 */
	private function stage_one( array $tables, array $session, array $folder, string $timestamp ): ?array {
		$locator_fingerprint = hash( 'sha256', $folder['locator'] );
		$staged_tag          = null === $folder['change_tag'] ? null : self::change_tag_fingerprint( $folder['change_tag'] );
		$row                 = $this->row( "SELECT id, source_id, source_configuration_generation, locator_ref, locator_fingerprint, parent_folder_id, folder_state, change_tag_fingerprint, staged_change_tag_fingerprint, staged_scan_id, mount_kind, contains_unreliable_mount, last_listed_scan_id, revision, created_at, updated_at FROM {$tables['folders']} WHERE source_id = %d AND locator_fingerprint = %s LIMIT 1 FOR UPDATE", array( $session['source_id'], $locator_fingerprint ) );
		if ( false === $row ) {
			return null;
		}
		if ( null === $row ) {
			if ( ! $this->write( "INSERT INTO {$tables['folders']} (source_id, source_configuration_generation, locator_ref, locator_fingerprint, parent_folder_id, folder_state, change_tag_fingerprint, staged_change_tag_fingerprint, staged_scan_id, mount_kind, contains_unreliable_mount, last_listed_scan_id, revision, created_at, updated_at) VALUES (%d, %d, %s, %s, NULL, 'present', NULL, NULLIF(%s, ''), %d, NULLIF(%s, ''), 0, %d, 1, %s, %s)", array( $session['source_id'], $session['source_configuration_generation'], $folder['locator'], $locator_fingerprint, null === $staged_tag ? '' : $staged_tag, $session['id'], null === $folder['mount_kind'] ? '' : $folder['mount_kind'], $session['id'], $timestamp, $timestamp ) ) ) {
				return null;
			}
			$row = $this->row( "SELECT id, source_id, source_configuration_generation, locator_ref, locator_fingerprint, parent_folder_id, folder_state, change_tag_fingerprint, staged_change_tag_fingerprint, staged_scan_id, mount_kind, contains_unreliable_mount, last_listed_scan_id, revision, created_at, updated_at FROM {$tables['folders']} WHERE source_id = %d AND locator_fingerprint = %s LIMIT 1 FOR UPDATE", array( $session['source_id'], $locator_fingerprint ) );
			return is_array( $row ) ? self::normalize_folder( $row ) : null;
		}
		$current = self::normalize_folder( $row );
		if ( null === $current || $current['revision'] >= self::MAX_COUNT ) {
			return null;
		}
		$next_revision   = $current['revision'] + 1;
		$same_generation = $current['source_configuration_generation'] === $session['source_configuration_generation'];
		$was_vanished    = 'vanished' === $current['folder_state'];
		$mount_argument  = null === $folder['mount_kind'] ? '' : $folder['mount_kind'];
		if ( $same_generation && ! $was_vanished ) {
			// Within one generation a present folder's mount observation may set
			// mount_kind but never clear it.
			$sql  = "UPDATE {$tables['folders']} SET source_configuration_generation = %d, locator_ref = %s, folder_state = 'present', staged_change_tag_fingerprint = NULLIF(%s, ''), staged_scan_id = %d, mount_kind = COALESCE(NULLIF(%s, ''), mount_kind), last_listed_scan_id = %d, revision = %d, updated_at = %s WHERE id = %d AND revision = %d";
			$args = array( $session['source_configuration_generation'], $folder['locator'], null === $staged_tag ? '' : $staged_tag, $session['id'], $mount_argument, $session['id'], $next_revision, $timestamp, $current['id'], $current['revision'] );
		} elseif ( $same_generation ) {
			// A vanished folder that returns is a new resource for pruning: it takes
			// its mount kind from the returning observation and drops its old promoted tag.
			$sql  = "UPDATE {$tables['folders']} SET source_configuration_generation = %d, locator_ref = %s, folder_state = 'present', change_tag_fingerprint = NULL, staged_change_tag_fingerprint = NULLIF(%s, ''), staged_scan_id = %d, mount_kind = NULLIF(%s, ''), last_listed_scan_id = %d, revision = %d, updated_at = %s WHERE id = %d AND revision = %d";
			$args = array( $session['source_configuration_generation'], $folder['locator'], null === $staged_tag ? '' : $staged_tag, $session['id'], $mount_argument, $session['id'], $next_revision, $timestamp, $current['id'], $current['revision'] );
		} else {
			// A new source generation resets the promoted tag and mount baseline.
			$sql  = "UPDATE {$tables['folders']} SET source_configuration_generation = %d, locator_ref = %s, folder_state = 'present', change_tag_fingerprint = NULL, staged_change_tag_fingerprint = NULLIF(%s, ''), staged_scan_id = %d, mount_kind = NULLIF(%s, ''), last_listed_scan_id = %d, revision = %d, updated_at = %s WHERE id = %d AND revision = %d";
			$args = array( $session['source_configuration_generation'], $folder['locator'], null === $staged_tag ? '' : $staged_tag, $session['id'], $mount_argument, $session['id'], $next_revision, $timestamp, $current['id'], $current['revision'] );
		}
		if ( ! $this->write( $sql, $args ) ) {
			return null;
		}
		if ( ! $same_generation || $was_vanished ) {
			$current['change_tag_fingerprint'] = null;
			$current['mount_kind']             = $folder['mount_kind'];
		} elseif ( null !== $folder['mount_kind'] ) {
			$current['mount_kind'] = $folder['mount_kind'];
		}
		$current['source_configuration_generation'] = $session['source_configuration_generation'];
		$current['locator_ref']                     = $folder['locator'];
		$current['folder_state']                    = 'present';
		$current['staged_change_tag_fingerprint']    = $staged_tag;
		$current['staged_scan_id']                   = $session['id'];
		$current['last_listed_scan_id']              = $session['id'];
		$current['revision']                        = $next_revision;
		$current['updated_at']                      = $timestamp;
		return $current;
	}

	/**
	 * Read back the staged page after commit.
	 *
	 * @param array<string,string>   $tables Constructed canonical table mappings.
	 * @param array<array-key,mixed> $session Session record supplied by the owning operation.
	 * @param array<int,array<string,mixed>> $expected Expected staged rows.
	 */
	private function stage_readback( array $tables, array $session, array $expected ): bool {
		foreach ( $expected as $item ) {
			$folder = $this->folder_by_locator( $tables, $session['source_id'], $item['locator'], false );
			if ( ! is_array( $folder ) || $folder['id'] !== $item['id'] || $folder['revision'] !== $item['revision'] || $folder['staged_change_tag_fingerprint'] !== $item['staged_tag'] || $folder['staged_scan_id'] !== $session['id'] || $folder['last_listed_scan_id'] !== $session['id'] || 'present' !== $folder['folder_state'] || $folder['parent_folder_id'] !== $item['parent_id'] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Set the unreliable-mount fence on a staged mount and every ancestor.
	 *
	 * Setting is safe at any time: an over-marked folder is only listed more
	 * often. Clearing is left to promote(), which recomputes after a completed
	 * scan, so a failed scan can never un-fence a folder that now holds a mount.
	 *
	 * @param array<string,string> $tables Constructed canonical table mappings.
	 * @param int                  $folder_id Staged folder identity.
	 * @param string               $timestamp Timestamp.
	 */
	private function fence_ancestors( array $tables, int $folder_id, string $timestamp ): bool {
		$id   = $folder_id;
		$seen = array();
		while ( null !== $id && ! isset( $seen[ $id ] ) ) {
			$seen[ $id ] = true;
			$flag        = $this->row( "SELECT contains_unreliable_mount FROM {$tables['folders']} WHERE id = %d LIMIT 1", array( $id ) );
			if ( false === $flag || ( is_array( $flag ) && ! array_key_exists( 'contains_unreliable_mount', $flag ) ) ) {
				return false;
			}
			if ( ! is_array( $flag ) || 1 !== (int) $flag['contains_unreliable_mount'] ) {
				if ( ! $this->write( "UPDATE {$tables['folders']} SET contains_unreliable_mount = 1, revision = revision + 1, updated_at = %s WHERE id = %d", array( $timestamp, $id ) ) ) {
					return false;
				}
			}
			$parent = $this->row( "SELECT parent_folder_id FROM {$tables['folders']} WHERE id = %d LIMIT 1", array( $id ) );
			if ( false === $parent || ( is_array( $parent ) && ! array_key_exists( 'parent_folder_id', $parent ) ) ) {
				return false;
			}
			$id = ! is_array( $parent ) || null === $parent['parent_folder_id'] ? null : self::positive_int( $parent['parent_folder_id'] );
			if ( is_array( $parent ) && null !== $parent['parent_folder_id'] && null === $id ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Serialise stage, promote and mark_vanished on the source's own row.
	 *
	 * Every mutating folder transaction takes this lock before reading any
	 * folder row, so staging and promotion cannot interleave their reads and
	 * commits across different session-row locks.
	 *
	 * @param array<string,string> $tables Constructed canonical table mappings.
	 * @param int                  $source_id Source identity.
	 */
	private function lock_source( array $tables, int $source_id ): bool {
		$row = $this->row( "SELECT id FROM {$tables['sources']} WHERE id = %d LIMIT 1 FOR UPDATE", array( $source_id ) );
		return is_array( $row ) && array( 'id' ) === array_keys( $row ) && self::positive_int( $row['id'] ) === $source_id;
	}

	/**
	 * Recompute the unreliable-mount fence for the promoted generation.
	 *
	 * A folder is fenced when it or any present descendant carries a shared,
	 * group or external mount. Setting a fence is always safe; clearing one
	 * requires the promoted completed scan's own listing or a vanished folder,
	 * so an unfinished scan's observation or a retry of an older scan cannot
	 * remove a fence. Rows of other generations are left untouched.
	 *
	 * @param array<string,string> $tables Constructed canonical table mappings.
	 * @param int                  $source_id Source identity.
	 * @param int                  $generation Promoted scan's configuration generation.
	 * @param int                  $scan_id Promoted scan identity.
	 * @param string               $timestamp Timestamp.
	 */
	private function recompute_unreliable_mounts( array $tables, int $source_id, int $generation, int $scan_id, string $timestamp ): bool {
		$rows = $this->rows( "SELECT id, parent_folder_id, mount_kind, contains_unreliable_mount, folder_state, last_listed_scan_id FROM {$tables['folders']} WHERE source_id = %d AND source_configuration_generation = %d AND ( mount_kind IS NOT NULL OR contains_unreliable_mount = 1 OR folder_state = 'vanished' ) ORDER BY id ASC", array( $source_id, $generation ) );
		if ( null === $rows ) {
			return false;
		}
		$affected   = array();
		$unreliable = array();
		foreach ( $rows as $row ) {
			if ( ! self::exact_keys( $row, array( 'id', 'parent_folder_id', 'mount_kind', 'contains_unreliable_mount', 'folder_state', 'last_listed_scan_id' ) ) || null === self::positive_int( $row['id'] ) || ( null !== $row['parent_folder_id'] && null === self::positive_int( $row['parent_folder_id'] ) ) || ( null !== $row['mount_kind'] && ! self::valid_mount_kind( $row['mount_kind'] ) ) || null === self::binary_int( $row['contains_unreliable_mount'] ) || ! in_array( $row['folder_state'], array( 'present', 'vanished' ), true ) || ( null !== $row['last_listed_scan_id'] && null === self::positive_int( $row['last_listed_scan_id'] ) ) ) {
				return false;
			}
			$id            = self::positive_int( $row['id'] );
			$is_unreliable = null !== $row['mount_kind'] && 'vanished' !== $row['folder_state'] && self::unreliable_mount( $row['mount_kind'] );
			$seen          = array();
			while ( null !== $id && ! isset( $seen[ $id ] ) ) {
				$seen[ $id ]     = true;
				$affected[ $id ] = true;
				if ( $is_unreliable ) {
					$unreliable[ $id ] = true;
				}
				$parent = $this->row( "SELECT parent_folder_id FROM {$tables['folders']} WHERE id = %d LIMIT 1", array( $id ) );
				if ( false === $parent || ( is_array( $parent ) && ! array_key_exists( 'parent_folder_id', $parent ) ) ) {
					return false;
				}
				$id = null === $parent || null === $parent['parent_folder_id'] ? null : self::positive_int( $parent['parent_folder_id'] );
				if ( is_array( $parent ) && null === $id && null !== $parent['parent_folder_id'] ) {
					return false;
				}
			}
		}
		foreach ( array_keys( $affected ) as $id ) {
			$current = $this->row( "SELECT contains_unreliable_mount, folder_state, last_listed_scan_id, source_configuration_generation FROM {$tables['folders']} WHERE id = %d LIMIT 1", array( $id ) );
			if ( false === $current ) {
				return false;
			}
			if ( ! is_array( $current ) || array( 'contains_unreliable_mount', 'folder_state', 'last_listed_scan_id', 'source_configuration_generation' ) !== array_keys( $current ) || ! in_array( $current['folder_state'], array( 'present', 'vanished' ), true ) || ( null !== $current['last_listed_scan_id'] && null === self::positive_int( $current['last_listed_scan_id'] ) ) ) {
				return false;
			}
			if ( self::positive_int( $current['source_configuration_generation'] ) !== $generation ) {
				continue;
			}
			$flag = self::binary_int( $current['contains_unreliable_mount'] );
			if ( null === $flag ) {
				return false;
			}
			$target = isset( $unreliable[ $id ] ) ? 1 : 0;
			if ( $flag === $target ) {
				continue;
			}
			if ( 0 === $target ) {
				// Clearing needs the promoted scan's own listing or a vanished folder.
				$listed    = null === $current['last_listed_scan_id'] ? null : self::positive_int( $current['last_listed_scan_id'] );
				$justified = 'vanished' === $current['folder_state'] || $listed === $scan_id;
				if ( ! $justified ) {
					continue;
				}
			}
			if ( ! $this->write( "UPDATE {$tables['folders']} SET contains_unreliable_mount = %d, revision = revision + 1, updated_at = %s WHERE id = %d", array( $target, $timestamp, $id ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Read and normalize one folder by source and locator.
	 *
	 * @param array<string,string> $tables Constructed canonical table mappings.
	 * @param int                  $source_id Source identity.
	 * @param string               $locator Source locator.
	 * @param bool                 $for_update Whether to take the transaction row lock.
	 * @return array<string,mixed>|false|null Normalized folder, false on read failure, null when absent.
	 */
	private function folder_by_locator( array $tables, int $source_id, string $locator, bool $for_update ) {
		$row = $this->row( "SELECT id, source_id, source_configuration_generation, locator_ref, locator_fingerprint, parent_folder_id, folder_state, change_tag_fingerprint, staged_change_tag_fingerprint, staged_scan_id, mount_kind, contains_unreliable_mount, last_listed_scan_id, revision, created_at, updated_at FROM {$tables['folders']} WHERE source_id = %d AND locator_fingerprint = %s LIMIT 1" . ( $for_update ? ' FOR UPDATE' : '' ), array( $source_id, hash( 'sha256', $locator ) ) );
		if ( false === $row ) {
			return false;
		}
		return null === $row ? null : self::normalize_folder( $row );
	}

	/**
	 * Read and normalize one exact folder after commit.
	 *
	 * @param array<string,string>   $tables Constructed canonical table mappings.
	 * @param array<array-key,mixed> $expected Expected folder fields.
	 */
	private function folder_readback( array $tables, array $expected ): bool {
		$row = $this->row( "SELECT id, source_id, source_configuration_generation, locator_ref, locator_fingerprint, parent_folder_id, folder_state, change_tag_fingerprint, staged_change_tag_fingerprint, staged_scan_id, mount_kind, contains_unreliable_mount, last_listed_scan_id, revision, created_at, updated_at FROM {$tables['folders']} WHERE id = %d LIMIT 1", array( $expected['id'] ) );
		$current = is_array( $row ) ? self::normalize_folder( $row ) : null;
		return null !== $current && $current === $expected;
	}

	/**
	 * Validate raw folder cells and construct the normalized record.
	 *
	 * @param mixed $row Raw database-port observation.
	 * @return array<string,mixed>|null
	 */
	private static function normalize_folder( $row ): ?array {
		$keys = array( 'id', 'source_id', 'source_configuration_generation', 'locator_ref', 'locator_fingerprint', 'parent_folder_id', 'folder_state', 'change_tag_fingerprint', 'staged_change_tag_fingerprint', 'staged_scan_id', 'mount_kind', 'contains_unreliable_mount', 'last_listed_scan_id', 'revision', 'created_at', 'updated_at' );
		if ( ! is_array( $row ) || array_keys( $row ) !== $keys ) {
			return null;
		}
		$id            = self::positive_int( $row['id'] );
		$source_id     = self::positive_int( $row['source_id'] );
		$generation    = self::positive_int( $row['source_configuration_generation'] );
		$parent        = null === $row['parent_folder_id'] ? null : self::positive_int( $row['parent_folder_id'] );
		$staged_scan   = null === $row['staged_scan_id'] ? null : self::positive_int( $row['staged_scan_id'] );
		$listed_scan   = null === $row['last_listed_scan_id'] ? null : self::positive_int( $row['last_listed_scan_id'] );
		$revision      = self::positive_int( $row['revision'] );
		$unreliable    = self::binary_int( $row['contains_unreliable_mount'] );
		if ( null === $id || null === $source_id || null === $generation || ! Free_Library_Local_Mount_Allowlist::valid_locator( $row['locator_ref'] ) || ! self::valid_fingerprint( $row['locator_fingerprint'] ) || ! hash_equals( hash( 'sha256', $row['locator_ref'] ), $row['locator_fingerprint'] ) || ( null !== $row['parent_folder_id'] && null === $parent ) || $parent === $id || ! in_array( $row['folder_state'], array( 'present', 'vanished' ), true ) || ! self::valid_nullable_fingerprint( $row['change_tag_fingerprint'] ) || ! self::valid_nullable_fingerprint( $row['staged_change_tag_fingerprint'] ) || ( null !== $row['staged_scan_id'] && null === $staged_scan ) || ( null !== $row['last_listed_scan_id'] && null === $listed_scan ) || ( null !== $row['mount_kind'] && ! self::valid_mount_kind( $row['mount_kind'] ) ) || null === $unreliable || null === $revision || ! self::valid_timestamp( $row['created_at'] ) || ! self::valid_timestamp( $row['updated_at'] ) ) {
			return null;
		}
		return array(
			'id'                              => $id,
			'source_id'                       => $source_id,
			'source_configuration_generation' => $generation,
			'locator_ref'                     => $row['locator_ref'],
			'locator_fingerprint'             => $row['locator_fingerprint'],
			'parent_folder_id'                => $parent,
			'folder_state'                    => $row['folder_state'],
			'change_tag_fingerprint'          => $row['change_tag_fingerprint'],
			'staged_change_tag_fingerprint'   => $row['staged_change_tag_fingerprint'],
			'staged_scan_id'                  => $staged_scan,
			'mount_kind'                      => $row['mount_kind'],
			'contains_unreliable_mount'       => $unreliable,
			'last_listed_scan_id'             => $listed_scan,
			'revision'                        => $revision,
			'created_at'                      => $row['created_at'],
			'updated_at'                      => $row['updated_at'],
		);
	}

	/**
	 * Read and normalize the scan session that owns a folder operation.
	 *
	 * @param array<string,string> $tables Constructed canonical table mappings.
	 * @param string               $scan_ref Scan reference.
	 * @param bool                 $for_update Whether to take the transaction row lock.
	 * @return array{state:'accepted',row:array<string,mixed>}|array{state:'not_found'|'database_error'|'malformed'}
	 */
	private function read_session( array $tables, string $scan_ref, bool $for_update ): array {
		$row = $this->row( "SELECT id, scan_ref, source_id, source_configuration_generation, lifecycle_state, created_at, completed_at, active_source_id FROM {$tables['sessions']} WHERE scan_fingerprint = %s LIMIT 1" . ( $for_update ? ' FOR UPDATE' : '' ), array( hash( 'sha256', $scan_ref ) ) );
		if ( false === $row ) {
			return array( 'state' => 'database_error' );
		}
		if ( null === $row ) {
			return array( 'state' => 'not_found' );
		}
		$id         = self::positive_int( $row['id'] ?? null );
		$source     = self::positive_int( $row['source_id'] ?? null );
		$generation = self::positive_int( $row['source_configuration_generation'] ?? null );
		$active     = null === ( $row['active_source_id'] ?? null ) ? null : self::positive_int( $row['active_source_id'] );
		if ( ! self::exact_keys( $row, array( 'id', 'scan_ref', 'source_id', 'source_configuration_generation', 'lifecycle_state', 'created_at', 'completed_at', 'active_source_id' ) ) || null === $id || $row['scan_ref'] !== $scan_ref || null === $source || null === $generation || ! in_array( $row['lifecycle_state'], array( 'prepared', 'active', 'completed', 'failed' ), true ) || ! self::valid_timestamp( $row['created_at'] ) || ( null !== $row['completed_at'] && ! self::valid_timestamp( $row['completed_at'] ) ) || ( in_array( $row['lifecycle_state'], array( 'completed', 'failed' ), true ) ) !== ( null !== $row['completed_at'] ) || ( null !== $row['active_source_id'] && null === $active ) || ( null !== $active && $active !== $source ) || ( 'active' !== $row['lifecycle_state'] && null !== $active ) ) {
			return array( 'state' => 'malformed' );
		}
		return array(
			'state' => 'accepted',
			'row'   => array(
				'id'                              => $id,
				'scan_ref'                        => $row['scan_ref'],
				'source_id'                       => $source,
				'source_configuration_generation' => $generation,
				'lifecycle_state'                 => $row['lifecycle_state'],
				'created_at'                      => $row['created_at'],
				'completed_at'                    => $row['completed_at'],
				'active_source_id'                => $active,
			),
		);
	}

	/**
	 * Derive the stored change-tag fingerprint.
	 *
	 * @param string $change_tag Observed change tag.
	 */
	private static function change_tag_fingerprint( string $change_tag ): string {
		return hash( 'sha256', self::CHANGE_TAG_DOMAIN . "\0" . $change_tag );
	}

	/**
	 * Whether a mount kind propagates changes unreliably.
	 *
	 * @param string $mount_kind Nextcloud mount type.
	 */
	private static function unreliable_mount( string $mount_kind ): bool {
		return in_array( $mount_kind, array( 'shared', 'group', 'external' ), true );
	}

	/**
	 * Validate the raw scan ref.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_scan_ref( $value ): bool {
		return is_string( $value ) && strlen( $value ) <= self::MAX_SCAN_REF_BYTES && 1 === preg_match( '/^scan_v1_[A-Za-z0-9_-]{8,183}$/D', $value );
	}

	/**
	 * Validate the raw change tag before it is hashed.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_change_tag( $value ): bool {
		return is_string( $value ) && '' !== $value && 1024 >= strlen( $value ) && false === strpos( $value, "\0" ) && ( function_exists( 'mb_check_encoding' ) ? mb_check_encoding( $value, 'UTF-8' ) : 1 === preg_match( '//u', $value ) );
	}

	/**
	 * Validate the raw Nextcloud mount type token.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_mount_kind( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-z][a-z0-9_-]{0,23}$/D', $value );
	}

	/**
	 * Validate the raw fingerprint.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_fingerprint( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $value );
	}

	/**
	 * Validate a nullable fingerprint.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_nullable_fingerprint( $value ): bool {
		return null === $value || self::valid_fingerprint( $value );
	}

	/**
	 * Validate a positive native or short decimal-text identity.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_positive_input( $value ): bool {
		return null !== self::positive_int( $value ) && self::positive_int( $value ) <= self::MAX_COUNT;
	}

	/**
	 * Convert a positive native or short decimal-text identity.
	 *
	 * @param mixed $value Raw database or command value.
	 */
	private static function positive_int( $value ): ?int {
		if ( is_int( $value ) && $value > 0 ) {
			return $value;
		}
		return is_string( $value ) && 1 === preg_match( '/^[1-9][0-9]*$/D', $value ) && strlen( $value ) < 17 ? (int) $value : null;
	}

	/**
	 * Convert a binary database cell.
	 *
	 * @param mixed $value Raw database value.
	 */
	private static function binary_int( $value ): ?int {
		if ( is_int( $value ) && ( 0 === $value || 1 === $value ) ) {
			return $value;
		}
		return is_string( $value ) && ( '0' === $value || '1' === $value ) ? (int) $value : null;
	}

	/**
	 * Validate the stored UTC timestamp spelling.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_timestamp( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $value );
	}

	/**
	 * Compare key sets independently of their input order.
	 *
	 * @param array<array-key,mixed>  $value Raw value to validate.
	 * @param array<array-key,string> $expected Expected keys.
	 */
	private static function exact_keys( array $value, array $expected ): bool {
		$keys = array_keys( $value );
		sort( $keys, SORT_STRING );
		sort( $expected, SORT_STRING );
		return $keys === $expected;
	}

	/**
	 * Construct the canonical source-folder table mappings.
	 *
	 * @return array<string,string>|null
	 */
	private function tables(): ?array {
		return 1 === preg_match( '/^[A-Za-z0-9_]+$/D', $this->table_prefix ) ? array(
			'folders'  => $this->table_prefix . 'source_folders',
			'sessions' => $this->table_prefix . 'source_scan_sessions',
			'sources'  => $this->table_prefix . 'catalogue_sources',
		) : null;
	}

	/**
	 * Admit the raw verifier report or return the finite readiness refusal.
	 *
	 * @return array<string,mixed>|null
	 */
	private function schema_ready(): ?array {
		try {
			$report = null === $this->schema_verifier ? null : ( is_callable( $this->schema_verifier ) ? call_user_func( $this->schema_verifier ) : $this->schema_verifier->verify() );
		} catch ( Throwable $exception ) {
			$report = null;
		}
		return is_array( $report ) && true === ( $report['verified'] ?? null ) && 'verify' === ( $report['phase'] ?? null ) && self::SOURCE_SCHEMA_VERSION === ( $report['schema_version'] ?? null ) && self::SOURCE_SCHEMA_VERSION === ( $report['target_schema_version'] ?? null ) && 'verified' === ( $report['status'] ?? null ) && 'verified' === ( $report['phase_state'] ?? null ) && 'ready' === ( $report['schema_state'] ?? null ) && 'valid' === ( $report['marker_state'] ?? null ) && 'ready' === ( $report['marker_status'] ?? null ) && self::SOURCE_SCHEMA_VERSION === ( $report['marker_schema_version'] ?? null ) && array() === ( $report['writes']['tables'] ?? null ) && array() === ( $report['writes']['options'] ?? null ) && array() === ( $report['errors'] ?? null ) ? null : self::failure( 'not_ready', 'unavailable' );
	}

	/**
	 * Start an owned transaction only after idle-session admission.
	 */
	private function begin_transaction(): bool {
		if ( $this->rollback_unconfirmed ) {
			return false;
		}
		if ( ! method_exists( $this->wpdb, 'suppress_errors' ) ) {
			return false;
		}
		if ( false !== Free_Library_Transaction_State::is_active( $this->wpdb ) ) {
			return false;
		}
		try {
			$this->clear_error();
			$started = $this->wpdb->query( 'START TRANSACTION' );
		} catch ( Throwable $exception ) {
			return false;
		}
		$this->in_transaction = false !== $started && ! $this->has_error();
		return $this->in_transaction;
	}

	/**
	 * Request commit and retain the existing uncertainty handling.
	 *
	 * @phpstan-impure
	 */
	private function commit(): bool {
		try {
			$this->clear_error();
			$result = $this->wpdb->query( 'COMMIT AND NO CHAIN NO RELEASE' );
		} catch ( Throwable $exception ) {
			$result = false;
		}
		if ( false === $result || $this->has_error() ) {
			$this->rollback();
			$this->in_transaction = false;
			return false;
		}
		$this->in_transaction = false;
		return true;
	}

	/**
	 * Request rollback while leaving explicit rereads authoritative.
	 *
	 * @phpstan-impure
	 */
	private function rollback(): bool {
		if ( ! $this->in_transaction ) {
			return true;
		}
		$result = false;
		try {
			$this->clear_error();
			$result = $this->wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
		} catch ( Throwable $exception ) {
			$this->in_transaction        = false;
			$this->rollback_unconfirmed = true;
			return false;
		}
		$this->in_transaction = false;
		if ( false === $result || $this->has_error() ) {
			$this->rollback_unconfirmed = true;
			return false;
		}
		return true;
	}

	/**
	 * Roll back and build a failure, reporting an unconfirmed rollback distinctly.
	 *
	 * @param string $reason Primary failure reason.
	 * @param string $state Primary result state.
	 * @return array<string,mixed>
	 */
	private function abort( string $reason, string $state = 'failed' ): array {
		if ( $this->rollback_unconfirmed || ! $this->rollback() ) {
			return self::failure( 'rollback_unconfirmed', 'unavailable' );
		}
		return self::failure( $reason, $state );
	}

	/**
	 * Prepare and execute one write using raw database-port results.
	 *
	 * @param string                $sql Sql.
	 * @param array<array-key,mixed> $args Raw bound SQL argument cells.
	 */
	private function write( string $sql, array $args ): bool {
		if ( $this->rollback_unconfirmed ) {
			return false;
		}
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- SQL is assembled from fixed text and validated table names; all data values are bound.
			$query = $this->wpdb->prepare( $sql, $args );
			if ( ! is_string( $query ) || '' === $query ) {
				return false;
			}
			$this->clear_error();
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Query was prepared immediately above.
			$result = $this->wpdb->query( $query );
		} catch ( Throwable $exception ) {
			return false;
		}
		return false !== $result && 1 === (int) $result && ! $this->has_error();
	}

	/**
	 * Admit only an outer array row or the finite absence/failure sentinels.
	 *
	 * @param string                $sql Sql.
	 * @param array<array-key,mixed> $args Raw bound SQL argument cells.
	 * @return RawRecord|null|false
	 */
	private function row( string $sql, array $args ) {
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- SQL is assembled from fixed text and validated table names; all data values are bound.
			$query = $this->wpdb->prepare( $sql, $args );
			if ( ! is_string( $query ) || '' === $query ) {
				return false;
			}
			$this->clear_error();
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Query was prepared immediately above.
			$row = $this->wpdb->get_row( $query, defined( 'ARRAY_A' ) ? ARRAY_A : 'ARRAY_A' );
		} catch ( Throwable $exception ) {
			return false;
		}
		return $this->has_error() ? false : ( null === $row || false === $row ? null : ( is_array( $row ) ? $row : false ) );
	}

	/**
	 * Admit only outer array rows or a finite failure sentinel.
	 *
	 * @param string                $sql Sql.
	 * @param array<array-key,mixed> $args Raw bound SQL argument cells.
	 * @return array<int,RawRecord>|null
	 */
	private function rows( string $sql, array $args ): ?array {
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- SQL is assembled from fixed text and validated table names; all data values are bound.
			$query = $this->wpdb->prepare( $sql, $args );
			if ( ! is_string( $query ) || '' === $query ) {
				return null;
			}
			$this->clear_error();
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Query was prepared immediately above.
			$rows = $this->wpdb->get_results( $query, defined( 'ARRAY_A' ) ? ARRAY_A : 'ARRAY_A' );
		} catch ( Throwable $exception ) {
			return null;
		}
		if ( $this->has_error() || ! is_array( $rows ) ) {
			return null;
		}
		$normalized = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				return null;
			}
			$normalized[] = $row;
		}
		return $normalized;
	}

	/**
	 * Clear the optional database-port error cell.
	 */
	private function clear_error(): void {
		if ( property_exists( $this->wpdb, 'last_error' ) ) {
			$this->wpdb->last_error = '';
		}
	}

	/**
	 * Inspect the optional raw database-port error cell.
	 */
	private function has_error(): bool {
		return property_exists( $this->wpdb, 'last_error' ) && '' !== (string) $this->wpdb->last_error;
	}

	/**
	 * Admit a raw clock result as a UTC SQL timestamp.
	 */
	private function now(): ?string {
		try {
			$timestamp = call_user_func( $this->clock );
		} catch ( Throwable $exception ) {
			return null;
		}
		return self::valid_timestamp( $timestamp ) ? $timestamp : null;
	}

	/**
	 * Construct the staged-page success envelope.
	 *
	 * @param int $count Staged folder count.
	 * @return array<string,mixed>
	 */
	private static function staged( int $count ): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => 'ok',
			'staged_count'   => $count,
			'reason_code'    => 'accepted',
		);
	}

	/**
	 * Construct the promoted-scan success envelope.
	 *
	 * @param int $count Promoted folder count.
	 * @return array<string,mixed>
	 */
	private static function promoted( int $count ): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => 'ok',
			'promoted_count' => $count,
			'reason_code'    => 'accepted',
		);
	}

	/**
	 * Wrap one folder descriptor in the constructed success envelope.
	 *
	 * @param array<string,mixed> $folder Normalized folder.
	 * @return array<string,mixed>
	 */
	private static function success( array $folder ): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => 'ok',
			'folder'         => $folder,
			'reason_code'    => 'accepted',
		);
	}

	/**
	 * Construct a bounded failure envelope without a folder payload.
	 *
	 * @param string $reason Reason.
	 * @param string $state State.
	 * @return array<string,mixed>
	 */
	private static function failure( string $reason, string $state = 'failed' ): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => in_array( $state, array( 'failed', 'unavailable', 'conflict' ), true ) ? $state : 'failed',
			'folder'         => null,
			'reason_code'    => in_array( $reason, array( 'invalid_request', 'not_ready', 'not_found', 'scan_not_active', 'scan_not_completed', 'stale_absence', 'parent_not_found', 'invalid_parent', 'conflict', 'transient_failure', 'rollback_unconfirmed', 'malformed_state' ), true ) ? $reason : 'transient_failure',
		);
	}
}
