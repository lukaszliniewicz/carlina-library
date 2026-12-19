<?php // phpcs:ignore WordPress.Files.FileName.NotHyphenatedLowercase -- Fixed behavioral fixture filename.
/**
 * Behavioral source-revision fixture using the actual owner and transaction probe.
 *
 * SQL rows use native string/NULL cells. Only the declared business statements
 * are accepted; transaction snapshots restore row state without deleting files.
 *
 * @package FreeLibrary
 */

declare(strict_types=1);

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound,Universal.Files.SeparateFunctionsFromOO.Mixed -- One standalone process owns the finite WordPress ports and SQL harness.

$GLOBALS['fl_revision_options'] = array();

$fl_revision_root = sys_get_temp_dir() . '/fl-source-owner-' . bin2hex( random_bytes( 8 ) );
define( 'ABSPATH', $fl_revision_root . '/public/' );
define( 'FREE_LIBRARY_PRIVATE_MEDIA_DIR', $fl_revision_root . '/private' );
define( 'FREE_LIBRARY_PLUGIN_DIR', dirname( __DIR__ ) . '/free-library/' );

/** Minimal WordPress error value. */
class WP_Error {
	/**
	 * Finite code.
	 *
	 * @var string Finite code.
	 */
	private $code;
	/**
	 * Finite message.
	 *
	 * @var string Finite message.
	 */
	private $message;
	/**
	 * Error data.
	 *
	 * @var array Error data.
	 */
	private $data;
	/** Construct an error.
	 *
	 * @param string $code Code.
	 * @param string $message Message.
	 * @param array  $data Data.
	 */
	public function __construct( $code = '', $message = '', $data = array() ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}
	/**
	 * Provide the synthetic WordPress or native-port value.
	 *
	 * @return string Code.
	 */
	public function get_error_code() {
		return $this->code;
	}
	/**
	 * Provide the synthetic WordPress or native-port value.
	 *
	 * @return string Message.
	 */
	public function get_error_message() {
		return $this->message;
	}
	/**
	 * Provide the synthetic WordPress or native-port value.
	 *
	 * @return array Data.
	 */
	public function get_error_data() {
		return $this->data;
	}
}

/**
 * Provide the synthetic WordPress or native-port value.
 *
 * @param mixed $value Candidate.
 * @return bool Error identity.
 */
function is_wp_error( $value ) {
	return $value instanceof WP_Error;
}
/**
 * Provide the synthetic WordPress or native-port value.
 *
 * @param string $value Text.
 * @return string Text.
 */
function __( $value ) {
	return $value;
}
/**
 * Provide the synthetic WordPress or native-port value.
 *
 * @param string $path Path.
 * @return string Normalized path.
 */
function trailingslashit( $path ) {
	return rtrim( $path, '/\\' ) . '/';
}
/**
 * Provide the synthetic WordPress or native-port value.
 *
 * @param string $path Path.
 * @return string Normalized path.
 */
function wp_normalize_path( $path ) {
	return str_replace( '\\', '/', $path );
}
/**
 * Provide the synthetic WordPress or native-port value.
 *
 * @param mixed $value Value.
 * @return mixed Value.
 */
function wp_unslash( $value ) {
	return $value;
}
/**
 * Provide the synthetic WordPress or native-port value.
 *
 * @param string $path Directory.
 * @return bool Created.
 */
function wp_mkdir_p( $path ) {
	return is_dir( $path ) || mkdir( $path, 0700, true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Standalone WordPress directory compatibility port.
}
/**
 * Provide the synthetic WordPress or native-port value.
 *
 * @param string $name Name.
 * @return string Sanitized name.
 */
function sanitize_file_name( $name ) {
	return preg_replace( '/[^a-zA-Z0-9._-]/', '-', $name );
}
/**
 * Provide the synthetic WordPress or native-port value.
 *
 * @param string $value Text.
 * @return string Sanitized text.
 */
function sanitize_text_field( $value ) {
	return trim( strip_tags( $value ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Minimal synthetic WordPress sanitization port.
}
/**
 * Provide the synthetic WordPress or native-port value.
 *
 * @param string $value Key.
 * @return string Key.
 */
function sanitize_key( $value ) {
	return preg_replace( '/[^a-z0-9_-]/', '', strtolower( $value ) );
}
/** Normalize a fixture language.
 *
 * @param string $value Language.
 * @param string $fallback Fallback.
 * @return string Normalized code.
 */
function free_library_normalize_language_code( $value, $fallback = 'und' ) {
	return preg_match( '/^[a-z]{2,8}(?:-[A-Za-z0-9]{1,8})*$/D', $value ) ? $value : $fallback;
}
/** WordPress default flags intentionally preserve legacy fingerprint escaping.
 *
 * @param mixed $value Value.
 * @return string|false JSON.
 */
function wp_json_encode( $value ) {
	return json_encode( $value ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- This WordPress port must preserve default JSON flags.
}
/**
 * Provide the synthetic WordPress or native-port value.
 *
 * @param string $name Label.
 * @return string Temporary input.
 */
function wp_tempnam( $name = '' ) {
	unset( $name );
	++$GLOBALS['fl_revision_temporary_count'];
	return tempnam( $GLOBALS['fl_revision_root'], 'input-' );
}
/**
 * Provide the synthetic WordPress or native-port value.
 *
 * @param string $path Owned temporary path.
 */
function wp_delete_file( $path ) {
	unlink( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Delete only synthetic operation-created temporary files.
}
/**
 * Provide the synthetic WordPress or native-port value.
 *
 * @param string $type Type.
 * @return string Fixed time.
 */
function current_time( $type = 'mysql' ) {
	unset( $type );
	return '2026-10-31 10:00:00';
}
/**
 * Provide the synthetic WordPress or native-port value.
 *
 * @return int Ambient actor.
 */
function get_current_user_id() {
	return $GLOBALS['fl_revision_actor'];
}
/**
 * Provide the synthetic WordPress or native-port value.
 *
 * @param mixed $value Value.
 * @return int Absolute ID.
 */
function absint( $value ) {
	return abs( (int) $value );
}
/**
 * Provide the synthetic WordPress or native-port value.
 *
 * @return array Upload root.
 */
function wp_upload_dir() {
	return array(
		'basedir' => ABSPATH . 'uploads',
		'baseurl' => 'https://example.test/uploads',
		'error'   => false,
	);
}
/** Choose an unused synthetic filename.
 *
 * @param string $directory Directory.
 * @param string $filename Filename.
 * @return string Available filename.
 */
function wp_unique_filename( $directory, $filename ) {
	$info      = pathinfo( $filename );
	$candidate = $filename;
	$number    = 0;
	while ( file_exists( trailingslashit( $directory ) . $candidate ) ) {
		++$number;
		$candidate = $info['filename'] . '-' . $number . '.' . $info['extension'];
	}
	return $candidate;
}
/**
 * Provide the synthetic WordPress or native-port value.
 *
 * @param string $key Option.
 * @return string|false Stable synthetic option or absence.
 */
function get_option( $key ) {
	return $GLOBALS['fl_revision_options'][ $key ] ?? false;
}
/** Apply only the finite subtitle byte-ceiling filter.
 *
 * @param string $hook Filter.
 * @param mixed  $value Default.
 * @return mixed Effective value.
 */
function apply_filters( $hook, $value ) {
	return 'free_library_max_lms_source_subtitle_bytes' === $hook ? ( $GLOBALS['fl_revision_maximum'] ?? $value ) : $value;
}

/** Existing registry port. */
class Free_Library_Database {
	/**
	 * Provide the synthetic WordPress or native-port value.
	 *
	 * @return self Registry.
	 */
	public static function instance() {
		return new self();
	}
	/**
	 * Provide the synthetic WordPress or native-port value.
	 *
	 * @param string $name Table.
	 * @return string Registry name.
	 */
	public function get_table_name( $name ) {
		return 'wp_free_library_' . $name;
	}
}

/** Only the prepared authority boundary is substituted. */
final class Free_Library_LMS_Authoring_Adapter {
	/**
	 * Finite gateway decision.
	 *
	 * @var mixed Finite gateway decision.
	 */
	public static $decision;
	/**
	 * Exact calls.
	 *
	 * @var array Exact calls.
	 */
	public static $calls = array();
	/**
	 * Fixed race hook.
	 *
	 * @var Closure|null Fixed race hook.
	 */
	public static $hook;
	/** Return the exact prepared source authority decision.
	 *
	 * @param int    $id Prepared journal.
	 * @param string $key Revision key.
	 * @param int    $actor Explicit actor.
	 * @return mixed Decision.
	 */
	public static function authorize_source_subtitle_revision( $id, $key, $actor ) {
		self::$calls[] = array( $id, $key, $actor );
		if ( self::$hook ) {
			return ( self::$hook )( $GLOBALS['wpdb'] );
		}
		return self::$decision;
	}
}

/** Captured physical native driver; controls never pass through wpdb. */
final class FL_Revision_Native_Driver {
	/**
	 * Native error number.
	 *
	 * @var int Native error number.
	 */
	public $errno = 0;
	/**
	 * Native error.
	 *
	 * @var string Native error.
	 */
	public $error = '';
	/**
	 * Native affected rows.
	 *
	 * @var int Native affected rows.
	 */
	public $affected_rows = 0;
	/**
	 * Original database.
	 *
	 * @var FL_Revision_Owner_DB Original database.
	 */
	private $database;
	/**
	 * Provide the synthetic WordPress or native-port value.
	 *
	 * @param FL_Revision_Owner_DB $database Original database.
	 */
	public function __construct( $database ) {
		$this->database = $database;
	}
	/** Execute only native transaction controls.
	 *
	 * @param string $sql Control.
	 * @return bool Native acknowledgement.
	 */
	public function query( $sql ) {
		$db                  = $this->database;
		$db->controls[]      = $sql;
		$this->errno         = 0;
		$this->error         = '';
		$this->affected_rows = 0;
		if ( 'START TRANSACTION' === $sql ) {
			if ( 'start_false' === $db->fault ) {
				return false;
			}
			fl_revision_assert( ! $db->active, 'START must own an idle connection.' );
			$db->snapshot = array( $db->versions, $db->audits );
			$db->active   = true;
		} elseif ( 'COMMIT AND NO CHAIN NO RELEASE' === $sql ) {
			$db->active   = false;
			$db->snapshot = null;
			if ( 'commit_false' === $db->fault ) {
				return false;
			}
		} elseif ( 'ROLLBACK AND NO CHAIN NO RELEASE' === $sql ) {
			if ( null !== $db->snapshot ) {
				list( $db->versions, $db->audits ) = $db->snapshot;
			}
			$db->active   = false;
			$db->snapshot = null;
		} else {
			fl_revision_assert( false, 'Unrecognized native control.' );
		}
		return true;
	}
}

/** Strict synthetic wpdb port with native row/count/error semantics. */
final class FL_Revision_Owner_DB {
	/**
	 * Table prefix.
	 *
	 * @var string Table prefix.
	 */
	public $prefix = 'wp_';
	/**
	 * Options table.
	 *
	 * @var string Options table.
	 */
	public $options = 'wp_options';
	/**
	 * Physical driver.
	 *
	 * @var object Physical driver.
	 */
	public $dbh;
	/**
	 * Native diagnostic.
	 *
	 * @var string Native diagnostic.
	 */
	public $last_error = '';
	/**
	 * Native result.
	 *
	 * @var array Native result.
	 */
	public $last_result = array();
	/**
	 * Native inserted identity.
	 *
	 * @var int Native inserted identity.
	 */
	public $insert_id = 0;
	/**
	 * Transaction state.
	 *
	 * @var bool Transaction state.
	 */
	public $active = false;
	/**
	 * Error suppression.
	 *
	 * @var bool Error suppression.
	 */
	public $suppression = false;
	/**
	 * Transaction snapshot.
	 *
	 * @var array|null Transaction snapshot.
	 */
	public $snapshot;
	/**
	 * Persisted versions.
	 *
	 * @var array Persisted versions.
	 */
	public $versions = array();
	/**
	 * Persisted audits.
	 *
	 * @var array Persisted audits.
	 */
	public $audits = array();
	/**
	 * Native controls.
	 *
	 * @var array Native controls.
	 */
	public $controls = array();
	/**
	 * Business SQL.
	 *
	 * @var array Business SQL.
	 */
	public $business = array();
	/**
	 * Attempted writes.
	 *
	 * @var int Attempted writes.
	 */
	public $writes = 0;
	/**
	 * Nontransactional auto-increment allocation survives rollback.
	 *
	 * @var int Next native version identity.
	 */
	private $next_version_id = 201;
	/**
	 * Nontransactional audit identity allocation.
	 *
	 * @var int Next native audit identity.
	 */
	private $next_audit_id = 1;
	/**
	 * Finite injected fault.
	 *
	 * @var string Finite injected fault.
	 */
	public $fault = '';
	/**
	 * Driver diagnostic code for the idle savepoint probe.
	 *
	 * @var int Driver diagnostic code for the idle savepoint probe.
	 */
	private $diagnostic = 0;
	/** Construct a genuine bound driver method. */
	public function __construct() {
		$this->dbh = new FL_Revision_Native_Driver( $this );
	}
	/**
	 * Provide the synthetic WordPress or native-port value.
	 *
	 * @param bool $value Suppression.
	 * @return bool Prior suppression.
	 */
	public function suppress_errors( $value ) {
		$previous          = $this->suppression;
		$this->suppression = $value;
		return $previous;
	}
	/** Bind native SQL literals and identifiers.
	 *
	 * @param string $sql Fixed template.
	 * @param mixed  ...$arguments Values.
	 * @return string Prepared SQL.
	 */
	public function prepare( $sql, ...$arguments ) {
		foreach ( $arguments as $value ) {
			$sql = preg_replace_callback(
				'/%[ids]/',
				static function ( $placeholder_match ) use ( $value ) {
					if ( '%i' === $placeholder_match[0] ) {
						return '`' . str_replace( '`', '``', (string) $value ) . '`';
					}
					return '%d' === $placeholder_match[0] ? (string) (int) $value : "'" . addslashes( (string) $value ) . "'";
				},
				$sql,
				1
			);
		}
		return $sql;
	}
	/** Return the native idle-savepoint diagnostic only.
	 *
	 * @param string $sql Diagnostic statement.
	 * @param string $format Native requested format.
	 * @return array Diagnostic row.
	 */
	public function get_row( $sql, $format ) {
		fl_revision_assert( 'SHOW ERRORS LIMIT 1' === $sql && 'ARRAY_A' === $format && 1305 === $this->diagnostic, 'Only the real transaction probe diagnostic is admitted.' );
		return array(
			'Level'   => 'Error',
			'Code'    => '1305',
			'Message' => 'Savepoint does not exist',
		);
	}
	/** Publish a natural SELECT result.
	 *
	 * @param array $rows String/NULL rows.
	 * @return int Native row count.
	 */
	private function rows( $rows ) {
		$this->last_result = array_map( static fn( $row ) => (object) $row, $rows );
		return count( $rows );
	}
	/** Execute only the owner's recognized business SQL and real probe.
	 *
	 * @param string $sql Prepared statement.
	 * @return int|false Native count/failure.
	 */
	public function query( $sql ) {
		$this->last_error  = '';
		$this->last_result = array();
		$this->insert_id   = 0;
		if ( preg_match( '/^SAVEPOINT free_library_command_guard_[a-f0-9]{32}$/D', $sql ) ) {
			return 'state_unknown' === $this->fault ? false : 0;
		}
		if ( preg_match( '/^RELEASE SAVEPOINT free_library_command_guard_[a-f0-9]{32}$/D', $sql ) ) {
			$this->diagnostic = $this->active ? 0 : 1305;
			$this->last_error = $this->active ? '' : 'Savepoint does not exist';
			return $this->active ? 0 : false;
		}
		$this->business[] = $sql;
		if ( preg_match( '/^SELECT option_name,option_value FROM `wp_options` WHERE option_name IN \((.+)\) ORDER BY option_name LIMIT 12(?: FOR UPDATE)?$/D', $sql, $placeholder_matches ) ) {
			preg_match_all( '/\x27(free_library_[a-z_]+)\x27/', $placeholder_matches[1], $names );
			fl_revision_assert( implode( ',', $names[0] ) === $placeholder_matches[1], 'Option query admits only exact prepared names.' );
			$selected = array_intersect_key( $GLOBALS['fl_revision_options'], array_flip( $names[1] ) );
			ksort( $selected );
			$rows = array();
			foreach ( $selected as $name => $value ) {
				fl_revision_assert( is_string( $value ), 'Configured options use native string cells.' );
				$rows[] = array(
					'option_name'  => $name,
					'option_value' => $value,
				);
			}
			return $this->rows( $rows );
		}
		if ( preg_match( '/^SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE\(\) AND TABLE_NAME IN \(\x27wp_free_library_item_versions\x27,\x27wp_free_library_lms_subtitle_revisions\x27,\x27wp_options\x27\) ORDER BY BINARY TABLE_NAME LIMIT 4$/D', $sql ) ) {
			return $this->rows(
				array(
					array(
						'TABLE_NAME' => 'wp_free_library_item_versions',
						'ENGINE'     => 'InnoDB',
					),
					array(
						'TABLE_NAME' => 'wp_free_library_lms_subtitle_revisions',
						'ENGINE'     => 'InnoDB',
					),
					array(
						'TABLE_NAME' => 'wp_options',
						'ENGINE'     => 'options_engine' === $this->fault ? 'MyISAM' : 'InnoDB',
					),
				)
			);
		}
		if ( preg_match( '/^SELECT [a-z_,]+ FROM `wp_free_library_(item_versions|lms_subtitle_revisions)` LIMIT 0$/D', $sql ) ) {
			return 0;
		}
		if ( "SELECT INDEX_NAME,COLUMN_NAME,SEQ_IN_INDEX,NON_UNIQUE FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='wp_free_library_lms_subtitle_revisions' AND INDEX_NAME IN ('PRIMARY','revision_key') ORDER BY BINARY INDEX_NAME,SEQ_IN_INDEX LIMIT 3" === $sql ) {
			return $this->rows(
				array(
					array(
						'INDEX_NAME'   => 'PRIMARY',
						'COLUMN_NAME'  => 'id',
						'SEQ_IN_INDEX' => '1',
						'NON_UNIQUE'   => '0',
					),
					array(
						'INDEX_NAME'   => 'revision_key',
						'COLUMN_NAME'  => 'revision_key',
						'SEQ_IN_INDEX' => '1',
						'NON_UNIQUE'   => '0',
					),
				)
			);
		}
		if ( preg_match( '/^SELECT \* FROM `wp_free_library_item_versions` WHERE id=([1-9][0-9]*) LIMIT 2(?: FOR UPDATE)?$/D', $sql, $placeholder_matches ) ) {
			return $this->rows( isset( $this->versions[ $placeholder_matches[1] ] ) ? array( $this->versions[ $placeholder_matches[1] ] ) : array() );
		}
		if ( preg_match( '/^SELECT \* FROM `wp_free_library_lms_subtitle_revisions` WHERE revision_key=\x27([A-Za-z0-9:_-]+)\x27 LIMIT 2(?: FOR UPDATE)?$/D', $sql, $placeholder_matches ) ) {
			return $this->rows( isset( $this->audits[ $placeholder_matches[1] ] ) ? array( $this->audits[ $placeholder_matches[1] ] ) : array() );
		}
		if ( preg_match( '/^INSERT INTO `wp_free_library_(item_versions|lms_subtitle_revisions)` \((`[a-z_]+`(?:,`[a-z_]+`)*)\) VALUES \((.*)\)$/sD', $sql, $placeholder_matches ) ) {
			fl_revision_assert( $this->active, 'Business insert requires owned SQL.' );
			++$this->writes;
			preg_match_all( '/`([a-z_]+)`/', $placeholder_matches[2], $columns );
			preg_match_all( "/NULL|'(?:\\\\.|[^'\\\\])*'/s", $placeholder_matches[3], $values );
			fl_revision_assert( implode( ',', $values[0] ) === $placeholder_matches[3] && count( $columns[1] ) === count( $values[0] ), 'Insert literals must parse exactly.' );
			$cells    = array_map( static fn( $value ) => 'NULL' === $value ? null : stripslashes( substr( $value, 1, -1 ) ), $values[0] );
			$row      = array_combine( $columns[1], $cells );
			$is_audit = 'lms_subtitle_revisions' === $placeholder_matches[1];
			if ( $is_audit && 'audit_false' === $this->fault ) {
				$this->last_error = 'private native failure';
				return false;
			}
			$id  = $is_audit ? $this->next_audit_id++ : $this->next_version_id++;
			$row = array_merge( array( 'id' => (string) $id ), $row );
			if ( $is_audit ) {
				fl_revision_assert( ! isset( $this->audits[ $row['revision_key'] ] ), 'Unique revision key rejects a second insert.' );
				$this->audits[ $row['revision_key'] ] = $row;
			} else {
				$this->versions[ $id ] = $row;
			}
			$this->insert_id = $id;
			if ( ! $is_audit && 'principal_drift' === $this->fault ) {
				$GLOBALS['fl_revision_actor'] = 77;
			}
			if ( ! $is_audit && 'connection_drift' === $this->fault ) {
				$this->dbh = new FL_Revision_Native_Driver( $this );
			}
			return ! $is_audit && 'insert_misack' === $this->fault ? 0 : 1;
		}
		fl_revision_assert( false, 'Unrecognized business SQL.' );
		return false;
	}
}

/** Assert a behavior without printing private diagnostics.
 *
 * @param bool   $condition Expected truth.
 * @param string $message Local assertion label.
 */
function fl_revision_assert( $condition, $message ) {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- CLI-only assertion output.
		exit( 1 );
	}
}
/** Assert a finite error.
 *
 * @param mixed  $result Observed result.
 * @param int    $status Expected status.
 * @param string $code Expected code, optional.
 */
function fl_revision_error( $result, $status, $code = '' ) {
	fl_revision_assert( is_wp_error( $result ) && ( $result->get_error_data()['status'] ?? null ) === $status && ( '' === $code || $code === $result->get_error_code() ), 'Expected finite error: ' . $code );
	$encoded = wp_json_encode( array( $result->get_error_message(), $result->get_error_data() ) );
	fl_revision_assert( ! str_contains( $encoded, $GLOBALS['fl_revision_root'] ) && ! str_contains( $encoded, 'private native' ), 'Failure must not expose paths or native diagnostics.' );
}
/** Count managed copies and capture their exact bytes.
 *
 * @return array Byte census keyed by opaque local fixture path.
 */
function fl_revision_files() {
	$files = array();
	if ( is_dir( FREE_LIBRARY_PRIVATE_MEDIA_DIR ) ) {
		$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( FREE_LIBRARY_PRIVATE_MEDIA_DIR, FilesystemIterator::SKIP_DOTS ) );
		foreach ( $iterator as $file ) {
			if ( $file->isFile() && 'vtt' === $file->getExtension() ) {
				$files[ $file->getPathname() ] = file_get_contents( $file->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Inspect synthetic protected bytes.
			}
		}
	}
	ksort( $files );
	return $files;
}
/** Initialize one exact native predecessor and prepared decision.
 *
 * @param array $shape Existing predecessor overrides.
 * @return array Database, request, original row and original bytes census.
 */
function fl_revision_case( $shape = array() ) {
	$GLOBALS['fl_revision_actor']           = 51;
	$GLOBALS['fl_revision_temporary_count'] = 0;
	unset( $GLOBALS['fl_revision_maximum'] );
	$db              = new FL_Revision_Owner_DB();
	$GLOBALS['wpdb'] = $db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolated process binds its synthetic wpdb port.
	$storage         = new Free_Library_Local_Storage();
	$original        = "WEBVTT\n\n00:00:00.000 --> 00:00:01.000\nOriginal / źródło\n";
	$path            = $GLOBALS['fl_revision_root'] . '/original.vtt';
	file_put_contents( $path, $original ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Synthetic local input.
	$reference = $storage->upload_file(
		array(
			'name'     => 'original.vtt',
			'tmp_name' => $path,
			'type'     => 'text/vtt',
		),
		'fixture/predecessors',
		'original.vtt',
		'private'
	);
	fl_revision_assert( is_string( $reference ), 'Real LocalStorage must stage the predecessor.' );
	$row               = array_merge(
		array(
			'id'                  => '101',
			'item_id'             => '42',
			'author_id'           => '51',
			'file_type'           => 'text/vtt',
			'source_type'         => 'local_file',
			'source_value'        => $reference,
			'is_encrypted'        => '0',
			'original_filename'   => 'original.vtt',
			'is_primary'          => '1',
			'language_code'       => 'en',
			'variant_label'       => 'Original',
			'version_role'        => 'subtitle',
			'date_created'        => '2026-10-01 09:00:00',
			'timeline_group'      => 'original',
			'source_version_id'   => null,
			'source_metadata'     => '{"retained":"original","lms_upload_claim":{"course_id":9,"entity_type":"course","entity_id":9,"role":"subtitle","language_code":"en","timeline_group":"original","source_version_id":0}}',
			'readiness_status'    => 'ready',
			'playback_compatible' => '1',
			'provider_managed'    => '1',
			'source_hash'         => hash( 'sha256', $original ),
			'extra_native_column' => 'unchanged',
		),
		$shape
	);
	$db->versions[101] = $row;
	$input             = array(
		'item_id'                  => (int) $row['item_id'],
		'expected_version_id'      => 101,
		'expected_source_hash'     => $row['source_hash'],
		'canonical_language_code'  => 'en',
		'canonical_timeline_group' => 'original',
		'actor_user_id'            => 51,
		'actor_context'            => 'lms-course:9 source/źródło editor',
		'revision_key'             => 'lms-subtitle:course-9:revision-1001',
		'prepared_revision_id'     => 1001,
		'subtitle_bytes'           => "WEBVTT\n\n00:00:00.000 --> 00:00:01.000\nReplacement / źródło\n",
		'filename'                 => 'replacement.vtt',
		'mime_type'                => 'text/vtt',
	);
	Free_Library_LMS_Authoring_Adapter::$decision = array(
		'contract_version'     => 1,
		'decision'             => 'allow',
		'reason'               => 'prepared_source_authorized',
		'source'               => 'gateway',
		'prepared_revision_id' => 1001,
		'identity'             => array(
			'course_id'                 => 9,
			'track_id'                  => 7,
			'media_source_id'           => 8,
			'library_item_id'           => (int) $row['item_id'],
			'predecessor_version_id'    => 101,
			'expected_source_hash'      => $row['source_hash'],
			'source_language_code'      => 'en',
			'target_language_code'      => 'pl',
			'timeline_group'            => 'original',
			'expected_content_revision' => 4,
			'entity_type'               => 'course',
			'entity_id'                 => 9,
		),
	);
	Free_Library_LMS_Authoring_Adapter::$calls    = array();
	Free_Library_LMS_Authoring_Adapter::$hook     = null;
	return array( $db, $input, $row, fl_revision_files() );
}
/** Compute the exact pre-v2 request hash independently of runtime helper code.
 *
 * @param array  $input Request.
 * @param string $hash Canonical new hash.
 * @return string Legacy fingerprint.
 */
function fl_revision_fingerprint( $input, $hash ) {
	return hash(
		'sha256',
		wp_json_encode(
			array(
				'item_id'                  => $input['item_id'],
				'expected_version_id'      => $input['expected_version_id'],
				'expected_source_hash'     => $input['expected_source_hash'],
				'canonical_language_code'  => $input['canonical_language_code'],
				'canonical_timeline_group' => $input['canonical_timeline_group'],
				'actor_user_id'            => $input['actor_user_id'],
				'actor_context'            => $input['actor_context'],
				'new_source_hash'          => $hash,
			)
		)
	);
}
/** Remove only this isolated fixture root.
 *
 * @param string $path Owned root.
 */
function fl_revision_remove( $path ) {
	if ( is_dir( $path ) ) {
		foreach ( array_diff( scandir( $path ), array( '.', '..' ) ) as $name ) {
			fl_revision_remove( $path . '/' . $name );
		}
		rmdir( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Remove synthetic fixture directories.
	} else {
		unlink( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Remove only owned synthetic files.
	}
}

/** Assert the complete committed successor and audit contract for either archive posture.
 *
 * @param FL_Revision_Owner_DB $fl_revision_db Original database.
 * @param array                $fl_revision_input Exact request.
 * @param array                $fl_revision_predecessor Complete original row.
 * @param array                $fl_revision_before Original protected byte census.
 * @param mixed                $fl_revision_result Actual facade result.
 * @param string               $fl_revision_canonical Expected canonical bytes.
 * @return array Complete persisted audit.
 */
function fl_revision_assert_success( $fl_revision_db, $fl_revision_input, $fl_revision_predecessor, $fl_revision_before, $fl_revision_result, $fl_revision_canonical ) {
	fl_revision_assert( is_array( $fl_revision_result ), 'Primary, item-less and borrowed-source predecessors must succeed.' );
	fl_revision_assert( $fl_revision_predecessor === $fl_revision_db->versions[101], 'The complete predecessor row stays unchanged.' );
	fl_revision_assert( array_intersect_key( fl_revision_files(), $fl_revision_before ) === $fl_revision_before, 'Published predecessor bytes stay unchanged.' );
	$fl_revision_successor = $fl_revision_db->versions[201];
	fl_revision_assert( '0' === $fl_revision_successor['item_id'] && '0' === $fl_revision_successor['is_primary'] && null === $fl_revision_successor['source_version_id'] && 'ready' === $fl_revision_successor['readiness_status'] && '1' === $fl_revision_successor['provider_managed'], 'Successor is ready, managed, non-primary and item-less.' );
	$fl_revision_metadata = json_decode( $fl_revision_successor['source_metadata'], true );
	fl_revision_assert(
		array(
			'course_id'          => 9,
			'entity_type'        => 'course',
			'entity_id'          => 9,
			'role'               => 'subtitle',
			'language_code'      => 'en',
			'timeline_group'     => 'original',
			'source_version_id'  => 0,
			'expected_revision'  => 4,
			'claimed_by_user_id' => 51,
			'claimed_at_gmt'     => '2026-10-31 10:00:00',
		) === $fl_revision_metadata['lms_upload_claim'],
		'Successor claim is derived from prepared authority, including source rather than grant target language.'
	);
	fl_revision_assert( 101 === $fl_revision_metadata['lms_source_subtitle_revision']['predecessor_version_id'] && $fl_revision_metadata['lms_source_subtitle_revision']['predecessor_source_hash'] === $fl_revision_input['expected_source_hash'] && $fl_revision_metadata['lms_source_subtitle_revision']['revision_key'] === $fl_revision_input['revision_key'], 'Successor lineage preserves exact predecessor and revision identity.' );
	fl_revision_assert( file_get_contents( ( new Free_Library_Local_Storage() )->get_path( $fl_revision_successor['source_value'] ) ) === $fl_revision_canonical, 'Successor persisted bytes match canonical VTT.' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Verify synthetic protected bytes.
	fl_revision_assert( array( 'new_version_id', 'predecessor_version_id', 'old_source_hash', 'new_source_hash', 'language_code', 'timeline_group', 'revision_key', 'idempotent_replay' ) === array_keys( $fl_revision_result ) && 201 === $fl_revision_result['new_version_id'] && 101 === $fl_revision_result['predecessor_version_id'] && false === $fl_revision_result['idempotent_replay'], 'Exact eight-field receipt projects only approved fields.' );
	$fl_revision_audit = $fl_revision_db->audits[ $fl_revision_input['revision_key'] ];
	fl_revision_assert( array( 'id', 'item_id', 'predecessor_version_id', 'successor_version_id', 'expected_source_hash', 'new_source_hash', 'language_code', 'timeline_group', 'revision_key', 'request_hash', 'actor_user_id', 'actor_context', 'date_created' ) === array_keys( $fl_revision_audit ), 'Full native audit row is persisted.' );
	fl_revision_assert(
		array(
			'id'                     => '1',
			'item_id'                => (string) $fl_revision_input['item_id'],
			'predecessor_version_id' => '101',
			'successor_version_id'   => '201',
			'expected_source_hash'   => $fl_revision_input['expected_source_hash'],
			'new_source_hash'        => hash( 'sha256', $fl_revision_canonical ),
			'language_code'          => 'en',
			'timeline_group'         => 'original',
			'revision_key'           => $fl_revision_input['revision_key'],
			'request_hash'           => fl_revision_fingerprint( $fl_revision_input, hash( 'sha256', $fl_revision_canonical ) ),
			'actor_user_id'          => '51',
			'actor_context'          => $fl_revision_input['actor_context'],
			'date_created'           => '2026-10-31 10:00:00',
		) === $fl_revision_audit,
		'Every persisted audit field matches the exact prepared request and canonical bytes.'
	);
	fl_revision_assert( fl_revision_fingerprint( $fl_revision_input, $fl_revision_successor['source_hash'] ) === $fl_revision_audit['request_hash'] && str_contains( wp_json_encode( $fl_revision_input['actor_context'] ), '\\/' ) && str_contains( wp_json_encode( $fl_revision_input['actor_context'] ), '\\u017a' ), 'Default JSON Unicode and slash escaping preserves the legacy fingerprint.' );
	fl_revision_assert( false === $fl_revision_db->active && false === $fl_revision_db->suppression && array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $fl_revision_db->controls, 'Owned success proves commit and restores suppression.' );
	foreach ( Free_Library_LMS_Authoring_Adapter::$calls as $fl_revision_call ) {
		fl_revision_assert( array( 1001, $fl_revision_input['revision_key'], 51 ) === $fl_revision_call, 'Every authority proof binds exact prepared ID/key/actor.' );
	}
	return $fl_revision_audit;
}

/** Prove every synthetic provider or queue call remains outside SQL ownership. */
function fl_revision_provider_idle() {
	fl_revision_assert( false === $GLOBALS['wpdb']->active && false === Free_Library_Transaction_State::is_active( $GLOBALS['wpdb'] ), 'Provider and queue ports require a proved idle original connection.' );
}

// The real cleanup writer is independently covered; this queue port must precede
// MediaService's conditional require and is unused by every absent-provider case.
if ( ! class_exists( 'Free_Library_External_Media_Cleanup' ) ) {
	/** Record only this operation's private staging intent. */
	final class Free_Library_External_Media_Cleanup {
		/**
		 * Exact staging journal calls.
		 *
		 * @var array Recorded source/reason entries.
		 */
		public static $staged = array();
		/** Record a provider object for later reference-aware reconciliation.
		 *
		 * @param string $id Synthetic Drive identifier.
		 * @param string $reason Finite staging purpose.
		 * @return true Queue acknowledgement.
		 */
		public static function enqueue_google_drive_staging( $id, $reason ) {
			fl_revision_provider_idle();
			fl_revision_assert( in_array( $reason, array( 'subtitle_archive_original', 'subtitle_archive_canonical' ), true ), 'Only source archive staging purposes reach the queue port.' );
			self::$staged[] = array( $id, $reason );
			return true;
		}
		/** Reject every cleanup operation outside the single staging port.
		 *
		 * @param string $method Unrecognized operation.
		 * @param array  $arguments Unused inputs.
		 */
		public static function __callStatic( $method, $arguments ) {
			unset( $arguments );
			fl_revision_provider_idle();
			fl_revision_assert( false, 'Unexpected cleanup operation: ' . $method );
		}
	}
}

mkdir( ABSPATH, 0700, true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Initialize the isolated synthetic public root.
register_shutdown_function(
	static function () use ( $fl_revision_root ) {
		fl_revision_remove( $fl_revision_root );
	}
);
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-local-storage.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-media-service.php';
$fl_revision_media = new Free_Library_Media_Service();
fl_revision_assert( 2 === Free_Library_Media_Service::lms_source_subtitle_revision_contract_version(), 'Facade advertises exact v2.' );
fl_revision_assert( ! class_exists( 'Free_Library_Google_Drive_API' ) && ! class_exists( 'Free_Library_Google_OAuth_Credentials' ), 'Absent archive must load no real provider or OAuth class.' );

foreach ( array(
	array(),
	array(
		'item_id'          => '0',
		'is_primary'       => '0',
		'provider_managed' => '0',
		'source_metadata'  => '{}',
	),
	array(
		'source_version_id' => '88',
		'is_primary'        => '0',
		'provider_managed'  => '0',
	),
) as $fl_revision_shape ) {
	list( $fl_revision_db, $fl_revision_input, $fl_revision_predecessor, $fl_revision_before ) = fl_revision_case( $fl_revision_shape );
	$fl_revision_result = $fl_revision_media->replace_lms_source_subtitle_revision( $fl_revision_input );
	$fl_revision_audit  = fl_revision_assert_success( $fl_revision_db, $fl_revision_input, $fl_revision_predecessor, $fl_revision_before, $fl_revision_result, $fl_revision_input['subtitle_bytes'] );
	$fl_revision_counts = array( fl_revision_files(), $GLOBALS['fl_revision_temporary_count'], $fl_revision_db->controls, count( Free_Library_LMS_Authoring_Adapter::$calls ), $fl_revision_db->writes );
	unset( $fl_revision_input['prepared_revision_id'] );
	$fl_revision_replay = $fl_revision_media->replace_lms_source_subtitle_revision( $fl_revision_input );
	fl_revision_assert( array_replace( $fl_revision_result, array( 'idempotent_replay' => true ) ) === $fl_revision_replay && $fl_revision_db->audits[ $fl_revision_input['revision_key'] ] === $fl_revision_audit, 'Missing prepared ID still replays the identical committed receipt.' );
	fl_revision_assert( array( fl_revision_files(), $GLOBALS['fl_revision_temporary_count'] - 1, $fl_revision_db->controls, count( Free_Library_LMS_Authoring_Adapter::$calls ), $fl_revision_db->writes ) === $fl_revision_counts, 'Replay makes no managed copies, controls, writes or authority calls; only byte-input validation uses an owned temporary.' );
	$fl_revision_input['subtitle_bytes'] .= "Changed\n";
	fl_revision_error( $fl_revision_media->replace_lms_source_subtitle_revision( $fl_revision_input ), 409, 'lms_source_subtitle_revision_key_conflict' );
}

// A historical committed receipt retains quarantined/primary row shapes.
list( $fl_revision_db, $fl_revision_input )        = fl_revision_case();
$fl_revision_hash                                  = hash( 'sha256', $fl_revision_input['subtitle_bytes'] );
$fl_revision_db->versions[101]['readiness_status'] = 'quarantined';
$fl_revision_db->versions[101]['is_primary']       = '0';
$fl_revision_db->versions[201]                     = array_replace(
	$fl_revision_db->versions[101],
	array(
		'id'               => '201',
		'readiness_status' => 'ready',
		'is_primary'       => '1',
		'source_hash'      => $fl_revision_hash,
	)
);
$fl_revision_db->audits[ $fl_revision_input['revision_key'] ] = array(
	'id'                     => '5',
	'item_id'                => '42',
	'predecessor_version_id' => '101',
	'successor_version_id'   => '201',
	'expected_source_hash'   => $fl_revision_input['expected_source_hash'],
	'new_source_hash'        => $fl_revision_hash,
	'language_code'          => 'en',
	'timeline_group'         => 'original',
	'revision_key'           => $fl_revision_input['revision_key'],
	'request_hash'           => fl_revision_fingerprint( $fl_revision_input, $fl_revision_hash ),
	'actor_user_id'          => '51',
	'actor_context'          => $fl_revision_input['actor_context'],
	'date_created'           => '2026-08-10 14:00:00',
);
unset( $fl_revision_input['prepared_revision_id'] );
$fl_revision_result = $fl_revision_media->replace_lms_source_subtitle_revision( $fl_revision_input );
fl_revision_assert( is_array( $fl_revision_result ) && true === $fl_revision_result['idempotent_replay'] && 201 === $fl_revision_result['new_version_id'] && array() === $fl_revision_db->controls && array() === Free_Library_LMS_Authoring_Adapter::$calls && 0 === $fl_revision_db->writes, 'Historical committed fingerprints remain replayable without new authority.' );
$fl_revision_input['actor_context'] .= ' changed';
fl_revision_error( $fl_revision_media->replace_lms_source_subtitle_revision( $fl_revision_input ), 409, 'lms_source_subtitle_revision_key_conflict' );

// Supplied provenance never substitutes for an exact prepared allow.
foreach ( array( 'absent', 'denied', 'malformed', 'authority_item', 'authority_hash', 'authority_language', 'authority_timeline', 'row_item', 'row_hash', 'row_language', 'row_timeline', 'principal', 'missing_prepared' ) as $fl_revision_denial ) {
	list( $fl_revision_db, $fl_revision_input, $fl_revision_predecessor, $fl_revision_before ) = fl_revision_case();
	$fl_revision_status = 409;
	switch ( $fl_revision_denial ) {
		case 'absent':
			Free_Library_LMS_Authoring_Adapter::$decision = null;
			$fl_revision_status                           = 503;
			break;
		case 'denied':
			Free_Library_LMS_Authoring_Adapter::$decision = array(
				'contract_version'     => 1,
				'decision'             => 'deny',
				'reason'               => 'policy_denied',
				'source'               => 'gateway',
				'prepared_revision_id' => 1001,
				'identity'             => null,
			);
			$fl_revision_status                           = 403;
			break;
		case 'malformed':
			Free_Library_LMS_Authoring_Adapter::$decision['identity']['track_id'] = '7';
			$fl_revision_status = 503;
			break;
		case 'authority_item':
			Free_Library_LMS_Authoring_Adapter::$decision['identity']['library_item_id'] = 77;
			break;
		case 'authority_hash':
			Free_Library_LMS_Authoring_Adapter::$decision['identity']['expected_source_hash'] = str_repeat( 'a', 64 );
			break;
		case 'authority_language':
			Free_Library_LMS_Authoring_Adapter::$decision['identity']['source_language_code'] = 'de';
			break;
		case 'authority_timeline':
			Free_Library_LMS_Authoring_Adapter::$decision['identity']['timeline_group'] = 'dubbed';
			break;
		case 'row_item':
			$fl_revision_db->versions[101]['item_id'] = '77';
			break;
		case 'row_hash':
			$fl_revision_db->versions[101]['source_hash'] = str_repeat( 'a', 64 );
			break;
		case 'row_language':
			$fl_revision_db->versions[101]['language_code'] = 'de';
			break;
		case 'row_timeline':
			$fl_revision_db->versions[101]['timeline_group'] = 'dubbed';
			break;
		case 'principal':
			$fl_revision_input['actor_user_id'] = 77;
			$fl_revision_status                 = 403;
			break;
		case 'missing_prepared':
			unset( $fl_revision_input['prepared_revision_id'] );
			$fl_revision_status = 503;
			break;
	}
	$fl_revision_denied_rows = $fl_revision_db->versions;
	$fl_revision_result      = $fl_revision_media->replace_lms_source_subtitle_revision( $fl_revision_input );
	fl_revision_error( $fl_revision_result, $fl_revision_status );
	fl_revision_assert( $fl_revision_db->versions === $fl_revision_denied_rows && array() === $fl_revision_db->audits && 0 === $fl_revision_db->writes && array() === $fl_revision_db->controls && fl_revision_files() === $fl_revision_before, 'Refused identity/authority cannot stage managed files or mutate Library state: ' . $fl_revision_denial );
}

// Real SRT conversion and uploaded-file input both reach the same owner.
foreach ( array( 'srt', 'file' ) as $fl_revision_format ) {
	list( $fl_revision_db, $fl_revision_input ) = fl_revision_case();
	if ( 'srt' === $fl_revision_format ) {
		$fl_revision_input['subtitle_bytes'] = "1\n00:00:00,000 --> 00:00:01,000\nWitamy / źródło\n";
		$fl_revision_input['filename']       = 'replacement.srt';
		$fl_revision_input['mime_type']      = 'application/x-subrip';
	} else {
		$fl_revision_path = $fl_revision_root . '/upload.vtt';
		file_put_contents( $fl_revision_path, $fl_revision_input['subtitle_bytes'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Synthetic caller upload.
		unset( $fl_revision_input['subtitle_bytes'], $fl_revision_input['filename'], $fl_revision_input['mime_type'] );
		$fl_revision_input['file'] = array(
			'name'     => 'upload.vtt',
			'tmp_name' => $fl_revision_path,
			'type'     => 'text/vtt',
		);
	}
	$fl_revision_result = $fl_revision_media->replace_lms_source_subtitle_revision( $fl_revision_input );
	fl_revision_assert( is_array( $fl_revision_result ), 'Real SRT and file uploads must succeed.' );
	$fl_revision_bytes = file_get_contents( ( new Free_Library_Local_Storage() )->get_path( $fl_revision_db->versions[201]['source_value'] ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Assert actual canonical file bytes.
	fl_revision_assert( str_starts_with( $fl_revision_bytes, "WEBVTT\n" ) && str_contains( $fl_revision_bytes, '00:00:00.000 --> 00:00:01.000' ), 'Real conversion persists usable canonical cues.' );
	if ( 'file' === $fl_revision_format ) {
		$fl_revision_replay_before = array( fl_revision_files(), $GLOBALS['fl_revision_temporary_count'], $fl_revision_db->controls, $fl_revision_db->writes, Free_Library_LMS_Authoring_Adapter::$calls );
		unset( $fl_revision_input['prepared_revision_id'] );
		$fl_revision_replay = $fl_revision_media->replace_lms_source_subtitle_revision( $fl_revision_input );
		fl_revision_assert( array_replace( $fl_revision_result, array( 'idempotent_replay' => true ) ) === $fl_revision_replay, 'File-input replay preserves the original receipt.' );
		fl_revision_assert( array( fl_revision_files(), $GLOBALS['fl_revision_temporary_count'], $fl_revision_db->controls, $fl_revision_db->writes, Free_Library_LMS_Authoring_Adapter::$calls ) === $fl_revision_replay_before, 'File-input replay creates no files, temporaries, writes, controls or authority calls.' );
	}
}

foreach ( array( 'mime', 'utf8', 'no_cue', 'filter', 'absolute' ) as $fl_revision_invalid ) {
	list( $fl_revision_db, $fl_revision_input, $fl_revision_predecessor, $fl_revision_before ) = fl_revision_case();
	$fl_revision_status = 422;
	$fl_revision_code   = 'lms_source_subtitle_revision_malformed';
	switch ( $fl_revision_invalid ) {
		case 'mime':
			$fl_revision_input['mime_type'] = 'application/pdf';
			$fl_revision_status             = 415;
			$fl_revision_code               = 'lms_source_subtitle_revision_mime_invalid';
			break;
		case 'utf8':
			$fl_revision_input['subtitle_bytes'] = "WEBVTT\n\n00:00:00.000 --> 00:00:01.000\nInvalid \xff\n";
			$fl_revision_code                    = 'lms_source_subtitle_revision_encoding_invalid';
			break;
		case 'no_cue':
			$fl_revision_input['subtitle_bytes'] = "WEBVTT\n\nNo timing cue\n";
			break;
		case 'filter':
			$GLOBALS['fl_revision_maximum'] = 8;
			$fl_revision_status             = 413;
			$fl_revision_code               = 'lms_source_subtitle_revision_size_invalid';
			break;
		case 'absolute':
			$GLOBALS['fl_revision_maximum']       = 10 * 1024 * 1024;
			$fl_revision_input['subtitle_bytes'] .= str_repeat( 'a', 2097152 );
			$fl_revision_status                   = 413;
			$fl_revision_code                     = 'lms_source_subtitle_revision_size_invalid';
			break;
	}
	$fl_revision_result = $fl_revision_media->replace_lms_source_subtitle_revision( $fl_revision_input );
	fl_revision_error( $fl_revision_result, $fl_revision_status, $fl_revision_code );
	if ( 413 === $fl_revision_status ) {
		fl_revision_assert( ( 'filter' === $fl_revision_invalid ? 8 : 2097152 ) === $fl_revision_result->get_error_data()['maximum_bytes'], 'Size errors report the effective ceiling including the absolute 2 MiB cap.' );
	}
	fl_revision_assert( array() === $fl_revision_db->audits && 0 === $fl_revision_db->writes && array() === $fl_revision_db->controls && array() === Free_Library_LMS_Authoring_Adapter::$calls && fl_revision_files() === $fl_revision_before, 'Invalid uploads cause no managed copy, grant or write.' );
}

list( $fl_revision_db, $fl_revision_input, $fl_revision_predecessor, $fl_revision_before ) = fl_revision_case();
$fl_revision_db->active = true;
fl_revision_error( $fl_revision_media->replace_lms_source_subtitle_revision( $fl_revision_input ), 503 );
fl_revision_assert( true === $fl_revision_db->active && array() === $fl_revision_db->controls && array() === $fl_revision_db->business && array() === Free_Library_LMS_Authoring_Adapter::$calls && 0 === $GLOBALS['fl_revision_temporary_count'] && fl_revision_files() === $fl_revision_before, 'Borrowed transaction refuses before any owned file, provider, business or control effect.' );

list( $fl_revision_db, $fl_revision_input, $fl_revision_predecessor, $fl_revision_before ) = fl_revision_case();
$fl_revision_db->fault = 'state_unknown';
fl_revision_error( $fl_revision_media->replace_lms_source_subtitle_revision( $fl_revision_input ), 503 );
fl_revision_assert( array() === $fl_revision_db->controls && array() === $fl_revision_db->business && array() === Free_Library_LMS_Authoring_Adapter::$calls && 0 === $GLOBALS['fl_revision_temporary_count'] && fl_revision_files() === $fl_revision_before, 'Unknown transaction state refuses before any owned effect.' );

list( $fl_revision_db, $fl_revision_input, $fl_revision_predecessor, $fl_revision_before ) = fl_revision_case();
$fl_revision_db->fault = 'options_engine';
fl_revision_error( $fl_revision_media->replace_lms_source_subtitle_revision( $fl_revision_input ), 503, 'lms_source_subtitle_revision_schema_unavailable' );
fl_revision_assert( array() === $fl_revision_db->controls && array() === Free_Library_LMS_Authoring_Adapter::$calls && 0 === $fl_revision_db->writes && 0 === $GLOBALS['fl_revision_temporary_count'] && fl_revision_files() === $fl_revision_before, 'A nontransactional options table cannot promise retained configuration locks or begin staging.' );

foreach ( array( 'start_false', 'commit_false', 'insert_misack', 'audit_false', 'principal_drift', 'connection_drift' ) as $fl_revision_fault ) {
	list( $fl_revision_db, $fl_revision_input, $fl_revision_predecessor, $fl_revision_before ) = fl_revision_case();
	$fl_revision_driver    = $fl_revision_db->dbh;
	$fl_revision_db->fault = $fl_revision_fault;
	$fl_revision_result    = $fl_revision_media->replace_lms_source_subtitle_revision( $fl_revision_input );
	fl_revision_error( $fl_revision_result, in_array( $fl_revision_fault, array( 'insert_misack' ), true ) ? 500 : 503 );
	fl_revision_assert( $fl_revision_predecessor === $fl_revision_db->versions[101] && array_intersect_key( fl_revision_files(), $fl_revision_before ) === $fl_revision_before && count( fl_revision_files() ) === count( $fl_revision_before ) + 1, 'Every failed owned attempt retains its staged copy and original predecessor: ' . $fl_revision_fault );
	$fl_revision_added = array_diff_key( fl_revision_files(), $fl_revision_before );
	fl_revision_assert( array( $fl_revision_input['subtitle_bytes'] ) === array_values( $fl_revision_added ), 'Retained staged bytes remain complete after failure.' );
	if ( 'commit_false' === $fl_revision_fault ) {
		fl_revision_assert( array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $fl_revision_db->controls && 2 === count( $fl_revision_db->versions ) && 1 === count( $fl_revision_db->audits ), 'Ambiguous commit preserves persisted rows and never attempts rollback.' );
	} else {
		fl_revision_assert( array( 'START TRANSACTION', 'ROLLBACK AND NO CHAIN NO RELEASE' ) === $fl_revision_db->controls && array( 101 => $fl_revision_predecessor ) === $fl_revision_db->versions && array() === $fl_revision_db->audits, 'Owned failures roll back rows on the captured original driver.' );
	}
	fl_revision_assert( false === $fl_revision_db->active && false === $fl_revision_db->suppression, 'Fault completion leaves no borrowed state or changed suppression.' );
	if ( 'connection_drift' === $fl_revision_fault ) {
		fl_revision_assert( $fl_revision_driver !== $fl_revision_db->dbh, 'Connection drift actually replaces the physical driver.' );
	}
}

// The external winner is committed before this attempt's transaction snapshot.
list( $fl_revision_db, $fl_revision_input ) = fl_revision_case();
$fl_revision_winner                         = $fl_revision_media->replace_lms_source_subtitle_revision( $fl_revision_input );
fl_revision_assert( is_array( $fl_revision_winner ), 'Race fixture obtains a real committed winner receipt.' );
$fl_revision_winner_rows                   = array( $fl_revision_db->versions, $fl_revision_db->audits );
$fl_revision_db->audits                    = array();
$fl_revision_db->versions                  = array( 101 => $fl_revision_db->versions[101] );
$fl_revision_db->controls                  = array();
$fl_revision_db->writes                    = 0;
$fl_revision_race_before                   = fl_revision_files();
Free_Library_LMS_Authoring_Adapter::$calls = array();
Free_Library_LMS_Authoring_Adapter::$hook  = static function ( $db ) use ( $fl_revision_winner_rows ) {
	if ( $db->active ) {
		list( $db->versions, $db->audits ) = $fl_revision_winner_rows;
		$db->snapshot                      = $fl_revision_winner_rows;
		return array(
			'contract_version'     => 1,
			'decision'             => 'deny',
			'reason'               => 'revision_not_prepared',
			'source'               => 'gateway',
			'prepared_revision_id' => 1001,
			'identity'             => null,
		);
	}
	return Free_Library_LMS_Authoring_Adapter::$decision;
};
$fl_revision_result                        = $fl_revision_media->replace_lms_source_subtitle_revision( $fl_revision_input );
fl_revision_assert( array_replace( $fl_revision_winner, array( 'idempotent_replay' => true ) ) === $fl_revision_result && array( $fl_revision_db->versions, $fl_revision_db->audits ) === $fl_revision_winner_rows, 'An authority-refused matching committed winner returns the original receipt.' );
fl_revision_assert( array( 'START TRANSACTION', 'ROLLBACK AND NO CHAIN NO RELEASE' ) === $fl_revision_db->controls && 0 === $fl_revision_db->writes && false === $fl_revision_db->active && count( fl_revision_files() ) === count( $fl_revision_race_before ) + 1, 'Racing attempt uses checked rollback with no Library writes and retains its staged copy.' );

// Configured archive coverage starts only after every provider-absent case.
fl_revision_assert( array() === Free_Library_External_Media_Cleanup::$staged, 'Absent archives never contact the staging queue.' );
require_once FREE_LIBRARY_PLUGIN_DIR . 'vendor/autoload.php';
if ( ! class_exists( 'Free_Library_Google_OAuth_Credentials' ) ) {
	/** Stable synthetic resolved credentials, with no OAuth request or refresh. */
	final class Free_Library_Google_OAuth_Credentials {
		/** Resolve the same explicit pair represented by the native options rows.
		 *
		 * @param string $service Requested service.
		 * @return array Stable synthetic resolved pair.
		 */
		public static function get_client_credentials( $service ) {
			fl_revision_assert( 'drive' === $service, 'Only the captured Drive credential pair is consumed.' );
			return array(
				'client_id'     => get_option( 'free_library_google_oauth_client_id' ),
				'client_secret' => get_option( 'free_library_google_oauth_client_secret' ),
				'source'        => 'shared',
			);
		}
	}
}
if ( ! class_exists( 'Free_Library_Google_Drive_API' ) ) {
	/** Finite idle-only provider port; the actual media archive helper runs. */
	final class Free_Library_Google_Drive_API {
		/**
		 * Original provider instance.
		 *
		 * @var self|null Singleton.
		 */
		private static $instance;
		/**
		 * Actual bundled SDK model, never used for provider I/O.
		 *
		 * @var Google\Client SDK client.
		 */
		private $client;
		/**
		 * Exact upload attempts, including an optionally refused canonical upload.
		 *
		 * @var array Upload records.
		 */
		public static $uploads = array();
		/**
		 * Synthetic provider objects and their exact bytes.
		 *
		 * @var array Provider object state.
		 */
		public static $objects = array();
		/**
		 * Exact deletion attempts.
		 *
		 * @var array Deleted IDs.
		 */
		public static $deleted = array();
		/**
		 * One bounded canonical-upload failure.
		 *
		 * @var bool Whether canonical upload fails.
		 */
		public static $fail_canonical = false;
		/** Construct an actual nondeferred SDK client without a transport call. */
		private function __construct() {
			$this->client = new Google\Client();
			$this->client->setClientId( get_option( 'free_library_google_oauth_client_id' ) );
			$this->client->setClientSecret( get_option( 'free_library_google_oauth_client_secret' ) );
		}
		/** Obtain the same original provider instance.
		 *
		 * @return self Original instance.
		 */
		public static function instance() {
			fl_revision_provider_idle();
			if ( null === self::$instance ) {
				self::$instance = new self(); }
			return self::$instance;
		}
		/** Return the actual same nondeferred SDK client.
		 *
		 * @return Google\Client SDK client.
		 */
		public function get_client() {
			fl_revision_provider_idle();
			return $this->client;
		}
		/** Prove the synthetic configured account is already authorized.
		 *
		 * @return true Authorization.
		 */
		public function is_authorized() {
			fl_revision_provider_idle();
			return true;
		}
		/** Return the already-configured private folder without writing options.
		 *
		 * @return string Private archive folder.
		 */
		public function ensure_subtitle_archive_folder() {
			fl_revision_provider_idle();
			return 'private-archive-folder';
		}
		/** Create only a synthetic provider object from the helper's actual bytes.
		 *
		 * @param string $path Helper-owned temporary input.
		 * @param string $name Generated provider name.
		 * @param string $mime Declared MIME type.
		 * @param int    $chunk Upload chunk ceiling.
		 * @param bool   $is_private Explicit private flag.
		 * @param string $folder Explicit private destination.
		 * @return array|WP_Error Created identity or finite canonical failure.
		 */
		public function upload_file( $path, $name, $mime, $chunk, $is_private, $folder ) {
			fl_revision_provider_idle();
			fl_revision_assert( true === $is_private && 'private-archive-folder' === $folder && 1048576 === $chunk, 'Every archive upload explicitly selects the private destination.' );
			$bytes = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read only the actual helper's synthetic temporary input.
			fl_revision_assert( is_string( $bytes ) && '' !== $bytes, 'Actual archive staging supplies complete provider bytes.' );
			$id              = 'drive-new-archive-' . ( count( self::$uploads ) + 1 );
			self::$uploads[] = array(
				'id'      => $id,
				'name'    => $name,
				'mime'    => $mime,
				'bytes'   => $bytes,
				'private' => $is_private,
				'folder'  => $folder,
			);
			if ( self::$fail_canonical && 'text/vtt' === $mime ) {
				return new WP_Error( 'synthetic_upload_failed', 'Synthetic canonical upload refused.' ); }
			self::$objects[ $id ] = $bytes;
			return array( 'id' => $id );
		}
		/** Record any unexpected deletion rather than contacting a provider.
		 *
		 * @param string $id Synthetic provider identity.
		 * @return true Acknowledgement.
		 */
		public function delete_file( $id ) {
			fl_revision_provider_idle();
			self::$deleted[] = $id;
			unset( self::$objects[ $id ] );
			return true;
		}
	}
}

foreach ( array( false, true ) as $fl_revision_archive_failure ) {
	list( $fl_revision_db, $fl_revision_input, $fl_revision_predecessor, $fl_revision_before ) = fl_revision_case();
	$GLOBALS['fl_revision_options']               = array(
		'free_library_google_oauth_client_id'     => 'synthetic-client-id',
		'free_library_google_oauth_client_secret' => 'synthetic-client-secret',
		'free_library_google_drive_folder_id'     => 'configured-media-folder',
		'free_library_subtitle_archive_folder_id' => 'private-archive-folder',
	);
	$fl_revision_old_bytes                        = file_get_contents( ( new Free_Library_Local_Storage() )->get_path( $fl_revision_predecessor['source_value'] ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Inspect the original synthetic predecessor.
	$fl_revision_prior_archive                    = array(
		'schema_version'     => 1,
		'original_drive_id'  => 'drive-predecessor-original',
		'canonical_drive_id' => 'drive-predecessor-canonical',
		'original_sha256'    => $fl_revision_predecessor['source_hash'],
		'canonical_sha256'   => $fl_revision_predecessor['source_hash'],
		'original_bytes'     => strlen( $fl_revision_old_bytes ),
		'canonical_bytes'    => strlen( $fl_revision_old_bytes ),
		'cue_count'          => 1,
	);
	$fl_revision_old_metadata                     = json_decode( $fl_revision_predecessor['source_metadata'], true );
	$fl_revision_old_metadata['subtitle_archive'] = $fl_revision_prior_archive;
	$fl_revision_predecessor['source_metadata']   = wp_json_encode( $fl_revision_old_metadata );
	$fl_revision_db->versions[101]                = $fl_revision_predecessor;
	fl_revision_assert( Free_Library_Media_Service::extract_subtitle_archive( $fl_revision_predecessor['source_metadata'] ) === $fl_revision_prior_archive, 'The predecessor carries a valid complete archive envelope.' );
	Free_Library_Google_Drive_API::$uploads        = array();
	Free_Library_Google_Drive_API::$objects        = array(
		'drive-predecessor-original'  => $fl_revision_old_bytes,
		'drive-predecessor-canonical' => $fl_revision_old_bytes,
	);
	Free_Library_Google_Drive_API::$deleted        = array();
	Free_Library_Google_Drive_API::$fail_canonical = $fl_revision_archive_failure;
	Free_Library_External_Media_Cleanup::$staged   = array();
	$fl_revision_old_provider                      = Free_Library_Google_Drive_API::$objects;
	$fl_revision_input['subtitle_bytes']           = "1\n00:00:00,000 --> 00:00:01,000\nArchiwum / źródło\n";
	$fl_revision_input['filename']                 = 'archive-source.srt';
	$fl_revision_input['mime_type']                = 'application/x-subrip';
	$fl_revision_canonical                         = "WEBVTT\n\n1\n00:00:00.000 --> 00:00:01.000\nArchiwum / źródło\n";
	$fl_revision_result                            = $fl_revision_media->replace_lms_source_subtitle_revision( $fl_revision_input );
	fl_revision_assert( 2 === count( Free_Library_Google_Drive_API::$uploads ) && array() === Free_Library_Google_Drive_API::$deleted, 'Real helper attempts original and canonical uploads without deleting retained objects.' );
	$fl_revision_uploaded_original  = Free_Library_Google_Drive_API::$uploads[0];
	$fl_revision_uploaded_canonical = Free_Library_Google_Drive_API::$uploads[1];
	fl_revision_assert( $fl_revision_uploaded_original['bytes'] === $fl_revision_input['subtitle_bytes'] && 'text/plain' === $fl_revision_uploaded_original['mime'] && $fl_revision_uploaded_canonical['bytes'] === $fl_revision_canonical && 'text/vtt' === $fl_revision_uploaded_canonical['mime'], 'Real helper uploads untouched SRT original and converted canonical VTT separately.' );
	fl_revision_assert( array_intersect_key( Free_Library_Google_Drive_API::$objects, $fl_revision_old_provider ) === $fl_revision_old_provider && $fl_revision_predecessor === $fl_revision_db->versions[101] && array_intersect_key( fl_revision_files(), $fl_revision_before ) === $fl_revision_before, 'Archival leaves original provider objects, complete predecessor metadata/readiness/primary and local bytes unchanged.' );
	fl_revision_assert( array() === glob( $fl_revision_root . '/input-*' ), 'Real upload/archive helper removes all operation-owned temporary inputs.' );
	if ( $fl_revision_archive_failure ) {
		fl_revision_error( $fl_revision_result, 503, 'lms_source_subtitle_revision_authority_unavailable' );
		fl_revision_assert( 1 === count( array_diff_key( Free_Library_Google_Drive_API::$objects, $fl_revision_old_provider ) ) && Free_Library_Google_Drive_API::$objects[ $fl_revision_uploaded_original['id'] ] === $fl_revision_input['subtitle_bytes'] && array( array( $fl_revision_uploaded_original['id'], 'subtitle_archive_original' ) ) === Free_Library_External_Media_Cleanup::$staged, 'Canonical upload failure retains and journals the actual new original provider copy.' );
		fl_revision_assert( array( 101 => $fl_revision_predecessor ) === $fl_revision_db->versions && array() === $fl_revision_db->audits && 0 === $fl_revision_db->writes && array() === $fl_revision_db->controls && fl_revision_files() === $fl_revision_before && false === $fl_revision_db->active, 'Canonical archive failure never starts Library SQL or creates a successor/local managed copy.' );
		continue;
	}
	fl_revision_assert_success( $fl_revision_db, $fl_revision_input, $fl_revision_predecessor, $fl_revision_before, $fl_revision_result, $fl_revision_canonical );
	fl_revision_assert( 2 === count( $fl_revision_db->versions ) && 1 === count( $fl_revision_db->audits ) && 2 === $fl_revision_db->writes && count( fl_revision_files() ) === count( $fl_revision_before ) + 1, 'Configured archival commits exactly one successor, audit and protected local copy.' );
	$fl_revision_metadata    = json_decode( $fl_revision_db->versions[201]['source_metadata'], true );
	$fl_revision_new_archive = array(
		'schema_version'     => 1,
		'original_drive_id'  => $fl_revision_uploaded_original['id'],
		'canonical_drive_id' => $fl_revision_uploaded_canonical['id'],
		'original_sha256'    => hash( 'sha256', $fl_revision_input['subtitle_bytes'] ),
		'canonical_sha256'   => hash( 'sha256', $fl_revision_canonical ),
		'original_bytes'     => strlen( $fl_revision_input['subtitle_bytes'] ),
		'canonical_bytes'    => strlen( $fl_revision_canonical ),
		'cue_count'          => 1,
	);
	fl_revision_assert( Free_Library_Media_Service::extract_subtitle_archive( $fl_revision_metadata ) === $fl_revision_new_archive && 1 === $fl_revision_media->count_canonical_subtitle_cues( $fl_revision_canonical ), 'Successor archive protects both new object IDs with exact byte hashes, sizes and positive cue count.' );
	fl_revision_assert(
		array(
			'predecessor_version_id'       => 101,
			'predecessor_source_hash'      => $fl_revision_input['expected_source_hash'],
			'predecessor_subtitle_archive' => $fl_revision_prior_archive,
		) === $fl_revision_metadata['subtitle_lineage'],
		'Successor lineage retains the predecessor archive IDs and exact source identity.'
	);
	fl_revision_assert( 4 === count( array_unique( array( $fl_revision_new_archive['original_drive_id'], $fl_revision_new_archive['canonical_drive_id'], $fl_revision_prior_archive['original_drive_id'], $fl_revision_prior_archive['canonical_drive_id'] ) ) ) && 2 === count( array_diff_key( Free_Library_Google_Drive_API::$objects, $fl_revision_old_provider ) ), 'New archive IDs differ from each other and both predecessor IDs.' );
	fl_revision_assert( array( array( $fl_revision_uploaded_original['id'], 'subtitle_archive_original' ), array( $fl_revision_uploaded_canonical['id'], 'subtitle_archive_canonical' ) ) === Free_Library_External_Media_Cleanup::$staged, 'Both new archive objects are journalled independently.' );
	$fl_revision_archive_replay_before = array( Free_Library_Google_Drive_API::$uploads, Free_Library_Google_Drive_API::$objects, Free_Library_Google_Drive_API::$deleted, Free_Library_External_Media_Cleanup::$staged, fl_revision_files(), $fl_revision_db->writes, $fl_revision_db->controls, Free_Library_LMS_Authoring_Adapter::$calls );
	unset( $fl_revision_input['prepared_revision_id'] );
	$fl_revision_replay = $fl_revision_media->replace_lms_source_subtitle_revision( $fl_revision_input );
	fl_revision_assert( array_replace( $fl_revision_result, array( 'idempotent_replay' => true ) ) === $fl_revision_replay, 'Configured archive replay returns the exact committed receipt.' );
	fl_revision_assert( array( Free_Library_Google_Drive_API::$uploads, Free_Library_Google_Drive_API::$objects, Free_Library_Google_Drive_API::$deleted, Free_Library_External_Media_Cleanup::$staged, fl_revision_files(), $fl_revision_db->writes, $fl_revision_db->controls, Free_Library_LMS_Authoring_Adapter::$calls ) === $fl_revision_archive_replay_before && array() === glob( $fl_revision_root . '/input-*' ), 'Committed archive replay creates no upload, queue entry, managed copy, SQL write, transaction control or authority call.' );
}

fwrite( STDOUT, "LMS source subtitle revision owner tests passed.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- CLI fixture result.
