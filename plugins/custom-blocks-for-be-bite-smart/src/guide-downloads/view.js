import { setActiveMode } from "../shared/guide-audio.js";
import { setActiveLang } from "../shared/lang-picker.js";

// Front end for custom/guide-downloads (markup: guide-downloads.php): shows the
// chosen format and language in every row, and the first row or all of them.

function initDownloads(block) {
  const rows = Array.from(block.querySelectorAll(".guide-downloads-list > li"));
  const modeSwitch = block.querySelector(".guide-mode"); // null with one format
  const picker = block.querySelector(".episode-lang-picker"); // null with one language
  const more = block.querySelector(".guide-downloads-more");

  let { format, lang } = block.dataset;
  let isExpanded = false;

  function update() {
    let available = 0;
    rows.forEach((row) => {
      let hasFile = false;
      row.querySelectorAll(".guide-downloads-file").forEach((file) => {
        file.hidden = file.dataset.format !== format || file.dataset.lang !== lang;
        hasFile ||= !file.hidden;
      });
      row.querySelectorAll(".guide-downloads-type").forEach((type) => {
        type.hidden = type.dataset.format !== format;
      });
      row.hidden = !hasFile || (!isExpanded && available > 0);
      if (hasFile) available++;
    });
    more.hidden = available < 2;
  }

  modeSwitch?.addEventListener("click", (event) => {
    const button = event.target.closest("button");
    if (!button) return;
    format = button.dataset.mode;
    setActiveMode(modeSwitch, format);
    update();
  });

  picker?.addEventListener("click", (event) => {
    const segment = event.target.closest(".lang-segment");
    if (!segment) return;
    lang = segment.dataset.lang;
    setActiveLang(picker, lang);
    update();
  });

  more.querySelector("button").addEventListener("click", (event) => {
    const button = event.currentTarget;
    const wasHidden = rows.filter((row) => row.hidden);
    isExpanded = !isExpanded;
    update();
    const [showAll, showFewer] = button.children;
    showAll.hidden = isExpanded;
    showFewer.hidden = !isExpanded;

    if (isExpanded) {
      // The new rows are above the button, so continue from the first of them.
      wasHidden
        .find((row) => !row.hidden)
        ?.querySelector(".guide-downloads-file:not([hidden]) a")
        .focus({ preventScroll: true });
    } else {
      block.scrollIntoView({ block: "nearest" });
    }
  });
}

document.querySelectorAll(".guide-downloads").forEach(initDownloads);
