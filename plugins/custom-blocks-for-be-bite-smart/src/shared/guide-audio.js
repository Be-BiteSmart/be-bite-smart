/**
 * "Listen", the audio version of a Guide video: the Watch / Listen switch and
 * the audio player. Used by the playlist and by each chapter. Markup:
 * guide-chapter-display/audio-player.php.
 */

/** Marks "watch" or "listen" as chosen in a Watch / Listen switch. */
export function setActiveMode(modeSwitch, mode) {
  modeSwitch.querySelectorAll("button").forEach((button) => {
    button.setAttribute("aria-pressed", String(button.dataset.mode === mode));
  });
}

/** Pauses Guide audio inside `container`, except `keep`. */
export function pauseGuideAudio(container = document, keep = null) {
  container.querySelectorAll(".guide-audio audio").forEach((audio) => {
    if (audio !== keep) audio.pause();
  });
}

/**
 * Controls one .guide-audio panel. Its <audio> is reused for every file,
 * because a browser that let it play once lets it play the next one by itself.
 * It has preload="none", so choosing a file downloads nothing until it's played.
 */
export function createAudioPlayer(panel, { onEnded } = {}) {
  const audio = panel.querySelector("audio");
  const errorText = panel.querySelector(".guide-audio-error > span");
  const retry = panel.querySelector(".guide-audio-retry");

  let loadedUrl = null;
  let hasStarted = false; // the loaded file was played, even if now paused

  function play() {
    audio.play().catch((error) => {
      // NotAllowedError: the browser wants the visitor to press play.
      // AbortError: another file was chosen before this one started.
      // NotSupportedError: the file didn't load, which "error" below handles.
      if (!["NotAllowedError", "AbortError", "NotSupportedError"].includes(error?.name)) {
        console.error("Guide audio:", error);
      }
    });
  }

  function showError(isShown) {
    errorText.hidden = !isShown;
    retry.hidden = !isShown;
  }

  audio.addEventListener("play", () => {
    hasStarted = true;
    panel.toggleAttribute("data-started", true);
    pauseGuideAudio(document, audio);
    // What phones show on the lock screen; otherwise it's the page's title.
    if ("mediaSession" in navigator) {
      navigator.mediaSession.metadata = new MediaMetadata({
        title: audio.getAttribute("aria-label"),
        artist: "Be BiteSmart",
      });
    }
  });
  audio.addEventListener("error", () => {
    showError(true);
    console.error("Guide audio: the file didn't load.", loadedUrl, audio.error?.message);
  });
  retry.querySelector("button").addEventListener("click", () => {
    audio.focus(); // this button is about to disappear
    showError(false);
    audio.load();
    play();
  });
  if (onEnded) audio.addEventListener("ended", onEnded);

  return {
    load(url, title, shouldPlay) {
      audio.setAttribute("aria-label", title);

      // After a failed load, choosing the same file tries again.
      if (url !== loadedUrl || audio.error) {
        showError(false);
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
