import assert from 'node:assert/strict';
import { execFileSync, spawnSync } from 'node:child_process';
import {
    chmod,
    copyFile,
    mkdir,
    mkdtemp,
    readdir,
    readFile,
    rm,
    writeFile,
} from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import test from 'node:test';
import { fileURLToPath } from 'node:url';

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
        'shivammathur/setup-php@c91f2a269170e088f7ac26baf75b2ed61772ce8a',
        'actions/checkout@3d3c42e5aac5ba805825da76410c181273ba90b1',
        'actions/setup-node@8fccf151e3ba8038c300f83b40c8fd1e94f9c5ce',
        'shivammathur/setup-php@c91f2a269170e088f7ac26baf75b2ed61772ce8a',
        'actions/checkout@3d3c42e5aac5ba805825da76410c181273ba90b1',
        'actions/setup-node@8fccf151e3ba8038c300f83b40c8fd1e94f9c5ce',
        'shivammathur/setup-php@c91f2a269170e088f7ac26baf75b2ed61772ce8a',
        'actions/checkout@3d3c42e5aac5ba805825da76410c181273ba90b1',
        'actions/setup-node@8fccf151e3ba8038c300f83b40c8fd1e94f9c5ce',
    ]);
    assert.equal((workflow.match(/persist-credentials: false/g) ?? []).length, 5);
    assert.equal((workflow.match(/package-manager-cache: false/g) ?? []).length, 4);
});

test('the public tree guard runs only in the canonical repository and never with private inputs', () => {
    const guardJob = workflowJob('public-tree-guard');

    assert.match(guardJob, /^\s*name: Public tree guard$/m);
    assert.match(
        guardJob,
        /^\s*if: github\.repository == 'lukaszliniewicz\/carlina-library'$/m,
        'a fork checks its own tree, and the private patterns and identity stay local',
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
        /uses:\s*shivammathur\/setup-php@c91f2a269170e088f7ac26baf75b2ed61772ce8a[\s\S]*?php-version:\s*["']?8\.2["']?[\s\S]*?extensions:\s*gd, mysqli, zip, exif, intl, mbstring, xml, xsl, fileinfo[\s\S]*?tools:\s*composer:2\.10\.2[\s\S]*?coverage:\s*none/,
    );

    const pinnedNpmInstall = 'run: npm install --global npm@11.16.0';
    const npmInstallPosition = nodeContractsJob.indexOf(pinnedNpmInstall);
    const nodeCiPosition = nodeContractsJob.indexOf('run: npm ci');
    assert.ok(npmInstallPosition >= 0 && nodeCiPosition > npmInstallPosition);
    assert.equal((workflow.match(/run: npm install --global npm@11\.16\.0/g) ?? []).length, 2);

    assert.match(
        nodeContractsJob,
        /uses:\s*shivammathur\/setup-php@c91f2a269170e088f7ac26baf75b2ed61772ce8a[\s\S]*?php-version:\s*["']?8\.2["']?/,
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
        // The committed build must be what this clean install builds.
        'git status --porcelain -- free-library/build',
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
        'shivammathur/setup-php@c91f2a269170e088f7ac26baf75b2ed61772ce8a',
    ]) {
        assert.ok(uses.includes(shared), `release must reuse the contract-CI pin ${shared}`);
    }

    assert.match(releaseWorkflow, /does not match the plugin header version/);
    assert.match(releaseWorkflow, /run: npm run zip$/m);
    assert.match(releaseWorkflow, /run: npm run zip:theme$/m);
    assert.match(releaseWorkflow, /composer --working-dir=free-library install[\s\S]*?--no-dev/);
    assert.match(releaseWorkflow, /format: cyclonedx-json/);
    assert.match(
        releaseWorkflow,
        /sha256sum free-library\.zip carlina-library-app\.zip free-library\.sbom\.cdx\.json > SHA256SUMS\.txt/,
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

test('CI shellcheck covers every script the package lints', () => {
    const linted = [
        ...packageJson.scripts['check:shell'].matchAll(/(?:^|\s)((?:scripts|tests)\/[^\s]+\.sh)/g),
    ]
        .map((match) => match[1])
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

test('the container workflow only reads, is pinned, and tries the image that it built', async () => {
    const container = await readFile(join(root, '.github/workflows/container.yml'), 'utf8');

    assert.match(container, /^permissions:\s*\n\s+contents: read$/m);
    assert.doesNotMatch(container, /pull_request_target|secrets\.|write/);
    for (const [, action] of container.matchAll(/^\s*uses: (\S+)/gm)) {
        assert.match(action, /@[0-9a-f]{40}$/);
    }
    assert.match(
        container,
        /docker build --tag carlina-library:test --build-context packages=dist/,
    );
    assert.match(container, /container\/test\.sh carlina-library:test playground\/demo/);
});

test('the image is made of a release, tried on both architectures, and published only when that is switched on', async () => {
    const image = await readFile(join(root, '.github/workflows/image.yml'), 'utf8');
    const release = await readFile(join(root, '.github/workflows/release.yml'), 'utf8');
    const dockerfile = await readFile(join(root, 'container/Dockerfile'), 'utf8');

    assert.match(image, /^permissions:\s*\n\s+contents: read$/m);
    assert.doesNotMatch(image, /pull_request|secrets\./);
    for (const [, action] of image.matchAll(/^\s*uses: (\S+)/gm)) {
        assert.match(action, /@[0-9a-f]{40}$/);
    }
    assert.match(release, /needs: release[\s\S]*uses: \.\/\.github\/workflows\/image\.yml/);
    assert.match(image, /gh attestation verify "\$file"[^\n]*--signer-workflow/);
    assert.match(image, /runner: ubuntu-24\.04\n/);
    assert.match(image, /runner: ubuntu-24\.04-arm\n/);

    // Every step or job that writes to the registry asks first, and the image is tried before.
    const parts = image.split(/\n(?= {4}\w+:\n| {12}- name:)/);
    const writing = parts.filter((part) => /docker push|imagetools create/.test(part));
    assert.equal(writing.length, 3);
    assert.match(writing[0], /if: vars\.PUBLISH_IMAGE == 'yes'/);
    assert.match(
        image,
        /name: Publish it\n\s+needs: \[look, build\]\n\s+if: vars\.PUBLISH_IMAGE == 'yes'/,
    );
    const inOrder = (...marks) => {
        const places = marks.map((mark) => image.indexOf(mark));
        assert.ok(!places.includes(-1), `the workflow has ${marks.join(' and ')}`);
        assert.deepEqual(
            places,
            [...places].sort((a, b) => a - b),
        );
    };
    inOrder('container/test.sh', 'docker push');
    // Nobody can fetch it by a name that people use before it is attested.
    inOrder('attest-build-provenance@', '$IMAGE:latest');
    assert.match(writing[1], /create --tag "\$joined"/);
    assert.match(writing[2], /names=\(--tag "\$IMAGE:\$version"/);

    // The workflow finds the repairs of WordPress by the form of this line.
    assert.match(
        dockerfile,
        /^FROM wordpress:[0-9]+\.[0-9]+(\.[0-9]+)?-[a-z0-9.-]+@sha256:[0-9a-f]{64} AS base$/m,
    );
});

test('the image pins its base and keeps the program out of the volume it inherits', async () => {
    const dockerfile = await readFile(join(root, 'container/Dockerfile'), 'utf8');
    const kept = /^VOLUME (\[.*\])$/m.exec(dockerfile);

    assert.match(dockerfile, /^FROM wordpress:\S+@sha256:[0-9a-f]{64} AS base$/m);
    // The base image declares /var/www/html a volume; a program there would survive every update.
    assert.match(dockerfile, /mv \/usr\/src\/wordpress \/srv\/library/);
    assert.doesNotMatch(dockerfile, /^(?:COPY|RUN).*\/var\/www\/html/m);
    assert.deepEqual(JSON.parse(kept[1]), ['/srv/library/wp-content/uploads', '/var/lib/library']);
});

test('the release rehearsal workflow is label-gated, pinned and named after the gate steps', async () => {
    const rehearsals = await readFile(join(root, '.github/workflows/rehearsals.yml'), 'utf8');

    assert.match(rehearsals, /^name: Release rehearsals$/m);
    assert.match(rehearsals, /^\s+workflow_dispatch:$/m);
    assert.match(
        rehearsals,
        /^\s+pull_request:\s*\n\s+types: \[synchronize, reopened, labeled\]$/m,
    );
    // Only the rehearsal label starts a run on a labeled event.
    assert.match(
        rehearsals,
        /github\.event\.action != 'labeled' \|\| github\.event\.label\.name == 'release-rehearsals'/,
    );
    assert.match(rehearsals, /^permissions:\s*\n\s+contents: read$/m);
    assert.match(rehearsals, /cancel-in-progress: true/);
    // An unrelated label event runs in a group of its own, so it cannot cancel a
    // rehearsal, and a burst of them (Dependabot adds several labels) cannot cancel
    // one another either: each ends as skipped.
    assert.match(
        rehearsals,
        /github\.event\.label\.name != 'release-rehearsals'\) && format\('-ignored-\{0\}', github\.run_id\)/,
    );
    // Every checkout tests the pull request head, the commit the gate compares.
    const checkouts = [
        ...rehearsals.matchAll(
            /uses: actions\/checkout@[^\n]*\n\s+with:\n((?:\s+#[^\n]*\n)*)\s+ref: ([^\n]+)/g,
        ),
    ];
    assert.equal(checkouts.length, (rehearsals.match(/uses: actions\/checkout@/g) ?? []).length);
    for (const checkout of checkouts) {
        assert.equal(checkout[2].trim(), '${{ github.event.pull_request.head.sha || github.sha }}');
    }
    assert.doesNotMatch(rehearsals, /pull_request_target|secrets\.|permissions:[\s\S]*?write/);
    for (const match of rehearsals.matchAll(/^\s*uses: (.+)$/gm)) {
        assert.match(
            match[1],
            /^[^@\s]+@[0-9a-f]{40}(?:\s+#.*)?$/,
            `action ${match[1]} must be pinned by full SHA`,
        );
    }
    assert.match(
        rehearsals,
        /contains\(github\.event\.pull_request\.labels\.\*\.name, 'release-rehearsals'\)/,
    );

    assert.match(rehearsals, /fail-fast: false/);
    const matrixStart = rehearsals.indexOf('matrix:');
    assert.ok(matrixStart > 0, 'the rehearsal matrix must exist');
    const matrix = rehearsals.slice(matrixStart, rehearsals.indexOf('steps:', matrixStart));
    const names = [...matrix.matchAll(/^\s+- name: (\S+)$/gm)].map((match) => match[1]);
    assert.deepEqual(names, [
        'migration-chromium',
        'migration-editor-save',
        'migration-mariadb',
        'migration-wp69',
        'structural-rehearsal',
        'neutral-installation-rehearsal',
        'remote-sources-rehearsal',
        'invitations-rehearsal',
        'file-command-rehearsal-mariadb',
    ]);
    // CI runs it without the family whose scenario is private.
    assert.match(
        await readFile(join(root, 'scripts/release-gate.sh'), 'utf8'),
        /unset 'ci_covered\[file-command-rehearsal-mariadb\]'\nrun file-command-rehearsal-mariadb /,
    );
    // --ci-run matches a successful job by name, so every matrix row must be a
    // step the gate knows.
    const gateSteps = execFileSync('bash', ['scripts/release-gate.sh', '--list'], {
        cwd: root,
        encoding: 'utf8',
    })
        .split('\n')
        .map((line) => line.split('\t')[1])
        .filter(Boolean);
    for (const name of names) {
        assert.ok(gateSteps.includes(name), `${name} must be a release-gate step`);
    }

    // One archive, built by the same script the gate uses, shared by the rows.
    assert.match(
        rehearsals,
        /run: bash scripts\/build-release-archive\.sh dist\/free-library\.zip --replace/,
    );
    assert.match(rehearsals, /uses: actions\/upload-artifact@[0-9a-f]{40}/);
    assert.match(rehearsals, /uses: actions\/download-artifact@[0-9a-f]{40}/);
    assert.match(rehearsals, /sha256sum free-library\.zip > free-library\.zip\.sha256/);
    assert.match(rehearsals, /sha256sum --check free-library\.zip\.sha256/);
    assert.match(rehearsals, /FL_MIGRATION_REHEARSAL_PACKAGE_PATH=/);
    assert.match(rehearsals, /FL_MIGRATION_REHEARSAL_PACKAGE_SHA256=/);
    assert.match(rehearsals, /npx playwright install --with-deps chromium/);
    assert.match(rehearsals, /if: always\(\)/);
    assert.match(rehearsals, /retention-days: 3/);
});

test('the release gate takes a verified rehearsal run as step evidence', async (t) => {
    const temp = await mkdtemp(join(tmpdir(), 'release-gate-ci-run-'));
    t.after(() => rm(temp, { recursive: true, force: true }));
    const repo = join(temp, 'repo');
    const bin = join(temp, 'bin');
    await mkdir(join(repo, 'scripts'), { recursive: true });
    await mkdir(bin, { recursive: true });
    await copyFile(join(root, 'scripts/release-gate.sh'), join(repo, 'scripts/release-gate.sh'));
    await writeFile(join(repo, 'README.md'), 'first tree\n');
    execFileSync('git', ['init', '--quiet', '--initial-branch=main', repo]);
    execFileSync('git', ['-C', repo, 'config', 'user.name', 'Rehearsal Test']);
    execFileSync('git', ['-C', repo, 'config', 'user.email', 'test@example.invalid']);
    execFileSync('git', ['-C', repo, 'add', '.']);
    execFileSync('git', ['-C', repo, 'commit', '--quiet', '-m', 'first tree']);
    execFileSync('git', [
        '-C',
        repo,
        'remote',
        'add',
        'origin',
        'https://github.com/example/rehearsals.git',
    ]);
    const git = (...args) =>
        execFileSync('git', ['-C', repo, ...args], { encoding: 'utf8' }).trim();
    const firstCommit = git('rev-parse', 'HEAD');
    await writeFile(join(repo, 'README.md'), 'second tree\n');
    execFileSync('git', ['-C', repo, 'commit', '--quiet', '-am', 'second tree']);
    const secondCommit = git('rev-parse', 'HEAD');

    const ghStub = `#!/usr/bin/env bash
set -euo pipefail
json=''
while [ "$#" -gt 0 ]; do
    if [ "$1" = '--json' ]; then json=$2; fi
    shift
done
case "$json" in
    jobs) cat "$(dirname "$0")/jobs.json" ;;
    *) cat "$(dirname "$0")/run.json" ;;
esac
`;
    await writeFile(join(bin, 'gh'), ghStub);
    await writeFile(join(bin, 'npx'), '#!/usr/bin/env bash\nexit 0\n');
    await chmod(join(bin, 'gh'), 0o755);
    await chmod(join(bin, 'npx'), 0o755);
    const writeRun = async (headCommit, jobConclusion) => {
        await writeFile(
            join(bin, 'run.json'),
            JSON.stringify({
                status: 'completed',
                conclusion: 'success',
                workflowName: 'Release rehearsals',
                headSha: headCommit,
                url: 'https://github.com/example/rehearsals/actions/runs/7',
            }),
        );
        await writeFile(
            join(bin, 'jobs.json'),
            JSON.stringify({
                jobs: [
                    {
                        name: 'structural-rehearsal',
                        status: 'completed',
                        conclusion: jobConclusion,
                    },
                    { name: 'migration-mariadb', status: 'completed', conclusion: 'failure' },
                ],
            }),
        );
    };
    let outNumber = 0;
    const runGate = async () => {
        outNumber += 1;
        const out = join(temp, `out-${outNumber}`);
        const result = spawnSync(
            'bash',
            [
                'scripts/release-gate.sh',
                '--out',
                out,
                '--ci-run',
                '7',
                '--no-network',
                '--only',
                'structural-rehearsal',
            ],
            {
                cwd: repo,
                encoding: 'utf8',
                env: { ...process.env, PATH: `${bin}:${process.env.PATH}` },
            },
        );
        const summary =
            result.status === 0 || result.status === 1
                ? await readFile(join(out, 'summary.tsv'), 'utf8')
                : '';
        return { result, summary };
    };

    await writeRun(secondCommit, 'success');
    const covered = await runGate();
    assert.equal(covered.result.status, 0, `${covered.result.stdout}\n${covered.result.stderr}`);
    assert.match(
        covered.summary,
        /^structural-rehearsal\t0\t0\tpassed by CI: https:\/\/github\.com\/example\/rehearsals\/actions\/runs\/7$/m,
    );
    assert.match(covered.result.stdout, /CI evidence: run 7 /);

    await writeRun(firstCommit, 'success');
    const mismatched = await runGate();
    assert.equal(mismatched.result.status, 2, 'a run for another tree is a usage error');
    assert.match(mismatched.result.stderr, /differs from HEAD's tree/);

    await writeRun(secondCommit, 'failure');
    const failedJob = await runGate();
    assert.equal(failedJob.result.status, 1, 'a failed CI job leaves the step to run locally');
    assert.doesNotMatch(failedJob.summary, /passed by CI/);
    assert.match(failedJob.summary, /^structural-rehearsal\t[1-9]\d*\t/m);
});
