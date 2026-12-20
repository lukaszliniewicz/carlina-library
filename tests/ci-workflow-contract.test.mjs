import assert from 'node:assert/strict';
import { readdir, readFile } from 'node:fs/promises';
import { join } from 'node:path';
import test from 'node:test';
import { fileURLToPath } from 'node:url';
import { matchesAny, parsePatterns } from '../scripts/public-tree/scan.mjs';

const root = fileURLToPath(new URL('..', import.meta.url));
const packageJson = JSON.parse(await readFile(join(root, 'package.json'), 'utf8'));
const workflow = await readFile(join(root, '.github/workflows/quality.yml'), 'utf8');
const phpRunner = await readFile(join(root, 'scripts/run-php-contracts.sh'), 'utf8');

function workflowJob(name) {
    const marker = new RegExp(`^([ \t]*)${name}:[ \t]*$`, 'm');
    const match = marker.exec(workflow);

    assert.notEqual(match, null, `Expected workflow job "${name}"`);

    const indent = match[1].length;
    const remainder = workflow.slice(match.index + match[0].length);
    const nextJob = remainder.search(new RegExp(`^ {${indent}}[a-z0-9-]+:\\s*$`, 'm'));

    return nextJob === -1 ? remainder : remainder.slice(0, nextJob);
}

test('contract CI uses unprivileged triggers and immutable action revisions', () => {
    const uses = [...workflow.matchAll(/^\s*uses: ([^@\s]+@[0-9a-f]{40})(?:\s+#.*)?$/gm)].map(
        (match) => match[1],
    );

    assert.match(workflow, /^permissions:\s*\n\s+contents:\s*["']?read["']?\s*$/m);
    assert.match(workflow, /^\s+pull_request:\s*$/m);
    assert.doesNotMatch(workflow, /pull_request_target|secrets\.|permissions:[\s\S]*?write/);
    assert.match(workflow, /cancel-in-progress: true/);
    assert.match(workflow, /timeout-minutes: 20/);
    assert.match(workflow, /timeout-minutes: 25/);
    assert.match(workflow, /timeout-minutes: 8/);
    assert.deepEqual(uses, [
        'actions/checkout@3d3c42e5aac5ba805825da76410c181273ba90b1',
        'actions/checkout@3d3c42e5aac5ba805825da76410c181273ba90b1',
        'actions/setup-node@8fccf151e3ba8038c300f83b40c8fd1e94f9c5ce',
        'shivammathur/setup-php@eb7c497e18156a6bbabfef1d3a82760b9eda3962',
        'actions/checkout@3d3c42e5aac5ba805825da76410c181273ba90b1',
        'actions/setup-node@8fccf151e3ba8038c300f83b40c8fd1e94f9c5ce',
        'shivammathur/setup-php@eb7c497e18156a6bbabfef1d3a82760b9eda3962',
        'actions/checkout@3d3c42e5aac5ba805825da76410c181273ba90b1',
        'actions/setup-node@8fccf151e3ba8038c300f83b40c8fd1e94f9c5ce',
        'shivammathur/setup-php@eb7c497e18156a6bbabfef1d3a82760b9eda3962',
        'actions/checkout@3d3c42e5aac5ba805825da76410c181273ba90b1',
        'actions/setup-node@8fccf151e3ba8038c300f83b40c8fd1e94f9c5ce',
    ]);
    assert.equal((workflow.match(/persist-credentials: false/g) ?? []).length, 5);
    assert.equal((workflow.match(/package-manager-cache: false/g) ?? []).length, 4);
});

test('the public tree guard runs only in the public repository and never with private inputs', () => {
    const guardJob = workflowJob('public-tree-guard');

    assert.match(guardJob, /^\s*name: Public tree guard$/m);
    assert.match(
        guardJob,
        /^\s*if: github\.repository == 'lukaszliniewicz\/carlina-library'$/m,
        'the private repository holds operator records and must not run the tree guard',
    );
    assert.match(guardJob, /^\s*timeout-minutes: 8$/m);
    assert.match(
        guardJob,
        /uses: actions\/checkout@3d3c42e5aac5ba805825da76410c181273ba90b1[\s\S]*?fetch-depth: 0/,
        'the range check needs the full history',
    );
    assert.match(
        guardJob,
        /node scripts\/public-tree\/guard\.mjs --tree --range "\$\{base\}\.\.\$\{head\}"/,
    );
    assert.match(guardJob, /PR_BASE_SHA: \$\{\{ github\.event\.pull_request\.base\.sha \}\}/);
    assert.match(guardJob, /PR_HEAD_SHA: \$\{\{ github\.event\.pull_request\.head\.sha \}\}/);
    assert.match(guardJob, /EVENT_BEFORE: \$\{\{ github\.event\.before \}\}/);
    assert.doesNotMatch(
        guardJob,
        /--identity|--patterns/,
        'outside contributors use their own addresses and the private patterns stay local',
    );
});

test('shell and workflow analysis uses checksum-pinned official binaries', () => {
    assert.match(workflow, /^\s*SHELLCHECK_VERSION:\s*["']?0\.11\.0["']?\s*$/m);
    assert.match(
        workflow,
        /^\s*SHELLCHECK_SHA256:\s*["']?8c3be12b05d5c177a04c29e3c78ce89ac86f1595681cab149b65b97c4e227198["']?\s*$/m,
    );
    assert.match(workflow, /^\s*ACTIONLINT_VERSION:\s*["']?1\.7\.12["']?\s*$/m);
    assert.match(
        workflow,
        /^\s*ACTIONLINT_SHA256:\s*["']?8aca8db96f1b94770f1b0d72b6dddcb1ebb8123cb3712530b08cc387b349a3d8["']?\s*$/m,
    );
    assert.match(
        workflow,
        /github\.com\/koalaman\/shellcheck\/releases\/download\/v\$\{SHELLCHECK_VERSION\}/,
    );
    assert.match(
        workflow,
        /github\.com\/rhysd\/actionlint\/releases\/download\/v\$\{ACTIONLINT_VERSION\}/,
    );
    assert.equal((workflow.match(/sha256sum --check --status/g) ?? []).length, 2);
    assert.match(workflow, /shellcheck --external-sources/);
    assert.match(workflow, /actionlint -no-color/);
});

test('contract CI separates the chosen Node and PHP evidence lanes', () => {
    assert.match(workflow, /node:\s*\n\s+-\s*["']?22["']?\s*\n\s+-\s*["']?24["']?/);
    assert.match(workflow, /php:\s*\n\s+-\s*["']?8\.2["']?\s*\n\s+-\s*["']?8\.5["']?/);
    assert.match(workflow, /run: npm ci/);
    assert.match(workflow, /run: npm run quality/);
    assert.match(workflow, /run: npm run test:node-contracts/);
    assert.match(
        workflow,
        /composer --working-dir=free-library install --no-interaction --no-progress --prefer-dist --no-dev/,
    );
    assert.match(
        workflow,
        /composer --working-dir=tools\/phpcs install --no-interaction --no-progress --prefer-dist/,
    );
    assert.match(workflow, /node scripts\/check-phpcs-baseline\.mjs --check/);
    assert.match(workflow, /tools: composer:2\.10\.2/);
    assert.match(workflow, /php scripts\/verify-library-runtime\.php free-library/);
    assert.match(workflow, /run: bash scripts\/run-php-contracts\.sh/);
});

test('production artifact job verifies a clean-built installable ZIP', () => {
    const nodeContractsJob = workflowJob('node-contracts');
    const productionArtifactJob = workflowJob('production-artifact');

    assert.match(productionArtifactJob, /^\s*runs-on:\s*ubuntu-24\.04\s*$/m);
    assert.match(productionArtifactJob, /^\s*timeout-minutes:\s*20\s*$/m);
    assert.doesNotMatch(productionArtifactJob, /^\s*(?:needs|permissions|strategy):/m);
    assert.match(
        productionArtifactJob,
        /uses: actions\/checkout@3d3c42e5aac5ba805825da76410c181273ba90b1[\s\S]*?persist-credentials: false/,
    );
    assert.match(
        productionArtifactJob,
        /uses:\s*actions\/setup-node@8fccf151e3ba8038c300f83b40c8fd1e94f9c5ce[\s\S]*?node-version:\s*["']?24\.18\.0["']?[\s\S]*?package-manager-cache:\s*false/,
    );
    assert.match(
        productionArtifactJob,
        /uses:\s*shivammathur\/setup-php@eb7c497e18156a6bbabfef1d3a82760b9eda3962[\s\S]*?php-version:\s*["']?8\.2["']?[\s\S]*?extensions:\s*gd, mysqli, zip, exif, intl, mbstring, xml, xsl, fileinfo[\s\S]*?tools:\s*composer:2\.10\.2[\s\S]*?coverage:\s*none/,
    );

    const pinnedNpmInstall = 'run: npm install --global npm@11.16.0';
    const npmInstallPosition = nodeContractsJob.indexOf(pinnedNpmInstall);
    const nodeCiPosition = nodeContractsJob.indexOf('run: npm ci');
    assert.ok(npmInstallPosition >= 0 && nodeCiPosition > npmInstallPosition);
    assert.equal((workflow.match(/run: npm install --global npm@11\.16\.0/g) ?? []).length, 2);

    assert.match(
        nodeContractsJob,
        /uses:\s*shivammathur\/setup-php@eb7c497e18156a6bbabfef1d3a82760b9eda3962[\s\S]*?php-version:\s*["']?8\.2["']?/,
    );

    function assertVerifiedWpCliSetup(job) {
        const gettextPosition = job.indexOf('sudo apt-get install --yes gettext');
        const downloadPosition = job.indexOf(
            'https://github.com/wp-cli/wp-cli/releases/download/v2.12.0/wp-cli-2.12.0.phar',
        );
        const checksumPosition = job.indexOf('sha256sum --check');
        const exportPosition = job.indexOf('IARF_WP_CLI=');

        assert.ok(gettextPosition >= 0, 'gettext must be installed from apt');
        assert.ok(downloadPosition >= 0, 'the pinned WP-CLI Phar must be downloaded');
        assert.ok(
            job.includes('RUNNER_TEMP/iarf-wp-cli-2.12.0.phar'),
            'WP-CLI must be stored under RUNNER_TEMP',
        );
        assert.ok(job.includes('ce34ddd838f7351d6759068d09793f26755463b4a4610a5a5c0a97b68220d85c'));
        assert.ok(checksumPosition > downloadPosition, 'WP-CLI must be checked after download');
        assert.ok(
            exportPosition > checksumPosition,
            'WP-CLI must be exported only after checksum verification',
        );
        assert.ok(
            job.includes('>> "$GITHUB_ENV"'),
            'the verified path must be exported to GITHUB_ENV',
        );
        assert.match(job, /curl --fail --show-error --location/);
        assert.match(job, /--proto '=https'/);
        assert.match(job, /--proto-redir '=https'/);
        assert.match(job, /--tlsv1\.2/);
        assert.doesNotMatch(job, /curl[^\n]*(?:--insecure|\s-k(?:\s|$))/);
    }

    assertVerifiedWpCliSetup(nodeContractsJob);
    assertVerifiedWpCliSetup(productionArtifactJob);
    assert.ok(
        nodeContractsJob.indexOf('sudo apt-get install --yes gettext') <
            nodeContractsJob.indexOf('run: npm run quality') &&
            nodeContractsJob.indexOf('IARF_WP_CLI=') <
                nodeContractsJob.indexOf('run: npm run quality'),
        'gettext and verified WP-CLI setup must precede the quality job invocation',
    );

    const productionCommands = [
        'run: npm install --global npm@11.16.0',
        'run: npm ci',
        'run: composer --working-dir=free-library install --no-dev --no-interaction --no-progress --prefer-dist --no-plugins',
        'run: composer --working-dir=free-library audit --locked --no-dev',
        'run: composer --working-dir=free-library check-platform-reqs --no-dev',
        'run: rm -rf -- free-library/build',
        'run: npm run build',
        'run: npm run check:bundle',
        'run: npm run check:portability',
        'run: npm run check:appearance',
        'run: npm run i18n:compile',
        'run: bash scripts/build-release-archive.sh dist/free-library.zip',
    ];
    const commandPositions = productionCommands.map((command) =>
        productionArtifactJob.indexOf(command),
    );
    assert.ok(commandPositions.every((position) => position >= 0));
    assert.deepEqual(
        commandPositions,
        [...commandPositions].sort((left, right) => left - right),
    );
    const archivePosition = productionArtifactJob.indexOf(
        'run: bash scripts/build-release-archive.sh dist/free-library.zip',
    );
    assert.ok(
        productionArtifactJob.indexOf('sudo apt-get install --yes gettext') < archivePosition &&
            productionArtifactJob.indexOf('IARF_WP_CLI=') < archivePosition,
        'gettext and verified WP-CLI setup must precede archive creation',
    );
    assert.deepEqual(
        [...productionArtifactJob.matchAll(/^\s+run: rm -rf -- (.+)$/gm)].map((match) => match[1]),
        ['free-library/build'],
    );
    assert.equal(
        (
            productionArtifactJob.match(
                /^\s+run: bash scripts\/build-release-archive\.sh dist\/free-library\.zip$/gm,
            ) ?? []
        ).length,
        1,
    );
});

test('the release workflow is guarded, pinned and publishes verified artifacts', async () => {
    const releaseWorkflow = await readFile(join(root, '.github/workflows/release.yml'), 'utf8');

    assert.match(releaseWorkflow, /tags:\s*\n\s+-\s+'v\*'/);
    assert.match(releaseWorkflow, /workflow_dispatch:/);
    assert.match(
        releaseWorkflow,
        /if: github\.repository == 'lukaszliniewicz\/carlina-library'/,
        'the release job must do nothing in any other repository',
    );
    assert.match(releaseWorkflow, /persist-credentials: false/);
    for (const permission of ['contents: write', 'id-token: write', 'attestations: write']) {
        assert.match(releaseWorkflow, new RegExp(`^\\s+${permission}$`, 'm'));
    }
    assert.match(releaseWorkflow, /^permissions:\s*\n\s+contents: read$/m);
    assert.doesNotMatch(releaseWorkflow, /pull_request_target|secrets\./);

    const uses = [
        ...releaseWorkflow.matchAll(/^\s*uses: ([^@\s]+@[0-9a-f]{40})(?:\s+#.*)?$/gm),
    ].map((match) => match[1]);
    assert.ok(uses.length >= 4, 'every release action must be pinned by full SHA');
    for (const action of uses) {
        assert.match(action, /@[0-9a-f]{40}$/);
    }
    for (const shared of [
        'actions/checkout@3d3c42e5aac5ba805825da76410c181273ba90b1',
        'actions/setup-node@8fccf151e3ba8038c300f83b40c8fd1e94f9c5ce',
        'shivammathur/setup-php@eb7c497e18156a6bbabfef1d3a82760b9eda3962',
    ]) {
        assert.ok(uses.includes(shared), `release must reuse the contract-CI pin ${shared}`);
    }

    assert.match(releaseWorkflow, /does not match the plugin header version/);
    assert.match(releaseWorkflow, /run: npm run zip/);
    assert.match(releaseWorkflow, /composer --working-dir=free-library install[\s\S]*?--no-dev/);
    assert.match(releaseWorkflow, /format: cyclonedx-json/);
    assert.match(
        releaseWorkflow,
        /sha256sum free-library\.zip free-library\.sbom\.cdx\.json > SHA256SUMS\.txt/,
    );
    assert.match(releaseWorkflow, /attest-build-provenance@/);
    assert.match(releaseWorkflow, /gh release create "\$RELEASE_TAG"/);
});

test('the PHP contract runner includes every top-level PHP regression exactly once', async () => {
    const phpTests = (await readdir(join(root, 'tests')))
        .filter((name) => name.endsWith('.php'))
        .map((name) => `tests/${name}`)
        .sort();
    const runnerTests = [...phpRunner.matchAll(/^  (tests\/[^\s]+\.php)$/gm)]
        .map((match) => match[1])
        .sort();

    assert.deepEqual(runnerTests, phpTests);
    assert.equal(new Set(runnerTests).size, runnerTests.length);
});

test('CI shellcheck covers every script the package lints', async () => {
    // CI runs in the public repository; a script the public tree leaves out is linted
    // locally only (the exporter strips it from check:shell).
    const privatePatterns = parsePatterns(
        await readFile(join(root, 'scripts/public-tree/exclude.txt'), 'utf8'),
    );
    const linted = [
        ...packageJson.scripts['check:shell'].matchAll(/(?:^|\s)((?:scripts|tests)\/[^\s]+\.sh)/g),
    ]
        .map((match) => match[1])
        .filter((script) => !matchesAny(privatePatterns, script))
        .sort();
    const shellcheckBlock = workflow.slice(
        workflow.indexOf('shellcheck --external-sources'),
        workflow.indexOf('actionlint -no-color'),
    );
    const checked = [...shellcheckBlock.matchAll(/((?:scripts|tests)\/[^\s\\]+\.sh)/g)]
        .map((match) => match[1])
        .sort();

    assert.ok(linted.length > 0, 'the package must lint at least one shell script');
    assert.deepEqual(checked, linted, 'CI must shellcheck every script the package lints');
});

test('the Node aggregate retains every focused Node contract script', () => {
    const nodeContractScripts = Object.entries(packageJson.scripts)
        .filter(
            ([name, command]) =>
                name !== 'test:node-contracts' &&
                (command.startsWith('node --test tests/') ||
                    command.startsWith('wp-scripts test-unit-js')),
        )
        .map(([name]) => name)
        .sort();
    const aggregate = packageJson.scripts['test:node-contracts'];

    for (const script of nodeContractScripts) {
        assert.match(aggregate, new RegExp(`npm run ${script}(?: |$)`));
    }
    assert.match(packageJson.scripts.test, /npm run test:node-contracts/);
    assert.match(packageJson.scripts.test, /npm run test:php-contracts/);
});
