# syntax=docker/dockerfile:1.6
# PHP runtime image for the finance-money-bundle itests / unit-test pipeline.
# Built by analogy with itests/Dockerfile patterns in adjacent Elrise
# bundles (dbal-manager, doctrine-shard-manager-bundle, entity_updater_bundle)
# where itests/ ships a docker-compose stack.
#
# The image must provide:
#   - ext-bcmath (required by composer.json)
#   - ext-mbstring, ext-curl, ext-xml, ext-pdo (phpunit / phpstan)
#   - composer (multi-stage, copied from the official image)
#
# The image is intentionally NOT php:8.3-cli-alpine because alpine ships
# libxml/libxslt versions that occasionally break phpunit. We pin Debian
# bookworm-slim and PHP 8.3 to match the project's php ^8.3 constraint.

FROM composer:2 AS composer

FROM php:8.4-cli-bookworm

ARG DEBIAN_FRONTEND=noninteractive

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        ca-certificates \
        git \
        unzip \
        zip \
    && git config --global --add safe.directory /app \
    && rm -rf /var/lib/apt/lists/*

# BCMath is the only required PHP extension declared in composer.json.
# mbstring/curl/xml are transitive needs of phpunit, phpstan, phpcs.
RUN docker-php-ext-install -j"$(nproc)" bcmath

COPY --from=composer /usr/bin/composer /usr/bin/composer

WORKDIR /app
