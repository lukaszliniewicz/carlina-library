<?php
/**
 * Selected transport for the reviewed YouTube conversion and its inverse.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Holds reviewed manifest bytes in memory and reports only finite outcomes. */
final class Free_Library_YouTube_Conversion_CLI {
	/**
	 * Execute one explicit operation with an exact private manifest and digest.
	 *
	 * ## OPTIONS
	 *
	 * <operation>
	 * : apply or restore.
	 *
	 * --manifest=<path>
	 * : Private manifest file path.
	 *
	 * --manifest-sha256=<sha256>
	 * : Expected SHA-256 digest of the exact manifest bytes.
	 *
	 * [--yes]
	 * : Required confirmation; omission is refused as not committed.
	 *
	 * ## EXAMPLES
	 *
	 *     wp --user=123 free-library youtube-conversion apply --manifest=/secure/private/youtube-plan.json --manifest-sha256=0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef --yes
	 *     wp --user=123 free-library youtube-conversion restore --manifest=/secure/private/youtube-plan.json --manifest-sha256=0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef --yes
	 *
	 * @param array<mixed>        $args Exactly one apply or restore operation.
	 * @param array<string,mixed> $assoc_args Manifest, exact file digest and yes.
	 * @return void
	 */
	public function __invoke( array $args, array $assoc_args ): void {
		$operation = count( $args ) === 1 && in_array( $args[0] ?? null, array( 'apply', 'restore' ), true ) ? $args[0] : null;
		$outcome   = 'not_committed';
		$summary   = null;
		$started   = false;
		try {
			if ( null !== $operation && self::keys( $assoc_args, array( 'manifest', 'manifest-sha256', 'yes' ) ) && true === $assoc_args['yes'] && is_string( $assoc_args['manifest'] ) && is_string( $assoc_args['manifest-sha256'] ) ) {
				require_once __DIR__ . '/services/class-free-library-private-maintenance-manifest-file.php';
				$manifest = Free_Library_Private_Maintenance_Manifest_File::read( $assoc_args['manifest'], $assoc_args['manifest-sha256'] );
				$actor    = get_current_user_id();
				if ( null !== $manifest && $actor > 0 ) {
					if ( ! class_exists( 'Free_Library_YouTube_Conversion_Command' ) ) {
						require_once __DIR__ . '/services/class-free-library-youtube-conversion-command.php';
					}
					$started = true;
					$result  = 'apply' === $operation ? Free_Library_YouTube_Conversion_Command::apply( $manifest, $actor ) : Free_Library_YouTube_Conversion_Command::restore( $manifest, $actor );
					$outcome = 'unknown';
					if ( $result instanceof WP_Error ) {
						$data = $result->get_error_data();
						if ( 'youtube_conversion_' . $operation . '_failed' === $result->get_error_code() && is_array( $data ) && self::keys( $data, array( 'stage', 'outcome' ) ) && is_string( $data['stage'] ) && in_array( $data['outcome'], array( 'not_committed', 'unknown', 'committed_drift' ), true ) ) {
							$outcome = $data['outcome'];
						}
					} elseif ( self::valid_result( $result, $manifest, $operation ) ) {
						$outcome = $result['cache_completed'] ? 'completed' : 'committed_followup_required';
						$summary = array(
							'schema_version'    => 1,
							'family'            => 'legacy_youtube',
							'operation'         => $operation,
							'outcome'           => $outcome,
							'manifest_sha256'   => $assoc_args['manifest-sha256'],
							'manifest_digest'   => $result['manifest_digest'],
							'selected_count'    => count( $result['items'] ),
							'replay'            => $result['replay'],
							'committed'         => true,
							'cache_completed'   => $result['cache_completed'],
							'followup_required' => $result['followup_required'],
						);
					}
				}
			}
		} catch ( Throwable $throwable ) {
			$outcome = $started ? 'unknown' : 'not_committed';
		}
		$json = null;
		if ( null !== $summary ) {
			try {
				$encoded = wp_json_encode( $summary, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR );
				$json    = is_string( $encoded ) ? $encoded : null;
			} catch ( Throwable $throwable ) {
				$json = null;
			}
			if ( null === $json ) {
				$outcome = 'committed_unreported';
			}
		}
		// Every interpolated value below belongs to a closed local vocabulary.
		if ( null === $json ) {
			$operation_json = null === $operation ? 'null' : '"' . $operation . '"';
			$json           = '{"schema_version":1,"family":"legacy_youtube","operation":' . $operation_json . ',"outcome":"' . $outcome . '"}';
		}
		// Keep output and the intentional nonzero exit outside service containment.
		WP_CLI::line( $json );
		if ( 'completed' !== $outcome ) {
			WP_CLI::halt( 1 );
		}
	}

	/**
	 * Prove finite receipt output without duplicating domain manifest validation.
	 *
	 * @param array<mixed> $result Returned database/cache result.
	 * @param array<mixed> $manifest Held original manifest.
	 * @param string       $operation Explicit operation.
	 */
	private static function valid_result( array $result, array $manifest, string $operation ): bool {
		$keys = array( 'schema_version', 'family', 'manifest_digest', 'replay', 'committed', 'followup_required', 'items', 'cache_completed' );
		if ( 'restore' === $operation ) {
			$keys[] = 'operation';
		}
		if ( ! self::keys( $result, $keys ) || ! in_array( $manifest['schema_version'] ?? null, array( 1, 2 ), true ) || $manifest['schema_version'] !== $result['schema_version'] || 'legacy_youtube' !== $result['family'] || ! is_string( $result['manifest_digest'] ) || ! preg_match( '/\A[a-f0-9]{64}\z/D', $result['manifest_digest'] ) || ! is_bool( $result['replay'] ) || true !== $result['committed'] || ! is_bool( $result['cache_completed'] ) || ! is_bool( $result['followup_required'] ) || $result['cache_completed'] === $result['followup_required'] || ( 'restore' === $operation && 'restore' !== $result['operation'] ) || ! is_array( $result['items'] ) || ! array_is_list( $result['items'] ) || 1 > count( $result['items'] ) || 25 < count( $result['items'] ) || ! isset( $manifest['items'] ) || ! is_array( $manifest['items'] ) || ! array_is_list( $manifest['items'] ) || count( $result['items'] ) !== count( $manifest['items'] ) ) {
			return false;
		}
		$version_key = 'apply' === $operation ? 'created_version_id' : 'deleted_version_id';
		foreach ( $result['items'] as $index => $item ) {
			$record = $manifest['items'][ $index ];
			if ( ! is_array( $item ) || ! self::keys( $item, array( 'item_id', 'action', 'content_revision', $version_key ) ) || ! is_array( $record ) || ! is_int( $item['item_id'] ) || $item['item_id'] < 1 || ( $record['item_id'] ?? null ) !== $item['item_id'] || ! in_array( $item['action'], 1 === $manifest['schema_version'] ? array( 'retain', 'project', 'backfill_and_project' ) : array( 'retain', 'retire', 'backfill_and_retire' ), true ) || ( $record['action'] ?? null ) !== $item['action'] || ! is_int( $item['content_revision'] ) || $item['content_revision'] < 1 || ( null !== $item[ $version_key ] && ( ! is_int( $item[ $version_key ] ) || $item[ $version_key ] < 1 ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Compare exact field sets without relying on array insertion order.
	 *
	 * @param array<mixed>  $value Candidate object.
	 * @param array<string> $expected Exact fields.
	 */
	private static function keys( array $value, array $expected ): bool {
		return count( $value ) === count( $expected ) && array() === array_diff( $expected, array_keys( $value ) );
	}
}
