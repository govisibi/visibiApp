<?php
/**
 * Plugin Name: VISIBI SEO
 * Description: What search engines and shared links are told about the website, on top of Yoast.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** One or two sentences for each group of guides: shown on its page and in Google. */
function visibi_topic_texts() {
    return array(
        'analytics' => 'Guides to GA4, tag management, consent and conversion tracking, so that the numbers you decide on are right.',
        'cloud' => 'Guides to AWS, Azure, Google Cloud and Oracle Cloud: migration, access, infrastructure as code and lower bills.',
        'development' => 'Guides for teams that build and maintain websites, stores and apps, from Magento code to CI/CD and mobile.',
        'ecommerce' => 'Guides for online stores: platforms, stock and integrations, category pages, checkout and conversion.',
        'geo-ai' => 'Guides to being named and cited by AI assistants such as ChatGPT, and to putting AI agents to work.',
        'hosting' => 'Guides to choosing and running hosting for WordPress, Magento and other business websites.',
        'marketing' => 'Guides to SEO, Google Ads, product feeds, email and marketplaces for businesses that sell online.',
        'performance' => 'Guides to a faster website: Core Web Vitals, load testing, scripts, styles and peak traffic.',
        'security' => 'Guides to protecting a website or store: hacks, card skimming, bots, DDoS attacks and PCI DSS.',
    );
}
function visibi_topic_text() {
    $term = is_category() ? get_queried_object() : null;
    return $term ? ( $term->description ?: ( visibi_topic_texts()[ $term->slug ] ?? '' ) ) : '';
}
function visibi_topic_name() {
    return html_entity_decode( single_cat_title( '', false ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
}
/** Links to every group of guides, for the Insights page and the groups themselves. */
function visibi_topic_links() {
    $html = '';
    foreach ( get_categories() as $term ) {
        if ( ! isset( visibi_topic_texts()[ $term->slug ] ) ) { continue; }
        $current = is_category( $term->term_id ) ? ' aria-current="page"' : '';
        $html .= '<a href="' . esc_url( get_category_link( $term ) ) . '"' . $current . '>' . esc_html( html_entity_decode( $term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) . '</a>';
    }
    return $html ? '<nav class="visibi-topics" aria-label="Guides by topic"><span>Guides by topic</span>' . $html . '</nav>' : '';
}
add_filter( 'the_content', function ( $content ) {
    return is_page( 'insights' ) && is_main_query() && in_the_loop() ? $content . visibi_topic_links() : $content;
}, 30 );

foreach ( array( 'wpseo_title', 'wpseo_opengraph_title' ) as $visibi_hook ) {
    add_filter( $visibi_hook, function ( $title ) {
        if ( ! is_category() ) { return $title; }
        return visibi_topic_name() . ' guides' . ( is_paged() ? ', page ' . (int) get_query_var( 'paged' ) : '' ) . ' | VISIBI';
    } );
}
foreach ( array( 'wpseo_metadesc', 'wpseo_opengraph_desc' ) as $visibi_hook ) {
    add_filter( $visibi_hook, function ( $text ) { return is_category() && ! $text ? visibi_topic_text() : $text; } );
}

// The website's own search and llms.txt say the same about a page as Google does, not an older summary
add_filter( 'get_the_excerpt', function ( $text, $post = null ) {
    $description = $post && 'page' === $post->post_type ? trim( (string) get_post_meta( $post->ID, '_yoast_wpseo_metadesc', true ) ) : '';
    return $description && ! str_contains( $description, '%%' ) ? $description : $text;
}, 10, 2 );
add_filter( 'wpseo_llmstxt_link_description', function ( $text, $id = 0, $type = '' ) {
    return 'page' === $type ? html_entity_decode( wp_strip_all_tags( get_the_excerpt( (int) $id ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : $text;
}, 10, 3 );

// Pages that say nothing to a visitor from Google: out of the index and out of the sitemap
add_filter( 'wpseo_robots', function ( $robots ) { return is_author() || is_category( 'uncategorized' ) ? 'noindex, follow' : $robots; } );
add_filter( 'wpseo_sitemap_exclude_author', '__return_empty_array' );
add_filter( 'wpseo_sitemap_exclude_taxonomy', function ( $exclude, $taxonomy ) { return $exclude || 'post_format' === $taxonomy; }, 10, 2 );
add_filter( 'wpseo_exclude_from_sitemap_by_term_ids', function ( $ids ) {
    $term = get_category_by_slug( 'uncategorized' );
    return $term ? array_merge( (array) $ids, array( $term->term_id ) ) : $ids;
} );
add_filter( 'wpseo_exclude_from_sitemap_by_post_ids', function ( $ids ) {
    $hidden = get_posts( array( 'post_type' => array( 'page', 'post' ), 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => '_visibi_robots', 'meta_value' => 'noindex', 'meta_compare' => 'LIKE' ) );
    return array_merge( (array) $ids, $hidden );
} );

/** The picture LinkedIn, WhatsApp and others show with a link to a page that has no picture of its own. */
function visibi_share_image() {
    return get_template_directory_uri() . '/assets/share-image.jpg';
}
add_action( 'wpseo_add_opengraph_additional_images', function ( $images ) {
    if ( ! $images->has_images() ) { $images->add_image( array( 'url' => visibi_share_image(), 'width' => 1200, 'height' => 630, 'type' => 'image/jpeg', 'alt' => 'VISIBI: get found by AI and customers' ) ); }
} );
// LinkedIn and others cannot show an SVG
add_filter( 'wpseo_opengraph_image', function ( $url ) { return str_ends_with( (string) $url, '.svg' ) ? visibi_share_image() : $url; } );

// The company, as named in the terms of use, and as the author and publisher of the guides
add_filter( 'wpseo_schema_graph', function ( $graph ) {
    if ( ! is_array( $graph ) ) { return $graph; }
    $company = home_url( '/#organization' );
    foreach ( $graph as &$piece ) {
        $type = (array) ( $piece['@type'] ?? array() );
        if ( in_array( 'Organization', $type, true ) ) { return $graph; }
        if ( in_array( 'Article', $type, true ) ) {
            if ( empty( $piece['author']['name'] ) ) { $piece['author'] = array( '@id' => $company ); }
            $piece += array( 'publisher' => array( '@id' => $company ), 'image' => visibi_share_image() );
        }
        if ( in_array( 'WebPage', $type, true ) && isset( $piece['author'] ) && empty( $piece['author']['@id'] ) ) { unset( $piece['author'] ); }
        if ( in_array( 'WebSite', $type, true ) ) { $piece += array( 'publisher' => array( '@id' => $company ) ); }
    }
    unset( $piece );
    $graph[] = array(
        '@type' => 'Organization', '@id' => $company, 'name' => 'VISIBI', 'legalName' => 'VISIBI LTD', 'url' => home_url( '/' ),
        'logo' => get_site_icon_url( 512 ) ?: visibi_share_image(), 'email' => 'hello@govisibi.ai', 'telephone' => '+442080588027',
        'sameAs' => array( 'https://www.linkedin.com/company/visibi-ai/', 'https://x.com/VisibiAI' ),
    );
    return $graph;
} );

// The guides' share buttons were made with short addresses that do not exist: share the guide's own address
add_filter( 'the_content', function ( $content ) {
    if ( ! is_singular( 'post' ) ) { return $content; }
    return preg_replace( '#https%3A%2F%2Fgovisibi\.ai%2Finsights%2F[A-Za-z0-9_-]+(?:%2F)?(?=["&])#', rawurlencode( get_permalink( get_queried_object_id() ) ), $content );
}, 12 );
