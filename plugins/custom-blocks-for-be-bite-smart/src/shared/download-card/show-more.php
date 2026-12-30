<?php
/**
 * On the Downloads page, each list of download cards shows its first card and a
 * "Show all…" button for the rest, so the page stays short. A list with one card
 * is left as it is, and gets the button once a second card is added.
 *
 * Coloring books use this directly (coloring-books-list.php). Episodes and
 * articles are cards placed in a Group on the page, found by the Group's anchor.
 * The Guide's chapters have their own version (guide-downloads.php).
 */

/**
 * @param string $html       Holds the cards, in one element.
 * @param string $show_all   Button text, such as "Show all episodes".
 * @param string $show_fewer Button text once open.
 * @return string HTML.
 */
function bitesmart_collapse_download_cards( $html, $show_all, $show_fewer ) {
    $tags  = new WP_HTML_Tag_Processor( $html );
    $count = 0;
    while ( $tags->next_tag( array( 'class_name' => 'download-card-block' ) ) ) {
        if ( ++$count > 1 ) {
            $tags->set_attribute( 'hidden', true );
        }
    }
    $end = strrpos( $html, '</div>' );
    if ( $count < 2 || false === $end ) {
        return $html;
    }

    $asset = include __DIR__ . '/../../../build/download-card-show-more.asset.php';
    wp_enqueue_script( 'download-card-show-more', plugins_url( 'build/download-card-show-more.js', dirname( __DIR__, 2 ) ), array(), $asset['version'], true );

    ob_start();
    ?>
    <div class="download-card-more">
        <button type="button" class="block-toggle-btn is-style-outline">
            <span><?php echo esc_html( $show_all ); ?></span>
            <span hidden><?php echo esc_html( $show_fewer ); ?></span>
        </button>
    </div>
    <?php
    $html = $tags->get_updated_html();
    return substr_replace( $html, ob_get_clean(), strrpos( $html, '</div>' ), 0 );
}

add_filter( 'render_block_core/group', function ( $html, $block ) {
    if ( ! str_contains( $block['attrs']['className'] ?? '', 'download-card-group' ) ) {
        return $html;
    }

    $tags = new WP_HTML_Tag_Processor( $html );
    switch ( $tags->next_tag() ? $tags->get_attribute( 'id' ) : '' ) {
        case 'download-videos':
            return bitesmart_collapse_download_cards( $html, __( 'Show all episodes', 'custom-blocks' ), __( 'Show fewer episodes', 'custom-blocks' ) );
        case 'articles':
            return bitesmart_collapse_download_cards( $html, __( 'Show all articles', 'custom-blocks' ), __( 'Show fewer articles', 'custom-blocks' ) );
    }
    return $html;
}, 10, 2 );
