<?php
/**
 * Guide chapter video lengths ("4:40"): looked up from Vimeo when a chapter is
 * saved, stored on the chapter, and only read from there when a page is viewed.
 */

/**
 * Asks Vimeo how long a video is, through its public oEmbed address (no
 * account or key needed).
 *
 * @param string|int $vimeo_id
 * @return int|WP_Error Seconds.
 */
function bitesmart_fetch_vimeo_seconds( $vimeo_id ) {
    $response = wp_safe_remote_get(
        add_query_arg( 'url', rawurlencode( 'https://vimeo.com/' . $vimeo_id ), 'https://vimeo.com/api/oembed.json' ),
        array( 'timeout' => 5 )
    );
    if ( is_wp_error( $response ) ) {
        return $response;
    }

    $status  = wp_remote_retrieve_response_code( $response );
    $data    = json_decode( wp_remote_retrieve_body( $response ), true );
    $seconds = (int) ( $data['duration'] ?? 0 );
    if ( 200 !== $status || $seconds < 1 ) {
        return new WP_Error( 'bitesmart_vimeo_no_length', "Vimeo gave no length (HTTP $status)" );
    }

    return $seconds;
}

/**
 * Looks up and stores the length of every video in a chapter. Always asks
 * again, so re-saving a chapter picks up a file replaced under the same link.
 * If a lookup fails, that video keeps the length it already had, if any.
 *
 * Stored as Vimeo ID => seconds rather than by language, so changing a link
 * can never leave the old video's length showing next to the new one.
 *
 * @param int $chapter_id
 */
function bitesmart_update_guide_chapter_video_lengths( $chapter_id ) {
    $stored    = bitesmart_guide_chapter_video_seconds( $chapter_id );
    $lengths   = array();
    $reachable = true;

    foreach ( bitesmart_guide_chapter_video_parts( $chapter_id ) as $part ) {
        foreach ( $part['ids'] as $vimeo_id ) {
            // After one failed connection, don't make the editor wait for more.
            $seconds = $reachable ? bitesmart_fetch_vimeo_seconds( $vimeo_id ) : null;

            if ( is_wp_error( $seconds ) ) {
                error_log( "Guide chapter $chapter_id, video $vimeo_id: " . $seconds->get_error_message() );
                $reachable = 'bitesmart_vimeo_no_length' === $seconds->get_error_code();
                $seconds   = null;
            }

            $seconds = $seconds ?? $stored[ $vimeo_id ] ?? null;
            if ( $seconds ) {
                $lengths[ $vimeo_id ] = $seconds;
            }
        }
    }

    if ( $lengths === $stored ) {
        return;
    }

    update_post_meta( $chapter_id, '_bitesmart_chapter_video_seconds', $lengths );
    bitesmart_stage_cards_bump_generation(); // cached search results contain the lengths
}

/**
 * Not save_post: that runs before the editor's new video links are stored.
 */
add_action( 'rest_after_insert_guide_chapter', function ( $post ) {
    bitesmart_update_guide_chapter_video_lengths( $post->ID );
} );

/**
 * @param int $chapter_id
 * @return array<int, int> Vimeo ID => seconds.
 */
function bitesmart_guide_chapter_video_seconds( $chapter_id ) {
    $stored = get_post_meta( $chapter_id, '_bitesmart_chapter_video_seconds', true );
    return is_array( $stored ) ? $stored : array();
}

/**
 * @param int $seconds
 * @return string "4:40", or "1:02:05" from an hour up.
 */
function bitesmart_format_video_length( $seconds ) {
    return $seconds >= HOUR_IN_SECONDS
        ? sprintf( '%d:%02d:%02d', intdiv( $seconds, 3600 ), intdiv( $seconds, 60 ) % 60, $seconds % 60 )
        : sprintf( '%d:%02d', intdiv( $seconds, 60 ), $seconds % 60 );
}

/**
 * One video's length in every language it has, with only the current one
 * showing; switching language swaps which is hidden (shared/video-lengths.js).
 *
 * Screen readers get "4 minutes 40 seconds", because "4:40" can be read out as
 * a time of day. Each number has its own element so TranslatePress sees just
 * the words, not a new phrase to translate for every length.
 *
 * @param array<string, int> $seconds_by_lang
 * @param string             $current_lang
 * @param bool               $in_words Show "4 min 40 sec" instead of "4:40", for
 *     places where a bare time wouldn't say what it is.
 * @return string HTML, or '' if no length is known.
 */
function bitesmart_render_video_lengths( array $seconds_by_lang, $current_lang, $in_words = false ) {
    $html = '';

    foreach ( $seconds_by_lang as $lang => $seconds ) {
        $hours   = intdiv( $seconds, 3600 );
        $minutes = intdiv( $seconds, 60 ) % 60;
        $rest    = $seconds % 60;
        $units   = array(
            array( $hours, _n( 'hour', 'hours', $hours, 'custom-blocks' ), __( 'hr', 'custom-blocks' ) ),
            array( $minutes, _n( 'minute', 'minutes', $minutes, 'custom-blocks' ), __( 'min', 'custom-blocks' ) ),
            array( $rest, _n( 'second', 'seconds', $rest, 'custom-blocks' ), __( 'sec', 'custom-blocks' ) ),
        );

        $spoken = '';
        $short  = '';
        foreach ( $units as list( $amount, $unit, $short_unit ) ) {
            if ( $amount ) {
                $spoken .= '<span>' . $amount . '</span> ' . esc_html( $unit ) . ' ';
                $short  .= '<span>' . $amount . '</span> ' . esc_html( $short_unit ) . ' ';
            }
        }

        $html .= sprintf(
            '<span data-length-lang="%s"%s><span aria-hidden="true">%s</span><span class="screen-reader-text">%s</span></span>',
            esc_attr( $lang ),
            $lang === $current_lang ? '' : ' hidden',
            $in_words ? trim( $short ) : esc_html( bitesmart_format_video_length( $seconds ) ),
            trim( $spoken )
        );
    }

    return $html;
}
