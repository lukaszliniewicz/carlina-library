import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { join } from 'node:path';
import test from 'node:test';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('..', import.meta.url));
const read = (path) => readFile(join(root, path), 'utf8');
const escaped = (value) => value.replace(/[\\^$.*+?()[\]{}|]/g, '\\$&');

test('the packaged managed-copy job rehearsal is fixed, opt-in, and bounded', async () => {
    const [runner, compose, fixture, migration, mariadb, child, composer, packageText] =
        await Promise.all([
            read('tests/integration/run-managed-copy-job-rehearsal.sh'),
            read('tests/integration/managed-copy-job-rehearsal.compose.yml'),
            read('tests/integration/managed-copy-job-rehearsal.php'),
            read('tests/integration/migration-rehearsal.compose.yml'),
            read('tests/integration/migration-rehearsal.mariadb.compose.yml'),
            read('free-library/bin/managed-copy-job-child.php'),
            read(
                'free-library/includes/core/class-free-library-managed-copy-job-child-composer.php',
            ),
            read('package.json'),
        ]);
    const packageJson = JSON.parse(packageText);

    assert.equal(
        packageJson.scripts['test:managed-copy-job-rehearsal'],
        'bash tests/integration/run-managed-copy-job-rehearsal.sh',
    );
    assert.equal(
        packageJson.scripts['test:managed-copy-job-rehearsal:mariadb'],
        'FL_MANAGED_COPY_JOB_REHEARSAL_DATABASE=mariadb10.11 bash tests/integration/run-managed-copy-job-rehearsal.sh',
    );
    assert.equal(
        packageJson.scripts['test:managed-copy-job-rehearsal-contract'],
        'node --test tests/managed-copy-job-rehearsal-contract.test.mjs',
    );
    assert.match(
        packageJson.scripts['test:node-contracts'],
        /npm run test:managed-copy-job-rehearsal-contract/,
    );

    assert.match(runner, /^#!\/usr\/bin\/env bash/m);
    assert.match(runner, /set -Eeuo pipefail/);
    assert.match(runner, /build-release-archive\.sh/);
    assert.match(runner, /mysql8\.0/);
    assert.match(runner, /mariadb10\.11/);
    assert.match(runner, /FL_MANAGED_COPY_JOB_REHEARSAL_DATABASE/);
    assert.match(runner, /migration-rehearsal\.compose\.yml/);
    assert.match(runner, /migration-rehearsal\.mariadb\.compose\.yml/);
    assert.match(runner, /managed-copy-job-rehearsal\.compose\.yml/);
    assert.match(runner, /compose config --quiet/);
    assert.match(runner, /plugin install \/fixtures\/package\/free-library\.zip --activate/);
    assert.match(runner, /config set DB_HOST 'db:3306' --type=constant/);
    assert.match(runner, /config set DB_NAME "\$\{DB_NAME\}" --type=constant/);
    assert.match(runner, /config set DB_USER "\$\{DB_USER\}" --type=constant/);
    assert.match(runner, /config set DB_PASSWORD "\$\{DB_PASSWORD\}" --type=constant/);
    assert.match(runner, /config get FREE_LIBRARY_MANAGED_COPY_CHILD_CONFIGURATION/);
    assert.match(
        runner,
        /config set FREE_LIBRARY_MANAGED_COPY_CHILD_CONFIGURATION .* --raw --type=constant/,
    );
    assert.match(runner, /unexpected' => true/);
    assert.match(runner, /schema_version' => 1/);
    assert.match(runner, /'library' => '\/fixtures\/producer-source'/);
    assert.match(runner, /'managed_copy' => array/);
    assert.match(runner, /'store_id' => 'managed_copy'/);
    assert.match(runner, /'private_root' => '\/var\/lib\/free-library-producer'/);
    assert.match(runner, /'public_roots' => array\( '\/var\/www\/html' \)/);
    assert.match(runner, /'maximum_blob_bytes' => 1048576/);
    assert.match(runner, /source-schema apply --yes/);
    assert.match(runner, /source-schema verify/);
    assert.match(
        runner,
        /job-fixture \/fixtures\/managed-copy-job-rehearsal\.php --missing-child-configuration/,
    );
    assert.match(
        runner,
        /job-fixture \/fixtures\/managed-copy-job-rehearsal\.php --malformed-child-configuration/,
    );
    assert.ok(
        runner.indexOf('config get FREE_LIBRARY_MANAGED_COPY_CHILD_CONFIGURATION') <
            runner.indexOf('plugin install'),
        'child configuration absence must be checked before package installation',
    );
    assert.ok(
        runner.indexOf('source-schema verify') <
            runner.indexOf('Rehearsing absent packaged child configuration.'),
        'schema readiness must precede the absent-configuration scenario',
    );
    assert.ok(
        runner.indexOf('Rehearsing absent packaged child configuration.') <
            runner.indexOf('Rehearsing malformed packaged child configuration.'),
        'absent configuration must be exercised before malformed configuration',
    );
    assert.match(runner, /PROJECT="flcopyjob-\$\(random_hex 6\)"/);
    assert.doesNotMatch(runner, /PROJECT="\$\{FL_/);
    assert.match(runner, /project_resources_exist/);
    assert.match(runner, /docker ps --all --quiet/);
    assert.match(runner, /docker volume ls --quiet/);
    assert.match(runner, /docker network ls --quiet/);
    assert.ok(
        runner.indexOf('project_resources_exist') < runner.indexOf('mktemp'),
        'collision checks must precede disposable state',
    );
    assert.ok(
        runner.indexOf('project_resources_exist') < runner.indexOf('trap cleanup EXIT'),
        'collision checks must precede teardown traps',
    );
    assert.match(runner, /for attempt in 1 2 3/);
    assert.match(runner, /down --volumes --remove-orphans --rmi local/);
    assert.match(runner, /rm -rf -- "\$\{PACKAGE_DIRECTORY\}"/);
    assert.match(runner, /rm -rf -- "\$\{SOURCE_DIRECTORY\}"/);
    assert.match(runner, /free-library-managed-copy-job-rehearsal\.env\.\*/);

    assert.match(migration, /mysql:8\.0\.45@sha256:/);
    assert.match(mariadb, /mariadb:10\.11\.18-jammy@sha256:/);
    assert.match(
        compose,
        /wordpress:7\.1\.3-php8\.2-apache@sha256:ebfc4b47343dec0494d947b87ff5fb557645552f1831bece71cb73ac3789b03e/,
    );
    assert.match(compose, /user: [\'\"]33:33[\'\"]/);
    assert.match(compose, /wordpress_files:\/var\/www\/html:ro/);
    assert.match(compose, /\$\{FL_PRODUCER_SOURCE_DIR\}:\/fixtures\/producer-source:ro,z/);
    assert.match(compose, /managed_copy_job_private:\/var\/lib\/free-library-producer/);
    assert.doesNotMatch(compose, /WORDPRESS_CONFIG_EXTRA:/);
    assert.match(compose, /job-private-init/);
    assert.match(compose, /chmod 0700/);
    assert.match(compose, /chown 33:33/);
    const fixtureService = compose.split('  job-fixture:')[1].split('  wordpress:')[0];
    assert.doesNotMatch(fixtureService, /WORDPRESS_CONFIG_EXTRA/);

    assert.match(fixture, /Free_Library_Source_Boundary_Migration/);
    assert.match(fixture, /Free_Library_Source_Import_Application_Journal/);
    assert.match(fixture, /decide_catalogue_import_apply/);
    assert.match(fixture, /source_configurations/);
    assert.match(fixture, /'mount_alias' => 'library'/);
    assert.match(fixture, /'created_by'\s*=>\s*\$actor/);
    assert.match(fixture, /'updated_by'\s*=>\s*\$actor/);
    assert.match(fixture, /\$actor\s*=\s*isset\( \$spec\['actor'\] \).*: 1/);
    assert.match(fixture, /Free_Library_Supervised_Php_Child_Runner/);
    assert.match(fixture, /Free_Library_Managed_Copy_Supervised_Job_Handler/);
    assert.match(fixture, /Free_Library_Durable_Job_Handler_Registry/);
    assert.match(fixture, /Free_Library_Durable_Job_Database_Store/);
    assert.match(fixture, /Free_Library_Durable_Job_Executor/);
    assert.match(fixture, /\/usr\/local\/bin\/php/);
    assert.match(fixture, /managed-copy-job-child\.php/);
    assert.match(fixture, /'\/var\/www\/html'/);
    assert.match(fixture, /'schema_version'\s*=>\s*2/);
    assert.match(fixture, /'kind'\s*=>\s*'blob_import'/);
    assert.match(fixture, /idempotency_fingerprint/);
    assert.match(fixture, /->enqueue/);
    assert.match(fixture, /->claim/);
    assert.match(fixture, /->execute/);
    assert.match(fixture, /count\( \$claim\['jobs'\] \?\? array\(\) \)/);
    assert.match(fixture, /application_ref/);
    assert.match(fixture, /4 === \$primary_counts\['revision'\]/);
    assert.match(fixture, /private_file_count/);
    assert.match(fixture, /private_tree_snapshot/);
    assert.match(fixture, /\$capture\( \$root \)/);
    assert.match(fixture, /\$path === \$root \? '\.' : substr/);
    assert.match(fixture, /hash_file\( 'sha256', \$path \)/);
    assert.match(fixture, /'relative_name'/);
    assert.match(fixture, /'dev'/);
    assert.match(fixture, /'ino'/);
    assert.match(fixture, /'mtime'/);
    assert.match(fixture, /success_baseline/);
    assert.match(fixture, /require_success_baseline/);
    assert.match(fixture, /'source-drift'.*?\$successful_baseline, \$seeded\['primary'\]/s);
    assert.match(fixture, /'policy-denial'.*?\$successful_baseline, \$seeded\['primary'\]/s);
    assert.match(fixture, /'timeout'.*?\$successful_baseline/s);
    assert.match(fixture, /succeeded/);
    assert.match(
        fixture,
        /array\( 'schema_version', 'reason_code', 'counts', 'completed_at' \) === array_keys\( \$terminal_result \)/,
    );
    assert.match(fixture, /array\( 'completed_units' => 1, 'total_units' => 1 \)/);
    assert.match(fixture, /retry_wait/);
    assert.match(fixture, /transient_failure/);
    assert.match(fixture, /Free_Library_Managed_Copy_Job_Rehearsal_Stop_Observer/);
    assert.match(fixture, /proc_open/);
    assert.match(fixture, /proc_get_status/);
    assert.match(fixture, /proc_terminate/);
    assert.match(fixture, /STOP_SIGNAL = 19/);
    assert.match(fixture, /assert_reaped/);
    assert.match(fixture, /replay_enqueued/);
    assert.match(
        fixture,
        /\$application_journal->prepare\( \$seeded\['primary'\]\['intent'\], 1 \)/,
    );
    assert.match(fixture, /configuration_negative/);
    assert.match(fixture, /! defined\( 'FREE_LIBRARY_MANAGED_COPY_CHILD_CONFIGURATION' \)/);
    assert.match(fixture, /defined\( 'FREE_LIBRARY_MANAGED_COPY_CHILD_CONFIGURATION' \)/);
    assert.match(
        fixture,
        /array\( 'schema_version', 'mount_roots', 'blob_stores', 'unexpected' \) === array_keys\( \$loaded_configuration \)/,
    );
    assert.match(fixture, /array_key_exists\( 'unexpected'/);
    assert.match(fixture, /--missing-child-configuration/);
    assert.match(fixture, /--malformed-child-configuration/);
    assert.match(fixture, /source-drift/);
    assert.match(fixture, /policy-denial/);
    assert.match(fixture, /UPDATE \{\$tables\['source_configurations'\]\} SET payload/);
    assert.match(fixture, /wp_insert_user/);
    assert.match(fixture, /'subscriber'/);
    assert.match(fixture, /authority_not_ready/);
    assert.match(fixture, /authority_forbidden/);
    assert.match(fixture, /0 === \$counts\['blob'\]/);
    assert.match(fixture, /0 === \$counts\['binding'\]/);
    assert.match(fixture, /'prepared' === \$counts\['state'\]/);
    for (const forbidden of [
        '/fixtures',
        '/var/lib',
        '/var/www',
        'mount_alias',
        'store_id',
        'store_ref',
        'lease_token',
        'protocol',
        'stdout',
        'stderr',
        'pid',
        'SQL',
        'exception',
        'source_locator',
        'blob_uuid',
    ]) {
        assert.match(fixture, new RegExp(escaped(forbidden)));
    }
    for (const trigger of [
        'add_action',
        'wp_schedule_event',
        'wp_cron',
        'WP_CLI::add_command',
        'register_rest_route',
        'register_activation_hook',
    ]) {
        assert.doesNotMatch(fixture, new RegExp(escaped(trigger)));
    }

    assert.match(child, /managed-copy-job-child-composer\.php/);
    assert.match(child, /FREE_LIBRARY_MANAGED_COPY_CHILD_CONFIGURATION/);
    assert.match(child, /stream_get_contents\( STDIN/);
    assert.match(
        composer,
        /function __construct\( object \$wpdb, string \$table_prefix, array \$configuration/,
    );
    assert.match(composer, /function respond\( string \$request_payload \)/);
});
