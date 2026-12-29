<?php
/**
 * Render callback + shared supporting logic for the "custom/learning-search"
 * block AND its sibling "custom/learning-browse" block
 * (src/learning-browse/learning-browse.php).
 *
 * Placed once per Stage archive page (e.g. /learning/stages/preschool/),
 * with a Stage picked in the block's editor UI (index.js) — see
 * [[be-bitesmart-content-hub-plan]] in memory.
 *
 * UNTIL 2026-08-16 this file's render_learning_search_block() alone
 * produced BOTH (a) a client-side search box AND (b) a paginated "browse
 * everything" list below it. Split into two blocks that day, per Janet: the
 * pooled Guide search page's "All Chapters" browse list was a pointless
 * duplicate of custom/guide-single's own chapter list (at /learning/guide/
 * — see guide-single.php), and on
 * real Stage pages the browse list disappearing while a visitor searched
 * (and being fully rebuilt via innerHTML at JS init) coupled its lifecycle
 * to the search box's for no good reason — she wanted it genuinely
 * persistent and independently stylable instead. render_learning_search_block()
 * below now handles ONLY the search box; render_learning_browse_block()
 * (learning-browse.php) handles the type-filter checkboxes + persistent
 * browse list, as a second block placed alongside this one. BOTH still call
 * bitesmart_build_stage_card_list() below independently (cheap — same
 * transient cache, a hit if the sibling block already populated it for this
 * Stage+language) and BOTH still reuse the same render_qa_entry_block()/
 * render_resource_block()/etc. functions for card HTML — none of that
 * changed, only which block emits which section of markup.
 *
 * Built from the SAME underlying data: every Q&A Entry / Resource / Episode
 * post tagged with this block's Stage, each rendered through an EXISTING
 * render function — render_qa_entry_block() / render_resource_block() (see
 * qa-entry-display.php / resource-display.php) as-is, and, for Episode, the
 * compact render_episode_search_card() (episode-display.php) rather than
 * that file's full video-player render_episode_block() — not reimplemented
 * here. That reuse is deliberate: those functions already call
 * get_the_title() / get_post_meta() the same way any other embedded
 * custom/qa-entry or custom/resource block on the site does, so whatever
 * TranslatePress translation already happens for those blocks elsewhere on
 * the site happens here too, for free, with no separate translation step
 * to build.
 *
 * The search box reuses the exact same rendered card HTML: the full
 * per-Stage list (not just the current page) is embedded once as a
 * <script type="application/json"> blob in the page output (see
 * bitesmart_render_learning_search_data() below), and view.js runs Fuse.js
 * over it entirely in the browser — no REST endpoint, no fetch, no second
 * translation path. A search "result" is just one of these same
 * already-rendered, already-translated card HTML strings being shown.
 *
 * "Show: [x] Video [x] Short Answer [x] Article [x] Image" type-filter
 * checkboxes (see bitesmart_render_learning_search_type_filter() below)
 * render in BOTH this block's AND custom/learning-browse's own output as of
 * 2026-08-16 (own copy each, all checked by default) — Janet wanted the
 * filter usable from the search block alone, without needing the browse
 * block present. view.js and browse.js each keep every copy on the page in
 * sync and both re-apply their own filtering whenever ANY copy changes — one
 * consistent setting, not independently-behaving filters.
 *
 * As of 2026-08-28 this filter runs on the `media_type` taxonomy
 * (Video/Short Answer/Article/Image — see includes/media-type-taxonomy.php
 * in the CPT plugin) instead of post type (Q&A/Resource/Episode/etc.) — a
 * card matches a checked box if it carries ANY of the enabled Media Types,
 * since a single post can carry more than one (see
 * bitesmart_learning_search_media_type_labels() below).
 *
 * Known v1 limitation (confirmed acceptable with Janet): the plain-text
 * search-matching corpus for each card is built from its rendered English
 * HTML, a Q&A Entry's translated text (qa-entry-translations.php), and that
 * entry's per-language Synonyms/Keywords meta. The other card types only have
 * the English and their Synonyms/Keywords: TranslatePress never translates this
 * data, because it's inside a <script> tag. (This used to say it did.)
 */

/**
 * This block renders custom/qa-entry + custom/resource cards by calling
 * render_qa_entry_block()/render_resource_block() directly (see
 * bitesmart_build_stage_card_list() below) rather than through WordPress's
 * normal block-rendering pipeline — necessary, since these cards come from
 * a WP_Query, not from literal custom/qa-entry or custom/resource block
 * markup sitting in this page's content. The cost: WordPress's automatic
 * "scan this page's saved content for which blocks it uses, enqueue their
 * block.json-declared styles" never sees either block as being present, so
 * their own style.css (qa-entry-display/resource-display — the marker-
 * hiding, chevron layout/rotation, etc.) never loads, even though the HTML
 * renders correctly and the shared theme accent-card CSS still applies
 * (that one's enqueued globally regardless of what's on the page). Declare
 * the dependency by hand instead.
 *
 * Hooked to wp_enqueue_scripts (the same early timing WordPress's own
 * automatic per-block enqueue uses), NOT called from inside
 * render_learning_search_block() itself — that function runs during content
 * rendering, well after wp_head() has already printed, so enqueuing there
 * would be too late for the stylesheet to actually end up on the page.
 *
 * generate_block_asset_handle() (same helper already used in
 * site-lang.php's bitesmart_localize_video_language_editors()) gets the
 * exact handle WordPress auto-generated when custom/qa-entry's and
 * custom/resource's block.json were registered on init — no guessing at
 * the handle string.
 *
 * Episode cards (render_episode_search_card() in episode-display.php)
 * mostly reuse custom/qa-entry's own markup/classes rather than
 * custom/episode's, so qa-entry's style handle (enqueued below) covers most
 * of their look — EXCEPT the thumbnail/Q&A-description layout added
 * 2026-08-28 (.episode-search-card-thumbnail/-description), which lives in
 * custom/episode's own style.css instead (episode-display/style.css) — see
 * that file's own comment. That's why 'custom/episode' is now in the array
 * below too, alongside qa-entry/resource, even though this card's markup
 * still isn't custom/episode's own card markup.
 */
function bitesmart_learning_search_enqueue_card_styles() {
    if ( ! function_exists( 'generate_block_asset_handle' ) ) {
        return;
    }
    // custom/learning-browse (learning-browse.php) also renders these same
    // card types (via its own browse list), so it needs this enqueue just
    // as much as custom/learning-search does — see the file-level comment
    // above for the 2026-08-16 split.
    if ( ! has_block( 'custom/learning-search' ) && ! has_block( 'custom/learning-browse' ) ) {
        return;
    }

    foreach ( array( 'custom/qa-entry', 'custom/resource', 'custom/episode' ) as $block_name ) {
        $handle = generate_block_asset_handle( $block_name, 'style' );
        if ( wp_style_is( $handle, 'registered' ) ) {
            wp_enqueue_style( $handle );
        }
    }
}
add_action( 'wp_enqueue_scripts', 'bitesmart_learning_search_enqueue_card_styles' );

/**
 * Bump a generation counter used in transient cache keys — the simplest way
 * to invalidate every cached Stage+language card list at once without a
 * wildcard transient delete (WordPress has no such API; transients are just
 * prefixed options). Old-generation transients are simply never read again
 * and expire on their own via the max lifetime passed to set_transient().
 */
function bitesmart_stage_cards_bump_generation() {
    $gen = (int) get_option( 'bitesmart_stage_cards_gen', 1 );
    update_option( 'bitesmart_stage_cards_gen', $gen + 1, false );
}

/**
 * Clear WP Super Cache's saved copies of the pages that show questions, so an
 * edit shows right away. By itself it only clears the edited question's own
 * page, and the lists stay old until their saved copies expire.
 *
 * Only these pages, not the whole cache, so an edit doesn't make the server
 * rebuild the rest of the site. The Guide page is left out unless asked for: it
 * lists chapters, not questions, and is slow to rebuild. Pages are found by
 * their blocks, so new ones are included automatically.
 *
 * @param bool          $with_guide Also clear the Guide page.
 * @param string[]|null $locales    TranslatePress codes, '' for English. All by default.
 */
function bitesmart_clear_card_list_pages( $with_guide = false, $locales = null ) {
    if ( ! function_exists( 'wpsc_delete_url_cache' ) || ! function_exists( 'get_supercache_dir' ) ) {
        return; // WP Super Cache is off
    }
    if ( null === $locales ) {
        $translated = function_exists( 'trp_get_languages' ) ? array_keys( trp_get_languages( 'nodefault' ) ) : array();
        $locales    = array_merge( array( '' ), $translated );
    }

    foreach ( get_posts( array( 'post_type' => 'page', 'numberposts' => -1 ) ) as $page ) {
        if ( ! has_block( 'custom/learning-search', $page ) && ! has_block( 'custom/learning-browse', $page ) && ! has_block( 'custom/qa-entry', $page ) ) {
            continue;
        }
        if ( ! $with_guide && str_contains( $page->post_content, '"stageSlug":"guide"' ) ) {
            continue;
        }
        $url = get_permalink( $page );
        foreach ( $locales as $locale ) {
            wpsc_delete_url_cache( $locale ? bitesmart_trp_url( $url, $locale ) : $url );
        }
    }
}

/**
 * The same, once, at the end of the request: the editor saves a question's
 * answer and topics after save_post, so clearing sooner could save the old
 * version again.
 *
 * @param bool $with_guide Also clear the Guide page.
 */
function bitesmart_clear_card_list_pages_later( $with_guide = false ) {
    static $scheduled = false, $guide = false;
    $guide = $guide || $with_guide;

    if ( ! $scheduled ) {
        $scheduled = true;
        add_action( 'shutdown', function () use ( &$guide ) {
            bitesmart_clear_card_list_pages( $guide );
        } );
    }
}

/**
 * Invalidate the cache when a Q&A Entry, Resource, Episode, or Guide Chapter
 * is saved (including status transitions — draft/publish/trash all fire
 * save_post) or when its Stage/Topic terms change independently of a full
 * save (e.g. quick-edit). Episode is included because it's shown in this
 * list too now — see render_episode_search_card() in episode-display.php
 * and its use in bitesmart_build_stage_card_list() below. Guide Chapter is
 * still included, kept on save_post_guide_chapter, because a chapter save
 * still needs to invalidate the pooled Guide-pseudo-stage list (see
 * render_guide_chapter_pooled_card() in guide-chapter-display.php and the
 * `'guide' === $stage_slug` branch in bitesmart_build_stage_card_list()
 * below) — as of 2026-09-04 that pooled branch is the ONLY place a chapter
 * still appears here (removed from every REAL Stage's list + the 'all'
 * pseudo-stage that same day, Janet's call: chapters will be linked out from
 * a Q&A Entry instead of surfacing directly in mixed search/browse results,
 * same shape as Book/Coloring Book below). The pooled branch has no
 * tax_query at all (queries every published chapter unconditionally, see
 * that function's own comment) — Stage/Topic term changes on a chapter no
 * longer change which list it appears in the way they still do for Q&A
 * Entry/Resource/Episode, so bitesmart_stage_cards_maybe_bump_terms()
 * bumping on a chapter's Stage/Topic edit is now harmless overinvalidation
 * for that post type specifically, not load-bearing, not worth
 * special-casing out of a hook three other post types still need. Book and
 * Coloring Book are deliberately NOT included at all (Book removed
 * 2026-08-28, Coloring Book removed 2026-08-30, both were here for the same
 * reason Guide Chapter used to be) — neither post type appears in this
 * search/browse list in ANY form any more, see
 * bitesmart_build_stage_card_list() below, so saving one has nothing left
 * here to invalidate. All three CPTs themselves are untouched; Book links
 * out to a separate books page, Coloring Book is being folded into one Q&A
 * Entry, and Guide Chapter is headed the same way (Janet's calls).
 */
function bitesmart_stage_cards_maybe_bump( $post_id, $post = null ) {
    $post_type = $post ? $post->post_type : get_post_type( $post_id );
    if ( in_array( $post_type, array( 'qa_entry', 'resource', 'episode', 'guide_chapter' ), true ) ) {
        bitesmart_stage_cards_bump_generation();
        // A chapter's title also shows in the questions that link to it, so
        // both kinds of page are cleared then.
        bitesmart_clear_card_list_pages_later( 'guide_chapter' === $post_type );
    }
}
add_action( 'save_post_qa_entry', 'bitesmart_stage_cards_maybe_bump', 10, 2 );
add_action( 'save_post_resource', 'bitesmart_stage_cards_maybe_bump', 10, 2 );
add_action( 'save_post_episode', 'bitesmart_stage_cards_maybe_bump', 10, 2 );
add_action( 'save_post_guide_chapter', 'bitesmart_stage_cards_maybe_bump', 10, 2 );
add_action( 'delete_post', 'bitesmart_stage_cards_maybe_bump' );

function bitesmart_stage_cards_maybe_bump_terms( $object_id, $terms, $tt_ids, $taxonomy ) {
    // 'series' is included because it feeds an Episode card's "Watch
    // Episode" link (bitesmart_episode_anchor_id() in episode-display.php)
    // — changing it changes that rendered href, even though nothing about
    // it is visible page text. 'media_type' is included (2026-08-28) because
    // it now drives which "Filter by type" checkbox(es) a card matches — see
    // bitesmart_build_stage_card_list()'s 'mediaTypes' below. 'guide_section'
    // is included (also 2026-08-28) for a different consumer entirely:
    // bitesmart_get_guide_chapters_with_sections() (guide-chapter-display.php)
    // reuses this SAME generation counter for its own persistent cache of a
    // chapter's Section grouping (the Guide page's Table of Contents +
    // Section headings), and that cache needs to invalidate on a Section
    // term change too — a quick-edit that only touches taxonomy terms never
    // fires save_post, so bitesmart_stage_cards_maybe_bump() alone wouldn't
    // catch it.
    if ( in_array( $taxonomy, array( 'stage', 'topic', 'series', 'media_type', 'guide_section' ), true ) ) {
        bitesmart_stage_cards_maybe_bump( $object_id );
    }
}
add_action( 'set_object_terms', 'bitesmart_stage_cards_maybe_bump_terms', 10, 4 );

// A renamed topic: visitors see the name in the "Filter by topic" list.
add_action( 'edited_topic', 'bitesmart_clear_card_list_pages_later', 10, 0 );

/**
 * Per-language search-matching Synonyms/Keywords for one post, plain
 * string, '' if none filled in for that language. Reads whichever of the
 * per-language meta keys applies to the post's type — Q&A Entry's
 * (`_bitesmart_qa_synonyms_by_lang`), Episode's
 * (`_bitesmart_episode_keywords_by_lang`, added 2026-08-13) and Guide
 * Chapter's (`_bitesmart_chapter_keywords_by_lang`) all feed this exact
 * same mechanism, so a Synonyms/Keywords match works identically for all
 * three — this already covers Episode and Guide Chapter, not just Q&A
 * Entry, with no extra wiring. Episode's and Guide Chapter's fields were
 * labeled "Keywords" in the editing UI until 2026-08-28, when they were
 * relabeled "Synonyms" to match Q&A Entry's naming (meta keys unchanged).
 * Resource keeps the "Keywords" label (a deliberately different field, not
 * renamed). Book's (`_bitesmart_book_keywords_by_lang`) was mapped here
 * until 2026-08-28, when book posts were removed from this search list
 * entirely — see bitesmart_build_stage_card_list() below; the meta field
 * itself was deleted outright on 2026-08-30 (no longer exists on the
 * `book` CPT at all — see [[be-bitesmart-book-cpt-status]] in memory).
 * Coloring Book's (`_bitesmart_coloring_book_keywords_by_lang`) was mapped
 * here until 2026-08-30, when coloring_book posts were removed from this
 * search list too — see bitesmart_build_stage_card_list() below; the meta
 * field itself was deleted outright the same day, along with the rest of
 * Coloring Book's search-only plumbing (Stage/Media Type taxonomy
 * attachment, the "Search Keywords" editing UI section, the orphaned
 * render_coloring_book_search_card()) — see [[be-bitesmart-coloring-book-status]]
 * in memory.
 *
 * @param int    $post_id Post ID.
 * @param string $type    'qa_entry', 'resource', 'episode', or 'guide_chapter'.
 * @param string $lang    Short language code.
 * @return string
 */
function bitesmart_stage_card_keywords( $post_id, $type, $lang ) {
    $meta_keys = array(
        'qa_entry'      => '_bitesmart_qa_synonyms_by_lang',
        'resource'      => '_bitesmart_resource_keywords_by_lang',
        'episode'       => '_bitesmart_episode_keywords_by_lang',
        'guide_chapter' => '_bitesmart_chapter_keywords_by_lang',
    );

    if ( ! isset( $meta_keys[ $type ] ) ) {
        return '';
    }

    $by_lang = get_post_meta( $post_id, $meta_keys[ $type ], true );
    if ( ! is_array( $by_lang ) ) {
        return '';
    }

    return isset( $by_lang[ $lang ] ) ? (string) $by_lang[ $lang ] : '';
}

/**
 * Cache-key ingredient covering the render TEMPLATES themselves, not just
 * content — bitesmart_stage_cards_gen (bumped by save_post/set_object_terms,
 * see above) only tracks Q&A/Resource CONTENT changes. Without this, editing
 * render_qa_entry_block()/render_resource_block() (e.g. the accent-card
 * styling, or the <details>/<summary> chevron) would leave the OLD rendered
 * HTML sitting in cache indefinitely, since nothing about a template edit
 * touches a post or its terms. Using each file's mtime means any future
 * template change auto-invalidates this cache too, with nothing to remember
 * to bump by hand.
 *
 * @return string
 */
function bitesmart_stage_cards_template_version() {
    $files = array(
        __DIR__ . '/../qa-entry-display/qa-entry-display.php',
        __DIR__ . '/../qa-entry-display/qa-entry-translations.php', // the translated text in each card's searchText
        __DIR__ . '/../resource-display/resource-display.php',
        __DIR__ . '/../episode-display/episode-display.php', // holds render_episode_search_card() too, not just render_episode_block()
        __DIR__ . '/../guide-chapter-display/guide-chapter-display.php', // holds render_guide_chapter_pooled_card() too, not just bitesmart_render_guide_chapter_row() (render_guide_chapter_search_card(), the old real-Stage teaser, was deleted outright 2026-09-04 along with the listing it belonged to)
        __DIR__ . '/../guide-chapter-display/video-title-card.php', // the video title card inside guide chapter cards
        __DIR__ . '/../includes/site-lang.php', // the EN/ES video picker inside guide chapter cards
        __FILE__, // this file's own bitesmart_build_stage_card_list() builds each card's SHAPE (id/type/mediaTypes/html/searchText), not just its 'html' — added 2026-08-28 when 'mediaTypes' was added, after a stale-cache Undefined-array-key warning on 'mediaTypes' surfaced: a cache built by the OLD version of this function (no 'mediaTypes' key) was still valid by generation-counter/other-templates' mtimes, so it kept being served as-is. Same reasoning as every other file in this array, just easy to miss since this file authors the array shape rather than any one card's HTML.
    );
    // book-display.php and coloring-book-display.php deliberately NOT in
    // this list — neither book nor coloring_book posts appear in this
    // search/browse list at all any more, see bitesmart_build_stage_card_list()
    // below. render_book_search_card() (book-display.php) and
    // render_coloring_book_search_card() (coloring-book-display.php) — the
    // functions this comment used to reference — were both deleted outright
    // on 2026-08-30 (Book's the same day it was removed from this list,
    // 2026-08-28; Coloring Book's on its own removal day) — neither file has
    // anything search-related left in it.

    $stamps = array_map(
        function ( $file ) {
            return file_exists( $file ) ? filemtime( $file ) : 0;
        },
        $files
    );

    return implode( '-', $stamps );
}

/**
 * What the Stage and All Resources pages search and list. Only Q&A Entries for
 * now (2026-12-28, per Janet). To bring back the others, add 'episode' and/or
 * 'resource': everything they need is still in place. The Guide page isn't
 * affected; it always lists guide chapters.
 */
const BITESMART_STAGE_CARD_POST_TYPES = array( 'qa_entry' );

/**
 * The After a Bite page. It's picked in the block's Stage dropdown like the
 * others, but lists the questions with the Topic of the same slug, whose
 * visible name is "Why dog bites matter" (2026-12-28, per Janet: it isn't a
 * stage of childhood). The After A Bite Stage term exists only for that dropdown.
 */
const BITESMART_AFTER_BITE_SLUG = 'after-a-bite';

/**
 * Build (or fetch from cache) the full, ordered list of rendered cards for
 * one Stage, in the current request's language. Every published post of the
 * types in BITESMART_STAGE_CARD_POST_TYPES (above) tagged with $stage_slug,
 * alphabetical by title. Notes below about Episode and Resource apply when
 * they're included.
 * Book is deliberately EXCLUDED (removed 2026-08-28, Janet's call) — the
 * `book` CPT itself still exists (now organized on its own Books page via
 * custom/books-list, grouped by Audience — see [[be-bitesmart-book-cpt-status]]
 * in memory), but its old compact search-card render function,
 * render_book_search_card(), was deleted outright on 2026-08-30 along with
 * everything else that only existed for this search listing. Coloring Book
 * is likewise EXCLUDED (removed 2026-08-30, Janet's call) — the
 * `coloring_book` CPT and its `custom/coloring-book`/`custom/coloring-books-list`
 * display blocks are untouched, but Janet's plan is to fold coloring books
 * under one Q&A Entry instead of surfacing individual coloring-book cards in
 * search/browse results; its old compact search-card render function,
 * render_coloring_book_search_card(), was also deleted outright the same
 * day, same as Book's — see [[be-bitesmart-coloring-book-status]] in memory.
 * Guide Chapter is EXCLUDED here the same way, same reason, as of
 * 2026-09-04 (Janet's call: chapters will be linked out from a Q&A Entry
 * instead of appearing directly in this mixed search/browse listing) — its
 * old compact-teaser render function, render_guide_chapter_search_card()
 * (guide-chapter-display.php), was deleted outright the same day (a
 * same-day follow-up, once nothing came to reuse it), same as Book's/
 * Coloring Book's own search cards eventually were. Episode is included as a compact
 * Question/title card (see render_episode_search_card() in
 * episode-display.php), not its full video-player embed — Episodes already
 * default to the Preschool stage term on save (see episode-cpt.php), so
 * this "just works" for the Preschool page's search/browse list without any
 * extra tagging.
 *
 * Guide Chapter does still appear, but ONLY on the pooled Guide pseudo-stage
 * (`'guide' === $stage_slug`, its own query branch below, untouched by the
 * 2026-09-04 change above) — every published chapter, ordered by Chapter
 * Number (added 2026-08-28) so this array's own order matches the Guide's
 * own page, rendered as the FULL accordion row (see
 * render_guide_chapter_pooled_card() in guide-chapter-display.php), not a
 * teaser — see [[be-bitesmart-guide-cpt-plan]] in memory for the full "why".
 * That page (`/learning/guide/`) is the chapters' own dedicated hub, not a
 * mixed-content listing, so it was deliberately left out of the 2026-09-04
 * removal — see [[be-bitesmart-search-status]] in memory for that decision.
 *
 * $stage_slug === 'guide' (the pooled multi-Guide search page) is handled
 * as its own query branch below, NOT via the normal tax_query path — an
 * earlier version tried to make every chapter carry a "Guide" pseudo-stage
 * TERM so the normal tax_query path could return them "for free", but that
 * depended on wp_set_object_terms() actually being called for a chapter's
 * Stage at least once, which only happens if an editor touches that
 * post's Stage panel at all — a brand-new chapter whose Stage panel is
 * never opened never gets the term applied, so it silently never showed up
 * on the pooled page (real bug Janet hit and diagnosed herself). Querying
 * `post_type => 'guide_chapter'` directly with no tax_query at all is both
 * simpler and can't have that failure mode — EVERY published chapter shows
 * on the pooled page unconditionally, full stop, nothing to tag or forget
 * to tag. The "Guide" Stage TERM itself still exists
 * (bitesmart_seed_guide_stage_term(), stage-taxonomy.php) purely so it's
 * selectable in custom/learning-search's own Stage dropdown (index.js) —
 * it's just no longer read by this query, and (as of 2026-09-04) no longer
 * read by the real-Stage branch below either, since guide_chapter isn't in
 * that branch's post_type array any more — a chapter's own Stage taxonomy
 * terms are now unused by this file entirely, left attached
 * (register_taxonomy_for_object_type() in guide-chapter-cpt.php) rather than
 * un-registered; worth a look if that's ever cleaned up.
 *
 * $stage_slug === 'all' (2026-08-30, the "All Stages" pseudo-stage — see
 * [[be-bitesmart-content-hub-plan]] in memory for why this was originally
 * deferred and later built) is its own query branch too, same idea as
 * 'guide': every published post of these types, but with NO tax_query,
 * rather than a real 'all' term ever being applied to content. guide_chapter
 * is NOT one of these types (see the 2026-09-04 exclusion above) — the
 * pooled-accordion render only applies via the 'guide' branch specifically.
 *
 * @param string $stage_slug Stage taxonomy term slug.
 * @param string $lang       Short language code (bitesmart_site_lang_code()).
 * @return array<int, array{id:int, type:string, mediaTypes:array<int,string>, topics:array<int,int>, html:string, searchText:string}>
 */
function bitesmart_build_stage_card_list( $stage_slug, $lang ) {
    $gen = (int) get_option( 'bitesmart_stage_cards_gen', 1 );
    $cache_key = 'bitesmart_stage_cards_' . md5( $stage_slug . '|' . $lang . '|' . $gen . '|' . bitesmart_stage_cards_template_version() );

    $cached = get_transient( $cache_key );
    if ( is_array( $cached ) ) {
        return $cached;
    }

    if ( 'guide' === $stage_slug ) {
        // Every published chapter, unconditionally — see the header
        // comment above for why this bypasses tax_query entirely rather
        // than filtering by a "Guide" pseudo-stage term. Ordered by
        // Chapter Number (same numeric-cast meta_query shape
        // bitesmart_get_guide_chapters_with_sections() uses,
        // guide-chapter-display.php) — NOT title (was, before 2026-08-28) —
        // so this array's own order matches the Guide's own page. Janet:
        // "when the search gets a match... it returns the chapters in
        // reverse order... is there a way so that if theres a match, it
        // shows in the chapter order for the guide page." Fuse.js still
        // ranks live search results by relevance score, not plain array
        // order, so view.js's render() ALSO re-sorts matches back to this
        // array's own order (via each result's refIndex) specifically for
        // stage_slug === 'guide' — see that function's own comment for why
        // this PHP-side ordering alone wasn't enough.
        $query = new WP_Query( array(
            'post_type'      => 'guide_chapter',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'no_found_rows'  => true,
            'meta_query'     => array(
                'number_clause' => array(
                    'key'     => '_bitesmart_chapter_number',
                    'type'    => 'NUMERIC',
                    'compare' => 'EXISTS',
                ),
            ),
            'orderby'        => array( 'number_clause' => 'ASC' ),
        ) );
    } elseif ( 'all' === $stage_slug ) {
        // "All Stages" pseudo-stage (bitesmart_seed_all_stages_pseudo_term(),
        // stage-taxonomy.php): same post types as the real-Stage branch
        // below, but no tax_query at all, so this pulls every published
        // post of these types regardless of Stage tagging (including any
        // untagged post) — lets a visitor browse/search everything without
        // picking a stage first. guide_chapter deliberately NOT included
        // (removed 2026-09-04, same as the real-Stage branch below) — see
        // this function's own docblock.
        $query = new WP_Query( array(
            'post_type'      => BITESMART_STAGE_CARD_POST_TYPES,
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'orderby'        => 'title',
            'order'          => 'ASC',
            'no_found_rows'  => true,
        ) );
    } else {
        $query = new WP_Query( array(
            'post_type'      => BITESMART_STAGE_CARD_POST_TYPES,
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'orderby'        => 'title',
            'order'          => 'ASC',
            'no_found_rows'  => true,
            'tax_query'      => array(
                array(
                    'taxonomy' => BITESMART_AFTER_BITE_SLUG === $stage_slug ? 'topic' : 'stage',
                    'field'    => 'slug',
                    'terms'    => $stage_slug,
                ),
            ),
        ) );
    }

    // TranslatePress translates the cards after this, on their way to the
    // visitor, so 'html' is in English here and searching needs the
    // translations added.
    $translated = bitesmart_qa_entries_translated_text(
        wp_list_pluck( wp_list_filter( $query->posts, array( 'post_type' => 'qa_entry' ) ), 'ID' ),
        $lang
    );

    $cards = array();

    foreach ( $query->posts as $post ) {
        if ( 'qa_entry' === $post->post_type ) {
            $html = render_qa_entry_block( array( 'entryId' => $post->ID ) );
        } elseif ( 'resource' === $post->post_type ) {
            $html = render_resource_block( array( 'resourceId' => $post->ID ) );
        } elseif ( 'guide_chapter' === $post->post_type ) {
            // Full accordion row — the only query branch that can ever
            // return a guide_chapter post is the pooled Guide pseudo-stage
            // ('guide' === $stage_slug above), where every result IS a
            // chapter, so this is always render_guide_chapter_pooled_card(),
            // never the old real-Stage teaser (removed 2026-09-04, see this
            // function's own docblock).
            $html = render_guide_chapter_pooled_card( array( 'chapterId' => $post->ID ) );
        } else {
            $html = render_episode_search_card( array( 'episodeId' => $post->ID ) );
        }

        if ( ! $html ) {
            continue; // shouldn't happen for a just-queried published post, but render_*_block() can still return '' defensively.
        }

        $keywords    = bitesmart_stage_card_keywords( $post->ID, $post->post_type, $lang );
        $search_text = trim( wp_strip_all_tags( $html ) . ' ' . ( $translated[ $post->ID ] ?? '' ) . ' ' . $keywords );

        // Media Type slugs (Video/Short Answer/Article/Image — see
        // includes/media-type-taxonomy.php in the CPT plugin), 2026-08-28.
        // This is what the "Filter by type" checkboxes now match against
        // (bitesmart_render_learning_search_type_filter() below and
        // getEnabledTypes() in view.js/browse.js) — replaces the OLD filter,
        // which matched on $post->post_type directly. 'type' (post type) is
        // kept on the card too, since bitesmart_stage_card_keywords() above
        // still needs it and it costs nothing extra to carry.
        //
        // Skipped for post types that don't use Media Type (Q&A Entry, since
        // 2026-12-28): terms saved before it was detached are still in the
        // database and would otherwise still count. A card with no Media Type
        // is never hidden by the filter (view.js/browse.js).
        $media_types = is_object_in_taxonomy( $post->post_type, 'media_type' )
            ? wp_get_post_terms( $post->ID, 'media_type', array( 'fields' => 'slugs' ) )
            : array();
        if ( is_wp_error( $media_types ) ) {
            $media_types = array();
        }

        $cards[] = array(
            'id'         => $post->ID,
            'type'       => $post->post_type,
            'mediaTypes' => $media_types,
            'topics'     => bitesmart_stage_card_topic_ids( $post ),
            'html'       => $html,
            'searchText' => $search_text,
        );
    }

    // Cached for up to a day as a safety net even if a bump somehow got
    // missed — the generation counter is what actually keeps this fresh in
    // the normal case (a new generation means a brand new cache key).
    set_transient( $cache_key, $cards, DAY_IN_SECONDS );

    return $cards;
}

/**
 * IDs of the Topics a card's post has, for the "Filter by topic" checkboxes.
 * IDs, not names or slugs, so renaming a topic can't leave cached cards stale.
 *
 * @param WP_Post $post
 * @return array<int, int>
 */
function bitesmart_stage_card_topic_ids( WP_Post $post ) {
    if ( ! is_object_in_taxonomy( $post->post_type, 'topic' ) ) {
        return array();
    }
    $topics = get_the_terms( $post, 'topic' );
    return is_array( $topics ) ? wp_list_pluck( $topics, 'term_id' ) : array();
}

/**
 * The inline search-data blob view.js reads to build its Fuse.js index —
 * every card for this Stage (not just the current browse page), since
 * search has to be able to find anything on any page. Deliberately NOT a
 * REST endpoint / fetch() call: embedding it directly in the page's own
 * HTML means it's already in the language the page rendered in (see file
 * header) and costs no extra request.
 *
 * @param array  $cards      From bitesmart_build_stage_card_list().
 * @param string $instance_id Unique-per-block-instance DOM id.
 */
function bitesmart_render_learning_search_data( array $cards, $instance_id ) {
    $payload = array_map(
        function ( $card ) {
            return array(
                'id'         => $card['id'],
                'type'       => $card['type'],
                // '?? array()' guards a stale transient cache built by an
                // older version of bitesmart_build_stage_card_list() that
                // predates this key — see bitesmart_stage_cards_template_version()'s
                // 2026-08-28 comment. Without it, a stale card would embed
                // no 'mediaTypes' at all in this page's JSON blob, and
                // view.js/browse.js's card.mediaTypes.some(...) would throw
                // in the browser (TypeError: Cannot read properties of
                // undefined) instead of just treating that card as
                // type-less.
                'mediaTypes' => $card['mediaTypes'] ?? array(),
                'topics'     => $card['topics'],
                'html'       => $card['html'],
                'searchText' => $card['searchText'],
            );
        },
        $cards
    );
    ?>
    <script type="application/json" id="<?php echo esc_attr( $instance_id ); ?>-data" class="learning-search-data">
        <?php
        // JSON_HEX_TAG escapes < and > (as < / >) so a card's
        // rendered HTML — which is what most of this payload consists of —
        // can never accidentally close this <script> tag early, even in
        // the unlikely event some content literally contains "</script>".
        echo wp_json_encode( $payload, JSON_HEX_TAG );
        ?>
    </script>
    <?php
}

/**
 * Media Type slug => checkbox label, in the fixed order the type-filter
 * checkboxes always render — see bitesmart_render_learning_search_type_filter()
 * below. Replaces the OLD per-post-type label map (Q&A/Resources/Episodes/
 * etc.) as of 2026-08-28 — the filter now runs on the `media_type` taxonomy
 * (includes/media-type-taxonomy.php, CPT plugin) instead of post type, so a
 * card can match more than one checkbox. Q&A Entries carry no Media Type and
 * always show. One place to add a label
 * if a new Media Type term is ever added to
 * bitesmart_seed_media_type_terms().
 *
 * @return array<string, string> Term slug => label.
 */
function bitesmart_learning_search_media_type_labels() {
    return array(
        'video'        => __( 'Video', 'custom-blocks' ),
        'short-answer' => __( 'Short Answer', 'custom-blocks' ),
        'article'      => __( 'Article', 'custom-blocks' ),
        'image'        => __( 'Image', 'custom-blocks' ),
    );
}

/**
 * "Show: [x] Video [x] Short Answer [x] Article [x] Image" checkboxes — all
 * checked by default, unchecking one hides any card that carries ONLY
 * unchecked types from BOTH the live Fuse.js search results AND the browse
 * list below (view.js/browse.js each read these via
 * .learning-search-type-checkbox/data-type). Deliberately JS-only, same as
 * the search box itself doing nothing without JS — no server-side GET-param
 * fallback, so as not to duplicate the filtering logic in two places for a
 * feature that's an enhancement on top of an already fully-JS-dependent
 * live search.
 *
 * Called from custom/learning-search's render callback only as of
 * 2026-08-28 — briefly called from BOTH custom/learning-search's and
 * custom/learning-browse's render callbacks between 2026-08-16 and
 * 2026-08-28 (each independently, own copy), but once the browse list
 * started auto-hiding while a search is active (see view.js's
 * setPersistentListsHidden()), a visitor could see this same checkbox row
 * rendered twice on one Stage page (once above the search results, again
 * above the now-hidden browse list) — the search block's copy is the only
 * one still needed, so custom/learning-browse's copy was dropped. The
 * legend text stays deliberately generic ("Filter by type", not "...the
 * list below...") since it still affects two blocks even though it only
 * renders in one of them. view.js's getEnabledTypes()/syncTypeCheckboxes()
 * and browse.js's own copies still read/sync checkboxes page-wide (not
 * scoped to "this block's own"), so browse.js's filtering keeps working
 * correctly off this one remaining copy with no code changes needed there.
 *
 * Only rendered when this Stage actually has 2+ distinct Media Types present
 * across its cards — a single checkbox with nothing to compare against isn't
 * a useful filter, and no checkboxes at all when $cards is empty (nothing to
 * filter).
 *
 * @param array<int, array{id:int, type:string, mediaTypes:array<int,string>, html:string, searchText:string}> $cards
 * @return void
 */
function bitesmart_render_learning_search_type_filter( array $cards ) {
    // array_map() with a '?? array()' fallback rather than
    // wp_list_pluck( $cards, 'mediaTypes' ) — wp_list_pluck() reads
    // $item['mediaTypes'] directly with no isset() guard, which throws an
    // "Undefined array key" warning against a stale transient cache built by
    // an older version of bitesmart_build_stage_card_list() that predates
    // this key (see bitesmart_stage_cards_template_version()'s own
    // 2026-08-28 comment on why that shouldn't happen going forward, but
    // this is a free extra guard against the same class of bug next time a
    // card field is added). array() prepended as a guaranteed first argument
    // to array_merge() — array_merge(...$x) with an empty $cards (nothing
    // added for this Stage yet) would otherwise spread to zero arguments,
    // which throws ArgumentCountError in PHP 8.
    $present_types = array_unique( array_merge( array(), ...array_map(
        function ( $card ) {
            return $card['mediaTypes'] ?? array();
        },
        $cards
    ) ) );
    if ( count( $present_types ) < 2 ) {
        return;
    }

    ?>
    <?php /* Padding lives on THIS wrapper (.custom-block-filter-bar, the theme's shared-block-styles.css — see that file, shared with custom/guide-single's/custom/learning-*'s own "Show: Video/Text" bar), not the <fieldset> below — keeping the vertical spacing here rather than on the fieldset avoids fighting a <fieldset>'s own UA-default padding/border box model. */ ?>
    <div class="learning-search-type-filter-wrap custom-block-filter-bar">
        <fieldset class="learning-search-type-filter">
            <legend class="learning-search-type-filter-legend custom-block-filter-bar-legend"><?php esc_html_e( 'Filter by type', 'custom-blocks' ); ?></legend>
            <?php foreach ( bitesmart_learning_search_media_type_labels() as $type => $label ) : ?>
                <?php if ( in_array( $type, $present_types, true ) ) : // don't offer an "Image" checkbox on a Stage with none, etc. ?>
                    <label class="learning-search-type-toggle">
                        <input type="checkbox" class="learning-search-type-checkbox" data-type="<?php echo esc_attr( $type ); ?>" checked>
                        <?php echo esc_html( $label ); ?>
                    </label>
                <?php endif; ?>
            <?php endforeach; ?>
        </fieldset>
    </div>
    <?php
}

/**
 * "Filter by topic": a button that opens a list of topics to check off. With
 * nothing checked everything shows; otherwise a card shows if it has ANY
 * checked topic. (The type filter above works the other way round: all checked
 * at first, uncheck to hide.) It narrows both the search results and the
 * custom/learning-browse list; see src/shared/topic-filter.js.
 *
 * Only offers topics that this page's cards have, and only shows when there are
 * two or more. Starts hidden, because it needs JS; view.js shows it, and during
 * a search narrows it to the topics of the questions found.
 *
 * @param array  $cards       From bitesmart_build_stage_card_list().
 * @param string $instance_id Unique-per-block-instance DOM id.
 */
function bitesmart_render_learning_search_topic_filter( array $cards, $instance_id ) {
    $counts = array_count_values( array_merge( array(), ...array_column( $cards, 'topics' ) ) );
    if ( count( $counts ) < 2 ) {
        return;
    }

    $topics = get_terms( array(
        'taxonomy' => 'topic',
        'include'  => array_keys( $counts ),
        'orderby'  => 'name',
    ) );
    if ( is_wp_error( $topics ) ) {
        return;
    }

    $panel_id = $instance_id . '-topics';
    ?>
    <div class="learning-search-topic-filter" hidden>
        <div class="learning-search-topic-controls">
            <button type="button" class="learning-search-topic-toggle" aria-expanded="false" aria-controls="<?php echo esc_attr( $panel_id ); ?>">
                <span><?php esc_html_e( 'Filter by topic', 'custom-blocks' ); ?></span><span class="learning-search-topic-count"></span>
                <svg class="learning-search-topic-chevron" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false">
                    <polyline points="6 9 12 15 18 9" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"></polyline>
                </svg>
            </button>
            <button type="button" class="learning-search-topic-clear" hidden><?php esc_html_e( 'Clear topics', 'custom-blocks' ); ?></button>
        </div>
        <fieldset class="learning-search-topic-panel" id="<?php echo esc_attr( $panel_id ); ?>" hidden>
            <legend class="learning-search-topic-legend"><?php esc_html_e( 'Show questions about', 'custom-blocks' ); ?></legend>
            <?php foreach ( $topics as $topic ) : ?>
                <label class="learning-search-topic-option">
                    <?php /* autocomplete="off" stops Firefox from restoring old checks on reload. */ ?>
                    <input type="checkbox" class="learning-search-topic-checkbox" value="<?php echo esc_attr( $topic->term_id ); ?>" autocomplete="off">
                    <span><span><?php echo esc_html( $topic->name ); ?></span> <span class="learning-search-topic-total">(<?php echo (int) $counts[ $topic->term_id ]; ?>)</span></span>
                </label>
            <?php endforeach; ?>
        </fieldset>
    </div>
    <?php
}

/**
 * All 9 hidden, TranslatePress-translatable status/pagination strings, in
 * one place — same technique as bitesmart_render_video_lang_name_templates()
 * and friends in site-lang.php: dynamic JS-built strings aren't reliably
 * translatable by TranslatePress, but static rendered HTML (even
 * display:none) is, since TP translates whatever text renders on the page.
 * Split from a single always-emit-everything function into a catalog +
 * bitesmart_render_learning_search_strings() (below) on 2026-08-16, when
 * search-only vs. browse-only keys ended up needing to live in two
 * DIFFERENT blocks' output (custom/learning-search vs.
 * custom/learning-browse) — this catalog is the one place the actual
 * English/translator text lives, so neither block's copy can drift from
 * the other's.
 *
 * @return array<string, string> Key => already-translated (esc_html__()) text.
 */
function bitesmart_learning_search_string_catalog() {
    return array(
        'no-results'              => esc_html__( 'No matches found for "{query}".', 'custom-blocks' ),
        'no-results-topics'       => esc_html__( 'No matches found for "{query}" in the selected topics.', 'custom-blocks' ),
        'results-count-one'       => esc_html__( '1 result', 'custom-blocks' ),
        'results-count-other'     => esc_html__( '{count} results', 'custom-blocks' ),
        'browse-empty-filtered'   => esc_html__( 'Nothing matches the selected filters.', 'custom-blocks' ),
        'browse-prev'             => esc_html__( 'Previous', 'custom-blocks' ),
        'browse-next'             => esc_html__( 'Next', 'custom-blocks' ),
        'browse-page-status'      => esc_html__( 'Page {current} of {total}', 'custom-blocks' ),
        'browse-pagination-label' => esc_html__( 'Questions & Resources pages', 'custom-blocks' ),
    );
}

/**
 * Emits only the requested subset of bitesmart_learning_search_string_catalog()
 * — custom/learning-search passes just its 4 search-relevant keys,
 * custom/learning-browse (learning-browse.php) passes its 5 browse-relevant
 * ones, so neither block ships hidden markup for strings it never reads.
 *
 * @param string             $instance_id
 * @param array<int, string> $keys Which catalog keys to emit, in order.
 */
function bitesmart_render_learning_search_strings( $instance_id, array $keys ) {
    $catalog = bitesmart_learning_search_string_catalog();
    ?>
    <div class="learning-search-strings" aria-hidden="true" style="display:none;">
        <?php foreach ( $keys as $key ) : ?>
            <?php if ( isset( $catalog[ $key ] ) ) : ?>
                <span class="learning-search-string" data-key="<?php echo esc_attr( $key ); ?>"><?php echo $catalog[ $key ]; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- already esc_html__()'d in the catalog ?></span>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
    <?php
}

/**
 * Render callback for "custom/learning-search" — the search box + live
 * Fuse.js results, as of the 2026-08-16 split (see the file-level comment
 * above). On Stage=Guide, it renders the Guide's Table of Contents first.
 * It also renders its own copy of the type-filter checkboxes above the
 * search box (added same day, see the call site below) — the paginated
 * "browse everything" list itself still lives only in the sibling
 * custom/learning-browse block (learning-browse.php) — place both, same
 * Stage, on a real Stage page; place only this one on the pooled Guide
 * search page (Stage=Guide), where a persistent "All Chapters" list would
 * just duplicate custom/guide-single's own chapter list at /learning/guide/
 * (Stage=Guide never has 2+ distinct card types anyway, so its type filter
 * never renders regardless).
 */
function render_learning_search_block( $attributes ) {
    $stage_slug = isset( $attributes['stageSlug'] ) ? sanitize_title( $attributes['stageSlug'] ) : '';

    if ( ! $stage_slug ) {
        // No Stage chosen yet — only editors/admins see a hint on the live
        // page; ordinary visitors just see nothing, same as an unresolved
        // custom/resource or custom/qa-entry block.
        if ( current_user_can( 'edit_posts' ) ) {
            return '<p class="learning-search-unconfigured">' .
                esc_html__( 'Learning Hub Search: choose a Stage in the block settings.', 'custom-blocks' ) .
                '</p>';
        }
        return '';
    }

    $lang        = bitesmart_site_lang_code();
    $cards       = bitesmart_build_stage_card_list( $stage_slug, $lang );
    $instance_id = 'learning-search-' . $stage_slug;

    ob_start();
    ?>
    <section class="wp-block-custom-learning-search learning-search-block" id="<?php echo esc_attr( $instance_id ); ?>" data-stage="<?php echo esc_attr( $stage_slug ); ?>" data-lang="<?php echo esc_attr( $lang ); ?>" data-rest-url="<?php echo esc_url( rest_url( 'bitesmart/v1/zero-result-search' ) ); ?>" data-rest-nonce="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>">

        <?php
        if ( 'guide' === $stage_slug ) {
            $guide = bitesmart_get_the_main_guide();
            if ( $guide && 'publish' === $guide->post_status ) {
                echo bitesmart_render_guide_table_of_contents( bitesmart_get_guide_chapters_with_sections( $guide->ID ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- trusted guide renderer
            }
        }

        // Own copy of the type filter, above the search box — 2026-08-16,
        // per Janet: it used to live only in the sibling custom/learning-
        // browse block, but she wanted it repeated here too so a visitor
        // narrowing by type doesn't need the browse block present/visible
        // to filter the live search results. view.js/browse.js keep every
        // copy of these checkboxes on the page in sync with each other and
        // both react when ANY copy changes — see
        // bitesmart_render_learning_search_type_filter()'s own comment.
        bitesmart_render_learning_search_type_filter( $cards );

        ?>

        <div class="learning-search-box" role="search">
            <?php
            /*
             * No visible heading rendered here as of 2026-08-16 — Janet
             * adds her own Heading block above this block in the page
             * editor instead, for full styling control. That heading isn't
             * reliably reachable by id from this block's PHP (a manually
             * placed block, no guaranteed anchor), so the input's
             * accessible name comes from a plain, generic aria-label
             * instead of aria-labelledby — the visible page heading above
             * still gives sighted AND screen-reader users the real
             * "Search {Stage}" context via normal reading order, this is
             * just the form control's own fallback name.
             */
            ?>
            <p id="<?php echo esc_attr( $instance_id ); ?>-hint"><?php esc_html_e( 'Type to search (e.g. "growling")', 'custom-blocks' ); ?></p>
            <div class="learning-search-input-wrap">
                <input
                    type="search"
                    id="<?php echo esc_attr( $instance_id ); ?>-input"
                    class="learning-search-input"
                    autocomplete="off"
                    aria-label="<?php esc_attr_e( 'Search', 'custom-blocks' ); ?>"
                    aria-describedby="<?php echo esc_attr( $instance_id ); ?>-hint"
                />
                <button type="button" class="learning-search-clear" aria-label="<?php esc_attr_e( 'Clear search', 'custom-blocks' ); ?>" hidden>
                    <svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false">
                        <line x1="6" y1="6" x2="18" y2="18" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"></line>
                        <line x1="18" y1="6" x2="6" y2="18" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"></line>
                    </svg>
                </button>
            </div>
            <?php
            // Not on the Guide page, whose chapter list isn't filtered by topic,
            // or After a Bite, where every question has the same one.
            if ( ! in_array( $stage_slug, array( 'guide', BITESMART_AFTER_BITE_SLUG ), true ) ) {
                bitesmart_render_learning_search_topic_filter( $cards, $instance_id );
            }
            ?>
            <p class="learning-search-status" aria-live="polite"></p>
            <?php /* Deliberately no aria-live here — results is rich, multi-card content (headings, links, an accordion each); making it a live region would have screen readers try to re-announce all of that on every keystroke's re-render. The concise status text above ("3 results") is the one thing that should be announced live. */ ?>
            <div class="learning-search-results"></div>
        </div>

        <?php bitesmart_render_learning_search_data( $cards, $instance_id ); ?>
        <?php bitesmart_render_learning_search_strings( $instance_id, array( 'no-results', 'no-results-topics', 'results-count-one', 'results-count-other' ) ); ?>
    </section>
    <?php
    return ob_get_clean();
}
