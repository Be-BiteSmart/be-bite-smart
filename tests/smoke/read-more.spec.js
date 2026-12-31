import { test, expect } from "@playwright/test";
import { gotoExpectOk } from "../helpers/page.js";
import { BOOKS_PATH, CRITICAL_PAGES, EDUCATION_PATH } from "../helpers/paths.js";

/**
 * Regression test for a real bug (2026-09-11): custom/article-or-commentary's
 * and custom/press-release's "text" mode wrap `.expandable-content` and the
 * `.read-more-toggle` button in an extra `<div>`, one level deeper than
 * read-more.js's (at the time) direct-child lookup expected — so the button
 * rendered, looked normal, and did nothing on click. Nothing in the existing
 * suite clicked these buttons, so it shipped silently.
 *
 * This scans every critical page for VISIBLE `.read-more-toggle` buttons
 * (skipping ones still hidden behind an unrelated "Show More" group, e.g.
 * custom/books-list's per-audience toggle — that's a different control,
 * covered separately) and clicks each one, asserting the click actually did
 * something: its own `.expandable-content` gained `.expanded`,
 * `data-expanded` flipped to "true", and the button's label changed. Then
 * clicks it again and asserts it collapses back, so a regression that only
 * breaks the second half (e.g. re-collapsing) is caught too.
 *
 * A toggle's own content is the `.expandable-content` that is a direct
 * child of the toggle's own parent element — true whether that parent is
 * the `.expandable-article-block` itself (custom/read-more,
 * book-display.php) or an extra wrapper `<div>` (custom/article-or-commentary,
 * custom/press-release) — and, unlike a bare descendant search, this stays
 * correctly scoped even when a card is nested inside another expandable
 * block's content (custom/books-list nesting a book excerpt).
 */
test.describe("Read More / expandable content toggles", () => {
  for (const { path, label } of CRITICAL_PAGES) {
    test(`${label} (${path}) - Read More buttons expand and collapse their content`, async ({
      page,
    }, testInfo) => {
      await gotoExpectOk(page, path);

      const toggles = page.locator(".read-more-toggle:visible");
      const count = await toggles.count();

      if (count === 0) {
        testInfo.skip();
        return;
      }

      const results = [];

      for (let i = 0; i < count; i++) {
        const toggle = toggles.nth(i);
        const content = toggle
          .locator(
            "xpath=../*[contains(concat(' ', normalize-space(@class), ' '), ' expandable-content ')]",
          )
          .first();

        const labelBefore = (await toggle.textContent())?.trim();

        await expect(
          content,
          `${label}: Read More button #${i} ("${labelBefore}") has no matching .expandable-content sibling`,
        ).toHaveCount(1);

        // Expand
        await toggle.scrollIntoViewIfNeeded();
        await toggle.click();

        await expect(
          content,
          `${label}: Read More button #${i} ("${labelBefore}") click did not expand its content`,
        ).toHaveClass(/expanded/);
        await expect(
          toggle,
          `${label}: Read More button #${i} ("${labelBefore}") did not flip data-expanded after click`,
        ).toHaveAttribute("data-expanded", "true");

        const labelAfterExpand = (await toggle.textContent())?.trim();
        expect(
          labelAfterExpand,
          `${label}: Read More button #${i} label did not change after expanding`,
        ).not.toBe(labelBefore);

        // Collapse back
        await toggle.click();

        await expect(
          content,
          `${label}: Read More button #${i} ("${labelBefore}") did not collapse again on a second click`,
        ).not.toHaveClass(/expanded/);
        await expect(toggle).toHaveAttribute("data-expanded", "false");

        const labelAfterCollapse = (await toggle.textContent())?.trim();
        expect(
          labelAfterCollapse,
          `${label}: Read More button #${i} label did not restore after collapsing`,
        ).toBe(labelBefore);

        results.push({ index: i, labelBefore, labelAfterExpand });
      }

      await testInfo.attach(`read-more-results-${path}`, {
        body: JSON.stringify(results, null, 2),
        contentType: "application/json",
      });
    });
  }

  test("Books List cards expand independently", async ({ page }, testInfo) => {
    await gotoExpectOk(page, `${BOOKS_PATH}?bscachebust=${Date.now()}`);

    const toggles = page.locator(
      ".wp-block-custom-books-list .book-card-expand-toggle:visible",
    );
    if ((await toggles.count()) < 2) {
      testInfo.skip();
      return;
    }

    const firstToggle = toggles.nth(0);
    const secondToggle = toggles.nth(1);
    const firstCard = firstToggle.locator("xpath=ancestor::article[1]");
    const secondCard = secondToggle.locator("xpath=ancestor::article[1]");
    const firstBody = firstCard.locator(".book-card-body");
    const secondBody = secondCard.locator(".book-card-body");
    const firstDetails = firstCard.locator(".book-card-details-expandable");
    const secondDetails = secondCard.locator(".book-card-details-expandable");

    await expect(firstDetails).toBeHidden();
    await expect(secondDetails).toBeHidden();
    await expect(firstBody.locator(".book-card-title")).toBeVisible();
    await expect(secondBody.locator(".book-card-title")).toBeVisible();
    await expect(firstToggle).toHaveAccessibleName(/^Show details\s*: \S/);
    const firstButtonBox = await firstToggle.boundingBox();
    const firstBodyBox = await firstBody.boundingBox();
    const buttonCenter = firstButtonBox.x + firstButtonBox.width / 2;
    const bodyCenter = firstBodyBox.x + firstBodyBox.width / 2;
    expect(Math.abs(buttonCenter - bodyCenter)).toBeLessThanOrEqual(1);

    await firstToggle.scrollIntoViewIfNeeded();
    await firstToggle.click();
    await expect(firstDetails).toBeVisible();
    await expect(firstToggle).toHaveAttribute("aria-expanded", "true");
    await expect(firstToggle).toHaveAccessibleName(/^Hide details\s*: \S/);
    const openButtonBox = await firstToggle.boundingBox();
    const detailsBox = await firstDetails.boundingBox();
    expect(openButtonBox.y).toBeGreaterThanOrEqual(detailsBox.y + detailsBox.height);
    await expect(secondDetails).toBeHidden();
    await expect(secondToggle).toHaveAttribute("aria-expanded", "false");

    await secondToggle.scrollIntoViewIfNeeded();
    await secondToggle.click();
    await expect(secondDetails).toBeVisible();
    await expect(firstDetails).toBeVisible();

    await firstToggle.scrollIntoViewIfNeeded();
    await firstToggle.click();
    await expect(firstDetails).toBeHidden();
    await expect(secondDetails).toBeVisible();
    await expect(firstToggle).toHaveAttribute("aria-expanded", "false");
    await expect(secondToggle).toHaveAttribute("aria-expanded", "true");
  });

  /**
   * The text opens above its button, so focus has to move to it: otherwise
   * keyboard and screen reader users must go backwards to find it.
   */
  test.describe("keyboard focus", () => {
    const focusIsIn = (locator) =>
      locator.evaluate((el) => el !== document.activeElement && el.contains(document.activeElement));

    test("a book's details take focus when opened, and its button when closed", async ({ page }) => {
      await gotoExpectOk(page, `${BOOKS_PATH}?bscachebust=${Date.now()}`);
      const toggle = page.locator(".book-card-expand-toggle:visible").first();
      const card = toggle.locator("xpath=ancestor::article[1]");
      const details = card.locator(".book-card-details-expandable");

      await toggle.focus();
      await page.keyboard.press("Enter");
      await expect(details).toBeVisible();
      expect(await focusIsIn(details)).toBe(true);
      await expect(page.locator(":focus")).toBeInViewport();

      // Tab leads through any links in the details to the button.
      const links = await details.locator("a[href]").count();
      for (let i = 0; i <= links; i++) await page.keyboard.press("Tab");
      await expect(toggle).toBeFocused();
      await expect(details.locator("[tabindex='-1']")).toHaveCount(0);

      await page.keyboard.press("Enter");
      await expect(details).toBeHidden();
      await expect(toggle).toBeFocused();
    });

    test("Show More Books moves focus to the first new book, by name", async ({ page }) => {
      await gotoExpectOk(page, `${BOOKS_PATH}?bscachebust=${Date.now()}`);
      const more = page.locator(".books-list-expandable > .read-more-toggle").first();
      const newBook = page.locator(".books-list-expandable").first().locator("article").first();

      await more.focus();
      await page.keyboard.press("Enter");
      await expect(newBook).toBeFocused();
      await expect(newBook).toHaveAccessibleName(
        (await newBook.locator(".book-card-title").innerText()).trim(),
      );
    });

    test("every episode card is named by its title, including one a button moves focus to", async ({ page }) => {
      await gotoExpectOk(page, `${EDUCATION_PATH}?bscachebust=${Date.now()}`);
      for (const more of await page.locator(".read-more-toggle:visible").all()) await more.click();

      const cards = page.locator("article.wp-block-custom-episode, article.unfunded-episode-card");
      expect(await cards.count()).toBeGreaterThan(0);
      for (const card of await cards.all()) {
        const title = await card.locator(".episode-title, .uec-title").textContent();
        await expect(card).toHaveAccessibleName(title.trim().replace(/\s+/g, " "));
      }
      // Says it can't be watched yet, without reading out the icon.
      for (const card of await page.locator("article.unfunded-episode-card").all()) {
        await expect(card.locator(".uec-thumb-label")).toHaveText(/\S/);
        await expect(card.locator("[aria-hidden='true'] .uec-thumb-label")).toHaveCount(0);
        await expect(card.locator(".uec-thumb-icon")).toHaveAttribute("aria-hidden", "true");
      }

      const ids = await page.locator("article [id]").evaluateAll((els) => els.map((el) => el.id));
      const titleIds = ids.filter((id) => id.endsWith("-title") || id.startsWith("unfunded-episode-title-"));
      expect(new Set(titleIds).size).toBe(titleIds.length);
    });

    test("opened text is brought into view when its button was at the bottom of the window", async ({ page }) => {
      await gotoExpectOk(page, `${BOOKS_PATH}?bscachebust=${Date.now()}`);
      const toggle = page.locator(".book-card-expand-toggle:visible").first();
      await toggle.focus();
      await toggle.evaluate((el) => el.scrollIntoView({ behavior: "instant", block: "end" }));
      await page.keyboard.press("Enter");
      await expect(page.locator(":focus")).toBeInViewport({ ratio: 1 });
    });

    test("no outline appears for mouse users", async ({ page }) => {
      await gotoExpectOk(page, `${BOOKS_PATH}?bscachebust=${Date.now()}`);
      await page.locator(".book-card-expand-toggle:visible").first().click();
      const outline = await page.evaluate(() => getComputedStyle(document.activeElement).outlineStyle);
      expect(outline).toBe("none");
    });

    test("a link straight to a book opens it without moving focus into it", async ({ page }) => {
      const url = `${BOOKS_PATH}?bscachebust=${Date.now()}`;
      await gotoExpectOk(page, url);
      const id = await page.locator(".book-card-collapsible:has(.book-card-expand-toggle)").first().getAttribute("id");
      await gotoExpectOk(page, `${url}1#${id}`);
      const details = page.locator(`[id="${id}-details"]`);
      await expect(details).toBeVisible();
      expect(await focusIsIn(details)).toBe(false);
    });

    for (const [reducedMotion, behavior] of [["reduce", "instant"], ["no-preference", "smooth"]]) {
      test(`closing scrolls back with "${behavior}" when reduced motion is "${reducedMotion}"`, async ({ page }) => {
        await page.emulateMedia({ reducedMotion });
        await gotoExpectOk(page, `${BOOKS_PATH}?bscachebust=${Date.now()}`);
        const toggle = page.locator(".book-card-expand-toggle:visible").first();
        await toggle.click();
        await page.evaluate(() => {
          window.scrolls = [];
          Element.prototype.scrollIntoView = (options) => window.scrolls.push(options.behavior);
        });
        // Not a real click, since Playwright may itself scroll first.
        await toggle.evaluate((el) => el.click());
        expect(await page.evaluate(() => window.scrolls)).toEqual([behavior]);
      });
    }
  });
});
