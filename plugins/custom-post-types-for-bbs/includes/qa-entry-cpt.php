<?php
/**
 * Q&A Entry custom post type.
 *
 * This plugin (Custom Post Types for BBS) owns the CONTENT MODEL only —
 * the post type itself, its meta fields, and attaching it to the Stage and
 * Topic taxonomies. The editing UI (custom/qa-entry-fields, locked into
 * this post type's content template below) and the front-end display block
 * (custom/qa-entry) both live in the separate "Custom Blocks for Be
 * BiteSmart" plugin — see that plugin's src/qa-entry-fields/ and
 * src/qa-entry-display/. That plugin declares this one as a dependency (its
 * "Requires Plugins" header), so WordPress won't let it activate without
 * this plugin also active.
 *
 * Format (simplified 2026-12-28, per Janet): the question (native Title), one
 * complete answer shown after the name of whoever answered it, then optional
 * Educational Resources (links to a page section or another website) and
 * optional Recommended Reading/Watching (links to Guide Chapters), plus
 * Stage/Topic tags and per-language search synonyms. Entries saved before
 * that date may still hold meta for the removed fields (answer type, link
 * destination, chapter link, related links); nothing reads it any more.
 *
 * "Headless" CPT for the same reason as Episode and Resource: no theme in this
 * install to render a standalone permalink page, so it's only ever displayed
 * embedded via custom/qa-entry.
 */

function bitesmart_register_qa_entry_post_type() {
    register_post_type( 'qa_entry', array(
        'labels'              => array(
            'name'          => __( 'Q&A Entries', 'custom-post-types-for-bbs' ),
            'singular_name' => __( 'Q&A Entry', 'custom-post-types-for-bbs' ),
            'add_new_item'  => __( 'Add New Q&A Entry', 'custom-post-types-for-bbs' ),
            'edit_item'     => __( 'Edit Q&A Entry', 'custom-post-types-for-bbs' ),
            'new_item'      => __( 'New Q&A Entry', 'custom-post-types-for-bbs' ),
            'view_item'     => __( 'View Q&A Entry', 'custom-post-types-for-bbs' ),
            'search_items'  => __( 'Search Q&A Entries', 'custom-post-types-for-bbs' ),
            'not_found'     => __( 'No Q&A entries found', 'custom-post-types-for-bbs' ),
            'all_items'     => __( 'All Q&A Entries', 'custom-post-types-for-bbs' ),
        ),
        // 'editor' + 'custom-fields' are both required — see the long
        // comment in episode-cpt.php's 'supports' entry for exactly why
        // (block editor won't load at all without 'editor'; registered meta
        // silently vanishes from REST without 'custom-fields'). Same two
        // gotchas apply here verbatim.
        //
        // The Question itself is the native Title field (same idea as
        // Episode's title = episode title) — everything else is custom meta
        // in the locked custom/qa-entry-fields block below.
        'supports'            => array( 'title', 'editor', 'custom-fields' ),
        'template'            => array(
            array( 'custom/qa-entry-fields' ),
        ),
        'template_lock'       => 'all',
        'public'              => false,
        'publicly_queryable'  => false,
        'show_ui'             => true,
        'show_in_menu'        => true,
        'show_in_admin_bar'   => true,
        'show_in_nav_menus'   => false,
        'exclude_from_search' => true,
        'has_archive'         => false,
        'rewrite'             => false,
        'show_in_rest'        => true, // required for the block editor + REST access
        'rest_base'           => 'qa_entry',
        'menu_icon'           => 'dashicons-editor-help',
        'menu_position'       => 22,
        'capability_type'     => 'post',
    ) );

    // Attaches Q&A Entry to the shared Stage and Topic taxonomies
    // (includes/stage-taxonomy.php and includes/topic-taxonomy.php, this
    // plugin). Requires both to already be registered — see the
    // load-order note in each of those files.
    register_taxonomy_for_object_type( 'stage', 'qa_entry' );
    register_taxonomy_for_object_type( 'topic', 'qa_entry' );

    bitesmart_register_qa_entry_meta();
}
add_action( 'init', 'bitesmart_register_qa_entry_post_type' );

/**
 * The native Title field sits above the locked custom/qa-entry-fields block
 * with nothing visually tying the two together — same placeholder fix as
 * Episode's, see bitesmart_episode_title_placeholder() in episode-cpt.php.
 * Here the title placeholder doubles as an instruction that Title IS the
 * question, not just a label for it.
 */
function bitesmart_qa_entry_title_placeholder( $title, $post ) {
    if ( $post && 'qa_entry' === $post->post_type ) {
        $title = __( 'Type the question here (e.g. "Why does my dog growl at strangers?")', 'custom-post-types-for-bbs' );
    }
    return $title;
}
add_filter( 'enter_title_here', 'bitesmart_qa_entry_title_placeholder', 10, 2 );

/**
 * Only editors who can edit the specific Q&A entry can read/write its meta
 * via REST — matches core's own default post-meta authorization, made
 * explicit since register_post_meta() requires an auth_callback once
 * show_in_rest is set.
 */
function bitesmart_qa_entry_meta_auth_callback( $allowed, $meta_key, $post_id ) {
    return current_user_can( 'edit_post', $post_id );
}

/**
 * Sanitize the per-language Synonyms map — same shape and same reasoning as
 * bitesmart_sanitize_resource_keywords_by_lang() in resource-cpt.php (free-
 * form comma-separated phrases per language, e.g. "growl, growling,
 * snapped, aggressive").
 *
 * @param mixed $value Raw value.
 * @return array<string, string>
 */
function bitesmart_sanitize_qa_entry_synonyms_by_lang( $value ) {
    $clean = array();

    if ( is_array( $value ) ) {
        foreach ( $value as $code => $text ) {
            $code = sanitize_key( $code );
            $text = sanitize_text_field( (string) $text );
            if ( $code && $text !== '' ) {
                $clean[ $code ] = $text;
            }
        }
    }

    return $clean;
}

/**
 * Sanitize an HTML anchor id typed by an editor. Accepts "#my-section" or a
 * whole pasted address and keeps only what follows the "#". Capitalization is
 * kept (no sanitize_title()/sanitize_key()), because ids are case-sensitive.
 *
 * @param mixed $value Raw value.
 * @return string
 */
function bitesmart_sanitize_qa_anchor( $value ) {
    $value = sanitize_text_field( (string) $value );
    $value = preg_replace( '/^.*#/', '', $value );
    return preg_replace( '/\s+/', '', $value );
}

/**
 * Sanitize the Educational Resources list. A row with nothing to link to is
 * dropped, same as bitesmart_sanitize_book_buy_links() (book-cpt.php). Whether
 * the page is still published is checked when the entry is displayed, not here.
 *
 * @param mixed $value Raw value.
 * @return array<int, array{type: string, page_id: int, anchor: string, url: string, label: string}>
 */
function bitesmart_sanitize_qa_educational_resources( $value ) {
    if ( ! is_array( $value ) ) {
        return array();
    }

    $resources = array();
    foreach ( $value as $row ) {
        if ( ! is_array( $row ) ) {
            continue;
        }

        $type    = 'url' === ( $row['type'] ?? '' ) ? 'url' : 'page';
        $page_id = absint( $row['page_id'] ?? 0 );
        $url     = esc_url_raw( $row['url'] ?? '' );

        if ( 'url' === $type ? '' === $url : ! $page_id ) {
            continue;
        }

        $resources[] = array(
            'type'    => $type,
            'page_id' => $page_id,
            'anchor'  => bitesmart_sanitize_qa_anchor( $row['anchor'] ?? '' ),
            'url'     => $url,
            'label'   => sanitize_text_field( $row['label'] ?? '' ),
        );
    }

    return $resources;
}

/**
 * Sanitize the Recommended Reading/Watching list. A row with no chapter picked
 * is dropped.
 *
 * @param mixed $value Raw value.
 * @return array<int, array{chapter_id: int, label: string}>
 */
function bitesmart_sanitize_qa_recommended_chapters( $value ) {
    if ( ! is_array( $value ) ) {
        return array();
    }

    $chapters = array();
    foreach ( $value as $row ) {
        $chapter_id = is_array( $row ) ? absint( $row['chapter_id'] ?? 0 ) : 0;
        if ( ! $chapter_id ) {
            continue;
        }

        $chapters[] = array(
            'chapter_id' => $chapter_id,
            'label'      => sanitize_text_field( $row['label'] ?? '' ),
        );
    }

    return $chapters;
}

/**
 * All custom fields for the Q&A Entry CPT. Native fields (title) need no
 * registration here — only data that doesn't map onto a native post field
 * lives in post meta.
 */
function bitesmart_register_qa_entry_meta() {
    // Shown in bold before the answer ("Dr. Dodman: Yes..."). Free text, so
    // other contributors can be credited. Saved blank means no name is shown.
    register_post_meta( 'qa_entry', '_bitesmart_qa_answered_by', array(
        'type'              => 'string',
        'single'            => true,
        'default'           => 'Dr. Dodman',
        'sanitize_callback' => 'sanitize_text_field',
        'show_in_rest'      => true,
        'auth_callback'     => 'bitesmart_qa_entry_meta_auth_callback',
    ) );

    // The complete answer. Plain text; a blank line starts a new paragraph.
    register_post_meta( 'qa_entry', '_bitesmart_qa_answer_text', array(
        'type'              => 'string',
        'single'            => true,
        'default'           => '',
        'sanitize_callback' => 'sanitize_textarea_field', // preserves line breaks, strips tags
        'show_in_rest'      => true,
        'auth_callback'     => 'bitesmart_qa_entry_meta_auth_callback',
    ) );

    // Links to a page on this site (optionally one section of it) or to
    // another website.
    register_post_meta( 'qa_entry', '_bitesmart_qa_educational_resources', array(
        'type'              => 'array',
        'single'            => true,
        'default'           => array(),
        'sanitize_callback' => 'bitesmart_sanitize_qa_educational_resources',
        'show_in_rest'      => array(
            'schema' => array(
                'type'  => 'array',
                'items' => array(
                    'type'       => 'object',
                    'properties' => array(
                        'type'    => array(
                            'type' => 'string',
                            'enum' => array( 'page', 'url' ),
                        ),
                        'page_id' => array( 'type' => 'integer' ),
                        'anchor'  => array( 'type' => 'string' ),
                        'url'     => array( 'type' => 'string' ),
                        'label'   => array( 'type' => 'string' ),
                    ),
                ),
            ),
        ),
        'auth_callback'     => 'bitesmart_qa_entry_meta_auth_callback',
    ) );

    // Guide Chapters shown under "Recommended Reading/Watching".
    register_post_meta( 'qa_entry', '_bitesmart_qa_recommended_chapters', array(
        'type'              => 'array',
        'single'            => true,
        'default'           => array(),
        'sanitize_callback' => 'bitesmart_sanitize_qa_recommended_chapters',
        'show_in_rest'      => array(
            'schema' => array(
                'type'  => 'array',
                'items' => array(
                    'type'       => 'object',
                    'properties' => array(
                        'chapter_id' => array( 'type' => 'integer' ),
                        'label'      => array( 'type' => 'string' ),
                    ),
                ),
            ),
        ),
        'auth_callback'     => 'bitesmart_qa_entry_meta_auth_callback',
    ) );

    // Per-language search-matching phrases parents might search with (e.g.
    // "growl, growling, snapped, aggressive") — plain internal data, NOT
    // rendered as visible page text, so TranslatePress's normal translation
    // won't pick it up automatically (see the translation caveat in
    // [[be-bitesmart-qa-resource-data-model]]). Same shape as Resource's
    // Keywords field, per Janet's decision when this CPT was scoped.
    register_post_meta( 'qa_entry', '_bitesmart_qa_synonyms_by_lang', array(
        'type'              => 'object',
        'single'            => true,
        'default'           => array(),
        'sanitize_callback' => 'bitesmart_sanitize_qa_entry_synonyms_by_lang',
        'show_in_rest'      => array(
            'schema' => array(
                'type'                 => 'object',
                'additionalProperties' => array( 'type' => 'string' ),
            ),
        ),
        'auth_callback'     => 'bitesmart_qa_entry_meta_auth_callback',
    ) );
}
