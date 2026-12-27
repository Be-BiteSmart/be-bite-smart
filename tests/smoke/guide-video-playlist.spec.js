import { test, expect } from "@playwright/test";
import { gotoExpectOk } from "../helpers/page.js";
import { GUIDE_PATH } from "../helpers/paths.js";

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
  await page.route("https://player.vimeo.com/**", (route) =>
    route.fulfill({ contentType: "text/html", body: "" }),
  );
  // Skips the page cache, which can hold HTML from before a deploy.
  await gotoExpectOk(page, `${path}?bscachebust=${Date.now()}`);

  const playlist = page.locator(".guide-video-playlist");
  await playlist.scrollIntoViewIfNeeded();
  await page.waitForFunction(() => window.fakePlayer?.handlers.ended);
  return playlist;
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
  await expect(playlist.locator("iframe")).toHaveAttribute("title", title);
}

test.describe("Guide video playlist", () => {
  test("starts on the first video without playing it", async ({ page }) => {
    const playlist = await openGuide(page);
    expect(await items(playlist).count()).toBeGreaterThan(1);
    await expectCurrent(playlist, 0);

    const { en } = await videosOf(items(playlist).first());
    await expect(playlist.locator("iframe")).toHaveAttribute("src", new RegExp(`/video/${en}\\?`));
    expect(await calls(page)).toEqual([]);
  });

  test("choosing a video plays it, and the next one follows when it ends", async ({ page }) => {
    const playlist = await openGuide(page);
    const second = await videosOf(items(playlist).nth(1));
    const third = await videosOf(items(playlist).nth(2));

    await items(playlist).nth(1).click();
    await expectCurrent(playlist, 1);
    await expect.poll(() => calls(page)).toEqual([`load ${second.en}`, "play"]);

    await fire(page, "ended");
    await expectCurrent(playlist, 2);
    await expect
      .poll(() => calls(page))
      .toEqual([`load ${second.en}`, "play", `load ${third.en}`, "play"]);
  });

  test("stops after the last video", async ({ page }) => {
    const playlist = await openGuide(page);
    const lastIndex = (await items(playlist).count()) - 1;

    await items(playlist).nth(lastIndex).focus();
    await page.keyboard.press("Enter");
    await expect.poll(() => calls(page)).toHaveLength(2);

    await fire(page, "ended");
    await expectCurrent(playlist, lastIndex);
    expect(await calls(page)).toHaveLength(2);
  });

  test("the language switch keeps the chapter, and applies to later videos", async ({ page }) => {
    const playlist = await openGuide(page);
    const first = await videosOf(items(playlist).nth(0));
    const second = await videosOf(items(playlist).nth(1));
    const spanish = playlist.locator('.lang-segment[data-lang="es"]');

    // Paused, so switching must not start playback.
    await spanish.click();
    await expect(spanish).toHaveAttribute("aria-pressed", "true");
    await expectCurrent(playlist, 0);
    await expect.poll(() => calls(page)).toEqual([`load ${first.es}`]);

    await items(playlist).nth(1).click();
    await expect.poll(() => calls(page)).toEqual([`load ${first.es}`, `load ${second.es}`, "play"]);

    // Playing, so switching carries on playing.
    await playlist.locator('.lang-segment[data-lang="en"]').click();
    await expectCurrent(playlist, 1);
    await expect
      .poll(async () => (await calls(page)).slice(3))
      .toEqual([`load ${second.en}`, "play"]);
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
    await expect(playlist.locator("iframe")).toHaveAttribute("src", new RegExp(`/video/${es}\\?`));
    await expect(playlist.locator('.lang-segment[data-lang="es"]')).toHaveAttribute(
      "aria-pressed",
      "true",
    );
    await expect(playlist.locator('[data-length-lang="es"]').first()).toBeVisible();
    await expect(playlist.locator('[data-length-lang="en"]').first()).toBeHidden();
  });
});
