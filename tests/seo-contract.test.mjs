import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const read = (file) => fs.readFileSync(path.join(root, file), 'utf8');
const fallback = read('free-library/includes/free-library-public-fallback.php');

test('public Library routes extend the theme-owned SEO document', () => {
    const router = read('free-library/includes/core/class-free-library-router.php');

    assert.match(router, /iarf_theme_seo_document/);
    assert.match(router, /CollectionPage/);
    assert.match(router, /ItemList/);
    assert.match(router, /BreadcrumbList/);
    assert.match(router, /free_library_get_item_public_url/);
    assert.match(router, /is_derivative_alias/);
    assert.match(router, /free_library_is_lms_root_course_projection/);
    assert.match(
        router,
        /if\s*\(\s*\$is_derivative_alias\s*\)\s*\{\s*\$entity_schema\s*=\s*array\(\s*\)/,
    );
    assert.match(router, /\$webpage\s*=\s*\$is_derivative_alias\s*\?\s*array\(\)/);
    assert.match(router, /free_library_get_catalogue_url/);
    assert.match(router, /robots'\]\['noindex'/);
    assert.match(router, /alternates/);
});

test('anonymous noscript browsing uses existing least-data public indexes', () => {
    const discovery = read('free-library/includes/free-library-public-discovery.php');
    const router = read('free-library/includes/core/class-free-library-router.php');
    const authors = read(
        'free-library/includes/rest-api/class-free-library-rest-authors-controller.php',
    );
    const policy = read('free-library/includes/core/class-free-library-policy-service.php');
    const shortcode = read('free-library/includes/class-free-library-shortcode.php');

    assert.match(discovery, /function free_library_get_public_catalogue_items_for_seo/);
    assert.match(discovery, /function free_library_get_public_authors_for_seo/);
    assert.match(discovery, /function free_library_get_public_collections_for_seo/);
    assert.match(shortcode, /free_library_render_boot_placeholder/);
    assert.match(fallback, /free_library_get_public_catalogue_items_for_seo_result/);
    assert.match(fallback, /free_library_get_public_authors_for_seo_result/);
    assert.match(fallback, /free_library_get_public_collections_for_seo/);
    assert.doesNotMatch(router, /free_library_render_\w+_ssr/);
    // The list asks the policy, which answers strangers from the anonymous index.
    assert.match(authors, /Free_Library_Policy_Service::authors_sql/);
    assert.match(policy, /begin_anonymous_index_query/);
    assert.match(policy, /author_exists_predicate/);
    assert.match(
        authors,
        /array_intersect_key\( \$data, array_fill_keys\( \$public_fields, true \) \)/,
    );
    assert.match(router, /status_header\(\s*404\s*\)/);
});

test('author profiles discover nested resources through stable contributor IDs', () => {
    const router = read('free-library/includes/core/class-free-library-router.php');
    const scope = read(
        'free-library/includes/core/class-free-library-catalogue-discovery-scope.php',
    );
    // AuthorProfile fetches its own author resources; the router no longer
    // builds an unused server author seed or bibliographic item list.
    assert.doesNotMatch(router, /\$author_request->set_url_params/);
    assert.doesNotMatch(router, /'bibliographic_author_ids'\s*=>\s*array\(/);
    assert.match(
        router,
        /'author_id'\s*=>\s*\(int\) \$data\['id'\][\s\S]*?'top_level'\s*=>\s*false/,
    );
    assert.match(scope, /empty\( \$params\['author'\] \)/);
    assert.match(scope, /empty\( \$params\['bibliographic_author_ids'\] \)/);
});

test('published item TOCs retain native disclosures and server metadata', () => {
    const discovery = read('free-library/includes/free-library-public-discovery.php');
    const router = read('free-library/includes/core/class-free-library-router.php');
    const toc = read('src/components/toc/ItemTableOfContents.tsx');

    assert.match(toc, /<details className="group/);
    assert.match(toc, /<summary className=/);
    assert.match(toc, /group-open:rotate-180/);
    assert.doesNotMatch(toc, /SectionHeading/);
    assert.match(discovery, /function free_library_get_item_public_toc_state/);
    assert.match(discovery, /free_library_item_public_detail_indexability_result/);
    assert.match(discovery, /INNER JOIN \{\$tocs_table\} toc ON toc\.version_id = v\.id/);
    assert.match(discovery, /LIMIT 20/);
    assert.doesNotMatch(
        discovery,
        /function free_library_get_item_public_toc_state[\s\S]*?empty\( \$item_data\['versions'\] \)/,
    );
    assert.match(discovery, /new Free_Library_Version_TOC_Service\(\)/);
    assert.match(fallback, /<details><summary>/);
    assert.match(fallback, /free_library_render_public_fallback_toc/);
    assert.match(router, /free_library_item_public_detail_indexability_result/);
});

test('public item responses exclude editor, storage, and account internals', () => {
    const readService = read(
        'free-library/includes/services/class-free-library-item-read-service.php',
    );

    assert.match(readService, /prepare_public_item_response/);
    for (const field of [
        'sharing_token',
        'thumbnail_path',
        'og_image_path',
        'thumbnail_gdrive_id',
        'translation_group_id',
        'content_revision',
        'source_hash',
        'post_to_activity',
        'youtube_privacy',
    ]) {
        assert.match(readService, new RegExp(`'${field}'`), `${field} must be explicitly removed`);
    }
    assert.match(readService, /array_intersect_key\(\s*\$a,\s*array_fill_keys\(\s*\$public_fields/);
    const authorProjection =
        readService.match(/\$public_fields\s*=\s*\[(?<fields>[\s\S]*?)\];/)?.groups?.fields || '';
    assert.doesNotMatch(
        authorProjection,
        /network_user_id|photo_gdrive_id|photo_path|date_of_birth|date_of_death|override_photo|override_bio/,
    );
});

test('visibility, listing, and subsidiary taxonomy rules govern crawlable content', () => {
    const discovery = read('free-library/includes/free-library-public-discovery.php');
    const sitemap = read('free-library/includes/class-free-library-sitemap-provider.php');
    const anonymousSpec = read(
        'free-library/includes/core/class-free-library-anonymous-index-query-spec.php',
    );
    const authors = read(
        'free-library/includes/rest-api/class-free-library-rest-authors-controller.php',
    );

    assert.match(discovery, /function free_library_library_owned_discovery_sql/);
    assert.match(anonymousSpec, /status = 'publish'/);
    assert.match(anonymousSpec, /visibility = 'public'/);
    assert.match(anonymousSpec, /is_unlisted = 0/);
    assert.match(anonymousSpec, /build_primary_type_predicate/);
    assert.match(anonymousSpec, /build_subsidiary_type_predicate/);
    assert.match(anonymousSpec, /p_author_parent/);
    assert.match(sitemap, /begin_anonymous_index_query/);
    assert.match(sitemap, /item_sitemap_query/);
    assert.match(authors, /Free_Library_Policy_Service::authors_sql/);
    // Public term query ownership and visibility are exercised by the taxonomy
    // REST fixture; the native read scope verifies the moved query executes.
});

test('LMS course projections have one Network canonical and one sitemap owner', () => {
    const discovery = read('free-library/includes/free-library-public-discovery.php');
    const permissions = read('free-library/includes/free-library-permissions.php');
    const readService = read(
        'free-library/includes/services/class-free-library-item-read-service.php',
    );
    const sitemap = read('free-library/includes/class-free-library-sitemap-provider.php');
    const anonymousSpec = read(
        'free-library/includes/core/class-free-library-anonymous-index-query-spec.php',
    );
    const card = read('src/components/ItemCard.tsx');

    assert.match(permissions, /function free_library_is_lms_root_course_projection/);
    assert.match(discovery, /function free_library_get_lms_projection_public_url/);
    assert.match(discovery, /function free_library_get_item_public_url/);
    assert.match(readService, /library_permalink/);
    assert.match(readService, /free_library_get_item_public_url/);
    assert.match(anonymousSpec, /Free_Library_LMS_Projection_Classifier::classify/);
    assert.match(anonymousSpec, /array\( 'standalone', 'linked' \)/);
    assert.match(sitemap, /allows_item_result/);
    assert.match(card, /hasDifferentCanonical/);
    assert.match(card, /localizedPermalink/);
});

test('noscript and digest links use canonical public item URLs', () => {
    const activity = read('free-library/includes/free-library-activity-presentation.php');
    const digest = read(
        'free-library/includes/rest-api/class-free-library-rest-digest-controller.php',
    );

    assert.match(fallback, /'url'\s*=>\s*free_library_get_item_public_url/);
    assert.match(activity, /\$item_url\s*=\s*free_library_get_item_public_url/);
    assert.match(digest, /'permalink'\s*=>\s*free_library_get_item_public_url/);
    assert.match(digest, /'maximum'\s*=>\s*100/);
});

test('public Library views retain React headings and routed identities', () => {
    const router = read('free-library/includes/core/class-free-library-router.php');
    const browse = read('src/components/Browse.tsx');
    const catalogueIntro = read('src/components/CatalogueIntro.tsx');
    const authors = read('src/components/AuthorsList.tsx');
    const collections = read('src/components/PublicCollectionsList.tsx');

    assert.match(browse, /<CatalogueIntro\s*\/>/);
    assert.match(catalogueIntro, /<h1[\s\S]{0,160}className="text-3xl sm:text-4xl/);
    assert.match(authors, /<h1 className="text-3xl/);
    assert.match(collections, /<h1 className="text-2xl/);
    assert.doesNotMatch(router, /\$author_request->set_url_params/);
    assert.match(router, /\$collection_request->set_url_params/);
    assert.doesNotMatch(router, /new WP_REST_Request\([^;]+->set_url_params/);
    assert.match(
        router,
        /sanitize_title\(\s*'free-library-'\s*\.\s*\$entity_type\s*\.\s*'-'\s*\.\s*\$entity_route_slug\s*\)/,
    );
    assert.doesNotMatch(router, /\$dummy_post->post_name\s*=\s*\$entity_data\['slug'\]/);
});

test('public recommendation identities use the current BuddyPress profile API', () => {
    const readService = read(
        'free-library/includes/services/class-free-library-item-read-service.php',
    );
    const directoryAdapter = read(
        'free-library/includes/core/class-free-library-directory-adapter.php',
    );

    assert.match(
        readService,
        /Free_Library_Directory_Adapter::preferred_profile_url\( \$user_id \)/,
    );
    assert.match(directoryAdapter, /function_exists\( 'bp_members_get_user_url' \)/);
    assert.ok(
        directoryAdapter.indexOf("function_exists( 'bp_members_get_user_url' )") <
            directoryAdapter.indexOf("function_exists( 'bp_core_get_user_domain' )"),
        'the deprecated BuddyPress API must be fallback-only',
    );
    assert.match(readService, /stripslashes\( \(string\) \( \$item->tags \?\? '' \) \)/);
});

test('virtual Library entities suppress dead WordPress alternates and always describe indexable pages', () => {
    const router = read('free-library/includes/core/class-free-library-router.php');

    assert.match(router, /remove_action\( 'wp_head', 'rest_output_link_wp_head'/);
    assert.match(router, /add_filter\( 'rest_queried_resource_route', '__return_empty_string' \)/);
    assert.match(router, /remove_action\( 'wp_head', 'wp_oembed_add_discovery_links'/);
    assert.match(router, /Explore works by %1\$s in the %2\$s\./);
    assert.match(router, /Explore the %1\$s collection in the %2\$s\./);
    assert.match(router, /Explore “%1\$s” in the %2\$s\./);
});

test('explicit public presentation reaches every Library copy surface without replacing site identity', () => {
    const bootstrap = read('free-library/includes/class-free-library-frontend-assets.php');
    const types = read('src/types.ts');
    const browse = read('src/components/Browse.tsx');
    const catalogueIntro = read('src/components/CatalogueIntro.tsx');
    const texts = read('src/hooks/useLibraryPresentation.ts');
    const router = read('free-library/includes/core/class-free-library-router.php');

    assert.match(
        bootstrap,
        /'presentation'\s*=>\s*Free_Library_Public_Presentation::public_projection_for_language\(\s*Free_Library_Catalogue_Site_Text::request_language\(\)\s*\)/,
    );
    assert.match(
        bootstrap,
        /'presentationSource'\s*=>\s*Free_Library_Public_Presentation::public_projection\(\)/,
    );
    assert.match(
        types,
        /interface FreeLibraryPublicPresentation[\s\S]*catalogue_name:\s*string;[\s\S]*catalogue_summary:\s*string;/,
    );
    assert.match(types, /presentation\?:\s*FreeLibraryPublicPresentation\s*\|\s*null/);

    assert.match(browse, /<CatalogueIntro\s*\/>/);
    assert.match(catalogueIntro, /useLibraryPresentation\(\)/);
    assert.match(texts, /freeLibrarySettings\?\.presentation\s*\?\?\s*settings\.presentation/);
    assert.match(texts, /presentation\?\.catalogue_name\s*\?\?\s*productName\(\)/);
    assert.match(texts, /presentation\?\.catalogue_summary\s*\?\?/);
    assert.match(
        texts,
        /Explore books, articles, recordings, and other resources in the library\./,
    );
    // Directory and collection presentation/counts have rendered behavioral coverage in
    // src/components/__tests__/{AuthorsList,PublicCollectionsListRead}.test.tsx.

    for (const source of [fallback, router]) {
        assert.match(source, /Free_Library_Public_Presentation::public_projection_for_language\(/);
    }
    assert.match(fallback, /\$presentation\['catalogue_name'\]/);
    assert.match(fallback, /\$presentation\['catalogue_summary'\]/);

    assert.match(router, /Browse %1\$s in the %2\$s\./);
    assert.match(router, /Explore works by %1\$s in the %2\$s\./);
    assert.match(router, /Explore the %1\$s collection in the %2\$s\./);
    assert.match(router, /Explore “%1\$s” in the %2\$s\./);
    assert.match(router, /function add_item_meta_tags\(\)[\s\S]*\$this->public_presentation\(\)/);
    assert.match(router, /'catalogue' === \$type[\s\S]*\$presentation\['catalogue_summary'\]/);
    assert.match(
        router,
        /configured_presentation_description\( \$type, \$title, \$data, \$presentation \)/,
    );
    assert.match(
        router,
        /\$page_title\s*=\s*get_the_title\( \$page_id \);\s*\$title\s*=\s*\$page_title \? \$page_title : free_library_product_name\(\)/,
    );
    assert.match(router, /og:site_name[\s\S]*get_bloginfo\(\s*'name'\s*\)/);

    // A missing, malformed, or unavailable projection retains the neutral
    // catalogue fallback while WordPress/the theme keep site-level ownership.
    assert.match(fallback, /free_library_product_name\(\)/);
    assert.match(router, /free_library_product_name\(\)/);
});

test('language-prefixed item equivalents own one SEO and routing contract', () => {
    const router = read('free-library/includes/core/class-free-library-router.php');
    const resolver = read('free-library/includes/class-free-library-public-equivalents.php');
    const sitemap = read('free-library/includes/class-free-library-sitemap-provider.php');
    const helper = read('free-library/includes/equivalents-v1/class-public-equivalents-v1.php');

    assert.match(helper, /const REVISION = 3;/);
    assert.match(helper, /const PREFIX_LANGUAGES = array\( 'de', 'hi', 'hu', 'ja', 'nl', 'pl' \);/);
    assert.match(resolver, /function free_library_public_content_languages\(\)/);
    assert.match(resolver, /apply_filters\(\s*'iarf_public_content_languages'/);
    assert.match(resolver, /free_library_localization_feature_enabled\(\)/);
    assert.match(resolver, /free_library_item_public_detail_indexability_result/);
    assert.match(resolver, /IARF_Public_Equivalents_V1::prefixed_url/);
    assert.match(resolver, /read_public_localizations_batch/);
    assert.match(resolver, /for_items_with_lastmod/);
    assert.match(resolver, /function current_equivalents\(\): array/);

    assert.match(router, /IARF_Public_Equivalents_V1::PREFIX_LANGUAGES/);
    assert.match(router, /_content_language=\$matches\[1\]/);
    assert.match(router, /function content_language\(\): \?string/);
    assert.match(router, /iarf_app_route_roots/);
    assert.match(router, /iarf_theme_language_versions/);
    assert.match(router, /iarf_content_language/);
    assert.match(router, /iarf_app_equivalent_url/);
    assert.match(router, /language_attributes/);
    assert.match(router, /IARF_Public_Equivalents_V1::render_head/);
    assert.match(router, /IARF_Public_Equivalents_V1::alternates/);
    assert.match(router, /IARF_Public_Equivalents_V1::language_versions/);
    assert.match(router, /'inLanguage'\s+=> 'item' === \$type/);
    assert.match(router, /resource_languages_for_seo/);
    assert.doesNotMatch(router, /add_query_arg\(\s*'lang'/);
    assert.doesNotMatch(router, /'alternates'\]\s*=\s*\$alternates/);

    assert.match(sitemap, /case 'item-translations':/);
    assert.match(sitemap, /get_item_translation_urls/);
    assert.match(sitemap, /Free_Library_Public_Equivalents::current_equivalents\(\)/);
});

test('the language-prefixed catalogue listing keeps one SEO and routing contract', () => {
    const router = read('free-library/includes/core/class-free-library-router.php');
    const resolver = read('free-library/includes/class-free-library-public-equivalents.php');
    const sitemap = read('free-library/includes/class-free-library-sitemap-provider.php');
    const controller = read(
        'free-library/includes/rest-api/class-free-library-rest-items-controller.php',
    );

    assert.match(router, /const REWRITE_RULES_VERSION = 8;/);
    assert.match(router, /add_rewrite_rule\( self::prefixed_listing_rule\( \$page_slug \)/);
    assert.match(router, /add_rewrite_rule\( self::prefixed_reader_rule\( \$page_slug \)/);
    assert.match(router, /add_rewrite_rule\( self::prefixed_view_rule\( \$page_slug \)/);
    assert.match(
        router,
        /'template_redirect', array\( \$this, 'maybe_redirect_unserved_prefixed_item' \), 0/,
    );
    assert.match(
        router,
        /add_rewrite_rule\( self::prefixed_fallback_rule\( \$page_slug \)[^;]*'top' \);\s*\}\s*\}\s*\}\s*\}/,
    );
    assert.match(
        router,
        /nocache_headers\(\);\s*wp_safe_redirect\( \$decision\['redirect'\], 302, /,
    );
    assert.match(router, /add_filter\( 'iarf_theme_language_links'/);
    assert.match(
        router,
        /\$links \+ array\( \$this->listing_source_language\(\) => \$bare_url \) \+ \$urls/,
    );
    assert.match(router, /Free_Library_Public_Equivalents::listing_equivalent_languages\(\)/);

    assert.match(resolver, /function listing_equivalent_languages\(\): array/);
    assert.match(resolver, /DAY_IN_SECONDS/);
    assert.doesNotMatch(resolver, /wp_cache_set\([^;]*equivalent_base/);

    assert.match(sitemap, /case 'catalogue-translations':/);
    assert.match(sitemap, /Free_Library_Public_Equivalents::listing_equivalent_languages\(\)/);

    assert.match(controller, /unset\( \$params\['equivalents'\] \);/);
});
