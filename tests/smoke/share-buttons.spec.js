import { test, expect } from "@playwright/test";
import { gotoExpectOk } from "../helpers/page.js";
import { GUIDE_CHAPTER_PATH, HOME_PATH, LEARNING_HUB_PATH } from "../helpers/paths.js";

/** AddToAny share buttons (child theme: inc/addtoany.php, js/share-tooltips.js). */
const SHARE_PAGES = [
  { path: LEARNING_HUB_PATH, label: "Learning hub" }, // [addtoany] shortcode
  { path: GUIDE_CHAPTER_PATH, label: "Guide chapter" }, // added by the plugin
];
const ICON_NAMES = ["Copy Link", "Facebook", "Email", "WhatsApp", "X"];

// Skips the page cache, which can hold HTML from before a deploy.
const fresh = (path) => `${path}?bscachebust=${Date.now()}`;
const kitOf = (page) => page.locator(".addtoany_list").first();
const tooltipOf = (icon) =>
  icon.evaluate((el) => {
    const { content, visibility } = getComputedStyle(el, "::after");
    return visibility === "visible" ? JSON.parse(content) : null;
  });

function trackAddToAny(page) {
  const urls = [];
  page.on("request", (request) => {
    if (new URL(request.url()).hostname.endsWith("addtoany.com")) urls.push(request.url());
  });
  return urls;
}

test("a page without share buttons never contacts AddToAny", async ({ page }) => {
  const requests = trackAddToAny(page);
  await gotoExpectOk(page, fresh(HOME_PATH));
  await page.waitForLoadState("load");
  await expect(page.locator(".a2a_kit")).toHaveCount(0);
  await expect(page.locator('script[src*="addtoany"]')).toHaveCount(0);
  expect(requests).toEqual([]);
});

for (const { path, label } of SHARE_PAGES) {
  test(`${label}: icons load, and show their name on hover and focus`, async ({ page }) => {
    const requests = trackAddToAny(page);
    await gotoExpectOk(page, fresh(path));
    const kit = kitOf(page);
    // The icon drawings come from AddToAny's script.
    await expect(kit.locator("a > .a2a_svg > svg")).toHaveCount(ICON_NAMES.length + 1);
    expect(requests.length).toBeGreaterThan(0);

    for (const name of ICON_NAMES) {
      const icon = kit.getByRole("link", { name, exact: true });
      await expect(icon).not.toHaveAttribute("title");
      expect(await tooltipOf(icon)).toBeNull();
      await icon.hover();
      expect(await tooltipOf(icon)).toBe(name);
    }
    await page.mouse.move(0, 0);

    // Keyboard: Tab from the first icon to the second, then dismiss with Escape.
    await kit.getByRole("link", { name: "Copy Link", exact: true }).focus();
    await page.keyboard.press("Tab");
    const facebook = kit.getByRole("link", { name: "Facebook", exact: true });
    await expect(facebook).toBeFocused();
    expect(await tooltipOf(facebook)).toBe("Facebook");
    await page.keyboard.press("Escape");
    expect(await tooltipOf(facebook)).toBeNull();
    await page.keyboard.press("Tab");
    await page.keyboard.press("Shift+Tab");
    expect(await tooltipOf(facebook)).toBe("Facebook");
  });

  test(`${label}: the last button is styled and opens the share menu`, async ({ page }) => {
    await gotoExpectOk(page, fresh(path));
    const button = kitOf(page).locator(".a2a_dd");
    await expect(button).toHaveClass(/block-toggle-btn is-style-outline/);
    await expect(button).toHaveCSS("border-top-width", "2px");
    // Set by AddToAny's script once it is ready.
    await expect(kitOf(page)).toHaveAttribute("data-a2a-url", /utm_source=word_of_mouth/);
    await button.click();
    await expect(page.locator(".a2a_menu:visible").first()).toBeVisible();
  });
}

test("shared links carry the UTM values", async ({ page, context }) => {
  await context.route(/facebook\.com/, (route) => route.fulfill({ body: "stub" }));
  await gotoExpectOk(page, fresh(LEARNING_HUB_PATH));
  const kit = kitOf(page);
  await expect(kit).toHaveAttribute("data-a2a-url", /utm_source=word_of_mouth/);

  const opened = context.waitForEvent("request", (request) => /facebook\.com|add_to\/facebook/.test(request.url()));
  await kit.getByRole("link", { name: "Facebook", exact: true }).click();
  const shared = decodeURIComponent((await opened).url());
  expect(shared).toContain("utm_source=word_of_mouth");
  expect(shared).toContain("utm_medium=share");
  expect(shared).toContain("utm_campaign=site_share");
});
