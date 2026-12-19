<?php
/**
 * Canonical physical item-row projection before response enrichment.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Retain only current physical item columns without changing their values. */
final class Free_Library_Item_Row_Projection {
	/**
	 * Canonical columns admitted by the current item schema.
	 *
	 * @var array<string,true>
	 */
	private const KEYS = array(
		'id'                   => true,
		'parent_id'            => true,
		'translation_group_id' => true,
		'language_code'        => true,
		'content_revision'     => true,
		'title'                => true,
		'slug'                 => true,
		'description'          => true,
		'date_display'         => true,
		'date_start'           => true,
		'date_end'             => true,
		'youtube_privacy'      => true,
		'author_id'            => true,
		'status'               => true,
		'date_created'         => true,
		'date_modified'        => true,
		'item_author'          => true,
		'publisher'            => true,
		'container_title'      => true,
		'identifier_1'         => true,
		'identifier_2'         => true,
		'part_detail_1'        => true,
		'part_detail_2'        => true,
		'extent'               => true,
		'is_recommendation'    => true,
		'is_unlisted'          => true,
		'post_to_activity'     => true,
		'tags'                 => true,
		'thumbnail_path'       => true,
		'og_image_path'        => true,
		'access_level'         => true,
		'submission_reason'    => true,
		'menu_order'           => true,
		'lms_mode'             => true,
		'extra_data'           => true,
		'visibility'           => true,
		'sharing_token'        => true,
		'localization_source_hash' => true,
	);

	/**
	 * Project a physical row before callers add response-specific fields.
	 *
	 * @param array<string,mixed> $row Physical item row.
	 * @return array<string,mixed> Values in their original key order.
	 */
	public static function project( array $row ): array {
		return array_intersect_key( $row, self::KEYS );
	}
}
