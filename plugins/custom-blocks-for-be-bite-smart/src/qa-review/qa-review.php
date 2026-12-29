<?php
/**
 * The "Review Q&As" screen, where signed-in teammates check questions for
 * grammar, scientific accuracy and Spanish translation, and leave notes.
 *
 * It's a dashboard screen rather than a page on the site, so WordPress asks
 * for a login, search engines can't reach it and it's never cached. A button
 * at the top left of the toolbar opens it from anywhere.
 *
 * People mark, take notes and write the Spanish here. The English is edited in
 * Q&A Entries.
 *
 * Storage is in the Custom Post Types for BBS plugin
 * (includes/qa-review-cpt.php). No JavaScript: the list and the question page
 * are ordinary links and forms.
 */

require_once __DIR__ . '/spanish.php';

const BITESMART_QA_REVIEW_PAGE = 'bitesmart-qa-review';

// People who can edit any Q&A Entry: Editors and Administrators.
const BITESMART_QA_REVIEW_CAPABILITY = 'edit_others_posts';

/**
 * Address of the list, or of one question when $args has 'entry'.
 */
function bitesmart_qa_review_url( $args = array() ) {
    return add_query_arg(
        array_merge(
            array(
                'post_type' => 'qa_entry',
                'page'      => BITESMART_QA_REVIEW_PAGE,
            ),
            $args
        ),
        admin_url( 'edit.php' )
    );
}

function bitesmart_qa_review_add_page() {
    $hook = add_submenu_page(
        'edit.php?post_type=qa_entry',
        __( 'Review Q&As', 'custom-blocks' ),
        __( 'Review Q&As', 'custom-blocks' ),
        BITESMART_QA_REVIEW_CAPABILITY,
        BITESMART_QA_REVIEW_PAGE,
        'bitesmart_render_qa_review_page'
    );

    // Runs before anything is printed, so a save can redirect.
    if ( $hook ) {
        add_action( "load-$hook", 'bitesmart_qa_review_load' );
    }
}
add_action( 'admin_menu', 'bitesmart_qa_review_add_page' );

/**
 * The toolbar button. Priority 5 puts it before the WordPress logo (10) and
 * after the menu button phones show in the dashboard (0).
 */
function bitesmart_qa_review_toolbar_button( $toolbar ) {
    if ( ! current_user_can( BITESMART_QA_REVIEW_CAPABILITY ) ) {
        return;
    }
    $toolbar->add_node( array(
        'id'    => BITESMART_QA_REVIEW_PAGE,
        'title' => esc_html__( 'Review Q&As', 'custom-blocks' ),
        'href'  => bitesmart_qa_review_url(),
    ) );
}
add_action( 'admin_bar_menu', 'bitesmart_qa_review_toolbar_button', 5 );

/**
 * WordPress hides custom toolbar buttons on phones. This shows ours. To keep
 * the toolbar on one row, it hides the WordPress logo there, and on small
 * phones the comments and search icons too (Comments is still in the menu).
 */
function bitesmart_qa_review_toolbar_style() {
    if ( ! is_admin_bar_showing() || ! current_user_can( BITESMART_QA_REVIEW_CAPABILITY ) ) {
        return;
    }
    $button = '#wpadminbar li#wp-admin-bar-' . BITESMART_QA_REVIEW_PAGE;
    wp_add_inline_style(
        'admin-bar',
        "$button > .ab-item { background: #154862; color: #fff; font-weight: 600; }
        @media screen and (max-width: 782px) {
            $button { display: block; }
            $button > .ab-item { padding: 0 8px; font-size: 14px; }
            #wpadminbar li#wp-admin-bar-wp-logo { display: none; }
        }
        @media screen and (max-width: 480px) {
            #wpadminbar li#wp-admin-bar-comments,
            #wpadminbar li#wp-admin-bar-command-palette { display: none; }
        }"
    );
}
add_action( 'wp_enqueue_scripts', 'bitesmart_qa_review_toolbar_style' );
add_action( 'admin_enqueue_scripts', 'bitesmart_qa_review_toolbar_style' );

/**
 * What the Show dropdown offers.
 *
 * @return array<string, string>
 */
function bitesmart_qa_review_show_options() {
    return array(
        ''        => __( 'Everything', 'custom-blocks' ),
        'needs'   => __( 'Needs review', 'custom-blocks' ),
        'done'    => __( 'Reviewed', 'custom-blocks' ),
        'changed' => __( 'Changed since last review', 'custom-blocks' ),
        'note'    => __( 'Has a note', 'custom-blocks' ),
    );
}

/**
 * The filter and sorting in the address. Unknown values are dropped, and so
 * are defaults, to keep addresses short.
 *
 * @return array<string, string> Any of check, show, orderby, order.
 */
function bitesmart_qa_review_filters() {
    $checks  = array_keys( bitesmart_qa_review_checks() );
    $allowed = array(
        'check'   => $checks,
        'show'    => array_filter( array_keys( bitesmart_qa_review_show_options() ) ),
        'orderby' => array_merge( array( 'question', 'note' ), $checks ),
        'order'   => array( 'asc', 'desc' ),
    );

    $filters = array();
    foreach ( $allowed as $name => $values ) {
        $value = isset( $_GET[ $name ] ) ? sanitize_key( $_GET[ $name ] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only filters a list
        if ( in_array( $value, $values, true ) ) {
            $filters[ $name ] = $value;
        }
    }
    return $filters;
}

/**
 * Every question with where it stands, in the chosen order. Drafts are
 * included, so they can be reviewed before they're published.
 *
 * @param array $filters From bitesmart_qa_review_filters(). Only sorts here.
 * @return array<int, array{post: WP_Post, checks: array, note: ?WP_Post}> Keyed by post ID.
 */
function bitesmart_qa_review_items( $filters ) {
    $by_entry = array();
    foreach ( bitesmart_get_qa_reviews() as $review ) {
        $by_entry[ $review->post_parent ][] = $review;
    }

    $items = array();
    $posts = get_posts( array(
        'post_type'   => 'qa_entry',
        'post_status' => array( 'publish', 'draft', 'pending', 'future', 'private' ),
        'numberposts' => -1,
    ) );
    foreach ( $posts as $post ) {
        $items[ $post->ID ] = array( 'post' => $post ) + bitesmart_qa_review_state( $post->ID, $by_entry[ $post->ID ] ?? array() );
    }

    $orderby   = $filters['orderby'] ?? 'question';
    $direction = 'desc' === ( $filters['order'] ?? 'asc' ) ? -1 : 1;
    uasort( $items, function ( $a, $b ) use ( $orderby, $direction ) {
        $by_title = strnatcasecmp( $a['post']->post_title, $b['post']->post_title );
        if ( 'question' === $orderby ) {
            return $direction * $by_title;
        }
        $result = bitesmart_qa_review_sort_value( $a, $orderby ) <=> bitesmart_qa_review_sort_value( $b, $orderby );
        return $result ? $direction * $result : $by_title;
    } );

    return $items;
}

/**
 * Checks sort as: needs review, changed since review, reviewed. Notes sort by
 * date, with questions that have none counting as oldest.
 */
function bitesmart_qa_review_sort_value( $item, $orderby ) {
    if ( 'note' === $orderby ) {
        return $item['note'] ? $item['note']->ID : 0;
    }
    $check = $item['checks'][ $orderby ];
    if ( BITESMART_QA_REVIEWED !== $check['status'] ) {
        return 0;
    }
    return $check['changed'] ? 1 : 2;
}

/**
 * Whether a question belongs in the filtered list. With no check picked,
 * "Reviewed" means all of them, and the others mean at least one.
 */
function bitesmart_qa_review_matches( $item, $filters ) {
    $show = $filters['show'] ?? '';
    if ( '' === $show ) {
        return true;
    }
    if ( 'note' === $show ) {
        return (bool) $item['note'];
    }

    $checks   = isset( $filters['check'] ) ? array( $item['checks'][ $filters['check'] ] ) : $item['checks'];
    $reviewed = array_filter( $checks, function ( $check ) {
        return BITESMART_QA_REVIEWED === $check['status'];
    } );

    if ( 'done' === $show ) {
        return count( $reviewed ) === count( $checks );
    }
    if ( 'needs' === $show ) {
        return count( $reviewed ) < count( $checks );
    }
    return in_array( true, array_column( $checks, 'changed' ), true );
}

/**
 * The question after this one in the filtered list. Works even if this one
 * isn't in the list (any more).
 *
 * @return int Post ID, 0 if there are no more.
 */
function bitesmart_qa_review_next( $entry_id, $items, $filters ) {
    $passed = false;
    foreach ( $items as $id => $item ) {
        if ( $passed && bitesmart_qa_review_matches( $item, $filters ) ) {
            return $id;
        }
        $passed = $passed || $id === $entry_id;
    }
    return 0;
}

/** The question in the address, null when there is none or it can't be reviewed. */
function bitesmart_qa_review_requested_entry() {
    $post = get_post( absint( $_GET['entry'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks what to show
    // get_post( 0 ) returns the current post, if there is one.
    return ! empty( $_GET['entry'] ) && $post && 'qa_entry' === $post->post_type && ! in_array( $post->post_status, array( 'trash', 'auto-draft' ), true ) ? $post : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
}

/** Identifies the wording of an answer, so a save knows which one was read. */
function bitesmart_qa_review_answer_version( $entry_id ) {
    return md5( bitesmart_qa_review_comparable_answer( bitesmart_qa_review_current_answer( $entry_id ) ) );
}

function bitesmart_qa_review_load() {
    wp_enqueue_style(
        'bitesmart-qa-review',
        plugins_url( 'admin.css', __FILE__ ),
        array(),
        (string) filemtime( __DIR__ . '/admin.css' )
    );

    if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
        bitesmart_qa_review_save();
    }
}

/**
 * Saves the question page's form, then redirects. If something needs the
 * person's attention first, it returns instead and the page shows again with
 * their note still in the box.
 */
function bitesmart_qa_review_save() {
    $entry = bitesmart_qa_review_requested_entry();
    if ( ! $entry ) {
        return;
    }
    check_admin_referer( 'bitesmart_qa_review_' . $entry->ID );
    if ( ! current_user_can( BITESMART_QA_REVIEW_CAPABILITY ) ) {
        wp_die( esc_html__( 'You are not allowed to review Q&As.', 'custom-blocks' ), 403 );
    }

    $chosen    = isset( $_POST['review_status'] ) && is_array( $_POST['review_status'] ) ? array_map( 'sanitize_key', $_POST['review_status'] ) : array();
    $before    = isset( $_POST['review_before'] ) && is_array( $_POST['review_before'] ) ? array_map( 'sanitize_key', $_POST['review_before'] ) : array();
    $confirmed = isset( $_POST['review_confirm'] ) && is_array( $_POST['review_confirm'] ) ? $_POST['review_confirm'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- only checked for being there
    $note      = isset( $_POST['review_note'] ) ? trim( sanitize_textarea_field( wp_unslash( $_POST['review_note'] ) ) ) : '';

    // Only what this person changed, compared with what their page showed.
    // Someone else may have marked another check since it was opened.
    $marks = array();
    foreach ( array_keys( bitesmart_qa_review_checks() ) as $check ) {
        $status = $chosen[ $check ] ?? '';
        if ( ! in_array( $status, array( BITESMART_QA_NEEDS_REVIEW, BITESMART_QA_REVIEWED ), true ) ) {
            continue;
        }
        if ( ( $before[ $check ] ?? '' ) !== $status || ( BITESMART_QA_REVIEWED === $status && ! empty( $confirmed[ $check ] ) ) ) {
            $marks[ $check ] = $status;
        }
    }

    // Don't mark an answer as reviewed if it isn't the one they read.
    $read_version = sanitize_key( $_POST['review_answer_version'] ?? '' );
    if ( in_array( BITESMART_QA_REVIEWED, $marks, true ) && bitesmart_qa_review_answer_version( $entry->ID ) !== $read_version ) {
        bitesmart_qa_review_problem( __( 'Not saved yet. Someone changed this answer while you were reading it. Please read the new answer below, then mark it again. Your note and any Spanish you typed are still here.', 'custom-blocks' ) );
        return;
    }

    $locale  = bitesmart_trp_locale( 'es' );
    $spanish = $locale ? bitesmart_qa_review_posted_spanish( $entry->ID, $locale ) : array( 'changes' => array(), 'problem' => '' );
    if ( $spanish['problem'] ) {
        bitesmart_qa_review_problem( $spanish['problem'] );
        return;
    }

    $filters = bitesmart_qa_review_filters();
    // Worked out before saving, because saving can move this question.
    $next = isset( $_POST['save_next'] ) ? bitesmart_qa_review_next( $entry->ID, bitesmart_qa_review_items( $filters ), $filters ) : $entry->ID;

    $saved = $marks || '' !== $note || $spanish['changes'];
    if ( $saved ) {
        $result = $spanish['changes'] ? bitesmart_save_qa_piece_translations( bitesmart_qa_entry_pieces( $entry->ID ), $spanish['changes'], $locale ) : true;
        if ( ! is_wp_error( $result ) ) {
            $result = bitesmart_add_qa_review( $entry->ID, $marks, $note, (bool) $spanish['changes'] );
        }
        if ( is_wp_error( $result ) ) {
            bitesmart_qa_review_problem( sprintf(
                /* translators: %s: error message */
                __( 'Your review could not be saved: %s', 'custom-blocks' ),
                $result->get_error_message()
            ) );
            return;
        }
    }

    $args = $filters + array( 'result' => $saved ? 'saved' : 'unchanged' );
    if ( ! $next ) {
        $args['result'] = $saved ? 'saved-last' : 'last';
    } else {
        $args['entry'] = $next;
        if ( $next !== $entry->ID && ! $saved ) {
            unset( $args['result'] ); // just moving on
        }
    }
    wp_safe_redirect( bitesmart_qa_review_url( $args ) );
    exit;
}

/**
 * Remembers a problem with a save for the page shown right after it.
 *
 * @param string $message '' only reads it.
 * @return string
 */
function bitesmart_qa_review_problem( $message = '' ) {
    static $problem = '';
    $problem        = '' === $message ? $problem : $message;
    return $problem;
}

/** Drops the "Saved" message from the address, so it isn't shown again on reload. */
function bitesmart_qa_review_removable_args( $args ) {
    if ( BITESMART_QA_REVIEW_PAGE === ( $_GET['page'] ?? '' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $args[] = 'result';
    }
    return $args;
}
add_filter( 'removable_query_args', 'bitesmart_qa_review_removable_args' );

function bitesmart_qa_review_notice() {
    $problem = bitesmart_qa_review_problem();
    if ( $problem ) {
        wp_admin_notice( esc_html( $problem ), array( 'type' => 'error', 'attributes' => array( 'role' => 'alert' ) ) );
        return;
    }

    $messages = array(
        'saved'      => __( 'Saved. Thank you!', 'custom-blocks' ),
        'saved-last' => __( 'Saved. That was the last question in this list.', 'custom-blocks' ),
        'last'       => __( 'That was the last question in this list.', 'custom-blocks' ),
        'unchanged'  => __( 'Nothing was changed, so there was nothing to save.', 'custom-blocks' ),
    );
    $result   = sanitize_key( $_GET['result'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    if ( isset( $messages[ $result ] ) ) {
        wp_admin_notice( esc_html( $messages[ $result ] ), array(
            'type'        => 0 === strpos( $result, 'saved' ) ? 'success' : 'info',
            'attributes'  => array( 'role' => 'status' ),
        ) );
    }
}

function bitesmart_render_qa_review_page() {
    // Keeps the message out of the table's sorting links.
    $_SERVER['REQUEST_URI'] = remove_query_arg( 'result' );

    $entry = bitesmart_qa_review_requested_entry();
    echo '<div class="wrap bitesmart-qa-review">';
    if ( $entry ) {
        require_once __DIR__ . '/question.php';
        bitesmart_render_qa_review_question( $entry );
    } else {
        require_once __DIR__ . '/list-table.php';
        bitesmart_render_qa_review_list();
    }
    echo '</div>';
}

/** "Jane Doe, December 28, 2026", from a review record. */
function bitesmart_qa_review_byline( $review ) {
    $author = get_userdata( $review->post_author );
    return sprintf(
        /* translators: 1: person's name, 2: date */
        __( '%1$s, %2$s', 'custom-blocks' ),
        $author ? $author->display_name : __( 'Former teammate', 'custom-blocks' ),
        get_the_date( '', $review )
    );
}

/** A status in words, e.g. "Reviewed". The color only repeats what it says. */
function bitesmart_qa_review_status_badge( $status ) {
    $reviewed = BITESMART_QA_REVIEWED === $status;
    return sprintf(
        '<span class="qa-review-status %1$s">%2$s</span>',
        $reviewed ? 'is-reviewed' : 'is-needed',
        $reviewed ? esc_html__( 'Reviewed', 'custom-blocks' ) : esc_html__( 'Needs review', 'custom-blocks' )
    );
}
