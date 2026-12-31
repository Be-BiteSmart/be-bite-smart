// Where keyboard focus goes when a button opens or closes text. Used by
// read-more.js and bio-card/bio-toggle.js. The README ("How `read-more.js`
// handles keyboards and screen readers") explains why.

// Moves focus to the start of text a button just opened. The text opens
// ABOVE its button (or replaces it, on bio cards). With focus left on the
// button, a screen reader or keyboard user would have to go backwards to find
// it. From here, Tab goes through the new text and then reaches the button.
//
// Only call this for a click (which includes Enter and Space), never when a
// link's #hash opens something: the visitor didn't press a button then.
export function focusOpenedText(content) {
  var candidates = content.querySelectorAll("article, h1, h2, h3, h4, h5, h6, p, li");
  var target =
    Array.from(candidates).find(function (el) {
      return el.textContent.trim() && el.getClientRects().length > 0;
    }) || content;

  // Text can't take focus without a tabindex. It's removed again afterwards
  // so that clicking the text later doesn't focus it.
  if (!target.hasAttribute("tabindex")) {
    target.setAttribute("tabindex", "-1");
    target.addEventListener(
      "blur",
      function () {
        target.removeAttribute("tabindex");
      },
      { once: true },
    );
  }
  // The page shouldn't move on a mouse click. Keyboard users do need to see
  // what's focused, and the text can start at the very bottom of the window.
  target.focus({ preventScroll: true });
  if (target.matches(":focus-visible")) {
    target.scrollIntoView({ behavior: "instant", block: "nearest" });
  }
}

// After closing: back to the top of the block, with focus on its button.
// Focus is set because it could still be inside the text that was just
// hidden (Safari doesn't focus a button when it's clicked), which loses the
// visitor's place. Jumps instead of gliding for anyone who has asked their
// device to reduce motion.
export function returnToBlock(block, toggle) {
  var reduceMotion = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
  toggle.focus({ preventScroll: true });
  block.scrollIntoView({ behavior: reduceMotion ? "instant" : "smooth", block: "start" });
}
