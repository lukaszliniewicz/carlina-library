<?php
/**
 * Opens the files of one source.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

foreach (
	array(
		'Free_Library_Source_Roots_Reader'   => 'class-free-library-source-roots-reader.php',
		'Free_Library_Local_Mount_Allowlist' => 'class-free-library-local-mount-allowlist.php',
		'Free_Library_Local_Source_Files'    => 'class-free-library-local-source-files.php',
		'Free_Library_Remote_Source_Files'   => 'class-free-library-remote-source-files.php',
	) as $free_library_class => $free_library_file
) {
	if ( ! class_exists( $free_library_class, false ) ) {
		require_once __DIR__ . '/' . $free_library_file;
	}
}
unset( $free_library_class, $free_library_file );

/**
 * The one place that knows which kinds of source there are and what each needs
 * before its files can be asked for. It contacts no server.
 */
final class Free_Library_Source_Opener {
	/**
	 * Returns the roots reader.
	 *
	 * @var callable
	 */
	private $roots_reader;

	/**
	 * Gives the client of a source on another server, as Free_Library_Source_Composition::remote_client() does.
	 *
	 * @var callable
	 */
	private $remote_client;

	/**
	 * Takes a source UUID and how its server answered.
	 *
	 * @var callable|null
	 */
	private $note_answer;

	/**
	 * Store the ports; neither is called until a source is opened.
	 *
	 * @param callable      $roots_reader  Returns the roots reader.
	 * @param callable      $remote_client Takes a source UUID, configuration and type; returns `{client}`, `{refusal}` or `{retry}`.
	 * @param callable|null $note_answer   Takes a source UUID and an answer of a source on another server.
	 */
	public function __construct( callable $roots_reader, callable $remote_client, ?callable $note_answer = null ) {
		$this->roots_reader  = $roots_reader;
		$this->remote_client = $remote_client;
		$this->note_answer   = $note_answer;
	}

	/**
	 * Open one source.
	 *
	 * @param array<array-key,mixed> $source        Source as the registry describes it.
	 * @param array<array-key,mixed> $configuration Its configuration.
	 * @return array{files:Free_Library_Source_Files}|array{refusal:string}|array{retry:string}
	 *         The files, a lasting reason why there are none, or a passing one.
	 */
	public function open( array $source, array $configuration ): array {
		$uuid       = (string) ( $source['source_id'] ?? '' );
		$generation = (int) ( $source['configuration_generation'] ?? 0 );
		switch ( $source['source_type'] ?? null ) {
			case 'local_mount':
				return $this->server_folder( $uuid, $generation, $configuration );
			case 'webdav':
			case 's3':
			case 'gdrive':
				return $this->remote_folder( $source['source_type'], $uuid, $generation, $configuration );
			default:
				return array( 'refusal' => 'unsupported_source_type' );
		}
	}

	/**
	 * A folder on this server, below a root that the deployment accepts.
	 *
	 * @param string                 $uuid          Source UUID.
	 * @param int                    $generation    Source generation.
	 * @param array<array-key,mixed> $configuration Configuration.
	 * @return array{files:Free_Library_Source_Files}|array{refusal:string}|array{retry:string}
	 */
	private function server_folder( string $uuid, int $generation, array $configuration ): array {
		$config_keys = array_keys( $configuration );
		sort( $config_keys, SORT_STRING );
		$whole_root = array( 'mount_alias' );
		$in_folder  = array( 'folder', 'mount_alias' );
		if ( ( $whole_root !== $config_keys && $in_folder !== $config_keys ) || ! Free_Library_Source_Roots_Reader::valid_alias( $configuration['mount_alias'] ?? null ) ) {
			return array( 'refusal' => 'invalid_configuration' );
		}
		$alias  = $configuration['mount_alias'];
		$folder = null;
		if ( $in_folder === $config_keys ) {
			if ( ! Free_Library_Local_Mount_Allowlist::valid_locator( $configuration['folder'] ?? null ) ) {
				return array( 'refusal' => 'invalid_configuration' );
			}
			$folder = $configuration['folder'];
		}
		try {
			$roots     = call_user_func( $this->roots_reader );
			$accepted  = $roots->accepted_roots();
			$allowlist = new Free_Library_Local_Mount_Allowlist( $accepted );
		} catch ( Throwable $exception ) {
			return array( 'retry' => 'source_roots_unavailable' );
		}
		if ( ! isset( $accepted[ $alias ] ) ) {
			if ( array() === $accepted ) {
				return array( 'refusal' => 'source_roots_unavailable' );
			}
			foreach ( $roots->refused_roots() as $refused ) {
				if ( $alias === $refused['alias'] ) {
					return array( 'refusal' => 'root_refused' );
				}
			}
			return array( 'refusal' => 'root_not_configured' );
		}
		return array( 'files' => new Free_Library_Local_Source_Files( $allowlist, $alias, $folder, $uuid, $generation ) );
	}

	/**
	 * A folder on another server, in a bucket or in Google Drive.
	 *
	 * @param string                 $type          `webdav`, `s3` or `gdrive`.
	 * @param string                 $uuid          Source UUID.
	 * @param int                    $generation    Source generation.
	 * @param array<array-key,mixed> $configuration Configuration.
	 * @return array{files:Free_Library_Source_Files}|array{refusal:string}|array{retry:string}
	 */
	private function remote_folder( string $type, string $uuid, int $generation, array $configuration ): array {
		$made = call_user_func( $this->remote_client, $uuid, $configuration, $type );
		$note = $this->note_answer;
		if ( ! isset( $made['client'] ) ) {
			// The password is gone or its key has changed: only connecting again helps, so the screen has to know.
			if ( null !== $note && in_array( $made['refusal'] ?? null, array( 'credential_missing', 'key_unavailable' ), true ) ) {
				$note( $uuid, 'locked' );
			}
			return $made;
		}
		$report = null === $note ? null : static function ( string $answer ) use ( $note, $uuid ): void {
			$note( $uuid, $answer );
		};
		return array( 'files' => new Free_Library_Remote_Source_Files( $made['client'], $uuid, $generation, $configuration['folder'] ?? null, $report ) );
	}
}
