<?php
/**
 * Topic taxonomy: a fixed list that editors pick from with checkboxes.
 *
 * Visitors see these names in the Learning Hub's "Filter by topic" list
 * (bitesmart_render_learning_search_topic_filter() in the Custom Blocks
 * plugin). That's why, since 2026-12-28, it's no longer free-tag: a typo or a
 * near-duplicate would show up there as its own topic. Only administrators can
 * add, rename or delete topics (Q&A Entries > Topics). An entry can have several.
 *
 * This file does NOT attach Topic to any post type. Each content type's own
 * registration file does, with register_taxonomy_for_object_type( 'topic'.
 * Only Q&A Entries' topics have a front-end effect.
 *
 * Load-order note: this file must be required BEFORE any content type's
 * registration file that attaches to 'topic'. Both hook onto 'init' at the
 * default priority, so require-order (see the main plugin file) decides.
 */

function bitesmart_register_topic_taxonomy() {
    register_taxonomy( 'topic', array(), array(
        'labels'            => array(
            'name'          => __( 'Topics', 'custom-post-types-for-bbs' ),
            'singular_name' => __( 'Topic', 'custom-post-types-for-bbs' ),
            'add_new_item'  => __( 'Add New Topic', 'custom-post-types-for-bbs' ),
            'search_items'  => __( 'Search Topics', 'custom-post-types-for-bbs' ),
        ),
        // Hierarchical only to get the editor's checkbox panel. Topics are flat.
        'hierarchical'      => true,
        'public'            => true,
        'show_in_rest'      => true,
        'rest_base'         => 'topic',
        'show_admin_column' => true,
        'capabilities'      => array(
            'manage_terms' => 'manage_options',
            'edit_terms'   => 'manage_options',
            'delete_terms' => 'manage_options',
            'assign_terms' => 'edit_posts',
        ),
    ) );

    bitesmart_seed_topic_terms();
}
add_action( 'init', 'bitesmart_register_topic_taxonomy' );

/**
 * Create the starting topics, once per site. After that the list is managed in
 * the admin, so a renamed or deleted topic doesn't come back.
 */
function bitesmart_seed_topic_terms() {
    if ( get_option( 'bitesmart_topic_terms_seeded' ) ) {
        return;
    }

    $names = array(
        'Dog body language and warning signs',
        'Common high-risk situations',
        'Supervision',
        'Teaching children about dogs',
        'Home setup and safe separation',
        'Crying and noise',
        'Walks',
        'Visitors, caregivers and events',
        'Getting or introducing a dog',
        'Why dog bites matter',
        'Parents’ concerns and rehoming',
    );
    foreach ( $names as $name ) {
        if ( ! term_exists( $name, 'topic' ) ) {
            // The After a Bite page finds its questions by this slug
            // (BITESMART_AFTER_BITE_SLUG in the Custom Blocks plugin).
            $args = 'Why dog bites matter' === $name ? array( 'slug' => 'after-a-bite' ) : array();
            wp_insert_term( $name, 'topic', $args );
        }
    }

    update_option( 'bitesmart_topic_terms_seeded', true );
}
