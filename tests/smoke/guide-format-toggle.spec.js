import { test, expect } from "@playwright/test";
import { gotoExpectOk } from "../helpers/page.js";
import { GUIDE_PATH } from "../helpers/paths.js";
import { restartDialog } from "../helpers/restart-dialog.js";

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

  // The Video/Text buttons are named for screen readers only: with a visible
  // "Show:" as well, the controls looked busy.
  test("both controls are labeled, and hiding the video hides its language picker", async ({
    page,
  }) => {
    const row = page
      .locator(".guide-single .guide-chapter-row")
      .filter({ has: page.locator(".guide-chapter-lang-row") })
      .first();
    await row.locator("summary").first().click();

    const languageRow = row.locator(".guide-chapter-lang-row");
    await expect(row.getByRole("group", { name: "Show", exact: true })).toBeVisible();
    await expect(languageRow.locator(".guide-chapter-control-label")).toBeVisible();

    await row.locator('.guide-chapter-badge[data-format="video"]').click();
    await expect(languageRow).toBeHidden();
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

/**
 * A chapter's video is a title card until it's played, so that opening a
 * chapter downloads nothing from Vimeo. See also guide-video-playlist.spec.js.
 */
test.describe("Guide chapter video title card", () => {
  let vimeoRequests;

  test.beforeEach(async ({ page }) => {
    vimeoRequests = [];
    await page.route(/vimeo/, (route) => {
      vimeoRequests.push(route.request().url());
      return route.fulfill({ contentType: "text/html", body: "" });
    });
    await gotoExpectOk(page, `${GUIDE_PATH}?bscachebust=${Date.now()}`);
  });

  async function openChapter(page, scope) {
    const row = page
      .locator(`${scope} .guide-chapter-row`)
      .filter({ has: page.locator(".guide-chapter-lang-row") })
      .filter({ has: page.locator(".guide-chapter-index") })
      .first();
    await row.locator("summary").first().click();
    const frame = row.locator(".guide-chapter-video-frame").first();
    return { row, frame, videos: JSON.parse(await frame.getAttribute("data-videos")) };
  }

  test("follows the language picker, then plays that language", async ({ page }) => {
    const { row, frame, videos } = await openChapter(page, ".guide-single");
    const card = frame.locator(".guide-video-card");
    const number = await row.locator(".guide-chapter-index").textContent();
    await expect(card.locator(".guide-video-card-label:visible")).toContainText(`Chapter ${number}`);
    await expect(card.locator(".play-button-label:visible")).toHaveText("Play (EN)");

    await row.locator('.lang-segment[data-lang="es"]').click();
    await expect(card.locator(".guide-video-card-label:visible")).toContainText(`Capítulo ${number}`);
    await expect(card.locator(".play-button-label:visible")).toHaveText("Play (ES)");
    expect(vimeoRequests).toEqual([]);

    await card.focus();
    await page.keyboard.press("Enter");
    const iframe = frame.locator("iframe");
    await expect(iframe).toHaveAttribute("src", new RegExp(`/video/${videos.es}\\?.*autoplay=1`));
    await expect(iframe).toHaveAttribute("title", new RegExp(`^Capítulo ${number}`));
    await expect(iframe).toBeFocused();
  });

  test("once started, changing language asks before restarting", async ({ page }) => {
    const { row, frame, videos } = await openChapter(page, ".guide-single");
    const iframe = frame.locator("iframe");
    const english = row.locator('.lang-segment[data-lang="en"]');
    const spanish = row.locator('.lang-segment[data-lang="es"]');
    const status = row.locator(".lang-change-status");
    const dialog = restartDialog(page);
    await frame.locator(".guide-video-card").click();
    await expect(iframe).toHaveAttribute("src", new RegExp(`/video/${videos.en}\\?`));

    // The selected language again: says so, and leaves the video alone.
    const loads = () => vimeoRequests.length;
    await expect.poll(loads).toBe(1);
    await english.click();
    await expect(status).toHaveText("English is already selected.");
    await expect(dialog.panel).toBeHidden();
    expect(loads()).toBe(1);

    await spanish.click();
    await expect(dialog.panel).toHaveAccessibleDescription("The video will restart in Spanish.");
    await dialog.cancel.click();
    await expect(dialog.panel).toBeHidden();
    await expect(spanish).toBeFocused();
    await expect(english).toHaveAttribute("aria-pressed", "true");
    await expect(iframe).toHaveAttribute("src", new RegExp(`/video/${videos.en}\\?`));

    await spanish.click();
    await dialog.confirm.click();
    await expect(spanish).toHaveAttribute("aria-pressed", "true");
    await expect(iframe).toHaveAttribute("src", new RegExp(`/video/${videos.es}\\?.*autoplay=1`));
    await expect(status).toHaveText("Switched to Spanish.");
    await expect(status).toHaveClass(/is-visible/);
  });

  test("in a two-part chapter, only started parts restart", async ({ page }) => {
    const row = page
      .locator(".guide-single .guide-chapter-row")
      .filter({ has: page.locator(".guide-chapter-video-part-label") })
      .first();
    await row.locator("summary").first().click();
    const frames = row.locator(".guide-chapter-video-frame");
    const [one, two] = await frames.evaluateAll((els) =>
      els.map((el) => JSON.parse(el.dataset.videos)),
    );
    const dialog = restartDialog(page);

    await frames.nth(0).locator(".guide-video-card").click();
    await row.locator('.lang-segment[data-lang="es"]').click();
    await dialog.confirm.click();
    await expect(frames.nth(0).locator("iframe")).toHaveAttribute(
      "src",
      new RegExp(`/video/${one.es}\\?.*autoplay=1`),
    );
    await expect(frames.nth(1).locator(".play-button-label:visible")).toHaveText("Play (ES)");

    // Both started: neither plays by itself, or they'd talk over each other.
    await frames.nth(1).locator(".guide-video-card").click();
    await row.locator('.lang-segment[data-lang="en"]').click();
    await dialog.confirm.click();
    for (const [index, { en }] of [one, two].entries()) {
      const iframe = frames.nth(index).locator("iframe");
      await expect(iframe).toHaveAttribute("src", new RegExp(`/video/${en}\\?`));
      await expect(iframe).not.toHaveAttribute("src", /autoplay=1/);
    }
  });

  test("works on chapters shown in search results", async ({ page }) => {
    await page.locator(".learning-search-input").fill("growling");
    const { frame, videos } = await openChapter(page, ".learning-search-results");
    await frame.locator(".guide-video-card").click();
    await expect(frame.locator("iframe")).toHaveAttribute(
      "src",
      new RegExp(`/video/${videos.en}\\?.*autoplay=1`),
    );
  });
});

/**
 * Only one chapter is open at a time on the Guide page. Closing one above the
 * chapter being opened used to leave the reader partway through the new one.
 */
test.describe("Opening a Guide chapter while another is open", () => {
  const titleTop = (summary) => summary.evaluate((el) => el.getBoundingClientRect().top);

  let first;
  let second;

  test.beforeEach(async ({ page }) => {
    await gotoExpectOk(page, `${GUIDE_PATH}?bscachebust=${Date.now()}`);
    // Chrome sometimes corrects the scroll position by itself, which would hide
    // a failure that other browsers show.
    await page.addStyleTag({ content: "* { overflow-anchor: none !important; }" });

    const chapters = page.locator(".guide-single details.guide-chapter-container");
    first = chapters.nth(0);
    second = chapters.nth(1);
    await first.locator("summary").first().click();
    await expect(first).toHaveAttribute("open", "");
  });

  for (const [how, open] of [
    ["a click", (summary) => summary.click()],
    ["the keyboard", (summary) => summary.press("Enter")],
  ]) {
    test(`with ${how}, the chapter's title stays where it was`, async () => {
      const summary = second.locator("summary").first();
      await summary.evaluate((el) => {
        el.focus({ preventScroll: true });
        window.scrollBy({ top: el.getBoundingClientRect().top - 300, behavior: "instant" });
      });
      const before = await titleTop(summary);

      await open(summary);
      await expect(second).toHaveAttribute("open", "");
      await expect(first).not.toHaveAttribute("open", "");
      expect(Math.abs((await titleTop(summary)) - before)).toBeLessThan(5);
    });
  }

  test("a Table of Contents link goes to the start of its chapter", async ({ page }) => {
    const id = await second.getAttribute("id");
    await page.locator(`.guide-toc-chapter-link[href="#${id}"]`).click();

    await expect(second).toHaveAttribute("open", "");
    await expect(first).not.toHaveAttribute("open", "");
    await expect
      .poll(async () => Math.abs(await second.evaluate((el) => el.getBoundingClientRect().top)))
      .toBeLessThan(5);
  });
});
