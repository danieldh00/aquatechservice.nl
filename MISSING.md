# Copy of the live site: what is and is not in it

Source: https://aquatechservice.nl/, captured 2026-12-28 through a normal Chrome session (the site's bot check blocks many server-side requests). It replaces the earlier Wayback Machine copy.
Crawled from the homepage and `sitemap.xml`, following every internal link, image and CSS `url()`: 203 URLs. Pages that nothing links to are not found this way; the four that the
CMS showed (three under `hvtberegening/` and the thank-you page under `bedankt/`) and nine images were added on 2026-12-29.

## Layout
- `/some/page` is stored as `old-site/some/page/index.html`, next to the old `robots.txt` and `sitemap.xml`. Images, PDFs, `css/style.css` and
  `favicon.ico` keep their path in the root, because the new site uses them too. `?v=6` on the stylesheet is dropped (same content).
- Page HTML is as served, except:
  - Laravel `_token` values are emptied (session tokens).
  - Cloudflare's e-mail obfuscation is turned back into plain addresses, and its decode script removed, because it only works behind Cloudflare.
- `old-site/quotation/` and `old-site/levering/producten/` are small redirect pages; the live server redirects those URLs.
- Links in the pages are absolute (`https://aquatechservice.nl/...`), as on the live site. Opened locally, they load from the live site.

## Not included
- The Laravel backend and database (the content of the CMS is in `backend/database/content/`): contact form, quote form and login do not work in a static copy.
- Third-party files still load from their own servers: Google Fonts, cdnjs, jsDelivr, Google Analytics, Leadinfo.

## Already broken on the live site
- `/diensten/aanleg-onderhoud-&amp;-service` (double-encoded `&`) returns 404; linked from `hvtberegening/beregeningsinstallatie-particulier` and `hvtberegening/tuinberegening`.
- `favicon.ico` is an empty file.
- `robots.txt` points to the sitemap on www.hvtberegening.nl.
- `/diensten/beregening`, present in the Wayback copy, returns 404.
