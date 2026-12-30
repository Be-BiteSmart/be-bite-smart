import "./style.css";
import { registerBlockType } from "@wordpress/blocks";
import { createElement as el } from "@wordpress/element";
import { useBlockProps } from "@wordpress/block-editor";
import ServerSideRender from "@wordpress/server-side-render";

// No attributes: everything shown comes from the Guide's chapters.
function GuideDownloadsEdit() {
  return el(
    "div",
    useBlockProps(),
    el(ServerSideRender, { block: "custom/guide-downloads", attributes: {} }),
  );
}

registerBlockType("custom/guide-downloads", {
  edit: GuideDownloadsEdit,
  save: () => null, // dynamic: see render_guide_downloads_block() in guide-downloads.php
});
