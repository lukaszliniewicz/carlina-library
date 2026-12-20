<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Descriptive contract fixture follows the repository test filename convention.
/**
 * Locked journal database plumbing is shared, with cleanup journal as the
 * first adopted owner.
 *
 * @package FreeLibraryTests
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-managed-blob-cleanup-request-journal.php';

$checks = array();
$check  = static function ( bool $condition, string $label ) use ( &$checks ): void {
	$checks[ $label ] = $condition;
};

$check( class_exists( 'Free_Library_Locked_Journal_Database' ), 'shared locked journal database base exists' );
$check( is_subclass_of( 'Free_Library_Managed_Blob_Cleanup_Request_Journal', 'Free_Library_Locked_Journal_Database' ), 'cleanup journal uses the shared base' );
$journal = new ReflectionClass( Free_Library_Managed_Blob_Cleanup_Request_Journal::class );
foreach ( array( 'acquire_named_lock', 'release_lock', 'begin_transaction', 'commit', 'rollback', 'write', 'rows', 'var', 'clear_error', 'has_error' ) as $method ) {
	$check(
		$journal->hasMethod( $method ) && Free_Library_Locked_Journal_Database::class === $journal->getMethod( $method )->getDeclaringClass()->getName(),
		"database plumbing inherited from shared base: {$method}"
	);
}
foreach ( array( 'wpdb', 'prefix', 'in_transaction', 'lock_name' ) as $property ) {
	$check( $journal->getParentClass()->hasProperty( $property ), "shared base owns database property: {$property}" );
}
$check( 1 === preg_match( '/class\s+Free_Library_Managed_Blob_Cleanup_Request_Journal\s+extends\s+Free_Library_Locked_Journal_Database/', file_get_contents( __DIR__ . '/../free-library/includes/core/class-free-library-managed-blob-cleanup-request-journal.php' ) ), 'cleanup journal source declares the shared base extension' );

$rollback_fake = new class() {
	public $last_error = '';
	public $rollback_mode = null;
	public $rollback_count = 0;
	public $start_count = 0;

	public function suppress_errors( $value = true ) {
		return false;
	}

	public function query( $query ) {
		if ( 0 === strpos( $query, 'SAVEPOINT free_library_command_guard_' ) ) {
			return 0;
		}
		if ( 0 === strpos( $query, 'RELEASE SAVEPOINT free_library_command_guard_' ) ) {
			return false;
		}
		if ( 'START TRANSACTION' === $query ) {
			++$this->start_count;
			return 0;
		}
		if ( 'ROLLBACK AND NO CHAIN NO RELEASE' === $query ) {
			++$this->rollback_count;
			if ( 'throw' === $this->rollback_mode ) {
				$this->rollback_mode = null;
				throw new RuntimeException( 'rollback transport failure' );
			}
			if ( 'error' === $this->rollback_mode ) {
				$this->rollback_mode = null;
				$this->last_error = 'rollback failed';
				return false;
			}
			if ( 'false' === $this->rollback_mode ) {
				$this->rollback_mode = null;
				return false;
			}
			return 0;
		}
		if ( 'COMMIT AND NO CHAIN NO RELEASE' === $query ) {
			return 0;
		}
		return false;
	}

	public function get_row( $query, $format = 'ARRAY_A' ) {
		return array( 'Code' => 1305 );
	}
};

$base = new class() extends Free_Library_Locked_Journal_Database {
	public function attach( $database ): void {
		$this->wpdb = $database;
	}

	public function admit(): bool {
		return $this->begin_transaction();
	}

	public function finish(): bool {
		return $this->rollback();
	}
};
$base->attach( $rollback_fake );
$check( true === $base->finish(), 'rollback without an owned transaction reports confirmed' );
$check( true === $base->admit(), 'the base starts an owned transaction when the session is idle' );
$rollback_fake->rollback_mode = 'false';
$check( false === $base->finish(), 'a rollback query returning false is unconfirmed' );
$starts_after_failed_rollback = $rollback_fake->start_count;
$rollback_writes_after_failure = $rollback_fake->rollback_count;
$check( false === $base->admit(), 'an unconfirmed rollback refuses the next transaction' );
$check( $starts_after_failed_rollback === $rollback_fake->start_count, 'the refused transaction issues no START TRANSACTION' );
$check( $rollback_writes_after_failure === $rollback_fake->rollback_count, 'the refused transaction issues no further rollback or write query' );

$failed = array();
foreach ( $checks as $label => $condition ) {
	if ( ! $condition ) {
		$failed[] = $label;
	}
}
if ( array() !== $failed ) {
	foreach ( $failed as $label ) {
		fwrite( STDERR, "FAIL: {$label}\n" );
	}
	exit( 1 );
}
fwrite( STDOUT, 'Shared locked journal database contract passed (' . count( $checks ) . " checks).\n" );
