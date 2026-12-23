<?php
/**
 * The front door of the reading-app feed.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Answers the addresses below `<catalogue>/opds/`, before WordPress runs its
 * own query. The tree below `opds/public/` never asks who is there.
 */
final class Free_Library_OPDS {
	/**
	 * Listen for the feed's rewrite rule.
	 */
	public static function register_hooks(): void {
		add_action( 'parse_request', array( self::class, 'parse_request' ) );
		Free_Library_OPDS_Cover::register_hooks();
	}

	/**
	 * Send the answer for a feed address and stop, or leave the request alone.
	 *
	 * @param mixed $wp Current WordPress environment.
	 */
	public static function parse_request( $wp ): void {
		$page_id = (int) get_option( 'free_library_page_id', 0 );
		$slug    = $page_id ? (string) get_post_field( 'post_name', $page_id ) : '';
		$base    = Free_Library_Router::opds_url();
		if ( '' === $slug || ! is_object( $wp ) || Free_Library_Router::opds_rule( $slug ) !== ( $wp->matched_rule ?? '' ) ) {
			return;
		}
		// A page cache keyed by the address alone would hand one person's feed to another.
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only feed; a reading app has no nonce to send.
		$response = null === $base ? null : ( new self() )->respond(
			$base,
			(string) ( $wp->query_vars[ FREE_LIBRARY_PREFIX . '_opds' ] ?? '' ),
			isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : 'get',
			array(
				'q'             => isset( $_GET['q'] ) && is_string( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '',
				'page'          => isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? (string) absint( $_GET['page'] ) : '1',
				'if_none_match' => isset( $_SERVER['HTTP_IF_NONE_MATCH'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_IF_NONE_MATCH'] ) ) : '',
			)
		);
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( null === $response ) {
			// WordPress sends its own 404 from the `error` query variable.
			$wp->query_vars = array( 'error' => '404' );
			return;
		}

		while ( ob_get_level() > 0 && ob_end_clean() ) {
			continue;
		}
		status_header( $response['status'] );
		self::send_headers( $response['headers'] );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built by the XML writer, wp_json_encode or a fixed message.
		echo $response['body'];
		exit;
	}

	/**
	 * Decide the answer to one request. A file that may be sent is streamed
	 * from here and ends the request.
	 *
	 * @param string                                           $base    Address of the member's tree, ending in a slash.
	 * @param string                                           $path    Path below `opds`.
	 * @param string                                           $method  Request method.
	 * @param array{q:string,page:string,if_none_match:string} $request Query and conditional header.
	 * @return array{status:int,headers:array<string,string>,body:string}|null Null when there is nothing at this address.
	 */
	public function respond( string $base, string $path, string $method, array $request ): ?array {
		if ( ! Free_Library_App_Access::enabled() ) {
			return null;
		}
		$path      = trim( $path, '/' );
		$is_public = 'public' === $path || str_starts_with( $path, 'public/' );
		if ( $is_public ) {
			if ( 'public' !== get_option( 'free_library_catalogue_visibility', 'public' ) ) {
				return null;
			}
			$path  = ltrim( substr( $path, 6 ), '/' );
			$base .= 'public/';
		}

		$headers = array(
			'X-Robots-Tag'  => 'noindex',
			'Vary'          => 'Authorization',
			'Cache-Control' => $is_public ? 'public, max-age=300' : 'private, no-cache',
		);
		$method  = strtoupper( $method );
		if ( 'GET' !== $method && 'HEAD' !== $method ) {
			return self::refusal( 405, $headers + array( 'Allow' => 'GET, HEAD' ) );
		}

		if ( $is_public ) {
			wp_set_current_user( 0 );
		} elseif ( 'auth.json' === $path ) {
			return self::answer( $method, 200, $headers, 'application/opds-authentication+json', self::authentication_document( $base ) );
		} else {
			$refused = self::sign_in( $base, $method, $headers );
			if ( null !== $refused ) {
				return $refused;
			}
		}

		$feed = new Free_Library_OPDS_Feed( $base );
		if ( 'search.xml' === $path ) {
			return self::cacheable( $method, $headers, Free_Library_OPDS_Feed::SEARCH, $feed->search_description(), $request['if_none_match'] );
		}
		if ( 1 === preg_match( '#^file/([1-9][0-9]*)/[^/]+$#', $path, $file ) ) {
			return self::file( (int) $file[1], $method, $headers );
		}

		if ( 1 === preg_match( '#^cover/([1-9][0-9]*)(/small)?$#', $path, $cover ) ) {
			return self::cover( (int) $cover[1], isset( $cover[2] ), $method, $headers, $request['if_none_match'] );
		}

		if ( '' === $path ) {
			$xml = $feed->root();
		} elseif ( 'search' === $path ) {
			$xml = $feed->search( $request['q'], (int) $request['page'] );
		} elseif ( isset( Free_Library_OPDS_Feed::lists()[ $path ] ) ) {
			$xml = $feed->listing( $path, (int) $request['page'] );
		} elseif ( 1 === preg_match( '#^(authors|topics|collections)/([1-9][0-9]*)(/works)?$#', $path, $group ) ) {
			$xml = $feed->group( $group[1], (int) $group[2], isset( $group[3] ), (int) $request['page'] );
		} else {
			return null;
		}
		if ( is_wp_error( $xml ) ) {
			return self::refusal( (int) ( $xml->get_error_data()['status'] ?? 500 ), $headers );
		}
		// A group is one kind of feed or the other; its own link says which.
		$type = 1 === preg_match( '#<link rel="self" [^>]*kind=navigation#', $xml ) ? Free_Library_OPDS_Feed::NAVIGATION : Free_Library_OPDS_Feed::ACQUISITION;
		return self::cacheable( $method, $headers, $type, $xml, $request['if_none_match'] );
	}

	/**
	 * Become the person whose app password came with the request. A browser's
	 * session counts for nothing here.
	 *
	 * @param string               $base    Address of the member's tree.
	 * @param string               $method  Request method.
	 * @param array<string,string> $headers Headers every answer carries.
	 * @return array{status:int,headers:array<string,string>,body:string}|null The refusal, or null once signed in.
	 */
	private static function sign_in( string $base, string $method, array $headers ): ?array {
		$credentials = Free_Library_App_Access::basic_credentials();
		$user        = null === $credentials
			? new WP_Error( 'authentication_required', '', array( 'status' => 401 ) )
			: Free_Library_App_Access::authenticate( $credentials['login'], Free_Library_App_Access::fingerprint( $credentials['password'] ), 'catalogue' );

		if ( ! is_wp_error( $user ) ) {
			wp_set_current_user( $user );
			switch_to_user_locale( $user );
			return null;
		}

		$status = (int) ( $user->get_error_data()['status'] ?? 401 );
		if ( 401 === $status ) {
			$realm                       = (string) preg_replace( '/[\x00-\x1F\x7F"\\\\]+/', ' ', Free_Library_OPDS_Feed::site_name() );
			$headers['WWW-Authenticate'] = 'Basic realm="' . $realm . '", charset="UTF-8"';
			$headers['Link']             = '<' . $base . 'auth.json>; rel="http://opds-spec.org/auth/document"; type="application/opds-authentication+json"';
			return self::answer( $method, 401, $headers, 'application/opds-authentication+json', self::authentication_document( $base ) );
		}
		if ( 429 === $status ) {
			$headers['Retry-After'] = (string) max( 1, (int) ( $user->get_error_data()['retry_after'] ?? 600 ) );
		}
		return self::refusal( $status, $headers );
	}

	/**
	 * Authentication for OPDS 1.0: the Basic flow.
	 *
	 * @param string $base Address of the member's tree.
	 * @return string JSON.
	 */
	private static function authentication_document( string $base ): string {
		return (string) wp_json_encode(
			array(
				'id'             => $base . 'auth.json',
				'title'          => Free_Library_OPDS_Feed::site_name(),
				'authentication' => array(
					array(
						'type'   => 'http://opds-spec.org/auth/basic',
						'labels' => array(
							'login'    => __( 'User name or email', 'free-library' ),
							'password' => __( 'App password', 'free-library' ),
						),
					),
				),
			)
		);
	}

	/**
	 * Check one version again and hand it to the download controller.
	 *
	 * The answer is 404 for what this person may not know about and 403 for
	 * what they see but may not download.
	 *
	 * @param int                  $version_id Version from the address.
	 * @param string               $method     GET or HEAD.
	 * @param array<string,string> $headers    Headers every answer carries.
	 * @return array{status:int,headers:array<string,string>,body:string}
	 */
	private static function file( int $version_id, string $method, array $headers ): array {
		$context = Free_Library_Download_Read_Context::capture();
		$version = is_wp_error( $context ) ? $context : $context->read_version( $version_id );
		if ( is_wp_error( $version ) ) {
			return self::refusal( (int) ( $version->get_error_data()['status'] ?? 500 ), $headers );
		}
		if ( ! Free_Library_Document_Files::is_offered( (array) $version ) ) {
			return self::refusal( 404, $headers );
		}
		$item = $context->read_item( (int) $version->item_id );
		if ( is_wp_error( $item ) ) {
			return self::refusal( (int) ( $item->get_error_data()['status'] ?? 500 ), $headers );
		}
		if ( ! self::may_know( $item ) ) {
			return self::refusal( 404, $headers );
		}
		if ( empty( Free_Library_Policy_Service::decide_item_content_download( $item )['allowed'] ) ) {
			return self::refusal( 403, $headers );
		}

		$download = new WP_REST_Request( $method, '/free-library/v1/downloads/version/' . $version_id );
		$download->set_url_params(
			array(
				'type' => 'version',
				'id'   => $version_id,
			)
		);
		// The controller sends its own, stricter cache headers.
		self::send_headers( array_diff_key( $headers, array( 'Cache-Control' => '' ) ) );
		$refused = ( new Free_Library_REST_Downloads_Controller() )->deliver_to_reading_app( $download );
		return self::refusal( (int) ( $refused->get_error_data()['status'] ?? 500 ), $headers );
	}

	/**
	 * A cover as JPEG, for someone the website would show it to.
	 *
	 * @param int                  $item_id       Item from the address.
	 * @param bool                 $small         Whether the thumbnail is asked for.
	 * @param string               $method        GET or HEAD.
	 * @param array<string,string> $headers       Headers every answer carries.
	 * @param string               $if_none_match The app's tags.
	 * @return array{status:int,headers:array<string,string>,body:string}
	 */
	private static function cover( int $item_id, bool $small, string $method, array $headers, string $if_none_match ): array {
		$context = Free_Library_Download_Read_Context::capture();
		$item    = is_wp_error( $context ) ? $context : $context->read_item( $item_id );
		if ( is_wp_error( $item ) ) {
			return self::refusal( (int) ( $item->get_error_data()['status'] ?? 500 ), $headers );
		}
		if ( ! self::may_know( $item ) ) {
			return self::refusal( 404, $headers );
		}
		$path = Free_Library_OPDS_Cover::jpeg( (object) $item, $small );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A small local file.
		$picture = null === $path ? false : file_get_contents( $path );
		if ( false === $picture ) {
			return self::refusal( 404, $headers );
		}
		return self::cacheable( $method, $headers, 'image/jpeg', $picture, $if_none_match );
	}

	/**
	 * Whether the current user may know that a work exists. A course's material
	 * is not part of the feed.
	 *
	 * @param object $item Stored item row.
	 * @return bool
	 */
	private static function may_know( object $item ): bool {
		$projection = Free_Library_LMS_Projection_Classifier::classify( $item );
		return ! in_array( $projection['kind'], array( 'owned', 'ambiguous' ), true )
			&& Free_Library_Policy_Service::allows_publication_state( $item, get_current_user_id() )
			&& ! empty( Free_Library_Policy_Service::decide_item_metadata_view( $item )['allowed'] );
	}

	/**
	 * Send response headers.
	 *
	 * @param array<string,string> $headers Names and values.
	 */
	private static function send_headers( array $headers ): void {
		foreach ( $headers as $name => $value ) {
			header( $name . ': ' . $value );
		}
	}

	/**
	 * A feed with its entity tag, or 304 when the app already has it.
	 *
	 * @param string               $method        GET or HEAD.
	 * @param array<string,string> $headers       Headers every answer carries.
	 * @param string               $type          Media type.
	 * @param string               $body          Document.
	 * @param string               $if_none_match The app's tags.
	 * @return array{status:int,headers:array<string,string>,body:string}
	 */
	private static function cacheable( string $method, array $headers, string $type, string $body, string $if_none_match ): array {
		$headers['ETag'] = '"' . md5( $body ) . '"';
		// A proxy that compresses the answer marks the tag as weak; it is the same document.
		$known = array_map( static fn( string $tag ): string => preg_replace( '#^\s*(W/)?|\s+$#', '', $tag ) ?? '', explode( ',', $if_none_match ) );
		if ( in_array( $headers['ETag'], $known, true ) ) {
			return array(
				'status'  => 304,
				'headers' => $headers,
				'body'    => '',
			);
		}
		return self::answer( $method, 200, $headers, $type, $body );
	}

	/**
	 * A response with a body; HEAD gets the headers only.
	 *
	 * @param string               $method  GET or HEAD.
	 * @param int                  $status  Status code.
	 * @param array<string,string> $headers Headers every answer carries.
	 * @param string               $type    Media type.
	 * @param string               $body    Body.
	 * @return array{status:int,headers:array<string,string>,body:string}
	 */
	private static function answer( string $method, int $status, array $headers, string $type, string $body ): array {
		$headers['Content-Type']   = str_starts_with( $type, 'image/' ) ? $type : $type . '; charset=UTF-8';
		$headers['Content-Length'] = (string) strlen( $body );
		return array(
			'status'  => $status,
			'headers' => $headers,
			'body'    => 'HEAD' === $method ? '' : $body,
		);
	}

	/**
	 * A plain status with no explanation worth parsing.
	 *
	 * @param int                  $status  Status code.
	 * @param array<string,string> $headers Headers every answer carries.
	 * @return array{status:int,headers:array<string,string>,body:string}
	 */
	private static function refusal( int $status, array $headers ): array {
		return array(
			'status'  => $status,
			'headers' => $headers,
			'body'    => '',
		);
	}
}
