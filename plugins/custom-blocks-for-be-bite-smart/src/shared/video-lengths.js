/**
 * Shows one language's video length and hides the others. Markup comes from
 * bitesmart_render_video_lengths() (video-lengths.php).
 */
export function showVideoLength(container, lang) {
  container?.querySelectorAll("[data-length-lang]").forEach((el) => {
    el.hidden = el.dataset.lengthLang !== lang;
  });
}
