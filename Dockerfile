FROM wordpress:php8.3-apache

COPY src/wp-content/themes/visibi/ /opt/visibi/theme/
COPY src/wp-content/mu-plugins/ /opt/visibi/mu-plugins/
COPY src/scripts/import-team-photos.php /opt/visibi/import-team-photos.php
COPY src/scripts/remove-public-adnan.php /opt/visibi/remove-public-adnan.php
COPY src/scripts/import-site-media.php /opt/visibi/import-site-media.php
COPY src/scripts/import-contact-details.php /opt/visibi/import-contact-details.php
COPY src/scripts/import-peak-page.php /opt/visibi/import-peak-page.php
COPY src/content/peak-traffic-readiness.html /opt/visibi/peak-content.html
COPY src/scripts/import-about-page.php /opt/visibi/import-about-page.php
COPY src/content/about.html /opt/visibi/about-content.html
COPY src/scripts/sync-launch-wording.php /opt/visibi/sync-launch-wording.php
COPY src/scripts/update-package-wording.php /opt/visibi/update-package-wording.php
COPY src/scripts/update-january-content.php /opt/visibi/update-january-content.php
COPY src/scripts/remove-unreal-claims.php /opt/visibi/remove-unreal-claims.php
COPY src/scripts/remove-rebuild-claim.php /opt/visibi/remove-rebuild-claim.php
COPY src/scripts/remove-unconfirmed-claims.php /opt/visibi/remove-unconfirmed-claims.php
COPY src/content/about-experience.html /opt/visibi/about-experience.html
COPY src/scripts/restore-exact-page-html.php /opt/visibi/restore-exact-page-html.php
COPY src/deploy/site-config.php /opt/visibi/site-config.php
COPY src/deploy/.htaccess /opt/visibi/site.htaccess
COPY src/deploy/robots.txt /opt/visibi/robots.txt
COPY src/deploy/entrypoint.sh /usr/local/bin/visibi-entrypoint
RUN chmod 755 /usr/local/bin/visibi-entrypoint
ENTRYPOINT ["/usr/local/bin/visibi-entrypoint"]
CMD ["apache2-foreground"]
