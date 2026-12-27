<?php
/**
 * Shortcode mounts, initial data and minimal public noscript browsing.
 *
 * @package Free_Library
 */

// Load the common renderers before registering shortcode callbacks.
require_once __DIR__ . '/free-library-public-fallback.php';

require_once __DIR__ . '/core/class-free-library-collection-preview.php';
require_once __DIR__ . '/services/class-free-library-collection-preview-read-service.php';
require_once __DIR__ . '/services/class-free-library-catalogue-seed-service.php';

require_once __DIR__ . '/core/class-free-library-share-link-token.php';

/** Render Library roots while retaining caller-owned read authority. */
class Free_Library_Shortcode {

	/**
	 * Shared shortcode registrar.
	 *
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * Whether an embedded root needs late stylesheet delivery.
	 *
	 * @var bool
	 */
	private static $embed_assets_needed = false;

	/**
	 * Whether this response admitted private, non-cacheable collection markup.
	 *
	 * @var bool
	 */
	private static $collection_response_private = false;

	/**
	 * Return the shared shortcode registrar.
	 *
	 * @return self
	 */
	public static function instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/** Register the main shortcode and response/asset hooks. */
	private function __construct() {
		add_shortcode( FREE_LIBRARY_PREFIX, array( $this, 'render_shortcode' ) );
		add_action( 'template_redirect', array( $this, 'protect_collection_embed_page' ) );
		add_action( 'wp_print_footer_scripts', array( $this, 'print_embed_assets_in_footer' ) );
		add_filter( 'body_class', array( $this, 'filter_reader_body_class' ) );
		add_action( 'wp_head', array( $this, 'print_reader_shell_style' ), 1 );
	}

	/**
	 * Mark the page of a reader address from the first byte.
	 *
	 * The reader hides the site header and takes the screen. It marks the body
	 * and its root itself once it runs; without the same marks on the served
	 * page, the ordinary layout paints first and then gives way.
	 *
	 * @param mixed $classes Body classes.
	 * @return mixed
	 */
	public function filter_reader_body_class( $classes ) {
		if ( is_array( $classes ) && Free_Library_Router::is_reader_document() ) {
			$classes[] = 'free-library-reader-active';
		}
		return $classes;
	}

	/**
	 * Print the reader's first-paint layout rules in the head of a reader address.
	 *
	 * The rules come with the script that withdraws them when the application
	 * never starts, so the page is not left without its site header.
	 *
	 * @return void
	 */
	public function print_reader_shell_style() {
		if ( ! Free_Library_Router::is_reader_document() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A packaged stylesheet; the helper admits only a plain element id and neutralises any closing tag.
		echo free_library_inline_packaged_style( 'free-library-reader-shell.css', 'free-library-reader-shell-first-paint' ) . "\n";
		wp_print_inline_script_tag(
			free_library_reader_shell_guard_script(),
			array(
				'id'         => 'free-library-reader-shell-guard',
				'data-build' => FREE_LIBRARY_PLUGIN_URL . 'build/',
			)
		);
	}

	/**
	 * Build the complete, escaped attribute fragment owned by each app root.
	 *
	 * The attribute-name grammar is deliberately narrower than esc_attr():
	 * callers may add only the root id or lowercase data-* names. Attribute
	 * values and the complete class value are escaped here before the fragment
	 * is returned to the markup boundary.
	 *
	 * @param string                 $classes    Additional CSS classes for the root element.
	 * @param array<array-key,mixed> $attributes Additional id/data-* attributes.
	 * @param string                 $kind       The application root kind marker.
	 * @return string Complete escaped attribute fragment.
	 */
	private function root_attributes( $classes = '', $attributes = array(), $kind = 'react-shadow' ) {
		$class_list = preg_split( '/\s+/', trim( $classes ) );
		$class_list = is_array( $class_list ) ? $class_list : array();
		$class_list = array_filter(
			array_merge(
				$class_list,
				array( 'free-library-app-scope', 'iarf-app', 'iarf-app--free-library', 'free-library-app', 'free-library-app--free-library' )
			)
		);
		$class_list = array_values( array_unique( $class_list ) );

		$defaults   = array(
			'data-iarf-appearance'           => 'v1',
			'data-iarf-product'              => 'free-library',
			'data-iarf-app'                  => 'free-library',
			'data-iarf-product-kind'         => $kind,
			'data-free-library-product'      => 'free-library',
			'data-free-library-app'          => 'free-library',
			'data-free-library-product-kind' => $kind,
		);
		$attributes = array_merge( $defaults, $attributes );

		$rendered = array( 'class="' . esc_attr( implode( ' ', $class_list ) ) . '"' );
		foreach ( $attributes as $name => $value ) {
			if ( ! is_string( $name ) || ! preg_match( '/\A(?:id|data-[a-z0-9]+(?:-[a-z0-9]+)*)\z/', $name ) ) {
				continue;
			}
			$rendered[] = esc_attr( $name ) . '="' . esc_attr( $value ) . '"';
		}

		return implode( ' ', $rendered );
	}

	/**
	 * Deliver late-enqueued embed styles before the shadow-root bootstrap.
	 *
	 * @return void
	 */
	public function print_embed_assets_in_footer() {
		if ( self::$embed_assets_needed ) {
			// Template/widget shortcodes may enqueue after wp_head. Print their
			// registered stylesheet before the footer bootstrap looks it up.
			if ( wp_style_is( 'free-library-react', 'enqueued' ) && ! wp_style_is( 'free-library-react', 'done' ) ) {
				wp_print_styles( 'free-library-react' );
			}
		}
	}

	/**
	 * Render the React app root with initial data and basic public noscript browsing.
	 *
	 * @param array<string,mixed>|string $atts Shortcode attributes; currently unused.
	 * @return string|false Buffered markup, or false if the output buffer is unavailable.
	 */
	public function render_shortcode( $atts ) {
		Free_Library::instance()->enqueue_app_assets();

		$item_slug       = get_query_var( FREE_LIBRARY_PREFIX . '_item_slug' );
		$author_slug     = get_query_var( FREE_LIBRARY_PREFIX . '_author_slug' );
		$collection_slug = get_query_var( FREE_LIBRARY_PREFIX . '_collection_slug' );
		$view            = get_query_var( FREE_LIBRARY_PREFIX . '_view' );

		if ( free_library_should_enqueue_mediaelement_assets() ) {
			free_library_enqueue_mediaelement_assets();
		}

		global $free_library_initial_state;

		$initial_state = array(
			'route'  => 'catalogue',
			'params' => new stdClass(),
			'data'   => $free_library_initial_state,
		);

		if ( $item_slug ) {
			$initial_state['route']  = 'item';
			$initial_state['params'] = array( 'slug' => $item_slug );
		} elseif ( $author_slug ) {
			$initial_state['route']  = 'author';
			$initial_state['params'] = array( 'slug' => $author_slug );
		} elseif ( $collection_slug ) {
			$initial_state['route']  = 'collection';
			$initial_state['params'] = array( 'slug' => $collection_slug );
		} elseif ( $view ) {
			$initial_state['route'] = $view;
		}

		global $free_library_item_read;
		if ( 'item' === $initial_state['route'] ) {
			if ( is_array( $free_library_item_read ) ) {
				$initial_state['item_read'] = $free_library_item_read;
			} else {
				// Signed-in and share-token item reads stay on the server for
				// localization, SEO and fallback; the client fetches its own.
				$initial_state['data'] = null;
			}
		}

		if ( 'catalogue' === $initial_state['route'] && null === $initial_state['data'] ) {
			$initial_state['data'] = $this->catalogue_page_seed();
		}

		wp_localize_script( 'free-library-react', 'freeLibraryInitialState', $initial_state );

		global $free_library_current_entity;
		$fallback_data = free_library_public_fallback_data( $initial_state['route'], $free_library_current_entity ?? null );

		// The first content is printed as text where the application will draw it.
		$first_paint = null;
		if ( in_array( $initial_state['route'], array( 'catalogue', 'recommendations' ), true ) ) {
			$first_paint = free_library_first_paint_catalogue();
		} elseif ( 'item' === $initial_state['route'] && isset( $initial_state['item_read'] ) ) {
			$first_paint = free_library_first_paint_item( $initial_state['data'], $initial_state['item_read'] );
		}

		ob_start();
		?>
		<div
		<?php
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- root_attributes() owns and returns the complete escaped attribute fragment for this app root.
			echo $this->root_attributes( Free_Library_Router::is_reader_document() ? 'free-library-reader-host' : '', array( 'id' => 'free-library-app-root' ) );
		?>
			>
			<?php
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The owned placeholder escapes every projected field and confines basic browsing to noscript.
			echo free_library_render_boot_placeholder( $fallback_data, false, free_library_boot_placeholder_shape( $initial_state['route'] ), $first_paint );
			?>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Seed the React catalogue with the anonymous first-page REST payload.
	 *
	 * The seed covers only the unfiltered public catalogue page:
	 * same page, same page size, same default sort, no
	 * credentials. Any other route state (filters, recommendations, a signed
	 * in principal, a private catalogue, or a failed REST read) returns null
	 * so the client keeps its existing fetch behavior. When localization is
	 * enabled the seed is in the language the client starts in
	 * (Free_Library_Frontend_Assets::catalogue_start_language()). A
	 * language-prefixed listing seeds its own language instead, with each
	 * item's equivalents, exactly as its client reads the page.
	 *
	 * @return array{seed_version:int,items:array<int,mixed>,total:int,pages:int,page:int,lang:string,fresh_until:int}|null
	 */
	private function catalogue_page_seed() {
		$context = Free_Library_Router::catalogue_request_context();
		if ( $context['filtered'] ) {
			return null;
		}
		$localization_enabled = function_exists( 'free_library_localization_feature_enabled' )
			&& free_library_localization_feature_enabled();
		$seed_lang            = '';
		if ( $localization_enabled ) {
			if ( ! function_exists( 'free_library_get_languages' )
				|| ! function_exists( 'free_library_resolve_catalogue_seed_language' ) ) {
				return null;
			}
			// The client starts in this same language, so the seed is the page it asks for.
			$seed_lang = Free_Library_Frontend_Assets::catalogue_start_language();
			if ( '' === $seed_lang ) {
				return null;
			}
			$prefixed = '' !== (string) Free_Library_Router::instance()->content_language();
			return $this->with_preloads( Free_Library_Catalogue_Seed_Service::read( $context['page'], $seed_lang, $prefixed ), $seed_lang );
		}
		return $this->with_preloads( Free_Library_Catalogue_Seed_Service::read( $context['page'], $seed_lang ), $seed_lang );
	}

	/**
	 * Add the facets and highlights the cache already holds to the first-page seed.
	 *
	 * Only the first page of the unfiltered catalogue is seeded, so these are the
	 * reads that page makes next. Nothing is computed for them here.
	 *
	 * @param array<string,mixed>|null $seed Seed from the item service, or null.
	 * @param string                   $lang Language the seed was read in.
	 * @return array<string,mixed>|null Seed with its preloads.
	 */
	private function with_preloads( $seed, string $lang ) {
		if ( ! is_array( $seed ) || 1 !== (int) ( $seed['page'] ?? 0 ) ) {
			return $seed;
		}
		return array_merge( $seed, Free_Library_Catalogue_Seed_Service::read_preloads( $lang ) );
	}

	/**
	 * Protect ordinary shortcode posts before a theme sends response headers.
	 *
	 * @return void
	 */
	public function protect_collection_embed_page() {
		$post = get_queried_object();
		if ( is_singular() && $post instanceof WP_Post && has_shortcode( $post->post_content, FREE_LIBRARY_PREFIX . '_collection' ) ) {
			self::mark_collection_response_private();
		}
	}

	/** Dynamic shortcodes may render too late for headers; keep their neutral fallback. */
	private static function mark_collection_response_private(): bool {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		if ( ! headers_sent() ) {
			nocache_headers();
			header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
			self::$collection_response_private = true;
		}
		return self::$collection_response_private;
	}

	/**
	 * Render a bounded collection mount with an admitted public preview or neutral fallback.
	 *
	 * @param array<string,mixed>|string $atts Raw WordPress shortcode attributes.
	 * @return string Escaped collection mount or a finite invalid-selection message.
	 */
	public function render_collection_shortcode( $atts ) {
		$response_private          = self::mark_collection_response_private();
		self::$embed_assets_needed = true;
		Free_Library::instance()->enqueue_app_assets();

		$atts    = shortcode_atts(
			array(
				'id'          => 0,
				'display'     => 'list', // List or carousel layout.
				'view'        => 'default', // Regular or compact cards.
				'width'       => 'content', // Content width or viewport width.
				'show_header' => 'true',
				'share_token' => '',
				'limit'       => '',
				'item_ids'    => '',
			),
			$atts,
			FREE_LIBRARY_PREFIX . '_collection'
		);
		$preview = Free_Library_Collection_Preview::parse( $atts['limit'], $atts['item_ids'] );
		if ( null === $preview ) {
			return '<p role="alert">' . esc_html__( 'The collection preview settings are invalid.', 'free-library' ) . '</p>';
		}
		$collection_id = intval( $atts['id'] );
		if ( ! $collection_id ) {
			return '';
		}
		$display     = in_array( $atts['display'], array( 'list', 'carousel' ), true ) ? $atts['display'] : 'list';
		$view        = in_array( $atts['view'], array( 'default', 'compact' ), true ) ? $atts['view'] : 'default';
		$width       = '90vw' === $atts['width'] ? '90vw' : 'content';
		$show_header = rest_sanitize_boolean( $atts['show_header'] );
		$share_token = (string) free_library_without_link_token( sanitize_text_field( $atts['share_token'] ) );

		$library_page_id = (int) get_option( 'free_library_page_id', 0 );
		$library_url     = $library_page_id > 0 ? get_permalink( $library_page_id ) : '';
		$fallback_data   = array(
			'title'         => '',
			'catalogue_url' => is_string( $library_url ) ? $library_url : '',
			'entries'       => array(),
		);
		$public_preview  = $response_private && '' === $share_token
			? Free_Library_Collection_Preview_Read_Service::read( $collection_id, $preview )
			: null;
		if ( null !== $public_preview ) {
			$fallback_data['title']      = $show_header ? $public_preview['title'] : '';
			$fallback_data['summary']    = $show_header ? $public_preview['description'] : '';
			$fallback_data['more_url']   = $public_preview['permalink'];
			$fallback_data['more_label'] = null !== $preview['limit'] || null !== $preview['item_ids'] ? __( 'View all', 'free-library' ) : __( 'View collection', 'free-library' );
			foreach ( $public_preview['items'] as $item ) {
				$fallback_data['entries'][] = array(
					'title' => $item['title'],
					'url'   => $item['permalink'],
				);
			}
		}

		return '<div ' . $this->root_attributes(
			'free-library-embedded-collection free-library-app-scope',
			array(
				'data-collection-id' => $collection_id,
				'data-display'       => $display,
				'data-view'          => $view,
				'data-width'         => $width,
				'data-show-header'   => $show_header ? 'true' : 'false',
				'data-share-token'   => $share_token,
				'data-limit'         => $preview['limit'] ?? '',
				'data-item-ids'      => null === $preview['item_ids'] ? '' : implode( ',', $preview['item_ids'] ),
			)
		) . '>' . free_library_render_boot_placeholder( $fallback_data, true ) . '</div>';
	}

	/**
	 * Render an item mount whose client retains canonical read authority.
	 *
	 * @param array<string,mixed>|string $atts Raw WordPress shortcode attributes.
	 * @return string Escaped item mount, or an empty string without an identity.
	 */
	public function render_item_shortcode( $atts ) {
		self::$embed_assets_needed = true;
		Free_Library::instance()->enqueue_app_assets();

		$atts    = shortcode_atts(
			array(
				'id'          => 0,
				'share_token' => '',
			),
			$atts,
			FREE_LIBRARY_PREFIX . '_item'
		);
		$item_id = intval( $atts['id'] );
		if ( ! $item_id ) {
			return '';
		}
		$share_token = (string) free_library_without_link_token( sanitize_text_field( $atts['share_token'] ) );
		return '<div ' . $this->root_attributes(
			'free-library-embedded-item free-library-app-scope',
			array(
				'data-item-id'     => $item_id,
				'data-share-token' => $share_token,
			)
		) . '>' . free_library_render_boot_placeholder( array( 'catalogue_url' => free_library_get_catalogue_url() ), true ) . '</div>';
	}
}
