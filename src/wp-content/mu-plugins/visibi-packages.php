<?php
/**
 * Plugin Name: VISIBI Packages
 * Description: Shows Radar's packages, prices, offers and free trial as they are set on Radar's own admin page.
 *
 * Nothing about a price is typed into a page. A page holds one of these, and Radar fills it in:
 *
 *   [visibi_packages]             the cards with prices, offers and what each package covers
 *   [visibi_packages_table]       the packages as a plain table (terms of use)
 *   [visibi_from]                 the lowest monthly price; offer=1 shows an offer beside the usual price
 *   [visibi_trial]                the free trial in one sentence; button=1, small=1, answer=1 or tools=1 for other places
 *   [visibi_often]                how often the questions are asked: "twice a month"; start=1 for a capital
 *   [visibi_questions]            buyer questions in one campaign
 *   [visibi_answers]              answers in one check of a campaign
 *   [visibi_most]                 campaigns in the largest package
 *   [visibi_crawls]               crawls by hand a month, for each website
 *
 * Radar is asked at most every ten minutes. If it does not answer, the last prices it gave stay.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

const VISIBI_PACKAGES_FRESH = 10 * MINUTE_IN_SECONDS;
const VISIBI_PACKAGES_RETRY = 2 * MINUTE_IN_SECONDS;
const VISIBI_SIGN_UP        = 'https://app.govisibi.ai/signup';

/** The packages as they were at launch: only for a website that has never reached Radar. */
function visibi_packages_at_launch() {
    $package = function ( $key, $label, $price, $who, $campaigns, $articles, $websites, $logs, $trial, $recommended ) {
        return array(
            'key' => $key, 'label' => $label, 'price_gbp' => $price, 'who' => $who, 'recommended' => $recommended,
            'features' => array(), 'trial_days' => $trial, 'offer' => null,
            'limits' => array( 'campaigns' => $campaigns, 'questions' => 20, 'ai_tools' => array( 'chatgpt', 'claude', 'gemini' ), 'checks_per_month' => 2,
                'swaps' => $campaigns, 'article_checks' => $articles, 'websites' => $websites, 'manual_crawls' => 4, 'log_analyzer' => $logs ),
        );
    };
    return array(
        $package( 'basic', 'Starter', 55, 'For one business that wants to be found by AI and on Google.', 3, 5, 1, false, 7, false ),
        $package( 'medium', 'Medium', 95, 'For a business with several products, markets or websites.', 6, 10, 3, true, 0, true ),
        $package( 'professional', 'Professional', 135, 'For agencies and teams looking after several brands.', 10, 20, 5, true, 0, false ),
    );
}

/** Radar's answer, checked. Null when it is not one that prices can be shown from. */
function visibi_packages_read( $body ) {
    $data = json_decode( (string) $body, true );
    if ( ! is_array( $data ) || empty( $data['packages'] ) || ! is_array( $data['packages'] ) ) { return null; }
    $billing = ! empty( $data['billing']['enabled'] );
    $packages = array();
    foreach ( $data['packages'] as $p ) {
        $limits = $p['limits'] ?? null;
        if ( empty( $p['key'] ) || empty( $p['label'] ) || ! is_numeric( $p['price_gbp'] ?? null ) || $p['price_gbp'] <= 0 || ! is_array( $limits ) ) { return null; }
        foreach ( array( 'campaigns', 'questions', 'checks_per_month' ) as $name ) {
            if ( ! is_int( $limits[ $name ] ?? null ) || $limits[ $name ] < 1 ) { return null; }
        }
        foreach ( array( 'swaps', 'article_checks', 'websites', 'manual_crawls' ) as $name ) { $limits[ $name ] = max( 0, (int) ( $limits[ $name ] ?? 0 ) ); }
        $limits['log_analyzer'] = ! empty( $limits['log_analyzer'] );
        $limits['ai_tools'] = array_values( array_filter( (array) ( $limits['ai_tools'] ?? array() ), 'is_string' ) );
        $offer = $p['offer'] ?? null;
        if ( ! is_array( $offer ) || ! is_numeric( $offer['price_gbp'] ?? null ) || ! is_numeric( $offer['percent_off'] ?? null ) || strtotime( (string) ( $offer['ends_at'] ?? '' ) ) === false ) { $offer = null; }
        $packages[] = array(
            'key' => (string) $p['key'], 'label' => (string) $p['label'], 'price_gbp' => (float) $p['price_gbp'], 'who' => (string) ( $p['who'] ?? '' ),
            'recommended' => ! empty( $p['recommended'] ), 'features' => array_values( array_filter( (array) ( $p['features'] ?? array() ), 'is_string' ) ),
            // a free trial needs a card, so without payment there is none
            'trial_days' => $billing ? max( 0, (int) ( $p['trial_days'] ?? 0 ) ) : 0, 'limits' => $limits, 'offer' => $offer,
        );
    }
    return $packages;
}

function visibi_packages() {
    static $packages = null;
    if ( $packages !== null ) { return $packages; }
    $kept = get_option( 'visibi_packages_last' );
    if ( ! get_transient( 'visibi_packages_asked' ) ) {
        // set first, so that other visitors do not ask as well while this one waits
        set_transient( 'visibi_packages_asked', 1, VISIBI_PACKAGES_RETRY );
        $radar = rtrim( getenv( 'VISIBI_RADAR_API' ) ?: 'https://platform-production-ffc3.up.railway.app', '/' );
        $reply = wp_remote_get( $radar . '/api/auth/config', array( 'timeout' => 4, 'redirection' => 0 ) );
        $read = ! is_wp_error( $reply ) && wp_remote_retrieve_response_code( $reply ) === 200 ? visibi_packages_read( wp_remote_retrieve_body( $reply ) ) : null;
        if ( $read ) {
            if ( $read !== $kept ) { update_option( 'visibi_packages_last', $read, true ); }
            $kept = $read;
            set_transient( 'visibi_packages_asked', 1, VISIBI_PACKAGES_FRESH );
        }
    }
    $packages = is_array( $kept ) && $kept ? $kept : visibi_packages_at_launch();
    foreach ( $packages as &$p ) {
        // an offer that ended since Radar was last asked is not shown any more
        if ( $p['offer'] && strtotime( $p['offer']['ends_at'] ) <= time() ) { $p['offer'] = null; }
    }
    unset( $p );
    return $packages;
}

function visibi_price( $gbp ) {
    return '£' . number_format( $gbp, floor( $gbp ) == $gbp ? 0 : 2 );
}
function visibi_count( $n, $one, $many = null ) {
    return number_format( $n ) . ' ' . ( $n === 1 ? $one : ( $many ?? $one . 's' ) );
}
function visibi_often( $n ) {
    return array( 1 => 'once a month', 2 => 'twice a month' )[ $n ] ?? $n . ' times a month';
}
function visibi_list( $names ) {
    $last = array_pop( $names );
    return $names ? implode( ', ', $names ) . ' and ' . $last : (string) $last;
}
function visibi_ai_tools( $limits ) {
    $names = array( 'chatgpt' => 'ChatGPT', 'claude' => 'Claude', 'gemini' => 'Gemini' );
    return visibi_list( array_map( function ( $tool ) use ( $names ) { return $names[ $tool ] ?? $tool; }, $limits['ai_tools'] ) );
}
function visibi_cheapest() {
    return array_reduce( visibi_packages(), function ( $low, $p ) { return ! $low || $p['price_gbp'] < $low['price_gbp'] ? $p : $low; } );
}
/** The packages with a free trial. */
function visibi_with_trial() {
    return array_values( array_filter( visibi_packages(), function ( $p ) { return $p['trial_days'] > 0; } ) );
}

/** What a package covers, line by line. The same lines, in the same order, as in Radar. */
function visibi_covers( $p ) {
    $l = $p['limits'];
    return array_merge( array_filter( array(
        visibi_count( $l['campaigns'], 'campaign' ),
        visibi_count( $l['campaigns'] * $l['questions'], 'buyer question' ) . ', tracked ' . visibi_often( $l['checks_per_month'] ),
        'Answers from ' . visibi_ai_tools( $l ),
        $l['websites'] ? 'SEO audit of ' . visibi_count( $l['websites'], 'website' ) . ', crawled every month' : '',
        $l['article_checks'] ? visibi_count( $l['article_checks'], 'E‑E‑A‑T article check' ) . ' a month' : '',
        $l['log_analyzer'] && $l['websites'] ? 'Log analyzer: see what Google visits on your website' : '',
    ) ), $p['features'] );
}

add_shortcode( 'visibi_packages', function () {
    $packages = visibi_packages();
    $most = max( array_map( function ( $p ) { return $p['limits']['campaigns']; }, $packages ) );
    $offers = array();
    foreach ( $packages as $p ) { if ( $p['offer'] ) { $offers[ $p['offer']['name'] ?? '' ] = $p['offer']; } }
    ob_start();
    ?>
<style>.vr .vp-offer{margin-top:28px;padding:16px 24px;border-radius:16px;background:#111;color:#fff;text-align:center;font-size:15px}.vr .vp-offer p,.vr .vp-offer strong{margin:0;color:#fff}.vr .vp-price s{margin-right:6px;font-size:18px;color:#6B7280}.vr .vp-tag{margin-left:6px;padding:2px 8px;border:1px solid #111;border-radius:999px;font-size:12px;white-space:nowrap}@media(min-width:821px){.vr .vp-n1{grid-template-columns:1fr}.vr .vp-n2,.vr .vp-n4{grid-template-columns:repeat(2,minmax(0,1fr))}}</style>
    <?php if ( $offers ) : ?><div class="vp-offer"><?php foreach ( $offers as $name => $o ) :
        ?><p><strong><?php echo esc_html( ( $name === '' ? '' : $name . ': ' ) . (float) $o['percent_off'] . '% off' ); ?></strong> your first <?php echo esc_html( visibi_months( $o['months'] ?? 1 ) ); ?>. Ends <?php echo esc_html( wp_date( 'j F', strtotime( $o['ends_at'] ) ) ); ?>.</p><?php
    endforeach; ?></div><?php endif; ?>
<div class="vp vp-n<?php echo count( $packages ); ?>" id="compare"><?php
    foreach ( $packages as $p ) :
        $now = visibi_price( $p['offer'] ? $p['offer']['price_gbp'] : $p['price_gbp'] );
        $start = $p['trial_days'] ? 'Start free trial' : 'Get started';
        $bill = $p['offer'] ? (float) $p['offer']['percent_off'] . '% off your first ' . visibi_months( $p['offer']['months'] ?? 1 ) . ', then ' . visibi_price( $p['price_gbp'] ) . ' a month' : 'Billed monthly';
        if ( $p['trial_days'] ) { $bill .= ' · ' . $p['trial_days'] . '-day free trial'; }
        ?><div class="vp-col<?php echo $p['recommended'] ? ' vp-feat' : ''; ?>"><h3 class="vp-name"><?php echo esc_html( $p['label'] ); ?><?php if ( $p['recommended'] ) : ?> <span class="vp-tag">Recommended</span><?php endif; ?></h3><p class="vp-price"><?php if ( $p['offer'] ) : ?><s><?php echo esc_html( visibi_price( $p['price_gbp'] ) ); ?></s><?php endif; ?><span><?php echo esc_html( $now ); ?></span> /mo</p><p class="vp-bill"><?php echo esc_html( $bill ); ?></p><p class="vp-who"><?php echo esc_html( $p['who'] ); ?></p><a class="vp-btn<?php echo $p['recommended'] ? ' vp-solid' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'package', rawurlencode( $p['key'] ), VISIBI_SIGN_UP ) ); ?>" aria-label="<?php echo esc_attr( "$start on {$p['label']}, $now a month" ); ?>"><?php echo esc_html( $start ); ?></a><p class="vp-inc">This includes:</p><ul class="vp-list"><?php
        foreach ( array_merge( visibi_covers( $p ), array( 'Who AI recommends, and why', 'Action Plan with writer’s briefs', 'Outreach instructions, site by site', 'Results over time' ) ) as $line ) :
            ?><li><span aria-hidden="true">✓</span><?php echo esc_html( $line ); ?></li><?php
        endforeach; ?></ul></div><?php
    endforeach; ?></div><div class="vp-more"><p style="margin:0"><strong>Enterprise</strong> <span>More than <?php echo esc_html( visibi_count( $most, 'campaign' ) ); ?>, or a backlink checker (ready within one week of your order).</span></p><a href="mailto:hello@govisibi.ai?subject=<?php echo esc_attr( rawurlencode( 'Enterprise: ask for a price' ) ); ?>">Ask for a price →</a></div><p style="margin-top:20px;font-size:15px"><?php echo esc_html( trim( visibi_trial_text() . ' Monthly, no contract.' ) ); ?> <a href="<?php echo esc_url( VISIBI_SIGN_UP ); ?>">Compare the packages in full</a>.</p><?php
    return ob_get_clean();
} );
function visibi_months( $n ) {
    return (int) $n === 1 ? 'month' : (int) $n . ' months';
}

add_shortcode( 'visibi_packages_table', function () {
    $cell = 'text-align:left;padding:8px 10px;border:1px solid #e2e6ee;vertical-align:top;margin:0;font-size:16px;line-height:1.75;color:rgb(38,50,77);';
    $rows = array( array( 'Package', 'Monthly price', 'Campaigns', 'Websites in the SEO audit', 'Article checks a month', 'Log analyzer' ) );
    foreach ( visibi_packages() as $p ) {
        $l = $p['limits'];
        $rows[] = array( $p['label'], visibi_price( $p['price_gbp'] ), $l['campaigns'], $l['websites'] ?: 'None', $l['article_checks'] ?: 'None', $l['log_analyzer'] && $l['websites'] ? 'Included' : 'Not included' );
    }
    $html = '';
    foreach ( $rows as $i => $row ) {
        $tag = $i ? 'td' : 'th';
        $html .= '<tr>';
        foreach ( $row as $value ) { $html .= "<$tag style=\"$cell" . ( $i ? '' : 'font-weight:600;' ) . '">' . esc_html( $value ) . "</$tag>"; }
        $html .= '</tr>';
    }
    return '<div style="overflow-x:auto;margin:6px 0 16px 0;"><table style="width:100%;border-collapse:collapse;">' . $html . '</table></div>';
} );

/** The free trial in a sentence. Empty when no package has one. */
function visibi_trial_text() {
    $with = visibi_with_trial();
    if ( ! $with ) { return ''; }
    return 'The ' . $with[0]['trial_days'] . '-day free trial comes with the ' . visibi_list( array_column( $with, 'label' ) )
        . ' package' . ( count( $with ) > 1 ? 's' : '' ) . '. Each of its campaigns is checked once during it. Cancel before it ends and you pay nothing.';
}
add_shortcode( 'visibi_trial', function ( $atts ) {
    $atts = (array) $atts;
    $with = visibi_with_trial();
    $days = $with ? $with[0]['trial_days'] : 0;
    $names = visibi_list( array_column( $with, 'label' ) );
    if ( isset( $atts['button'] ) ) { return $days ? "Start $days-day free trial" : 'Get started'; }
    if ( isset( $atts['small'] ) ) { return $days ? esc_html( "$days days free on $names. A card is needed, and nothing is charged until the trial ends." ) : ''; }
    if ( isset( $atts['answer'] ) ) {
        return $days ? esc_html( "Yes. The trial comes with $names. You enter a card, and nothing is charged for $days days. Each of your campaigns is checked once during the trial. If you do not cancel, the package starts and is billed monthly." )
            : 'There is no free trial at the moment. You can cancel at any time.';
    }
    if ( isset( $atts['tools'] ) ) { return $days ? esc_html( "Yes. Radar has a $days-day free trial on $names, and Guard has a 7-day free trial." ) : 'Guard has a 7-day free trial.'; }
    return esc_html( visibi_trial_text() );
} );
add_shortcode( 'visibi_from', function ( $atts ) {
    $low = visibi_cheapest();
    if ( isset( ( (array) $atts )['offer'] ) && $low['offer'] ) {
        return '<s style="font-size:.6em;font-weight:600;color:rgb(90,102,128)">' . esc_html( visibi_price( $low['price_gbp'] ) ) . '</s> ' . esc_html( visibi_price( $low['offer']['price_gbp'] ) );
    }
    return esc_html( visibi_price( $low['price_gbp'] ) );
} );
add_shortcode( 'visibi_often', function ( $atts ) {
    $often = visibi_often( visibi_packages()[0]['limits']['checks_per_month'] );
    return esc_html( isset( ( (array) $atts )['start'] ) ? ucfirst( $often ) : $often );
} );
add_shortcode( 'visibi_questions', function () { return (string) visibi_packages()[0]['limits']['questions']; } );
add_shortcode( 'visibi_answers', function () {
    $limits = visibi_packages()[0]['limits'];
    return (string) ( $limits['questions'] * count( $limits['ai_tools'] ) );
} );
add_shortcode( 'visibi_most', function () {
    return (string) max( array_map( function ( $p ) { return $p['limits']['campaigns']; }, visibi_packages() ) );
} );
add_shortcode( 'visibi_crawls', function () { return (string) visibi_packages()[0]['limits']['manual_crawls']; } );

/** "7-day free trial · From £55/mo": the line in the bar on phones and in search results. */
function visibi_from_line( $between = ' · ', $from = 'From ', $after = '/mo' ) {
    $with = visibi_with_trial();
    return ( $with ? $with[0]['trial_days'] . '-day free trial' . $between : '' ) . $from . visibi_price( visibi_cheapest()['price_gbp'] ) . $after;
}

// What search engines and shared links say about the Radar page
function visibi_radar_description() {
    return 'See how ChatGPT, Claude and Gemini name and cite your brand and your competitors, and what to publish to change it. ' . ucfirst( visibi_from_line( ', ', 'packages from ', ' a month.' ) );
}
foreach ( array( 'wpseo_metadesc', 'wpseo_opengraph_desc', 'wpseo_twitter_description' ) as $visibi_hook ) {
    add_filter( $visibi_hook, function ( $text ) { return is_page( 'radar' ) ? visibi_radar_description() : $text; }, 20 );
}
add_filter( 'wpseo_schema_webpage', function ( $data ) {
    if ( is_array( $data ) && is_page( 'radar' ) ) { $data['description'] = visibi_radar_description(); }
    return $data;
}, 20 );
// and what the website's own search says
add_filter( 'get_the_excerpt', function ( $text, $post = null ) {
    return $post && $post->post_type === 'page' && $post->post_name === 'radar' ? visibi_radar_description() : $text;
}, 20, 2 );

// The menu, the bar at the top and some articles name the length of Radar's trial in a sentence of their own.
// Guard's trial, on the same pages, is not touched.
function visibi_trial_days_in_page( $html ) {
    $with = visibi_with_trial();
    $days = $with ? $with[0]['trial_days'] . '-day' : '';
    $changed = preg_replace_callback(
        '/((?:rank your brand|citations and competitors|across AI platforms|AI visibility tracker)\.?)( ·)? 7-day (free )?trial(\.?)/u',
        function ( $m ) use ( $days ) { return $m[1] . ( $days ? "$m[2] $days $m[3]trial$m[4]" : '' ); }, $html );
    return $changed ?? $html;
}
add_action( 'template_redirect', function () {
    $with = visibi_with_trial();
    if ( ! $with || $with[0]['trial_days'] !== 7 ) { ob_start( 'visibi_trial_days_in_page' ); }
}, 1 );
