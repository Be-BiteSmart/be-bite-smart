<?php
/**
 * Render callback for "custom/books-filter": a form for choosing books by age,
 * around the Books page's ordinary sections (its inner blocks).
 *
 * Every book is already in the page, so view.js does the filtering in the
 * browser, by the ages render_book_block() puts on each card. It sends no
 * requests, and the page's saved copy is the same for everyone.
 *
 * How a book matches (2026-12-28, per Janet):
 * - Children's books: a chosen age can enjoy the book on their own.
 * - All Ages (With Guidance): a chosen age matches, and "read together" is
 *   checked. For the Parents choice that box doesn't matter.
 */

/**
 * The choices, in order. The values come from the CPT plugin, where editors
 * pick from the same ones.
 *
 * @return array<string, string> Value => label.
 */
function bitesmart_books_filter_choices() {
    $labels = array(
        'teens'   => __( 'Teens', 'custom-blocks' ),
        'parents' => __( 'Parents', 'custom-blocks' ),
    );

    $choices = array();
    foreach ( bitesmart_book_age_choices() as $value ) {
        $choices[ $value ] = $labels[ $value ] ?? $value;
    }
    return $choices;
}

/**
 * The form starts hidden because it needs JS; without it, visitors get the
 * sections. The messages are printed here, not written in view.js, so that
 * TranslatePress can translate them.
 *
 * @param array  $attributes Unused.
 * @param string $content    The rendered inner blocks.
 * @return string
 */
function render_books_filter_block( $attributes, $content ) {
    $strings = array(
        'choose'        => __( 'Check at least one age first.', 'custom-blocks' ),
        'found-one'     => __( '1 book found', 'custom-blocks' ),
        'found-other'   => __( '{count} books found', 'custom-blocks' ),
        'found-none'    => __( 'No books found', 'custom-blocks' ),
        'none'          => __( 'We don\'t have any books for these ages yet.', 'custom-blocks' ),
        'none-together' => __( 'We don\'t have any books for these ages to enjoy on their own yet, but we do have some to read together. To see them, check "Also show books to read together" and choose "Show books" again.', 'custom-blocks' ),
    );

    ob_start();
    ?>
    <?php /* TranslatePress has already translated everything here. Without this it blanks moved cards and asks the server for them again on every use. */ ?>
    <div class="wp-block-custom-books-filter" data-no-dynamic-translation>
        <form class="books-filter-form" hidden>
            <fieldset class="books-filter-ages">
                <legend class="books-filter-legend"><?php esc_html_e( 'What ages are you looking for? Check all that apply.', 'custom-blocks' ); ?></legend>
                <div class="books-filter-choices">
                    <?php foreach ( bitesmart_books_filter_choices() as $value => $label ) : ?>
                        <label class="books-filter-choice">
                            <?php /* autocomplete="off" stops Firefox from restoring old checks on reload. */ ?>
                            <input type="checkbox" name="age" value="<?php echo esc_attr( $value ); ?>" autocomplete="off">
                            <span><?php echo esc_html( $label ); ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </fieldset>
            <label class="books-filter-choice books-filter-together">
                <input type="checkbox" name="together" aria-describedby="books-filter-together-hint" autocomplete="off">
                <span><?php esc_html_e( 'Also show books to read together', 'custom-blocks' ); ?></span>
            </label>
            <p id="books-filter-together-hint" class="books-filter-hint"><?php esc_html_e( 'Without this, you\'ll only see books children can enjoy on their own.', 'custom-blocks' ); ?></p>
            <div class="books-filter-buttons">
                <button type="submit" class="books-filter-submit"><?php esc_html_e( 'Show books', 'custom-blocks' ); ?></button>
                <button type="button" class="books-filter-clear" hidden><?php esc_html_e( 'Show all books', 'custom-blocks' ); ?></button>
            </div>
            <p class="books-filter-status" role="status"></p>
        </form>

        <div class="books-filter-results" hidden>
            <h2 class="books-filter-count" tabindex="-1"></h2>
            <p class="books-filter-message"></p>
            <?php /* The card styles are written for cards inside this class. */ ?>
            <div class="books-filter-cards wp-block-custom-books-list"></div>
        </div>

        <div class="books-filter-sections is-layout-flow">
            <?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rendered blocks ?>
        </div>

        <div class="books-filter-strings" aria-hidden="true" style="display:none;">
            <?php foreach ( $strings as $key => $text ) : ?>
                <span data-key="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $text ); ?></span>
            <?php endforeach; ?>
        </div>
    </div>
    <?php
    return ob_get_clean();
}
