<?php
/**
 * The files visitors can download for a Guide chapter: each video as MP4 and
 * MP3. Nothing is entered for these. They are worked out from the chapter's
 * audio links, because Cloudflare holds each pair under matching names:
 *
 *   plays     https://bbs-audio…/guide-audio/en/<name>.mp3
 *   downloads https://bbs-downloads…/guide-audio/en/<name>.mp3
 *             https://bbs-downloads…/guide-video/en/<name>.mp4
 *
 * File sizes are looked up when a chapter is saved and only read when a page is
 * viewed, like video lengths (video-lengths.php). A video without a size is not
 * offered, since that means it hasn't been found there yet.
 */

/**
 * @param string $audio_url A chapter's bbs-audio link.
 * @return array{video: string, audio: string}|array{} Empty for any other address.
 */
function bitesmart_guide_download_urls( $audio_url ) {
    if ( ! preg_match( '#^https://bbs-audio\.([^/]+)/guide-audio/(.+)\.mp3$#i', $audio_url, $match ) ) {
        return array();
    }
    list( , $domain, $name ) = $match;

    return array(
        'video' => "https://bbs-downloads.$domain/guide-video/$name.mp4",
        'audio' => "https://bbs-downloads.$domain/guide-audio/$name.mp3",
    );
}

/**
 * Asks Cloudflare how big a file is, without downloading it.
 *
 * Not wp_remote_head(): the bbs-downloads Worker only gives sizes for real
 * downloads, and WordPress would read such a download to its end.
 * get_headers() starts one and stops after the headers.
 *
 * @param string $url
 * @return int|WP_Error Bytes.
 */
function bitesmart_fetch_download_bytes( $url ) {
    $context = stream_context_create( array( 'http' => array(
        'timeout'         => 5,
        'follow_location' => 0,
    ) ) );
    // phpcs:ignore WordPress.PHP.NoSilencedErrors -- reported through the WP_Error
    $headers = @get_headers( $url, true, $context );
    if ( ! $headers ) {
        return new WP_Error( 'bitesmart_download_unreachable', error_get_last()['message'] ?? 'No answer' );
    }

    $status = $headers[0];
    $bytes  = (int) ( array_change_key_case( $headers )['content-length'] ?? 0 );
    if ( str_contains( $status, ' 404' ) ) {
        return new WP_Error( 'bitesmart_download_missing', 'There is no such file' );
    }
    if ( ! str_contains( $status, ' 200' ) || $bytes < 1 ) {
        return new WP_Error( 'bitesmart_download_no_size', "No size given ($status)" );
    }

    return $bytes;
}

/**
 * Looks up and stores the size of every file of a chapter. Always asks again,
 * so re-saving a chapter picks up a file that was added or replaced. If a lookup
 * fails, the file keeps the size it had, unless it is gone.
 *
 * @param int $chapter_id
 */
function bitesmart_update_guide_chapter_download_sizes( $chapter_id ) {
    $stored    = bitesmart_guide_chapter_download_bytes( $chapter_id );
    $sizes     = array();
    $reachable = true;

    foreach ( bitesmart_guide_chapter_video_parts( $chapter_id ) as $part ) {
        foreach ( $part['audio'] as $audio_url ) {
            $urls = bitesmart_guide_download_urls( $audio_url );
            if ( ! $urls ) {
                error_log( "Guide chapter $chapter_id: no downloads for $audio_url, which is not a bbs-audio link" );
            }

            foreach ( $urls as $url ) {
                // After one failed connection, don't make the editor wait for more.
                $bytes = $reachable ? bitesmart_fetch_download_bytes( $url ) : ( $stored[ $url ] ?? null );

                if ( is_wp_error( $bytes ) ) {
                    error_log( "Guide chapter $chapter_id, $url: " . $bytes->get_error_message() );
                    $code      = $bytes->get_error_code();
                    $reachable = 'bitesmart_download_unreachable' !== $code;
                    $bytes     = 'bitesmart_download_missing' === $code ? null : ( $stored[ $url ] ?? null );
                }
                if ( $bytes ) {
                    $sizes[ $url ] = $bytes;
                }
            }
        }
    }

    if ( $sizes !== $stored ) {
        update_post_meta( $chapter_id, '_bitesmart_chapter_download_bytes', $sizes );
    }
}

/**
 * Not save_post: that runs before the editor's new audio links are stored.
 */
add_action( 'rest_after_insert_guide_chapter', function ( $post ) {
    bitesmart_update_guide_chapter_download_sizes( $post->ID );
} );

/**
 * @param int $chapter_id
 * @return array<string, int> Download address => bytes.
 */
function bitesmart_guide_chapter_download_bytes( $chapter_id ) {
    $stored = get_post_meta( $chapter_id, '_bitesmart_chapter_download_bytes', true );
    return is_array( $stored ) ? $stored : array();
}
