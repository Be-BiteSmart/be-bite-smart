import { applyLanguagePlaceholder, langName } from "./languages";

/* ── Transient language status ──
   Confirms either a language change or a click on the already-selected
   language, in the .lang-change-status element next to the picker. One timeout
   per container lets rapid clicks restart the fade instead of stacking timers. */
const langChangeStatusTimeouts = new WeakMap();
const LANG_CHANGE_STATUS_VISIBLE_MS = 2500;

export function showLangStatus(container, code, alreadySelected = false) {
  const el = container.querySelector(".lang-change-status");
  if (!el) return;

  const name = langName(code);
  const template =
    document.querySelector(
      alreadySelected
        ? ".lang-already-selected-status-template"
        : ".lang-change-status-template",
    )?.textContent ?? null;
  el.textContent = template
    ? applyLanguagePlaceholder(template, name)
    : alreadySelected
      ? `${name} is already selected.`
      : `Switched to ${name}.`;
  el.classList.add("is-visible");

  clearTimeout(langChangeStatusTimeouts.get(container));
  langChangeStatusTimeouts.set(
    container,
    setTimeout(() => {
      el.classList.remove("is-visible");
    }, LANG_CHANGE_STATUS_VISIBLE_MS),
  );
}
