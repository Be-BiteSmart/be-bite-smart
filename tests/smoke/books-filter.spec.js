import { test, expect } from "@playwright/test";
import { gotoExpectOk } from "../helpers/page.js";
import { BOOKS_PATH } from "../helpers/paths.js";
import { expectNoBlockingA11yViolations } from "../a11y/helpers/axe.js";

/**
 * The Books page's filter by age. Which books are expected is worked out from
 * the ages on the cards, so editing a book's ages doesn't break these tests.
 */
const SECTION_CARDS = ".books-filter-sections article.wp-block-custom-book";
const RESULT_CARDS = ".books-filter-cards article.wp-block-custom-book";

async function openBooks(page) {
  // Skips the page cache, which can hold HTML from before a deploy.
  await gotoExpectOk(page, `${BOOKS_PATH}?bscachebust=${Date.now()}`);
  const books = await page.locator(SECTION_CARDS).evaluateAll((cards) =>
    cards.map((card) => ({
      id: card.id,
      ages: (card.dataset.bookAges || "").split(" ").filter(Boolean),
    })),
  );
  expect(books.length).toBeGreaterThan(0);
  const toggle = page.locator(".books-filter-toggle");
  await toggle.click(); // starts closed

  return {
    toggle,
    books,
    ages: page.getByRole("group", { name: /^What ages/ }).getByRole("checkbox"),
    age: (name) => page.getByRole("checkbox", { name, exact: true }),
    show: page.locator(".books-filter-form").getByRole("button", { name: "Search", exact: true }),
    showAll: page.getByRole("button", { name: "Show all books", exact: true }),
    count: page.locator(".books-filter-count"),
    message: page.locator(".books-filter-message"),
    /** IDs of the books that should be found, in page order. */
    expected: (chosen) =>
      books.filter((book) => book.ages.some((age) => chosen.includes(age))).map((book) => book.id),
  };
}

const idsOf = (page, selector) => page.locator(selector).evaluateAll((cards) => cards.map((card) => card.id));

test("filters only when Search is chosen, and only by what's checked", async ({ page }) => {
  const books = await openBooks(page);
  await expect(books.showAll).toBeHidden();
  await expect(books.ages).toHaveCount(14);

  await books.age("4").check();
  await expect(page.locator(".books-filter-sections")).toBeVisible();
  await expect(page.locator(RESULT_CARDS)).toHaveCount(0);

  await books.show.click();
  await expect(page.locator(".books-filter-sections")).toBeHidden();
  await expect(books.count).toBeFocused();
  await expect(books.count).toHaveText(new RegExp(`^${books.expected(["4"]).length} books? found$`));
  expect(await idsOf(page, RESULT_CARDS)).toEqual(books.expected(["4"]));

  // Several ages together, each book once.
  await books.age("12").check();
  await books.age("Teens").check();
  await books.show.click();
  expect(await idsOf(page, RESULT_CARDS)).toEqual(books.expected(["4", "12", "teens"]));
});

test("books in the two parents' lists don't come up for a child's age", async ({ page }) => {
  const books = await openBooks(page);
  const parentsBooks = await idsOf(page, ["#parents-shared", "#parents"].map((id) => `${id} article`).join(", "));
  expect(parentsBooks.length).toBeGreaterThan(0);

  for (let age = 1; age <= 12; age++) await books.age(String(age)).check();
  await books.age("Teens").check();
  await books.show.click();
  const found = await idsOf(page, RESULT_CARDS);
  expect(found.length).toBeGreaterThan(0);
  expect(found.filter((id) => parentsBooks.includes(id))).toEqual([]);

  await books.age("Parents").check();
  await books.show.click();
  expect(await idsOf(page, RESULT_CARDS)).toEqual(expect.arrayContaining(parentsBooks));
});

test("the filter starts closed, and closing it keeps the results and the way back", async ({ page }) => {
  await gotoExpectOk(page, `${BOOKS_PATH}?bscachebust=${Date.now()}`);
  const toggle = page.locator(".books-filter-toggle");
  const show = page.locator(".books-filter-form").getByRole("button", { name: "Search", exact: true });
  await expect(toggle).toHaveText("Filter book suggestions by age");
  await expect(show).toBeHidden();

  await toggle.focus();
  await page.keyboard.press("Enter");
  await page.getByRole("checkbox", { name: "4", exact: true }).check();
  await show.click();
  await toggle.click();
  await expect(show).toBeHidden();
  await expect(page.locator(RESULT_CARDS)).not.toHaveCount(0);

  await page.getByRole("button", { name: "Show all books", exact: true }).click();
  await expect(page.locator(".books-filter-sections")).toBeVisible();
  await expect(toggle).toBeFocused();
});

test("Parents shows every book marked for parents", async ({ page }) => {
  const books = await openBooks(page);
  await books.age("Parents").check();
  await books.show.click();
  const found = await idsOf(page, RESULT_CARDS);
  expect(found.length).toBeGreaterThan(0);
  expect(found).toEqual(books.books.filter((book) => book.ages.includes("parents")).map((book) => book.id));
});

test("Show all books puts every book back where it was", async ({ page }) => {
  const books = await openBooks(page);
  const layout = () =>
    page
      .locator(".books-filter-sections .wp-block-custom-books-list")
      .evaluateAll((lists) => lists.map((list) => [list.id, [...list.querySelectorAll("article")].map((a) => a.id)]));
  const before = await layout();

  for (const age of ["5", "Parents"]) {
    await books.age(age).check();
    await books.show.click();
  }
  await books.showAll.click();

  expect(await layout()).toEqual(before);
  await expect(page.locator(".books-filter-results")).toBeHidden();
  await expect(books.showAll).toBeHidden();
  await expect(books.toggle).toBeFocused();
  await expect(page.locator(".books-filter-form :checked")).toHaveCount(0);
});

test("Reset to all books unchecks the ages, and brings back all books if filtered", async ({ page }) => {
  const books = await openBooks(page);
  const reset = page.getByRole("button", { name: "Reset to all books" });
  const checked = page.locator(".books-filter-form :checked");
  await books.age("4").check();
  await reset.click();
  await expect(checked).toHaveCount(0);

  await books.age("4").check();
  await books.show.click();
  await expect(page.locator(".books-filter-sections")).toBeHidden();
  await reset.click();
  await expect(checked).toHaveCount(0);
  await expect(page.locator(".books-filter-results")).toBeHidden();
  await expect(page.locator(".books-filter-status")).toHaveText("Selection cleared. Showing all books.");
  expect(await idsOf(page, SECTION_CARDS)).toEqual(books.books.map((book) => book.id));
});

test("Search with no age checked shows all books", async ({ page }) => {
  const books = await openBooks(page);
  const status = page.locator(".books-filter-status");
  await books.show.click();
  await expect(status).toHaveText("No age selected, showing all books.");
  await expect(page.locator(".books-filter-sections")).toBeVisible();

  await books.age("4").check();
  await expect(status).toBeEmpty();
  await books.show.click();
  await expect(page.locator(".books-filter-sections")).toBeHidden();

  await books.age("4").uncheck();
  await books.show.click();
  await expect(status).toHaveText("No age selected, showing all books.");
  await expect(page.locator(".books-filter-results")).toBeHidden();
  expect(await idsOf(page, SECTION_CARDS)).toEqual(books.books.map((book) => book.id));
});

test("says so when nothing matches", async ({ page }) => {
  const books = await openBooks(page);
  // Leaves age 1 with no books.
  await page.locator("[data-book-ages]").evaluateAll((cards) => cards.forEach((card) => (card.dataset.bookAges = "2")));
  // The ages are read when the script starts, so run it again on a fresh form.
  await page.evaluate(async () => {
    const block = document.querySelector(".wp-block-custom-books-filter");
    block.replaceWith(block.cloneNode(true));
    const script = document.createElement("script");
    script.src = document.querySelector('script[src*="books-filter/view.js"]').src;
    await new Promise((resolve) => {
      script.onload = resolve;
      document.body.append(script);
    });
  });

  await books.age("1").check();
  await books.show.click();
  await expect(books.count).toHaveText("No books found");
  await expect(books.message).toHaveText("We don't have any books for these ages yet.");
});

test("a found book's own buttons work, and its cover loads", async ({ page }) => {
  const books = await openBooks(page);
  await books.age("4").check();
  await books.show.click();

  // The last one was behind "Show More Books", where covers wait to load.
  const card = page.locator(RESULT_CARDS).last();
  const cover = card.locator(".book-gallery-image");
  await cover.scrollIntoViewIfNeeded();
  await expect.poll(() => cover.evaluate((img) => img.naturalWidth)).toBeGreaterThan(0);

  await card.getByRole("button", { name: "Show details" }).click();
  await expect(card.locator(".book-card-details-expandable")).toBeVisible();
  await card.getByRole("button", { name: "View Larger Image" }).click();
  await expect(page.locator(".book-gallery-modal")).toBeVisible();
  await page.keyboard.press("Escape");
  await expect(page.locator(".book-gallery-modal")).toBeHidden();
});

for (const [language, prefix] of [["English", ""], ["Spanish", "/es"]]) {
  test(`filtering asks the server for nothing but covers, and isn't counted as a sent form (${language})`, async ({ page }) => {
    await gotoExpectOk(page, `${prefix}${BOOKS_PATH}?bscachebust=${Date.now()}`);
    await page.waitForLoadState("load");
    await page.waitForTimeout(1500); // for requests the page makes by itself
    await page.evaluate(() => {
      window.tracked = [];
      window.plausible = (goal) => window.tracked.push(goal);
    });
    const requests = [];
    const host = new URL(page.url()).host;
    page.on("request", (request) => {
      // Not scripts: WordPress loads some of its own shortly after the page.
      const asksForData = ["xhr", "fetch", "document"].includes(request.resourceType());
      if (new URL(request.url()).host === host && asksForData) requests.push(request.url());
    });

    // By class and value, because the words are translated.
    await page.locator(".books-filter-toggle").click();
    await page.locator('.books-filter-form input[value="8"]').check();
    await page.locator(".books-filter-submit").click();
    await expect(page.locator(".books-filter-count")).toHaveText(/\d/);
    await expect(page.locator(RESULT_CARDS).first().locator(".book-card-title")).toHaveText(/\S/);
    await page.waitForTimeout(1000); // time for a request to show up
    expect(requests).toEqual([]);
    expect(await page.evaluate(() => window.tracked)).not.toContain("WP Form Completions");
  });
}

test("no accessibility problems while filtered", async ({ page }) => {
  const books = await openBooks(page);
  await page.waitForLoadState("load");
  await books.age("5").check();
  await books.show.click();
  await expect(books.count).toBeVisible();
  await expectNoBlockingA11yViolations(page, "Books, filtered", {
    label: "Books, filtered",
    path: BOOKS_PATH,
    url: page.url(),
  });
});
