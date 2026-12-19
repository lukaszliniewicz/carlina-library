<?php
/**
 * Native Imagick surface for extension-free PDF-preview fixtures.
 *
 * @package FreeLibraryTests
 */

// phpcs:disable WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- Match the native Imagick API exactly.

/** Loaded only after the fixture proves the real extension is absent. */
final class Imagick {

	const RESOURCETYPE_MEMORY = 1;
	const RESOURCETYPE_MAP    = 2;
	const RESOURCETYPE_DISK   = 3;
	const RESOURCETYPE_THREAD = 4;
	const RESOURCETYPE_TIME   = 5;
	const COLORSPACE_CMYK     = 6;
	const COLORSPACE_SRGB     = 7;
	const ALPHACHANNEL_REMOVE = 8;
	const LAYERMETHOD_FLATTEN = 9;
	const COMPRESSION_JPEG    = 10;

	/**
	 * Record the actual helper's requested resource limits.
	 *
	 * @param int $resource_type Native resource selector.
	 * @param int $limit         Native limit.
	 * @return void
	 */
	public static function setResourceLimit( $resource_type, $limit ) {
		$GLOBALS['pdf_cover_resource_limits'][ (int) $resource_type ] = (int) $limit;
	}

	/**
	 * Accept the native resolution request.
	 *
	 * @param int $x Horizontal resolution.
	 * @param int $y Vertical resolution.
	 * @return void
	 */
	public function setResolution( $x, $y ) {
		unset( $x, $y );
	}

	/**
	 * Record a fallback read without decoding a fixture input.
	 *
	 * @param string $path Local page selector.
	 * @return void
	 */
	public function readImage( $path ) {
		$GLOBALS['pdf_cover_imagick_reads'][] = $path;
	}

	/**
	 * Return the synthetic RGB colour space.
	 *
	 * @return int Colour space.
	 */
	public function getImageColorspace() {
		return self::COLORSPACE_SRGB;
	}

	/**
	 * Preserve the native colour-space operation.
	 *
	 * @param int $value Colour space.
	 * @return void
	 */
	public function setColorspace( $value ) {
		unset( $value );
	}

	/**
	 * Preserve the background request.
	 *
	 * @param string $value Background colour.
	 * @return void
	 */
	public function setImageBackgroundColor( $value ) {
		unset( $value );
	}

	/**
	 * Preserve the alpha-channel request.
	 *
	 * @param int $value Alpha operation.
	 * @return void
	 */
	public function setImageAlphaChannel( $value ) {
		unset( $value );
	}

	/**
	 * Preserve the returned native image.
	 *
	 * @param int $value Layer operation.
	 * @return self Current image.
	 */
	public function mergeImageLayers( $value ) {
		unset( $value );
		return $this;
	}

	/**
	 * Preserve the requested preview dimensions.
	 *
	 * @param int $width  Target width.
	 * @param int $height Target height.
	 * @return void
	 */
	public function thumbnailImage( $width, $height ) {
		unset( $width, $height );
	}

	/**
	 * Preserve the format request.
	 *
	 * @param string $value Image format.
	 * @return void
	 */
	public function setImageFormat( $value ) {
		unset( $value );
	}

	/**
	 * Preserve the compression request.
	 *
	 * @param int $value Native compression selector.
	 * @return void
	 */
	public function setImageCompression( $value ) {
		unset( $value );
	}

	/**
	 * Preserve the quality request.
	 *
	 * @param int $value Compression quality.
	 * @return void
	 */
	public function setImageCompressionQuality( $value ) {
		unset( $value );
	}

	/**
	 * Materialize observable fallback bytes for cleanup and upload assertions.
	 *
	 * @param string $path Exact helper-owned system path.
	 * @return bool Whether the bytes were written.
	 */
	public function writeImage( $path ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Exercise the helper's real system-file lifecycle.
		return false !== file_put_contents( $path, 'generated-jpeg' );
	}

	/**
	 * Preserve the native cleanup call.
	 *
	 * @return void
	 */
	public function clear() {}

	/**
	 * Preserve the native cleanup call.
	 *
	 * @return void
	 */
	public function destroy() {}
}

// phpcs:enable WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
