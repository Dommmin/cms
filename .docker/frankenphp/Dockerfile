FROM dommin/php-8.5-frankenphp:latest

WORKDIR /var/www/html

COPY .docker/php/php.ini /usr/local/etc/php/conf.d/php.ini
COPY .docker/frankenphp/Caddyfile /etc/frankenphp/Caddyfile
COPY .docker/frankenphp/supervisord.conf /etc/supervisor/supervisord.conf
COPY .docker/frankenphp/start.sh /usr/local/bin/start.sh

RUN chmod +x /usr/local/bin/start.sh && mkdir -p node_modules && chmod 0777 node_modules
ENV NPM_CONFIG_CACHE=/tmp/.npm

EXPOSE 80 443 443/udp

CMD ["/usr/local/bin/start.sh"]
