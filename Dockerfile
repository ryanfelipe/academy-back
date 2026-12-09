# syntax=docker/dockerfile:1
#
# academy-back — imagem de staging/produção (Laravel 13, PHP 8.4). A mesma receita do
# sistemb-back, sem o que é só de lá (intl, pyembroidery).
#
# PHP 8.4: o composer.lock foi resolvido nele, e o runtime tem que casar, senão o
# platform_check.php mata o boot.
#
# Base: serversideup/php (nginx + php-fpm + s6-overlay), HTTP em :8080.
#
# SEM migration no boot: o academy-back não tem migration própria. As tabelas são
# do sistemb-back, que migra o banco compartilhado (CLAUDE.md, "O banco é o de todos").

# ---------- 1) vendor (Composer, no mesmo PHP do runtime) ----------
FROM serversideup/php:8.4-cli AS vendor
USER root
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress
COPY . .
RUN composer dump-autoload --optimize --no-dev

# ---------- 2) runtime (serversideup/php) ----------
FROM serversideup/php:8.4-fpm-nginx AS runtime

# gd (com FreeType e JPEG): o PDF do certificado é a imagem do legado com o nome, a
# data, o código e o QR escritos por cima (CertificatePdfService, 2026-12-07). A
# imagem não traz a extensão.
USER root
RUN install-php-extensions gd

# exif: a foto de perfil é regravada a 350 px, sem o EXIF, com a orientação da
# câmera aplicada antes (Account/AccountService, 2026-12-09).
RUN install-php-extensions exif
USER www-data

COPY --chown=www-data:www-data . /var/www/html
COPY --chown=www-data:www-data --from=vendor /app/vendor /var/www/html/vendor

# Defaults de staging; sobrescreva no Dokploy quando precisar.
#   AUTORUN_LARAVEL_MIGRATION=false: nunca migra (as tabelas são do sistemb-back).
#   AUTORUN_LARAVEL_VIEW_CACHE=false: API sem views (não há resources/views), e o
#     `view:cache` do boot falharia e derrubaria o container.
#   SSL_MODE=off: o TLS termina no Traefik, não no container.
ENV AUTORUN_ENABLED=true \
    AUTORUN_LARAVEL_MIGRATION=false \
    AUTORUN_LARAVEL_VIEW_CACHE=false \
    PHP_OPCACHE_ENABLE=1 \
    SSL_MODE=off

EXPOSE 8080
