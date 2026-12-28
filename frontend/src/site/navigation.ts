import { router } from '@inertiajs/vue3'

/**
 * Whether a click on this link can be handled without loading a new document: an ordinary link to a page of this site.
 * Files, photos of the lightbox, other sites and anchors on the same page are left to the browser.
 */
export function isPageLink(link: HTMLAnchorElement, current: URL): boolean {
  if (link.hasAttribute('download') || (link.target !== '' && link.target !== '_self')) return false
  if (link.dataset.lightbox !== undefined) return false
  const url = new URL(link.href, current)
  if (url.origin !== current.origin || /\.[a-z0-9]+$/i.test(url.pathname)) return false
  return url.hash === '' || url.pathname !== current.pathname || url.search !== current.search
}

/**
 * Makes every page link an Inertia visit. One listener instead of a component per link, because many links are in
 * editor HTML that Vue does not see.
 */
export function handlePageLinks(): void {
  document.addEventListener('click', (event) => {
    if (event.defaultPrevented || event.button !== 0) return
    if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return
    const link = event.target instanceof Element ? event.target.closest('a') : null
    if (!link || !link.hasAttribute('href') || !isPageLink(link, new URL(window.location.href)))
      return
    event.preventDefault()
    router.visit(link.href)
  })

  // An address that is no page of this app (a 404, for example) is opened by the browser, as it was on the old site.
  router.on('httpException', (event) => {
    event.preventDefault()
    const { url } = event.detail.response as { url?: string }
    window.location.assign(url ?? lastVisit)
  })
  let lastVisit = window.location.href
  router.on('start', (event) => {
    lastVisit = event.detail.visit.url.href
  })
}
