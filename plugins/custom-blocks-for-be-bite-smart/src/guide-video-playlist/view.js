import { ensureVimeoSdk } from "../shared/vimeo-sdk.js";
import { createAudioPlayer, pauseGuideAudio, setActiveMode } from "../shared/guide-audio.js";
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
//
// "Listen" (only there if a chapter has audio) swaps the video for an audio
// player, guide-audio.js. The list, language and current chapter are shared.

const EMBED_OPTIONS = { title: false, byline: false, portrait: false };

function initPlaylist(block) {
  const frame = block.querySelector(".guide-video-playlist-frame");
  let card = frame?.querySelector(".guide-video-card");
  const list = block.querySelector(".guide-video-playlist-list");
  const nowTitle = block.querySelector(".guide-video-playlist-now-title");
  const picker = block.querySelector(".episode-lang-picker");
  const items = Array.from(block.querySelectorAll(".guide-video-playlist-item"));
  const modeSwitch = block.querySelector(".guide-mode"); // null without audio, like the next one
  const audioPanel = block.querySelector(".guide-audio");
  if (!card || !items.length) return;

  let lang = block.dataset.lang;
  let current = 0;
  let isListening = false;
  let iframe = null; // null until the visitor first plays something
  let player = null; // null until Vimeo's script has loaded
  let isPlaying = false;
  let isLoading = false;
  let latestLoad = 0;

  // A video without the chosen language uses the first one it has, matching
  // bitesmart_guide_video_shown_lang() in PHP.
  function shownLang(item, wanted = lang) {
    const files = JSON.parse(isListening ? item.dataset.audio : item.dataset.videos);
    return files[wanted] ? wanted : Object.keys(files)[0];
  }

  function audioUrl(item, wanted = lang) {
    return JSON.parse(item.dataset.audio)[shownLang(item, wanted)];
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

  /** A fresh copy of a chapter's title card, in the language it's shown in. */
  function titleCard(item) {
    const template = item.parentElement.querySelector("template");
    const copy = template.content.firstElementChild.cloneNode(true);
    setCardLang(copy, shownLang(item));
    return copy;
  }

  function loadAudio(shouldPlay) {
    const item = items[current];
    const titleNodes = titleCard(item).querySelectorAll(".guide-video-card-text");
    audioPanel.querySelector(".guide-audio-title").replaceChildren(...titleNodes);
    audio.load(audioUrl(item), itemTitle(item), shouldPlay);
  }

  function stopVideo() {
    latestLoad++; // a video still loading must not start playing
    isLoading = false;
    isPlaying = false;
    if (player) player.pause().catch((error) => console.error("Guide playlist:", error));
    else if (iframe) iframe.src = vimeoSrc(loadedId, false);
  }

  // Scrolls only the list's own box, so the page never moves by itself.
  function keepInListView(item) {
    const box = list.getBoundingClientRect();
    const row = item.getBoundingClientRect();
    if (row.top < box.top) list.scrollTop -= box.top - row.top;
    else if (row.bottom > box.bottom) list.scrollTop += row.bottom - box.bottom;
  }

  function itemTitle(item) {
    return item.querySelector(".guide-video-playlist-item-title").textContent;
  }

  function select(index, shouldPlay) {
    current = index;
    const item = items[index];
    const title = itemTitle(item);

    items.forEach((el) => el.removeAttribute("aria-current"));
    item.setAttribute("aria-current", "true");
    if (nowTitle.textContent !== title) nowTitle.textContent = title;
    keepInListView(item);
    if (isListening) {
      loadAudio(shouldPlay);
      return;
    }
    load(videoId(item), shouldPlay);
    if (iframe) iframe.title = title;
  }

  /** The next one that can be played, or -1. Not every chapter has audio. */
  function nextIndex(from) {
    return items.findIndex((item, i) => i >= from && (!isListening || item.dataset.audio));
  }

  function playNext() {
    const next = nextIndex(current + 1);
    if (next !== -1) select(next, true);
  }

  const audio = audioPanel && createAudioPlayer(audioPanel, { onEnded: playNext });

  // Keeps the chapter, but never starts playing by itself.
  function setListening(listening) {
    if (listening === isListening) return;
    isListening = listening;

    if (isListening) stopVideo();
    else audio.pause();

    setActiveMode(modeSwitch, isListening ? "listen" : "watch");
    audioPanel.hidden = !isListening;
    frame.hidden = isListening;
    items.forEach((item) => {
      item.parentElement.hidden = isListening && !item.dataset.audio;
      if (!item.parentElement.hidden) showVideoLength(item, shownLang(item));
    });

    // From a chapter without audio: on to the next one that has it, or the first.
    const index = nextIndex(current);
    select(index === -1 ? nextIndex(0) : index, false);

    if (!isListening && !iframe) {
      const newCard = titleCard(items[current]);
      card.replaceWith(newCard);
      card = newCard;
    }
  }

  modeSwitch?.addEventListener("click", (event) => {
    const button = event.target.closest("button");
    if (button) setListening(button.dataset.mode === "listen");
  });

  items.forEach((item, index) => {
    item.addEventListener("click", () => {
      select(index, true);
      // On phones the list sits below the player, which may be off screen.
      (isListening ? audioPanel : frame).scrollIntoView({ block: "nearest" });
    });
  });

  // On the frame, because the card is replaced after listening.
  frame.addEventListener("click", (event) => {
    if (event.target.closest(".guide-video-card")) select(current, true);
  });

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

    // False if this chapter has no version in that language: it just carries on.
    const restarts = isListening
      ? audio.wouldRestart(audioUrl(items[current], newLang))
      : iframe !== null && videoId(items[current], newLang) !== loadedId;
    if (restarts && !(await confirmLanguageRestart(newLang, segment, { isAudio: isListening }))) {
      return;
    }

    lang = newLang;
    setActiveLang(picker, lang);
    items.forEach((item) => {
      if (!item.parentElement.hidden) showVideoLength(item, shownLang(item));
    });
    if (isListening) {
      loadAudio(restarts || audio.isPlaying());
    } else {
      setCardLang(card, shownLang(items[current]));
      load(videoId(items[current]), restarts || isPlaying);
    }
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
      pauseGuideAudio(); // a chapter's, further down the page
    });
    player.on("pause", () => {
      // Swapping videos also reports a pause, which isn't the visitor's choice.
      if (!isLoading) isPlaying = false;
    });
    player.on("ended", () => {
      isPlaying = false;
      if (!isListening) playNext();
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
