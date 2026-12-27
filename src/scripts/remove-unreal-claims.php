<?php
/**
 * Take the claims that are not real off the website, as the owner confirmed on 27 December 2026: the Google and Clutch
 * scores, the customer quotes and logos, the success stories and their numbers, the named team, and the "limited-time" 50% off.
 * The price a customer pays stays the same: only the crossed-out price beside it goes.
 *
 * Runs once. The text before the change is kept with each page (_visibi_before_claims_removed).
 * Something it cannot find is left alone and named in the log: it never stops the website from starting.
 */
if ( PHP_SAPI !== 'cli' ) { exit( "CLI only\n" ); }

$dry_run = in_array( '--dry-run', $argv, true );
$site_url = rtrim( getenv( 'VISIBI_SITE_URL' ) ?: 'https://govisibi.ai', '/' );
$_SERVER['HTTP_HOST'] = (string) parse_url( $site_url, PHP_URL_HOST );
$_SERVER['HTTPS'] = str_starts_with( $site_url, 'https://' ) ? 'on' : 'off';
require ( getenv( 'VISIBI_WORDPRESS' ) ?: '/var/www/html' ) . '/wp-load.php';

global $wpdb;
$marker = 'visibi_unreal_claims_removed_202612';
if ( $wpdb->prefix !== 'v2_' ) { echo "Unreal claims: unexpected table prefix, nothing changed\n"; exit( 0 ); }
if ( ! $dry_run && get_option( $marker ) === '1' ) { echo "Unreal claims already removed\n"; exit( 0 ); }

/** The whole element that starts at this place, with everything in it. Null when it is not closed. */
function visibi_element_at( $html, $start, $tag ) {
    $depth = 0;
    if ( ! preg_match_all( '/<(\/?)' . $tag . '\b[^>]*>/i', $html, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE, $start ) || $tags[0][0][1] !== $start ) { return null; }
    foreach ( $tags as $found ) {
        $depth += $found[1][0] === '/' ? -1 : 1;
        if ( $depth === 0 ) { return substr( $html, $start, $found[0][1] + strlen( $found[0][0] ) - $start ); }
    }
    return null;
}
/** Remove every element whose opening tag matches and whose text passes the test. Counts what it removed. */
function visibi_remove( $html, $tag, $opening, $contains, &$count ) {
    $from = 0;
    while ( preg_match( '/<' . $tag . '\b' . $opening . '[^>]*>/i', $html, $match, PREG_OFFSET_CAPTURE, $from ) ) {
        $start = $match[0][1];
        $element = visibi_element_at( $html, $start, $tag );
        if ( $element !== null && ( $contains === '' || preg_match( $contains, $element ) ) ) {
            $html = substr_replace( $html, '', $start, strlen( $element ) );
            ++$count;
            $from = $start;
        } else {
            $from = $start + strlen( $match[0][0] );
        }
    }
    return $html;
}
/** Remove the smallest <div> that holds all these texts. */
function visibi_remove_smallest( $html, $texts, &$count ) {
    $smallest = null;
    preg_match_all( '/<div\b/i', $html, $starts, PREG_OFFSET_CAPTURE );
    foreach ( $starts[0] as $start ) {
        $div = visibi_element_at( $html, $start[1], 'div' );
        if ( $div === null || ( $smallest && strlen( $div ) >= strlen( $smallest[1] ) ) ) { continue; }
        foreach ( $texts as $text ) { if ( ! str_contains( $div, $text ) ) { continue 2; } }
        $smallest = array( $start[1], $div );
    }
    if ( ! $smallest ) { return $html; }
    ++$count;
    return substr_replace( $html, '', $smallest[0], strlen( $smallest[1] ) );
}
/** Remove divs that were emptied, from the inside out. Divs that were empty before (backgrounds, bars) stay. */
function visibi_remove_emptied( $before, $html ) {
    preg_match_all( '/<div\b[^>]*>\s*<\/div>/i', $before, $old );
    $kept = array_flip( $old[0] );
    do {
        $html = preg_replace_callback( '/<div\b[^>]*>\s*<\/div>/i', function ( $m ) use ( $kept ) { return isset( $kept[ $m[0] ] ) ? $m[0] : ''; }, $html, -1, $n );
        preg_match_all( '/<div\b[^>]*>\s*<\/div>/i', $html, $left );
    } while ( array_diff( $left[0], $old[0] ) );
    return $html;
}

// Sections that only hold quotes, scores, success stories or the named team
$sections = array( 'id="(?:results|work|team|reviews)"', 'data-screen-label="(?:Client proof|Case study|Testimonials|Reviews|Team)"' );

// The 50% off and the code, in the forms the pages use
$offer = array(
    '/\s*<span\b[^>]*>(?:<span>)?(?:50% OFF|−50%)(?:<\/span>)?<\/span>/u' => '',
    '/<span\b[^>]*>(?:<span>)?(?:Limited-time|Peak season) offer — plus an extra 20% off with code EXTRA20(?:<\/span>)?<\/span>/u' => '',
    '/<(div|span) style="[^"]*text-decoration:\s*line-through[^"]*">(?:<span>)?(?:From )?£[\d,.]+(?:<\/span>)?<\/\1>/u' => '',
    '/<div\b[^>]*><span>£[\d,.]+(?:\/mo)? with code EXTRA20<\/span><\/div>/u' => '',
    '/ \(regular £[\d,.]+\)/u' => '',
    '/ \(sale price\)/' => '',
    '/ EXTRA20 applies to the first (?:billing term|invoice)\./' => '',
    '/Our sale prices are set/' => 'Our prices are set',
    '/ — before the EXTRA20 discount\./u' => '.',
    '/ It is quoted up front and discounted by the limited-time offer and EXTRA20\./' => ' It is quoted up front.',
    '/, then 50% off\./' => '.',
);
// The named people, and the links to the team that is no longer shown
$people = array(
    '/<span>Reviewed by <span>Saeed Ak<\/span>, <span>Co-founder &amp; CTO<\/span><\/span><span>·<\/span>/u' => '',
    '/<span>SA<\/span>(?=<\/span>\s*<div\b[^>]*><span\b[^>]*>Reviewed by)/' => '<span>V</span>',
    '/(<span\b[^>]*>)Reviewed by <span>Saeed Ak<\/span> · <span>Co-founder &amp; CTO<\/span><\/span><span\b[^>]*><span>[^<]*<\/span> (Written by the VISIBI <span>[^<]*<\/span>)\.<\/span>/u' => '$1$2</span>',
    '/VISIBI — led by Saeed Ak, with teams across the UK and UAE\./u' => 'Guard is made by VISIBI.',
    '/Led by Saeed Ak, with 25 years building and scaling digital businesses\. /' => '',
    '/Final chat with Saeed Ak, then an offer\./' => 'A final chat, then an offer.',
    '/Meet the team( →)?/u' => 'About us$1',
);
// What is left on single pages. Each entry has to be found once: array( texts ) removes the smallest block with them, 'old' => 'new' replaces.
$single = array(
    'about' => array( array( 'team-group-2026' ) ),
    'woocommerce' => array( array( 'Subscription growth', '2.4×' ) ),
    'shopify-plus' => array( array( 'Avg. conversion lift', '+31%' ), array( 'Lost orders in migrations', '<span>0</span>' ) ),
    'marketing-and-seo' => array( array( 'avg. organic revenue, yr 1', 'avg. Shopping ROAS', 'traffic lost in migrations' ) ),
    'adobe-commerce-cloud' => array( array( 'Median LCP with Hyvä', '0.9s' ), array( 'Uptime on retainers', '99.99%' ) ),
    'peak-traffic-readiness' => array( array( 'handled on Black Friday for one sports retailer', '9×' ) ),
    'careers' => array( 'and ship work clients can measure.' => 'and see your work go live.' ),
    'ecommerce-development' => array(
        array( 'CLIENT AVERAGE', 'Monthly revenue, before', '+90 DAYS' ),
        array( 'TRUSTED BY 240+ BRANDS' ),
        array( 'Stores rescued from other agencies', '120+' ),
        '/<span\b[^>]*><span>★★★★★<\/span>4\.9 on Clutch<\/span>\s*/u' => '',
        '/That(?:’|&#8217;)s the average conversion uplift across our last 50 rebuilds\. Move/u' => 'This is an example, not a promise. Move',
        '/Claim this uplift →/u' => 'Get a free store audit →',
        '/05 \/ PROCESS/' => '04 / PROCESS',
    ),
    'sitemap' => array( '/<a href="[^"]*\/success-stories\/"[^>]*>.*?<\/a>/s' => '' ),
);
// What Google and shared links say
$descriptions = array(
    'about' => 'VISIBI helps brands get found by AI and by customers: AI visibility, ecommerce, cloud, security and SEO. Meet us in person in the UK and UAE, or by video.',
    'managed-hosting' => 'Fast, secure managed hosting with free migration, priced below WP Engine and MGT Commerce.',
);
// Nothing of these may be left on a page when it is done
$leftover = '/EXTRA20|50% OFF|−50%|Limited-time offer|Clutch|★★★★★|120\+ reviews|Saeed Ak|Michael Turner|team-group|Layla Haddad|success-stories|SUCCESS STORY|line-through/iu';

$changed = 0;
$posts = $wpdb->get_results( "SELECT ID, post_type, post_name, post_content FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ('page', 'post')" );
foreach ( $posts as $post ) {
    if ( 'success-stories' === $post->post_name ) { continue; }
    $before = $post->post_content;
    $html = $before;
    $count = 0;
    if ( 'page' === $post->post_type && 'search' !== $post->post_name ) {
        foreach ( $sections as $section ) { $html = visibi_remove( $html, 'section', '[^>]*\s' . $section, '', $count ); }
        // the promo code box, and the question about the code
        $html = visibi_remove( $html, 'div', '', '/^<div\b[^>]*>\s*<input\b[^>]*placeholder="(?:Promo|Coupon) code"/', $count );
        $html = visibi_remove( $html, 'div', '', '/^<div\b[^>]*>\s*<button\b[^>]*>(?:<span>)?How does the EXTRA20 code work\?/', $count );
        $html = preg_replace( array_keys( $offer ), array_values( $offer ), $html, -1, $n );
        $count += $n;
    }
    $html = preg_replace( array_keys( $people ), array_values( $people ), $html, -1, $n );
    $count += $n;
    foreach ( 'page' === $post->post_type ? ( $single[ $post->post_name ] ?? array() ) : array() as $old => $new ) {
        $found = 0;
        if ( is_array( $new ) ) { $html = visibi_remove_smallest( $html, $new, $found ); }
        elseif ( $old[0] === '/' ) { $html = preg_replace( $old, $new, $html, -1, $found ); }
        else { $html = str_replace( $old, $new, $html, $found ); }
        if ( ! $found ) { echo "{$post->post_name}: not found: " . ( is_array( $new ) ? $new[0] : $old ) . "\n"; }
        $count += $found;
    }
    if ( ! is_string( $html ) ) { echo "{$post->post_name}: could not be read, left alone\n"; continue; }
    if ( $html !== $before ) { $html = visibi_remove_emptied( $before, $html ); }
    if ( preg_match_all( $leftover, $html, $left ) ) { echo "{$post->post_name}: STILL THERE: " . implode( ', ', array_unique( $left[0] ) ) . "\n"; }
    if ( $html === $before ) { continue; }
    ++$changed;
    if ( 'page' === $post->post_type ) { echo "{$post->post_name}: $count changes\n"; }
    if ( $dry_run ) { continue; }
    add_post_meta( $post->ID, '_visibi_before_claims_removed', wp_slash( $before ), true );
    $wpdb->update( $wpdb->posts, array( 'post_content' => $html, 'post_modified' => current_time( 'mysql' ), 'post_modified_gmt' => current_time( 'mysql', true ) ), array( 'ID' => $post->ID ) );
    // the "On this page" menu: without the parts that are gone
    $links = get_post_meta( $post->ID, '_visibi_onpage', true );
    if ( is_array( $links ) ) {
        $kept = array_values( array_filter( $links, function ( $link ) use ( $before, $html ) {
            $id = 'id="' . ltrim( (string) ( $link['href'] ?? '' ), '#' ) . '"';
            return ! str_contains( $before, $id ) || str_contains( $html, $id );
        } ) );
        if ( $kept !== $links ) {
            add_post_meta( $post->ID, '_visibi_before_claims_removed_onpage', wp_slash( $links ), true );
            update_post_meta( $post->ID, '_visibi_onpage', wp_slash( $kept ) );
        }
    }
    clean_post_cache( $post->ID );
}
echo "Unreal claims: $changed pages and guides changed\n";

foreach ( $descriptions as $slug => $text ) {
    $page = get_page_by_path( $slug );
    if ( ! $page ) { echo "$slug: page not found\n"; continue; }
    if ( ! $dry_run ) {
        add_post_meta( $page->ID, '_visibi_before_claims_removed_metadesc', wp_slash( (string) get_post_meta( $page->ID, '_yoast_wpseo_metadesc', true ) ), true );
        update_post_meta( $page->ID, '_yoast_wpseo_metadesc', $text );
    }
}
// The Success Stories page stays in WordPress as a draft
$stories = get_page_by_path( 'success-stories' );
if ( $stories && 'publish' === $stories->post_status ) {
    echo "success-stories: offline\n";
    if ( ! $dry_run ) {
        // straight into the database, because WordPress filters the page's HTML when it saves it from here
        $wpdb->update( $wpdb->posts, array( 'post_status' => 'draft' ), array( 'ID' => $stories->ID ) );
        clean_post_cache( $stories->ID );
        wp_transition_post_status( 'draft', 'publish', get_post( $stories->ID ) );
        do_action( 'wp_insert_post', $stories->ID, get_post( $stories->ID ), true ); // Yoast's list of public pages
    }
}
if ( ! $dry_run ) {
    wp_cache_flush();
    update_option( $marker, '1', false );
    // Yoast writes llms.txt once a week: let it do so now
    wp_clear_scheduled_hook( 'wpseo_llms_txt_population' );
    wp_schedule_event( time(), 'weekly', 'wpseo_llms_txt_population' );
}
