import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const pluginRoot = path.join(root, 'free-library');

const read = (relativePath) => fs.readFileSync(path.join(pluginRoot, relativePath), 'utf8');
const main = read('free-library.php');
const assets = read('includes/class-free-library-frontend-assets.php');
const drive = read('includes/class-free-library-google-drive-api.php');
const youtube = read('includes/class-free-library-youtube-api.php');
const authorization = read('includes/class-free-library-google-authorization.php');
const bp = read('includes/class-free-library-bp-integration.php');
const helpers = read('includes/free-library-helpers.php');

function constructorBody(source) {
    const match = source.match(/private function __construct\(\)\s*\{([\s\S]*?)\n\s*\}/);
    assert.ok(match, 'private constructor should exist');
    return match[1];
}

test('Google API singleton constructors perform no token refresh or remote I/O', () => {
    for (const source of [drive, youtube]) {
        const body = constructorBody(source);
        assert.doesNotMatch(
            body,
            /refresh_access_token|fetchAccessToken|revokeToken|new Google_Client/,
        );
        assert.match(source, /extends\s+Free_Library_Google_Authorization/);
    }
    // The shared authorization base owns lazy client initialization for both APIs.
    assert.match(authorization, /ensure_client|initialize_client/);
});

test('OAuth refresh callers retain cache reuse and finally release their lease', () => {
    // Both APIs inherit the one refresh path, so its lease discipline lives here.
    assert.match(authorization, /Free_Library_Google_Token_Coordinator::acquire_refresh_lock/);
    assert.match(authorization, /Free_Library_Google_Token_Coordinator::get_cached_access_token/);
    assert.match(authorization, /finally\s*\{[\s\S]*release_refresh_lock/);
});

test('background token refresh is registered without scheduling work on every request', () => {
    assert.match(main, /free_library_refresh_google_tokens/);
    assert.match(main, /handle_google_token_refresh/);
    const constructor = constructorBody(main);
    assert.doesNotMatch(constructor, /wp_next_scheduled|wp_schedule_event/);
});

test('Free Library registers globally but prepares bundles and bootstrap only on demand', () => {
    assert.match(
        main,
        /wp_enqueue_scripts['"],\s*array\(\s*\$this,\s*['"]register_scripts['"]\s*\)/,
    );
    assert.match(main, /public function enqueue_app_assets/);
    assert.match(main, /frontend_assets->register_scripts\(\)/);
    assert.match(main, /frontend_assets->enqueue_app_assets\(\)/);
    assert.match(assets, /app_assets_prepared/);
    assert.doesNotMatch(
        constructorBody(main),
        /Free_Library_Google_Drive_API::instance|Free_Library_YouTube_API::instance/,
    );
});

test('BuddyPress does not load the full Library bundle after every activity loop', () => {
    assert.doesNotMatch(bp, /bp_after_activity_loop/);
    assert.doesNotMatch(
        bp,
        /bp_is_activity_component\(\)\s*\|\|\s*bp_is_group\(\)\s*\|\|\s*bp_is_user\(\)/,
    );
});

test('mediaelement and activity assets are scoped to actual Library content', () => {
    assert.doesNotMatch(
        helpers,
        /bp_is_activity_component\(\)[\s\S]{0,250}\|\|[\s\S]{0,250}bp_is_group\(\)/,
    );
    assert.match(
        helpers,
        /bp_current_component\(\)[\s\S]*library|bp_is_current_component\(\s*['"]library['"]\s*\)/,
    );
});
