<?php
/**
 * The Watch / Listen switch and the audio player that "Listen" shows in place
 * of a Guide video. Used by the chapter row and custom/guide-video-playlist.
 * Styles and script: shared/guide-audio.css and .js.
 */

/**
 * @return string HTML.
 */
function bitesmart_render_guide_mode_switch() {
    ob_start();
    ?>
    <div class="guide-mode" role="group" aria-label="<?php esc_attr_e( 'Watch or listen', 'custom-blocks' ); ?>">
        <button type="button" data-mode="watch" aria-pressed="true"><?php esc_html_e( 'Watch', 'custom-blocks' ); ?></button>
        <button type="button" data-mode="listen" aria-pressed="false"><?php esc_html_e( 'Listen', 'custom-blocks' ); ?></button>
    </div>
    <?php
    return ob_get_clean();
}

/**
 * Hidden until "Listen" is chosen. The script gives it a file then, so the
 * page itself never asks for one.
 *
 * @param string                $title_html Escaped HTML. The playlist leaves it
 *                                          out: its title changes per chapter.
 * @param array<string, string> $audio      Lang code => MP3 link. Same.
 * @return string HTML.
 */
function bitesmart_render_guide_audio_panel( $title_html = '', array $audio = array() ) {
    ob_start();
    ?>
    <div class="guide-audio"<?php echo $audio ? ' data-audio="' . esc_attr( wp_json_encode( $audio ) ) . '"' : ''; ?> hidden>
        <p class="guide-audio-title"><?php echo $title_html; // phpcs:ignore ?></p>
        <audio controls preload="none"></audio>
        <p class="guide-audio-error" role="alert"><span hidden><?php esc_html_e( 'This audio didn’t load.', 'custom-blocks' ); ?></span></p>
        <?php // Hidden through a wrapper: the theme's button styles would show a hidden button. ?>
        <div class="guide-audio-retry" hidden>
            <button type="button" class="block-toggle-btn is-style-outline"><?php esc_html_e( 'Try again', 'custom-blocks' ); ?></button>
        </div>
    </div>
    <?php
    return ob_get_clean();
}
