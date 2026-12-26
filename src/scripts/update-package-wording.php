<?php
/**
 * Bring the pages about Radar in line with its packages of December 2026: "campaign" in place of "tracker",
 * and prices, limits and the free trial read from Radar (see mu-plugins/visibi-packages.php).
 *
 * Runs once. The text before the change is kept with each page (_visibi_before_packages_202612).
 * A sentence it cannot find is left alone and named in the log: it never stops the website from starting.
 */
if ( PHP_SAPI !== 'cli' ) { exit( "CLI only\n" ); }

$dry_run = in_array( '--dry-run', $argv, true );
$site_url = rtrim( getenv( 'VISIBI_SITE_URL' ) ?: 'https://govisibi.ai', '/' );
$_SERVER['HTTP_HOST'] = (string) parse_url( $site_url, PHP_URL_HOST );
$_SERVER['HTTPS'] = str_starts_with( $site_url, 'https://' ) ? 'on' : 'off';
require ( getenv( 'VISIBI_WORDPRESS' ) ?: '/var/www/html' ) . '/wp-load.php';

global $wpdb;
$marker = 'visibi_package_wording_202612';
if ( $wpdb->prefix !== 'v2_' ) { echo "Package wording: unexpected table prefix, nothing changed\n"; exit( 0 ); }
if ( ! $dry_run && get_option( $marker ) === '1' ) { echo "Package wording already updated\n"; exit( 0 ); }
if ( ! shortcode_exists( 'visibi_packages' ) ) { echo "Package wording: the packages plugin is missing, nothing changed\n"; exit( 0 ); }

/** A pattern that finds this text however WordPress stored its quotes, spaces and ampersands. */
function visibi_wording_pattern( $text ) {
    $same = array(
        '’' => "(?:’|'|&#8217;|&rsquo;|&#039;)", "'" => "(?:’|'|&#8217;|&rsquo;|&#039;)",
        '“' => '(?:“|"|&#8220;|&ldquo;|&quot;)', '”' => '(?:”|"|&#8221;|&rdquo;|&quot;)',
        '—' => '(?:—|&#8212;|&mdash;)', ' ' => '(?:\s|&nbsp;)+', '&' => '(?:&amp;|&#038;|&)', '£' => '(?:£|&pound;)',
    );
    $out = '';
    foreach ( mb_str_split( $text ) as $letter ) { $out .= $same[ $letter ] ?? preg_quote( $letter, '/' ); }
    return $out;
}

$list = function ( $after, $new ) {     // more lines in a list, after this one and in its clothes
    return function ( $html, &$found ) use ( $after, $new ) {
        return preg_replace_callback( '/(<li\b[^>]*>)(' . visibi_wording_pattern( $after ) . ')([;.])(<\/li>)/u', function ( $m ) use ( $new ) {
            $last = array_key_last( $new );
            $html = $m[1] . $m[2] . ';' . $m[4];
            foreach ( $new as $i => $line ) { $html .= $m[1] . $line . ( $i === $last ? $m[3] : ';' ) . $m[4]; }
            return $html;
        }, $html, 1, $found );
    };
};
$between = function ( $from, $to, $new ) {     // everything from one piece of HTML to the end of another
    return function ( $html, &$found ) use ( $from, $to, $new ) {
        $start = strpos( $html, $from );
        $end = $start === false ? false : strpos( $html, $to, $start );
        $found = $end === false ? 0 : 1;
        return $found ? substr( $html, 0, $start ) . $new . substr( $html, $end + strlen( $to ) ) : $html;
    };
};
$campaigns = function ( $html, &$found ) {     // whatever is left of the old word. "Advertising trackers" are something else
    return preg_replace_callback( '/(?<!advertising )\b(t|T)racker(s?)\b(?![^<>]*>)/u', function ( $m ) {
        return ( $m[1] === 'T' ? 'Campaign' : 'campaign' ) . $m[2];
    }, $html, -1, $found );
};
$today = 'Last updated: ' . wp_date( 'j F Y' );

$pages = array(
    'radar' => array(
        array( 'Start 7-day free trial', '[visibi_trial button=1]' ),
        array( 'Card required. Nothing is charged for 7 days. Cancel any time.', '[visibi_trial small=1] Cancel any time.' ),
        array( 'Twenty questions for each tracker, built', '[visibi_questions] questions for each campaign, built' ),
        array( 'Every two weeks, each question goes to all three', '[visibi_often start=1], each question goes to all three' ),
        array( 'You set up a tracker for each client. Every two weeks you can show', 'You set up a campaign for each client. After every check you can show' ),
        array( 'Everything in every package.', 'What every package comes with.' ),
        array( 'The packages differ only in how many trackers you can run. Nothing below is held back for a higher tier.', 'You get all of this, whichever package you choose. A larger one covers more campaigns, more websites and more articles.' ),
        array( 'A check every two weeks', 'A check [visibi_often]' ),
        array( 'Radar tells you first, because AI crawlers may be refused too.</p></div>', 'Radar tells you first, because AI crawlers may be refused too.</p></div>
<div><h3>An SEO audit of your website</h3><p>We crawl your website the way Google does, once a month, and tell you what holds it back and what to do about each problem. Fixed something? Start a crawl yourself.</p></div>
<div><h3>Article checks</h3><p>Check an article for the signs of experience, expertise and trust that Google asks for (E‑E‑A‑T), before or after you publish it.</p></div>' ),
        array( 'Up to 60 answers a check: 20 questions on 3 assistants', 'Up to [visibi_answers] answers a check: [visibi_questions] questions on every assistant' ),
        array( 'The same questions every two weeks', 'The same questions [visibi_often]' ),
        array( 'Pick by how many topics you need to watch.', 'Pick by how much you need to watch.' ),
        array( 'Every package does the same job and asks ChatGPT, Claude and Gemini. A larger one follows more brands or topics.', 'Every package asks ChatGPT, Claude and Gemini. A larger one follows more brands or topics, and audits more websites.' ),
        $between( '<div class="vp" id="compare">', 'Compare the packages in full</a>.</p>', '[visibi_packages]' ),
        array( 'What is a tracker?', 'What is a campaign?' ),
        array( 'Each tracker follows up to 20 buyer questions.', 'Each campaign follows up to [visibi_questions] buyer questions.' ),
        array( 'Once a tracker has been checked', 'Once a campaign has been checked' ),
        array( 'Every two weeks, with the same questions each time.', '[visibi_often start=1], with the same questions each time.' ),
        array( 'Yes. You choose a package and enter a card, and nothing is charged for 7 days. The trial covers one tracker and one check. If you do not cancel, the package you chose starts and is billed monthly.', '[visibi_trial answer=1]' ),
        array( '<div><h3>Can I cancel?</h3>', '<div><h3>What is the SEO audit?</h3><p>We crawl your website the way Google does and tell you what holds it back, such as broken links, duplicate or thin pages, and pages Google cannot reach. Each problem comes with what to do about it. It runs once a month by itself, and you can start a crawl when you have fixed something.</p></div>
<div><h3>What is an article check?</h3><p>We read an article or a page and check it for the signs of experience, expertise and trust that Google asks for (E‑E‑A‑T), and tell you what is missing. You can paste a draft before you publish it.</p></div>
<div><h3>Can I swap a campaign for another?</h3><p>Yes. Delete a campaign and its space is free straight away. How many you can swap in a month depends on your package. When you delete a campaign, you lose its history.</p></div>
<div><h3>Can I cancel?</h3>' ),
        array( 'I am an agency, or I need more than five trackers. What then?', 'I am an agency, or I need more than [visibi_most] campaigns. What then?' ),
        array( 'The Agency package gives you five trackers, which you can use for five clients or five topics, and you can export each plan for your reports. If you need more than five, email', 'The largest package gives you [visibi_most] campaigns, which you can use for different clients or topics, and you can export each plan for your reports. If you need more, email' ),
        array( 'Your trackers and results are visible', 'Your campaigns and results are visible' ),
        array( 'Set up one tracker, and', 'Set up one campaign, and' ),
    ),
    'tools' => array(
        array( '£12.99', '[visibi_from offer=1]' ),
        array( 'Action Plan with content briefs', 'Action Plan, SEO audit and article checks' ),
        array( 'Yes — both tools include a 7-day free trial.', '[visibi_trial tools=1]' ),
    ),
    'terms' => array(
        array( 'Last updated: 19 December 2026', $today ),
        array( 'The package sets how many trackers you can have.', 'The package sets how many campaigns you can have and how much of the other tools you can use. If you have a package that we no longer sell, you keep its price and what it includes.' ),
        $between( '<div style="overflow-x:auto;margin:6px 0 16px 0;">', '</table></div>', '[visibi_packages_table]' ),
        array( 'Every package includes the following for each tracker:', 'Every package includes the following:' ),
        array( 'up to 20 questions, which', 'for each campaign, up to [visibi_questions] questions, which' ),
        array( 'a check of those questions every two weeks on ChatGPT (OpenAI), Claude (Anthropic) and Gemini (Google), up to three checks in a calendar month', 'a check of those questions [visibi_often] on ChatGPT (OpenAI), Claude (Anthropic) and Gemini (Google)' ),
        $list( 'an Action Plan: pages we suggest you create, written as briefs, and places we suggest you seek to be named', array(
            'where the table shows it, an SEO audit of your websites: we crawl each one once a month, and you can start up to the number of further crawls shown for your package',
            'where the table shows them, article checks, and the log analyzer, which reads the visits of search engines from log files you give it',
        ) ),
        array( 'A new customer gets one free trial of 7 days. You choose a package and enter a payment card to start it.', 'A new customer gets one free trial. It comes with the package, and for the number of days, that we show when you subscribe. You enter a payment card to start it.' ),
        array( 'The trial covers one tracker and one check, whichever package you chose.', 'The trial covers every campaign in the package, and each campaign is checked once during it. A campaign you delete during the trial cannot be replaced until the trial has ended.' ),
        array( 'The price shown when you subscribe is the amount we charge.', 'The price shown when you subscribe is the amount we charge. If an offer is shown with it, the offer applies for the number of months shown, and after that you pay the usual price shown beside it.' ),
        array( 'a tracker follows up to 20 questions at once', 'a campaign follows up to [visibi_questions] questions at once' ),
        $list( 'a tracker’s brand and topic are set when it is created', array(
            'when you delete a campaign its history is lost and its space is free straight away. You can swap as many campaigns in a month as your package shows. After that, a space you free can be used again from your next payment date',
            'an article check, or a crawl you start, counts once it has run, even if you delete it',
        ) ),
        $list( 'interfere with the platform’s security or try to reach another customer’s data', array(
            'have us audit a website that is not yours, unless its owner has agreed',
        ) ),
        array( 'the questions you write and the pages you list (“your content”)', 'the questions you write, the pages you list, the articles you check and the log files you add (“your content”)' ),
        array( 'That includes sending your topic, questions and the names you entered to the AI model providers', 'That includes sending your topic, questions, the names you entered and the articles you check to the AI model providers' ),
        $campaigns,
    ),
    'privacy' => array(
        array( 'Last updated: 19 December 2026', $today ),
        array( 'the questions you write and the pages you list', 'the questions you write, the pages you list, the websites you have us audit, the articles you check, and the visits of search engines read from log files you add' ),
        array( 'The questions, your topic, and the brand and competitor names you entered.', 'The questions, your topic, the brand and competitor names you entered, and the articles you check.' ),
        array( 'To analyse the results it also sends them the answers, your topic, and the brand and competitor names you entered.', 'To analyse the results it also sends them the answers, your topic, and the brand and competitor names you entered. When you check an article, its text goes to Anthropic.' ),
        $campaigns,
    ),
);

foreach ( $pages as $slug => $changes ) {
    $page = get_page_by_path( $slug );
    if ( ! $page ) { echo "$slug: page not found\n"; continue; }
    $html = $page->post_content;
    $missing = array();
    foreach ( $changes as $i => $change ) {
        $found = 0;
        if ( is_array( $change ) ) {
            $new = preg_replace_callback( '/' . visibi_wording_pattern( $change[0] ) . '/u', function () use ( $change ) { return $change[1]; }, $html, -1, $found );
        } else {
            $new = $change( $html, $found );
        }
        if ( ! is_string( $new ) || ! $found ) { $missing[] = is_array( $change ) ? wp_html_excerpt( $change[0], 60, '…' ) : 'change ' . ( $i + 1 ); continue; }
        $html = $new;
    }
    echo $slug . ': ' . ( count( $changes ) - count( $missing ) ) . ' of ' . count( $changes ) . " changes\n";
    foreach ( $missing as $text ) { echo "  not found: $text\n"; }
    if ( $dry_run || $html === $page->post_content ) { continue; }
    add_post_meta( $page->ID, '_visibi_before_packages_202612', wp_slash( $page->post_content ), true );
    $wpdb->update( $wpdb->posts, array( 'post_content' => $html, 'post_modified' => current_time( 'mysql' ), 'post_modified_gmt' => current_time( 'mysql', true ) ), array( 'ID' => $page->ID ) );
    clean_post_cache( $page->ID );
}
if ( ! $dry_run ) {
    wp_cache_flush();
    update_option( $marker, '1', false );
}
