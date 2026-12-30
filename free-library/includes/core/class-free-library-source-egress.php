<?php
/**
 * Where a source connector may send a request.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Cover_Fetcher' ) ) {
	require_once dirname( __DIR__ ) . '/services/class-free-library-cover-fetcher.php';
}

/**
 * Admits a URL and the addresses its host resolves to (ADR-0012).
 *
 * The caller has to connect to exactly the addresses returned: a second lookup
 * could answer differently.
 */
final class Free_Library_Source_Egress {
	/** Name of the constant that lists hosts allowed on private networks. */
	const ALLOWED_HOSTS = 'CARLINA_LIBRARY_ALLOWED_HOSTS';

	/**
	 * Looks up every A and AAAA record of a host name.
	 *
	 * @var callable(string):mixed
	 */
	private $resolver;

	/**
	 * Whether plain HTTP may go to a host that was listed together with its port.
	 *
	 * @var bool
	 */
	private $plain_where_listed;

	/**
	 * Store the resolver without performing any lookup.
	 *
	 * @param callable(string):mixed|null $resolver           Returns a list of addresses.
	 * @param bool                        $plain_where_listed Whether plain HTTP may go to a host that was listed together
	 *                                                        with its port. For a service that speaks nothing else.
	 */
	public function __construct( ?callable $resolver = null, bool $plain_where_listed = false ) {
		$this->resolver           = $resolver ?? array( $this, 'resolve_dns' );
		$this->plain_where_listed = $plain_where_listed;
	}

	/**
	 * Judge one URL.
	 *
	 * @param string $url Absolute URL.
	 * @return array<string,mixed> `{state: ok, origin, host, port, addresses}` or `{state: refused, reason}`.
	 */
	public function admit( string $url ): array {
		if ( strlen( $url ) > 8192 || 1 === preg_match( '/[\x00-\x20\x7f\\\\]/', $url ) ) {
			return $this->refused( 'invalid_url' );
		}
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || ! isset( $parts['scheme'], $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['fragment'] ) || str_contains( $url, '#' ) ) {
			return $this->refused( 'invalid_url' );
		}
		$scheme = strtolower( $parts['scheme'] );
		if ( 'https' !== $scheme && 'http' !== $scheme ) {
			return $this->refused( 'invalid_url' );
		}
		$host    = strtolower( rtrim( $parts['host'], '.' ) );
		$literal = str_starts_with( $host, '[' ) && str_ends_with( $host, ']' ) ? substr( $host, 1, -1 ) : $host;
		$is_ip   = false !== filter_var( $literal, FILTER_VALIDATE_IP );
		// Shorthand and hexadecimal IPv4 forms are read differently by different resolvers.
		if ( ! $is_ip && ( 1 === preg_match( '/(?:\A|\.)(?:0x[0-9a-f]*|[0-9]+)\z/', $host ) || 1 !== preg_match( '/\A(?=.{1,253}\z)[a-z0-9_-]{1,63}(?:\.[a-z0-9_-]{1,63})*\z/', $host ) ) ) {
			return $this->refused( 'invalid_url' );
		}
		$port = $parts['port'] ?? ( 'https' === $scheme ? 443 : 80 );
		if ( $port < 1 ) {
			return $this->refused( 'invalid_url' );
		}
		$host      = $is_ip ? $literal : $host;
		$bracketed = str_contains( $host, ':' ) ? '[' . $host . ']' : $host;

		if ( $is_ip ) {
			$answers = array( $host );
		} elseif ( 'localhost' === $host ) {
			// RFC 6761: always the loopback address, which DNS need not answer.
			$answers = array( '127.0.0.1', '::1' );
		} else {
			$answers = ( $this->resolver )( $host );
		}
		if ( ! is_array( $answers ) || array() === $answers ) {
			return $this->refused( 'unresolved' );
		}

		$listed    = $this->lists( array( $host, $bracketed, $bracketed . ':' . $port ) );
		$loopback  = true;
		$addresses = array();
		foreach ( $answers as $answer ) {
			$packed = is_string( $answer ) && false !== filter_var( $answer, FILTER_VALIDATE_IP ) ? inet_pton( $answer ) : false;
			if ( false === $packed ) {
				return $this->refused( 'private_address' );
			}
			$address = (string) inet_ntop( $packed );
			if ( $this->is_link_local( $packed ) ) {
				return $this->refused( 'link_local_address' );
			}
			if ( ! $listed && ! Free_Library_Cover_Fetcher::is_public_address( $address ) ) {
				return $this->refused( 'private_address' );
			}
			$loopback              = $loopback && ( 4 === strlen( $packed ) ? "\x7f" === $packed[0] : inet_pton( '::1' ) === $packed );
			$addresses[ $address ] = $address;
		}
		$plain = ( $loopback && in_array( wp_get_environment_type(), array( 'local', 'development' ), true ) )
			|| ( $this->plain_where_listed && $this->lists( array( $bracketed . ':' . $port ) ) );
		if ( 'http' === $scheme && ! $plain ) {
			return $this->refused( 'insecure_scheme' );
		}

		return array(
			'state'     => 'ok',
			'origin'    => $scheme . '://' . $bracketed . ( ( 'https' === $scheme ? 443 : 80 ) === $port ? '' : ':' . $port ),
			'host'      => $host,
			'port'      => $port,
			'addresses' => array_values( $addresses ),
		);
	}

	/**
	 * Whether the administrator listed one of these: a host, or a host with its port.
	 *
	 * @param list<string> $names How it may stand there; IPv6 in brackets where a port follows.
	 * @return bool
	 */
	private function lists( array $names ): bool {
		$listed = defined( self::ALLOWED_HOSTS ) ? constant( self::ALLOWED_HOSTS ) : array();
		// One host, or several with commas, may be a plain string.
		foreach ( is_string( $listed ) ? explode( ',', $listed ) : (array) $listed as $entry ) {
			if ( is_string( $entry ) && in_array( strtolower( trim( $entry ) ), $names, true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Link-local and cloud metadata addresses, also when written inside an IPv6 one.
	 *
	 * @param string $packed Address as returned by inet_pton().
	 * @return bool
	 */
	private function is_link_local( string $packed ): bool {
		if ( 4 === strlen( $packed ) ) {
			return str_starts_with( $packed, "\xa9\xfe" );
		}
		if ( "\xfe" === $packed[0] && 0x80 === ( ord( $packed[1] ) & 0xc0 ) ) {
			return true;
		}
		// The EC2 metadata service answers on a unique-local address.
		if ( inet_pton( 'fd00:ec2::254' ) === $packed ) {
			return true;
		}
		// Mapped, compatible, NAT64 and 6to4 forms of an IPv4 address.
		foreach ( array( '::ffff:0:0', '::', '64:ff9b::' ) as $prefix ) {
			if ( substr( (string) inet_pton( $prefix ), 0, 12 ) === substr( $packed, 0, 12 ) ) {
				return $this->is_link_local( substr( $packed, 12 ) );
			}
		}
		return str_starts_with( $packed, "\x20\x02" ) && $this->is_link_local( substr( $packed, 2, 4 ) );
	}

	/**
	 * Look up every A and AAAA record without exposing native warnings.
	 *
	 * @param string $host Admitted host name.
	 * @return list<mixed>
	 */
	private function resolve_dns( string $host ): array {
		if ( ! function_exists( 'dns_get_record' ) ) {
			return array();
		}
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Callers receive finite reasons; the prior handler is restored.
		set_error_handler( static fn(): bool => true );
		try {
			$records = dns_get_record( $host, DNS_A | DNS_AAAA );
		} finally {
			restore_error_handler();
		}
		$addresses = array();
		foreach ( is_array( $records ) ? $records : array() as $record ) {
			if ( array_key_exists( 'ip', $record ) ) {
				$addresses[] = $record['ip'];
			} elseif ( array_key_exists( 'ipv6', $record ) ) {
				$addresses[] = $record['ipv6'];
			}
		}
		if ( array() === $addresses && function_exists( 'gethostbynamel' ) ) {
			// A name on the own network may stand in the hosts file only.
			$addresses = gethostbynamel( $host );
		}
		return is_array( $addresses ) ? $addresses : array();
	}

	/**
	 * Build a refusal.
	 *
	 * @param string $reason Finite reason.
	 * @return array{state:string,reason:string}
	 */
	private function refused( string $reason ): array {
		return array(
			'state'  => 'refused',
			'reason' => $reason,
		);
	}
}
