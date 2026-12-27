import "./style.css";
import { registerBlockType } from "@wordpress/blocks";
import { createElement as el } from "@wordpress/element";
import { useBlockProps } from "@wordpress/block-editor";
import ServerSideRender from "@wordpress/server-side-render";

// No attributes or Guide picker, same as custom/guide-single: the site has
// one Guide, and everything shown comes from its chapters at render time.
function GuideVideoPlaylistEdit() {
  return el(
    "div",
    useBlockProps(),
    el(ServerSideRender, { block: "custom/guide-video-playlist", attributes: {} }),
  );
}

registerBlockType("custom/guide-video-playlist", {
  edit: GuideVideoPlaylistEdit,
  save: () => null, // dynamic: see render_guide_video_playlist_block() in guide-video-playlist.php
});
