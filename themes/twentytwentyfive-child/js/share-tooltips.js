// Tooltips for the AddToAny share icons. The look is in style.css ("Share buttons").
//
// The plugin gives each icon a title ("Facebook"), already translated by
// TranslatePress. Browsers show a title slowly, and never for keyboard users, so
// the name moves to a tooltip that shows right away on hover and on focus.
(function () {
  const ICONS = '.a2a_kit a[class*="a2a_button_"]';
  const DISMISSED = "share-tooltip-dismissed";

  document.querySelectorAll(`${ICONS}[title]`).forEach((icon) => {
    const name = icon.title;
    icon.setAttribute("aria-label", name);
    icon.dataset.shareTooltip = name;
    // Otherwise the browser's own tooltip shows on top of ours.
    icon.removeAttribute("title");

    // Escape hides the tooltip until the pointer or focus leaves the icon.
    const restore = () => icon.classList.remove(DISMISSED);
    icon.addEventListener("mouseleave", restore);
    icon.addEventListener("blur", restore);
  });

  document.addEventListener("keydown", (event) => {
    if (event.key !== "Escape") return;
    document
      .querySelectorAll(`${ICONS}:is(:hover, :focus)`)
      .forEach((icon) => icon.classList.add(DISMISSED));
  });
})();
