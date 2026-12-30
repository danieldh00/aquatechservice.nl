# syntax=mirror.gcr.io/docker/dockerfile:1
# nginx: serves the files of the site and passes the pages on to Laravel.
# Build from the repo root: docker build -f ops/docker/web/Dockerfile .

FROM mirror.gcr.io/library/node:24-alpine@sha256:0b019592717d952c939500c73f855a8441f7b6d0b9ad4b4cdcaf086c7de477c4 AS pages
WORKDIR /build/frontend
COPY frontend/package.json frontend/package-lock.json ./
RUN npm ci --ignore-scripts --no-audit --no-fund
COPY frontend/ ./
RUN npm run build-only

FROM mirror.gcr.io/library/nginx:stable-alpine@sha256:f0727776f9401cbf050049551a438f4a5343b007220b14c9432af54a0bb9a849
# The layer comes from the cache until WEEK changes (0008 sets it).
ARG WEEK=
RUN echo "packages of week ${WEEK:-unknown}"; apk upgrade --no-cache
COPY ops/docker/web/nginx.conf ops/docker/web/laravel.conf /etc/nginx/
COPY ops/docker/web/entrypoint.sh /usr/local/bin/web-entrypoint
COPY backend/public/robots.txt favicon.ico /srv/public/
COPY css /srv/public/css
COPY img /srv/public/img
COPY pdf /srv/public/pdf
COPY storage /srv/public/storage
COPY --from=pages /build/backend/public/build /srv/public/build
# /srv/kept is a volume; a new one takes over the owner of this folder.
RUN chmod 0755 /usr/local/bin/web-entrypoint && install -d -o nginx -g nginx /srv/kept
USER nginx
EXPOSE 8080
# Finish the running requests first.
STOPSIGNAL SIGQUIT
ENTRYPOINT ["web-entrypoint"]
