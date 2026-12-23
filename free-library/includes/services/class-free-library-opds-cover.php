<?php
/**
 * Covers as JPEG files for reading apps, many of which cannot show WebP.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Makes a JPEG from the cover the website shows, once, into a folder of its own.
 * The name is keyed with the site's secret, so it cannot be worked out from the
 * work: the picture is only reached through the feed, after its rights check.
 * Says nothing about who is asking.
 */
final class Free_Library_OPDS_Cover {
	/**
	 * Longest side of the large and the small picture.
	 */
	const LARGE = 1200;
	const SMALL = 300;

	/**
	 * Folder below the Library's upload folder.
	 */
	const FOLDER = 'reading-app-covers';

	/**
	 * Pictures not served for this many days are deleted, at most this many a run.
	 */
	const KEEP_DAYS   = 30;
	const SWEEP_LIMIT = 500;

	/**
	 * Join the Library's daily cleanup.
	 */
	public static function register_hooks(): void {
		add_action( 'free_library_daily_gc', array( self::class, 'sweep' ) );
	}

	/**
	 * The stored cover to convert: the larger one for the large picture, the
	 * thumbnail for the small one, either when the other is missing.
	 *
	 * @param object $item  Stored item row.
	 * @param bool   $small Whether the small picture is wanted.
	 * @return array{reference:string,path:string}|null Null when the item has no readable cover.
	 */
	public static function source( object $item, bool $small ): ?array {
		$references = array( (string) ( $item->og_image_path ?? '' ), (string) ( $item->thumbnail_path ?? '' ) );
		if ( $small ) {
			$references = array_reverse( $references );
		}
		$storage = null;
		foreach ( $references as $reference ) {
			if ( '' === $reference ) {
				continue;
			}
			$storage ??= new Free_Library_Local_Storage( false );
			$path      = (string) $storage->get_path( $reference );
			if ( '' !== $path && is_file( $path ) ) {
				return array(
					'reference' => $reference,
					'path'      => $path,
				);
			}
		}
		return null;
	}

	/**
	 * Path of the JPEG, made now if there is none for this cover yet.
	 *
	 * @param object $item  Stored item row.
	 * @param bool   $small Whether the small picture is wanted.
	 * @return string|null Null when there is no cover or it cannot be converted.
	 */
	public static function jpeg( object $item, bool $small ): ?string {
		$source = self::source( $item, $small );
		if ( null === $source ) {
			return null;
		}
		$folder = ( new Free_Library_Local_Storage() )->guarded_folder( self::FOLDER, true );
		if ( null === $folder ) {
			return null;
		}
		$size = $small ? self::SMALL : self::LARGE;
		// A changed cover has another name, so nothing has to be compared.
		$cover  = implode( '|', array( $source['reference'], (int) filemtime( $source['path'] ), (int) filesize( $source['path'] ), $size ) );
		$target = $folder . hash_hmac( 'sha256', $cover, wp_salt( 'auth' ) ) . '.jpg';
		if ( is_file( $target ) ) {
			// Note that it is in use, at most once a day.
			if ( filemtime( $target ) < time() - DAY_IN_SECONDS ) {
				touch( $target ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch -- The plugin's own folder.
			}
			return $target;
		}

		$editor = wp_get_image_editor( $source['path'] );
		if ( is_wp_error( $editor ) ) {
			return null;
		}
		$dimensions = $editor->get_size();
		// WordPress refuses a resize that would not make the picture smaller.
		if ( max( $dimensions['width'], $dimensions['height'] ) > $size && is_wp_error( $editor->resize( $size, $size, false ) ) ) {
			return null;
		}
		$editor->set_quality( 82 );
		// A site may map JPEG output to another format; these have to stay JPEG.
		add_filter( 'image_editor_output_format', '__return_empty_array', 1000 );
		// Written under a random name too, then moved into place whole.
		$saved = $editor->save( $folder . wp_generate_password( 32, false, false ) . '.jpg', 'image/jpeg' );
		remove_filter( 'image_editor_output_format', '__return_empty_array', 1000 );
		if ( is_wp_error( $saved ) ) {
			return null;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Atomic within one directory.
		if ( 'image/jpeg' !== $saved['mime-type'] || ! rename( $saved['path'], $target ) ) {
			wp_delete_file( $saved['path'] );
			return null;
		}
		return $target;
	}

	/**
	 * Daily cleanup: delete pictures nobody has asked for in a while, and all of
	 * them once reading apps are switched off.
	 */
	public static function sweep(): void {
		$folder = ( new Free_Library_Local_Storage( false ) )->guarded_folder( self::FOLDER, false );
		if ( null === $folder ) {
			return;
		}
		try {
			$files = new FilesystemIterator( $folder, FilesystemIterator::SKIP_DOTS );
		} catch ( UnexpectedValueException $unreadable ) {
			// The rest of the daily cleanup must still run.
			return;
		}
		$enabled = Free_Library_App_Access::enabled();
		$unused  = time() - self::KEEP_DAYS * DAY_IN_SECONDS;
		$left    = $enabled ? self::SWEEP_LIMIT : PHP_INT_MAX;
		foreach ( $files as $file ) {
			// The guard files stay.
			if ( 'jpg' !== $file->getExtension() ) {
				continue;
			}
			try {
				if ( $enabled && $file->getMTime() >= $unused ) {
					continue;
				}
			} catch ( RuntimeException $moved ) {
				// A new picture just got its final name.
				continue;
			}
			wp_delete_file( $file->getPathname() );
			if ( 0 === --$left ) {
				return;
			}
		}
	}
}
