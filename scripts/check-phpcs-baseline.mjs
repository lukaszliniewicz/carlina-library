import { spawnSync } from "node:child_process";
import { mkdtemp, readFile, rm, rename, writeFile } from "node:fs/promises";
import { dirname, isAbsolute, relative, resolve, sep } from "node:path";
import { fileURLToPath } from "node:url";

const projectRoot = resolve(dirname(fileURLToPath(import.meta.url)), "..");
const baselinePath = resolve(
  projectRoot,
  "docs/inventory/phpcs-security-baseline.v1.json",
);
const phpcsPath = resolve(projectRoot, "tools/phpcs/vendor/bin/phpcs");
const command =
  "tools/phpcs/vendor/bin/phpcs --standard=tools/phpcs/free-library-security.xml --report=json --basepath=. -q";
const policy =
  "Exact PHPCS security ratchet for the WordPress PHP lane: checks an exact match against per-file and per-source counts in this inventory. Use --write only after reviewing the report to intentionally accept any increase, decrease, new or missing source/file. The inventory retains counts and relative paths only; diagnostics are not stored.";
const asOf = "2026-08-22";
const args = [
  "--standard=tools/phpcs/free-library-security.xml",
  "--report=json",
  "--basepath=.",
  "-q",
];

const compareStrings = (left, right) =>
  left < right ? -1 : left > right ? 1 : 0;

const isRecord = (value) =>
  value !== null && typeof value === "object" && !Array.isArray(value);

const assertNonNegativeInteger = (value, label) => {
  if (!Number.isInteger(value) || value < 0) {
    throw new Error(`${label} must be a non-negative integer.`);
  }
};

/**
 * Convert a PHPCS report path into a project-relative POSIX path.
 *
 * PHPCS is run with --basepath=., so reports should already contain relative
 * paths. Absolute paths inside the project are accepted for testability, but
 * are never retained in the summary. Backslash paths are rejected rather than
 * guessed at, because this inventory has one explicit POSIX representation.
 */
export function relativePosixPath(filePath, root = projectRoot) {
  if (
    typeof filePath !== "string" ||
    filePath.length === 0 ||
    filePath.includes("\0") ||
    filePath.includes("\\")
  ) {
    throw new Error("PHPCS returned a non-POSIX file path.");
  }

  const absolutePath = isAbsolute(filePath)
    ? resolve(filePath)
    : resolve(root, filePath);
  const relativePath = relative(root, absolutePath);
  if (
    !relativePath ||
    relativePath === ".." ||
    relativePath.startsWith(`..${sep}`) ||
    isAbsolute(relativePath) ||
    resolve(root, relativePath) !== absolutePath
  ) {
    throw new Error("PHPCS returned a path outside the project root.");
  }
  return relativePath.split(sep).join("/");
}

const sortedEntries = (entries) =>
  entries.sort((left, right) => compareStrings(left.source, right.source));

const countShape = (value, label = "counts") => {
  if (!isRecord(value)) {
    throw new Error(`${label} must be an object.`);
  }
  assertNonNegativeInteger(value.errors, `${label}.errors`);
  assertNonNegativeInteger(value.warnings, `${label}.warnings`);
  return { errors: value.errors, warnings: value.warnings };
};

const assertExactKeys = (value, keys, label) => {
  if (!isRecord(value)) {
    throw new Error(`${label} must be an object.`);
  }
  const actual = Object.keys(value).sort(compareStrings);
  const expected = [...keys].sort(compareStrings);
  if (
    actual.length !== expected.length ||
    actual.some((key, index) => key !== expected[index])
  ) {
    throw new Error(`${label} has an invalid schema.`);
  }
};

const assertNonEmptyString = (value, label) => {
  if (typeof value !== "string" || value.length === 0) {
    throw new Error(`${label} must be a non-empty string.`);
  }
};

const assertSorted = (entries, selector, label) => {
  let previous = null;
  for (const entry of entries) {
    const current = selector(entry);
    if (previous !== null && compareStrings(previous, current) >= 0) {
      throw new Error(`${label} must be unique and sorted.`);
    }
    previous = current;
  }
};

const addCount = (target, source) => {
  target.errors += source.errors;
  target.warnings += source.warnings;
};

const countsEqual = (left, right) =>
  left.errors === right.errors && left.warnings === right.warnings;

const sourceEntryKeys = ["source", "errors", "warnings"];
const fileEntryKeys = ["path", "errors", "warnings", "sources"];
const summaryKeys = ["errors", "warnings", "sources", "files"];
const baselineKeys = [
  "schema_version",
  "as_of",
  "command",
  "policy",
  ...summaryKeys,
];

const validateSourceEntries = (sources, label) => {
  if (!Array.isArray(sources)) {
    throw new Error(`${label} must be an array.`);
  }
  assertSorted(sources, (source) => source?.source, label);
  const indexed = new Map();
  const totals = { errors: 0, warnings: 0 };
  for (const source of sources) {
    assertExactKeys(source, sourceEntryKeys, `${label} entry`);
    assertNonEmptyString(source.source, `${label} source`);
    const counts = countShape(source, `${label} ${source.source}`);
    if (counts.errors + counts.warnings === 0) {
      throw new Error(`${label} contains an empty source.`);
    }
    if (indexed.has(source.source)) {
      throw new Error(`${label} contains a duplicate source.`);
    }
    indexed.set(source.source, counts);
    addCount(totals, counts);
  }
  return { indexed, totals };
};

const validateFileEntries = (files, label, root) => {
  if (!Array.isArray(files)) {
    throw new Error(`${label} must be an array.`);
  }
  assertSorted(files, (file) => file?.path, label);
  const indexed = new Map();
  const nestedTotals = new Map();
  const totals = { errors: 0, warnings: 0 };
  for (const file of files) {
    assertExactKeys(file, fileEntryKeys, `${label} entry`);
    assertNonEmptyString(file.path, `${label} path`);
    if (relativePosixPath(file.path, root) !== file.path) {
      throw new Error(`${label} path is not normalized.`);
    }
    const counts = countShape(file, `${label} ${file.path}`);
    if (counts.errors + counts.warnings === 0) {
      throw new Error(`${label} contains an empty file.`);
    }
    if (indexed.has(file.path)) {
      throw new Error(`${label} contains a duplicate path.`);
    }
    const sources = validateSourceEntries(
      file.sources,
      `${label} ${file.path} sources`,
    );
    if (!countsEqual(sources.totals, counts)) {
      throw new Error(`${label} source counts do not match file counts.`);
    }
    indexed.set(file.path, { ...counts, sources: sources.indexed });
    addCount(totals, counts);
    for (const [source, sourceCounts] of sources.indexed) {
      const aggregate = nestedTotals.get(source) ?? { errors: 0, warnings: 0 };
      addCount(aggregate, sourceCounts);
      nestedTotals.set(source, aggregate);
    }
  }
  return { indexed, nestedTotals, totals };
};

const validateSummary = (summary, label, root) => {
  assertExactKeys(summary, summaryKeys, label);
  const totals = countShape(summary, label);
  const sources = validateSourceEntries(summary.sources, `${label} sources`);
  const files = validateFileEntries(summary.files, `${label} files`, root);
  if (!countsEqual(sources.totals, totals)) {
    throw new Error(`${label} source totals do not match overall totals.`);
  }
  if (!countsEqual(files.totals, totals)) {
    throw new Error(`${label} file totals do not match overall totals.`);
  }
  if (sources.indexed.size !== files.nestedTotals.size) {
    throw new Error(`${label} source/file reconciliation failed.`);
  }
  for (const [source, sourceCounts] of sources.indexed) {
    if (
      !countsEqual(
        sourceCounts,
        files.nestedTotals.get(source) ?? { errors: 0, warnings: 0 },
      )
    ) {
      throw new Error(`${label} source/file reconciliation failed.`);
    }
  }
  return { totals, sources: sources.indexed, files: files.indexed };
};

const validateBaseline = (baseline, root) => {
  assertExactKeys(baseline, baselineKeys, "baseline");
  if (baseline.schema_version !== 1) {
    throw new Error("baseline schema_version is stale or unsupported");
  }
  assertNonEmptyString(baseline.as_of, "baseline as_of");
  assertNonEmptyString(baseline.command, "baseline command");
  assertNonEmptyString(baseline.policy, "baseline policy");
  return validateSummary(
    {
      errors: baseline.errors,
      warnings: baseline.warnings,
      sources: baseline.sources,
      files: baseline.files,
    },
    "baseline",
    root,
  );
};

/**
 * Reduce PHPCS JSON output to deterministic source/file counts.
 *
 * No diagnostic message, source excerpt, line, column, fixable flag, or
 * absolute path is retained. The returned object is newly allocated and safe
 * to serialize as the privacy-safe inventory payload.
 */
export function summarizePhpcsResults(report, root = projectRoot) {
  if (!isRecord(report)) {
    throw new Error("PHPCS JSON output must be an object.");
  }
  assertExactKeys(report, ["totals", "files"], "PHPCS report");
  assertExactKeys(
    report.totals,
    ["errors", "warnings", "fixable"],
    "PHPCS totals",
  );
  const totals = countShape(report.totals, "PHPCS totals");
  assertNonNegativeInteger(report.totals.fixable, "PHPCS totals.fixable");
  if (!isRecord(report.files)) {
    throw new Error("PHPCS JSON output must contain a files object.");
  }

  const filesByPath = new Map();
  const sourcesById = new Map();
  let fileErrors = 0;
  let fileWarnings = 0;

  for (const [reportedPath, fileReport] of Object.entries(report.files)) {
    const filePath = relativePosixPath(reportedPath, root);
    if (!isRecord(fileReport)) {
      throw new Error(`PHPCS report for ${filePath} must be an object.`);
    }
    assertExactKeys(
      fileReport,
      ["errors", "warnings", "messages"],
      `PHPCS file ${filePath}`,
    );
    const fileCounts = countShape(fileReport, `PHPCS file ${filePath}`);
    if (!Array.isArray(fileReport.messages)) {
      throw new Error(`PHPCS file ${filePath} must contain messages.`);
    }

    const fileSources = new Map();
    let messageErrors = 0;
    let messageWarnings = 0;
    for (const message of fileReport.messages) {
      if (!isRecord(message)) {
        throw new Error(`PHPCS file ${filePath} contains an invalid message.`);
      }
      assertExactKeys(
        message,
        ["message", "source", "severity", "fixable", "type", "line", "column"],
        `PHPCS file ${filePath} message`,
      );
      if (typeof message.message !== "string") {
        throw new Error(`PHPCS file ${filePath} contains an invalid message.`);
      }
      if (typeof message.source !== "string" || message.source.length === 0) {
        throw new Error(
          `PHPCS file ${filePath} contains a message without a source.`,
        );
      }
      assertNonNegativeInteger(
        message.severity,
        `PHPCS file ${filePath} message severity`,
      );
      if (typeof message.fixable !== "boolean") {
        throw new Error(
          `PHPCS file ${filePath} contains an invalid fixable flag.`,
        );
      }
      assertNonNegativeInteger(
        message.line,
        `PHPCS file ${filePath} message line`,
      );
      assertNonNegativeInteger(
        message.column,
        `PHPCS file ${filePath} message column`,
      );
      let bucket;
      if (message.type === "ERROR") {
        messageErrors += 1;
        bucket = "errors";
      } else if (message.type === "WARNING") {
        messageWarnings += 1;
        bucket = "warnings";
      } else {
        throw new Error(
          `PHPCS file ${filePath} contains a message with an invalid type.`,
        );
      }

      const fileSource = fileSources.get(message.source) ?? {
        source: message.source,
        errors: 0,
        warnings: 0,
      };
      const globalSource = sourcesById.get(message.source) ?? {
        source: message.source,
        errors: 0,
        warnings: 0,
      };
      fileSource[bucket] += 1;
      globalSource[bucket] += 1;
      fileSources.set(message.source, fileSource);
      sourcesById.set(message.source, globalSource);
    }

    if (
      fileCounts.errors !== messageErrors ||
      fileCounts.warnings !== messageWarnings
    ) {
      throw new Error(
        `PHPCS file ${filePath} counts did not match its messages.`,
      );
    }
    if (filesByPath.has(filePath)) {
      throw new Error(`PHPCS returned duplicate file path ${filePath}.`);
    }

    fileErrors += fileCounts.errors;
    fileWarnings += fileCounts.warnings;
    filesByPath.set(filePath, {
      path: filePath,
      errors: fileCounts.errors,
      warnings: fileCounts.warnings,
      sources: sortedEntries([...fileSources.values()]),
    });
  }

  if (fileErrors !== totals.errors || fileWarnings !== totals.warnings) {
    throw new Error("PHPCS totals did not match the per-file counts.");
  }

  const rules = sortedEntries([...sourcesById.values()]);
  const files = [...filesByPath.values()]
    .filter((file) => file.errors > 0 || file.warnings > 0)
    .sort((left, right) => compareStrings(left.path, right.path));
  return {
    errors: totals.errors,
    warnings: totals.warnings,
    sources: rules,
    files,
  };
}

export function buildPhpcsBaseline(summary) {
  validateSummary(summary, "summary", projectRoot);
  return {
    schema_version: 1,
    as_of: asOf,
    command,
    policy,
    errors: summary.errors,
    warnings: summary.warnings,
    sources: summary.sources.map((source) => ({ ...source })),
    files: summary.files.map((file) => ({
      ...file,
      sources: file.sources.map((source) => ({ ...source })),
    })),
  };
}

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
export function comparePhpcsBaseline(summary, baseline) {
  let current;
  try {
    current = validateSummary(summary, "current summary", projectRoot);
  } catch {
    return ["current summary schema is invalid"];
  }
  let expected;
  try {
    expected = validateBaseline(baseline, projectRoot);
  } catch {
    return ["baseline schema is invalid"];
  }

  const mismatches = [];
  if (baseline.as_of !== asOf) {
    mismatches.push("baseline as_of is stale");
  }
  if (baseline.command !== command) {
    mismatches.push("baseline command is stale");
  }
  if (baseline.policy !== policy) {
    mismatches.push("baseline policy is stale");
  }
  compareCounts("overall", current.totals, expected.totals, mismatches);
  compareCountMaps("source", current.sources, expected.sources, mismatches);
  const actualFiles = current.files;
  const expectedFiles = expected.files;
  const fileKeys = [
    ...new Set([...actualFiles.keys(), ...expectedFiles.keys()]),
  ]
    .filter((key) => typeof key === "string")
    .sort(compareStrings);
  for (const filePath of fileKeys) {
    const actual = actualFiles.get(filePath) ?? {
      errors: 0,
      warnings: 0,
      sources: new Map(),
    };
    const expected = expectedFiles.get(filePath) ?? {
      errors: 0,
      warnings: 0,
      sources: new Map(),
    };
    if (!expectedFiles.has(filePath)) {
      mismatches.push(`file ${filePath} is new/unbudgeted`);
    }
    if (!actualFiles.has(filePath)) {
      mismatches.push(`file ${filePath} is missing/decreased`);
    }
    compareCounts(`file ${filePath}`, actual, expected, mismatches);
    compareCountMaps(
      `file ${filePath} source`,
      actual.sources,
      expected.sources,
      mismatches,
    );
  }
  return mismatches;
}

const runPhpcs = () => {
  const result = spawnSync(phpcsPath, args, {
    cwd: projectRoot,
    encoding: "utf8",
    maxBuffer: 32 * 1024 * 1024,
  });
  if (result.error) {
    throw new Error("Unable to start the installed PHPCS command.");
  }
  if (result.signal || result.status === null) {
    throw new Error(
      `PHPCS terminated by signal ${result.signal ?? "unknown"}.`,
    );
  }
  let report;
  try {
    report = JSON.parse(result.stdout ?? "");
  } catch {
    throw new Error(
      `PHPCS command failed without parseable JSON (status ${result.status}).`,
    );
  }
  const summary = summarizePhpcsResults(report);
  if (result.status !== 0 && result.status !== 1) {
    throw new Error(
      `PHPCS command exited with unexpected status ${result.status} (${summary.errors} errors, ${summary.warnings} warnings).`,
    );
  }
  return summary;
};

const writeBaselineAtomically = async (baseline) => {
  const temporaryDirectory = await mkdtemp(
    resolve(dirname(baselinePath), ".phpcs-security-baseline-"),
  );
  const temporaryPath = resolve(
    temporaryDirectory,
    "phpcs-security-baseline.v1.json",
  );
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
    summary = runPhpcs();
  } catch (error) {
    console.error(
      error instanceof Error ? error.message : "PHPCS baseline command failed.",
    );
    process.exitCode = 1;
    return;
  }

  if (mode === "--write") {
    await writeBaselineAtomically(buildPhpcsBaseline(summary));
    console.log(
      `Wrote PHPCS security baseline (${summary.errors} errors, ${summary.warnings} warnings).`,
    );
    return;
  }

  let baseline;
  try {
    baseline = JSON.parse(await readFile(baselinePath, "utf8"));
  } catch {
    console.error(
      "Unable to read or parse the PHPCS security baseline inventory.",
    );
    process.exitCode = 1;
    return;
  }
  const mismatches = comparePhpcsBaseline(summary, baseline);
  if (mismatches.length > 0) {
    console.error(`PHPCS security baseline mismatch: ${mismatches.join("; ")}`);
    process.exitCode = 1;
    return;
  }
  console.log(
    `PHPCS security baseline check passed (${summary.errors} errors, ${summary.warnings} warnings).`,
  );
};

const isMain =
  process.argv[1] &&
  resolve(process.argv[1]) === fileURLToPath(import.meta.url);
if (isMain) {
  const mode = process.argv[2];
  if (process.argv.length !== 3 || !["--check", "--write"].includes(mode)) {
    console.error(
      "Usage: node scripts/check-phpcs-baseline.mjs --check|--write",
    );
    process.exitCode = 2;
  } else {
    await run(mode);
  }
}
