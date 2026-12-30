// The "Show all…" button under a list of download cards (show-more.php).

document.querySelectorAll(".download-card-more").forEach((more) => {
  const list = more.parentElement;
  const button = more.querySelector("button");
  const extraCards = Array.from(list.querySelectorAll(".download-card-block[hidden]"));
  let isExpanded = false;

  function setExpanded(expanded) {
    isExpanded = expanded;
    extraCards.forEach((card) => {
      card.hidden = !expanded;
    });
    const [showAll, showFewer] = button.children;
    showAll.hidden = expanded;
    showFewer.hidden = !expanded;
  }

  button.addEventListener("click", () => {
    setExpanded(!isExpanded);
    if (isExpanded) {
      // The new cards are above the button, so continue from the first of them.
      const title = extraCards[0].querySelector(".ecd-title") ?? extraCards[0];
      title.tabIndex = -1;
      title.focus({ preventScroll: true });
    } else {
      list.scrollIntoView({ block: "nearest" });
    }
  });

  // A link straight to a hidden card opens the list.
  function openForHash() {
    const target = document.getElementById(decodeURIComponent(location.hash.slice(1)));
    if (!target || isExpanded || !extraCards.some((card) => card.contains(target))) return;
    setExpanded(true);
    target.scrollIntoView();
  }
  window.addEventListener("hashchange", openForHash);
  openForHash();
});
