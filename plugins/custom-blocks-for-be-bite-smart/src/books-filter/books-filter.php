<?php
/**
 * Render callback for "custom/books-filter": a form for choosing books by age,
 * around the Books page's ordinary sections (its inner blocks).
 *
 * Every book is already in the page, so view.js does the filtering in the
 * browser, by the ages render_book_block() puts on each card. It sends no
 * requests, and the page's saved copy is the same for everyone.
 *
 * A book matches if any chosen age is checked on it. Books written for adults
 * have only Parents checked, even ones that can be shared with kids, so they
 * never come up for a child's age (2026-12-28, per Janet).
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
        'no-age'      => __( 'No age selected, showing all books.', 'custom-blocks' ),
        'cleared'     => __( 'Selection cleared. Showing all books.', 'custom-blocks' ),
        'found-one'   => __( '1 book found', 'custom-blocks' ),
        'found-other' => __( '{count} books found', 'custom-blocks' ),
        'found-none'  => __( 'No books found', 'custom-blocks' ),
        'none'        => __( 'We don\'t have any books for these ages yet.', 'custom-blocks' ),
    );

    ob_start();
    ?>
    <?php /* TranslatePress has already translated everything here. Without this it blanks moved cards and asks the server for them again on every use. */ ?>
    <div class="wp-block-custom-books-filter" data-no-dynamic-translation>
        <form class="books-filter-form" hidden>
            <details class="books-filter-details">
                <summary class="books-filter-toggle">
                    <span><?php esc_html_e( 'Filter book suggestions by age', 'custom-blocks' ); ?></span>
                    <svg class="books-filter-chevron" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false">
                        <path d="M6 9l6 6 6-6" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                </summary>
                <div class="books-filter-panel">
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
                    <div class="books-filter-buttons">
                        <button type="submit" class="books-filter-submit"><?php esc_html_e( 'Show books', 'custom-blocks' ); ?></button>
                        <button type="button" class="books-filter-reset"><?php esc_html_e( 'Clear and show all books', 'custom-blocks' ); ?></button>
                    </div>
                    <p class="books-filter-status" role="status"></p>
                </div>
            </details>
        </form>

        <div class="books-filter-results" hidden>
            <h2 class="books-filter-count" tabindex="-1"></h2>
            <p class="books-filter-message"></p>
            <?php /* Here, not in the form, so it's still there when the form is collapsed. */ ?>
            <button type="button" class="books-filter-clear"><?php esc_html_e( 'Show all books', 'custom-blocks' ); ?></button>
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
