import { test, expect } from "@playwright/test";
import { gotoExpectOk } from "../helpers/page.js";

/**
 * Q&A cards on the page that lists every stage. Episode cards share the same
 * markup, but only they have a "Watch" button (.qa-entry-guide-link). They are
 * left out of these lists for now (BITESMART_STAGE_CARD_POST_TYPES).
 */
const ALL_RESOURCES_PATH = "/learning/stages/all-resources/";

async function openCards(page) {
  // Skips the page cache, which can hold HTML from before a deploy.
  await gotoExpectOk(page, `${ALL_RESOURCES_PATH}?bscachebust=${Date.now()}`);
  const cards = page.locator(".learning-search-browse-list article.wp-block-custom-qa-entry");
  const button = page.locator(".qa-entry-guide-link");
  return { questions: cards.filter({ hasNot: button }), episodes: cards.filter({ has: button }) };
}

/**
 * Runs read() on every page of the list, which shows 10 at a time, and returns
 * all the results together.
 */
async function readEveryPage(page, read) {
  const status = page.locator(".learning-search-pagination .learning-search-page-status");
  // The script swaps the "Next" link for a button once it has loaded.
  const next = page.locator("button.learning-search-next");
  const results = await read();

  if ((await status.count()) === 0) return results;
  const pages = Number((await status.innerText()).match(/\d+/g).at(-1));
  for (let number = 2; number <= pages; number++) {
    const before = await status.innerText();
    await next.click();
    await expect(status).not.toHaveText(before);
    results.push(...(await read()));
  }
  return results;
}

test("Q&A links open in a new tab and say so", async ({ page }) => {
  const { questions } = await openCards(page);
  await expect(questions).not.toHaveCount(0);

  const links = await readEveryPage(page, () =>
    questions.locator(".qa-entry-body a").evaluateAll((els) =>
      els.map((a) => ({ target: a.target, rel: a.rel, text: a.textContent })),
    ),
  );

  expect(links.length).toBeGreaterThan(0);
  for (const link of links) {
    expect(link.target).toBe("_blank");
    expect(link.rel).toContain("noopener");
    expect(link.text).toContain("(opens in new tab)");
  }
});

test("answer lines starting with a dash or number show as a list", async ({ page }) => {
  const { questions } = await openCards(page);
  const lines = await readEveryPage(page, () =>
    questions
      .locator("p.qa-entry-answer, .qa-entry-answer-list > li")
      .evaluateAll((els) =>
        els.flatMap((el) => el.textContent.split("\n").map((text) => ({ text, inList: el.matches("li") }))),
      ),
  );
  expect(lines.some((line) => line.inList)).toBe(true);

  // No typed dash, bullet or number is left over, in a list or a paragraph.
  expect(lines.filter((line) => /^\s*([-–•*]|\d{1,2}[.)])\s/.test(line.text))).toEqual([]);
});

test("only Q&A entries are listed and searched", async ({ page }) => {
  const { questions, episodes } = await openCards(page);
  await expect(questions).not.toHaveCount(0);
  await expect(episodes).toHaveCount(0);

  const types = await page
    .locator(".learning-search-data")
    .evaluateAll((els) => els.flatMap((el) => JSON.parse(el.textContent).map((card) => card.type)));
  expect([...new Set(types)]).toEqual(["qa_entry"]);
});

test("the type filter never hides Q&A entries, which have no type", async ({ page }) => {
  const { questions } = await openCards(page);
  const before = await questions.count();
  expect(before).toBeGreaterThan(0);

  // The filter only shows when a page has two or more types, so add its Video
  // checkbox here if the current content doesn't bring it up.
  await page.evaluate(() => {
    if (document.querySelector('.learning-search-type-checkbox[data-type="video"]')) return;
    document.querySelector(".learning-search-box").insertAdjacentHTML(
      "beforebegin",
      '<label><input type="checkbox" class="learning-search-type-checkbox" data-type="video" checked> Video</label>',
    );
  });
  // Clicks the label, because the checkbox itself is covered by it.
  await page.locator('label:has(.learning-search-type-checkbox[data-type="video"])').click();

  await expect(page.locator('.learning-search-type-checkbox[data-type="video"]')).not.toBeChecked();
  await expect(questions).toHaveCount(before);
});

test("Q&A links to a section of a page point to a section that exists", async ({ page }) => {
  const { questions } = await openCards(page);
  const found = await readEveryPage(page, () =>
    questions
      .locator('.qa-entry-body a[href*="#"]')
      .evaluateAll((els) => els.map((a) => a.pathname + a.hash)),
  );
  const urls = [...new Set(found)];
  test.skip(urls.length === 0, "no Q&A entry links to a section right now");

  for (const url of urls) {
    const [path, id] = url.split("#");
    await gotoExpectOk(page, path);
    await expect(page.locator(`[id="${decodeURIComponent(id)}"]`), url).not.toHaveCount(0);
  }
});

test("the list of a page's sections is for logged-in editors only", async ({ request }) => {
  const response = await request.get("/wp-json/bitesmart/v1/page-sections/1");
  expect(response.status()).toBe(401);
});
