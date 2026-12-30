<?php
/**
 * The photograph of an account (ADR-0225).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Keeps one small square picture for an account, and shows it wherever WordPress is asked for its avatar. */
final class Free_Library_Account_Photo {

	/** Where the picture lies, below the uploads. */
	const META      = '_free_library_photo';
	const FOLDER    = 'free-library-people';
	const SIDE      = 384;
	const MOST      = 10 * MB_IN_BYTES;
	/** Unpacked, a pixel takes up to sixteen bytes. */
	const PIXELS    = 25_000_000;
	const ADMITTED  = array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif' );
	private const NAMES = '~^' . self::FOLDER . '/[a-f0-9]{32}\.jpg$~D';

	/** Add the hooks. */
	public static function register_hooks(): void {
		add_filter( 'pre_get_avatar_data', array( self::class, 'show' ), 10, 2 );
		add_action( 'delete_user', array( self::class, 'go_with' ) );
	}

	/**
	 * Address of the picture, or null.
	 *
	 * @param int $user Account.
	 */
	public static function url( int $user ): ?string {
		$stored = self::stored( $user );
		$place  = null === $stored ? array( 'error' => true ) : wp_get_upload_dir();
		return ! empty( $place['error'] ) ? null : set_url_scheme( $place['baseurl'] ) . '/' . $stored;
	}

	/**
	 * Whether an account has a picture, also while its address cannot be told.
	 *
	 * @param int $user Account.
	 */
	public static function is_there( int $user ): bool {
		return null !== self::stored( $user );
	}

	/**
	 * Take a picture: its middle as a square, without what the camera wrote into it.
	 *
	 * @param int    $user Account, whose own browser this is.
	 * @param string $file Picture as it was sent.
	 * @return true|WP_Error
	 */
	public static function set( int $user, string $file ) {
		if ( ! Free_Library_Accounts::is_login_session( $user ) ) {
			return Free_Library_Accounts::error( 'session' );
		}
		$size = is_file( $file ) && filesize( $file ) <= self::MOST ? wp_getimagesize( $file ) : false;
		if ( ! is_array( $size ) || ! in_array( $size['mime'], self::ADMITTED, true ) || self::pixels( $file, $size[0] * $size[1] ) > self::PIXELS ) {
			return self::error( 'picture' );
		}
		$place = wp_upload_dir();
		if ( ! empty( $place['error'] ) || ! wp_mkdir_p( $place['basedir'] . '/' . self::FOLDER ) ) {
			return self::error( 'unwritten' );
		}
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$editor = wp_get_image_editor( $file, array( 'mime_type' => $size['mime'] ) );
		if ( is_wp_error( $editor ) ) {
			return self::error( 'picture' );
		}
		$editor->maybe_exif_rotate();
		$is   = $editor->get_size();
		$edge = min( $is['width'], $is['height'] );
		$side = min( $edge, self::SIDE );
		$new  = self::FOLDER . '/' . bin2hex( random_bytes( 16 ) ) . '.jpg';
		$path = $place['basedir'] . '/' . $new;
		// Where a plugin turns every new JPEG into another format, this one stays what its name says.
		add_filter( 'image_editor_output_format', '__return_empty_array', 9999 );
		$made = ! is_wp_error( $editor->crop( intdiv( $is['width'] - $edge, 2 ), intdiv( $is['height'] - $edge, 2 ), $edge, $edge, $side, $side ) )
			&& ! is_wp_error( $editor->set_quality( 86 ) )
			&& ! is_wp_error( $editor->save( $path, 'image/jpeg' ) )
			&& self::without_marks( $path );
		remove_filter( 'image_editor_output_format', '__return_empty_array', 9999 );
		if ( ! $made ) {
			wp_delete_file( $path );
			return self::error( 'picture' );
		}
		// The old picture goes last: a failure on the way leaves the account with one of the two.
		$old = self::stored( $user );
		update_user_meta( $user, self::META, $new );
		if ( self::stored( $user ) !== $new ) {
			wp_delete_file( $path );
			return self::error( 'unwritten' );
		}
		if ( null !== $old ) {
			wp_delete_file( $place['basedir'] . '/' . $old );
		}
		return true;
	}

	/**
	 * The picture goes with its account.
	 *
	 * @param mixed $user Account.
	 */
	public static function go_with( $user ): void {
		self::remove( (int) $user );
	}

	/**
	 * Take the picture away. The file goes first: while it is there, the account still says so.
	 *
	 * @param int $user Account.
	 * @return bool Whether nothing of it is left.
	 */
	public static function remove( int $user ): bool {
		$stored = self::stored( $user );
		if ( null === $stored ) {
			return true;
		}
		$place = wp_upload_dir();
		if ( ! empty( $place['error'] ) ) {
			return false;
		}
		$path = $place['basedir'] . '/' . $stored;
		wp_delete_file( $path );
		clearstatcache( true, $path );
		return ! file_exists( $path ) && delete_user_meta( $user, self::META );
	}

	/**
	 * Answer with the picture where WordPress would ask Gravatar.
	 *
	 * @param mixed $data What is known of the avatar so far.
	 * @param mixed $whom Account, address, post or comment.
	 * @return mixed
	 */
	public static function show( $data, $whom ) {
		if ( ! is_array( $data ) || isset( $data['url'] ) || ! empty( $data['force_default'] ) || ! Free_Library_Accounts::are_looked_after() ) {
			return $data;
		}
		$user = 0;
		if ( is_numeric( $whom ) ) {
			$user = (int) $whom;
		} elseif ( $whom instanceof WP_User ) {
			$user = $whom->ID;
		} elseif ( $whom instanceof WP_Comment ) {
			$user = (int) $whom->user_id;
		} elseif ( $whom instanceof WP_Post ) {
			$user = (int) $whom->post_author;
		} elseif ( is_string( $whom ) && str_contains( $whom, '@' ) ) {
			$user = (int) email_exists( $whom );
		}
		$url = $user > 0 ? self::url( $user ) : null;
		if ( null !== $url ) {
			$data['url']          = $url;
			$data['found_avatar'] = true;
		}
		return $data;
	}

	/**
	 * What is stored for an account, when it can be one of these pictures.
	 *
	 * @param int $user Account.
	 */
	private static function stored( int $user ): ?string {
		$stored = get_user_meta( $user, self::META, true );
		return is_string( $stored ) && 1 === preg_match( self::NAMES, $stored ) ? $stored : null;
	}

	/**
	 * How many pixels a picture unpacks to. ImageMagick unpacks every frame of an animation, each of its own size,
	 * whatever the head of the file says.
	 *
	 * @param string $file  Picture as it was sent.
	 * @param int    $named Pixels that its head names.
	 */
	private static function pixels( string $file, int $named ): int {
		if ( ! class_exists( 'Imagick', false ) ) {
			return $named;
		}
		try {
			$frames = new Imagick();
			$frames->pingImage( $file );
			$all = 0;
			foreach ( $frames as $frame ) {
				$all += $frame->getImageWidth() * $frame->getImageHeight();
			}
			return max( $named, $all );
		} catch ( ImagickException $error ) {
			return PHP_INT_MAX;
		}
	}

	/**
	 * Remove the place, time and camera, which ImageMagick keeps through WordPress.
	 *
	 * @param string $path Picture that was just written.
	 */
	private static function without_marks( string $path ): bool {
		if ( ! class_exists( 'Imagick', false ) ) {
			return true;
		}
		try {
			$picture = new Imagick( $path );
			$picture->stripImage();
			return $picture->writeImage( $path );
		} catch ( ImagickException $error ) {
			return false;
		}
	}

	/**
	 * A refusal in words.
	 *
	 * @param string $code Short name.
	 */
	public static function error( string $code ): WP_Error {
		return 'picture' === $code
			? new WP_Error( 'account_picture', __( 'Choose a JPEG, PNG, WebP or GIF picture of up to 10 MB and 25 megapixels.', 'free-library' ), array( 'status' => 400 ) )
			: new WP_Error( 'account_picture_unwritten', __( 'The picture could not be stored on the server.', 'free-library' ), array( 'status' => 503 ) );
	}
}
