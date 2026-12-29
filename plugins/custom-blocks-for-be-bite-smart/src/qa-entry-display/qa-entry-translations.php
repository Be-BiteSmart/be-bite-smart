<?php
/**
 * Reads and saves a Q&A Entry's Spanish in TranslatePress's own storage, for
 * the "Review Q&As" screen (src/qa-review/) and the Spanish search
 * (src/learning-search/). There is no separate copy, so TranslatePress's editor
 * and these always show the same thing.
 *
 * TranslatePress translates one piece of text at a time and finds it by its
 * exact English, so an answer is split here the same way it is on the page:
 * every paragraph line and list item is a piece. Rewording one leaves it
 * without a translation until someone translates it again.
 *
 * The site uses TranslatePress's "Manual Translation Only" setting, so text
 * nobody has opened in its editor isn't in its storage yet. Saving adds it.
 */

/** TranslatePress's query component, null when it isn't active. */
function bitesmart_trp_query() {
    return class_exists( 'TRP_Translate_Press' ) ? TRP_Translate_Press::get_trp_instance()->get_component( 'query' ) : null;
}

/**
 * The parts of an entry that can be translated, in page order. Labels shared
 * by every entry ("Recommended Reading/Watching", chapter titles) aren't
 * included, because they only need translating once, in TranslatePress.
 *
 * @param int $entry_id
 * @return array<string, array{kind: string, text: string, keys: string[]}>
 *     Keyed by a short id made from the English, so a changed piece gets a new
 *     one. kind is 'question', 'answer' or 'link'. text is the plain English.
 *     keys is every form TranslatePress may look it up by.
 */
function bitesmart_qa_entry_pieces( $entry_id ) {
    // HTML as render_qa_entry_block() prints it.
    $found = array( array( 'question', esc_html( get_the_title( $entry_id ) ) ) );

    foreach ( bitesmart_qa_entry_answer_blocks( (string) get_post_meta( $entry_id, '_bitesmart_qa_answer_text', true ) ) as $block ) {
        foreach ( $block['lines'] as $line ) {
            $found[] = array( 'answer', esc_html( $line ) );
        }
    }

    // Only link text typed for this entry. Page and chapter titles are shared.
    foreach ( array( '_bitesmart_qa_educational_resources', '_bitesmart_qa_recommended_chapters' ) as $meta_key ) {
        $rows = get_post_meta( $entry_id, $meta_key, true );
        foreach ( is_array( $rows ) ? $rows : array() as $row ) {
            $found[] = array( 'link', esc_html( $row['label'] ?? '' ) );
        }
    }

    $pieces = array();
    foreach ( $found as list( $kind, $html ) ) {
        $html = trim( $html );
        $text = html_entity_decode( $html, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        if ( '' === $html || is_numeric( $text ) ) {
            continue; // TranslatePress skips plain numbers
        }
        $id = md5( $html );
        if ( ! isset( $pieces[ $id ] ) ) {
            $pieces[ $id ] = array(
                'kind' => $kind,
                'text' => $text,
                // The server looks for the HTML ("dog&#8217;s"). The browser,
                // for questions added by paging or searching, looks for the
                // plain text ("dog’s").
                'keys' => array_values( array_unique( array( $html, $text ) ) ),
            );
        }
    }
    return $pieces;
}

/**
 * A translation as it's typed: one line of plain text. Also used to compare
 * two of them.
 */
function bitesmart_qa_clean_translation( $text ) {
    return sanitize_text_field( html_entity_decode( (string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
}

/**
 * The saved translations of some pieces.
 *
 * @param array  $pieces From bitesmart_qa_entry_pieces().
 * @param string $locale TranslatePress's language code, e.g. "es_MX".
 * @return array<string, string> Piece id => plain text, '' if not translated.
 */
function bitesmart_qa_piece_translations( $pieces, $locale ) {
    $query = bitesmart_trp_query();
    $rows  = $query && $pieces
        ? $query->get_existing_translations( array_values( array_unique( array_merge( ...array_values( array_column( $pieces, 'keys' ) ) ) ) ), $locale )
        : array();

    $translations = array();
    foreach ( $pieces as $id => $piece ) {
        $translations[ $id ] = '';
        foreach ( $piece['keys'] as $key ) {
            if ( '' === $translations[ $id ] && isset( $rows[ $key ] ) ) {
                $translations[ $id ] = html_entity_decode( bitesmart_qa_clean_translation( $rows[ $key ]->translated ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
            }
        }
    }
    return $translations;
}

/**
 * Saves translations the way TranslatePress's editor does, marked as done by a
 * person. An empty one removes the translation, so the English shows again.
 *
 * @param array                 $pieces  From bitesmart_qa_entry_pieces().
 * @param array<string, string> $changes Piece id => translation.
 * @param string                $locale
 * @return true|WP_Error
 */
function bitesmart_save_qa_piece_translations( $pieces, $changes, $locale ) {
    $error = new WP_Error( 'bitesmart_translation_not_saved', __( 'TranslatePress did not save the translation.', 'custom-blocks' ) );
    $query = bitesmart_trp_query();
    if ( ! $query ) {
        return $error;
    }

    $by_key = array();
    foreach ( $changes as $id => $translation ) {
        foreach ( $pieces[ $id ]['keys'] as $key ) {
            $by_key[ $key ] = bitesmart_qa_clean_translation( $translation );
        }
    }
    if ( ! $by_key ) {
        return true;
    }
    $keys = array_map( 'strval', array_keys( $by_key ) );

    // The database ignores capitals and accents when it looks text up, so
    // compare again here.
    $find_rows = function () use ( $query, $keys, $locale ) {
        return array_filter( (array) $query->get_string_rows( array(), $keys, $locale ), function ( $row ) use ( $keys ) {
            return in_array( $row->original, $keys, true );
        } );
    };

    $new = array_diff( $keys, array_column( $find_rows(), 'original' ) );
    if ( $new ) {
        $query->insert_strings( $new, $locale );
    }

    $updates = array();
    foreach ( $find_rows() as $row ) {
        $translation = $by_key[ $row->original ];
        $updates[]   = array(
            'id'         => (int) $row->id,
            'original'   => $row->original,
            'translated' => $translation,
            'status'     => '' === $translation ? $query->get_constant_not_translated() : $query->get_constant_human_reviewed(),
            'block_type' => $query->get_constant_block_type_regular_string(),
        );
    }
    if ( array_diff( $keys, array_column( $updates, 'original' ) )
        || false === $query->update_strings( $updates, $locale, array( 'id', 'translated', 'status', 'block_type' ) ) ) {
        return $error;
    }

    // TranslatePress's own "saved" signal. Refreshes the saved search lists
    // (video-title-card.php).
    $settings = TRP_Translate_Press::get_trp_instance()->get_component( 'settings' )->get_settings();
    do_action( 'trp_save_editor_translations_regular_strings', array( $locale => $updates ), $settings );

    bitesmart_clear_translated_qa_pages( $locale );
    return true;
}

/**
 * Makes WP Super Cache drop its copies of the pages that list Q&As in one
 * language, so a new translation shows up without clearing the whole site.
 */
function bitesmart_clear_translated_qa_pages( $locale ) {
    if ( ! function_exists( 'wpsc_delete_url_cache' ) || ! function_exists( 'get_supercache_dir' ) ) {
        return;
    }
    foreach ( get_posts( array( 'post_type' => 'page', 'numberposts' => -1 ) ) as $page ) {
        if ( has_block( 'custom/learning-browse', $page ) || has_block( 'custom/learning-search', $page ) || has_block( 'custom/qa-entry', $page ) ) {
            wpsc_delete_url_cache( bitesmart_trp_url( get_permalink( $page ), $locale ) );
        }
    }
}

/**
 * All of the translated text of several entries, for searching.
 *
 * @param int[]  $entry_ids
 * @param string $lang Short language code.
 * @return array<int, string> Entry ID => text, '' if nothing is translated.
 */
function bitesmart_qa_entries_translated_text( $entry_ids, $lang ) {
    $locale = bitesmart_trp_locale( $lang );
    if ( ! $locale || ! $entry_ids ) {
        return array();
    }

    // One lookup for all of them. An id stands for the same English in every
    // entry, so sharing them is fine.
    $by_entry     = array_combine( $entry_ids, array_map( 'bitesmart_qa_entry_pieces', $entry_ids ) );
    $translations = bitesmart_qa_piece_translations( array_merge( ...array_values( $by_entry ) ), $locale );

    return array_map( function ( $pieces ) use ( $translations ) {
        return trim( implode( ' ', array_filter( array_intersect_key( $translations, $pieces ) ) ) );
    }, $by_entry );
}
