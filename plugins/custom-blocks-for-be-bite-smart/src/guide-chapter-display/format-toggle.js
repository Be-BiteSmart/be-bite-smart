import "./style.css";
import { setActiveLang } from "../shared/lang-picker.js";
import { showVideoLength } from "../shared/video-lengths.js";
import "./citation-tooltip.js"; // separate, self-contained script — see its own header comment; imported here so it loads under the same enqueue/webpack entry as everything else in this file

// Front-end controller for:
//  1. Each chapter row's own Video/Text badge buttons, which turn a format
//     off/on for just THAT chapter. These are the only format control: a
//     page-wide "Show video/text" bar also existed until 2026-12-26, removed
//     because having both a global and a per-chapter control was confusing.
//     (The Table of Contents deliberately doesn't carry its own copy of
//     these, see bitesmart_render_guide_toc_item()'s own comment for why.)
//  2. Each chapter row's video language picker.
//  Both are event-delegated (document-level listeners, not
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
    });
}

function handleLangSegmentClick(e) {
  const segment = e.target.closest(".lang-segment");
  if (!segment) return;

  const videoWrap = segment.closest(".guide-chapter-video");
  if (!videoWrap) return; // some other .lang-segment, e.g. Episode's or the Guide playlist's

  // One frame per part: a chapter's video can be split in two.
  let switched = false;
  videoWrap.querySelectorAll(".guide-chapter-video-frame[data-videos]").forEach((frame) => {
    let videos = {};
    try {
      videos = JSON.parse(frame.dataset.videos || "{}");
    } catch {
      return;
    }

    // A part without this language keeps showing the one it has.
    const vimeoId = videos[segment.dataset.lang];
    const iframe = frame.querySelector("iframe");
    if (!vimeoId || !iframe) return;

    iframe.src = `https://player.vimeo.com/video/${vimeoId}?title=0&byline=0&portrait=0`;
    showVideoLength(frame.closest(".guide-chapter-video-part"), segment.dataset.lang);
    switched = true;
  });

  const picker = segment.closest(".episode-lang-picker");
  if (switched && picker) setActiveLang(picker, segment.dataset.lang);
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
  if (!id) return;

  const el = document.getElementById(id);
  if (el && el.tagName === "DETAILS") {
    el.open = true;
  }
}

function init() {
  openHashTargetChapter();

  document.addEventListener("click", handleLangSegmentClick);
  document.addEventListener("click", handleBadgeClick);
  window.addEventListener("hashchange", openHashTargetChapter);
}

if (document.readyState === "loading") {
  document.addEventListener("DOMContentLoaded", init);
} else {
  init();
}
