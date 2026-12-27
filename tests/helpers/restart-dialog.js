/** The "Change language?" dialog that's currently open (video-lang-restart-modal.js). */
export function restartDialog(page) {
  const modal = page.locator(".video-lang-restart-modal:not([hidden])");
  return {
    panel: modal.getByRole("dialog"),
    cancel: modal.locator(".video-lang-restart-modal__btn--cancel"),
    confirm: modal.locator(".video-lang-restart-modal__btn--confirm"),
  };
}
