<?php
/**
 * What is remembered of the runs that copy the files of a source.
 *
 * One record per source, only while there is something to say: a run goes on,
 * or the last one ended with files left. A source without a record has never
 * been copied, or the last run copied everything.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The records, in one option. Whoever writes holds the lock of the sources.
 *
 * @phpstan-type CopyRun array{run:string,since:int,actor:int,state:'copying'|'stopped',reason:string|null,tries:int,started:int}
 */
final class Free_Library_Source_Copy_Runs {
	const OPTION = 'free_library_source_copies';

	/**
	 * The record of a source.
	 *
	 * @param string $source_uuid Source uuid.
	 * @return array<string,mixed>|null
	 * @phpstan-return CopyRun|null
	 */
	public function get( string $source_uuid ): ?array {
		return $this->all()[ $source_uuid ] ?? null;
	}

	/**
	 * The record of a source as the database has it now.
	 *
	 * @param string $source_uuid Source uuid.
	 * @return array<string,mixed>|null
	 * @phpstan-return CopyRun|null
	 */
	public function now( string $source_uuid ): ?array {
		return $this->fresh()[ $source_uuid ] ?? null;
	}

	/**
	 * The source whose run has waited longest.
	 *
	 * @return array{string,array<string,mixed>}|null Source uuid and record.
	 * @phpstan-return array{string,CopyRun}|null
	 */
	public function next(): ?array {
		$running = array_filter( $this->fresh(), static fn( array $run ): bool => 'copying' === $run['state'] );
		uasort( $running, static fn( array $left, array $right ): int => $left['started'] <=> $right['started'] );
		$source = array_key_first( $running );
		return null === $source ? null : array( (string) $source, $running[ $source ] );
	}

	/**
	 * Note a run that begins, in place of the record before it.
	 *
	 * @param string $source_uuid Source uuid.
	 * @param int    $actor       Who started it; the job acts as this account.
	 * @param int    $since       Last link event before the run.
	 */
	public function start( string $source_uuid, int $actor, int $since ): void {
		$runs                 = $this->fresh();
		$runs[ $source_uuid ] = array(
			'run'     => bin2hex( random_bytes( 8 ) ),
			'since'   => $since,
			'actor'   => $actor,
			'state'   => 'copying',
			'reason'  => null,
			'tries'   => 0,
			'started' => time(),
		);
		$this->save( $runs );
	}

	/**
	 * Change the record of a run, unless another has taken its place.
	 *
	 * @param string              $source_uuid Source uuid.
	 * @param string              $run         Run the change is about.
	 * @param array<string,mixed> $changes     Fields to change.
	 */
	public function update( string $source_uuid, string $run, array $changes ): void {
		$runs = $this->fresh();
		if ( ( $runs[ $source_uuid ]['run'] ?? null ) === $run ) {
			$runs[ $source_uuid ] = array_merge( $runs[ $source_uuid ], $changes );
			$this->save( $runs );
		}
	}

	/**
	 * Drop the record of a source.
	 *
	 * @param string      $source_uuid Source uuid.
	 * @param string|null $run         Only when the record is still of this run.
	 */
	public function forget( string $source_uuid, ?string $run = null ): void {
		$runs = $this->fresh();
		if ( isset( $runs[ $source_uuid ] ) && ( null === $run || $runs[ $source_uuid ]['run'] === $run ) ) {
			unset( $runs[ $source_uuid ] );
			$this->save( $runs );
		}
	}

	/**
	 * The records as this process read them.
	 *
	 * @return array<string,array<string,mixed>>
	 * @phpstan-return array<string,CopyRun>
	 */
	private function all(): array {
		$runs = function_exists( 'get_option' ) ? get_option( self::OPTION, array() ) : array();
		return is_array( $runs ) ? $runs : array();
	}

	/**
	 * The records as the database has them now.
	 *
	 * @return array<string,array<string,mixed>>
	 * @phpstan-return array<string,CopyRun>
	 */
	private function fresh(): array {
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( self::OPTION, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}
		return $this->all();
	}

	/**
	 * Store the records.
	 *
	 * @param array<string,array<string,mixed>> $runs Records.
	 */
	private function save( array $runs ): void {
		update_option( self::OPTION, $runs, false );
	}
}
