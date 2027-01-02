<?php
/**
 * The page content a Library address prints before its application runs.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The catalogue heading and introduction, as the catalogue shows them.
 *
 * The same site text the application reads from its settings
 * (`presentation`), in the page's language where it is translated, marked
 * with its own language where it is not, exactly as `CatalogueIntro` does.
 *
 * @return array{kind:string,title:string,summary:string,lang:string,manage:bool,hidden:bool}
 */
function free_library_first_paint_catalogue(): array {
	$text = free_library_first_paint_presentation();
	return array(
		'kind'    => 'catalogue',
		'title'   => $text['name'],
		'summary' => $text['summary'],
		'lang'    => $text['lang'],
		'manage'  => function_exists( 'current_user_can' ) && current_user_can( 'manage_options' ),
		'hidden'  => function_exists( 'get_option' ) && (bool) get_option( 'free_library_hide_catalogue_intro', false ),
		'named'   => free_library_first_paint_name_in_bar(),
	);
}

/**
 * Whose work the library presents, as every page shows them.
 *
 * @return array<string,mixed>|null
 */
function free_library_first_paint_person(): ?array {
	try {
		return class_exists( 'Free_Library_Presented_Person' ) ? Free_Library_Presented_Person::shown() : null;
	} catch ( Throwable $error ) {
		unset( $error );
		return null;
	}
}

/**
 * The person whose work the library presents, above the works (PresentedPerson).
 *
 * @return string Escaped markup, or nothing.
 */
function free_library_render_first_paint_person(): string {
	$person = free_library_first_paint_person();
	if ( null === $person || ( '' === $person['photo'] && '' === $person['lines'] ) ) {
		return '';
	}
	return '<section class="free-library-boot__person">'
		. ( '' !== $person['photo'] ? '<img src="' . esc_url( $person['photo'] ) . '" alt="" width="112" height="112" class="free-library-boot__person-photo">' : '' )
		. '<div><h2>' . esc_html( $person['name'] ) . '</h2>'
		. ( '' !== $person['lines'] ? '<p>' . esc_html( $person['lines'] ) . '</p>' : '' )
		// The link to the person's page comes with the application; its line is kept free.
		. ( $person['page'] ? '<span class="free-library-boot__person-more" aria-hidden="true"></span>' : '' )
		. ( '' !== $person['lines'] && is_array( $person['bio_credit'] ?? null ) ? free_library_first_paint_bio_credit( $person['bio_credit'] ) : '' )
		. ( '' !== $person['photo'] && is_array( $person['photo_credit'] ?? null ) ? free_library_first_paint_photo_credit( $person['photo_credit'] ) : '' )
		. '</div></section>';
}

/**
 * Who made the photograph, and under which licence (Credits.tsx).
 *
 * @param array<string,mixed> $credit Photograph credit.
 * @return string Escaped markup.
 */
function free_library_first_paint_photo_credit( array $credit ): string {
	/* translators: 1: who made the photograph, 2: name of a licence, such as "CC BY-SA 4.0". Keep the tags. */
	return free_library_first_paint_credit( __( 'Photograph: <page>%1$s</page>, <licence>%2$s</licence>', 'free-library' ), '' !== (string) ( $credit['by'] ?? '' ) ? (string) $credit['by'] : 'Wikimedia Commons', $credit );
}

/**
 * Which article the text comes from, and under which licence (Credits.tsx).
 *
 * @param array<string,mixed> $credit Biography credit.
 * @return string Escaped markup.
 */
function free_library_first_paint_bio_credit( array $credit ): string {
	$sentence = empty( $credit['changed'] )
		/* translators: 1: title of an article, 2: name of a licence. Keep the tags. */
		? __( 'From the article <page>%1$s</page> in Wikipedia, <licence>%2$s</licence>', 'free-library' )
		/* translators: 1: title of an article, 2: name of a licence. Keep the tags. */
		: __( 'Based on the article <page>%1$s</page> in Wikipedia, <licence>%2$s</licence>', 'free-library' );
	return free_library_first_paint_credit( $sentence, (string) ( $credit['title'] ?? '' ), $credit );
}

/**
 * A credit with its two links.
 *
 * @param string              $sentence Translated sentence with the tags page and licence.
 * @param string              $name     Maker or article.
 * @param array<string,mixed> $credit   Credit with the addresses.
 * @return string Escaped markup.
 */
function free_library_first_paint_credit( string $sentence, string $name, array $credit ): string {
	// Names go into a sentence with tags of its own, so they bring none.
	$plain = static fn( string $value ): string => str_replace( array( '<', '>' ), '', $value );
	$line  = esc_html( sprintf( $sentence, $plain( $name ), $plain( (string) ( $credit['licence'] ?? '' ) ) ) );
	foreach ( array( 'page' => 'page', 'licence' => 'licence_url' ) as $tag => $field ) {
		$to   = esc_url( (string) ( $credit[ $field ] ?? '' ) );
		$line = str_replace(
			array( "&lt;{$tag}&gt;", "&lt;/{$tag}&gt;" ),
			'' !== $to ? array( '<a href="' . $to . '" target="_blank" rel="noopener noreferrer">', '</a>' ) : '',
			$line
		);
	}
	return '<small class="free-library-boot__person-credit">' . $line . '</small>';
}

/**
 * Whether the bar above the page carries the library's name.
 *
 * @return bool
 */
function free_library_first_paint_name_in_bar(): bool {
	return class_exists( 'Free_Library_Account_Menu' ) && Free_Library_Account_Menu::carries_name();
}

/**
 * The library's name and description in the visitor's language.
 *
 * @return array{name:string,summary:string,lang:string} The language only where it differs from the page's.
 */
function free_library_first_paint_presentation(): array {
	$presentation = null;
	try {
		if ( class_exists( 'Free_Library_Public_Presentation' ) && class_exists( 'Free_Library_Catalogue_Site_Text' ) ) {
			$presentation = Free_Library_Public_Presentation::public_projection_for_language( Free_Library_Catalogue_Site_Text::request_language() );
		}
	} catch ( Throwable $error ) {
		unset( $error );
		$presentation = null;
	}
	// Some CLI fixtures load this file without the plugin bootstrap, so the
	// product name helper may not be defined there.
	$title   = null !== $presentation ? $presentation['catalogue_name'] : ( function_exists( 'free_library_product_name' ) ? free_library_product_name() : 'Carlina Library' );
	$summary = null !== $presentation
		? $presentation['catalogue_summary']
		: __( 'Explore books, articles, recordings, and other resources in the library.', 'free-library' );
	$display = null !== $presentation ? $presentation['display_language'] : '';
	$page    = free_library_first_paint_primary_language( free_library_first_paint_page_language() );
	return array(
		'name'    => $title,
		'summary' => $summary,
		'lang'    => '' !== $display && '' !== $page && free_library_first_paint_primary_language( $display ) !== $page ? $display : '',
	);
}

/**
 * The application's bar: shapes for its menu, and the library's name where the bar carries it.
 *
 * @param string $tabs Decorative shapes of the menu.
 * @return string Escaped markup.
 */
function free_library_render_first_paint_bar( string $tabs ): string {
	if ( ! free_library_first_paint_name_in_bar() ) {
		return '<div class="free-library-boot__bar" aria-hidden="true"><div class="free-library-boot__tabs">' . $tabs . '</div></div>';
	}
	$text   = free_library_first_paint_presentation();
	$page   = (int) get_option( 'free_library_page_id' );
	$home   = $page ? (string) get_permalink( $page ) : '';
	$person = free_library_first_paint_person();
	$photo  = null !== $person && '' !== $person['photo'] ? '<img src="' . esc_url( $person['photo'] ) . '" alt="" width="32" height="32" class="free-library-boot__site-photo">' : '';
	$name   = 'class="free-library-boot__name"' . free_library_first_paint_lang_attribute( $text['lang'] ) . '>' . esc_html( $text['name'] );
	return '<div class="free-library-boot__bar free-library-boot__bar--site"><div class="free-library-boot__bar-row">' . $photo
		. ( '' === $home ? "<span {$name}</span>" : '<a href="' . esc_url( $home ) . '" ' . "{$name}</a>" )
		. ( '' === $tabs ? '' : '<div class="free-library-boot__tabs" aria-hidden="true">' . $tabs . '</div>' ) . '</div></div>';
}

/**
 * The item's title, credits and the start of its description, as its page shows them.
 *
 * Printed only when the application starts from the server's own read of
 * the item: the anonymous preload the router offered for this page. The
 * application then shows the same record, so the text it draws is this
 * text; any other visit keeps the skeleton rather than risk a different
 * language or record replacing it.
 *
 * @param mixed $item      The item read offered to the browser.
 * @param mixed $item_read Its offer: requested language and freshness.
 * @return array<string,mixed>|null
 */
function free_library_first_paint_item( $item, $item_read ): ?array {
	if ( ! is_array( $item ) || ! is_array( $item_read ) || ! is_string( $item['title'] ?? null ) || (int) ( $item['id'] ?? 0 ) < 1 ) {
		return null;
	}
	$text_language = '';
	try {
		if ( class_exists( 'Free_Library_Router' ) ) {
			$router = Free_Library_Router::instance();
			// The page is in the prefix language; the item's own text is marked as its own.
			if ( '' !== (string) $router->content_language() ) {
				$text_language = (string) $router->item_text_language();
			}
		}
	} catch ( Throwable $error ) {
		unset( $error );
		$text_language = '';
	}

	$credits = array();
	foreach ( is_array( $item['authors_full'] ?? null ) ? $item['authors_full'] : array() as $row ) {
		if ( ! is_array( $row ) || ! is_string( $row['name'] ?? null ) ) {
			continue;
		}
		$credits[] = array(
			'name'   => is_string( $row['display_name'] ?? null ) && '' !== $row['display_name'] ? $row['display_name'] : $row['name'],
			'role'   => free_library_first_paint_role_label( is_string( $row['role'] ?? null ) ? $row['role'] : '' ),
			// The header links a credit with a public profile; the link's border is part of the line.
			'linked' => free_library_first_paint_credit_linked( $row ),
		);
	}

	$type           = free_library_first_paint_type_slug( $item );
	$readable       = free_library_first_paint_reading_formats( $item );
	$summary        = is_array( $item['content_summary'] ?? null ) ? $item['content_summary'] : array();
	$recommendation = true === ( $item['is_recommendation'] ?? false );
	$reading        = ! $recommendation && 'course' !== $type && 'periodical' !== $type
		&& ( $readable > 0 || true === ( $summary['readable'] ?? false ) );
	$localised      = function_exists( 'free_library_localization_feature_enabled' ) && free_library_localization_feature_enabled();
	$languages      = $localised && is_array( $item['available_languages'] ?? null ) ? count( $item['available_languages'] ) : 0;

	return array(
		'kind'            => 'item',
		'title'           => $item['title'],
		'lang'            => free_library_first_paint_language_tag( $text_language ),
		// A member's recommendation and an unlisted item carry a badge above the title.
		'badge'           => ( $recommendation && 'editorial' !== ( $item['recommendation_kind'] ?? null ) ) || true === ( $item['is_unlisted'] ?? false ),
		'credits'         => $credits,
		'fallback_credit' => $credits ? '' : ( is_string( $item['item_author'] ?? null ) ? $item['item_author'] : '' ),
		'description'     => free_library_first_paint_description( $item['description'] ?? '' ),
		'reading'         => $reading,
		'tiles'           => min( 2, $readable ),
		'editions'        => is_array( $item['sibling_translations'] ?? null ) && array() !== $item['sibling_translations'],
		'choice'          => $languages > 1,
	);
}

/**
 * The start of a description as plain text: 55 words, and never more than 360 characters.
 *
 * Words are counted the way the interface language counts them, so a text
 * without spaces (Japanese, Chinese, Thai) on an English page is one word;
 * the character bound keeps it short there too.
 *
 * @param mixed $description Stored description, possibly HTML.
 * @return string Unescaped plain text.
 */
function free_library_first_paint_description( $description ): string {
	$text = free_library_public_fallback_plain( $description, 55 );
	return mb_strlen( $text ) > 360 ? rtrim( mb_substr( $text, 0, 359 ) ) . '…' : $text;
}

/**
 * Whether the item header links a credit, as `readItemHeader` decides: by its
 * permalink when it has one (an http(s) address without credentials), else by its slug.
 *
 * @param array<int|string,mixed> $row One credit.
 * @return bool
 */
function free_library_first_paint_credit_linked( array $row ): bool {
	if ( is_string( $row['permalink'] ?? null ) && '' !== $row['permalink'] ) {
		$value = trim( $row['permalink'] );
		if ( in_array( strtolower( $value ), array( '', '0', 'null', 'undefined', 'false' ), true ) ) {
			return false;
		}
		$parts = wp_parse_url( $value );
		if ( ! is_array( $parts ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return false;
		}
		return ! isset( $parts['scheme'] ) || in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true );
	}
	return is_string( $row['slug'] ?? null ) && '' !== $row['slug'];
}

/**
 * A contributor role as the item header names it, or '' for an author.
 *
 * @param string $role Stored role slug.
 * @return string
 */
function free_library_first_paint_role_label( string $role ): string {
	$slug = strtolower( trim( $role ) );
	if ( '' === $slug || 'author' === $slug ) {
		return '';
	}
	$known = array(
		'editor'           => __( 'Ed.', 'free-library' ),
		'translator'       => __( 'Translator', 'free-library' ),
		'compiler'         => __( 'Compiler', 'free-library' ),
		'contributor'      => __( 'Contributor', 'free-library' ),
		'corporate_author' => __( 'Corporate author', 'free-library' ),
		'narrator'         => __( 'Narrator', 'free-library' ),
	);
	if ( isset( $known[ $slug ] ) ) {
		return $known[ $slug ];
	}
	// An unknown role keeps its own spelling with a capital first letter (contributorRoleLabel).
	return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( mb_substr( $role, 0, 1 ) ) . mb_substr( $role, 1 ) : ucfirst( $role );
}

/**
 * The item's resource type, as the page reads it.
 *
 * @param array<string,mixed> $item Item read.
 * @return string
 */
function free_library_first_paint_type_slug( array $item ): string {
	// The page reads the first type term only (itemCover.ts), not `type_slug`.
	$types = is_array( $item['terms'] ?? null ) && is_array( $item['terms']['type'] ?? null ) ? $item['terms']['type'] : array();
	$first = $types[0] ?? null;
	return is_array( $first ) && is_string( $first['slug'] ?? null ) ? $first['slug'] : '';
}

/**
 * How many reading formats (PDF, EPUB) the Read panel offers a tile for.
 *
 * The page's own rule (readItemFileLinks with the root scope, then one tile
 * per format): the item's main files and translated documents that are
 * ready, delivered from a known source other than an outside link or
 * YouTube, with an address, and a PDF or EPUB by type or file name. A file
 * row the page cannot admit leaves it with nothing to read.
 *
 * @param array<string,mixed> $item Item read.
 * @return int
 */
function free_library_first_paint_reading_formats( array $item ): int {
	$roles   = array(
		'assets'       => array( 'main', 'dub' ),
		'translations' => array( 'translated_document' ),
	);
	$formats = array();
	foreach ( $roles as $bucket => $allowed ) {
		foreach ( is_array( $item[ $bucket ] ?? null ) ? $item[ $bucket ] : array() as $row ) {
			if ( ! is_array( $row ) || ! in_array( $row['version_role'] ?? null, $allowed, true ) || ! is_string( $row['file_type'] ?? null ) || ! is_string( $row['source_type'] ?? null ) ) {
				return 0;
			}
			if ( isset( $row['readiness_status'] ) && 'ready' !== $row['readiness_status'] ) {
				continue;
			}
			if ( ! in_array( $row['source_type'], array( 'media_library_id', 'local_file', 'google_drive', 'source_object' ), true ) ) {
				continue;
			}
			if ( ! is_string( $row['url'] ?? null ) || '' === trim( $row['url'] ) ) {
				continue;
			}
			$format = free_library_first_paint_reading_format( $row );
			if ( '' !== $format ) {
				$formats[ $format ] = true;
			}
		}
	}
	return count( $formats );
}

/**
 * How the reader shows a file row, 'pdf', 'epub' or '', as getDownloadFormatLabel reads its format.
 *
 * The type decides; a generic type (empty, document, file, book, binary…)
 * leaves it to the file name's extension.
 *
 * @param array<int|string,mixed> $row File row.
 * @return string
 */
function free_library_first_paint_reading_format( array $row ): string {
	$type     = strtolower( trim( explode( ';', is_string( $row['file_type'] ?? null ) ? $row['file_type'] : '' )[0] ) );
	$readable = array(
		'pdf'                                => 'pdf',
		'application/pdf'                    => 'pdf',
		'djvu'                               => 'pdf',
		'image/vnd.djvu'                     => 'pdf',
		'image/x-djvu'                       => 'pdf',
		'epub'                               => 'epub',
		'application/epub'                   => 'epub',
		'application/epub+zip'               => 'epub',
		'mobi'                               => 'epub',
		'application/x-mobipocket-ebook'     => 'epub',
		'azw3'                               => 'epub',
		'application/vnd.amazon.mobi8-ebook' => 'epub',
		'application/x-mobi8-ebook'          => 'epub',
	);
	if ( isset( $readable[ $type ] ) ) {
		return $readable[ $type ];
	}
	$generic = array( '', 'document', 'documents', 'file', 'files', 'resource', 'resources', 'generic', 'binary', 'application/octet-stream', 'binary/octet-stream', 'application/binary', 'application/document', 'application', 'book', 'books', 'ebook', 'ebooks', 'media', 'attachment', 'attachments' );
	if ( ! in_array( $type, $generic, true ) ) {
		return '';
	}
	$name      = is_string( $row['original_filename'] ?? null ) ? $row['original_filename'] : '';
	$extension = strtolower( (string) pathinfo( $name, PATHINFO_EXTENSION ) );
	return $readable[ $extension ] ?? '';
}

/**
 * The language the document element declares, as the application reads it.
 *
 * `language_attributes` is what the theme prints on `<html>`, and the router
 * rewrites it under a language prefix, so this is `document.documentElement.lang`
 * in the browser. The locale is the fallback where WordPress offers no attributes.
 *
 * @return string
 */
function free_library_first_paint_page_language(): string {
	if ( function_exists( 'get_language_attributes' ) && 1 === preg_match( '/\blang=("|\')([^"\']*)\1/i', (string) get_language_attributes( 'html' ), $match ) ) {
		return $match[2];
	}
	$locale = function_exists( 'determine_locale' ) ? determine_locale() : ( function_exists( 'get_locale' ) ? get_locale() : '' );
	return str_replace( '_', '-', (string) $locale );
}

/**
 * The primary subtag of a language tag, in lower case.
 *
 * @param string $tag Language tag.
 * @return string
 */
function free_library_first_paint_primary_language( string $tag ): string {
	$parts = preg_split( '/[-_]/', strtolower( trim( $tag ) ) );
	return is_array( $parts ) ? (string) $parts[0] : '';
}

/**
 * A language tag fit for a `lang` attribute, or ''.
 *
 * @param string $tag Candidate tag.
 * @return string
 */
function free_library_first_paint_language_tag( string $tag ): string {
	return 1 === preg_match( '/\A[A-Za-z]{2,3}(?:-[A-Za-z0-9]{1,8})*\z/', $tag ) ? $tag : '';
}

/**
 * A ` lang="…"` attribute, or nothing.
 *
 * @param mixed $tag Language tag.
 * @return string
 */
function free_library_first_paint_lang_attribute( $tag ): string {
	$tag = is_string( $tag ) ? free_library_first_paint_language_tag( $tag ) : '';
	return '' !== $tag ? ' lang="' . esc_attr( $tag ) . '"' : '';
}

/**
 * The catalogue heading and introduction, where the catalogue draws them.
 *
 * @param array<string,mixed> $content From free_library_first_paint_catalogue().
 * @return string Escaped markup.
 */
function free_library_render_first_paint_intro( array $content ): string {
	$lang    = free_library_first_paint_lang_attribute( $content['lang'] ?? '' );
	$unseen  = '<h1 class="screen-reader-text free-library-boot__hidden"' . $lang . '>' . esc_html( (string) ( $content['title'] ?? '' ) ) . '</h1>';
	$summary = '<p class="free-library-boot__summary"' . $lang . '>' . esc_html( (string) ( $content['summary'] ?? '' ) ) . '</p>';
	if ( ! empty( $content['hidden'] ) ) {
		// The page keeps its heading for screen readers; the books get the room.
		return $unseen;
	}
	// A manager's edit button sits beside the heading and narrows it.
	$tool = ! empty( $content['manage'] ) ? '<span class="free-library-boot__intro-tool" aria-hidden="true"></span>' : '';
	if ( ! empty( $content['named'] ) ) {
		// The name stands in the bar above, so only the description is left.
		return '<header class="free-library-boot__intro free-library-boot__intro--named">' . $unseen . '<div class="free-library-boot__intro-row">' . $summary . $tool . '</div></header>';
	}
	return '<header class="free-library-boot__intro">'
		. '<div class="free-library-boot__intro-row"><h1 class="free-library-boot__title"' . $lang . '>' . esc_html( (string) ( $content['title'] ?? '' ) ) . '</h1>' . $tool . '</div>'
		. $summary . '</header>';
}

/**
 * The item page's grid: title and credits, the Read panel's place, the cover's
 * place and the start of the description, laid out as the page lays them.
 *
 * @param array<string,mixed> $content From free_library_first_paint_item().
 * @param callable            $block   Renders one decorative skeleton block.
 * @return string Escaped markup.
 */
function free_library_render_first_paint_item( array $content, callable $block ): string {
	$reading = ! empty( $content['reading'] );
	$lang    = free_library_first_paint_lang_attribute( $content['lang'] ?? '' );

	$byline = '';
	if ( ! empty( $content['credits'] ) && is_array( $content['credits'] ) ) {
		$names = array();
		$last  = count( $content['credits'] ) - 1;
		foreach ( array_values( $content['credits'] ) as $index => $credit ) {
			$role    = (string) ( $credit['role'] ?? '' );
			$names[] = '<span class="free-library-boot__credit"><span class="free-library-boot__name' . ( ! empty( $credit['linked'] ) ? ' free-library-boot__name--link' : '' ) . '">' . esc_html( (string) ( $credit['name'] ?? '' ) ) . '</span>'
				. ( '' !== $role ? '<span class="free-library-boot__role">(' . esc_html( $role ) . ')</span>' : '' )
				. ( $index < $last ? '<span class="free-library-boot__comma">,</span>' : '' )
				. '</span>';
		}
		$byline = '<div class="free-library-boot__byline"><span class="free-library-boot__by">' . esc_html__( 'by', 'free-library' ) . '</span>' . implode( '', $names ) . '</div>';
	} elseif ( '' !== (string) ( $content['fallback_credit'] ?? '' ) ) {
		$byline = '<div class="free-library-boot__byline free-library-boot__byline--plain">' . esc_html( (string) $content['fallback_credit'] ) . '</div>';
	}

	$title    = (string) ( $content['title'] ?? '' );
	$editions = ! empty( $content['editions'] ) ? '<div class="free-library-boot__editions" aria-hidden="true">' . $block() . '</div>' : '';
	$text     = '' !== $title
		? '<div class="free-library-boot__head-text">'
			. '<h1 class="free-library-boot__item-title"' . $lang . '>' . esc_html( $title ) . '</h1>'
			. '<div class="free-library-boot__credits">' . $byline . '</div>'
			. $editions
			. '</div>'
		// No read of its own to print from: the title's and credits' shapes.
		: '<div class="free-library-boot__head-text" aria-hidden="true">' . $block( 'head-line' ) . $block( 'head-end' ) . $block( 'byline-line' ) . $editions . '</div>';
	$head  = '<div class="free-library-boot__item-head">'
		. '<div class="free-library-boot__badges" aria-hidden="true">' . ( ! empty( $content['badge'] ) ? $block( 'badge' ) : '' ) . '</div>'
		. '<div class="free-library-boot__head-row">'
		. ( $reading ? '<span class="free-library-boot__thumb" aria-hidden="true">' . $block( 'cover' ) . '</span>' : '' )
		. $text
		. '</div>'
		. '</div>';

	$read = '';
	if ( $reading ) {
		$tiles = (int) ( $content['tiles'] ?? 0 );
		$read  = '<div class="free-library-boot__read" aria-hidden="true">'
			. ( $tiles > 0
				? '<div class="free-library-boot__tiles' . ( $tiles > 1 ? ' free-library-boot__tiles--pair' : '' ) . '">' . str_repeat( $block( 'tile' ), $tiles ) . '</div>'
					. '<div class="free-library-boot__buttons">' . $block( 'button' ) . $block( 'button' ) . '</div>'
				: '<div class="free-library-boot__sign-in">' . $block() . $block( 'button' ) . '</div>' )
			. '</div>';
	}

	$description = '';
	if ( '' !== (string) ( $content['description'] ?? '' ) ) {
		$description = '<section class="free-library-boot__description">'
			. '<span aria-hidden="true">' . $block( 'section' ) . '</span>'
			. '<p' . $lang . '>' . esc_html( (string) $content['description'] ) . '</p>'
			. '</section>';
	}

	return ( ! empty( $content['choice'] ) ? '<div class="free-library-boot__choice" aria-hidden="true">' . $block() . '</div>' : '' )
		. '<div class="free-library-boot__crumbs" aria-hidden="true">' . $block( 'crumb' ) . '<span class="free-library-boot__tools">' . str_repeat( $block( 'tool' ), 2 ) . '</span></div>'
		. '<div class="free-library-boot__item-grid' . ( $reading ? ' free-library-boot__item-grid--reading' : '' ) . '">'
		. $head
		. $read
		. '<div class="free-library-boot__item-side" aria-hidden="true">' . $block( 'cover' ) . ( $reading ? '' : str_repeat( $block( 'button' ), 2 ) ) . '</div>'
		. '<div class="free-library-boot__item-body">'
		. '<span aria-hidden="true">' . $block( 'section' ) . $block( 'box' ) . '</span>'
		. $description
		. '</div>'
		. '</div>';
}
