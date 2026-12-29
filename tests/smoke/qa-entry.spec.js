import { test, expect } from "@playwright/test";
import { gotoExpectOk } from "../helpers/page.js";
import { AFTER_BITE_PATH } from "../helpers/paths.js";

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

test("After a Bite lists every question that has its topic", async ({ page }) => {
  const readCards = () =>
    page
      .locator(".learning-search-block .learning-search-data")
      .evaluate((el) => JSON.parse(el.textContent).map(({ id, topics }) => ({ id, topics })));

  await gotoExpectOk(page, `${AFTER_BITE_PATH}?bscachebust=${Date.now()}`);
  const listed = await readCards();
  expect(listed.length).toBeGreaterThan(0);
  await expect(page.locator(".learning-search-topic-filter")).toHaveCount(0);

  await openCards(page);
  const all = await readCards();
  const ids = (cards) => cards.map((card) => card.id).sort();
  // Found from the cards, because an administrator can rename the topic.
  const shared = listed[0].topics.filter((topic) => listed.every((card) => card.topics.includes(topic)));
  const matches = shared.map((topic) => ids(all.filter((card) => card.topics.includes(topic))));
  expect(matches).toContainEqual(ids(listed));
});

test.describe("filter by topic", () => {
  /** Opens the topic list and returns what the tests need from it. */
  async function openTopics(page) {
    await openCards(page);
    const toggle = page.getByRole("button", { name: /^Filter by topic/ });
    await expect(toggle).toHaveAttribute("aria-expanded", "false");
    await toggle.click();
    await expect(toggle).toHaveAttribute("aria-expanded", "true");

    const boxes = page.getByRole("group", { name: "Show questions about" }).getByRole("checkbox");
    expect(await boxes.count()).toBeGreaterThan(1);
    const cards = await page
      .locator(".learning-search-block .learning-search-data")
      .evaluate((el) => JSON.parse(el.textContent).map(({ id, topics }) => ({ id, topics })));
    /** How many cards have any of these topics. */
    const countWith = (...ids) => cards.filter((card) => card.topics.some((id) => ids.includes(id))).length;
    return { toggle, boxes, cards, countWith, status: page.locator(".learning-search-status") };
  }

  const listed = (page) =>
    readEveryPage(page, () =>
      page.locator(".learning-search-browse-list .qa-entry-summary").allTextContents(),
    );

  test("checked topics narrow the list to questions in any of them", async ({ page }) => {
    const { toggle, boxes, cards, countWith, status } = await openTopics(page);
    const first = Number(await boxes.nth(0).getAttribute("value"));
    const second = Number(await boxes.nth(1).getAttribute("value"));

    await boxes.nth(0).check();
    await expect(toggle).toHaveText(/\(1\)/);
    await expect(status).toHaveText(new RegExp(`^${countWith(first)} result`));
    expect(await listed(page)).toHaveLength(countWith(first));

    await boxes.nth(1).check();
    await expect(status).toHaveText(new RegExp(`^${countWith(first, second)} result`));
    expect(await listed(page)).toHaveLength(countWith(first, second));

    await page.getByRole("button", { name: "Clear topics" }).click();
    await expect(toggle).toBeFocused();
    await expect(boxes.nth(0)).not.toBeChecked();
    await expect(status).toBeEmpty();
    expect(await listed(page)).toHaveLength(cards.length);
  });

  test("checked topics narrow the search results too", async ({ page }) => {
    const { status } = await openTopics(page);
    const results = page.locator(".learning-search-results > *");
    await page.getByRole("searchbox", { name: "Search", exact: true }).fill("leash");
    await expect(results).not.toHaveCount(0);
    const all = await results.count();

    const walks = page.getByRole("checkbox", { name: /^Walks/ });
    await walks.check();
    await expect.poll(() => results.count()).toBeLessThan(all);
    await page.getByRole("searchbox", { name: "Search", exact: true }).fill("coloring");
    await expect(status).toHaveText('No matches found for "coloring" in the selected topics.');
    await expect(results).toHaveCount(0);

    // Emptying the search leaves the topic on.
    await page.getByRole("button", { name: "Clear search" }).click();
    await expect(walks).toBeChecked();
    await expect(status).toHaveText(/^\d+ results?$/);
  });

  test("a search narrows the topics to those of the questions it found", async ({ page }) => {
    const { boxes, status } = await openTopics(page);
    const search = page.getByRole("searchbox", { name: "Search", exact: true });
    const labels = () => page.locator(".learning-search-topic-option:visible").allInnerTexts();
    const before = await labels();

    await search.fill("leash");
    await expect(status).toHaveText(/result/);
    await expect.poll(async () => (await labels()).length).toBeLessThan(before.length);

    // Each number shown is how many results that topic leaves.
    for (const label of await labels()) {
      const [, name, total] = label.match(/^(.*) \((\d+)\)$/);
      const box = page.getByRole("checkbox", { name: label, exact: true });
      await box.check();
      await expect(page.locator(".learning-search-results > *"), name).toHaveCount(Number(total));
      await box.uncheck();
    }

    // A checked topic stays when a new search has none of it, so it can be unchecked.
    await boxes.first().check();
    await search.fill("zzzzqqqq");
    await expect(boxes).toHaveCount(1);
    await expect(boxes).toBeChecked();
    await boxes.uncheck();
    await expect(boxes).toBeVisible();

    await page.getByRole("button", { name: "Clear search" }).click();
    await expect.poll(labels).toEqual(before);
  });

  test("Escape closes the topic list and keeps what was checked", async ({ page }) => {
    const { toggle, boxes } = await openTopics(page);
    await boxes.nth(0).focus();
    await page.keyboard.press("Space");
    await page.keyboard.press("Escape");
    await expect(toggle).toHaveAttribute("aria-expanded", "false");
    await expect(toggle).toBeFocused();
    await expect(toggle).toHaveText(/\(1\)/);
  });
});
