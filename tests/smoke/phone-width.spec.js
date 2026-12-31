import { test, expect } from "@playwright/test";
import { gotoExpectOk } from "../helpers/page.js";
import { CRITICAL_PAGES, LEARNING_HUB_PATH } from "../helpers/paths.js";

test.use({ viewport: { width: 360, height: 800 } });

// Skips the page cache, which can hold HTML from before a deploy.
const fresh = (path) => `${path}?bscachebust=${Date.now()}`;

for (const { path, label } of CRITICAL_PAGES) {
  test(`${label} (${path}) doesn't scroll sideways on a phone`, async ({ page }) => {
    await gotoExpectOk(page, fresh(path));
    await page.waitForLoadState("load");
    const extra = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    expect(extra, "pixels wider than the screen").toBeLessThanOrEqual(0);
  });
}

test("a picture beside text stacks above it on a phone", async ({ page }) => {
  await gotoExpectOk(page, fresh(LEARNING_HUB_PATH));
  const rows = page.locator(".entry-content .wp-block-group.is-nowrap:has(> .wp-block-image):has(> p)");
  await expect(rows).not.toHaveCount(0);
  for (const row of await rows.all()) {
    const picture = await row.locator("> .wp-block-image").boundingBox();
    const text = await row.locator("> p").boundingBox();
    expect(text.y).toBeGreaterThanOrEqual(picture.y + picture.height);
    expect(text.width).toBeGreaterThan(250);
  }
});
