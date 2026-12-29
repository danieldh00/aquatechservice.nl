import { router } from '@inertiajs/vue3'

/**
 * Tells the server which page is shown, for the totals on the dashboard of the CMS. It keeps nothing in the browser and
 * sends nothing about the visitor, only the page and, for the first one, the name of the site with the link.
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

function send(from: string | null): void {
  const data = new URLSearchParams({ path: location.pathname })
  if (from !== null) data.set('from', from)
  navigator.sendBeacon(COUNT_PATH, data)
}

/** Loading a page again or going back to it is not another visit. */
function isNewPage(): boolean {
  const [load] = performance.getEntriesByType('navigation') as PerformanceNavigationTiming[]
  return load === undefined || load.type === 'navigate'
}

/** A page that is opened in the background counts once somebody looks at it. */
function whenVisible(run: () => void): void {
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
  if (navigator.webdriver) return
  if (isNewPage()) {
    whenVisible(() => {
      send(visitFrom(document.referrer, location.hostname))
    })
  }
  let last = location.pathname
  router.on('navigate', (event) => {
    const isNext = event.detail.type === 'visit' && location.pathname !== last
    last = location.pathname
    if (isNext) send(null)
  })
}
