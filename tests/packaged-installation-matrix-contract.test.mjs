import assert from 'node:assert/strict';
import { createHash } from 'node:crypto';
import { spawnSync } from 'node:child_process';
import {
    copyFile,
    mkdir,
    mkdtemp,
    open,
    readFile,
    readdir,
    rm,
    symlink,
    writeFile,
} from 'node:fs/promises';
import { delimiter, join } from 'node:path';
import { tmpdir } from 'node:os';
import test from 'node:test';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('..', import.meta.url));
const read = (path) => readFile(join(root, path), 'utf8');

test('Network checkout preflight accepts clones and linked worktrees before Docker', async () => {
    const scratch = await mkdtemp(join(tmpdir(), 'free-library-matrix-network-'));
    const repository = join(scratch, 'network');
    const linked = join(scratch, 'linked');
    const plain = join(scratch, 'plain');
    const bin = join(scratch, 'bin');
    const dockerLog = join(scratch, 'docker.log');
    const git = (args) => {
        const result = spawnSync('git', args, { encoding: 'utf8' });
        assert.equal(result.status, 0, result.stderr);
    };

    try {
        await mkdir(repository);
        await mkdir(plain);
        await mkdir(bin);
        git(['init', '--quiet', repository]);
        git([
            '-C',
            repository,
            '-c',
            'user.name=Fixture',
            '-c',
            'user.email=fixture@example.invalid',
            'commit',
            '--quiet',
            '--allow-empty',
            '--no-gpg-sign',
            '-m',
            'Synthetic Network checkout',
        ]);
        git(['-C', repository, 'worktree', 'add', '--quiet', '--detach', linked]);
        await writeFile(
            join(bin, 'docker'),
            '#!/bin/sh\nprintf \'%s\\n\' "$*" >> "$FL_MATRIX_DOCKER_LOG"\nexit 91\n',
            { mode: 0o755 },
        );
        const env = {
            ...process.env,
            PATH: `${bin}${delimiter}${process.env.PATH}`,
            FL_MATRIX_DOCKER_LOG: dockerLog,
        };
        delete env.FL_MATRIX_PACKAGE_PATH;
        delete env.FL_MATRIX_PACKAGE_SHA256;
        for (const checkout of [repository, linked, plain]) {
            await writeFile(dockerLog, '');
            const result = spawnSync(
                'bash',
                [join(root, 'tests/integration/run-packaged-installation-matrix.sh')],
                { env: { ...env, FL_MATRIX_NETWORK_ROOT: checkout }, encoding: 'utf8' },
            );
            assert.equal(result.status, 1, result.stderr);
            if (checkout === plain) {
                assert.match(result.stderr, /requires a Network Git checkout/);
                assert.equal(await readFile(dockerLog, 'utf8'), '');
            } else {
                assert.match(result.stderr, /requires Docker Compose/);
                assert.equal(await readFile(dockerLog, 'utf8'), 'compose version\n');
            }
        }
    } finally {
        await rm(scratch, { force: true, recursive: true });
    }
});

test('the opt-in packaged installation matrix proves four isolated package states and the neutral protected setup journey', async () => {
    const [runner, compose, fixture, matrixFixture, assertions, packageText, lifecycle, plugin] =
        await Promise.all([
            read('tests/integration/run-packaged-installation-matrix.sh'),
            read('tests/integration/packaged-installation-matrix.compose.yml'),
            read('tests/fixtures/packaged-matrix/iarf-lms-gateway-fixture.php'),
            read('tests/fixtures/packaged-matrix/matrix-fixture.php'),
            read('tests/fixtures/packaged-matrix/matrix-assertions.php'),
            read('package.json'),
            read('free-library/includes/core/class-free-library-installation-lifecycle.php'),
            read('free-library/free-library.php'),
        ]);
    const packageJson = JSON.parse(packageText);

    assert.equal(
        packageJson.scripts['test:packaged-installation-matrix'],
        'bash tests/integration/run-packaged-installation-matrix.sh',
    );
    assert.equal(
        packageJson.scripts['test:packaged-installation-matrix-contract'],
        'node --test tests/packaged-installation-matrix-contract.test.mjs',
    );
    assert.match(
        packageJson.scripts['test:node-contracts'],
        /npm run test:packaged-installation-matrix-contract/,
    );
    assert.equal((runner.match(/^\s*npm run zip$/gm) ?? []).length, 1);
    assert.equal((runner.match(/^assert_library_source_at_commit$/gm) ?? []).length, 2);
    assert.match(runner, /FL_MATRIX_PACKAGE_PATH/);
    assert.match(runner, /FL_MATRIX_PACKAGE_SHA256/);
    assert.match(runner, /MATRIX_PACKAGE_MODE='build'/);
    assert.match(runner, /install -m0444 "\$\{LIBRARY_ARCHIVE_SOURCE\}" "\$\{LIBRARY_ARCHIVE\}"/);
    assert.match(runner, /MATRIX_PACKAGE_ACTUAL_SHA256.*MATRIX_PACKAGE_SHA256/);
    const packagePreflight = runner.indexOf(
        'if [[ -v FL_MATRIX_PACKAGE_PATH || -v FL_MATRIX_PACKAGE_SHA256 ]]',
    );
    const dockerCheck = runner.indexOf('for command in docker git sha256sum zip unzip;');
    assert.ok(
        packagePreflight >= 0 && packagePreflight < dockerCheck,
        'retained archive inputs must be validated before Docker checks',
    );
    const retainedBranch = runner.indexOf(
        'if [[ "${MATRIX_PACKAGE_MODE}" == \'retained\' ]]; then',
        dockerCheck,
    );
    const buildBranch = runner.indexOf(
        "else\n\tprintf '%s\\n' 'Building the Free Library release archive",
        retainedBranch,
    );
    const branchEnd = runner.indexOf('\nfi\nassert_library_source_at_commit', buildBranch);
    assert.ok(retainedBranch >= 0 && buildBranch > retainedBranch && branchEnd > buildBranch);
    assert.doesNotMatch(
        runner.slice(retainedBranch, buildBranch),
        /npm run zip|dist\/free-library\.zip/,
    );
    assert.match(runner.slice(buildBranch, branchEnd), /npm run zip/);
    assert.match(runner, /diff --cached --quiet -- free-library/);
    assert.match(runner, /ls-files --others --exclude-standard -- free-library/);
    assert.match(runner, /assert_matrix_harness_at_commit/);
    assert.match(
        runner,
        /requires its runner, compose file, fixtures, and source contract to match committed HEAD/,
    );
    assert.match(runner, /dist\/free-library\.zip/);
    assert.match(runner, /LIBRARY_SHA256/);
    assert.match(runner, /unzip -Z1.*library-archive-entries\.txt/);
    assert.match(
        runner,
        /grep -Fqx.*class-free-library-installation-lifecycle\.php.*library-archive-entries\.txt/,
    );
    assert.equal((runner.match(/FL_MATRIX_LIBRARY_ZIP=\$\{LIBRARY_ARCHIVE\}/g) ?? []).length, 1);
    for (const row of ['fresh-neutral', 'fresh-iarf', 'legacy', 'ready-missing-items']) {
        assert.match(runner, new RegExp(`run_row ${row.replaceAll('-', '\\-')}`));
        assert.match(assertions, new RegExp(row.replaceAll('-', '\\-')));
    }
    assert.match(runner, /FL_MATRIX_PHASE=legacy_seed/);
    assert.match(runner, /FL_MATRIX_PHASE=ready_missing_items_seed/);
    assert.match(runner, /matrix-fixture\.php/);
    assert.match(runner, /FL_MATRIX_LIBRARY_ZIP=\$\{LIBRARY_ARCHIVE\}/);
    assert.match(runner, /plugin install \/fixtures\/package\/free-library\.zip --activate/);
    assert.match(runner, /plugin install \/fixtures\/package\/free-library\.zip --quiet/);
    assert.match(runner, /plugin activate free-library/);
    assert.match(runner, /rewrite structure '\/%postname%\/' --quiet/);
    assert.doesNotMatch(runner, /--file[^\n]*migration-rehearsal/);
    assert.match(
        runner,
        /git -C "\$\{NETWORK_ROOT\}" show "\$\{NETWORK_COMMIT\}:\$\{source_path\}"/,
    );
    assert.match(
        runner,
        /PROJECTION_SOURCE='wp-content\/plugins\/iarf-network\/inc\/lms\/services\/class-library-gateway\.php'/,
    );
    assert.match(
        runner,
        /AUTHORING_SOURCE='wp-content\/plugins\/iarf-network\/inc\/lms\/services\/class-library-authoring-gateway\.php'/,
    );
    assert.doesNotMatch(runner + compose, /deployment-backups/);
    assert.doesNotMatch(compose, /^\s*ports:/m);
    assert.doesNotMatch(compose, /\.\.\/\.\.\/free-library:/);
    assert.match(compose, /free-library\.zip:ro,z/);
    assert.match(compose, /iarf-lms-gateway-fixture\.zip:ro,z/);
    assert.match(compose, /\.\.\/fixtures\/packaged-matrix:\/fixtures\/packaged-matrix:ro,z/);
    assert.match(runner, /compose config --quiet/);
    assert.match(runner, /unzip -tqq/);
    assert.match(runner, /for attempt in 1 2 3/);
    assert.match(runner, /down --volumes --remove-orphans --rmi local/);
    assert.match(runner, /cleanup retained Compose resources/);
    assert.match(runner, /compose exec --no-TTY wordpress php -r/);
    assert.match(
        runner,
        /current committed activation-provenance, neutral protected setup, and healthy\/unready\/recovered gateway-fixture compatibility evidence; it is not browser\/container bootstrap or full Network activation/,
    );
    assert.match(fixture, /IARF_LMS_DB_Installer/);
    assert.match(fixture, /register_activation_hook/);
    assert.match(fixture, /\$wpdb->insert\(/);
    assert.match(fixture, /'id'\s*=> 7/);
    assert.match(fixture, /'course_id'\s*=> 73/);
    assert.match(fixture, /'file_version_id'\s*=> 77/);
    assert.match(fixture, /1 !== \$attachment_inserted/);
    const pluginValidation = assertions.indexOf('matrix row has an unexpected active-plugin set');
    const gatewayPhase = assertions.indexOf(
        "$gateway_phase = getenv( 'FL_MATRIX_GATEWAY_PHASE' );",
    );
    const publicItemCreation = assertions.indexOf(
        '$item_id = free_library_matrix_public_rest_item();',
    );
    assert.ok(
        pluginValidation >= 0 &&
            pluginValidation < gatewayPhase &&
            gatewayPhase < publicItemCreation,
        'gateway phase checks must follow row/plugin validation and precede public item creation',
    );
    assert.match(assertions, /false === \$gateway_phase/);
    assert.match(assertions, /unknown host gateway phase/);
    assert.match(assertions, /function free_library_matrix_assert_iarf_gateway_unready/);
    assert.match(assertions, /function free_library_matrix_assert_iarf_gateway_provenance/);
    assert.match(
        assertions,
        /preflight_media_upload\( 73, 'attachment', 7, 'translated_document', 'en', 'original', 91, 1 \)/,
    );
    assert.match(assertions, /'invalid_media_role' === \(\s*\$translated_preflight\['reason'\]/);
    assert.match(assertions, /0 === \(\s*\$translated_preflight\['source_version_id'\]/);
    const healthyGatewayAssertions = runner.indexOf(
        'compose run --rm --no-deps -e "FL_MATRIX_ROW=${row}" cli --allow-root eval-file /fixtures/packaged-matrix/matrix-assertions.php',
    );
    const unreadyVersionUpdate = runner.indexOf(
        'option update iarf_lms_db_version 0.0.0 --autoload=no --quiet',
    );
    const unreadyGatewayCheck = runner.indexOf('-e FL_MATRIX_GATEWAY_PHASE=unready');
    const recoveredVersionUpdate = runner.indexOf(
        'option update iarf_lms_db_version 1.0.0 --autoload=no --quiet',
    );
    const recoveredGatewayCheck = runner.indexOf('-e FL_MATRIX_GATEWAY_PHASE=recovered');
    assert.ok(
        healthyGatewayAssertions >= 0 &&
            healthyGatewayAssertions < unreadyVersionUpdate &&
            unreadyVersionUpdate < unreadyGatewayCheck &&
            unreadyGatewayCheck < recoveredVersionUpdate &&
            recoveredVersionUpdate < recoveredGatewayCheck,
        'fresh-iarf must run healthy, schema-unready, then recovered checks in order',
    );
    const phaseBlockStart = runner.lastIndexOf(
        'if [ \'fresh-iarf\' = "${row}" ]; then',
        unreadyVersionUpdate,
    );
    const phaseBlockEnd = runner.indexOf('\n\tfi', recoveredGatewayCheck);
    const phaseBlock = runner.slice(phaseBlockStart, phaseBlockEnd);
    assert.equal((phaseBlock.match(/compose run --rm --no-deps/g) ?? []).length, 4);
    assert.equal((phaseBlock.match(/-e "FL_MATRIX_ROW=\$\{row\}"/g) ?? []).length, 2);
    assert.match(matrixFixture, /legacy_seed/);
    assert.match(matrixFixture, /ready_missing_items_seed/);
    assert.match(matrixFixture, /fresh_post_p2_06b/);
    assert.match(matrixFixture, /autoload.*no/s);
    assert.equal((matrixFixture.match(/null !== \$wpdb->get_var/g) ?? []).length, 2);
    assert.match(assertions, /rest_do_request/);
    assert.match(assertions, /anonymous catalogue/);
    assert.match(assertions, /function free_library_matrix_rest_json/);
    assert.match(assertions, /Content-Type.*application\/json/s);
    assert.match(assertions, /function free_library_matrix_fresh_setup_journey/);
    assert.match(assertions, /same-version adoption transition changed its plan fingerprint/);
    assert.match(assertions, /page-aware command upgrade did not bind a new plan fingerprint/);
    for (const route of [
        '/free-library/v1/setup/state',
        '/free-library/v1/setup/presentation',
        '/free-library/v1/setup/adoption/preview',
        '/free-library/v1/setup/adoption/confirm',
        '/free-library/v1/setup/adoption/apply-visibility',
        '/free-library/v1/setup/adoption/prepare-catalogue-page',
        '/free-library/v1/setup/adoption/apply-catalogue-page',
    ]) {
        assert.match(assertions, new RegExp(route.replaceAll('/', '\\/')));
    }
    for (const command of [
        'installation_context.replace',
        'public_presentation.replace',
        'installation_adoption.preview',
        'installation_adoption.confirm',
        'installation_adoption.apply_visibility',
        'installation_adoption.prepare_catalogue_page',
        'installation_adoption.apply_catalogue_page',
    ]) {
        assert.match(assertions, new RegExp(command.replaceAll('.', '\\.')));
    }
    assert.match(assertions, /rest_not_logged_in/);
    assert.match(assertions, /wp_insert_user/);
    assert.match(assertions, /matrix_setup_actor/);
    assert.match(assertions, /\(int\) \$actor_id > 1/);
    assert.match(assertions, /1 !== \(int\) \$page->post_author/);
    assert.match(assertions, /expected_setup_revision'\s*=> 1/);
    assert.match(assertions, /preset_id'\s*=> 'personal_vault'/);
    assert.match(assertions, /page_choice'.*'create_new'/s);
    assert.match(assertions, /confirmation_token/);
    assert.match(assertions, /unset\( \$visibility_token \)/);
    assert.match(assertions, /unset\( \$page_token \)/);
    assert.match(assertions, /Free_Library_Setup_Adoption_Page::PROVENANCE_META/);
    assert.match(assertions, /get_permalink\( \$page_id \) === free_library_get_catalogue_url\(\)/);
    assert.match(
        assertions,
        /page adoption did not schedule the compatible next-request rewrite flush/,
    );
    assert.doesNotMatch(assertions, /flush_rewrite_rules\s*\(/);
    assert.match(assertions, /Free_Library_Public_Presentation::public_projection/);
    assert.match(assertions, /array\( 'catalogue_name', 'catalogue_summary' \) === array_keys/);
    assert.match(assertions, /Free_Library_Installation_Context::get_public_runtime/);
    assert.match(assertions, /! array_key_exists\( 'identity'/);
    assert.match(
        assertions,
        /wp_set_current_user\( 0 \);\s*\$shortcode = do_shortcode\( '\[free_library\]' \)/,
    );
    assert.match(assertions, /catalogue noscript fallback leaked private installation identity/);
    assert.match(assertions, /protected identity\/public-copy\/catalogue-page setup/);
    assert.match(assertions, /expected_plugins/);
    assert.match(assertions, /in_array\( strtolower/);
    assert.match(assertions, /serialize\( \$expected \)/);
    assert.match(assertions, /maybe_serialize\( false \)/);
    assert.match(assertions, /free_library_needs_flush/);
    assert.match(assertions, /wp_next_scheduled/);
    assert.match(assertions, /rewrite_rules/);
    assert.equal(
        (assertions.match(/free_library_matrix_assert_no_catalogue_mutation\(\)/g) ?? []).length,
        3,
    );
    assert.ok(
        assertions.lastIndexOf('free_library_matrix_assert_no_catalogue_mutation();') <
            assertions.indexOf('$page_id = free_library_matrix_fresh_setup_journey();'),
        'the neutral setup journey must run only after both no-mutation activation checks',
    );
    assert.match(assertions, /decide_item_metadata_view/);
    assert.match(assertions, /Free_Library_Policy_Service::decide_item_index/);
    assert.match(assertions, /IARF_LMS_Library_Gateway/);
    assert.match(assertions, /preflight_media_upload/);
    assert.match(lifecycle, /class Free_Library_Installation_Lifecycle/);
    assert.match(plugin, /class-free-library-installation-lifecycle\.php/);
});

test('matrix completion requires an executed matching row or gateway phase', async () => {
    const runner = await read('tests/integration/run-packaged-installation-matrix.sh');
    const helper = runner.match(/^require_matrix_assertion_result\(\) \{[\s\S]*?^\}/m)?.[0];
    assert.ok(helper, 'matrix result helper must be available for execution');
    const scratch = await mkdtemp(join(tmpdir(), 'free-library-matrix-result-'));
    const output = join(scratch, 'assertions.log');
    try {
        for (const [label, text, prefix, status] of [
            ['row', 'fresh-neutral row passed: item 17.\n', 'fresh-neutral row passed:', 0],
            ['empty', '', 'fresh-neutral row passed:', 1],
            [
                'warning',
                'Warning: file_get_contents: Permission denied\n',
                'fresh-neutral row passed:',
                1,
            ],
            ['wrong row', 'legacy row passed: item 17.\n', 'fresh-neutral row passed:', 1],
            [
                'embedded marker',
                'Warning: fresh-neutral row passed:\n',
                'fresh-neutral row passed:',
                1,
            ],
            [
                'gateway',
                'fresh-iarf unready gateway phase passed: refused.\n',
                'fresh-iarf unready gateway phase passed:',
                0,
            ],
            [
                'wrong phase',
                'fresh-iarf recovered gateway phase passed: allowed.\n',
                'fresh-iarf unready gateway phase passed:',
                1,
            ],
        ]) {
            await writeFile(output, text, { mode: 0o600 });
            const result = spawnSync(
                'bash',
                [
                    '-c',
                    `${helper}\nrequire_matrix_assertion_result "$1" "$2"`,
                    'matrix-result',
                    output,
                    prefix,
                ],
                { encoding: 'utf8' },
            );
            assert.equal(result.status, status, label);
        }
    } finally {
        await rm(scratch, { recursive: true, force: true });
    }
});

test('invalid retained package inputs fail before Docker or matrix temp resources', async (t) => {
    const scratch = await mkdtemp(join(tmpdir(), 'free-library-matrix-input-contract-'));
    const bin = join(scratch, 'bin');
    const matrixTemp = join(scratch, 'matrix-tmp');
    const stubLog = join(scratch, 'stub-invocations.log');
    const dockerLog = join(scratch, 'docker-invocations.log');
    const source = join(scratch, 'retained.zip');
    const link = join(scratch, 'retained-link.zip');
    const oversized = join(scratch, 'oversized-sparse.zip');
    const isolatedRoot = join(scratch, 'library-only');
    const runnerDirectory = join(isolatedRoot, 'tests/integration');
    const runner = join(runnerDirectory, 'run-packaged-installation-matrix.sh');
    const bytes = Buffer.from('synthetic retained Library archive input');
    const digest = createHash('sha256').update(bytes).digest('hex');

    try {
        await mkdir(runnerDirectory, { recursive: true });
        await copyFile(join(root, 'tests/integration/run-packaged-installation-matrix.sh'), runner);
        await mkdir(bin, { recursive: true });
        await mkdir(matrixTemp, { recursive: true });
        await writeFile(stubLog, '');
        await writeFile(dockerLog, '');
        await writeFile(source, bytes);
        await symlink(source, link);
        const oversizedHandle = await open(oversized, 'w');
        await oversizedHandle.truncate(67108865);
        await oversizedHandle.close();
        const dockerStub = '#!/bin/sh\nprintf \'%s\\n\' "$*" >> "$FL_MATRIX_DOCKER_LOG"\nexit 91\n';
        const stub =
            '#!/bin/sh\nprintf \'%s\\n\' "${0##*/} $*" >> "$FL_MATRIX_STUB_LOG"\nexit 91\n';
        await writeFile(join(bin, 'docker'), dockerStub, { mode: 0o755 });
        for (const command of ['install', 'mktemp', 'npm', 'unzip', 'zip']) {
            await writeFile(join(bin, command), stub, { mode: 0o755 });
        }

        const cases = [
            {
                name: 'path without checksum',
                env: { FL_MATRIX_PACKAGE_PATH: source },
                expected: /Set FL_MATRIX_PACKAGE_PATH and FL_MATRIX_PACKAGE_SHA256 together/,
            },
            {
                name: 'checksum without path',
                env: { FL_MATRIX_PACKAGE_SHA256: digest },
                expected: /Set FL_MATRIX_PACKAGE_PATH and FL_MATRIX_PACKAGE_SHA256 together/,
            },
            {
                name: 'both provided inputs empty',
                env: { FL_MATRIX_PACKAGE_PATH: '', FL_MATRIX_PACKAGE_SHA256: '' },
                expected: /must both be non-empty/,
            },
            {
                name: 'empty provided path',
                env: { FL_MATRIX_PACKAGE_PATH: '', FL_MATRIX_PACKAGE_SHA256: digest },
                expected: /must both be non-empty/,
            },
            {
                name: 'empty provided checksum',
                env: { FL_MATRIX_PACKAGE_PATH: source, FL_MATRIX_PACKAGE_SHA256: '' },
                expected: /must both be non-empty/,
            },
            {
                name: 'malformed checksum',
                env: { FL_MATRIX_PACKAGE_PATH: source, FL_MATRIX_PACKAGE_SHA256: 'not-a-digest' },
                expected: /64 lowercase hexadecimal characters/,
            },
            {
                name: 'uppercase checksum',
                env: {
                    FL_MATRIX_PACKAGE_PATH: source,
                    FL_MATRIX_PACKAGE_SHA256: digest.toUpperCase(),
                },
                expected: /64 lowercase hexadecimal characters/,
            },
            {
                name: 'nonexistent file',
                env: {
                    FL_MATRIX_PACKAGE_PATH: join(scratch, 'missing.zip'),
                    FL_MATRIX_PACKAGE_SHA256: digest,
                },
                expected: /readable regular non-symlink file/,
            },
            {
                name: 'symlink input',
                env: { FL_MATRIX_PACKAGE_PATH: link, FL_MATRIX_PACKAGE_SHA256: digest },
                expected: /readable regular non-symlink file/,
            },
            {
                name: 'checksum mismatch',
                env: { FL_MATRIX_PACKAGE_PATH: source, FL_MATRIX_PACKAGE_SHA256: '0'.repeat(64) },
                expected: /does not match FL_MATRIX_PACKAGE_PATH/,
            },
            {
                name: 'oversized sparse file',
                env: {
                    FL_MATRIX_PACKAGE_PATH: oversized,
                    FL_MATRIX_PACKAGE_SHA256: '0'.repeat(64),
                },
                expected: /no larger than 64 MiB/,
            },
        ];

        for (const { name, env: inputs, expected } of cases) {
            await t.test(name, async () => {
                const env = {
                    ...process.env,
                    PATH: [bin, process.env.PATH].filter(Boolean).join(delimiter),
                    TMPDIR: matrixTemp,
                    FL_MATRIX_STUB_LOG: stubLog,
                    FL_MATRIX_DOCKER_LOG: dockerLog,
                };
                delete env.FL_MATRIX_PACKAGE_PATH;
                delete env.FL_MATRIX_PACKAGE_SHA256;
                Object.assign(env, inputs);

                const result = spawnSync('bash', [runner], {
                    cwd: root,
                    encoding: 'utf8',
                    env,
                    timeout: 15_000,
                });

                assert.equal(result.error, undefined, result.error?.message);
                assert.equal(result.status, 2, `${name} should fail during input preflight`);
                assert.match(result.stderr, expected, `${name} did not report its input failure`);
                assert.equal(
                    await readFile(stubLog, 'utf8'),
                    '',
                    `${name} invoked a guarded external command`,
                );
                assert.equal(await readFile(dockerLog, 'utf8'), '', `${name} invoked Docker`);
                assert.deepEqual(
                    await readdir(matrixTemp),
                    [],
                    `${name} created a matrix temp resource`,
                );
            });
        }
    } finally {
        await rm(scratch, { force: true, recursive: true });
    }
});
