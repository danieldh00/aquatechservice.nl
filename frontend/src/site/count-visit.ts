import { router } from '@inertiajs/vue3'
import { isTestVisit } from './test-visit'

/**
 * Tells the server which page is shown, for the figures in the CMS. It keeps nothing in the browser and
 * sends nothing about the visitor, only the page and, for the first one, the name of the site
 * with the link and whether it was an advertisement.
 */
export const COUNT_PATH = '/bezoek'

/**
 * The site a visit came from: '' when the browser does not say, null when this is not the start of a visit but the next
 * page of one.
 */
export function visitFrom(referrer: string, host: string): string | null {
  if (referrer === '') return ''
  const bare = (name: string) => name.replace(/^www\./, '')
  try {
    const from = new URL(referrer).hostname
    return bare(from) === bare(host) ? null : from
  } catch {
    return ''
  }
}

/** What the address says about the advertisement that was clicked; null when there was none. */
export function adOf(search: string): { campaign: string } | null {
  const query = new URLSearchParams(search)
  // The marks of Google and Microsoft. Their value is the number of one click, so that stays out of it.
  const isAd =
    ['gclid', 'gbraid', 'wbraid', 'gad_source', 'msclkid'].some((name) => query.has(name)) ||
    /^(cpc|ppc|paid.*)$/i.test(query.get('utm_medium') ?? '')
  return isAd ? { campaign: query.get('utm_campaign') ?? query.get('gad_campaignid') ?? '' } : null
}

// Only in the memory of this page: gone when the visitor leaves, so nothing to ask permission for.
let origin: Record<string, string> = {}

/** Where this visit started, for the contact form. Empty when it is not known. */
export const visitOrigin = (): Record<string, string> => origin

function findOrigin(): Record<string, string> {
  const from = visitFrom(document.referrer, location.hostname)
  if (from === null) return {}
  const ad = adOf(location.search)
  return ad ? { from, ad: '1', campaign: ad.campaign } : { from }
}

/** Whether this page is the first one of a visit, as the server counts them. */
export const startsVisit = (): boolean =>
  isNewPage() && visitFrom(document.referrer, location.hostname) !== null

function send(started: Record<string, string>): void {
  const { from, ad } = started
  const data = new URLSearchParams({ path: location.pathname })
  if (from !== undefined) data.set('from', from)
  if (ad !== undefined) data.set('ad', ad)
  navigator.sendBeacon(COUNT_PATH, data)
}

/** Loading a page again or going back to it is not another visit. */
function isNewPage(): boolean {
  const [load] = performance.getEntriesByType('navigation') as PerformanceNavigationTiming[]
  return load === undefined || load.type === 'navigate'
}

/** A page that is opened in the background counts once somebody looks at it. */
export function whenVisible(run: () => void): void {
  if (document.visibilityState === 'visible') {
    run()
    return
  }
  const check = () => {
    if (document.visibilityState !== 'visible') return
    document.removeEventListener('visibilitychange', check)
    run()
  }
  document.addEventListener('visibilitychange', check)
}

export function countVisits(): void {
  origin = findOrigin()
  if (isTestVisit()) return
  if (isNewPage()) {
    whenVisible(() => {
      send(origin)
    })
  }
  let last = location.pathname
  router.on('navigate', (event) => {
    const isNext = event.detail.type === 'visit' && location.pathname !== last
    last = location.pathname
    if (isNext) send({})
  })
}
