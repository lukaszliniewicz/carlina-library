<?php
/**
 * Actual cURL/TLS proof using a reserved name and a pinned isolated peer.
 *
 * @package FreeLibrary\Tests\Integration
 */

declare( strict_types=1 );

define( 'ABSPATH', '/usr/src/wordpress/' );
define( 'WPINC', 'wp-includes' );
require_once ABSPATH . WPINC . '/plugin.php';
require_once ABSPATH . WPINC . '/class-wp-error.php';
require_once ABSPATH . WPINC . '/load.php';
require_once ABSPATH . WPINC . '/http.php';
require_once '/fixture/free-library/includes/services/class-free-library-cover-fetcher.php';

/**
 * Require one native transport invariant.
 *
 * @param bool   $condition Expected state.
 * @param string $message Safe diagnostic.
 * @return void
 * @throws RuntimeException For an assertion failure.
 */
function cover_native_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Finite synthetic CLI diagnostic, never a web response.
		throw new RuntimeException( $message );
	}
}
/**
 * Return the controlled fixture value.
 *
 * @return int Observed finite synthetic peer requests.
 */
function cover_native_count(): int {
	$path = '/evidence/requests.jsonl';
	return file_exists( $path ) ? count( file( $path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) ) : 0;
}

try {
	$dns_calls = 0;
	$rebind    = false;
	$fetcher   = new Free_Library_Cover_Fetcher(
		static function ( string $host ) use ( &$dns_calls, &$rebind ): array {
			++$dns_calls;
			cover_native_assert( in_array( $host, array( 'cover.fixture.invalid', 'cdn.fixture.invalid', 'wrong.fixture.invalid' ), true ), 'Unexpected synthetic resolver name.' );
			return array( $rebind && 1 < $dns_calls ? '127.0.0.1' : '93.184.216.34' );
		}
	);
	if ( 'untrusted' === ( $argv[1] ?? '' ) ) {
		$before = cover_native_count();
		$result = $fetcher->fetch( 'https://cover.fixture.invalid/ok' );
		cover_native_assert( is_wp_error( $result ) && cover_native_count() === $before, 'Untrusted certificate reached HTTP delivery.' );
		echo json_encode(
			array(
				'status' => 'passed',
				'scope'  => 'untrusted_ca',
				'php'    => PHP_VERSION,
			)
		) . "\n";
		return;
	}
	$checks = array();
	foreach ( array( 'http://cover.fixture.invalid/ok', 'https://cover.fixture.invalid/ok', 'https://cover.fixture.invalid/root', 'https://cover.fixture.invalid/relative', 'https://cover.fixture.invalid/query', 'https://cover.fixture.invalid/cdn' ) as $index => $url ) {
		$result = $fetcher->fetch( $url );
		cover_native_assert( is_array( $result ) && 'native-cover-payload' === $result['body'] && 'image/png' === $result['content_type'], 'Pinned native success/redirect failed at controlled case ' . $index );
	}
	$checks['pinned_http_tls_and_redirects'] = true;
	$result                                  = $fetcher->fetch( 'https://cover.fixture.invalid/keep//ok' );
	cover_native_assert( is_array( $result ) && 'native-empty-segment-payload' === $result['body'], 'Native transport changed a distinct empty path segment.' );
	$checks['empty_path_segment_preserved'] = true;
	$before                                 = cover_native_count();
	$result                                 = $fetcher->fetch( 'https://wrong.fixture.invalid/ok' );
	cover_native_assert( is_wp_error( $result ) && cover_native_count() === $before, 'Hostname verification reached HTTP delivery.' );
	$checks['tls_hostname'] = true;
	$before                 = cover_native_count();
	$result                 = $fetcher->fetch( 'http://cover.fixture.invalid/private' );
	cover_native_assert( is_wp_error( $result ) && cover_native_count() === $before + 1, 'Private redirect reached an extra peer request.' );
	$checks['private_redirect'] = true;
	$dns_calls                  = 0;
	$rebind                     = true;
	$before                     = cover_native_count();
	$result                     = $fetcher->fetch( 'http://cover.fixture.invalid/rebind' );
	cover_native_assert( is_wp_error( $result ) && 2 === $dns_calls && cover_native_count() === $before + 1, 'Same-host redirect reused DNS authority.' );
	$rebind                   = false;
	$checks['rebind_refused'] = true;
	$before                   = cover_native_count();
	$result                   = $fetcher->fetch( 'http://cover.fixture.invalid/hop/0' );
	cover_native_assert( is_wp_error( $result ) && cover_native_count() === $before + 4, 'Native redirect ceiling changed.' );
	$checks['redirect_ceiling'] = true;
	foreach ( array( 'bad-status', 'bad-mime', 'empty', 'declared', 'overflow', 'headers', 'gzip' ) as $case ) {
		$result = $fetcher->fetch( 'http://cover.fixture.invalid/' . $case );
		cover_native_assert( is_wp_error( $result ), 'Native rejection accepted a controlled response: ' . $case );
		if ( in_array( $case, array( 'declared', 'overflow', 'gzip' ), true ) ) {
			cover_native_assert( 413 === ( $result->get_error_data()['status'] ?? null ), 'Native body cap did not report its bounded refusal: ' . $case );
		}
		$checks[ $case ] = true;
	}
	$before = cover_native_count();
	putenv( 'https_proxy=http://proxy.fixture.invalid:3128' );
	try {
		$result = $fetcher->fetch( 'https://cover.fixture.invalid/ok' );
		cover_native_assert( is_wp_error( $result ) && cover_native_count() === $before, 'Neutral transport bypassed configured proxy policy.' );
	} finally {
		putenv( 'https_proxy' );
	}
	$checks['proxy_refused_without_io'] = true;
	$started                            = hrtime( true );
	$result                             = $fetcher->fetch( 'http://cover.fixture.invalid/stall' );
	$elapsed                            = ( hrtime( true ) - $started ) / 1000000000;
	cover_native_assert( is_wp_error( $result ) && 5 <= $elapsed && 30 > $elapsed, 'Native stalled transfer did not fail within the fixed finite window.' );
	$checks['transfer_timeout'] = true;
	define( 'WP_PROXY_HOST', 'proxy.fixture.invalid' );
	$before = cover_native_count();
	$result = $fetcher->fetch( 'https://cover.fixture.invalid/ok' );
	cover_native_assert( is_wp_error( $result ) && cover_native_count() === $before, 'Neutral transport bypassed WordPress proxy policy.' );
	$checks['wordpress_proxy_refused'] = true;
	echo json_encode(
		array(
			'status'          => 'passed',
			'scope'           => 'native_curl_tls',
			'php'             => PHP_VERSION,
			'curl'            => curl_version()['version'],
			'timeout_seconds' => $elapsed,
			'checks'          => $checks,
		)
	) . "\n";
} catch ( Throwable $error ) {
	echo json_encode(
		array(
			'status'  => 'failed',
			'message' => $error->getMessage(),
		)
	) . "\n";
	exit( 1 );
}
