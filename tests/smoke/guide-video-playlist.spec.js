import { test, expect } from "@playwright/test";
import { gotoExpectOk } from "../helpers/page.js";
import { GUIDE_PATH } from "../helpers/paths.js";
import { restartDialog } from "../helpers/restart-dialog.js";
import { silence } from "../helpers/silence.js";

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

  test("on the Spanish page, titles are in Spanish, except on the English card", async ({
    page,
  }) => {
    // Every row's title, and its card's title in each language.
    const titlesOf = (playlist) =>
      items(playlist).evaluateAll((els) =>
        els.map((el) => {
          const cardTitle = (lang) =>
            el.parentElement
              .querySelector("template")
              .content.querySelector(`[data-card-lang="${lang}"] .guide-video-card-title`)
              .textContent.trim();
          return {
            row: el.querySelector(".guide-video-playlist-item-title").textContent.trim(),
            en: cardTitle("en"),
            es: cardTitle("es"),
          };
        }),
      );

    const english = await titlesOf(await openGuide(page));
    const spanish = await titlesOf(await openGuide(page, `/es${GUIDE_PATH}`));
    test.skip(
      english.every(({ en, es }) => en === es),
      "This site has no Spanish chapter titles in TranslatePress yet",
    );

    expect(spanish.map(({ en }) => en)).toEqual(english.map(({ en }) => en));
    for (const { row, es } of spanish) {
      expect(row.replace(/ \(Parte \d\)$/, "")).toBe(es);
    }
  });
});

test.describe("Guide playlist: Listen", () => {
  const listen = (playlist) => playlist.getByRole("button", { name: "Listen", exact: true });
  const watch = (playlist) => playlist.getByRole("button", { name: "Watch", exact: true });
  const audio = (playlist) => playlist.locator("audio");
  const audioOf = async (item) => JSON.parse(await item.getAttribute("data-audio"));
  const visibleItems = (playlist) => playlist.locator(".guide-video-playlist-item:visible");
  const isPaused = (playlist) => audio(playlist).evaluate((el) => el.paused);
  const finish = (playlist) => audio(playlist).evaluate((el) => el.dispatchEvent(new Event("ended")));
  const expectPlaying = (playlist) => expect.poll(() => isPaused(playlist)).toBe(false);

  /** The audio is replaced with silence, so nothing is asked of the real files. */
  async function openWithAudio(page) {
    page.audioRequests = [];
    await page.route(/\.mp3/, (route) => {
      page.audioRequests.push(route.request().url());
      return route.fulfill({ contentType: "audio/wav", body: silence() });
    });
    const playlist = await openGuide(page);
    test.skip(!(await listen(playlist).count()), "No chapter on this site has an audio link yet");
    return playlist;
  }

  test("switching to Listen keeps the chapter, and loads nothing until it's played", async ({
    page,
  }) => {
    const playlist = await openWithAudio(page);
    await expect(audio(playlist)).toBeHidden();

    await listen(playlist).click();
    await expect(listen(playlist)).toHaveAttribute("aria-pressed", "true");
    await expect(watch(playlist)).toHaveAttribute("aria-pressed", "false");
    await expect(audio(playlist)).toBeVisible();
    await expect(card(playlist)).toBeHidden();

    const current = playlist.locator('[aria-current="true"]');
    await expect(current).toBeVisible();
    await expect(audio(playlist)).toHaveAttribute("src", (await audioOf(current)).en);
    await expect(audio(playlist)).toHaveAttribute(
      "aria-label",
      await current.locator(".guide-video-playlist-item-title").textContent(),
    );
    await page.waitForLoadState("networkidle");
    expect(page.audioRequests).toEqual([]);
    expect(page.vimeoRequests).toEqual([]);
  });

  test("choosing a chapter plays it, and the next one follows when it ends", async ({ page }) => {
    const playlist = await openWithAudio(page);
    await listen(playlist).click();
    await visibleItems(playlist).nth(1).click();
    await expect(audio(playlist)).toHaveAttribute("src", (await audioOf(visibleItems(playlist).nth(1))).en);
    await expectPlaying(playlist);
    await expect(playlist.locator(".guide-video-playlist-now")).toBeVisible();

    await finish(playlist);
    const third = visibleItems(playlist).nth(2);
    await expect(third).toHaveAttribute("aria-current", "true");
    await expect(audio(playlist)).toHaveAttribute("src", (await audioOf(third)).en);
    await expectPlaying(playlist);
  });

  test("switching stops the other player, and doesn't start anything", async ({ page }) => {
    const playlist = await openWithAudio(page);
    await listen(playlist).click();
    const second = visibleItems(playlist).nth(1);
    const title = await second.locator(".guide-video-playlist-item-title").textContent();
    const { en } = await videosOf(second);
    await second.click();
    await expectPlaying(playlist);

    await watch(playlist).click();
    expect(await isPaused(playlist)).toBe(true);
    await expect(items(playlist).filter({ hasText: title })).toHaveAttribute("aria-current", "true");
    expect(page.vimeoRequests).toEqual([]);

    // The card now belongs to that chapter, not the first one.
    await card(playlist).click();
    await expect(player(playlist)).toHaveAttribute("src", autoplaying(en));
    await page.waitForFunction(() => window.fakePlayer?.handlers.ended);

    await page.evaluate(() => {
      window.fakePlayer.pause = async () => window.vimeoCalls.push("pause");
    });
    await listen(playlist).click();
    await expect.poll(() => calls(page)).toEqual(["pause"]);
    expect(await isPaused(playlist)).toBe(true);
  });

  test("changing language asks first once the audio was started", async ({ page }) => {
    const playlist = await openWithAudio(page);
    const spanish = playlist.locator('.lang-segment[data-lang="es"]');
    const dialog = restartDialog(page);
    await listen(playlist).click();
    const { es } = await audioOf(visibleItems(playlist).first());
    test.skip(!es, "The first chapter with audio has no Spanish version");

    await visibleItems(playlist).first().click();
    await expectPlaying(playlist);
    await spanish.click();
    await expect(dialog.panel).toHaveAccessibleDescription("The audio will restart in Spanish.");
    await dialog.cancel.click();
    await expectPlaying(playlist);

    await spanish.click();
    await dialog.confirm.click();
    await expect(audio(playlist)).toHaveAttribute("src", es);
    await expectPlaying(playlist);
  });

  test("says so when a file doesn't load, and can try again", async ({ page }) => {
    const playlist = await openWithAudio(page);
    await page.route(/\.mp3/, (route) => route.fulfill({ status: 404, body: "" }), { times: 1 });
    await listen(playlist).click();
    const error = playlist.getByRole("alert");
    const retry = playlist.getByRole("button", { name: "Try again" });
    await expect(retry).toBeHidden();
    await visibleItems(playlist).first().click();
    await expect(error).toContainText("didn’t load");

    await retry.click();
    await expect(error).toBeHidden();
    await expect(retry).toBeHidden();
    await expect(audio(playlist)).toBeFocused();
    await expectPlaying(playlist);
  });
});
