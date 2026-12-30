<?php
/**
 * Render callback for "custom/guide-downloads", on the Downloads page: every
 * Guide chapter as a video or audio file, in English or Spanish. Two switches
 * choose which, so each chapter needs one button instead of four, and only the
 * first chapter shows until the visitor asks for the rest (view.js).
 *
 * Chapters come from the video playlist's list and files from download-files.php,
 * so there is nothing to update here when a chapter changes.
 */

/**
 * @param int $guide_id
 * @return array<int, array{number: string, title: string, files: array<string, array<string, array{url: string, bytes: int}>>}>
 *         Files by format ('video', 'audio'), then language. Bytes is 0 if unknown.
 */
function bitesmart_get_guide_download_items( $guide_id ) {
    $items = array();

    foreach ( bitesmart_get_guide_playlist_videos( $guide_id ) as $video ) {
        $sizes = bitesmart_guide_chapter_download_bytes( $video['chapter']->ID );
        $files = array();

        foreach ( $video['audio'] as $lang => $audio_url ) {
            foreach ( bitesmart_guide_download_urls( $audio_url ) as $format => $url ) {
                $bytes = (int) ( $sizes[ $url ] ?? 0 );
                if ( $bytes || 'audio' === $format ) {
                    $files[ $format ][ $lang ] = array( 'url' => $url, 'bytes' => $bytes );
                }
            }
        }

        if ( $files ) {
            $items[] = array(
                'number' => $video['number'],
                'title'  => $video['title'],
                'files'  => $files,
            );
        }
    }

    return $items;
}

/**
 * One file's button and size. Hidden through this wrapper, because the theme's
 * button styles would show a hidden button.
 *
 * @param string $row_id The row's ids start with this: "-chapter", "-title".
 * @param string $format 'video' or 'audio'.
 * @param string $lang   Short language code.
 * @param array  $file   url and bytes.
 * @param bool   $shown
 * @return string HTML.
 */
function bitesmart_render_guide_download_file( $row_id, $format, $lang, array $file, $shown ) {
    $id = "$row_id-$format-$lang";
    /* translators: %s: language code, such as EN */
    $label = 'video' === $format ? __( 'Download video (%s)', 'custom-blocks' ) : __( 'Download audio (%s)', 'custom-blocks' );

    ob_start();
    ?>
    <div class="guide-downloads-file" data-format="<?php echo esc_attr( $format ); ?>" data-lang="<?php echo esc_attr( $lang ); ?>"<?php echo $shown ? '' : ' hidden'; ?>>
        <?php if ( $file['bytes'] ) : ?>
            <span class="guide-downloads-size" id="<?php echo esc_attr( "$id-size" ); ?>" data-no-translation=""><?php echo esc_html( size_format( $file['bytes'], $file['bytes'] < 10 * MB_IN_BYTES ? 1 : 0 ) ); ?></span>
        <?php endif; ?>
        <?php // Read out as "Download video (EN), Chapter 2, <title>, 34 MB". Ids that aren't there are skipped. ?>
        <a
            class="block-toggle-btn"
            id="<?php echo esc_attr( $id ); ?>"
            href="<?php echo esc_url( $file['url'] ); ?>"
            download
            data-lang="<?php echo esc_attr( $lang ); ?>"
            data-format="<?php echo esc_attr( $format ); ?>"
            aria-labelledby="<?php echo esc_attr( "$id $row_id-chapter $row_id-title" . ( $file['bytes'] ? " $id-size" : '' ) ); ?>"
        ><?php echo esc_html( sprintf( $label, strtoupper( $lang ) ) ); ?></a>
    </div>
    <?php
    return ob_get_clean();
}

/**
 * @return string HTML, or '' if there is nothing to download yet.
 */
function render_guide_downloads_block() {
    $guide = bitesmart_get_the_main_guide();
    if ( ! $guide || 'publish' !== $guide->post_status ) {
        return '';
    }

    $items = bitesmart_get_guide_download_items( $guide->ID );
    if ( ! $items ) {
        return '';
    }

    $by_format = array_merge_recursive( ...array_column( $items, 'files' ) );
    $formats   = array_values( array_intersect( array( 'video', 'audio' ), array_keys( $by_format ) ) );
    $langs     = array_keys( array_merge( ...array_values( $by_format ) ) );
    $format    = $formats[0];
    $site_lang = bitesmart_site_lang_code();
    $lang      = isset( $by_format[ $format ][ $site_lang ] ) ? $site_lang : array_key_first( $by_format[ $format ] );

    if ( count( $formats ) > 1 ) {
        $heading = __( 'Video or Audio Version', 'custom-blocks' );
    } else {
        $heading = 'video' === $format ? __( 'Video Version', 'custom-blocks' ) : __( 'Audio Version', 'custom-blocks' );
    }

    $wrapper_attributes = get_block_wrapper_attributes( array(
        'class'       => 'guide-downloads',
        'data-format' => $format,
        'data-lang'   => $lang,
    ) );
    $shown_count = 0;

    ob_start();
    ?>
    <div <?php echo $wrapper_attributes; // phpcs:ignore ?>>
        <div class="guide-downloads-header">
            <div class="ecd-header">
                <span class="capitalized-and-colored"><?php esc_html_e( 'By Chapter', 'custom-blocks' ); ?></span>
                <h3 class="ecd-title"><?php echo esc_html( $heading ); ?></h3>
            </div>
            <?php if ( count( $formats ) > 1 ) : ?>
                <div class="guide-mode" role="group" aria-label="<?php esc_attr_e( 'Video or audio', 'custom-blocks' ); ?>">
                    <button type="button" data-mode="video" aria-pressed="true"><?php esc_html_e( 'Video', 'custom-blocks' ); ?></button>
                    <button type="button" data-mode="audio" aria-pressed="false"><?php esc_html_e( 'Audio', 'custom-blocks' ); ?></button>
                </div>
            <?php endif; ?>
            <?php if ( count( $langs ) > 1 ) : ?>
                <div class="guide-downloads-lang" role="group" aria-label="<?php esc_attr_e( 'Language', 'custom-blocks' ); ?>">
                    <span class="guide-downloads-lang-label"><?php esc_html_e( 'Language', 'custom-blocks' ); ?>:</span>
                    <?php echo bitesmart_render_lang_picker_html( $langs, $lang ); // phpcs:ignore ?>
                </div>
            <?php endif; ?>
        </div>

        <?php // role="list": Safari drops list semantics when list-style is none. ?>
        <ul class="guide-downloads-list" role="list">
            <?php foreach ( $items as $index => $item ) : ?>
                <?php
                $row_id       = "guide-download-$index";
                $is_available = isset( $item['files'][ $format ][ $lang ] );
                $is_shown     = $is_available && 0 === $shown_count;
                $shown_count += (int) $is_available;
                ?>
                <li<?php echo $is_shown ? '' : ' hidden'; ?>>
                    <?php // Same look as the episode downloads (shared/download-card). "0" is the Introduction, which has no number. ?>
                    <div class="bright-chip" aria-hidden="true">
                        <?php if ( $item['number'] ) : ?>
                            <?php echo esc_html( $item['number'] ); ?>
                        <?php else : ?>
                            <svg width="16" height="16" viewBox="0 0 16 16" fill="currentColor"><path d="M4 2l10 6-10 6z"/></svg>
                        <?php endif; ?>
                    </div>
                    <div class="ecd-header">
                        <span class="capitalized-and-colored">
                            <?php if ( $item['number'] ) : ?>
                                <span id="<?php echo esc_attr( "$row_id-chapter" ); ?>"><?php echo esc_html( sprintf( __( 'Chapter %s', 'custom-blocks' ), $item['number'] ) ); ?></span> ·
                            <?php endif; ?>
                            <?php foreach ( $formats as $type ) : ?>
                                <span class="guide-downloads-type" data-format="<?php echo esc_attr( $type ); ?>"<?php echo $type === $format ? '' : ' hidden'; ?>><?php 'video' === $type ? esc_html_e( 'Video', 'custom-blocks' ) : esc_html_e( 'Audio', 'custom-blocks' ); ?></span>
                            <?php endforeach; ?>
                        </span>
                        <h4 class="ecd-title" id="<?php echo esc_attr( "$row_id-title" ); ?>"><?php echo esc_html( $item['title'] ); ?></h4>
                    </div>
                    <?php
                    foreach ( $item['files'] as $file_format => $by_lang ) {
                        foreach ( $by_lang as $file_lang => $file ) {
                            echo bitesmart_render_guide_download_file( $row_id, $file_format, $file_lang, $file, $file_format === $format && $file_lang === $lang ); // phpcs:ignore
                        }
                    }
                    ?>
                </li>
            <?php endforeach; ?>
        </ul>

        <div class="guide-downloads-more"<?php echo $shown_count > 1 ? '' : ' hidden'; ?>>
            <button type="button" class="block-toggle-btn is-style-outline">
                <span><?php esc_html_e( 'Show all chapters', 'custom-blocks' ); ?></span>
                <span hidden><?php esc_html_e( 'Show fewer chapters', 'custom-blocks' ); ?></span>
            </button>
        </div>
    </div>
    <?php
    return ob_get_clean();
}
