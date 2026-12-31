// Filters the Books page by age, in the browser. See books-filter.php for how
// a book matches.
//
// The matching cards are moved into the results, not copied: a copy would lose
// its "Show details" and "View Larger Image" buttons' behavior and repeat its id.
// A comment holds each card's place so it can be put back.

function initBooksFilter(block) {
  const form = block.querySelector(".books-filter-form");
  const clear = block.querySelector(".books-filter-clear");
  const status = block.querySelector(".books-filter-status");
  const results = block.querySelector(".books-filter-results");
  const count = block.querySelector(".books-filter-count");
  const message = block.querySelector(".books-filter-message");
  const list = block.querySelector(".books-filter-cards");
  const sections = block.querySelector(".books-filter-sections");

  const books = Array.from(sections.querySelectorAll("article[data-book-ages]"), (card) => ({
    card,
    ages: card.dataset.bookAges.split(" "),
  }));
  if (books.length === 0) {
    return; // nothing to filter by, so the form stays hidden
  }

  const text = (key) => block.querySelector(`.books-filter-strings [data-key="${key}"]`).textContent;
  const places = new Map();

  function putCardsBack() {
    places.forEach((place, card) => place.replaceWith(card));
    places.clear();
  }

  function showCard(card) {
    const place = document.createComment("");
    card.before(place);
    places.set(card, place);
    list.append(card);
    // Covers behind "Show More Books" wait to load until they're needed (books-list.php).
    card.querySelectorAll("img[data-src]").forEach((img) => {
      img.src = img.dataset.src;
      img.removeAttribute("data-src");
    });
  }

  function countText(found) {
    if (found === 0) return text("found-none");
    return found === 1 ? text("found-one") : text("found-other").replace("{count}", found);
  }

  form.addEventListener("submit", (event) => {
    event.preventDefault();
    const chosen = new FormData(form).getAll("age");
    if (chosen.length === 0) {
      showAllBooks();
      status.textContent = text("no-age");
      return;
    }
    status.textContent = "";

    putCardsBack();
    const found = books.filter(({ ages }) => ages.some((age) => chosen.includes(age)));
    found.forEach(({ card }) => showCard(card));

    count.textContent = countText(found.length);
    message.textContent = found.length === 0 ? text("none") : "";

    sections.hidden = true;
    results.hidden = false;
    count.focus(); // also scrolls to the results and reads out how many there are
  });

  // The message is about the last button used, so it's out of date now.
  form.addEventListener("change", () => {
    status.textContent = "";
  });

  function showAllBooks() {
    putCardsBack();
    form.reset();
    status.textContent = "";
    results.hidden = true;
    sections.hidden = false;
  }

  form.querySelector(".books-filter-reset").addEventListener("click", () => {
    showAllBooks();
    status.textContent = text("cleared");
  });

  clear.addEventListener("click", () => {
    showAllBooks();
    form.querySelector(".books-filter-toggle").focus(); // the clicked button is hidden now
  });

  form.hidden = false;
}

document.querySelectorAll(".wp-block-custom-books-filter").forEach(initBooksFilter);
