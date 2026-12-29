<?php
/**
 * One question on the "Review Q&As" screen (qa-review.php): the answer as
 * visitors see it, boxes for the Spanish (spanish.php), the three checks, a note
 * box and the history.
 */

/**
 * The Spanish version of the page that lists every question.
 *
 * @param string $locale
 * @return string '' if there is no such page.
 */
function bitesmart_qa_review_spanish_url( $locale ) {
    $page = get_page_by_path( 'learning/stages/all-resources' );
    return $page ? bitesmart_trp_url( get_permalink( $page ), $locale ) : '';
}

/**
 * @param string $key   Check key.
 * @param string $name  Check name.
 * @param array  $check From bitesmart_qa_review_state().
 * @param string $answer The answer now.
 */
function bitesmart_render_qa_review_check( $key, $name, $check, $answer ) {
    $options = array(
        BITESMART_QA_NEEDS_REVIEW => __( 'Needs review', 'custom-blocks' ),
        BITESMART_QA_REVIEWED     => __( 'Reviewed', 'custom-blocks' ),
    );
    ?>
    <fieldset class="qa-review-check">
        <legend><?php echo esc_html( $name ); ?></legend>
        <input type="hidden" name="review_before[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $check['status'] ); ?>">
        <?php foreach ( $options as $value => $label ) : ?>
            <label>
                <input type="radio" name="review_status[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $value ); ?>" <?php checked( $check['status'], $value ); ?>>
                <?php echo esc_html( $label ); ?>
            </label>
        <?php endforeach; ?>

        <?php if ( $check['review'] ) : ?>
            <p class="qa-review-byline">
                <?php
                /* translators: %s: name and date */
                echo esc_html( sprintf( __( 'Set by %s', 'custom-blocks' ), bitesmart_qa_review_byline( $check['review'] ) ) );
                ?>
            </p>
        <?php endif; ?>

        <?php if ( $check['changed'] ) : ?>
            <div class="qa-review-changed">
                <p><strong><?php esc_html_e( 'The answer has changed since this was reviewed.', 'custom-blocks' ); ?></strong></p>
                <details>
                    <summary>
                        <?php esc_html_e( 'Show what changed', 'custom-blocks' ); ?>
                        <span class="screen-reader-text"><?php echo esc_html( "($name)" ); ?></span>
                    </summary>
                    <?php
                    // Escapes both versions itself.
                    echo wp_text_diff( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                        (string) get_post_meta( $check['review']->ID, '_bitesmart_qa_review_answer', true ),
                        $answer,
                        array(
                            'title_left'  => __( 'When it was reviewed', 'custom-blocks' ),
                            'title_right' => __( 'Now', 'custom-blocks' ),
                        )
                    );
                    ?>
                </details>
                <label>
                    <input type="checkbox" name="review_confirm[<?php echo esc_attr( $key ); ?>]" value="1">
                    <?php esc_html_e( "I've read the new answer and it's still fine", 'custom-blocks' ); ?>
                </label>
            </div>
        <?php endif; ?>
    </fieldset>
    <?php
}

/** @param WP_Post[] $reviews Oldest first. */
function bitesmart_render_qa_review_history( $reviews ) {
    ?>
    <h2><?php esc_html_e( 'Notes and history', 'custom-blocks' ); ?></h2>
    <?php if ( ! $reviews ) : ?>
        <p><?php esc_html_e( 'Nothing yet.', 'custom-blocks' ); ?></p>
        <?php
        return;
    endif;
    ?>
    <ol class="qa-review-history" reversed>
        <?php foreach ( array_reverse( $reviews ) as $review ) : ?>
            <li>
                <strong><?php echo esc_html( bitesmart_qa_review_byline( $review ) ); ?></strong>
                <?php foreach ( bitesmart_qa_review_marks( $review->ID ) as $check => $status ) : ?>
                    <p>
                        <?php echo esc_html( bitesmart_qa_review_checks()[ $check ] ); ?>:
                        <?php echo bitesmart_qa_review_status_badge( $status ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the function ?>
                    </p>
                <?php endforeach; ?>
                <?php if ( get_post_meta( $review->ID, '_bitesmart_qa_review_spanish_edited', true ) ) : ?>
                    <p><?php esc_html_e( 'Edited the Spanish translation', 'custom-blocks' ); ?></p>
                <?php endif; ?>
                <?php if ( '' !== $review->post_content ) : ?>
                    <p class="qa-review-note"><?php echo nl2br( esc_html( $review->post_content ) ); ?></p>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ol>
    <?php
}

function bitesmart_render_qa_review_question( $entry ) {
    $filters     = bitesmart_qa_review_filters();
    $reviews     = bitesmart_get_qa_reviews( $entry->ID );
    $state       = bitesmart_qa_review_state( $entry->ID, $reviews );
    $answer      = bitesmart_qa_review_current_answer( $entry->ID );
    $answered_by = trim( (string) get_post_meta( $entry->ID, '_bitesmart_qa_answered_by', true ) );
    $resources   = bitesmart_qa_entry_resources( $entry->ID );
    $chapters    = bitesmart_qa_entry_chapters( $entry->ID );
    $locale      = bitesmart_trp_locale( 'es' ); // '' without TranslatePress
    $spanish_url = $locale && 'publish' === $entry->post_status ? bitesmart_qa_review_spanish_url( $locale ) : '';
    // Only there when the save was stopped (bitesmart_qa_review_save()).
    $unsaved_note = bitesmart_qa_review_problem() ? sanitize_textarea_field( wp_unslash( $_POST['review_note'] ?? '' ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in bitesmart_qa_review_save()
    ?>
    <p><a href="<?php echo esc_url( bitesmart_qa_review_url( $filters ) ); ?>">&larr; <?php esc_html_e( 'Back to the list', 'custom-blocks' ); ?></a></p>
    <h1><?php echo esc_html( get_the_title( $entry ) ); ?></h1>
    <?php bitesmart_qa_review_notice(); ?>

    <?php if ( 'publish' !== $entry->post_status ) : ?>
        <p><em><?php esc_html_e( 'This question is not on the website yet.', 'custom-blocks' ); ?></em></p>
    <?php endif; ?>

    <div class="qa-review-answer">
        <h2><?php esc_html_e( 'Answer', 'custom-blocks' ); ?></h2>
        <?php
        if ( '' === trim( $answer ) ) {
            echo '<p><em>' . esc_html__( 'No answer has been written yet.', 'custom-blocks' ) . '</em></p>';
        }
        // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in qa-entry-display.php
        echo bitesmart_render_qa_entry_answer( $answer, $answered_by );
        if ( $resources ) {
            echo bitesmart_render_qa_entry_link_list( __( 'Educational Resources', 'custom-blocks' ), $resources, 'h3' );
        }
        if ( $chapters ) {
            echo bitesmart_render_qa_entry_link_list( __( 'Recommended Reading/Watching', 'custom-blocks' ), $chapters, 'h3' );
        }
        // phpcs:enable
        ?>
    </div>

    <p class="qa-review-links">
        <a href="<?php echo esc_url( get_edit_post_link( $entry->ID, 'raw' ) ); ?>"><?php esc_html_e( 'Edit this question', 'custom-blocks' ); ?></a>
        <?php if ( $spanish_url ) : ?>
            <a href="<?php echo esc_url( $spanish_url ); ?>" target="_blank" rel="noopener">
                <?php esc_html_e( 'Open the Spanish Q&A page (opens in new tab)', 'custom-blocks' ); ?>
            </a>
        <?php endif; ?>
    </p>

    <form method="post" action="<?php echo esc_url( bitesmart_qa_review_url( $filters + array( 'entry' => $entry->ID ) ) ); ?>">
        <?php wp_nonce_field( 'bitesmart_qa_review_' . $entry->ID ); ?>
        <input type="hidden" name="review_answer_version" value="<?php echo esc_attr( bitesmart_qa_review_answer_version( $entry->ID ) ); ?>">

        <?php
        if ( $locale ) {
            bitesmart_render_qa_review_spanish( $entry, $locale, 'spanish' === ( $filters['check'] ?? '' ) );
        }
        ?>

        <h2><?php esc_html_e( 'Your review', 'custom-blocks' ); ?></h2>
        <p><?php esc_html_e( 'Only change the ones you checked. Found a problem? Leave it on "Needs review", or switch it back, and say why in a note.', 'custom-blocks' ); ?></p>
        <div class="qa-review-checks">
            <?php
            foreach ( bitesmart_qa_review_checks() as $key => $name ) {
                bitesmart_render_qa_review_check( $key, $name, $state['checks'][ $key ], $answer );
            }
            ?>
        </div>

        <p>
            <label for="qa-review-note"><strong><?php esc_html_e( 'Note (optional)', 'custom-blocks' ); ?></strong></label>
            <textarea id="qa-review-note" name="review_note" rows="4" class="large-text"><?php echo esc_textarea( $unsaved_note ); ?></textarea>
        </p>

        <p class="qa-review-buttons">
            <button type="submit" name="save" class="button button-primary button-large"><?php esc_html_e( 'Save', 'custom-blocks' ); ?></button>
            <button type="submit" name="save_next" value="1" class="button button-large"><?php esc_html_e( 'Save and go to next', 'custom-blocks' ); ?></button>
        </p>
    </form>
    <?php
    bitesmart_render_qa_review_history( $reviews );
}
