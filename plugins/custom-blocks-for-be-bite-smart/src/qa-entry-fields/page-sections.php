<?php
/**
 * Lists the sections of a page that a link can jump to, for the Section
 * dropdown on a Q&A Entry's Educational Resources (index.js in this folder).
 *
 * Reads the finished page rather than the saved content, because blocks create
 * some ids themselves: "download-coloring-books" comes from
 * custom/coloring-books-list and appears nowhere in the Downloads page's text.
 * Nothing is stored, so new, renamed and removed sections are always current.
 *
 * What's left out, because a link to it would be useless or go nowhere:
 * - ids on form fields, scripts and icons
 * - hints and collapsed panels (anything named by aria-describedby or
 *   aria-controls), and anything hidden
 * - repeats of an id, since browsers only ever jump to the first one
 * Ids in the site header/footer, or added by JavaScript, aren't seen at all.
 */

function bitesmart_register_page_sections_route() {
    register_rest_route( 'bitesmart/v1', '/page-sections/(?P<id>\d+)', array(
        'methods'             => 'GET',
        'callback'            => 'bitesmart_page_sections_handle_request',
        'permission_callback' => 'bitesmart_page_sections_permission_check',
    ) );
}
add_action( 'rest_api_init', 'bitesmart_register_page_sections_route' );

/**
 * Anyone who can write a Q&A Entry, but a draft page's headings only for
 * people allowed to read that draft.
 */
function bitesmart_page_sections_permission_check( $request ) {
    $id = (int) $request['id'];
    return current_user_can( 'edit_posts' )
        && ( 'publish' === get_post_status( $id ) || current_user_can( 'read_post', $id ) );
}

function bitesmart_page_sections_handle_request( $request ) {
    $page = get_post( (int) $request['id'] );
    if ( ! $page || 'page' !== $page->post_type ) {
        return new WP_Error( 'bitesmart_page_not_found', __( 'Page not found.', 'custom-blocks' ), array( 'status' => 404 ) );
    }

    // Some blocks look up the page they're on.
    $GLOBALS['post'] = $page; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restored below
    setup_postdata( $page );
    $html = do_blocks( $page->post_content );
    wp_reset_postdata();

    return rest_ensure_response( bitesmart_page_sections_from_html( $html ) );
}

/**
 * @param string $html
 * @return array<int, array{id: string, label: string}> Sections with a heading
 *     first, then those without one (label ''), then computer-generated ids
 *     (e.g. "ecd-77adf837"). Each group is in page order.
 */
function bitesmart_page_sections_from_html( $html ) {
    if ( '' === trim( $html ) ) {
        return array();
    }

    $document = new DOMDocument();
    $previous = libxml_use_internal_errors( true ); // HTML5 tags are reported as errors
    $document->loadHTML( '<?xml encoding="utf-8"?>' . $html );
    libxml_clear_errors();
    libxml_use_internal_errors( $previous );
    $xpath = new DOMXPath( $document );

    // Hints and collapsed panels.
    $skip = array();
    foreach ( $xpath->query( '//@aria-describedby | //@aria-controls' ) as $attribute ) {
        foreach ( preg_split( '/\s+/', trim( $attribute->value ) ) as $id ) {
            $skip[ $id ] = true;
        }
    }

    $not_sections = 'self::script or self::style or self::template or self::input or self::select'
        . ' or self::textarea or self::button or self::label or ancestor-or-self::svg'
        . ' or ancestor-or-self::*[@hidden] or ancestor-or-self::*[@aria-hidden="true"]';

    $named     = array();
    $unnamed   = array();
    $generated = array();
    foreach ( $xpath->query( "//*[@id][not($not_sections)]" ) as $element ) {
        $id = $element->getAttribute( 'id' );
        if ( '' === $id || preg_match( '/\s/', $id ) || isset( $skip[ $id ] ) ) {
            continue;
        }
        $skip[ $id ] = true;

        $section = array(
            'id'    => $id,
            'label' => bitesmart_page_section_label( $element, $xpath ),
        );

        if ( preg_match( '/-(?=[a-f]*\d)[0-9a-f]{8}(-|$)/', $id ) ) {
            $generated[] = $section;
        } elseif ( '' === $section['label'] ) {
            $unnamed[] = $section;
        } else {
            $named[] = $section;
        }
    }

    return array_merge( $named, $unnamed, $generated );
}

/**
 * A section's own heading. '' if its first heading belongs to a card or
 * accordion item inside it: the wrapper around a list of questions isn't
 * called whatever the first question is.
 *
 * @param DOMElement $element
 * @param DOMXPath   $xpath
 * @return string
 */
function bitesmart_page_section_label( $element, $xpath ) {
    $heading = $xpath->query( './descendant-or-self::*[self::h1 or self::h2 or self::h3 or self::h4 or self::h5 or self::h6 or self::summary]', $element )->item( 0 );
    if ( ! $heading ) {
        return '';
    }

    for ( $node = $heading; ! $node->isSameNode( $element ); $node = $node->parentNode ) {
        if ( in_array( $node->nodeName, array( 'article', 'details' ), true ) ) {
            return '';
        }
    }

    return mb_strimwidth( trim( preg_replace( '/\s+/u', ' ', $heading->textContent ) ), 0, 80, '…' );
}
