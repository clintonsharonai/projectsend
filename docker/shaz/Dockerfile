# SharonAI build of ProjectSend: the official image with this fork's code on top.
#
# The official image packages a prebuilt release (vendor/ and public/build/
# included). This fork changes PHP and TypeScript only, never composer.json,
# so the base image's vendor/ is the right one and is reused as is. The
# frontend is rebuilt because the fork adds pages.
#
# Build from a clean export of the branch, not a working copy, so nothing
# local (node_modules, .env, storage) reaches the image:
#
#   git archive <ref> | tar -x -C /tmp/ps-src
#   docker build -f /tmp/ps-src/docker/shaz/Dockerfile \
#     --build-arg BASE_VERSION=2.10.0 --build-arg COMMIT=$(git rev-parse <ref>) \
#     --build-arg REF=<tag> -t projectsend-shaz:<tag> /tmp/ps-src
#
# BASE_VERSION must match the upstream release merged into the branch.

ARG BASE_VERSION=2.10.0

FROM projectsend/projectsend:${BASE_VERSION} AS base

FROM node:24-alpine AS assets
WORKDIR /src
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY . .
# app.tsx globs vendor/*/*/resources for package pages and styles.
COPY --from=base /var/www/html/vendor ./vendor
RUN npm run build

FROM base
ARG COMMIT=unknown
ARG REF=unknown

WORKDIR /var/www/html

# Overlay the fork onto the release. The fork only adds and modifies files
# relative to the upstream release it merged, so nothing needs deleting.
# CHANGELOG.md is export-ignored by git archive and unchanged by the fork:
# the base image's copy is the right one. Only docs/api is served by the app.
COPY --chown=www-data:www-data app/ app/
COPY --chown=www-data:www-data bootstrap/app.php bootstrap/providers.php bootstrap/preflight.php bootstrap/
COPY --chown=www-data:www-data config/ config/
COPY --chown=www-data:www-data database/ database/
COPY --chown=www-data:www-data docs/api/ docs/api/
COPY --chown=www-data:www-data lang/ lang/
COPY --chown=www-data:www-data resources/ resources/
COPY --chown=www-data:www-data routes/ routes/

RUN rm -rf public/build
COPY --from=assets --chown=www-data:www-data /src/public/build public/build

# Which build this is, read by config('build.*') and System information.
RUN printf "<?php\n\ndeclare(strict_types=1);\n\nreturn [\n    'commit' => '%s',\n    'ref' => '%s',\n    'channel' => 'sharonai-fork',\n    'built_at' => '%s',\n];\n" \
        "$COMMIT" "$REF" "$(date -u +%Y-%m-%dT%H:%M:%SZ)" > config/build.php \
    && chown www-data:www-data config/build.php

LABEL org.opencontainers.image.title="ProjectSend (SharonAI fork)" \
      org.opencontainers.image.source="https://github.com/clintonsharonai/projectsend" \
      org.opencontainers.image.revision="${COMMIT}"
