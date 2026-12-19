<?php
/**
 * Shared Google OAuth authorization lifecycle for provider APIs.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared Google OAuth authorization lifecycle for provider APIs.
 *
 * Subclasses parameterise the service slug, scopes and user-visible messages;
 * provider operations stay in each API class.
 */
abstract class Free_Library_Google_Authorization {

	/** Maximum connect deadline for every SDK HTTP request, in seconds. */
	protected const HTTP_CONNECT_TIMEOUT = 10;

	/** Maximum total deadline for metadata and control calls, in seconds. */
	protected const HTTP_CONTROL_TIMEOUT = 60;

	/**
	 * SDK client created only when needed.
	 *
	 * @var Google_Client|null
	 */
	protected $client;

	/**
	 * Credentials used by the current SDK client.
	 *
	 * @var array<string,mixed>|null
	 */
	protected $client_credentials = null;

	/**
	 * Last authorization failure value retained from the provider.
	 *
	 * @var mixed
	 */
	protected $last_auth_error = '';

	/**
	 * Service selector used by OAuth credentials and token coordination.
	 *
	 * @return string 'drive' or 'youtube'.
	 */
	abstract protected function authorization_service(): string;

	/**
	 * Scope or scopes passed to Google_Client::setScopes().
	 *
	 * @return mixed Exact SDK scope argument.
	 */
	abstract protected function authorization_scopes();

	/**
	 * Service-specific option and message catalogue.
	 *
	 * @return array<string,string> Service messages keyed by stable role.
	 */
	abstract protected function authorization_messages(): array;

	/**
	 * Return one service-specific authorization message.
	 *
	 * @param string $key Message role.
	 * @return string Message.
	 */
	protected function authorization_message( string $key ): string {
		$messages = $this->authorization_messages();
		return (string) ( $messages[ $key ] ?? '' );
	}

	/**
	 * Read the stored refresh token through the service-specific option owner.
	 *
	 * @return mixed Option value.
	 */
	protected function get_stored_refresh_token() {
		return get_option( $this->authorization_message( 'refresh_option' ) );
	}

	/**
	 * Persist the refresh token through the service-specific option owner.
	 *
	 * @param string $token Refresh token.
	 * @return void
	 */
	protected function update_stored_refresh_token( string $token ): void {
		update_option( $this->authorization_message( 'refresh_option' ), $token, false );
	}

	/**
	 * Initialize the SDK client from the current credentials.
	 *
	 * @return bool
	 */
	protected function ensure_client() {
		$service     = $this->authorization_service();
		$credentials = Free_Library_Google_OAuth_Credentials::get_client_credentials( $service );
		if ( $this->client && $credentials === $this->client_credentials ) {
			return true;
		}
		$this->client             = null;
		$this->client_credentials = null;

		if ( ! file_exists( FREE_LIBRARY_PLUGIN_DIR . 'vendor/autoload.php' ) ) {
			$this->last_auth_error = $this->authorization_message( 'library_unavailable' );
			return false;
		}
		require_once FREE_LIBRARY_PLUGIN_DIR . 'vendor/autoload.php';
		if ( ! class_exists( 'Google_Client' ) ) {
			$this->last_auth_error = $this->authorization_message( 'library_unavailable' );
			return false;
		}

		$client_id     = $credentials['client_id'];
		$client_secret = $credentials['client_secret'];
		$redirect_uri  = admin_url( 'options-general.php?page=free-library-settings' );

		$this->client = new Google_Client();
		$this->client->setApplicationName( 'Free Library' );
		$this->client->setClientId( $client_id );
		$this->client->setClientSecret( $client_secret );
		$this->client->setRedirectUri( $redirect_uri );
		$this->client->setScopes( $this->authorization_scopes() );
		$this->client->setAccessType( 'offline' );
		$this->client->setPrompt( 'consent' );
		$this->client->setIncludeGrantedScopes( true );
		$this->install_bounded_http_client();

		$this->client_credentials = $credentials;

		$cached_token = Free_Library_Google_Token_Coordinator::get_cached_access_token( $service );
		if ( $cached_token && Free_Library_Google_OAuth_Credentials::token_matches_current_credentials( $service ) ) {
			$this->set_service_access_token( $cached_token );
		}

		return true;
	}

	/**
	 * Install a Guzzle client with finite connect and request timeouts while
	 * preserving the Google SDK's base URI and non-throwing HTTP defaults.
	 *
	 * Control and metadata calls keep a finite total deadline. Media transfers
	 * (alt=media downloads and resumable/simple uploads) may legitimately take
	 * minutes for a large file on a slow link, so their total timeout is
	 * removed while the connect timeout still applies.
	 *
	 * @return void
	 */
	protected function install_bounded_http_client(): void {
		if ( ! $this->client || ! class_exists( 'GuzzleHttp\\Client' ) ) {
			return;
		}
		try {
			$base_uri = $this->client->getConfig( 'base_path' );
		} catch ( Throwable $error ) {
			$base_uri = '';
		}
		if ( ! is_string( $base_uri ) || '' === $base_uri ) {
			$base_uri = 'https://www.googleapis.com';
		}
		$configuration = array(
			'base_uri'        => $base_uri,
			'http_errors'     => false,
			'connect_timeout' => self::HTTP_CONNECT_TIMEOUT,
			'timeout'         => self::HTTP_CONTROL_TIMEOUT,
		);
		if ( class_exists( 'GuzzleHttp\\HandlerStack' ) ) {
			$stack = \GuzzleHttp\HandlerStack::create();
			$stack->push(
				static function ( callable $handler ): callable {
					return static function ( \Psr\Http\Message\RequestInterface $request, array $options ) use ( $handler ) {
						$uri = (string) $request->getUri();
						if ( self::is_media_transfer_uri( $uri )
							&& ( ! isset( $options['timeout'] ) || (int) $options['timeout'] <= self::HTTP_CONTROL_TIMEOUT ) ) {
							// A whole-file transfer is not a control call; keep
							// only the connect deadline and any longer explicit
							// per-request deadline.
							$options['timeout'] = 0;
						}
						return $handler( $request, $options );
					};
				}
			);
			$configuration['handler'] = $stack;
		}
		try {
			$this->client->setHttpClient( new \GuzzleHttp\Client( $configuration ) );
		} catch ( Throwable $error ) {
			// Test doubles without the SDK HTTP client seam keep the default client.
		}
	}

	/**
	 * Identify a Drive/YouTube media transfer URI rather than a control call.
	 *
	 * @param string $uri Absolute request URI.
	 * @return bool Whether this request moves file content.
	 */
	protected static function is_media_transfer_uri( string $uri ): bool {
		return 1 === preg_match( '#(?:[?&]alt=media(?:&|$)|[?&]uploadType=|/upload/)#', $uri );
	}

	/**
	 * Return the authorization URL for the current client.
	 *
	 * @return string
	 */
	public function get_auth_url() {
		if ( ! $this->ensure_client() ) {
			return '#';
		}
		$this->client->setState( Free_Library_Google_OAuth_Credentials::create_oauth_state( $this->authorization_service() ) );
		return $this->client->createAuthUrl();
	}

	/**
	 * Complete the existing callback only inside its current settings command.
	 *
	 * @param mixed $code Existing authorization code.
	 * @return bool Whether the current grant was published completely.
	 */
	public function handle_oauth_callback( $code ) {
		$service = $this->authorization_service();
		$lock    = Free_Library_Settings_Lock::current();
		if ( null === $lock ) {
			return false;
		}
		$context = Free_Library_Google_Token_Coordinator::capture_refresh_context( $service, $lock );
		if ( null === $context || ! Free_Library_Google_OAuth_Credentials::has_complete_credentials( $context['credentials'] ) || ! $this->ensure_client() ) {
			return false;
		}
		try {
			if ( ! Free_Library_Google_Token_Coordinator::refresh_context_is_current( $service, $context, $lock ) ) {
				$this->client = null;
				return false;
			}
			/**
			 * Raw provider token payload.
			 *
			 * @var mixed $access_token
			 */
			$access_token = $this->client->fetchAccessTokenWithAuthCode( trim( $code ) );
			if ( ! Free_Library_Google_Token_Coordinator::refresh_context_is_current( $service, $context, $lock ) ) {
				$this->client = null;
				return false;
			}
			if ( ! is_array( $access_token ) || isset( $access_token['error'] ) || empty( $access_token['refresh_token'] ) ) {
				$this->client = null;
				return false;
			}
			return $this->publish_authorization( $access_token, $lock, true );
		} catch ( Throwable $error ) {
			$this->client = null;
			return false;
		}
	}

	/**
	 * Check the existing stored authorization binding.
	 *
	 * @return bool
	 */
	public function is_authorized() {
		$service = $this->authorization_service();
		if ( ! $this->get_stored_refresh_token() ) {
			return false;
		}

		$credentials = Free_Library_Google_OAuth_Credentials::get_client_credentials( $service );
		if ( empty( $credentials['client_id'] ) || empty( $credentials['client_secret'] ) ) {
			$this->last_auth_error = $this->authorization_message( 'credentials_missing' );
			return false;
		}

		if ( ! Free_Library_Google_OAuth_Credentials::token_matches_current_credentials( $service ) ) {
			$this->last_auth_error = $this->authorization_message( 'different_client' );
			return false;
		}

		$expires_at = Free_Library_Google_OAuth_Credentials::get_refresh_token_expires_at( $service );
		if ( $expires_at && time() >= $expires_at ) {
			$this->last_auth_error = $this->authorization_message( 'expired' );
			return false;
		}

		return true;
	}

	/**
	 * Revoke and clear only the authorization admitted by the current settings owner.
	 *
	 * @return bool Whether current local authorization was cleared completely.
	 */
	public function deauthorize() {
		$service = $this->authorization_service();
		$lock    = Free_Library_Settings_Lock::current();
		if ( null === $lock ) {
			return false;
		}
		$context = Free_Library_Google_Token_Coordinator::capture_refresh_context( $service, $lock );
		if ( null === $context ) {
			return false;
		}
		try {
			if ( is_string( $context['refresh_token'] )
				&& Free_Library_Google_OAuth_Credentials::has_complete_credentials( $context['credentials'] ) && $this->ensure_client() ) {
				if ( ! Free_Library_Google_Token_Coordinator::refresh_context_is_current( $service, $context, $lock ) ) {
					return false;
				}
				$this->client->revokeToken( $context['refresh_token'] );
			}
			if ( ! Free_Library_Google_Token_Coordinator::refresh_context_is_current( $service, $context, $lock ) ) {
				return false;
			}
			return true === Free_Library_Google_OAuth_Credentials::clear_token( $service, $lock );
		} finally {
			$this->client = null;
		}
	}

	/**
	 * Return the last provider failure or the established fallback.
	 *
	 * @return mixed
	 */
	public function get_authorization_error_message() {
		return $this->last_auth_error ? $this->last_auth_error : $this->authorization_message( 'unavailable' );
	}

	/**
	 * Return the current client through the existing SDK boundary.
	 *
	 * @return mixed
	 */
	public function get_client() {
		if ( ! $this->ensure_client() ) {
			return null;
		}

		if ( ! $this->is_authorized() ) {
			$this->client = null;
			return null;
		}
		if ( $this->client->isAccessTokenExpired() ) {
			$result = $this->refresh_access_token();
			if ( is_wp_error( $result ) ) {
				return null;
			}
		}
		return $this->client;
	}

	/**
	 * Return a required SDK client or a finite retryable unavailable error.
	 *
	 * @return mixed Current client or WP_Error google_client_unavailable.
	 */
	protected function require_client() {
		$client = $this->get_client();
		if ( ! $client ) {
			return new WP_Error(
				'google_client_unavailable',
				$this->authorization_message( 'client_required' ),
				array( 'status' => 503 )
			);
		}
		return $client;
	}

	/**
	 * Return the opaque access-token value when available.
	 *
	 * @return mixed
	 */
	public function get_access_token() {
		if ( ! $this->is_authorized() ) {
			return null;
		}
		$client = $this->get_client();
		if ( ! $client ) {
			return null;
		}
		$token = $client->getAccessToken();
		return isset( $token['access_token'] ) ? $token['access_token'] : null;
	}

	/**
	 * Refresh the current access token only when expired.
	 *
	 * @return array<mixed>|WP_Error
	 */
	public function refresh_access_token_if_needed() {
		if ( ! $this->ensure_client() ) {
			return new WP_Error( 'client_unavailable', $this->authorization_message( 'client_unavailable' ) );
		}
		if ( ! $this->is_authorized() ) {
			return new WP_Error( 'not_authorized', $this->authorization_message( 'refresh_not_authorized' ) );
		}
		if ( ! $this->client->isAccessTokenExpired() ) {
			return $this->client->getAccessToken();
		}

		return $this->refresh_access_token();
	}

	/**
	 * Refresh under the shared nonblocking settings scope, with fresh publication proof.
	 *
	 * @return array<mixed>|WP_Error Existing provider result or finite refusal.
	 */
	protected function refresh_access_token() {
		$service = $this->authorization_service();
		$lock    = Free_Library_Settings_Lock::acquire();
		if ( ! $lock instanceof Free_Library_Settings_Lock ) {
			return new WP_Error( 'token_refresh_in_progress', $this->authorization_message( 'refresh_in_progress' ) );
		}
		$lock_owner = '';
		$completion = null;
		$result     = null;
		try {
			$result = $this->refresh_under_lock( $lock, $lock_owner, $completion );
		} finally {
			try {
				Free_Library_Google_Token_Coordinator::release_refresh_lock( $service, $lock_owner );
				if ( is_array( $result ) && ( null === $completion
					|| ! Free_Library_Google_Token_Coordinator::refresh_context_is_current( $service, $completion, $lock ) ) ) {
					$result = $this->refresh_state_changed();
				}
			} finally {
				$lock->release();
			}
		}
		return $result;
	}

	/**
	 * Stage the provider result until option-lease cleanup and final ownership proof.
	 *
	 * @param Free_Library_Settings_Lock $lock Original settings owner.
	 * @param string                     $lock_owner Exact option-lease grant, if admitted.
	 * @param array<mixed>|null          $completion Private successful postimage for final proof.
	 * @return array<mixed>|WP_Error Existing provider result or finite refusal.
	 */
	protected function refresh_under_lock( Free_Library_Settings_Lock $lock, string &$lock_owner, ?array &$completion ) {
		$service = $this->authorization_service();
		$context = null;
		try {
			$context = Free_Library_Google_Token_Coordinator::capture_refresh_context( $service, $lock );
			if ( null === $context || ! Free_Library_Google_OAuth_Credentials::has_complete_credentials( $context['credentials'] )
				|| ! is_string( $context['refresh_token'] )
				|| ( $context['expires_at'] > 0 && $context['expires_at'] <= time() )
				|| ! Free_Library_Google_OAuth_Credentials::token_matches_current_credentials( $service ) ) {
				return new WP_Error( 'not_authorized', $this->authorization_message( 'refresh_not_authorized' ) );
			}
			if ( ! $this->ensure_client() ) {
				return new WP_Error( 'client_unavailable', $this->authorization_message( 'client_unavailable' ) );
			}
			$cached_token = Free_Library_Google_Token_Coordinator::get_cached_access_token( $service );
			if ( ! Free_Library_Google_Token_Coordinator::refresh_context_is_current( $service, $context, $lock ) ) {
				return $this->refresh_state_changed();
			}
			if ( $cached_token ) {
				$this->set_service_access_token( $cached_token );
				$completion = $context;
				return $cached_token;
			}
			$lock_owner = Free_Library_Google_Token_Coordinator::acquire_refresh_lock( $service );
			if ( '' === $lock_owner ) {
				return new WP_Error( 'token_refresh_in_progress', $this->authorization_message( 'refresh_in_progress' ) );
			}
			if ( ! Free_Library_Google_Token_Coordinator::refresh_context_is_current( $service, $context, $lock ) ) {
				return $this->refresh_state_changed();
			}
			/**
			 * Raw provider token payload.
			 *
			 * @var mixed $access_token
			 */
			$access_token = $this->client->fetchAccessTokenWithRefreshToken( $context['refresh_token'] );
			if ( ! Free_Library_Google_Token_Coordinator::refresh_context_is_current( $service, $context, $lock ) || ! is_array( $access_token ) ) {
				return $this->refresh_state_changed();
			}
			if ( isset( $access_token['error'] ) ) {
				$message = $this->format_token_error( $access_token );
				if ( 'invalid_grant' === $access_token['error'] ) {
					$this->invalidate_refresh_token( $message, $context, $lock );
				} else {
					$this->last_auth_error = $message;
				}
				return new WP_Error( 'token_refresh_failed', $message );
			}
			if ( empty( $access_token['refresh_token'] ) ) {
				$access_token['refresh_token'] = $context['refresh_token'];
			}
			if ( ! $this->publish_authorization( $access_token, $lock ) ) {
				return $this->refresh_state_changed();
			}
			$completion = Free_Library_Google_Token_Coordinator::capture_refresh_context( $service, $lock );
			if ( null === $completion ) {
				return $this->refresh_state_changed();
			}
			$this->last_auth_error = '';
			return $access_token;
		} catch ( Throwable $error ) {
			if ( null === $context || ! Free_Library_Google_Token_Coordinator::refresh_context_is_current( $service, $context, $lock ) ) {
				return $this->refresh_state_changed();
			}
			$message = $error->getMessage();
			if ( false !== stripos( $message, 'invalid_grant' ) ) {
				$this->invalidate_refresh_token( $message, $context, $lock );
			} else {
				$this->last_auth_error = $message;
			}
			return new WP_Error( 'token_refresh_failed', $message );
		}
	}

	/**
	 * Clear only the authorization whose failed refresh retains publication authority.
	 *
	 * @param string                     $message Existing provider failure.
	 * @param array<mixed>               $context Exact private pre-call state.
	 * @param Free_Library_Settings_Lock $lock Original coordination owner.
	 * @return void
	 */
	protected function invalidate_refresh_token( $message, array $context, Free_Library_Settings_Lock $lock ) {
		$this->last_auth_error = $message;
		if ( Free_Library_Google_Token_Coordinator::refresh_context_is_current( $this->authorization_service(), $context, $lock ) ) {
			Free_Library_Google_OAuth_Credentials::clear_token( $this->authorization_service(), $lock );
		}
		$this->client = null;
	}

	/**
	 * Publish checked persistent state before exposing an access-only SDK client.
	 *
	 * @param array<mixed>               $token Current SDK result.
	 * @param Free_Library_Settings_Lock $lock Original coordination owner.
	 * @param bool                       $replace_missing_expiry Whether this is an authorization-code grant.
	 * @return bool Whether finite publication completed under its owner.
	 */
	protected function publish_authorization( array $token, Free_Library_Settings_Lock $lock, bool $replace_missing_expiry = false ): bool {
		$service       = $this->authorization_service();
		if ( ! $lock->is_current() || empty( $token['access_token'] ) || ! is_string( $token['access_token'] )
			|| empty( $token['refresh_token'] ) || ! is_string( $token['refresh_token'] ) ) {
			$this->client = null;
			return false;
		}
		$this->update_stored_refresh_token( $token['refresh_token'] );
		if ( ! $lock->is_current() ) {
			$this->client = null;
			return false;
		}
		$stored_token = $this->get_stored_refresh_token();
		if ( ! $lock->is_current() || $token['refresh_token'] !== $stored_token ) {
			$this->client = null;
			return false;
		}
		$result = Free_Library_Google_OAuth_Credentials::store_token_metadata( $service, $token, $lock, $replace_missing_expiry );
		if ( true !== $result || ! $lock->is_current() ) {
			$this->client = null;
			return false;
		}
		$this->set_service_access_token( $token );
		Free_Library_Google_Token_Coordinator::store_access_token( $service, $token );
		if ( ! $lock->is_current() ) {
			$this->client = null;
			return false;
		}
		return true;
	}

	/**
	 * Prevent implicit middleware refresh outside this coordinated lifecycle.
	 *
	 * @param array<mixed> $token Access-token state for an ordinary service request.
	 * @return void
	 */
	protected function set_service_access_token( array $token ): void {
		unset( $token['refresh_token'] );
		$this->client->setAccessToken( $token );
	}

	/**
	 * Discard an in-memory result that cannot retain publication authority.
	 *
	 * @return WP_Error Finite existing-family retry result.
	 */
	protected function refresh_state_changed() {
		$this->client = null;
		return new WP_Error( 'token_refresh_failed', $this->authorization_message( 'state_changed' ) );
	}

	/**
	 * Format the existing token error result.
	 *
	 * @param mixed $token Raw provider token result.
	 * @return mixed
	 */
	protected function format_token_error( $token ) {
		if ( ! empty( $token['error_description'] ) ) {
			return $token['error'] . ': ' . $token['error_description'];
		}

		return ! empty( $token['error'] ) ? $token['error'] : $this->authorization_message( 'token_error_fallback' );
	}
}
