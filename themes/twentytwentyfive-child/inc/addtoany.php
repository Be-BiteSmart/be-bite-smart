<?php

/**
 * AddToAny — append UTM params to shared URLs for attribution.
 *
 * Must run in the addtoany-core inline script *after* the plugin resets
 * a2a_config.callbacks (wp_head is too early). The share callback updates
 * data.url on each click (required for X and other direct service buttons).
 *
 * data-a2a-url on .a2a_kit is still the plain permalink in page HTML (set by the
 * plugin at render time). A ready callback syncs it to the UTM URL for consistency.
 */

function bebitesmart_addtoany_utm_inline_script() {
    if ( is_admin() ) {
        return;
    }

    // Plugin registers this handle in A2A_SHARE_SAVE_enqueue_script (priority 10).
    if ( ! wp_script_is( 'addtoany-core', 'registered' ) ) {
        return;
    }

    $inline_js = <<<'JS'
(function () {
	function bebitesmartUrlWithUtm(url) {
		try {
			var u = new URL(url, window.location.origin);
			u.searchParams.set('utm_source', 'word_of_mouth');
			u.searchParams.set('utm_medium', 'share');
			u.searchParams.set('utm_campaign', 'site_share');
			return u.href;
		} catch (e) {
			var base = (url || '').split('#')[0].split('?')[0];
			return (
				base +
				'?utm_source=word_of_mouth&utm_medium=share&utm_campaign=site_share'
			);
		}
	}

	window.a2a_config = window.a2a_config || {};
	a2a_config.linkurl = bebitesmartUrlWithUtm(
		window.location.href.split('#')[0]
	);
	a2a_config.callbacks = a2a_config.callbacks || [];
	function bebitesmartSyncA2aKitUrls() {
		var withUtm = bebitesmartUrlWithUtm(
			window.location.href.split('#')[0]
		);
		document.querySelectorAll('.a2a_kit[data-a2a-url]').forEach(function (kit) {
			kit.setAttribute('data-a2a-url', withUtm);
		});
	}

	a2a_config.callbacks.push({
		ready: bebitesmartSyncA2aKitUrls,
		share: function (data) {
			var withUtm = bebitesmartUrlWithUtm(
				data.url || window.location.href.split('#')[0]
			);
			if (withUtm !== data.url) {
				return { url: withUtm };
			}
		},
	});
})();
JS;

    wp_add_inline_script( 'addtoany-core', $inline_js, 'before' );
}

add_action( 'wp_enqueue_scripts', 'bebitesmart_addtoany_utm_inline_script', 20 );

/*
 * Load AddToAny's script only on pages that show share buttons.
 *
 * The plugin adds it to every page, and it contacts addtoany.com (and opens a
 * hidden frame there) even when there is nothing to share. No list of pages to
 * maintain: the plugin runs its A2A_SHARE_SAVE_services filter each time it
 * draws share buttons, so that filter running means this page has some.
 */

/**
 * Remembers whether share buttons were drawn during this page load.
 *
 * @param bool $drawn True to record that buttons were drawn.
 * @return bool
 */
function bebitesmart_addtoany_buttons_drawn( $drawn = false ) {
    static $buttons_drawn = false;
    if ( $drawn ) {
        $buttons_drawn = true;
    }
    return $buttons_drawn;
}

add_filter( 'A2A_SHARE_SAVE_services', function ( $services ) {
    bebitesmart_addtoany_buttons_drawn( true );
    return $services;
} );

// After the plugin (10) and the UTM script above (20). The scripts stay
// registered, so the plugin's settings and the UTM code stay attached to them.
add_action( 'wp_enqueue_scripts', function () {
    wp_dequeue_script( 'addtoany-core' );
    wp_dequeue_script( 'addtoany-jquery' );
}, 25 );

// The footer, because some templates (no-header-footer.php) draw their content
// after wp_head. 15 is after the plugin's floating buttons (10) and before
// WordPress prints footer scripts (20).
add_action( 'wp_footer', function () {
    // Not registered when the plugin is off or sharing scripts are disabled.
    if ( ! bebitesmart_addtoany_buttons_drawn() || ! wp_script_is( 'addtoany-core', 'registered' ) ) {
        return;
    }

    wp_enqueue_script( 'addtoany-core' );
    if ( wp_script_is( 'addtoany-jquery', 'registered' ) ) {
        wp_enqueue_script( 'addtoany-jquery' );
    }

    wp_enqueue_script(
        'bebitesmart-share-tooltips',
        get_stylesheet_directory_uri() . '/js/share-tooltips.js',
        array(),
        get_css_version( 'js/share-tooltips.js' ), // Hashes any file, not just CSS.
        true
    );
}, 15 );

/**
 * Gives AddToAny's text button the site's outline button look (style.css).
 *
 * The plugin has no setting for extra classes. If its HTML ever changes, this
 * finds nothing and the button is a plain link that still works.
 *
 * @param string $content Post content.
 * @return string
 */
function bebitesmart_addtoany_button_style( $content ) {
    return str_replace(
        'class="a2a_dd addtoany_no_icon',
        'class="a2a_dd addtoany_no_icon block-toggle-btn is-style-outline',
        $content
    );
}

// The plugin adds its buttons to the content at 98.
add_filter( 'the_content', 'bebitesmart_addtoany_button_style', 99 );
