<?php
/**
 * Render callback for "custom/guide-video-playlist": one Vimeo player plus a
 * list of every Guide chapter's video. Replaces a hand-built YouTube playlist
 * on the Guide page; Vimeo's own showcase embed loads the whole Vimeo site in
 * the page and can't pair English and Spanish versions.
 *
 * Everything is read from the chapters at render time, so a video added or
 * changed on a chapter shows up here with nothing to update on the page.
 * The player starts as a title card (video-title-card.php). Playback, language
 * switching and moving to the next video are in view.js.
 */

/**
 * Every chapter video in playing order. A chapter split into two parts adds
 * two entries; one without a video adds none.
 *
 * @param int $guide_id
 * @return array<int, array{chapter: WP_Post, part_index: int, part_total: int, number: string, title: string, ids: array<string, string>, seconds: array<string, int>}>
 */
function bitesmart_get_guide_playlist_videos( $guide_id ) {
    $videos = array();

    foreach ( bitesmart_get_guide_chapters_with_sections( $guide_id ) as $entry ) {
        // The chapter list is cached, so a chapter may be gone by now.
        $chapter = get_post( $entry['chapter_id'] );
        if ( ! $chapter || 'publish' !== $chapter->post_status ) {
            continue;
        }

        $parts = bitesmart_guide_chapter_video_parts( $chapter->ID );
        foreach ( $parts as $index => $part ) {
            $part_label = bitesmart_guide_video_part_label( $index, count( $parts ) );

            $videos[] = array(
                'chapter'    => $chapter,
                'part_index' => $index,
                'part_total' => count( $parts ),
                'number'     => (string) get_post_meta( $chapter->ID, '_bitesmart_chapter_number', true ),
                'title'      => get_the_title( $chapter ) . ( $part_label ? " ($part_label)" : '' ),
                'ids'        => $part['ids'],
                'seconds'    => $part['seconds'],
            );
        }
    }

    return $videos;
}

/**
 * @return string HTML, or '' if there is no published Guide or no videos yet.
 */
function render_guide_video_playlist_block() {
    $guide = bitesmart_get_the_main_guide();
    if ( ! $guide || 'publish' !== $guide->post_status ) {
        return '';
    }

    $videos = bitesmart_get_guide_playlist_videos( $guide->ID );
    if ( ! $videos ) {
        return '';
    }

    $langs     = bitesmart_guide_video_langs( $videos );
    $site_lang = bitesmart_site_lang_code();
    $lang      = in_array( $site_lang, $langs, true ) ? $site_lang : $langs[0];
    $first     = $videos[0];

    if ( count( $langs ) > 1 ) {
        bitesmart_needs_lang_restart_templates();
        bitesmart_needs_lang_change_status_template();
    }

    $wrapper_attributes = get_block_wrapper_attributes( array(
        'class'     => 'guide-video-playlist',
        'data-lang' => $lang,
    ) );

    ob_start();
    ?>
    <div <?php echo $wrapper_attributes; // phpcs:ignore ?>>
        <?php if ( count( $langs ) > 1 ) : ?>
            <div class="guide-video-playlist-lang-row" role="group" aria-label="<?php esc_attr_e( 'Video language', 'custom-blocks' ); ?>">
                <span class="guide-video-playlist-lang-label"><?php esc_html_e( 'Video language:', 'custom-blocks' ); ?></span>
                <?php echo bitesmart_render_lang_picker_html( $langs, $lang ); // phpcs:ignore ?>
                <p class="lang-change-status lang-change-status--inline" role="status" aria-live="polite"></p>
            </div>
        <?php endif; ?>

        <div class="guide-video-playlist-layout">
            <div class="guide-video-playlist-main">
                <div class="guide-video-playlist-frame">
                    <?php echo bitesmart_render_guide_video_title_card( $first['chapter'], $first['part_index'], $first['part_total'], $first['ids'], bitesmart_guide_video_shown_lang( $first['ids'], $lang ) ); // phpcs:ignore ?>
                </div>
                <p class="guide-video-playlist-now" aria-live="polite" aria-atomic="true">
                    <span class="guide-video-playlist-now-label"><?php esc_html_e( 'Now playing:', 'custom-blocks' ); ?></span>
                    <span class="guide-video-playlist-now-title"><?php echo esc_html( $first['title'] ); ?></span>
                </p>
            </div>

            <?php // role="list": Safari drops list semantics when list-style is none. ?>
            <ol class="guide-video-playlist-list" role="list" aria-label="<?php esc_attr_e( 'Videos in this series', 'custom-blocks' ); ?>">
                <?php foreach ( $videos as $index => $video ) : ?>
                    <li>
                        <button
                            type="button"
                            class="guide-video-playlist-item"
                            data-videos="<?php echo esc_attr( wp_json_encode( $video['ids'] ) ); ?>"
                            <?php echo 0 === $index ? 'aria-current="true"' : ''; ?>
                        >
                            <?php // "0" (the Introduction) is left out, same as the chapter list. ?>
                            <span class="guide-video-playlist-item-number"><?php echo $video['number'] ? esc_html( $video['number'] ) : ''; ?></span>
                            <span class="guide-video-playlist-item-title"><?php echo esc_html( $video['title'] ); ?></span>
                            <?php if ( $video['seconds'] ) : ?>
                                <span class="guide-video-playlist-item-duration"><?php echo bitesmart_render_video_lengths( $video['seconds'], bitesmart_guide_video_shown_lang( $video['ids'], $lang ) ); // phpcs:ignore ?></span>
                            <?php endif; ?>
                        </button>
                    </li>
                <?php endforeach; ?>
            </ol>
        </div>
    </div>
    <?php
    return ob_get_clean();
}
