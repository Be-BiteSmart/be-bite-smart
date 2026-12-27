import { expect, test } from "@playwright/test";
import AxeBuilder from "@axe-core/playwright";
import {
  A11Y_PAGE_READY_SELECTORS,
  GUIDE_CHAPTER_PATH,
  LEARNING_HUB_PATH,
} from "../helpers/paths.js";
import { gotoExpectOk, waitForA11yPageReady } from "../helpers/page.js";

/**
 * axe.spec.js scans at desktop width, where h1s are large enough to need only
 * 3:1 contrast. On phones they shrink below that cutoff and need 4.5:1.
 */
const PAGES = [
  // Not Home: axe didn't flag its h1 even with the old, failing orange.
  { path: LEARNING_HUB_PATH, label: "Learning hub" },
  { path: GUIDE_CHAPTER_PATH, label: "Guide chapter" },
  // Its title sits on cream rather than white, which leaves the least margin.
  { path: "/learning/stages/preschool/", label: "Stage: Preschool" },
];

test.describe("Heading contrast at phone width", () => {
  test.use({ viewport: { width: 390, height: 844 } });

  for (const { path, label } of PAGES) {
    test(`${label} (${path})`, async ({ page }) => {
      await gotoExpectOk(page, path);
      await page.waitForLoadState("load");
      await waitForA11yPageReady(page, path, A11Y_PAGE_READY_SELECTORS);

      const results = await new AxeBuilder({ page })
        .include("h1, h2")
        .withRules(["color-contrast"])
        .analyze();

      // Guards against a pass that never evaluated any heading.
      expect(results.passes.length + results.violations.length).toBeGreaterThan(0);
      expect(
        results.violations.flatMap((v) =>
          v.nodes.map((n) => `${n.target.join(" ")}: ${n.failureSummary}`),
        ),
      ).toEqual([]);
    });
  }
});
