import { test, expect } from "@playwright/test";
import { gotoExpectOk } from "../helpers/page.js";
import { GUIDE_PATH } from "../helpers/paths.js";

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
