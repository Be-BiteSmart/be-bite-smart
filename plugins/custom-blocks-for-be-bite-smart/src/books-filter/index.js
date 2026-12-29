import "./style.css";
import { registerBlockType } from "@wordpress/blocks";
import { createElement as el } from "@wordpress/element";
import { useBlockProps, InnerBlocks } from "@wordpress/block-editor";
import { Notice } from "@wordpress/components";
import { __ } from "@wordpress/i18n";

registerBlockType("custom/books-filter", {
  edit: () =>
    el(
      "div",
      useBlockProps(),
      el(
        Notice,
        { status: "info", isDismissible: false },
        __(
          "Visitors see the filter by age here. Everything below is what they see before filtering. A book's ages are set on the book itself.",
          "custom-blocks",
        ),
      ),
      el(InnerBlocks),
    ),

  // The form around this is added by render_books_filter_block() in books-filter.php.
  save: () => el(InnerBlocks.Content),
});
