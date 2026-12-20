<?php
/**
 * Shared locked-database plumbing for durable journal owners.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Transaction_State', false ) ) {
	require_once __DIR__ . '/class-free-library-transaction-state.php';
}

/**
 * Shared locked-database plumbing for durable journal owners.
 *
 * Journals keep their own SQL, row admission and result envelopes; this base
 * owns the captured database port, prefix, advisory-lock name, transaction
 * state and prepared read/write helpers.
 */
abstract class Free_Library_Locked_Journal_Database {

	/**
	 * Database port with the constructor-checked methods.
	 *
	 * @var object
	 */
	protected $wpdb;

	/**
	 * Normalized journal table prefix.
	 *
	 * @var string
	 */
	protected $prefix;

	/**
	 * Whether this journal records an owned transaction.
	 *
	 * @var bool
	 */
	protected $in_transaction = false;

	/**
	 * Whether a rollback attempt left its outcome unconfirmed.
	 *
	 * @var bool
	 */
	private $rollback_unconfirmed = false;

	/**
	 * Recorded advisory-lock name, if any.
	 *
	 * @var string|null
	 */
	protected $lock_name = null;

	/**
	 * Request one named advisory lock with a zero wait.
	 *
	 * @param string $name Validated bounded lock name.
	 * @return bool Whether the lock was acquired.
	 */
	protected function acquire_named_lock( string $name ): bool {
		$value = $this->var( 'SELECT GET_LOCK(%s, 0)', array( $name ) );
		if ( 1 !== $value && '1' !== $value ) {
			return false;
		}
		$this->lock_name = $name;
		return true;
	}

	/**
	 * Attempt release of the recorded advisory lock.
	 *
	 * @return void
	 */
	protected function release_lock(): void {
		if ( null !== $this->lock_name ) {
			$this->var( 'SELECT RELEASE_LOCK(%s)', array( $this->lock_name ) );
			$this->lock_name = null;
		}
	}

	/**
	 * Start an owned transaction only after exact idle-session admission.
	 *
	 * @return bool
	 */
	protected function begin_transaction(): bool {
		if ( $this->rollback_unconfirmed ) {
			return false;
		}
		if ( false !== Free_Library_Transaction_State::is_active( $this->wpdb ) ) {
			return false;
		}
		try {
			$this->clear_error();
			$result = $this->wpdb->query( 'START TRANSACTION' );
		} catch ( Throwable $exception ) {
			return false;
		}
		$this->in_transaction = false !== $result && ! $this->has_error();
		return $this->in_transaction;
	}

	/**
	 * Request commit and retain the existing ambiguity handling.
	 *
	 * @return bool
	 */
	protected function commit(): bool {
		try {
			$this->clear_error();
			$result = $this->wpdb->query( 'COMMIT AND NO CHAIN NO RELEASE' );
		} catch ( Throwable $exception ) {
			$result = false;
		}
		if ( false === $result || $this->has_error() ) {
			$this->rollback();
			return false;
		}
		$this->in_transaction = false;
		return true;
	}

	/**
	 * Attempt rollback when this journal records transaction ownership.
	 *
	 * @return bool Whether rollback completed or no owned transaction remained.
	 */
	protected function rollback(): bool {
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
	 * Prepare and execute one bounded request write.
	 *
	 * @param string           $sql Query text with placeholders for bound values.
	 * @param array<int,mixed> $args Raw values to bind through the database port.
	 * @return bool
	 */
	protected function write( string $sql, array $args ): bool {
		if ( $this->rollback_unconfirmed ) {
			return false;
		}
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table name comes only from constructor-validated prefix; all values are bound here.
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
	 * Read a list of raw database members, converting objects to arrays.
	 *
	 * @param string           $sql Query text with placeholders for bound values.
	 * @param array<int,mixed> $args Raw values to bind through the database port.
	 * @return list<mixed>|false
	 */
	protected function rows( string $sql, array $args ) {
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table identifiers are constructor-validated; values are bound below.
			$query = $this->wpdb->prepare( $sql, $args );
			if ( ! is_string( $query ) || '' === $query ) {
				return false;
			}
			$this->clear_error();
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Query was prepared immediately above.
			$result = $this->wpdb->get_results( $query, defined( 'ARRAY_A' ) ? ARRAY_A : 'ARRAY_A' );
		} catch ( Throwable $exception ) {
			return false;
		}
		if ( $this->has_error() || ! is_array( $result ) ) {
			return false;
		}
		$rows = array();
		foreach ( $result as $item ) {
			$rows[] = is_object( $item ) ? get_object_vars( $item ) : $item;
		}
		return $rows;
	}

	/**
	 * Read a raw database observation.
	 *
	 * @param string           $sql Query text with placeholders for bound values.
	 * @param array<int,mixed> $args Raw values to bind through the database port.
	 * @return mixed
	 */
	protected function var( string $sql, array $args ) {
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Advisory-lock and bounded-existence values are prepared here.
			$query = $this->wpdb->prepare( $sql, $args );
			if ( ! is_string( $query ) || '' === $query ) {
				return false;
			}
			$this->clear_error();
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Query was prepared immediately above.
			$result = $this->wpdb->get_var( $query );
		} catch ( Throwable $exception ) {
			return false;
		}
		return $this->has_error() ? false : $result;
	}

	/**
	 * Clear the database error cell when the port exposes it.
	 *
	 * @return void
	 */
	protected function clear_error(): void {
		if ( property_exists( $this->wpdb, 'last_error' ) ) {
			$this->wpdb->last_error = '';
		}
	}

	/**
	 * Inspect the database error cell using the existing string conversion.
	 *
	 * @return bool
	 */
	protected function has_error(): bool {
		return property_exists( $this->wpdb, 'last_error' ) && '' !== (string) $this->wpdb->last_error;
	}
}
