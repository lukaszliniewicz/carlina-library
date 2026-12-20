#!/usr/bin/env node
// Installs the tracked pre-push guard for this clone: npm run hooks:install.
//
// It sets core.hooksPath=scripts/hooks only when that would shadow nothing.
// An existing hooks directory (anything in .git/hooks other than the sample
// hooks) or an existing core.hooksPath is left unchanged, and the developer is
// told how to chain the guard into that setup instead.
import { execFileSync } from 'node:child_process';
import { readdirSync } from 'node:fs';
import path from 'node:path';
import process from 'node:process';

export const GUARD_HOOKS_PATH = 'scripts/hooks';

function git(repoRoot, args) {
    return execFileSync('git', ['-C', repoRoot, ...args], { encoding: 'utf8' });
}

function configuredHooksPath(repoRoot) {
    try {
        return git(repoRoot, ['config', '--get', 'core.hooksPath']).trim();
    } catch {
        // Exit 1 means unset; any other failure is a real error.
        return '';
    }
}

function existingHooks(repoRoot) {
    const hooksDir = path.resolve(
        repoRoot,
        git(repoRoot, ['rev-parse', '--git-path', 'hooks']).trim(),
    );
    try {
        return {
            hooksDir,
            names: readdirSync(hooksDir).filter((name) => !name.endsWith('.sample')),
        };
    } catch (error) {
        if (error.code === 'ENOENT') {
            return { hooksDir, names: [] };
        }
        throw error;
    }
}

function printChainHelp() {
    console.error('To keep your hooks, chain the guard into them instead:');
    console.error('  - call it from your pre-push hook, before your hook reads stdin:');
    console.error(
        '        sh "$(git rev-parse --show-toplevel)/scripts/hooks/pre-push" "$@" || exit $?',
    );
    console.error('    (the guard reads the pushed refs from stdin; if your hook needs them');
    console.error('     too, save them first with refs=$(cat) and feed both hooks)');
    console.error('  - or copy scripts/hooks/pre-push into your own hooks directory:');
    console.error('    it finds the guard from the repository root.');
}

function installHooks(repoRoot) {
    const configured = configuredHooksPath(repoRoot);
    if (configured === GUARD_HOOKS_PATH) {
        console.log(
            `The public tree guard is already installed (core.hooksPath=${GUARD_HOOKS_PATH}).`,
        );
        return 0;
    }
    if (configured) {
        console.error(`core.hooksPath is already set to "${configured}"; it is left unchanged.`);
        printChainHelp();
        return 1;
    }
    const { hooksDir, names } = existingHooks(repoRoot);
    if (names.length) {
        console.error(
            `Existing hooks in ${hooksDir}: ${names.join(', ')}; core.hooksPath is left unchanged.`,
        );
        printChainHelp();
        return 1;
    }
    git(repoRoot, ['config', 'core.hooksPath', GUARD_HOOKS_PATH]);
    console.log(`Installed: core.hooksPath=${GUARD_HOOKS_PATH} (the pre-push public tree guard).`);
    return 0;
}

function main() {
    let repoRoot;
    try {
        repoRoot = git(process.cwd(), ['rev-parse', '--show-toplevel']).trim();
    } catch {
        console.error('hooks:install must run inside a Git working tree.');
        return 1;
    }
    return installHooks(repoRoot);
}

process.exitCode = main();
