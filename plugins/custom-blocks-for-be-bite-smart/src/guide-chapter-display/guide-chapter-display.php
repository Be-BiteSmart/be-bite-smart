<?php
/**
 * Shared rendering for ONE Guide Chapter — `bitesmart_render_guide_chapter_row()`
 * below is the single function every "show the chapter FULLY" surface calls
 * into, so there's exactly one place that knows what a chapter's full
 * accordion markup looks like:
 *  - a Guide's own page (guide-single.php, bitesmart_render_guide_single())
 *  - a chapter's own page (guide-single.php, bitesmart_render_guide_chapter_single())
 *  - the pooled multi-Guide search/browse pages (learning-search.php /
 *    learning-browse.php, Stage=Guide), via render_guide_chapter_pooled_card()
 *    below
 *
 * A REAL Stage page (mixed with Q&A/Resource/Episode content) used to be
 * different, 2026-08-16 through 2026-09-04: `render_guide_chapter_search_card()`
 * rendered a COMPACT teaser instead — title + summary + a "View full chapter
 * page" link out to the chapter's own real permalink, not the full
 * video/text/downloads body — same "compact card reusing custom/qa-entry's
 * markup, links out to the real thing" pattern `render_episode_search_card()`
 * still uses for Episode (see episode-display.php). Deleted 2026-09-04 along
 * with the real-Stage listing it belonged to: guide_chapter posts no longer
 * appear on a real Stage page at all (Janet's call: chapters will be linked
 * out from a Q&A Entry instead — see [[be-bitesmart-search-status]] in
 * memory).
 *
 * Leaner still: `bitesmart_render_guide_toc_item()` below renders one Table
 * of Contents entry (a plain link only — no badges, no summary/video/text/
 * downloads at all) for the collapsible Table of Contents on the Guide's
 * own page, immediately before its Learning Hub Search — added
 * 2026-08-28, per Janet: the full accordion rows' own spacing makes the
 * page "impossible to read at a glance," so the ToC exists purely to let a
 * visitor scan the guide's structure fast, distinct from every render above
 * which shows a chapter's actual content. Briefly split out into its own
 * separate block (`custom/guide-toc`, same day) so it could be placed
 * independently of `custom/guide-single`, same precedent
 * `custom/guide-description` already set 2026-08-16. The ToC now renders
 * from the Guide-stage Learning Hub Search so it stays immediately before
 * the search controls regardless of where the Guide display block sits.
 * `bitesmart_get_guide_chapters_with_sections()` below is backed by a real
 * persistent cache (a transient, not just a per-request memo) — see that
 * function's own comment.
 *
 * See [[be-bitesmart-guide-cpt-plan]] in memory for the full feature. Not
 * registered as a block (no block.json) — chapters are never manually
 * inserted via the block editor, they render automatically wherever their
 * Guide (or they themselves) are viewed, so there's no insertion point that
 * would need one.
 *
 * A chapter's video is a title card until it's played (video-title-card.php),
 * so opening a chapter downloads nothing from Vimeo. It doesn't share
 * Episode's script (video-toggle.js), which wires up every
 * ".video-episode-block" exactly once, at DOMContentLoaded — but a
 * chapter row can enter the DOM LATER, when the pooled search page's
 * Fuse.js swaps in newly-matched cards well after DOMContentLoaded (same
 * mechanism as [[be-bitesmart-search-status]]'s existing card list).
 * format-toggle.js's card and language-picker clicks are event-delegated
 * (see that file) for that reason. The language PICKER markup is still
 * reused from bitesmart_render_lang_picker_html() (site-lang.php) for
 * visual consistency with Episode/video-quote, just driven by
 * format-toggle.js's own delegated handler instead of video-toggle.js.
 */

/**
 * A stable, human-readable HTML id for one chapter — e.g.
 * "bringing-baby-home-chapter-3". Same reasoning as
 * bitesmart_episode_anchor_id() (episode-display.php): built from the
 * PARENT GUIDE's slug + Chapter Number, not the chapter's title, since a
 * title can be edited later (typo fix, rewording) and would silently break
 * any external link/bookmark pointing at the old id. Guide slug (not
 * Guide title) for the same reason on that side too.
 *
 * @param WP_Post $chapter_post
 * @return string
 */
function bitesmart_guide_chapter_anchor_id( $chapter_post ) {
    $guide_id = (int) get_post_meta( $chapter_post->ID, '_bitesmart_chapter_guide_id', true );
    $guide    = $guide_id ? get_post( $guide_id ) : null;
    $guide_slug = ( $guide && 'guide' === $guide->post_type ) ? $guide->post_name : 'guide';

    $number = get_post_meta( $chapter_post->ID, '_bitesmart_chapter_number', true );
    if ( $number ) {
        return $guide_slug . '-chapter-' . sanitize_title( $number );
    }

    // No Chapter Number filled in — fall back to the chapter's own title
    // slug so the id is still unique/readable, even though (only in this
    // fallback case) it isn't stable against a future title edit.
    $title_slug = sanitize_title( get_the_title( $chapter_post ) );
    return $title_slug ? $guide_slug . '-' . $title_slug : $guide_slug . '-chapter-' . $chapter_post->ID;
}

/**
 * A chapter's videos in playing order: usually one, two when the chapter is
 * split into Part 1 and Part 2. A part with no usable Vimeo link is left out.
 * Shared by the chapter row below and custom/guide-video-playlist.
 *
 * @param int $chapter_id
 * @return array<int, array{ids: array<string, string>, seconds: array<string, int>, audio: array<string, string>}>
 *     ids: lang code => Vimeo ID. seconds: lang code => length, for the videos
 *     whose length is known (see video-lengths.php). audio: lang code => MP3
 *     link, empty if the part has no audio version.
 */
function bitesmart_guide_chapter_video_parts( $chapter_id ) {
    $meta_keys = array(
        '_bitesmart_chapter_videos_by_lang'       => '_bitesmart_chapter_audio_by_lang',
        '_bitesmart_chapter_videos_part2_by_lang' => '_bitesmart_chapter_audio_part2_by_lang',
    );
    $lengths   = bitesmart_guide_chapter_video_seconds( $chapter_id );

    $parts = array();
    foreach ( $meta_keys as $video_key => $audio_key ) {
        $videos = get_post_meta( $chapter_id, $video_key, true );
        $ids    = bitesmart_vimeo_ids_by_lang_map( is_array( $videos ) ? $videos : array() );
        if ( $ids ) {
            $audio   = get_post_meta( $chapter_id, $audio_key, true );
            $parts[] = array(
                'audio'   => is_array( $audio ) ? array_filter( $audio ) : array(),
                'ids'     => $ids,
                'seconds' => array_filter( array_map(
                    function ( $id ) use ( $lengths ) {
                        return (int) ( $lengths[ $id ] ?? 0 );
                    },
                    $ids
                ) ),
            );
        }
    }

    return $parts;
}

/**
 * Every language code at least one of these parts has a video in.
 *
 * @param array<int, array{ids: array<string, string>}> $parts
 * @return array<int, string>
 */
function bitesmart_guide_video_langs( array $parts ) {
    $langs = array();
    foreach ( $parts as $part ) {
        $langs += $part['ids'];
    }
    return array_keys( $langs );
}

/**
 * The language to show a video in: the preferred one, or the first it has.
 *
 * @param array<string, string> $ids  Lang code => Vimeo ID, not empty.
 * @param string                $lang Preferred language code.
 * @return string
 */
function bitesmart_guide_video_shown_lang( array $ids, $lang ) {
    return isset( $ids[ $lang ] ) ? $lang : array_key_first( $ids );
}

/**
 * "Part 1" / "Part 2", or '' when the chapter has a single video.
 *
 * Not wrapped in __(): the playlist puts it inside a title, and TranslatePress
 * skips a whole title when part of it comes from __(). As plain text, both the
 * title and the label can be translated there.
 *
 * @param int $index Position in bitesmart_guide_chapter_video_parts(), from 0.
 * @param int $total How many parts the chapter has.
 * @return string Unescaped.
 */
function bitesmart_guide_video_part_label( $index, $total ) {
    if ( $total < 2 ) {
        return '';
    }
    return 'Part ' . ( $index + 1 );
}

/**
 * This chapter's parent Guide post, validated (must actually resolve, be
 * the `guide` post type, and be published) — same three-line check
 * `bitesmart_render_guide_chapter_row()` already did inline, extracted here
 * so a second caller (the chapter-page breadcrumb, guide-single.php) didn't
 * need to duplicate it.
 *
 * @param int $chapter_id
 * @return WP_Post|null
 */
function bitesmart_guide_chapter_parent_guide( $chapter_id ) {
    $guide_id = (int) get_post_meta( $chapter_id, '_bitesmart_chapter_guide_id', true );
    $guide    = $guide_id ? get_post( $guide_id ) : null;

    if ( ! $guide || 'guide' !== $guide->post_type || 'publish' !== $guide->post_status ) {
        return null;
    }

    return $guide;
}

/**
 * Every published chapter of $guide_id, in Chapter Number order, each
 * paired with its Guide Section name ('' if untagged) and its own post ID
 * (not the full WP_Post — see below) — shared by the Guide display and its
 * Learning Hub Search ToC so section grouping and chapter order stay aligned.
 *
 * Backed by a real, persistent cache (a transient, not just a per-request
 * memo) — added 2026-08-28, per Janet: "there should still be memoization
 * though since these files won't change often." Remade
 * only when the Guide changes; see learning-search/card-list-cache.php.
 *
 * Deliberately does NOT reuse `bitesmart_stage_cards_template_version()`
 * (the pooled search cache's OTHER invalidation ingredient, tracking
 * render-template file mtimes): that ingredient exists because THAT cache
 * stores fully rendered HTML, which goes stale the moment a template
 * changes. This cache stores only raw query results (chapter ids + section
 * names) — `bitesmart_render_guide_chapter_row()`/`bitesmart_render_guide_toc_item()`
 * still run fresh on every single request — so a markup/template edit here
 * can never make the CACHED DATA itself stale, and including template
 * mtimes would just cause pointless cache misses on unrelated CSS/markup
 * tweaks.
 *
 * Caches chapter IDs, not WP_Post objects — same "cache primitives, not
 * whole post objects" discipline `bitesmart_build_stage_card_list()`
 * already established (it caches rendered `html` strings + ids, not
 * WP_Post). A caller needing the full post calls `get_post( $chapter_id )`
 * itself (cheap — hits WordPress's own object cache).
 *
 * No separate "Section order" data needed: chapters are already queried in
 * Chapter Number order, and the source document's own chapters are numbered
 * sequentially BY section (Section I = Chapters 1–2, Section II = Chapters
 * 3–5, etc.), so a caller walking this list and watching for the section
 * name to change reproduces the right section order for free.
 *
 * @param int $guide_id
 * @return array<int, array{chapter_id: int, section: string}>
 */
function bitesmart_get_guide_chapters_with_sections( $guide_id ) {
    $gen       = bitesmart_card_list_version( 'guide' );
    $cache_key = 'bitesmart_guide_chapters_' . md5( $guide_id . '|' . $gen );

    $cached = get_transient( $cache_key );
    if ( is_array( $cached ) ) {
        return $cached;
    }

    $chapters = new WP_Query( array(
        'post_type'      => 'guide_chapter',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'no_found_rows'  => true,
        'meta_query'     => array(
            'relation'      => 'AND',
            'guide_clause'  => array(
                'key'   => '_bitesmart_chapter_guide_id',
                'value' => $guide_id,
            ),
            'number_clause' => array(
                'key'     => '_bitesmart_chapter_number',
                'type'    => 'NUMERIC',
                'compare' => 'EXISTS',
            ),
        ),
        'orderby'        => array( 'number_clause' => 'ASC' ),
    ) );

    $result = array();
    foreach ( $chapters->posts as $chapter ) {
        $section_terms = get_the_terms( $chapter->ID, 'guide_section' );
        $section_name  = ( ! is_wp_error( $section_terms ) && ! empty( $section_terms ) ) ? $section_terms[0]->name : '';

        $result[] = array(
            'chapter_id' => $chapter->ID,
            'section'    => $section_name,
        );
    }

    set_transient( $cache_key, $result, DAY_IN_SECONDS );
    return $result;
}

/**
 * Short display label for a language code (e.g. "en" => "EN", "es" => "ES")
 * — same {code => label} lookup bitesmart_site_languages() already builds
 * for the video language picker/segmented control, just without needing a
 * whole picker for a plain Download link's button text. Falls back to the
 * uppercased code itself if the language isn't in the site's configured
 * list for some reason (defensive; shouldn't normally happen since the
 * editor UI only ever writes codes from that same list).
 *
 * @param string $code Short language code, e.g. 'en'.
 * @return string
 */
function bitesmart_guide_chapter_lang_label( $code ) {
    $labels = wp_list_pluck( bitesmart_site_languages(), 'label', 'code' );
    return isset( $labels[ $code ] ) ? $labels[ $code ] : strtoupper( $code );
}

/**
 * Resolves every "Cite" citation-ref mark in a chapter's already-rendered
 * text to its CURRENT live values — visible number, href (pointing at the
 * References page's anchor for that citation — custom/guide-references,
 * guide-references.php), and the text a hover/focus tooltip should show
 * (citation-tooltip.js). Added 2026-08-16 — see
 * [[be-bitesmart-guide-cpt-plan]] in memory for the full citations
 * feature.
 *
 * The chapter's own stored post_content only ever has a citation's ID
 * baked in (`data-citation-id`, set at author time by the "Cite" RichText
 * format — guide-chapter-panel/citation-format.js); this function looks
 * everything else up FRESH on every render, so renumbering a citation (or
 * editing its text) in wp-admin updates every chapter that already cites
 * it automatically, with nothing to re-save on the chapter side.
 *
 * Uses DOMDocument, NOT the lighter core WP_HTML_Tag_Processor — this
 * needs to rewrite each mark's INNER text content (the visible number),
 * not just its attributes, and Tag_Processor is attribute-only. The
 * `<?xml encoding="UTF-8">` prefix + libxml_use_internal_errors() dance is
 * the standard, well-known fix for DOMDocument's two rough edges: it
 * defaults to Latin-1 when no charset is declared (silently mangling any
 * non-ASCII character anywhere in the chapter's text, not just inside
 * citation marks), and it logs a PHP warning for every HTML5 element it
 * doesn't recognize (it only understands HTML4).
 *
 * @param string $html Already-rendered chapter text (do_blocks() output).
 * @return string
 */
function bitesmart_resolve_citation_refs( $html ) {
    if ( false === strpos( $html, 'citation-ref-wrap' ) ) {
        return $html; // fast path — this chapter cites nothing, skip the DOM parse entirely
    }

    $dom = new DOMDocument();

    $previous_errors_setting = libxml_use_internal_errors( true );
    $dom->loadHTML(
        '<?xml encoding="UTF-8"><div id="bitesmart-citation-wrap">' . $html . '</div>',
        LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
    );
    libxml_clear_errors();
    libxml_use_internal_errors( $previous_errors_setting );

    $xpath = new DOMXPath( $dom );
    $nodes = $xpath->query( "//sup[contains(concat(' ', normalize-space(@class), ' '), ' citation-ref-wrap ')]" );

    if ( 0 === $nodes->length ) {
        return $html;
    }

    // Collect every distinct citation ID actually present, then ONE query
    // for all of them — not one query per mark, even if the same citation
    // is cited more than once in this one chapter.
    $ids = array();
    foreach ( $nodes as $node ) {
        $id = (int) $node->getAttribute( 'data-citation-id' );
        if ( $id ) {
            $ids[ $id ] = true;
        }
    }

    if ( empty( $ids ) ) {
        return $html;
    }

    $citations_query = new WP_Query( array(
        'post_type'      => 'citation',
        'post_status'    => 'publish',
        'post__in'       => array_keys( $ids ),
        'posts_per_page' => -1,
        'no_found_rows'  => true,
    ) );

    $citations_by_id = array();
    foreach ( $citations_query->posts as $citation ) {
        $citations_by_id[ $citation->ID ] = array(
            'number' => get_post_meta( $citation->ID, '_bitesmart_citation_number', true ),
            // Deliberately kept as its already-wp_kses_post()'d HTML, not
            // stripped to plain text — this is the whole reason Citation
            // Text is a RichText field (see citation-cpt.php): an
            // italicized journal title should still look that way in the
            // hover/focus tooltip, not just on the References page.
            // citation-tooltip.js renders it via innerHTML, same trust
            // level as any other editorial content on this site (only
            // someone with edit_post capability on Citations can write it
            // at all, already sanitized at save time).
            'text'   => get_post_meta( $citation->ID, '_bitesmart_citation_text', true ),
        );
    }

    // /learning/guide/references/ would normally collide with
    // guide_chapter's own wildcard rewrite rule (a single path segment
    // under /learning/guide/ reads as "look up a Chapter with this slug"
    // — see guide-chapter-cpt.php's "URL architecture" section) and 404,
    // which is exactly what Janet hit 2026-08-16 the moment she created
    // this page. Kept this exact url anyway, per her own preference (reads
    // as part of the guide) — bitesmart_guide_references_rewrite_carveout()
    // (guide-chapter-cpt.php) adds one explicit, higher-priority rewrite
    // rule specifically for this one literal path, so it resolves to the
    // real Page instead of falling into the chapter wildcard.
    $references_url = home_url( '/learning/guide/references/' );

    foreach ( $nodes as $node ) {
        $id = (int) $node->getAttribute( 'data-citation-id' );
        if ( ! isset( $citations_by_id[ $id ] ) ) {
            continue; // citation trashed/unpublished since this chapter cited it — leave the mark as originally authored rather than guessing
        }

        $number = $citations_by_id[ $id ]['number'];

        // Rebuild this mark's ENTIRE inner content fresh — simpler and
        // more robust than trying to surgically patch whatever HTML the
        // editor happened to bake in at author time.
        while ( $node->firstChild ) {
            $node->removeChild( $node->firstChild );
        }

        $link = $dom->createElement( 'a' );
        $link->setAttribute( 'href', $references_url . '#citation-' . $id );
        $link->setAttribute( 'class', 'citation-ref' );
        $link->setAttribute( 'aria-describedby', 'citation-tooltip' );

        // Tooltip text lives directly on the LINK itself (not the
        // surrounding <sup> wrapper, and not a separate page-wide JSON
        // blob keyed by citation ID) — simpler, and still only ever ships
        // the text for citations actually cited in THIS chapter
        // (duplicated once per mention if the same citation is cited
        // twice in one chapter, an accepted small tradeoff for not
        // needing any separate blob-plus-lookup machinery at all).
        // DOMDocument's setAttribute() escapes this safely for attribute
        // embedding on its own.
        //
        // MUST be on $link, not $node (the <sup>): citation-tooltip.js's
        // showTooltip() reads it off `event.target.closest(".citation-ref")`
        // — .citation-ref is this <a>'s own class, not the <sup>'s
        // (.citation-ref-wrap) — and .closest() only ever matches the
        // element itself or an ANCESTOR, never a descendant. Originally
        // set on $node instead, which silently broke the hover/focus
        // preview entirely (trigger.dataset.citationTooltip was always
        // undefined, so showTooltip()'s `if (!text) return;` guard always
        // exited immediately — no error, just nothing ever shown). Caught
        // 2026-08-16 when Janet reported hover still not working even
        // with a cleanly-inserted citation.
        $link->setAttribute( 'data-citation-tooltip', $citations_by_id[ $id ]['text'] );

        $link->appendChild( $dom->createTextNode( $number ? $number : '?' ) );
        $node->appendChild( $link );
    }

    $wrapper = $dom->getElementsByTagName( 'div' )->item( 0 );
    $result  = '';
    foreach ( $wrapper->childNodes as $child ) {
        $result .= $dom->saveHTML( $child );
    }

    return $result;
}

/**
 * The eye/eye-slash icon pair shown inside a togglable Video/Text badge —
 * added 2026-08-28, per Janet: the badges weren't obviously clickable
 * (looked like plain colored status tags). Both icons are always rendered;
 * which one is actually visible is pure CSS, keyed off the SAME
 * .is-active/.is-off classes handleBadgeClick() already toggles
 * (format-toggle.js) — see .guide-chapter-badge-icon-on/-off in this
 * block's style.css. No JS changes needed for the icon swap at all.
 * Decorative only (aria-hidden) — the button's own visible text label
 * ("Video"/"Text") plus its aria-pressed state remain the real accessible
 * name/state for a screen reader, same stroke-icon style (currentColor,
 * aria-hidden, focusable="false") as this file's existing chevron SVGs.
 *
 * Extracted as its own tiny function only because bitesmart_render_guide_format_badges()
 * below needs the identical pair twice (once per badge) — not meant to be
 * called from anywhere else.
 *
 * @return string
 */
function bitesmart_render_guide_badge_icons() {
    return '<svg class="guide-chapter-badge-icon guide-chapter-badge-icon-on" viewBox="0 0 20 20" width="14" height="14" aria-hidden="true" focusable="false"><path d="M2 10s3-5 8-5 8 5 8 5-3 5-8 5-8-5-8-5Z" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><circle cx="10" cy="10" r="2.2" fill="currentColor"/></svg>'
        . '<svg class="guide-chapter-badge-icon guide-chapter-badge-icon-off" viewBox="0 0 20 20" width="14" height="14" aria-hidden="true" focusable="false"><path d="M2 10s3-5 8-5 8 5 8 5-3 5-8 5-8-5-8-5Z" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><circle cx="10" cy="10" r="2.2" fill="currentColor"/><line x1="3" y1="17" x2="17" y2="3" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>';
}

/**
 * The Video/Text badge pair for one chapter — rendered by
 * bitesmart_render_guide_chapter_row() inside .guide-chapter-body (only
 * shown once the chapter is open, see that call site). This function is
 * kept as its own helper — it's still the one place the row's badges and
 * their "obviously clickable" icons (bitesmart_render_guide_badge_icons()
 * above) are defined.
 *
 * @param bool $has_video
 * @param bool $has_text
 * @param bool $has_audio Whether the video can also be listened to.
 * @return string
 */
function bitesmart_render_guide_format_badges( $has_video, $has_text, $has_audio ) {
    ob_start();
    ?>
    <div class="guide-chapter-badges" role="group" aria-label="<?php esc_attr_e( 'Show', 'custom-blocks' ); ?>">
        <?php
        // Real <button>s, not <span>s — they're independently clickable
        // toggles (format-toggle.js), not just status indicators. Rendered
        // inside .guide-chapter-body (2026-09-09, per Janet — only shown
        // once a chapter is open, not on every collapsed row), a sibling of
        // <summary>, never a descendant of it — see handleBadgeClick() in
        // format-toggle.js for why that matters (it used to be nested
        // inside <summary>, a WCAG violation; no longer applicable here).
        //
        // This is the only format control: it turns a format off/on for
        // just THIS chapter (handleBadgeClick(), format-toggle.js).
        //
        // Only real toggle buttons when the chapter actually HAS that
        // format — aria-pressed="true" starting state, class is-active
        // (existing "has it" styling doubles as "on"), plus the eye/
        // eye-slash icon pair (bitesmart_render_guide_badge_icons() above)
        // so the toggle is visible at a glance, not just inferred from
        // color/opacity. When the chapter has NO video/text at all,
        // disabled: there is nothing to toggle, so it stays non-interactive
        // (keeps the existing is-inactive "doesn't have this" look, no icon
        // at all — visually distinct from is-off below, which means "has
        // it, currently hidden for this chapter").
        ?>
        <button
            type="button"
            class="guide-chapter-badge<?php echo $has_video ? ' is-active' : ' is-inactive'; ?>"
            data-format="video"
            <?php echo $has_video ? 'aria-pressed="true"' : 'disabled'; ?>
        >
            <?php if ( $has_video ) : ?>
                <?php echo bitesmart_render_guide_badge_icons(); // phpcs:ignore ?>
            <?php endif; ?>
            <?php echo esc_html( $has_audio ? __( 'Video & Audio', 'custom-blocks' ) : __( 'Video', 'custom-blocks' ) ); ?>
        </button>
        <button
            type="button"
            class="guide-chapter-badge<?php echo $has_text ? ' is-active' : ' is-inactive'; ?>"
            data-format="text"
            <?php echo $has_text ? 'aria-pressed="true"' : 'disabled'; ?>
        >
            <?php if ( $has_text ) : ?>
                <?php echo bitesmart_render_guide_badge_icons(); // phpcs:ignore ?>
            <?php endif; ?>
            <?php esc_html_e( 'Text', 'custom-blocks' ); ?>
        </button>
    </div>
    <?php
    return ob_get_clean();
}

/**
 * One Table of Contents entry for a chapter — a compact link only (jumps to
 * and auto-opens that chapter's <details>, same native fragment-navigation +
 * openHashTargetChapter() mechanism the "Part of"/deep-link surfaces already
 * rely on — see format-toggle.js). Deliberately lean — no summary text, no
 * Video/Text badges — since the point of the ToC is a fast scan of the
 * guide's structure; both live already on each collapsed row below it
 * (duplicating them here would just recreate the "too loose to skim"
 * problem the ToC exists to fix). Rendered by
 * bitesmart_render_guide_table_of_contents() below — added 2026-08-28.
 * Briefly lived in its own separate block (custom/guide-toc, same day),
 * reverted back into custom/guide-single's own output the same day once
 * Janet decided one block was simpler/more efficient than two — see
 * [[be-bitesmart-guide-cpt-plan]] in memory.
 *
 * **Briefly rendered the Video/Text badges too** (same day) — reverted once
 * Janet clarified she'd misread the original proposal and just wanted a
 * plain link list, not a second interactive control surface for the same
 * per-chapter toggle. `bitesmart_render_guide_format_badges()` stays (still
 * used by the row's own <summary>); only this function's call into it was
 * removed, along with the now-unneeded `data-chapter-id` on the <li> (see
 * format-toggle.js's own history note for the matching JS revert).
 *
 * @param WP_Post $chapter
 * @return string
 */
function bitesmart_render_guide_toc_item( $chapter ) {
    $number    = get_post_meta( $chapter->ID, '_bitesmart_chapter_number', true );
    $anchor_id = bitesmart_guide_chapter_anchor_id( $chapter );

    ob_start();
    ?>
    <li class="guide-toc-chapter">
        <a class="guide-toc-chapter-link" href="#<?php echo esc_attr( $anchor_id ); ?>">
            <?php if ( $number ) : ?>
                <span class="guide-toc-chapter-index"><?php echo esc_html( $number ); ?></span>
            <?php endif; ?>
            <?php
            /*
             * <p>, not <span> (2026-09-09, per Janet — wants this to track
             * whatever the site's real paragraph text size is set to, not a
             * fixed value copied from today's setting). WordPress's own
             * generated global-styles rule is ":root :where(p){font-size:
             * ...}" — a bare TAG selector, so any real <p> automatically
             * matches it and tracks Editor changes to paragraph typography
             * forever, however that setting is later expressed (a different
             * preset, or a raw custom size). Valid here because this <a> is
             * NOT inside a <summary> (it's a plain ToC link) — a <p> IS flow
             * content, which <a> permits as a "transparent" element inside
             * this <li>. Contrast with .guide-chapter-title /
             * .guide-chapter-summary-text below (guide-chapter-display.php),
             * which live inside a <summary> that's the first child of its
             * <details> — HTML restricts THAT context to phrasing content
             * only, so a real <p> isn't valid there and those two instead
             * reference var(--wp--preset--font-size--medium) directly (the
             * same variable the generated rule above currently resolves
             * through — tracks edits to what "Medium" itself is set to, just
             * not a switch to an entirely different preset or a raw value).
             */
            ?>
            <p class="guide-toc-chapter-title"><?php echo esc_html( get_the_title( $chapter ) ); ?></p>
        </a>
    </li>
    <?php
    return ob_get_clean();
}

/**
 * Renders the Guide's collapsible Table of Contents from the same cached
 * chapter list used by the Guide display. The Guide-stage Learning Hub
 * Search calls this so the ToC appears immediately before its search
 * controls, independently of where the Guide display block sits.
 *
 * @param array<int, array{chapter_id: int, section: string}> $chapters_with_sections
 * @return string
 */
function bitesmart_render_guide_table_of_contents( array $chapters_with_sections ) {
    $current_section = null;
    $toc_items       = '';

    foreach ( $chapters_with_sections as $entry ) {
        $chapter = get_post( $entry['chapter_id'] );
        if ( ! $chapter ) {
            continue;
        }

        $section_name = $entry['section'];
        if ( $section_name !== $current_section ) {
            $current_section = $section_name;
            if ( $section_name ) {
                $toc_items .= '<li class="guide-toc-section-heading">' . esc_html( $section_name ) . '</li>';
            }
        }

        $toc_items .= bitesmart_render_guide_toc_item( $chapter );
    }

    if ( ! $toc_items ) {
        return '';
    }

    ob_start();
    ?>
    <details class="guide-toc" open>
        <summary class="guide-toc-summary">
            <?php esc_html_e( 'Table of Contents', 'custom-blocks' ); ?>
            <svg class="guide-toc-chevron" viewBox="0 0 20 20" width="20" height="20" aria-hidden="true" focusable="false">
                <polyline points="5 7.5 10 12.5 15 7.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"></polyline>
            </svg>
        </summary>
        <ul class="guide-toc-list">
            <?php echo $toc_items; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- items are generated by trusted, escaped renderers ?>
        </ul>
    </details>
    <?php
    return ob_get_clean();
}

/**
 * Renders ONE chapter as a native <details> row — badges always visible,
 * expand to reveal video and/or text (each independently hideable by
 * that chapter's own badges — see format-toggle.js), plus, at the
 * bottom of the expanded body (2026-08-16), a Download PDF button per
 * language that has one uploaded — always shown regardless of the
 * video/text toggle state, not part of that system at all. **Revised same
 * day**: originally read a PER-CHAPTER PDF field; Janet decided the source
 * PDF realistically can't be split into separate per-chapter files, so
 * every chapter's Download button now reads its parent GUIDE's single
 * _bitesmart_guide_pdf_by_lang field instead (bitesmart_guide_pdf_urls(),
 * guide-cpt.php) — one upload location, same button everywhere a chapter
 * renders. No JS needed for the expand/collapse itself:
 * same native <details>/<summary> idiom as custom/qa-entry
 * (qa-entry-display.php) and Episode's search card — deliberate, since it
 * works identically whether the row was in the page's initial HTML or
 * injected later by the pooled search page's Fuse.js swap (see this file's
 * header comment).
 *
 * Very last thing in the body: a plain "Usage Rights, Permissions &
 * Attribution" link to the site's existing `/legal/` Page. Briefly a
 * nested inline `<details>` accordion instead (2026-08-16, reading a
 * dedicated Guide field) — reverted the SAME day once Janet flagged that
 * the real text needs richer formatting (lists, weblinks) than a plain
 * meta field could hold, and pointed out the site already has a `/legal/`
 * Page to consolidate this on instead ("so all the legal information is
 * in one place"). Real Gutenberg content there gets full formatting for
 * free, with nothing custom to build/maintain here.
 *
 * @param int $chapter_id
 * @param array{accordion_group?: string, show_guide_link?: bool, show_chapter_link?: bool, collapsible?: bool, show_video_intro?: bool} $args
 *     accordion_group: if set, this <details> gets a matching `name`
 *         attribute, making it part of an HTML native exclusive-accordion
 *         group (opening one auto-closes the others sharing the same
 *         name) — used for "one chapter open at a time" on a single
 *         Guide's own page. Left unset (the default) on the pooled
 *         multi-Guide search page, where chapters from different Guides
 *         being independently open at once is the more useful behavior.
 *     show_guide_link: whether to show a "Part of: {Guide title}" backlink
 *         in the expanded body — true by default; a Guide's own page
 *         passes false for its own chapters, since the backlink would be
 *         redundant there.
 *     show_chapter_link: whether to show a "View full chapter page" link
 *         (this chapter's own real permalink — see guide-chapter-cpt.php)
 *         in the expanded body, right after the "Part of" backlink — true
 *         by default, since every other surface a chapter renders in
 *         (Guide's own page, pooled/Stage search results) had NO way to
 *         reach a chapter's standalone page at all before 2026-08-16, even
 *         though it's always existed. A chapter's own single page (see
 *         guide-single.php) passes false — a link to the exact page
 *         already being viewed is redundant, same reasoning as
 *         show_guide_link's own false case above.
 *     collapsible: whether to wrap the chapter in an expandable <details>
 *         row — false on a chapter's own page.
 *     show_video_intro: whether to show the explanatory callout above the
 *         video — true on a chapter's own page.
 *     open: pre-expand this chapter's <details> — false by default.
 * @return string HTML, or '' if the chapter/its parent Guide doesn't
 *     resolve to something publishable.
 */
function bitesmart_render_guide_chapter_row( $chapter_id, array $args = array() ) {
    $post = $chapter_id ? get_post( $chapter_id ) : null;
    if ( ! $post || 'guide_chapter' !== $post->post_type || 'publish' !== $post->post_status ) {
        return '';
    }

    $args = wp_parse_args( $args, array(
        'accordion_group'   => '',
        'show_guide_link'   => true,
        'show_chapter_link' => true,
        'collapsible'       => true,
        'show_video_intro'  => false,
        'open'              => false,
    ) );

    $guide    = bitesmart_guide_chapter_parent_guide( $chapter_id );
    $guide_ok = (bool) $guide;

    $number      = get_post_meta( $chapter_id, '_bitesmart_chapter_number', true );
    $summary     = get_post_meta( $chapter_id, '_bitesmart_chapter_summary', true );
    $has_text    = (bool) get_post_meta( $chapter_id, '_bitesmart_chapter_has_text', true );
    $video_parts = bitesmart_guide_chapter_video_parts( $chapter_id );
    $video_langs = bitesmart_guide_video_langs( $video_parts );
    $has_video   = ! empty( $video_parts );
    $has_audio   = (bool) array_filter( array_column( $video_parts, 'audio' ) );
    // The Download PDF button is guide-level, not per-chapter (see the
    // 2026-08-16 note below and the Download section's own comment further
    // down) — reads the parent Guide's own _bitesmart_guide_pdf_by_lang
    // meta via bitesmart_guide_pdf_urls() (guide-cpt.php), not anything
    // stored on this chapter.
    $pdf_urls    = $guide_ok ? bitesmart_guide_pdf_urls( $guide->ID ) : array();
    $site_lang   = bitesmart_site_lang_code();
    $anchor_id   = bitesmart_guide_chapter_anchor_id( $post );

    $default_lang = in_array( $site_lang, $video_langs, true ) ? $site_lang : ( $video_langs[0] ?? 'en' );

    ob_start();
    ?>
    <article class="wp-block-guide-chapter guide-chapter-row" data-chapter-id="<?php echo esc_attr( $chapter_id ); ?>">
        <?php if ( $args['collapsible'] ) : ?>
        <details
            id="<?php echo esc_attr( $anchor_id ); ?>"
            class="guide-chapter-container custom-block-card custom-block-border"
            <?php if ( $args['accordion_group'] ) : ?>
                name="<?php echo esc_attr( $args['accordion_group'] ); ?>"
            <?php endif; ?>
            <?php if ( $args['open'] ) : ?>
                open
            <?php endif; ?>
        >
            <summary class="guide-chapter-summary">
                <?php if ( $number ) : ?>
                    <span class="guide-chapter-index"><?php echo esc_html( $number ); ?></span>
                <?php endif; ?>
                <span class="guide-chapter-main">
                    <span class="guide-chapter-title-row">
                        <?php
                        /*
                         * <span>, NOT <h3> — reverted 2026-09-09, same day it
                         * was tried. HTML's content model technically permits
                         * a heading inside <summary> ("Phrasing content,
                         * optionally intermixed with heading content," WHATWG)
                         * — valid, and even matches what qa-entry-display.php/
                         * episode-display.php already do — but valid HTML
                         * isn't the same as a good screen-reader experience:
                         * <summary> maps to a button role for assistive tech,
                         * and per real-world testing (see Scott O'Hara's
                         * writeup, scottohara.me/blog/2022/09/12/details-
                         * summary.html — a primary reference on this element's
                         * accessibility), nested heading semantics are NOT
                         * consistently exposed once that mapping applies —
                         * confirmed VoiceOver specifically drops a heading
                         * nested in a role="button" context entirely, removing
                         * it from the page's heading-navigation outline. Given
                         * that inconsistency, plain phrasing content (this
                         * span) is the safer choice here, even though the
                         * qa-entry/episode precedent uses h3 — worth revisiting
                         * across all three if this ever gets a real screen
                         * reader audit, not just an HTML validator pass.
                         */
                        ?>
                        <span class="guide-chapter-title"><?php echo esc_html( get_the_title( $post ) ); ?></span>
                    </span>
                    <?php if ( $summary ) : ?>
                        <span class="guide-chapter-summary-text"><?php echo esc_html( $summary ); ?></span>
                    <?php endif; ?>
                </span>
                <svg class="guide-chapter-chevron" viewBox="0 0 20 20" width="20" height="20" aria-hidden="true" focusable="false">
                    <polyline points="5 7.5 10 12.5 15 7.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"></polyline>
                </svg>
            </summary>
        <?php else : ?>
        <div id="<?php echo esc_attr( $anchor_id ); ?>" class="guide-chapter-container guide-chapter-container--standalone custom-block-card custom-block-border">
        <?php endif; ?>

            <div class="guide-chapter-body<?php echo $args['collapsible'] ? '' : ' guide-chapter-body--standalone'; ?>">

                <?php
                /*
                 * Only shown once the chapter is open, per Janet (2026-09-09)
                 * — with badges visible on every collapsed row, scanning the
                 * chapter list read as too busy. A visitor now opens a
                 * chapter first, then decides what to toggle, rather than
                 * choosing formats before seeing anything. This also matches
                 * this codebase's own established pattern (qa-entry-display.php,
                 * episode-display.php): actionable controls live in the
                 * revealed body, not the always-visible <summary> — so unlike
                 * the brief period these badges spent living outside <details>
                 * entirely (see git history / CHANGES-2026-09.md if curious),
                 * no special positioning is needed here at all.
                 */
                echo bitesmart_render_guide_format_badges( $has_video, $has_text, $has_audio ); // phpcs:ignore
                ?>

                <?php if ( $has_video ) : ?>
                    <div class="guide-chapter-format guide-chapter-video" data-format="video">
                        <?php if ( $args['show_video_intro'] ) : ?>
                            <?php // A div, not <aside>: that landmark shouldn't sit inside <main>. h2 follows the page's h1. ?>
                            <div class="guide-chapter-video-intro custom-block-accent-card">
                                <h2 class="custom-block-accent-heading"><?php esc_html_e( 'About this video', 'custom-blocks' ); ?></h2>
                                <p class="custom-block-accent-text"><?php esc_html_e( 'This video covers this topic in a more casual format.', 'custom-blocks' ); ?></p>
                            </div>
                        <?php endif; ?>
                        <div class="guide-mode-row">
                        <?php echo $has_audio ? bitesmart_render_guide_mode_switch() : ''; // phpcs:ignore ?>
                        <?php if ( count( $video_langs ) > 1 ) : ?>
                            <?php $lang_label = $has_audio ? __( 'Language', 'custom-blocks' ) : __( 'Video language', 'custom-blocks' ); ?>
                            <?php // aria-label, not aria-labelledby: a chapter can be in both the search results and the list, which would duplicate ids. ?>
                            <div class="guide-chapter-lang-row" role="group" aria-label="<?php echo esc_attr( $lang_label ); ?>">
                                <span class="guide-chapter-control-label"><?php echo esc_html( $lang_label ); ?>:</span>
                                <?php echo bitesmart_render_lang_picker_html( $video_langs, $default_lang ); ?>
                                <p class="lang-change-status lang-change-status--inline" role="status" aria-live="polite"></p>
                            </div>
                        <?php endif; ?>
                        </div>
                        <?php foreach ( $video_parts as $part_index => $part ) : ?>
                            <?php
                            $part_label = bitesmart_guide_video_part_label( $part_index, count( $video_parts ) );
                            $shown_lang = bitesmart_guide_video_shown_lang( $part['ids'], $default_lang );
                            ?>
                            <div class="guide-chapter-video-part">
                                <?php if ( $part_label ) : ?>
                                    <p class="guide-chapter-video-part-label"><?php echo esc_html( $part_label ); ?></p>
                                <?php endif; ?>
                                <?php
                                if ( $part['audio'] ) {
                                    $audio_langs = array_keys( $part['audio'] );
                                    echo bitesmart_render_guide_audio_panel( // phpcs:ignore
                                        bitesmart_render_guide_title_card_text( $post, $part_index, count( $video_parts ), $audio_langs, bitesmart_guide_video_shown_lang( $part['audio'], $default_lang ) ),
                                        $part['audio']
                                    );
                                }
                                ?>
                                <div class="guide-chapter-video-frame" data-videos="<?php echo esc_attr( wp_json_encode( $part['ids'] ) ); ?>">
                                    <?php echo bitesmart_render_guide_video_title_card( $post, $part_index, count( $video_parts ), $part['ids'], $shown_lang ); // phpcs:ignore ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                        <?php echo bitesmart_render_guide_chapter_files( $chapter_id, $video_parts ); // phpcs:ignore ?>
                    </div>
                <?php else : ?>
                    <p class="guide-chapter-format guide-chapter-missing-note" data-format="video">
                        <?php esc_html_e( 'No video for this chapter yet.', 'custom-blocks' ); ?>
                    </p>
                <?php endif; ?>

                <?php if ( $has_text ) : ?>
                    <div class="guide-chapter-format guide-chapter-text" data-format="text">
                        <?php
                        // do_blocks(), NOT apply_filters('the_content', ...) — this
                        // function gets called FROM inside 'the_content' itself on a
                        // chapter's own single page (see guide-single.php), and
                        // 'the_content' is a filter, not a one-shot function: calling
                        // it again here would re-trigger every OTHER callback hooked
                        // to it too, including this plugin's own singular-guide_chapter
                        // replacement, an infinite loop. do_blocks() runs just the
                        // actual Gutenberg block-parsing/rendering step, which is all
                        // real block-editor-authored content (this chapter's body)
                        // needs — no wpautop/wptexturize/shortcode passes to worry
                        // about skipping, since block markup already emits real HTML.
                        //
                        // bitesmart_resolve_citation_refs() (above) then
                        // resolves any "Cite" marks in that output to their
                        // current live number/href/tooltip text — added
                        // 2026-08-16, see that function's own comment.
                        echo bitesmart_resolve_citation_refs( do_blocks( $post->post_content ) );
                        ?>
                    </div>
                <?php else : ?>
                    <p class="guide-chapter-format guide-chapter-missing-note" data-format="text">
                        <?php esc_html_e( 'No text version for this chapter yet.', 'custom-blocks' ); ?>
                    </p>
                <?php endif; ?>

                <?php if ( ! empty( $pdf_urls ) ) : ?>
                    <?php
                    // Deliberately NOT a .guide-chapter-format[data-format="..."]
                    // element — that class/attribute pair is specifically what
                    // format-toggle.js's handleBadgeClick() uses to show/hide
                    // video/text per this chapter's badges above (see that
                    // file), and a downloadable PDF isn't part of that video/
                    // text toggle system at all: it's an always-available extra,
                    // independent of whichever formats a visitor currently has
                    // shown. One button per language that actually has a PDF —
                    // same plain-Download-link idiom (no inline viewer/toggle)
                    // as bitesmart_coloring_book_language_row()'s own Download
                    // links (coloring-book-display.php), since a search/browse
                    // context is the wrong place for an inline PDF iframe.
                    // This full row (Download section included) shows up on
                    // the pooled Guide search/browse pages
                    // (render_guide_chapter_pooled_card() below) — the only
                    // place a chapter still appears in Learning Hub search as
                    // of 2026-09-04, guide_chapter having been removed from
                    // real Stage pages' search/browse results entirely (see
                    // that function's own docblock; the real-Stage teaser
                    // that used to render here instead,
                    // render_guide_chapter_search_card(), was deleted the
                    // same day).
                    //
                    // $pdf_urls comes from the parent GUIDE now, not this
                    // chapter (see the $pdf_urls assignment above) — every
                    // chapter of this Guide renders the exact SAME button(s),
                    // since the underlying PDF is the whole guide, not a
                    // per-chapter split. Copy reflects that: "Download the
                    // full guide," not "Download this chapter."
                    ?>
                    <div class="guide-chapter-downloads">
                        <p class="guide-chapter-downloads-label"><?php esc_html_e( 'Download the full guide:', 'custom-blocks' ); ?></p>
                        <div class="guide-chapter-download-buttons">
                            <?php foreach ( $pdf_urls as $lang_code => $pdf_url ) : ?>
                                <?php
                                // Same three classes every other Download link on the site
                                // uses — block-toggle-btn/is-style-outline give the shared
                                // blue "download button" look (theme's style.css), and
                                // download-card-pdf-download is what wires this into the
                                // theme's existing Plausible download-click tracking
                                // (twentytwentyfive-child/inc/analytics.php) for free, same
                                // as bitesmart_coloring_book_language_row()'s Download links
                                // (coloring-book-display.php) and pdf-toggle/index.js.
                                ?>
                                <a
                                    href="<?php echo esc_url( $pdf_url ); ?>"
                                    download
                                    class="block-toggle-btn is-style-outline download-card-pdf-download"
                                    data-lang="<?php echo esc_attr( $lang_code ); ?>"
                                >
                                    <?php
                                    printf(
                                        /* translators: %s: short language label, e.g. "EN" */
                                        esc_html__( 'Download Guide PDF (%s)', 'custom-blocks' ),
                                        esc_html( bitesmart_guide_chapter_lang_label( $lang_code ) )
                                    );
                                    ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ( $args['show_guide_link'] && $guide_ok ) : ?>
                    <p class="guide-chapter-parent-link">
                        <?php esc_html_e( 'Part of:', 'custom-blocks' ); ?>
                        <?php
                        // Hardcoded to /learning/guide/ rather than get_permalink($guide)
                        // — Guide is headless now (guide-cpt.php), so it has no permalink
                        // of its own; its one real front end is wherever an editor placed
                        // custom/guide-single (see guide-single.php), which Janet actually
                        // created at /learning/guide/ (nested under the existing Learning
                        // Hub, not a site-root /guide/ Page as originally planned — see
                        // [[be-bitesmart-guide-cpt-plan]] in memory). Same "one known
                        // destination" idiom as Episode's hardcoded /learning/kids/ link
                        // (episode-display.php's render_episode_search_card()).
                        // guide_chapter's OWN permalink prefix was ALSO moved to nest
                        // under this same /learning/guide/ path as of 2026-08-16 (see
                        // guide-chapter-cpt.php) — the two are still independently
                        // maintained values (this link isn't derived from that rewrite
                        // slug or vice versa), they just happen to agree on purpose now.
                        ?>
                        <a href="<?php echo esc_url( home_url( '/learning/guide/' ) ); ?>"><?php echo esc_html( get_the_title( $guide ) ); ?></a>
                    </p>
                <?php endif; ?>

                <?php if ( $args['show_chapter_link'] ) : ?>
                    <?php
                    // This chapter's own real permalink (/learning/guide/<slug>/
                    // — see guide-chapter-cpt.php), surfaced here 2026-08-16: before
                    // this, a chapter always rendered inline wherever it
                    // appeared (Guide's own page, pooled/Stage search results)
                    // with no way to reach its standalone, individually
                    // shareable page — Janet: "theres no way someone on the
                    // guide can get to the individual chapter pages." Plain
                    // get_permalink() works fine here — unlike Guide,
                    // guide_chapter has a real rewrite rule.
                    ?>
                    <p class="guide-chapter-own-link">
                        <a href="<?php echo esc_url( get_permalink( $chapter_id ) ); ?>">
                            <?php esc_html_e( 'View full chapter page', 'custom-blocks' ); ?>
                        </a>
                    </p>
                <?php endif; ?>

                <?php
                // The full PDF guide already prints this once, up front
                // ("Usage Rights, Permissions & Attribution"); a single
                // chapter — viewed on its own or downloaded as its own
                // PDF — had no equivalent until 2026-08-16, per Janet: "i
                // think we should somehow make people aware of this for
                // the single chapters?" First built as a nested accordion
                // reading a dedicated Guide field, reverted the SAME day
                // once Janet flagged the real text needs richer formatting
                // (lists, weblinks) than that field could hold, and that
                // the site already has a `/legal/` Page to put this on
                // instead ("so all the legal information is in one
                // place"). Unconditional (no field to check anymore) —
                // hardcoded destination, same "one known destination"
                // idiom as the "Part of" link above (Guide is headless, no
                // permalink of its own; here there's simply no per-Guide
                // resolution needed at all). Last element in the body on
                // purpose — least prominent position, matching Janet's own
                // "towards the end... so a parent doesn't get scared away
                // by the legal disclaimer." Janet still needs to add a
                // "Usage Rights, Permissions & Attribution" section to
                // /legal/ with a `guide-usage-rights` HTML Anchor (block
                // Advanced panel) for this link to actually land somewhere
                // — see [[be-bitesmart-guide-cpt-plan]] in memory.
                ?>
                <p class="guide-chapter-usage-rights-link">
                    <a href="<?php echo esc_url( home_url( '/legal/#guide-usage-rights' ) ); ?>">
                        <?php esc_html_e( 'Usage Rights, Permissions & Attribution', 'custom-blocks' ); ?>
                    </a>
                </p>

            </div>
        <?php if ( $args['collapsible'] ) : ?>
        </details>
        <?php else : ?>
        </div>
        <?php endif; ?>
    </article>
    <?php
    return ob_get_clean();
}

/**
 * Renders one chapter for the POOLED multi-Guide Learning Hub Search/Browse
 * pages (custom/learning-search and custom/learning-browse when
 * `stageSlug` is the "guide" pseudo-stage — two SEPARATE blocks as of
 * 2026-08-16, each independently calling bitesmart_build_stage_card_list()
 * for the same Stage, see that function's own comment in learning-search.php).
 *
 * UNLIKE every other content type's own `*_search_card()` function (Q&A/
 * Resource/Episode/Coloring Book — see render_episode_search_card() in
 * episode-display.php, etc.), this ISN'T a compact teaser — it's the exact
 * SAME full accordion row bitesmart_render_guide_chapter_row() renders
 * everywhere else on the pooled Guide page (video, text, badges, downloads,
 * all of it). Deliberate, per Janet: on the pooled page, where every result
 * IS a chapter, results should let a visitor actually view the chapter in
 * place, not link out to read it elsewhere — see [[be-bitesmart-guide-cpt-plan]]
 * in memory, "Front end: one pooled, searchable accordion — not link-out
 * cards". No `accordion_group` — chapters appearing in a mixed search/
 * browse list (possibly from different Guides once a second Guide post
 * type exists) should be independently openable, not forced into a single
 * "one at a time" group the way a single Guide's own page uses.
 *
 * Named `_pooled_card` (not `_search_card`, unlike every other content
 * type's own compact-teaser function — see render_episode_search_card() in
 * episode-display.php, etc.) because a genuine `render_guide_chapter_search_card()`
 * compact teaser also existed here from 2026-08-16 to 2026-09-04, used on a
 * REAL Stage's search/browse results — deleted outright once guide_chapter
 * was removed from that listing entirely (Janet's call: chapters will be
 * linked out from a Q&A Entry instead — see [[be-bitesmart-search-status]]
 * in memory), same "delete once nothing reuses it" follow-up Book's/Coloring
 * Book's own orphaned search-card functions got (see
 * [[be-bitesmart-book-cpt-status]] / [[be-bitesmart-coloring-book-status]]
 * in memory). Its Question heading (_bitesmart_chapter_question,
 * guide-chapter-cpt.php) is kept, unread by anything front-end for now —
 * see that field's own comment.
 *
 * @param array $attributes Block-style attributes ({ chapterId }).
 * @return string
 */
function render_guide_chapter_pooled_card( $attributes ) {
    $chapter_id = isset( $attributes['chapterId'] ) ? (int) $attributes['chapterId'] : 0;

    return bitesmart_render_guide_chapter_row( $chapter_id, array(
        'show_guide_link' => true,
    ) );
}

/**
 * Enqueues format-toggle.js + its style.css wherever a chapter row can actually appear. NOT a registered block, so it
 * can't rely on WordPress's automatic "saved content contains this block"
 * detection (has_block()) the way most blocks in this plugin do for their
 * OWN markup — but the block surfaces here DO place real blocks
 * (custom/guide-single, wherever an editor put the main Guide Page;
 * custom/learning-search AND custom/learning-browse, split 2026-08-16 —
 * either can independently render chapter rows for
 * the same Stage, see each block's own render callback), so has_block()
 * works for all three. The remaining surface (a chapter's own single-post
 * page) is a real template view, not block content at all — is_singular()
 * is the right check there. Guide itself is headless now (no permalink —
 * see guide-cpt.php), so there's no is_singular('guide') branch; its only
 * front end is the custom/guide-single block, already covered.
 *
 * custom/guide-description also checked here (added 2026-08-16) even
 * though it never renders a chapter row itself — its
 * OWN tiny bit of CSS (.guide-description-block) lives in this same
 * style.css file rather than a dedicated stylesheet of its own, same
 * "minimal, piggyback on this file" precedent custom/guide-single's own
 * output already set. The Table of Contents' own .guide-toc* CSS lives here
 * too; the Guide-stage custom/learning-search block is already covered by
 * the check below.
 *
 * Same webpack entry/asset.php/style-index.css pattern as pdf-toggle (see
 * that block's own manual enqueue in the main plugin file) — this file
 * isn't a block.json-registered block, so nothing enqueues it automatically.
 */
function bitesmart_enqueue_guide_chapter_display_assets() {
    $needs_assets = is_singular( 'guide_chapter' )
        || has_block( 'custom/learning-search' )
        || has_block( 'custom/learning-browse' )
        || has_block( 'custom/guide-single' )
        || has_block( 'custom/guide-description' );

    if ( ! $needs_assets ) {
        return;
    }

    // Wording for the language picker's restart dialog and status line. Requested
    // here, not per chapter: search results can add chapters after the page loads.
    bitesmart_needs_lang_restart_templates();
    bitesmart_needs_lang_change_status_template();

    // __FILE__ resolves to src/guide-chapter-display/guide-chapter-display.php
    // — same dirname(dirname(__FILE__)) + plugins_url()/plugin_dir_path()
    // idiom as src/qr-experience/render.php and
    // src/guide-chapter-panel/guide-chapter-panel.php (see either of those
    // files' comments for the full "why not plugin_dir_url(__FILE__)"
    // reasoning: webpack compiles this script into build/, not src/).
    $plugin_root = dirname( dirname( __FILE__ ) );

    $asset_file = plugin_dir_path( $plugin_root ) . 'build/guide-chapter-display/format-toggle.asset.php';
    if ( ! file_exists( $asset_file ) ) {
        return;
    }
    $asset = include $asset_file;

    wp_enqueue_script(
        'guide-format-toggle',
        plugins_url( 'build/guide-chapter-display/format-toggle.js', $plugin_root ),
        $asset['dependencies'],
        $asset['version'],
        true
    );

    $style_path = plugin_dir_path( $plugin_root ) . 'build/guide-chapter-display/style-format-toggle.css';
    if ( file_exists( $style_path ) ) {
        wp_enqueue_style(
            'guide-format-toggle',
            plugins_url( 'build/guide-chapter-display/style-format-toggle.css', $plugin_root ),
            array(),
            filemtime( $style_path )
        );
    }

    // The language restart dialog's styles (webpack keeps them out of style-*.css).
    wp_enqueue_style(
        'guide-format-toggle-dialog',
        plugins_url( 'build/guide-chapter-display/format-toggle.css', $plugin_root ),
        array(),
        $asset['version']
    );
}
add_action( 'wp_enqueue_scripts', 'bitesmart_enqueue_guide_chapter_display_assets' );
