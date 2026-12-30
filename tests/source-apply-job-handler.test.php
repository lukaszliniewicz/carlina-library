<?php
/**
 * Contract coverage for the source apply job handler.
 *
 * The store and the draft service are recording stand-ins.
 *
 * @package FreeLibrary
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-apply-job-handler.php';

function apply_handler_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

const APPLY_SOURCE = '11111111-1111-4111-8111-111111111111';

/** Works that wait, and what running each does. */
final class Apply_Test_World {
	/** Waiting reservation ids. */
	public array $waiting = array();
	/** Ids run, in order. */
	public array $ran = array();
	/** Outcome state by id; done by default. */
	public array $outcomes = array();
	/** Called after each work, to add more. */
	public ?Closure $after = null;
	public array $enqueued = array();
	/** Sources of which it was said that nothing is left to add. */
	public array $added = array();
	public float $now      = 100.0;
	public float $cost     = 0.0;
	public bool $unreadable = false;
	public int $composed    = 0;
	public int $generation  = 3;

	public function handler(): Free_Library_Source_Apply_Job_Handler {
		$world = $this;
		return new Free_Library_Source_Apply_Job_Handler(
			new class( $world ) {
				public function __construct( private Apply_Test_World $world ) {}
				public function read_configuration( array $request ): array {
					// A paused source: the job goes on all the same.
					return array( 'state' => 'ok', 'source' => array( 'enabled' => false, 'configuration_generation' => $this->world->generation ) );
				}
			},
			new class( $world ) {
				public function __construct( private Apply_Test_World $world ) {}
				public function pending( string $source, array $seen, int $limit ): ?array {
					apply_handler_assert( APPLY_SOURCE === $source, 'the works of the job\'s source are asked for' );
					if ( $this->world->unreadable ) {
						return null;
					}
					return array_map( static fn( int $id ): array => array( 'id' => $id, 'state' => 'reserved' ), array_slice( array_values( array_diff( $this->world->waiting, $seen ) ), 0, $limit ) );
				}
			},
			function () use ( $world ): object {
				++$world->composed;
				return new class( $world ) {
					public function __construct( private Apply_Test_World $world ) {}
					public function run( int $id ): array {
						$this->world->ran[] = $id;
						$this->world->now  += $this->world->cost;
						$state              = $this->world->outcomes[ $id ] ?? 'done';
						if ( ! in_array( $state, array( 'retry', 'unfinished' ), true ) ) {
							$this->world->waiting = array_values( array_diff( $this->world->waiting, array( $id ) ) );
						}
						if ( $this->world->after ) {
							( $this->world->after )( $id );
						}
						return array( 'state' => $state, 'reason' => 'retry' === $state ? 'item_busy' : 'accepted' );
					}
				};
			},
			function ( array $command ) use ( $world ): array {
				$world->enqueued[] = $command;
				return array( 'state' => 'ok', 'reason_code' => 'accepted' );
			},
			fn(): float => $world->now,
			null,
			null,
			function ( string $source ) use ( $world ): void {
				$world->added[] = $source;
			}
		);
	}

	public function handle( ?array $command = null ): array {
		$command ??= Free_Library_Source_Apply_Job_Handler::build_command( APPLY_SOURCE, $this->generation );
		return $this->handler()->handle( array( 'command' => $command ) );
	}
}

$command = Free_Library_Source_Apply_Job_Handler::build_command( APPLY_SOURCE, 3 );
apply_handler_assert( 'source_apply' === $command['kind'] && array( 'schema_version', 'run_id', 'batch_limit' ) === array_keys( $command['payload'] ), 'the command names its source and a run' );
apply_handler_assert( Free_Library_Source_Apply_Job_Handler::build_command( APPLY_SOURCE, 3 )['idempotency_fingerprint'] !== $command['idempotency_fingerprint'], 'no two commands are one job' );
apply_handler_assert( null === Free_Library_Source_Apply_Job_Handler::build_command( 'x', 3 ) && null === Free_Library_Source_Apply_Job_Handler::build_command( APPLY_SOURCE, 0 ), 'bad input makes no command' );

$world = new Apply_Test_World();
apply_handler_assert( 'complete' === $world->handle()['outcome'] && 0 === $world->composed, 'nothing waiting composes nothing' );
apply_handler_assert( array( APPLY_SOURCE ) === $world->added, 'and it is said that nothing is left to add' );

$world          = new Apply_Test_World();
$world->waiting = array( 1, 2 );
$world->after   = static function ( int $id ) use ( $world ): void {
	if ( 2 === $id ) {
		$world->waiting[] = 9;
		$world->after     = null;
	}
};
apply_handler_assert( 'complete' === $world->handle()['outcome'] && array( 1, 2, 9 ) === $world->ran, 'a work decided while the job ran is carried out before it ends' );

$world           = new Apply_Test_World();
$world->waiting  = array( 1, 2, 3 );
$world->outcomes = array( 2 => 'retry' );
$result          = $world->handle();
apply_handler_assert( 'complete' === $result['outcome'] && array( 1, 2, 3 ) === $world->ran && 1 === count( $world->enqueued ), 'after a slice that moved anything, the next one tries the failed work again' );

$world           = new Apply_Test_World();
$world->waiting  = array( 2 );
$world->outcomes = array( 2 => 'retry' );
apply_handler_assert( 'retry' === $world->handle()['outcome'] && array() === $world->enqueued && array() === $world->added, 'a slice in which nothing moved is tried again later, and nothing is said yet' );

$world           = new Apply_Test_World();
$world->waiting  = array( 2 );
$world->outcomes = array( 2 => 'unfinished' );
apply_handler_assert( 'complete' === $world->handle()['outcome'] && 1 === count( $world->enqueued ), 'a draft that waits for its cover moved, and is looked at again' );

$world          = new Apply_Test_World();
$world->waiting = array( 1, 2, 3 );
$world->cost    = 10.0;
apply_handler_assert( 'complete' === $world->handle()['outcome'] && array( 1, 2 ) === $world->ran && 1 === count( $world->enqueued ) && 3 === $world->enqueued[0]['source_configuration_generation'], 'a spent slice hands over to the next' );

$world             = new Apply_Test_World();
$world->unreadable = true;
apply_handler_assert( 'retry' === $world->handle()['outcome'], 'unreadable reservations are tried again' );
apply_handler_assert( 'fail' === $world->handler()->handle( array( 'command' => array( 'kind' => 'source_matching' ) ) )['outcome'], 'another kind is refused' );

echo "PASS: source apply job handler\n";
