/**
 * Marks one language as selected in a picker rendered by
 * bitesmart_render_lang_picker_html() (site-lang.php): button styling,
 * aria-pressed, and the slider position.
 */
export function setActiveLang(picker, lang) {
  const segments = Array.from(picker.querySelectorAll(".lang-segment"));
  segments.forEach((el) => {
    const isActive = el.dataset.lang === lang;
    el.classList.toggle("active", isActive);
    el.setAttribute("aria-pressed", String(isActive));
  });

  const index = segments.findIndex((el) => el.dataset.lang === lang);
  picker.style.setProperty("--lang-count", String(segments.length));
  picker.style.setProperty("--lang-index", String(Math.max(0, index)));
}
