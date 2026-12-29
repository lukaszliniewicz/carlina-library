<?php
/**
 * Item and comment card presentation for the optional activity integration.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Render an allowlisted icon with admitted attributes.
 *
 * @param mixed $name Raw name input.
 * @param mixed $class Raw class input.
 * @param mixed $attrs Raw attrs input.
 * @return string
 */
function free_library_render_lucide_icon( $name, $class = '', $attrs = array() ) {
		$name  = is_scalar( $name ) ? sanitize_key( $name ? $name : 'book-alt' ) : 'book-alt';
		$icons = array(
			'admin-links'    => '<path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71" /><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71" />',
			'arrow-left-alt' => '<path d="m15 18-6-6 6-6" />',
			'book-alt'       => '<path d="m16 6 4 14" /><path d="M12 6v14" /><path d="M8 8v12" /><path d="M4 4v16" />',
			'download'       => '<path d="M12 15V3" /><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" /><path d="m7 10 5 5 5-5" />',
			'edit'           => '<path d="M21.174 6.812a1 1 0 0 0-3.986-3.987L3.842 16.174a2 2 0 0 0-.5.83l-1.321 4.352a.5.5 0 0 0 .623.622l4.353-1.32a2 2 0 0 0 .83-.497z" /><path d="m15 5 4 4" />',
			'external'       => '<path d="M15 3h6v6" /><path d="M10 14 21 3" /><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6" />',
			'plus'           => '<path d="M5 12h14" /><path d="M12 5v14" />',
			'shortcode'      => '<path d="m16 18 6-6-6-6" /><path d="m8 6-6 6 6 6" />',
			'trash'          => '<path d="M10 11v6" /><path d="M14 11v6" /><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6" /><path d="M3 6h18" /><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2" />',
			'upload'         => '<path d="M12 3v12" /><path d="m17 8-5-5-5 5" /><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />',
			'video-alt3'     => '<path d="m16 13 5.223 3.482a.5.5 0 0 0 .777-.416V7.87a.5.5 0 0 0-.752-.432L16 10.5" /><rect x="2" y="6" width="14" height="12" rx="2" />',
			'wordpress'      => '<rect width="18" height="18" x="3" y="3" rx="2" ry="2" /><circle cx="9" cy="9" r="2" /><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21" />',
		);

		if ( ! isset( $icons[ $name ] ) ) {
			$name = 'book-alt';
		}

		$class         = is_scalar( $class ) ? (string) $class : '';
		$default_attrs = array(
			'class'           => trim( 'free-library-icon free-library-icon-' . $name . ' ' . $class ),
			'xmlns'           => 'http://www.w3.org/2000/svg',
			'width'           => '1em',
			'height'          => '1em',
			'viewBox'         => '0 0 24 24',
			'fill'            => 'none',
			'stroke'          => 'currentColor',
			'stroke-width'    => '2',
			'stroke-linecap'  => 'round',
			'stroke-linejoin' => 'round',
			'aria-hidden'     => 'true',
			'focusable'       => 'false',
		);

		$allowed_attrs = array(
			'class'           => true,
			'xmlns'           => true,
			'width'           => true,
			'height'          => true,
			'viewBox'         => true,
			'fill'            => true,
			'stroke'          => true,
			'stroke-width'    => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
			'aria-hidden'     => true,
			'focusable'       => true,
		);
		$safe_attrs    = array();
		$attrs         = is_array( $attrs ) ? $attrs : array();

		foreach ( $attrs as $attr => $value ) {
			if ( ! is_string( $attr ) || null === $value || false === $value || ! is_scalar( $value ) ) {
				continue;
			}

			$is_dynamic_accessibility_attr = (bool) preg_match(
				'/\A(?:aria|data)-[a-z][a-z0-9]*(?:-[a-z0-9]+)*\z/D',
				$attr
			);
			if ( ! isset( $allowed_attrs[ $attr ] ) && ! $is_dynamic_accessibility_attr ) {
				continue;
			}

			if ( 'class' === $attr ) {
				$value = trim( $default_attrs['class'] . ' ' . (string) $value );
			}
			$safe_attrs[ $attr ] = $value;
		}

		$attrs     = array_merge( $default_attrs, $safe_attrs );
		$attr_html = '';

		foreach ( $attrs as $attr => $value ) {
			$attr_html .= ' ' . esc_attr( $attr ) . '="' . esc_attr( (string) $value ) . '"';
		}

		return '<svg' . $attr_html . '>' . $icons[ $name ] . '</svg>';
}

/**
 * Reader-language presentation values for one item activity card.
 *
 * A published equivalent supplies the title, description and prefixed URL in
 * the reader's language. Without one, the stored item is shown as it is, with
 * its own content language marked. An English or unlocalised request returns
 * null, so the card keeps the exact markup and bytes it has today.
 *
 * @param int                 $item_id  Canonical item ID.
 * @param array<string,mixed> $item     Raw item row.
 * @param string              $language Resolved launch language, or an empty string for English.
 * @return array{lang:string,title?:string,description?:string,url?:string,title_lang?:string}|null
 */
function free_library_activity_card_presentation( int $item_id, array $item, string $language ): ?array {
	if ( $item_id < 1 || '' === $language || ! class_exists( 'Free_Library_Public_Equivalents' ) ) {
		return null;
	}

	$source = Free_Library_Public_Equivalents::source_language( $item );
	$source = '' !== $source ? $source : 'en';

	$text = Free_Library_Public_Equivalents::published_text( $item_id, $language );
	if ( null !== $text && '' !== trim( wp_strip_all_tags( $text['title'] ) ) ) {
		$equivalents = Free_Library_Public_Equivalents::for_item_id( $item_id );
		// A translation may keep the work's original title; it stays in the item's language.
		$kept_title = trim( $text['title'] ) === trim( stripslashes( (string) ( $item['title'] ?? '' ) ) );
		return array(
			'title'       => $text['title'],
			'description' => $text['description'],
			'url'         => is_string( $equivalents[ $language ] ?? null ) ? $equivalents[ $language ] : '',
			'lang'        => $language,
			'title_lang'  => $kept_title ? $source : $language,
		);
	}

	return array( 'lang' => $source );
}

/**
 * Get HTML for a single item card for the BuddyPress activity stream.
 *
 * @param mixed      $item         The item data object/array.
 * @param array<string,mixed>|null $presentation Optional reader-language values:
 *                                 title, description, url, lang and title_lang. Omitted or
 *                                 null renders the stored item exactly as before.
 * @return string HTML for the activity card.
 */
function free_library_get_activity_card_html( $item, ?array $presentation = null ) {
	if ( ! $item ) {
		return '';
	}

	// Ensure object.
	$item     = (object) $item;
	$item_id  = (int) $item->id;
	$item_url = free_library_get_item_public_url( $item );
	if ( ! $item_url ) {
		$projection = Free_Library_LMS_Projection_Classifier::classify( $item );
		if ( in_array( $projection['kind'], array( 'owned', 'ambiguous' ), true ) ) {
			return '';
		}
		$item_url = free_library_get_item_permalink( $item_id );
	}

	// A published equivalent decides its own URL and text; the stored item is the rest.
	$presentation = is_array( $presentation ) ? $presentation : array();
	if ( isset( $presentation['url'] ) && is_string( $presentation['url'] ) && '' !== trim( $presentation['url'] ) ) {
		$item_url = $presentation['url'];
	}
	$lang_tag        = static function ( $value ): string {
		return is_string( $value ) && 1 === preg_match( '/\A[a-z]{2,3}(?:-[a-z0-9]{1,8})*\z/iD', trim( $value ) ) ? strtolower( trim( $value ) ) : '';
	};
	$lang            = $lang_tag( $presentation['lang'] ?? null );
	$lang_attr       = '' !== $lang ? ' lang="' . esc_attr( $lang ) . '"' : '';
	$title_lang      = $lang_tag( $presentation['title_lang'] ?? null );
	$title_lang      = '' !== $title_lang ? $title_lang : $lang;
	$title_lang_attr = '' !== $title_lang ? ' lang="' . esc_attr( $title_lang ) . '"' : '';
	$title     = isset( $presentation['title'] ) && is_string( $presentation['title'] ) && '' !== trim( $presentation['title'] )
		? $presentation['title']
		: stripslashes( (string) $item->title );

	// 1. Determine Context
	$is_recommendation = ! empty( $item->is_recommendation ) && Free_Library_Recommendations::are_used();

	// 2. Image Logic (High Res)
	$thumbnail_src = '';
	if ( ! empty( $item->thumbnail_path ) ) {
		$thumbnail_src = free_library_get_local_file_url( $item->thumbnail_path );
	}

	// 3. Text Logic
	$reason_html = '';
	if ( $is_recommendation && 'community' === Free_Library_Recommendations::kind( $item ) && ! empty( $item->submission_reason ) ) {
		// Quote mark included in CSS now for cleaner HTML.
		$reason_text = wp_trim_words( strip_tags( stripslashes( $item->submission_reason ) ), 40, '...' );
		$reason_html = '<div class="fl-bp-card-reason">' . esc_html( $reason_text ) . '</div>';
	}

	$raw_desc = isset( $presentation['description'] ) && is_string( $presentation['description'] )
		? wp_strip_all_tags( $presentation['description'] )
		: ( ! empty( $item->description ) ? strip_tags( stripslashes( $item->description ) ) : '' );
	// If there is a recommendation reason, show less description.
	$desc_limit = $reason_html ? 20 : 40;
	$desc_text  = wp_trim_words( $raw_desc, $desc_limit, '...' );

	$desc_html = '';
	if ( ! empty( $desc_text ) ) {
		// Changed label to "Description" and structure for better styling.
		$desc_html = '<div class="fl-bp-card-desc-group"><div class="fl-bp-card-context-label">' . __( 'Description', 'free-library' ) . '</div><div class="fl-bp-card-desc"' . $lang_attr . '>' . esc_html( $desc_text ) . '</div></div>';
	}

	// 4. Meta Data
	$meta_line = array();
	if ( ! empty( $item->item_author ) ) {
		$meta_line[] = esc_html( stripslashes( $item->item_author ) );
	}
	if ( ! empty( $item->date_display ) ) {
		$year = substr( $item->date_display, 0, 4 );
		if ( is_numeric( $year ) ) {
			$meta_line[] = $year;
		}
	}
	$meta_text = implode( ' • ', $meta_line );

	$badge_label = 'editorial' === Free_Library_Recommendations::kind( $item ) ? Free_Library_Recommendations::presentation( $item )['label'] : ( $is_recommendation ? __( 'Recommended', 'free-library' ) : __( 'New Resource', 'free-library' ) );
	$badge_class = $is_recommendation ? 'recomm' : 'item';

	// HTML Construction - CONCATENATED STRING to prevent wpautop <p> insertion.
	$html = '<div class="fl-bp-card">';

	// Image Column.
	$html .= '<a href="' . esc_url( $item_url ) . '" class="fl-bp-card-thumb" aria-hidden="true" tabindex="-1">';
	if ( $thumbnail_src ) {
		$html .= '<img src="' . esc_url( $thumbnail_src ) . '" alt="' . esc_attr( $title ) . '">';
	} else {
		$html .= '<div class="fl-bp-card-placeholder">' . free_library_render_lucide_icon( 'book-alt' ) . '</div>';
	}
	$html .= '</a>';

	// Content Column.
	$html .= '<div class="fl-bp-card-content">';
	$html .= '<span class="fl-bp-card-badge ' . $badge_class . '">' . esc_html( $badge_label ) . '</span>';
	$html .= '<h4 class="fl-bp-card-title"' . $title_lang_attr . '><a href="' . esc_url( $item_url ) . '" class="fl-bp-card-link">' . esc_html( $title ) . '</a></h4>';

	if ( $meta_text ) {
		$html .= '<div class="fl-bp-card-meta">' . $meta_text . '</div>';
	}

	if ( $reason_html ) {
		$html .= $reason_html;
	}

	if ( $desc_html ) {
		$html .= $desc_html;
	}

	$html .= '</div>'; // End Content.
	$html .= '</div>'; // End Card.

	return $html;
}

/**
 * Get HTML for a single comment/review card for the BuddyPress activity stream.
 * Upgraded to use the modern .fl-bp-card structure and styling.
 *
 * @param mixed $comment  Raw comment input.
 * @param mixed $item_obj Optional parent item row the caller already read.
 * @return string
 */
function free_library_get_comment_activity_card_html( $comment, $item_obj = null ) {
	if ( ! $comment ) {
		return '';
	}

	if ( null === $item_obj ) {
		global $wpdb;
		$db_manager  = Free_Library_Database::instance();
		$items_table = $db_manager->get_table_name( 'items' );
		$item_obj    = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $items_table, $comment->item_id ) );
	}

	if ( ! $item_obj ) {
		return '';
	}

	$item     = (object) $item_obj;
	$item_url = free_library_get_item_permalink( $item->id );

	// Determine Context.
	$is_review   = ( 'review' === $comment->type );
	$badge_label = $is_review ? __( 'Review', 'free-library' ) : __( 'Comment', 'free-library' );
	$badge_class = $is_review ? 'recomm' : 'item';

	// Image Logic.
	$thumbnail_src = '';
	if ( ! empty( $item->thumbnail_path ) ) {
		$thumbnail_src = free_library_get_local_file_url( $item->thumbnail_path );
	}

	// Meta Data (Author & Year).
	$meta_line = array();
	if ( ! empty( $item->item_author ) ) {
		$meta_line[] = esc_html( stripslashes( $item->item_author ) );
	}
	if ( ! empty( $item->date_display ) ) {
		$year = substr( $item->date_display, 0, 4 );
		if ( is_numeric( $year ) ) {
			$meta_line[] = $year;
		}
	}
	$meta_text = implode( ' • ', $meta_line );

	// Star Rating.
	$stars_html = '';
	if ( $is_review && $comment->rating > 0 ) {
		$rating_label = sprintf(
			/* translators: 1: rating, 2: maximum rating. */
			__( '%1$d out of %2$d stars', 'free-library' ),
			(int) $comment->rating,
			5
		);
		$stars_html  .= '<div class="fl-bp-card-rating" role="img" aria-label="' . esc_attr( $rating_label ) . '" style="color: #fbbf24; font-size: 18px; margin-bottom: 12px; display: flex; gap: 2px;">';
		for ( $i = 1; $i <= 5; $i++ ) {
			$stars_html .= ( $i <= $comment->rating ) ? '★' : '<span style="color: #cbd5e1;">★</span>';
		}
		$stars_html .= '</div>';
	}

	// Comment Text.
	$comment_text = wp_trim_words( strip_tags( (string) $comment->content ), 40, '...' );
	$reason_html  = '<div class="fl-bp-card-reason">' . esc_html( $comment_text ) . '</div>';

	// Build the final DOM structure.
	$html = '<div class="fl-bp-card">';

	// Image Column.
	$html .= '<a href="' . esc_url( $item_url ) . '" class="fl-bp-card-thumb" aria-hidden="true" tabindex="-1">';
	if ( $thumbnail_src ) {
		$html .= '<img src="' . esc_url( $thumbnail_src ) . '" alt="' . esc_attr( stripslashes( $item->title ) ) . '">';
	} else {
		$html .= '<div class="fl-bp-card-placeholder">' . free_library_render_lucide_icon( 'book-alt' ) . '</div>';
	}
	$html .= '</a>';

	// Content Column.
	$html .= '<div class="fl-bp-card-content">';
	$html .= '<span class="fl-bp-card-badge ' . $badge_class . '">' . esc_html( $badge_label ) . '</span>';
	$html .= '<h4 class="fl-bp-card-title"><a href="' . esc_url( $item_url ) . '" class="fl-bp-card-link">' . esc_html( stripslashes( $item->title ) ) . '</a></h4>';

	if ( $meta_text ) {
		$html .= '<div class="fl-bp-card-meta">' . $meta_text . '</div>';
	}

	$html .= $stars_html;
	$html .= $reason_html;

	// View Thread Action Link.
	$html .= '<div style="margin-top: auto; padding-top: 8px;">';
	$html .= '<a href="' . esc_url( $item_url . '#comment-' . $comment->id ) . '" style="font-size: 13px; font-weight: 700; color: #2563eb; text-decoration: none;">' . __( 'Read Full Thread', 'free-library' ) . ' &rarr;</a>';
	$html .= '</div>';

	$html .= '</div>';
	$html .= '</div>';

	return $html;
}
