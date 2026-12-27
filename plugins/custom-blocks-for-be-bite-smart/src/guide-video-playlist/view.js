import { ensureVimeoSdk } from "../shared/vimeo-sdk.js";
import { setActiveLang } from "../shared/lang-picker.js";
import { showLangStatus } from "../shared/lang-status.js";
import { showVideoLength } from "../shared/video-lengths.js";
import { playInsteadOfCard, setCardLang, vimeoSrc } from "../shared/video-title-card.js";
import { confirmLanguageRestart } from "../video-lang-restart-modal.js";

// Front end for custom/guide-video-playlist (markup: guide-video-playlist.php).
//
// A title card stands in for the player until the visitor first plays something,
// and nothing is requested from Vimeo before that. From then on the same iframe
// is reused for every video instead of being replaced: the browser keeps
// allowing sound after that first play, which is what lets the next chapter
// start by itself.

const EMBED_OPTIONS = { title: false, byline: false, portrait: false };

function initPlaylist(block) {
  const frame = block.querySelector(".guide-video-playlist-frame");
  const card = frame?.querySelector(".guide-video-card");
  const list = block.querySelector(".guide-video-playlist-list");
  const nowTitle = block.querySelector(".guide-video-playlist-now-title");
  const picker = block.querySelector(".episode-lang-picker");
  const items = Array.from(block.querySelectorAll(".guide-video-playlist-item"));
  if (!card || !items.length) return;

  let lang = block.dataset.lang;
  let current = 0;
  let iframe = null; // null until the visitor first plays something
  let player = null; // null until Vimeo's script has loaded
  let isPlaying = false;
  let isLoading = false;
  let latestLoad = 0;

  // A video without the chosen language uses the first one it has, matching
  // bitesmart_guide_video_shown_lang() in PHP.
  function shownLang(item, wanted = lang) {
    const videos = JSON.parse(item.dataset.videos);
    return videos[wanted] ? wanted : Object.keys(videos)[0];
  }

  function videoId(item, wanted = lang) {
    return JSON.parse(item.dataset.videos)[shownLang(item, wanted)];
  }

  let loadedId = null;

  function play() {
    // Browsers can refuse to start sound. The video is then loaded and
    // paused, so the visitor only has to press play.
    player.play().catch((error) => {
      if (error?.name !== "NotAllowedError") console.error("Guide playlist:", error);
    });
  }

  async function load(id, shouldPlay) {
    if (!iframe) {
      if (!shouldPlay) return; // the card is still showing
      loadedId = id;
      isPlaying = true;
      iframe = playInsteadOfCard(card, id);
      connectPlayer();
      return;
    }
    if (id === loadedId) {
      if (shouldPlay && player) play();
      if (player || !shouldPlay) return;
    }
    loadedId = id;

    if (!player) {
      iframe.src = vimeoSrc(id, shouldPlay);
      return;
    }

    // Quick clicks can overlap; only the newest one may start playing.
    const thisLoad = ++latestLoad;
    isLoading = true;
    isPlaying = shouldPlay;
    try {
      await player.loadVideo({ id: Number(id), ...EMBED_OPTIONS });
      if (thisLoad === latestLoad && shouldPlay) play();
    } catch (error) {
      if (thisLoad === latestLoad) console.error("Guide playlist:", error);
    } finally {
      if (thisLoad === latestLoad) isLoading = false;
    }
  }

  // Scrolls only the list's own box, so the page never moves by itself.
  function keepInListView(item) {
    const box = list.getBoundingClientRect();
    const row = item.getBoundingClientRect();
    if (row.top < box.top) list.scrollTop -= box.top - row.top;
    else if (row.bottom > box.bottom) list.scrollTop += row.bottom - box.bottom;
  }

  function select(index, shouldPlay) {
    current = index;
    const item = items[index];
    const title = item.querySelector(".guide-video-playlist-item-title").textContent;

    items.forEach((el) => el.removeAttribute("aria-current"));
    item.setAttribute("aria-current", "true");
    if (nowTitle.textContent !== title) nowTitle.textContent = title;
    keepInListView(item);
    load(videoId(item), shouldPlay);
    iframe.title = title;
  }

  items.forEach((item, index) => {
    item.addEventListener("click", () => {
      select(index, true);
      // On phones the list sits below the player, which may be off screen.
      frame.scrollIntoView({ block: "nearest" });
    });
  });

  card.addEventListener("click", () => select(0, true));

  // Same behavior as episodes and video quotes (video-toggle.js): once a video
  // has been started, changing language restarts it, so ask first.
  picker?.addEventListener("click", async (event) => {
    const segment = event.target.closest(".lang-segment");
    if (!segment) return;

    const newLang = segment.dataset.lang;
    if (newLang === lang) {
      showLangStatus(block, lang, true);
      return;
    }

    // False if this video has no version in that language: it just carries on.
    const restarts = iframe !== null && videoId(items[current], newLang) !== loadedId;
    if (restarts && !(await confirmLanguageRestart(newLang, segment))) return;

    lang = newLang;
    setActiveLang(picker, lang);
    items.forEach((item) => showVideoLength(item, shownLang(item)));
    setCardLang(card, shownLang(items[0]));
    load(videoId(items[current]), restarts || isPlaying);
    showLangStatus(block, lang);
  });

  async function connectPlayer() {
    try {
      const Vimeo = await ensureVimeoSdk();
      player = new Vimeo.Player(iframe);
    } catch (error) {
      // Choosing videos still works without it; only auto-advance is lost.
      console.error("Guide playlist: Vimeo's player script didn't load.", error);
      return;
    }
    player.on("play", () => {
      isPlaying = true;
    });
    player.on("pause", () => {
      // Swapping videos also reports a pause, which isn't the visitor's choice.
      if (!isLoading) isPlaying = false;
    });
    player.on("ended", () => {
      isPlaying = false;
      if (current < items.length - 1) select(current + 1, true);
    });
  }
}

function init() {
  document.querySelectorAll(".guide-video-playlist").forEach(initPlaylist);
}

if (document.readyState === "loading") {
  document.addEventListener("DOMContentLoaded", init);
} else {
  init();
}
