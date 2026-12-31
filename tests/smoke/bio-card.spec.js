import { test, expect } from "@playwright/test";
import { gotoExpectOk } from "../helpers/page.js";

/**
 * "Read Full Biography" and "Collapse Biography" each hide themselves when
 * used. Focus used to be lost with them, sending keyboard users back to the
 * top of the page.
 */
for (const path of ["/team/", "/advisors/"]) {
  test.describe(`bio cards (${path})`, () => {
    let card, more, less, bio;

    test.beforeEach(async ({ page }) => {
      await gotoExpectOk(page, `${path}?bscachebust=${Date.now()}`);
      // The first card with a full bio. Found by position, since its button hides when used.
      const cards = page.locator(".wp-block-custom-bio-card");
      await expect(page.locator(".show-more-btn:visible").first()).toBeVisible();
      const index = await cards.evaluateAll((all) =>
        all.findIndex((el) => el.querySelector(".show-more-btn")?.getClientRects().length > 0),
      );
      card = cards.nth(index);
      more = card.locator(".show-more-btn");
      less = card.locator(".show-less-btn");
      bio = card.locator(".expanded-bio-content");
    });

    test("opening moves focus into the bio, and closing moves it back to the button", async ({ page }) => {
      await more.focus();
      await page.keyboard.press("Enter");
      await expect(bio).toBeVisible();
      await expect(bio.locator(":focus")).toBeInViewport();

      const links = await bio.locator("a[href]").count();
      for (let i = 0; i <= links; i++) await page.keyboard.press("Tab");
      await expect(less).toBeFocused();

      await page.keyboard.press("Enter");
      await expect(bio).toBeHidden();
      await expect(more).toBeFocused();
    });

    test("the buttons say whose bio it is and whether it's open, and are big enough to tap", async () => {
      const name = (await card.locator(".bio-name").textContent()).trim().split(" ")[0];
      await expect(more).toHaveAccessibleName(new RegExp(`^Read Full Biography\\s*: .*${name}`));
      await expect(more).toHaveAttribute("aria-expanded", "false");
      expect((await more.boundingBox()).height).toBeGreaterThanOrEqual(24);

      await more.click();
      await expect(less).toHaveAccessibleName(new RegExp(`^Collapse Biography\\s*: .*${name}`));
      await expect(less).toHaveAttribute("aria-expanded", "true");
      expect((await less.boundingBox()).height).toBeGreaterThanOrEqual(24);
    });
  });
}
