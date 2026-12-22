<?php
/**
 * What the durable jobs over a server-folder source share.
 *
 * The jobs check their source the same way, work in slices under one budget
 * and answer the runner with the same result envelope. A class that uses this
 * declares SCHEMA_VERSION, RETRY_DELAY_SECONDS, SLICE_BUDGET_SECONDS,
 * DEFAULT_MEMORY_BYTES and FAILURE_FINGERPRINT_DOMAIN.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Source_Canonical_JSON', false ) ) {
	require_once __DIR__ . '/class-free-library-source-canonical-json.php';
}
if ( ! class_exists( 'Free_Library_Source_Roots_Reader', false ) ) {
	require_once __DIR__ . '/class-free-library-source-roots-reader.php';
}
if ( ! class_exists( 'Free_Library_Local_Mount_Allowlist', false ) ) {
	require_once __DIR__ . '/class-free-library-local-mount-allowlist.php';
}

/**
 * Ports, checks and results of a source job slice.
 */
trait Free_Library_Source_Job {
	/**
	 * Returns the roots reader for one slice; null for a job that reads no file.
	 *
	 * @var callable|null
	 */
	private $roots_reader;

	/**
	 * Protected source registry for source and configuration reads.
	 *
	 * @var object
	 */
	private $source_registry;

	/**
	 * Callable enqueueing one durable job command.
	 *
	 * @var callable
	 */
	private $enqueue;

	/**
	 * Monotonic-compatible clock returning Unix seconds as int or float.
	 *
	 * @var callable
	 */
	private $clock;

	/**
	 * Memory-usage port returning bytes.
	 *
	 * @var callable
	 */
	private $memory_usage;

	/**
	 * Memory budget in bytes.
	 *
	 * @var int
	 */
	private $memory_budget_bytes;

	/**
	 * Capture the ports and the slice budget.
	 *
	 * @param callable|null $roots_reader        Returns the roots reader. Called when a slice runs, since reading the roots touches the file system.
	 * @param object        $source_registry     Source registry exposing read_configuration().
	 * @param callable      $enqueue             Callable enqueueing one durable job command.
	 * @param callable|null $clock               Clock returning Unix seconds.
	 * @param callable|null $memory_usage        Memory-usage port returning bytes.
	 * @param int|null      $memory_budget_bytes Memory budget in bytes.
	 * @throws InvalidArgumentException When the registry or budget is invalid.
	 */
	private function set_job_ports( ?callable $roots_reader, object $source_registry, callable $enqueue, ?callable $clock, ?callable $memory_usage, ?int $memory_budget_bytes ): void {
		$memory_budget_bytes = null === $memory_budget_bytes ? self::DEFAULT_MEMORY_BYTES : $memory_budget_bytes;
		if ( ! method_exists( $source_registry, 'read_configuration' ) || $memory_budget_bytes < 1 ) {
			throw new InvalidArgumentException( 'Invalid source job dependency or memory budget.' );
		}
		$this->roots_reader        = $roots_reader;
		$this->source_registry     = $source_registry;
		$this->enqueue             = $enqueue;
		$this->clock               = null === $clock ? static function (): float {
			return microtime( true );
		} : $clock;
		$this->memory_usage        = null === $memory_usage ? static function (): int {
			return memory_get_usage( true );
		} : $memory_usage;
		$this->memory_budget_bytes = $memory_budget_bytes;
	}

	/**
	 * Build one canonical durable command with its fingerprint.
	 *
	 * @param string              $kind         Job kind.
	 * @param string              $source_id    Source UUID.
	 * @param int                 $generation   Current source generation.
	 * @param array<string,mixed> $payload      Validated payload.
	 * @param int                 $max_attempts Durable attempt ceiling.
	 * @return array<string,mixed>|null Command envelope or null when invalid.
	 */
	private static function command_envelope( string $kind, string $source_id, int $generation, array $payload, int $max_attempts ): ?array {
		if ( ! self::valid_uuid( $source_id ) || $generation < 1 || $max_attempts < 1 || $max_attempts > 10 ) {
			return null;
		}
		$encoded = Free_Library_Source_Canonical_JSON::encode(
			array(
				'kind'                            => $kind,
				'payload_schema_version'          => self::SCHEMA_VERSION,
				'max_attempts'                    => $max_attempts,
				'source_id'                       => $source_id,
				'source_configuration_generation' => $generation,
				'payload'                         => $payload,
			)
		);
		if ( 'accepted' !== ( $encoded['state'] ?? null ) || ! is_string( $encoded['fingerprint'] ?? null ) ) {
			return null;
		}
		return array(
			'schema_version'                  => 1,
			'kind'                            => $kind,
			'payload_schema_version'          => self::SCHEMA_VERSION,
			'max_attempts'                    => $max_attempts,
			'idempotency_fingerprint'         => $encoded['fingerprint'],
			'source_id'                       => $source_id,
			'source_configuration_generation' => $generation,
			'payload'                         => $payload,
		);
	}

	/**
	 * Check a claimed envelope, up to the fields of its payload.
	 *
	 * @param array<string,mixed> $job_envelope Claimed envelope.
	 * @param string              $kind         Expected job kind.
	 * @param array<int,string>   $payload_keys Exact payload keys, in order.
	 * @return array{source_id:string,source_configuration_generation:int,payload:array<string,mixed>,attempt:int,max_attempts:int}|null
	 */
	private static function open_envelope( array $job_envelope, string $kind, array $payload_keys ): ?array {
		if ( ! isset( $job_envelope['command'] ) || ! is_array( $job_envelope['command'] ) ) {
			return null;
		}
		$command = $job_envelope['command'];
		$keys    = array( 'schema_version', 'kind', 'payload_schema_version', 'max_attempts', 'idempotency_fingerprint', 'source_id', 'source_configuration_generation', 'payload' );
		if ( array_keys( $command ) !== $keys || 1 !== $command['schema_version'] || $kind !== $command['kind'] || self::SCHEMA_VERSION !== $command['payload_schema_version'] || ! self::valid_uuid( $command['source_id'] ) || ! is_int( $command['source_configuration_generation'] ) || $command['source_configuration_generation'] < 1 || ! is_array( $command['payload'] ) ) {
			return null;
		}
		$payload = $command['payload'];
		if ( array_keys( $payload ) !== $payload_keys || self::SCHEMA_VERSION !== $payload['schema_version'] || ( array_key_exists( 'scan_id', $payload ) && ! self::valid_scan_ref( $payload['scan_id'] ) ) || ! is_int( $payload['batch_limit'] ) || $payload['batch_limit'] < 1 || $payload['batch_limit'] > 100 ) {
			return null;
		}
		$attempt      = $job_envelope['attempt'] ?? 1;
		$max_attempts = $job_envelope['max_attempts'] ?? ( is_int( $command['max_attempts'] ) ? $command['max_attempts'] : 5 );
		if ( ! is_int( $attempt ) || $attempt < 1 || ! is_int( $max_attempts ) || $max_attempts < 1 || $max_attempts > 10 ) {
			return null;
		}
		return array(
			'source_id'                       => $command['source_id'],
			'source_configuration_generation' => $command['source_configuration_generation'],
			'payload'                         => $payload,
			'attempt'                         => $attempt,
			'max_attempts'                    => $max_attempts,
		);
	}

	/**
	 * Read a source that a job may still work for: present, enabled and on the job's generation.
	 *
	 * @param string $source_uuid Expected source UUID.
	 * @param int    $generation  Expected source generation.
	 * @return array{source:array<array-key,mixed>,configuration:array<array-key,mixed>}|array{refusal:string}|array{retry:string}
	 *         The source, a lasting reason against it, or a passing one.
	 */
	private function read_source( string $source_uuid, int $generation ): array {
		try {
			$result = $this->source_registry->read_configuration(
				array(
					'schema_version' => 1,
					'source_id'      => $source_uuid,
				)
			);
		} catch ( Throwable $exception ) {
			return array( 'retry' => 'source_read_failed' );
		}
		if ( ! is_array( $result ) ) {
			return array( 'retry' => 'source_read_failed' );
		}
		if ( 'ok' !== ( $result['state'] ?? null ) || 'accepted' !== ( $result['reason_code'] ?? null ) || ! isset( $result['source'], $result['configuration'] ) || ! is_array( $result['source'] ) || ! is_array( $result['configuration'] ) ) {
			$reason = is_string( $result['reason_code'] ?? null ) ? $result['reason_code'] : 'transient_failure';
			if ( in_array( $reason, array( 'source_not_found', 'invalid_command', 'malformed_state' ), true ) ) {
				return array( 'refusal' => $reason );
			}
			return array( 'retry' => 'source_read_failed' );
		}
		$source = $result['source'];
		if ( true !== ( $source['enabled'] ?? null ) ) {
			return array( 'refusal' => 'source_disabled' );
		}
		if ( ( $source['configuration_generation'] ?? null ) !== $generation ) {
			return array( 'refusal' => 'stale_generation' );
		}
		return array(
			'source'        => $source,
			'configuration' => $result['configuration'],
		);
	}

	/**
	 * Resolve the source, its configuration and its accepted root.
	 *
	 * @param string $source_uuid Expected source UUID.
	 * @param int    $generation  Expected source generation.
	 * @return array{allowlist:Free_Library_Local_Mount_Allowlist,label:string,mount_alias:string,folder:string|null}|array{refusal:string}|array{retry:string}
	 *         The context, a lasting reason against the source, or a passing one.
	 */
	private function resolve_source( string $source_uuid, int $generation ): array {
		$read = $this->read_source( $source_uuid, $generation );
		if ( ! isset( $read['source'] ) ) {
			return $read;
		}
		$source = $read['source'];
		if ( 'local_mount' !== ( $source['source_type'] ?? null ) ) {
			return array( 'refusal' => 'unsupported_source_type' );
		}
		$configuration = $read['configuration'];
		$config_keys   = array_keys( $configuration );
		sort( $config_keys, SORT_STRING );
		$whole_root = array( 'mount_alias' );
		$folder     = array( 'folder', 'mount_alias' );
		if ( ( $whole_root !== $config_keys && $folder !== $config_keys ) || ! Free_Library_Source_Roots_Reader::valid_alias( $configuration['mount_alias'] ?? null ) ) {
			return array( 'refusal' => 'invalid_configuration' );
		}
		$mount_alias = $configuration['mount_alias'];
		$folder_path = null;
		if ( $folder === $config_keys ) {
			if ( ! Free_Library_Local_Mount_Allowlist::valid_locator( $configuration['folder'] ?? null ) ) {
				return array( 'refusal' => 'invalid_configuration' );
			}
			$folder_path = $configuration['folder'];
		}
		try {
			$roots     = call_user_func( $this->roots_reader );
			$accepted  = $roots->accepted_roots();
			$allowlist = new Free_Library_Local_Mount_Allowlist( $accepted );
		} catch ( Throwable $exception ) {
			return array( 'retry' => 'source_roots_unavailable' );
		}
		if ( ! isset( $accepted[ $mount_alias ] ) ) {
			if ( array() === $accepted ) {
				return array( 'refusal' => 'source_roots_unavailable' );
			}
			foreach ( $roots->refused_roots() as $refused ) {
				if ( $mount_alias === $refused['alias'] ) {
					return array( 'refusal' => 'root_refused' );
				}
			}
			return array( 'refusal' => 'root_not_configured' );
		}
		return array(
			'allowlist'   => $allowlist,
			'label'       => (string) ( $source['label'] ?? '' ),
			'mount_alias' => $mount_alias,
			'folder'      => $folder_path,
		);
	}

	/**
	 * Check whether the slice time or memory budget is spent.
	 *
	 * @param float $started_at Start timestamp in seconds.
	 * @return bool
	 */
	private function budget_spent( float $started_at ): bool {
		$now = $this->now_seconds();
		if ( null !== $now && $now - $started_at >= self::SLICE_BUDGET_SECONDS ) {
			return true;
		}
		try {
			$memory = call_user_func( $this->memory_usage );
		} catch ( Throwable $exception ) {
			return true;
		}
		return is_int( $memory ) && $memory >= $this->memory_budget_bytes;
	}

	/**
	 * Read the injected Unix-seconds clock.
	 *
	 * @return float|null
	 */
	private function now_seconds(): ?float {
		try {
			$value = call_user_func( $this->clock );
		} catch ( Throwable $exception ) {
			return null;
		}
		return is_int( $value ) || is_float( $value ) ? (float) $value : null;
	}

	/**
	 * Build one complete handler result.
	 *
	 * @return array<string,mixed>
	 */
	private function complete_result(): array {
		return $this->result( 'complete', 'accepted' );
	}

	/**
	 * Build one retry handler result with a bounded delay.
	 *
	 * @param string $reason Finite retry reason token.
	 * @return array<string,mixed>
	 */
	private function retry_result( string $reason ): array {
		return $this->result( 'retry', 'transient_failure', array(), null, null, self::RETRY_DELAY_SECONDS, self::failure_fingerprint( $reason ) );
	}

	/**
	 * Build one terminal failure handler result.
	 *
	 * @param string $reason Finite failure reason token.
	 * @return array<string,mixed>
	 */
	private function fail_result( string $reason ): array {
		return $this->result( 'fail', 'permanent_failure', array(), null, null, null, self::failure_fingerprint( $reason ) );
	}

	/**
	 * Build one exact handler result envelope.
	 *
	 * @param string            $outcome Outcome.
	 * @param string            $reason_code Finite outcome reason.
	 * @param array<string,int> $counts Progress counters.
	 * @param string|null       $cursor_id Cursor identifier.
	 * @param string|null       $cursor_fingerprint Cursor fingerprint.
	 * @param int|null          $retry_delay_seconds Retry delay.
	 * @param string|null       $error_fingerprint Error fingerprint.
	 * @return array<string,mixed>
	 */
	private function result( string $outcome, string $reason_code, array $counts = array(), ?string $cursor_id = null, ?string $cursor_fingerprint = null, ?int $retry_delay_seconds = null, ?string $error_fingerprint = null ): array {
		return array(
			'schema_version'      => 1,
			'outcome'             => $outcome,
			'reason_code'         => $reason_code,
			'counts'              => $counts,
			'cursor_id'           => $cursor_id,
			'cursor_fingerprint'  => $cursor_fingerprint,
			'retry_delay_seconds' => $retry_delay_seconds,
			'error_fingerprint'   => $error_fingerprint,
		);
	}

	/**
	 * Build one finite failure fingerprint.
	 *
	 * @param string $reason Reason token.
	 * @return string
	 */
	private static function failure_fingerprint( string $reason ): string {
		$token = 1 === preg_match( '/^[a-z0-9_]{1,64}$/D', $reason ) ? $reason : 'unknown';
		return hash( 'sha256', self::FAILURE_FINGERPRINT_DOMAIN . '|' . $token );
	}

	/**
	 * Validate a lowercase RFC-4122 UUID.
	 *
	 * @param mixed $value Candidate UUID.
	 * @return bool
	 */
	private static function valid_uuid( $value ): bool {
		return is_string( $value ) && strtolower( $value ) === $value && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value );
	}

	/**
	 * Validate a bounded scan reference.
	 *
	 * @param mixed $value Candidate scan reference.
	 * @return bool
	 */
	private static function valid_scan_ref( $value ): bool {
		return is_string( $value ) && strlen( $value ) <= 191 && 1 === preg_match( '/^scan_v1_[A-Za-z0-9_-]{8,183}$/D', $value );
	}
}
