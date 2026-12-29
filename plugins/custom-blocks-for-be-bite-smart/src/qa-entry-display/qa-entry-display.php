<?php
/**
 * Render callback for the "custom/qa-entry" block.
 *
 * Like custom/episode and custom/resource, this block stores only an
 * entryId attribute and pulls the rest live from the Q&A Entry post at
 * render time — see the Custom Post Types for BBS plugin's
 * includes/qa-entry-cpt.php for the post type / meta this reads from.
 *
 * Shows the question, the answer ("Dr. Dodman: ..."), then any Educational
 * Resources and Recommended Reading/Watching chapters. Every link opens in a
 * new tab, so visitors don't lose their place in the list of questions.
 *
 * Uses the shared ".custom-block-accent-card" look (light blue background, blue
 * left border, right corners rounded — see the theme's
 * css/shared-block-styles.css) instead of the standard white
 * ".custom-block-card"/".custom-block-border" treatment every other display
 * block uses — a deliberate visual match to the site's existing "Meet The
 * Characters"-style callout boxes.
 *
 * The card is a native <details>/<summary> disclosure — question always
 * visible, answer and links revealed on click — rather
 * than a custom JS toggle. Deliberate: this block's cards get injected into
 * the DOM after page load by the search block's Fuse.js results (see
 * [[be-bitesmart-search-status]] in memory), and a click-handler-based
 * toggle (like bio-card's bio-toggle.js) would need re-binding for any card
 * added that way; native <details> needs no JS at all, so it works
 * identically however the card entered the page. The chevron rotates via
 * the same transform/transition technique already used for the navbar
 * submenu toggle (see themes/twentytwentyfive-child/css/navbar.css),
 * keyed off <details>'s native [open] state instead of aria-expanded.
 */

/**
 * The Educational Resources that can be linked to right now. One whose page
 * was since deleted or unpublished is left out.
 *
 * @param int $entry_id Q&A Entry post ID.
 * @return array<int, array{url: string, label: string}>
 */
function bitesmart_qa_entry_resources( $entry_id ) {
    $rows  = get_post_meta( $entry_id, '_bitesmart_qa_educational_resources', true );
    $links = array();

    foreach ( is_array( $rows ) ? $rows : array() as $row ) {
        if ( 'url' === $row['type'] ) {
            $links[] = array(
                'url'   => $row['url'],
                'label' => $row['label'] ? $row['label'] : __( 'Learn more', 'custom-blocks' ),
            );
            continue;
        }

        $page = get_post( $row['page_id'] );
        if ( ! $page || 'page' !== $page->post_type || 'publish' !== $page->post_status ) {
            continue;
        }

        $links[] = array(
            'url'   => get_permalink( $page ) . ( $row['anchor'] ? '#' . $row['anchor'] : '' ),
            'label' => $row['label'] ? $row['label'] : get_the_title( $page ),
        );
    }

    return $links;
}

/**
 * The Guide Chapters recommended by an entry, leaving out any that aren't
 * published.
 *
 * @param int $entry_id Q&A Entry post ID.
 * @return array<int, array{url: string, label: string, number: string}> number
 *     is '' when the editor typed their own link text, and for the
 *     Introduction (stored as chapter 0).
 */
function bitesmart_qa_entry_chapters( $entry_id ) {
    $rows  = get_post_meta( $entry_id, '_bitesmart_qa_recommended_chapters', true );
    $links = array();

    foreach ( is_array( $rows ) ? $rows : array() as $row ) {
        $chapter = get_post( $row['chapter_id'] );
        if ( ! $chapter || 'guide_chapter' !== $chapter->post_type || 'publish' !== $chapter->post_status ) {
            continue;
        }

        $number  = get_post_meta( $chapter->ID, '_bitesmart_chapter_number', true );
        $links[] = array(
            'url'    => get_permalink( $chapter ),
            'label'  => $row['label'] ? $row['label'] : get_the_title( $chapter ),
            'number' => ! $row['label'] && $number ? (string) $number : '',
        );
    }

    return $links;
}

/**
 * One link that opens in a new tab, and says so to screen readers.
 *
 * @param array{url: string, label: string, number?: string} $link
 * @return string
 */
function bitesmart_render_qa_entry_link( $link ) {
    ob_start();
    ?>
    <a href="<?php echo esc_url( $link['url'] ); ?>" class="qa-entry-link" target="_blank" rel="noopener noreferrer">
        <?php
        // The number and the title are separate elements, so TranslatePress
        // reuses the title's existing translation.
        if ( ! empty( $link['number'] ) ) :
            ?>
            <span>
                <?php
                /* translators: %s: chapter number */
                echo esc_html( sprintf( __( 'Chapter %s', 'custom-blocks' ), $link['number'] ) );
                ?>
            </span> &ndash;
        <?php endif; ?>
        <span><?php echo esc_html( $link['label'] ); ?></span>
        <span class="screen-reader-text"><?php esc_html_e( '(opens in new tab)', 'custom-blocks' ); ?></span>
    </a>
    <?php
    return trim( preg_replace( '/\s+/', ' ', ob_get_clean() ) );
}

/**
 * A heading and a list of links.
 *
 * @param string $heading
 * @param array  $links
 * @param string $tag     Heading level: 'h4' under a card's question, 'h3' on the review screen.
 * @return string
 */
function bitesmart_render_qa_entry_link_list( $heading, $links, $tag = 'h4' ) {
    $items = '';
    foreach ( $links as $link ) {
        $items .= '<li>' . bitesmart_render_qa_entry_link( $link ) . '</li>';
    }
    return '<' . $tag . ' class="qa-entry-links-heading">' . esc_html( $heading ) . '</' . $tag . '><ul class="qa-entry-links">' . $items . '</ul>';
}

/**
 * Splits an answer into paragraphs, bulleted lists and numbered lists. A
 * blank line starts a new paragraph. Lines starting with "- " are bullets
 * ("•", "*" and "–" work too, since pasted text often has them), and lines
 * starting with "1. " or "1) " are numbered. Blank lines between items don't
 * break up a list. A number out of sequence starts a new list, so visitors
 * always see the number that was typed.
 *
 * @param string $answer
 * @return array<int, array{type: string, lines: string[], start: int}> type
 *     is 'paragraph', 'list' or 'numbered'. start is the first number of a
 *     numbered list, otherwise 0.
 */
function bitesmart_qa_entry_answer_blocks( $answer ) {
    $blocks      = array();
    $after_blank = false;

    foreach ( preg_split( '/\R/', trim( $answer ) ) as $line ) {
        $line = trim( $line );
        if ( '' === $line ) {
            $after_blank = true;
            continue;
        }

        $type   = 'paragraph';
        $text   = $line;
        $number = 0;
        if ( preg_match( '/^[-–•*]\s+(.+)$/u', $line, $match ) ) {
            $type = 'list';
            $text = $match[1];
        } elseif ( preg_match( '/^(\d{1,2})[.)]\s+(.+)$/u', $line, $match ) ) {
            $type   = 'numbered';
            $number = (int) $match[1];
            $text   = $match[2];
        }

        $last      = count( $blocks ) - 1;
        $continues = $last >= 0 && $blocks[ $last ]['type'] === $type;
        if ( $continues && 'paragraph' === $type ) {
            $continues = ! $after_blank;
        } elseif ( $continues && 'numbered' === $type ) {
            $continues = $blocks[ $last ]['start'] + count( $blocks[ $last ]['lines'] ) === $number;
        }

        if ( ! $continues ) {
            $blocks[] = array( 'type' => $type, 'lines' => array(), 'start' => $number );
            ++$last;
        }

        $blocks[ $last ]['lines'][] = $text;
        $after_blank                = false;
    }

    return $blocks;
}

/**
 * The answer, starting with the name of who answered it. With no answer,
 * nothing is shown, not even the name.
 *
 * @param string $answer
 * @param string $answered_by '' shows no name.
 * @return string
 */
function bitesmart_render_qa_entry_answer( $answer, $answered_by ) {
    $html = '';
    $name = '' === $answered_by ? '' : '<strong class="qa-entry-answered-by">' . esc_html( $answered_by ) . ':</strong> ';

    foreach ( bitesmart_qa_entry_answer_blocks( $answer ) as $block ) {
        if ( 'paragraph' !== $block['type'] ) {
            $tag   = 'numbered' === $block['type'] ? 'ol' : 'ul';
            $start = 'ol' === $tag && 1 !== $block['start'] ? ' start="' . (int) $block['start'] . '"' : '';
            // An answer that starts with a list gets the name on its own line.
            $html .= $name ? '<p class="qa-entry-answer custom-block-accent-text">' . trim( $name ) . "</p>\n" : '';
            $html .= '<' . $tag . $start . ' class="qa-entry-answer qa-entry-answer-list custom-block-accent-text">' . "\n";
            foreach ( $block['lines'] as $item ) {
                $html .= '<li>' . esc_html( $item ) . "</li>\n";
            }
            $html .= "</{$tag}>\n";
        } else {
            $html .= '<p class="qa-entry-answer custom-block-accent-text">' . $name . nl2br( esc_html( implode( "\n", $block['lines'] ) ) ) . "</p>\n";
        }
        $name = '';
    }

    return $html;
}

function render_qa_entry_block( $attributes ) {
    $entry_id = isset( $attributes['entryId'] ) ? (int) $attributes['entryId'] : 0;
    $post     = $entry_id ? get_post( $entry_id ) : null;

    if ( ! $post || 'qa_entry' !== $post->post_type || 'publish' !== $post->post_status ) {
        // Front end: render nothing (e.g. entry was later trashed). The
        // editor's own Placeholder/picker covers the empty state there.
        return '';
    }

    $answer      = trim( (string) get_post_meta( $entry_id, '_bitesmart_qa_answer_text', true ) );
    $answered_by = trim( (string) get_post_meta( $entry_id, '_bitesmart_qa_answered_by', true ) );
    $resources   = bitesmart_qa_entry_resources( $entry_id );
    $chapters    = bitesmart_qa_entry_chapters( $entry_id );

    ob_start();
    ?>
    <article class="wp-block-custom-qa-entry">
        <details class="qa-entry-card-container custom-block-accent-card">
            <summary class="qa-entry-summary">
                <h3 class="qa-entry-question custom-block-accent-heading"><?php echo esc_html( get_the_title( $post ) ); ?></h3>
                <svg class="qa-entry-chevron" viewBox="0 0 20 20" width="20" height="20" aria-hidden="true" focusable="false">
                    <polyline points="5 7.5 10 12.5 15 7.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"></polyline>
                </svg>
            </summary>

            <div class="qa-entry-body">
                <?php
                // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the helpers above
                echo bitesmart_render_qa_entry_answer( $answer, $answered_by );

                if ( 1 === count( $resources ) ) :
                    ?>
                    <p class="qa-entry-resource custom-block-accent-text">
                        <strong><?php esc_html_e( 'Educational Resource:', 'custom-blocks' ); ?></strong>
                        <?php echo bitesmart_render_qa_entry_link( $resources[0] ); ?>
                    </p>
                    <?php
                elseif ( $resources ) :
                    echo bitesmart_render_qa_entry_link_list( __( 'Educational Resources', 'custom-blocks' ), $resources );
                endif;

                if ( $chapters ) {
                    echo bitesmart_render_qa_entry_link_list( __( 'Recommended Reading/Watching', 'custom-blocks' ), $chapters );
                }
                // phpcs:enable
                ?>
            </div>
        </details>
    </article>
    <?php
    return ob_get_clean();
}
