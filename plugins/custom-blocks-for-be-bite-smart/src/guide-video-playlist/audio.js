/**
 * The playlist's "Listen" player: one <audio> element, reused for every
 * chapter, because a browser that let it play once lets it play the next one
 * by itself. It has preload="none", so choosing a chapter downloads nothing
 * until it's played. Markup: guide-video-playlist.php.
 */
export function createAudioPlayer(panel, { onEnded }) {
  const audio = panel.querySelector("audio");
  const heading = panel.querySelector(".guide-video-playlist-audio-title");
  const errorText = panel.querySelector(".guide-video-playlist-audio-error > span");

  let loadedUrl = null;
  let hasStarted = false; // the loaded chapter was played, even if now paused

  function play() {
    audio.play().catch((error) => {
      // NotAllowedError: the browser wants the visitor to press play.
      // AbortError: another chapter was chosen before this one started.
      // NotSupportedError: the file didn't load, which "error" below handles.
      if (!["NotAllowedError", "AbortError", "NotSupportedError"].includes(error?.name)) {
        console.error("Guide playlist:", error);
      }
    });
  }

  audio.addEventListener("play", () => {
    hasStarted = true;
    panel.toggleAttribute("data-started", true);
    // What phones show on the lock screen; otherwise it's the page's title.
    if ("mediaSession" in navigator) {
      navigator.mediaSession.metadata = new MediaMetadata({
        title: audio.getAttribute("aria-label"),
        artist: "Be BiteSmart",
      });
    }
  });
  audio.addEventListener("error", () => {
    errorText.hidden = false;
    console.error("Guide playlist: the audio didn't load.", loadedUrl, audio.error?.message);
  });
  audio.addEventListener("ended", onEnded);

  return {
    panel,

    /** @param {Node[]} titleNodes The chapter's title, as on its title card. */
    load(url, title, titleNodes, shouldPlay) {
      heading.replaceChildren(...titleNodes);
      audio.setAttribute("aria-label", title);

      // After a failed load, choosing the same chapter tries again.
      if (url !== loadedUrl || audio.error) {
        errorText.hidden = true;
        hasStarted = false;
        loadedUrl = url;
        audio.src = url;
      }
      if (shouldPlay) play();
    },

    pause: () => audio.pause(),
    isPlaying: () => !audio.paused,
    /** Whether changing to this file would interrupt something. */
    wouldRestart: (url) => hasStarted && url !== loadedUrl,
  };
}
