import { test, expect } from "@playwright/test";
import { gotoExpectOk } from "../helpers/page.js";

/**
 * The "Review Q&As" screen is for signed-in teammates only. Marking and
 * filtering were checked by hand, because these tests don't log in.
 */
test("signed-out visitors can't open the Q&A review screen", async ({ page }) => {
  await page.goto("/wp-admin/edit.php?post_type=qa_entry&page=bitesmart-qa-review");
  await expect(page).toHaveURL(/wp-login\.php/);
  await expect(page.locator(".bitesmart-qa-review")).toHaveCount(0);
});

test("signed-out visitors don't see the review button", async ({ page }) => {
  await gotoExpectOk(page, "/");
  await expect(page.locator("#wp-admin-bar-bitesmart-qa-review")).toHaveCount(0);
});
