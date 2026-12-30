// Compares every page of the new app with the captured copy of the old site in this repository.
//
//   npm run compare                 HTML and hydration of all pages, screenshots and a phone for one page per type
//   npm run compare -- --all        screenshots of all pages
//   npm run compare -- --html       no screenshots
//   npm run compare -- /contact     only these paths
//
// Needs the app at APP_URL (default http://127.0.0.1:8000) with its SSR server; see README.md. The old pages are not
// fetched from the live site: requests to its address are answered from the files. Differences end up in
// compare-output/, and the exit code is 1.
import { mkdir, readdir, readFile, rm, writeFile } from 'node:fs/promises'
import { extname, join, relative } from 'node:path'
import { fileURLToPath } from 'node:url'
import { chromium } from 'playwright'

const APP = process.env.APP_URL ?? 'http://127.0.0.1:8000'
const OLD = 'https://aquatechservice.nl'
const ROOT = fileURLToPath(new URL('../..', import.meta.url))
/** The old pages. Their images, PDFs and stylesheet are in the root: the new site uses those too. */
const PAGES = join(ROOT, 'old-site')
const OUTPUT = fileURLToPath(new URL('../compare-output', import.meta.url))
const WORKERS = 4
const ATTEMPTS = 3
const VIEWPORTS = [
  { width: 1440, height: 900 },
  { width: 375, height: 812 },
]

/** One page per Vue page component, and a few that differ in content. */
const SAMPLE = [
  '/',
  '/over-ons',
  '/diensten',
  '/diensten/water-&-pomptechniek',
  '/projecten',
  '/project/beregeningsproject-in-zwolle',
  '/levering-producten',
  '/contact',
  '/offerte-aanvragen',
  '/sitemap',
  '/hvtberegening/elburg',
  '/hvtberegening/druppelirrigatie',
]

/** Not built yet (login) or a redirect. */
const SKIP = new Set(['/login', '/quotation', '/levering/producten'])

/**
 * Shows another page than the old site, on purpose: the old site took the first name with the text in it, so that Doorn
 * showed Apeldoorn. Daniël chose on 2026-12-29 to show the page of that name; PagesTest checks it.
 */
const CHANGED = new Set([
  '/hvtberegening/doorn',
  '/hvtberegening/huizen',
  '/hvtberegening/waterbron-laten-maken-nunspeet',
])

const TYPES = {
  '.html': 'text/html; charset=UTF-8',
  '.css': 'text/css',
  '.png': 'image/png',
  '.jpg': 'image/jpeg',
  '.webp': 'image/webp',
  '.pdf': 'application/pdf',
}

/** All captured pages, as paths. */
async function capturedPaths() {
  const paths = []
  async function walk(directory) {
    for (const entry of await readdir(directory, { withFileTypes: true })) {
      if (entry.isDirectory()) {
        await walk(join(directory, entry.name))
      } else if (entry.name === 'index.html') {
        paths.push(`/${relative(PAGES, directory)}`)
      }
    }
  }
  await walk(PAGES)
  return paths.filter((path) => !SKIP.has(path) && !CHANGED.has(path)).sort()
}

const oldFile = (path) => {
  const name = decodeURIComponent(path)
  return extname(name) === '' ? join(PAGES, name, 'index.html') : join(ROOT, name)
}
/**
 * The new footer shows the current year. The copy was made in 2026, so the old page has to show the current year too.
 * Two links of the old site had "&" coded twice and went to a page that does not exist; those are repaired.
 * Daniël chose on 2026-12-30 to replace the mail addresses at the old domain; the phone link next to them had a 0 too many.
 * The same day he had the name of the maker of the old site taken out of the footer, and the old name of the company replaced
 * everywhere: in the texts, the addresses and the names of the two PDF files.
 */
const readOldPage = async (path) => {
  const html = (await readFile(oldFile(path), 'utf8'))
    .replace('&copy; 2026 copyright', `&copy; ${new Date().getFullYear()} copyright`)
    .replaceAll(
      'diensten/aanleg-onderhoud-&amp;amp;-service',
      'diensten/aanleg-onderhoud-&amp;-service',
    )
    .replaceAll('@hvtberegening.nl', '@aquatechservice.nl')
    .replaceAll('tel:+310647212019', 'tel:+31647212019')
    // Icons without an address led nowhere; they show once somebody fills one in.
    .replace(/<div class="icon">\s*<a href=""><i class="fa-brands [^<]*<\/i><\/a>\s*<\/div>/g, '')
    .replace(/ - Realisatie door <a [^>]*>V&G Online Marketing<\/a>/, '')
    .replaceAll(
      'pdf/Algemene voorwaarden HVT Beregening.pdf',
      'pdf/algemene-voorwaarden-aquatech-service.pdf',
    )
    .replaceAll(
      'pdf/Privacyverklaring HVT Beregening.pdf',
      'pdf/privacyverklaring-aquatech-service.pdf',
    )
    .replaceAll('HVT Beregening', 'Aquatech Service')
    .replaceAll('vond ik HVT en', 'vond ik [Aquatech Service] en')
  const link =
    /(?<=\shref=")(?:https:\/\/aquatechservice\.nl\/|\/|(?:\.\.\/)+)(hvtberegening\/[^"?#]+)/g
  const moved = new Map()
  for (const [, old] of html.matchAll(link)) moved.set(old, await newPath(`/${unescape(old)}`))
  return html.replace(link, (_, old) => moved.get(old).replaceAll('&', '&amp;'))
}
const address = (origin, path) => origin + encodeURI(path)
const unescape = (html) =>
  decodeURIComponent(html.replaceAll('&#039;', "'").replaceAll('&amp;', '&'))

/** Where a page of the old site is now: the site itself says it, with a redirect for good. */
const newPaths = new Map()
async function newPath(path) {
  if (!path.startsWith('/hvtberegening/')) return path
  if (!newPaths.has(path)) {
    const answer = await fetch(address(APP, path), { redirect: 'manual' })
    const to = answer.headers.get('location')
    if (answer.status !== 301 || !to?.startsWith('/beregening/')) {
      throw new Error(`${path} gives ${answer.status} ${to}`)
    }
    newPaths.set(path, to)
  }
  return newPaths.get(path)
}

/** Runs the task for every item, a few at a time. */
async function each(items, task) {
  const queue = [...items]
  await Promise.all(
    Array.from({ length: WORKERS }, async () => {
      for (let item = queue.shift(); item !== undefined; item = queue.shift()) await task(item)
    }),
  )
}

/**
 * Runs in the browser. The document as lines, without what may differ: scripts, comments, spaces between elements, the
 * spam and session fields of the forms, and whether an own address has a domain.
 */
function outline({ html, origins }) {
  const page = new DOMParser().parseFromString(html, 'text/html')
  const own = (value) => origins.reduce((text, origin) => text.replaceAll(origin, ''), value)
  const meta = (name) => page.querySelector(`meta[name="${name}"]`)?.getAttribute('content') || null
  const lines = [
    `title: ${page.title}`,
    ...['description', 'keywords', 'author'].map((name) => `${name}: ${meta(name)?.trim()}`),
  ]
  const ignored = 'script, style, link, noscript, [name="_token"], [id^="my_name_"][id$="_wrap"]'
  for (const element of page.body.querySelectorAll(ignored)) element.remove()
  // The new form asks for a postcode and house number instead of an address, on purpose. The place must be the same.
  for (const input of page.querySelectorAll('.contact_form [name="address"]')) {
    input.closest('.item').replaceWith(page.createElement('address-fields'))
  }
  for (const fields of page.querySelectorAll('.contact_form .address_fields')) {
    fields.replaceWith(page.createElement('address-fields'))
  }

  // The icons say where they go to who cannot see them.
  for (const link of page.querySelectorAll('.social_icons a')) link.removeAttribute('aria-label')

  // The new form links a field to its label and says what it is for. Nobody sees that; the old form did not have it.
  for (const field of page.querySelectorAll('.contact_form input, .contact_form textarea')) {
    field.removeAttribute('id')
    field.removeAttribute('autocomplete')
    if (field.type === 'tel') field.setAttribute('type', 'text')
  }

  const walk = (node, depth) => {
    if (node.nodeType === Node.TEXT_NODE) {
      const text = node.data.replace(/[ \t\r\n]+/g, ' ').trim()
      if (text !== '') lines.push(' '.repeat(depth) + text)
    } else if (node.nodeType === Node.ELEMENT_NODE) {
      // Keeps what a visitor fills in out of the recordings of Microsoft Clarity; the old site did not have that.
      // An empty value says nothing, and the new form leaves it out on purpose (FormField.vue).
      const old = [...node.attributes].filter(
        ({ name, value }) => name !== 'data-clarity-mask' && !(name === 'value' && value === ''),
      )
      const attributes = old.map(({ name, value }) => {
        if (name === 'class') return `class=${[...node.classList].sort().join(' ')}`
        if (name === 'style') return `style=${own(node.style.cssText)}`
        if (name === 'href' || name === 'src' || name === 'action') {
          // An empty link stays empty; the old homepage links have no slash.
          return `${name}=${value === '' ? '' : own(value) || '/'}`
        }
        return `${name}=${value}`
      })
      const shown = attributes.filter((attribute) => attribute !== 'class=').sort()
      lines.push(`${' '.repeat(depth)}<${[node.localName, ...shown].join(' ')}>`)
      for (const child of node.childNodes) walk(child, depth + 1)
    }
  }
  page.body.normalize()
  for (const child of (page.querySelector('#app') ?? page.body).childNodes) walk(child, 0)
  return lines
}

/** Runs in the browser. Number of different pixels, and an image that shows them in red. */
async function pixelDifference([before, after]) {
  const load = async (data) => {
    const image = await createImageBitmap(
      await (await fetch(`data:image/png;base64,${data}`)).blob(),
    )
    const canvas = new OffscreenCanvas(image.width, image.height)
    const context = canvas.getContext('2d')
    context.drawImage(image, 0, 0)
    return { canvas, context, pixels: context.getImageData(0, 0, image.width, image.height) }
  }
  const [a, b] = [await load(before), await load(after)]
  const size = (image) => `${image.canvas.width}x${image.canvas.height}`
  if (size(a) !== size(b)) return { count: -1, note: `size ${size(a)} became ${size(b)}` }
  let count = 0
  const old = a.pixels.data
  const now = new Uint32Array(b.pixels.data.buffer)
  // The browser rounds the edge of a border differently by a step or two of 255 when something else on the page changed.
  const same = (index) =>
    [0, 1, 2].every((color) => Math.abs(old[index + color] - b.pixels.data[index + color]) <= 2)
  for (let index = 0; index < now.length; index++) {
    if (same(index * 4)) continue
    count++
    now[index] = 0xff0000ff
  }
  b.context.putImageData(b.pixels, 0, 0)
  const blob = await b.canvas.convertToBlob()
  const bytes = new Uint8Array(await blob.arrayBuffer())
  let binary = ''
  for (const byte of bytes) binary += String.fromCharCode(byte)
  return { count, note: `${count} pixels`, image: btoa(binary) }
}

const failures = []
const fail = (path, message) => {
  failures.push(path)
  console.log(`DIFFERENT ${path}: ${message}`)
}
const fileName = (path) => path.replace(/[^a-z0-9-]+/gi, '_')

/** The HTML from the server against the old HTML, and whether Vue takes that HTML over without repairs. */
async function compareHtml(browser, paths) {
  const context = await browser.newContext()
  await context.route(
    (url) => url.origin !== APP,
    (route) => route.abort(),
  )
  await each(paths, async (path) => {
    const page = await context.newPage()
    const errors = []
    page.on('pageerror', (error) => errors.push(error.message))
    page.on('console', (message) => {
      if (message.type() === 'error' && !message.text().startsWith('Failed to load resource')) {
        errors.push(message.text())
      }
    })
    const response = await page.goto(address(APP, await newPath(path)))
    if (!response?.ok()) {
      fail(path, `status ${response?.status()}`)
    } else {
      const html = await response.text()
      await page.waitForFunction(() => document.querySelector('#app')?.__vue_app__)
      const origins = [OLD, APP]
      const before = await page.evaluate(outline, {
        html: await readOldPage(path),
        origins,
      })
      const after = await page.evaluate(outline, { html, origins })
      // A photo inside the text itself became a file (migration 2026_12_30_000006), so only its address may differ.
      before.forEach((line, number) => {
        const file = / src=(\/storage\/images\/\d+_[a-z-]+-\w{4}\.webp)(?=[ >])/.exec(after[number])
        if (file) before[number] = line.replace(/(?<= src=)data:image\/[^ >]+/, file[1])
      })
      if (!html.includes('data-server-rendered')) fail(path, 'not rendered on the server')
      const index = before.findIndex((line, number) => line !== after[number])
      if (index >= 0 || before.length !== after.length) {
        const at = index < 0 ? before.length : index
        fail(path, `HTML line ${at}\n    old: ${before[at]}\n    new: ${after[at]}`)
        await writeFile(join(OUTPUT, `${fileName(path)}.old.txt`), before.join('\n'))
        await writeFile(join(OUTPUT, `${fileName(path)}.new.txt`), after.join('\n'))
      }
      if (errors.length > 0) fail(path, `browser errors\n    ${errors.join('\n    ')}`)
    }
    await page.close()
  })
  await context.close()
}

/** Screenshot of the whole page, with the sliders standing still on their first slide. */
async function screenshot(context, url) {
  const page = await context.newPage()
  await page.goto(url, { waitUntil: 'networkidle' })
  const sliders = page.locator('.right_slider, .reviews_inner, .works_inner')
  for (const slider of await sliders.all()) {
    await slider.and(page.locator('.slick-initialized')).waitFor({ state: 'attached' })
  }
  // The file field looks better than on the old site, on purpose: the same space without a picture on both.
  // The notice about cookies and its link in the footer are new, and so are the fields for the address, also on purpose.
  // On a phone the new site breaks a title that is wider than the screen; on the old site the end was out of sight.
  await page.addStyleTag({
    content:
      ".contact_form .item:has([name='address']), .address_fields { display: none !important } .cookies, .cookies_change { display: none !important } input[type='file'] { height: 37px !important; visibility: hidden !important } @media (max-width: 480px) { h1 { overflow-wrap: anywhere; hyphens: auto; hyphenate-limit-chars: 16 6 6 } }",
  })
  await page.evaluate(() => {
    // The old pages say that they are in English, and then the browser breaks such a title elsewhere.
    document.documentElement.lang = 'nl'
    return document.fonts.ready
  })
  const image = await page.screenshot({ fullPage: true, animations: 'disabled' })
  await page.close()
  return image
}

async function compareScreens(browser, paths) {
  for (const viewport of VIEWPORTS) {
    const context = await browser.newContext({ viewport })
    await context.addInitScript(() => {
      const setInterval = window.setInterval
      // 3000 ms is the autoplay of the sliders, on both sites.
      window.setInterval = (handler, delay, ...rest) =>
        delay === 3000 ? 0 : setInterval(handler, delay, ...rest)
    })
    await context.route(`${OLD}/**`, async (route) => {
      const path = new URL(route.request().url()).pathname
      const file = oldFile(path)
      const read = extname(file) === '.html' ? readOldPage(path) : readFile(file)
      const body = await read.catch(() => null)
      if (body === null) await route.fulfill({ status: 404 })
      else await route.fulfill({ body, contentType: TYPES[extname(file)] })
    })
    // No measurements in the statistics of the real site.
    await context.route(/googletagmanager|google-analytics|clarity\.ms|leadinfo/, (route) =>
      route.abort(),
    )
    await each(paths, async (path) => {
      // The browser sometimes draws a letter one pixel differently. A real difference is there every time.
      let before, after, result
      for (let attempt = 1; attempt <= ATTEMPTS; attempt++) {
        before = await screenshot(context, address(OLD, path))
        after = await screenshot(context, address(APP, await newPath(path)))
        const page = await context.newPage()
        const images = [before.toString('base64'), after.toString('base64')]
        result = await page.evaluate(pixelDifference, images)
        await page.close()
        if (result.count === 0) return
      }
      const name = join(OUTPUT, `${fileName(path)}.${viewport.width}`)
      await writeFile(`${name}.old.png`, before)
      await writeFile(`${name}.new.png`, after)
      if (result.image) await writeFile(`${name}.diff.png`, Buffer.from(result.image, 'base64'))
      fail(path, `screenshot at ${viewport.width} px: ${result.note}`)
    })
    await context.close()
  }
}

/** Where the old site was wrong on a phone, so there is nothing to compare with: what is wider than the screen, and the photo viewer. */
async function checkPhone(browser, paths) {
  const viewport = VIEWPORTS[1]
  const context = await browser.newContext({ viewport, isMobile: true, hasTouch: true })
  await each(paths, async (path) => {
    const page = await context.newPage()
    await page.goto(address(APP, await newPath(path)), { waitUntil: 'networkidle' })
    const { width, title } = await page.evaluate(() => ({
      width: document.documentElement.scrollWidth,
      // Such a title does not make the page wider, but its end cannot be read.
      title: [...document.querySelectorAll('h1')].find((heading) => {
        const text = document.createRange()
        text.selectNodeContents(heading)
        const right = Math.max(...[...text.getClientRects()].map((line) => line.right))
        return right > innerWidth && !heading.closest('.slick-slider')
      })?.textContent,
    }))
    // A phone can zoom out to the widest thing on the page.
    if (width > viewport.width) fail(path, `${width} px wide on a phone of ${viewport.width} px`)
    if (title) fail(path, `this title ends beside the screen of a phone: ${title}`)

    const photo = page.locator('a[data-lightbox]').first()
    if ((await photo.count()) > 0) {
      await photo.click()
      const viewer = page.locator('#lightbox')
      try {
        await viewer.locator('.lb-close').click({ timeout: 5000 })
        await viewer.waitFor({ state: 'hidden', timeout: 5000 })
      } catch {
        fail(path, 'the X of the photo viewer does not close it')
      }
    }
    await page.close()
  })
  await context.close()
}

const options = process.argv.slice(2)
const chosen = options.filter((option) => option.startsWith('/'))
const paths = chosen.length > 0 ? chosen : await capturedPaths()
const sample = chosen.length > 0 || options.includes('--all') ? paths : SAMPLE
const screens = options.includes('--html') ? [] : sample

await rm(OUTPUT, { recursive: true, force: true })
await mkdir(OUTPUT, { recursive: true })
const browser = await chromium.launch()
try {
  await compareHtml(browser, paths)
  await compareScreens(browser, screens)
  await checkPhone(browser, sample)
} finally {
  await browser.close()
}
console.log(
  `${paths.length} pages compared on HTML, ${screens.length} on screenshots: ${new Set(failures).size} different`,
)
process.exitCode = failures.length > 0 ? 1 : 0
