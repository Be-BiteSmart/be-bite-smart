import { test, expect } from "@playwright/test";
import { gotoExpectOk } from "../helpers/page.js";
import { LEARNING_HUB_PATH } from "../helpers/paths.js";

/**
 * An open menu dropdown must cover the video controls below it. Moves each
 * control under the open dropdown and checks what is on top at that spot, so
 * the result doesn't depend on where the page layout happens to put them.
 */
for (const { selector, label } of [
  { selector: ".video-quote-block .lang-segment", label: "language picker" },
  { selector: ".video-quote-block .play-button", label: "play button" },
  { selector: ".video-quote-block .video-player", label: "video player" },
]) {
  test(`menu dropdown covers the ${label}`, async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 900 });
    // Skips the page cache, which can hold HTML from before a deploy.
    await gotoExpectOk(page, `${LEARNING_HUB_PATH}?bscachebust=${Date.now()}`);

    const parent = page.locator("header .wp-block-navigation-item.has-child:visible").first();
    await parent.hover();
    const dropdown = parent.locator(".wp-block-navigation__submenu-container").first();
    await expect(dropdown).toBeVisible();
    await expect(dropdown).toHaveCSS("opacity", "1");

    const dropdownIsOnTop = await dropdown.evaluate((menu, controlSelector) => {
      const control = document.querySelector(controlSelector);
      const block = control.closest(".video-quote-block");
      const middle = (el) => {
        const box = el.getBoundingClientRect();
        return { x: box.x + box.width / 2, y: box.y + box.height / 2 };
      };
      const target = middle(menu);
      const start = middle(control);
      // Offsets rather than a transform, which would itself contain z-index
      // and hide the bug.
      block.style.position = "relative";
      block.style.left = `${target.x - start.x}px`;
      block.style.top = `${target.y - start.y}px`;

      const moved = middle(control);
      if (Math.abs(moved.x - target.x) > 2 || Math.abs(moved.y - target.y) > 2) {
        throw new Error("The control did not end up under the dropdown");
      }
      return menu.contains(document.elementFromPoint(target.x, target.y));
    }, selector);

    expect(dropdownIsOnTop).toBe(true);
  });
}
