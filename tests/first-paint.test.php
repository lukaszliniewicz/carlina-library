<?php
/**
 * The content a Library address prints as text before its application runs.
 *
 * @package Free_Library_Tests
 */

declare(strict_types=1);

// phpcs:disable WordPress.Files.FileName, Universal.Files.SeparateFunctionsFromOO.Mixed, Generic.Files.OneObjectStructurePerFile.MultipleFound -- The established dotted test entrypoint isolates WordPress function/class fakes in one CLI process.

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['first_paint_locale']       = 'de_DE';
$GLOBALS['first_paint_presentation'] = null;
$GLOBALS['first_paint_router']       = array(
	'content' => '',
	'text'    => '',
);
$GLOBALS['first_paint_asserts']      = 0;
$GLOBALS['first_paint_html_lang']    = null;
$GLOBALS['first_paint_manager']      = false;
$GLOBALS['first_paint_localised']    = true;
$GLOBALS['first_paint_named']        = false;
$GLOBALS['first_paint_page']         = 0;

/**
 * Preserve a synthetic translated label.
 *
 * @param string $value Fixture value.
 * @param string $domain Fixture domain.
 * @return string Observed fixture result.
 */
function __( $value, $domain = '' ) {
	unset( $domain );
	return $value; }
/**
 * The synthetic page of the library.
 *
 * @param string $name Fixture option.
 * @return mixed Observed fixture result.
 */
function get_option( $name ) {
	return 'free_library_page_id' === $name ? $GLOBALS['first_paint_page'] : false; }
/**
 * The address of the synthetic page.
 *
 * @param int $page Fixture page.
 * @return string Observed fixture result.
 */
function get_permalink( $page ) {
	return "https://books.example.org/?page_id={$page}&a=1"; }
/**
 * Escape synthetic plain text.
 *
 * @param mixed $value Fixture value.
 * @return string Observed fixture result.
 */
function esc_html( $value ) {
	return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' ); }
/**
 * Escape a synthetic attribute.
 *
 * @param mixed $value Fixture value.
 * @return string Observed fixture result.
 */
function esc_attr( $value ) {
	return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' ); }
/**
 * Translate and escape synthetic text.
 *
 * @param string $value Fixture value.
 * @param string $domain Fixture domain.
 * @return string Observed fixture result.
 */
function esc_html__( $value, $domain = '' ) {
	unset( $domain );
	return esc_html( $value ); }
/**
 * Reject unsafe URL schemes in the fixture.
 *
 * @param string $value Fixture value.
 * @return string Observed fixture result.
 */
function esc_url( $value ) {
	return preg_match( '~^(?:https?://|/)~', $value ) ? esc_html( $value ) : ''; }
/**
 * Provide plain fixture text.
 *
 * @param string $value Fixture value.
 * @param bool   $breaks Fixture breaks.
 * @return string Observed fixture result.
 */
function wp_strip_all_tags( $value, $breaks = false ) {
	unset( $breaks );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- This is the isolated wp_strip_all_tags fake itself.
	return trim( strip_tags( $value ) ); }
/**
 * Bound plain fixture text.
 *
 * @param string $value Fixture value.
 * @param int    $words Fixture words.
 * @param string $more Fixture more.
 * @return string Observed fixture result.
 */
function wp_trim_words( $value, $words, $more ) {
	$parts = preg_split( '/\s+/', trim( $value ) );
	return count( $parts ) > $words ? implode( ' ', array_slice( $parts, 0, $words ) ) . $more : $value;
}
/**
 * Return the synthetic page locale.
 *
 * @return string Observed fixture result.
 */
function determine_locale() {
	return $GLOBALS['first_paint_locale']; }
/**
 * Return the document element's synthetic attributes, as a filtered `language_attributes`.
 *
 * @param string $doctype Fixture doctype.
 * @return string Observed fixture result.
 */
function get_language_attributes( $doctype = 'html' ) {
	unset( $doctype );
	$lang = $GLOBALS['first_paint_html_lang'] ?? str_replace( '_', '-', $GLOBALS['first_paint_locale'] );
	return 'dir="ltr" lang="' . $lang . '"'; }
/**
 * Parse a fixture URL.
 *
 * @param string $url Fixture URL.
 * @return mixed Observed fixture result.
 */
function wp_parse_url( $url ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- This is the isolated wp_parse_url fake itself.
	return parse_url( $url ); }
/**
 * Whether the synthetic visitor manages the site.
 *
 * @param string $capability Fixture capability.
 * @return bool Observed fixture result.
 */
function current_user_can( $capability ) {
	return 'manage_options' === $capability && $GLOBALS['first_paint_manager']; }
/**
 * Whether localisation is on in the fixture.
 *
 * @return bool Observed fixture result.
 */
function free_library_localization_feature_enabled() {
	return $GLOBALS['first_paint_localised']; }

// phpcs:disable Generic.Classes.DuplicateClassName -- Isolated fakes for the plugin's own classes.
/**
 * Synthetic answer to whether the theme leaves the name to the bar.
 */
final class Free_Library_Account_Menu {
	/**
	 * Whether the bar carries the name.
	 *
	 * @return bool Observed fixture result.
	 */
	public static function carries_name() {
		return $GLOBALS['first_paint_named']; }
}
/**
 * Synthetic site text for the request.
 */
final class Free_Library_Catalogue_Site_Text {
	/**
	 * The requested language.
	 *
	 * @return string Observed fixture result.
	 */
	public static function request_language() {
		return 'de'; }
}
/**
 * Synthetic public presentation.
 */
final class Free_Library_Public_Presentation {
	/**
	 * The projection the application's settings carry.
	 *
	 * @param string $language Requested language.
	 * @return mixed Observed fixture result.
	 */
	public static function public_projection_for_language( $language ) {
		if ( 'de' !== $language ) {
			throw new RuntimeException( 'The page asks for its own language.' );
		}
		if ( 'throw' === $GLOBALS['first_paint_presentation'] ) {
			throw new RuntimeException( 'Unreadable presentation.' );
		}
		return $GLOBALS['first_paint_presentation'];
	}
}
/**
 * Synthetic router with a prefix and the item's text language.
 */
final class Free_Library_Router {
	/**
	 * The router.
	 *
	 * @return self Observed fixture result.
	 */
	public static function instance() {
		return new self(); }
	/**
	 * The prefix language, or ''.
	 *
	 * @return string Observed fixture result.
	 */
	public function content_language() {
		return $GLOBALS['first_paint_router']['content']; }
	/**
	 * The language the item's own text is in.
	 *
	 * @return string Observed fixture result.
	 */
	public function item_text_language() {
		return $GLOBALS['first_paint_router']['text']; }
}
// phpcs:enable Generic.Classes.DuplicateClassName

require_once dirname( __DIR__ ) . '/free-library/includes/free-library-public-fallback.php';

/**
 * Stop the isolated fixture on an unmet invariant.
 *
 * @param bool   $condition Fixture condition.
 * @param string $message Fixture message.
 * @return void Observed fixture result.
 */
function first_paint_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- CLI assertion diagnostics, not WordPress file storage.
		fwrite( STDERR, 'FAIL: ' . $message . "\n" );
		exit( 1 ); }
	++$GLOBALS['first_paint_asserts'];
}

/**
 * The markup before the native fallback.
 *
 * @param string $html Placeholder markup.
 * @return string The markup a JavaScript client paints, without its stylesheet.
 */
function first_paint_visible( string $html ): string {
	$at   = strpos( $html, '<noscript>' );
	$html = false === $at ? $html : substr( $html, 0, $at );
	// The inline stylesheet names every class; only the markup after it counts.
	$end = strpos( $html, '</style>' );
	return false === $end ? $html : substr( $html, $end + 8 );
}

$fallback = array(
	'title'   => 'Fallback title',
	'summary' => 'Fallback summary',
);

// Catalogue: the heading and introduction the catalogue shows, as text.
$GLOBALS['first_paint_presentation'] = 'throw';
$default                             = free_library_first_paint_catalogue();
first_paint_assert( 'Carlina Library' === $default['title'] && 0 === strpos( $default['summary'], 'Explore books' ) && '' === $default['lang'], 'Without readable site text the catalogue prints its own default heading and introduction.' );

$GLOBALS['first_paint_presentation'] = array(
	'catalogue_name'    => 'Freie <Bibliothek> & "Archiv"',
	'catalogue_summary' => '</p><script>alert(1)</script>',
	'display_language'  => 'de',
);
$translated                          = free_library_first_paint_catalogue();
first_paint_assert( '' === $translated['lang'], 'Site text in the page language carries no language mark.' );
$html    = free_library_render_boot_placeholder( $fallback, false, 'catalogue', $translated );
$visible = first_paint_visible( $html );
first_paint_assert( false !== strpos( $visible, '<h1 class="free-library-boot__title">Freie &lt;Bibliothek&gt; &amp; &quot;Archiv&quot;</h1>' ), 'The catalogue heading is printed as escaped text.' );
first_paint_assert( false !== strpos( $visible, '<p class="free-library-boot__summary">&lt;/p&gt;&lt;script&gt;alert(1)&lt;/script&gt;</p>' ) && false === strpos( $visible, '<script>' ), 'The introduction is printed as escaped text.' );
first_paint_assert( 1 === substr_count( $visible, '<h1' ) && false === strpos( $visible, 'free-library-boot__heading' ) && false === strpos( $visible, 'free-library-boot__lead' ), 'The real heading replaces its skeleton shape.' );
$without = free_library_render_first_paint_intro( array( 'hidden' => true ) + $translated );
first_paint_assert( 1 === substr_count( $without, '<h1' ) && false !== strpos( $without, 'screen-reader-text' ) && false === strpos( $without, 'free-library-boot__summary' ), 'Switched off, the introduction leaves only a heading for screen readers.' );
$intro_at  = strpos( $visible, '<header class="free-library-boot__intro">' );
$browse_at = strpos( $visible, '<div class="free-library-boot__browse" aria-hidden="true">' );
first_paint_assert( false !== $intro_at && false !== $browse_at && $intro_at < $browse_at && false === strpos( substr( $visible, $intro_at, $browse_at - $intro_at ), 'aria-hidden' ), 'The printed text is exposed to assistive technology; the shapes after it are not.' );
first_paint_assert( 1 === substr_count( $html, '<noscript>' ) && false !== strpos( $html, '<noscript><style>.free-library-app-scope > .free-library-loading{display:none}</style><section class="free-library-public-fallback"><h1>Fallback title</h1>' ), 'Without JavaScript the native fallback still replaces the boot content.' );

$GLOBALS['first_paint_presentation'] = array(
	'catalogue_name'    => 'Carlina Library',
	'catalogue_summary' => 'Explore the library.',
	'display_language'  => 'en',
);
$untranslated                        = free_library_first_paint_catalogue();
first_paint_assert( 'en' === $untranslated['lang'], 'Site text not yet translated keeps its own language.' );
$visible = first_paint_visible( free_library_render_boot_placeholder( $fallback, false, 'catalogue', $untranslated ) );
first_paint_assert( false !== strpos( $visible, '<h1 class="free-library-boot__title" lang="en">Carlina Library</h1>' ) && false !== strpos( $visible, '<p class="free-library-boot__summary" lang="en">Explore the library.</p>' ), 'Both the heading and the introduction carry the mark.' );
$GLOBALS['first_paint_locale'] = 'en_GB';
first_paint_assert( '' === free_library_first_paint_catalogue()['lang'], 'English text on an English page carries no mark, whatever the region.' );
// A member whose own locale is English on /hu/library/: the document says Hungarian, as the router set it.
$GLOBALS['first_paint_locale']    = 'en_US';
$GLOBALS['first_paint_html_lang'] = 'hu';
first_paint_assert( 'en' === free_library_first_paint_catalogue()['lang'], 'The page language is the document\'s, not the visitor\'s locale.' );
$GLOBALS['first_paint_html_lang']                    = 'de-DE';
$GLOBALS['first_paint_presentation']['display_language'] = 'de';
first_paint_assert( '' === free_library_first_paint_catalogue()['lang'], 'German text on a document declared German carries no mark.' );
$GLOBALS['first_paint_html_lang']                        = null;
$GLOBALS['first_paint_presentation']['display_language'] = 'en';
$GLOBALS['first_paint_locale']                           = 'de_DE';
$GLOBALS['first_paint_presentation']['display_language'] = 'en"><script>';
$hostile = free_library_first_paint_catalogue();
first_paint_assert( false === strpos( free_library_render_first_paint_intro( $hostile ), 'lang=' ), 'A malformed language is never printed as an attribute.' );

first_paint_assert( false === strpos( free_library_render_first_paint_intro( $untranslated ), 'intro-tool' ), 'A visitor\'s heading has the row to itself.' );
$GLOBALS['first_paint_manager'] = true;
first_paint_assert( false !== strpos( free_library_render_first_paint_intro( free_library_first_paint_catalogue() ), '</h1><span class="free-library-boot__intro-tool" aria-hidden="true"></span></div>' ), 'A manager\'s heading leaves room for the edit button beside it.' );
$GLOBALS['first_paint_manager'] = false;

// A theme without a header: the bar carries the name, on the page of an item as well.
$GLOBALS['first_paint_named'] = true;
$named                        = first_paint_visible( free_library_render_boot_placeholder( $fallback, false, 'catalogue', free_library_first_paint_catalogue() ) );
first_paint_assert( 1 === substr_count( $named, '>Carlina Library</span><div class="free-library-boot__tabs" aria-hidden="true">' ), 'The name is printed in the bar, readable for everybody, before the shapes of the menu.' );
first_paint_assert( 1 === substr_count( $named, '<h1' ) && false !== strpos( $named, '<h1 class="screen-reader-text' ) && false !== strpos( $named, 'Explore the library.</p>' ), 'The page keeps a heading for screen readers and shows the description.' );
first_paint_assert( false !== strpos( first_paint_visible( free_library_render_boot_skeleton( 'item' ) ), 'free-library-boot__name' ) && false === strpos( first_paint_visible( free_library_render_boot_skeleton( 'reader' ) ), 'free-library-boot__name' ), 'Every page with the bar has the name, the reader has no bar.' );
$GLOBALS['first_paint_page'] = 7;
foreach ( array( 'catalogue', 'item', 'workspace', 'page' ) as $shape ) {
	first_paint_assert( 1 === preg_match( '~<a href="https://books\.example\.org/\?page_id=7&(?:amp|#038);a=1" class="free-library-boot__name"[^>]*>Carlina Library</a>~', first_paint_visible( free_library_render_boot_skeleton( $shape ) ) ), "The name leads to the catalogue while the application loads ({$shape})." );
}
first_paint_assert( false === strpos( first_paint_visible( free_library_render_boot_skeleton( 'compact' ) ), 'free-library-boot__name' ), 'A card among other content has no name of the library.' );
first_paint_assert( false === strpos( first_paint_visible( free_library_render_boot_skeleton( 'workspace' ) ), 'free-library-boot__tabs' ), 'My Library has the name without the menu.' );
first_paint_assert( 'page' === free_library_boot_placeholder_shape( 'manage' ), 'Library Management is a page of the application.' );
$GLOBALS['first_paint_page'] = 0;
$GLOBALS['first_paint_named'] = false;
first_paint_assert( false === strpos( first_paint_visible( free_library_render_boot_skeleton( 'item' ) ), 'free-library-boot__name' ), 'Under a theme with a header the bar has no name.' );
foreach ( array( 'page', 'workspace' ) as $shape ) {
	first_paint_assert( false === strpos( first_paint_visible( free_library_render_boot_skeleton( $shape ) ), 'free-library-boot__bar' ), 'There the pages without a bar stay as they were.' );
}

$plain = first_paint_visible( free_library_render_boot_placeholder( $fallback, false, 'catalogue' ) );
first_paint_assert( false === strpos( $plain, '<h1' ) && false !== strpos( $plain, '<div aria-hidden="true"><span class="free-library-boot__block free-library-boot__heading"></span>' ), 'Without first content the catalogue keeps its hidden heading shape.' );

// Item: the title, credits and the start of the description from the server's own read.
$book = array(
	'id'                  => 41,
	'title'               => 'Quest <for> "Free" Religion',
	'description'         => '<p>' . str_repeat( 'word ', 70 ) . '</p><script>never()</script>',
	'item_author'         => 'Never shown when credits exist',
	'type_slug'           => 'book',
	'authors_full'        => array(
		array(
			'name'         => 'Ada Lovelace',
			'display_name' => 'Ada <Lovelace>',
			'role'         => 'author',
			'slug'         => 'ada-lovelace',
		),
		array(
			'name'      => 'Bert Editor',
			'role'      => 'editor',
			'slug'      => '',
			'permalink' => '',
		),
		array(
			'name' => 'Cleo Drawer',
			'role' => 'illustrator',
		),
		array( 'role' => 'author' ),
	),
	'assets'              => array(
		array(
			'file_type'    => 'pdf',
			'source_type'  => 'local_file',
			'version_role' => 'main',
			'url'          => 'https://library.invalid/1',
		),
		array(
			'file_type'    => 'PDF',
			'source_type'  => 'google_drive',
			'version_role' => 'main',
			'url'          => 'https://library.invalid/2',
		),
		array(
			'file_type'    => 'epub',
			'source_type'  => 'url',
			'version_role' => 'main',
			'url'          => 'https://elsewhere.invalid/book.epub',
		),
		array(
			'file_type'        => 'epub',
			'source_type'      => 'local_file',
			'version_role'     => 'main',
			'url'              => 'https://library.invalid/3',
			'readiness_status' => 'processing',
		),
	),
	'available_languages' => array( 'en' ),
);
$read = array(
	'requested_language' => 'de',
	'fresh_until'        => 2000000000,
);
first_paint_assert( null === free_library_first_paint_item( $book, null ), 'Without the server\'s own read the item page prints no text.' );
first_paint_assert( null === free_library_first_paint_item( array( 'id' => 0 ) + $book, $read ) && null === free_library_first_paint_item( array( 'title' => null ) + $book, $read ), 'A read without an item or title prints no text.' );

$GLOBALS['first_paint_router'] = array(
	'content' => 'de',
	'text'    => 'en',
);
$content                       = free_library_first_paint_item( $book, $read );
first_paint_assert( is_array( $content ) && 'en' === $content['lang'], 'Under a language prefix the item\'s untranslated text keeps its own language.' );
first_paint_assert(
	array(
		array(
			'name'   => 'Ada <Lovelace>',
			'role'   => '',
			'linked' => true,
		),
		array(
			'name'   => 'Bert Editor',
			'role'   => 'Ed.',
			'linked' => false,
		),
		array(
			'name'   => 'Cleo Drawer',
			'role'   => 'Illustrator',
			'linked' => false,
		),
	) === $content['credits'] && '' === $content['fallback_credit'],
	'Credits use the display name and the header\'s role labels, linked where the header links them; a nameless row is skipped.'
);
first_paint_assert( true === $content['reading'] && 1 === $content['tiles'] && false === $content['editions'] && false === $content['choice'], 'A book with one ready reading format gets the Read panel with one tile.' );
first_paint_assert( 1 === preg_match( '/\A(word ){54}word…\z/', $content['description'] ), 'The description is plain text bounded to its first 55 words.' );

$item_html = free_library_render_boot_placeholder( $fallback, false, 'item', $content );
$visible   = first_paint_visible( $item_html );
first_paint_assert( false !== strpos( $visible, '<div class="free-library-boot__head-text"><h1 class="free-library-boot__item-title" lang="en">Quest &lt;for&gt; &quot;Free&quot; Religion</h1>' ), 'The item title is printed as escaped text with its language.' );
first_paint_assert( false !== strpos( $visible, '<div class="free-library-boot__byline"><span class="free-library-boot__by">by</span><span class="free-library-boot__credit"><span class="free-library-boot__name free-library-boot__name--link">Ada &lt;Lovelace&gt;</span><span class="free-library-boot__comma">,</span></span><span class="free-library-boot__credit"><span class="free-library-boot__name">Bert Editor</span><span class="free-library-boot__role">(Ed.)</span><span class="free-library-boot__comma">,</span></span><span class="free-library-boot__credit"><span class="free-library-boot__name">Cleo Drawer</span><span class="free-library-boot__role">(Illustrator)</span></span></div>' ), 'The byline names every credit with its role, separated as the header separates them.' );
first_paint_assert( false !== strpos( $visible, '<p lang="en">word word' ) && false === strpos( $visible, 'never()' ) && false === strpos( $visible, 'Never shown' ), 'The description is printed with its language and nothing else of the record.' );
first_paint_assert( false !== strpos( $visible, 'free-library-boot__item-grid free-library-boot__item-grid--reading' ) && false !== strpos( $visible, '<span class="free-library-boot__thumb" aria-hidden="true">' ) && 1 === substr_count( $visible, 'free-library-boot__tile"' ) && false === strpos( $visible, 'free-library-boot__tiles--pair' ), 'The reading layout puts the cover beside the title and the Read panel under it.' );
first_paint_assert( false === strpos( $visible, 'free-library-boot__head-line' ) && 1 === substr_count( $visible, '<h1' ), 'The real title replaces its skeleton shape.' );
first_paint_assert( 1 === substr_count( $item_html, '<noscript>' ), 'The item page keeps its native fallback.' );

$GLOBALS['first_paint_router'] = array(
	'content' => '',
	'text'    => 'en',
);
first_paint_assert( '' === free_library_first_paint_item( $book, $read )['lang'], 'Without a prefix the item text is in the page language and carries no mark.' );
$GLOBALS['first_paint_router'] = array(
	'content' => 'de',
	'text'    => 'en"><b>',
);
first_paint_assert( '' === free_library_first_paint_item( $book, $read )['lang'], 'A malformed item language is never printed.' );
$GLOBALS['first_paint_router'] = array(
	'content' => '',
	'text'    => '',
);

$paired = free_library_first_paint_item(
	array(
		'assets'               => array(
			array(
				'file_type'    => 'pdf',
				'source_type'  => 'local_file',
				'version_role' => 'main',
				'url'          => 'https://library.invalid/1',
			),
			array(
				'file_type'        => 'epub',
				'source_type'      => 'local_file',
				'version_role'     => 'main',
				'readiness_status' => 'ready',
				'url'              => 'https://library.invalid/2',
			),
			array(
				'file_type'        => 'epub',
				'source_type'      => 'local_file',
				'version_role'     => 'main',
				'readiness_status' => 'processing',
				'url'              => 'https://library.invalid/3',
			),
		),
		'sibling_translations' => array( array( 'id' => 42 ) ),
		'available_languages'  => array( 'en', 'de' ),
		'authors_full'         => array(),
	) + $book,
	$read
);
first_paint_assert( 2 === $paired['tiles'] && true === $paired['editions'] && true === $paired['choice'] && 'Never shown when credits exist' === $paired['fallback_credit'], 'Two formats, other editions, a language choice and a plain credit are each kept.' );
$visible = first_paint_visible( free_library_render_boot_placeholder( $fallback, false, 'item', $paired ) );
first_paint_assert( false !== strpos( $visible, 'free-library-boot__tiles free-library-boot__tiles--pair' ) && false !== strpos( $visible, 'free-library-boot__editions' ) && false !== strpos( $visible, '<div class="free-library-boot__choice" aria-hidden="true">' ), 'The pair of tiles, the editions row and the language choice are drawn.' );
first_paint_assert( false !== strpos( $visible, '<div class="free-library-boot__byline free-library-boot__byline--plain">Never shown when credits exist</div>' ), 'Without credit rows the plain author line is printed.' );

foreach ( array(
	'recommendation' => array( 'is_recommendation' => true ),
	'course'         => array( 'terms' => array( 'type' => array( array( 'slug' => 'course' ) ) ) ),
	'periodical'     => array(
		'type_slug' => 'book',
		'terms'     => array( 'type' => array( array( 'slug' => 'periodical' ) ) ),
	),
	'no formats'     => array( 'assets' => array() ),
) as $case => $override ) {
	$other = free_library_first_paint_item( $override + $book, $read );
	first_paint_assert( false === $other['reading'], 'A ' . $case . ' has no Read panel.' );
	$visible = first_paint_visible( free_library_render_boot_placeholder( $fallback, false, 'item', $other ) );
	first_paint_assert( false === strpos( $visible, 'free-library-boot__item-grid--reading' ) && false === strpos( $visible, 'free-library-boot__thumb' ) && false === strpos( $visible, 'free-library-boot__read"' ), 'A ' . $case . ' keeps the cover in the side column.' );
}
first_paint_assert( true === free_library_first_paint_item( array( 'content_summary' => array( 'readable' => true ) ) + array( 'assets' => array() ) + $book, $read )['reading'], 'A summary that says the item is readable gets the Read panel.' );

$skeleton = first_paint_visible( free_library_render_boot_placeholder( $fallback, false, 'item' ) );
first_paint_assert( false === strpos( $skeleton, '<h1' ) && false !== strpos( $skeleton, '<div class="free-library-boot__head-text" aria-hidden="true"><span class="free-library-boot__block free-library-boot__head-line"></span>' ) && false !== strpos( $skeleton, 'free-library-boot__tiles--pair' ), 'Without first content the item page keeps the hidden shape of a readable book.' );
// The credits the app's header draws for the same rows (firstPaintHeaderParity.test.tsx reads this file too).
$shared = json_decode( (string) file_get_contents( __DIR__ . '/fixtures/first-paint/header-credits.json' ), true, 512, JSON_THROW_ON_ERROR );
foreach ( $shared['cases'] as $case ) {
	$printed = free_library_first_paint_item( $case['item'], $read );
	$credits = array_map(
		static function ( $credit ) {
			return array( $credit['name'], $credit['role'], $credit['linked'] );
		},
		$printed['credits']
	);
	first_paint_assert( $case['credits'] === $credits && $case['fallback'] === $printed['fallback_credit'], 'The server prints the credits the header draws: ' . $case['item']['title'] . '.' );
}

// The badge above the title, the language choice and the description's bound.
first_paint_assert( false === free_library_first_paint_item( $book, $read )['badge'], 'A listed item of the Library has no badge.' );
first_paint_assert( true === free_library_first_paint_item( array( 'is_unlisted' => true ) + $book, $read )['badge'] && true === free_library_first_paint_item( array( 'is_recommendation' => true ) + $book, $read )['badge'], 'An unlisted item and a member\'s recommendation carry a badge.' );
first_paint_assert(
	false === free_library_first_paint_item(
		array(
			'is_recommendation'   => true,
			'recommendation_kind' => 'editorial',
		) + $book,
		$read
	)['badge'],
	'An editorial recommendation has no badge.'
);
$badged = first_paint_visible( free_library_render_boot_placeholder( $fallback, false, 'item', free_library_first_paint_item( array( 'is_unlisted' => true ) + $book, $read ) ) );
first_paint_assert( false !== strpos( $badged, '<div class="free-library-boot__badges" aria-hidden="true"><span class="free-library-boot__block free-library-boot__badge"></span></div>' ) && false !== strpos( first_paint_visible( $item_html ), '<div class="free-library-boot__badges" aria-hidden="true"></div>' ), 'The badge row keeps the title where the header puts it, with or without a badge.' );
$GLOBALS['first_paint_localised'] = false;
first_paint_assert( false === free_library_first_paint_item( array( 'available_languages' => array( 'en', 'de' ) ) + $book, $read )['choice'], 'Without localisation there is no language choice.' );
$GLOBALS['first_paint_localised'] = true;
$long = free_library_first_paint_item( array( 'description' => '<p>' . str_repeat( '自由宗教を求めて。', 80 ) . '</p>' ) + $book, $read )['description'];
first_paint_assert( 360 === mb_strlen( $long ) && '…' === mb_substr( $long, -1 ), 'A description without spaces is still bounded.' );

// Which files give the page its Read panel, as the page decides.
$reading = static function ( array $override ) use ( $book, $read ): array {
	$content = free_library_first_paint_item( $override + $book, $read );
	return array( $content['reading'], $content['tiles'] );
};
$file    = static function ( array $fields ): array {
	return $fields + array(
		'id'           => 9,
		'file_type'    => 'pdf',
		'source_type'  => 'local_file',
		'version_role' => 'main',
		'url'          => 'https://library.invalid/file',
	);
};
first_paint_assert( array( true, 1 ) === $reading( array( 'assets' => array( $file( array( 'version_role' => 'dub', 'file_type' => 'video/mp4' ) ) ), 'translations' => array( $file( array( 'version_role' => 'translated_document' ) ) ) ) ), 'A translated document alone gives the page its Read panel.' );
first_paint_assert( array( true, 1 ) === $reading( array( 'assets' => array( $file( array( 'file_type' => 'application/epub+zip; charset=binary' ) ) ) ) ), 'A reading format is read from a MIME type.' );
first_paint_assert( array( true, 1 ) === $reading( array( 'assets' => array( $file( array( 'file_type' => 'document', 'original_filename' => 'Booklet.PDF' ) ) ) ) ), 'A generic type leaves the format to the file name.' );
first_paint_assert( array( false, 0 ) === $reading( array( 'assets' => array( $file( array( 'file_type' => 'mp3', 'original_filename' => 'misnamed.pdf' ) ) ) ) ), 'A known other format is never a reading copy, whatever its name.' );
foreach ( array(
	'not ready'      => array( 'readiness_status' => 'processing' ),
	'an outside link' => array( 'source_type' => 'url' ),
	'on YouTube'     => array( 'source_type' => 'youtube' ),
	'without an address' => array( 'url' => '' ),
) as $case => $fields ) {
	first_paint_assert( array( false, 0 ) === $reading( array( 'assets' => array( $file( $fields ) ) ) ), 'A file ' . $case . ' is not read from the page.' );
}
first_paint_assert( array( false, 0 ) === $reading( array( 'assets' => array( $file( array() ), $file( array( 'id' => 10, 'version_role' => 'supplementary' ) ) ) ) ), 'A file row the page cannot admit leaves nothing to read.' );

first_paint_assert( '' === free_library_first_paint_role_label( ' Author ' ) && 'Translator' === free_library_first_paint_role_label( 'translator' ) && 'Corporate author' === free_library_first_paint_role_label( 'corporate_author' ), 'Role labels follow the item header.' );

// Whose work the library presents, in the bar and above the works.
first_paint_assert( '' === free_library_render_first_paint_person(), 'Without the class of the person nothing is drawn.' );
if ( ! class_exists( 'Free_Library_Presented_Person', false ) ) {
	/** Synthetic person whose work the library presents. */
	final class Free_Library_Presented_Person {
		/** What every page shows, or a failure. */
		public static function shown(): ?array {
			if ( 'throw' === $GLOBALS['first_paint_person'] ) {
				throw new RuntimeException( 'No person' );
			}
			return $GLOBALS['first_paint_person'];
		}
	}
}
$person = array(
	'name'  => 'Mara <Lind>',
	'photo' => 'https://library.invalid/mara.jpg?a=1&b=2',
	'lines' => 'She wrote about rivers & </p>seas.',
	'page'  => true,
);
$GLOBALS['first_paint_person'] = 'throw';
first_paint_assert( '' === free_library_render_first_paint_person(), 'A person who cannot be read is left out, and the page goes on.' );
$GLOBALS['first_paint_person'] = null;
$nobody                        = free_library_render_boot_placeholder( $fallback, false, 'catalogue', free_library_first_paint_catalogue() );
$GLOBALS['first_paint_person'] = $person;
$drawn                         = free_library_render_first_paint_person();
first_paint_assert( false !== strpos( $drawn, '<h2>Mara &lt;Lind&gt;</h2><p>She wrote about rivers &amp; &lt;/p&gt;seas.</p>' ) && false !== strpos( $drawn, esc_url( $person['photo'] ) ) && false !== strpos( $drawn, 'free-library-boot__person-more' ), 'Name and text are printed as text, with room for the link.' );
$catalogue = free_library_render_boot_placeholder( $fallback, false, 'catalogue', free_library_first_paint_catalogue() );
first_paint_assert( false === strpos( $nobody, '<section class="free-library-boot__person">' ) && 1 === substr_count( $catalogue, '<section class="free-library-boot__person">' ), 'The person stands once above the works, and nobody leaves nothing.' );
$GLOBALS['first_paint_person'] = $person + array(
	'photo_credit' => array(
		'by'          => 'Ben </page> & Co',
		'licence'     => 'CC BY-SA 4.0',
		'licence_url' => 'https://licence.invalid/by-sa',
		'page'        => 'https://commons.invalid/file',
	),
	'bio_credit'   => array(
		'title'       => 'Mara Lind',
		'licence'     => 'CC BY-SA 4.0',
		'licence_url' => '',
		'page'        => 'https://articles.invalid/mara',
		'changed'     => true,
	),
);
$credited                      = free_library_render_first_paint_person();
first_paint_assert( false !== strpos( $credited, 'Photograph: <a href="https://commons.invalid/file" target="_blank" rel="noopener noreferrer">Ben /page &amp; Co</a>, <a href="https://licence.invalid/by-sa" target="_blank" rel="noopener noreferrer">CC BY-SA 4.0</a></small>' ) && false !== strpos( $credited, 'Based on the article <a href="https://articles.invalid/mara" target="_blank" rel="noopener noreferrer">Mara Lind</a> in Wikipedia, CC BY-SA 4.0</small>' ), 'What was taken over names its maker and licence from the first moment.' );
first_paint_assert( false === strpos( $drawn, '<small' ), 'What is the library\'s own names nobody.' );
$GLOBALS['first_paint_person'] = array( 'photo' => '', 'page' => false ) + $person;
first_paint_assert( false === strpos( free_library_render_first_paint_person(), '<img' ) && false === strpos( free_library_render_first_paint_person(), 'person-more' ), 'Without a photograph or a page neither has a place.' );
$GLOBALS['first_paint_person'] = array( 'photo' => '', 'lines' => '' ) + $person;
first_paint_assert( '' === free_library_render_first_paint_person(), 'A name alone is no introduction.' );

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI test summary.
echo 'First paint passed (' . $GLOBALS['first_paint_asserts'] . " assertions).\n";
