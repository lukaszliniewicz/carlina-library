import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const repoRoot = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const read = (...parts) => fs.readFileSync(path.join(repoRoot, ...parts), 'utf8');

test('standalone and BuddyPress routes have explicit client contracts', () => {
    const router = read('free-library', 'includes', 'core', 'class-free-library-router.php');
    const bp = read('free-library', 'includes', 'class-free-library-bp-integration.php');
    const app = read('src', 'index.tsx');

    assert.match(router, /collections\|authors\|folders\|recommendations\|manage\|my-library/);
    // Named as a page of its own, or its metadata would be those of the catalogue.
    assert.match(router, /in_array\( \$view, array\( 'collections', 'authors', 'folders',/);
    assert.match(bp, /data-free-library-route="my-library"/);
    assert.match(bp, /data-free-library-router-base=/);
    assert.match(app, /<BrowserRouter basename=\{basename\}>/);
    assert.match(app, /path="\*"/);
    assert.match(app, /Page not found/);
});

test('OAuth callbacks require an administrator-bound, single-use state nonce', () => {
    const credentials = read(
        'free-library',
        'includes',
        'class-free-library-google-oauth-credentials.php',
    );
    const plugin = read('free-library', 'free-library.php');

    assert.match(credentials, /create_oauth_state/);
    assert.match(credentials, /validate_oauth_state/);
    assert.match(credentials, /wp_create_nonce/);
    assert.match(credentials, /wp_verify_nonce/);
    assert.match(plugin, /current_user_can\(\s*'manage_options'\s*\)/);
    assert.doesNotMatch(plugin, /state['"]?\s*=>\s*['"]free_library['"]/);
});

test('member recommendations cannot claim privileged graph or provider state', () => {
    const items = read(
        'free-library',
        'includes',
        'rest-api',
        'class-free-library-rest-items-controller.php',
    );

    assert.match(items, /harden_member_recommendation/);
    assert.match(items, /\$data\['item_status'\]\s*=\s*'pending'/);
    assert.match(items, /\$data\['item_parent_id'\]\s*=\s*0/);
    assert.match(items, /\$data\['lms_mode'\]\s*=\s*0/);
    assert.match(items, /wp_http_validate_url/);
    assert.match(items, /rest_recommendation_url_required/);
});

test('moderation uses the existing conditional submission transition endpoints', () => {
    const queue = read('src', 'components', 'manage', 'ModerationQueue.tsx');
    const owner = read('src', 'components', 'manage', 'useModerationQueue.ts');
    const command = read('src', 'services', 'moderationCommand.ts');

    assert.match(queue, /useModerationQueue/);
    assert.match(owner, /moderateSubmission/);
    assert.match(command, /moderation\/submissions\/\$\{id\}\/\$\{action\}/);
    assert.doesNotMatch(command, /path:\s*`items\/\$\{id\}`/);
    assert.doesNotMatch(command, /data:\s*\{\s*status:/);
});

test('share links move page credentials to fragments and REST headers', () => {
    const hook = read('src', 'hooks', 'useShareToken.ts');
    const helper = read('free-library', 'includes', 'free-library-helpers.php');
    const router = read('free-library', 'includes', 'core', 'class-free-library-router.php');
    const reader = read('src', 'components', 'reader', 'ReaderView.tsx');
    const readerController = read(
        'free-library',
        'includes',
        'rest-api',
        'class-free-library-rest-reader-controller.php',
    );
    const capability = read(
        'free-library',
        'includes',
        'services',
        'class-free-library-media-capability.php',
    );

    assert.match(hook, /#share_token=/);
    assert.match(hook, /history\.replaceState/);
    assert.match(hook, /X-Free-Library-Share-Token/);
    // Mounted item-detail hook tests assert credential headers and token-free paths.
    assert.match(helper, /free_library_get_request_share_token/);
    assert.match(router, /generic application shell/);
    assert.match(capability, /MAX_TTL/);
    assert.match(capability, /hash_hmac/);
    assert.match(readerController, /'media_cap'/);
    assert.doesNotMatch(reader, /share_token:\s*shareToken/);
});

test('uploads bind previews and providers to the current uploader', () => {
    const uploads = read(
        'free-library',
        'includes',
        'rest-api',
        'class-free-library-rest-uploads-controller.php',
    );
    const helpers = read('free-library', 'includes', 'free-library-helpers.php');
    const writer = read(
        'free-library',
        'includes',
        'services',
        'class-free-library-item-write-service.php',
    );

    assert.match(uploads, /staged_file_id/);
    assert.match(uploads, /provider_reference_mismatch/);
    assert.match(uploads, /rest_attachment_forbidden/);
    assert.match(uploads, /mime_content_type\(\s*\$file_path\s*\)/);
    assert.match(helpers, /free_library_current_user_owns_temp_preview/);
    assert.match(writer, /rest_cover_path_forbidden/);
    assert.match(writer, /resolve_claimed_gdrive_version/);
    assert.match(writer, /staged_version_required/);
    assert.doesNotMatch(writer, /process_gdrive_file\(\s*\$version\[\s*'source_value'\s*\]/);
});

test('group member writes are server-locked to their private group collections', () => {
    const items = read(
        'free-library',
        'includes',
        'rest-api',
        'class-free-library-rest-items-controller.php',
    );

    assert.match(items, /harden_group_member_item/);
    assert.match(items, /authorize_group_collections/);
    assert.match(items, /\$data\['visibility'\]\s*=\s*'private'/);
    assert.match(items, /\$data\['is_unlisted'\]\s*=\s*'1'/);
    assert.match(items, /\$data\['item_buddypress_activity'\]\s*=\s*'0'/);
    assert.match(items, /You must belong to every selected group/);
});

test('activity cards reauthorize current records and stale activities are removed', () => {
    const bp = read('free-library', 'includes', 'class-free-library-bp-integration.php');
    const writer = read(
        'free-library',
        'includes',
        'services',
        'class-free-library-item-write-service.php',
    );
    const comments = read(
        'free-library',
        'includes',
        'rest-api',
        'class-free-library-rest-comments-controller.php',
    );

    assert.match(bp, /free_library_item_allows_public_activity/);
    assert.match(bp, /Free_Library_Policy_Service::decide_item_metadata_view/);
    const activityAdapter = read(
        'free-library',
        'includes',
        'core',
        'class-free-library-item-activity-adapter.php',
    );
    const cleanupProof = read(
        'free-library',
        'includes',
        'core',
        'class-free-library-activity-cleanup-proof.php',
    );
    assert.match(writer, /Free_Library_Item_Activity_Adapter::remove_ineligible_item_activity/);
    assert.match(activityAdapter, /Free_Library_Activity_Cleanup_Proof::remove_item_activity/);
    assert.match(cleanupProof, /bp_activity_delete/);
    assert.doesNotMatch(writer, /bp_activity_delete/);
    assert.match(comments, /free_library_item_allows_public_activity/);
});

test('EPUB ingestion has archive budgets and the reader avoids eager whole-book traversal', () => {
    const validator = read(
        'free-library',
        'includes',
        'services',
        'class-free-library-epub-validator.php',
    );
    const uploads = read(
        'free-library',
        'includes',
        'rest-api',
        'class-free-library-rest-uploads-controller.php',
    );
    const media = read(
        'free-library',
        'includes',
        'services',
        'class-free-library-media-service.php',
    );
    const reader = read('src', 'components', 'reader', 'ReaderView.tsx');

    assert.match(validator, /epub_compression_ratio_limit/);
    assert.match(validator, /unsafe_epub_path/);
    assert.match(validator, /nested_archive_forbidden/);
    assert.match(uploads, /Free_Library_EPUB_Validator::validate/);
    assert.match(media, /\$needs_processing = \$is_pdf \|\| \$is_epub/);
    const epubEngine = read('src', 'components', 'reader', 'ReaderEpubEngine.tsx');
    assert.doesNotMatch(reader + epubEngine, /book\.locations\.generate\(/);
});

test('public author search is tied to accessible published works', () => {
    const searches = read(
        'free-library',
        'includes',
        'rest-api',
        'class-free-library-rest-searches-controller.php',
    );
    const authors = read(
        'free-library',
        'includes',
        'rest-api',
        'class-free-library-rest-authors-controller.php',
    );

    assert.match(searches, /i\.status = 'publish'/);
    assert.match(searches, /Free_Library_Policy_Service::begin_catalogue_discovery\(/);
    assert.match(searches, /\$predicates\s*=\s*\$discovery->initial_predicates\(\)/);
    assert.match(searches, /Free_Library_LMS_Projection_Classifier::classify\(/);
    assert.match(searches, /Free_Library_LMS_Adapter::authorize_projection\(/);
    assert.doesNotMatch(searches, /free_library_can_user_access_item/);
    // The exact public response keys in searches-rest-boundary-regression.php
    // prove private-field exclusion independently of PHP guard formatting.
    assert.match(authors, /unset\(\s*\$data\[\s*\$internal_field\s*\]\s*\)/);
});

test('catalogue composes captured reads and fixed metadata owners', () => {
    const browse = read('src', 'components', 'Browse.tsx');

    assert.match(browse, /useCatalogueRead\(/);
    assert.match(browse, /useLibraryRegistryRead\(/);
    assert.doesNotMatch(browse, /apiFetch|getCachedApiResponse/);
    // Mounted Browse/registry/read fixtures own debounce, cancellation,
    // credential drift and stale completion; metadata is not cached by path.
});

test('version upgrades reconcile the canonical runtime schema', () => {
    const migration = read('free-library', 'includes', 'core', 'class-free-library-migration.php');
    const database = read('free-library', 'includes', 'class-free-library-database.php');

    assert.match(migration, /Free_Library_Database::instance\(\)->create_tables\(\)/);
    assert.match(
        database,
        /KEY catalogue_listing \(status, parent_id, is_unlisted, date_created\)/,
    );
    assert.match(database, /KEY staged_owner_created \(item_id, author_id, date_created\)/);
    assert.match(database, /SHARED_ACCESS_STAGING_INDEX = 'free_library_entity_user_unique_v2'/);
    assert.match(database, /ADD UNIQUE KEY/);
    assert.match(database, /\(entity_type, entity_id, user_id\)/);
    // Shared-index promotion and retry behavior is covered by shared-access-upgrade-regression.php.
});

test('virtual routes and included-item queries respect WordPress runtime contracts', () => {
    const router = read('free-library', 'includes', 'core', 'class-free-library-router.php');
    const items = read(
        'free-library',
        'includes',
        'rest-api',
        'class-free-library-rest-items-controller.php',
    );

    assert.match(
        router,
        /add_filter\( 'pre_get_shortlink', array\( \$this, 'filter_virtual_shortlink' \), 10, 4 \)/,
    );
    assert.match(router, /return \$this->filter_dummy_post_link\( '', -1 \)/);
    assert.match(items, /'include'\s*=>\s*(?:array\s*\(|\[)\s*'type'\s*=>\s*'array'/);
    assert.match(items, /'items'\s*=>\s*(?:array\s*\(|\[)\s*'type'\s*=>\s*'integer'/);
    assert.match(items, /\$request->set_param\( 'include', array_map\( 'intval', \$item_ids \) \)/);
});
