# O Swoole já vem compilado, com o cURL e o Postgres adaptados para corrotinas.
FROM phpswoole/swoole:6.3.2-php8.5-alpine

RUN printf 'expose_php = Off\ndisplay_errors = Off\nlog_errors = On\ndate.timezone = UTC\nmemory_limit = 256M\nswoole.use_shortname = Off\nzend.exception_ignore_args = On\n' > /usr/local/etc/php/conf.d/zz-app.ini \
 && adduser -D -u 1000 app

# Mesma estrutura do repositório: o composer.json usa ../../app/Webhooks.
WORKDIR /srv/workers/webhooks
USER app

ENTRYPOINT []
CMD ["php", "bin/hyperf.php", "webhooks:consumir"]
