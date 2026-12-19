import { chromium } from "@playwright/test";
import { mkdtemp, readFile } from "node:fs/promises";
import path from "node:path";
import { tmpdir } from "node:os";
import assert from "node:assert/strict";
// Read-only browser rehearsal: local candidate assets and catalogue/item fixtures
// replace responses in this browser only. The target site is never modified.
const [catalogueArgument] = process.argv.slice(2);
if (!catalogueArgument)
  throw new Error(
    "Usage: node tests/integration/run-catalogue-navigation-smoke.mjs <catalogue-url>",
  );
const catalogueUrl = new URL(catalogueArgument);
if (
  !["http:", "https:"].includes(catalogueUrl.protocol) ||
  catalogueUrl.username ||
  catalogueUrl.password
)
  throw new Error("Expected an HTTP(S) catalogue URL without credentials.");
const build = path.resolve("free-library/build");
const artifactDirectory = await mkdtemp(
  path.join(tmpdir(), "free-library-navigation-"),
);
const b = await chromium.launch({ headless: true });
try {
  const context = await b.newContext({
    viewport: { width: 1440, height: 1000 },
  });
  // Force the cloned link through a distinct request to exercise an uncached
  // shadow stylesheet, rather than accidentally testing the browser's warm cache.
  await context.addInitScript(() => {
    const cloneNode = HTMLLinkElement.prototype.cloneNode;
    HTMLLinkElement.prototype.cloneNode = function (...args) {
      const copy = cloneNode.apply(this, args);
      if (this.id === "free-library-react-css") {
        const url = new URL(copy.href);
        url.searchParams.set("fl_css_probe", "shadow");
        copy.href = url.href;
      }
      return copy;
    };
  });
  const p = await context.newPage();
  const errors = [];
  p.on("pageerror", (e) => errors.push(e.message));
  let cssRequests = 0;
  let failStylesheet = false;
  const fixture = (n, includeWatch = false) => ({
    id: n,
    slug: `navigation-fixture-${n}`,
    title: `Navigation fixture ${n}`,
    description: "A public catalogue navigation test.",
    visibility: "public",
    status: "publish",
    author_id: 1,
    item_author: "Test author",
    date_created: "2026-09-01",
    date_display:
      n % 10 === 1 ? "1998-01-01" : n % 10 === 2 ? "c. 1900–1910" : "",
    terms: { type: [{ name: "Book" }] },
    permalink: new URL(`item/navigation-fixture-${n}/`, catalogueUrl).href,
    capabilities: {},
    access_level: "public",
    youtube_id: includeWatch && n === 21 ? "abcdefghijk" : undefined,
    content_summary: {},
    versions: [],
  });
  await context.route("**/wp-json/free-library/v1/items?*", async (r) => {
    const u = new URL(r.request().url());
    const page = Number(u.searchParams.get("page") || 1);
    const offset = (page - 1) * 10;
    await new Promise((resolve) => setTimeout(resolve, 250));
    await r.fulfill({
      json: Array.from({ length: 10 }, (_, n) => fixture(offset + n + 1, true)),
      headers: { "X-WP-TotalPages": "3", "X-WP-Total": "30" },
    });
  });
  await context.route(
    "**/wp-json/free-library/v1/items/slug/navigation-fixture-*",
    (r) =>
      r.fulfill({
        json: fixture(
          Number(new URL(r.request().url()).pathname.split("-").at(-1)),
        ),
      }),
  );
  await context.route("**/free-library/build/*", async (r) => {
    const u = new URL(r.request().url());
    const name = path.basename(u.pathname);
    try {
      const body = await readFile(path.join(build, name));
      if (name === "index.css") cssRequests++;
      if (name === "index.css" && u.searchParams.has("fl_css_probe")) {
        if (failStylesheet) return await r.abort("failed");
        await new Promise((resolve) => setTimeout(resolve, 1600));
      }
      await r.fulfill({
        body,
        contentType: name.endsWith(".css")
          ? "text/css"
          : "application/javascript",
      });
    } catch {
      await r.continue();
    }
  });
  await p.goto(catalogueUrl.href, { waitUntil: "domcontentloaded" });
  await p.waitForFunction(
    () => !!document.querySelector("#free-library-app-root")?.shadowRoot,
  );
  const during = await p.locator("#free-library-app-root").evaluate((e) => ({
    slot: !!e.shadowRoot.querySelector("slot"),
    hidden: e.shadowRoot.querySelector(".free-library-app-scope").hidden,
    mounted: e.classList.contains("mounted"),
  }));
  assert.deepEqual(during, { slot: true, hidden: true, mounted: false });
  await p.screenshot({
    path: path.join(artifactDirectory, "during-handoff.png"),
  });
  await p.waitForFunction(() =>
    document
      .querySelector("#free-library-app-root")
      ?.classList.contains("mounted"),
  );
  await p.getByRole("link", { name: "3", exact: true }).click();
  await p
    .getByRole("link", { name: "Navigation fixture 21", exact: true })
    .waitFor();
  assert.equal(new URL(p.url()).searchParams.get("fl_page"), "3");
  const checkCardDates = async () => {
    assert.equal(
      await p
        .getByRole("option", { name: "Recently added", exact: true })
        .count(),
      1,
    );
    const cardText = await p
      .locator("#free-library-app-root")
      .evaluate(
        (e) =>
          e.shadowRoot.querySelector(".free-library-app-scope").textContent,
      );
    assert.ok(cardText.includes("1998-01-01"));
    assert.ok(cardText.includes("c. 1900–1910"));
    assert.ok(
      !cardText.includes("2026"),
      "Cards must not fall back to the date added.",
    );
  };
  await checkCardDates();
  await p.getByRole("button", { name: "Compact", exact: true }).click();
  await checkCardDates();
  assert.equal(new URL(p.url()).searchParams.get("fl_page"), "3");
  await p.screenshot({
    path: path.join(artifactDirectory, "dates-compact.png"),
  });
  await p.getByRole("button", { name: "List", exact: true }).click();
  await checkCardDates();
  await p.getByRole("link", { name: "Watch Video", exact: true }).click();
  await p.locator("h1").filter({ hasText: "Navigation fixture 21" }).waitFor();
  await p.goBack();
  await p
    .getByRole("link", { name: "Navigation fixture 21", exact: true })
    .waitFor();
  assert.equal(new URL(p.url()).searchParams.get("fl_page"), "3");
  await p
    .getByRole("link", { name: "Navigation fixture 21", exact: true })
    .click();
  await p.locator("h1").filter({ hasText: "Navigation fixture 21" }).waitFor();
  await p
    .locator("a")
    .filter({ hasText: /^Catalogue$/ })
    .last()
    .click();
  await p
    .getByRole("link", { name: "Navigation fixture 21", exact: true })
    .waitFor();
  assert.equal(new URL(p.url()).searchParams.get("fl_page"), "3");
  await p.reload();
  await p
    .getByRole("link", { name: "Navigation fixture 21", exact: true })
    .waitFor();
  assert.equal(new URL(p.url()).searchParams.get("fl_page"), "3");
  await p.getByRole("link", { name: "2", exact: true }).click();
  await p
    .getByRole("link", { name: "Navigation fixture 11", exact: true })
    .waitFor();
  await p.goBack();
  await p
    .getByRole("link", { name: "Navigation fixture 21", exact: true })
    .waitFor();
  await p.getByPlaceholder("Search library…").fill("freedom");
  await p
    .getByRole("link", { name: "Navigation fixture 1", exact: true })
    .waitFor();
  assert.equal(new URL(p.url()).searchParams.get("fl_page"), null);
  assert.equal(new URL(p.url()).searchParams.get("q"), "freedom");
  assert.equal(new URL(p.url()).searchParams.get("s"), null);
  await p.getByRole("link", { name: "2", exact: true }).click();
  await p
    .getByRole("link", { name: "Navigation fixture 11", exact: true })
    .waitFor();
  await p
    .getByRole("link", { name: "Navigation fixture 11", exact: true })
    .click();
  await p.locator("h1").filter({ hasText: "Navigation fixture 11" }).waitFor();
  await p.goBack();
  await p
    .getByRole("link", { name: "Navigation fixture 11", exact: true })
    .waitFor();
  assert.equal(
    await p.getByPlaceholder("Search library…").inputValue(),
    "freedom",
  );
  assert.equal(new URL(p.url()).searchParams.get("fl_page"), "2");
  await p.evaluate(() => window.scrollTo(0, 0));
  await p.screenshot({
    path: path.join(artifactDirectory, "after-desktop.png"),
  });
  await p.setViewportSize({ width: 390, height: 844 });
  await p.screenshot({
    path: path.join(artifactDirectory, "after-mobile.png"),
  });
  await p
    .getByRole("link", { name: "Navigation fixture 11", exact: true })
    .scrollIntoViewIfNeeded();
  await p.screenshot({
    path: path.join(artifactDirectory, "dates-mobile.png"),
  });
  const overflow = await p.evaluate(
    () => document.documentElement.scrollWidth > innerWidth,
  );
  assert.equal(overflow, false);
  assert.deepEqual(errors, []);
  console.log(
    JSON.stringify({
      artifactDirectory,
      during,
      cssRequests,
      overflow,
      errors,
      checks:
        "page 3 -> item -> browser back; breadcrumb return; reload; pagination back; publication/event dates in full/compact cards; desktop/mobile",
    }),
  );
  failStylesheet = true;
  cssRequests = 0;
  const failedPage = await context.newPage();
  await failedPage.goto(catalogueUrl.href, { waitUntil: "networkidle" });
  const failedState = await failedPage
    .locator("#free-library-app-root")
    .evaluate((e) => ({
      slot: !!e.shadowRoot?.querySelector("slot"),
      mounted: e.classList.contains("mounted"),
      fallbackText: e.textContent.trim().length > 0,
    }));
  assert.deepEqual(failedState, {
    slot: true,
    mounted: false,
    fallbackText: true,
  });
  console.log(JSON.stringify({ stylesheetFailure: failedState }));
} finally {
  await b.close();
}
