<?php
/**
 * The Spanish boxes on the "Review Q&As" question page (question.php): one for
 * each piece of text TranslatePress translates separately. Reading and saving
 * are in src/qa-entry-display/qa-entry-translations.php.
 */

/**
 * What was typed in the Spanish boxes, and what to do with it.
 *
 * Each box sends the version it started with, so boxes nobody touched are left
 * alone, and a box someone else changed in the meantime isn't overwritten.
 *
 * @param int    $entry_id
 * @param string $locale
 * @return array{changes: array<string, string>, problem: string}
 *     changes is piece id => new Spanish. problem is '' when it's safe to save.
 */
function bitesmart_qa_review_posted_spanish( $entry_id, $locale ) {
    $typed  = bitesmart_qa_review_typed_spanish();
    $before = isset( $_POST['review_spanish_before'] ) && is_array( $_POST['review_spanish_before'] ) ? array_map( 'sanitize_key', $_POST['review_spanish_before'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in bitesmart_qa_review_save()
    $pieces = bitesmart_qa_entry_pieces( $entry_id );
    $saved  = bitesmart_qa_piece_translations( $pieces, $locale );
    $result = array( 'changes' => array(), 'problem' => '' );

    foreach ( $typed as $id => $text ) {
        $version = bitesmart_qa_review_spanish_version( $text );
        if ( ( $before[ $id ] ?? '' ) === $version ) {
            continue; // not touched
        }
        if ( ! isset( $pieces[ $id ] ) ) {
            $result['problem'] = __( 'Not saved yet. Someone changed the English while you were translating it. Your Spanish is still here: any that no longer has matching English is listed above the boxes, so you can copy it. Please set any review marks again.', 'custom-blocks' );
            continue;
        }

        $saved_version = bitesmart_qa_review_spanish_version( $saved[ $id ] );
        if ( $saved_version === $version ) {
            continue; // someone else already saved the same thing
        }
        if ( $saved_version !== ( $before[ $id ] ?? '' ) && ! $result['problem'] ) {
            $result['problem'] = __( 'Not saved yet. Someone else changed the same Spanish text while you were typing. Your version is still in the boxes, with theirs shown below it. Set any review marks again, then save to use yours.', 'custom-blocks' );
        }
        $result['changes'][ $id ] = $text;
    }

    return $result;
}

/** @return array<string, string> Piece id => what was typed, as plain text. */
function bitesmart_qa_review_typed_spanish() {
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in bitesmart_qa_review_save()
    if ( ! isset( $_POST['review_spanish'] ) || ! is_array( $_POST['review_spanish'] ) ) {
        return array();
    }
    $typed = array();
    foreach ( wp_unslash( $_POST['review_spanish'] ) as $id => $text ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitized below
        if ( is_string( $text ) ) {
            $typed[ sanitize_key( $id ) ] = sanitize_textarea_field( $text );
        }
    }
    // phpcs:enable
    return $typed;
}

/** Identifies the wording of a translation. */
function bitesmart_qa_review_spanish_version( $text ) {
    return md5( bitesmart_qa_clean_translation( $text ) );
}

/**
 * @param WP_Post $entry
 * @param string  $locale
 * @param bool    $is_open Whether the section starts open.
 */
function bitesmart_render_qa_review_spanish( $entry, $locale, $is_open ) {
    $pieces = bitesmart_qa_entry_pieces( $entry->ID );
    $saved  = bitesmart_qa_piece_translations( $pieces, $locale );
    $kinds  = array(
        'question' => __( 'Question', 'custom-blocks' ),
        'answer'   => __( 'Answer', 'custom-blocks' ),
        'link'     => __( 'Link text', 'custom-blocks' ),
    );
    // Only used when a save was stopped, to show it again.
    $typed    = bitesmart_qa_review_problem() ? bitesmart_qa_review_typed_spanish() : array();
    $homeless = array_filter( array_diff_key( $typed, $pieces ) );
    ?>
    <details class="qa-review-spanish" <?php echo $is_open || $typed ? 'open' : ''; ?>>
        <summary>
            <h2><?php esc_html_e( 'Write the Spanish translation', 'custom-blocks' ); ?></h2>
            <span>
                <?php
                echo esc_html( sprintf(
                    /* translators: 1: number translated, 2: number of parts */
                    __( '%1$d of %2$d parts translated', 'custom-blocks' ),
                    count( array_filter( $saved, 'strlen' ) ),
                    count( $pieces )
                ) );
                ?>
            </span>
        </summary>

        <p><?php esc_html_e( 'Type the Spanish beside each part, then save below. A part left empty shows in English on the Spanish site. Saving does not mark the Spanish translation as reviewed.', 'custom-blocks' ); ?></p>

        <?php if ( $homeless ) : ?>
            <div class="qa-review-homeless">
                <p><strong><?php esc_html_e( 'Your Spanish for English that has changed:', 'custom-blocks' ); ?></strong></p>
                <ul lang="es">
                    <?php foreach ( $homeless as $text ) : ?>
                        <li><?php echo esc_html( $text ); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php
        foreach ( $pieces as $id => $piece ) :
            $value = $typed[ $id ] ?? $saved[ $id ];
            // Someone else's newer version, when it's not what's in the box.
            $theirs = isset( $typed[ $id ] ) && bitesmart_qa_review_spanish_version( $typed[ $id ] ) !== bitesmart_qa_review_spanish_version( $saved[ $id ] ) ? $saved[ $id ] : '';
            ?>
            <div class="qa-review-piece">
                <label for="qa-review-es-<?php echo esc_attr( $id ); ?>">
                    <span class="qa-review-kind"><?php echo esc_html( $kinds[ $piece['kind'] ] ); ?></span>
                    <?php echo esc_html( $piece['text'] ); ?>
                </label>
                <div>
                    <textarea
                        id="qa-review-es-<?php echo esc_attr( $id ); ?>"
                        name="review_spanish[<?php echo esc_attr( $id ); ?>]"
                        lang="es"
                        rows="<?php echo esc_attr( max( 2, (int) ceil( mb_strlen( $piece['text'] ) / 45 ) ) ); ?>"
                        <?php echo $theirs ? 'aria-describedby="qa-review-theirs-' . esc_attr( $id ) . '"' : ''; ?>
                    ><?php echo esc_textarea( $value ); ?></textarea>
                    <?php if ( $theirs ) : ?>
                        <p id="qa-review-theirs-<?php echo esc_attr( $id ); ?>">
                            <?php esc_html_e( 'Saved now:', 'custom-blocks' ); ?>
                            <span lang="es"><?php echo esc_html( $theirs ); ?></span>
                        </p>
                    <?php endif; ?>
                </div>
                <input type="hidden" name="review_spanish_before[<?php echo esc_attr( $id ); ?>]" value="<?php echo esc_attr( bitesmart_qa_review_spanish_version( $saved[ $id ] ) ); ?>">
            </div>
        <?php endforeach; ?>
    </details>
    <?php
}
