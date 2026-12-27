import { test, expect } from "@playwright/test";
import { gotoExpectOk } from "../helpers/page.js";
import { GUIDE_PATH } from "../helpers/paths.js";
import { restartDialog } from "../helpers/restart-dialog.js";

/**
 * The Guide page's video playlist (custom/guide-video-playlist).
 *
 * Vimeo's player is replaced with a stand-in: waiting for real chapters to
 * finish would take minutes, and these tests are about our own controls.
 */
async function openGuide(page, path = GUIDE_PATH) {
  await page.addInitScript(() => {
    window.vimeoCalls = [];
    window.Vimeo = {
      Player: class {
        constructor() {
          this.handlers = {};
          window.fakePlayer = this;
        }
        on(name, handler) {
          this.handlers[name] = handler;
        }
        fire(name) {
          this.handlers[name]?.();
        }
        async loadVideo({ id }) {
          window.vimeoCalls.push(`load ${id}`);
          // The real player also reports a pause while swapping videos.
          this.fire("pause");
        }
        async play() {
          window.vimeoCalls.push("play");
          this.fire("play");
        }
      },
    };
  });
  page.vimeoRequests = [];
  await page.route(/vimeo/, (route) => {
    page.vimeoRequests.push(route.request().url());
    return route.fulfill({ contentType: "text/html", body: "" });
  });
  // Skips the page cache, which can hold HTML from before a deploy.
  await gotoExpectOk(page, `${path}?bscachebust=${Date.now()}`);

  const playlist = page.locator(".guide-video-playlist");
  await playlist.scrollIntoViewIfNeeded();
  return playlist;
}

const card = (playlist) => playlist.locator(".guide-video-card");
const player = (playlist) => playlist.locator("iframe");
const autoplaying = (id) => new RegExp(`/video/${id}\\?.*autoplay=1`);

/** The first play swaps the title card for the player. */
async function playFirst(page, playlist) {
  await card(playlist).click();
  await page.waitForFunction(() => window.fakePlayer?.handlers.ended);
}

const items = (playlist) => playlist.locator(".guide-video-playlist-item");
const calls = (page) => page.evaluate(() => window.vimeoCalls);
const fire = (page, name) => page.evaluate((n) => window.fakePlayer.fire(n), name);
const videosOf = async (item) => JSON.parse(await item.getAttribute("data-videos"));

async function expectCurrent(playlist, index) {
  const item = items(playlist).nth(index);
  await expect(playlist.locator('[aria-current="true"]')).toHaveCount(1);
  await expect(item).toHaveAttribute("aria-current", "true");
  const title = await item.locator(".guide-video-playlist-item-title").textContent();
  await expect(playlist.locator(".guide-video-playlist-now-title")).toHaveText(title);
  if (await player(playlist).count()) await expect(player(playlist)).toHaveAttribute("title", title);
}

test.describe("Guide video playlist", () => {
  test("shows a title card, and asks Vimeo for nothing until it's played", async ({ page }) => {
    const playlist = await openGuide(page);
    expect(await items(playlist).count()).toBeGreaterThan(1);
    await expectCurrent(playlist, 0);
    await expect(card(playlist)).toBeVisible();
    await page.waitForLoadState("networkidle");
    expect(page.vimeoRequests).toEqual([]);

    // By keyboard, so focus must move on to the player that replaces the card.
    const { en } = await videosOf(items(playlist).first());
    await card(playlist).focus();
    await page.keyboard.press("Enter");
    await expect(card(playlist)).toHaveCount(0);
    await expect(player(playlist)).toHaveAttribute("src", autoplaying(en));
    await expect(player(playlist)).toBeFocused();
    await expectCurrent(playlist, 0);
  });

  test("choosing a video plays it, and the next one follows when it ends", async ({ page }) => {
    const playlist = await openGuide(page);
    const second = await videosOf(items(playlist).nth(1));
    const third = await videosOf(items(playlist).nth(2));

    await items(playlist).nth(1).click();
    await expectCurrent(playlist, 1);
    await expect(player(playlist)).toHaveAttribute("src", autoplaying(second.en));

    await page.waitForFunction(() => window.fakePlayer?.handlers.ended);
    await fire(page, "ended");
    await expectCurrent(playlist, 2);
    await expect.poll(() => calls(page)).toEqual([`load ${third.en}`, "play"]);
  });

  test("stops after the last video", async ({ page }) => {
    const playlist = await openGuide(page);
    const lastIndex = (await items(playlist).count()) - 1;
    await playFirst(page, playlist);

    await items(playlist).nth(lastIndex).focus();
    await page.keyboard.press("Enter");
    await expect.poll(() => calls(page)).toHaveLength(2);

    await fire(page, "ended");
    await expectCurrent(playlist, lastIndex);
    expect(await calls(page)).toHaveLength(2);
  });

  test("before playing, the language switch only changes the card", async ({ page }) => {
    const playlist = await openGuide(page);
    const { es } = await videosOf(items(playlist).first());
    const label = card(playlist).locator(".play-button-label:visible");
    await expect(label).toHaveText("Play (EN)");

    await playlist.locator('.lang-segment[data-lang="es"]').click();
    await expect(label).toHaveText("Play (ES)");
    await expect(restartDialog(page).panel).toBeHidden();
    await expect(playlist.locator(".lang-change-status")).toHaveText("Switched to Spanish.");
    expect(page.vimeoRequests).toEqual([]);

    await card(playlist).click();
    await expect(player(playlist)).toHaveAttribute("src", autoplaying(es));
  });

  test("the language switch keeps the chapter, and applies to later videos", async ({ page }) => {
    const playlist = await openGuide(page);
    const first = await videosOf(items(playlist).nth(0));
    const second = await videosOf(items(playlist).nth(1));
    const spanish = playlist.locator('.lang-segment[data-lang="es"]');
    const dialog = restartDialog(page);
    await playFirst(page, playlist);

    // Paused still counts as started, same as the documentary: ask, then play.
    await fire(page, "pause");
    await spanish.click();
    await dialog.confirm.click();
    await expect(spanish).toHaveAttribute("aria-pressed", "true");
    await expect(playlist.locator(".lang-change-status")).toHaveText("Switched to Spanish.");
    await expectCurrent(playlist, 0);
    await expect.poll(() => calls(page)).toEqual([`load ${first.es}`, "play"]);

    await items(playlist).nth(1).click();
    await expect.poll(async () => (await calls(page)).slice(2)).toEqual([`load ${second.es}`, "play"]);

    await playlist.locator('.lang-segment[data-lang="en"]').click();
    await dialog.confirm.click();
    await expectCurrent(playlist, 1);
    await expect
      .poll(async () => (await calls(page)).slice(4))
      .toEqual([`load ${second.en}`, "play"]);
  });

  test("cancelling a language change, or repeating the current one, changes nothing", async ({
    page,
  }) => {
    const playlist = await openGuide(page);
    const english = playlist.locator('.lang-segment[data-lang="en"]');
    const spanish = playlist.locator('.lang-segment[data-lang="es"]');
    const dialog = restartDialog(page);
    await playFirst(page, playlist);

    await english.click();
    await expect(playlist.locator(".lang-change-status")).toHaveText("English is already selected.");
    await expect(dialog.panel).toBeHidden();

    await spanish.click();
    await expect(dialog.panel).toHaveAccessibleDescription("The video will restart in Spanish.");
    await page.keyboard.press("Escape");
    await expect(dialog.panel).toBeHidden();
    await expect(spanish).toBeFocused();
    await expect(english).toHaveAttribute("aria-pressed", "true");
    expect(await calls(page)).toEqual([]);
  });

  // The playlist and the chapters each make their own dialog. With shared ids,
  // the second one would be read out with the first one's text.
  test("the playlist's and a chapter's dialogs are each announced correctly", async ({ page }) => {
    const playlist = await openGuide(page);
    const dialog = restartDialog(page);
    await playFirst(page, playlist);
    await playlist.locator('.lang-segment[data-lang="es"]').click();
    await dialog.confirm.click();

    const row = page
      .locator(".guide-single .guide-chapter-row")
      .filter({ has: page.locator(".guide-chapter-lang-row") })
      .first();
    await row.locator("summary").first().click();
    await row.locator('.lang-segment[data-lang="es"]').click(); // not started: no dialog
    await row.locator(".guide-video-card").first().click();
    await row.locator('.lang-segment[data-lang="en"]').click();
    await expect(dialog.panel).toHaveAccessibleDescription("The video will restart in English.");
  });

  test("video lengths follow the chosen language", async ({ page }) => {
    const playlist = await openGuide(page);
    const english = playlist.locator('[data-length-lang="en"]');
    const spanish = playlist.locator('[data-length-lang="es"]');
    await expect(english.first()).toBeVisible();
    await expect(english.first()).toHaveText(/^\d+:\d\d\s*\d+ minutes?/); // "3:13", then the spoken version
    await expect(spanish.first()).toBeHidden();

    await playlist.locator('.lang-segment[data-lang="es"]').click();
    await expect(spanish.first()).toBeVisible();
    await expect(playlist.locator('[data-length-lang="en"]:not([hidden])')).toHaveCount(0);
  });

  test("the Spanish page starts in Spanish", async ({ page }) => {
    const playlist = await openGuide(page, `/es${GUIDE_PATH}`);
    const { es } = await videosOf(items(playlist).first());
    await expect(card(playlist).locator('.guide-video-card-text[data-card-lang="es"]')).toBeVisible();
    await expect(playlist.locator('.lang-segment[data-lang="es"]')).toHaveAttribute(
      "aria-pressed",
      "true",
    );
    await expect(playlist.locator('[data-length-lang="es"]').first()).toBeVisible();
    await expect(playlist.locator('[data-length-lang="en"]').first()).toBeHidden();

    await card(playlist).click();
    await expect(player(playlist)).toHaveAttribute("src", autoplaying(es));
  });
});
