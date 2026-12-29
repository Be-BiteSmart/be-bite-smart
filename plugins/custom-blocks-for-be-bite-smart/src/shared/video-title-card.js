/**
 * The title card that stands in for a Guide video until it's played. Markup
 * comes from bitesmart_render_guide_video_title_card() (video-title-card.php).
 */

import { pauseGuideAudio } from "./guide-audio.js";

export function vimeoSrc(id, autoplay) {
  return `https://player.vimeo.com/video/${id}?title=0&byline=0&portrait=0${autoplay ? "&autoplay=1" : ""}`;
}

/** Shows the card's text in one language. No change if it doesn't have it. */
export function setCardLang(card, lang) {
  const texts = Array.from(card.querySelectorAll("[data-card-lang]"));
  if (!texts.some((el) => el.dataset.cardLang === lang)) return;
  texts.forEach((el) => {
    el.hidden = el.dataset.cardLang !== lang;
  });
}

export function cardLang(card) {
  return card.querySelector("[data-card-lang]:not([hidden])").dataset.cardLang;
}

/** "Chapter 9: What Young Children Can and Cannot Do" */
export function cardTitle(card) {
  return Array.from(card.querySelectorAll(".guide-video-card-text:not([hidden]) > span"))
    .map((el) => el.textContent.trim())
    .join(": ");
}

/**
 * Swaps the card for Vimeo's player and starts the video. Some phones block
 * sound that starts by itself; there, the visitor presses play once more.
 */
export function playInsteadOfCard(card, id) {
  pauseGuideAudio();

  const iframe = document.createElement("iframe");
  iframe.allow = "autoplay; fullscreen; picture-in-picture";
  iframe.allowFullscreen = true;
  iframe.title = cardTitle(card);
  iframe.src = vimeoSrc(id, true);

  const hadFocus = card.contains(document.activeElement);
  card.replaceWith(iframe);
  // The focused button is gone, which would send keyboard users to the top.
  if (hadFocus) iframe.focus({ preventScroll: true });
  return iframe;
}
