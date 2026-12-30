<?php
/**
 * When the stored lists, and the saved pages that show them, are refreshed.
 *
 * Two things are kept so that visits cost the server little:
 *
 * 1. Stored lists: the finished cards for each list, in transients. Each list
 *    has its own version number, which is part of the transient's key. Raising
 *    the number makes the next page build remake that list.
 * 2. Saved pages: WP Super Cache's copies. Most visitors get one of these, and
 *    then nothing runs here at all.
 *
 * The rule (Janet, 2026-12-28): refresh only what the change can be seen in.
 * These pages are mostly static, and needless rebuilds add up as traffic grows.
 *
 *   Changed                              Lists remade         Pages cleared
 *   Q&A Entry, its topics or stages      questions            question pages
 *   Topic renamed                        questions            question pages
 *   Guide Chapter                        guide, questions     both, and Downloads
 *   Citation, or Guide Section renamed   guide                Guide page, Downloads
 *   Book                                 books                pages with books (Books, Kids)
 *   Coloring Book, or Series renamed     coloring_books       pages with coloring books (Downloads)
 *   Text in TranslatePress's editor      guide, questions     both, and Downloads
 *   Spanish on the Review Q&As screen    questions            question pages, Spanish only
 *   Drafts                               none                 none
 *
 * A chapter changes questions too because they show the titles of the chapters
 * they recommend.
 *
 * Something new shown in a list needs a line in bitesmart_card_lists_showing(),
 * or the list can stay old for up to a day.
 */

/**
 * @param string $post_type
 * @return string[] The lists that show this kind of post.
 */
function bitesmart_card_lists_showing( $post_type ) {
    $lists = array(
        'guide_chapter' => array( 'guide', 'questions' ),
        'citation'      => array( 'guide' ),
        'book'          => array( 'books' ),
        'coloring_book' => array( 'coloring_books' ),
    );
    // Only types that are listed now, so editing an Episode does nothing here
    // until episodes are added back.
    if ( in_array( $post_type, BITESMART_STAGE_CARD_POST_TYPES, true ) ) {
        return array( 'questions' );
    }
    return $lists[ $post_type ] ?? array();
}

/**
 * A list's version number, for its transient key.
 *
 * @param string $list 'questions', 'guide', 'books' or 'coloring_books'.
 * @return int
 */
function bitesmart_card_list_version( $list ) {
    return (int) get_option( 'bitesmart_card_list_version_' . $list, 1 );
}

/**
 * @param string[] $lists Lists to remake the next time they're needed.
 */
function bitesmart_bump_card_lists( array $lists ) {
    foreach ( $lists as $list ) {
        update_option( 'bitesmart_card_list_version_' . $list, bitesmart_card_list_version( $list ) + 1, false );
    }
}

/**
 * @param WP_Post $page
 * @return string[] The lists this page shows, going by its blocks.
 */
function bitesmart_card_lists_on_page( WP_Post $page ) {
    $blocks = array(
        'custom/learning-search'     => 'questions',
        'custom/learning-browse'     => 'questions',
        'custom/qa-entry'            => 'questions',
        'custom/books-list'          => 'books',
        'custom/book'                => 'books',
        'custom/coloring-books-list' => 'coloring_books',
        'custom/coloring-book'       => 'coloring_books',
        'custom/guide-downloads'     => 'guide', // built from the chapters, not stored
    );
    // The Guide page uses the question search block, set to show chapters.
    if ( str_contains( $page->post_content, '"stageSlug":"guide"' ) ) {
        $blocks['custom/learning-search'] = 'guide';
    }

    $lists = array();
    foreach ( $blocks as $block => $list ) {
        if ( has_block( $block, $page ) ) {
            $lists[] = $list;
        }
    }
    return $lists;
}

/**
 * Clear WP Super Cache's saved copies of the pages that show these lists. By
 * itself it only clears an edited post's own page, so the lists would stay old
 * until their saved copies expire.
 *
 * Pages are found by their blocks, so new ones are included automatically.
 *
 * @param string[]      $lists
 * @param string[]|null $locales TranslatePress codes, '' for English. All by default.
 */
function bitesmart_clear_card_list_pages( array $lists, $locales = null ) {
    if ( ! function_exists( 'wpsc_delete_url_cache' ) || ! function_exists( 'get_supercache_dir' ) ) {
        return; // WP Super Cache is off
    }
    if ( null === $locales ) {
        $translated = function_exists( 'trp_get_languages' ) ? array_keys( trp_get_languages( 'nodefault' ) ) : array();
        $locales    = array_merge( array( '' ), $translated );
    }

    foreach ( get_posts( array( 'post_type' => 'page', 'numberposts' => -1 ) ) as $page ) {
        if ( ! array_intersect( bitesmart_card_lists_on_page( $page ), $lists ) ) {
            continue;
        }
        $url = get_permalink( $page );
        foreach ( $locales as $locale ) {
            wpsc_delete_url_cache( $locale ? bitesmart_trp_url( $url, $locale ) : $url );
        }
    }
}

/**
 * Refresh these lists and their pages, once, at the end of the request. The
 * editor saves a post's fields and terms after WordPress announces the save, so
 * refreshing sooner could store the old version again.
 *
 * @param string[] $lists
 */
function bitesmart_card_lists_changed( array $lists ) {
    static $changed = array();

    if ( $lists && ! $changed ) {
        add_action( 'shutdown', function () use ( &$changed ) {
            $lists = array_unique( $changed );
            bitesmart_bump_card_lists( $lists );
            bitesmart_clear_card_list_pages( $lists );
        } );
    }
    $changed = array_merge( $changed, $lists );
}

/**
 * Saved, published, unpublished or trashed. Drafts are skipped: visitors never
 * saw them, and clicking "Add New" already saves one.
 */
add_action( 'transition_post_status', function ( $new_status, $old_status, $post ) {
    if ( 'publish' === $new_status || 'publish' === $old_status ) {
        bitesmart_card_lists_changed( bitesmart_card_lists_showing( $post->post_type ) );
    }
}, 10, 3 );

// Deleted without going through the trash.
add_action( 'before_delete_post', function ( $post_id, $post ) {
    if ( 'publish' === $post->post_status ) {
        bitesmart_card_lists_changed( bitesmart_card_lists_showing( $post->post_type ) );
    }
}, 10, 2 );

// Topics, stages and so on can change without the post being saved.
add_action( 'set_object_terms', function ( $post_id, $terms, $tt_ids, $taxonomy ) {
    if ( in_array( $taxonomy, array( 'stage', 'topic', 'series', 'media_type', 'guide_section' ), true )
        && 'publish' === get_post_status( $post_id ) ) {
        bitesmart_card_lists_changed( bitesmart_card_lists_showing( get_post_type( $post_id ) ) );
    }
}, 10, 4 );

// Renamed terms that visitors see, or that are part of a link (Series).
add_action( 'edited_term', function ( $term_id, $tt_id, $taxonomy ) {
    $lists = array(
        'topic'         => array( 'questions' ),
        'guide_section' => array( 'guide' ),
        'series'        => array( 'coloring_books' ),
    );
    bitesmart_card_lists_changed( $lists[ $taxonomy ] ?? array() );
}, 10, 3 );

/**
 * TranslatePress's editor can change text on any page, and both lists contain
 * translations. The Review Q&As screen only changes questions, so it takes this
 * off and refreshes just those (bitesmart_save_qa_piece_translations()).
 */
function bitesmart_card_lists_translated() {
    bitesmart_card_lists_changed( array( 'questions', 'guide' ) );
}
add_action( 'trp_save_editor_translations_regular_strings', 'bitesmart_card_lists_translated', 10, 0 );
