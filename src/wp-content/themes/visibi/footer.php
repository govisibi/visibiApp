<?php /** Site footer. */ ?>
<footer class="site-footer">
  <div class="site-footer__inner">
    <div class="site-footer__top">
      <div><h2>Not sure where to start?</h2><p>Tell us what you need — a senior specialist will recommend the right next step within 24 hours.</p></div>
      <div class="site-footer__actions"><a class="visibi-button" href="<?php echo esc_url( home_url( '/contact/' ) ); ?>">Get a free audit &rarr;</a><a class="site-footer__outline" href="<?php echo esc_url( home_url( '/about/#meet' ) ); ?>">Book a meeting</a></div>
    </div>
    <div class="site-footer__main">
      <div class="site-footer__brand">
        <a class="site-brand" href="<?php echo esc_url( home_url( '/' ) ); ?>"><svg width="28" height="28" viewBox="0 0 100 100" aria-hidden="true"><circle cx="40" cy="40" r="26" fill="none" stroke="white" stroke-width="15"/><line x1="66" y1="86" x2="90" y2="62" stroke="white" stroke-width="15" stroke-linecap="round"/></svg>VISIBI</a>
        <p>AI visibility, ecommerce, cloud, security and marketing — engineered by senior specialists with almost 50 years’ combined experience.</p>
        <div class="site-footer__contact"><a href="mailto:hello@govisibi.ai">hello@govisibi.ai</a><a href="<?php echo esc_url( home_url( '/about/#meet' ) ); ?>">Book a meeting →</a></div>
        <div class="site-footer__region"><span>Where we work</span><span>UK · UAE</span><span>Qatar · Saudi Arabia · Turkey</span><span>USA · Canada · Brazil</span><span>Denmark · France · Germany · Ireland · Italy · Netherlands · Spain</span><span>Australia · India · Singapore</span></div>
        <div class="site-footer__social"><a href="https://www.linkedin.com/company/visibi-ai/" rel="noopener" target="_blank" aria-label="LinkedIn">in</a><a href="https://x.com/VisibiAI" rel="noopener" target="_blank" aria-label="X">𝕏</a></div>
        <a class="site-footer__tools" href="<?php echo esc_url( home_url( '/tools/' ) ); ?>"><span>VISIBI TOOLS</span><strong>Radar &amp; Guard →</strong></a>
        <div class="site-footer__logins"><a href="https://app.govisibi.ai/login">Radar login</a><span>·</span><a href="<?php echo esc_url( home_url( '/tools/' ) ); ?>">Guard login</a><span>·</span><a href="https://www.linkedin.com/company/visibi-ai">LinkedIn</a><span>·</span><a href="https://x.com/VisibiAI">X</a></div>
      </div>
      <nav class="site-footer__links" aria-label="Footer navigation"><?php wp_nav_menu( array( 'theme_location' => 'footer', 'container' => false, 'fallback_cb' => 'visibi_menu_fallback', 'depth' => 2 ) ); ?></nav>
    </div>
    <div class="site-footer__bottom"><span>&copy; <?php echo esc_html( gmdate( 'Y' ) ); ?> VISIBI. All rights reserved.</span><span><a href="<?php echo esc_url( home_url( '/terms/' ) ); ?>">Terms of use</a> &nbsp; <a href="<?php echo esc_url( home_url( '/privacy/' ) ); ?>">Privacy policy</a> &nbsp; <a href="<?php echo esc_url( home_url( '/privacy/#cookies' ) ); ?>">Cookies</a> &nbsp; <a href="<?php echo esc_url( home_url( '/search/' ) ); ?>">Search</a> &nbsp; <a href="<?php echo esc_url( home_url( '/sitemap/' ) ); ?>">Sitemap</a></span></div>
  </div>
</footer>
<?php
$mobile_cta_data = json_decode( (string) file_get_contents( __DIR__ . '/assets/mobile-cta-data.json' ), true );
$mobile_cta_slug = is_front_page() ? 'home' : ( is_page() ? get_post_field( 'post_name', get_queried_object_id() ) : '' );
$mobile_cta = $mobile_cta_data[ $mobile_cta_slug ] ?? null;
if ( $mobile_cta ) :
    $mobile_cta_href = $mobile_cta['href'] ?? '';
    if ( str_contains( $mobile_cta_href, '{{' ) ) {
        $mobile_cta_href = str_contains( (string) get_post_field( 'post_content', get_queried_object_id() ), 'id="audit"' ) ? '#audit' : '#quote';
    } elseif ( str_ends_with( $mobile_cta_href, '.dc.html' ) ) {
        $mobile_cta_href = home_url( '/' . sanitize_title( substr( $mobile_cta_href, 0, -8 ) ) . '/' );
    }
    $mobile_cta_title = $mobile_cta['title'] ?? '';
    if ( str_contains( $mobile_cta_title, '{{' ) ) { $mobile_cta_title = get_the_title(); }
    $mobile_cta_sub = $mobile_cta['sub'] ?? '';
    if ( $mobile_cta_sub === '{{ radarFrom }}' ) { $mobile_cta_sub = visibi_from_line(); }
    if ( str_contains( $mobile_cta_sub, '{{' ) ) { $mobile_cta_sub = 'Speak to a VISIBI specialist'; }
    $mobile_cta_label = $mobile_cta['label'] ?? 'Free audit →';
    if ( str_contains( $mobile_cta_label, '{{' ) ) { $mobile_cta_label = 'Free audit →'; }
    ?>
    <aside class="visibi-mobile-cta" aria-label="Quick enquiry"><span><strong><?php echo esc_html( $mobile_cta_title ); ?></strong><small><?php echo esc_html( $mobile_cta_sub ); ?></small></span><a href="<?php echo esc_url( $mobile_cta_href ); ?>"><?php echo esc_html( $mobile_cta_label ); ?></a></aside>
<?php endif; ?>
<?php wp_footer(); ?>
</body></html>
