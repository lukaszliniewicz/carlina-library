<?php
// phpcs:ignoreFile WordPress.Files.FileName.NotHyphenatedLowercase, WordPress.Files.FileName.InvalidClassFileName -- Standalone contract fixture path is fixed by the PHP contract runner.
/**
 * Lifecycle matrix for passive Library translation runs, one unit per field.
 *
 * @package FreeLibrary
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );

/**
 * Minimal WordPress error double.
 */
final class WP_Error {
	/** @var string */
	private string $code;
	/** @var string */
	private string $message;
	/** @var mixed */
	private $data;

	/**
	 * @param string $code Error code.
	 * @param string $message Error message.
	 * @param mixed  $data Optional data.
	 */
	public function __construct( string $code, string $message = '', $data = null ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}

	/** @return string */
	public function get_error_code(): string {
		return $this->code;
	}

	/** @return string */
	public function get_error_message(): string {
		return $this->message;
	}

	/** @return mixed */
	public function get_error_data() {
		return $this->data;
	}
}

if ( in_array( '--revision-1', $argv, true ) ) {
	// An installation may preload an older host copy without manifest_for().
	class IARF_Translation_Contract_V1 {
	}
}

if ( in_array( '--revision-2', $argv, true ) ) {
	// A revision-2 host copy has the original API but no REVISION constant
	// and no lean methods.
	class IARF_Translation_Contract_V1 {
		/**
		 * @param string       $kind Kind.
		 * @param string       $pattern Pattern.
		 * @param array<mixed> $fields Fields.
		 * @param array<mixed> $extra Extra instructions.
		 * @return array<string,mixed>
		 */
		public static function manifest_for( string $kind, string $pattern, array $fields, array $extra = array() ): array {
			unset( $kind, $pattern, $fields, $extra );
			return array( 'protocol_hash' => str_repeat( 'a', 64 ) );
		}

		/** @param array<mixed> $value Value. */
		public static function fingerprint( array $value ): string {
			unset( $value );
			return str_repeat( 'a', 64 );
		}

		/** @param array<mixed> $value Value. */
		public static function canonical_json( array $value ): string {
			return (string) json_encode( $value );
		}

		/**
		 * @param array<mixed> $requested Requested.
		 * @return array<string,int>
		 */
		public static function limits( array $requested = array() ): array {
			unset( $requested );
			return array( 'max_units' => 8, 'max_source_bytes' => 32768, 'max_packet_bytes' => 65536, 'max_context_bytes' => 16384, 'max_output_bytes' => 262144 );
		}
	}
}

if ( in_array( '--revision-3-no-selector', $argv, true ) ) {
	// A revision 4 host copy without selector or cursor methods is not ready.
	class IARF_Translation_Contract_V1 {
		public const REVISION = 4;
		public static function manifest_for( ...$args ) { return array(); }
		public static function fingerprint( ...$args ) { return str_repeat( 'a', 64 ); }
		public static function canonical_json( ...$args ) { return '{}'; }
		public static function limits( ...$args ) { return array(); }
		public static function manifest_lean( ...$args ) { return array(); }
		public static function lean_unit( ...$args ) { return array(); }
		public static function lean_packet( ...$args ) { return array(); }
		public static function glossary( ...$args ) { return array(); }
		public static function unit_bytes( ...$args ) { return 0; }
		public static function fit_packet( ...$args ) { return array(); }
		public static function unit_problem( ...$args ) { return null; }
		public static function markup_problem( ...$args ) { return null; }
		public static function result_problem( ...$args ) { return null; }
		public static function reply_problems( ...$args ) { return array(); }
	}
}

if ( in_array( '--revision-4-no-probes', $argv, true ) ) {
	// A revision 4 host copy may already carry the check manifest and unit
	// builders, without the revision 5 probe chooser.
	class IARF_Translation_Contract_V1 {
		public const REVISION = 4;
		public static function manifest_for( ...$args ) { return array(); }
		public static function fingerprint( ...$args ) { return str_repeat( 'a', 64 ); }
		public static function canonical_json( ...$args ) { return '{}'; }
		public static function limits( ...$args ) { return array(); }
		public static function manifest_lean( ...$args ) { return array(); }
		public static function lean_unit( ...$args ) { return array(); }
		public static function lean_packet( ...$args ) { return array(); }
		public static function glossary( ...$args ) { return array(); }
		public static function unit_bytes( ...$args ) { return 0; }
		public static function fit_packet( ...$args ) { return array(); }
		public static function unit_problem( ...$args ) { return null; }
		public static function markup_problem( ...$args ) { return null; }
		public static function result_problem( ...$args ) { return null; }
		public static function reply_problems( ...$args ) { return array(); }
		public static function selector( ...$args ) { return array(); }
		public static function cursor_encode( ...$args ) { return ''; }
		public static function cursor_decode( ...$args ) { return 0; }
		public static function manifest_check( ...$args ) { return array(); }
		public static function check_unit( ...$args ) { return array(); }
	}
}

if ( ! class_exists( 'IARF_Translation_Contract_V1', false ) ) {
	require_once dirname( __DIR__ ) . '/free-library/includes/translation-v1/class-translation-contract-v1.php';
}

/** @param mixed $value Candidate. */
function is_wp_error( $value ): bool {
	return $value instanceof WP_Error;
}

/**
 * @param string $text Text.
 * @param string $domain Domain.
 */
function __( $text, $domain = '' ): string {
	unset( $domain );
	return $text;
}

/**
 * Apply the test-only filter callbacks registered in $GLOBALS['tr_filters'].
 *
 * @param string $hook Hook name.
 * @param mixed  $value Filtered value.
 * @param mixed  ...$args Extra filter arguments.
 * @return mixed
 */
function apply_filters( $hook, $value, ...$args ) {
	foreach ( $GLOBALS['tr_filters'][ $hook ] ?? array() as $callback ) {
		$value = $callback( $value, ...$args );
	}
	return $value;
}

/** @return int */
function get_current_user_id(): int {
	return (int) ( $GLOBALS['tr_current_user'] ?? 1 );
}

/**
 * @param int    $user User ID.
 * @param string $capability Capability.
 */
function user_can( int $user, string $capability ): bool {
	return 'manage_options' === $capability && ! empty( $GLOBALS['tr_admins'][ $user ] );
}

/** @return string */
function wp_salt( string $scheme ): string {
	unset( $scheme );
	return (string) ( $GLOBALS['tr_salt'] ?? str_repeat( 'salt', 16 ) );
}

/** @return bool */
function free_library_localization_migration_ready(): bool {
	return ! isset( $GLOBALS['tr_migration'] ) || (bool) $GLOBALS['tr_migration'];
}

/** @return bool */
function free_library_localization_feature_enabled(): bool {
	return ! isset( $GLOBALS['tr_localization_feature'] ) || (bool) $GLOBALS['tr_localization_feature'];
}

/** @return bool */
function free_library_translation_runs_feature_enabled(): bool {
	return ! empty( $GLOBALS['tr_feature'] );
}

/**
 * @param mixed $user_id Optional explicit user.
 */
function free_library_is_editor_or_admin( $user_id = 0 ): bool {
	$user_id = (int) $user_id > 0 ? (int) $user_id : get_current_user_id();
	return ! isset( $GLOBALS['tr_editors'] ) || ! empty( $GLOBALS['tr_editors'][ $user_id ] );
}

/**
 * Plain-text sanitizer double with WordPress-like markup removal.
 */
function sanitize_text_field( string $value ): string {
	return trim( (string) preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( $value ) ) );
}

/**
 * Normalise named entities into the numeric form WordPress stores.
 *
 * @param string $value HTML fragment.
 * @return string Normalised fragment.
 */
function tr_normalize_entities( string $value ): string {
	return strtr(
		$value,
		array(
			'&amp;'  => '&#038;',
			'&lt;'   => '&#060;',
			'&gt;'   => '&#062;',
			'&quot;' => '&#034;',
		)
	);
}

/**
 * Conservative allowed-HTML sanitizer double for the fixture inputs.
 */
function wp_kses_post( string $value ): string {
	return tr_normalize_entities( (string) preg_replace( '/<(script|style|iframe)\b[^>]*>.*?<\/\1>/is', '', $value ) );
}

/** Entity normalizer double matching WordPress's numeric entity form. */
function wp_kses_normalize_entities( string $value ): string {
	return tr_normalize_entities( $value );
}

/** Slash helper double matching WordPress's recursive string behavior. */
function wp_slash( string $value ): string {
	return addslashes( $value );
}

/**
 * Minimal native HTML tag processor double for standalone skeleton tests.
 */
final class WP_HTML_Tag_Processor {
	/** @var list<array{tag:string,closer:bool,attributes:array<string,mixed>}> */
	private array $tokens = array();
	/** @var int */
	private int $index = -1;
	/** @var array{tag:string,closer:bool,attributes:array<string,mixed>}|null */
	private ?array $current = null;

	/** @param string $html Fragment. */
	public function __construct( string $html ) {
		preg_match_all( '/<!--.*?-->|<\s*(\/?)\s*([a-zA-Z][a-zA-Z0-9:-]*)((?:"[^"]*"|\'[^\']*\'|[^>"\'])*?)\s*(\/?)>/s', $html, $matches, PREG_SET_ORDER );
		foreach ( $matches as $match ) {
			if ( ! isset( $match[2] ) || '' === $match[2] ) {
				continue;
			}
			$attributes = array();
			preg_match_all( '/([a-zA-Z_:][-a-zA-Z0-9_:.]*)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>`]+)))?/', $match[3], $pairs, PREG_SET_ORDER );
			foreach ( $pairs as $pair ) {
				$name = strtolower( $pair[1] );
				$value = '';
				if ( isset( $pair[2] ) && '' !== $pair[2] ) {
					$value = $pair[2];
				} elseif ( isset( $pair[3] ) && '' !== $pair[3] ) {
					$value = $pair[3];
				} elseif ( isset( $pair[4] ) && '' !== $pair[4] ) {
					$value = $pair[4];
				} else {
					$value = true;
				}
				$attributes[ $name ] = $value;
			}
			$this->tokens[] = array(
				'tag'        => strtolower( $match[2] ),
				'closer'     => '/' === $match[1],
				'attributes' => $attributes,
			);
		}
	}

	/**
	 * @param array<string,mixed> $args Query args.
	 */
	public function next_tag( array $args = array() ): bool {
		unset( $args );
		++$this->index;
		if ( $this->index >= count( $this->tokens ) ) {
			$this->current = null;
			return false;
		}
		$this->current = $this->tokens[ $this->index ];
		return true;
	}

	public function get_tag(): string {
		return (string) ( $this->current['tag'] ?? '' );
	}

	public function is_tag_closer(): bool {
		return ! empty( $this->current['closer'] );
	}

	/** @return list<string> */
	public function get_attribute_names_with_prefix( string $prefix ): array {
		$names = array();
		foreach ( array_keys( $this->current['attributes'] ?? array() ) as $name ) {
			if ( '' === $prefix || str_starts_with( (string) $name, $prefix ) ) {
				$names[] = (string) $name;
			}
		}
		return $names;
	}

	/** @return mixed */
	public function get_attribute( string $name ) {
		return $this->current['attributes'][ strtolower( $name ) ] ?? null;
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/free-library-language-normalization.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-translation-run-service.php';

/**
 * In-memory journal database for the run-service query shapes.
 */
final class Translation_Run_Test_DB {
	/** @var string */
	public string $prefix = 'wp_';
	/** @var string */
	public string $last_error = '';
	/** @var int */
	public int $insert_id = 0;
	/** @var array<string,array<int,array<string,mixed>>> */
	public array $rows = array(
		'wp_free_library_translation_runs'    => array(),
		'wp_free_library_translation_batches' => array(),
		'wp_free_library_translation_run_units' => array(),
	);
	/** @var bool */
	public bool $fail_writes = false;

	/**
	 * Force a failure only when a run unit row is inserted.
	 *
	 * @var bool
	 */
	public bool $fail_unit_writes = false;

	/** @var bool */
	private bool $in_transaction = false;

	/** @var array<string,array<int,array<string,mixed>>>|null */
	private ?array $transaction_rows = null;

	/** @var int */
	private int $transaction_next_id = 1;

	/** @var bool */
	private bool $suppressed = false;

	/**
	 * WordPress error-suppression surface used by the transaction-state probe.
	 *
	 * @param bool|null $suppress New value, or null to only read it.
	 * @return bool Previous value.
	 */
	public function suppress_errors( $suppress = null ): bool {
		$previous = $this->suppressed;
		if ( null !== $suppress ) {
			$this->suppressed = (bool) $suppress;
		}
		return $previous;
	}

	/**
	 * Force a failure only when a unit row is ended.
	 *
	 * @var bool
	 */
	public bool $fail_final_unit_writes = false;
	/** @var int */
	private int $next_id = 1;

	/**
	 * @param string $format Format.
	 * @param mixed  ...$args Arguments.
	 */
	public function prepare( string $format, ...$args ): string {
		return (string) json_encode( array( $format, $args ), JSON_THROW_ON_ERROR );
	}

	/**
	 * @param string $sql Prepared query.
	 * @return string|int|null
	 */
	public function get_var( string $sql ) {
		$this->last_error = '';
		list( $format, $args ) = json_decode( $sql, true, 64, JSON_THROW_ON_ERROR );
		$format               = (string) $format;
		if ( str_contains( $format, 'SHOW TABLES LIKE' ) ) {
			if ( ! empty( $GLOBALS['tr_units_missing'] ) && str_ends_with( (string) $args[0], 'translation_run_units' ) ) {
				return null;
			}
			return ! empty( $GLOBALS['tr_tables_ready'] ) ? (string) $args[0] : null;
		}
		if ( str_contains( $format, 'COUNT(*)' ) ) {
			if ( str_contains( $format, 'owner_user_id' ) ) {
				return count( array_filter( $this->rows['wp_free_library_translation_runs'], static fn( array $row ): bool => (int) $row['owner_user_id'] === (int) $args[1] ) );
			}
			return count( $this->rows['wp_free_library_translation_runs'] );
		}
		return null;
	}

	/**
	 * @param string $sql Prepared query.
	 * @param mixed  $mode Output mode.
	 * @return array<int,array<string,mixed>>
	 */
	public function get_results( string $sql, $mode = null ): array {
		unset( $mode );
		$this->last_error = '';
		list( $format, $args ) = json_decode( $sql, true, 64, JSON_THROW_ON_ERROR );
		$format               = (string) $format;
		if ( str_contains( $format, 'SHOW COLUMNS FROM' ) ) {
			$table = (string) $args[0];
			$key   = str_ends_with( $table, 'translation_run_units' )
				? 'translation_run_units'
				: ( str_ends_with( $table, 'translation_batches' ) ? 'translation_batches' : 'translation_runs' );
			if ( ! empty( $GLOBALS['tr_columns_broken'] ) ) {
				return array( array( 'Field' => 'id' ) );
			}
			return array_map(
				static fn( string $field ): array => array( 'Field' => $field ),
				Free_Library_Translation_Runs_Schema::COLUMNS[ $key ]
			);
		}
		if ( str_contains( $format, 'WHERE updated_at < %s ORDER BY id ASC LIMIT %d' ) ) {
			$cutoff = (string) $args[1];
			$limit  = (int) $args[2];
			$rows   = array_values( array_filter( $this->rows['wp_free_library_translation_runs'], static fn( array $row ): bool => (string) $row['updated_at'] < $cutoff ) );
			usort( $rows, static fn( array $a, array $b ): int => (int) $a['id'] <=> (int) $b['id'] );
			return array_slice( $rows, 0, $limit );
		}
		if ( str_contains( $format, 'FROM %i WHERE run_id = %d AND item_id = %d AND probe = 0 ORDER BY id ASC' ) ) {
			$run_id  = (int) $args[1];
			$item_id = (int) $args[2];
			$rows    = array_filter( $this->rows['wp_free_library_translation_run_units'], static fn( array $row ): bool => (int) $row['run_id'] === $run_id && (int) $row['item_id'] === $item_id && 0 === (int) ( $row['probe'] ?? 0 ) );
			return $this->unit_rows( $rows );
		}
		if ( str_contains( $format, 'FROM %i WHERE run_id = %d AND status IN (%s, %s) ORDER BY item_id ASC, id ASC' ) ) {
			$run_id = (int) $args[1];
			$states = array( (string) $args[2], (string) $args[3] );
			$rows   = array_filter( $this->rows['wp_free_library_translation_run_units'], static fn( array $row ): bool => (int) $row['run_id'] === $run_id && in_array( $row['status'], $states, true ) );
			return $this->unit_rows( $rows );
		}
		if ( str_contains( $format, 'FROM %i WHERE run_id = %d AND status = %s ORDER BY item_id ASC, id ASC' ) ) {
			$run_id = (int) $args[1];
			$status = (string) $args[2];
			$rows   = array_filter( $this->rows['wp_free_library_translation_run_units'], static fn( array $row ): bool => (int) $row['run_id'] === $run_id && $status === $row['status'] );
			return $this->unit_rows( $rows );
		}
		if ( str_contains( $format, 'FROM %i WHERE run_id = %d AND probe = 1 ORDER BY id ASC' ) ) {
			$run_id = (int) $args[1];
			$rows   = array_filter( $this->rows['wp_free_library_translation_run_units'], static fn( array $row ): bool => (int) $row['run_id'] === $run_id && 1 === (int) ( $row['probe'] ?? 0 ) );
			return $this->unit_rows( $rows );
		}
		if ( str_contains( $format, 'FROM %i WHERE run_id = %d AND probe = 0 ORDER BY item_id ASC, id ASC' ) ) {
			$run_id = (int) $args[1];
			$rows   = array_filter( $this->rows['wp_free_library_translation_run_units'], static fn( array $row ): bool => (int) $row['run_id'] === $run_id && 0 === (int) ( $row['probe'] ?? 0 ) );
			return $this->unit_rows( $rows );
		}
		if ( str_contains( $format, 'SELECT DISTINCT item_id' ) ) {
			$run_id = (int) $args[1];
			$seen   = array();
			foreach ( $this->rows['wp_free_library_translation_run_units'] as $row ) {
				if ( (int) $row['run_id'] === $run_id && null !== $row['handed_json'] && 0 === (int) ( $row['probe'] ?? 0 ) ) {
					$seen[ (int) $row['item_id'] ] = array( 'item_id' => (int) $row['item_id'] );
				}
			}
			return array_values( $seen );
		}
		if ( str_contains( $format, 'lease_expires_at <= %s' ) ) {
			$run_id = (int) $args[1];
			$status = (string) $args[2];
			$now    = (string) $args[3];
			$rows   = array_filter(
				$this->rows['wp_free_library_translation_batches'],
				static fn( array $row ): bool => (int) $row['run_id'] === $run_id && $status === $row['status'] && is_string( $row['lease_expires_at'] ) && '' !== $row['lease_expires_at'] && $row['lease_expires_at'] <= $now
			);
			return $this->batch_rows( $rows );
		}
		if ( str_contains( $format, 'submitting_since <= %s' ) ) {
			$run_id = (int) $args[1];
			$status = (string) $args[2];
			$cutoff = (string) $args[3];
			$rows   = array_filter(
				$this->rows['wp_free_library_translation_batches'],
				static fn( array $row ): bool => (int) $row['run_id'] === $run_id && $status === $row['status'] && is_string( $row['submitting_since'] ) && '' !== $row['submitting_since'] && $row['submitting_since'] <= $cutoff
			);
			return $this->batch_rows( $rows );
		}
		if ( str_contains( $format, 'FROM %i WHERE run_id = %d ORDER BY sequence ASC' ) ) {
			$run_id = (int) $args[1];
			$rows   = array_filter( $this->rows['wp_free_library_translation_batches'], static fn( array $row ): bool => (int) $row['run_id'] === $run_id );
			return $this->batch_rows( $rows );
		}
		if ( str_contains( $format, 'WHERE updated_at < %s ORDER BY id ASC LIMIT %d' ) ) {
			$cutoff = (string) $args[1];
			$limit  = (int) $args[2];
			$rows   = array_values( array_filter( $this->rows['wp_free_library_translation_runs'], static fn( array $row ): bool => (string) $row['updated_at'] < $cutoff ) );
			usort( $rows, static fn( array $a, array $b ): int => (int) $a['id'] <=> (int) $b['id'] );
			return array_slice( $rows, 0, $limit );
		}
		if ( str_contains( $format, 'NOT EXISTS (SELECT 1 FROM %i u WHERE u.run_id = r.id' ) ) {
			$cutoff = (string) $args[1];
			$after  = (int) $args[2];
			$units  = (string) $args[3];
			$states = array( (string) $args[4], (string) $args[5], (string) $args[6] );
			$limit  = (int) $args[7];
			$rows   = array();
			foreach ( $this->rows['wp_free_library_translation_runs'] as $run_row ) {
				if ( (string) $run_row['updated_at'] >= $cutoff || (int) $run_row['id'] <= $after ) {
					continue;
				}
				$open = false;
				foreach ( $this->rows[ $units ] ?? array() as $unit_row ) {
					if ( (int) $unit_row['run_id'] === (int) $run_row['id'] && in_array( (string) $unit_row['status'], $states, true ) ) {
						$open = true;
						break;
					}
				}
				if ( ! $open ) {
					$rows[] = $run_row;
				}
			}
			usort( $rows, static fn( array $a, array $b ): int => (int) $a['id'] <=> (int) $b['id'] );
			return array_slice( $rows, 0, $limit );
		}
		if ( str_contains( $format, 'ORDER BY id DESC LIMIT %d OFFSET %d' ) ) {
			$limit  = (int) $args[ count( $args ) - 2 ];
			$offset = (int) $args[ count( $args ) - 1 ];
			$rows   = $this->rows['wp_free_library_translation_runs'];
			if ( str_contains( $format, 'owner_user_id = %d' ) ) {
				$actor = (int) $args[1];
				$rows  = array_filter( $rows, static fn( array $row ): bool => (int) $row['owner_user_id'] === $actor );
			}
			usort( $rows, static fn( array $a, array $b ): int => (int) $b['id'] <=> (int) $a['id'] );
			return array_slice( array_values( $rows ), $offset, $limit );
		}
		return array();
	}

	/**
	 * @param array<int,array<string,mixed>> $rows Rows.
	 * @return array<int,array<string,mixed>>
	 */
	private function unit_rows( array $rows ): array {
		usort( $rows, static fn( array $a, array $b ): int => array( (int) $a['item_id'], (int) $a['id'] ) <=> array( (int) $b['item_id'], (int) $b['id'] ) );
		return array_values( $rows );
	}

	/**
	 * @param array<int,array<string,mixed>> $rows Rows.
	 * @return array<int,array<string,mixed>>
	 */
	private function batch_rows( array $rows ): array {
		usort( $rows, static fn( array $a, array $b ): int => (int) $a['sequence'] <=> (int) $b['sequence'] );
		return array_values( $rows );
	}

	/**
	 * @param string $sql Prepared query.
	 * @param mixed  $mode Output mode.
	 * @return array<string,mixed>|null
	 */
	public function get_row( string $sql, $mode = null ): ?array {
		unset( $mode );
		if ( str_contains( $sql, 'SHOW ERRORS' ) ) {
			return array( 'Code' => $this->in_transaction ? 0 : 1305 );
		}
		$this->last_error = '';
		list( $format, $args ) = json_decode( $sql, true, 64, JSON_THROW_ON_ERROR );
		$format               = (string) $format;
		if ( str_contains( $format, 'WHERE run_key = %s' ) ) {
			foreach ( $this->rows['wp_free_library_translation_runs'] as $row ) {
				if ( $row['run_key'] === $args[1] ) {
					return $row;
				}
			}
			return null;
		}
		if ( str_contains( $format, 'owner_user_id = %d AND idempotency_key = %s' ) ) {
			foreach ( $this->rows['wp_free_library_translation_runs'] as $row ) {
				if ( (int) $row['owner_user_id'] === (int) $args[1] && $row['idempotency_key'] === $args[2] ) {
					return $row;
				}
			}
			return null;
		}
		if ( str_contains( $format, 'WHERE id = %d AND run_id = %d' ) ) {
			foreach ( $this->rows['wp_free_library_translation_batches'] as $row ) {
				if ( (int) $row['id'] === (int) $args[1] && (int) $row['run_id'] === (int) $args[2] ) {
					return $row;
				}
			}
			return null;
		}
		if ( str_contains( $format, 'WHERE run_id = %d AND unit_id = %s' ) ) {
			foreach ( $this->rows['wp_free_library_translation_run_units'] as $row ) {
				if ( (int) $row['run_id'] === (int) $args[1] && $row['unit_id'] === $args[2] ) {
					return $row;
				}
			}
			return null;
		}
		if ( str_contains( $format, 'WHERE id = %d' ) ) {
			foreach ( $this->rows['wp_free_library_translation_batches'] as $row ) {
				if ( (int) $row['id'] === (int) $args[1] ) {
					return $row;
				}
			}
			return null;
		}
		return null;
	}

	/**
	 * @param string              $table Table.
	 * @param array<string,mixed> $data Row.
	 * @return int|false
	 */
	public function insert( string $table, array $data ) {
		if ( $this->fail_writes || ( $this->fail_unit_writes && str_ends_with( $table, 'translation_run_units' ) ) ) {
			$this->last_error = 'injected';
			return false;
		}
		$id                = $this->next_id++;
		$data['id']        = $id;
		$this->insert_id   = $id;
		$this->rows[ $table ][ $id ] = $data;
		return 1;
	}

	/**
	 * @param string              $table Table.
	 * @param array<string,mixed> $data Values.
	 * @param array<string,mixed> $where Match set.
	 * @return int|false
	 */
	public function update( string $table, array $data, array $where ) {
		if ( $this->fail_writes ) {
			$this->last_error = 'injected';
			return false;
		}
		if ( $this->fail_final_unit_writes
			&& str_contains( $table, 'translation_run_units' )
			&& in_array( (string) ( $data['status'] ?? '' ), array( 'saved', 'published', 'in_review' ), true )
		) {
			$this->last_error = 'injected';
			return false;
		}
		$count = 0;
		foreach ( $this->rows[ $table ] as $id => $row ) {
			foreach ( $where as $key => $value ) {
				if ( ( $row[ $key ] ?? null ) !== $value ) {
					continue 2;
				}
			}
			$before                     = $row;
			$this->rows[ $table ][ $id ] = array_replace( $row, $data );
			if ( $before !== $this->rows[ $table ][ $id ] ) {
				++$count;
			}
		}
		return $count;
	}

	/**
	 * @param string $sql Prepared query.
	 * @return int|false
	 */
	public function query( string $sql ) {
		if ( str_starts_with( $sql, 'SAVEPOINT ' ) ) {
			return 0;
		}
		if ( str_starts_with( $sql, 'RELEASE SAVEPOINT ' ) ) {
			if ( $this->in_transaction ) {
				return 0;
			}
			$this->last_error = 'SAVEPOINT does not exist';
			return false;
		}
		if ( 'START TRANSACTION' === $sql ) {
			$this->in_transaction   = true;
			$this->transaction_rows = $this->rows;
			$this->transaction_next_id = $this->next_id;
			return 1;
		}
		if ( str_starts_with( $sql, 'COMMIT' ) ) {
			$this->in_transaction   = false;
			$this->transaction_rows = null;
			return 0;
		}
		if ( str_starts_with( $sql, 'ROLLBACK' ) ) {
			if ( null !== $this->transaction_rows ) {
				$this->rows   = $this->transaction_rows;
				$this->next_id = $this->transaction_next_id;
			}
			$this->in_transaction   = false;
			$this->transaction_rows = null;
			return 0;
		}
		if ( $this->fail_writes ) {
			$this->last_error = 'injected';
			return false;
		}
		list( $format, $args ) = json_decode( $sql, true, 64, JSON_THROW_ON_ERROR );
		$format               = (string) $format;
		if ( str_starts_with( $format, 'DELETE FROM' ) ) {
			$table = (string) ( $args[0] ?? '' );
			if ( ! isset( $this->rows[ $table ] ) ) {
				return 0;
			}
			if ( str_contains( $format, 'WHERE run_id = %d' ) ) {
				$run_id = (int) $args[1];
				$before = count( $this->rows[ $table ] );
				$this->rows[ $table ] = array_filter( $this->rows[ $table ], static fn( array $row ): bool => (int) $row['run_id'] !== $run_id );
				return $before - count( $this->rows[ $table ] );
			}
			$id = (int) ( $args[1] ?? 0 );
			if ( isset( $this->rows[ $table ][ $id ] ) ) {
				unset( $this->rows[ $table ][ $id ] );
				return 1;
			}
			return 0;
		}
		$table                = (string) ( $args[0] ?? '' );
		$rows                 = &$this->rows[ $table ];
		$count                = 0;
		if ( str_contains( $format, 'SET lease_expires_at = %s, updated_at = %s WHERE id = %d AND status = %s AND lease_token_hash = %s AND lease_expires_at >= %s' ) ) {
			$id = (int) $args[3];
			if ( isset( $rows[ $id ] ) && 'leased' === $rows[ $id ]['status'] && $rows[ $id ]['lease_token_hash'] === $args[5] && (string) $rows[ $id ]['lease_expires_at'] >= (string) $args[6] ) {
				$rows[ $id ]['lease_expires_at'] = $args[1];
				$rows[ $id ]['updated_at']       = $args[2];
				++$count;
			}
			return $count;
		}
		if ( str_contains( $format, 'SET status = %s, lease_token_hash = NULL, lease_expires_at = NULL, updated_at = %s WHERE id = %d AND status = %s AND lease_token_hash = %s' ) ) {
			$id = (int) $args[3];
			if ( isset( $rows[ $id ] ) && $args[4] === $rows[ $id ]['status'] && $rows[ $id ]['lease_token_hash'] === $args[5] ) {
				$rows[ $id ]['status']           = $args[1];
				$rows[ $id ]['lease_token_hash'] = null;
				$rows[ $id ]['lease_expires_at'] = null;
				$rows[ $id ]['updated_at']       = $args[2];
				++$count;
			}
			return $count;
		}
		if ( str_contains( $format, 'SET status = %s, lease_token_hash = NULL, lease_expires_at = NULL, updated_at = %s WHERE id = %d AND status = %s AND lease_expires_at <= %s' ) ) {
			$id = (int) $args[3];
			if ( isset( $rows[ $id ] ) && $args[4] === $rows[ $id ]['status'] && is_string( $rows[ $id ]['lease_expires_at'] ) && $rows[ $id ]['lease_expires_at'] <= $args[5] ) {
				$rows[ $id ]['status']           = $args[1];
				$rows[ $id ]['lease_token_hash'] = null;
				$rows[ $id ]['lease_expires_at'] = null;
				$rows[ $id ]['updated_at']       = $args[2];
				++$count;
			}
			return $count;
		}
		if ( str_contains( $format, 'SET status = %s, lease_token_hash = NULL, lease_expires_at = NULL, updated_at = %s WHERE id = %d AND status = %s' ) ) {
			$id = (int) $args[3];
			if ( isset( $rows[ $id ] ) && $args[4] === $rows[ $id ]['status'] ) {
				$rows[ $id ]['status']           = $args[1];
				$rows[ $id ]['lease_token_hash'] = null;
				$rows[ $id ]['lease_expires_at'] = null;
				$rows[ $id ]['updated_at']       = $args[2];
				++$count;
			}
			return $count;
		}
		if ( str_contains( $format, 'SET status = %s, lease_expires_at = NULL, submitting_since = NULL, updated_at = %s WHERE id = %d AND status = %s AND submitting_since <= %s' ) ) {
			$id = (int) $args[3];
			if ( isset( $rows[ $id ] ) && $args[4] === $rows[ $id ]['status'] && is_string( $rows[ $id ]['submitting_since'] ) && $rows[ $id ]['submitting_since'] <= $args[5] ) {
				$rows[ $id ]['status']           = $args[1];
				$rows[ $id ]['lease_expires_at'] = null;
				$rows[ $id ]['submitting_since'] = null;
				$rows[ $id ]['updated_at']       = $args[2];
				++$count;
			}
			return $count;
		}
		if ( str_contains( $format, 'SET status = %s, submission_fingerprint = %s, submitting_since = %s, reply_json = NULL' ) ) {
			$id = (int) $args[5];
			if ( isset( $rows[ $id ] ) && 'leased' === $rows[ $id ]['status'] && $rows[ $id ]['lease_token_hash'] === $args[7] && (string) $rows[ $id ]['lease_expires_at'] >= (string) $args[8] ) {
				$rows[ $id ]['status']                 = $args[1];
				$rows[ $id ]['submission_fingerprint'] = $args[2];
				$rows[ $id ]['submitting_since']       = $args[3];
				$rows[ $id ]['reply_json']             = null;
				$rows[ $id ]['updated_at']             = $args[4];
				++$count;
			}
			return $count;
		}
		if ( str_contains( $format, 'SET status = %s, reply_json = %s, lease_expires_at = NULL, updated_at = %s WHERE id = %d AND status = %s' ) ) {
			$id = (int) $args[4];
			if ( isset( $rows[ $id ] ) && $args[5] === $rows[ $id ]['status'] ) {
				$rows[ $id ]['status']           = $args[1];
				$rows[ $id ]['reply_json']       = $args[2];
				$rows[ $id ]['lease_expires_at'] = null;
				$rows[ $id ]['updated_at']       = $args[3];
				++$count;
			}
			return $count;
		}
		if ( str_contains( $format, 'SET status = %s, lease_token_hash = NULL, lease_expires_at = NULL, updated_at = %s WHERE run_id = %d AND status IN (%s, %s)' ) ) {
			$run_id = (int) $args[3];
			foreach ( $rows as $id => $row ) {
				if ( (int) $row['run_id'] === $run_id && in_array( $row['status'], array( $args[4], $args[5] ), true ) ) {
					$rows[ $id ]['status']           = $args[1];
					$rows[ $id ]['lease_token_hash'] = null;
					$rows[ $id ]['lease_expires_at'] = null;
					$rows[ $id ]['updated_at']       = $args[2];
					++$count;
				}
			}
			return $count;
		}
		$this->last_error = 'unhandled query';
		return false;
	}

	/**
	 * Expire one lease now.
	 *
	 * @param int $batch_id Batch identifier.
	 */
	public function expire_batch( int $batch_id ): void {
		$this->rows['wp_free_library_translation_batches'][ $batch_id ]['lease_expires_at'] = gmdate( 'Y-m-d H:i:s', time() - 60 );
	}

	/**
	 * Read one run row.
	 *
	 * @param string $run_key Run key.
	 * @return array<string,mixed>|null Row.
	 */
	public function run_row( string $run_key ): ?array {
		foreach ( $this->rows['wp_free_library_translation_runs'] as $row ) {
			if ( $row['run_key'] === $run_key ) {
				return $row;
			}
		}
		return null;
	}

	/**
	 * Read one unit row.
	 *
	 * @param string $run_key Run key.
	 * @param string $unit_id Unit identifier.
	 * @return array<string,mixed>|null Row.
	 */
	public function unit_row( string $run_key, string $unit_id ): ?array {
		$run = $this->run_row( $run_key );
		if ( ! is_array( $run ) ) {
			return null;
		}
		foreach ( $this->rows['wp_free_library_translation_run_units'] as $row ) {
			if ( (int) $row['run_id'] === (int) $run['id'] && $row['unit_id'] === $unit_id ) {
				return $row;
			}
		}
		return null;
	}
}

/**
 * Finite fake authority bridge.
 */
final class Translation_Run_Test_Domain implements Free_Library_Translation_Run_Domain_Interface {
	/** @var array<int,array<string,mixed>> */
	public array $items = array();
	/** @var list<string> */
	public array $languages = array( 'pl', 'de' );
	/** @var list<string> */
	public array $disabled_languages = array();
	/** @var list<array<string,mixed>> */
	public array $saves = array();
	/** @var list<array<string,mixed>> */
	public array $publishes = array();
	/** @var list<array<string,mixed>> */
	public array $reviews = array();
	/** @var array<int,string> */
	public array $save_modes = array();
	/** @var array<int,string> */
	public array $publish_modes = array();
	/** @var array<int,string> */
	public array $review_modes = array();
	/** @var list<array<string,mixed>> */
	public array $checks = array();

	/** @var array<int,string> */
	public array $check_modes = array();
	/** @var bool */
	public bool $schema = true;

	/** @return bool */
	public function schema_ready(): bool {
		return $this->schema;
	}

	/** @param string $language Tag. */
	public function target_language_status( string $language ) {
		if ( ! in_array( $language, $this->languages, true ) ) {
			return 'missing';
		}
		return in_array( $language, $this->disabled_languages, true ) ? 'disabled' : 'enabled';
	}

	/**
	 * @param int $item_id Item.
	 * @param int $actor Actor.
	 */
	public function can_edit_item( int $item_id, int $actor ): bool {
		$item = $this->items[ $item_id ] ?? null;
		return is_array( $item ) && in_array( $actor, $item['allowed'] ?? array(), true );
	}

	/**
	 * @param int    $item_id Item.
	 * @param string $target Target.
	 * @param int    $actor Actor.
	 * @return array<string,mixed>|WP_Error
	 */
	public function snapshot( int $item_id, string $target, int $actor ) {
		$item = $this->items[ $item_id ] ?? null;
		if ( ! is_array( $item ) || ! in_array( $actor, $item['allowed'] ?? array(), true ) ) {
			return new WP_Error( 'translation_unit_unavailable', '', array( 'status' => 404, 'reason' => 'unavailable' ) );
		}
		if ( 'unavailable' === ( $item['kind'] ?? '' ) ) {
			return new WP_Error( 'catalogue_unavailable', '', array( 'status' => 503, 'reason' => 'unavailable' ) );
		}
		if ( 'owned' === ( $item['kind'] ?? 'standalone' ) ) {
			return new WP_Error( 'translation_unit_lms_owned', '', array( 'status' => 409, 'reason' => 'lms_owned' ) );
		}
		if ( 'ambiguous' === ( $item['kind'] ?? '' ) ) {
			return new WP_Error( 'translation_unit_ambiguous', '', array( 'status' => 409, 'reason' => 'ambiguous' ) );
		}
		$language = (string) ( $item['language'] ?? 'en' );
		if ( 'und' === $language ) {
			return new WP_Error( 'translation_unit_source_undefined', '', array( 'status' => 409, 'reason' => 'source_undefined' ) );
		}
		if ( $language === $target ) {
			return new WP_Error( 'translation_unit_target_matches_source', '', array( 'status' => 409, 'reason' => 'target_matches_source' ) );
		}
		$person = $item['person_state'] ?? array(
			'working'          => 'person' === ( $item['translation']['working_written_as'] ?? '' ),
			'working_passages' => array(),
			'live_passages'    => array(),
		);
		return array(
			'item_id'           => $item_id,
			'source_language'   => $language,
			'source_hash'       => (string) $item['hash'],
			'expected_revision' => (int) ( $item['translation']['content_revision'] ?? 0 ),
			'title'             => (string) $item['title'],
			'description'       => (string) $item['description'],
			'field_hashes'      => self::hashes( $item ),
			'translation'       => $item['translation'] ?? null,
			'authors'           => $item['authors'] ?? array(),
			'item_type'         => $item['type'] ?? '',
			'collections'       => $item['collections'] ?? array(),
			'person'            => $person,
			'check'             => self::check_input( $item, $person, $item_id ),
		);
	}

	/**
	 * The text under check of one fixture item, decided by the canonical rule.
	 *
	 * @param array<string,mixed> $item    Item.
	 * @param array<string,mixed> $person  Person's evidence.
	 * @param int                 $item_id Item identifier.
	 * @return array<string,mixed> Check input.
	 */
	private static function check_input( array $item, array $person = array(), int $item_id = 0 ): array {
		$translation = is_array( $item['translation'] ?? null ) ? $item['translation'] : array();
		$live        = is_array( $item['live_version'] ?? null ) ? $item['live_version'] : null;
		$translation['item_id'] = $item_id;
		$fields = array_values(
			array_unique(
				array_merge(
					is_array( $person['working_passages'] ?? null ) ? $person['working_passages'] : array(),
					is_array( $person['live_passages'] ?? null ) ? $person['live_passages'] : array()
				)
			)
		);
		return Free_Library_Translation_Run_Domain::check_input(
			$translation,
			$live,
			array(
				'title'       => (string) ( $item['title'] ?? '' ),
				'description' => (string) ( $item['description'] ?? '' ),
			),
			$fields
		);
	}

	/**
	 * Read one page of check candidates.
	 *
	 * @param array<string,mixed> $selector Check selector.
	 * @param int                 $after    After.
	 * @param int                 $examine  Examine.
	 * @param string              $source   Source language.
	 * @param int                 $actor    Actor.
	 * @return list<array<string,mixed>>
	 */
	public function check_selector_items( array $selector, int $after, int $examine, string $source, int $actor ): array {
		unset( $selector, $actor );
		$rows = array();
		$ids  = array_keys( $this->items );
		sort( $ids, SORT_NUMERIC );
		foreach ( $ids as $item_id ) {
			if ( (int) $item_id <= $after ) {
				continue;
			}
			if ( count( $rows ) >= $examine ) {
				break;
			}
			$item = $this->items[ $item_id ];
			if ( (string) ( $item['language'] ?? 'en' ) !== $source ) {
				continue;
			}
			if ( empty( $item['state']['unchecked'] ) ) {
				continue;
			}
			$person = $item['person_state'] ?? array();
			$rows[] = array(
				'item_id' => (int) $item_id,
				'person'  => $person,
				'check'   => self::check_input( $item, $person, (int) $item_id ),
			);
		}
		return $rows;
	}

	/**
	 * Count the unchecked fixture items.
	 *
	 * @param array<string,mixed> $selector Check selector.
	 * @param string              $source   Source language.
	 * @param int                 $actor    Actor.
	 * @return array{counts:array<string,int>,total:int}
	 */
	public function check_selector_overview( array $selector, string $source, int $actor ): array {
		unset( $selector, $actor );
		$count = 0;
		foreach ( $this->items as $item ) {
			if ( (string) ( $item['language'] ?? 'en' ) !== $source ) {
				continue;
			}
			if ( empty( $item['state']['unchecked'] ) ) {
				continue;
			}
			++$count;
		}
		return array(
			'counts' => array( 'unchecked' => $count ),
			'total'  => $count,
		);
	}

	/**
	 * @param array<string,mixed> $item Item.
	 * @return array<string,string>
	 */
	private static function hashes( array $item ): array {
		return array(
			'title'       => hash( 'sha256', IARF_Translation_Contract_V1::canonical_json( array( 'format' => 'plain', 'text' => (string) $item['title'] ) ) ),
			'description' => hash( 'sha256', IARF_Translation_Contract_V1::canonical_json( array( 'format' => 'html', 'text' => (string) $item['description'] ) ) ),
		);
	}

	/**
	 * @param int    $item_id Item.
	 * @param string $target Target.
	 * @param string $title Title.
	 * @param string $description Description.
	 * @param string $source_hash Hash.
	 * @param int    $expected_revision Revision.
	 * @return array<string,mixed>|WP_Error
	 */
	public function save( int $item_id, string $target, string $title, string $description, string $source_hash, int $expected_revision, bool $replace_person_version = false ) {
		$this->saves[] = compact( 'item_id', 'target', 'title', 'description', 'source_hash', 'expected_revision', 'replace_person_version' );
		$mode          = $this->save_modes[ $item_id ] ?? 'ok';
		if ( 'person' === $mode ) {
			return new WP_Error( 'person_version', '', array( 'status' => 409 ) );
		}
		if ( 'conflict' === $mode ) {
			return new WP_Error( 'localization_revision_conflict', '', array( 'status' => 409 ) );
		}
		if ( 'failed' === $mode ) {
			return new WP_Error( 'localization_create_failed', '', array( 'status' => 400 ) );
		}
		if ( 'infra' === $mode ) {
			return new WP_Error( 'localization_save_failed', '', array( 'status' => 500 ) );
		}
		$translation = $this->items[ $item_id ]['translation'] ?? array();
		$this->items[ $item_id ]['translation'] = array_merge(
			is_array( $translation ) ? $translation : array(),
			array(
				'title'                 => $title,
				'description'           => $description,
				'content_revision'      => $expected_revision + 1,
				'published_revision'    => (int) ( $translation['published_revision'] ?? 0 ),
				'published_title'       => (string) ( $translation['published_title'] ?? '' ),
				'published_description' => (string) ( $translation['published_description'] ?? '' ),
				'working_written_as'    => 'model',
				'field_hashes'          => self::hashes( $this->items[ $item_id ] ),
				'working_unit_hashes'   => (string) json_encode( self::hashes( $this->items[ $item_id ] ), JSON_THROW_ON_ERROR ),
			)
		);
		return array( 'content_revision' => $expected_revision + 1, 'provenance' => 'mcp' );
	}

	/**
	 * @param int    $item_id Item.
	 * @param string $target Target.
	 * @param string $title Title.
	 * @param string $description Description.
	 * @param string $source_hash Hash.
	 * @param int    $owner Owner.
	 * @param string $worker Worker.
	 * @return array<string,mixed>|WP_Error
	 */
	public function publish( int $item_id, string $target, string $title, string $description, string $source_hash, int $owner, string $worker, bool $replace_person_version = false, int $expected_revision = 0 ) {
		$this->publishes[] = compact( 'item_id', 'target', 'title', 'description', 'source_hash', 'owner', 'worker', 'replace_person_version', 'expected_revision' );
		// The canonical service publishes only a row that already exists; a run
		// creates the working text first, exactly as publish_localization() needs.
		if ( ! is_array( $this->items[ $item_id ]['translation'] ?? null ) ) {
			$item    = is_array( $this->items[ $item_id ] ?? null ) ? $this->items[ $item_id ] : array();
			$created = $this->save( $item_id, $target, $title, $description, $source_hash, (int) ( $item['content_revision'] ?? 0 ) );
			if ( is_wp_error( $created ) || ! is_array( $this->items[ $item_id ]['translation'] ?? null ) ) {
				return new WP_Error( 'localization_not_found', '', array( 'status' => 404 ) );
			}
		}
		$mode              = $this->publish_modes[ $item_id ] ?? 'ok';
		if ( 'person' === $mode ) {
			return new WP_Error( 'person_version', '', array( 'status' => 409 ) );
		}
		if ( 'refuse' === $mode ) {
			return new WP_Error( 'review_forbidden', '', array( 'status' => 403 ) );
		}
		if ( 'infra' === $mode ) {
			return new WP_Error( 'localization_save_failed', '', array( 'status' => 500 ) );
		}
		$translation = $this->items[ $item_id ]['translation'] ?? array();
		$next_version = (int) ( $translation['published_version_id'] ?? 0 ) + 1;
		$this->items[ $item_id ]['live_version'] = array(
			'id'            => $next_version,
			'mode'          => 'model',
			'machine_check' => null,
			'unit_hashes'   => null,
			'replaced_at'   => null,
		);
		$this->items[ $item_id ]['translation'] = array_merge(
			is_array( $translation ) ? $translation : array(),
			array(
				'title'                 => $title,
				'description'           => $description,
				'content_revision'      => (int) ( $translation['content_revision'] ?? 0 ) + 1,
				'published_version_id'  => $next_version,
				'published_revision'    => (int) ( $translation['published_revision'] ?? 0 ) + 1,
				'published_mode'        => 'model',
				'published_title'       => $title,
				'published_description' => $description,
				'working_written_as'    => 'model',
				'field_hashes'          => self::hashes( $this->items[ $item_id ] ),
			)
		);
		return array( 'content_revision' => (int) ( $translation['content_revision'] ?? 0 ) + 1, 'published_version_id' => 1, 'workflow_status' => 'published' );
	}

	/**
	 * @param int    $item_id Item.
	 * @param string $target Target.
	 * @param int    $revision Revision.
	 * @param string|null $worker Handing worker, or null.
	 * @return array<string,mixed>|WP_Error
	 */
	public function transition_in_review( int $item_id, string $target, int $revision, ?string $worker = null ) {
		$mode        = $this->review_modes[ $item_id ] ?? 'ok';
		$translation = $this->items[ $item_id ]['translation'] ?? array();
		if ( 'conflict' === $mode || 'in_review' === (string) ( $translation['workflow_status'] ?? '' ) ) {
			return new WP_Error( 'localization_transition_conflict', '', array( 'status' => 409 ) );
		}
		if ( 'infra' === $mode ) {
			return new WP_Error( 'localization_transition_failed', '', array( 'status' => 500 ) );
		}
		$this->reviews[]                         = compact( 'item_id', 'target', 'revision', 'worker' );
		$translation['workflow_status']          = 'in_review';
		$this->items[ $item_id ]['translation']  = $translation;
		return array( 'content_revision' => $revision + 1, 'workflow_status' => 'in_review' );
	}

	/**
	 * @param int                 $item_id Item.
	 * @param string              $target Target.
	 * @param int                 $version_id Version.
	 * @param array<string,mixed> $check Check.
	 * @return array<string,mixed>|WP_Error
	 */
	public function record_check( int $item_id, string $target, int $version_id, array $check ) {
		$mode = $this->check_modes[ $item_id ] ?? 'ok';
		if ( 'infra' === $mode ) {
			return new WP_Error( 'localization_save_failed', '', array( 'status' => 500 ) );
		}
		$live = is_array( $this->items[ $item_id ]['live_version'] ?? null ) ? $this->items[ $item_id ]['live_version'] : array();
		if (
			'stale' === $mode
			|| $version_id < 1
			|| (int) ( $live['id'] ?? 0 ) !== $version_id
			|| 'model' !== (string) ( $live['mode'] ?? 'model' )
			|| null !== ( $live['machine_check'] ?? null )
		) {
			return new WP_Error( 'translation_version_not_current', '', array( 'status' => 409 ) );
		}
		$this->checks[] = compact( 'item_id', 'target', 'version_id', 'check' );
		$this->items[ $item_id ]['live_version']['machine_check'] = (string) json_encode( $check, JSON_THROW_ON_ERROR );
		if ( isset( $this->items[ $item_id ]['state'] ) ) {
			$this->items[ $item_id ]['state']['unchecked'] = false;
		}
		return array(
			'item_id'       => $item_id,
			'language_code' => $target,
			'version_id'    => $version_id,
		);
	}

	/**
	 * @param int $low Low.
	 * @param int $high High.
	 * @return list<int>
	 */
	public function item_ids_between( int $low, int $high ): array {
		$ids = array();
		foreach ( array_keys( $this->items ) as $item_id ) {
			if ( (int) $item_id >= $low && (int) $item_id <= $high ) {
				$ids[] = (int) $item_id;
			}
		}
		sort( $ids, SORT_NUMERIC );
		return $ids;
	}

	/** @return int */
	public function largest_item_id(): int {
		$ids = array_map( 'intval', array_keys( $this->items ) );
		return array() === $ids ? 0 : max( $ids );
	}

	/** @return array{name:string,kinds:list<string>,max_limit:int} */
	public function selector_owner(): array {
		return array(
			'name'      => 'library',
			'kinds'     => array( 'book' ),
			'max_limit' => 200,
		);
	}

	/**
	 * @param array<string,mixed> $selector Selector.
	 * @param int                 $after After.
	 * @param int                 $examine Examine.
	 * @param int                 $actor Actor.
	 * @return list<array<string,mixed>>
	 */
	public function selector_items( array $selector, int $after, int $examine, string $source, int $actor ): array {
		unset( $selector, $actor );
		$rows = array();
		$ids  = array_keys( $this->items );
		sort( $ids, SORT_NUMERIC );
		foreach ( $ids as $item_id ) {
			if ( (int) $item_id <= $after ) {
				continue;
			}
			if ( count( $rows ) >= $examine ) {
				break;
			}
			$item = $this->items[ $item_id ];
			if ( (string) ( $item['language'] ?? 'en' ) !== $source ) {
				continue;
			}
			$rows[] = array(
				'item_id' => (int) $item_id,
				'state'   => $item['state'] ?? array( 'missing' => true, 'source_changed' => false ),
				'person'  => $item['person_state'] ?? array(),
			);
		}
		return $rows;
	}

	/**
	 * @param array<string,mixed> $selector Selector.
	 * @param bool                $replace Replace.
	 * @param int                 $actor Actor.
	 * @return array{counts:array<string,int>,total:int}
	 */
	public function selector_overview( array $selector, bool $replace, string $source, int $actor ): array {
		unset( $actor );
		$counts = array( 'missing' => 0, 'source_changed' => 0 );
		$total  = 0;
		foreach ( $this->items as $item ) {
			if ( (string) ( $item['language'] ?? 'en' ) !== $source ) {
				continue;
			}
			$state = $item['state'] ?? array( 'missing' => true, 'source_changed' => false );
			$person = $item['person_state'] ?? array();
			$skip   = ! $replace && ( ! empty( $person['working'] ) || ( $this->all_live_passages( $person ) && ! empty( $person['live_passages'] ) ) );
			if ( $skip ) {
				continue;
			}
			$counted = false;
			foreach ( $counts as $name => $value ) {
				if ( in_array( $name, $selector['states'], true ) && ! empty( $state[ $name ] ) ) {
					++$counts[ $name ];
					$counted = true;
				}
			}
			if ( $counted ) {
				++$total;
			}
		}
		return array( 'counts' => $counts, 'total' => $total );
	}

	/**
	 * @param array<string,mixed> $person Person state.
	 * @return bool Whether every non-empty live field is a person's passage.
	 */
	private function all_live_passages( array $person ): bool {
		$passages = is_array( $person['live_passages'] ?? null ) ? $person['live_passages'] : array();
		return array() !== $passages;
	}

	/**
	 * @param string $target Target.
	 * @param int    $actor Actor.
	 * @return array<string,int>
	 */
	public function overview( string $target, int $actor ): array {
		$counts = array(
			'eligible'  => 0,
			'missing'   => 0,
			'draft'     => 0,
			'in_review' => 0,
			'published' => 0,
			'stale'     => 0,
		);
		foreach ( array_keys( $this->items ) as $item_id ) {
			if ( is_wp_error( $this->snapshot( (int) $item_id, $target, $actor ) ) ) {
				continue;
			}
			++$counts['eligible'];
		}
		return $counts;
	}
}

$failures = 0;
$checks   = 0;

/**
 * @param bool   $condition Condition.
 * @param string $message Message.
 */
function tr_assert( bool $condition, string $message ): void {
	++$GLOBALS['checks'];
	if ( ! $condition ) {
		++$GLOBALS['failures'];
		fwrite( STDERR, "FAIL: {$message}\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Standalone fixture writes failures to STDERR.
	}
}

/**
 * @param mixed  $value Result.
 * @param string $code Expected error code.
 */
function tr_error( $value, string $code ): bool {
	return $value instanceof WP_Error && $value->get_error_code() === $code;
}

/** @return array{0:Translation_Run_Test_DB,1:Translation_Run_Test_Domain,2:Free_Library_Translation_Run_Service} */
function tr_setup(): array {
	$GLOBALS['tr_current_user']   = 1;
	$GLOBALS['tr_admins']         = array( 3 => true );
	$GLOBALS['tr_editors']        = array( 1 => true, 3 => true );
	$GLOBALS['tr_salt']           = str_repeat( 'salt', 16 );
	$GLOBALS['tr_feature']        = true;
	$GLOBALS['tr_migration']      = true;
	$GLOBALS['tr_tables_ready']   = true;
	$GLOBALS['tr_units_missing']  = false;
	$GLOBALS['tr_columns_broken'] = false;
	$GLOBALS['tr_filters']        = array();
	$db                           = new Translation_Run_Test_DB();
	$domain                       = new Translation_Run_Test_Domain();
	for ( $id = 1; $id <= 40; $id++ ) {
		$domain->items[ $id ] = array(
			'language'    => 'en',
			'title'       => 'Source ' . $id,
			'description' => '<p>Hello <strong>world</strong> ' . $id . '</p>',
			'hash'        => hash( 'sha256', 'source-' . $id ),
			'kind'        => 'standalone',
			'allowed'     => array( 1 ),
			'authors'     => array( 'Jane Smith' ),
			'type'        => 'Book',
			'collections' => array( 'Collection ' . $id ),
		);
	}
	return array( $db, $domain, new Free_Library_Translation_Run_Service( $db, $domain ) );
}

/**
 * Return the packet a summary reply handed out under `next`.
 *
 * @param array<string,mixed> $reply Start, submit, claim or packet reply.
 * @return array<string,mixed> Lease-and-packet shaped array.
 */
function tr_lease( array $reply ): array {
	return isset( $reply['next'] ) && is_array( $reply['next'] ) ? $reply['next'] : $reply;
}

/**
 * Return the sorted item ids of a run's stored non-probe units.
 *
 * @param Translation_Run_Test_DB $db      Database double.
 * @param string                  $run_key Run key.
 * @return list<int>
 */
function tr_run_item_ids( Translation_Run_Test_DB $db, string $run_key ): array {
	$run = $db->run_row( $run_key );
	$ids = array();
	foreach ( $db->rows['wp_free_library_translation_run_units'] as $row ) {
		if ( (int) ( $row['run_id'] ?? 0 ) !== (int) ( $run['id'] ?? 0 ) || ! empty( $row['probe'] ) || (int) ( $row['item_id'] ?? 0 ) < 1 ) {
			continue;
		}
		$ids[] = (int) $row['item_id'];
	}
	$ids = array_values( array_unique( $ids ) );
	sort( $ids, SORT_NUMERIC );
	return $ids;
}

/**
 * Build one valid result for a packet.
 *
 * @param array<string,mixed> $packet Packet-shaped reply.
 * @param string              $suffix Suffix for titles.
 * @return array<string,mixed>
 */
function tr_result( array $packet, string $suffix = '' ): array {
	$items = array();
	foreach ( tr_lease( $packet )['units'] as $unit ) {
		$id = (string) preg_replace( '/^.*:([0-9]+):.*$/', '$1', (string) $unit['unit_id'] );
		if ( str_ends_with( (string) $unit['unit_id'], ':title' ) ) {
			$text = 'Tytuł ' . $suffix . $id;
		} else {
			$text = '<p>Witaj <strong>świecie</strong> ' . $id . '</p>';
		}
		$items[] = array( 'unit_id' => $unit['unit_id'], 'text' => $text );
	}
	return array( 'kind' => 'library_item_metadata_translation', 'items' => $items );
}

/**
 * Replace one result item's text.
 *
 * @param array<string,mixed> $result Result.
 * @param string              $unit_id Unit id.
 * @param string              $text New text.
 * @return array<string,mixed>
 */
function tr_with_text( array $result, string $unit_id, string $text ): array {
	foreach ( $result['items'] as &$item ) {
		if ( $item['unit_id'] === $unit_id ) {
			$item['text'] = $text;
		}
	}
	unset( $item );
	return $result;
}


/**
 * Fingerprint one item's English fields as the localization record does.
 *
 * @param array<string,mixed> $item Item with title and description.
 * @return array<string,string> Field => fingerprint.
 */
function tr_hashes( array $item ): array {
	return array(
		'title'       => hash( 'sha256', IARF_Translation_Contract_V1::canonical_json( array( 'format' => 'plain', 'text' => (string) $item['title'] ) ) ),
		'description' => hash( 'sha256', IARF_Translation_Contract_V1::canonical_json( array( 'format' => 'html', 'text' => (string) $item['description'] ) ) ),
	);
}

/**
 * Give one fixture item a live text a model published.
 *
 * @param Translation_Run_Test_Domain $domain    Domain double.
 * @param int                         $item_id   Item identifier.
 * @param array<string,mixed>         $overrides Translation fields to replace.
 */
function tr_make_live( Translation_Run_Test_Domain $domain, int $item_id, array $overrides = array() ): void {
	$english     = array(
		'title'       => (string) $domain->items[ $item_id ]['title'],
		'description' => (string) $domain->items[ $item_id ]['description'],
	);
	$translation = array_merge(
		array(
			'title'                 => 'Tytuł ' . $item_id,
			'description'           => '<p>Przetłumaczony <strong>opis</strong> ' . $item_id . '</p>',
			'content_revision'      => 4,
			'published_revision'    => 4,
			'published_title'       => 'Tytuł ' . $item_id,
			'published_description' => '<p>Przetłumaczony <strong>opis</strong> ' . $item_id . '</p>',
			'published_version_id'  => 7,
			'published_mode'        => 'model',
			'working_written_as'    => 'model',
			'workflow_status'       => 'published',
			'field_hashes'          => tr_hashes( $english ),
			'working_unit_hashes'   => (string) json_encode( tr_hashes( $english ), JSON_THROW_ON_ERROR ),
		),
		$overrides
	);
	$domain->items[ $item_id ]['translation']  = $translation;
	$domain->items[ $item_id ]['live_version'] = array(
		'id'            => (int) $translation['published_version_id'],
		'mode'          => (string) $translation['published_mode'],
		'machine_check' => null,
		'unit_hashes'   => (string) json_encode( tr_hashes( $english ), JSON_THROW_ON_ERROR ),
		'replaced_at'   => null,
	);
}

/**
 * Give one fixture item a model's working draft.
 *
 * @param Translation_Run_Test_Domain $domain    Domain double.
 * @param int                         $item_id   Item identifier.
 * @param array<string,mixed>         $overrides Translation fields to replace.
 */
function tr_make_draft( Translation_Run_Test_Domain $domain, int $item_id, array $overrides = array() ): void {
	$english                                   = array(
		'title'       => (string) $domain->items[ $item_id ]['title'],
		'description' => (string) $domain->items[ $item_id ]['description'],
	);
	$domain->items[ $item_id ]['translation'] = array_merge(
		array(
			'title'               => 'Wersja robocza ' . $item_id,
			'description'         => '<p>Wersja robocza <strong>opis</strong> ' . $item_id . '</p>',
			'content_revision'    => 2,
			'published_revision'  => 0,
			'published_title'     => '',
			'published_description' => '',
			'published_version_id' => 0,
			'published_mode'      => '',
			'working_written_as'  => 'model',
			'workflow_status'     => 'draft',
			'working_unit_hashes' => (string) json_encode( tr_hashes( $english ), JSON_THROW_ON_ERROR ),
		),
		$overrides
	);
}

/**
 * Start one check run.
 *
 * @param Free_Library_Translation_Run_Service $service Run service.
 * @param array<string,mixed>                  $args    Start arguments.
 */
function tr_check_start( Free_Library_Translation_Run_Service $service, array $args = array() ) {
	return $service->execute(
		'start',
		$args + array(
			'pass'            => 'check',
			'item_ids'        => array( 1 ),
			'target_language' => 'pl',
			'idempotency_key' => 'check-start-key',
		),
		1
	);
}


/**
 * Build one valid check result for a packet.
 *
 * @param array<string,mixed> $packet   Packet-shaped reply.
 * @param string              $verdict  Verdict for every unit.
 * @param array<string,string> $texts   Corrected text by unit id.
 * @return array<string,mixed>
 */
function tr_check_result( array $packet, string $verdict = 'right', array $texts = array() ): array {
	$items = array();
	foreach ( tr_lease( $packet )['units'] as $unit ) {
		$item = array(
			'unit_id' => $unit['unit_id'],
			'verdict' => $verdict,
		);
		if ( 'corrected' === $verdict ) {
			$item['text'] = $texts[ $unit['unit_id'] ] ?? tr_corrected_text( $unit );
		}
		if ( 'doubtful' === $verdict ) {
			$item['note'] = 'Nie jestem pewien';
		}
		$items[] = $item;
	}
	return array( 'kind' => 'library_item_metadata_translation', 'items' => $items );
}

/**
 * A correction of one packet unit that keeps its markup skeleton.
 *
 * @param array<string,mixed> $unit Packet unit.
 * @return string Corrected text.
 */
function tr_corrected_text( array $unit ): string {
	$current = (string) ( $unit['current']['text'] ?? '' );
	if ( str_ends_with( (string) $unit['unit_id'], ':title' ) ) {
		return 'Poprawiony ' . $current;
	}
	return (string) preg_replace( '/>([^<]*)/', '>Poprawiony $1', $current, 1 );
}


/**
 * Replace one check result item's verdict and note.
 *
 * @param array<string,mixed> $result  Check result.
 * @param string              $unit_id Unit id.
 * @param string              $verdict Verdict.
 * @param string|null         $note    Note, or null for none.
 * @return array<string,mixed>
 */
function tr_set_verdict( array $result, string $unit_id, string $verdict, ?string $note = null ): array {
	foreach ( $result['items'] as $index => $item ) {
		if ( $item['unit_id'] !== $unit_id ) {
			continue;
		}
		$result['items'][ $index ] = array(
			'unit_id' => $unit_id,
			'verdict' => $verdict,
		);
		if ( 'corrected' === $verdict ) {
			$result['items'][ $index ]['text'] = (string) ( $item['text'] ?? '' );
		}
		if ( null !== $note ) {
			$result['items'][ $index ]['note'] = $note;
		}
	}
	return $result;
}


/**
 * Give the first items a live text a model published.
 *
 * @param Translation_Run_Test_Domain $domain Domain double.
 * @param int                         $count  How many items.
 */
function tr_make_live_all( Translation_Run_Test_Domain $domain, int $count ): void {
	for ( $id = 1; $id <= $count; $id++ ) {
		if ( ! isset( $domain->items[ $id ] ) ) {
			$domain->items[ $id ] = array(
				'language'    => 'en',
				'title'       => 'Source ' . $id,
				'description' => '<p>Hello <strong>world</strong> ' . $id . '</p>',
				'hash'        => hash( 'sha256', 'source-' . $id ),
				'kind'        => 'standalone',
				'allowed'     => array( 1 ),
				'authors'     => array( 'Jane Smith' ),
				'type'        => 'Book',
				'collections' => array( 'Collection ' . $id ),
			);
		}
		tr_make_live( $domain, $id );
	}
}


/**
 * Replace one check result item's verdict by unit id, keeping its text.
 *
 * @param array<string,mixed> $result  Check result.
 * @param string              $unit_id Unit id.
 * @param string              $verdict Verdict.
 * @param string|null         $note    Note, or null.
 * @return array<string,mixed>
 */
function tr_set_result( array $result, string $unit_id, string $verdict, ?string $note = null ): array {
	return tr_set_verdict( $result, $unit_id, $verdict, $note );
}

/** @return array<string,mixed> */
function tr_start( Free_Library_Translation_Run_Service $service, array $args = array() ) {
	return $service->execute( 'start', $args + array( 'item_ids' => array( 1 ), 'target_language' => 'pl', 'idempotency_key' => 'start-key-1' ), 1 );
}

/** @param array<string,mixed> $start */
function tr_claim( Free_Library_Translation_Run_Service $service, array $start, array $extra = array() ) {
	return $service->execute( 'claim', $extra + array( 'run' => $start['run_key'] ), 1 );
}

/**
 * @param array<string,mixed> $start Run summary.
 * @param array<string,mixed> $lease Lease.
 * @return array<string,mixed> Batch action arguments.
 */
function tr_args( array $start, array $lease ): array {
	$lease = tr_lease( $lease );
	return array(
		'run'         => $start['run_key'],
		'batch'       => $lease['batch_id'],
		'lease_token' => $lease['lease_token'],
	);
}

if ( in_array( '--revision-1', $argv, true ) || in_array( '--revision-2', $argv, true ) ) {
	list( $db, $domain, $service ) = tr_setup();
	$label = in_array( '--revision-2', $argv, true ) ? 'a revision-2' : 'a revision-1';
	tr_assert( tr_error( tr_start( $service ), 'translation_runs_not_ready' ), $label . ' helper reports not ready without a fatal.' );
	tr_assert( ! Free_Library_Translation_Runs_Schema::contract_ready(), $label . ' helper is not treated as ready.' );
	tr_assert( array() === $db->rows['wp_free_library_translation_runs'], $label . ' helper stores no run.' );
	fwrite( STDOUT, "Translation run contract revision: {$checks} checks, {$failures} failures.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Standalone fixture prints its summary.
	exit( $failures > 0 ? 1 : 0 );
}

if ( in_array( '--revision-3-no-selector', $argv, true ) ) {
	list( $db, $domain, $service ) = tr_setup();
	tr_assert( tr_error( tr_start( $service ), 'translation_runs_not_ready' ), 'a revision 4 helper without selector reports not ready.' );
	tr_assert( ! Free_Library_Translation_Runs_Schema::contract_ready(), 'a revision 4 helper without selector is not treated as ready.' );
	tr_assert( array() === $db->rows['wp_free_library_translation_runs'], 'the incomplete helper stores no run.' );
	fwrite( STDOUT, "Translation run contract revision: {$checks} checks, {$failures} failures.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Standalone fixture prints its summary.
	exit( $failures > 0 ? 1 : 0 );
}

if ( in_array( '--revision-4-no-probes', $argv, true ) ) {
	list( $db, $domain, $service ) = tr_setup();
	tr_assert( Free_Library_Translation_Runs_Schema::contract_ready(), 'a revision 4 helper with the check builders is ready for translation.' );
	tr_assert( ! Free_Library_Translation_Runs_Schema::check_ready(), 'a revision 4 helper without the probe chooser is not ready for a check run.' );
	tr_assert( tr_error( $service->execute( 'start', array( 'selector' => array( 'pass' => 'check', 'states' => array( 'unchecked' ) ), 'target_language' => 'pl', 'idempotency_key' => 'check-not-ready' ), 1 ), 'translation_pass_unavailable' ), 'a check start is refused while its contract is unavailable.' );
	tr_assert( tr_error( $service->execute( 'overview', array( 'selector' => array( 'pass' => 'check', 'states' => array( 'unchecked' ) ), 'target_language' => 'pl' ), 1 ), 'translation_pass_unavailable' ), 'a check overview is refused while its contract is unavailable.' );
	fwrite( STDOUT, "Translation run contract revision: {$checks} checks, {$failures} failures.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Standalone fixture prints its summary.
	exit( $failures > 0 ? 1 : 0 );
}

// Readiness gates.
[ $db, $domain, $service ] = tr_setup();
$GLOBALS['tr_feature']    = false;
tr_assert( tr_error( tr_start( $service ), 'translation_runs_disabled' ), 'disabled option refuses the run.' );

[ $db, $domain, $service ] = tr_setup();
$GLOBALS['tr_migration'] = false;
tr_assert( tr_error( tr_start( $service ), 'translation_runs_not_ready' ), 'missing localization migration refuses the run.' );

[ $db, $domain, $service ] = tr_setup();
$domain->schema = false;
tr_assert( tr_error( tr_start( $service ), 'translation_runs_not_ready' ), 'missing localization schema refuses the run.' );

[ $db, $domain, $service ] = tr_setup();
$GLOBALS['tr_tables_ready'] = false;
tr_assert( tr_error( tr_start( $service ), 'translation_runs_not_ready' ), 'missing run tables refuse the run.' );

[ $db, $domain, $service ] = tr_setup();
$GLOBALS['tr_units_missing'] = true;
tr_assert( tr_error( tr_start( $service ), 'translation_runs_not_ready' ), 'a missing run units table refuses the run.' );

[ $db, $domain, $service ] = tr_setup();
$GLOBALS['tr_columns_broken'] = true;
tr_assert( tr_error( tr_start( $service ), 'translation_runs_not_ready' ), 'missing run columns refuse the run.' );
$GLOBALS['tr_columns_broken'] = false;

// An undefined source language would select items every snapshot refuses (LIB-R-578).
[ $db, $domain, $service ] = tr_setup();
tr_assert( tr_error( $service->execute( 'start', array( 'item_ids' => array( 1 ), 'target_language' => 'pl', 'source_language' => 'und', 'idempotency_key' => 'und-source-key' ), 1 ), 'translation_source_language_invalid' ), 'an undefined source language is refused before it selects items.' );

// A unit is one field of one item, and the manifest is a revision 4 one.
[ $db, $domain, $service ] = tr_setup();
$start                     = tr_start( $service, array( 'claim' => false, 'item_ids' => array( 1 ) ) );
$run_row                   = $db->run_row( $start['run_key'] );
$options                   = json_decode( (string) $run_row['options_json'], true, 64, JSON_THROW_ON_ERROR );
$manifest                  = Free_Library_Translation_Runs_Schema::lean_manifest( $options['lean'] );
tr_assert( 1 === $start['selected'] && 'open' === $start['status'] && 2 === $start['left'], 'one item starts two pending units.' );
tr_assert( 'translate' === ( $manifest['pass'] ?? null ) && array( 'text' => 'plain' ) === $manifest['fields'], 'the frozen manifest is revision 4 with one plain field.' );
tr_assert( 'draft' === $options['ending'] && true === (bool) $options['units_table'], 'a list start freezes its ending and the units table.' );
tr_assert( null === $db->unit_row( $start['run_key'], 'library-item:1:title' )['batch_id'], 'a start with claim=false leases nothing.' );
tr_assert( array() === $db->rows['wp_free_library_translation_batches'], 'a start with claim=false writes no batch.' );

// A failed unit insert rolls the whole start back instead of leaving a replayable partial run (LIB-R-667).
[ $db, $domain, $service ] = tr_setup();
$runs_before            = count( $db->rows['wp_free_library_translation_runs'] );
$units_before           = count( $db->rows['wp_free_library_translation_run_units'] );
$db->fail_unit_writes   = true;
$failed_start           = tr_start( $service, array( 'claim' => false, 'item_ids' => array( 1 ), 'idempotency_key' => 'partial-start-key' ) );
$db->fail_unit_writes   = false;
tr_assert( tr_error( $failed_start, 'translation_run_storage_failed' ), 'a failed unit insert fails the start.' );
tr_assert( $runs_before === count( $db->rows['wp_free_library_translation_runs'] ) && $units_before === count( $db->rows['wp_free_library_translation_run_units'] ), 'a failed start leaves no run or unit behind.' );
$retried = tr_start( $service, array( 'claim' => false, 'item_ids' => array( 1 ), 'idempotency_key' => 'partial-start-key' ) );
tr_assert( is_array( $retried ) && 2 === $retried['left'] && null !== $db->unit_row( $retried['run_key'], 'library-item:1:title' ), 'a retry after a failed start starts the whole run instead of replaying a partial one.' );
tr_assert( tr_error( $service->execute( 'start', array( 'item_ids' => array( 1 ), 'target_language' => 'pl', 'source_language' => 'und', 'idempotency_key' => 'und-source-key' ), 1 ), 'translation_source_language_invalid' ), 'an undefined source language is refused before selection (LIB-R-578).' );

// A finished run is deletable by its owner; an open one is not (LIB-R-677).
[ $db, $domain, $service ] = tr_setup();
$open_start = tr_start( $service, array( 'claim' => false, 'item_ids' => array( 1 ), 'idempotency_key' => 'delete-open-key' ) );
tr_assert( tr_error( $service->execute( 'delete', array( 'run' => $open_start['run_key'] ), 1 ), 'translation_run_open' ), 'an open run is not deleted.' );
$service->execute( 'cancel', array( 'run' => $open_start['run_key'] ), 1 );
$run_id  = (int) ( $db->run_row( $open_start['run_key'] )['id'] ?? 0 );
$deleted = $service->execute( 'delete', array( 'run' => $open_start['run_key'] ), 1 );
tr_assert( is_array( $deleted ) && true === ( $deleted['deleted'] ?? null ) && null === $db->run_row( $open_start['run_key'] ), 'a cancelled run is deleted.' );
tr_assert( array() === array_filter( $db->rows['wp_free_library_translation_run_units'], static fn( array $row ): bool => (int) $row['run_id'] === $run_id ), 'deleting a run removes its units.' );

// A run whose units all ended is deletable although its stored counts still say pending.
[ $db, $domain, $service ] = tr_setup();
$done_start = tr_start( $service, array( 'claim' => false, 'item_ids' => array( 1 ), 'idempotency_key' => 'delete-done-key' ) );
foreach ( $db->rows['wp_free_library_translation_run_units'] as $unit_id => $unit_row ) {
	$db->rows['wp_free_library_translation_run_units'][ $unit_id ]['status'] = 'saved';
}
$done_deleted = $service->execute( 'delete', array( 'run' => $done_start['run_key'] ), 1 );
tr_assert( is_array( $done_deleted ) && true === ( $done_deleted['deleted'] ?? null ), 'a run whose units all ended is deletable even while its stored counts say pending.' );

// Retention is off by default and purges finished runs when configured (LIB-R-677).
[ $db, $domain, $service ] = tr_setup();
$old_start = tr_start( $service, array( 'claim' => false, 'item_ids' => array( 1 ), 'idempotency_key' => 'retention-old-key' ) );
$service->execute( 'cancel', array( 'run' => $old_start['run_key'] ), 1 );
$old_id = (int) $db->run_row( $old_start['run_key'] )['id'];
$db->rows['wp_free_library_translation_runs'][ $old_id ]['updated_at'] = '2000-01-01 00:00:00';
tr_start( $service, array( 'claim' => false, 'item_ids' => array( 2 ), 'idempotency_key' => 'retention-idle-key' ) );
tr_assert( null !== $db->run_row( $old_start['run_key'] ), 'without the filter no run is purged.' );
$GLOBALS['tr_filters']['free_library_translation_run_retention_days'] = array( static fn() => 30 );
$new_start = tr_start( $service, array( 'claim' => false, 'item_ids' => array( 3 ), 'idempotency_key' => 'retention-purge-key' ) );
$GLOBALS['tr_filters']['free_library_translation_run_retention_days'] = array();
tr_assert( null === $db->run_row( $old_start['run_key'] ), 'a finished run past the retention is purged on the next start.' );
tr_assert( is_array( $new_start ) && null !== $db->run_row( $new_start['run_key'] ), 'the new run survives the purge.' );

// The packet carries about, current and the per-unit format.
[ $db, $domain, $service ] = tr_setup();
$domain->items[1]['translation'] = array(
	'title'                 => 'Stary tytuł',
	'description'           => '<p>Stary <strong>świat</strong> 1</p>',
	'content_revision'      => 3,
	'published_revision'    => 0,
	'published_title'       => '',
	'published_description' => '',
	'field_hashes'          => array(
		'title'       => hash( 'sha256', IARF_Translation_Contract_V1::canonical_json( array( 'format' => 'plain', 'text' => 'Old English' ) ) ),
		'description' => hash( 'sha256', IARF_Translation_Contract_V1::canonical_json( array( 'format' => 'html', 'text' => '<p>Hello <strong>world</strong> 1</p>' ) ) ),
	),
);
$start  = tr_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'current-key' ) );
$packet = tr_lease( $start );
tr_assert( 1 === $start['selected'] && 1 === $start['skipped_count'] && 'unchanged' === ( $start['skipped'][0]['reason'] ?? null ), 'an up-to-date field is skipped unchanged.' );
tr_assert( 1 === count( $packet['units'] ) && 'library-item:1:title' === $packet['units'][0]['unit_id'], 'only the field made against other English is taken.' );
$title_unit = $packet['units'][0];
tr_assert( 'Stary tytuł' === ( $title_unit['current']['text'] ?? null ), 'a stale translation travels as current.' );
tr_assert( 'Library item' === ( $title_unit['about']['kind'] ?? null ) && 'Title' === ( $title_unit['about']['field'] ?? null ) && 'Source 1' === ( $title_unit['about']['item'] ?? null ), 'about names the item and field.' );
tr_assert( array( 'By Jane Smith', 'Book', 'In: Collection 1' ) === ( $title_unit['about']['details'] ?? null ), 'about carries the author, type and collections.' );
$submitted = $service->execute( 'submit', tr_args( $start, $packet ) + array( 'result' => tr_result( $packet ) ), 1 );
tr_assert( 1 === count( $domain->saves ) && '<p>Stary <strong>świat</strong> 1</p>' === ( $domain->saves[0]['description'] ?? '' ), 'writing an item keeps the untouched field.' );

// A description unit carries its html format.
[ $db, $domain, $service ] = tr_setup();
$start    = tr_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'format-key', 'max_units' => 32 ) );
$packet   = tr_lease( $start );
$by_field = array();
foreach ( $packet['units'] as $unit ) {
	$by_field[ str_ends_with( (string) $unit['unit_id'], ':title' ) ? 'title' : 'description' ] = $unit;
}
tr_assert( ! isset( $by_field['title']['format'] ), 'a plain title keeps the declared format.' );
tr_assert( 'html' === ( $by_field['description']['format'] ?? null ), 'a description unit carries format html.' );
tr_assert( '<p>Hello <strong>world</strong> 1</p>' === ( $by_field['description']['text'] ?? null ), 'a unit carries its English under text.' );

// Claim order, the unit ceiling and the packet budget.
[ $db, $domain, $service ] = tr_setup();
$start                     = tr_start( $service, array( 'item_ids' => range( 1, 40 ), 'idempotency_key' => 'ceiling-key' ) );
$packet                    = tr_lease( $start );
tr_assert( 32 === count( $packet['units'] ), 'a claim takes at most 32 units.' );
tr_assert( 'library-item:1:title' === $packet['units'][0]['unit_id'], 'units are taken in item order.' );
tr_assert( strlen( (string) json_encode( $packet ) ) <= 65536, 'the packet stays within its byte budget.' );
$second = tr_claim( $service, $start );
tr_assert( is_array( $second ) && $second['batch_id'] !== $packet['batch_id'] && 32 === count( $second['units'] ), 'a second worker holds a different lease on the same run.' );
$first_ids  = array_column( $packet['units'], 'unit_id' );
$second_ids = array_column( $second['units'], 'unit_id' );
tr_assert( array() === array_intersect( $first_ids, $second_ids ), 'two workers never hold the same unit.' );

// An expired lease returns its units to pending without a problem.
[ $db, $domain, $service ] = tr_setup();
$start                     = tr_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'expiry-key' ) );
$lease                     = tr_lease( $start );
$db->expire_batch( (int) $lease['batch_id'] );
$reclaimed                 = tr_claim( $service, $start );
tr_assert( 'library-item:1:title' === $reclaimed['units'][0]['unit_id'] && 2 === count( $reclaimed['units'] ), 'an expired lease is reclaimed.' );
tr_assert( 0 === (int) $db->unit_row( $start['run_key'], 'library-item:1:title' )['problems'], 'an expired lease does not count as a problem.' );
tr_assert( tr_error( $service->execute( 'get_batch', tr_args( $start, $lease ), 1 ), 'translation_lease_lost' ), 'the expired token is fenced.' );

/**
 * Call one private run-service method for a lease-fencing regression.
 *
 * @param Free_Library_Translation_Run_Service $service Service.
 * @param string                               $method  Method.
 * @param mixed                                ...$args Arguments.
 * @return mixed
 */
function tr_private_call( Free_Library_Translation_Run_Service $service, string $method, ...$args ) {
	$reflection = new ReflectionMethod( $service, $method );
	return $reflection->invoke( $service, ...$args );
}

// Returning a lease only resets units still owned by that batch.
[ $db, $domain, $service ] = tr_setup();
$start = tr_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'return-fence-owner' ) );
$lease = tr_lease( $start );
$db_unit = $db->unit_row( $start['run_key'], 'library-item:1:description' );
$db->rows['wp_free_library_translation_run_units'][ (int) $db_unit['id'] ]['batch_id'] = 999;
tr_private_call( $service, 'return_lease', (int) $lease['batch_id'] );
tr_assert( 'pending' === $db->unit_row( $start['run_key'], 'library-item:1:title' )['status'], 'a returned lease resets the unit it still owns.' );
tr_assert( 'leased' === $db->unit_row( $start['run_key'], 'library-item:1:description' )['status'] && 999 === (int) $db->unit_row( $start['run_key'], 'library-item:1:description' )['batch_id'], 'returning a lease never steals a unit leased by another batch.' );

// Expired-lease recovery only resets units still owned by the expired batch.
[ $db, $domain, $service ] = tr_setup();
$start = tr_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'recover-fence-owner' ) );
$lease = tr_lease( $start );
$db_unit = $db->unit_row( $start['run_key'], 'library-item:1:description' );
$db->rows['wp_free_library_translation_run_units'][ (int) $db_unit['id'] ]['batch_id'] = 999;
$db->expire_batch( (int) $lease['batch_id'] );
$run_row = $db->run_row( $start['run_key'] );
tr_private_call( $service, 'recover_expired_leases', array( 'id' => (int) $run_row['id'] ) );
tr_assert( 'pending' === $db->unit_row( $start['run_key'], 'library-item:1:title' )['status'], 'expired-lease recovery returns its own unit to pending.' );
tr_assert( 'leased' === $db->unit_row( $start['run_key'], 'library-item:1:description' )['status'] && 999 === (int) $db->unit_row( $start['run_key'], 'library-item:1:description' )['batch_id'], 'expired-lease recovery leaves another batch unit leased.' );

// A batch packet omits a unit now leased by another batch.
[ $db, $domain, $service ] = tr_setup();
$start = tr_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'get-batch-fence-owner' ) );
$lease = tr_lease( $start );
$db_unit = $db->unit_row( $start['run_key'], 'library-item:1:title' );
$db->rows['wp_free_library_translation_run_units'][ (int) $db_unit['id'] ]['batch_id'] = 999;
$packet = $service->execute( 'get_batch', tr_args( $start, $lease ), 1 );
tr_assert( is_array( $packet ) && array( 'library-item:1:description' ) === array_column( $packet['units'], 'unit_id' ), 'get_batch omits a unit now owned by another batch.' );

// A submit ignores a unit now leased by another batch.
[ $db, $domain, $service ] = tr_setup();
$start = tr_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'submit-fence-owner' ) );
$lease = tr_lease( $start );
$db_unit = $db->unit_row( $start['run_key'], 'library-item:1:title' );
$db->rows['wp_free_library_translation_run_units'][ (int) $db_unit['id'] ]['batch_id'] = 999;
$service->execute( 'submit', tr_args( $start, $lease ) + array( 'result' => tr_result( $lease ), 'claim_next' => false ), 1 );
tr_assert( array() === $domain->saves, 'submit does not hand in a unit now owned by another batch.' );
tr_assert( null === $db->unit_row( $start['run_key'], 'library-item:1:title' )['handed_json'] && 999 === (int) $db->unit_row( $start['run_key'], 'library-item:1:title' )['batch_id'], 'the other batch unit keeps its row untouched.' );

// A valid hand-in writes the item once and ends both units.
[ $db, $domain, $service ] = tr_setup();
$start                     = tr_start( $service, array( 'item_ids' => array( 1, 2 ), 'idempotency_key' => 'submit-key' ) );
$lease                     = tr_lease( $start );
$result                    = tr_result( $lease );
$submitted                 = $service->execute( 'submit', tr_args( $start, $lease ) + array( 'result' => $result ), 1 );
tr_assert( 'submitted' === $submitted['status'] && 4 === $submitted['counts']['saved'] && 'completed' === $submitted['run_status'], 'a valid hand-in saves both items and completes the run.' );
tr_assert( 2 === count( $domain->saves ), 'each item is written once, not once per field.' );
tr_assert( 'Tytuł 1' === $domain->saves[0]['title'] && '<p>Witaj <strong>świecie</strong> 1</p>' === $domain->saves[0]['description'], 'the item carries both handed fields in one write.' );
$save_count = count( $domain->saves );
$replayed   = $service->execute( 'submit', tr_args( $start, $lease ) + array( 'result' => $result ), 1 );
tr_assert( $replayed === $submitted && $save_count === count( $domain->saves ), 'an identical submit replay returns the stored reply without rewriting.' );
tr_assert( tr_error( $service->execute( 'submit', tr_args( $start, $lease ) + array( 'result' => tr_with_text( $result, 'library-item:1:title', 'Inny' ) ), 1 ), 'translation_batch_already_submitted' ), 'a conflicting replay is refused.' );

// An item split across two packets is held until its last field arrives.
[ $db, $domain, $service ] = tr_setup();
$start                     = tr_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'split-key', 'max_units' => 1 ) );
$first                     = tr_lease( $start );
$held                      = $service->execute( 'submit', tr_args( $start, $first ) + array( 'result' => tr_result( $first ), 'claim_next' => false ), 1 );
tr_assert( 'leased' === ( $held['units'][0]['status'] ?? null ) && 0 === count( $domain->saves ) && 2 === $held['left'], 'a handed field waits for the rest of its item.' );
$second = tr_claim( $service, $start );
tr_assert( 'library-item:1:description' === $second['units'][0]['unit_id'], 'the next packet carries the item\'s other field.' );
$done = $service->execute( 'submit', tr_args( $start, $second ) + array( 'result' => tr_result( $second ) ), 1 );
tr_assert( 1 === count( $domain->saves ) && 'Tytuł 1' === $domain->saves[0]['title'] && '<p>Witaj <strong>świecie</strong> 1</p>' === $domain->saves[0]['description'], 'the item is written once with both held fields.' );
tr_assert( 2 === $done['counts']['saved'] && 'completed' === $done['run_status'], 'both units end saved after the item write.' );

// Problems retry, and the third one fails the unit.
[ $db, $domain, $service ] = tr_setup();
$start                     = tr_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'problem-key', 'max_units' => 1 ) );
$first                     = tr_lease( $start );
$bad                       = tr_result( $first );
$bad                       = tr_with_text( $bad, 'library-item:1:title', '<b>Tytuł</b>' );
$problem                   = $service->execute( 'submit', tr_args( $start, $first ) + array( 'result' => $bad, 'claim_next' => false ), 1 );
tr_assert( 'problem' === ( $problem['units'][0]['status'] ?? null ) && 'markup' === ( $problem['units'][0]['reason'] ?? null ), 'a failing unit becomes a markup problem.' );
tr_assert( 1 === (int) $db->unit_row( $start['run_key'], 'library-item:1:title' )['problems'], 'the problem is counted.' );
$second = tr_claim( $service, $start );
$bad2   = tr_with_text( tr_result( $second ), 'library-item:1:title', str_repeat( 'a', 501 ) );
$problem2 = $service->execute( 'submit', tr_args( $start, $second ) + array( 'result' => $bad2, 'claim_next' => false ), 1 );
tr_assert( 'too_long' === ( $problem2['units'][0]['reason'] ?? null ), 'the title limit is a too_long problem with its own check.' );
$third = tr_claim( $service, $start );
$bad3  = tr_with_text( tr_result( $third ), 'library-item:1:title', '   ' );
$problem3 = $service->execute( 'submit', tr_args( $start, $third ) + array( 'result' => $bad3, 'claim_next' => false ), 1 );
tr_assert( 'failed' === ( $problem3['units'][0]['status'] ?? null ) && 'empty' === ( $problem3['units'][0]['reason'] ?? null ), 'the third problem ends the unit failed with its last reason.' );
$status = $service->execute( 'status', array( 'run' => $start['run_key'] ), 1 );
tr_assert( 1 === $status['counts']['failed'] && 'open' === $status['status'], 'a failed unit is counted while its item\'s other field remains open.' );

// A unit with a problem is stored as problem, not pending, and the next
// claim offers it again.
[ $db, $domain, $service ] = tr_setup();
$domain->items[1]['description'] = '';
$start = tr_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'problem-state', 'max_units' => 1, 'claim' => false ) );
$lease = tr_claim( $service, $start );
$bad   = tr_with_text( tr_result( $lease ), 'library-item:1:title', '<b>T</b>' );
$service->execute( 'submit', tr_args( $start, $lease ) + array( 'result' => $bad, 'claim_next' => false ), 1 );
$state = $service->execute( 'status', array( 'run' => $start['run_key'] ), 1 );
tr_assert( 1 === $state['counts']['problem'] && 0 === $state['counts']['pending'], 'a problem unit is counted as problem, not pending.' );
$again = tr_claim( $service, $start );
tr_assert( is_array( $again ) && 'library-item:1:title' === ( $again['units'][0]['unit_id'] ?? null ), 'the next claim offers the problem unit again.' );

// The attribute-aware skeleton is the Library's own second check.
[ $db, $domain, $service ] = tr_setup();
$start                     = tr_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'skeleton-key', 'max_units' => 1 ) );
$title_lease               = tr_lease( $start );
$service->execute( 'submit', tr_args( $start, $title_lease ) + array( 'result' => tr_result( $title_lease ), 'claim_next' => false ), 1 );
$desc_lease = tr_claim( $service, $start );
$result     = tr_with_text( tr_result( $desc_lease ), 'library-item:1:description', '<p class="x">Witaj <strong>świecie</strong> 1</p>' );
$skeleton   = $service->execute( 'submit', tr_args( $start, $desc_lease ) + array( 'result' => $result ), 1 );
tr_assert( 'skeleton' === ( $skeleton['units'][0]['reason'] ?? null ), 'changed attributes are a skeleton problem.' );

// A publication records the workers in first hand-in order.
[ $db, $domain, $service ] = tr_setup();
$start                     = tr_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'labels-key', 'max_units' => 1, 'ending' => 'publish' ) );
$title_lease               = tr_lease( $start );
$service->execute( 'submit', tr_args( $start, $title_lease ) + array( 'result' => tr_result( $title_lease ), 'worker' => 'Model A', 'claim_next' => false ), 1 );
$desc_lease = tr_claim( $service, $start, array( 'worker' => 'Model B' ) );
$service->execute( 'submit', tr_args( $start, $desc_lease ) + array( 'result' => tr_result( $desc_lease ), 'worker' => 'Model B' ), 1 );
tr_assert( 'Model A + Model B' === ( $domain->publishes[0]['worker'] ?? null ), 'the publication joins the workers in first hand-in order.' );

// The workers are ordered by first hand-in, not by unit order.
[ $db, $domain, $service ] = tr_setup();
$start = tr_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'handed-order', 'max_units' => 1, 'ending' => 'publish', 'claim' => false ) );
$title_lease = tr_claim( $service, $start, array( 'worker' => 'Model A' ) );
$desc_lease  = tr_claim( $service, $start, array( 'worker' => 'Model B' ) );
$service->execute( 'submit', tr_args( $start, $desc_lease ) + array( 'result' => tr_result( $desc_lease ), 'claim_next' => false ), 1 );
$run_id = (int) $db->run_row( $start['run_key'] )['id'];
foreach ( $db->rows['wp_free_library_translation_run_units'] as $row_id => $row ) {
	if ( (int) $row['run_id'] === $run_id && 'library-item:1:description' === $row['unit_id'] ) {
		$db->rows['wp_free_library_translation_run_units'][ $row_id ]['handed_at'] = '2026-01-01 00:00:01';
	}
}
$service->execute( 'submit', tr_args( $start, $title_lease ) + array( 'result' => tr_result( $title_lease ), 'claim_next' => false ), 1 );
tr_assert( 'Model B + Model A' === ( $domain->publishes[0]['worker'] ?? null ), 'the version lists workers by first hand-in time.' );

// A changed English ends the unit skipped, not failed.
[ $db, $domain, $service ] = tr_setup();
$start                     = tr_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'source-key', 'max_units' => 1 ) );
$lease                     = tr_lease( $start );
$domain->items[1]['title'] = 'Changed English';
$changed                   = $service->execute( 'submit', tr_args( $start, $lease ) + array( 'result' => tr_result( $lease ) ), 1 );
tr_assert( 'skipped' === ( $changed['units'][0]['status'] ?? null ) && 'source_changed' === ( $changed['units'][0]['reason'] ?? null ), 'a changed English ends skipped with source_changed.' );
$status = $service->execute( 'status', array( 'run' => $start['run_key'] ), 1 );
tr_assert( 1 === $status['counts']['skipped'] && 'open' === $status['status'], 'a skip does not make a partly handed run partial.' );

// A server error writing one item leaves the other item's hand-in alone.
[ $db, $domain, $service ] = tr_setup();
$domain->save_modes[1]     = 'infra';
$start                     = tr_start( $service, array( 'item_ids' => array( 1, 2 ), 'idempotency_key' => 'server-key' ) );
$lease                     = tr_lease( $start );
$failed                    = $service->execute( 'submit', tr_args( $start, $lease ) + array( 'result' => tr_result( $lease ), 'claim_next' => false ), 1 );
tr_assert( 2 === $failed['counts']['saved'] && 2 === $failed['counts']['problem'], 'one item write failure does not cost the other item.' );
tr_assert( 'server_error' === ( $db->unit_row( $start['run_key'], 'library-item:1:title' )['reason'] ?? null ), 'the failed item\'s units become server_error problems.' );
tr_assert( 1 === (int) $db->unit_row( $start['run_key'], 'library-item:1:title' )['problems'], 'the server error is counted once.' );

// A person's version is refused and ends skipped.
[ $db, $domain, $service ] = tr_setup();
$domain->save_modes[1]     = 'person';
$start                     = tr_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'person-key' ) );
$lease                     = tr_lease( $start );
$person                    = $service->execute( 'submit', tr_args( $start, $lease ) + array( 'result' => tr_result( $lease ) ), 1 );
tr_assert( 2 === $person['counts']['skipped'] && 'person_version' === ( $person['problems'][0]['reason'] ?? null ), 'a person\'s version ends the item\'s units skipped with person_version.' );

// Endings: review hands in; publish requires an editor and records the run's facts.
[ $db, $domain, $service ] = tr_setup();
$start                     = tr_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'review-key', 'ending' => 'review' ) );
$lease                     = tr_lease( $start );
$reviewed                  = $service->execute( 'submit', tr_args( $start, $lease ) + array( 'result' => tr_result( $lease ) ), 1 );
tr_assert( 2 === $reviewed['counts']['in_review'] && 1 === count( $domain->reviews ), 'a review ending saves and hands the item in.' );

[ $db, $domain, $service ] = tr_setup();
$GLOBALS['tr_current_user'] = 2;
tr_assert( tr_error( $service->execute( 'start', array( 'item_ids' => array( 1 ), 'target_language' => 'pl', 'idempotency_key' => 'forbidden-publish', 'ending' => 'publish' ), 2 ), 'translation_publication_forbidden' ), 'a non-editor cannot start a publishing run.' );

[ $db, $domain, $service ] = tr_setup();
$start                     = tr_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'publish-key', 'ending' => 'publish' ) );
$lease                     = tr_lease( $start );
$published                 = $service->execute( 'submit', tr_args( $start, $lease ) + array( 'result' => tr_result( $lease ), 'worker' => 'Model A' ), 1 );
tr_assert( 2 === $published['counts']['published'] && 1 === count( $domain->publishes ), 'a publish ending publishes the item once.' );
tr_assert( 1 === $domain->publishes[0]['owner'] && 'Model A' === $domain->publishes[0]['worker'], 'the publication records the run owner and the worker label.' );

[ $db, $domain, $service ] = tr_setup();
$domain->publish_modes[1]  = 'refuse';
$start                     = tr_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'refused-key', 'ending' => 'publish' ) );
$lease                     = tr_lease( $start );
$refused                   = $service->execute( 'submit', tr_args( $start, $lease ) + array( 'result' => tr_result( $lease ) ), 1 );
tr_assert( 2 === $refused['counts']['refused'] && 'publication_refused' === ( $refused['problems'][0]['reason'] ?? null ), 'a refused publication ends the units refused.' );
tr_assert( 2 === count( $domain->saves ), 'the refused publication keeps its text as a model\'s working text: the created row and the fallback save.' );

// A publish ending publishes an item whose language had no row at all: the run
// creates the model's working text first, then publishes it.
[ $db, $domain, $service ] = tr_setup();
$start = tr_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'publish-missing-row', 'ending' => 'publish' ) );
$lease = tr_lease( $start );
$done  = $service->execute( 'submit', tr_args( $start, $lease ) + array( 'result' => tr_result( $lease ), 'worker' => 'Model A' ), 1 );
tr_assert( 2 === ( $done['counts']['published'] ?? null ) && 1 === count( $domain->publishes ), 'a publish ending publishes an item with no row.' );
tr_assert( 1 === count( $domain->saves ) && 0 === ( $domain->saves[0]['expected_revision'] ?? -1 ), 'the run creates the missing row before it publishes.' );
tr_assert( (int) ( $domain->items[1]['translation']['published_revision'] ?? 0 ) > 0 && 'model' === ( $domain->items[1]['translation']['published_mode'] ?? null ), 'the published row is live and a model\'s.' );

// An item whose row exists still publishes without a creation save.
[ $db, $domain, $service ] = tr_setup();
tr_make_live( $domain, 1 );
$domain->items[1]['title']       = 'Source 1 revised';
$domain->items[1]['description'] = '<p>Hello <strong>world</strong> 1 revised</p>';
$start = tr_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'publish-existing-row', 'ending' => 'publish' ) );
$lease = tr_lease( $start );
$done  = $service->execute( 'submit', tr_args( $start, $lease ) + array( 'result' => tr_result( $lease ) ), 1 );
tr_assert( 2 === ( $done['counts']['published'] ?? null ) && 1 === count( $domain->publishes ) && array() === $domain->saves, 'an existing row publishes without a creation save.' );

// A publication refused after the row was created keeps the text as a draft.
[ $db, $domain, $service ] = tr_setup();
$domain->publish_modes[1] = 'refuse';
$start = tr_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'publish-missing-refused', 'ending' => 'publish' ) );
$lease = tr_lease( $start );
$refused_missing = $service->execute( 'submit', tr_args( $start, $lease ) + array( 'result' => tr_result( $lease ) ), 1 );
tr_assert( 2 === ( $refused_missing['counts']['refused'] ?? null ) && 'publication_refused' === ( $refused_missing['problems'][0]['reason'] ?? null ), 'a refused publication of a created row ends the units refused.' );
tr_assert( 2 === count( $domain->saves ) && 0 === (int) ( $domain->items[1]['translation']['published_revision'] ?? 0 ), 'a refused publication of a created row keeps the text as a model\'s working draft.' );

// A publish run keeps a person's up-to-date working field it did not hand in.
[ $db, $domain, $service ] = tr_setup();
$current_hashes = tr_hashes( $domain->items[1] );
$person_hashes = array( 'title' => str_repeat( 'a', 64 ), 'description' => $current_hashes['description'] );
$domain->items[1]['translation'] = array(
	'title'                 => 'Osobisty tytuł',
	'description'           => '<p>Osobisty <strong>opis</strong> 1</p>',
	'content_revision'      => 2,
	'published_revision'    => 0,
	'published_title'       => '',
	'published_description' => '',
	'published_version_id'  => 0,
	'published_mode'        => '',
	'working_written_as'    => 'person',
	'translator_id'         => 9,
	'workflow_status'       => 'draft',
	'field_hashes'          => $person_hashes,
	'working_unit_hashes'   => (string) json_encode( $person_hashes, JSON_THROW_ON_ERROR ),
);
$domain->items[1]['person_state'] = array( 'working' => true, 'working_passages' => array( 'description' ), 'live_passages' => array() );
$start = tr_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'publish-person-partial', 'ending' => 'publish' ) );
$lease = tr_lease( $start );
$published_person = $service->execute( 'submit', tr_args( $start, $lease ) + array( 'result' => tr_result( $lease ), 'claim_next' => false ), 1 );
tr_assert( 1 === count( $domain->publishes ) && 'Tytuł 1' === ( $domain->publishes[0]['title'] ?? null ), 'the handed title is published.' );
tr_assert( '<p>Osobisty <strong>opis</strong> 1</p>' === ( $domain->publishes[0]['description'] ?? null ), 'a publish run publishes the person\'s up-to-date working description instead of the English.' );

// Ending validation.
[ $db, $domain, $service ] = tr_setup();
tr_assert( tr_error( tr_start( $service, array( 'idempotency_key' => 'ending-bad', 'ending' => 'approved' ) ), 'translation_request_invalid' ), 'an unknown ending is refused.' );
tr_assert( tr_error( tr_start( $service, array( 'idempotency_key' => 'ending-mix', 'ending' => 'draft', 'submit_for_review' => true ) ), 'translation_request_invalid' ), 'a disagreeing submit_for_review and ending are refused.' );

// The journal carries the check columns, and every run reports its checks_voided.
[ $db, $domain, $service ] = tr_setup();
$start                     = tr_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'columns-key' ) );
$status                    = $service->execute( 'status', array( 'run' => $start['run_key'] ), 1 );
tr_assert( array_key_exists( 'checks_voided', $status ) && null === $status['checks_voided'], 'status carries a null checks_voided.' );
tr_assert( 'translate' === ( $status['pass'] ?? null ), 'a translate run reports its pass.' );
$columns = Free_Library_Translation_Runs_Schema::COLUMNS;
tr_assert( in_array( 'checks_voided', $columns['translation_runs'], true ) && in_array( 'checks_recorded', $columns['translation_runs'], true ), 'the run table declares its check columns.' );
tr_assert( array() === array_diff( array( 'probe', 'probe_of_json', 'checked_text', 'checked_version_id', 'current_fingerprint', 'written_fingerprint' ), $columns['translation_run_units'] ), 'the unit table declares its probe and check columns.' );

// Status, list and the shared reply checker.
[ $db, $domain, $service ] = tr_setup();
$start                     = tr_start( $service, array( 'item_ids' => array( 1, 2 ), 'idempotency_key' => 'shape-key' ) );
$status                    = $service->execute( 'status', array( 'run' => $start['run_key'] ), 1 );
$problems                  = IARF_Translation_Contract_V1::reply_problems( 'start', $start );
tr_assert( array() === $problems, 'a real start reply passes reply_problems: ' . implode( ', ', $problems ) );
tr_assert( array() === IARF_Translation_Contract_V1::reply_problems( 'status', $status ), 'a real status reply passes reply_problems.' );
$list = $service->execute( 'list', array(), 1 );
tr_assert( array() === IARF_Translation_Contract_V1::reply_problems( 'list', $list ), 'a real list reply passes reply_problems.' );
tr_assert( 1 === $list['total'] && $start['run_key'] === ( $list['runs'][0]['run_id'] ?? null ) && 'translate' === ( $list['runs'][0]['pass'] ?? null ), 'list answers the caller\'s runs newest first.' );
tr_assert( array_key_exists( 'selector', $list['runs'][0] ) && null === $list['runs'][0]['selector'] && 4 === $list['runs'][0]['counts']['leased'], 'a list start names no selector and counts its leased units.' );

// A check run takes the live text a model published, and binds it.
[ $db, $domain, $service ] = tr_setup();
tr_make_live( $domain, 1 );
$check = tr_check_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'check-live' ) );
tr_assert( is_array( $check ) && 1 === $check['selected'] && 2 === $check['left'] && 'check' === $check['pass'], 'a check start takes a live model text and reports its pass.' );
$check_unit = $db->unit_row( $check['run_key'], 'library-item:1:title' );
tr_assert( 'live' === ( $check_unit['checked_text'] ?? null ) && 7 === (int) ( $check_unit['checked_version_id'] ?? 0 ), 'a live check unit binds the live version.' );
tr_assert( hash( 'sha256', 'Tytuł 1' ) === ( $check_unit['current_fingerprint'] ?? null ), 'a check unit binds the text under check.' );
$check_packet = tr_lease( $check );
$check_units  = array();
foreach ( $check_packet['units'] as $check_packet_unit ) {
	$check_units[ (string) $check_packet_unit['unit_id'] ] = $check_packet_unit;
}
tr_assert( 'Tytuł 1' === ( $check_units['library-item:1:title']['current']['text'] ?? null ), 'a check packet carries the text under check as current.' );

// A real model draft is checked as working.
[ $db, $domain, $service ] = tr_setup();
tr_make_draft( $domain, 1 );
$check = tr_check_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'check-draft' ) );
$draft_unit = $db->unit_row( $check['run_key'], 'library-item:1:title' );
tr_assert( 'working' === ( $draft_unit['checked_text'] ?? null ) && 0 === (int) ( $draft_unit['checked_version_id'] ?? 0 ), 'a model draft is checked as working without a live version.' );

// A published model text whose working text equals its live text, back at
// draft, is still the live text (P8).
[ $db, $domain, $service ] = tr_setup();
tr_make_live( $domain, 1 );
$domain->items[1]['translation']['workflow_status'] = 'draft';
$check = tr_check_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'check-back-to-draft' ) );
tr_assert( 'live' === ( $db->unit_row( $check['run_key'], 'library-item:1:title' )['checked_text'] ?? null ), 'a live model text back at draft is still checked as live.' );

// The item-level decision is byte for byte: a case-only working title is a draft.
[ $db, $domain, $service ] = tr_setup();
tr_make_live( $domain, 1, array( 'title' => 'tytuł 1' ) );
$check = tr_check_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'check-case' ) );
tr_assert( 'working' === ( $db->unit_row( $check['run_key'], 'library-item:1:title' )['checked_text'] ?? null ), 'a correction that changes only letter case is a draft.' );

// A live model text with a machine check is not unchecked; a person's live
// version and a person's working text are never taken.
[ $db, $domain, $service ] = tr_setup();
tr_make_live( $domain, 1 );
$domain->items[1]['live_version']['machine_check'] = '{"at":1,"by":1,"doubts":[],"note":"","worker":"Model A"}';
$domain->items[1]['state'] = array( 'unchecked' => false );
$domain->items = array_intersect_key( $domain->items, array( 1 => true ) );
$skip = $service->execute( 'start', array( 'selector' => array( 'pass' => 'check', 'states' => array( 'unchecked' ) ), 'target_language' => 'pl', 'idempotency_key' => 'check-probed', 'claim' => false ), 1 );
tr_assert( is_array( $skip ) && 0 === $skip['selected'] && 0 === $skip['left'] && 0 === $skip['skipped_count'], 'a machine-checked live text is not unchecked.' );

// A person's working text and a person's live version are never taken.
[ $db, $domain, $service ] = tr_setup();
$domain->items[1]['translation'] = array(
	'title'              => 'Osobisty tytuł',
	'description'        => '',
	'content_revision'   => 2,
	'published_revision' => 0,
	'working_written_as' => 'person',
	'workflow_status'    => 'draft',
);
$person_working = tr_check_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'check-person-working' ) );
tr_assert( 0 === $person_working['selected'] && 'unchanged' === ( $person_working['skipped'][0]['reason'] ?? null ), 'a person working text is not taken by a check run.' );
[ $db, $domain, $service ] = tr_setup();
tr_make_live( $domain, 1, array( 'published_mode' => 'review' ) );
$domain->items[1]['live_version']['mode'] = 'review';
$person_live = tr_check_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'check-person-live' ) );
tr_assert( 0 === $person_live['selected'] && 'unchanged' === ( $person_live['skipped'][0]['reason'] ?? null ), 'a person live version is not taken by a check run.' );

// A person's passage keeps its field out of the check units.
[ $db, $domain, $service ] = tr_setup();
tr_make_live( $domain, 1 );
$domain->items[1]['person_state'] = array( 'working' => false, 'working_passages' => array(), 'live_passages' => array( 'title' ) );
$partial = tr_check_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'check-person-passage' ) );
tr_assert( 1 === $partial['selected'] && 1 === $partial['left'], 'a person passage leaves the model field as the only check unit.' );
tr_assert( null === $db->unit_row( $partial['run_key'], 'library-item:1:title' ), 'a person passage field is not checked.' );

// A field whose English changed since the text under check is not checked.
[ $db, $domain, $service ] = tr_setup();
tr_make_live( $domain, 1 );
$domain->items[1]['translation']['content_revision'] = 9;
$domain->items[1]['title'] = 'Nowy angielski tytuł';
$changed_check = tr_check_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'check-source-changed' ) );
tr_assert( 0 === $changed_check['selected'] && 0 === $changed_check['left'] && 'source_changed' === ( $changed_check['skipped'][0]['reason'] ?? null ), 'an item whose field was made against other English is not checked.' );

// A text under check that fails unit_problem is skipped unsupported.
[ $db, $domain, $service ] = tr_setup();
tr_make_live( $domain, 1, array( 'title' => "<b>Tytuł</b>" ) );
$markup_check = tr_check_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'check-markup' ) );
tr_assert( 1 === $markup_check['selected'] && 1 === $markup_check['left'] && null === $db->unit_row( $markup_check['run_key'], 'library-item:1:title' ), 'a markup-shaped title is skipped before check_unit.' );

// Overview counts what a check start would take.
[ $db, $domain, $service ] = tr_setup();
tr_make_live( $domain, 1 );
tr_make_draft( $domain, 2 );
$domain->items[1]['state'] = array( 'unchecked' => true );
$domain->items[2]['state'] = array( 'unchecked' => true );
$domain->items = array_intersect_key( $domain->items, array( 1 => true, 2 => true ) );
$check_overview = $service->execute( 'overview', array( 'selector' => array( 'pass' => 'check', 'states' => array( 'unchecked' ) ), 'target_language' => 'pl' ), 1 );
tr_assert( is_array( $check_overview ) && 2 === ( $check_overview['counts']['unchecked'] ?? null ) && 2 === $check_overview['total'], 'a check overview counts the unchecked items.' );

// F9: the check overview is an upper bound, not the start's own count. An item
// whose English moved is still counted by the item-level aggregate and skipped
// `source_changed` by the start; no SQL matches F1's per-field rule exactly, so
// the overview counts rather than approximates and never counts less.
[ $db, $domain, $service ] = tr_setup();
tr_make_live( $domain, 1 );
tr_make_live( $domain, 2 );
$domain->items[1]['description'] = '<p>Hello <strong>world</strong> 1, revised</p>';
$domain->items[1]['state']       = array( 'unchecked' => true );
$domain->items[2]['state']       = array( 'unchecked' => true );
$domain->items = array_intersect_key( $domain->items, array( 1 => true, 2 => true ) );
$upper_overview = $service->execute( 'overview', array( 'selector' => array( 'pass' => 'check', 'states' => array( 'unchecked' ) ), 'target_language' => 'pl' ), 1 );
$upper_start    = $service->execute( 'start', array( 'selector' => array( 'pass' => 'check', 'states' => array( 'unchecked' ) ), 'target_language' => 'pl', 'idempotency_key' => 'check-overview-upper-bound', 'claim' => false ), 1 );
tr_assert( 2 === ( $upper_overview['counts']['unchecked'] ?? null ) && 1 === $upper_start['selected'] && 'source_changed' === ( $upper_start['skipped'][0]['reason'] ?? null ), 'the check overview counts an item whose English moved, which its start skips source_changed.' );
tr_assert( (int) $upper_overview['total'] >= (int) $upper_start['selected'], 'the check overview never counts less than a start takes.' );

// A check selector start applies per-item Library authority before it selects,
// lists or stores anything.
[ $db, $domain, $service ] = tr_setup();
$GLOBALS['tr_current_user'] = 2;
$GLOBALS['tr_editors']      = array( 1 => true, 3 => true );
foreach ( array( 1, 2, 3 ) as $id ) {
	tr_make_live( $domain, $id );
	$domain->items[ $id ]['state'] = array( 'unchecked' => true );
}
$domain->items[1]['allowed'] = array( 2 );
$domain->items[2]['allowed'] = array( 1 );
$domain->items[3]['allowed'] = array( 2 );
$domain->items = array_intersect_key( $domain->items, array( 1 => true, 2 => true, 3 => true ) );
$member_check = $service->execute( 'start', array( 'selector' => array( 'pass' => 'check', 'states' => array( 'unchecked' ), 'limit' => 5 ), 'target_language' => 'pl', 'idempotency_key' => 'member-check-selector', 'claim' => false ), 2 );
tr_assert( is_array( $member_check ) && 2 === $member_check['selected'], 'a member check selector selects only items they may edit.' );
tr_assert( array() === $member_check['skipped'] && 0 === $member_check['skipped_count'], 'a member check selector lists no items they may not edit as skipped.' );
tr_assert( array( 1, 3 ) === tr_run_item_ids( $db, (string) $member_check['run_key'] ), 'a member check selector census names only items they may edit.' );

// A member who may edit none of the candidates gets an empty check run.
[ $db, $domain, $service ] = tr_setup();
$GLOBALS['tr_current_user'] = 2;
$GLOBALS['tr_editors']      = array( 1 => true, 3 => true );
foreach ( array( 1, 2 ) as $id ) {
	tr_make_live( $domain, $id );
	$domain->items[ $id ]['state']   = array( 'unchecked' => true );
	$domain->items[ $id ]['allowed'] = array( 1 );
}
$domain->items = array_intersect_key( $domain->items, array( 1 => true, 2 => true ) );
$none_check = $service->execute( 'start', array( 'selector' => array( 'pass' => 'check', 'states' => array( 'unchecked' ), 'limit' => 5 ), 'target_language' => 'pl', 'idempotency_key' => 'none-check-selector', 'claim' => false ), 2 );
tr_assert( is_array( $none_check ) && 0 === $none_check['selected'] && array() === $none_check['skipped'] && 0 === $none_check['skipped_count'] && 'completed' === $none_check['status'], 'a member check selector with no editable items reports nothing.' );
tr_assert( array() === tr_run_item_ids( $db, (string) $none_check['run_key'] ), 'a member check selector with no editable items stores no units.' );

// An editor keeps the check selector results.
[ $db, $domain, $service ] = tr_setup();
foreach ( array( 1, 2 ) as $id ) {
	tr_make_live( $domain, $id );
	$domain->items[ $id ]['state'] = array( 'unchecked' => true );
}
$domain->items = array_intersect_key( $domain->items, array( 1 => true, 2 => true ) );
$editor_check = $service->execute( 'start', array( 'selector' => array( 'pass' => 'check', 'states' => array( 'unchecked' ), 'limit' => 5 ), 'target_language' => 'pl', 'idempotency_key' => 'editor-check-selector', 'claim' => false ), 1 );
tr_assert( is_array( $editor_check ) && 2 === $editor_check['selected'] && array() === $editor_check['skipped'] && 0 === $editor_check['skipped_count'], 'an editor check selector keeps every checkable item.' );
tr_assert( array( 1, 2 ) === tr_run_item_ids( $db, (string) $editor_check['run_key'] ), 'an editor check selector census names every checkable item.' );

// A check that corrects nothing writes nothing: no save, no transition and no
// change to the item's row.
[ $db, $domain, $service ] = tr_setup();
tr_make_live( $domain, 1 );
$untouched = $domain->items[1]['translation'];
$start     = tr_check_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'check-right' ) );
$packet    = tr_lease( $start );
$done      = $service->execute( 'submit', tr_args( $start, $packet ) + array( 'result' => tr_check_result( $packet ) ), 1 );
tr_assert( 2 === ( $done['counts']['confirmed'] ?? null ) && 'completed' === $done['run_status'], 'a check with every unit right counts confirmed and completes.' );
tr_assert( array() === $domain->saves && array() === $domain->publishes && array() === $domain->reviews, 'a check that corrects nothing writes nothing.' );
tr_assert( $untouched === $domain->items[1]['translation'], 'a check that corrects nothing leaves the item as it was.' );
tr_assert( null === $db->unit_row( $start['run_key'], 'library-item:1:title' )['written_fingerprint'], 'a check that writes nothing records no written fingerprint.' );

// A correction under draft saves the corrected text as a model's working text.
[ $db, $domain, $service ] = tr_setup();
tr_make_live( $domain, 1 );
$start  = tr_check_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'check-correct-draft' ) );
$packet = tr_lease( $start );
$done   = $service->execute( 'submit', tr_args( $start, $packet ) + array( 'result' => tr_check_result( $packet, 'corrected' ) ), 1 );
tr_assert( 2 === ( $done['counts']['corrected'] ?? null ) && 1 === count( $domain->saves ), 'a correction under draft saves the item once.' );
tr_assert( 'Poprawiony Tytuł 1' === $domain->saves[0]['title'] && '<p>Poprawiony Przetłumaczony <strong>opis</strong> 1</p>' === $domain->saves[0]['description'], 'the correction is laid over the text under check field by field.' );
tr_assert( hash( 'sha256', 'Poprawiony Tytuł 1' ) === $db->unit_row( $start['run_key'], 'library-item:1:title' )['written_fingerprint'], 'a written check records the text it wrote.' );

// A written check fingerprints the text as the localization service stores it.
[ $db, $domain, $service ] = tr_setup();
tr_make_live( $domain, 1 );
$start  = tr_check_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'check-sanitised-fingerprint' ) );
$packet = tr_lease( $start );
$typed  = '  Poprawiony   Tytuł 1  ';
$result = tr_with_text( tr_check_result( $packet, 'corrected' ), 'library-item:1:title', $typed );
$service->execute( 'submit', tr_args( $start, $packet ) + array( 'result' => $result, 'claim_next' => false ), 1 );
tr_assert( sanitize_text_field( $typed ) === $domain->saves[0]['title'], 'the write carries the sanitised title.' );
tr_assert( hash( 'sha256', sanitize_text_field( $typed ) ) === $db->unit_row( $start['run_key'], 'library-item:1:title' )['written_fingerprint'], 'the written fingerprint is of the text as stored, not as handed in.' );

// A correction under review saves and hands the item in.
[ $db, $domain, $service ] = tr_setup();
tr_make_live( $domain, 1 );
$start  = tr_check_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'check-correct-review', 'ending' => 'review' ) );
$packet = tr_lease( $start );
$done   = $service->execute( 'submit', tr_args( $start, $packet ) + array( 'result' => tr_check_result( $packet, 'corrected' ) ), 1 );
tr_assert( 1 === count( $domain->saves ) && 1 === count( $domain->reviews ) && 2 === ( $done['counts']['corrected'] ?? null ), 'a correction under review saves and hands the item in.' );

// A correction under publish publishes it as a model's, and the check pass
// counts no published unit.
[ $db, $domain, $service ] = tr_setup();
tr_make_live( $domain, 1 );
$start  = tr_check_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'check-correct-publish', 'ending' => 'publish' ) );
$packet = tr_lease( $start );
$done   = $service->execute( 'submit', tr_args( $start, $packet ) + array( 'result' => tr_check_result( $packet, 'corrected' ), 'worker' => 'Model A' ), 1 );
tr_assert( 1 === count( $domain->publishes ) && array() === $domain->saves, 'a correction under publish publishes the item.' );
tr_assert( 'Poprawiony Tytuł 1' === $domain->publishes[0]['title'] && 'Model A' === $domain->publishes[0]['worker'], 'the publication carries the corrected text and the worker label.' );
tr_assert( 2 === ( $done['counts']['corrected'] ?? null ) && ! isset( $done['counts']['published'] ), 'the check pass counts corrected units and no published ones.' );

// A live text checked right is not republished; a model draft checked right is
// published as it stands.
[ $db, $domain, $service ] = tr_setup();
tr_make_live( $domain, 1 );
$start  = tr_check_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'check-publish-live', 'ending' => 'publish' ) );
$packet = tr_lease( $start );
$service->execute( 'submit', tr_args( $start, $packet ) + array( 'result' => tr_check_result( $packet ) ), 1 );
tr_assert( array() === $domain->publishes && array() === $domain->saves, 'a live text checked right is not republished.' );
[ $db, $domain, $service ] = tr_setup();
tr_make_draft( $domain, 1 );
$start  = tr_check_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'check-publish-draft', 'ending' => 'publish' ) );
$packet = tr_lease( $start );
$service->execute( 'submit', tr_args( $start, $packet ) + array( 'result' => tr_check_result( $packet ) ), 1 );
tr_assert( 1 === count( $domain->publishes ) && 'Wersja robocza 1' === $domain->publishes[0]['title'] && '<p>Wersja robocza <strong>opis</strong> 1</p>' === $domain->publishes[0]['description'], 'a model draft checked right is published as it stands.' );

// A correction that would end in a person's working text ends skipped.
[ $db, $domain, $service ] = tr_setup();
tr_make_live( $domain, 1 );
$domain->save_modes[1] = 'person';
$start                 = tr_check_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'check-person-write' ) );
$packet                = tr_lease( $start );
$person_correction     = $service->execute( 'submit', tr_args( $start, $packet ) + array( 'result' => tr_check_result( $packet, 'corrected' ) ), 1 );
tr_assert( 2 === ( $person_correction['counts']['skipped'] ?? null ) && 'person_version' === ( $person_correction['problems'][0]['reason'] ?? null ), 'a correction that would end in a person working text ends skipped.' );

// A correction equal to the text under check counts as right.
[ $db, $domain, $service ] = tr_setup();
$domain->items[1]['description'] = '<p>Hello <strong>opis</strong> number one</p>';
tr_make_live( $domain, 1, array( 'description' => '<p>Przetłumaczony <strong>opis</strong> number one</p>' ) );
$start  = tr_check_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'check-equal' ) );
$packet = tr_lease( $start );
$same   = tr_check_result(
	$packet,
	'corrected',
	array(
		'library-item:1:title'       => 'Tytuł 1',
		'library-item:1:description' => '<p>Przetłumaczony <strong>opis</strong> number one</p>',
	)
);
$done = $service->execute( 'submit', tr_args( $start, $packet ) + array( 'result' => $same ), 1 );
tr_assert( 2 === ( $done['counts']['confirmed'] ?? null ) && array() === $domain->saves, 'a correction equal to the current text counts as right.' );

// A real check run's replies pass the shared checker.
[ $db, $domain, $service ] = tr_setup();
tr_make_live( $domain, 1 );
$start  = tr_check_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'check-replies', 'claim' => false ) );
$status = $service->execute( 'status', array( 'run' => $start['run_key'] ), 1 );
$list   = $service->execute( 'list', array(), 1 );
tr_assert( array() === IARF_Translation_Contract_V1::reply_problems( 'start', $start ), 'a real check start reply passes reply_problems: ' . implode( ', ', IARF_Translation_Contract_V1::reply_problems( 'start', $start ) ) );
tr_assert( array() === IARF_Translation_Contract_V1::reply_problems( 'status', $status ), 'a real check status reply passes reply_problems.' );
tr_assert( array() === IARF_Translation_Contract_V1::reply_problems( 'list', $list ), 'a real check list reply passes reply_problems.' );
tr_assert( array_key_exists( 'checks_voided', $list['runs'][0] ) && null === $list['runs'][0]['checks_voided'], 'a list entry carries checks_voided.' );

// A check run records its machine check on the live version it read.
[ $db, $domain, $service ] = tr_setup();
tr_make_live( $domain, 1 );
$domain->items[1]['state'] = array( 'unchecked' => true );
$start  = tr_check_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'check-record' ) );
$packet = tr_lease( $start );
$result = tr_check_result( $packet );
$result = tr_set_verdict( $result, 'library-item:1:title', 'doubtful', 'Register?' );
$result = tr_set_verdict( $result, 'library-item:1:description', 'right', 'Fine but changed' );
$service->execute( 'submit', tr_args( $start, $packet ) + array( 'result' => $result, 'worker' => 'Model A' ), 1 );
tr_assert( 1 === count( $domain->checks ) && 7 === ( $domain->checks[0]['version_id'] ?? 0 ), 'a check run records its machine check on the live version.' );
$recorded_check = $domain->checks[0]['check'];
tr_assert( 1 === ( $recorded_check['by'] ?? null ) && 'Model A' === ( $recorded_check['worker'] ?? null ), 'the check names the owner and the worker label.' );
tr_assert( array( 'title' ) === ( $recorded_check['doubts'] ?? null ), 'the check doubts the doubted unit\'s field.' );
tr_assert( "Title: Register?\nDescription: Fine but changed" === ( $recorded_check['note'] ?? null ), 'the check note lists every note in reading order.' );
tr_assert( is_int( $recorded_check['at'] ?? null ) && $recorded_check['at'] > 0, 'the check carries its time.' );
tr_assert( 1 === (int) $db->run_row( $start['run_key'] )['checks_recorded'], 'the run remembers that it recorded its checks.' );
$service->execute( 'status', array( 'run' => $start['run_key'] ), 1 );
tr_assert( 1 === count( $domain->checks ), 'a later read does not record the checks again.' );

// After it, unchecked no longer takes the item; a later publication makes it
// unchecked again.
$after = $service->execute( 'overview', array( 'selector' => array( 'pass' => 'check', 'states' => array( 'unchecked' ) ), 'target_language' => 'pl' ), 1 );
tr_assert( 0 === ( $after['counts']['unchecked'] ?? null ) && 0 === $after['total'], 'a recorded check takes the item out of unchecked.' );
$again = $service->execute( 'start', array( 'selector' => array( 'pass' => 'check', 'states' => array( 'unchecked' ) ), 'target_language' => 'pl', 'idempotency_key' => 'check-record-again', 'claim' => false ), 1 );
tr_assert( 0 === $again['selected'] && 0 === $again['left'], 'the next unchecked start no longer takes a checked item.' );

// A publishing check records on the version it published.
[ $db, $domain, $service ] = tr_setup();
tr_make_live( $domain, 1 );
$start  = tr_check_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'check-record-publish', 'ending' => 'publish' ) );
$packet = tr_lease( $start );
$service->execute( 'submit', tr_args( $start, $packet ) + array( 'result' => tr_check_result( $packet, 'corrected' ) ), 1 );
tr_assert( 1 === count( $domain->checks ) && 8 === ( $domain->checks[0]['version_id'] ?? 0 ), 'a publishing check records on the version it published.' );

// Any field whose English moved makes the item a translate run's business, so a
// check write can never stamp a stale field as current.
[ $db, $domain, $service ] = tr_setup();
tr_make_live( $domain, 1 );
$domain->items[1]['description'] = '<p>Hello <strong>world</strong> 1, revised</p>';
$changed_english = tr_check_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'check-english-item' ) );
tr_assert( 0 === $changed_english['selected'] && 'source_changed' === ( $changed_english['skipped'][0]['reason'] ?? null ), 'a field whose English moved keeps the whole item out of a check run.' );
tr_assert( 0 === $changed_english['left'] && 'skipped' === $db->unit_row( $changed_english['run_key'], 'library-item:1:title' )['status'], 'the moved item is recorded as skipped, not planned.' );

[ $db, $domain, $service ] = tr_setup();
tr_make_live( $domain, 1 );
$domain->items[1]['person_state'] = array( 'working' => false, 'working_passages' => array(), 'live_passages' => array( 'description' ) );
$domain->items[1]['description']  = '<p>Hello <strong>world</strong> 1, revised</p>';
$changed_person = tr_check_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'check-english-person' ) );
tr_assert( 0 === $changed_person['selected'] && 'source_changed' === ( $changed_person['skipped'][0]['reason'] ?? null ), 'a person passage whose English moved also keeps the item out.' );

// The English moving between the claim and the last hand-in writes nothing.
[ $db, $domain, $service ] = tr_setup();
tr_make_live( $domain, 1 );
$start  = tr_check_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'check-english-handin' ) );
$packet = tr_lease( $start );
$domain->items[1]['description'] = '<p>Hello <strong>world</strong> 1, revised</p>';
$late_english = $service->execute( 'submit', tr_args( $start, $packet ) + array( 'result' => tr_check_result( $packet, 'corrected' ), 'claim_next' => false ), 1 );
tr_assert( array() === $domain->saves && array() === $domain->publishes, 'an English that moved before the write writes nothing.' );
tr_assert( 'skipped' === $db->unit_row( $start['run_key'], 'library-item:1:title' )['status'] && 'source_changed' === $db->unit_row( $start['run_key'], 'library-item:1:title' )['reason'], 'an English that moved at finish ends the item skipped source_changed.' );

// A publication between the write and the settlement takes no machine check.
[ $db, $domain, $service ] = tr_setup();
tr_make_live( $domain, 1 );
tr_make_live( $domain, 2 );
$start = tr_check_start( $service, array( 'item_ids' => array( 1, 2 ), 'idempotency_key' => 'check-publish-later', 'ending' => 'publish', 'max_units' => 2, 'claim' => false ) );
$first = tr_claim( $service, $start );
$service->execute( 'submit', tr_args( $start, $first ) + array( 'result' => tr_check_result( $first, 'corrected' ), 'claim_next' => false ), 1 );
$domain->items[1]['translation']['title']                 = 'Osobisty tytuł';
$domain->items[1]['translation']['published_title']       = 'Osobisty tytuł';
$domain->items[1]['translation']['description']           = '<p>Osobisty <strong>opis</strong> 1</p>';
$domain->items[1]['translation']['published_description'] = '<p>Osobisty <strong>opis</strong> 1</p>';
$domain->items[1]['translation']['published_version_id']  = 9;
$domain->items[1]['live_version']                         = array( 'id' => 9, 'mode' => 'review', 'machine_check' => null, 'unit_hashes' => null, 'replaced_at' => null );
$second = tr_claim( $service, $start );
$service->execute( 'submit', tr_args( $start, $second ) + array( 'result' => tr_check_result( $second, 'corrected' ), 'claim_next' => false ), 1 );
$service->execute( 'status', array( 'run' => $start['run_key'] ), 1 );
$person_checks = array_values(
	array_filter(
		$domain->checks,
		static fn( array $recorded_check ): bool => 1 === (int) ( $recorded_check['item_id'] ?? 0 )
	)
);
tr_assert( array() === $person_checks, 'a person publication between the write and the settle takes no machine check.' );
tr_assert( null === $domain->items[1]['live_version']['machine_check'], 'the person version carries no check.' );

// The same with another model's publication of a different text.
[ $db, $domain, $service ] = tr_setup();
tr_make_live( $domain, 1 );
tr_make_live( $domain, 2 );
$start = tr_check_start( $service, array( 'item_ids' => array( 1, 2 ), 'idempotency_key' => 'check-publish-model-later', 'ending' => 'publish', 'max_units' => 2, 'claim' => false ) );
$first = tr_claim( $service, $start );
$service->execute( 'submit', tr_args( $start, $first ) + array( 'result' => tr_check_result( $first, 'corrected' ), 'claim_next' => false ), 1 );
$domain->items[1]['translation']['title']                 = 'Inny model';
$domain->items[1]['translation']['published_title']       = 'Inny model';
$domain->items[1]['translation']['description']           = '<p>Inny <strong>model</strong> 1</p>';
$domain->items[1]['translation']['published_description'] = '<p>Inny <strong>model</strong> 1</p>';
$domain->items[1]['translation']['published_version_id']  = 9;
$domain->items[1]['live_version']                         = array( 'id' => 9, 'mode' => 'model', 'machine_check' => null, 'unit_hashes' => null, 'replaced_at' => null );
$second = tr_claim( $service, $start );
$service->execute( 'submit', tr_args( $start, $second ) + array( 'result' => tr_check_result( $second, 'corrected' ), 'claim_next' => false ), 1 );
$service->execute( 'status', array( 'run' => $start['run_key'] ), 1 );
tr_assert( 1 === count( $domain->checks ) && 2 === ( $domain->checks[0]['item_id'] ?? 0 ), 'another model publication of another text takes no check, while the run own item keeps its own.' );

// A failed record leaves the sweep to try again; a refused version settles it.
[ $db, $domain, $service ] = tr_setup();
tr_make_live( $domain, 1 );
$domain->check_modes[1] = 'infra';
$start                  = tr_check_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'check-record-retry' ) );
$packet                 = tr_lease( $start );
$service->execute( 'submit', tr_args( $start, $packet ) + array( 'result' => tr_check_result( $packet ), 'claim_next' => false ), 1 );
tr_assert( 0 === (int) $db->run_row( $start['run_key'] )['checks_recorded'], 'a failed record does not settle the sweep.' );
$domain->check_modes[1] = 'ok';
$service->execute( 'status', array( 'run' => $start['run_key'] ), 1 );
tr_assert( 1 === count( $domain->checks ) && 1 === (int) $db->run_row( $start['run_key'] )['checks_recorded'], 'the next sweep records the machine check.' );

[ $db, $domain, $service ] = tr_setup();
tr_make_live( $domain, 1 );
$domain->check_modes[1] = 'stale';
$start                  = tr_check_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'check-record-stale' ) );
$packet                 = tr_lease( $start );
$service->execute( 'submit', tr_args( $start, $packet ) + array( 'result' => tr_check_result( $packet ), 'claim_next' => false ), 1 );
tr_assert( array() === $domain->checks && 1 === (int) $db->run_row( $start['run_key'] )['checks_recorded'], 'a refused version settles the sweep with nothing recorded.' );

// A text under check that moved before its packet is claimed ends skipped.
[ $db, $domain, $service ] = tr_setup();
tr_make_live( $domain, 1 );
$start = tr_check_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'check-moved-claim', 'claim' => false ) );
$domain->items[1]['translation']['title']           = 'Nowy tytuł';
$domain->items[1]['translation']['published_title'] = 'Nowy tytuł';
$moved = tr_claim( $service, $start );
tr_assert( is_array( $moved ) && 'library-item:1:description' === ( $moved['units'][0]['unit_id'] ?? null ), 'a unit whose text under check moved is not offered.' );
tr_assert( 'skipped' === $db->unit_row( $start['run_key'], 'library-item:1:title' )['status'] && 'current_changed' === $db->unit_row( $start['run_key'], 'library-item:1:title' )['reason'], 'a moved text under check ends skipped current_changed at claim.' );

// A text under check that moves while leased ends skipped at hand-in.
[ $db, $domain, $service ] = tr_setup();
tr_make_live( $domain, 1 );
$start  = tr_check_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'check-moved-handin' ) );
$packet = tr_lease( $start );
$domain->items[1]['translation']['description']           = '<p>Inny <strong>opis</strong> 1</p>';
$domain->items[1]['translation']['published_description'] = '<p>Inny <strong>opis</strong> 1</p>';
$handed = $service->execute( 'submit', tr_args( $start, $packet ) + array( 'result' => tr_check_result( $packet ), 'claim_next' => false ), 1 );
tr_assert( 1 === ( $handed['counts']['skipped'] ?? null ) && 'current_changed' === ( $db->unit_row( $start['run_key'], 'library-item:1:description' )['reason'] ?? null ), 'a text under check that moved at hand-in ends skipped current_changed.' );

// English that moved before the packet is claimed ends skipped source_changed.
[ $db, $domain, $service ] = tr_setup();
tr_make_live( $domain, 1 );
$start = tr_check_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'check-english-claim', 'claim' => false ) );
$domain->items[1]['description'] = '<p>Hello <strong>world</strong> 1, revised</p>';
$moved_english = tr_claim( $service, $start );
tr_assert( 'skipped' === $db->unit_row( $start['run_key'], 'library-item:1:description' )['status'] && 'source_changed' === $db->unit_row( $start['run_key'], 'library-item:1:description' )['reason'], 'an English that moved ends skipped source_changed at claim.' );
tr_assert( is_array( $moved_english ) && 'library-item:1:title' === ( $moved_english['units'][0]['unit_id'] ?? null ), 'the unit whose English did not move is still offered.' );

// A check run made by a translate run takes its items while their text is current.
[ $db, $domain, $service ] = tr_setup();
$translate_start = tr_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'made-by-translate' ) );
$translate_lease = tr_lease( $translate_start );
$service->execute( 'submit', tr_args( $translate_start, $translate_lease ) + array( 'result' => tr_result( $translate_lease ) ), 1 );
$made_by = $service->execute( 'start', array( 'selector' => array( 'pass' => 'check', 'made_by_run' => $translate_start['run_key'] ), 'target_language' => 'pl', 'idempotency_key' => 'made-by-check', 'claim' => false ), 1 );
tr_assert( 1 === ( $made_by['selected'] ?? null ) && 2 === ( $made_by['left'] ?? null ), 'made_by_run takes the items a run wrote while their text is current.' );
$domain->items[1]['translation']['title'] = 'Ktoś to zmienił';
$made_by_moved = $service->execute( 'start', array( 'selector' => array( 'pass' => 'check', 'made_by_run' => $translate_start['run_key'] ), 'target_language' => 'pl', 'idempotency_key' => 'made-by-check-2', 'claim' => false ), 1 );
tr_assert( 1 === $made_by_moved['selected'] && 1 === $made_by_moved['left'] && null === $db->unit_row( $made_by_moved['run_key'], 'library-item:1:title' ), 'made_by_run drops the field whose written text moved.' );
$domain->items[1]['translation']['description'] = '<p>Ktoś <strong>zmienił</strong> opis 1</p>';
$made_by_gone = $service->execute( 'start', array( 'selector' => array( 'pass' => 'check', 'made_by_run' => $translate_start['run_key'] ), 'target_language' => 'pl', 'idempotency_key' => 'made-by-check-3', 'claim' => false ), 1 );
tr_assert( 0 === $made_by_gone['selected'] && 'current_changed' === ( $made_by_gone['skipped'][0]['reason'] ?? null ), 'made_by_run skips an item whose every written field moved with current_changed.' );

// A run from before this release has no written fingerprint.
[ $db, $domain, $service ] = tr_setup();
$db->rows['wp_free_library_translation_runs'][1] = array(
	'id'                  => 1,
	'run_key'             => 'legacy-run',
	'owner_user_id'       => 1,
	'kind'                => 'library_item_metadata_translation',
	'target_language'     => 'pl',
	'options_json'        => json_encode( array( 'ending' => 'draft', 'pass' => 'translate', 'units_table' => 1, 'lean' => array( 'profile' => 'lean', 'pass' => 'translate', 'max_units' => 32, 'source_language' => 'en', 'target_language' => 'pl', 'glossary' => array() ) ), JSON_THROW_ON_ERROR ),
	'idempotency_key'     => hash( 'sha256', 'legacy-key' ),
	'request_fingerprint' => str_repeat( 'a', 64 ),
	'status'              => 'completed',
	'counts_json'         => json_encode( array(), JSON_THROW_ON_ERROR ),
	'units_json'          => json_encode( array( array( 'unit_id' => 'library-item:1:title', 'item_id' => 1, 'field' => 'title', 'status' => 'saved', 'reason' => null ) ), JSON_THROW_ON_ERROR ),
	'protocol_hash'       => str_repeat( 'b', 64 ),
	'checks_voided'       => null,
	'checks_recorded'     => 0,
	'created_at'          => '2026-11-01 10:00:00',
	'updated_at'          => '2026-11-01 10:00:00',
);
$db->rows['wp_free_library_translation_run_units'][1] = array(
	'id'                  => 1,
	'run_id'              => 1,
	'unit_id'             => 'library-item:1:title',
	'item_id'             => 1,
	'field_key'           => 'title',
	'status'              => 'saved',
	'reason'              => null,
	'problems'            => 0,
	'offered'             => 1,
	'batch_id'            => null,
	'source_fingerprint'  => null,
	'source_hash'         => null,
	'expected_revision'   => 0,
	'handed_json'         => null,
	'handed_at'           => null,
	'unit_json'           => null,
	'worker'              => null,
	'probe'               => 0,
	'probe_of_json'       => null,
	'checked_text'        => null,
	'checked_version_id'  => null,
	'current_fingerprint' => null,
	'written_fingerprint' => null,
	'created_at'          => '2026-11-01 10:00:00',
	'updated_at'          => '2026-11-01 10:00:00',
);
$outdated = $service->execute( 'start', array( 'selector' => array( 'pass' => 'check', 'made_by_run' => 'legacy-run' ), 'target_language' => 'pl', 'idempotency_key' => 'made-by-outdated', 'claim' => false ), 1 );
tr_assert( tr_error( $outdated, 'translation_run_outdated' ) && 'Check its items with states: unchecked.' === $outdated->get_error_message(), 'made_by_run on a run without written fingerprints answers translation_run_outdated.' );

// A made_by_run check pages the written items with an explicit cursor.
[ $db, $domain, $service ] = tr_setup();
$translate_start = tr_start( $service, array( 'item_ids' => array( 1, 2, 3 ), 'idempotency_key' => 'made-by-paged-translate' ) );
$translate_lease = tr_lease( $translate_start );
$service->execute( 'submit', tr_args( $translate_start, $translate_lease ) + array( 'result' => tr_result( $translate_lease ) ), 1 );
$page_one = $service->execute( 'start', array( 'selector' => array( 'pass' => 'check', 'made_by_run' => $translate_start['run_key'], 'limit' => 1 ), 'target_language' => 'pl', 'idempotency_key' => 'made-by-page-1', 'claim' => false ), 1 );
tr_assert( is_array( $page_one ) && 1 === $page_one['selected'] && true === $page_one['more'] && is_string( $page_one['cursor'] ), 'the first made_by_run page reports more and a cursor.' );
$page_two = $service->execute( 'start', array( 'selector' => array( 'pass' => 'check', 'made_by_run' => $translate_start['run_key'], 'limit' => 1 ), 'cursor' => $page_one['cursor'], 'target_language' => 'pl', 'idempotency_key' => 'made-by-page-2', 'claim' => false ), 1 );
tr_assert( is_array( $page_two ) && 1 === $page_two['selected'] && true === $page_two['more'] && is_string( $page_two['cursor'] ) && array( 2 ) === tr_run_item_ids( $db, (string) $page_two['run_key'] ), 'the second made_by_run page advances past the first item.' );
$page_three = $service->execute( 'start', array( 'selector' => array( 'pass' => 'check', 'made_by_run' => $translate_start['run_key'], 'limit' => 1 ), 'cursor' => $page_two['cursor'], 'target_language' => 'pl', 'idempotency_key' => 'made-by-page-3', 'claim' => false ), 1 );
tr_assert( is_array( $page_three ) && 1 === $page_three['selected'] && false === $page_three['more'] && null === $page_three['cursor'] && array( 3 ) === tr_run_item_ids( $db, (string) $page_three['run_key'] ), 'the last made_by_run page ends the sweep with no cursor.' );
$made_by_overview = $service->execute( 'overview', array( 'selector' => array( 'pass' => 'check', 'made_by_run' => $translate_start['run_key'] ), 'target_language' => 'pl' ), 1 );
tr_assert( is_array( $made_by_overview ) && 3 === ( $made_by_overview['counts']['made_by_run'] ?? null ) && 3 === ( $made_by_overview['total'] ?? null ) && 200 === ( $made_by_overview['cap'] ?? null ) && false === ( $made_by_overview['capped'] ?? null ), 'the made_by_run overview reports its cap and count.' );

// Eleven items take the contract's probes; a one-packet check still offers its
// probe and holds its target and donor back.
[ $db, $domain, $service ] = tr_setup();
tr_make_live_all( $domain, 12 );
$domain->items = array_intersect_key( $domain->items, array_fill_keys( range( 1, 12 ), true ) );
$start         = tr_check_start( $service, array( 'item_ids' => range( 1, 12 ), 'idempotency_key' => 'probe-one-packet' ) );
$packet        = tr_lease( $start );
$probe_rows    = array_values(
	array_filter(
		$db->rows['wp_free_library_translation_run_units'],
		static fn( array $row ): bool => ! empty( $row['probe'] )
	)
);
tr_assert( 1 === count( $probe_rows ), 'a twelve-item check plants one probe.' );
$probe_ids = array_column( $probe_rows, 'unit_id' );
$packet_ids = array_values( array_map( 'strval', array_column( $packet['units'], 'unit_id' ) ) );
tr_assert( 1 === count( array_intersect( $probe_ids, $packet_ids ) ) && 23 === count( $packet_ids ), 'a one-packet check offers its probe in one unit fewer of real work.' );
$probe_of = json_decode( (string) ( $probe_rows[0]['probe_of_json'] ?? '{}' ), true );
$probe_of = is_array( $probe_of ) ? $probe_of + array( 'target' => '', 'donor' => '' ) : array( 'target' => '', 'donor' => '' );
tr_assert( ! in_array( $probe_of['target'], $packet_ids, true ) && ! in_array( $probe_of['donor'], $packet_ids, true ), 'a probe is never in the same packet as its target or donor.' );
$sorted_ids = $packet_ids;
sort( $sorted_ids, SORT_STRING );
tr_assert( $packet_ids === $sorted_ids, 'a probe sorts among the packet\'s units by its number.' );
tr_assert( 1 === preg_match( '/^library-item:([1-9][0-9]*):(title|description)$/', (string) $probe_ids[0], $probe_match ) && ! isset( $domain->items[ (int) $probe_match[1] ] ), 'a probe names no Library item and matches the unit pattern.' );
$contract_probe_inputs = array();
foreach ( $domain->items as $contract_item_id => $contract_item ) {
	$contract_check = $domain->snapshot( (int) $contract_item_id, 'pl', 1 )['check'];
	foreach ( array( 'title', 'description' ) as $contract_field ) {
		$contract_probe_inputs[ 'library-item:' . (int) $contract_item_id . ':' . $contract_field ] = array(
			'format'  => 'description' === $contract_field ? 'html' : 'plain',
			'english' => (string) $contract_item[ $contract_field ],
			'current' => (string) $contract_check['current'][ $contract_field ],
		);
	}
}
$contract_probes = IARF_Translation_Contract_V1::check_probes( $start['run_key'], $contract_probe_inputs );
tr_assert( 1 === count( $contract_probes ) && $contract_probes[0]['english_of'] === $probe_of['target'] && $contract_probes[0]['current_of'] === $probe_of['donor'], 'the planted probe is the contract\'s choice for this run and its units.' );
$probe_target_row = null === $db->unit_row( $start['run_key'], (string) $probe_of['target'] ) ? array( 'field_key' => '' ) : $db->unit_row( $start['run_key'], (string) $probe_of['target'] );
tr_assert( str_ends_with( (string) $probe_ids[0], ':' . (string) $probe_target_row['field_key'] ), 'a probe takes its target\'s field.' );
$probe_census = json_decode( (string) $db->run_row( $start['run_key'] )['units_json'], true, 64, JSON_THROW_ON_ERROR );
$probe_place  = (int) ( hexdec( substr( hash( 'sha256', $start['run_key'] . "\n" . $probe_of['target'] ), 0, 8 ) ) % max( 1, count( $probe_census ) ) );
$probe_centre = (int) ( $probe_census[ $probe_place ]['item_id'] ?? 0 );
$used_items   = array();
foreach ( $db->rows['wp_free_library_translation_run_units'] as $run_unit_row ) {
	if ( (int) $run_unit_row['run_id'] === (int) $db->run_row( $start['run_key'] )['id'] && empty( $run_unit_row['probe'] ) ) {
		$used_items[ (int) $run_unit_row['item_id'] ] = true;
	}
}
$nearest_free = 0;
for ( $probe_step = 0; $probe_step <= 1000 && 0 === $nearest_free; $probe_step++ ) {
	$probe_candidates = 0 === $probe_step ? array( $probe_centre ) : array( $probe_centre - $probe_step, $probe_centre + $probe_step );
	foreach ( $probe_candidates as $probe_candidate ) {
		if ( $probe_candidate < 1 || isset( $used_items[ $probe_candidate ] ) || isset( $domain->items[ $probe_candidate ] ) ) {
			continue;
		}
		$nearest_free = (int) $probe_candidate;
		break;
	}
}
tr_assert( (int) $probe_match[1] === $nearest_free, 'a probe id is the free id nearest the item at its place.' );
$status = $service->execute( 'status', array( 'run' => $start['run_key'] ), 1 );
tr_assert( 24 === array_sum( $status['counts'] ) && 24 === $status['left'] && 2 === $status['counts']['pending'], 'a probe never appears in a run\'s counts or left.' );
$check_overview_runs = $service->execute( 'list', array(), 1 );
tr_assert( 1 === $check_overview_runs['total'] && null === $check_overview_runs['runs'][0]['checks_voided'], 'list reports a check run with a null checks_voided.' );

// The probe is answered doubtful and every real unit right: the run records
// its checks once the held-back units arrive.
$result   = tr_set_verdict( tr_check_result( $packet ), (string) $probe_ids[0], 'doubtful', 'Uncertain' );
$service->execute( 'submit', tr_args( $start, $packet ) + array( 'result' => $result, 'claim_next' => false ), 1 );
$held     = $service->execute( 'claim', array( 'run' => $start['run_key'] ), 1 );
$held_ids = array_map( 'strval', array_column( $held['units'], 'unit_id' ) );
tr_assert( 2 === count( $held_ids ) && in_array( $probe_of['target'], $held_ids, true ) && in_array( $probe_of['donor'], $held_ids, true ), 'the held-back target and donor go in a later packet.' );
$service->execute( 'submit', tr_args( $start, $held ) + array( 'result' => tr_check_result( $held ) ), 1 );
tr_assert( 12 === count( $domain->checks ), 'a check whose probe is doubtful records every item\'s machine check.' );

// A probe answered right voids the run and records nothing.
[ $db, $domain, $service ] = tr_setup();
tr_make_live_all( $domain, 12 );
$domain->items = array_intersect_key( $domain->items, array_fill_keys( range( 1, 12 ), true ) );
$start         = tr_check_start( $service, array( 'item_ids' => range( 1, 12 ), 'idempotency_key' => 'probe-right' ) );
$packet        = tr_lease( $start );
tr_assert( 1 === count( array_filter( $db->rows['wp_free_library_translation_run_units'], static fn( array $row ): bool => ! empty( $row['probe'] ) ) ), 'a twelve-item check plants one probe.' );
$service->execute( 'submit', tr_args( $start, $packet ) + array( 'result' => tr_check_result( $packet ), 'claim_next' => false ), 1 );
$held = $service->execute( 'claim', array( 'run' => $start['run_key'] ), 1 );
$service->execute( 'submit', tr_args( $start, $held ) + array( 'result' => tr_check_result( $held ), 'claim_next' => false ), 1 );
$voided = $service->execute( 'status', array( 'run' => $start['run_key'] ), 1 );
tr_assert( array() === $domain->checks, 'a probe answered right records no machine check.' );
tr_assert( 'probe_right' === ( $voided['checks_voided'] ?? null ), 'a voided run says so in status.' );
$voided_list = $service->execute( 'list', array(), 1 );
tr_assert( 'probe_right' === ( $voided_list['runs'][0]['checks_voided'] ?? null ), 'a voided run says so in list.' );

// A probe left unanswered records nothing.
[ $db, $domain, $service ] = tr_setup();
tr_make_live_all( $domain, 12 );
$domain->items = array_intersect_key( $domain->items, array_fill_keys( range( 1, 12 ), true ) );
$start         = tr_check_start( $service, array( 'item_ids' => range( 1, 12 ), 'idempotency_key' => 'probe-unanswered' ) );
$packet        = tr_lease( $start );
$probe_candidates = array_values(
	array_filter(
		array_column( $packet['units'], 'unit_id' ),
		static fn( string $unit_id ): bool => ! isset( $domain->items[ (int) preg_replace( '/^library-item:([0-9]+):.*$/', '$1', $unit_id ) ] )
	)
);
tr_assert( 1 === count( $probe_candidates ), 'a twelve-item check plants one probe.' );
$probe_id = (string) ( $probe_candidates[0] ?? '' );
$real_only = array();
foreach ( tr_check_result( $packet )['items'] as $result_item ) {
	if ( $result_item['unit_id'] !== $probe_id ) {
		$real_only[] = $result_item;
	}
}
$service->execute( 'submit', tr_args( $start, $packet ) + array( 'result' => array( 'kind' => 'library_item_metadata_translation', 'items' => $real_only ), 'claim_next' => false ), 1 );
$held = $service->execute( 'claim', array( 'run' => $start['run_key'] ), 1 );
$service->execute( 'submit', tr_args( $start, $held ) + array( 'result' => tr_check_result( $held ), 'claim_next' => false ), 1 );
tr_assert( array() === $domain->checks, 'a probe left unanswered records no machine check.' );

// Probes are spread over a long run, not saved for the last packet.
[ $db, $domain, $service ] = tr_setup();
tr_make_live_all( $domain, 71 );
$domain->items = array_intersect_key( $domain->items, array_fill_keys( range( 1, 71 ), true ) );
$start   = tr_check_start( $service, array( 'item_ids' => range( 1, 71 ), 'idempotency_key' => 'probe-spread', 'max_units' => 32 ) );
$packets = array();
$claim   = tr_lease( $start );
$guard   = 0;
while ( is_array( $claim ) && is_array( $claim['units'] ?? null ) && $guard < 12 ) {
	++$guard;
	$ids       = array_values( array_map( 'strval', array_column( $claim['units'], 'unit_id' ) ) );
	$packets[] = $ids;
	$service->execute( 'submit', tr_args( $start, $claim ) + array( 'result' => tr_check_result( $claim ), 'claim_next' => false ), 1 );
	$claim = $service->execute( 'claim', array( 'run' => $start['run_key'] ), 1 );
}
$spread_probes = array_values(
	array_filter(
		$db->rows['wp_free_library_translation_run_units'],
		static fn( array $row ): bool => ! empty( $row['probe'] )
	)
);
$probe_packets = array();
foreach ( $packets as $index => $ids ) {
	foreach ( $ids as $id ) {
		if ( ! isset( $domain->items[ (int) preg_replace( '/^library-item:([0-9]+):.*$/', '$1', $id ) ] ) ) {
			$probe_packets[] = $index;
			break;
		}
	}
}
tr_assert( 3 === count( $spread_probes ) && count( $packets ) >= 5, 'a long check plants the contract\'s probes over several packets.' );
tr_assert( array() !== $probe_packets && min( $probe_packets ) < count( $packets ) - 1, 'probes are spread over the run, not all in its last packet.' );

// An expired lease returns its probe, byte for byte, and the run still records.
[ $db, $domain, $service ] = tr_setup();
tr_make_live_all( $domain, 12 );
$domain->items = array_intersect_key( $domain->items, array_fill_keys( range( 1, 12 ), true ) );
$start         = tr_check_start( $service, array( 'item_ids' => range( 1, 12 ), 'idempotency_key' => 'probe-expiry' ) );
$packet        = tr_lease( $start );
$probe_before  = array_values( array_filter( $db->rows['wp_free_library_translation_run_units'], static fn( array $row ): bool => ! empty( $row['probe'] ) ) );
$db->expire_batch( (int) $packet['batch_id'] );
$reclaimed     = tr_claim( $service, $start );
$reclaimed_ids = array_map( 'strval', array_column( $reclaimed['units'], 'unit_id' ) );
$probe_after   = $db->unit_row( $start['run_key'], (string) $probe_before[0]['unit_id'] );
tr_assert( 1 === count( $probe_before ) && in_array( (string) $probe_before[0]['unit_id'], $reclaimed_ids, true ), 'an expired lease returns its probe to the next claim.' );
tr_assert( ( $probe_before[0]['unit_json'] ?? null ) === ( $probe_after['unit_json'] ?? null ), 'the reclaimed probe keeps its stored unit byte for byte.' );
$service->execute( 'submit', tr_args( $start, $reclaimed ) + array( 'result' => tr_set_result( tr_check_result( $reclaimed ), (string) $probe_before[0]['unit_id'], 'doubtful', 'Uncertain' ), 'claim_next' => false ), 1 );
$held_units = $service->execute( 'claim', array( 'run' => $start['run_key'] ), 1 );
$service->execute( 'submit', tr_args( $start, $held_units ) + array( 'result' => tr_check_result( $held_units ), 'claim_next' => false ), 1 );
tr_assert( 12 === count( $domain->checks ), 'a reclaimed probe still lets the run record its checks when answered honestly.' );

// A released lease returns its probe too.
[ $db, $domain, $service ] = tr_setup();
tr_make_live_all( $domain, 12 );
$domain->items = array_intersect_key( $domain->items, array_fill_keys( range( 1, 12 ), true ) );
$start         = tr_check_start( $service, array( 'item_ids' => range( 1, 12 ), 'idempotency_key' => 'probe-release' ) );
$packet        = tr_lease( $start );
$probe_rows    = array_values( array_filter( $db->rows['wp_free_library_translation_run_units'], static fn( array $row ): bool => ! empty( $row['probe'] ) ) );
$service->execute( 'release', tr_args( $start, $packet ), 1 );
$released      = tr_claim( $service, $start );
$released_ids  = array_map( 'strval', array_column( $released['units'], 'unit_id' ) );
tr_assert( in_array( (string) $probe_rows[0]['unit_id'], $released_ids, true ), 'a released lease returns its probe.' );

// A cancelled check with its probe unanswered records nothing.
[ $db, $domain, $service ] = tr_setup();
tr_make_live_all( $domain, 12 );
$domain->items = array_intersect_key( $domain->items, array_fill_keys( range( 1, 12 ), true ) );
$start         = tr_check_start( $service, array( 'item_ids' => range( 1, 12 ), 'idempotency_key' => 'probe-cancel-unanswered' ) );
$packet        = tr_lease( $start );
$answered      = array();
$probe_in_run  = '';
foreach ( tr_check_result( $packet )['items'] as $result_item ) {
	if ( ! isset( $domain->items[ (int) preg_replace( '/^library-item:([0-9]+):.*$/', '$1', (string) $result_item['unit_id'] ) ] ) ) {
		$probe_in_run = (string) $result_item['unit_id'];
		continue;
	}
	$answered[] = $result_item;
}
tr_assert( '' !== $probe_in_run && count( $answered ) === count( $packet['units'] ) - 1, 'the packet holds every real unit and one probe.' );
$submitted = $service->execute(
	'submit',
	tr_args( $start, $packet ) + array(
		'result'     => array( 'kind' => 'library_item_metadata_translation', 'items' => $answered ),
		'claim_next' => false,
	)
, 1 );
$confirmed_units = array_values(
	array_filter(
		is_array( $submitted['units'] ?? null ) ? $submitted['units'] : array(),
		static fn( array $outcome ): bool => 'confirmed' === (string) ( $outcome['status'] ?? '' )
	)
);
tr_assert( array() !== $confirmed_units, 'the answered units hold their verdicts.' );
$service->execute( 'cancel', array( 'run' => $start['run_key'] ), 1 );
$cancelled_unanswered = array_values( array_filter( $db->rows['wp_free_library_translation_run_units'], static fn( array $row ): bool => ! empty( $row['probe'] ) ) );
tr_assert( 'probe_unanswered' === ( $cancelled_unanswered[0]['reason'] ?? null ), 'a probe cancelled unanswered says so.' );
tr_assert( array() === $domain->checks, 'a cancelled check with its probe unanswered records nothing.' );

// Cancelling a check drops its leased probes.
[ $db, $domain, $service ] = tr_setup();
tr_make_live_all( $domain, 12 );
$domain->items = array_intersect_key( $domain->items, array_fill_keys( range( 1, 12 ), true ) );
$start         = tr_check_start( $service, array( 'item_ids' => range( 1, 12 ), 'idempotency_key' => 'probe-cancel' ) );
$packet        = tr_lease( $start );
tr_assert( 1 === count( array_filter( $db->rows['wp_free_library_translation_run_units'], static fn( array $row ): bool => ! empty( $row['probe'] ) ) ), 'a twelve-item check plants one probe.' );
$service->execute( 'cancel', array( 'run' => $start['run_key'] ), 1 );
$cancelled_probes = array_values( array_filter( $db->rows['wp_free_library_translation_run_units'], static fn( array $row ): bool => ! empty( $row['probe'] ) ) );
tr_assert( 1 === count( $cancelled_probes ) && 'dropped' === $cancelled_probes[0]['status'], 'cancelling a check drops its leased probe.' );

// A replayed packet keeps its probe.
[ $db, $domain, $service ] = tr_setup();
tr_make_live_all( $domain, 12 );
$domain->items = array_intersect_key( $domain->items, array_fill_keys( range( 1, 12 ), true ) );
$start         = tr_check_start( $service, array( 'item_ids' => range( 1, 12 ), 'idempotency_key' => 'probe-replay' ) );
$packet        = tr_lease( $start );
tr_assert( 1 === count( array_filter( $db->rows['wp_free_library_translation_run_units'], static fn( array $row ): bool => ! empty( $row['probe'] ) ) ), 'a twelve-item check plants one probe.' );
$replayed      = $service->execute( 'get_batch', tr_args( $start, $packet ), 1 );
$replayed_ids  = array_map( 'strval', array_column( $replayed['units'], 'unit_id' ) );
$replay_probes = array_values( array_filter( $db->rows['wp_free_library_translation_run_units'], static fn( array $row ): bool => ! empty( $row['probe'] ) ) );
tr_assert( in_array( (string) $replay_probes[0]['unit_id'], $replayed_ids, true ), 'a replayed packet keeps its probe.' );

// A check never replaces a person's working text, whatever the run asked for.
[ $db, $domain, $service ] = tr_setup();
tr_make_live( $domain, 1 );
$start  = tr_check_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'check-no-replace', 'replace_person_version' => true ) );
$packet = tr_lease( $start );
$domain->items[1]['person_state'] = array( 'working' => true, 'working_passages' => array( 'title', 'description' ), 'live_passages' => array() );
$domain->save_modes[1]          = 'person';
$no_replace                     = $service->execute( 'submit', tr_args( $start, $packet ) + array( 'result' => tr_check_result( $packet, 'corrected' ), 'claim_next' => false ), 1 );
tr_assert( 1 === count( $domain->saves ) && false === $domain->saves[0]['replace_person_version'], 'a check never asks to replace a person working text.' );
tr_assert( 2 === ( $no_replace['counts']['skipped'] ?? null ) && 'person_version' === ( $no_replace['problems'][0]['reason'] ?? null ), 'a correction that would end in a person working text ends skipped person_version.' );

[ $db, $domain, $service ] = tr_setup();
tr_make_live( $domain, 1 );
$start  = tr_check_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'check-no-replace-publish', 'ending' => 'publish', 'replace_person_version' => true ) );
$packet = tr_lease( $start );
$domain->items[1]['person_state'] = array( 'working' => true, 'working_passages' => array( 'title', 'description' ), 'live_passages' => array() );
$service->execute( 'submit', tr_args( $start, $packet ) + array( 'result' => tr_check_result( $packet, 'corrected' ), 'claim_next' => false ), 1 );
tr_assert( 1 === count( $domain->publishes ) && false === $domain->publishes[0]['replace_person_version'], 'a publishing check never replaces a person working text either.' );

// A draft already waiting for a person counts as handed in.
[ $db, $domain, $service ] = tr_setup();
tr_make_live( $domain, 1 );
$domain->items[1]['translation']['title']               = 'Wersja do przeglądu';
$domain->items[1]['translation']['description']         = '<p>Wersja do <strong>przeglądu</strong> 1</p>';
$domain->items[1]['translation']['working_written_as']  = 'model';
$domain->items[1]['translation']['workflow_status']     = 'in_review';
$domain->items[1]['translation']['working_unit_hashes'] = (string) json_encode( tr_hashes( $domain->items[1] ), JSON_THROW_ON_ERROR );
$start  = tr_check_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'check-review-in-review', 'ending' => 'review' ) );
$packet = tr_lease( $start );
$done   = $service->execute( 'submit', tr_args( $start, $packet ) + array( 'result' => tr_check_result( $packet ), 'claim_next' => false ), 1 );
tr_assert( array() === $domain->reviews, 'a draft already in review is not handed in again.' );
tr_assert( 2 === ( $done['counts']['confirmed'] ?? null ) && 'completed' === $done['run_status'], 'its units end by their verdicts without a failed hand-in.' );

// A verdict handed in one packet is not applied to a text that moved since.
[ $db, $domain, $service ] = tr_setup();
tr_make_draft( $domain, 1 );
$start      = tr_check_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'check-stale-handin', 'ending' => 'publish', 'max_units' => 1 ) );
$title_unit = tr_lease( $start );
$service->execute( 'submit', tr_args( $start, $title_unit ) + array( 'result' => tr_check_result( $title_unit ), 'claim_next' => false ), 1 );
// Another model's save of the field already judged, while the item waits for
// its second field.
$domain->items[1]['translation']['title'] = 'Inny model poprawił tytuł';
$desc_unit = tr_claim( $service, $start );
$service->execute( 'submit', tr_args( $start, $desc_unit ) + array( 'result' => tr_check_result( $desc_unit ), 'claim_next' => false ), 1 );
$service->execute( 'status', array( 'run' => $start['run_key'] ), 1 );
tr_assert( array() === $domain->publishes && array() === $domain->saves, 'a text that moved after its verdict is not written.' );
tr_assert( array() === $domain->checks, 'a text that moved after its verdict records no machine check.' );
tr_assert( 'skipped' === $db->unit_row( $start['run_key'], 'library-item:1:title' )['status'] && 'current_changed' === $db->unit_row( $start['run_key'], 'library-item:1:title' )['reason'], 'the item ends skipped current_changed.' );

// A translate start keeps the request fingerprint a revision 4 owner used, so a
// replay across this release still matches.
[ $db, $domain, $service ] = tr_setup();
$start            = tr_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'fingerprint-key', 'claim' => false ) );
$legacy_request   = array(
	'item_ids'        => array( 1 ),
	'target_language' => 'pl',
	'source_language' => '',
	'max_units'       => 32,
	'ending'          => 'draft',
	'replace_person_version' => false,
);
tr_assert( IARF_Translation_Contract_V1::fingerprint( $legacy_request ) === $db->run_row( $start['run_key'] )['request_fingerprint'], 'a translate start keeps its revision 4 request fingerprint.' );
$replayed = $service->execute( 'start', array( 'item_ids' => array( 1 ), 'target_language' => 'pl', 'idempotency_key' => 'fingerprint-key', 'claim' => false ), 1 );
tr_assert( is_array( $replayed ) && $start['run_key'] === ( $replayed['run_key'] ?? null ), 'a revision 4 shaped replay still answers the stored run.' );

// A check start names its pass in the fingerprint, so it never replays a translate request.
[ $db, $domain, $service ] = tr_setup();
tr_make_live( $domain, 1 );
$check          = tr_check_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'fingerprint-check', 'claim' => false ) );
$check_request  = array(
	'item_ids'        => array( 1 ),
	'target_language' => 'pl',
	'source_language' => '',
	'max_units'       => 32,
	'ending'          => 'draft',
	'pass'            => 'check',
	'replace_person_version' => false,
);
tr_assert( IARF_Translation_Contract_V1::fingerprint( $check_request ) === $db->run_row( $check['run_key'] )['request_fingerprint'], 'a check start names its pass in the request fingerprint.' );

// A check item with one moved unit does not publish and keeps its correction.
[ $db, $domain, $service ] = tr_setup();
tr_make_live( $domain, 1 );
$start  = tr_check_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'check-blocked-publish', 'ending' => 'publish' ) );
$packet = tr_lease( $start );
$domain->items[1]['translation']['description']           = '<p>Inny <strong>opis</strong> 1</p>';
$domain->items[1]['translation']['published_description'] = '<p>Inny <strong>opis</strong> 1</p>';
$blocked_check = $service->execute( 'submit', tr_args( $start, $packet ) + array( 'result' => tr_check_result( $packet, 'corrected' ), 'claim_next' => false ), 1 );
tr_assert( array() === $domain->publishes && 1 === count( $domain->saves ), 'a blocked check item is not published and keeps its correction.' );
tr_assert( 'corrected' === $db->unit_row( $start['run_key'], 'library-item:1:title' )['status'] && 'skipped' === $db->unit_row( $start['run_key'], 'library-item:1:description' )['status'], 'a blocked check keeps each unit\'s own ending.' );

// The worker label is validated and kept for the publication.
[ $db, $domain, $service ] = tr_setup();
$start                     = tr_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'worker-key', 'claim' => false ) );
tr_assert( tr_error( tr_claim( $service, $start, array( 'worker' => '<script>' ) ), 'translation_request_invalid' ), 'an invalid worker label is refused.' );
$labelled = tr_claim( $service, $start, array( 'worker' => 'Model B' ) );
tr_assert( is_array( $labelled ) && 'Model B' === ( $db->unit_row( $start['run_key'], 'library-item:1:title' )['worker'] ?? null ), 'a valid worker label is stored with its unit.' );

// Runs started before the units table keep reads and refusal.
[ $db, $domain, $service ] = tr_setup();
$legacy_units              = array(
	array( 'unit_id' => 'library-item:1:metadata', 'item_id' => 1, 'status' => 'pending', 'snapshot' => array() ),
);
$db->rows['wp_free_library_translation_runs'][1] = array(
	'id'                  => 1,
	'run_key'             => 'legacy-run',
	'owner_user_id'       => 1,
	'kind'                => 'library_item_metadata_translation',
	'target_language'     => 'pl',
	'options_json'        => json_encode( array( 'submit_for_review' => true, 'lean' => array( 'profile' => 'lean', 'max_units' => 32, 'source_language' => 'en', 'target_language' => 'pl', 'glossary' => array() ) ), JSON_THROW_ON_ERROR ),
	'idempotency_key'     => hash( 'sha256', 'legacy-key' ),
	'request_fingerprint' => str_repeat( 'a', 64 ),
	'status'              => 'open',
	'counts_json'         => json_encode( array(), JSON_THROW_ON_ERROR ),
	'units_json'          => json_encode( $legacy_units, JSON_THROW_ON_ERROR ),
	'protocol_hash'       => str_repeat( 'b', 64 ),
	'created_at'          => '2026-11-01 10:00:00',
	'updated_at'          => '2026-11-01 10:00:00',
);
$legacy_status = $service->execute( 'status', array( 'run' => 'legacy-run' ), 1 );
tr_assert( 'open' === $legacy_status['status'] && 1 === $legacy_status['left'], 'an old run still answers status from what it stored.' );
tr_assert( 1 === $service->execute( 'list', array(), 1 )['total'], 'an old run is listed.' );
tr_assert( tr_error( tr_claim( $service, array( 'run_key' => 'legacy-run' ) ), 'translation_run_outdated' ), 'an old run refuses a claim with run_outdated.' );
tr_assert( tr_error( $service->execute( 'renew', array( 'run' => 'legacy-run', 'batch' => 1, 'lease_token' => str_repeat( 'a', 64 ) ), 1 ), 'translation_run_outdated' ), 'an old run refuses a renew with run_outdated.' );
$cancelled = $service->execute( 'cancel', array( 'run' => 'legacy-run' ), 1 );
tr_assert( 'cancelled' === $cancelled['status'], 'an old run can still be cancelled.' );

// A cancel ends leased units and refuses a later hand-in.
[ $db, $domain, $service ] = tr_setup();
$start                     = tr_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'cancel-key' ) );
$lease                     = tr_lease( $start );
$cancelled                 = $service->execute( 'cancel', array( 'run' => $start['run_key'] ), 1 );
tr_assert( 'cancelled' === $cancelled['status'] && 2 === $cancelled['counts']['cancelled'] && 0 === $cancelled['left'], 'cancel ends every open unit, leased ones included.' );
tr_assert( tr_error( $service->execute( 'submit', tr_args( $start, $lease ) + array( 'result' => tr_result( $lease ) ), 1 ), 'translation_run_cancelled' ), 'a hand-in after cancel is refused.' );

// Units already ended at start are not the run's work. A publish run whose
// title was up to date publishes the handed description.
[ $db, $domain, $service ] = tr_setup();
$domain->items[1]['translation'] = array(
	'title'                 => 'Existing title',
	'description'           => '',
	'content_revision'      => 1,
	'published_revision'    => 1,
	'published_title'       => 'Existing title',
	'published_description' => '',
	'working_written_as'    => 'model',
	'field_hashes'          => array(
		'title' => hash( 'sha256', IARF_Translation_Contract_V1::canonical_json( array( 'format' => 'plain', 'text' => 'Source 1' ) ) ),
	),
);
$start = tr_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'uptodate-publish', 'ending' => 'publish', 'max_units' => 1 ) );
$lease = tr_lease( $start );
$done  = $service->execute( 'submit', tr_args( $start, $lease ) + array( 'result' => tr_result( $lease ), 'claim_next' => false ), 1 );
tr_assert( 1 === count( $domain->publishes ) && 0 === (int) $db->unit_row( $start['run_key'], 'library-item:1:title' )['offered'], 'an up-to-date field does not block the publication.' );
tr_assert( 1 === $done['counts']['published'] && 1 === $done['counts']['skipped'], 'the description publishes while the start-skipped title stays skipped.' );

// One unit failing after three problems blocks the ending. The succeeded
// description is saved as a draft and never published.
[ $db, $domain, $service ] = tr_setup();
$start = tr_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'failed-publish', 'ending' => 'publish', 'max_units' => 1, 'claim' => false ) );
for ( $attempt = 1; $attempt <= 3; $attempt++ ) {
	$lease = tr_claim( $service, $start );
	$bad   = tr_with_text( tr_result( $lease ), 'library-item:1:title', $attempt < 3 ? '<b>T</b>' : '   ' );
	$service->execute( 'submit', tr_args( $start, $lease ) + array( 'result' => $bad, 'claim_next' => false ), 1 );
}
tr_assert( 'failed' === $db->unit_row( $start['run_key'], 'library-item:1:title' )['status'], 'the title failed after three problems.' );
$desc_lease = tr_claim( $service, $start );
$blocked    = $service->execute( 'submit', tr_args( $start, $desc_lease ) + array( 'result' => tr_result( $desc_lease ), 'claim_next' => false ), 1 );
tr_assert( array() === $domain->publishes && 1 === count( $domain->saves ), 'a failed unit blocks publication and saves the succeeded unit as a draft.' );
tr_assert( 'saved' === $db->unit_row( $start['run_key'], 'library-item:1:description' )['status'] && 1 === $blocked['counts']['saved'], 'the succeeded description ends saved.' );

// The same block applies to a review ending: no hand-in for review.
[ $db, $domain, $service ] = tr_setup();
$start = tr_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'failed-review', 'ending' => 'review', 'max_units' => 1, 'claim' => false ) );
for ( $attempt = 1; $attempt <= 3; $attempt++ ) {
	$lease = tr_claim( $service, $start );
	$bad   = tr_with_text( tr_result( $lease ), 'library-item:1:title', '<b>T</b>' );
	$service->execute( 'submit', tr_args( $start, $lease ) + array( 'result' => $bad, 'claim_next' => false ), 1 );
}
$desc_lease = tr_claim( $service, $start );
$service->execute( 'submit', tr_args( $start, $desc_lease ) + array( 'result' => tr_result( $desc_lease ), 'claim_next' => false ), 1 );
tr_assert( array() === $domain->reviews && 1 === count( $domain->saves ), 'a failed unit blocks the review hand-in and saves the succeeded unit.' );
tr_assert( 'saved' === $db->unit_row( $start['run_key'], 'library-item:1:description' )['status'], 'the review fallback ends the succeeded unit saved.' );

// A unit that ended source_changed at hand-in blocks the ending too.
[ $db, $domain, $service ] = tr_setup();
$start = tr_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'changed-publish', 'ending' => 'publish', 'max_units' => 1, 'claim' => false ) );
$title_lease = tr_claim( $service, $start );
$domain->items[1]['title'] = 'Changed English';
$changed = $service->execute( 'submit', tr_args( $start, $title_lease ) + array( 'result' => tr_result( $title_lease ), 'claim_next' => false ), 1 );
tr_assert( 'skipped' === $db->unit_row( $start['run_key'], 'library-item:1:title' )['status'] && 'source_changed' === $db->unit_row( $start['run_key'], 'library-item:1:title' )['reason'], 'the title ends source changed at hand-in.' );
$desc_lease = tr_claim( $service, $start );
$service->execute( 'submit', tr_args( $start, $desc_lease ) + array( 'result' => tr_result( $desc_lease ), 'claim_next' => false ), 1 );
tr_assert( array() === $domain->publishes && 1 === count( $domain->saves ) && 'saved' === $db->unit_row( $start['run_key'], 'library-item:1:description' )['status'], 'a source-changed unit blocks publication and saves the succeeded unit.' );

// A selector takes items by state, moves a cursor and reports what it skipped.
[ $db, $domain, $service ] = tr_setup();
$domain->items[1]['state'] = array( 'missing' => true, 'source_changed' => false );
$domain->items[2]['state'] = array( 'missing' => false, 'source_changed' => true );
$domain->items[3]['state'] = array( 'missing' => false, 'source_changed' => false );
$domain->items[4]['state'] = array( 'missing' => true, 'source_changed' => false );
$domain->items = array_intersect_key( $domain->items, array( 1 => true, 2 => true, 3 => true, 4 => true ) );
$selector_start = $service->execute(
	'start',
	array(
		'selector'          => array( 'states' => array( 'missing', 'source_changed' ), 'limit' => 2 ),
		'target_language'   => 'pl',
		'idempotency_key'   => 'selector-key',
		'claim'             => false,
	),
	1
);
if ( is_wp_error( $selector_start ) ) { fwrite( STDERR, 'DBG sel2: ' . $selector_start->get_error_code() . ' ' . json_encode( $selector_start->get_error_data() ) . "\n" ); }
tr_assert( is_array( $selector_start ) && 2 === $selector_start['selected'] && 0 === $selector_start['skipped_count'], 'a selector takes its limit and stops examining.' );
tr_assert( true === $selector_start['more'] && is_string( $selector_start['cursor'] ), 'a selector leaves a cursor while more items remain.' );
$selector_options = json_decode( (string) $db->run_row( $selector_start['run_key'] )['options_json'], true, 64, JSON_THROW_ON_ERROR );
tr_assert( is_array( $selector_options['selector'] ?? null ) && 'c5' !== substr( (string) $selector_options['cursor'], 0, 3 ) && 0 === strpos( (string) $selector_options['cursor'], 'c4.' ), 'the selector and its cursor are stored with the run.' );
$next_start = $service->execute(
	'start',
	array(
		'selector'          => array( 'states' => array( 'missing', 'source_changed' ), 'limit' => 2 ),
		'cursor'            => $selector_start['cursor'],
		'target_language'   => 'pl',
		'idempotency_key'   => 'selector-key-2',
		'claim'             => false,
	),
	1
);
tr_assert( is_array( $next_start ) && 1 === $next_start['selected'] && 1 === $next_start['skipped_count'] && false === $next_start['more'] && null === $next_start['cursor'], 'the next selector page skips the ineligible item and finishes the sweep.' );
tr_assert( 'unchanged' === ( $next_start['skipped'][0]['reason'] ?? null ) && 3 === ( $next_start['skipped'][0]['source'] ?? null ), 'an item outside the selected states is skipped unchanged.' );

// The cursor is bound to its selector.
[ $db, $domain, $service ] = tr_setup();
$cursor_start = $service->execute(
	'start',
	array(
		'selector'        => array( 'states' => array( 'missing' ), 'limit' => 1 ),
		'target_language' => 'pl',
		'idempotency_key' => 'cursor-key',
		'claim'           => false,
	),
	1
);
tr_assert( tr_error( $service->execute( 'start', array( 'selector' => array( 'states' => array( 'source_changed' ), 'limit' => 1 ), 'cursor' => $cursor_start['cursor'], 'target_language' => 'pl', 'idempotency_key' => 'cursor-key-2', 'claim' => false ), 1 ), 'translation_cursor_invalid' ), 'a cursor from another selector is refused.' );

// The vendored revision 5 contract makes a check pass ready.
tr_assert( Free_Library_Translation_Runs_Schema::check_ready(), 'the revision 5 contract is ready for a check run.' );

// The sweep visits more items than one start takes, then reports more false.
[ $db, $domain, $service ] = tr_setup();
for ( $id = 1; $id <= 5; $id++ ) {
	$domain->items[ $id ]['state'] = array( 'missing' => true, 'source_changed' => false );
}
$domain->items = array_intersect_key( $domain->items, array( 1 => true, 2 => true, 3 => true, 4 => true, 5 => true ) );
$cursor = null;
$seen   = array();
$pages  = 0;
$more   = true;
while ( $more ) {
	$args = array(
		'selector'        => array( 'states' => array( 'missing' ), 'limit' => 2 ),
		'target_language' => 'pl',
		'idempotency_key' => 'sweep-key-' . $pages,
		'claim'           => false,
	);
	if ( null !== $cursor ) {
		$args['cursor'] = $cursor;
	}
	$page = $service->execute( 'start', $args, 1 );
		tr_assert( is_array( $page ), 'each sweep page starts a run.' );
	foreach ( $db->rows['wp_free_library_translation_run_units'] as $unit ) {
		if ( (int) $unit['run_id'] === (int) $db->run_row( $page['run_key'] )['id'] ) {
			$seen[] = (int) $unit['item_id'];
		}
	}
	$more   = (bool) $page['more'];
	$cursor = $page['cursor'];
	++$pages;
	tr_assert( $pages <= 4, 'the sweep cannot loop forever.' );
}
$unique = array_values( array_unique( $seen ) );
sort( $unique, SORT_NUMERIC );
$counts = array_count_values( $seen );
tr_assert( array( 1, 2, 3, 4, 5 ) === $unique && array( 2, 2, 2, 2, 2 ) === array_values( $counts ), 'the sweep translates every eligible item once, one unit per field.' );
tr_assert( false === $more && null === $cursor, 'the sweep ends with no more items and no cursor.' );

// Overview counts what the selector would take.
[ $db, $domain, $service ] = tr_setup();
$domain->items[1]['state'] = array( 'missing' => true, 'source_changed' => false );
$domain->items[2]['state'] = array( 'missing' => false, 'source_changed' => true );
$domain->items[3]['state'] = array( 'missing' => false, 'source_changed' => false );
$domain->items = array_intersect_key( $domain->items, array( 1 => true, 2 => true, 3 => true ) );
$overview = $service->execute( 'overview', array( 'selector' => array( 'states' => array( 'missing', 'source_changed' ) ), 'target_language' => 'pl' ), 1 );
tr_assert( is_array( $overview ) && 1 === ( $overview['counts']['missing'] ?? null ) && 1 === ( $overview['counts']['source_changed'] ?? null ) && 2 === $overview['total'], 'overview counts each selected state and each item once.' );

// A selector start and overview take one source language, default en, and do
// not examine or count items in another source language.
[ $db, $domain, $service ] = tr_setup();
$domain->items[1]['state'] = array( 'missing' => true, 'source_changed' => false );
$domain->items[2]['state'] = array( 'missing' => true, 'source_changed' => false );
$domain->items[2]['language'] = 'de';
$domain->items = array_intersect_key( $domain->items, array( 1 => true, 2 => true ) );
$overview_en = $service->execute( 'overview', array( 'selector' => array( 'states' => array( 'missing' ) ), 'target_language' => 'pl' ), 1 );
tr_assert( 1 === $overview_en['total'] && 1 === $overview_en['counts']['missing'], 'the default overview source is en and excludes de items.' );
$start_en = $service->execute( 'start', array( 'selector' => array( 'states' => array( 'missing' ) ), 'target_language' => 'pl', 'idempotency_key' => 'source-en', 'claim' => false ), 1 );
$options_en = json_decode( (string) $db->run_row( $start_en['run_key'] )['options_json'], true, 64, JSON_THROW_ON_ERROR );
tr_assert( 1 === $start_en['selected'] && 0 === $start_en['skipped_count'] && 'en' === $options_en['lean']['source_language'], 'the default start selects en items only and names en as its source.' );
tr_assert( 'library-item:1:title' === $db->rows['wp_free_library_translation_run_units'][ array_key_first( $db->rows['wp_free_library_translation_run_units'] ) ]['unit_id'], 'the en item is the one taken.' );
$overview_de = $service->execute( 'overview', array( 'selector' => array( 'states' => array( 'missing' ) ), 'target_language' => 'pl', 'source_language' => 'de' ), 1 );
tr_assert( 1 === $overview_de['total'] && 1 === $overview_de['counts']['missing'], 'a de overview counts the de item only.' );
$start_de = $service->execute( 'start', array( 'selector' => array( 'states' => array( 'missing' ) ), 'target_language' => 'pl', 'source_language' => 'de', 'idempotency_key' => 'source-de', 'claim' => false ), 1 );
$options_de = json_decode( (string) $db->run_row( $start_de['run_key'] )['options_json'], true, 64, JSON_THROW_ON_ERROR );
$de_units = array_values( array_filter( $db->rows['wp_free_library_translation_run_units'], static fn( array $row ): bool => (int) $row['run_id'] === (int) $db->run_row( $start_de['run_key'] )['id'] ) );
tr_assert( 1 === $start_de['selected'] && 0 === $start_de['skipped_count'] && 'de' === $options_de['lean']['source_language'] && 2 === (int) $de_units[0]['item_id'], 'a de start selects the de item and names de as its source.' );

// A selector that takes nothing answers a completed run with no units.
[ $db, $domain, $service ] = tr_setup();
$domain->items[1]['state'] = array( 'missing' => false, 'source_changed' => false );
$domain->items = array_intersect_key( $domain->items, array( 1 => true ) );
$empty = $service->execute( 'start', array( 'selector' => array( 'states' => array( 'missing' ), 'limit' => 5 ), 'target_language' => 'pl', 'idempotency_key' => 'empty-selector', 'claim' => false ), 1 );
tr_assert( is_array( $empty ) && 0 === $empty['selected'] && 'completed' === $empty['status'] && 0 === $empty['left'] && false === $empty['more'] && null === $empty['cursor'], 'an empty selector start completes a run with no units.' );
tr_assert( array() === IARF_Translation_Contract_V1::reply_problems( 'start', $empty ), 'an empty selector start reply passes reply_problems.' );

// A person's working text is skipped unless the run publishes or replaces it.
[ $db, $domain, $service ] = tr_setup();
$domain->items[1]['person_state'] = array( 'working' => true, 'working_passages' => array( 'title' ), 'live_passages' => array() );
$domain->items = array_intersect_key( $domain->items, array( 1 => true ) );
$person_skip = $service->execute( 'start', array( 'selector' => array( 'states' => array( 'missing' ), 'limit' => 5 ), 'target_language' => 'pl', 'idempotency_key' => 'person-skip', 'claim' => false ), 1 );
tr_assert( 0 === $person_skip['selected'] && 'person_version' === ( $person_skip['skipped'][0]['reason'] ?? null ), 'a person working text is skipped by a translate selector.' );
$person_publish = $service->execute( 'start', array( 'selector' => array( 'states' => array( 'missing' ), 'limit' => 5 ), 'target_language' => 'pl', 'idempotency_key' => 'person-publish', 'ending' => 'publish', 'claim' => false ), 1 );
tr_assert( 1 === $person_publish['selected'], 'a publish selector takes a person working text.' );
$person_replace = $service->execute( 'start', array( 'selector' => array( 'states' => array( 'missing' ), 'limit' => 5 ), 'target_language' => 'pl', 'idempotency_key' => 'person-replace', 'replace_person_version' => true, 'claim' => false ), 1 );
tr_assert( 1 === $person_replace['selected'], 'replace_person_version takes a person working text afresh.' );

// A translate selector start applies per-item Library authority before it
// selects, lists or stores anything.
[ $db, $domain, $service ] = tr_setup();
$GLOBALS['tr_current_user'] = 2;
$GLOBALS['tr_editors']      = array( 1 => true, 3 => true );
$domain->items[1]['state']   = array( 'missing' => true, 'source_changed' => false );
$domain->items[2]['state']   = array( 'missing' => true, 'source_changed' => false );
$domain->items[3]['state']   = array( 'missing' => false, 'source_changed' => false );
$domain->items[4]['state']   = array( 'missing' => true, 'source_changed' => false );
$domain->items[1]['allowed'] = array( 2 );
$domain->items[2]['allowed'] = array( 1 );
$domain->items[3]['allowed'] = array( 1 );
$domain->items[4]['allowed'] = array( 2 );
$domain->items = array_intersect_key( $domain->items, array( 1 => true, 2 => true, 3 => true, 4 => true ) );
$member_start = $service->execute( 'start', array( 'selector' => array( 'states' => array( 'missing', 'source_changed' ), 'limit' => 5 ), 'target_language' => 'pl', 'idempotency_key' => 'member-translate-selector', 'claim' => false ), 2 );
tr_assert( is_array( $member_start ) && 2 === $member_start['selected'], 'a member translate selector selects only items they may edit.' );
tr_assert( array() === $member_start['skipped'] && 0 === $member_start['skipped_count'], 'a member translate selector lists no items they may not edit as skipped.' );
tr_assert( array( 1, 4 ) === tr_run_item_ids( $db, (string) $member_start['run_key'] ), 'a member translate selector census names only items they may edit.' );

// A member who may edit none of the candidates gets an empty translate run.
[ $db, $domain, $service ] = tr_setup();
$GLOBALS['tr_current_user'] = 2;
$GLOBALS['tr_editors']      = array( 1 => true, 3 => true );
foreach ( array( 1, 2 ) as $id ) {
	$domain->items[ $id ]['state']   = array( 'missing' => true, 'source_changed' => false );
	$domain->items[ $id ]['allowed'] = array( 1 );
}
$domain->items = array_intersect_key( $domain->items, array( 1 => true, 2 => true ) );
$none_start = $service->execute( 'start', array( 'selector' => array( 'states' => array( 'missing' ), 'limit' => 5 ), 'target_language' => 'pl', 'idempotency_key' => 'none-translate-selector', 'claim' => false ), 2 );
tr_assert( is_array( $none_start ) && 0 === $none_start['selected'] && array() === $none_start['skipped'] && 0 === $none_start['skipped_count'] && 'completed' === $none_start['status'], 'a member translate selector with no editable items reports nothing.' );
tr_assert( array() === tr_run_item_ids( $db, (string) $none_start['run_key'] ), 'a member translate selector with no editable items stores no units.' );

// An editor keeps the translate selector results.
[ $db, $domain, $service ] = tr_setup();
$domain->items[1]['state'] = array( 'missing' => true, 'source_changed' => false );
$domain->items[2]['state'] = array( 'missing' => false, 'source_changed' => true );
$domain->items[3]['state'] = array( 'missing' => false, 'source_changed' => false );
$domain->items = array_intersect_key( $domain->items, array( 1 => true, 2 => true, 3 => true ) );
$editor_start = $service->execute( 'start', array( 'selector' => array( 'states' => array( 'missing', 'source_changed' ), 'limit' => 5 ), 'target_language' => 'pl', 'idempotency_key' => 'editor-translate-selector', 'claim' => false ), 1 );
tr_assert( is_array( $editor_start ) && 2 === $editor_start['selected'] && 1 === $editor_start['skipped_count'] && 3 === ( $editor_start['skipped'][0]['source'] ?? null ) && 'unchanged' === ( $editor_start['skipped'][0]['reason'] ?? null ), 'an editor translate selector keeps its selected and skipped items.' );
tr_assert( array( 1, 2 ) === tr_run_item_ids( $db, (string) $editor_start['run_key'] ), 'an editor translate selector census names its selected items.' );

// A person's working text that appears during the run is protected at hand-in.
[ $db, $domain, $service ] = tr_setup();
$start = tr_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'late-person' ) );
$lease = tr_lease( $start );
$domain->items[1]['person_state'] = array( 'working' => true, 'working_passages' => array( 'title' ), 'live_passages' => array() );
$late  = $service->execute( 'submit', tr_args( $start, $lease ) + array( 'result' => tr_result( $lease ), 'claim_next' => false ), 1 );
tr_assert( 2 === $late['counts']['skipped'] && 'person_version' === ( $late['problems'][0]['reason'] ?? null ), 'a person working text at hand-in ends the units skipped.' );

// A replace run passes the replacement flag to the write.
[ $db, $domain, $service ] = tr_setup();
$GLOBALS['tr_editors'] = array( 1 => true );
$start = tr_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'replace-write', 'replace_person_version' => true ) );
$lease = tr_lease( $start );
$service->execute( 'submit', tr_args( $start, $lease ) + array( 'result' => tr_result( $lease ) ), 1 );
tr_assert( 1 === count( $domain->saves ) && true === ( $domain->saves[0]['replace_person_version'] ?? false ), 'a replace run tells the save to replace a person\'s text.' );

// The REST routes answer the same shared shapes the service does.

// The REST routes answer the same shared shapes the service does.
if ( ! class_exists( 'WP_REST_Controller', false ) ) {
	/** WordPress REST controller base double. */
	class WP_REST_Controller {
	}
}

if ( ! class_exists( 'WP_REST_Server', false ) ) {
	/** WordPress REST method constants. */
	class WP_REST_Server {
		const READABLE  = 'GET';
		const CREATABLE = 'POST';
	}
}

if ( ! function_exists( 'register_rest_route' ) ) {
	/**
	 * Record one registered route.
	 *
	 * @param string $namespace Namespace.
	 * @param string $route     Route.
	 * @param mixed  $handlers  Handlers.
	 */
	function register_rest_route( $namespace, $route, $handlers ) {
		unset( $namespace, $route, $handlers );
	}
}

if ( ! class_exists( 'Free_Library_REST_API', false ) ) {
	/** REST namespace facade double. */
	final class Free_Library_REST_API {
		/** @return self */
		public static function instance(): self {
			return new self();
		}

		/** @return string */
		public function get_namespace(): string {
			return 'free-library/v1';
		}
	}
}

/** One REST request double. */
final class TR_REST_Request {
	/** @var array<string,mixed> */
	private array $params;
	/** @var string */
	private string $route;

	/**
	 * @param array<string,mixed> $params Request parameters.
	 * @param string              $route  Requested route.
	 */
	public function __construct( array $params, string $route ) {
		$this->params = $params;
		$this->route  = $route;
	}

	/** @return array<string,mixed> */
	public function get_params(): array {
		return $this->params;
	}

	/** @return string */
	public function get_route(): string {
		return $this->route;
	}
}

/** One REST response double. */
final class WP_REST_Response {
	/** @var mixed */
	private $data;

	/** @param mixed $data Response data. */
	public function __construct( $data ) {
		$this->data = $data;
	}

	/**
	 * @param string $name  Header name.
	 * @param string $value Header value.
	 */
	public function header( string $name, string $value ): void {
		unset( $name, $value );
	}

	/** @return mixed */
	public function get_data() {
		return $this->data;
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-translation-runs-controller.php';

/** Controller over the test service. */
final class TR_Translation_Runs_Controller extends Free_Library_REST_Translation_Runs_Controller {
	/**
	 * @param Free_Library_Translation_Run_Service $service Run service.
	 */
	public function __construct( Free_Library_Translation_Run_Service $service ) {
		$this->namespace = 'free-library/v1';
		$this->service   = $service;
	}
}

[ $db, $domain, $service ] = tr_setup();
$controller                = new TR_Translation_Runs_Controller( $service );
$route_start               = $controller->start_run(
	new TR_REST_Request(
		array(
			'item_ids'        => array( 1 ),
			'target_language' => 'pl',
			'idempotency_key' => 'route-key',
		),
		'/free-library/v1/translation-runs'
	)
);
tr_assert( $route_start instanceof WP_REST_Response, 'the REST start route answers a response.' );
$route_start_data = $route_start->get_data();
tr_assert( array() === IARF_Translation_Contract_V1::reply_problems( 'start', $route_start_data ), 'a real REST start reply passes reply_problems.' );
$route_status = $controller->get_run( new TR_REST_Request( array( 'run' => $route_start_data['run_key'] ), '/free-library/v1/translation-runs/' . $route_start_data['run_key'] ) );
tr_assert( $route_status instanceof WP_REST_Response && array() === IARF_Translation_Contract_V1::reply_problems( 'status', $route_status->get_data() ), 'a real REST status reply passes reply_problems.' );
$route_list = $controller->list_runs( new TR_REST_Request( array(), '/free-library/v1/translation-runs/list' ) );
tr_assert( $route_list instanceof WP_REST_Response && array() === IARF_Translation_Contract_V1::reply_problems( 'list', $route_list->get_data() ), 'a real REST list reply passes reply_problems.' );
// A selector start through the controller needs no item_ids key.
$rest_selector = null;
set_error_handler(
	static function ( int $severity, string $message ): bool {
		throw new ErrorException( $message, 0, $severity );
	}
);
try {
	$rest_selector = $controller->start_run(
		new TR_REST_Request(
			array(
				'selector'        => array( 'states' => array( 'missing' ), 'limit' => 1 ),
				'target_language' => 'pl',
				'idempotency_key' => 'rest-selector',
				'claim'           => false,
			),
			'/free-library/v1/translation-runs'
		)
	);
} finally {
	restore_error_handler();
}
tr_assert( $rest_selector instanceof WP_REST_Response && 1 === $rest_selector->get_data()['selected'], 'a REST selector start without item_ids succeeds.' );

// A check run's replies pass the shared checker through the REST routes too.
[ $db, $domain, $service ] = tr_setup();
tr_make_live( $domain, 1 );
$check_controller = new TR_Translation_Runs_Controller( $service );
$check_route      = $check_controller->start_run(
	new TR_REST_Request(
		array(
			'item_ids'        => array( 1 ),
			'pass'            => 'check',
			'target_language' => 'pl',
			'idempotency_key' => 'route-check-live',
		),
		'/free-library/v1/translation-runs'
	)
);
tr_assert( $check_route instanceof WP_REST_Response, 'the REST check start route answers a response.' );
$check_data = $check_route->get_data();
tr_assert( array() === IARF_Translation_Contract_V1::reply_problems( 'start', $check_data ), 'a real REST check start reply passes reply_problems.' );
$check_next   = is_array( $check_data['next'] ?? null ) ? $check_data['next'] : array();
$check_submit = $check_controller->submit_batch(
	new TR_REST_Request(
		array(
			'run'         => $check_data['run_key'],
			'batch'       => (int) ( $check_next['batch_id'] ?? 0 ),
			'lease_token' => (string) ( $check_next['lease_token'] ?? '' ),
			'result'      => tr_check_result( $check_next ),
		),
		'/free-library/v1/translation-runs/' . $check_data['run_key'] . '/batches/1/submit'
	)
);
tr_assert( $check_submit instanceof WP_REST_Response, 'the REST check submit route answers a response.' );
$check_status      = $check_controller->get_run( new TR_REST_Request( array( 'run' => $check_data['run_key'] ), '/free-library/v1/translation-runs/' . $check_data['run_key'] ) );
$check_status_data = $check_status instanceof WP_REST_Response ? $check_status->get_data() : array();
tr_assert( array() === IARF_Translation_Contract_V1::reply_problems( 'status', $check_status_data ), 'a real REST check status reply passes reply_problems.' );
tr_assert( 2 === ( $check_status_data['counts']['confirmed'] ?? null ) && 'check' === ( $check_status_data['pass'] ?? null ), 'a check status counts confirmed units and names its pass.' );
$check_list = $check_controller->list_runs( new TR_REST_Request( array(), '/free-library/v1/translation-runs/list' ) );
tr_assert( $check_list instanceof WP_REST_Response && array() === IARF_Translation_Contract_V1::reply_problems( 'list', $check_list->get_data() ), 'a real REST check list reply passes reply_problems.' );
$mcp_check = json_decode( (string) json_encode( $check_data, JSON_THROW_ON_ERROR ), true, 64, JSON_THROW_ON_ERROR );
tr_assert( array() === IARF_Translation_Contract_V1::reply_problems( 'start', $mcp_check ), 'the MCP tool data of a check run passes reply_problems.' );

// The MCP tool returns this REST data verbatim inside its text part, so its
// reply passes the same checker once decoded.
$mcp_reply = json_decode( (string) json_encode( $route_start_data, JSON_THROW_ON_ERROR ), true, 64, JSON_THROW_ON_ERROR );
tr_assert( array() === IARF_Translation_Contract_V1::reply_problems( 'start', $mcp_reply ), 'the MCP tool data passed through as JSON passes reply_problems.' );

// A failed final unit write is reported, not answered as success.
[ $db, $domain, $service ] = tr_setup();
$start = tr_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'unit-write-failure' ) );
$lease = tr_lease( $start );
$db->fail_final_unit_writes = true;
$failed_submit = $service->execute( 'submit', tr_args( $start, $lease ) + array( 'result' => tr_result( $lease ), 'claim_next' => false ), 1 );
$db->fail_final_unit_writes = false;
tr_assert( tr_error( $failed_submit, 'translation_run_storage_failed' ), 'a failed unit write answers a storage error instead of success.' );

// A claim with no batch left names the next lease expiry to wait for.
[ $db, $domain, $service ] = tr_setup();
$start = tr_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'retry-at' ) );
$held  = tr_lease( $start );
$again = tr_claim( $service, $start );
tr_assert( tr_error( $again, 'translation_no_batch_available' ) && ( $again->get_error_data()['retry_at'] ?? null ) === ( $held['lease_expires_at'] ?? null ), 'a refused claim names the earliest lease expiry as retry_at.' );

// The owner keeps status and cancel on a run with nothing they may edit, but
// an owner-only status is read-only: it settles no stale work.
[ $db, $domain, $service ] = tr_setup();
$GLOBALS['tr_current_user'] = 2;
$GLOBALS['tr_editors']      = array( 1 => true, 3 => true );
$domain->items[1]['state']   = array( 'missing' => true, 'source_changed' => false );
$domain->items[1]['allowed'] = array( 1, 2 );
$domain->items              = array_intersect_key( $domain->items, array( 1 => true ) );
$owned_empty = $service->execute( 'start', array( 'selector' => array( 'states' => array( 'missing' ), 'limit' => 5 ), 'target_language' => 'pl', 'idempotency_key' => 'owner-empty', 'claim' => false ), 2 );
$owned_run   = $db->run_row( $owned_empty['run_key'] );
$db->rows['wp_free_library_translation_batches'][900] = array(
	'id'                     => 900,
	'run_id'                 => (int) ( $owned_run['id'] ?? 0 ),
	'sequence'               => 1,
	'status'                 => 'submitting',
	'units_json'             => '[]',
	'attempt_count'          => 1,
	'lease_token_hash'       => null,
	'lease_expires_at'       => null,
	'submitting_since'       => '2000-01-01 00:00:00',
	'submission_fingerprint' => null,
	'reply_json'             => null,
	'updated_at'             => '2000-01-01 00:00:00',
);
$domain->items[1]['allowed'] = array( 1 );
$owner_status = $service->execute( 'status', array( 'run' => $owned_empty['run_key'] ), 2 );
tr_assert( is_array( $owner_status ) && $owned_empty['run_key'] === ( $owner_status['run_key'] ?? null ), 'the owner reads the status of a run with no editable item.' );
$stale_batch = array_values( array_filter( $db->rows['wp_free_library_translation_batches'], static fn ( array $row ): bool => 900 === (int) $row['id'] ) )[0] ?? array();
tr_assert( 'submitting' === ( $stale_batch['status'] ?? null ) && '2000-01-01 00:00:00' === ( $stale_batch['submitting_since'] ?? null ), 'an owner-only status does not settle stale submitting batches.' );
$GLOBALS['tr_current_user'] = 3;
$editor_status = $service->execute( 'status', array( 'run' => $owned_empty['run_key'] ), 3 );
tr_assert( is_array( $editor_status ) && $owned_empty['run_key'] === ( $editor_status['run_key'] ?? null ), 'an administrator still reads the same run.' );
$settled_batch = array_values( array_filter( $db->rows['wp_free_library_translation_batches'], static fn ( array $row ): bool => 900 === (int) $row['id'] ) )[0] ?? array();
tr_assert( 'submitted' === ( $settled_batch['status'] ?? null ) && array_key_exists( 'submitting_since', $settled_batch ) && null === $settled_batch['submitting_since'], 'an administrator status still settles stale submitting batches.' );
$GLOBALS['tr_current_user'] = 2;
$owner_cancel = $service->execute( 'cancel', array( 'run' => $owned_empty['run_key'] ), 2 );
tr_assert( is_array( $owner_cancel ), 'the owner cancels a run with no editable item.' );
$GLOBALS['tr_current_user'] = 4;
$stranger_status = $service->execute( 'status', array( 'run' => $owned_empty['run_key'] ), 4 );
tr_assert( tr_error( $stranger_status, 'translation_run_forbidden' ), 'a stranger still may not read another owner\'s run.' );

// A refused publication in a check run keeps its precise reason.
[ $db, $domain, $service ] = tr_setup();
tr_make_live( $domain, 1 );
$domain->publish_modes[1] = 'person';
$start  = tr_check_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'check-publish-person', 'ending' => 'publish' ) );
$packet = tr_lease( $start );
$settled = $service->execute( 'submit', tr_args( $start, $packet ) + array( 'result' => tr_check_result( $packet, 'corrected' ), 'claim_next' => false ), 1 );
tr_assert( 2 === ( $settled['counts']['skipped'] ?? null ) && 'person_version' === ( $settled['problems'][0]['reason'] ?? null ), 'a check publication refused for a person version ends skipped person_version.' );

// The neutral glossary filter runs first; the old name receives its result.
[ $db, $domain, $service ] = tr_setup();
$GLOBALS['tr_glossary_log'] = array();
$GLOBALS['tr_filters']['free_library_translation_glossary'] = array(
	static function ( array $terms ): array {
		$GLOBALS['tr_glossary_log'][] = 'neutral';
		return array_merge( $terms, array( array( 'source' => 'Hello', 'target' => 'Cześć' ) ) );
	},
);
$GLOBALS['tr_filters']['iarf_translation_glossary'] = array(
	static function ( array $terms ): array {
		$GLOBALS['tr_glossary_log'][] = 'legacy';
		$GLOBALS['tr_legacy_terms'] = $terms;
		return $terms;
	},
);
tr_start( $service, array( 'item_ids' => array( 1 ), 'idempotency_key' => 'glossary-order' ) );
tr_assert( array( 'neutral', 'legacy' ) === $GLOBALS['tr_glossary_log'] && array( array( 'source' => 'Hello', 'target' => 'Cześć' ) ) === $GLOBALS['tr_legacy_terms'], 'the neutral glossary filter runs first and the old one receives its result.' );
unset( $GLOBALS['tr_filters'], $GLOBALS['tr_glossary_log'], $GLOBALS['tr_legacy_terms'] );

// The run service is decomposed into a SQL repository, selection planner and probe/check settler.
tr_assert( class_exists( 'Free_Library_Translation_Run_Repository' ) && class_exists( 'Free_Library_Translation_Run_Planner' ) && class_exists( 'Free_Library_Translation_Run_Check_Settler' ), 'translation run concerns are split into repository, planner and check-settler seams' );

fwrite( STDOUT, "Translation run service: {$checks} checks, {$failures} failures.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Standalone fixture prints its summary.
exit( $failures > 0 ? 1 : 0 );
