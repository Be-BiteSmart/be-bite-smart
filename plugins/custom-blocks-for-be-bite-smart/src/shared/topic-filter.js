// The "Filter by topic" checkboxes (bitesmart_render_learning_search_topic_filter()
// in learning-search.php) affect both the search results (view.js) and the list
// (browse.js), so the matching rule lives here for both.

const TOPIC_CHECKBOX_CLASS = "learning-search-topic-checkbox";

export function isTopicCheckbox(element) {
  return element.classList.contains(TOPIC_CHECKBOX_CLASS);
}

/** @returns {Set<number>} IDs of the checked topics; empty means no filtering. */
export function getSelectedTopics() {
  const checked = document.querySelectorAll(`.${TOPIC_CHECKBOX_CLASS}:checked`);
  return new Set(Array.from(checked, (checkbox) => Number(checkbox.value)));
}

/** With nothing checked every card matches; otherwise any one checked topic is enough. */
export function matchesTopics(card, selectedTopics) {
  return selectedTopics.size === 0 || card.topics.some((id) => selectedTopics.has(id));
}
