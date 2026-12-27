import { test, expect } from "@playwright/test";
import { gotoExpectOk } from "../helpers/page.js";
import { EDUCATION_PATH, GUIDE_PATH, LEARNING_HUB_PATH, VIDEO_QUOTE_PAGES } from "../helpers/paths.js";

/**
 * English always comes first in the EN/ES video picker, whatever order the
 * videos were saved in, and on the Spanish site too.
 */
for (const { path, active } of [
  { path: GUIDE_PATH, active: "en" },
  { path: `/es${GUIDE_PATH}`, active: "es" },
]) {
  test(`every language picker on ${path} lists English first`, async ({ page }) => {
    await gotoExpectOk(page, path);

    const pickers = await page.locator(".episode-lang-picker").evaluateAll((els) =>
      els.map((el) => ({
        codes: [...el.querySelectorAll(".lang-segment")].map((b) => b.dataset.lang),
        active: el.querySelector(".lang-segment.active")?.dataset.lang,
        index: Number(el.style.getPropertyValue("--lang-index")),
      })),
    );

    expect(pickers.length).toBeGreaterThan(0);
    for (const picker of pickers) {
      expect(picker.codes[0]).toBe("en");
      expect(picker.active).toBe(active);
      // The sliding highlight must sit on the active language.
      expect(picker.codes[picker.index]).toBe(active);
    }
  });
}

/**
 * Screen readers are told which language is selected, on load and after a
 * change. Covers all three users of the picker, which have separate scripts.
 */
for (const { path, label } of [
  { path: GUIDE_PATH, label: "guide chapter" },
  { path: EDUCATION_PATH, label: "episode" },
  { path: LEARNING_HUB_PATH, label: "video quote" },
]) {
  test(`${label} language picker exposes the selected language`, async ({ page }) => {
    // Skips the page cache, which can hold HTML from before a deploy.
    await gotoExpectOk(page, `${path}?bscachebust=${Date.now()}`);
    if (path === GUIDE_PATH) {
      await page
        .locator(".guide-single .guide-chapter-row")
        .filter({ has: page.locator(".episode-lang-picker") })
        .first()
        .locator("summary")
        .first()
        .click();
    }

    const picker = page.locator(".episode-lang-picker:visible").first();
    const english = picker.locator('.lang-segment[data-lang="en"]');
    const spanish = picker.locator('.lang-segment[data-lang="es"]');
    await expect(english).toHaveAttribute("aria-pressed", "true");
    await expect(spanish).toHaveAttribute("aria-pressed", "false");

    await spanish.click();
    await expect(english).toHaveAttribute("aria-pressed", "false");
    await expect(spanish).toHaveAttribute("aria-pressed", "true");
  });
}

/** Without a label, EN/ES can look like it changes the whole page's language. */
for (const { path, label } of VIDEO_QUOTE_PAGES) {
  test(`every video quote picker on ${label} says it changes the video`, async ({ page }) => {
    await gotoExpectOk(page, `${path}?bscachebust=${Date.now()}`);

    const pickers = page.locator(".video-quote-block .episode-lang-picker");
    const count = await pickers.count();
    expect(count).toBeGreaterThan(0);
    await expect(page.getByRole("group", { name: "Video language" })).toHaveCount(count);
    await expect(
      page.locator(".video-quote-block").getByText("Video language:", { exact: true }),
    ).toHaveCount(count);
  });
}
