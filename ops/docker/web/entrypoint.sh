#!/bin/sh
# Prepares nginx for this release: which app container belongs to it, and the built files of earlier releases.
set -eu

# During an update two releases run side by side; each web container only talks to its own app.
printf 'set $php app-%s:9000;\nset $release %s;\n' "${RELEASE:-local}" "${RELEASE:-local}" > /tmp/release.conf

# A page from just before an update still asks for the files of that version, so those stay for 30 days.
kept=/srv/kept/build
mkdir -p "$kept/assets"
cd /srv/public/build
find . -type f | while read -r file; do
  mkdir -p "$kept/$(dirname "$file")"
  # Under another name first: the web container of the previous release may be reading here.
  if cmp -s "$file" "$kept/$file"; then touch "$kept/$file"; else cp "$file" "$kept/.new" && mv -f "$kept/.new" "$kept/$file"; fi
done || echo 'entrypoint: could not keep the built files' >&2
find "$kept" -type f -mtime +30 -delete || true
# Uploads and answers of a web container that was killed; nginx removes the others itself.
mkdir -p /srv/kept/upload /srv/kept/answer
find /srv/kept/upload /srv/kept/answer -type f -mmin +60 -delete || true

exec nginx -g 'daemon off;'
