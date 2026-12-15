# syntax=docker/dockerfile:1

# ── 1. extensoes: compila o que a imagem oficial não traz ───────────────────
# Compiladores e cabeçalhos (-dev) ficam só aqui; nada disso vai para a imagem final.
FROM php:8.5-fpm-trixie AS extensoes

RUN apt-get update \
 && apt-get install -y --no-install-recommends \
      libfreetype-dev libicu-dev libjpeg62-turbo-dev libpng-dev libpq-dev libxml2-dev \
 && docker-php-ext-configure gd --with-freetype --with-jpeg \
 && docker-php-ext-install -j"$(nproc)" gd intl pcntl pdo_pgsql soap \
 && pecl install redis \
 && docker-php-ext-enable redis

# ── 2. base: o que roda de verdade ──────────────────────────────────────────
FROM php:8.5-fpm-trixie AS base

# Só as bibliotecas de execução das extensões compiladas acima.
RUN apt-get update \
 && apt-get install -y --no-install-recommends \
      libfreetype6 libicu76 libjpeg62-turbo libpng16-16t64 libpq5 \
 && rm -rf /var/lib/apt/lists/*

COPY --from=extensoes /usr/local/lib/php/extensions/ /usr/local/lib/php/extensions/
COPY --from=extensoes /usr/local/etc/php/conf.d/ /usr/local/etc/php/conf.d/
COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-app.ini

# UID 1000 = o seu usuário no WSL: lê o certificado (permissão 600) e não cria
# arquivos do root no projeto.
RUN groupadd --gid 1000 app \
 && useradd --uid 1000 --gid app --create-home app \
 && mkdir -p /var/www/html \
 && chown app:app /var/www/html

WORKDIR /var/www/html
USER app

# ── 3. dev: base + Composer, para desenvolver e rodar os testes ─────────────
FROM base AS dev

USER root
RUN apt-get update \
 && apt-get install -y --no-install-recommends git unzip \
 && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
USER app
