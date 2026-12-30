<?php
/**
 * What the scan tests of a source on another server share: the transients and the chain of jobs.
 *
 * @package FreeLibrary
 */

/**
 * Stop at the first failed statement; the reconciliation world calls this too.
 *
 * @param bool   $condition What must hold.
 * @param string $message   What it is.
 */
function model_assert( bool $condition, string $message ): void {
	connector_assert( $condition, $message );
}

defined( 'DAY_IN_SECONDS' ) || define( 'DAY_IN_SECONDS', 86400 );
$transients = array();
if ( ! function_exists( 'get_option' ) ) {
	/**
	 * An option, or its default.
	 *
	 * @param string $name     Its name.
	 * @param mixed  $fallback Default.
	 * @return mixed
	 */
	function get_option( string $name, mixed $fallback = false ) {
		return $GLOBALS['options'][ $name ] ?? $fallback;
	}
}
/**
 * A transient, or false.
 *
 * @param string $key Its name.
 * @return mixed
 */
function get_transient( string $key ) {
	return $GLOBALS['transients'][ $key ] ?? false;
}
/**
 * Keep a transient.
 *
 * @param string $key   Its name.
 * @param mixed  $value Its value.
 */
function set_transient( string $key, $value ): bool {
	$GLOBALS['transients'][ $key ] = $value;
	return true;
}

/** The chain of one source: a scan is started as the service starts it, then each job runs as the runner runs it. */
final class Source_Scan_Chain {
	public array $queue = array();
	/** Results of the jobs run since the last scan or go(), as `kind outcome`. */
	public array $ran   = array();
	public array $last  = array();
	private int $number = 0;
	public $time        = null;
	public $covers      = null;

	public function __construct( public Model_World $world, private object $opener, private Closure $opened, private object $registry ) {}

	public function start(): string {
		$traversal = ( $this->opened )()->enumerator( $this->world->scans )->traversal();
		$ref       = 'scan_v1_remote_' . str_pad( (string) ++$this->number, 6, '0', STR_PAD_LEFT );
		$created   = $this->world->scans->create_session(
			array(
				'schema_version'                  => 1,
				'scan_ref'                        => $ref,
				'source_uuid'                     => MODEL_SOURCE,
				'source_configuration_generation' => 1,
				'traversal_contract_version'      => $traversal['contract_version'],
				'traversal_policy_fingerprint'    => $traversal['policy_fingerprint'],
				'initial_cursor'                  => $traversal['initial_cursor'],
				'actor'                           => 7,
			)
		);
		connector_same( 'ok', $created['state'], 'A scan starts: ' . $created['reason_code'] );
		$this->queue = array( array( Free_Library_Source_Discovery_Job_Handler::build_command( MODEL_SOURCE, 1, $ref, null, null, 3 ), 1 ) );
		return $ref;
	}

	/** Run queued jobs until none is left or one asks to be tried again. */
	public function go(): string {
		$this->ran = array();
		$enqueue   = function ( array $command ): array {
			$this->queue[] = array( $command, 1 );
			return array(
				'state'       => 'ok',
				'reason_code' => 'accepted',
			);
		};
		$matcher   = new class() {
			public function match( array $works ): array {
				return array_fill( 0, count( $works ), array() );
			}
		};
		$proposals = new Free_Library_Source_Proposal_Store( $this->world->db, 'wp_', $this->world->verify, static fn(): string => '2030-01-01 00:00:00', static fn(): bool => true );
		for ( $steps = 0; $this->queue; ++$steps ) {
			connector_assert( $steps < 200, 'A chain of jobs ends.' );
			list( $command, $attempt ) = array_shift( $this->queue );
			$handler                   = match ( $command['kind'] ) {
				'source_discovery'      => new Free_Library_Source_Discovery_Job_Handler( $this->opener, $this->registry, $this->world->scans, $enqueue ),
				'source_analysis'       => new Free_Library_Source_Analysis_Job_Handler( $this->opener, $this->registry, $this->world->analyses, $enqueue, null, null, null, $this->covers ),
				'source_reconciliation' => new Free_Library_Source_Reconciliation_Job_Handler( $this->opener, $this->registry, $this->world->store, $this->world->scans, $this->world->links, $enqueue, $this->time ),
				'source_matching'       => new Free_Library_Source_Matching_Job_Handler( $this->registry, $proposals, $matcher, $enqueue ),
			};
			$this->last  = $handler->handle(
				array(
					'command'      => $command,
					'attempt'      => $attempt,
					'max_attempts' => $command['max_attempts'],
				)
			);
			$this->ran[] = $command['kind'] . ' ' . $this->last['outcome'];
			if ( 'retry' === $this->last['outcome'] && $attempt < $command['max_attempts'] ) {
				array_unshift( $this->queue, array( $command, $attempt + 1 ) );
				return 'retry';
			}
			if ( 'complete' !== $this->last['outcome'] ) {
				$this->queue = array();
				return $command['kind'] . ' ' . $this->last['outcome'];
			}
		}
		return 'done';
	}

	public function scan(): string {
		$ref               = $this->start();
		$this->world->scan = $ref;
		return $this->go();
	}
}
