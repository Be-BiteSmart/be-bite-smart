import { test, expect } from "@playwright/test";
import { gotoExpectOk } from "../helpers/page.js";
import { DOWNLOADS_PATH } from "../helpers/paths.js";

/** The "Show all…" buttons on the Downloads page (shared/download-card/show-more.php). */
const LISTS = [
  { id: "download-coloring-books", items: "coloring books" },
  { id: "download-videos", items: "episodes" },
  { id: "articles", items: "articles" },
];

// Skips the page cache, which can hold HTML from before a deploy.
const freshPath = () => `${DOWNLOADS_PATH}?bscachebust=${Date.now()}`;
// The articles section and its heading share an id, so this names the section.
const listOf = (page, id) => page.locator(`div#${id}`);
const cardsOf = (list) => list.locator(".download-card-block");

for (const { id, items } of LISTS) {
  test(`${items}: only the first shows until all are asked for`, async ({ page }) => {
    await gotoExpectOk(page, freshPath());
    const list = listOf(page, id);
    const total = await cardsOf(list).count();
    const visible = list.locator(".download-card-block:visible");
    const showAll = list.getByRole("button", { name: `Show all ${items}` });
    const showFewer = list.getByRole("button", { name: `Show fewer ${items}` });

    await expect(visible).toHaveCount(Math.min(total, 1));
    if (total < 2) {
      await expect(showAll).toHaveCount(0);
      return;
    }

    await showAll.click();
    await expect(visible).toHaveCount(total);
    // Keyboard and screen reader users continue at the first new card.
    await expect(cardsOf(list).nth(1).locator(".ecd-title")).toBeFocused();

    await showFewer.click();
    await expect(visible).toHaveCount(1);
  });
}

test("a link to a hidden download opens its list", async ({ page }) => {
  await gotoExpectOk(page, freshPath());
  const second = cardsOf(listOf(page, "download-videos")).nth(1);
  test.skip(!(await second.count()), "There is only one episode");
  const id = await second.getAttribute("id");
  await expect(second).toBeHidden();

  await gotoExpectOk(page, `${freshPath()}#${id}`);
  await expect(page.locator(`#${id}`)).toBeInViewport();
});
