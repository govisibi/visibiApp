<?php
/**
 * Correct what the pages say before the marketing of January 2027: Guard is not open yet, Black Friday 2026 is over,
 * two links lead nowhere, and Radar asks ChatGPT, Claude and Gemini. Takes WordPress's two example pages offline.
 *
 * Runs once. The text before the change is kept with each page (_visibi_before_january_2027).
 * A sentence it cannot find is left alone and named in the log: it never stops the website from starting.
 */
if ( PHP_SAPI !== 'cli' ) { exit( "CLI only\n" ); }

$dry_run = in_array( '--dry-run', $argv, true );
$site_url = rtrim( getenv( 'VISIBI_SITE_URL' ) ?: 'https://govisibi.ai', '/' );
$_SERVER['HTTP_HOST'] = (string) parse_url( $site_url, PHP_URL_HOST );
$_SERVER['HTTPS'] = str_starts_with( $site_url, 'https://' ) ? 'on' : 'off';
require ( getenv( 'VISIBI_WORDPRESS' ) ?: '/var/www/html' ) . '/wp-load.php';

global $wpdb;
$marker = 'visibi_january_content_2027';
if ( $wpdb->prefix !== 'v2_' ) { echo "January content: unexpected table prefix, nothing changed\n"; exit( 0 ); }
if ( ! $dry_run && get_option( $marker ) === '1' ) { echo "January content already updated\n"; exit( 0 ); }

/** A pattern that finds this text however WordPress stored its quotes, spaces and ampersands. */
function visibi_text_pattern( $text ) {
    $same = array(
        '’' => "(?:’|'|&#8217;|&rsquo;|&#039;)", '—' => '(?:—|&#8212;|&mdash;)', '→' => '(?:→|&rarr;)', '·' => '(?:·|&middot;)',
        '✓' => '(?:✓|&#10003;)', ' ' => '(?:\s|&nbsp;)+', '&' => '(?:&amp;|&#038;|&)', '£' => '(?:£|&pound;)',
    );
    $out = '';
    foreach ( mb_str_split( $text ) as $letter ) { $out .= $same[ $letter ] ?? preg_quote( $letter, '/' ); }
    return $out;
}
/** The whole <div> that starts at this place, with everything in it. Null when it is not closed. */
function visibi_div_at( $html, $start ) {
    $depth = 0;
    if ( ! preg_match_all( '/<(\/?)div\b[^>]*>/i', $html, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE, $start ) || $tags[0][0][1] !== $start ) { return null; }
    foreach ( $tags as $tag ) {
        $depth += $tag[1][0] === '/' ? -1 : 1;
        if ( $depth === 0 ) { return substr( $html, $start, $tag[0][1] + strlen( $tag[0][0] ) - $start ); }
    }
    return null;
}
/** Remove the smallest <div> that holds all these texts. */
function visibi_without( ...$texts ) {
    return function ( $html, &$found ) use ( $texts ) {
        $smallest = null;
        preg_match_all( '/<div\b/i', $html, $starts, PREG_OFFSET_CAPTURE );
        foreach ( $starts[0] as $start ) {
            $div = visibi_div_at( $html, $start[1] );
            if ( $div === null || ( $smallest && strlen( $div ) >= strlen( $smallest[1] ) ) ) { continue; }
            foreach ( $texts as $text ) { if ( ! preg_match( '/' . visibi_text_pattern( $text ) . '/u', $div ) ) { continue 2; } }
            $smallest = array( $start[1], $div );
        }
        $found = $smallest ? 1 : 0;
        return $smallest ? substr_replace( $html, '', $smallest[0], strlen( $smallest[1] ) ) : $html;
    };
}
/** Change a piece of the page only: from one text up to another. */
function visibi_between( $from, $to, $changes ) {
    return function ( $html, &$found ) use ( $from, $to, $changes ) {
        $start = strpos( $html, $from );
        $end = $start === false ? false : strpos( $html, $to, $start );
        if ( $end === false ) { $found = 0; return $html; }
        $part = substr( $html, $start, $end - $start );
        $found = 1;
        foreach ( $changes as $pattern => $new ) {
            $part = preg_replace( $pattern, $new, $part, -1, $n );
            if ( ! $n ) { $found = 0; return $html; }
        }
        return substr( $html, 0, $start ) . $part . substr( $html, $end );
    };
}
$crossed_out = '/<(div|span) style="[^"]*text-decoration:\s*line-through[^"]*"><span>[^<]*<\/span><\/\1>/';

$pages = array(
    'guard' => array(
        array( 'Store health monitor · 7-day free trial', 'Store health monitor · Opening soon' ),
        array( 'Start 7-day free trial →', 'Ask about Guard →' ),
        array( '✓ From £49/mo', '✓ Opening soon, from £49/mo' ),
        array( 'WHY TEAMS TRUST GUARD', 'WHY GUARD' ),
        visibi_without( 'TRUSTED BY ECOMMERCE TEAMS AT', 'Customer logo' ),
        visibi_without( 'Peter H.', 'Joanna V.', 'Sarah M.' ),
        array( '7-day free trial, no card', 'Be the first to try it' ),
        array( 'Try every check on your own store first. Cancel anytime in two clicks — no lock-in.', 'Tell us about your store, and we will write to you when Guard opens.' ),
        visibi_without( 'Limited-time offer', 'Apply' ),
        function ( $html, &$found ) use ( $crossed_out ) { return preg_replace( $crossed_out, '', $html, -1, $found ); },
        array( '✓ 7-day free trial on every plan', '✓ Planned prices, confirmed when Guard opens' ),
        array( 'Is there a free trial?', 'When does Guard open?' ),
        array( 'Yes — every plan starts with a 7-day free trial. Cancel before it ends and you won’t be charged.', 'Soon. Tell us about your store in the form on this page, and we will write to you when it does.' ),
    ),
    'tools' => array(
        array( '✓ 7-day free trial on Radar and Guard', '✓ 7-day free trial on Radar' ),
        array( '✓ 50% off + EXTRA20', '✓ Free plan on Betterfound' ),
        visibi_between( '>VISIBI GUARD<', '>BETTERFOUND<', array(
            '/7-DAY FREE TRIAL/' => 'OPENING SOON',
            $crossed_out => '',
            '/Start free trial/' => 'Ask about Guard',
            '/<a\b[^>]*>Log in<\/a>/' => '',
        ) ),
        array( 'Radar runs at app.govisibi.ai and Guard at guard.govisibi.ai.', 'Radar runs at app.govisibi.ai, and Betterfound at app.betterfound.ai. Guard is not open yet.' ),
    ),
    'peak-traffic-readiness' => array(
        array( 'href="Guard.dc.html#checks"', 'href="/guard/#checks"' ),
        array( 'NEW TOOL · VISIBI GUARD', 'OPENING SOON · VISIBI GUARD' ),
        array( 'Start free trial →', 'See Guard →' ),
        array( 'BLACK FRIDAY 2026', 'BLACK FRIDAY 2027' ),
        array( 'Fri 27 Nov 2026', 'Fri 26 Nov 2027' ),
        array( 'Mon 30 Nov 2026', 'Mon 29 Nov 2027' ),
        array( 'mid-Dec 2026', 'mid-Dec 2027' ),
        array( 'Sat 26 Dec 2026', 'Sun 26 Dec 2027' ),
    ),
    'about' => array(
        array( 'href="GEO.dc.html#audit"', 'href="/geo/#audit"' ),
        array( 'Qatar · Saudi Arabia · Turkey · Canada · all 50 states', 'Qatar · Saudi Arabia · Turkey · Canada · and more' ),
        function ( $html, &$found ) { return preg_replace( '/<span\b[^>]*>Drop a photo here<\/span>/', '', $html, -1, $found ); },
    ),
    'home' => array(
        array( 'How 6+ AI engines describe your brand today', 'How ChatGPT, Claude and Gemini describe your brand today' ),
    ),
    'geo' => array(
        array( 'competitors across ChatGPT, Gemini and Perplexity.', 'competitors across ChatGPT, Claude and Gemini.' ),
    ),
);
// what Google and shared links say
$seo = array(
    'radar' => array( 'title' => 'VISIBI Radar | AI Visibility Tracker for ChatGPT, Claude & Gemini', 'metadesc' => 'See how ChatGPT, Claude and Gemini name and cite your brand and your competitors, and what to publish to change it.' ),
    'guard' => array( 'title' => 'VISIBI Guard | Checkout & Store Health Monitoring', 'metadesc' => 'Checkout testing, error and conversion monitoring with AI diagnosis for Magento, Adobe Commerce, Shopify and WooCommerce. Opening soon.' ),
    'betterfound' => array( 'title' => 'Betterfound | AI Product Finder for Your Online Store', 'metadesc' => 'Shoppers ask your store for what they want in their own words, and you see what they asked for and where the store fell short. Free plan.' ),
);

foreach ( $pages as $slug => $changes ) {
    $page = 'home' === $slug ? get_post( (int) get_option( 'page_on_front' ) ) : get_page_by_path( $slug );
    if ( ! $page ) { echo "$slug: page not found\n"; continue; }
    $html = $page->post_content;
    $missing = array();
    foreach ( $changes as $i => $change ) {
        $found = 0;
        $new = is_array( $change )
            ? preg_replace_callback( '/' . visibi_text_pattern( $change[0] ) . '/u', function () use ( $change ) { return $change[1]; }, $html, -1, $found )
            : $change( $html, $found );
        if ( ! is_string( $new ) || ! $found ) { $missing[] = is_array( $change ) ? $change[0] : 'change ' . ( $i + 1 ); continue; }
        $html = $new;
    }
    echo $slug . ': ' . ( count( $changes ) - count( $missing ) ) . ' of ' . count( $changes ) . " changes\n";
    foreach ( $missing as $text ) { echo "  not found: $text\n"; }
    if ( $dry_run || $html === $page->post_content ) { continue; }
    add_post_meta( $page->ID, '_visibi_before_january_2027', wp_slash( $page->post_content ), true );
    $wpdb->update( $wpdb->posts, array( 'post_content' => $html, 'post_modified' => current_time( 'mysql' ), 'post_modified_gmt' => current_time( 'mysql', true ) ), array( 'ID' => $page->ID ) );
    clean_post_cache( $page->ID );
}
foreach ( $seo as $slug => $values ) {
    $page = get_page_by_path( $slug );
    if ( ! $page ) { echo "$slug: page not found\n"; continue; }
    foreach ( $values as $name => $value ) {
        echo "$slug $name: " . ( get_post_meta( $page->ID, "_yoast_wpseo_$name", true ) ?: 'none' ) . " -> $value\n";
        if ( ! $dry_run ) { update_post_meta( $page->ID, "_yoast_wpseo_$name", $value ); }
    }
}
// WordPress's own examples, only while they still hold the example text. They stay in WordPress as drafts.
foreach ( array( array( 'sample-page', 'page', 'This is an example page' ), array( 'hello-world', 'post', 'Welcome to WordPress' ) ) as $example ) {
    $post = get_page_by_path( $example[0], OBJECT, $example[1] );
    if ( ! $post || 'publish' !== $post->post_status || ! str_contains( $post->post_content, $example[2] ) ) { echo "$example[0]: not an example that is live, left alone\n"; continue; }
    echo "$example[0]: offline\n";
    if ( ! $dry_run ) { wp_update_post( array( 'ID' => $post->ID, 'post_status' => 'draft' ) ); }
}
if ( ! $dry_run ) {
    wp_cache_flush();
    update_option( $marker, '1', false );
}
