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
 * Makes a JPEG from the cover the website shows, once, beside that cover, where
 * the other derivatives are kept. Says nothing about who is asking.
 */
final class Free_Library_OPDS_Cover {
	/**
	 * Longest side of the large and the small picture.
	 */
	const LARGE = 1200;
	const SMALL = 300;

	/**
	 * The stored cover to convert: the larger one for the large picture, the
	 * thumbnail for the small one, either when the other is missing.
	 *
	 * @param object $item  Stored item row.
	 * @param bool   $small Whether the small picture is wanted.
	 * @return string|null Path of the file, or null when the item has no readable cover.
	 */
	public static function source( object $item, bool $small ): ?string {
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
				return $path;
			}
		}
		return null;
	}

	/**
	 * Path of the JPEG, made now if the cover is new or has changed.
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
		$size   = $small ? self::SMALL : self::LARGE;
		$info   = pathinfo( $source );
		$folder = $info['dirname'] ?? '';
		$target = $folder . '/' . $info['filename'] . '-opds-' . $size . '.jpg';
		// The JPEG carries its source's time: any other time means another cover.
		$made = (int) filemtime( $source );
		if ( is_file( $target ) && filemtime( $target ) === $made ) {
			return $target;
		}

		$editor = wp_get_image_editor( $source );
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
		$saved = $editor->save( $folder . '/' . wp_unique_filename( $folder, 'opds-tmp.jpg' ), 'image/jpeg' );
		remove_filter( 'image_editor_output_format', '__return_empty_array', 1000 );
		if ( is_wp_error( $saved ) ) {
			return null;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Atomic within one storage directory.
		if ( 'image/jpeg' !== $saved['mime-type'] || ! rename( $saved['path'], $target ) ) {
			wp_delete_file( $saved['path'] );
			return null;
		}
		touch( $target, $made ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch -- See above.
		clearstatcache( true, $target );
		return $target;
	}
}
