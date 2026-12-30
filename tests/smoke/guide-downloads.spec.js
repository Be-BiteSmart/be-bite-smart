import { test, expect } from "@playwright/test";
import { gotoExpectOk } from "../helpers/page.js";
import { DOWNLOADS_PATH } from "../helpers/paths.js";

/** The Guide's chapters on the Downloads page (custom/guide-downloads). */
async function openDownloads(page, path = DOWNLOADS_PATH) {
  // Skips the page cache, which can hold HTML from before a deploy.
  await gotoExpectOk(page, `${path}?bscachebust=${Date.now()}`);
  const block = page.locator(".guide-downloads");
  test.skip(!(await block.count()), "The Downloads page has no Guide chapter downloads yet");
  return block;
}

const rows = (block) => block.locator(".guide-downloads-list > li:visible");
const buttons = (block) => block.locator(".guide-downloads-list a:visible");
const showAll = (block) => block.getByRole("button", { name: "Show all chapters" });
const showFewer = (block) => block.getByRole("button", { name: "Show fewer chapters" });

test.describe("Guide chapter downloads", () => {
  test("shows one chapter, then all of them, then one again", async ({ page }) => {
    const block = await openDownloads(page);
    await expect(rows(block)).toHaveCount(1);

    await showAll(block).click();
    const total = await block.locator(".guide-downloads-list > li").count();
    await expect(rows(block)).toHaveCount(total);
    await expect(buttons(block)).toHaveCount(total);
    // Keyboard and screen reader users continue at the first new chapter.
    await expect(buttons(block).nth(1)).toBeFocused();

    await showFewer(block).click();
    await expect(rows(block)).toHaveCount(1);
    await expect(showAll(block)).toBeVisible();
  });

  test("the switches choose the format and language of every button", async ({ page }) => {
    const block = await openDownloads(page);
    await showAll(block).click();
    const expectAll = async (path, extension) => {
      const links = await buttons(block).evaluateAll((els) => els.map((el) => el.href));
      expect(links.length).toBeGreaterThan(1);
      for (const link of links) {
        expect(link).toContain(path);
        expect(link.endsWith(extension)).toBe(true);
      }
    };

    await expectAll("/guide-video/en/", ".mp4");
    await block.getByRole("button", { name: "Audio", exact: true }).click();
    await expectAll("/guide-audio/en/", ".mp3");
    await block.getByRole("button", { name: "ES", exact: true }).click();
    await expectAll("/guide-audio/es/", ".mp3");
    await block.getByRole("button", { name: "Video", exact: true }).click();
    await expectAll("/guide-video/es/", ".mp4");
  });

  test("each button's name includes its chapter and file size", async ({ page }) => {
    const block = await openDownloads(page);
    const title = await rows(block).locator(".ecd-title").innerText();
    await expect(buttons(block)).toHaveAccessibleName(
      new RegExp(`^Download video \\(EN\\) ${title.trim()} [\\d.]+ MB$`),
    );

    // Every chapter but the Introduction has a number.
    await showAll(block).click();
    await expect(buttons(block).nth(1)).toHaveAccessibleName(/^Download video \(EN\) Chapter 1 .+ MB$/);
    await block.getByRole("button", { name: "Audio", exact: true }).click();
    await expect(rows(block).nth(1).locator(".capitalized-and-colored")).toHaveText(/Chapter 1\s*·/);
    await expect(rows(block).nth(1).locator(".guide-downloads-type:visible")).toHaveText("Audio");
  });

  test("the Spanish page starts with Spanish files", async ({ page }) => {
    const block = await openDownloads(page, `/es${DOWNLOADS_PATH}`);
    await expect(buttons(block)).toHaveAttribute("href", /\/guide-video\/es\//);
    await expect(block.locator('.lang-segment[data-lang="es"]')).toHaveAttribute(
      "aria-pressed",
      "true",
    );
  });
});
