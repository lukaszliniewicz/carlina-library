import { spawnSync } from "node:child_process";
import { mkdtemp, readFile, rm, rename, writeFile } from "node:fs/promises";
import { dirname, relative, resolve, sep } from "node:path";
import { fileURLToPath } from "node:url";

const projectRoot = resolve(dirname(fileURLToPath(import.meta.url)), "..");
const baselinePath = resolve(
  projectRoot,
  "docs/inventory/eslint-baseline.v1.json",
);
const wpScriptsPath = resolve(
  projectRoot,
  "node_modules/@wordpress/scripts/bin/wp-scripts.js",
);
const command =
  "node node_modules/@wordpress/scripts/bin/wp-scripts.js lint-js src --format json --no-cache";
const policy =
  "Exact ESLint ratchet for src: checks require zero errors and an exact match against the per-file and per-rule counts in this inventory. Use --write to intentionally accept a reviewed baseline change, including a reduction.";
const asOf = "2026-08-20";

const compareStrings = (left, right) =>
  left < right ? -1 : left > right ? 1 : 0;

const sortedEntries = (entries) =>
  entries.sort((left, right) => compareStrings(left.rule, right.rule));

const relativePosixPath = (filePath, root) => {
  const absolutePath = resolve(root, filePath);
  const relativePath = relative(root, absolutePath);
  if (
    !relativePath ||
    relativePath === ".." ||
    relativePath.startsWith(`..${sep}`) ||
    resolve(root, relativePath) !== absolutePath
  ) {
    throw new Error("ESLint returned a path outside the project root.");
  }
  return relativePath.split(sep).join("/");
};

const severityCounts = (messages) => {
  const counts = { errors: 0, warnings: 0 };
  for (const message of messages) {
    if (message?.severity === 2) {
      counts.errors += 1;
    } else if (message?.severity === 1) {
      counts.warnings += 1;
    } else {
      throw new Error("ESLint returned a diagnostic with an invalid severity.");
    }
  }
  return counts;
};

const normalizeRuleId = (ruleId) =>
  typeof ruleId === "string" && ruleId.length > 0 ? ruleId : "<unknown>";

/**
 * Reduce ESLint JSON output to a stable count-only manifest.
 *
 * No diagnostic message, source excerpt, location, or absolute path is
 * retained. The returned object is newly allocated and safe to serialize.
 */
export function summarizeEslintResults(results, root = projectRoot) {
  if (!Array.isArray(results)) {
    throw new Error("ESLint JSON output must be an array.");
  }

  const filesByPath = new Map();
  const rulesById = new Map();
  for (const result of results) {
    if (!result || typeof result !== "object") {
      throw new Error("ESLint JSON output contained an invalid file result.");
    }
    const filePath = relativePosixPath(result.filePath, root);
    const messages = Array.isArray(result.messages) ? result.messages : [];
    const messageCounts = severityCounts(messages);
    const reportedCounts = {
      errors: Number.isInteger(result.errorCount)
        ? result.errorCount
        : messageCounts.errors,
      warnings: Number.isInteger(result.warningCount)
        ? result.warningCount
        : messageCounts.warnings,
    };
    if (
      reportedCounts.errors < 0 ||
      reportedCounts.warnings < 0 ||
      (messages.length > 0 &&
        (reportedCounts.errors !== messageCounts.errors ||
          reportedCounts.warnings !== messageCounts.warnings))
    ) {
      throw new Error("ESLint file counts did not match its diagnostics.");
    }
    const file = filesByPath.get(filePath) ?? {
      path: filePath,
      errors: 0,
      warnings: 0,
      rules: new Map(),
    };
    file.errors += reportedCounts.errors;
    file.warnings += reportedCounts.warnings;
    for (const message of messages) {
      const rule = normalizeRuleId(message.ruleId);
      const fileRule = file.rules.get(rule) ?? {
        rule,
        errors: 0,
        warnings: 0,
      };
      const globalRule = rulesById.get(rule) ?? {
        rule,
        errors: 0,
        warnings: 0,
      };
      if (message.severity === 2) {
        fileRule.errors += 1;
        globalRule.errors += 1;
      } else {
        fileRule.warnings += 1;
        globalRule.warnings += 1;
      }
      file.rules.set(rule, fileRule);
      rulesById.set(rule, globalRule);
    }
    const unreportedCounts = {
      errors: reportedCounts.errors - messageCounts.errors,
      warnings: reportedCounts.warnings - messageCounts.warnings,
    };
    if (unreportedCounts.errors > 0 || unreportedCounts.warnings > 0) {
      const unknownRule = file.rules.get("<unknown>") ?? {
        rule: "<unknown>",
        errors: 0,
        warnings: 0,
      };
      unknownRule.errors += unreportedCounts.errors;
      unknownRule.warnings += unreportedCounts.warnings;
      const globalUnknownRule = rulesById.get("<unknown>") ?? {
        rule: "<unknown>",
        errors: 0,
        warnings: 0,
      };
      globalUnknownRule.errors += unreportedCounts.errors;
      globalUnknownRule.warnings += unreportedCounts.warnings;
      file.rules.set("<unknown>", unknownRule);
      rulesById.set("<unknown>", globalUnknownRule);
    }
    filesByPath.set(filePath, file);
  }

  const files = [...filesByPath.values()]
    .filter((file) => file.errors > 0 || file.warnings > 0)
    .sort((left, right) => compareStrings(left.path, right.path))
    .map((file) => ({
      path: file.path,
      errors: file.errors,
      warnings: file.warnings,
      rules: sortedEntries([...file.rules.values()]),
    }));
  const rules = sortedEntries([...rulesById.values()]);
  return {
    errors: rules.reduce((total, rule) => total + rule.errors, 0),
    warnings: rules.reduce((total, rule) => total + rule.warnings, 0),
    rules,
    files,
  };
}

export function buildEslintBaseline(summary) {
  return {
    schema_version: 1,
    as_of: asOf,
    command,
    policy,
    errors: summary.errors,
    warnings: summary.warnings,
    rules: summary.rules.map((rule) => ({ ...rule })),
    files: summary.files.map((file) => ({
      ...file,
      rules: file.rules.map((rule) => ({ ...rule })),
    })),
  };
}

const countShape = (value) =>
  value && typeof value === "object"
    ? {
        errors: Number.isInteger(value.errors) ? value.errors : null,
        warnings: Number.isInteger(value.warnings) ? value.warnings : null,
      }
    : { errors: null, warnings: null };

const indexRules = (rules) =>
  new Map(
    (Array.isArray(rules) ? rules : []).map((rule) => [
      rule?.rule,
      countShape(rule),
    ]),
  );

const indexFiles = (files) =>
  new Map(
    (Array.isArray(files) ? files : []).map((file) => [
      file?.path,
      {
        ...countShape(file),
        rules: indexRules(file?.rules),
      },
    ]),
  );

const compareCounts = (label, actual, expected, mismatches) => {
  if (actual.errors !== expected.errors) {
    mismatches.push(
      `${label} errors changed from ${expected.errors} to ${actual.errors}`,
    );
  }
  if (actual.warnings !== expected.warnings) {
    mismatches.push(
      `${label} warnings changed from ${expected.warnings} to ${actual.warnings}`,
    );
  }
};

const compareCountMaps = (label, actualMap, expectedMap, mismatches) => {
  const keys = [...new Set([...actualMap.keys(), ...expectedMap.keys()])]
    .filter((key) => typeof key === "string")
    .sort(compareStrings);
  for (const key of keys) {
    const actual = actualMap.get(key) ?? { errors: 0, warnings: 0 };
    const expected = expectedMap.get(key) ?? { errors: 0, warnings: 0 };
    if (!expectedMap.has(key)) {
      mismatches.push(`${label} ${key} is new/unbudgeted`);
    }
    if (!actualMap.has(key)) {
      mismatches.push(`${label} ${key} is missing/decreased`);
    }
    compareCounts(`${label} ${key}`, actual, expected, mismatches);
  }
};

/**
 * Compare a fresh count summary with the checked-in manifest.
 * An empty result is an exact match; every count or metadata drift is fatal.
 */
export function compareEslintBaseline(summary, baseline) {
  const mismatches = [];
  if (summary?.errors > 0) {
    mismatches.push(
      "current ESLint result contains errors; errors are never budgeted",
    );
  }
  if (baseline?.schema_version !== 1) {
    mismatches.push("baseline schema_version is stale or unsupported");
  }
  if (baseline?.as_of !== asOf) {
    mismatches.push("baseline as_of is stale");
  }
  if (baseline?.command !== command) {
    mismatches.push("baseline command is stale");
  }
  if (baseline?.policy !== policy) {
    mismatches.push("baseline policy is stale");
  }
  compareCounts(
    "overall",
    countShape(summary),
    countShape(baseline),
    mismatches,
  );
  compareCountMaps(
    "rule",
    indexRules(summary.rules),
    indexRules(baseline.rules),
    mismatches,
  );
  const actualFiles = indexFiles(summary.files);
  const expectedFiles = indexFiles(baseline.files);
  const fileKeys = [
    ...new Set([...actualFiles.keys(), ...expectedFiles.keys()]),
  ]
    .filter((key) => typeof key === "string")
    .sort(compareStrings);
  for (const filePath of fileKeys) {
    const actual = actualFiles.get(filePath) ?? {
      errors: 0,
      warnings: 0,
      rules: new Map(),
    };
    const expected = expectedFiles.get(filePath) ?? {
      errors: 0,
      warnings: 0,
      rules: new Map(),
    };
    if (!expectedFiles.has(filePath)) {
      mismatches.push(`file ${filePath} is new/unbudgeted`);
    }
    if (!actualFiles.has(filePath)) {
      mismatches.push(`file ${filePath} is missing/decreased`);
    }
    compareCounts(`file ${filePath}`, actual, expected, mismatches);
    compareCountMaps(
      `file ${filePath} rule`,
      actual.rules,
      expected.rules,
      mismatches,
    );
  }
  return mismatches;
}

const parseLintOutput = (stdout) => {
  try {
    return JSON.parse(stdout);
  } catch {
    throw new Error("ESLint returned output that was not parseable JSON.");
  }
};

const runLint = () => {
  const result = spawnSync(
    process.execPath,
    [wpScriptsPath, "lint-js", "src", "--format", "json", "--no-cache"],
    {
      cwd: projectRoot,
      encoding: "utf8",
      maxBuffer: 16 * 1024 * 1024,
    },
  );
  if (result.error) {
    throw new Error("Unable to start the installed WordPress ESLint command.");
  }
  let parsed;
  try {
    parsed = parseLintOutput(result.stdout ?? "");
  } catch {
    throw new Error(
      `ESLint command failed without parseable JSON (status ${
        result.status ?? "signal"
      }).`,
    );
  }
  const summary = summarizeEslintResults(parsed);
  if (result.status !== 0) {
    throw new Error(
      `ESLint command exited with status ${result.status ?? "signal"} (${
        summary.errors
      } errors, ${summary.warnings} warnings); baseline was not changed.`,
    );
  }
  return summary;
};

const writeBaselineAtomically = async (baseline) => {
  const temporaryDirectory = await mkdtemp(
    resolve(dirname(baselinePath), ".eslint-baseline-"),
  );
  const temporaryPath = resolve(temporaryDirectory, "eslint-baseline.v1.json");
  try {
    await writeFile(temporaryPath, `${JSON.stringify(baseline, null, 2)}\n`, {
      encoding: "utf8",
      mode: 0o644,
    });
    await rename(temporaryPath, baselinePath);
  } finally {
    await rm(temporaryDirectory, { recursive: true, force: true });
  }
};

const run = async (mode) => {
  let summary;
  try {
    summary = runLint();
  } catch (error) {
    console.error(
      error instanceof Error
        ? error.message
        : "ESLint baseline command failed.",
    );
    process.exitCode = 1;
    return;
  }

  if (mode === "--write") {
    if (summary.errors > 0) {
      console.error(
        `Refusing to write an ESLint baseline with ${summary.errors} errors.`,
      );
      process.exitCode = 1;
      return;
    }
    await writeBaselineAtomically(buildEslintBaseline(summary));
    console.log(
      `Wrote ESLint baseline (${summary.errors} errors, ${summary.warnings} warnings).`,
    );
    return;
  }

  let baseline;
  try {
    baseline = JSON.parse(await readFile(baselinePath, "utf8"));
  } catch {
    console.error("Unable to read or parse the ESLint baseline inventory.");
    process.exitCode = 1;
    return;
  }
  const mismatches = compareEslintBaseline(summary, baseline);
  if (mismatches.length > 0) {
    console.error(`ESLint baseline mismatch: ${mismatches.join("; ")}`);
    process.exitCode = 1;
    return;
  }
  console.log(
    `ESLint baseline check passed (${summary.errors} errors, ${summary.warnings} warnings).`,
  );
};

const isMain =
  process.argv[1] &&
  resolve(process.argv[1]) === fileURLToPath(import.meta.url);
if (isMain) {
  const mode = process.argv[2];
  if (process.argv.length !== 3 || !["--check", "--write"].includes(mode)) {
    console.error(
      "Usage: node scripts/check-eslint-baseline.mjs --check|--write",
    );
    process.exitCode = 2;
  } else {
    await run(mode);
  }
}
