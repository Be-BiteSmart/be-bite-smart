import { test, expect } from "@playwright/test";
import { gotoExpectOk } from "../helpers/page.js";
import { GUIDE_PATH } from "../helpers/paths.js";

/**
 * Each Guide chapter's own Video/Text buttons are the only format control.
 * The page-wide "Show: Video/Text" bar was removed 2026-12-26 because having
 * both a global and a per-chapter control was confusing.
 */
test.describe("Guide chapter Video/Text buttons", () => {
  test.beforeEach(async ({ page }) => {
    // A choice saved by the removed bar must not hide content that a visitor
    // no longer has a page-wide control to bring back.
    await page.addInitScript(() => {
      localStorage.setItem(
        "bitesmartGuideFormatPrefs",
        JSON.stringify({ video: false, text: false }),
      );
    });
    // Skips the page cache, which can hold HTML from before a deploy.
    await gotoExpectOk(page, `${GUIDE_PATH}?bscachebust=${Date.now()}`);
  });

  test("no page-wide bar, and an old saved preference is ignored", async ({ page }) => {
    await expect(page.locator(".guide-format-controls")).toHaveCount(0);

    const row = page.locator(".guide-single .guide-chapter-row").first();
    await row.locator("summary").first().click();
    await expect(row.locator('.guide-chapter-format[data-format="video"]')).toBeVisible();
    await expect(row.locator('.guide-chapter-format[data-format="text"]')).toBeVisible();
  });

  test("a button hides and restores that format in its own chapter only", async ({ page }) => {
    const rows = page.locator(".guide-single .guide-chapter-row").filter({
      has: page.locator('.guide-chapter-badge[data-format="text"]:not([disabled])'),
    });
    const first = rows.nth(0);
    const second = rows.nth(1);
    const button = first.locator('.guide-chapter-badge[data-format="text"]');
    const text = first.locator('.guide-chapter-format[data-format="text"]');

    await first.locator("summary").first().click();
    await button.click();
    await expect(button).toHaveAttribute("aria-pressed", "false");
    await expect(text).toBeHidden();
    await expect(first.locator('.guide-chapter-format[data-format="video"]')).toBeVisible();

    await button.click();
    await expect(button).toHaveAttribute("aria-pressed", "true");
    await expect(text).toBeVisible();

    // Leave the first chapter's text off, then open the second chapter.
    await button.click();
    await second.locator("summary").first().click();
    await expect(second.locator('.guide-chapter-format[data-format="text"]')).toBeVisible();
    await expect(second.locator('.guide-chapter-badge[data-format="text"]')).toHaveAttribute(
      "aria-pressed",
      "true",
    );
  });

  test("both controls are labeled, and hiding the video hides its language picker", async ({
    page,
  }) => {
    const row = page
      .locator(".guide-single .guide-chapter-row")
      .filter({ has: page.locator(".guide-chapter-lang-row") })
      .first();
    await row.locator("summary").first().click();

    const languageRow = row.locator(".guide-chapter-lang-row");
    await expect(row.locator(".guide-chapter-badges .guide-chapter-control-label")).toBeVisible();
    await expect(languageRow.locator(".guide-chapter-control-label")).toBeVisible();

    await row.locator('.guide-chapter-badge[data-format="video"]').click();
    await expect(languageRow).toBeHidden();
  });

  test("the video length follows the chapter's language picker", async ({ page }) => {
    const row = page
      .locator(".guide-single .guide-chapter-row")
      .filter({ has: page.locator('[data-length-lang="es"]') })
      .first();
    await row.locator("summary").first().click();

    const english = row.locator('[data-length-lang="en"]').first();
    const spanish = row.locator('[data-length-lang="es"]').first();
    await expect(english).toBeVisible();
    await expect(spanish).toBeHidden();

    await row.locator('.lang-segment[data-lang="es"]').click();
    await expect(spanish).toBeVisible();
    await expect(english).toBeHidden();
  });

  test("buttons work on chapters shown in search results", async ({ page }) => {
    await page.locator(".learning-search-input").fill("growling");
    const row = page
      .locator(".learning-search-results .guide-chapter-row")
      .filter({ has: page.locator('.guide-chapter-badge[data-format="text"]:not([disabled])') })
      .first();
    await row.locator("summary").first().click();

    const text = row.locator('.guide-chapter-format[data-format="text"]');
    await expect(text).toBeVisible();
    await row.locator('.guide-chapter-badge[data-format="text"]').click();
    await expect(text).toBeHidden();
  });
});
