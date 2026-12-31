import { test, expect } from "@playwright/test";
import { gotoExpectOk } from "../helpers/page.js";
import { GUIDE_CHAPTER_PATH } from "../helpers/paths.js";

/**
 * TranslatePress wraps the title of the page being viewed, and skips text with a
 * label in it (the Previous and Next links). Both once kept titles in English.
 */
test("a chapter's Spanish page has its heading, video title and links to other chapters in Spanish", async ({ page }) => {
  const read = async (path) => {
    // Skips the page cache, which can hold HTML from before a deploy.
    await gotoExpectOk(page, `${path}?bscachebust=${Date.now()}`);
    const card = page.locator(".guide-chapter-single .guide-chapter-video-frame").first();
    const cardTitle = async (lang) =>
      (await card.locator(`[data-card-lang="${lang}"] .guide-video-card-title`).textContent()).trim();
    return {
      heading: (await page.locator(".guide-chapter-heading").textContent()).trim(),
      en: await cardTitle("en"),
      es: await cardTitle("es"),
      next: await page.locator(".guide-chapter-navigation-next").first().textContent(),
      nextPath: new URL(
        await page.locator(".guide-chapter-navigation-next").first().getAttribute("href"),
      ).pathname,
    };
  };

  const english = await read(GUIDE_CHAPTER_PATH);
  test.skip(english.en === english.es, "This chapter has no Spanish title in TranslatePress yet");
  const spanish = await read(`/es${GUIDE_CHAPTER_PATH}`);

  expect(english.heading).toBe(english.en);
  expect(spanish).toMatchObject({ heading: english.es, en: english.en, es: english.es });

  const nextChapter = await read(english.nextPath);
  expect(english.next).toContain(nextChapter.en);
  expect(spanish.next).toContain(nextChapter.es);
});
