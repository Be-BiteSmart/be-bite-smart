import { test, expect } from "@playwright/test";
import { gotoExpectOk } from "../helpers/page.js";
import { DOWNLOADS_PATH, GUIDE_CHAPTER_PATH, GUIDE_PATH } from "../helpers/paths.js";

/** "Download this chapter", under a chapter's video (guide-chapter-display/download-files.php). */

// Skips the page cache, which can hold HTML from before a deploy.
const fresh = (path) => `${path}?bscachebust=${Date.now()}`;
const hrefs = (links) => links.evaluateAll((els) => els.map((el) => el.href).sort());

test.describe("Downloads inside a Guide chapter", () => {
  test("a chapter's page has the same files as its row on the Downloads page", async ({ page }) => {
    await gotoExpectOk(page, fresh(GUIDE_CHAPTER_PATH));
    const files = page.locator(".guide-chapter-single .guide-chapter-files a");
    test.skip(!(await files.count()), "This chapter has no downloads yet");
    const title = await page.locator(".guide-chapter-heading").textContent();
    const onChapterPage = await hrefs(files);
    await expect(files.first()).toHaveAccessibleName(/^Download video \(EN\) [\d.]+ MB$/);

    await gotoExpectOk(page, fresh(DOWNLOADS_PATH));
    const row = page.locator(".guide-downloads-list > li").filter({ hasText: title.trim() });
    await expect(row).toHaveCount(1);
    expect(onChapterPage).toEqual(await hrefs(row.locator("a")));
  });

  test("on the Guide page, each part has its own files, and they hide with the video", async ({
    page,
  }) => {
    await gotoExpectOk(page, fresh(GUIDE_PATH));
    const row = page
      .locator(".guide-single .guide-chapter-row")
      .filter({ has: page.locator(".guide-chapter-files [role=group]") })
      .first();
    test.skip(!(await row.count()), "No chapter with two parts has downloads yet");
    await row.locator("summary").first().click();

    const part1 = row.getByRole("group", { name: "Part 1", exact: true }).getByRole("link");
    const part2 = row.getByRole("group", { name: "Part 2", exact: true }).getByRole("link");
    await expect(part1.first()).toBeVisible();
    expect(await part2.count()).toBe(await part1.count());
    const all = [...(await hrefs(part1)), ...(await hrefs(part2))];
    expect(new Set(all).size).toBe(all.length);

    await row.locator('.guide-chapter-badge[data-format="video"]').click();
    await expect(row.locator(".guide-chapter-files")).toBeHidden();
  });

  test("search results have them too, without repeating an id", async ({ page }) => {
    await gotoExpectOk(page, fresh(GUIDE_PATH));
    test.skip(!(await page.locator(".guide-chapter-files").count()), "No chapter has downloads yet");
    await page.locator(".learning-search-input").fill("growling");
    const row = page.locator(".learning-search-results .guide-chapter-row").first();
    await row.locator("summary").first().click();

    const files = row.locator(".guide-chapter-files");
    await expect(files.getByRole("link").first()).toBeVisible();
    await expect(files.locator("[id]")).toHaveCount(0);
  });
});
