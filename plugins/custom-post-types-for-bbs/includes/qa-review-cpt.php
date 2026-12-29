<?php
/**
 * Review records for Q&A Entries: who checked a question for grammar,
 * scientific accuracy or Spanish translation, when, and any note they left.
 *
 * The screen where people do this is in the Custom Blocks for Be BiteSmart
 * plugin (src/qa-review/). This file only stores and reads the records.
 *
 * Every save adds one record, a hidden post whose parent is the question, and
 * the latest record for a check decides its status. They are posts rather than
 * meta on the question because the staging scripts (local-only-scripts/) only
 * notice changes to posts: reviews kept in meta wouldn't be listed before a
 * push replaces staging's database.
 */

const BITESMART_QA_NEEDS_REVIEW = 'needs_review';
const BITESMART_QA_REVIEWED     = 'reviewed';

/**
 * @return array<string, string> Check key => name.
 */
function bitesmart_qa_review_checks() {
    return array(
        'grammar'    => __( 'Grammar', 'custom-post-types-for-bbs' ),
        'scientific' => __( 'Scientific review', 'custom-post-types-for-bbs' ),
        'spanish'    => __( 'Spanish translation', 'custom-post-types-for-bbs' ),
    );
}

function bitesmart_register_qa_review_post_type() {
    register_post_type( 'qa_review', array(
        'labels'           => array(
            'name'          => __( 'Q&A Reviews', 'custom-post-types-for-bbs' ),
            'singular_name' => __( 'Q&A Review', 'custom-post-types-for-bbs' ),
        ),
        'supports'         => false,
        'public'           => false,
        'show_in_rest'     => false,
        'rewrite'          => false,
        'query_var'        => false,
        'delete_with_user' => false, // a review still counts after its author leaves
    ) );
}
add_action( 'init', 'bitesmart_register_qa_review_post_type' );

/**
 * Adds a review record by the current user.
 *
 * @param int                   $entry_id Q&A Entry post ID.
 * @param array<string, string> $marks    Check key => new status. Only the checks being changed.
 * @param string                $note     Optional.
 * @param bool                  $spanish_edited Whether they also changed the Spanish. The translation
 *                                              itself is in TranslatePress's tables, which the staging
 *                                              scripts don't check, so this record is what they notice.
 * @return int|WP_Error Record ID.
 */
function bitesmart_add_qa_review( $entry_id, $marks, $note = '', $spanish_edited = false ) {
    // wp_slash() because WordPress strips one level of backslashes on save.
    return wp_insert_post( wp_slash( array(
        'post_type'    => 'qa_review',
        'post_status'  => 'publish',
        'post_parent'  => $entry_id,
        // Shown in the list of staging edits (staging-db-status.sh).
        'post_title'   => 'Review: ' . get_post_field( 'post_title', $entry_id, 'raw' ),
        'post_content' => sanitize_textarea_field( $note ),
        'meta_input'   => array(
            '_bitesmart_qa_review_marks'  => $marks,
            // The answer as it was, to tell later whether it has changed.
            '_bitesmart_qa_review_answer' => bitesmart_qa_review_current_answer( $entry_id ),
        ) + ( $spanish_edited ? array( '_bitesmart_qa_review_spanish_edited' => 1 ) : array() ),
    ) ), true );
}

function bitesmart_qa_review_current_answer( $entry_id ) {
    return (string) get_post_meta( $entry_id, '_bitesmart_qa_answer_text', true );
}

/**
 * An answer in the form used to compare two versions. Differences in spacing
 * and line breaks alone don't count as a change.
 */
function bitesmart_qa_review_comparable_answer( $answer ) {
    return trim( preg_replace( '/\s+/u', ' ', $answer ) ?? $answer );
}

/**
 * Review records, oldest first.
 *
 * @param int $entry_id One question, or 0 for all of them.
 * @return WP_Post[]
 */
function bitesmart_get_qa_reviews( $entry_id = 0 ) {
    $args = array(
        'post_type'   => 'qa_review',
        'post_status' => 'publish',
        'numberposts' => -1,
        'orderby'     => 'ID',
        'order'       => 'ASC',
    );
    if ( $entry_id ) {
        $args['post_parent'] = $entry_id;
    }
    return get_posts( $args );
}

/**
 * The marks set by one record. Only known checks and statuses.
 *
 * @param int $review_id
 * @return array<string, string> Check key => status.
 */
function bitesmart_qa_review_marks( $review_id ) {
    $marks = get_post_meta( $review_id, '_bitesmart_qa_review_marks', true );
    return array_filter(
        array_intersect_key( is_array( $marks ) ? $marks : array(), bitesmart_qa_review_checks() ),
        function ( $status ) {
            return in_array( $status, array( BITESMART_QA_NEEDS_REVIEW, BITESMART_QA_REVIEWED ), true );
        }
    );
}

/**
 * Where one question stands.
 *
 * @param int       $entry_id
 * @param WP_Post[] $reviews That question's records, oldest first.
 * @return array{checks: array<string, array{status: string, review: ?WP_Post, changed: bool}>, note: ?WP_Post}
 *     review is the record that set the status, null if nobody has yet.
 *     changed means the answer is different from the one marked Reviewed.
 *     note is the latest record with a note.
 */
function bitesmart_qa_review_state( $entry_id, $reviews ) {
    $state = array(
        'checks' => array_fill_keys( array_keys( bitesmart_qa_review_checks() ), array(
            'status'  => BITESMART_QA_NEEDS_REVIEW,
            'review'  => null,
            'changed' => false,
        ) ),
        'note'   => null,
    );

    $answer = bitesmart_qa_review_comparable_answer( bitesmart_qa_review_current_answer( $entry_id ) );

    foreach ( $reviews as $review ) {
        if ( '' !== $review->post_content ) {
            $state['note'] = $review;
        }

        foreach ( bitesmart_qa_review_marks( $review->ID ) as $check => $status ) {
            $reviewed_answer           = (string) get_post_meta( $review->ID, '_bitesmart_qa_review_answer', true );
            $state['checks'][ $check ] = array(
                'status'  => $status,
                'review'  => $review,
                'changed' => BITESMART_QA_REVIEWED === $status
                    && bitesmart_qa_review_comparable_answer( $reviewed_answer ) !== $answer,
            );
        }
    }

    return $state;
}

/**
 * Permanently deleting a question deletes its reviews. Trashing keeps them, so
 * a restored question still has its history.
 */
function bitesmart_delete_qa_reviews_with_entry( $post_id ) {
    if ( 'qa_entry' !== get_post_type( $post_id ) ) {
        return;
    }
    foreach ( bitesmart_get_qa_reviews( $post_id ) as $review ) {
        wp_delete_post( $review->ID, true );
    }
}
add_action( 'before_delete_post', 'bitesmart_delete_qa_reviews_with_entry' );

/**
 * Reviews never appear on the public site, so saving one shouldn't make WP
 * Super Cache throw away its cached pages.
 */
function bitesmart_qa_review_keep_page_cache( $clear, $post ) {
    return 'qa_review' === $post->post_type ? false : $clear;
}
add_filter( 'wp_super_cache_clear_post_cache', 'bitesmart_qa_review_keep_page_cache', 10, 2 );
