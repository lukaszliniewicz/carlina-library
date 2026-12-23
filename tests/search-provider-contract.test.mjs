import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const read = (relative) => fs.readFileSync(path.join(root, relative), 'utf8');

test('Library registers an optional canonical Network provider', () => {
    const plugin = read('free-library/free-library.php');
    const provider = read(
        'free-library/includes/services/class-free-library-network-search-provider.php',
    );

    assert.match(plugin, /interface_exists\( 'IARF_Search_Provider' \)/);
    assert.match(plugin, /iarf_network_search_providers/);
    assert.match(provider, /extends IARF_Search_Provider_Base/);
    assert.match(provider, /Free_Library_Item_Read_Service/);
    assert.match(provider, /Free_Library_Policy_Service::decide_item_discover/);
    assert.doesNotMatch(provider, /free_library_can_user_access_item/);
    assert.match(provider, /'bp_group_id'/);
    assert.match(provider, /Free_Library_LMS_Projection_Classifier::classify/);
    assert.match(provider, /'owned', 'ambiguous'/);
    assert.doesNotMatch(provider, /'exclude_lms_mode'\s*=>\s*true/);
});

test('structured Library discovery searches canonical attribution and taxonomy safely', () => {
    const service = read('free-library/includes/services/class-free-library-item-read-service.php');

    assert.match(service, /search_terms/);
    assert.match(service, /search_exact/);
    assert.match(service, /search_exclude/);
    assert.match(service, /EXISTS \(SELECT 1 FROM \{\$item_author_rel_table\}/);
    assert.match(service, /NULLIF\(iar_search\.display_name, ''\)/);
    assert.match(service, /EXISTS \(SELECT 1 FROM \{\$rel_table\}/);
    assert.match(service, /count_total/);
    assert.doesNotMatch(service, /SQL_CALC_FOUND_ROWS/);
    // The count reads the list's own tables and joins, before any order or limit is added.
    assert.match(service, /'SELECT COUNT\(DISTINCT i\.id\)' \. substr\( \$query\['sql'\]/);
    assert.match(service, /'search_relevance'\s*===\s*\$orderby/);
});

test('Library search projects canonical responsive cover derivatives', () => {
    const provider = read(
        'free-library/includes/services/class-free-library-network-search-provider.php',
    );
    const permissions = read('free-library/includes/free-library-permissions.php');
    const membershipAdapter = read(
        'free-library/includes/core/class-free-library-membership-adapter.php',
    );

    assert.match(provider, /\$item\['thumbnail_image'\]/);
    assert.match(provider, /'image_srcset'/);
    assert.match(provider, /'image_width'/);
    assert.match(provider, /'image_height'/);
    assert.match(provider, /'image_shape'\s*=>\s*\$this->image_shape\( \$image \)/);
    assert.match(provider, /\$width > \( \$height \* 1\.15 \)/);
    assert.match(
        permissions,
        /function free_library_is_editor_or_admin\( mixed \$user_id = 0 \): bool[\s\S]*Free_Library_Membership_Adapter::is_approved_principal/,
    );
    assert.match(
        permissions,
        /function free_library_current_user_has_member_access\(\)[\s\S]*Free_Library_Membership_Adapter::current_user_has_member_access/,
    );
    assert.match(membershipAdapter, /function_exists\( 'iarf_user_is_approved' \)/);
    assert.match(membershipAdapter, /return \(bool\) iarf_user_is_approved\( \$user_id \)/);
});
