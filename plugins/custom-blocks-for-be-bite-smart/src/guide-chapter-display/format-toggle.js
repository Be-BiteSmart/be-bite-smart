import "./style.css";
import { createAudioPlayer, pauseGuideAudio, setActiveMode } from "../shared/guide-audio.js";
import { setActiveLang } from "../shared/lang-picker.js";
import { showLangStatus } from "../shared/lang-status.js";
import { parseJsonDataset } from "../shared/languages.js";
import {
  cardLang,
  cardTitle,
  playInsteadOfCard,
  setCardLang,
  vimeoSrc,
} from "../shared/video-title-card.js";
import { confirmLanguageRestart } from "../video-lang-restart-modal.js";
import "./citation-tooltip.js"; // separate, self-contained script — see its own header comment; imported here so it loads under the same enqueue/webpack entry as everything else in this file

// Front-end controller for:
//  1. Each chapter row's own Video/Text badge buttons, which turn a format
//     off/on for just THAT chapter. These are the only format control: a
//     page-wide "Show video/text" bar also existed until 2026-12-26, removed
//     because having both a global and a per-chapter control was confusing.
//     (The Table of Contents deliberately doesn't carry its own copy of
//     these, see bitesmart_render_guide_toc_item()'s own comment for why.)
//  2. Each chapter row's video: its title card and language picker.
//  3. Listening to that video instead: the Watch / Listen switch.
//  4. Keeping a chapter's title in place when opening it closes another one.
//  All are event-delegated (document-level listeners, not
//  bound to specific elements up front) — see the "why" in
//  guide-chapter-display.php's header comment: a chapter row can enter the
//  DOM well after DOMContentLoaded, e.g. when the pooled search page's
//  Fuse.js swaps in newly-matched cards, so nothing here can bind to
//  specific elements the way video-toggle.js does.
//
// Deliberately its own small script rather than folding into
// toggle-system.js/video-toggle.js — neither of those own anything
// resembling "hides/shows content within many
// independent cards," and video-toggle.js's whole model (bind once at
// DOMContentLoaded, live in-player language switching via the Vimeo Player
// SDK) is the wrong shape for content that can appear after page load.

// Per-chapter badge click — toggles that ONE chapter's format on/off,
// independent of every other chapter. Used to
// need preventDefault()/stopPropagation() here because the badge sat inside
// the chapter's <summary>, and the browser's native behavior for ANY click
// landing inside a <summary> (buttons included) is to toggle the enclosing
// <details> open/closed. The badges moved out to be siblings of <summary>
// instead (guide-chapter-display.php, 2026-09-09, axe: nested-interactive —
// <summary> is natively interactive, so nesting other interactive controls
// in it was a WCAG violation), so a badge click can no longer reach
// <summary> at all — neither call is needed anymore.
function handleBadgeClick(e) {
  const badge = e.target.closest(".guide-chapter-badge");
  if (!badge || badge.disabled) return;

  const turningOff = badge.getAttribute("aria-pressed") !== "false";
  badge.setAttribute("aria-pressed", turningOff ? "false" : "true");
  badge.classList.toggle("is-active", !turningOff);
  badge.classList.toggle("is-off", turningOff);

  // A format's content and its "no video/text yet" note share this markup.
  const { format } = badge.dataset;
  badge
    .closest(".guide-chapter-row")
    ?.querySelectorAll(`.guide-chapter-format[data-format="${format}"]`)
    .forEach((el) => {
      el.hidden = turningOff;
      if (turningOff) pauseGuideAudio(el);
    });
}

function handleCardClick(e) {
  const card = e.target.closest(".guide-chapter-video-frame .guide-video-card");
  if (!card) return;

  const videos = JSON.parse(card.parentElement.dataset.videos);
  playInsteadOfCard(card, videos[cardLang(card)]);
}

// Made when a chapter is first listened to, since chapters can be added to the
// page later. A chapter in two parts has a player for each.
const audioPlayers = new WeakMap();

function audioPlayer(panel) {
  if (!audioPlayers.has(panel)) audioPlayers.set(panel, createAudioPlayer(panel));
  return audioPlayers.get(panel);
}

// A part without the wanted language keeps the one it has.
function audioUrl(panel, lang) {
  const files = parseJsonDataset(panel.dataset.audio);
  return files[lang] ?? files[cardLang(panel)];
}

function loadAudio(panel, lang, shouldPlay = false) {
  setCardLang(panel, lang);
  audioPlayer(panel).load(audioUrl(panel, lang), cardTitle(panel), shouldPlay);
}

// Keeps the language, but never starts playing by itself.
function handleModeClick(e) {
  const button = e.target.closest(".guide-mode button");
  const videoWrap = button?.closest(".guide-chapter-video"); // not the playlist's switch
  if (!videoWrap || button.getAttribute("aria-pressed") === "true") return;

  const isListening = button.dataset.mode === "listen";
  const lang =
    videoWrap.querySelector('.lang-segment[aria-pressed="true"]')?.dataset.lang ??
    cardLang(videoWrap.querySelector(".guide-audio"));
  setActiveMode(button.closest(".guide-mode"), button.dataset.mode);

  videoWrap.querySelectorAll(".guide-chapter-video-part").forEach((part) => {
    const panel = part.querySelector(".guide-audio");
    const frame = part.querySelector(".guide-chapter-video-frame");
    part.hidden = isListening && !panel;
    frame.hidden = isListening;
    if (panel) {
      panel.hidden = !isListening;
      if (isListening) loadAudio(panel, lang);
      else audioPlayer(panel).pause();
    }

    // Loading the video again, without autoplay, is what stops it.
    const iframe = frame.querySelector("iframe");
    if (isListening && iframe) iframe.src = iframe.src.replace("&autoplay=1", "");
  });
}

// A closed chapter has no visible controls to stop its audio with.
function handleChapterToggle(e) {
  if (e.target.matches?.(".guide-chapter-container") && !e.target.open) pauseGuideAudio(e.target);
}

// Same behavior as episodes and video quotes (video-toggle.js): once a video
// has been started, changing language restarts it, so ask first.
async function handleLangSegmentClick(e) {
  const segment = e.target.closest(".lang-segment");
  if (!segment) return;

  const videoWrap = segment.closest(".guide-chapter-video");
  if (!videoWrap) return; // some other .lang-segment, e.g. Episode's or the Guide playlist's

  const { lang } = segment.dataset;
  if (segment.getAttribute("aria-pressed") === "true") {
    showLangStatus(videoWrap, lang, true);
    return;
  }

  // One frame per part: a chapter's video can be split in two. A part without
  // this language keeps showing the one it has.
  const frames = [...videoWrap.querySelectorAll(".guide-chapter-video-frame[data-videos]")]
    .map((el) => ({ el, vimeoId: parseJsonDataset(el.dataset.videos)[lang] }))
    .filter(({ vimeoId }) => vimeoId);
  if (!frames.length) return;

  const isListening = !!videoWrap.querySelector('.guide-mode [data-mode="listen"][aria-pressed="true"]');
  const panels = isListening ? [...videoWrap.querySelectorAll(".guide-audio")] : [];
  const started = isListening
    ? panels.filter((panel) => audioPlayer(panel).wouldRestart(audioUrl(panel, lang)))
    : frames.filter(({ el }) => el.querySelector("iframe"));
  if (started.length && !(await confirmLanguageRestart(lang, segment, { isAudio: isListening }))) {
    return;
  }

  // With both parts started, neither plays by itself: they'd talk over each other.
  const canPlay = started.length === 1;
  panels.forEach((panel) => loadAudio(panel, lang, canPlay && started[0] === panel));

  frames.forEach(({ el, vimeoId }) => {
    const iframe = el.querySelector("iframe");
    if (iframe) iframe.src = vimeoSrc(vimeoId, canPlay && !isListening);
    else setCardLang(el, lang);
  });

  setActiveLang(segment.closest(".episode-lang-picker"), lang);
  showLangStatus(videoWrap, lang);
}

// On the Guide's own page, opening a chapter makes the browser close the open
// one (they share a <details name>). If that one is above, the page shrinks and
// the reader ends up partway through the new chapter. Chrome only sometimes
// corrects for this. So close the open chapter here, before the browser opens
// the clicked one, and scroll by however far the clicked title moved.
// Enter and Space on a <summary> fire a click too, so this covers keyboards.
function handleChapterClick(e) {
  const summary = e.target.closest(".guide-chapter-summary");
  const chapter = summary?.closest("details");
  // Chapters in search results have no name, and can be open together.
  if (!chapter || chapter.open || !chapter.name) return;

  const openChapter = [
    ...document.querySelectorAll("details.guide-chapter-container[open]"),
  ].find((el) => el.name === chapter.name);
  if (!openChapter) return;

  const topBefore = summary.getBoundingClientRect().top;
  openChapter.open = false;
  window.scrollBy({
    top: summary.getBoundingClientRect().top - topBefore,
    behavior: "instant",
  });
}

// Landing on e.g. /learning/guide/#some-guide-chapter-3 (a hash link to one
// chapter within the Guide's own accordion page — see
// bitesmart_guide_chapter_anchor_id() in guide-chapter-display.php) scrolls
// the browser to that <details> element, but a native <details> doesn't
// auto-open just because
// IT is the fragment target (only a collapsed ancestor of the target does
// that) — so without this, a visitor following such a link would see the
// right chapter scrolled into view but still collapsed, one extra click
// away from the content they actually clicked through for.
function openHashTargetChapter() {
  const id = decodeURIComponent(location.hash.slice(1));
  if (!id) return null;

  const el = document.getElementById(id);
  if (!el || el.tagName !== "DETAILS") return null;

  el.open = true;
  return el;
}

// By now the browser has already scrolled to the chapter. Opening it can close
// one above it, which moves it, so scroll to it again.
function handleHashChange() {
  openHashTargetChapter()?.scrollIntoView({ behavior: "instant" });
}

function init() {
  openHashTargetChapter();

  document.addEventListener("click", handleCardClick);
  document.addEventListener("click", handleModeClick);
  document.addEventListener("toggle", handleChapterToggle, true); // this event doesn't bubble
  document.addEventListener("click", handleLangSegmentClick);
  document.addEventListener("click", handleBadgeClick);
  document.addEventListener("click", handleChapterClick);
  window.addEventListener("hashchange", handleHashChange);
}

if (document.readyState === "loading") {
  document.addEventListener("DOMContentLoaded", init);
} else {
  init();
}
