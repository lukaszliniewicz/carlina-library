<?php
/**
 * Has a server write down what somebody says (ADR-0235).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/core/class-free-library-source-composition.php';
require_once dirname( __DIR__ ) . '/core/interface-free-library-source-http-port.php';
require_once dirname( __DIR__ ) . '/core/class-free-library-source-http.php';
require_once dirname( __DIR__ ) . '/core/class-free-library-source-egress.php';

/**
 * One service that an administrator names, which speaks OpenAI's protocol for transcriptions.
 *
 * The sound goes through the Library to that server and is not kept here. What the server does with it is up to
 * whoever runs it, and the screens say so.
 */
final class Free_Library_Speech_Service {
	/** What the sealed key is for. */
	const SECRET_CONTEXT = 'speech_service_key';

	/** Longest recording: 3.8 MB, which fits into what PHP takes as it comes. */
	const MOST_SECONDS = 120;

	/** The sound that a browser makes: 16,000 samples a second, of two bytes. */
	const BYTES_A_SECOND = 32000;

	/** Head of such a WAV file. */
	const HEAD_BYTES = 44;

	/** Seconds to wait for the server; web servers in front of PHP often give up after 60. */
	const PATIENCE = 55;

	/** Minutes that one person may have written down in a day, unless a filter says otherwise. */
	const MINUTES_A_DAY = 60;

	/** How many recordings of the whole library are on their way at the same time. */
	const AT_ONCE = 2;

	/** Transient that counts the seconds of one person's day. */
	const SPENT = 'free_library_spoken_';

	/** Answers after which nothing is counted, because the server did nothing. */
	const NO_WORK = array( 'speech_service_unreachable', 'speech_service_no_pinning', 'speech_service_address', 'speech_service_plain', 'speech_service_private', 'speech_service_key_refused', 'speech_service_not_found', 'speech_service_server_busy', 'speech_service_refused' );

	/** Longest text that is taken from the server. Two minutes of speech are about 2,000 characters. */
	const MOST_CHARACTERS = 20000;

	/**
	 * Precomposed ports by name: http, egress, crypto.
	 *
	 * @var array<string,mixed>
	 */
	private $ports;

	/**
	 * Capture optional precomposed ports.
	 *
	 * @param array<string,mixed> $ports Port overrides.
	 */
	public function __construct( array $ports = array() ) {
		$this->ports = $ports;
	}

	/**
	 * What a reader's page is told: which server it is, and what to call it when they agree to it.
	 *
	 * @param int $user Who reads.
	 * @return array{id:string,host:string,seconds:int}|null Null when none is set.
	 */
	public function offered( int $user ): ?array {
		$settings = $this->settings();
		return null === $settings ? null : array(
			'id'      => self::name_for( $settings['address'], $user ),
			'host'    => (string) wp_parse_url( $settings['address'], PHP_URL_HOST ),
			'seconds' => self::MOST_SECONDS,
		);
	}

	/**
	 * What an administrator sees of the settings.
	 *
	 * @return array{address:string,model:string,has_key:bool,encrypted:bool}|null Null when none is set.
	 */
	public function view(): ?array {
		$settings = $this->settings();
		return null === $settings ? null : array(
			'address'   => $settings['address'],
			'model'     => $settings['model'],
			'has_key'   => null !== $settings['key'],
			'encrypted' => str_starts_with( $settings['address'], 'https://' ),
		);
	}

	/**
	 * Try a service with a second of silence, and keep it when it answers as it should.
	 *
	 * @param string      $address Address, as far as `/v1` or with what comes after it.
	 * @param string      $model   Name of the model.
	 * @param string|null $key     Key; nothing for a service that wants none, null to keep the present one.
	 * @return true|WP_Error
	 */
	public function configure( string $address, string $model, #[\SensitiveParameter] ?string $key ): bool|WP_Error {
		if ( ! current_user_can( 'manage_options' ) ) {
			return self::error( 'forbidden' );
		}
		// It takes a while. Whoever removes the service meanwhile would find it there again afterwards, with its key.
		$lock = self::hold( array( 'settings' ) );
		if ( null === $lock ) {
			return self::error( 'being_set' );
		}
		try {
			return $this->try_and_keep( $address, $model, $key );
		} finally {
			self::let_go( $lock );
		}
	}

	/**
	 * What configure() does while nobody else changes the settings.
	 *
	 * @param string      $address Address.
	 * @param string      $model   Name of the model.
	 * @param string|null $key     Key, nothing, or null to keep the present one.
	 * @return true|WP_Error
	 */
	private function try_and_keep( string $address, string $model, #[\SensitiveParameter] ?string $key ): bool|WP_Error {
		$address = self::normalized( $address );
		$model   = trim( $model );
		if ( null === $address ) {
			return self::error( 'address' );
		}
		if ( '' === $model || strlen( $model ) > 200 || 1 !== preg_match( '/\A[^\x00-\x1f\x7f]+\z/', $model ) ) {
			return self::error( 'model' );
		}
		$present = $this->settings();
		if ( null === $key ) {
			// A key goes to nobody but the server it was given for. Another one is tried without.
			$key = null === $present || self::server( $present['address'] ) !== self::server( $address ) ? '' : $this->key_of( $present );
			if ( null === $key ) {
				return self::error( 'key_unreadable' );
			}
		}
		$key = trim( $key );
		if ( 1 !== preg_match( '/\A[\x21-\x7e]{0,4096}\z/', $key ) ) {
			return self::error( 'key' );
		}
		$sealed = null;
		if ( '' !== $key ) {
			$sealed = $this->crypto()->encrypt( $key, ...self::binding( $address ) );
			if ( 'ok' !== $sealed['status'] ) {
				return self::error( 'no_secret_key' );
			}
		}
		$answer = $this->ask( $address, $model, $key, self::silence() );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		$value = array(
			'address' => $address,
			'model'   => $model,
			'key'     => $sealed,
		);
		update_option( 'free_library_speech_service', $value );
		return get_option( 'free_library_speech_service' ) === $value ? true : self::error( 'not_kept' );
	}

	/**
	 * Forget the service and its key.
	 *
	 * @return true|WP_Error
	 */
	public function forget(): bool|WP_Error {
		if ( ! current_user_can( 'manage_options' ) ) {
			return self::error( 'forbidden' );
		}
		$lock = self::hold( array( 'settings' ) );
		if ( null === $lock ) {
			return self::error( 'being_set' );
		}
		$gone = false === get_option( 'free_library_speech_service' ) || delete_option( 'free_library_speech_service' );
		self::let_go( $lock );
		return $gone ? true : self::error( 'not_kept' );
	}

	/**
	 * Have a recording written down.
	 *
	 * @param string $sound  WAV file as the browser makes it.
	 * @param int    $user   Who spoke.
	 * @param string $agreed The service this person agreed to, as offered() named it.
	 * @return string|WP_Error The text, which is empty when nothing was understood.
	 */
	public function write_down( string $sound, int $user, string $agreed ): string|WP_Error {
		if ( $user < 1 || get_current_user_id() !== $user ) {
			return self::error( 'nobody' );
		}
		$settings = $this->settings();
		if ( null === $settings ) {
			return self::error( 'off' );
		}
		// A page can be older than the settings. What somebody said goes to nobody else than the service they agreed to.
		if ( ! hash_equals( self::name_for( $settings['address'], $user ), $agreed ) ) {
			return self::error( 'changed', array( 'service' => $this->offered( $user ) ) );
		}
		$seconds = self::seconds( $sound );
		if ( null === $seconds ) {
			return self::error( 'sound' );
		}
		$key = $this->key_of( $settings );
		if ( null === $key ) {
			return self::error( 'key_unreadable' );
		}
		$held = array();
		try {
			$mine = self::hold( array( 'person_' . $user ) );
			$slot = null === $mine ? null : self::hold( array_map( static fn( int $number ): string => 'slot_' . $number, range( 1, self::AT_ONCE ) ) );
			$held = array_filter( array( $mine, $slot ) );
			if ( null === $slot ) {
				return self::error( 'busy' );
			}
			$spent = self::spent( $user );
			if ( $spent + $seconds > 60 * self::minutes( $user ) ) {
				return self::error( 'spent' );
			}
			// Counted before it is sent: the server works, and may cost money, whether its answer arrives or not.
			$day = gmdate( 'Y-m-d' );
			self::spend( $user, $day, $spent + $seconds );
			$text = $this->ask( $settings['address'], $settings['model'], $key, $sound );
			if ( is_wp_error( $text ) && in_array( $text->get_error_code(), self::NO_WORK, true ) ) {
				self::spend( $user, $day, $spent );
			}
			return $text;
		} finally {
			array_map( array( self::class, 'let_go' ), $held );
		}
	}

	/**
	 * The settings as they are stored.
	 *
	 * @return array{address:string,model:string,key:array<string,mixed>|null}|null
	 */
	private function settings(): ?array {
		$stored = get_option( 'free_library_speech_service' );
		if ( ! is_array( $stored ) || ! is_string( $stored['address'] ?? null ) || ! is_string( $stored['model'] ?? null ) ) {
			return null;
		}
		return array(
			'address' => $stored['address'],
			'model'   => $stored['model'],
			'key'     => is_array( $stored['key'] ?? null ) ? $stored['key'] : null,
		);
	}

	/**
	 * The key of the settings.
	 *
	 * @param array{address:string,model:string,key:array<string,mixed>|null} $settings Settings.
	 * @return string|null Nothing for a service without a key; null when it cannot be read.
	 */
	private function key_of( array $settings ): ?string {
		if ( null === $settings['key'] ) {
			return '';
		}
		$opened = $this->crypto()->decrypt( $settings['key'], ...self::binding( $settings['address'] ) );
		return 'ok' === $opened['status'] && is_string( $opened['plaintext'] ?? null ) ? $opened['plaintext'] : null;
	}

	/**
	 * Send a recording and take the text.
	 *
	 * @param string $address Address as it is kept.
	 * @param string $model   Name of the model.
	 * @param string $key     Key, or nothing.
	 * @param string $sound   WAV file.
	 * @return string|WP_Error
	 */
	private function ask( string $address, string $model, #[\SensitiveParameter] string $key, string $sound ): string|WP_Error {
		$egress  = $this->ports['egress'] ?? new Free_Library_Source_Egress( null, true );
		$refused = $egress->admit( $address );
		if ( 'ok' !== $refused['state'] ) {
			// Whoever is refused for both hears of the port as well, and has to correct the list only once.
			$private = str_starts_with( strtolower( $address ), 'http:' ) ? 'plain' : 'private';
			return self::error( array( 'insecure_scheme' => 'plain', 'private_address' => $private, 'unresolved' => 'unreachable' )[ $refused['reason'] ] ?? 'address' );
		}
		$edge = 'carlina' . bin2hex( random_bytes( 16 ) );
		$body = '';
		foreach ( array(
			'model'           => $model,
			'response_format' => 'json',
		) as $name => $value ) {
			$body .= "--{$edge}\r\nContent-Disposition: form-data; name=\"{$name}\"\r\n\r\n{$value}\r\n";
		}
		$body  .= "--{$edge}\r\nContent-Disposition: form-data; name=\"file\"; filename=\"note.wav\"\r\nContent-Type: audio/wav\r\n\r\n{$sound}\r\n--{$edge}--\r\n";
		$http   = $this->ports['http'] ?? new Free_Library_Source_HTTP( $egress );
		$answer = $http->request(
			'POST',
			$address . '/audio/transcriptions',
			array(
				'headers'   => array(
					'Accept'       => 'application/json',
					'Content-Type' => 'multipart/form-data; boundary=' . $edge,
				) + ( '' === $key ? array() : array( 'Authorization' => 'Bearer ' . $key ) ),
				'body'      => $body,
				'timeout'   => self::PATIENCE,
				'max_bytes' => 1048576,
			)
		);
		if ( 'answered' !== $answer['state'] ) {
			return self::error(
				array(
					'no_pinning' => 'no_pinning',
					'too_large'  => 'answer',
					'timed_out'  => 'silent',
				)[ $answer['reason'] ] ?? 'unreachable'
			);
		}
		$status = (int) $answer['status'];
		if ( $status < 200 || $status > 299 ) {
			return self::error(
				array(
					401 => 'key_refused',
					403 => 'key_refused',
					404 => 'not_found',
					429 => 'server_busy',
				)[ $status ] ?? ( $status >= 400 && $status < 500 ? 'refused' : 'failed' )
			);
		}
		$given = json_decode( (string) $answer['body'], true );
		if ( ! is_array( $given ) || ! is_string( $given['text'] ?? null ) ) {
			return self::error( 'answer' );
		}
		$text = (string) preg_replace( '/[\x00-\x08\x0b-\x1f\x7f]+/', ' ', wp_check_invalid_utf8( $given['text'], true ) );
		return trim( mb_substr( $text, 0, self::MOST_CHARACTERS ) );
	}

	/**
	 * How long a recording is.
	 *
	 * @param string $sound What was sent.
	 * @return int|null Whole seconds, rounded up; null when it is not the WAV that is asked for, or too long.
	 */
	private static function seconds( string $sound ): ?int {
		$bytes = strlen( $sound ) - self::HEAD_BYTES;
		if ( $bytes < 2 || 0 !== $bytes % 2 || $bytes > self::MOST_SECONDS * self::BYTES_A_SECOND || ! str_starts_with( $sound, self::head( $bytes ) ) ) {
			return null;
		}
		return (int) ceil( $bytes / self::BYTES_A_SECOND );
	}

	/**
	 * Head of a WAV file: one channel, 16,000 samples a second, 16 bits.
	 *
	 * @param int $bytes Bytes of sound.
	 * @return string
	 */
	private static function head( int $bytes ): string {
		return 'RIFF' . pack( 'V', 36 + $bytes ) . 'WAVEfmt ' . pack( 'VvvVVvv', 16, 1, 1, 16000, self::BYTES_A_SECOND, 2, 16 ) . 'data' . pack( 'V', $bytes );
	}

	/** A second of silence, with which a service is tried. */
	private static function silence(): string {
		return self::head( self::BYTES_A_SECOND ) . str_repeat( "\0", self::BYTES_A_SECOND );
	}

	/**
	 * Bring an address into the one shape that is kept: as far as the version, without a slash at the end.
	 *
	 * @param string $given As it was typed.
	 * @return string|null Null when it is none.
	 */
	private static function normalized( string $given ): ?string {
		$given = trim( $given );
		if ( '' !== $given && ! str_contains( $given, '://' ) ) {
			$given = 'https://' . $given;
		}
		$given = (string) preg_replace( '~(?:/audio(?:/transcriptions)?)?/*\z~', '', $given );
		$parts = wp_parse_url( $given );
		if ( strlen( $given ) > 1000 || 1 !== preg_match( '/\A[\x21-\x7e]+\z/', $given ) || ! is_array( $parts ) || ! isset( $parts['scheme'], $parts['host'] ) || array() !== array_intersect( array( 'user', 'pass', 'query', 'fragment' ), array_keys( $parts ) ) ) {
			return null;
		}
		return strtolower( $parts['scheme'] . '://' . $parts['host'] ) . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' ) . ( $parts['path'] ?? '/v1' );
	}

	/**
	 * The server of an address: scheme, host and port.
	 *
	 * @param string $address Address as it is kept.
	 * @return string
	 */
	private static function server( string $address ): string {
		return implode( '/', array_slice( explode( '/', $address ), 0, 3 ) );
	}

	/**
	 * What a service is called when one person agrees to it. Another server, port or person is another name.
	 *
	 * @param string $address Address as it is kept.
	 * @param int    $user    Who agrees.
	 * @return string
	 */
	private static function name_for( string $address, int $user ): string {
		return substr( hash( 'sha256', self::server( $address ) . '|' . $user ), 0, 32 );
	}

	/**
	 * What the sealed key is bound to: this use, and the server it was given for.
	 *
	 * @param string $address Address as it is kept.
	 * @return array{0:string,1:string,2:string,3:string} Scope, UUID, reference and kind, in the shapes the crypto takes.
	 */
	private static function binding( string $address ): array {
		$hex  = substr( hash( 'sha256', self::server( $address ) ), 0, 32 );
		$uuid = substr_replace( substr_replace( $hex, '4', 12, 1 ), '8', 16, 1 );
		return array(
			self::SECRET_CONTEXT,
			(string) preg_replace( '/\A(.{8})(.{4})(.{4})(.{4})(.{12})\z/', '$1-$2-$3-$4-$5', $uuid ),
			'sec_v1_' . $hex,
			self::SECRET_CONTEXT,
		);
	}

	/**
	 * Seconds that somebody has had written down today.
	 *
	 * @param int $user Who.
	 * @return int
	 */
	private static function spent( int $user ): int {
		$stored = get_transient( self::SPENT . $user );
		return is_array( $stored ) && gmdate( 'Y-m-d' ) === ( $stored['day'] ?? null ) ? (int) ( $stored['seconds'] ?? 0 ) : 0;
	}

	/**
	 * Set how much somebody has had written down in a day.
	 *
	 * @param int    $user    Who.
	 * @param string $day     Which day. What is taken back after midnight belongs to the day before.
	 * @param int    $seconds Seconds of speech.
	 * @return void
	 */
	private static function spend( int $user, string $day, int $seconds ): void {
		set_transient(
			self::SPENT . $user,
			array(
				'day'     => $day,
				'seconds' => $seconds,
			),
			DAY_IN_SECONDS
		);
	}

	/**
	 * Minutes that somebody may have written down in a day.
	 *
	 * @param int $user Who.
	 * @return int
	 */
	private static function minutes( int $user ): int {
		/**
		 * Changes how many minutes of speech one person may have written down by the service in a day.
		 *
		 * @param int $minutes Minutes.
		 * @param int $user    Who.
		 */
		return max( 0, (int) apply_filters( 'free_library_speech_minutes_a_day', self::MINUTES_A_DAY, $user ) );
	}

	/**
	 * Take the first of these locks that is free, without waiting.
	 *
	 * @param list<string> $names Names within this library.
	 * @return string|null The lock, or null when somebody has each of them.
	 */
	private static function hold( array $names ): ?string {
		global $wpdb;
		foreach ( $names as $name ) {
			// GET_LOCK names are server-wide: database and prefix scope this one.
			$lock = 'free_library_speech_' . substr( hash( 'sha256', ( defined( 'DB_NAME' ) ? (string) DB_NAME : '' ) . '|' . $wpdb->prefix . '|' . $name ), 0, 32 );
			if ( '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) ) {
				return $lock;
			}
		}
		return null;
	}

	/**
	 * Give a lock back.
	 *
	 * @param string $lock Lock that hold() returned.
	 * @return void
	 */
	private static function let_go( string $lock ): void {
		global $wpdb;
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
	}

	/** Encryption with the key from wp-config.php. */
	private function crypto(): Free_Library_Source_Secret_Crypto {
		return $this->ports['crypto'] ?? Free_Library_Source_Composition::secret_crypto();
	}

	/**
	 * One error, with its sentence.
	 *
	 * @param string              $reason Finite reason.
	 * @param array<string,mixed> $more   What the browser needs to know besides.
	 * @return WP_Error
	 */
	private static function error( string $reason, array $more = array() ): WP_Error {
		$known                    = array(
			'forbidden'      => array( 403, __( 'Only an administrator can change this.', 'free-library' ) ),
			'nobody'         => array( 403, __( 'Log in to have a note written down.', 'free-library' ) ),
			'being_set'      => array( 409, __( 'Somebody is changing the speech service just now. Try again in a moment.', 'free-library' ) ),
			'address'        => array( 400, __( 'This address cannot be used. It should look like https://speech.example.org/v1.', 'free-library' ) ),
			'plain'          => array( 400, __( 'A server without encryption (http) has to be listed with its port, such as speech:8080, in LIBRARY_PRIVATE_HOSTS or CARLINA_LIBRARY_ALLOWED_HOSTS.', 'free-library' ) ),
			'private'        => array( 400, __( 'This address is in a private network. To allow it, list its host in LIBRARY_PRIVATE_HOSTS or CARLINA_LIBRARY_ALLOWED_HOSTS.', 'free-library' ) ),
			'model'          => array( 400, __( 'Give the name of the model, as the service calls it.', 'free-library' ) ),
			'key'            => array( 400, __( 'This is not a key that can be sent.', 'free-library' ) ),
			'no_secret_key'  => array( 409, __( 'A key can be kept only when the Library has a secret of its own in the site’s configuration.', 'free-library' ) ),
			'key_unreadable' => array( 503, __( 'The key of the speech service cannot be read. Somebody who looks after the library has to enter it again.', 'free-library' ) ),
			'key_refused'    => array( 502, __( 'The speech service refused the key, or wants one and got none.', 'free-library' ) ),
			'not_found'      => array( 502, __( 'The speech service answered, but does not know this address or this model.', 'free-library' ) ),
			'refused'        => array( 502, __( 'The speech service did not take the recording.', 'free-library' ) ),
			'failed'         => array( 502, __( 'The speech service had an error.', 'free-library' ) ),
			'answer'         => array( 502, __( 'The speech service answered with something else than a text.', 'free-library' ) ),
			'silent'         => array( 502, __( 'The speech service did not answer in time.', 'free-library' ) ),
			'unreachable'    => array( 502, __( 'The speech service could not be reached.', 'free-library' ) ),
			'changed'        => array( 409, __( 'Another speech service writes down notes now.', 'free-library' ) ),
			'server_busy'    => array( 503, __( 'The speech service has too much to do just now. Try again in a moment.', 'free-library' ) ),
			'busy'           => array( 429, __( 'Another recording is being written down. Try again in a moment.', 'free-library' ) ),
			'spent'          => array( 429, __( 'That is all the service writes down for one person in a day.', 'free-library' ) ),
			'sound'          => array( 400, __( 'This is not a recording that can be written down.', 'free-library' ) ),
			'off'            => array( 404, __( 'No speech service is set.', 'free-library' ) ),
			'no_pinning'     => array( 503, __( 'This server’s PHP lacks what the Library needs to reach a service safely (cURL with TLS).', 'free-library' ) ),
			'not_kept'       => array( 500, __( 'The settings could not be saved.', 'free-library' ) ),
		);
		list( $status, $message ) = $known[ $reason ];
		return new WP_Error( 'speech_service_' . $reason, $message, array( 'status' => $status ) + $more );
	}
}
