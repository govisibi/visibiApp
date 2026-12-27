<?php
/**
 * The claims the owner did not confirm go off the website, as the owner asked on 27 December 2026: partner badges and awards,
 * certificates, clients in 18 countries, years of experience that do not add up, past uptime, round-the-clock engineers,
 * counters that look live, the job adverts and "3 build slots left". The About page gets the approved text about the team.
 * What a paid plan includes stays as it is.
 *
 * Runs once. The text before the change is kept with each page (_visibi_before_unconfirmed_removed).
 * Something it cannot find is left alone and named in the log: it never stops the website from starting.
 */
if ( PHP_SAPI !== 'cli' ) { exit( "CLI only\n" ); }

/** The whole element that starts at this place, with everything in it. Null when it is not closed. */
function visibi_whole_element( $html, $start, $tag ) {
    $depth = 0;
    if ( ! preg_match_all( '/<(\/?)' . $tag . '\b[^>]*>/i', $html, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE, $start ) || $tags[0][0][1] !== $start ) { return null; }
    foreach ( $tags as $found ) {
        $depth += $found[1][0] === '/' ? -1 : 1;
        if ( $depth === 0 ) { return substr( $html, $start, $found[0][1] + strlen( $found[0][0] ) - $start ); }
    }
    return null;
}
/** Put something else in place of the smallest element that holds all these texts. */
function visibi_replace_smallest( $html, $tag, $texts, $new, &$count ) {
    $smallest = null;
    preg_match_all( '/<' . $tag . '\b/i', $html, $starts, PREG_OFFSET_CAPTURE );
    foreach ( $starts[0] as $start ) {
        $element = visibi_whole_element( $html, $start[1], $tag );
        if ( $element === null || ( $smallest && strlen( $element ) >= strlen( $smallest[1] ) ) ) { continue; }
        foreach ( $texts as $text ) { if ( ! str_contains( $element, $text ) ) { continue 2; } }
        $smallest = array( $start[1], $element );
    }
    if ( ! $smallest ) { return $html; }
    ++$count;
    return substr_replace( $html, $new, $smallest[0], strlen( $smallest[1] ) );
}
/** A sentence as a pattern, whichever way its quotes, dashes and & are written in the page. */
function visibi_as_pattern( $text ) {
    return '/' . strtr( preg_quote( $text, '/' ), array(
        '’' => "(?:’|'|&#8217;|&rsquo;|&#0?39;)",
        '—' => '(?:—|&#8212;|&mdash;)',
        '&' => '(?:&amp;|&#0?38;|&)',
        '·' => '(?:·|&middot;)',
    ) ) . '/u';
}
/** "Certified architects" and the like. Certificates that are not about the team (SSL, consent tools, courses) stay. */
function visibi_without_certified( $text ) {
    $who = '(?= (?:(?:AWS|Azure|Google Cloud|OCI|Oracle|cloud|platform|ecommerce|Adobe Commerce Cloud|Adobe Commerce|Magento|and|Azure,|AWS,|Cloud,) ?)*(?i:architects?|developers?|consultants?|specialists|engineers)\b)';
    return preg_replace(
        array( '/\bCertified (?=(?:AWS|Azure|Google Cloud|OCI) cost optimisation)/', '/\bAdobe Commerce-certified developers/', '/\bCertified' . $who . '/', '/\bcertified' . $who . '/' ),
        array( '', 'senior Adobe Commerce developers', 'Senior', 'senior' ), $text );
}

/** The page's HTML without the claims. Names in $missing what it expected and did not find. */
function visibi_without_claims( $html, $slug, $type, $about, &$missing ) {
    $everywhere = array(
        '✓ Clients in 18 countries' => '',
        '60+ years’ combined experience' => 'almost 50 years’ combined experience',
        'from engineers with 20+ years’ experience.' => 'from senior engineers.',
        'from engineers who have kept stores online for 20 years.' => 'from senior engineers.',
        'When something breaks at 2am, you reach an engineer who knows your codebase — not a ticket queue.' => 'When something breaks, you reach an engineer who knows your codebase — not a ticket queue.',
        'UK engineers, 24/7' => 'UK engineers',
        'monitored 24/7, with alerts to our on-call engineers.' => 'monitored 24/7, with alerts to our engineers.',
        'UK engineers on call when it matters.' => 'UK engineers when it matters.',
        'Support 24/7' => 'Support',
        'and UK engineers on call.' => 'and UK engineers.',
        'yourstore.com · live' => 'yourstore.com · example',
        'LIVE PROTECTION · YOUR SITE' => 'EXAMPLE · YOUR SITE',
        'SUPPORT DESK · LIVE' => 'EXAMPLE · SUPPORT DESK',
        'FLEET JOBS · LIVE' => 'EXAMPLE · FLEET JOBS',
        'WORDPRESS SITE · LIVE' => 'EXAMPLE · WORDPRESS SITE',
        'WEB HOSTING · LIVE' => 'EXAMPLE · WEB HOSTING',
        'MANAGED HOSTING · LIVE' => 'EXAMPLE · MANAGED HOSTING',
        'MAGENTO STORE · LIVE' => 'EXAMPLE · MAGENTO STORE',
        'AWS APP · LIVE' => 'EXAMPLE · AWS APP',
        'BLACK FRIDAY · LIVE' => 'EXAMPLE · BLACK FRIDAY',
        'Are your consultants certified?' => 'Who does the work?',
    );
    // On single pages, each found once: 'old' => 'new' replaces, array( tag, texts ) removes the smallest element with them.
    $hosting = array( array( 'div', array( 'uptime, last 12 months', 'critical response', 'UK engineers on call' ) ) );
    $single = array(
        'home' => array( 'with engineers who’ve done it for 25 years.' => 'with senior engineers.', '✓ 25 years’ experience' => '✓ Almost 50 years’ combined experience' ),
        'guard' => array( 'Built by engineers who’ve run stores for 25 years.' => 'Built by ecommerce engineers.', array( 'div', array( '25 yrs', 'ecommerce experience' ) ) ),
        'adobe-commerce-cloud' => array( 'by senior developers with 20+ years of Magento experience.' => 'by senior developers who know Magento.', array( 'div', array( '20+', 'Years on Magento' ) ) ),
        'shopify-plus' => array( 'Shopify Plus development partner' => 'Shopify Plus development' ),
        'oracle-cloud-vs-aws' => array( 'Do you have certified architects for both?' => 'Do you work with both?' ),
        'digital-transformation' => array( 'Yes — most of our transformation clients are retailers, distributors and service businesses.' => 'Yes — we plan this work for businesses such as retailers, distributors and service companies.' ),
        'peak-traffic-readiness' => array(
            'Delivered by senior engineers who have run peak trading on Magento, Adobe Commerce and Shopify Plus for over 20 years.' => 'Delivered by senior engineers who know Magento, Adobe Commerce and Shopify Plus.',
            array( 'div', array( '20+ years', 'experience running peak trading' ) ),
            'Most clients combine Load Test and Remediation with Peak Cover.' => 'You can combine Load Test and Remediation with Peak Cover.',
            'MOST CLIENTS START HERE' => 'RECOMMENDED',
            'MOST CLIENTS COMBINE' => 'TOGETHER',
        ),
        'ecommerce-development' => array(
            array( 'div', array( 'Only 3 build slots left' ) ),
            array( 'section', array( 'Adobe Solution Partner', 'Cyber Essentials' ) ),
            array( 'span', array( '20+ YRS' ) ),
            'Work directly with top ecommerce engineers with 20+ years’ experience —' => 'Work directly with senior ecommerce engineers —',
            'Senior developers, 20+ years' => 'Senior developers',
            array( 'div', array( '20+', 'Years average senior developer experience' ) ),
            'A real engineer with 20+ years’ experience reviews' => 'A senior engineer reviews',
            'Most clients move onto a growth retainer:' => 'You can move onto a growth retainer:',
        ),
        'about' => array( ', with 24/7 cover for critical support' => '' ),
        'web-hosting' => $hosting, 'wordpress-hosting' => $hosting, 'managed-hosting' => $hosting, 'magento-hosting' => $hosting, 'aws-managed-hosting' => $hosting,
    );
    foreach ( $everywhere as $old => $new ) { $html = preg_replace( visibi_as_pattern( $old ), $new, $html ); }
    $html = preg_replace( '/<span>\s*<\/span>(?=<\/div>\s*<\/div>\s*<div style="background: rgb\(244, 246, 251\))/', '', $html ); // the 18 countries' own line
    $html = preg_replace( '/Yes (?:—|&#8212;|&mdash;) engagements are led by certified ([A-Za-z ]+) architects\. Certificates available on request\./u', 'A senior $1 architect leads the work, from the first call to the handover.', $html );
    // "Led by certified cloud architects", with the list of certificates
    while ( preg_match( '/<section id="certified"/', $html, $match, PREG_OFFSET_CAPTURE ) ) {
        $section = visibi_whole_element( $html, $match[0][1], 'section' );
        if ( $section === null ) { $missing[] = 'the end of the certificates'; break; }
        $html = substr_replace( $html, '', $match[0][1], strlen( $section ) );
    }
    foreach ( 'careers' === $slug ? array() : ( $single[ $slug ] ?? array() ) as $old => $new ) {
        $found = 0;
        if ( is_array( $new ) ) { $html = visibi_replace_smallest( $html, $new[0], $new[1], '', $found ); }
        else { $html = preg_replace( visibi_as_pattern( $old ), $new, $html, -1, $found ); }
        if ( ! $found ) { $missing[] = is_array( $new ) ? $new[1][0] : $old; }
    }
    if ( 'about' === $slug ) {
        $found = 0;
        $html = visibi_replace_smallest( $html, 'section', array( 'id="expertise"', '60+ years of combined expertise' ), trim( $about ), $found );
        if ( ! $found ) { $missing[] = '60+ years of combined expertise'; }
    }
    if ( 'sitemap' === $slug ) { $html = preg_replace( '/<a href="[^"]*\/careers\/"[^>]*>.*?<\/a>/s', '', $html ); }
    return 'careers' === $slug ? $html : visibi_without_certified( $html );
}

if ( getenv( 'VISIBI_FUNCTIONS_ONLY' ) ) { return; }
$dry_run = in_array( '--dry-run', $argv, true );
$site_url = rtrim( getenv( 'VISIBI_SITE_URL' ) ?: 'https://govisibi.ai', '/' );
$_SERVER['HTTP_HOST'] = (string) parse_url( $site_url, PHP_URL_HOST );
$_SERVER['HTTPS'] = str_starts_with( $site_url, 'https://' ) ? 'on' : 'off';
require ( getenv( 'VISIBI_WORDPRESS' ) ?: '/var/www/html' ) . '/wp-load.php';

global $wpdb;
$marker = 'visibi_unconfirmed_claims_removed_202612';
if ( $wpdb->prefix !== 'v2_' ) { echo "Unconfirmed claims: unexpected table prefix, nothing changed\n"; exit( 0 ); }
if ( ! $dry_run && get_option( $marker ) === '1' ) { echo "Unconfirmed claims already removed\n"; exit( 0 ); }
$about = (string) file_get_contents( __DIR__ . '/about-experience.html' );
if ( ! str_contains( $about, 'id="expertise"' ) ) { echo "Unconfirmed claims: the new About text is missing, nothing changed\n"; exit( 0 ); }

$changed = 0;
foreach ( $wpdb->get_results( "SELECT ID, post_type, post_name, post_content, post_excerpt FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ('page','post')" ) as $post ) {
    $missing = array();
    $html = visibi_without_claims( $post->post_content, $post->post_name, $post->post_type, $about, $missing );
    foreach ( $missing as $text ) { echo "{$post->post_name}: not found: $text\n"; }
    if ( ! is_string( $html ) || $html === '' && $post->post_content !== '' ) { echo "{$post->post_name}: could not be read, left alone\n"; continue; }
    $excerpt = visibi_without_certified( $post->post_excerpt );
    foreach ( array( '_yoast_wpseo_title', '_yoast_wpseo_metadesc' ) as $key ) {
        $old = (string) get_post_meta( $post->ID, $key, true );
        $new = 'careers' === $post->post_name ? $old : visibi_without_certified( $old );
        if ( $new === $old || ! is_string( $new ) ) { continue; }
        echo "{$post->post_name}: $new\n";
        if ( $dry_run ) { continue; }
        add_post_meta( $post->ID, '_visibi_before_unconfirmed_removed' . $key, wp_slash( $old ), true );
        update_post_meta( $post->ID, $key, wp_slash( $new ) );
    }
    if ( $html === $post->post_content && $excerpt === $post->post_excerpt ) { continue; }
    ++$changed;
    if ( $dry_run ) { continue; }
    add_post_meta( $post->ID, '_visibi_before_unconfirmed_removed', wp_slash( $post->post_content ), true );
    if ( $excerpt !== $post->post_excerpt ) { add_post_meta( $post->ID, '_visibi_before_unconfirmed_removed_excerpt', wp_slash( $post->post_excerpt ), true ); }
    $wpdb->update( $wpdb->posts, array( 'post_content' => $html, 'post_excerpt' => $excerpt, 'post_modified' => current_time( 'mysql' ), 'post_modified_gmt' => current_time( 'mysql', true ) ), array( 'ID' => $post->ID ) );
    // the "On this page" menu: without the parts that are gone
    $links = get_post_meta( $post->ID, '_visibi_onpage', true );
    if ( is_array( $links ) ) {
        $kept = array_values( array_filter( $links, function ( $link ) use ( $post, $html ) {
            $id = 'id="' . ltrim( (string) ( $link['href'] ?? '' ), '#' ) . '"';
            return ! str_contains( $post->post_content, $id ) || str_contains( $html, $id );
        } ) );
        if ( $kept !== $links ) {
            add_post_meta( $post->ID, '_visibi_before_unconfirmed_removed_onpage', wp_slash( $links ), true );
            update_post_meta( $post->ID, '_visibi_onpage', wp_slash( $kept ) );
        }
    }
    clean_post_cache( $post->ID );
    do_action( 'wp_insert_post', $post->ID, get_post( $post->ID ), true ); // Yoast's own copy of titles and descriptions
}
echo "Unconfirmed claims: $changed pages and guides changed\n";

// The Careers page, with 12 jobs that are not open, stays in WordPress as a draft
$careers = get_page_by_path( 'careers' );
if ( $careers && 'publish' === $careers->post_status ) {
    echo "careers: offline\n";
    if ( ! $dry_run ) {
        $wpdb->update( $wpdb->posts, array( 'post_status' => 'draft' ), array( 'ID' => $careers->ID ) );
        clean_post_cache( $careers->ID );
        wp_transition_post_status( 'draft', 'publish', get_post( $careers->ID ) );
        do_action( 'wp_insert_post', $careers->ID, get_post( $careers->ID ), true );
    }
}
if ( ! $dry_run ) {
    wp_cache_flush();
    update_option( $marker, '1', false );
    wp_clear_scheduled_hook( 'wpseo_llms_txt_population' );
    wp_schedule_event( time(), 'weekly', 'wpseo_llms_txt_population' );
}
