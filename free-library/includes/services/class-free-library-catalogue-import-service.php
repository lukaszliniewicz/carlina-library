<?php
/**
 * The rules of importing a catalogue file: upload, look, import, discard and clean up.
 *
 * Like the source service, every method answers with a finite envelope: `state`
 * is `ok`, or `error` with a fixed `code`. Nothing here prints or exits.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Catalogue_Uploads', false ) ) {
	require_once __DIR__ . '/class-free-library-catalogue-uploads.php';
}
if ( ! class_exists( 'Free_Library_Catalogue_Configuration_Handler', false ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-catalogue-configuration-handler.php';
}
if ( ! class_exists( 'Free_Library_Source_Registry', false ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-source-registry.php';
}
if ( ! class_exists( 'Free_Library_Source_Composition', false ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-source-composition.php';
}

/**
 * Turn an uploaded file into a source and its proposals.
 */
final class Free_Library_Catalogue_Import_Service {
	const SOURCE_TYPE = Free_Library_Catalogue_Configuration_Handler::SOURCE_TYPE;

	/**
	 * Ports by name. A missing one is composed on first use.
	 *
	 * @var array<string,mixed>
	 */
	private $ports;

	/**
	 * Capture optional precomposed ports.
	 *
	 * Keys: uploads, source_registry, import_store, job_store (objects); may,
	 * lock, wake (callables), as the source service takes them.
	 *
	 * @param array<string,mixed> $ports Ports.
	 */
	public function __construct( array $ports = array() ) {
		$this->ports = array_filter(
			$ports,
			static function ( $port ): bool {
				return null !== $port;
			}
		);
	}

	/**
	 * Take an uploaded file and say what the Library makes of it.
	 *
	 * @param int   $actor Acting user.
	 * @param mixed $file  One entry of $_FILES.
	 * @return array<string,mixed> `reading`.
	 */
	public function upload( int $actor, $file ): array {
		if ( ! $this->may( $actor ) ) {
			return self::error( 'forbidden' );
		}
		$accepted = $this->uploads()->accept( $file, $actor );
		if ( 'ok' !== $accepted['state'] ) {
			return $accepted;
		}
		$result = $this->reading( $actor, $accepted['upload'], array() );
		// A file that cannot be read at all is not kept.
		if ( 'ok' !== $result['state'] ) {
			$this->uploads()->delete( $accepted['upload'] );
		}
		return $result;
	}

	/**
	 * Read a waiting file with some choices.
	 *
	 * @param int                 $actor   Acting user.
	 * @param string              $upload  Upload.
	 * @param array<string,mixed> $choices Choices of Free_Library_Catalogue_File.
	 * @return array<string,mixed> `reading`.
	 */
	public function reading( int $actor, string $upload, array $choices ): array {
		if ( ! $this->may( $actor ) ) {
			return self::error( 'forbidden' );
		}
		$meta  = $this->uploads()->mine( $upload, $actor );
		$bytes = null === $meta ? null : $this->uploads()->bytes( $upload );
		if ( null === $bytes ) {
			return self::error( 'upload_gone' );
		}
		$this->uploads()->keep( $upload );
		$read = self::look( $bytes, $choices );
		if ( 'ok' !== $read['state'] ) {
			return $read;
		}
		$others = $this->imports();
		if ( null === $others ) {
			return self::error( 'list_unreadable' );
		}
		$before = null;
		foreach ( $others as $other ) {
			// The list is oldest first, so the last one that matches is the newest.
			if ( $other['configuration']['sha256'] === $meta['sha256'] ) {
				$before = array(
					'source_id' => $other['source_id'],
					'label'     => $other['label'],
					'added_at'  => $other['added_at'],
				);
			}
		}
		return array(
			'state'   => 'ok',
			'reading' => array(
				'upload'     => $upload,
				'name'       => $meta['name'],
				'size_bytes' => $meta['size'],
				'before'     => $before,
				'format'     => $read['format'],
				'encoding'   => $read['encoding'],
				'layout'     => $read['layout'],
				'records'    => $read['records'],
				'left_out'   => $read['left_out'],
				'examples'   => $read['examples'],
			),
		);
	}

	/**
	 * Delete a waiting file. One that is gone, or that a source was made of, is left as it is.
	 *
	 * @param int    $actor  Acting user.
	 * @param string $upload Upload.
	 * @return array<string,mixed>
	 */
	public function delete_upload( int $actor, string $upload ): array {
		if ( ! $this->may( $actor ) ) {
			return self::error( 'forbidden' );
		}
		return $this->locked(
			function () use ( $actor, $upload ): array {
				if ( null === $this->uploads()->mine( $upload, $actor ) ) {
					return array( 'state' => 'ok' );
				}
				$imports = $this->imports();
				if ( null === $imports ) {
					return self::error( 'list_unreadable' );
				}
				// The sources say whose file it is; the note of one that was imported may not have been written.
				if ( ! in_array( $upload, array_column( array_column( $imports, 'configuration' ), 'file' ), true ) ) {
					$this->uploads()->delete( $upload );
				}
				return array( 'state' => 'ok' );
			}
		);
	}

	/**
	 * Make the source of a waiting file and have it read in the background.
	 *
	 * Asked twice for the same upload, it answers with the source it made.
	 *
	 * @param int                 $actor   Acting user.
	 * @param string              $upload  Upload.
	 * @param string              $label   Display label.
	 * @param array<string,mixed> $choices The choices as the last reading had them: all four for a CSV file, the encoding for others.
	 * @return array<string,mixed> `source_id`.
	 */
	public function create( int $actor, string $upload, string $label, array $choices ): array {
		if ( '' === trim( $label ) || trim( $label ) !== $label || ! isset( $choices['encoding'] ) || ! Free_Library_Catalogue_File::valid_choices( $choices ) ) {
			return self::error( 'invalid_request' );
		}
		if ( ! $this->may( $actor ) ) {
			return self::error( 'forbidden' );
		}
		return $this->locked(
			function () use ( $actor, $upload, $label, $choices ): array {
				$imports = $this->imports();
				if ( null === $imports ) {
					return self::error( 'list_unreadable' );
				}
				foreach ( $imports as $import ) {
					if ( $import['configuration']['file'] === $upload ) {
						return array(
							'state'     => 'ok',
							'source_id' => $import['source_id'],
						);
					}
				}
				$note  = $this->uploads()->mine( $upload, $actor );
				$bytes = null === $note ? null : $this->uploads()->bytes( $upload );
				if ( null === $note || null === $bytes ) {
					return self::error( 'upload_gone' );
				}
				return $this->register( $actor, $upload, $note, $label, $bytes, $choices );
			}
		);
	}

	/**
	 * Delete an import of which no work was added: its proposals, its source and its file.
	 *
	 * @param int    $actor     Acting user.
	 * @param string $source_id Source uuid.
	 * @return array<string,mixed>
	 */
	public function discard( int $actor, string $source_id ): array {
		if ( ! $this->may( $actor ) ) {
			return self::error( 'forbidden' );
		}
		return $this->locked(
			function () use ( $source_id ): array {
				$read = $this->configuration( $source_id );
				if ( 'ok' !== $read['state'] ) {
					return $read;
				}
				$result = $this->import_store()->discard( $source_id );
				if ( 'ok' !== $result['state'] ) {
					return self::error( 'has_works' === $result['state'] ? 'has_works' : ( 'gone' === $result['state'] ? 'not_found' : 'update_failed' ) );
				}
				$this->uploads()->delete( (string) ( $read['configuration']['file'] ?? '' ) );
				return array( 'state' => 'ok' );
			}
		);
	}

	/**
	 * Go on with an import that stopped. Nothing happens when it is read, or a job is at it.
	 *
	 * @param string              $source_id     Source uuid.
	 * @param int                 $generation    Its configuration generation.
	 * @param array<string,mixed> $configuration Its configuration.
	 * @return array<string,mixed>
	 */
	public function go_on( string $source_id, int $generation, array $configuration ): array {
		if ( ! Free_Library_Catalogue_Configuration_Handler::valid( $configuration ) ) {
			return self::error( 'invalid_configuration' );
		}
		$read = $this->import_store()->read_count( $source_id );
		if ( null === $read ) {
			return self::error( 'proposals_unreadable' );
		}
		if ( $read >= $configuration['records'] ) {
			return array( 'state' => 'ok' );
		}
		if ( null === $this->uploads()->bytes( $configuration['file'] ) ) {
			return self::error( 'upload_gone' );
		}
		$at_it = $this->has_job( $source_id );
		if ( null === $at_it ) {
			return self::error( 'jobs_unreadable' );
		}
		if ( $at_it ) {
			return array( 'state' => 'ok' );
		}
		$this->uploads()->keep( $configuration['file'] );
		return $this->queue( $source_id, $generation );
	}

	/**
	 * Whether a job is reading an import, or waits to.
	 *
	 * @param string $source_id Source uuid.
	 * @return bool|null Null when the jobs cannot be read.
	 */
	private function has_job( string $source_id ): ?bool {
		try {
			$job_store = $this->job_store();
			$pending   = null === $job_store ? null : $job_store->earliest_pending(
				array(
					'schema_version' => 1,
					'kinds'          => array( 'source_import' ),
					'source_id'      => $source_id,
				)
			);
		} catch ( Throwable $exception ) {
			return null;
		}
		return 'ok' === ( $pending['state'] ?? null ) ? null !== $pending['available_at'] : null;
	}

	/**
	 * Delete the files nobody went on with for a day, stopped imports included, and those whose import has finished or is gone.
	 *
	 * Nothing is deleted when the imports cannot all be read.
	 */
	public function sweep(): void {
		// Under the lock, so that no source is made of a file while it is deleted.
		$this->locked(
			function (): array {
				$waiting = $this->uploads()->waiting();
				$imports = $waiting ? $this->imports() : null;
				if ( null === $imports ) {
					return array( 'state' => 'ok' );
				}
				$held = array();
				foreach ( $imports as $import ) {
					$held[ $import['configuration']['file'] ] = $import;
				}
				foreach ( $waiting as $upload => $written ) {
					$import = $held[ $upload ] ?? null;
					$done   = null === $import;
					if ( null !== $import ) {
						$read = $this->import_store()->read_count( $import['source_id'] );
						if ( null !== $read && $read >= $import['configuration']['records'] ) {
							$this->uploads()->delete( $upload );
							continue;
						}
						$done = false === $this->has_job( $import['source_id'] );
					}
					if ( $done && $written < time() - Free_Library_Catalogue_Uploads::KEEP_SECONDS ) {
						$this->uploads()->delete( $upload );
					}
				}
				return array( 'state' => 'ok' );
			}
		);
	}

	/**
	 * Read a file, telling a failure of this server from a bad file.
	 *
	 * @param string              $bytes   Content.
	 * @param array<string,mixed> $choices Choices.
	 * @return array<string,mixed>
	 */
	private static function look( string $bytes, array $choices ): array {
		try {
			return Free_Library_Catalogue_File::reading( $bytes, $choices );
		} catch ( RuntimeException $exception ) {
			return self::error( 'file_unreadable' );
		}
	}

	/**
	 * Write the source of an upload and queue its first slice.
	 *
	 * @param int                 $actor   Acting user.
	 * @param string              $upload  Upload.
	 * @param array<string,mixed> $note    Its note.
	 * @param string              $label   Display label.
	 * @param string              $bytes   Content.
	 * @param array<string,mixed> $choices Choices.
	 * @return array<string,mixed> `source_id`.
	 */
	private function register( int $actor, string $upload, array $note, string $label, string $bytes, array $choices ): array {
		$read = self::look( $bytes, $choices );
		if ( 'ok' !== $read['state'] ) {
			return $read;
		}
		$layout = null;
		if ( null !== $read['layout'] ) {
			$layout = array(
				'delimiter'   => $read['layout']['delimiter'],
				'has_heading' => $read['layout']['has_heading'],
				'fields'      => array_column( $read['layout']['columns'], 'field' ),
			);
			// What is imported is what was seen.
			foreach ( $layout as $choice => $value ) {
				if ( ( $choices[ $choice ] ?? null ) !== $value ) {
					return self::error( 'invalid_request' );
				}
			}
		}
		if ( 0 === $read['records'] ) {
			return self::error( 'no_works' );
		}
		$configuration = array(
			'file'       => $upload,
			'name'       => $note['name'],
			'size_bytes' => $note['size'],
			'sha256'     => $note['sha256'],
			'format'     => $read['format'],
			'encoding'   => $read['encoding'],
			'layout'     => $layout,
			'records'    => $read['records'],
			'left_out'   => $read['left_out'],
		);
		try {
			$created = $this->source_registry()->create(
				array(
					'schema_version' => 1,
					'actor'          => $actor,
					'source_type'    => self::SOURCE_TYPE,
					'label'          => $label,
					'enabled'        => true,
					'configuration'  => $configuration,
					'credential'     => null,
				)
			);
		} catch ( Throwable $exception ) {
			$created = null;
		}
		if ( ! is_array( $created ) || 'ok' !== ( $created['state'] ?? null ) || ! is_string( $created['source']['source_id'] ?? null ) ) {
			return array(
				'state'  => 'error',
				'code'   => 'create_failed',
				'reason' => is_string( $created['reason_code'] ?? null ) ? $created['reason_code'] : 'unavailable',
			);
		}
		$source_id = $created['source']['source_id'];
		$this->uploads()->taken( $upload, $source_id );
		// Without a job the screen shows the import as stopped, and it can be taken up again.
		$this->queue( $source_id, (int) $created['source']['configuration_generation'] );
		return array(
			'state'     => 'ok',
			'source_id' => $source_id,
		);
	}

	/**
	 * Queue an import job and wake the runner.
	 *
	 * @param string $source_id  Source uuid.
	 * @param int    $generation Its configuration generation.
	 * @return array<string,mixed>
	 */
	private function queue( string $source_id, int $generation ): array {
		require_once dirname( __DIR__ ) . '/core/class-free-library-catalogue-import-job-handler.php';
		$job_store = $this->job_store();
		if ( null === $job_store ) {
			return self::error( 'job_store_unavailable' );
		}
		$command = Free_Library_Catalogue_Import_Job_Handler::build_command( $source_id, $generation );
		try {
			$enqueued = null === $command ? null : $job_store->enqueue( $command );
		} catch ( Throwable $exception ) {
			$enqueued = null;
		}
		if ( 'ok' !== ( $enqueued['state'] ?? null ) || 'accepted' !== ( $enqueued['reason_code'] ?? null ) ) {
			return array(
				'state'  => 'error',
				'code'   => 'enqueue_failed',
				'reason' => is_string( $enqueued['reason_code'] ?? null ) ? $enqueued['reason_code'] : 'unavailable',
			);
		}
		try {
			if ( isset( $this->ports['wake'] ) ) {
				call_user_func( $this->ports['wake'] );
			} else {
				require_once dirname( __DIR__ ) . '/core/class-free-library-durable-job-runner.php';
				Free_Library_Durable_Job_Runner::wake();
			}
		} catch ( Throwable $exception ) {
			// The queued slice remains available to the worker.
			return array( 'state' => 'ok' );
		}
		return array( 'state' => 'ok' );
	}

	/**
	 * The source and configuration of one catalogue file.
	 *
	 * @param string $source_id Source uuid.
	 * @return array<string,mixed> `source`, `configuration`; or `not_found`, `unsupported_type` or `source_unreadable`.
	 */
	private function configuration( string $source_id ): array {
		try {
			$read = $this->source_registry()->read_configuration(
				array(
					'schema_version' => 1,
					'source_id'      => $source_id,
				)
			);
		} catch ( Throwable $exception ) {
			$read = null;
		}
		if ( 'ok' !== ( $read['state'] ?? null ) ) {
			return self::error( in_array( $read['reason_code'] ?? null, array( 'source_not_found', 'invalid_command' ), true ) ? 'not_found' : 'source_unreadable' );
		}
		return self::SOURCE_TYPE === $read['source']['source_type'] ? array( 'state' => 'ok' ) + $read : self::error( 'unsupported_type' );
	}

	/**
	 * Every catalogue file that is a source, oldest first.
	 *
	 * @return list<array{source_id:string,label:string,added_at:string|null,configuration:array<string,mixed>}>|null
	 *         Null when they cannot all be read.
	 */
	private function imports(): ?array {
		try {
			$registry = $this->source_registry();
			$listed   = $registry->list_sources( array( 'schema_version' => 1 ) );
			// A full list may leave some out.
			if ( 'ok' !== ( $listed['state'] ?? null ) || count( $listed['sources'] ) >= Free_Library_Source_Registry::MAX_LIST_SOURCES ) {
				return null;
			}
			$imports = array();
			foreach ( $listed['sources'] as $source ) {
				if ( self::SOURCE_TYPE !== $source['source_type'] ) {
					continue;
				}
				$read = $registry->read_configuration(
					array(
						'schema_version' => 1,
						'source_id'      => $source['source_id'],
					)
				);
				if ( 'ok' !== ( $read['state'] ?? null ) || ! Free_Library_Catalogue_Configuration_Handler::valid( $read['configuration'] ) ) {
					return null;
				}
				$imports[] = array(
					'source_id'     => (string) $source['source_id'],
					'label'         => (string) $source['label'],
					'added_at'      => is_string( $read['created_at'] ?? null ) ? str_replace( ' ', 'T', $read['created_at'] ) . 'Z' : null,
					'configuration' => $read['configuration'],
				);
			}
			return $imports;
		} catch ( Throwable $exception ) {
			return null;
		}
	}

	/**
	 * Whether an account may upload and discard: the rule of adding a source.
	 *
	 * @param int $actor Account.
	 */
	private function may( int $actor ): bool {
		if ( $actor < 1 ) {
			return false;
		}
		if ( isset( $this->ports['may'] ) ) {
			return true === call_user_func( $this->ports['may'], $actor, true );
		}
		return free_library_user_can_manage_sources( $actor ) && user_can( $actor, 'manage_options' );
	}

	/**
	 * Run one check-then-write under the sources lock of this site.
	 *
	 * @param callable $work Work to run; it returns a result envelope.
	 * @return array<string,mixed>
	 */
	private function locked( callable $work ): array {
		if ( ! isset( $this->ports['lock'] ) && ! class_exists( 'Free_Library_Source_Service', false ) ) {
			require_once __DIR__ . '/class-free-library-source-service.php';
		}
		$release = call_user_func( $this->ports['lock'] ?? array( 'Free_Library_Source_Service', 'database_lock' ) );
		if ( ! is_callable( $release ) ) {
			return self::error( 'busy' );
		}
		try {
			return $work();
		} finally {
			call_user_func( $release );
		}
	}

	/** The store of the uploaded files. */
	private function uploads(): object {
		$this->ports['uploads'] ??= new Free_Library_Catalogue_Uploads();
		return $this->ports['uploads'];
	}

	/** The source registry. */
	private function source_registry(): object {
		$this->ports['source_registry'] ??= Free_Library_Source_Composition::source_registry();
		return $this->ports['source_registry'];
	}

	/** The store of the imported proposals. */
	private function import_store(): object {
		$this->ports['import_store'] ??= Free_Library_Source_Composition::import_store();
		return $this->ports['import_store'];
	}

	/** The durable job store. */
	private function job_store(): ?object {
		if ( ! isset( $this->ports['job_store'] ) ) {
			require_once dirname( __DIR__ ) . '/core/class-free-library-durable-job-runner-trigger.php';
			$this->ports['job_store'] = Free_Library_Durable_Job_Runner_Trigger::compose_store();
		}
		return $this->ports['job_store'];
	}

	/**
	 * A refusal.
	 *
	 * @param string $code Fixed code.
	 * @return array{state:'error',code:string}
	 */
	private static function error( string $code ): array {
		return array(
			'state' => 'error',
			'code'  => $code,
		);
	}
}
