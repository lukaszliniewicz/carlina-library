<?php
/** Focused contract coverage for durable-job enqueue, inspection, and lease transitions. */

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
define( 'ARRAY_A', 'ARRAY_A' );

function durable_job_store_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

final class Durable_Job_Store_Test_DB {
	public $last_error = '';
	public $sources = array();
	public $jobs = array();
	public $queries = 0;
	public $writes = 0;
	public $fail_insert = false;
	public $inject_duplicate_on_insert = false;
	public $drift_source_before_insert = false;
	public $force_malformed_read = false;
	public $force_malformed_read_job_uuid = null;
	public $ignore_result_limit = false;
	public $last_insert_sql = '';
	public $last_insert_args = array();
	public $last_update_sql = '';
	public $last_update_args = array();
	public $last_select_sql = '';
	public $last_select_args = array();
	private $prepared = array();
	private $sequence = 0;

	public function prepare( $query, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$key = '__durable_job_query_' . ++$this->sequence;
		$this->prepared[ $key ] = array( $query, $args );
		return $key;
	}

	public function query( $prepared ) {
		++$this->queries;
		$entry = $this->prepared[ $prepared ] ?? null;
		if ( ! is_array( $entry ) ) {
			$this->last_error = 'unexpected query';
			return false;
		}
		if ( 0 === strpos( $entry[0], 'UPDATE ' ) ) {
			return $this->apply_update( $entry[0], $entry[1] );
		}
		if ( 0 !== strpos( $entry[0], 'INSERT INTO ' ) ) {
			$this->last_error = 'unexpected query';
			return false;
		}
		$args = $entry[1];
		$this->last_insert_sql = $entry[0];
		$this->last_insert_args = $args;
		if ( $this->fail_insert ) {
			$this->fail_insert = false;
			$this->last_error = 'database unavailable';
			return false;
		}
		$kind = $args[1];
		$fingerprint = $args[3];
		$source_bound = false !== strpos( $entry[0], ' FROM wp_free_library_catalogue_sources s WHERE ' );
		$source_id = null;
		$source_generation = null;
		if ( $source_bound ) {
			if ( $this->drift_source_before_insert ) {
				$this->drift_source_before_insert = false;
				foreach ( $this->sources as &$drifting_source ) {
					if ( $drifting_source['source_uuid'] === $args[9] ) { ++$drifting_source['configuration_generation']; }
				}
				unset( $drifting_source );
			}
			foreach ( $this->sources as $candidate_source ) {
				if ( $candidate_source['source_uuid'] === $args[9] && $candidate_source['configuration_generation'] === (int) $args[10] ) {
					$source_id = (int) $candidate_source['id'];
					$source_generation = (int) $candidate_source['configuration_generation'];
				}
			}
			if ( null === $source_id ) {
				$this->last_error = '';
				return 0;
			}
		}
		$job = array(
			'id' => count( $this->jobs ) + 1,
			'job_uuid' => $args[0],
			'job_kind' => $kind,
			'payload_schema_version' => (int) $args[2],
			'idempotency_fingerprint' => $fingerprint,
			'source_id' => $source_id,
			'source_configuration_generation' => $source_generation,
			'state' => 'queued',
			'revision' => 1,
			'attempt' => 0,
			'max_attempts' => (int) $args[4],
			'checkpoint_revision' => 0,
			'checkpoint_fingerprint' => null,
			'completed_units' => 0,
			'total_units' => null,
			'available_at' => $args[5],
			'lease_owner_fingerprint' => null,
			'lease_token_fingerprint' => null,
			'lease_expires_at' => null,
			'cancel_requested_at' => null,
			'payload' => $args[6],
			'checkpoint' => null,
			'result' => null,
			'reason_code' => null,
			'error_fingerprint' => null,
			'created_at' => $args[7],
			'updated_at' => $args[8],
			'terminal_at' => null,
		);
		foreach ( $this->jobs as $existing_job ) {
			if ( $existing_job['job_uuid'] === $args[0] ) {
				$this->last_error = 'Duplicate entry for job_uuid';
				return false;
			}
			if ( $existing_job['job_kind'] === $kind && $existing_job['idempotency_fingerprint'] === $fingerprint ) {
				$this->last_error = 'Duplicate entry for job_idempotency';
				return false;
			}
		}
		if ( $this->inject_duplicate_on_insert ) {
			$this->inject_duplicate_on_insert = false;
			$this->jobs[] = $job;
			$this->last_error = 'Duplicate entry for job_idempotency';
			return false;
		}
		$this->jobs[] = $job;
		$this->last_error = '';
		++$this->writes;
		return 1;
	}

	public function get_results( $prepared, $format = 'ARRAY_A' ) {
		++$this->queries;
		$entry = $this->prepared[ $prepared ] ?? null;
		if ( ! is_array( $entry ) ) {
			$this->last_error = 'unexpected result read';
			return null;
		}
		if ( false === strpos( $entry[0], 'ORDER BY j.id ASC LIMIT' ) && false === strpos( $entry[0], 'ORDER BY available_at ASC, j.id ASC LIMIT' ) && false === strpos( $entry[0], 'GROUP BY j.job_kind, j.state' ) ) {
			$this->last_error = 'unexpected result read';
			return null;
		}
		$args = $entry[1];
		$this->last_select_sql  = $entry[0];
		$this->last_select_args = $args;
		if ( false !== strpos( $entry[0], 'GROUP BY j.job_kind, j.state' ) ) {
			$limit = (int) $args[0];
			$grouped = array();
			foreach ( $this->jobs as $job ) {
				$key = $job['job_kind'] . "\x1f" . $job['state'];
				if ( ! isset( $grouped[ $key ] ) ) {
					$grouped[ $key ] = array( 'job_kind' => $job['job_kind'], 'state' => $job['state'], 'job_count' => 0 );
				}
				++$grouped[ $key ]['job_count'];
			}
			usort(
				$grouped,
				static function ( array $left, array $right ): int {
					$cmp = strcmp( $left['job_kind'], $right['job_kind'] );
					return 0 !== $cmp ? $cmp : strcmp( $left['state'], $right['state'] );
				}
			);
			return array_slice( array_values( $grouped ), 0, $limit );
		}
		if ( false !== strpos( $entry[0], 'ORDER BY available_at ASC, j.id ASC LIMIT' ) ) {
			$limit = (int) $args[ count( $args ) - 1 ];
			$by_source = false !== strpos( $entry[0], 's.source_uuid = %s' );
			$source    = null;
			foreach ( $this->sources as $candidate_source ) { if ( $by_source && $candidate_source['source_uuid'] === $args[ count( $args ) - 2 ] ) { $source = $candidate_source['id']; } }
			$kinds     = array_slice( $args, 0, count( $args ) - ( $by_source ? 2 : 1 ) );
			$rows  = array();
			foreach ( $this->jobs as $job ) {
				if ( ! in_array( $job['state'], array( 'queued', 'retry_wait', 'leased' ), true ) || null !== $job['terminal_at'] || ! in_array( $job['job_kind'], $kinds, true ) || ( $by_source && ( null === $source || (int) $job['source_id'] !== $source ) ) ) {
					continue;
				}
				$pending = 'leased' === $job['state'] ? $job['lease_expires_at'] : $job['available_at'];
				if ( ! is_string( $pending ) ) {
					continue;
				}
				$rows[] = array( 'available_at' => $pending, 'id' => $job['id'] );
			}
			usort(
				$rows,
				static function ( array $left, array $right ): int {
					$cmp = strcmp( $left['available_at'], $right['available_at'] );
					return 0 !== $cmp ? $cmp : ( $left['id'] <=> $right['id'] );
				}
			);
			$rows = array_map(
				static function ( array $row ): array {
					return array( 'available_at' => $row['available_at'] );
				},
				array_slice( $rows, 0, $limit )
			);
			return $rows;
		}
		$now   = $args[0];
		$limit = (int) $args[ count( $args ) - 1 ];
		if ( false !== strpos( $entry[0], "j.state = 'leased'" ) && false !== strpos( $entry[0], 'j.lease_expires_at <= %s' ) ) {
			$rows  = array();
			$kinds = array_slice( $args, 1, count( $args ) - 2 );
			foreach ( $this->jobs as $job ) {
				if ( 'leased' !== $job['state'] || null !== $job['terminal_at'] || $job['lease_expires_at'] > $now || ! in_array( $job['job_kind'], $kinds, true ) ) { continue; }
				$rows[] = $this->with_source_projection( $job );
			}
			usort( $rows, static function ( $left, $right ): int { return $left['id'] <=> $right['id']; } );
			return $this->ignore_result_limit ? $rows : array_slice( $rows, 0, $limit );
		}
		$kinds = array_slice( $args, 1, count( $args ) - 2 );
		$rows = array();
		foreach ( $this->jobs as $job ) {
			if ( ! in_array( $job['state'], array( 'queued', 'retry_wait' ), true ) || $job['available_at'] > $now || ! in_array( $job['job_kind'], $kinds, true ) ) {
				continue;
			}
			$rows[] = $this->with_source_projection( $job );
		}
		usort( $rows, static function ( $left, $right ): int { return $left['id'] <=> $right['id']; } );
		return $this->ignore_result_limit ? $rows : array_slice( $rows, 0, $limit );
	}

	private function with_source_projection( array $job ): array {
		$projected_uuid = null;
		$projected_generation = null;
		if ( null !== $job['source_id'] ) {
			foreach ( $this->sources as $source ) {
				if ( $source['id'] === $job['source_id'] ) { $projected_uuid = $source['source_uuid']; $projected_generation = (string) $source['configuration_generation']; }
			}
		}
		$job['projected_source_uuid'] = $projected_uuid;
		$job['projected_source_configuration_generation'] = $projected_generation;
		return $job;
	}

	private function apply_update( string $sql, array $args ) {
		$this->last_update_sql = $sql;
		$this->last_update_args = $args;
		$index = null;
		foreach ( $this->jobs as $candidate_index => $candidate ) {
			$uuid = '';
			foreach ( $args as $argument ) {
				if ( is_string( $argument ) && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $argument ) ) { $uuid = $argument; break; }
			}
			if ( $candidate['job_uuid'] === $uuid ) { $index = $candidate_index; break; }
		}
		if ( null === $index ) { $this->last_error = ''; return 0; }
		$job = $this->jobs[ $index ];
		if ( false !== strpos( $sql, "j.state = 'leased'" ) && false !== strpos( $sql, 'j.attempt = %d' ) && false !== strpos( $sql, 'j.available_at <= %s' ) ) {
			if ( $job['revision'] !== (int) ( $args[5] ?? -1 ) || $job['state'] !== (string) ( $args[6] ?? '' ) || $job['attempt'] !== (int) ( $args[7] ?? -1 ) || $job['attempt'] >= $job['max_attempts'] || $job['available_at'] > (string) ( $args[8] ?? '' ) || null !== $job['cancel_requested_at'] || null !== $job['lease_token_fingerprint'] ) { return 0; }
			if ( false !== strpos( $sql, 'EXISTS (SELECT 1 FROM' ) ) {
				$source_matches = false;
				foreach ( $this->sources as $source ) { if ( $source['id'] === $job['source_id'] && $source['source_uuid'] === $args[9] && $source['configuration_generation'] === (int) $args[10] ) { $source_matches = true; } }
				if ( ! $source_matches ) { return 0; }
			}
			$job['state'] = 'leased'; $job['revision']++; $job['attempt']++; $job['lease_owner_fingerprint'] = $args[0]; $job['lease_token_fingerprint'] = $args[1]; $job['lease_expires_at'] = $args[2]; $job['reason_code'] = null; $job['error_fingerprint'] = null; $job['updated_at'] = $args[3];
		} elseif ( false !== strpos( $sql, 'j.lease_expires_at <= %s' ) ) {
			$cancelled = false !== strpos( $sql, 'j.state = \'cancelled\'' );
			$failed = false !== strpos( $sql, 'j.state = \'failed\'' );
			if ( false === strpos( $sql, 'j.revision = j.revision + 1' ) ) { $this->last_error = 'missing recovery revision increment'; return false; }
			if ( $job['revision'] !== (int) ( $args[3] ?? -1 ) || 'leased' !== $job['state'] || $job['lease_token_fingerprint'] !== ( $args[4] ?? null ) || $job['lease_expires_at'] !== (string) ( $args[5] ?? '' ) || $job['lease_expires_at'] > (string) ( $args[6] ?? '' ) || null !== $job['terminal_at'] ) { return 0; }
			if ( false !== strpos( $sql, 'cancel_requested_at IS NOT NULL' ) ) {
				if ( null === $job['cancel_requested_at'] ) { return 0; }
			} elseif ( false !== strpos( $sql, 'cancel_requested_at = %s' ) ) {
				if ( $job['cancel_requested_at'] !== ( $args[7] ?? null ) ) { return 0; }
			} elseif ( null !== $job['cancel_requested_at'] ) { return 0; }
			if ( ! $cancelled && ! $failed && $job['attempt'] >= $job['max_attempts'] ) { return 0; }
			if ( $failed && $job['attempt'] < $job['max_attempts'] ) { return 0; }
			if ( $cancelled ) { $job['state'] = 'cancelled'; $job['reason_code'] = 'cancelled'; $job['terminal_at'] = $args[0]; $job['updated_at'] = $args[1]; }
			elseif ( $failed ) { $job['state'] = 'failed'; $job['reason_code'] = 'permanent_failure'; $job['terminal_at'] = $args[0]; $job['updated_at'] = $args[1]; }
			else { $job['state'] = 'retry_wait'; $job['available_at'] = $args[0]; $job['reason_code'] = 'transient_failure'; $job['error_fingerprint'] = null; $job['terminal_at'] = null; $job['updated_at'] = $args[1]; }
			$job['error_fingerprint'] = null; $job['lease_owner_fingerprint'] = null; $job['lease_token_fingerprint'] = null; $job['lease_expires_at'] = null; $job['revision']++;
		} elseif ( false !== strpos( $sql, "state = 'cancelled'" ) && false !== strpos( $sql, 'lease_expires_at > %s' ) ) {
			if ( $job['revision'] !== (int) ( $args[3] ?? -1 ) || $job['checkpoint_revision'] !== (int) ( $args[4] ?? -1 ) || 'leased' !== $job['state'] || $job['lease_token_fingerprint'] !== ( $args[5] ?? null ) || $job['lease_expires_at'] <= (string) ( $args[6] ?? '' ) || null === $job['cancel_requested_at'] || null !== $job['terminal_at'] ) { return 0; }
			$job['state'] = 'cancelled'; $job['reason_code'] = 'cancelled'; $job['error_fingerprint'] = null; $job['terminal_at'] = $args[0]; $job['updated_at'] = $args[1]; $job['lease_owner_fingerprint'] = null; $job['lease_token_fingerprint'] = null; $job['lease_expires_at'] = null; $job['revision']++;
		} elseif ( false !== strpos( $sql, "j.state = 'leased'" ) && false !== strpos( $sql, 'j.cancel_requested_at = %s' ) ) {
			if ( $job['revision'] !== (int) ( $args[3] ?? -1 ) || 'leased' !== $job['state'] || null !== $job['cancel_requested_at'] || null === $job['lease_token_fingerprint'] || null === $job['lease_expires_at'] || null !== $job['terminal_at'] ) { return 0; }
			$job['cancel_requested_at'] = $args[0]; $job['updated_at'] = $args[1]; $job['revision']++;
		} elseif ( false !== strpos( $sql, "state = 'cancelled'" ) && false !== strpos( $sql, "state IN ('queued', 'retry_wait')" ) ) {
			if ( $job['revision'] !== (int) ( $args[4] ?? -1 ) || ! in_array( $job['state'], array( 'queued', 'retry_wait' ), true ) || null !== $job['cancel_requested_at'] || null !== $job['lease_token_fingerprint'] || null !== $job['terminal_at'] ) { return 0; }
			$job['state'] = 'cancelled'; $job['cancel_requested_at'] = $args[0]; $job['reason_code'] = 'cancelled'; $job['error_fingerprint'] = null; $job['terminal_at'] = $args[1]; $job['updated_at'] = $args[2]; $job['lease_owner_fingerprint'] = null; $job['lease_token_fingerprint'] = null; $job['lease_expires_at'] = null; $job['revision']++;
		} elseif ( false !== strpos( $sql, 'SET checkpoint_revision = %d' ) ) {
			$has_total = false === strpos( $sql, 'total_units = NULL' );
			$revision_index = $has_total ? 7 : 6;
			$checkpoint_index = $has_total ? 8 : 7;
			$token_index = $has_total ? 9 : 8;
			$now_index = $has_total ? 10 : 9;
			if ( $job['revision'] !== (int) $args[ $revision_index ] || $job['checkpoint_revision'] !== (int) $args[ $checkpoint_index ] || 'leased' !== $job['state'] || $job['lease_token_fingerprint'] !== $args[ $token_index ] || $job['lease_expires_at'] <= $args[ $now_index ] || null !== $job['cancel_requested_at'] ) { return 0; }
			$job['checkpoint_revision'] = (int) $args[0]; $job['checkpoint_fingerprint'] = $args[1]; $job['checkpoint'] = $args[2]; $job['completed_units'] = (int) $args[3]; $job['total_units'] = $has_total ? (int) $args[4] : null; $job['updated_at'] = $has_total ? $args[5] : $args[4]; $job['revision']++;
		} elseif ( false !== strpos( $sql, "state = 'retry_wait'" ) ) {
			$offset = false !== strpos( $sql, "state IN ('queued'" ) ? 0 : 0;
			if ( $job['revision'] !== (int) $args[4] || $job['checkpoint_revision'] !== (int) $args[5] || 'leased' !== $job['state'] || $job['lease_token_fingerprint'] !== $args[6] || $job['lease_expires_at'] <= $args[7] || null !== $job['cancel_requested_at'] || $job['attempt'] !== (int) ( $args[8] ?? -1 ) ) { return 0; }
			$job['state'] = 'retry_wait'; $job['available_at'] = $args[0]; $job['reason_code'] = 'transient_failure'; $job['error_fingerprint'] = $args[1]; $job['updated_at'] = $args[2]; $job['lease_owner_fingerprint'] = null; $job['lease_token_fingerprint'] = null; $job['lease_expires_at'] = null; $job['revision']++;
		} elseif ( false !== strpos( $sql, "state = 'succeeded'" ) ) {
			$has_total = false === strpos( $sql, 'total_units = NULL' );
			$uuid_index = $has_total ? 5 : 4;
			$revision_index = $uuid_index + 1;
			$checkpoint_index = $uuid_index + 2;
			$token_index = $uuid_index + 3;
			$now_index = $uuid_index + 4;
			if ( $job['revision'] !== (int) $args[ $revision_index ] || $job['checkpoint_revision'] !== (int) $args[ $checkpoint_index ] || 'leased' !== $job['state'] || $job['lease_token_fingerprint'] !== $args[ $token_index ] || $job['lease_expires_at'] <= $args[ $now_index ] || null !== $job['cancel_requested_at'] ) { return 0; }
			$job['state'] = 'succeeded'; $job['result'] = $args[0]; $job['completed_units'] = (int) $args[1]; $job['total_units'] = $has_total ? (int) $args[2] : null; $job['reason_code'] = 'accepted'; $job['error_fingerprint'] = null; $job['terminal_at'] = $has_total ? $args[3] : $args[2]; $job['updated_at'] = $has_total ? $args[4] : $args[3]; $job['lease_owner_fingerprint'] = null; $job['lease_token_fingerprint'] = null; $job['lease_expires_at'] = null; $job['revision']++;
		} elseif ( false !== strpos( $sql, "state = 'failed'" ) ) {
			$exhausted = false !== strpos( $sql, 'attempt >= max_attempts' );
			if ( $exhausted ) {
				if ( $job['revision'] !== (int) $args[5] || $job['state'] !== (string) $args[6] || $job['attempt'] < $job['max_attempts'] || null !== $job['cancel_requested_at'] ) { return 0; }
				$job['reason_code'] = $args[1]; $job['error_fingerprint'] = null; $job['terminal_at'] = $args[2]; $job['updated_at'] = $args[3];
			} else {
				if ( $job['revision'] !== (int) $args[4] || $job['checkpoint_revision'] !== (int) $args[5] || 'leased' !== $job['state'] || $job['lease_token_fingerprint'] !== $args[6] || $job['lease_expires_at'] <= $args[7] || null !== $job['cancel_requested_at'] ) { return 0; }
				$job['reason_code'] = 'permanent_failure'; $job['error_fingerprint'] = $args[0]; $job['terminal_at'] = $args[1]; $job['updated_at'] = $args[2];
			}
			$job['state'] = 'failed'; $job['lease_owner_fingerprint'] = null; $job['lease_token_fingerprint'] = null; $job['lease_expires_at'] = null; $job['revision']++;
		} elseif ( false !== strpos( $sql, "state = 'quarantined'" ) ) {
			$stale = false !== strpos( $sql, "reason_code = 'stale_generation'" );
			$leased = ! $stale && false !== strpos( $sql, "state = 'leased'" );
			if ( $stale ) {
				$missing = false !== strpos( $sql, 's.id IS NULL' );
				$matches_source_condition = false;
				foreach ( $this->sources as $source ) {
					if ( $source['id'] === $job['source_id'] ) { $matches_source_condition = ! $missing && $source['configuration_generation'] !== (int) $job['source_configuration_generation']; }
				}
				if ( $missing ) { $matches_source_condition = ! $matches_source_condition && null !== $job['source_id'] && ! array_filter( $this->sources, static function ( $source ) use ( $job ): bool { return $source['id'] === $job['source_id']; } ); }
				if ( $job['revision'] !== (int) $args[3] || $job['state'] !== (string) $args[4] || ! $matches_source_condition || null !== $job['cancel_requested_at'] ) { return 0; }
				$job['reason_code'] = 'stale_generation'; $job['error_fingerprint'] = null; $job['terminal_at'] = $args[0]; $job['updated_at'] = $args[1];
			} else {
				if ( $job['revision'] !== (int) $args[4] || ( $leased && ( 'leased' !== $job['state'] || $job['checkpoint_revision'] !== (int) $args[5] || $job['lease_token_fingerprint'] !== $args[6] || $job['lease_expires_at'] <= $args[7] || null !== $job['cancel_requested_at'] ) ) || ( ! $leased && ( ! in_array( $job['state'], array( 'queued', 'retry_wait' ), true ) || null !== $job['lease_token_fingerprint'] ) ) ) { return 0; }
				$job['reason_code'] = 'quarantined'; $job['error_fingerprint'] = $args[0]; $job['terminal_at'] = $args[1]; $job['updated_at'] = $args[2];
			}
			$job['state'] = 'quarantined'; $job['lease_owner_fingerprint'] = null; $job['lease_token_fingerprint'] = null; $job['lease_expires_at'] = null; $job['revision']++;
		} else {
			$this->last_error = 'unexpected update'; return false;
		}
		$this->jobs[ $index ] = $job; $this->last_error = ''; ++$this->writes; return 1;
	}

	public function get_row( $prepared, $format = 'ARRAY_A' ) {
		++$this->queries;
		$entry = $this->prepared[ $prepared ] ?? null;
		if ( ! is_array( $entry ) || 0 !== strpos( $entry[0], 'SELECT ' ) ) {
			$this->last_error = 'unexpected read';
			return null;
		}
		$args = $entry[1];
		if ( false !== strpos( $entry[0], 'FROM wp_free_library_catalogue_sources WHERE source_uuid' ) ) {
			foreach ( $this->sources as $source ) {
				if ( $source['source_uuid'] === $args[0] ) {
					return array( 'id' => (string) $source['id'], 'source_uuid' => $source['source_uuid'], 'configuration_generation' => (string) $source['configuration_generation'] );
				}
			}
			return null;
		}
		$job = null;
		if ( false !== strpos( $entry[0], 'j.job_uuid = %s' ) ) {
			foreach ( $this->jobs as $candidate ) {
				if ( $candidate['job_uuid'] === $args[0] ) { $job = $candidate; break; }
			}
		} else {
			foreach ( $this->jobs as $candidate ) {
				if ( $candidate['job_kind'] === $args[0] && $candidate['idempotency_fingerprint'] === $args[1] ) { $job = $candidate; break; }
			}
		}
		if ( null === $job ) { return null; }
		if ( $this->force_malformed_read || $this->force_malformed_read_job_uuid === $job['job_uuid'] ) {
			$this->force_malformed_read = false;
			$this->force_malformed_read_job_uuid = null;
			return array( 'job_uuid' => $job['job_uuid'] );
		}
		$job = $this->with_source_projection( $job );
		$this->last_error = '';
		return $job;
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-durable-job-database-store.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-durable-job-execution-contract.php';

final class Durable_Job_Store_Test_Handler implements Free_Library_Durable_Job_Handler {
	public $handle_calls = 0;
	private $kind;
	private $version;
	public function __construct( string $kind, int $version = 1 ) { $this->kind = $kind; $this->version = $version; }
	public function job_kind(): string { return $this->kind; }
	public function schema_version(): int { return $this->version; }
	public function handle( array $job_envelope ): array { ++$this->handle_calls; return array(); }
}

function durable_job_store_payload( array $types ): array {
	$values = array( 'literal:1' => 1, 'literal:2' => 2, 'opaque_id' => 'opaque', 'nullable_opaque_id' => null, 'sha256_lower_hex' => str_repeat( 'a', 64 ), 'nullable_sha256_lower_hex' => null, 'positive_int' => 1, 'bounded_positive_int:100' => 1 );
	$payload = array();
	foreach ( $types as $field => $type ) { $payload[ $field ] = $values[ $type ]; }
	return $payload;
}

$schema = Free_Library_Source_Boundary_Contract::get_schema();
$handlers = array();
foreach ( array_keys( $schema['job_contract']['payload_schemas'] ) as $kind ) { $handlers[] = new Durable_Job_Store_Test_Handler( $kind ); }
$registry = new Free_Library_Durable_Job_Handler_Registry( $handlers );
$db = new Durable_Job_Store_Test_DB();
$db->sources[] = array( 'id' => 9, 'source_uuid' => '11111111-1111-4111-8111-111111111111', 'configuration_generation' => 7 );
$schema_proof = static function (): array {
	return array( 'phase' => 'verify', 'schema_version' => 14, 'target_schema_version' => 14, 'status' => 'verified', 'phase_state' => 'verified', 'schema_state' => 'ready', 'marker_state' => 'valid', 'marker_status' => 'ready', 'marker_schema_version' => 14, 'verified' => true, 'writes' => array( 'tables' => array(), 'options' => array() ), 'errors' => array() );
};
$uuid_values = array( '22222222-2222-4222-8222-222222222222', '33333333-3333-4333-8333-333333333333', '44444444-4444-4444-8444-444444444444', '55555555-5555-4555-8555-555555555555', '66666666-6666-4666-8666-666666666666', '77777777-7777-4777-8777-777777777777', '88888888-8888-4888-8888-888888888888' );
$uuid_index = 0;
$store = new Free_Library_Durable_Job_Database_Store( $db, 'wp_', $registry, $schema_proof, static function () use ( &$uuid_values, &$uuid_index ): string { return $uuid_values[ $uuid_index++ ] ?? '44444444-4444-4444-8444-444444444444'; }, static function (): string { return '2026-08-25 12:00:00'; } );
durable_job_store_assert( 0 === $db->queries && 0 === $db->writes, 'Constructor must not query or write.' );

$before = array( $db->queries, $db->writes );
$bad_schema_store = new Free_Library_Durable_Job_Database_Store( $db, 'wp_', $registry, static function (): array { return array( 'verified' => true, 'status' => 'verified', 'schema_version' => 2 ); } );
$bad_before = array( $db->queries, $db->writes );
$bad_result = $bad_schema_store->inspect( array( 'schema_version' => 1, 'job_id' => '22222222-2222-4222-8222-222222222222', 'expected_revision' => 1 ) );
durable_job_store_assert( 'unavailable' === $bad_result['state'] && 'not_ready' === $bad_result['reason_code'] && $bad_before === array( $db->queries, $db->writes ), 'Malformed schema proof must stop before store I/O.' );
$absent_schema_store = new Free_Library_Durable_Job_Database_Store( $db, 'wp_', $registry );
$absent_before = array( $db->queries, $db->writes );
$absent_result = $absent_schema_store->inspect( array( 'schema_version' => 1, 'job_id' => '22222222-2222-4222-8222-222222222222', 'expected_revision' => 1 ) );
durable_job_store_assert( 'unavailable' === $absent_result['state'] && 'not_ready' === $absent_result['reason_code'] && $absent_before === array( $db->queries, $db->writes ), 'Absent schema proof must stop before store I/O.' );
$blob_payload = durable_job_store_payload( $schema['job_contract']['payload_schemas']['blob_cleanup'][1] );
$identity = Free_Library_Source_Canonical_JSON::encode( array( 'kind' => 'blob_cleanup', 'payload_schema_version' => 1, 'max_attempts' => 3, 'source_id' => null, 'source_configuration_generation' => null, 'payload' => $blob_payload ) );
$command = array( 'schema_version' => 1, 'kind' => 'blob_cleanup', 'payload_schema_version' => 1, 'max_attempts' => 3, 'idempotency_fingerprint' => $identity['fingerprint'], 'source_id' => null, 'source_configuration_generation' => null, 'payload' => $blob_payload );
$blob_command = $command;
$result = $store->enqueue( $command );
durable_job_store_assert( 'ok' === $result['state'] && 'accepted' === $result['reason_code'], 'Blob cleanup enqueue must succeed.' );
durable_job_store_assert( null === $result['job_envelope']['command']['source_id'], 'Blob cleanup must retain null source identity.' );
durable_job_store_assert( 1 === $db->writes, 'Enqueue must perform one insert.' );
$expected_columns = 'job_uuid, job_kind, payload_schema_version, idempotency_fingerprint, source_id, source_configuration_generation, state, revision, attempt, max_attempts, checkpoint_revision, checkpoint_fingerprint, completed_units, total_units, available_at, lease_owner_fingerprint, lease_token_fingerprint, lease_expires_at, cancel_requested_at, payload, checkpoint, result, reason_code, error_fingerprint, created_at, updated_at, terminal_at';
durable_job_store_assert( false !== strpos( $db->last_insert_sql, "({$expected_columns}) VALUES" ), 'INSERT must enumerate every durable-job column exactly once.' );
preg_match( '/\) VALUES \((.*)\)$/D', $db->last_insert_sql, $insert_values );
durable_job_store_assert( isset( $insert_values[1] ) && 27 === count( explode( ', ', $insert_values[1] ) ), 'INSERT must supply one explicit value for every durable-job column.' );
durable_job_store_assert( false === strpos( $db->last_insert_sql, 'DEFAULT' ) && 9 === count( $db->last_insert_args ), 'INSERT must bind only the explicit non-null policy values.' );

$same = $store->enqueue( $command );
durable_job_store_assert( 'ok' === $same['state'] && $same['job_envelope']['job_id'] === $result['job_envelope']['job_id'], 'Exact idempotent command must reuse the existing row.' );
$inspect = $store->inspect( array( 'schema_version' => 1, 'job_id' => $result['job_envelope']['job_id'], 'expected_revision' => 1 ) );
durable_job_store_assert( 'ok' === $inspect['state'] && null === $inspect['job_envelope']['command']['source_id'], 'Inspect must return the verified redacted envelope.' );
$conflict = $store->inspect( array( 'schema_version' => 1, 'job_id' => $result['job_envelope']['job_id'], 'expected_revision' => 2 ) );
durable_job_store_assert( 'conflict' === $conflict['state'] && null === $conflict['job_envelope'], 'Revision mismatch must fail closed.' );
$failed = $store->enqueue( array( 'schema_version' => 1, 'kind' => 'blob_cleanup', 'payload_schema_version' => 1, 'max_attempts' => 3, 'idempotency_fingerprint' => str_repeat( 'b', 64 ), 'source_id' => null, 'source_configuration_generation' => null, 'payload' => $blob_payload ) );
durable_job_store_assert( 'conflict' === $failed['state'], 'Mismatched idempotency fingerprint must fail closed.' );
durable_job_store_assert( array( $db->queries, $db->writes ) !== $before, 'Successful operations must reach the database after schema proof.' );

$source_payload = durable_job_store_payload( $schema['job_contract']['payload_schemas']['source_discovery'][1] );
$source_identity = Free_Library_Source_Canonical_JSON::encode( array( 'kind' => 'source_discovery', 'payload_schema_version' => 1, 'max_attempts' => 1, 'source_id' => '11111111-1111-4111-8111-111111111111', 'source_configuration_generation' => 7, 'payload' => $source_payload ) );
$source_command = array( 'schema_version' => 1, 'kind' => 'source_discovery', 'payload_schema_version' => 1, 'max_attempts' => 1, 'idempotency_fingerprint' => $source_identity['fingerprint'], 'source_id' => '11111111-1111-4111-8111-111111111111', 'source_configuration_generation' => 7, 'payload' => $source_payload );
$source_result = $store->enqueue( $source_command );
durable_job_store_assert( 'ok' === $source_result['state'] && $source_result['job_envelope']['command']['source_id'] === $source_command['source_id'], 'Source-bound enqueue must reproject UUID, never numeric source ID.' );
durable_job_store_assert( false === strpos( serialize( $source_result ), 'i:9;' ) && false === strpos( serialize( $source_result ), 'source_id";i:9' ), 'Source numeric relation must never leak from the redacted envelope.' );
$source_inspect = $store->inspect( array( 'schema_version' => 1, 'job_id' => $source_result['job_envelope']['job_id'], 'expected_revision' => 1 ) );
durable_job_store_assert( 'ok' === $source_inspect['state'] && $source_command['source_id'] === $source_inspect['job_envelope']['command']['source_id'] && false === strpos( serialize( $source_inspect ), 'i:9;' ), 'Source inspect must reproject the UUID and hide the numeric relation.' );
durable_job_store_assert( false !== strpos( $db->last_insert_sql, 'INSERT INTO wp_free_library_durable_jobs' ) && false !== strpos( $db->last_insert_sql, ' FROM wp_free_library_catalogue_sources s WHERE s.source_uuid = %s AND s.configuration_generation = %d LIMIT 1' ) && 11 === count( $db->last_insert_args ), 'Source-bound INSERT must atomically select the exact current UUID/generation relation.' );

$drift_payload = $source_command['payload'];
$drift_payload['scan_id'] = 'drift-race-scan';
$drift_identity = Free_Library_Source_Canonical_JSON::encode( array( 'kind' => 'source_discovery', 'payload_schema_version' => 1, 'max_attempts' => 1, 'source_id' => $source_command['source_id'], 'source_configuration_generation' => 7, 'payload' => $drift_payload ) );
$drift_command = array( 'schema_version' => 1, 'kind' => 'source_discovery', 'payload_schema_version' => 1, 'max_attempts' => 1, 'idempotency_fingerprint' => $drift_identity['fingerprint'], 'source_id' => $source_command['source_id'], 'source_configuration_generation' => 7, 'payload' => $drift_payload );
$db->drift_source_before_insert = true;
$drift_write_before = $db->writes;
$drift_result = $store->enqueue( $drift_command );
durable_job_store_assert( 'failed' === $drift_result['state'] && 'stale_generation' === $drift_result['reason_code'] && $drift_write_before === $db->writes, 'A source generation changed between pre-read and insert must fail atomically without a job row.' );
$db->sources[0]['configuration_generation'] = 7;

foreach ( array( 'source_observation', 'blob_import' ) as $kind ) {
	$payload = durable_job_store_payload( $schema['job_contract']['payload_schemas'][ $kind ][1] );
	$identity = Free_Library_Source_Canonical_JSON::encode( array( 'kind' => $kind, 'payload_schema_version' => 1, 'max_attempts' => 10, 'source_id' => '11111111-1111-4111-8111-111111111111', 'source_configuration_generation' => 7, 'payload' => $payload ) );
	$command = array( 'schema_version' => 1, 'kind' => $kind, 'payload_schema_version' => 1, 'max_attempts' => 10, 'idempotency_fingerprint' => $identity['fingerprint'], 'source_id' => '11111111-1111-4111-8111-111111111111', 'source_configuration_generation' => 7, 'payload' => $payload );
	$kind_result = $store->enqueue( $command );
	durable_job_store_assert( 'ok' === $kind_result['state'] && $kind_result['job_envelope']['command']['kind'] === $kind && 10 === $kind_result['job_envelope']['max_attempts'], "{$kind} enqueue must accept the upper attempt boundary." );
	if ( 'blob_import' === $kind ) { $blob_import_result = $kind_result; }
}

$assert_no_io = static function ( array $candidate, string $message ) use ( $store, $db ): void {
	$before_io = array( $db->queries, $db->writes );
	$result = $store->enqueue( $candidate );
	durable_job_store_assert( in_array( $result['state'], array( 'failed', 'denied', 'conflict', 'unavailable' ), true ) && null === $result['job_envelope'], $message . ' must return a finite redacted failure.' );
	durable_job_store_assert( $before_io === array( $db->queries, $db->writes ), $message . ' must not query or write.' );
};
$invalid_missing = $blob_command;
array_pop( $invalid_missing );
$assert_no_io( $invalid_missing, 'Missing command field' );
$invalid_extra = $blob_command;
$invalid_extra['unexpected'] = true;
$assert_no_io( $invalid_extra, 'Extra command field' );
$invalid_reordered = array();
foreach ( array_reverse( array_keys( $blob_command ) ) as $field ) { $invalid_reordered[ $field ] = $blob_command[ $field ]; }
$assert_no_io( $invalid_reordered, 'Reordered command fields' );
foreach ( array( 'schema_version' => '1', 'payload_schema_version' => '1', 'max_attempts' => '3', 'idempotency_fingerprint' => strtoupper( $blob_command['idempotency_fingerprint'] ) ) as $field => $value ) {
	$invalid = $blob_command;
	$invalid[ $field ] = $value;
	$assert_no_io( $invalid, "Wrong command type {$field}" );
}
foreach ( array( 0, 11 ) as $attempts ) {
	$invalid = $blob_command;
	$invalid['max_attempts'] = $attempts;
	$assert_no_io( $invalid, "Out-of-range max_attempts {$attempts}" );
}
$invalid_uuid = $source_command;
$invalid_uuid['source_id'] = 'not-a-uuid';
$invalid_uuid['source_configuration_generation'] = 1;
$invalid_uuid['kind'] = 'source_discovery';
$invalid_uuid['payload'] = durable_job_store_payload( $schema['job_contract']['payload_schemas']['source_discovery'][1] );
$assert_no_io( $invalid_uuid, 'Malformed source UUID' );
$invalid_source_rules = $invalid_uuid;
$invalid_source_rules['source_id'] = null;
$assert_no_io( $invalid_source_rules, 'Missing required source relation' );
$invalid_source_generation = $source_command;
$invalid_source_generation['source_configuration_generation'] = '7';
$assert_no_io( $invalid_source_generation, 'Non-integer source generation' );
$invalid_source_generation['source_configuration_generation'] = 0;
$assert_no_io( $invalid_source_generation, 'Non-positive source generation' );
$invalid_blob_source = $blob_command;
$invalid_blob_source['source_id'] = '11111111-1111-4111-8111-111111111111';
$invalid_blob_source['source_configuration_generation'] = 7;
$assert_no_io( $invalid_blob_source, 'Forbidden blob-cleanup source relation' );
$unknown_kind = $command;
$unknown_kind['kind'] = 'unknown_kind';
$assert_no_io( $unknown_kind, 'Unknown job kind' );
$unknown_schema = $command;
$unknown_schema['payload_schema_version'] = 2;
$assert_no_io( $unknown_schema, 'Unknown payload schema' );
$malformed_payload = durable_job_store_payload( $schema['job_contract']['payload_schemas']['source_discovery'][1] );
$malformed_payload['scan_id'] = array( 'credentials' => 'secret' );
$malformed = $invalid_uuid;
$malformed['payload'] = $malformed_payload;
$assert_no_io( $malformed, 'Forbidden payload field' );
$malformed_payload['scan_id'] = "\xC3\x28";
$malformed['payload'] = $malformed_payload;
$assert_no_io( $malformed, 'Invalid UTF-8 payload' );
$malformed_payload['scan_id'] = str_repeat( 'x', 192 );
$malformed['payload'] = $malformed_payload;
$assert_no_io( $malformed, 'Oversize opaque payload' );
$payload_missing = $source_command;
array_pop( $payload_missing['payload'] );
$assert_no_io( $payload_missing, 'Missing payload field' );
$payload_extra = $source_command;
$payload_extra['payload']['unexpected'] = 'opaque';
$assert_no_io( $payload_extra, 'Extra payload field' );
$payload_wrong_type = $source_command;
$payload_wrong_type['payload']['schema_version'] = '1';
$assert_no_io( $payload_wrong_type, 'Wrong payload field type' );
$payload_reordered = $source_command;
$payload_reordered['payload'] = array_reverse( $source_command['payload'], true );
$assert_no_io( $payload_reordered, 'Reordered payload fields' );
$unregistered_store = new Free_Library_Durable_Job_Database_Store( $db, 'wp_', new Free_Library_Durable_Job_Handler_Registry( array( $handlers[0] ) ), $schema_proof );
$unregistered_before = array( $db->queries, $db->writes );
$unregistered_result = $unregistered_store->enqueue( $blob_command );
durable_job_store_assert( 'denied' === $unregistered_result['state'] && 'forbidden' === $unregistered_result['reason_code'] && $unregistered_before === array( $db->queries, $db->writes ), 'Unregistered handler kind must return a finite redacted failure without I/O.' );
$dependency_payload = $blob_command['payload'];
$dependency_payload['blob_id'] = 'dependency-check-blob';
$dependency_identity = Free_Library_Source_Canonical_JSON::encode( array( 'kind' => 'blob_cleanup', 'payload_schema_version' => 1, 'max_attempts' => 3, 'source_id' => null, 'source_configuration_generation' => null, 'payload' => $dependency_payload ) );
$dependency_command = array( 'schema_version' => 1, 'kind' => 'blob_cleanup', 'payload_schema_version' => 1, 'max_attempts' => 3, 'idempotency_fingerprint' => $dependency_identity['fingerprint'], 'source_id' => null, 'source_configuration_generation' => null, 'payload' => $dependency_payload );
$bad_uuid_store = new Free_Library_Durable_Job_Database_Store( $db, 'wp_', $registry, $schema_proof, static function (): string { return 'BAD-UUID'; }, static function (): string { return '2026-08-25 12:00:00'; } );
$bad_uuid_before = array( $db->queries, $db->writes );
$bad_uuid_result = $bad_uuid_store->enqueue( $dependency_command );
durable_job_store_assert( 'unavailable' === $bad_uuid_result['state'] && 'transient_failure' === $bad_uuid_result['reason_code'] && $bad_uuid_before[1] === $db->writes, 'Malformed UUID dependency must fail before a database write.' );
$bad_clock_store = new Free_Library_Durable_Job_Database_Store( $db, 'wp_', $registry, $schema_proof, static function (): string { return '99999999-9999-4999-8999-999999999999'; }, static function (): string { return 'not-a-clock'; } );
$bad_clock_before = array( $db->queries, $db->writes );
$bad_clock_result = $bad_clock_store->enqueue( $dependency_command );
durable_job_store_assert( 'unavailable' === $bad_clock_result['state'] && 'transient_failure' === $bad_clock_result['reason_code'] && $bad_clock_before[1] === $db->writes, 'Malformed clock dependency must fail before a database write.' );
$missing_source = $source_command;
$missing_source['source_id'] = '99999999-9999-4999-8999-999999999999';
$missing_source['idempotency_fingerprint'] = Free_Library_Source_Canonical_JSON::encode( array( 'kind' => $missing_source['kind'], 'payload_schema_version' => 1, 'max_attempts' => 1, 'source_id' => $missing_source['source_id'], 'source_configuration_generation' => 7, 'payload' => $missing_source['payload'] ) )['fingerprint'];
$missing_result = $store->enqueue( $missing_source );
durable_job_store_assert( 'failed' === $missing_result['state'] && 'not_found' === $missing_result['reason_code'] && 0 === $db->writes - 4, 'Missing source must fail without a job write.' );
$stale_source = $source_command;
$stale_source['source_configuration_generation'] = 8;
$stale_source['idempotency_fingerprint'] = Free_Library_Source_Canonical_JSON::encode( array( 'kind' => $stale_source['kind'], 'payload_schema_version' => 1, 'max_attempts' => 1, 'source_id' => $stale_source['source_id'], 'source_configuration_generation' => 8, 'payload' => $stale_source['payload'] ) )['fingerprint'];
$stale_result = $store->enqueue( $stale_source );
durable_job_store_assert( 'failed' === $stale_result['state'] && 'stale_generation' === $stale_result['reason_code'] && 0 === $db->writes - 4, 'Stale source generation must fail without a job write.' );

$handler_calls = array();
foreach ( $handlers as $handler ) { $handler_calls[] = $handler->handle_calls; }
durable_job_store_assert( array( 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0 ) === $handler_calls, 'The store must never execute a handler.' );

$exact_reuse = $store->enqueue( $blob_command );
durable_job_store_assert( 'ok' === $exact_reuse['state'] && $exact_reuse['job_envelope']['job_id'] === $result['job_envelope']['job_id'], 'Exact duplicate command must reuse without a second write.' );
$collision_payload = $blob_command['payload'];
$collision_payload['blob_id'] = 'collision-blob';
$collision_identity = Free_Library_Source_Canonical_JSON::encode( array( 'kind' => 'blob_cleanup', 'payload_schema_version' => 1, 'max_attempts' => 2, 'source_id' => null, 'source_configuration_generation' => null, 'payload' => $collision_payload ) );
$collision_command = array( 'schema_version' => 1, 'kind' => 'blob_cleanup', 'payload_schema_version' => 1, 'max_attempts' => 2, 'idempotency_fingerprint' => $collision_identity['fingerprint'], 'source_id' => null, 'source_configuration_generation' => null, 'payload' => $collision_payload );
$uuid_values[ $uuid_index ] = $result['job_envelope']['job_id'];
$collision_before = array( $db->queries, $db->writes );
$collision_result = $store->enqueue( $collision_command );
durable_job_store_assert( 'unavailable' === $collision_result['state'] && 'transient_failure' === $collision_result['reason_code'] && $collision_before[1] === $db->writes, 'A job UUID collision must not reuse a different idempotency row.' );
$db->jobs[0]['max_attempts'] = 4;
$conflicting_reuse = $store->enqueue( $blob_command );
durable_job_store_assert( 'conflict' === $conflicting_reuse['state'] && null === $conflicting_reuse['job_envelope'], 'A duplicate scope with a differing command fact must conflict.' );
$db->jobs[0]['max_attempts'] = 3;

$race_payload = $blob_command['payload'];
$race_payload['blob_id'] = 'concurrent-blob';
$race_identity = Free_Library_Source_Canonical_JSON::encode( array( 'kind' => 'blob_cleanup', 'payload_schema_version' => 1, 'max_attempts' => 2, 'source_id' => null, 'source_configuration_generation' => null, 'payload' => $race_payload ) );
$race_command = array( 'schema_version' => 1, 'kind' => 'blob_cleanup', 'payload_schema_version' => 1, 'max_attempts' => 2, 'idempotency_fingerprint' => $race_identity['fingerprint'], 'source_id' => null, 'source_configuration_generation' => null, 'payload' => $race_payload );
$db->inject_duplicate_on_insert = true;
$race_write_before = $db->writes;
$race_result = $store->enqueue( $race_command );
durable_job_store_assert( 'ok' === $race_result['state'] && 'accepted' === $race_result['reason_code'] && $race_write_before === $db->writes, 'A concurrent exact duplicate insert must reread and reuse the winning row.' );

$new_blob_payload = $blob_command['payload'];
$new_blob_payload['blob_id'] = 'second-blob';
$new_blob_identity = Free_Library_Source_Canonical_JSON::encode( array( 'kind' => 'blob_cleanup', 'payload_schema_version' => 1, 'max_attempts' => 2, 'source_id' => null, 'source_configuration_generation' => null, 'payload' => $new_blob_payload ) );
$new_blob = array( 'schema_version' => 1, 'kind' => 'blob_cleanup', 'payload_schema_version' => 1, 'max_attempts' => 2, 'idempotency_fingerprint' => $new_blob_identity['fingerprint'], 'source_id' => null, 'source_configuration_generation' => null, 'payload' => $new_blob_payload );
$db->fail_insert = true;
$failure_before = array( $db->queries, $db->writes );
$arbitrary_failure = $store->enqueue( $new_blob );
durable_job_store_assert( 'unavailable' === $arbitrary_failure['state'] && 'transient_failure' === $arbitrary_failure['reason_code'] && $failure_before[1] === $db->writes, 'Arbitrary insert failure must never be treated as idempotent reuse.' );

$not_found = $store->inspect( array( 'schema_version' => 1, 'job_id' => '99999999-9999-4999-8999-999999999999', 'expected_revision' => 1 ) );
durable_job_store_assert( 'failed' === $not_found['state'] && 'not_found' === $not_found['reason_code'], 'Missing inspect target must be finite not_found.' );
$revision_conflict = $store->inspect( array( 'schema_version' => 1, 'job_id' => $result['job_envelope']['job_id'], 'expected_revision' => 2 ) );
durable_job_store_assert( 'conflict' === $revision_conflict['state'] && 'conflict' === $revision_conflict['reason_code'], 'Inspect revision mismatch must be a conflict.' );
$db->force_malformed_read = true;
$malformed_read = $store->inspect( array( 'schema_version' => 1, 'job_id' => $result['job_envelope']['job_id'], 'expected_revision' => 1 ) );
durable_job_store_assert( 'failed' === $malformed_read['state'] && 'permanent_failure' === $malformed_read['reason_code'] && null === $malformed_read['job_envelope'], 'Malformed initial row must fail closed without leaking row data.' );

$invalid_claim_before = array( $db->queries, $db->writes );
$invalid_claim = $store->claim( array( 'schema_version' => 1, 'worker_fingerprint' => str_repeat( 'a', 64 ), 'kinds' => array( 'blob_cleanup', 'blob_cleanup' ), 'limit' => 1, 'lease_seconds' => 30 ) );
durable_job_store_assert( 'failed' === $invalid_claim['state'] && 'invalid_request' === $invalid_claim['reason_code'] && $invalid_claim_before === array( $db->queries, $db->writes ), 'Duplicate claim kinds must fail validation without I/O.' );
$bad_token_store = new Free_Library_Durable_Job_Database_Store( $db, 'wp_', $registry, $schema_proof, null, static function (): string { return '2026-08-25 12:00:00'; }, static function (): string { return 'not-a-token'; } );
$bad_token_writes = $db->writes;
$bad_token_claim = $bad_token_store->claim( array( 'schema_version' => 1, 'worker_fingerprint' => str_repeat( 'a', 64 ), 'kinds' => array( 'blob_cleanup' ), 'limit' => 1, 'lease_seconds' => 30 ) );
durable_job_store_assert( 'unavailable' === $bad_token_claim['state'] && 'transient_failure' === $bad_token_claim['reason_code'] && $bad_token_writes === $db->writes, 'Token-source failure must occur before the first claim write.' );
$overflow_store = new Free_Library_Durable_Job_Database_Store( $db, 'wp_', $registry, $schema_proof, null, static function (): string { return '9999-12-31 23:59:59'; } );
$overflow_before = array( $db->queries, $db->writes );
$overflow_claim = $overflow_store->claim( array( 'schema_version' => 1, 'worker_fingerprint' => str_repeat( 'a', 64 ), 'kinds' => array( 'blob_cleanup' ), 'limit' => 1, 'lease_seconds' => 30 ) );
durable_job_store_assert( 'unavailable' === $overflow_claim['state'] && 'transient_failure' === $overflow_claim['reason_code'] && $overflow_before === array( $db->queries, $db->writes ), 'Lease timestamp overflow must fail before candidate I/O or writes.' );

$batch_db = new Durable_Job_Store_Test_DB();
$batch_uuids = array( 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb' );
$batch_uuid_index = 0;
$batch_tokens = array( str_repeat( '7', 64 ), str_repeat( '8', 64 ) );
$batch_token_index = 0;
$batch_store = new Free_Library_Durable_Job_Database_Store(
	$batch_db,
	'wp_',
	$registry,
	$schema_proof,
	static function () use ( &$batch_uuids, &$batch_uuid_index ): string { return $batch_uuids[ $batch_uuid_index++ ]; },
	static function (): string { return '2026-08-25 12:00:00'; },
	static function () use ( &$batch_tokens, &$batch_token_index ): string { return $batch_tokens[ $batch_token_index++ ]; }
);
$batch_envelopes = array();
foreach ( array( 'first-partial-batch', 'second-partial-batch' ) as $blob_id ) {
	$batch_payload = $blob_command['payload'];
	$batch_payload['blob_id'] = $blob_id;
	$batch_identity = Free_Library_Source_Canonical_JSON::encode( array( 'kind' => 'blob_cleanup', 'payload_schema_version' => 1, 'max_attempts' => 2, 'source_id' => null, 'source_configuration_generation' => null, 'payload' => $batch_payload ) );
	$batch_enqueue = $batch_store->enqueue( array( 'schema_version' => 1, 'kind' => 'blob_cleanup', 'payload_schema_version' => 1, 'max_attempts' => 2, 'idempotency_fingerprint' => $batch_identity['fingerprint'], 'source_id' => null, 'source_configuration_generation' => null, 'payload' => $batch_payload ) );
	durable_job_store_assert( 'ok' === $batch_enqueue['state'], 'Partial-batch fixture enqueue must succeed.' );
	$batch_envelopes[] = $batch_enqueue['job_envelope'];
}
$batch_db->force_malformed_read_job_uuid = $batch_envelopes[1]['job_id'];
$partial_batch_claim = $batch_store->claim( array( 'schema_version' => 1, 'worker_fingerprint' => str_repeat( '6', 64 ), 'kinds' => array( 'blob_cleanup' ), 'limit' => 2, 'lease_seconds' => 30 ) );
durable_job_store_assert( 'ok' === $partial_batch_claim['state'] && 'accepted' === $partial_batch_claim['reason_code'] && 1 === count( $partial_batch_claim['jobs'] ) && $batch_envelopes[0]['job_id'] === $partial_batch_claim['jobs'][0]['job_envelope']['job_id'] && str_repeat( '7', 64 ) === $partial_batch_claim['jobs'][0]['lease_token'], 'A later ambiguous readback must preserve every earlier verified raw lease token as an accepted short batch.' );
durable_job_store_assert( 'leased' === $batch_db->jobs[1]['state'] && hash( 'sha256', str_repeat( '8', 64 ) ) === $batch_db->jobs[1]['lease_token_fingerprint'], 'The ambiguous current row must retain only its persisted token fingerprint for later expiry recovery.' );

$db->sources[0]['configuration_generation'] = 8;
$drifted_inspect = $store->inspect( array( 'schema_version' => 1, 'job_id' => $blob_import_result['job_envelope']['job_id'], 'expected_revision' => 1 ) );
durable_job_store_assert( 'ok' === $drifted_inspect['state'] && 7 === $drifted_inspect['job_envelope']['command']['source_configuration_generation'] && $source_command['source_id'] === $drifted_inspect['job_envelope']['command']['source_id'], 'Inspection must preserve the stored generation for a present reconfigured source without granting execution.' );
$drift_claim_writes = $db->writes;
$drifted_claim = $store->claim( array( 'schema_version' => 1, 'worker_fingerprint' => str_repeat( 'b', 64 ), 'kinds' => array( 'blob_import' ), 'limit' => 1, 'lease_seconds' => 30 ) );
durable_job_store_assert( 'ok' === $drifted_claim['state'] && 'not_found' === $drifted_claim['reason_code'] && array() === $drifted_claim['jobs'] && $drift_claim_writes + 1 === $db->writes, 'Claim must quarantine a drifted generation and return no execution credential.' );
$drifted_terminal = $store->inspect( array( 'schema_version' => 1, 'job_id' => $blob_import_result['job_envelope']['job_id'], 'expected_revision' => 2 ) );
durable_job_store_assert( 'ok' === $drifted_terminal['state'] && 'quarantined' === $drifted_terminal['job_envelope']['state'] && 'stale_generation' === $drifted_terminal['job_envelope']['reason_code'], 'Drift quarantine must be exact, terminal, and inspectable.' );
$db->sources[0]['configuration_generation'] = 7;
$saved_source = array_shift( $db->sources );
$missing_claim_writes = $db->writes;
$missing_source_claim = $store->claim( array( 'schema_version' => 1, 'worker_fingerprint' => str_repeat( 'b', 64 ), 'kinds' => array( 'source_discovery' ), 'limit' => 1, 'lease_seconds' => 30 ) );
durable_job_store_assert( 'ok' === $missing_source_claim['state'] && 'not_found' === $missing_source_claim['reason_code'] && $missing_claim_writes + 1 === $db->writes, 'Claim must fail closed and quarantine when a required source relation is missing.' );
$db->sources[] = $saved_source;

$unleased_quarantine_payload = $blob_command['payload'];
$unleased_quarantine_payload['blob_id'] = 'unleased-quarantine-blob';
$unleased_quarantine_identity = Free_Library_Source_Canonical_JSON::encode( array( 'kind' => 'blob_cleanup', 'payload_schema_version' => 1, 'max_attempts' => 2, 'source_id' => null, 'source_configuration_generation' => null, 'payload' => $unleased_quarantine_payload ) );
$unleased_quarantine_command = array( 'schema_version' => 1, 'kind' => 'blob_cleanup', 'payload_schema_version' => 1, 'max_attempts' => 2, 'idempotency_fingerprint' => $unleased_quarantine_identity['fingerprint'], 'source_id' => null, 'source_configuration_generation' => null, 'payload' => $unleased_quarantine_payload );
$unleased_quarantine_fixture = $store->enqueue( $unleased_quarantine_command );
durable_job_store_assert( 'ok' === $unleased_quarantine_fixture['state'], 'Unleased quarantine fixture enqueue must succeed.' );

$claim = $store->claim( array( 'schema_version' => 1, 'worker_fingerprint' => str_repeat( 'c', 64 ), 'kinds' => array( 'blob_cleanup' ), 'limit' => 1, 'lease_seconds' => 30 ) );
$recovery_invalid_before = array( $db->queries, $db->writes );
$recovery_invalid = $store->recover_expired_leases( array() );
durable_job_store_assert( array( 'schema_version', 'state', 'retried', 'cancelled', 'failed', 'reason_code' ) === array_keys( $recovery_invalid ) && 'failed' === $recovery_invalid['state'] && 'invalid_request' === $recovery_invalid['reason_code'] && $recovery_invalid_before === array( $db->queries, $db->writes ), 'Recovery must validate its exact schema before I/O.' );

durable_job_store_assert( array( 'schema_version', 'state', 'jobs', 'reason_code' ) === array_keys( $claim ) && 'ok' === $claim['state'] && 'accepted' === $claim['reason_code'] && 1 === count( $claim['jobs'] ), 'Claim must return one bounded redacted claimed job.' );
$claimed_job = $claim['jobs'][0];
$claimed_ref = array( 'schema_version' => 1, 'job_id' => $claimed_job['job_envelope']['job_id'], 'lease_token' => $claimed_job['lease_token'], 'expected_revision' => $claimed_job['job_envelope']['revision'], 'checkpoint_revision' => 0 );
$cursor = 'resume-cursor';
$checkpoint = $store->checkpoint( $claimed_ref, array( 'schema_version' => 1, 'expected_checkpoint_revision' => 0, 'next_checkpoint_revision' => 1, 'cursor_id' => $cursor, 'cursor_fingerprint' => hash( 'sha256', $cursor ), 'counts' => array( 'completed_units' => 1, 'total_units' => 2 ) ) );
// checkpoint follows the exact lease reference returned by claim.
durable_job_store_assert( 'ok' === $checkpoint['state'] && 'leased' === $checkpoint['job_envelope']['state'] && 1 === $checkpoint['job_envelope']['checkpoint_revision'] && 1 === $checkpoint['job_envelope']['completed_units'], 'Checkpoint must persist canonical resumable state and progress projection.' );
durable_job_store_assert( array( 'schema_version', 'revision', 'cursor_id', 'cursor_fingerprint', 'counts', 'updated_at' ) === array_keys( $checkpoint['job_envelope']['checkpoint'] ?? array() ) && array( 'completed_units', 'total_units' ) === array_keys( $checkpoint['job_envelope']['checkpoint']['counts'] ?? array() ), 'Checkpoint readback must reproject canonical JSON into the declared execution-contract order.' );
$completed = $store->complete( array( 'schema_version' => 1, 'job_id' => $claimed_ref['job_id'], 'lease_token' => $claimed_ref['lease_token'], 'expected_revision' => $checkpoint['job_envelope']['revision'], 'checkpoint_revision' => 1 ), array( 'schema_version' => 1, 'reason_code' => 'accepted', 'counts' => array( 'completed_units' => 2, 'total_units' => 2 ) ) );
durable_job_store_assert( 'ok' === $completed['state'] && 'succeeded' === $completed['job_envelope']['state'] && 2 === $completed['job_envelope']['completed_units'] && 2 === $completed['job_envelope']['total_units'] && null === $completed['job_envelope']['lease_token_fingerprint'] && null !== $completed['job_envelope']['result'], 'Completion must project its exact counts, be terminal, and clear the lease.' );
durable_job_store_assert( array( 'schema_version', 'reason_code', 'counts', 'completed_at' ) === array_keys( $completed['job_envelope']['result'] ?? array() ) && array( 'completed_units', 'total_units' ) === array_keys( $completed['job_envelope']['result']['counts'] ?? array() ), 'Completion readback must reproject canonical JSON into the declared execution-contract order.' );
$terminal_writes = $db->writes;
$terminal_again = $store->fail( array( 'schema_version' => 1, 'job_id' => $claimed_ref['job_id'], 'lease_token' => $claimed_ref['lease_token'], 'expected_revision' => $completed['job_envelope']['revision'], 'checkpoint_revision' => 1 ), array( 'schema_version' => 1, 'reason_code' => 'permanent_failure', 'error_fingerprint' => str_repeat( 'd', 64 ) ) );
durable_job_store_assert( 'conflict' === $terminal_again['state'] && $terminal_writes === $db->writes, 'Terminal rows must reject later leased mutations.' );
$quarantined = $store->quarantine( array( 'schema_version' => 1, 'job_id' => $unleased_quarantine_fixture['job_envelope']['job_id'], 'expected_revision' => 1 ), array( 'schema_version' => 1, 'reason_code' => 'quarantined', 'error_fingerprint' => str_repeat( 'e', 64 ) ) );
durable_job_store_assert( 'ok' === $quarantined['state'] && 'quarantined' === $quarantined['job_envelope']['state'] && 'quarantined' === $quarantined['job_envelope']['reason_code'], 'Unleased quarantine must terminalize only the exact queued revision.' );
$observation_claim = $store->claim( array( 'schema_version' => 1, 'worker_fingerprint' => str_repeat( 'f', 64 ), 'kinds' => array( 'source_observation' ), 'limit' => 1, 'lease_seconds' => 30 ) );
durable_job_store_assert( 'ok' === $observation_claim['state'] && 1 === count( $observation_claim['jobs'] ) && 1 === $observation_claim['jobs'][0]['job_envelope']['attempt'], 'A source-bound job must claim only against its exact current source generation.' );
$observation_job = $observation_claim['jobs'][0];
$observation_ref = array( 'schema_version' => 1, 'job_id' => $observation_job['job_envelope']['job_id'], 'lease_token' => $observation_job['lease_token'], 'expected_revision' => $observation_job['job_envelope']['revision'], 'checkpoint_revision' => 0 );
$retried = $store->retry( $observation_ref, array( 'schema_version' => 1, 'reason_code' => 'transient_failure', 'delay_seconds' => 1, 'expected_attempt' => 1, 'error_fingerprint' => str_repeat( 'a', 64 ) ) );
durable_job_store_assert( 'ok' === $retried['state'] && 'retry_wait' === $retried['job_envelope']['state'] && 3 === $retried['job_envelope']['revision'] && null === $retried['job_envelope']['lease_token_fingerprint'], 'Retry must retain attempt/checkpoint state, schedule server-owned availability, and clear the lease.' );
$retry_writes = $db->writes;
$retry_conflict = $store->retry( $observation_ref, array( 'schema_version' => 1, 'reason_code' => 'transient_failure', 'delay_seconds' => 1, 'expected_attempt' => 1, 'error_fingerprint' => str_repeat( 'a', 64 ) ) );
durable_job_store_assert( 'conflict' === $retry_conflict['state'] && $retry_writes === $db->writes, 'A stale lease reference must not retry a row twice.' );
$invalid_reason_before = array( $db->queries, $db->writes );
$invalid_reason = $store->fail( $observation_ref, array( 'schema_version' => 1, 'reason_code' => 'quarantined', 'error_fingerprint' => str_repeat( 'a', 64 ) ) );
durable_job_store_assert( 'failed' === $invalid_reason['state'] && 'invalid_request' === $invalid_reason['reason_code'] && $invalid_reason_before === array( $db->queries, $db->writes ), 'A direct mutation must reject another operation\'s finite reason without I/O.' );

$advanced_store = new Free_Library_Durable_Job_Database_Store( $db, 'wp_', $registry, $schema_proof, static function (): string { return '99999999-9999-4999-8999-999999999999'; }, static function (): string { return '2026-08-25 12:00:02'; }, static function (): string { return str_repeat( '1', 64 ); } );
$reclaimed = $advanced_store->claim( array( 'schema_version' => 1, 'worker_fingerprint' => str_repeat( '2', 64 ), 'kinds' => array( 'source_observation' ), 'limit' => 1, 'lease_seconds' => 30 ) );
durable_job_store_assert( 'ok' === $reclaimed['state'] && 1 === count( $reclaimed['jobs'] ) && 2 === $reclaimed['jobs'][0]['job_envelope']['attempt'] && null === $reclaimed['jobs'][0]['job_envelope']['reason_code'] && null === $reclaimed['jobs'][0]['job_envelope']['error_fingerprint'], 'Reclaim must increment attempt and clear the prior retry reason without discarding checkpoint state.' );
$reclaimed_job = $reclaimed['jobs'][0];
$wrong_token_before = $db->writes;
$wrong_token_failure = $advanced_store->fail( array( 'schema_version' => 1, 'job_id' => $reclaimed_job['job_envelope']['job_id'], 'lease_token' => str_repeat( '3', 64 ), 'expected_revision' => $reclaimed_job['job_envelope']['revision'], 'checkpoint_revision' => $reclaimed_job['job_envelope']['checkpoint_revision'] ), array( 'schema_version' => 1, 'reason_code' => 'permanent_failure', 'error_fingerprint' => str_repeat( '4', 64 ) ) );
durable_job_store_assert( 'conflict' === $wrong_token_failure['state'] && $wrong_token_before === $db->writes, 'A wrong raw lease token must perform no terminal write.' );
$failed_job = $advanced_store->fail( array( 'schema_version' => 1, 'job_id' => $reclaimed_job['job_envelope']['job_id'], 'lease_token' => $reclaimed_job['lease_token'], 'expected_revision' => $reclaimed_job['job_envelope']['revision'], 'checkpoint_revision' => $reclaimed_job['job_envelope']['checkpoint_revision'] ), array( 'schema_version' => 1, 'reason_code' => 'permanent_failure', 'error_fingerprint' => str_repeat( '4', 64 ) ) );
durable_job_store_assert( 'ok' === $failed_job['state'] && 'failed' === $failed_job['job_envelope']['state'] && 'permanent_failure' === $failed_job['job_envelope']['reason_code'] && null === $failed_job['job_envelope']['lease_token_fingerprint'], 'Exact leased failure must terminalize and clear the execution credential.' );

$leased_quarantine_payload = $blob_command['payload'];
$leased_quarantine_payload['blob_id'] = 'leased-quarantine-blob';
$leased_quarantine_identity = Free_Library_Source_Canonical_JSON::encode( array( 'kind' => 'blob_cleanup', 'payload_schema_version' => 1, 'max_attempts' => 2, 'source_id' => null, 'source_configuration_generation' => null, 'payload' => $leased_quarantine_payload ) );
$leased_quarantine_command = array( 'schema_version' => 1, 'kind' => 'blob_cleanup', 'payload_schema_version' => 1, 'max_attempts' => 2, 'idempotency_fingerprint' => $leased_quarantine_identity['fingerprint'], 'source_id' => null, 'source_configuration_generation' => null, 'payload' => $leased_quarantine_payload );
$leased_quarantine_enqueue = $advanced_store->enqueue( $leased_quarantine_command );
durable_job_store_assert( 'ok' === $leased_quarantine_enqueue['state'], 'Leased-quarantine fixture enqueue must succeed.' );
$leased_quarantine_claim = $advanced_store->claim( array( 'schema_version' => 1, 'worker_fingerprint' => str_repeat( '5', 64 ), 'kinds' => array( 'blob_cleanup' ), 'limit' => 1, 'lease_seconds' => 30 ) );
durable_job_store_assert( 'ok' === $leased_quarantine_claim['state'] && 1 === count( $leased_quarantine_claim['jobs'] ), 'Leased-quarantine fixture must acquire one exact lease.' );
$leased_quarantine_job = $leased_quarantine_claim['jobs'][0];
$leased_quarantine_ref = array( 'schema_version' => 1, 'job_id' => $leased_quarantine_job['job_envelope']['job_id'], 'lease_token' => $leased_quarantine_job['lease_token'], 'expected_revision' => $leased_quarantine_job['job_envelope']['revision'], 'checkpoint_revision' => 0 );
foreach ( $db->jobs as &$cancelled_fixture ) { if ( $cancelled_fixture['job_uuid'] === $leased_quarantine_ref['job_id'] ) { $cancelled_fixture['cancel_requested_at'] = '2026-08-25 12:00:02'; } }
unset( $cancelled_fixture );
$cancel_block_writes = $db->writes;
$cancel_blocked = $advanced_store->quarantine_leased( $leased_quarantine_ref, array( 'schema_version' => 1, 'reason_code' => 'quarantined', 'error_fingerprint' => str_repeat( '6', 64 ) ) );
durable_job_store_assert( 'conflict' === $cancel_blocked['state'] && $cancel_block_writes === $db->writes, 'A cooperative cancellation request must block ordinary leased quarantine.' );
foreach ( $db->jobs as &$cancelled_fixture ) { if ( $cancelled_fixture['job_uuid'] === $leased_quarantine_ref['job_id'] ) { $cancelled_fixture['cancel_requested_at'] = null; } }
unset( $cancelled_fixture );
$leased_quarantined = $advanced_store->quarantine_leased( $leased_quarantine_ref, array( 'schema_version' => 1, 'reason_code' => 'quarantined', 'error_fingerprint' => str_repeat( '6', 64 ) ) );
durable_job_store_assert( 'ok' === $leased_quarantined['state'] && 'quarantined' === $leased_quarantined['job_envelope']['state'] && null === $leased_quarantined['job_envelope']['lease_token_fingerprint'], 'Exact leased quarantine must be terminal and clear its lease.' );
$other_results = array( $store->checkpoint( array(), array() ), $store->complete( array(), array() ), $store->retry( array(), array() ), $store->fail( array(), array() ), $store->quarantine( array(), array() ), $store->quarantine_leased( array(), array() ) );
foreach ( $other_results as $other_result ) { durable_job_store_assert( array( 'schema_version', 'state', 'job_envelope', 'reason_code' ) === array_keys( $other_result ) && 'failed' === $other_result['state'] && 'invalid_request' === $other_result['reason_code'], 'Malformed transition must return a finite validation failure.' ); }

$cancel_db = new Durable_Job_Store_Test_DB();
$cancel_uuids = array( 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb', 'cccccccc-cccc-4ccc-8ccc-cccccccccccc', 'dddddddd-dddd-4ddd-8ddd-dddddddddddd', 'eeeeeeee-eeee-4eee-8eee-eeeeeeeeeeee' );
$cancel_uuid_index = 0;
$cancel_store = new Free_Library_Durable_Job_Database_Store( $cancel_db, 'wp_', $registry, $schema_proof, static function () use ( &$cancel_uuids, &$cancel_uuid_index ): string { return $cancel_uuids[ $cancel_uuid_index++ ]; }, static function (): string { return '2026-08-25 12:00:02'; }, static function (): string { return str_repeat( '9', 64 ); } );
$make_blob = static function ( $store, string $blob_id, int $max_attempts ): array {
		$payload = durable_job_store_payload( Free_Library_Source_Boundary_Contract::get_schema()['job_contract']['payload_schemas']['blob_cleanup'][1] );
		$payload['blob_id'] = $blob_id;
		$identity = Free_Library_Source_Canonical_JSON::encode( array( 'kind' => 'blob_cleanup', 'payload_schema_version' => 1, 'max_attempts' => $max_attempts, 'source_id' => null, 'source_configuration_generation' => null, 'payload' => $payload ) );
		return $store->enqueue( array( 'schema_version' => 1, 'kind' => 'blob_cleanup', 'payload_schema_version' => 1, 'max_attempts' => $max_attempts, 'idempotency_fingerprint' => $identity['fingerprint'], 'source_id' => null, 'source_configuration_generation' => null, 'payload' => $payload ) );
};
$queued_cancelled = $make_blob( $cancel_store, 'queued-cancel', 2 );
$queued_cancelled_result = $cancel_store->request_cancel( array( 'schema_version' => 1, 'job_id' => $queued_cancelled['job_envelope']['job_id'], 'expected_revision' => 1 ), array( 'schema_version' => 1, 'reason_code' => 'cancelled' ) );
durable_job_store_assert( 'ok' === $queued_cancelled_result['state'] && 'cancelled' === $queued_cancelled_result['job_envelope']['state'] && 2 === $queued_cancelled_result['job_envelope']['revision'] && 'cancelled' === $queued_cancelled_result['job_envelope']['reason_code'] && $queued_cancelled_result['job_envelope']['cancel_requested_at'] === $queued_cancelled_result['job_envelope']['terminal_at'], 'Queued cancellation must terminalize the exact revision and retain its cancellation timestamp.' );
$queued_cancel_writes = $cancel_db->writes;
$queued_cancel_again = $cancel_store->request_cancel( array( 'schema_version' => 1, 'job_id' => $queued_cancelled['job_envelope']['job_id'], 'expected_revision' => 2 ), array( 'schema_version' => 1, 'reason_code' => 'cancelled' ) );
durable_job_store_assert( 'conflict' === $queued_cancel_again['state'] && $queued_cancel_writes === $cancel_db->writes, 'Terminal cancellation must be immutable.' );
$leased_cancelled = $make_blob( $cancel_store, 'leased-cancel', 2 );
$leased_claim = $cancel_store->claim( array( 'schema_version' => 1, 'worker_fingerprint' => str_repeat( '8', 64 ), 'kinds' => array( 'blob_cleanup' ), 'limit' => 1, 'lease_seconds' => 30 ) );
durable_job_store_assert( 'ok' === $leased_claim['state'] && 1 === count( $leased_claim['jobs'] ), 'Cancellation lease fixture must claim one job.' );
$leased_job = $leased_claim['jobs'][0];
$leased_ref = array( 'schema_version' => 1, 'job_id' => $leased_job['job_envelope']['job_id'], 'lease_token' => $leased_job['lease_token'], 'expected_revision' => $leased_job['job_envelope']['revision'], 'checkpoint_revision' => 0 );
$cancel_request = $cancel_store->request_cancel( array( 'schema_version' => 1, 'job_id' => $leased_ref['job_id'], 'expected_revision' => $leased_ref['expected_revision'] ), array( 'schema_version' => 1, 'reason_code' => 'cancelled' ) );
durable_job_store_assert( 'ok' === $cancel_request['state'] && 'leased' === $cancel_request['job_envelope']['state'] && 3 === $cancel_request['job_envelope']['revision'] && null === $cancel_request['job_envelope']['reason_code'] && null !== $cancel_request['job_envelope']['cancel_requested_at'] && $cancel_request['job_envelope']['lease_token_fingerprint'] === hash( 'sha256', $leased_ref['lease_token'] ), 'Leased cancellation must stale the worker revision while retaining the active lease facts.' );
$ordinary_after_cancel_writes = $cancel_db->writes;
$ordinary_after_cancel = $cancel_store->fail( $leased_ref, array( 'schema_version' => 1, 'reason_code' => 'permanent_failure', 'error_fingerprint' => str_repeat( 'a', 64 ) ) );
durable_job_store_assert( 'conflict' === $ordinary_after_cancel['state'] && $ordinary_after_cancel_writes === $cancel_db->writes, 'Every ordinary worker mutation must lose to a cancellation request.' );
$wrong_ack = $cancel_store->acknowledge_cancel( array( 'schema_version' => 1, 'job_id' => $leased_ref['job_id'], 'lease_token' => str_repeat( '1', 64 ), 'expected_revision' => 3, 'checkpoint_revision' => 0 ), array( 'schema_version' => 1, 'reason_code' => 'cancelled' ) );
durable_job_store_assert( 'conflict' === $wrong_ack['state'] && $ordinary_after_cancel_writes === $cancel_db->writes, 'A wrong raw token must not acknowledge cancellation.' );
$acknowledged = $cancel_store->acknowledge_cancel( array( 'schema_version' => 1, 'job_id' => $leased_ref['job_id'], 'lease_token' => $leased_ref['lease_token'], 'expected_revision' => 3, 'checkpoint_revision' => 0 ), array( 'schema_version' => 1, 'reason_code' => 'cancelled' ) );
durable_job_store_assert( 'ok' === $acknowledged['state'] && 'cancelled' === $acknowledged['job_envelope']['state'] && 4 === $acknowledged['job_envelope']['revision'] && null === $acknowledged['job_envelope']['lease_token_fingerprint'] && $acknowledged['job_envelope']['cancel_requested_at'] === $cancel_request['job_envelope']['cancel_requested_at'], 'Acknowledgement must terminalize only the latest exact leased revision and preserve the original request time.' );
$retry_cancelled = $make_blob( $cancel_store, 'retry-cancel', 2 );
$retry_cancel_claim = $cancel_store->claim( array( 'schema_version' => 1, 'worker_fingerprint' => str_repeat( '7', 64 ), 'kinds' => array( 'blob_cleanup' ), 'limit' => 1, 'lease_seconds' => 30 ) );
$retry_cancel_job = $retry_cancel_claim['jobs'][0];
$retry_cancel_ref = array( 'schema_version' => 1, 'job_id' => $retry_cancel_job['job_envelope']['job_id'], 'lease_token' => $retry_cancel_job['lease_token'], 'expected_revision' => $retry_cancel_job['job_envelope']['revision'], 'checkpoint_revision' => 0 );
$retry_cancel_retry = $cancel_store->retry( $retry_cancel_ref, array( 'schema_version' => 1, 'reason_code' => 'transient_failure', 'delay_seconds' => 1, 'expected_attempt' => 1, 'error_fingerprint' => str_repeat( 'b', 64 ) ) );
$retry_cancel_request = $cancel_store->request_cancel( array( 'schema_version' => 1, 'job_id' => $retry_cancel_ref['job_id'], 'expected_revision' => $retry_cancel_retry['job_envelope']['revision'] ), array( 'schema_version' => 1, 'reason_code' => 'cancelled' ) );
durable_job_store_assert( 'ok' === $retry_cancel_request['state'] && 'cancelled' === $retry_cancel_request['job_envelope']['state'] && 4 === $retry_cancel_request['job_envelope']['revision'], 'Retry-wait cancellation must use the exact revision and terminalize without a lease.' );
$cancel_db->sources[] = array( 'id' => 10, 'source_uuid' => 'ffffffff-ffff-4fff-8fff-ffffffffffff', 'configuration_generation' => 3 );
$cancel_source_payload = durable_job_store_payload( $schema['job_contract']['payload_schemas']['source_observation'][1] );
$cancel_source_identity = Free_Library_Source_Canonical_JSON::encode( array( 'kind' => 'source_observation', 'payload_schema_version' => 1, 'max_attempts' => 2, 'source_id' => 'ffffffff-ffff-4fff-8fff-ffffffffffff', 'source_configuration_generation' => 3, 'payload' => $cancel_source_payload ) );
$cancel_source_fixture = $cancel_store->enqueue( array( 'schema_version' => 1, 'kind' => 'source_observation', 'payload_schema_version' => 1, 'max_attempts' => 2, 'idempotency_fingerprint' => $cancel_source_identity['fingerprint'], 'source_id' => 'ffffffff-ffff-4fff-8fff-ffffffffffff', 'source_configuration_generation' => 3, 'payload' => $cancel_source_payload ) );
$saved_cancel_source = array_shift( $cancel_db->sources );
$missing_cancel_before = $cancel_db->writes;
$missing_cancel = $cancel_store->request_cancel( array( 'schema_version' => 1, 'job_id' => $cancel_source_fixture['job_envelope']['job_id'], 'expected_revision' => 1 ), array( 'schema_version' => 1, 'reason_code' => 'cancelled' ) );
durable_job_store_assert( 'failed' === $missing_cancel['state'] && 'permanent_failure' === $missing_cancel['reason_code'] && $missing_cancel_before === $cancel_db->writes, 'Cancellation must fail closed without mutating a job whose required source relation is missing.' );
$cancel_db->sources[] = $saved_cancel_source;
$cancel_db->sources[0]['configuration_generation'] = 4;
$drift_cancel = $cancel_store->request_cancel( array( 'schema_version' => 1, 'job_id' => $cancel_source_fixture['job_envelope']['job_id'], 'expected_revision' => 1 ), array( 'schema_version' => 1, 'reason_code' => 'cancelled' ) );
durable_job_store_assert( 'ok' === $drift_cancel['state'] && 'cancelled' === $drift_cancel['job_envelope']['state'] && 3 === $drift_cancel['job_envelope']['command']['source_configuration_generation'], 'Present source-generation drift must remain structurally cancellable while preserving the stored generation.' );
$cancel_invalid_before = array( $cancel_db->queries, $cancel_db->writes );
$cancel_invalid = $cancel_store->request_cancel( array(), array() );
durable_job_store_assert( 'failed' === $cancel_invalid['state'] && 'invalid_request' === $cancel_invalid['reason_code'] && $cancel_invalid_before === array( $cancel_db->queries, $cancel_db->writes ), 'Cancellation envelopes must reject malformed fields without I/O.' );

$recovery_db = new Durable_Job_Store_Test_DB();
$recovery_uuids = array( '11111111-1111-4111-8111-111111111111', '22222222-2222-4222-8222-222222222222', '33333333-3333-4333-8333-333333333333' );
$recovery_uuid_index = 0;
$recovery_store = new Free_Library_Durable_Job_Database_Store( $recovery_db, 'wp_', $registry, $schema_proof, static function () use ( &$recovery_uuids, &$recovery_uuid_index ): string { return $recovery_uuids[ $recovery_uuid_index++ ]; }, static function (): string { return '2026-08-25 12:00:00'; }, static function (): string { return str_repeat( 'c', 64 ); } );
$recovery_retry_fixture = $make_blob( $recovery_store, 'recover-retry', 2 );
$recovery_cancel_fixture = $make_blob( $recovery_store, 'recover-cancel', 2 );
$recovery_fail_fixture = $make_blob( $recovery_store, 'recover-fail', 1 );
$recovery_claim = $recovery_store->claim( array( 'schema_version' => 1, 'worker_fingerprint' => str_repeat( 'd', 64 ), 'kinds' => array( 'blob_cleanup' ), 'limit' => 3, 'lease_seconds' => 30 ) );
durable_job_store_assert( 'ok' === $recovery_claim['state'] && 3 === count( $recovery_claim['jobs'] ), 'Recovery fixtures must claim in internal-ID order.' );
$recovery_cancel_job = $recovery_claim['jobs'][1];
$recovery_cancel_request = $recovery_store->request_cancel( array( 'schema_version' => 1, 'job_id' => $recovery_cancel_job['job_envelope']['job_id'], 'expected_revision' => $recovery_cancel_job['job_envelope']['revision'] ), array( 'schema_version' => 1, 'reason_code' => 'cancelled' ) );
durable_job_store_assert( 'ok' === $recovery_cancel_request['state'] && 3 === $recovery_cancel_request['job_envelope']['revision'], 'Recovery cancellation fixture must retain a requested lease.' );
$recovery_late_store = new Free_Library_Durable_Job_Database_Store( $recovery_db, 'wp_', $registry, $schema_proof, null, static function (): string { return '2026-08-25 12:01:00'; } );
$recovery_result = $recovery_late_store->recover_expired_leases( array( 'schema_version' => 1, 'kinds' => array( 'blob_cleanup' ), 'limit' => 3 ) );
durable_job_store_assert( array( 'schema_version', 'state', 'retried', 'cancelled', 'failed', 'reason_code' ) === array_keys( $recovery_result ) && 'ok' === $recovery_result['state'] && 'accepted' === $recovery_result['reason_code'] && 1 === $recovery_result['retried'] && 1 === $recovery_result['cancelled'] && 1 === $recovery_result['failed'], 'Recovery must count exact retry, cancellation, and exhausted-failure outcomes.' );
$recovery_invalid_request_before = array( $recovery_db->queries, $recovery_db->writes );
$recovery_invalid_request = $recovery_late_store->recover_expired_leases( array( 'schema_version' => 1, 'limit' => 1 ) );
durable_job_store_assert( 'failed' === $recovery_invalid_request['state'] && 'invalid_request' === $recovery_invalid_request['reason_code'] && $recovery_invalid_request_before === array( $recovery_db->queries, $recovery_db->writes ), 'Recovery must reject a missing kinds list without I/O.' );
$recovery_empty_kinds = $recovery_late_store->recover_expired_leases( array( 'schema_version' => 1, 'kinds' => array(), 'limit' => 1 ) );
$recovery_unknown_kind = $recovery_late_store->recover_expired_leases( array( 'schema_version' => 1, 'kinds' => array( 'unknown_kind' ), 'limit' => 1 ) );
durable_job_store_assert( 'failed' === $recovery_empty_kinds['state'] && 'invalid_request' === $recovery_empty_kinds['reason_code'] && 'failed' === $recovery_unknown_kind['state'] && 'invalid_request' === $recovery_unknown_kind['reason_code'] && $recovery_invalid_request_before === array( $recovery_db->queries, $recovery_db->writes ), 'Recovery must reject empty or undeclared kinds without I/O.' );

$active_db = new Durable_Job_Store_Test_DB();
$active_store = new Free_Library_Durable_Job_Database_Store( $active_db, 'wp_', $registry, $schema_proof, static function (): string { return '44444444-4444-4444-8444-444444444444'; }, static function (): string { return '2026-08-25 12:01:00'; }, static function (): string { return str_repeat( 'e', 64 ); } );
$active_fixture = $make_blob( $active_store, 'active-recovery', 2 );
$active_claim = $active_store->claim( array( 'schema_version' => 1, 'worker_fingerprint' => str_repeat( 'f', 64 ), 'kinds' => array( 'blob_cleanup' ), 'limit' => 1, 'lease_seconds' => 30 ) );
$active_recovery = $active_store->recover_expired_leases( array( 'schema_version' => 1, 'kinds' => array( 'blob_cleanup' ), 'limit' => 1 ) );
durable_job_store_assert( 'ok' === $active_recovery['state'] && 'not_found' === $active_recovery['reason_code'] && 0 === $active_recovery['retried'] && 'leased' === $active_db->jobs[0]['state'], 'An active lease must not be recovered.' );
$boundary_recovery_store = new Free_Library_Durable_Job_Database_Store( $active_db, 'wp_', $registry, $schema_proof, null, static function (): string { return '2026-08-25 12:01:30'; } );
$boundary_recovery = $boundary_recovery_store->recover_expired_leases( array( 'schema_version' => 1, 'kinds' => array( 'blob_cleanup' ), 'limit' => 1 ) );
durable_job_store_assert( 1 === $boundary_recovery['retried'] && 'retry_wait' === $active_db->jobs[0]['state'], 'A lease expiring exactly at the server clock must be recoverable.' );

$bounded_db = new Durable_Job_Store_Test_DB();
$bounded_uuids = array( '55555555-5555-4555-8555-555555555555', '66666666-6666-4666-8666-666666666666', '77777777-7777-4777-8777-777777777777' );
$bounded_uuid_index = 0;
$bounded_store = new Free_Library_Durable_Job_Database_Store( $bounded_db, 'wp_', $registry, $schema_proof, static function () use ( &$bounded_uuids, &$bounded_uuid_index ): string { return $bounded_uuids[ $bounded_uuid_index++ ]; }, static function (): string { return '2026-08-25 12:00:00'; }, static function (): string { return str_repeat( 'f', 64 ); } );
$make_blob( $bounded_store, 'bounded-one', 2 ); $make_blob( $bounded_store, 'bounded-two', 2 ); $make_blob( $bounded_store, 'bounded-three', 2 );
$bounded_claim = $bounded_store->claim( array( 'schema_version' => 1, 'worker_fingerprint' => str_repeat( '1', 64 ), 'kinds' => array( 'blob_cleanup' ), 'limit' => 3, 'lease_seconds' => 30 ) );
$bounded_late_store = new Free_Library_Durable_Job_Database_Store( $bounded_db, 'wp_', $registry, $schema_proof, null, static function (): string { return '2026-08-25 12:01:00'; } );
$bounded_db->ignore_result_limit = true;
$oversize_recovery_writes = $bounded_db->writes;
$oversize_recovery = $bounded_late_store->recover_expired_leases( array( 'schema_version' => 1, 'kinds' => array( 'blob_cleanup' ), 'limit' => 2 ) );
durable_job_store_assert( 'unavailable' === $oversize_recovery['state'] && 'transient_failure' === $oversize_recovery['reason_code'] && $oversize_recovery_writes === $bounded_db->writes, 'A database port returning more than the requested recovery limit must fail before mutation.' );
$bounded_db->ignore_result_limit = false;
$bounded_recovery = $bounded_late_store->recover_expired_leases( array( 'schema_version' => 1, 'kinds' => array( 'blob_cleanup' ), 'limit' => 2 ) );
durable_job_store_assert( 2 === $bounded_recovery['retried'] && 'leased' === $bounded_db->jobs[2]['state'], 'Recovery must inspect only the requested internal-ID prefix and never scan the tail.' );

$partial_db = new Durable_Job_Store_Test_DB();
$partial_uuids = array( '88888888-8888-4888-8888-888888888888', '99999999-9999-4999-8999-999999999999' );
$partial_uuid_index = 0;
$partial_store = new Free_Library_Durable_Job_Database_Store( $partial_db, 'wp_', $registry, $schema_proof, static function () use ( &$partial_uuids, &$partial_uuid_index ): string { return $partial_uuids[ $partial_uuid_index++ ]; }, static function (): string { return '2026-08-25 12:00:00'; }, static function (): string { return str_repeat( '2', 64 ); } );
$partial_first = $make_blob( $partial_store, 'partial-first', 2 ); $partial_second = $make_blob( $partial_store, 'partial-second', 2 );
$partial_store->claim( array( 'schema_version' => 1, 'worker_fingerprint' => str_repeat( '3', 64 ), 'kinds' => array( 'blob_cleanup' ), 'limit' => 2, 'lease_seconds' => 30 ) );
$partial_db->force_malformed_read_job_uuid = $partial_second['job_envelope']['job_id'];
$partial_recovery_store = new Free_Library_Durable_Job_Database_Store( $partial_db, 'wp_', $registry, $schema_proof, null, static function (): string { return '2026-08-25 12:01:00'; } );
$partial_recovery = $partial_recovery_store->recover_expired_leases( array( 'schema_version' => 1, 'kinds' => array( 'blob_cleanup' ), 'limit' => 2 ) );
durable_job_store_assert( 'ok' === $partial_recovery['state'] && 'accepted' === $partial_recovery['reason_code'] && 1 === $partial_recovery['retried'] && 'retry_wait' === $partial_db->jobs[1]['state'], 'A later recovery readback anomaly must preserve earlier verified counts and leave the ambiguous row transitioned.' );

$drift_recovery_db = new Durable_Job_Store_Test_DB();
$drift_recovery_db->sources[] = array( 'id' => 12, 'source_uuid' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'configuration_generation' => 4 );
$drift_source_payload = durable_job_store_payload( $schema['job_contract']['payload_schemas']['source_observation'][1] );
$drift_source_identity = Free_Library_Source_Canonical_JSON::encode( array( 'kind' => 'source_observation', 'payload_schema_version' => 1, 'max_attempts' => 2, 'source_id' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'source_configuration_generation' => 4, 'payload' => $drift_source_payload ) );
$drift_recovery_store = new Free_Library_Durable_Job_Database_Store( $drift_recovery_db, 'wp_', $registry, $schema_proof, static function (): string { return 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'; }, static function (): string { return '2026-08-25 12:00:00'; }, static function (): string { return str_repeat( '4', 64 ); } );
$drift_recovery_job = $drift_recovery_store->enqueue( array( 'schema_version' => 1, 'kind' => 'source_observation', 'payload_schema_version' => 1, 'max_attempts' => 2, 'idempotency_fingerprint' => $drift_source_identity['fingerprint'], 'source_id' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'source_configuration_generation' => 4, 'payload' => $drift_source_payload ) );
$drift_recovery_claim = $drift_recovery_store->claim( array( 'schema_version' => 1, 'worker_fingerprint' => str_repeat( '5', 64 ), 'kinds' => array( 'source_observation' ), 'limit' => 1, 'lease_seconds' => 30 ) );
$drift_recovery_db->sources[0]['configuration_generation'] = 5;
$drift_recovery_late = new Free_Library_Durable_Job_Database_Store( $drift_recovery_db, 'wp_', $registry, $schema_proof, null, static function (): string { return '2026-08-25 12:01:00'; } );
$drift_recovery = $drift_recovery_late->recover_expired_leases( array( 'schema_version' => 1, 'kinds' => array( 'source_observation' ), 'limit' => 1 ) );
$drift_recovery_claim_again = $drift_recovery_late->claim( array( 'schema_version' => 1, 'worker_fingerprint' => str_repeat( '6', 64 ), 'kinds' => array( 'source_observation' ), 'limit' => 1, 'lease_seconds' => 30 ) );
durable_job_store_assert( 1 === $drift_recovery['retried'] && 'ok' === $drift_recovery_claim_again['state'] && 'not_found' === $drift_recovery_claim_again['reason_code'], 'Recovery must not quarantine source drift; the subsequent claim must own that stale-generation quarantine.' );

// Recovery selects only the requested claimable kinds, so an expired lease of
// an unregistered kind stays leased and does not block registered work.
$scoped_db = new Durable_Job_Store_Test_DB();
$scoped_db->sources[] = array( 'id' => 31, 'source_uuid' => '31313131-3131-4131-8131-313131313131', 'configuration_generation' => 2 );
$scoped_uuids = array( '32323232-3232-4232-8232-323232323232', '33333333-3333-4333-8333-333333333333' );
$scoped_uuid_index = 0;
$scoped_seed_store = new Free_Library_Durable_Job_Database_Store( $scoped_db, 'wp_', $registry, $schema_proof, static function () use ( &$scoped_uuids, &$scoped_uuid_index ): string { return $scoped_uuids[ $scoped_uuid_index++ ]; }, static function (): string { return '2026-08-25 12:00:00'; }, static function (): string { return str_repeat( '1', 64 ); } );
$make_blob( $scoped_seed_store, 'unregistered-kind', 2 );
$scoped_discovery_payload = durable_job_store_payload( $schema['job_contract']['payload_schemas']['source_discovery'][1] );
$scoped_discovery_identity = Free_Library_Source_Canonical_JSON::encode( array( 'kind' => 'source_discovery', 'payload_schema_version' => 1, 'max_attempts' => 2, 'source_id' => '31313131-3131-4131-8131-313131313131', 'source_configuration_generation' => 2, 'payload' => $scoped_discovery_payload ) );
$scoped_seed_store->enqueue( array( 'schema_version' => 1, 'kind' => 'source_discovery', 'payload_schema_version' => 1, 'max_attempts' => 2, 'idempotency_fingerprint' => $scoped_discovery_identity['fingerprint'], 'source_id' => '31313131-3131-4131-8131-313131313131', 'source_configuration_generation' => 2, 'payload' => $scoped_discovery_payload ) );
$scoped_claim_store = new Free_Library_Durable_Job_Database_Store( $scoped_db, 'wp_', $registry, $schema_proof, null, static function (): string { return '2026-08-25 12:00:10'; }, static function (): string { return str_repeat( '2', 64 ); } );
$scoped_claim = $scoped_claim_store->claim( array( 'schema_version' => 1, 'worker_fingerprint' => str_repeat( '3', 64 ), 'kinds' => array( 'blob_cleanup', 'source_discovery' ), 'limit' => 2, 'lease_seconds' => 30 ) );
durable_job_store_assert( 'ok' === $scoped_claim['state'] && 2 === count( $scoped_claim['jobs'] ), 'The mixed-kind recovery fixture must hold both expired leases.' );
$scoped_registry = new Free_Library_Durable_Job_Handler_Registry( array( new Durable_Job_Store_Test_Handler( 'source_discovery' ) ) );
$scoped_recovery_store = new Free_Library_Durable_Job_Database_Store( $scoped_db, 'wp_', $scoped_registry, $schema_proof, null, static function (): string { return '2026-08-25 12:01:00'; } );
$scoped_recovery = $scoped_recovery_store->recover_expired_leases( array( 'schema_version' => 1, 'kinds' => array( 'source_discovery' ), 'limit' => 25 ) );
$scoped_states = array_column( $scoped_db->jobs, 'state', 'job_kind' );
durable_job_store_assert( 'ok' === $scoped_recovery['state'] && 'accepted' === $scoped_recovery['reason_code'] && 1 === $scoped_recovery['retried'] && 'retry_wait' === $scoped_states['source_discovery'] && 'leased' === $scoped_states['blob_cleanup'] && false !== strpos( $scoped_db->last_select_sql, 'AND j.job_kind IN (%s)' ) && in_array( 'source_discovery', $scoped_db->last_select_args, true ), 'Recovery must skip unregistered kinds and not block registered expired leases.' );
$scoped_claim_after = $scoped_recovery_store->claim( array( 'schema_version' => 1, 'worker_fingerprint' => str_repeat( '4', 64 ), 'kinds' => array( 'source_discovery' ), 'limit' => 1, 'lease_seconds' => 30 ) );
durable_job_store_assert( 'ok' === $scoped_claim_after['state'] && 'accepted' === $scoped_claim_after['reason_code'] && 1 === count( $scoped_claim_after['jobs'] ), 'Claims of registered kinds must proceed after an unregistered kind stays leased.' );

$cancel_ack_invalid_before = array( $cancel_db->queries, $cancel_db->writes );
$cancel_ack_invalid = $cancel_store->acknowledge_cancel( array(), array() );
durable_job_store_assert( 'failed' === $cancel_ack_invalid['state'] && 'invalid_request' === $cancel_ack_invalid['reason_code'] && $cancel_ack_invalid_before === array( $cancel_db->queries, $cancel_db->writes ), 'Malformed cancellation acknowledgement must remain zero-I/O.' );

$store_source = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-durable-job-database-store.php' );
durable_job_store_assert( is_string( $store_source ) && false === strpos( $store_source, 'add_action' ) && false === strpos( $store_source, 'add_filter' ) && false === strpos( $store_source, 'register_rest_route' ) && false === strpos( $store_source, 'wp_remote_' ) && false === strpos( $store_source, 'file_get_contents' ) && false === strpos( $store_source, '->handle(' ), 'Store must remain transport-free and never execute handlers.' );

$v2_handler = new Durable_Job_Store_Test_Handler( 'blob_import', 2 );
$v2_registration = $registry->add( $v2_handler );
durable_job_store_assert( 'accepted' === $v2_registration['state'] && 2 === $v2_registration['schema_version'], 'The store fixture must register the explicitly declared blob-import v2 handler.' );
$v2_db = new Durable_Job_Store_Test_DB();
$v2_db->sources[] = array( 'id' => 1, 'source_uuid' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'configuration_generation' => 4 );
$v2_store = new Free_Library_Durable_Job_Database_Store( $v2_db, 'wp_', $registry, $schema_proof, static function (): string { return 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb'; }, static function (): string { return '2026-08-31 10:00:00'; } );
$v2_payload = array( 'schema_version' => 2, 'application_ref' => 'import_application_v1_11111111-1111-4111-8111-111111111111', 'expected_application_revision' => 1, 'application_actor_id' => 17 );
$v2_identity = Free_Library_Source_Canonical_JSON::encode( array( 'kind' => 'blob_import', 'payload_schema_version' => 2, 'max_attempts' => 3, 'source_id' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'source_configuration_generation' => 4, 'payload' => $v2_payload ) );
$v2_command = array( 'schema_version' => 1, 'kind' => 'blob_import', 'payload_schema_version' => 2, 'max_attempts' => 3, 'idempotency_fingerprint' => $v2_identity['fingerprint'], 'source_id' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'source_configuration_generation' => 4, 'payload' => $v2_payload );
$v2_result = $v2_store->enqueue( $v2_command );
durable_job_store_assert( 'ok' === $v2_result['state'] && 2 === $v2_result['job_envelope']['command']['payload_schema_version'] && $v2_payload === $v2_result['job_envelope']['command']['payload'], 'The store must enqueue and round-trip blob-import v2 with exact payload bytes.' );
durable_job_store_assert( null !== Free_Library_Durable_Job_Execution_Contract::normalize_job_envelope( $v2_result['job_envelope'], false ), 'The shared execution validator must accept the v2 store envelope.' );
$v2_replay_writes = $v2_db->writes;
$v2_replay = $v2_store->enqueue( $v2_command );
durable_job_store_assert( 'ok' === $v2_replay['state'] && $v2_replay['job_envelope']['job_id'] === $v2_result['job_envelope']['job_id'] && $v2_replay_writes === $v2_db->writes, 'Exact blob-import v2 replay must reuse the old row without a second write.' );
$v2_bad_version = $v2_command;
$v2_bad_version['payload_schema_version'] = 3;
$v2_bad_version_before = array( $v2_db->queries, $v2_db->writes );
$v2_bad_version_result = $v2_store->enqueue( $v2_bad_version );
durable_job_store_assert( 'failed' === $v2_bad_version_result['state'] && 'invalid_request' === $v2_bad_version_result['reason_code'] && $v2_bad_version_before === array( $v2_db->queries, $v2_db->writes ), 'An undeclared v2 job version must fail before store I/O.' );
$v2_bad_literal = $v2_command;
$v2_bad_literal['payload']['schema_version'] = 1;
$v2_bad_literal_before = array( $v2_db->queries, $v2_db->writes );
$v2_bad_literal_result = $v2_store->enqueue( $v2_bad_literal );
durable_job_store_assert( 'failed' === $v2_bad_literal_result['state'] && 'invalid_request' === $v2_bad_literal_result['reason_code'] && $v2_bad_literal_before === array( $v2_db->queries, $v2_db->writes ), 'Payload schema literal drift must fail before store I/O.' );
$v2_old_identity = Free_Library_Source_Canonical_JSON::encode( array( 'kind' => 'blob_import', 'payload_schema_version' => 1, 'max_attempts' => 3, 'source_id' => $v2_command['source_id'], 'source_configuration_generation' => $v2_command['source_configuration_generation'], 'payload' => array( 'schema_version' => 1, 'source_object_id' => 'object-1', 'expected_observation_revision' => 1, 'target_store_id' => 'store-1' ) ) );
durable_job_store_assert( $v2_old_identity['fingerprint'] !== $v2_identity['fingerprint'], 'V2 command identity must remain domain-separated from the preserved v1 identity.' );

// The bounded pending-work and status reads are ordered, read-only and use
// the declared job-kind vocabulary.
$read_db = new Durable_Job_Store_Test_DB();
$read_db->sources[] = array( 'id' => 21, 'source_uuid' => '12121212-1212-4121-8121-121212121212', 'configuration_generation' => 3 );
$read_uuids = array( '10101010-1010-4010-8010-101010101010', '20202020-2020-4020-8020-202020202020', '30303030-3030-4030-8030-303030303030', '40404040-4040-4040-8040-404040404040', '50505050-5050-4050-8050-505050505050' );
$read_uuid_index = 0;
$read_factory = static function () use ( &$read_uuids, &$read_uuid_index ): string { return $read_uuids[ $read_uuid_index++ ]; };
$read_blob = static function ( string $at, string $blob_id ) use ( $read_db, $registry, $schema_proof, $read_factory ): array {
	$store_x  = new Free_Library_Durable_Job_Database_Store( $read_db, 'wp_', $registry, $schema_proof, $read_factory, static function () use ( $at ): string { return $at; }, static function (): string { return hash( 'sha256', $blob_id ); } );
	$payload  = durable_job_store_payload( Free_Library_Source_Boundary_Contract::get_schema()['job_contract']['payload_schemas']['blob_cleanup'][1] );
	$payload['blob_id'] = $blob_id;
	$identity = Free_Library_Source_Canonical_JSON::encode( array( 'kind' => 'blob_cleanup', 'payload_schema_version' => 1, 'max_attempts' => 2, 'source_id' => null, 'source_configuration_generation' => null, 'payload' => $payload ) );
	return $store_x->enqueue( array( 'schema_version' => 1, 'kind' => 'blob_cleanup', 'payload_schema_version' => 1, 'max_attempts' => 2, 'idempotency_fingerprint' => $identity['fingerprint'], 'source_id' => null, 'source_configuration_generation' => null, 'payload' => $payload ) );
};
$read_observation_payload = durable_job_store_payload( $schema['job_contract']['payload_schemas']['source_observation'][1] );
$read_observation_identity  = Free_Library_Source_Canonical_JSON::encode( array( 'kind' => 'source_observation', 'payload_schema_version' => 1, 'max_attempts' => 2, 'source_id' => '12121212-1212-4121-8121-121212121212', 'source_configuration_generation' => 3, 'payload' => $read_observation_payload ) );
$read_observation_store = new Free_Library_Durable_Job_Database_Store( $read_db, 'wp_', $registry, $schema_proof, $read_factory, static function (): string { return '2026-08-25 12:04:00'; } );
$read_observation_store->enqueue( array( 'schema_version' => 1, 'kind' => 'source_observation', 'payload_schema_version' => 1, 'max_attempts' => 2, 'idempotency_fingerprint' => $read_observation_identity['fingerprint'], 'source_id' => '12121212-1212-4121-8121-121212121212', 'source_configuration_generation' => 3, 'payload' => $read_observation_payload ) );
$read_blob( '2026-08-25 12:10:00', 'read-a' );
$read_blob( '2026-08-25 12:02:00', 'read-b' );
$read_blob( '2026-08-25 12:05:00', 'read-c' );
$read_claim_store = new Free_Library_Durable_Job_Database_Store( $read_db, 'wp_', $registry, $schema_proof, $read_factory, static function (): string { return '2026-08-25 12:20:00'; }, static function (): string { return str_repeat( '7', 64 ); } );
$read_claim = $read_claim_store->claim( array( 'schema_version' => 1, 'worker_fingerprint' => str_repeat( '8', 64 ), 'kinds' => array( 'blob_cleanup' ), 'limit' => 1, 'lease_seconds' => 30 ) );
durable_job_store_assert( 'ok' === $read_claim['state'] && 'accepted' === $read_claim['reason_code'] && 1 === count( $read_claim['jobs'] ), 'Read fixture claim must lease one blob_cleanup job.' );
$read_declared_kinds = $schema['finite_values']['job_kinds'];
$read_before          = array( $read_db->queries, $read_db->writes );
$read_earliest        = $read_claim_store->earliest_pending( array( 'schema_version' => 1, 'kinds' => $read_declared_kinds ) );
durable_job_store_assert( 'ok' === $read_earliest['state'] && 'accepted' === $read_earliest['reason_code'] && '2026-08-25 12:02:00' === $read_earliest['available_at'], 'The pending read must return the earliest available_at among queued and retry_wait jobs of the requested kinds.' );
durable_job_store_assert( $read_before[1] === $read_db->writes && $read_db->queries > $read_before[0] && false !== strpos( $read_db->last_select_sql, 'ORDER BY available_at ASC, j.id ASC LIMIT %d' ) && false !== strpos( $read_db->last_select_sql, "j.state IN ('queued', 'retry_wait', 'leased')" ) && 1 === $read_db->last_select_args[ count( $read_db->last_select_args ) - 1 ], 'The pending read must be bounded by one row, ordered by pending time and write nothing.' );
$read_source_only = $read_claim_store->earliest_pending( array( 'schema_version' => 1, 'kinds' => array( 'source_observation' ) ) );
durable_job_store_assert( 'ok' === $read_source_only['state'] && '2026-08-25 12:04:00' === $read_source_only['available_at'], 'The pending read must filter by the requested kinds.' );
$read_kinds_of_source = static function ( $source_id ) use ( $read_claim_store ): array { return $read_claim_store->earliest_pending( array( 'schema_version' => 1, 'kinds' => array( 'source_observation' ), 'source_id' => $source_id ) ); };
durable_job_store_assert( '2026-08-25 12:04:00' === $read_kinds_of_source( '12121212-1212-4121-8121-121212121212' )['available_at'], 'The pending read must find a job of the named source.' );
durable_job_store_assert( 'ok' === $read_kinds_of_source( '34343434-3434-4343-8343-343434343434' )['state'] && null === $read_kinds_of_source( '34343434-3434-4343-8343-343434343434' )['available_at'], 'The pending read must not count the jobs of another source.' );
durable_job_store_assert( 'invalid_request' === $read_kinds_of_source( 'not-a-uuid' )['reason_code'], 'The pending read must refuse a malformed source id.' );
$leased_db  = new Durable_Job_Store_Test_DB();
$leased_store = new Free_Library_Durable_Job_Database_Store( $leased_db, 'wp_', $registry, $schema_proof, static function (): string { return '60606060-6060-4060-8060-606060606060'; }, static function (): string { return '2026-08-25 12:00:00'; }, static function (): string { return str_repeat( 'e', 64 ); } );
$leased_payload = durable_job_store_payload( $schema['job_contract']['payload_schemas']['blob_cleanup'][1] );
$leased_identity = Free_Library_Source_Canonical_JSON::encode( array( 'kind' => 'blob_cleanup', 'payload_schema_version' => 1, 'max_attempts' => 2, 'source_id' => null, 'source_configuration_generation' => null, 'payload' => $leased_payload ) );
$leased_store->enqueue( array( 'schema_version' => 1, 'kind' => 'blob_cleanup', 'payload_schema_version' => 1, 'max_attempts' => 2, 'idempotency_fingerprint' => $leased_identity['fingerprint'], 'source_id' => null, 'source_configuration_generation' => null, 'payload' => $leased_payload ) );
$leased_claim_store = new Free_Library_Durable_Job_Database_Store( $leased_db, 'wp_', $registry, $schema_proof, null, static function (): string { return '2026-08-25 12:05:00'; }, static function (): string { return str_repeat( 'f', 64 ); } );
$leased_claim = $leased_claim_store->claim( array( 'schema_version' => 1, 'worker_fingerprint' => str_repeat( '0', 64 ), 'kinds' => array( 'blob_cleanup' ), 'limit' => 1, 'lease_seconds' => 300 ) );
durable_job_store_assert( 'ok' === $leased_claim['state'] && '2026-08-25 12:10:00' === $leased_claim['jobs'][0]['job_envelope']['lease_expires_at'], 'The leased fixture must expose its exact lease expiry.' );
$leased_pending = $leased_claim_store->earliest_pending( array( 'schema_version' => 1, 'kinds' => array( 'blob_cleanup' ) ) );
durable_job_store_assert( 'ok' === $leased_pending['state'] && 'accepted' === $leased_pending['reason_code'] && '2026-08-25 12:10:00' === $leased_pending['available_at'], 'A leased job of a claimable kind must contribute its lease_expires_at to the pending read.' );
$read_none = $read_claim_store->earliest_pending( array( 'schema_version' => 1, 'kinds' => array( 'source_discovery' ) ) );
durable_job_store_assert( 'ok' === $read_none['state'] && 'not_found' === $read_none['reason_code'] && null === $read_none['available_at'], 'The pending read must report not_found and null when no requested kind has queued work.' );
$read_invalid_before = array( $read_db->queries, $read_db->writes );
$read_invalid_kind   = $read_claim_store->earliest_pending( array( 'schema_version' => 1, 'kinds' => array( 'unknown_kind' ) ) );
$read_invalid_dupes  = $read_claim_store->earliest_pending( array( 'schema_version' => 1, 'kinds' => array( 'blob_cleanup', 'blob_cleanup' ) ) );
$read_invalid_extra  = $read_claim_store->earliest_pending( array( 'schema_version' => 1, 'kinds' => array( 'blob_cleanup' ), 'limit' => 1 ) );
durable_job_store_assert( 'failed' === $read_invalid_kind['state'] && 'invalid_request' === $read_invalid_kind['reason_code'] && 'failed' === $read_invalid_dupes['state'] && 'failed' === $read_invalid_extra['state'] && $read_invalid_before === array( $read_db->queries, $read_db->writes ), 'Invalid pending-read requests must fail before database I/O.' );
$read_counts_before = array( $read_db->queries, $read_db->writes );
$read_counts        = $read_claim_store->counts_by_kind_and_state( array( 'schema_version' => 1 ) );
$expected_counts    = array(
	'source_observation' => array( 'queued' => 1 ),
	'blob_cleanup'       => array( 'queued' => 2, 'leased' => 1 ),
);
durable_job_store_assert( 'ok' === $read_counts['state'] && 'accepted' === $read_counts['reason_code'] && $expected_counts === $read_counts['counts'], 'Status counts must be grouped by kind and state in declared order.' );
durable_job_store_assert( $read_counts_before[1] === $read_db->writes && false !== strpos( $read_db->last_select_sql, 'GROUP BY j.job_kind, j.state' ) && false !== strpos( $read_db->last_select_sql, 'LIMIT %d' ) && count( $read_declared_kinds ) * count( $schema['finite_values']['job_states'] ) === $read_db->last_select_args[0], 'The status read must be one bounded aggregate query with no writes.' );
$read_counts_invalid = $read_claim_store->counts_by_kind_and_state( array( 'schema_version' => 1, 'limit' => 1 ) );
durable_job_store_assert( 'failed' === $read_counts_invalid['state'] && 'invalid_request' === $read_counts_invalid['reason_code'] && $read_counts_before[1] === $read_db->writes, 'The status read must validate its exact request shape.' );
$bad_schema_read = $bad_schema_store->earliest_pending( array( 'schema_version' => 1, 'kinds' => array( 'blob_cleanup' ) ) );
$bad_schema_status = $bad_schema_store->counts_by_kind_and_state( array( 'schema_version' => 1 ) );
durable_job_store_assert( 'unavailable' === $bad_schema_read['state'] && 'not_ready' === $bad_schema_read['reason_code'] && 'unavailable' === $bad_schema_status['state'] && 'not_ready' === $bad_schema_status['reason_code'], 'New store reads must retain the verified-v12 schema guard.' );

// The claim allowlist reads the declared job kinds, so all of them fit in one
// claim request and an undeclared kind fails closed.
$kind_db  = new Durable_Job_Store_Test_DB();
$kind_store = new Free_Library_Durable_Job_Database_Store( $kind_db, 'wp_', $registry, $schema_proof, null, static function (): string { return '2026-08-25 12:00:00'; }, static function (): string { return str_repeat( 'a', 64 ); } );
$kind_all  = $kind_store->claim( array( 'schema_version' => 1, 'worker_fingerprint' => str_repeat( 'a', 64 ), 'kinds' => $read_declared_kinds, 'limit' => 1, 'lease_seconds' => 300 ) );
$kind_bad  = $kind_store->claim( array( 'schema_version' => 1, 'worker_fingerprint' => str_repeat( 'a', 64 ), 'kinds' => array_merge( $read_declared_kinds, array( 'unknown_kind' ) ), 'limit' => 1, 'lease_seconds' => 300 ) );
$kind_dupe = $kind_store->claim( array( 'schema_version' => 1, 'worker_fingerprint' => str_repeat( 'a', 64 ), 'kinds' => array_merge( $read_declared_kinds, array( 'blob_cleanup' ) ), 'limit' => 1, 'lease_seconds' => 300 ) );
durable_job_store_assert( 'ok' === $kind_all['state'] && 'not_found' === $kind_all['reason_code'], 'A claim listing every declared kind must be accepted.' );
durable_job_store_assert( 'failed' === $kind_bad['state'] && 'invalid_request' === $kind_bad['reason_code'] && 'failed' === $kind_dupe['state'] && 'invalid_request' === $kind_dupe['reason_code'], 'Claims with an undeclared or repeated kind must fail closed.' );

fwrite( STDOUT, "durable job database store tests passed\n" );
