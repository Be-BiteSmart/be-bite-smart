<?php
/**
 * The title card shown in place of a Guide chapter's video until someone plays
 * it: "Chapter 9 / What Young Children Can and Cannot Do", like the plain title
 * card each video opens with. Vimeo's player is about half of what a Guide page
 * downloads, so nothing is requested from Vimeo before then.
 *
 * Used by the chapter row and custom/guide-video-playlist. Styles and script:
 * shared/video-title-card.css and .js.
 */

/**
 * A chapter's English title. On that chapter's own Spanish page, TranslatePress
 * puts a <trp-post-container> tag around get_the_title(), and the title then no
 * longer matches its translation.
 *
 * @param WP_Post $chapter
 * @return string Escaped HTML.
 */
function bitesmart_guide_chapter_title( $chapter ) {
    return esc_html( wp_strip_all_tags( get_the_title( $chapter ) ) );
}

/**
 * A chapter title in one language, read from TranslatePress.
 *
 * Reads only translations that already exist, in one query for all chapters.
 * TranslatePress's own trp_translate() would also ask its machine translator
 * for missing ones, while a visitor waits for the page.
 *
 * @param WP_Post $chapter
 * @param string  $lang Short language code.
 * @return string Escaped HTML, or '' if there is no translation.
 */
function bitesmart_guide_chapter_translated_title( $chapter, $lang ) {
    static $by_lang = array();

    if ( ! isset( $by_lang[ $lang ] ) ) {
        $by_lang[ $lang ] = array();

        $locale = bitesmart_trp_locale( $lang );

        if ( $locale ) {
            $chapters = get_posts( array( 'post_type' => 'guide_chapter', 'numberposts' => -1 ) );
            // Escaped, because TranslatePress stores the text as it is in the page.
            $titles = array_map( 'bitesmart_guide_chapter_title', $chapters );
            $found = TRP_Translate_Press::get_trp_instance()->get_component( 'query' )->get_existing_translations( $titles, $locale );

            foreach ( (array) $found as $original => $row ) {
                $by_lang[ $lang ][ $original ] = $row->translated;
            }
        }
    }

    return esc_html( $by_lang[ $lang ][ bitesmart_guide_chapter_title( $chapter ) ] ?? '' );
}

/**
 * The card's text in every language the video has, with one showing. It follows
 * the video's language, not the page's, so TranslatePress is told to leave it
 * alone. (It misses data-no-translation without ="" when a line break follows.)
 * A title with no translation yet stays in English.
 *
 * @param WP_Post  $chapter
 * @param int      $part_index From 0.
 * @param int      $part_total How many videos the chapter has.
 * @param string[] $langs      Lang codes.
 * @param string   $shown_lang One of $langs.
 * @return string HTML.
 */
function bitesmart_render_guide_title_card_text( $chapter, $part_index, $part_total, array $langs, $shown_lang ) {
    // Fixed words, matching the ones on the videos' own title cards.
    $words = array(
        'en' => array( 'chapter' => 'Chapter', 'part' => 'Part' ),
        'es' => array( 'chapter' => 'Capítulo', 'part' => 'Parte' ),
    );

    $number = get_post_meta( $chapter->ID, '_bitesmart_chapter_number', true );

    ob_start();
    ?>
    <?php foreach ( $langs as $lang ) : ?>
        <?php
        $word       = $words[ $lang ] ?? $words['en'];
        $translated = 'en' === $lang ? '' : bitesmart_guide_chapter_translated_title( $chapter, $lang );
        $labels     = array();
        if ( $number ) { // "0" is the Introduction, which has no number.
            $labels[] = $word['chapter'] . ' ' . $number;
        }
        if ( $part_total > 1 ) {
            $labels[] = $word['part'] . ' ' . ( $part_index + 1 );
        }
        ?>
        <span
            class="guide-video-card-text"
            data-card-lang="<?php echo esc_attr( $lang ); ?>"
            data-no-translation=""
            <?php echo $lang === $shown_lang ? '' : 'hidden'; ?>
        >
            <?php if ( $labels ) : ?>
                <span class="guide-video-card-label" lang="<?php echo esc_attr( isset( $words[ $lang ] ) ? $lang : 'en' ); ?>"><?php echo esc_html( implode( ', ', $labels ) ); ?></span>
            <?php endif; ?>
            <span class="guide-video-card-title" lang="<?php echo esc_attr( $translated ? $lang : 'en' ); ?>"><?php echo $translated ? $translated : bitesmart_guide_chapter_title( $chapter ); // phpcs:ignore -- both are escaped ?></span>
        </span>
    <?php endforeach; ?>
    <?php
    return ob_get_clean();
}

/**
 * @param WP_Post               $chapter
 * @param int                   $part_index From 0.
 * @param int                   $part_total How many videos the chapter has.
 * @param array<string, string> $ids        Lang code => Vimeo ID.
 * @param string                $shown_lang One of the codes in $ids.
 * @return string HTML.
 */
function bitesmart_render_guide_video_title_card( $chapter, $part_index, $part_total, array $ids, $shown_lang ) {
    ob_start();
    ?>
    <button type="button" class="guide-video-card">
        <?php echo bitesmart_render_guide_title_card_text( $chapter, $part_index, $part_total, array_keys( $ids ), $shown_lang ); // phpcs:ignore ?>
        <?php // Same look and "Play (EN)" wording as the episodes' play button. ?>
        <span class="play-button">
            <span class="play-button-icon" aria-hidden="true"></span>
            <?php foreach ( array_keys( $ids ) as $lang ) : ?>
                <span class="play-button-label" data-card-lang="<?php echo esc_attr( $lang ); ?>"<?php echo $lang === $shown_lang ? '' : ' hidden'; ?>><?php echo esc_html( bitesmart_play_button_label( $lang, count( $ids ) > 1 ) ); ?></span>
            <?php endforeach; ?>
        </span>
    </button>
    <?php
    return ob_get_clean();
}
