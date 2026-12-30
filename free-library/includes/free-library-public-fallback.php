<?php
/**
 * Minimal no-JavaScript public browsing and the React loading placeholder.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/free-library-first-paint.php';

/**
 * Prepare only the fields admitted to basic anonymous browsing.
 *
 * Item detail requires the current canonical entity and its anonymous decision.
 * Index rows come from the existing public query helpers. Actor-specific author
 * and collection detail payloads never become a public fallback projection.
 *
 * @param mixed $route Current route.
 * @param mixed $entity Current canonical router entity, retained on the server.
 * @return array<string,mixed> Minimal public projection, or neutral navigation.
 */
function free_library_public_fallback_data( $route, $entity ) {
	// Some CLI fixtures load this file without the plugin bootstrap, so the
	// product name helper may not be defined there.
	$data = array(
		'title'         => function_exists( 'free_library_product_name' ) ? free_library_product_name() : 'Carlina Library',
		'summary'       => '',
		'catalogue_url' => '',
		'entries'       => array(),
		'toc'           => array(),
		'previous_url'  => '',
		'next_url'      => '',
	);
	try {
		$data['catalogue_url'] = free_library_get_catalogue_url();
		$language              = class_exists( 'Free_Library_Catalogue_Site_Text' ) ? Free_Library_Catalogue_Site_Text::request_language() : '';
		$presentation          = class_exists( 'Free_Library_Public_Presentation' ) ? Free_Library_Public_Presentation::public_projection_for_language( $language ) : null;
		if ( is_array( $presentation ) ) {
			$data['title']   = $presentation['catalogue_name'];
			$data['summary'] = $presentation['catalogue_summary'];
		}
		if ( 'catalogue' === $route ) {
			// The same setting as for the catalogue that JavaScript draws.
			$data['intro_hidden'] = function_exists( 'get_option' ) && (bool) get_option( 'free_library_hide_catalogue_intro', false );

			$context = Free_Library_Router::catalogue_request_context();
			if ( $context['filtered'] ) {
				return $data;
			}
			$page   = $context['page'];
			$result = free_library_get_public_catalogue_items_for_seo_result(
				array(
					'limit'                   => 11,
					'offset'                  => ( $page - 1 ) * 10,
					'exclude_recommendations' => true,
					'top_level'               => true,
				)
			);
			if ( $result['query_failed'] ) {
				return $data;
			}
			foreach ( array_slice( $result['items'], 0, 10 ) as $item ) {
				$data['entries'][] = array(
					'title'       => $item['title'] ?? '',
					'description' => $item['description'] ?? '',
					'url'         => free_library_get_item_public_url( $item ),
				);
			}
			$data['previous_url'] = $page > 1 ? ( $page > 2 ? add_query_arg( 'fl_page', $page - 1, $data['catalogue_url'] ) : $data['catalogue_url'] ) : '';
			$data['next_url']     = count( $result['items'] ) > 10 ? add_query_arg( 'fl_page', $page + 1, $data['catalogue_url'] ) : '';
		} elseif ( 'item' === $route && is_array( $entity ) && 'view' === ( $entity['type'] ?? null ) && is_array( $entity['data'] ?? null ) && ! empty( $entity['data']['missing'] ) ) {
			// The not-found item view keeps its catalogue link.
			$data['title']   = __( 'Item not found', 'free-library' );
			$data['summary'] = '';
		} elseif ( 'item' === $route && is_array( $entity ) && 'item' === ( $entity['type'] ?? null ) ) {
			$item = $entity['data'] ?? null;
			if ( ! is_object( $item ) && ! is_array( $item ) ) {
				return $data;
			}
			$canonical = (array) $item;
			if ( (int) ( $canonical['id'] ?? 0 ) < 1 || ! isset( $canonical['status'], $canonical['visibility'], $canonical['access_level'] ) ) {
				return $data;
			}
			$decision = free_library_item_public_detail_indexability_result( $canonical );
			if ( $decision['query_failed'] || ! $decision['indexable'] ) {
				return $data;
			}
			// Use canonical public metadata, never an actor's working translation.
			$data['title']   = $canonical['title'] ?? '';
			$data['summary'] = $canonical['description'] ?? '';
			$content_language = null;
			try {
				if ( class_exists( 'Free_Library_Router' ) ) {
					$router           = Free_Library_Router::instance();
					$content_language = $router->content_language();
				}
			} catch ( Throwable $error ) {
				// A partial host or an older router simply has no prefix language.
				$content_language = null;
			}
			$initial_state    = $GLOBALS['free_library_initial_state'] ?? null;
			if ( null !== $content_language && is_array( $initial_state )
				&& sanitize_text_field( (string) ( $initial_state['resolved_language'] ?? '' ) ) === $content_language
				&& empty( $initial_state['fallback_used'] ) ) {
				// A prefixed equivalent renders its published localized title and
				// description in the no-JavaScript fallback too.
				$data['title']   = (string) ( $initial_state['title'] ?? $data['title'] );
				$data['summary'] = (string) ( $initial_state['description'] ?? $data['summary'] );
			}
			$toc             = free_library_get_item_public_toc_state( $canonical );
			$data['toc']     = is_array( $toc ) && is_array( $toc['entries'] ?? null ) ? $toc['entries'] : array();
		} elseif ( 'authors' === $route ) {
			$data['title'] = __( 'Authors', 'free-library' );
			$result        = free_library_get_public_authors_for_seo_result( 100 );
			if ( $result['query_failed'] ) {
				return $data;
			}
			foreach ( $result['authors'] as $author ) {
				$data['entries'][] = array(
					'title' => $author['name'] ?? '',
					'url'   => free_library_get_author_permalink( $author['slug'] ?? '' ),
				);
			}
		} elseif ( 'author' === $route && is_array( $entity ) && 'author' === ( $entity['type'] ?? null ) && is_array( $entity['data'] ?? null ) ) {
			$author = $entity['data'];
			$data['title'] = $author['name'] ?? '';
			$bio           = (string) ( $author['bio'] ?? '' );
			$credit_line   = '';
			if ( '' !== trim( $bio ) && class_exists( 'Free_Library_People_Lookup' ) ) {
				$credits     = ( new Free_Library_People_Lookup() )->credits( (int) ( $author['id'] ?? 0 ) );
				$credit_line = Free_Library_People_Lookup::credit_line( $credits['bio_credit'] ?? null );
			}
			// Its slashes go when it is printed.
			$data['summary'] = trim( wp_strip_all_tags( $bio ) );
			$data['credit']  = $credit_line;
		} elseif ( 'collections' === $route ) {
			$data['title'] = __( 'Collections', 'free-library' );
			foreach ( free_library_get_public_collections_for_seo( 100 ) as $collection ) {
				$data['entries'][] = array(
					'title'       => $collection['title'] ?? '',
					'description' => $collection['description'] ?? '',
					'url'         => free_library_get_collection_permalink( $collection['slug'] ?? '' ),
				);
			}
		}
	} catch ( Throwable ) {
		// Optional basic browsing must neither break React bootstrap nor retain
		// a partially prepared list after an unavailable authority or read.
		$data['entries'] = array();
		$data['toc']     = array();
	}
	return $data;
}

/**
 * Return plain, bounded public text without HTML or a noscript closing tag.
 *
 * @param mixed $value Public text before admission.
 * @param int   $words Optional word bound; zero retains the complete title.
 * @return string Escaped plain text.
 */
function free_library_public_fallback_text( $value, $words = 0 ) {
	return esc_html( free_library_public_fallback_plain( $value, $words ) );
}

/**
 * Return plain, bounded public text before escaping.
 *
 * @param mixed $value Public text before admission.
 * @param int   $words Optional word bound; zero retains the complete text as given.
 * @return string Unescaped plain text; callers escape it at their markup boundary.
 */
function free_library_public_fallback_plain( $value, $words = 0 ) {
	if ( ! is_string( $value ) ) {
		return '';
	}
	$value = stripslashes( $value );
	return $words > 0 ? wp_trim_words( wp_strip_all_tags( $value, true ), $words, '…' ) : $value;
}

/**
 * Render labels from a bounded, verified published tree without file locators.
 *
 * @param array<int,mixed> $entries Published entries.
 * @return string Escaped native list.
 */
function free_library_render_public_fallback_toc( $entries ) {
	$html = '<ul>';
	foreach ( $entries as $entry ) {
		if ( ! is_array( $entry ) || ! is_string( $entry['label'] ?? null ) || '' === trim( $entry['label'] ) ) {
			continue;
		}
		$html .= '<li>' . free_library_public_fallback_text( $entry['label'] );
		if ( ! empty( $entry['children'] ) && is_array( $entry['children'] ) ) {
			$html .= free_library_render_public_fallback_toc( $entry['children'] );
		}
		$html .= '</li>';
	}
	return $html . '</ul>';
}

/**
 * Render the limited public view inside a native noscript boundary.
 *
 * @param array<string,mixed> $data Public fallback projection.
 * @param bool                $embedded Whether the mount is inside another page.
 * @return string No-JavaScript markup; no interactive app controls or covers.
 */
function free_library_render_public_fallback( $data, $embedded = false ) {
	$heading = $embedded ? 'h3' : 'h1';
	$title   = free_library_public_fallback_text( $data['title'] ?? '' );
	$html    = '<section class="free-library-public-fallback">';
	$hidden  = ! empty( $data['intro_hidden'] );
	if ( '' !== $title ) {
		// Hidden or not, a page has its heading for screen readers.
		$html .= '<' . $heading . ( $hidden ? ' class="screen-reader-text"' : '' ) . '>' . $title . '</' . $heading . '>';
	}
	$html   .= '<p>' . esc_html__( 'Enable JavaScript for the interactive Library. Basic public browsing is available below.', 'free-library' ) . '</p>';
	$summary = free_library_public_fallback_text( $data['summary'] ?? '', 55 );
	if ( '' !== $summary && ! $hidden ) {
		$html .= '<p>' . $summary . '</p>';
	}
	$credit = free_library_public_fallback_text( $data['credit'] ?? '' );
	if ( '' !== $credit && ! $hidden ) {
		$html .= '<p>' . $credit . '</p>';
	}
	if ( ! empty( $data['entries'] ) && is_array( $data['entries'] ) ) {
		$html .= '<ul>';
		foreach ( $data['entries'] as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}
			$title = free_library_public_fallback_text( $entry['title'] ?? '' );
			$url   = is_string( $entry['url'] ?? null ) ? esc_url( $entry['url'] ) : '';
			$html .= '<li>' . ( '' !== $url ? '<a href="' . $url . '">' . $title . '</a>' : $title );
			$text  = free_library_public_fallback_text( $entry['description'] ?? '', 24 );
			if ( '' !== $text ) {
				$html .= '<p>' . $text . '</p>';
			}
			$html .= '</li>';
		}
		$html .= '</ul>';
	}
	if ( ! empty( $data['toc'] ) && is_array( $data['toc'] ) ) {
		$html .= '<details><summary>' . esc_html__( 'Table of contents', 'free-library' ) . '</summary>' . free_library_render_public_fallback_toc( $data['toc'] ) . '</details>';
	}
	foreach ( array(
		'previous_url'  => __( 'Previous page', 'free-library' ),
		'next_url'      => __( 'Next page', 'free-library' ),
		'catalogue_url' => __( 'Browse all public items', 'free-library' ),
	) as $key => $label ) {
		$url = is_string( $data[ $key ] ?? null ) ? esc_url( $data[ $key ] ) : '';
		if ( '' !== $url ) {
			$html .= '<p><a href="' . $url . '">' . esc_html( $label ) . '</a></p>';
		}
	}
	$more_url = is_string( $data['more_url'] ?? null ) ? esc_url( $data['more_url'] ) : '';
	if ( '' !== $more_url ) {
		$html .= '<p><a href="' . $more_url . '">' . free_library_public_fallback_text( $data['more_label'] ?? '' ) . '</a></p>';
	}
	return $html . '</section>';
}

/**
 * Return one packaged stylesheet without comments and needless white space.
 *
 * White space is removed only around braces, semicolons, commas, a child
 * combinator and after a declaration's colon, where CSS never needs it; it
 * stays around + and - (calc() and an+b need it there) and in selectors.
 *
 * @param mixed $file File name below assets/css.
 * @return string Minified CSS, or '' when the file is unreadable or empty.
 */
function free_library_packaged_css( $file ) {
	$css_path = __DIR__ . '/../assets/css/' . basename( is_string( $file ) ? $file : '' );
	$css      = is_file( $css_path ) && is_readable( $css_path ) ? (string) file_get_contents( $css_path ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A packaged local stylesheet, not a remote request.
	$css      = trim( (string) preg_replace( array( '#/\*.*?\*/#s', '/\s+/' ), array( '', ' ' ), $css ) );
	$css      = (string) preg_replace( array( '/\s*([{};,>])\s*/', '/:\s+/', '/;}/' ), array( '$1', ':', '}' ), $css );
	return $css;
}

/**
 * Return packaged stylesheets as one inline style element.
 *
 * @param string|array<int,string> $file File name below assets/css, or several, printed in order.
 * @param string                   $id   Optional element id: lower-case letters, digits and hyphens.
 * @return string The style element, or an empty string when no file is readable and non-empty.
 */
function free_library_inline_packaged_style( $file, $id = '' ) {
	$css = implode( '', array_map( 'free_library_packaged_css', is_array( $file ) ? array_values( $file ) : array( $file ) ) );
	if ( '' === $css ) {
		return '';
	}
	$id = 1 === preg_match( '/\A[a-z][a-z0-9-]*\z/', (string) $id ) ? ' id="' . $id . '"' : '';
	return '<style' . $id . '>' . str_replace( '</', '<\\/', $css ) . '</style>';
}

/**
 * Return the script that gives a reader address back to the site when the reader never takes over.
 *
 * A reader address is served laid out for the reader, with the site header
 * hidden. The application undoes that itself when it fails; this covers the
 * cases in which it cannot: its script does not arrive or stops before it
 * mounts, the template holds no application at all, or the application
 * starts and the reader still never runs. A reader that has run owns the
 * marks from then on: its style element (READER_SHELL_STYLE_ID in
 * src/components/reader/readerShell.ts) is the sign. Withdrawing the marks
 * early is harmless, because a reader that mounts later sets them again.
 * The script element names the build directory in `data-build`.
 *
 * @return string JavaScript source.
 */
function free_library_reader_shell_guard_script() {
	return <<<'JS'
	(function () {
		var doc = document;
		var script = doc.currentScript || doc.getElementById('free-library-reader-shell-guard');
		var build = (script && script.getAttribute('data-build')) || '';
		function root() {
			return doc.getElementById('free-library-app-root');
		}
		function readerRan() {
			return !!doc.getElementById('free-library-reader-shell-styles');
		}
		function release() {
			var host = root();
			if (readerRan()) {
				return;
			}
			if (doc.body) {
				doc.body.classList.remove('free-library-reader-active');
			}
			if (host) {
				host.classList.remove('free-library-reader-host');
			}
		}
		function releaseUnlessStarted() {
			var host = root();
			if (!host || !host.shadowRoot) {
				release();
			}
		}
		function ready() {
			if (!root()) {
				release();
				return;
			}
			// The application mounts as the document becomes ready.
			window.setTimeout(releaseUnlessStarted, 4000);
			// A stalled request keeps `load` from ever firing.
			window.setTimeout(release, 30000);
		}
		function loaded() {
			// Everything the first view asked for has arrived.
			window.setTimeout(release, 4000);
		}
		window.addEventListener('error', function (event) {
			var target = event.target;
			var source = (target && 'SCRIPT' === target.tagName && target.src) || event.filename || '';
			if (build && 0 === source.indexOf(build)) {
				releaseUnlessStarted();
			}
		}, true);
		if ('loading' === doc.readyState) {
			doc.addEventListener('DOMContentLoaded', ready);
		} else {
			ready();
		}
		if ('complete' === doc.readyState) {
			loaded();
		} else {
			window.addEventListener('load', loaded);
		}
	})();
	JS;
}

/**
 * Choose the boot skeleton shape for the server-rendered route.
 *
 * @param mixed $route Route the application starts on.
 * @return string One of catalogue, item, workspace, reader or page.
 */
function free_library_boot_placeholder_shape( $route ) {
	if ( 'item' === $route ) {
		return 'item';
	}
	if ( 'my-library' === $route ) {
		return 'workspace';
	}
	if ( 'reader' === $route ) {
		return 'reader';
	}
	if ( in_array( $route, array( 'catalogue', 'recommendations', 'collections', 'collection', 'authors', 'author' ), true ) ) {
		return 'catalogue';
	}
	return 'page';
}

/**
 * Render the skeleton a JavaScript client sees until the application paints.
 *
 * The catalogue and an item page print their first content as real text
 * where the application draws it (free-library-first-paint.php), so the
 * page has its heading on screen before the application's script has run;
 * the application then draws the same text in the same place. Everything
 * else is decorative shapes, hidden from assistive technology; the loading
 * status is announced on its own. The CSS (the shared part and the shape's
 * own) is printed with every mount because a discarded earlier render (an
 * excerpt or SEO pass) must not leave the visible one unstyled.
 *
 * @param string                   $shape       One of catalogue, item, workspace, reader, page (any other of the application's own) or compact (a card among other content).
 * @param array<string,mixed>|null $first_paint Content from free_library_first_paint_catalogue() or _item().
 * @return string Escaped status, content, decorative shapes and their inline CSS.
 */
function free_library_render_boot_skeleton( $shape, $first_paint = null ) {
	$shape = in_array( $shape, array( 'catalogue', 'item', 'workspace', 'reader', 'page', 'compact' ), true ) ? $shape : 'compact';
	$kind  = is_array( $first_paint ) ? ( $first_paint['kind'] ?? '' ) : '';
	$block = static function ( $modifier = '' ) {
		return '<span class="free-library-boot__block' . ( '' !== $modifier ? ' free-library-boot__' . $modifier : '' ) . '"></span>';
	};
	$card  = '<div class="free-library-boot__card">' . $block( 'cover' ) . '<div class="free-library-boot__lines">' . str_repeat( $block(), 3 ) . '</div></div>';
	$bar   = '';
	if ( in_array( $shape, array( 'catalogue', 'item' ), true ) ) {
		$bar = free_library_render_first_paint_bar( str_repeat( $block(), 5 ) );
	} elseif ( in_array( $shape, array( 'workspace', 'page' ), true ) && free_library_first_paint_name_in_bar() ) {
		// My Library has the name without the menu.
		$bar = free_library_render_first_paint_bar( 'page' === $shape ? str_repeat( $block(), 5 ) : '' );
	}
	if ( 'item' === $shape ) {
		// Without the server's own read the page keeps its shapes: a book's, the common case.
		$content = 'item' === $kind ? $first_paint : array(
			'title'   => '',
			'reading' => true,
			'tiles'   => 2,
		);
		$body    = $bar . '<div class="free-library-boot__item">' . free_library_render_first_paint_item( $content, $block ) . '</div>';
	} elseif ( 'workspace' === $shape ) {
		$body = $bar . '<div class="free-library-boot__page" aria-hidden="true"><div class="free-library-boot__workspace">'
			. '<div class="free-library-boot__workspace-nav">' . str_repeat( $block(), 6 ) . '</div>'
			. '<div class="free-library-boot__rows">' . str_repeat( $block(), 6 ) . '</div>'
			. '</div></div>';
	} elseif ( 'reader' === $shape ) {
		// The sheet the reader itself shows while a book loads.
		$body = '<div aria-hidden="true"><div class="free-library-boot__sheet">' . str_repeat( $block(), 10 ) . '</div></div>';
	} elseif ( 'catalogue' === $shape ) {
		$intro = 'catalogue' === $kind
			? free_library_render_first_paint_intro( $first_paint )
			: '<div aria-hidden="true">' . $block( 'heading' ) . $block( 'lead' ) . '</div>';
		$body  = $bar . '<div class="free-library-boot__page"><div class="free-library-boot__columns">'
			. '<div class="free-library-boot__sidebar" aria-hidden="true">' . str_repeat( $block(), 5 ) . '</div>'
			. '<div class="free-library-boot__main">' . $intro . ( 'catalogue' === $kind ? free_library_render_first_paint_person() : '' )
			. '<div class="free-library-boot__browse" aria-hidden="true">' . $block( 'search' ) . $block( 'hint' ) . $block( 'toolbar' )
			. '<div class="free-library-boot__cards">' . str_repeat( $card, 6 ) . '</div></div></div>'
			. '</div></div>';
	} else {
		$body = $bar . '<div aria-hidden="true">' . $card . '</div>';
	}
	return free_library_inline_packaged_style( array( 'free-library-boot.css', 'free-library-boot-' . $shape . '.css' ) ) . '<div class="free-library-loading free-library-boot free-library-boot--' . $shape . '">'
		. '<span class="free-library-boot__label" role="status">' . esc_html__( 'Loading Library...', 'free-library' ) . '</span>'
		. $body . '</div>';
}

/**
 * Show a loading skeleton to JavaScript clients before React is ready.
 *
 * @param array<string,mixed>      $data        Public no-JavaScript projection.
 * @param bool                     $embedded    Whether the root is an embedded preview.
 * @param string                   $shape       Skeleton shape; embeds default to compact.
 * @param array<string,mixed>|null $first_paint First content printed as text, if any.
 * @return string Loading skeleton and a non-painting native fallback.
 */
function free_library_render_boot_placeholder( $data, $embedded = false, $shape = '', $first_paint = null ) {
	return free_library_render_boot_skeleton( '' !== $shape ? $shape : ( $embedded ? 'compact' : 'catalogue' ), $first_paint )
		. '<noscript><style>.free-library-app-scope > .free-library-loading{display:none}</style>'
		. free_library_render_public_fallback( $data, $embedded ) . '</noscript>';
}
