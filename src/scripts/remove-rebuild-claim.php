<?php
/**
 * The last made-up result: "the average conversion uplift across our last 50 rebuilds" on the Ecommerce Development page.
 * remove-unreal-claims.php missed it, because the live text has a different apostrophe. The page's old text is already
 * kept by that script (_visibi_before_claims_removed). Then Yoast writes llms.txt again. Does nothing once the sentence is gone.
 */
if ( PHP_SAPI !== 'cli' ) { exit( "CLI only\n" ); }

$site_url = rtrim( getenv( 'VISIBI_SITE_URL' ) ?: 'https://govisibi.ai', '/' );
$_SERVER['HTTP_HOST'] = (string) parse_url( $site_url, PHP_URL_HOST );
$_SERVER['HTTPS'] = str_starts_with( $site_url, 'https://' ) ? 'on' : 'off';
require ( getenv( 'VISIBI_WORDPRESS' ) ?: '/var/www/html' ) . '/wp-load.php';

global $wpdb;
$page = get_page_by_path( 'ecommerce-development' );
if ( ! $page || ! str_contains( $page->post_content, 'across our last 50 rebuilds' ) ) { echo "Rebuild claim already removed\n"; exit( 0 ); }
$html = preg_replace( '/That[^<>]{1,8}s the average conversion uplift across our last 50 rebuilds\./u', 'This is an example, not a promise.', $page->post_content, -1, $count );
if ( 1 !== $count || ! is_string( $html ) ) { echo "Rebuild claim: the sentence reads differently, left alone\n"; exit( 0 ); }
$wpdb->update( $wpdb->posts, array( 'post_content' => $html, 'post_modified' => current_time( 'mysql' ), 'post_modified_gmt' => current_time( 'mysql', true ) ), array( 'ID' => $page->ID ) );
clean_post_cache( $page->ID );
wp_cache_flush();
wp_clear_scheduled_hook( 'wpseo_llms_txt_population' );
wp_schedule_event( time(), 'weekly', 'wpseo_llms_txt_population' );
echo "Rebuild claim removed\n";
